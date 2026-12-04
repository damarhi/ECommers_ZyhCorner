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
        $product = Produk::create(['nama_produk' => 'Stock cache cake', 'harga' => 25000, 'jenis_produk' => 'showcase', 'status_produk' => '7']);
        $this->assertSame(7, Produk::getCachedStockMap()[$product->id_produk]);
        $product->update(['status_produk' => '2']);
        $this->assertSame(2, Produk::getCachedStockMap()[$product->id_produk]);
        $product->delete();
        $this->assertArrayNotHasKey($product->id_produk, Produk::getCachedStockMap());
    }

    public function test_storefront_best_sellers_changes_when_new_completed_sale_is_recorded(): void
    {
        $first = Produk::create(['nama_produk' => 'Early cake', 'harga' => 25000, 'jenis_produk' => 'showcase', 'status_produk' => '7']);
        $second = Produk::create(['nama_produk' => 'Popular cake', 'harga' => 30000, 'jenis_produk' => 'showcase', 'status_produk' => '7']);
        $this->get(route('home'))->assertOk()->assertViewHas('bestSellers', fn ($products) => $products->first()->id_produk === $first->id_produk);
        Pesanan::create([
            'order_number' => '#CACHE-NEW-SALE', 'customer_name' => 'Buyer', 'jenis_penjualan' => 'Online',
            'payment_status' => 'Paid', 'order_status' => 'selesai', 'total' => 60000,
        ])->storeItemSnapshots([
            ['id' => $second->id_produk, 'name' => $second->nama_produk, 'price' => 30000, 'qty' => 2],
        ]);
        $this->get(route('home'))->assertOk()->assertViewHas('bestSellers', fn ($products) => $products->first()->id_produk === $second->id_produk);
    }
}
