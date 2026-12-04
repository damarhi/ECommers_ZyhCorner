<?php

namespace Tests\Feature\Commerce;

use App\Models\Diskon;
use App\Models\Pesanan;
use PHPUnit\Framework\Attributes\DataProvider;

class PointOfSaleTest extends CommerceTestCase
{
    public static function staffAndMethods(): array
    {
        return ['cashier cash' => ['kasir', 'Cash'], 'admin transfer' => ['admin', 'Transfer']];
    }

    #[DataProvider('staffAndMethods')]
    public function test_browser_keyed_cart_uses_server_prices_and_records_paid_offline_sale(string $role, string $method): void
    {
        $product = $this->product(['product_status' => '2']);
        Diskon::create(['product_id' => $product->product_id, 'discount_name' => 'POS discount', 'discount_type' => 'persen', 'discount_value' => 10, 'status' => 'Aktif']);
        $response = $this->actingAs($this->staff($role))->postJson(route('pos.checkout'), [
            'items' => [(string) $product->product_id => ['id' => $product->product_id, 'quantity' => 2, 'price' => 1, 'name' => 'Forged name']],
            'customer_name' => 'Walk-in Commerce', 'payment_method' => $method,
        ]);
        $response->assertOk()->assertJsonPath('success', true)->assertJsonPath('order.jenis_penjualan', 'Offline')->assertJsonPath('order.payment_status', 'Paid')->assertJsonPath('order.order_status', 'selesai')->assertJsonPath('order.payment_method', $method)->assertJsonPath('order.items.0.name', $product->product_name);
        $this->assertEquals(90000, $response->json('order.total'));
        $this->assertEquals(45000, $response->json('order.items.0.price'));
        $this->assertEquals(0, $product->fresh()->stock);
        $this->assertDatabaseCount('pesanan', 1);
        $this->assertDatabaseHas('detail_pesanan', [
            'order_id' => $response->json('order.id'), 'product_id' => $product->product_id,
            'product_name' => $product->product_name, 'quantity' => 2, 'unit_price' => 45000, 'original_price' => 50000,
        ]);
    }

    public static function rejectedCarts(): array
    {
        return ['empty' => [[], 400], 'wrong type' => ['cart', 400], 'invalid row' => [['broken'], 400], 'missing product' => [[['id' => 99999, 'quantity' => 1]], 404]];
    }

    #[DataProvider('rejectedCarts')]
    public function test_invalid_pos_cart_has_no_order_or_stock_effect(mixed $items, int $status): void
    {
        $product = $this->product();
        $this->actingAs($this->staff('kasir'))->postJson(route('pos.checkout'), ['items' => $items])->assertStatus($status)->assertJsonPath('success', false);
        $this->assertDatabaseCount('pesanan', 0);
        $this->assertEquals(5, $product->fresh()->stock);
    }

    public static function insufficientStock(): array
    {
        return ['out of stock' => ['0', 1, 'sudah habis'], 'excess quantity' => ['2', 3, 'tidak mencukupi']];
    }

    #[DataProvider('insufficientStock')]
    public function test_insufficient_stock_rejects_entire_pos_sale(string $stock, int $qty, string $message): void
    {
        $available = $this->product();
        $limited = $this->product(['product_status' => $stock]);
        $response = $this->actingAs($this->staff('kasir'))->postJson(route('pos.checkout'), ['items' => [
            ['id' => $available->product_id, 'quantity' => 1], ['id' => $limited->product_id, 'quantity' => $qty],
        ]]);
        $response->assertStatus(400)->assertJsonPath('success', false);
        $this->assertStringContainsString($message, $response->json('message'));
        $this->assertEquals(5, $available->fresh()->stock);
        $this->assertEquals((int) $stock, $limited->fresh()->stock);
        $this->assertDatabaseCount('pesanan', 0);
    }

