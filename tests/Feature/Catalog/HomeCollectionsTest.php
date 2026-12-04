<?php

namespace Tests\Feature\Catalog;

use App\Models\Diskon;
use App\Models\Pesanan;

class HomeCollectionsTest extends CatalogTestCase
{
    public function test_home_is_available_without_products(): void
    {
        $response = $this->get(route('home'))->assertOk()->assertSee('Zyh Signatures');
        foreach (['featuredProducts', 'hotDeals', 'bestSellers', 'signatureProducts'] as $collection) {
            $this->assertCount(0, $response->viewData($collection));
        }
    }

    public function test_curated_signatures_include_sold_out_products_but_prioritize_available_stock(): void
    {
        $soldOut = $this->product(['nama_produk' => 'Sold Out Signature', 'status_produk' => '0', 'is_signature' => true]);
        $another = $this->product(['nama_produk' => 'Another Signature', 'status_produk' => '0', 'is_signature' => true]);
        $available = $this->product(['nama_produk' => 'Available Signature', 'is_signature' => true]);
        $this->product(['nama_produk' => 'Excluded Custom Signature', 'is_signature' => true, 'jenis_produk' => 'kustom']);
        $response = $this->get(route('home'))->assertOk()->assertSee('Sold Out Signature')->assertSee('Another Signature')->assertSee('Available Signature')->assertSee('Habis');
        $ids = $response->viewData('signatureProducts')->pluck('id_produk')->all();
        $this->assertSame($available->id_produk, $ids[0]);
        $this->assertEqualsCanonicalizing([$soldOut->id_produk, $another->id_produk, $available->id_produk], $ids);
    }

    public function test_signature_fallback_fills_three_unique_showcase_products_after_curated_entry(): void
    {
        $curated = $this->product(['nama_produk' => 'Signature Tiramisu', 'is_signature' => true]);
        $premium = $this->product(['nama_produk' => 'Premium Black Forest', 'harga' => 75000]);
        $legacy = $this->product(['nama_produk' => 'Legacy Matcha Roll', 'jenis_produk' => null, 'harga' => 55000]);
        $this->product(['nama_produk' => 'Low Price Filler', 'harga' => 10000]);
        $response = $this->get(route('home'))->assertOk()->assertSee('Signature Tiramisu')->assertSee('Premium Black Forest')->assertSee('Legacy Matcha Roll');
        $this->assertSame([$curated->id_produk, $premium->id_produk, $legacy->id_produk], $response->viewData('signatureProducts')->pluck('id_produk')->all());
    }

    public function test_hot_deals_keep_promotion_and_fill_without_duplicates_and_best_sellers_use_paid_sales(): void
    {
        $regular = $this->product(['nama_produk' => 'Regular Cake']);
        $promo = $this->product(['nama_produk' => 'Promotion Cake']);
        $sold = $this->product(['nama_produk' => 'Paid Bestseller Cake']);
        Diskon::create(['id_produk' => $promo->id_produk, 'nama_diskon' => 'Promo', 'tipe_diskon' => 'persen', 'nilai_diskon' => 20, 'status' => 'Aktif']);
        foreach (['Paid' => [$sold, 5], 'Pending' => [$regular, 100]] as $status => [$product, $quantity]) {
            Pesanan::create(['order_number' => '#HOME-' . $status, 'jenis_penjualan' => 'Online', 'customer_name' => 'Home Buyer', 'payment_status' => $status, 'order_status' => 'selesai', 'total' => 100000])
                ->storeItemSnapshots([['id' => $product->id_produk, 'name' => $product->nama_produk, 'qty' => $quantity, 'price' => 50000]]);
        }
        $response = $this->get(route('home'))->assertOk()->assertSee('Promotion Cake')->assertSee('Paid Bestseller Cake');
        $deals = $response->viewData('hotDeals')->pluck('id_produk')->all();
        $this->assertSame($promo->id_produk, $deals[0]);
        $this->assertCount(3, array_unique($deals));
        $this->assertSame($sold->id_produk, $response->viewData('bestSellers')->first()->id_produk);
    }
}
