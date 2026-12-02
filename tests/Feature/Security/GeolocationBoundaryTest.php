<?php

namespace Tests\Feature\Security;

use App\Services\GeoLocationService;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class GeolocationBoundaryTest extends TestCase
{
    public function test_geocoder_maps_address_and_reuses_successful_lookup(): void
    {
        Http::fake(['nominatim.openstreetmap.org/reverse*' => Http::response([
            'name' => 'Bakery', 'display_name' => 'Bakery, Jalan Cake, Riau',
            'address' => ['road' => 'Jalan Cake', 'village' => 'Village', 'city' => 'City', 'state' => 'Riau', 'postcode' => '28654'],
        ])]);

        $expected = ['place_name' => 'Bakery', 'road' => 'Jalan Cake', 'area' => 'Village, City, Riau', 'postal_code' => '28654', 'display_name' => 'Bakery, Jalan Cake, Riau'];
        $this->assertSame($expected, GeoLocationService::reverseGeocode(0.40384, 101.85588));
        $this->assertSame($expected, GeoLocationService::reverseGeocode('0.40384', '101.85588'));
        Http::assertSentCount(1);
        Http::assertSent(fn ($request) => $request['lat'] === 0.40384 && $request['lon'] === 101.85588);
    }

    public function test_failed_lookup_is_negatively_cached_then_can_recover_after_expiry(): void
    {
        $this->freezeTime();
        Http::fake(['nominatim.openstreetmap.org/reverse*' => Http::sequence()
            ->pushStatus(503)
            ->push(['address' => ['road' => 'Recovered street']])]);

        $this->assertNull(GeoLocationService::reverseGeocode(1, 2));
        $this->assertNull(GeoLocationService::reverseGeocode(1, 2));
        Http::assertSentCount(1);
        $this->travel(16)->minutes();
        $this->assertSame('Recovered street', GeoLocationService::reverseGeocode(1, 2)['road']);
        Http::assertSentCount(2);
    }

    public function test_zero_coordinates_do_not_contact_provider(): void
    {
        $this->assertNull(GeoLocationService::reverseGeocode(0, 0));
        Http::assertNothingSent();
    }
}