    public function test_duplicate_product_rows_cannot_oversell_stock(): void
    {
        $product = $this->product();
        $this->actingAs($this->staff())->postJson(route('pos.checkout'), ['items' => [
            ['id' => $product->product_id, 'quantity' => 3], ['id_produk' => $product->product_id, 'qty' => 3],
        ]])->assertStatus(400);
        $this->assertEquals(5, $product->fresh()->stock);
        $this->assertDatabaseCount('pesanan', 0);
    }

    public static function invalidQuantities(): array
    {
        return [
            'omitted' => [[]], 'null' => [['quantity' => null]], 'zero' => [['quantity' => 0]],
            'negative' => [['quantity' => -1]], 'fractional number' => [['quantity' => 1.5]],
            'fractional string' => [['qty' => '1.5']], 'text' => [['qty' => 'many']],
            'boolean' => [['quantity' => true]], 'array' => [['quantity' => [1]]],
        ];
    }

    #[DataProvider('invalidQuantities')]
    public function test_one_invalid_quantity_rejects_entire_cart_without_mutations(array $quantity): void
    {
        $available = $this->product();
        $invalid = $this->product();
        $this->actingAs($this->staff('kasir'))->postJson(route('pos.checkout'), ['items' => [
            ['id' => $available->product_id, 'quantity' => 1],
            array_merge(['id' => $invalid->product_id], $quantity),
        ]])->assertStatus(400)->assertJsonPath('success', false);
        $this->assertSame('5', $available->fresh()->product_status);
        $this->assertSame('5', $invalid->fresh()->product_status);
        $this->assertDatabaseCount('pesanan', 0);
        $this->assertDatabaseCount('produk_kedaluwarsa', 0);
    }

    public static function invalidRows(): array
    {
        return [
            'non-array row' => ['broken'], 'missing id in list' => [['quantity' => 1]],
            'fractional id' => [['id' => 1.5, 'quantity' => 1]],
            'nonnumeric id' => [['id' => '1oops', 'quantity' => 1]],
            'boolean id' => [['id' => true, 'quantity' => 1]],
        ];
    }

    #[DataProvider('invalidRows')]
    public function test_one_invalid_row_is_not_silently_dropped_from_pos_cart(mixed $row): void
    {
        $product = $this->product();
        $this->actingAs($this->staff())->postJson(route('pos.checkout'), ['items' => [
            ['id' => $product->product_id, 'quantity' => 1], $row,
        ]])->assertStatus(400)->assertJsonPath('success', false);
        $this->assertSame('5', $product->fresh()->product_status);
        $this->assertDatabaseCount('pesanan', 0);
    }

    public function test_keyed_cart_and_product_quantity_aliases_remain_supported(): void
    {
        $legacy = $this->product(['product_type' => null]);
        $product = $this->product(['expiry_date' => '2026-06-16']);
        $this->actingAs($this->staff())->postJson(route('pos.checkout'), ['items' => [
            (string) $legacy->product_id => ['qty' => '2'],
            (string) $product->product_id => ['id_produk' => (string) $product->product_id, 'quantity' => '1'],
        ]])->assertOk()->assertJsonPath('success', true)->assertJsonPath('order.items.0.quantity', 2);
        $this->assertSame('3', $legacy->fresh()->product_status);
        $this->assertSame('4', $product->fresh()->product_status);
    }

    public static function unavailableProducts(): array
    {
        return [
            'custom' => [['product_type' => 'kustom']],
            'expired yesterday' => [['expiry_date' => '2026-06-14']],
            'expired today' => [['expiry_date' => '2026-06-15']],
            'expired legacy showcase' => [['product_type' => null, 'expiry_date' => '2026-06-15']],
        ];
    }

