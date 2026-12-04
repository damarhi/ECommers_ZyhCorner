<?php

namespace Tests\Feature\Catalog;

use App\Models\Pelanggan;
use App\Models\Pesanan;
use App\Models\Pengguna;

class StaffListingAccessTest extends CatalogTestCase
{
    public function test_admin_catalog_category_status_search_and_pagination_are_retained_for_both_types(): void
    {
        $this->admin();
        $category = $this->category();
        foreach (['showcase' => 'products.index', 'kustom' => 'products.custom'] as $type => $route) {
            for ($i = 1; $i <= 11; $i++) {
                $this->product(['product_name' => sprintf('%s Matching Cake %02d', $type, $i), 'product_type' => $type, 'category_id' => $category->category_id, 'product_status' => 'Tersedia', 'created_at' => now()->subMinutes($i)]);
            }
            $this->product(['product_name' => $type . ' Wrong Category', 'product_type' => $type, 'product_status' => 'Tersedia']);
            $this->product(['product_name' => $type . ' Wrong Status', 'product_type' => $type, 'category_id' => $category->category_id, 'product_status' => '0']);
            $query = ['search' => 'Matching Cake', 'status' => ['Tersedia'], 'kategori' => [$category->category_id]];
            $this->get(route($route, $query))->assertOk()->assertSee($type . ' Matching Cake 01')->assertDontSee($type . ' Matching Cake 11')
                ->assertDontSee($type . ' Wrong Category')->assertDontSee($type . ' Wrong Status')
                ->assertSee('search=Matching%20Cake', false)->assertSee('status%5B0%5D=Tersedia', false);
            $this->get(route($route, $query + ['page' => 2]))->assertOk()->assertSee($type . ' Matching Cake 11')->assertDontSee($type . ' Matching Cake 01');
            $this->get(route($route, ['page' => 2]))->assertOk()->assertSee($type . ' Wrong Category')->assertSee($type . ' Wrong Status');
        }
    }

    public function test_order_status_filter_keeps_matching_orders_across_pages(): void
    {
        $this->admin();
        foreach (range(1, 11) as $i) {
            Pesanan::create(['order_number' => sprintf('#PACK-%02d', $i), 'sales_type' => 'Online', 'customer_name' => 'Packing Buyer', 'payment_status' => 'Paid', 'order_status' => 'dikemas', 'total' => 120000, 'created_at' => now()->subMinutes($i)]);
        }
        Pesanan::create(['order_number' => '#OTHER-STATUS', 'sales_type' => 'Online', 'customer_name' => 'Other Buyer', 'payment_status' => 'Paid', 'order_status' => 'menunggu konfirmasi', 'total' => 100000]);
        $query = ['order_status' => ['dikemas']];
        $this->get(route('orders.index', $query))->assertOk()->assertSee('#PACK-01')->assertDontSee('#OTHER-STATUS')->assertSee('order_status%5B0%5D=dikemas', false);
        $this->get(route('orders.index', $query + ['page' => 2]))->assertOk()->assertSee('#PACK-11')->assertDontSee('#OTHER-STATUS');
    }

    public function test_customer_active_filter_excludes_blocked_customers(): void
    {
        $this->admin();
        Pelanggan::create(['name' => 'Active Buyer', 'email' => 'active@example.test', 'status' => 'Active', 'orders_count' => 5, 'spent' => 250000]);
        Pelanggan::create(['name' => 'Blocked Buyer', 'email' => 'blocked@example.test', 'status' => 'Blocked', 'orders_count' => 1, 'spent' => 50000]);
        $this->get(route('customers.index', ['filter' => 'Active']))->assertOk()->assertSee('Active Buyer')->assertDontSee('Blocked Buyer')->assertSee('filter=Active', false);
        $this->get(route('customers.index', ['filter' => 'Blocked']))->assertOk()->assertSee('Blocked Buyer')->assertDontSee('Active Buyer');
    }

    public function test_pos_category_filter_retains_selection_across_pages(): void
    {
        $category = $this->category();
        foreach (range(1, 21) as $i) {
            $this->product(['product_name' => sprintf('POS Pastry %02d', $i), 'category_id' => $category->category_id, 'created_at' => now()->subMinutes($i)]);
        }
        $this->product(['product_name' => 'Excluded POS Cake']);
        $this->actingAs($this->createStaff(['role' => 'kasir']));
        $query = ['kategori' => [$category->category_id]];
        $response = $this->get(route('pos.index', $query))->assertOk()->assertDontSee('Excluded POS Cake')->assertSee('kategori%5B0%5D=' . $category->category_id, false);
        $firstIds = $response->viewData('products')->pluck('product_id')->all();
        $second = $this->get(route('pos.index', $query + ['page' => 2]))->assertOk()->assertDontSee('Excluded POS Cake');
        $secondIds = $second->viewData('products')->pluck('product_id')->all();
        $this->assertCount(20, $firstIds);
        $this->assertCount(1, $secondIds);
        $this->assertSame([], array_values(array_intersect($firstIds, $secondIds)));
    }

    public function test_cashier_can_read_operational_listings_but_not_private_admin_entities(): void
    {
        $this->actingAs($this->createStaff(['role' => 'kasir']));
        foreach (['pos.index', 'products.index', 'messages.index', 'all-sales.index'] as $route) {
            $this->get(route($route))->assertOk();
        }
        foreach (['all-sales.report', 'pelanggan.index'] as $route) {
            $this->get(route($route))->assertRedirect(route('orders.index'));
            $this->getJson(route($route))->assertForbidden();
        }
    }

    public function test_checkout_requires_customer_authentication(): void
    {
        $this->get(route('checkout'))->assertRedirect(route('login'));
        foreach (['admin', 'kasir'] as $role) {
            $this->actingAs($this->createStaff(['role' => $role]))->get(route('checkout'))->assertForbidden();
        }
        $this->actingAs(Pengguna::factory()->create(['role' => 'pelanggan']))->get(route('checkout'))->assertOk()->assertSee('Ringkasan Pesanan');
    }
}
