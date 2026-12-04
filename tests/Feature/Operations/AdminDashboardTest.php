<?php

namespace Tests\Feature\Operations;

use App\Models\Pesanan;
use App\Models\PengaturanToko;
use App\Models\Pengguna;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AdminDashboardTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(\Illuminate\Support\Carbon::parse('2026-11-25 12:00:00'));
    }

    public function test_guest_cannot_access_admin_dashboard(): void
    {
        $response = $this->get(route('admin.dashboard'));
        $response->assertRedirect(route('login'));
    }

    public function test_kasir_sees_shift_dashboard_without_owner_weekly_omzet(): void
    {
        $kasir = $this->createStaff(['role' => 'kasir', 'name' => 'Kasir Shift Pagi']);

        Pesanan::create([
            'order_number' => 'POS-SHIFT-01',
            'customer_name' => 'Walk-in Buyer',
            'total' => 85000,
            'payment_status' => 'Paid',
            'order_status' => 'selesai',
            'sales_type' => 'Offline',
            'payment_method' => 'Cash',
        ])->storeItemSnapshots([
            ['name' => 'Roti Keju', 'price' => 85000, 'qty' => 1],
        ]);

        $response = $this->actingAs($kasir)->get(route('admin.dashboard'));
        $response->assertStatus(200);
        $response->assertSee('Dashboard Giliran Kasir');
        $response->assertSee('Setoran POS Hari Ini');
        $response->assertSee('Rp 85.000');
        $response->assertDontSee('Penjualan Mingguan');
    }

    public function test_admin_can_access_dashboard_with_dynamic_data(): void
    {
        $admin = Pengguna::factory()->create(['role' => 'admin', 'name' => 'Admin Utama']);

        // Create paid order this week
        Pesanan::create([
            'order_number' => 'ORD-DASH-001',
            'customer_name' => 'Budi Santoso',
            'total' => 250000,
            'payment_status' => 'Paid',
            'order_status' => 'selesai',
            'sales_type' => 'Online',
            'payment_method' => 'Midtrans',
        ])->storeItemSnapshots([
            ['name' => 'Kue Coklat', 'price' => 250000, 'qty' => 1],
        ]);

        $response = $this->actingAs($admin)->get(route('admin.dashboard'));

        $response->assertStatus(200);
        $response->assertSee('Dashboard');
        $response->assertSee('Penjualan Mingguan');
        $response->assertSee('Rp 250.000');
        $response->assertSee('Budi Santoso');
        $response->assertSee('ORD-DASH-001');
        // Ensure dummy 2017 tickets are gone
    }

    public function test_invoice_renders_dynamic_store_settings(): void
    {
        $admin = Pengguna::factory()->create(['role' => 'admin']);
        PengaturanToko::set('store_name', 'Zyh Corner Official', 'Nama Toko');
        PengaturanToko::set('store_phone', '081299998888', 'No Toko');
        PengaturanToko::set('store_email', 'toko@zyhcorner.test', 'Email Toko');

        $order = Pesanan::create([
            'order_number' => 'ORD-INV-999',
            'customer_name' => 'Siti Aisyah',
            'total' => 100000,
            'payment_status' => 'Paid',
            'order_status' => 'selesai',
            'sales_type' => 'Online',
        ]);
        $order->storeItemSnapshots([['name' => 'Dessert Box', 'price' => 100000, 'qty' => 1]]);

        $response = $this->actingAs($admin)->get(route('orders.invoice', $order->id));

        $response->assertStatus(200);
        $response->assertSee('Zyh Corner Official');
        $response->assertSee('081299998888');
        $response->assertSee('toko@zyhcorner.test');
        $response->assertDontSee('+62 812-3456-7890');
    }
}
