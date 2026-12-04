<?php

namespace Tests\Feature\Commerce;

use App\Models\Diskon;
use App\Models\Pesanan;
use PHPUnit\Framework\Attributes\DataProvider;

class CheckoutTest extends CommerceTestCase
{
    public static function paymentMethods(): array
    {
        return ['COD' => ['COD', 'menunggu konfirmasi'], 'manual transfer' => ['Transfer Bank (Manual)', 'menunggu pembayaran']];
    }

    #[DataProvider('paymentMethods')]
    public function test_checkout_reserves_stock_and_records_owned_online_order(string $method, string $status): void
    {
        $customer = $this->customer();
        $product = $this->product();
        $response = $this->actingAs($customer)->postJson(route('checkout.post'), $this->checkoutPayload($product, ['payment_method' => $method]));
        $response->assertOk()->assertJsonPath('success', true)->assertJsonPath('order.order_status', $status)->assertJsonPath('order.payment_status', 'Pending')->assertJsonPath('order.jenis_penjualan', 'Online');
        $order = Pesanan::findOrFail($response->json('order.id'));
        $this->assertEquals($customer->user_id, $order->user_id);
        $this->assertEquals(100000, $order->total);
        $this->assertEquals(3, $product->fresh()->stock);
    }

    public function test_discount_price_name_and_shipping_are_authoritative(): void
    {
        $product = $this->product(['price' => 100000]);
        Diskon::create(['product_id' => $product->product_id, 'discount_name' => '25 percent', 'discount_type' => 'persen', 'discount_value' => 25, 'status' => 'Aktif']);
        $response = $this->actingAs($this->customer())->postJson(route('checkout.post'), $this->checkoutPayload($product, [
            'items' => [['id' => $product->product_id, 'qty' => 2, 'price' => 1, 'name' => 'Forged cake']],
            'shipping_method' => 'Grab', 'destination_area_id' => 'ID_PKU_01', 'shipping_cost' => 0,
        ]));
        $response->assertOk()->assertJsonPath('order.items.0.name', $product->product_name);
        $order = Pesanan::findOrFail($response->json('order.id'));
        $this->assertEquals(195000, $order->total);
        $this->assertEquals(45000, $order->shipping_cost);
        $item = $order->orderDetails()->sole();
        $this->assertEquals($product->product_id, $item->product_id);
        $this->assertSame($product->product_name, $item->product_name);
        $this->assertEquals(75000, $item->unit_price);
        $this->assertEquals(100000, $item->original_price);
        $this->assertSame(2, $item->quantity);
    }

    public function test_pickup_overrides_client_shipping_and_aliases_sell_exact_remaining_stock(): void
    {
        $product = $this->product(['product_status' => '2']);
        $response = $this->actingAs($this->customer())->postJson(route('checkout.post'), $this->checkoutPayload($product, [
            'items' => [(string) $product->product_id => ['id_produk' => $product->product_id, 'quantity' => 2]], 'shipping_cost' => 999999,
        ]));
        $response->assertOk();
        $this->assertEquals(100000, $response->json('order.total'));
        $this->assertEquals(0, $response->json('order.shipping_cost'));
        $this->assertEquals(0, $product->fresh()->stock);
        $this->postJson(route('checkout.post'), $this->checkoutPayload($product))->assertStatus(400);
        $this->assertDatabaseCount('pesanan', 1);
    }

    public static function malformedCarts(): array
    {
        return [
            'omitted' => [null, 400], 'empty' => [[], 400], 'string' => ['not-a-cart', 400],
            'non-array row' => [['invalid'], 422], 'missing id' => [[['qty' => 1]], 422],
            'missing qty' => [[['id' => 1]], 422], 'zero qty' => [[['id' => 1, 'qty' => 0]], 422],
            'negative qty' => [[['id' => 1, 'qty' => -1]], 422], 'fractional qty' => [[['id' => 1, 'qty' => 1.5]], 422],
            'nonnumeric qty' => [[['id' => 1, 'qty' => 'many']], 422],
        ];
    }

