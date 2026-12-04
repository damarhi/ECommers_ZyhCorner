<?php

namespace Tests\Feature\Security;

use App\Models\Pesanan;
use App\Models\Produk;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class StockCacheConsistencyTest extends TestCase
{
    use RefreshDatabase;

    public function test_cached_stock_map_tracks_updates_and_deleted_products(): void
    {
        $product = Produk::create(['product_name' => 'Stock cache cake', 'price' => 25000, 'product_type' => 'showcase', 'product_status' => '7']);
        $this->assertSame(7, Produk::getCachedStockMap()[$product->product_id]);
        $product->update(['product_status' => '2']);
        $this->assertSame(2, Produk::getCachedStockMap()[$product->product_id]);
        $product->delete();
        $this->assertArrayNotHasKey($product->product_id, Produk::getCachedStockMap());
    }

    public function test_storefront_best_sellers_changes_when_new_completed_sale_is_recorded(): void
    {
        $first = Produk::create(['product_name' => 'Early cake', 'price' => 25000, 'product_type' => 'showcase', 'product_status' => '7']);
        $second = Produk::create(['product_name' => 'Popular cake', 'price' => 30000, 'product_type' => 'showcase', 'product_status' => '7']);
        $this->get(route('home'))->assertOk()->assertViewHas('bestSellers', fn ($products) => $products->first()->product_id === $first->product_id);
        Pesanan::create([
            'order_number' => '#CACHE-NEW-SALE', 'customer_name' => 'Buyer', 'sales_type' => 'Online',
            'payment_status' => 'Paid', 'order_status' => 'selesai', 'total' => 60000,
        ])->storeItemSnapshots([
            ['id' => $second->product_id, 'name' => $second->product_name, 'price' => 30000, 'qty' => 2],
        ]);
        $this->get(route('home'))->assertOk()->assertViewHas('bestSellers', fn ($products) => $products->first()->product_id === $second->product_id);
    }
}
