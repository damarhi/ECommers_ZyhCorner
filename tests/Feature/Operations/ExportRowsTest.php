<?php

namespace Tests\Feature\Operations;

use App\Models\Pelanggan;
use App\Models\Pesanan;
use App\Models\Produk;
use App\Models\Pengguna;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ExportRowsTest extends TestCase
{
    use RefreshDatabase;

    private function rows(string $content): array
    {
        $file = fopen('php://temp', 'w+');
        fwrite($file, $content);
        rewind($file);
        fgets($file); // UTF-8 BOM and Excel delimiter declaration.
        $rows = [];
        while (($row = fgetcsv($file, separator: ';', escape: '')) !== false) {
            $rows[] = $row;
        }
        fclose($file);
        return $rows;
    }

    public function test_customer_export_round_trips_unicode_delimiters_quotes_and_newlines(): void
    {
        $name = "日本; \"Kue\"\nBuyer";
        Pelanggan::create(['name' => $name, 'contact' => '+628123456789', 'location' => 'Pekanbaru', 'status' => 'Active', 'orders_count' => 2, 'spent' => 45000]);
        $response = $this->actingAs(Pengguna::factory()->create(['role' => 'admin']))->get(route('export.customers'))->assertOk();
        $rows = $this->rows($response->streamedContent());
        $this->assertCount(2, $rows);
        $this->assertSame($name, $rows[1][1]);
        $this->assertSame("'-", $rows[1][2]);
        $this->assertSame("'+628123456789", $rows[1][3]);
        $this->assertSame('Rp 45.000', $rows[1][6]);
    }

    public function test_order_export_excludes_offline_and_preserves_snapshot_total(): void
    {
        foreach (['Online' => 'INCLUDED', 'Offline' => 'EXCLUDED'] as $channel => $number) {
            Pesanan::create(['order_number' => $number, 'customer_name' => 'Buyer', 'sales_type' => $channel, 'payment_status' => 'Paid', 'order_status' => 'selesai', 'total' => 123456]);
        }
        $response = $this->actingAs(Pengguna::factory()->create(['role' => 'admin']))->get(route('export.orders'))->assertOk();
        $rows = $this->rows($response->streamedContent());
        $this->assertCount(2, $rows);
        $this->assertSame('INCLUDED', $rows[1][0]);
        $this->assertSame('Rp 123.456', $rows[1][6]);
    }

    public function test_product_export_filters_out_other_product_kind(): void
    {
        foreach (['showcase' => 'Ready cake', 'kustom' => 'Consultation cake'] as $kind => $name) {
            Produk::create(['product_name' => $name, 'product_type' => $kind, 'price' => 50000, 'product_status' => '5']);
        }
        $response = $this->actingAs(Pengguna::factory()->create(['role' => 'admin']))->get(route('export.products', ['type' => 'showcase']))->assertOk();
        $content = $response->streamedContent();
        $this->assertStringContainsString('Ready cake', $content);
        $this->assertStringNotContainsString('Consultation cake', $content);
    }

    public function test_cashier_cannot_download_owner_sales_or_customer_exports(): void
    {
        $this->actingAs($this->createStaff(['role' => 'kasir']));
        $this->getJson(route('export.all-sales'))->assertForbidden();
        $this->getJson(route('export.customers'))->assertForbidden();
    }
}