    #[DataProvider('unavailableProducts')]
    public function test_unavailable_product_rejects_mixed_cart_without_expiry_or_stock_mutations(array $attributes): void
    {
        $available = $this->product();
        $unavailable = $this->product($attributes);
        $this->actingAs($this->staff('kasir'))->postJson(route('pos.checkout'), ['items' => [
            ['id' => $available->product_id, 'quantity' => 1], ['id' => $unavailable->product_id, 'qty' => 1],
        ]])->assertStatus(400)->assertJsonPath('success', false);
        $this->assertSame('5', $available->fresh()->product_status);
        $this->assertSame('5', $unavailable->fresh()->product_status);
        $this->assertDatabaseCount('pesanan', 0);
        $this->assertDatabaseCount('produk_kedaluwarsa', 0);
    }

    public static function storeMidnight(): array
    {
        return ['before expiry day' => ['2026-06-14 16:59:59 UTC', true], 'start of expiry day' => ['2026-06-14 17:00:00 UTC', false]];
    }

    #[DataProvider('storeMidnight')]
    public function test_pos_expiry_uses_start_of_day_in_store_timezone(string $instant, bool $allowed): void
    {
        config(['app.timezone' => 'Asia/Jakarta']);
        $this->travelTo(\Carbon\Carbon::parse($instant));
        $product = $this->product(['expiry_date' => '2026-06-15']);
        $response = $this->actingAs($this->staff())->postJson(route('pos.checkout'), ['items' => [
            ['id' => $product->product_id, 'quantity' => 1],
        ]]);
        $response->assertStatus($allowed ? 200 : 400)->assertJsonPath('success', $allowed);
        $this->assertSame($allowed ? '4' : '5', $product->fresh()->product_status);
        $this->assertDatabaseCount('pesanan', $allowed ? 1 : 0);
    }

    public static function stockAmounts(): array
    {
        return ['minimum' => [1], 'maximum' => [99999]];
    }

    #[DataProvider('stockAmounts')]
    public function test_cashier_can_add_stock_at_valid_boundaries(int $amount): void
    {
        $product = $this->product(['expiry_date' => '2026-06-20']);
        $this->actingAs($this->staff('kasir'))->postJson(route('pos.add-stock', $product->product_id), ['additional_stock' => $amount, 'tanggal_expired' => '2026-06-25'])
            ->assertOk()->assertJsonPath('new_stock', 5 + $amount)->assertJsonPath('product_id', $product->product_id);
        $this->assertEquals(5 + $amount, $product->fresh()->stock);
        $this->assertEquals('2026-06-25', $product->fresh()->expiry_date);
    }

    public static function invalidStockAmounts(): array
    {
        return ['missing' => [null], 'zero' => [0], 'negative' => [-1], 'over maximum' => [100000], 'fractional' => [1.5], 'text' => ['many']];
    }

    #[DataProvider('invalidStockAmounts')]
    public function test_invalid_stock_increment_does_not_change_inventory(mixed $amount): void
    {
        $product = $this->product();
        $this->actingAs($this->staff('kasir'))->postJson(route('pos.add-stock', $product->product_id), ['additional_stock' => $amount])->assertUnprocessable()->assertJsonValidationErrors('additional_stock');
        $this->assertEquals(5, $product->fresh()->stock);
    }

    public function test_stock_increment_preserves_expiry_when_omitted_and_rejects_invalid_date(): void
    {
        $product = $this->product(['expiry_date' => '2026-06-20']);
        $this->actingAs($this->staff())->postJson(route('pos.add-stock', $product->product_id), ['additional_stock' => 1])->assertOk();
        $this->assertEquals('2026-06-20', $product->fresh()->expiry_date);
        $this->postJson(route('pos.add-stock', $product->product_id), ['additional_stock' => 2, 'tanggal_expired' => 'not-a-date'])->assertUnprocessable()->assertJsonValidationErrors('tanggal_expired');
        $this->assertEquals(6, $product->fresh()->stock);
        $this->postJson(route('pos.add-stock', 99999), ['additional_stock' => 1])->assertNotFound();
    }

