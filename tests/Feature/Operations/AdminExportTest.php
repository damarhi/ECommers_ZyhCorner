<?php

namespace Tests\Feature\Operations;

use App\Models\Pengguna;
use App\Models\Pesanan;
use App\Models\Produk;
use App\Models\Pelanggan;
use App\Models\Retur;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AdminExportTest extends TestCase
{
    use RefreshDatabase;

    protected $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->admin = Pengguna::factory()->create([
            'role' => 'admin',
        ]);
    }

    public function test_admin_can_export_all_sales_csv()
    {
        Pesanan::create([
            'order_number' => 'ORD-TEST-001',
            'customer_name' => 'John Doe',
            'buyer_email' => 'john@example.com',
            'payment_status' => 'Paid',
            'order_status' => 'selesai',
            'sales_type' => 'Online',
            'total' => 150000,
        ]);

        $response = $this->actingAs($this->admin)->get(route('export.all-sales'));

        $response->assertStatus(200);
        $response->assertHeader('Content-Type', 'application/vnd.ms-excel');
    }

    public function test_admin_can_export_filtered_sales_csv()
    {
        Pesanan::create([
            'order_number' => 'ORD-MATCH-001',
            'customer_name' => 'Matching Pelanggan',
            'buyer_email' => 'match@example.com',
            'payment_status' => 'Paid',
            'order_status' => 'selesai',
            'sales_type' => 'Online',
            'created_at' => now(),
            'total' => 300000,
        ]);

        Pesanan::create([
            'order_number' => 'ORD-EXCLUDE-999',
            'customer_name' => 'Excluded Pelanggan',
            'buyer_email' => 'exclude@example.com',
            'payment_status' => 'Pending',
            'order_status' => 'selesai',
            'sales_type' => 'Online',
            'created_at' => now()->subYear(),
            'total' => 50000,
        ]);

        $response = $this->actingAs($this->admin)->get(route('export.all-sales', [
            'preset' => 'today',
            'payment_status' => 'Paid',
            'jenis_penjualan' => 'Online',
            'search' => 'Matching'
        ]));

        $response->assertStatus(200);
        $response->assertHeader('Content-Type', 'application/vnd.ms-excel');
        $content = $response->getContent();
        $this->assertStringContainsString('ORD-MATCH-001', $content);
        $this->assertStringNotContainsString('ORD-EXCLUDE-999', $content);
    }

    public function test_admin_can_export_orders_csv()
    {
        Pesanan::create([
            'order_number' => 'ORD-ONLINE-001',
            'customer_name' => 'Jane Doe',
            'buyer_email' => 'jane@example.com',
            'payment_status' => 'Paid',
            'order_status' => 'dikemas',
            'sales_type' => 'Online',
            'total' => 200000,
        ]);

        $response = $this->actingAs($this->admin)->get(route('export.orders'));

        $response->assertStatus(200);
        $response->assertHeader('Content-Type', 'text/csv; charset=UTF-8');
        $this->assertStringContainsString('ORD-ONLINE-001', $response->streamedContent());
    }

    public function test_admin_can_export_products_showcase_csv()
    {
        Produk::create([
            'product_name' => 'Kue Bolu Keju',
            'price' => 50000,
            'product_type' => 'showcase',
            'product_status' => 'Tersedia',
        ]);

        $response = $this->actingAs($this->admin)->get(route('export.products', ['type' => 'showcase']));

        $response->assertStatus(200);
        $response->assertHeader('Content-Type', 'text/csv; charset=UTF-8');
        $this->assertStringContainsString('Kue Bolu Keju', $response->streamedContent());
    }

    public function test_admin_can_export_products_kustom_csv()
    {
        Produk::create([
            'product_name' => 'Kue Ulang Tahun Custom',
            'price' => 100000,
            'max_price' => 250000,
            'product_type' => 'kustom',
            'product_status' => 'Tersedia',
        ]);

        $response = $this->actingAs($this->admin)->get(route('export.products', ['type' => 'kustom']));

        $response->assertStatus(200);
        $response->assertHeader('Content-Type', 'text/csv; charset=UTF-8');
        $this->assertStringContainsString('Kue Ulang Tahun Custom', $response->streamedContent());
    }

    public function test_admin_can_export_customers_csv()
    {
        Pelanggan::create([
            'name' => 'Budi Santoso',
            'email' => 'budi@example.com',
            'status' => 'Active',
        ]);

        $response = $this->actingAs($this->admin)->get(route('export.customers'));

        $response->assertStatus(200);
        $response->assertHeader('Content-Type', 'text/csv; charset=UTF-8');
        $this->assertStringContainsString('Budi Santoso', $response->streamedContent());
    }

    public function test_admin_can_export_returs_csv()
    {
        Retur::create([
            'order_id' => 'ORD-RETUR-01',
            'return_date' => '2026-07-30',
            'customer_name' => 'Siti Nurhaliza',
            'product_name' => 'Kue Brownies',
            'reason' => 'Kemasan Rusak',
            'status' => 'New',
        ]);

        $response = $this->actingAs($this->admin)->get(route('export.returs'));

        $response->assertStatus(200);
        $response->assertHeader('Content-Type', 'text/csv; charset=UTF-8');
        $this->assertStringContainsString('ORD-RETUR-01', $response->streamedContent());
    }
}
