<?php

namespace Tests\Feature\Catalog;

use App\Models\Diskon;
use App\Models\Pesanan;

class HomeCollectionsTest extends CatalogTestCase
{
    public function test_home_is_available_without_products(): void
    {
        $response = $this->get(route('home'))->assertOk()->assertSee('Signature Zyh Corner');
        foreach (['featuredProducts', 'hotDeals', 'bestSellers', 'signatureProducts'] as $collection) {
            $this->assertCount(0, $response->viewData($collection));
        }
    }

    public function test_curated_signatures_include_sold_out_products_but_prioritize_available_stock(): void
    {
        $soldOut = $this->product(['product_name' => 'Sold Out Signature', 'product_status' => '0', 'is_signature' => true]);
        $another = $this->product(['product_name' => 'Another Signature', 'product_status' => '0', 'is_signature' => true]);
        $available = $this->product(['product_name' => 'Available Signature', 'is_signature' => true]);
        $this->product(['product_name' => 'Excluded Custom Signature', 'is_signature' => true, 'product_type' => 'kustom']);
        $response = $this->get(route('home'))->assertOk()->assertSee('Sold Out Signature')->assertSee('Another Signature')->assertSee('Available Signature')->assertSee('Habis');
        $ids = $response->viewData('signatureProducts')->pluck('product_id')->all();
        $this->assertSame($available->product_id, $ids[0]);
        $this->assertEqualsCanonicalizing([$soldOut->product_id, $another->product_id, $available->product_id], $ids);
    }

    public function test_signature_fallback_fills_three_unique_showcase_products_after_curated_entry(): void
    {
        $curated = $this->product(['product_name' => 'Signature Tiramisu', 'is_signature' => true]);
        $premium = $this->product(['product_name' => 'Premium Black Forest', 'price' => 75000]);
        $legacy = $this->product(['product_name' => 'Legacy Matcha Roll', 'product_type' => null, 'price' => 55000]);
        $this->product(['product_name' => 'Low Price Filler', 'price' => 10000]);
        $response = $this->get(route('home'))->assertOk()->assertSee('Signature Tiramisu')->assertSee('Premium Black Forest')->assertSee('Legacy Matcha Roll');
        $this->assertSame([$curated->product_id, $premium->product_id, $legacy->product_id], $response->viewData('signatureProducts')->pluck('product_id')->all());
    }

    public function test_hot_deals_keep_promotion_and_fill_without_duplicates_and_best_sellers_use_paid_sales(): void
    {
        $regular = $this->product(['product_name' => 'Regular Cake']);
        $promo = $this->product(['product_name' => 'Promotion Cake']);
        $sold = $this->product(['product_name' => 'Paid Bestseller Cake']);
        Diskon::create(['product_id' => $promo->product_id, 'discount_name' => 'Promo', 'discount_type' => 'persen', 'discount_value' => 20, 'status' => 'Aktif']);
        foreach (['Paid' => [$sold, 5], 'Pending' => [$regular, 100]] as $status => [$product, $quantity]) {
            Pesanan::create(['order_number' => '#HOME-' . $status, 'sales_type' => 'Online', 'customer_name' => 'Home Buyer', 'payment_status' => $status, 'order_status' => 'selesai', 'total' => 100000])
                ->storeItemSnapshots([['id' => $product->product_id, 'name' => $product->product_name, 'qty' => $quantity, 'price' => 50000]]);
        }
        $response = $this->get(route('home'))->assertOk()->assertSee('Promotion Cake')->assertSee('Paid Bestseller Cake');
        $deals = $response->viewData('hotDeals')->pluck('product_id')->all();
        $this->assertSame($promo->product_id, $deals[0]);
        $this->assertCount(3, array_unique($deals));
        $this->assertSame($sold->product_id, $response->viewData('bestSellers')->first()->product_id);
    }
}
