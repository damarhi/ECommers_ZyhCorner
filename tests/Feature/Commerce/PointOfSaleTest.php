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
        $product = $this->product(['status_produk' => '2']);
        Diskon::create(['id_produk' => $product->id_produk, 'nama_diskon' => 'POS discount', 'tipe_diskon' => 'persen', 'nilai_diskon' => 10, 'status' => 'Aktif']);
        $response = $this->actingAs($this->staff($role))->postJson(route('pos.checkout'), [
            'items' => [(string) $product->id_produk => ['id' => $product->id_produk, 'quantity' => 2, 'price' => 1, 'name' => 'Forged name']],
            'customer_name' => 'Walk-in Commerce', 'payment_method' => $method,
        ]);
        $response->assertOk()->assertJsonPath('success', true)->assertJsonPath('order.jenis_penjualan', 'Offline')->assertJsonPath('order.payment_status', 'Paid')->assertJsonPath('order.order_status', 'selesai')->assertJsonPath('order.payment_method', $method)->assertJsonPath('order.items.0.name', $product->nama_produk);
        $this->assertEquals(90000, $response->json('order.total'));
        $this->assertEquals(45000, $response->json('order.items.0.price'));
        $this->assertEquals(0, $product->fresh()->stok);
        $this->assertDatabaseCount('pesanans', 1);
        $this->assertDatabaseHas('detail_pesanan', [
            'pesanan_id' => $response->json('order.id'), 'id_produk' => $product->id_produk,
            'nama_produk' => $product->nama_produk, 'jumlah' => 2, 'harga_satuan' => 45000, 'harga_asli' => 50000,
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
        $this->assertDatabaseCount('pesanans', 0);
        $this->assertEquals(5, $product->fresh()->stok);
    }

    public static function insufficientStock(): array
    {
        return ['out of stock' => ['0', 1, 'sudah habis'], 'excess quantity' => ['2', 3, 'tidak mencukupi']];
    }

    #[DataProvider('insufficientStock')]
    public function test_insufficient_stock_rejects_entire_pos_sale(string $stock, int $qty, string $message): void
    {
        $available = $this->product();
        $limited = $this->product(['status_produk' => $stock]);
        $response = $this->actingAs($this->staff('kasir'))->postJson(route('pos.checkout'), ['items' => [
            ['id' => $available->id_produk, 'quantity' => 1], ['id' => $limited->id_produk, 'quantity' => $qty],
        ]]);
        $response->assertStatus(400)->assertJsonPath('success', false);
        $this->assertStringContainsString($message, $response->json('message'));
        $this->assertEquals(5, $available->fresh()->stok);
        $this->assertEquals((int) $stock, $limited->fresh()->stok);
        $this->assertDatabaseCount('pesanans', 0);
    }

    public function test_duplicate_product_rows_cannot_oversell_stock(): void
    {
        $product = $this->product();
        $this->actingAs($this->staff())->postJson(route('pos.checkout'), ['items' => [
            ['id' => $product->id_produk, 'quantity' => 3], ['id_produk' => $product->id_produk, 'qty' => 3],
        ]])->assertStatus(400);
        $this->assertEquals(5, $product->fresh()->stok);
        $this->assertDatabaseCount('pesanans', 0);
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
            ['id' => $available->id_produk, 'quantity' => 1],
            array_merge(['id' => $invalid->id_produk], $quantity),
        ]])->assertStatus(400)->assertJsonPath('success', false);
        $this->assertSame('5', $available->fresh()->status_produk);
        $this->assertSame('5', $invalid->fresh()->status_produk);
        $this->assertDatabaseCount('pesanans', 0);
        $this->assertDatabaseCount('produk_kadaluarsas', 0);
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
            ['id' => $product->id_produk, 'quantity' => 1], $row,
        ]])->assertStatus(400)->assertJsonPath('success', false);
        $this->assertSame('5', $product->fresh()->status_produk);
        $this->assertDatabaseCount('pesanans', 0);
    }

    public function test_keyed_cart_and_product_quantity_aliases_remain_supported(): void
    {
        $legacy = $this->product(['jenis_produk' => null]);
        $product = $this->product(['tanggal_expired' => '2026-06-16']);
        $this->actingAs($this->staff())->postJson(route('pos.checkout'), ['items' => [
            (string) $legacy->id_produk => ['qty' => '2'],
            (string) $product->id_produk => ['id_produk' => (string) $product->id_produk, 'quantity' => '1'],
        ]])->assertOk()->assertJsonPath('success', true)->assertJsonPath('order.items.0.quantity', 2);
        $this->assertSame('3', $legacy->fresh()->status_produk);
        $this->assertSame('4', $product->fresh()->status_produk);
    }

    public static function unavailableProducts(): array
    {
        return [
            'custom' => [['jenis_produk' => 'kustom']],
            'expired yesterday' => [['tanggal_expired' => '2026-06-14']],
            'expired today' => [['tanggal_expired' => '2026-06-15']],
            'expired legacy showcase' => [['jenis_produk' => null, 'tanggal_expired' => '2026-06-15']],
        ];
    }

    #[DataProvider('unavailableProducts')]
    public function test_unavailable_product_rejects_mixed_cart_without_expiry_or_stock_mutations(array $attributes): void
    {
        $available = $this->product();
        $unavailable = $this->product($attributes);
        $this->actingAs($this->staff('kasir'))->postJson(route('pos.checkout'), ['items' => [
            ['id' => $available->id_produk, 'quantity' => 1], ['id' => $unavailable->id_produk, 'qty' => 1],
        ]])->assertStatus(400)->assertJsonPath('success', false);
        $this->assertSame('5', $available->fresh()->status_produk);
        $this->assertSame('5', $unavailable->fresh()->status_produk);
        $this->assertDatabaseCount('pesanans', 0);
        $this->assertDatabaseCount('produk_kadaluarsas', 0);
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
        $product = $this->product(['tanggal_expired' => '2026-06-15']);
        $response = $this->actingAs($this->staff())->postJson(route('pos.checkout'), ['items' => [
            ['id' => $product->id_produk, 'quantity' => 1],
        ]]);
        $response->assertStatus($allowed ? 200 : 400)->assertJsonPath('success', $allowed);
        $this->assertSame($allowed ? '4' : '5', $product->fresh()->status_produk);
        $this->assertDatabaseCount('pesanans', $allowed ? 1 : 0);
    }

    public static function stockAmounts(): array
    {
        return ['minimum' => [1], 'maximum' => [99999]];
    }

    #[DataProvider('stockAmounts')]
    public function test_cashier_can_add_stock_at_valid_boundaries(int $amount): void
    {
        $product = $this->product(['tanggal_expired' => '2026-06-20']);
        $this->actingAs($this->staff('kasir'))->postJson(route('pos.add-stock', $product->id_produk), ['additional_stock' => $amount, 'tanggal_expired' => '2026-06-25'])
            ->assertOk()->assertJsonPath('new_stock', 5 + $amount)->assertJsonPath('product_id', $product->id_produk);
        $this->assertEquals(5 + $amount, $product->fresh()->stok);
        $this->assertEquals('2026-06-25', $product->fresh()->tanggal_expired);
    }

    public static function invalidStockAmounts(): array
    {
        return ['missing' => [null], 'zero' => [0], 'negative' => [-1], 'over maximum' => [100000], 'fractional' => [1.5], 'text' => ['many']];
    }

    #[DataProvider('invalidStockAmounts')]
    public function test_invalid_stock_increment_does_not_change_inventory(mixed $amount): void
    {
        $product = $this->product();
        $this->actingAs($this->staff('kasir'))->postJson(route('pos.add-stock', $product->id_produk), ['additional_stock' => $amount])->assertUnprocessable()->assertJsonValidationErrors('additional_stock');
        $this->assertEquals(5, $product->fresh()->stok);
    }

    public function test_stock_increment_preserves_expiry_when_omitted_and_rejects_invalid_date(): void
    {
        $product = $this->product(['tanggal_expired' => '2026-06-20']);
        $this->actingAs($this->staff())->postJson(route('pos.add-stock', $product->id_produk), ['additional_stock' => 1])->assertOk();
        $this->assertEquals('2026-06-20', $product->fresh()->tanggal_expired);
        $this->postJson(route('pos.add-stock', $product->id_produk), ['additional_stock' => 2, 'tanggal_expired' => 'not-a-date'])->assertUnprocessable()->assertJsonValidationErrors('tanggal_expired');
        $this->assertEquals(6, $product->fresh()->stok);
        $this->postJson(route('pos.add-stock', 99999), ['additional_stock' => 1])->assertNotFound();
    }

    public static function expiredRestocks(): array
    {
        $cases = [];
        foreach (['yesterday' => '2026-06-14', 'today' => '2026-06-15'] as $label => $expired) {
            foreach (['omitted' => [], 'null' => ['tanggal_expired' => null], 'blank' => ['tanggal_expired' => ''], 'old' => ['tanggal_expired' => '2026-06-14'], 'today' => ['tanggal_expired' => '2026-06-15']] as $replacement => $input) {
                $cases[$label . ' / ' . $replacement] = [$expired, $input];
            }
        }
        return $cases;
    }

    #[DataProvider('expiredRestocks')]
    public function test_expired_restock_requires_new_future_date_without_mutating_inventory(string $expired, array $input): void
    {
        $product = $this->product(['tanggal_expired' => $expired]);
        $this->actingAs($this->staff('kasir'))->postJson(route('pos.add-stock', $product->id_produk), array_merge(['additional_stock' => 2], $input))
            ->assertUnprocessable()->assertJsonValidationErrors('tanggal_expired');
        $this->assertSame('5', $product->fresh()->status_produk);
        $this->assertSame($expired, $product->fresh()->tanggal_expired);
        $this->assertDatabaseCount('produk_kadaluarsas', 0);
    }

    public function test_expired_stock_can_be_restocked_with_future_expiry_and_increments_use_latest_stock(): void
    {
        $product = $this->product(['tanggal_expired' => '2026-06-14', 'status_produk' => '0']);
        $this->actingAs($this->staff())->postJson(route('pos.add-stock', $product->id_produk), ['additional_stock' => 2, 'tanggal_expired' => '2026-06-16'])
            ->assertOk()->assertJsonPath('new_stock', 2);
        $this->postJson(route('pos.add-stock', $product->id_produk), ['additional_stock' => 3])->assertOk()->assertJsonPath('new_stock', 5);
        $this->assertSame('5', $product->fresh()->status_produk);
        $this->assertSame('2026-06-16', $product->fresh()->tanggal_expired);
    }

    public function test_restock_future_date_validation_uses_store_timezone(): void
    {
        config(['app.timezone' => 'Asia/Jakarta']);
        $this->travelTo(\Carbon\Carbon::parse('2026-06-14 17:00:00 UTC'));
        $product = $this->product(['tanggal_expired' => '2026-06-15']);
        $this->actingAs($this->staff())->postJson(route('pos.add-stock', $product->id_produk), ['additional_stock' => 1, 'tanggal_expired' => '2026-06-15'])
            ->assertUnprocessable()->assertJsonValidationErrors('tanggal_expired');
        $this->assertSame('5', $product->fresh()->status_produk);
        $this->postJson(route('pos.add-stock', $product->id_produk), ['additional_stock' => 1, 'tanggal_expired' => '2026-06-16'])
            ->assertOk()->assertJsonPath('new_stock', 6);
    }

    public function test_pos_displays_available_products_first_and_filters_search_and_category(): void
    {
        $empty = $this->product(['nama_produk' => 'Sold-out Brownies', 'status_produk' => '0']);
        $available = $this->product(['nama_produk' => 'Available Brownies']);
        $custom = $this->product(['nama_produk' => 'Consultation Wedding Cake', 'jenis_produk' => 'kustom']);
        $response = $this->actingAs($this->staff('kasir'))->get(route('pos.index'));
        $response->assertOk()->assertSeeInOrder([$available->nama_produk, $empty->nama_produk])->assertDontSee($custom->nama_produk);
        $this->get(route('pos.index', ['search' => 'Available', 'kategori' => [$available->id_kategori]]))->assertOk()->assertSee($available->nama_produk)->assertDontSee($empty->nama_produk);
    }

    public function test_guest_and_customer_cannot_sell_or_restock(): void
    {
        $product = $this->product();
        $payload = ['items' => [['id' => $product->id_produk, 'quantity' => 1]]];
        $this->postJson(route('pos.checkout'), $payload)->assertUnauthorized();
        $this->actingAs($this->customer())->postJson(route('pos.checkout'), $payload)->assertForbidden();
        $this->postJson(route('pos.add-stock', $product->id_produk), ['additional_stock' => 1])->assertForbidden();
        $this->assertEquals(5, $product->fresh()->stok);
        $this->assertDatabaseCount('pesanans', 0);
    }
}
