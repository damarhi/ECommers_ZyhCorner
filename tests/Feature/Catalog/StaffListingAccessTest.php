<?php

namespace Tests\Feature\Catalog;

use App\Models\Customer;
use App\Models\Pesanan;
use App\Models\User;

class StaffListingAccessTest extends CatalogTestCase
{
    public function test_admin_catalog_category_status_search_and_pagination_are_retained_for_both_types(): void
    {
        $this->admin();
        $category = $this->category();
        foreach (['showcase' => 'products.index', 'kustom' => 'products.custom'] as $type => $route) {
            for ($i = 1; $i <= 11; $i++) {
                $this->product(['nama_produk' => sprintf('%s Matching Cake %02d', $type, $i), 'jenis_produk' => $type, 'id_kategori' => $category->id_kategori, 'status_produk' => 'Tersedia', 'created_at' => now()->subMinutes($i)]);
            }
            $this->product(['nama_produk' => $type . ' Wrong Category', 'jenis_produk' => $type, 'status_produk' => 'Tersedia']);
            $this->product(['nama_produk' => $type . ' Wrong Status', 'jenis_produk' => $type, 'id_kategori' => $category->id_kategori, 'status_produk' => '0']);
            $query = ['search' => 'Matching Cake', 'status' => ['Tersedia'], 'kategori' => [$category->id_kategori]];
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
            Pesanan::create(['order_number' => sprintf('#PACK-%02d', $i), 'jenis_penjualan' => 'Online', 'customer_name' => 'Packing Buyer', 'payment_status' => 'Paid', 'order_status' => 'dikemas', 'total' => 120000, 'created_at' => now()->subMinutes($i)]);
        }
        Pesanan::create(['order_number' => '#OTHER-STATUS', 'jenis_penjualan' => 'Online', 'customer_name' => 'Other Buyer', 'payment_status' => 'Paid', 'order_status' => 'menunggu konfirmasi', 'total' => 100000]);
        $query = ['order_status' => ['dikemas']];
        $this->get(route('orders.index', $query))->assertOk()->assertSee('#PACK-01')->assertDontSee('#OTHER-STATUS')->assertSee('order_status%5B0%5D=dikemas', false);
        $this->get(route('orders.index', $query + ['page' => 2]))->assertOk()->assertSee('#PACK-11')->assertDontSee('#OTHER-STATUS');
    }

    public function test_customer_active_filter_excludes_blocked_customers(): void
    {
        $this->admin();
        Customer::create(['name' => 'Active Buyer', 'email' => 'active@example.test', 'status' => 'Active', 'orders_count' => 5, 'spent' => 250000]);
        Customer::create(['name' => 'Blocked Buyer', 'email' => 'blocked@example.test', 'status' => 'Blocked', 'orders_count' => 1, 'spent' => 50000]);
        $this->get(route('customers.index', ['filter' => 'Active']))->assertOk()->assertSee('Active Buyer')->assertDontSee('Blocked Buyer')->assertSee('filter=Active', false);
        $this->get(route('customers.index', ['filter' => 'Blocked']))->assertOk()->assertSee('Blocked Buyer')->assertDontSee('Active Buyer');
    }

    public function test_pos_category_filter_retains_selection_across_pages(): void
    {
        $category = $this->category();
        foreach (range(1, 21) as $i) {
            $this->product(['nama_produk' => sprintf('POS Pastry %02d', $i), 'id_kategori' => $category->id_kategori, 'created_at' => now()->subMinutes($i)]);
        }
        $this->product(['nama_produk' => 'Excluded POS Cake']);
        $this->actingAs(User::factory()->create(['role' => 'kasir']));
        $query = ['kategori' => [$category->id_kategori]];
        $response = $this->get(route('pos.index', $query))->assertOk()->assertDontSee('Excluded POS Cake')->assertSee('kategori%5B0%5D=' . $category->id_kategori, false);
        $firstIds = $response->viewData('products')->pluck('id_produk')->all();
        $second = $this->get(route('pos.index', $query + ['page' => 2]))->assertOk()->assertDontSee('Excluded POS Cake');
        $secondIds = $second->viewData('products')->pluck('id_produk')->all();
        $this->assertCount(20, $firstIds);
        $this->assertCount(1, $secondIds);
        $this->assertSame([], array_values(array_intersect($firstIds, $secondIds)));
    }

    public function test_cashier_can_read_operational_listings_but_not_private_admin_entities(): void
    {
        $this->actingAs(User::factory()->create(['role' => 'kasir']));
        foreach (['pos.index', 'products.index', 'messages.index', 'all-sales.index'] as $route) {
            $this->get(route($route))->assertOk();
        }
        foreach (['all-sales.report', 'customers.index'] as $route) {
            $this->get(route($route))->assertRedirect(route('orders.index'));
            $this->getJson(route($route))->assertForbidden();
        }
    }

    public function test_checkout_requires_customer_authentication(): void
    {
        $this->get(route('checkout'))->assertRedirect(route('login'));
        foreach (['admin', 'kasir'] as $role) {
            $this->actingAs(User::factory()->create(['role' => $role]))->get(route('checkout'))->assertForbidden();
        }
        $this->actingAs(User::factory()->create(['role' => 'pelanggan']))->get(route('checkout'))->assertOk()->assertSee('Ringkasan Pesanan');
    }
}
