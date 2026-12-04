<?php

namespace Tests\Feature\Commerce;

use App\Services\LayananBiteship;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;
use PHPUnit\Framework\Attributes\DataProvider;

class ShippingTest extends CommerceTestCase
{
    public function test_short_area_queries_and_no_match_return_empty_without_provider_request(): void
    {
        foreach (['', 'a', 'zzznomatch'] as $search) {
            $this->getJson(route('biteship.areas', ['search' => $search]))->assertOk()->assertExactJson([]);
        }
        Http::assertNothingSent();
    }

    public function test_local_area_search_returns_postal_and_city_and_accepts_q_alias(): void
    {
        $this->getJson(route('biteship.areas', ['q' => 'Pangkalan Kerinci Kota']))->assertOk()->assertJsonFragment(['id' => 'ID_PLW_01', 'name' => 'Pangkalan Kerinci Kota', 'city' => 'Pangkalan Kerinci, Pelalawan, Riau', 'postal' => '28654']);
        Http::assertNothingSent();
    }

    public function test_area_provider_response_is_normalized_and_cached(): void
    {
        config(['services.biteship.api_key' => 'commerce-biteship-key']);
        Http::fake(['https://api.biteship.com/v1/locations/areas*' => Http::response(['areas' => [[
            'id' => 'PROVIDER99', 'name' => 'Kerinci Kota', 'administrative_division_level_1_name' => 'Riau', 'administrative_division_level_2_name' => 'Pelalawan', 'postal_code' => 28654,
        ]]])]);
        $url = route('biteship.areas', ['search' => 'Kerinci']);
        $this->getJson($url)->assertOk()->assertExactJson([['id' => 'PROVIDER99', 'name' => 'Kerinci Kota', 'city' => 'Pelalawan, Riau', 'postal' => '28654']]);
        $this->getJson($url)->assertOk();
        Http::assertSentCount(1);
        Http::assertSent(fn ($request) => $request->hasHeader('Authorization', 'Bearer commerce-biteship-key') && $request['countries'] === 'ID' && $request['input'] === 'Kerinci');
    }

    public static function providerFailures(): array
    {
        return ['server failure' => ['server'], 'empty payload' => ['empty'], 'connection failure' => ['connection']];
    }

    #[DataProvider('providerFailures')]
    public function test_area_provider_failure_uses_known_local_fallback(string $failure): void
    {
        config(['services.biteship.api_key' => 'commerce-biteship-key']);
        Http::fake(['https://api.biteship.com/v1/locations/areas*' => function () use ($failure) {
            if ($failure === 'connection') {
                throw new ConnectionException('Simulated provider connection failure');
            }
            return Http::response($failure === 'empty' ? ['areas' => []] : [], $failure === 'server' ? 503 : 200);
        }]);
        $this->getJson(route('biteship.areas', ['search' => 'Pangkalan Kerinci Kota']))->assertOk()->assertJsonFragment(['id' => 'ID_PLW_01', 'postal' => '28654']);
        Http::assertSentCount($failure === 'connection' ? 0 : 1);
    }

    public static function rateZones(): array
    {
        return ['store zone' => ['ID_PLW_01', 'Pangkalan Kerinci Kota', 18000, 20000, 12000], 'outer Pelalawan' => ['ID_PLW_06', 'Bandar Seikijang', 28000, 30000, 22000], 'Pekanbaru' => ['ID_PKU_01', 'Sukajadi, Pekanbaru', 42000, 45000, 35000]];
    }

    #[DataProvider('rateZones')]
    public function test_rate_endpoint_returns_authoritative_zone_prices_and_free_pickup(string $id, string $name, int $gojek, int $grab, int $maxim): void
    {
        $this->postJson(route('biteship.rates'), ['destination_area_id' => $id, 'destination_area_name' => $name])->assertOk()->assertJsonPath('source', 'standard_tiers')->assertJsonPath('couriers.Gojek', $gojek)->assertJsonPath('couriers.Grab', $grab)->assertJsonPath('couriers.Maxim', $maxim)->assertJsonPath('couriers.Pick Up', 0)->assertJsonCount(4, 'rates');
        Http::assertNothingSent();
    }

    public function test_provider_rates_override_local_prices_and_receive_requested_items(): void
    {
        config(['services.biteship.api_key' => 'commerce-biteship-key']);
        Http::fake(['https://api.biteship.com/v1/rates/couriers' => Http::response(['pricing' => [
            ['company' => 'gosend', 'courier_name' => 'Gojek Instant', 'price' => 22000],
            ['company' => 'grab', 'courier_name' => 'Grab Express', 'price' => 25000],
            ['company' => 'maxim', 'courier_name' => 'Maxim Delivery', 'price' => 18000],
        ]])]);
        $items = [['name' => 'Brownies', 'value' => 50000, 'weight' => 500, 'quantity' => 2]];
        $this->postJson(route('biteship.rates'), ['destination_area_id' => 'PROVIDER99', 'items' => $items])->assertOk()->assertJsonPath('source', 'biteship_api')->assertJsonPath('couriers.Gojek', 22000)->assertJsonPath('couriers.Grab', 25000)->assertJsonPath('couriers.Maxim', 18000)->assertJsonPath('couriers.Pick Up', 0);
        Http::assertSent(fn ($request) => $request['origin_area_id'] === 'ID_PLW_01' && $request['destination_area_id'] === 'PROVIDER99' && $request['items'] === $items);
    }

    #[DataProvider('providerFailures')]
    public function test_rate_provider_failure_returns_complete_fallback_without_free_delivery(string $failure): void
    {
        config(['services.biteship.api_key' => 'commerce-biteship-key']);
        Http::fake(['https://api.biteship.com/v1/rates/couriers' => function () use ($failure) {
            if ($failure === 'connection') {
                throw new ConnectionException('Simulated provider connection failure');
            }
            return Http::response($failure === 'empty' ? ['pricing' => []] : [], $failure === 'server' ? 503 : 200);
        }]);
        $this->postJson(route('biteship.rates'), ['destination_area_id' => 'ID_PKU_01'])->assertOk()->assertJsonPath('source', 'standard_tiers')->assertJsonPath('couriers.Maxim', 35000)->assertJsonPath('couriers.Pick Up', 0);
    }

    public function test_tracking_service_returns_provider_milestones_or_explicit_internal_fallback(): void
    {
        $fallback = LayananBiteship::getTracking('WAYBILL99', 'jne');
        $this->assertFalse($fallback['success']);
        $this->assertEquals('WAYBILL99', $fallback['waybill_id']);
        config(['services.biteship.api_key' => 'commerce-biteship-key']);
        Http::fake(['https://api.biteship.com/v1/trackings/WAYBILL99/couriers/jne' => Http::response(['status' => 'delivered', 'history' => [['status' => 'delivered', 'note' => 'Received by owner']]])]);
        $tracking = LayananBiteship::getTracking('WAYBILL99', 'JNE');
        $this->assertTrue($tracking['success']);
        $this->assertEquals('biteship_api', $tracking['source']);
        $this->assertEquals('Received by owner', $tracking['data']['history'][0]['note']);
    }
}