    public static function expiredRestocks(): array
    {
        $cases = [];
        foreach (['yesterday' => '2026-06-14', 'today' => '2026-06-15'] as $label => $expired) {
            foreach (['omitted' => [], 'null' => ['expiry_date' => null], 'blank' => ['expiry_date' => ''], 'old' => ['expiry_date' => '2026-06-14'], 'today' => ['expiry_date' => '2026-06-15']] as $replacement => $input) {
                $cases[$label . ' / ' . $replacement] = [$expired, $input];
            }
        }
        return $cases;
    }

    #[DataProvider('expiredRestocks')]
    public function test_expired_restock_requires_new_future_date_without_mutating_inventory(string $expired, array $input): void
    {
        $product = $this->product(['expiry_date' => $expired]);
        $this->actingAs($this->staff('kasir'))->postJson(route('pos.add-stock', $product->product_id), array_merge(['additional_stock' => 2], $input))
            ->assertUnprocessable()->assertJsonValidationErrors('tanggal_expired');
        $this->assertSame('5', $product->fresh()->product_status);
        $this->assertSame($expired, $product->fresh()->expiry_date);
        $this->assertDatabaseCount('produk_kedaluwarsa', 0);
    }

    public function test_expired_stock_can_be_restocked_with_future_expiry_and_increments_use_latest_stock(): void
    {
        $product = $this->product(['expiry_date' => '2026-06-14', 'product_status' => '0']);
        $this->actingAs($this->staff())->postJson(route('pos.add-stock', $product->product_id), ['additional_stock' => 2, 'tanggal_expired' => '2026-06-16'])
            ->assertOk()->assertJsonPath('new_stock', 2);
        $this->postJson(route('pos.add-stock', $product->product_id), ['additional_stock' => 3])->assertOk()->assertJsonPath('new_stock', 5);
        $this->assertSame('5', $product->fresh()->product_status);
        $this->assertSame('2026-06-16', $product->fresh()->expiry_date);
    }

    public function test_restock_future_date_validation_uses_store_timezone(): void
    {
        config(['app.timezone' => 'Asia/Jakarta']);
        $this->travelTo(\Carbon\Carbon::parse('2026-06-14 17:00:00 UTC'));
        $product = $this->product(['expiry_date' => '2026-06-15']);
        $this->actingAs($this->staff())->postJson(route('pos.add-stock', $product->product_id), ['additional_stock' => 1, 'tanggal_expired' => '2026-06-15'])
            ->assertUnprocessable()->assertJsonValidationErrors('tanggal_expired');
        $this->assertSame('5', $product->fresh()->product_status);
        $this->postJson(route('pos.add-stock', $product->product_id), ['additional_stock' => 1, 'tanggal_expired' => '2026-06-16'])
            ->assertOk()->assertJsonPath('new_stock', 6);
    }

    public function test_pos_displays_available_products_first_and_filters_search_and_category(): void
    {
        $empty = $this->product(['product_name' => 'Sold-out Brownies', 'product_status' => '0']);
        $available = $this->product(['product_name' => 'Available Brownies']);
        $custom = $this->product(['product_name' => 'Consultation Wedding Cake', 'product_type' => 'kustom']);
        $response = $this->actingAs($this->staff('kasir'))->get(route('pos.index'));
        $response->assertOk()->assertSeeInOrder([$available->product_name, $empty->product_name])->assertDontSee($custom->product_name);
        $this->get(route('pos.index', ['search' => 'Available', 'kategori' => [$available->category_id]]))->assertOk()->assertSee($available->product_name)->assertDontSee($empty->product_name);
    }

    public function test_guest_and_customer_cannot_sell_or_restock(): void
    {
        $product = $this->product();
        $payload = ['items' => [['id' => $product->product_id, 'quantity' => 1]]];
        $this->postJson(route('pos.checkout'), $payload)->assertUnauthorized();
        $this->actingAs($this->customer())->postJson(route('pos.checkout'), $payload)->assertForbidden();
        $this->postJson(route('pos.add-stock', $product->product_id), ['additional_stock' => 1])->assertForbidden();
        $this->assertEquals(5, $product->fresh()->stock);
        $this->assertDatabaseCount('pesanan', 0);
    }
}