    #[DataProvider('malformedCarts')]
    public function test_malformed_cart_does_not_create_orders_or_reduce_stock(mixed $items, int $status): void
    {
        $product = $this->product();
        $this->actingAs($this->customer())->postJson(route('checkout.post'), $this->checkoutPayload($product, ['items' => $items]))->assertStatus($status)->assertJsonPath('success', false);
        $this->assertDatabaseCount('pesanan', 0);
        $this->assertEquals(5, $product->fresh()->stock);
    }

    public function test_duplicate_rows_are_aggregated_before_any_stock_mutation(): void
    {
        $product = $this->product();
        $this->actingAs($this->customer())->postJson(route('checkout.post'), $this->checkoutPayload($product, ['items' => [
            ['id' => $product->product_id, 'qty' => 3], ['id' => $product->product_id, 'quantity' => 3],
        ]]))->assertStatus(400);
        $this->assertEquals(5, $product->fresh()->stock);
        $this->assertDatabaseCount('pesanan', 0);
    }

    public static function unavailableProducts(): array
    {
        return ['custom' => [['product_type' => 'kustom']], 'expired yesterday' => [['expiry_date' => '2026-06-14']], 'expired today' => [['expiry_date' => '2026-06-15']], 'empty' => [['product_status' => '0']]];
    }

    #[DataProvider('unavailableProducts')]
    public function test_unavailable_product_rejects_whole_checkout(array $attributes): void
    {
        $available = $this->product();
        $unavailable = $this->product($attributes);
        $this->actingAs($this->customer())->postJson(route('checkout.post'), $this->checkoutPayload($available, ['items' => [
            ['id' => $available->product_id, 'qty' => 1], ['id' => $unavailable->product_id, 'qty' => 1],
        ]]))->assertStatus(400);
        $this->assertEquals(5, $available->fresh()->stock);
        $this->assertDatabaseCount('pesanan', 0);
    }

    public function test_missing_product_and_negative_shipping_have_no_business_effects(): void
    {
        $product = $this->product();
        $this->actingAs($this->customer())->postJson(route('checkout.post'), $this->checkoutPayload($product, ['items' => [['id' => 99999, 'qty' => 1]]]))->assertNotFound();
        $this->postJson(route('checkout.post'), $this->checkoutPayload($product, ['shipping_cost' => -1]))->assertStatus(422);
        $this->assertDatabaseCount('pesanan', 0);
        $this->assertEquals(5, $product->fresh()->stock);
    }

    public function test_custom_text_is_sanitized_truncated_and_only_saved_for_eligible_products(): void
    {
        $eligible = $this->product(['allows_custom_text' => true]);
        $ordinary = $this->product(['allows_custom_text' => false]);
        $response = $this->actingAs($this->customer())->postJson(route('checkout.post'), $this->checkoutPayload($eligible, ['items' => [
            ['id' => $eligible->product_id, 'qty' => 1, 'custom_text' => '<b>' . str_repeat('A', 201) . '</b>'],
            ['id' => $ordinary->product_id, 'qty' => 1, 'custom_text' => 'Should not persist'],
        ]]));
        $response->assertOk()->assertJsonPath('order.items.0.custom_text', str_repeat('A', 200));
        $this->assertArrayNotHasKey('custom_text', $response->json('order.items.1'));
    }

    public function test_guest_and_staff_cannot_submit_customer_checkout(): void
    {
        $product = $this->product();
        $payload = $this->checkoutPayload($product);
        $this->postJson(route('checkout.post'), $payload)->assertUnauthorized();
        foreach (['admin', 'kasir'] as $role) {
            $this->actingAs($this->staff($role))->postJson(route('checkout.post'), $payload)->assertForbidden();
        }
        $this->assertDatabaseCount('pesanan', 0);
        $this->assertEquals(5, $product->fresh()->stock);
    }

    public function test_success_page_returns_only_owned_server_side_order_items(): void
    {
        $owner = $this->customer();
        $product = $this->product();
        $response = $this->actingAs($owner)->postJson(route('checkout.post'), $this->checkoutPayload($product));
        $response->assertOk();
        $id = $response->json('order.id');
        $this->get(route('order.success', ['order_id' => $id]))->assertOk()
            ->assertSee($product->product_name)->assertSee('Jumlah: 2')->assertSee('Harga: Rp. 50.000');
        $this->actingAs($this->customer())->get(route('order.success', ['order_id' => $id]))->assertRedirect(route('home'));
    }
}
