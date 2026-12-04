<?php

namespace Tests\Feature\Commerce;

use App\Models\Kategori;
use App\Models\Pesanan;
use App\Models\Produk;
use App\Models\Pengguna;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Arr;
use Tests\TestCase;

abstract class CommerceTestCase extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(now()->setDate(2026, 6, 15)->setTime(12, 0));
        Mail::fake();
        Storage::fake('public');
        config(['services.biteship.api_key' => '', 'services.biteship.origin_area_id' => 'ID_PLW_01', 'services.midtrans.server_key' => '']);
    }

    protected function tearDown(): void
    {
        $this->travelBack();
        parent::tearDown();
    }

    protected function customer(array $attributes = []): Pengguna
    {
        return Pengguna::factory()->create(array_merge(['role' => 'pelanggan'], $attributes));
    }

    protected function staff(string $role = 'admin'): Pengguna
    {
        return $this->createStaff(['role' => $role]);
    }

    protected function product(array $attributes = []): Produk
    {
        $category = Kategori::firstOrCreate(['category_name' => 'Commerce cakes'], ['category_image' => 'fixture.png']);

        return Produk::create(array_merge([
            'category_id' => $category->category_id,
            'product_name' => 'Brownies Commerce',
            'price' => 50000,
            'product_status' => '5',
            'product_type' => 'showcase',
        ], $attributes));
    }

    protected function order(Pengguna $owner, array $attributes = []): Pesanan
    {
        $items = Arr::pull($attributes, 'items', [['name' => 'Historical Brownies', 'price' => 50000, 'qty' => 2]]);
        $order = (new Pesanan())->forceFill(array_merge([
            'user_id' => $owner->user_id,
            'order_number' => '#COMMERCE' . (Pesanan::count() + 1),
            'sales_type' => 'Online',
            'customer_name' => $owner->name,
            'buyer_email' => $owner->email,
            'payment_method' => 'COD',
            'payment_status' => 'Pending',
            'order_status' => 'menunggu konfirmasi',
            'shipping_method' => 'Pick Up',
            'shipping_address' => 'Jl. Commerce No. 10',
            'total' => 100000,
            'shipping_cost' => 0,
        ], $attributes));
        $order->save();
        $order->storeItemSnapshots($items);

        return $order;
    }

    protected function checkoutPayload(Produk $product, array $attributes = []): array
    {
        return array_merge([
            'items' => [['id' => $product->product_id, 'qty' => 2]],
            'payment_method' => 'COD',
            'shipping_method' => 'Pick Up',
            'address' => 'Jl. Commerce No. 10',
        ], $attributes);
    }

    protected function gatewayCallback(Pesanan $order, string $status, array $attributes = []): array
    {
        config(['services.midtrans.server_key' => 'SB-commerce-test-key']);
        $payload = array_merge([
            'order_id' => $order->midtrans_order_id ?: $order->order_number,
            'status_code' => '200',
            'gross_amount' => number_format((float) $order->total, 2, '.', ''),
            'transaction_status' => $status,
            'payment_type' => 'qris',
        ], $attributes);
        $payload['signature_key'] = hash('sha512', $payload['order_id'] . $payload['status_code'] . $payload['gross_amount'] . config('services.midtrans.server_key'));

        return $payload;
    }
}
