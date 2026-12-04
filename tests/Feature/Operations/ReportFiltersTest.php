<?php

namespace Tests\Feature\Operations;

use App\Models\Pesanan;
use App\Models\Retur;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ReportFiltersTest extends TestCase
{
    use RefreshDatabase;

    private function sale(string $number, array $attributes = []): Pesanan
    {
        $items = \Illuminate\Support\Arr::pull($attributes, 'items', [['name' => 'Snapshot cake', 'price' => 90000, 'original_price' => 100000, 'qty' => 1]]);
        $sale = Pesanan::create(array_replace([
            'order_number' => $number,
            'customer_name' => 'Matching buyer',
            'email_pembeli' => 'matching@example.test',
            'jenis_penjualan' => 'Online',
            'payment_status' => 'Paid',
            'order_status' => 'selesai',
            'total' => 110000,
            'shipping_cost' => 20000,
            'created_at' => '2026-11-25 12:00:00',
        ], $attributes));
        $sale->forceFill(['created_at' => $attributes['created_at'] ?? '2026-11-25 12:00:00'])->save();
        $sale->storeItemSnapshots($items);

        return $sale;
    }

    public function test_combined_report_filters_include_both_date_boundaries_and_reconcile_totals(): void
    {
        $this->actingAs(User::factory()->create(['role' => 'admin']));
        $start = $this->sale('START', ['created_at' => '2026-11-24 00:00:00']);
        $end = $this->sale('END', ['created_at' => '2026-11-25 23:59:59']);
        $this->sale('BEFORE', ['created_at' => '2026-11-23 23:59:59']);
        $this->sale('AFTER', ['created_at' => '2026-11-26 00:00:00']);
        $this->sale('OFFLINE', ['jenis_penjualan' => 'Offline']);
        $this->sale('PENDING', ['payment_status' => 'Pending']);
        $this->sale('UNFINISHED', ['order_status' => 'dikemas']);
        $this->sale('OTHER-BUYER', ['customer_name' => 'Excluded', 'email_pembeli' => 'excluded@example.test']);
        $this->sale('NO-DISCOUNT', ['items' => [['name' => 'Regular cake', 'price' => 100000, 'original_price' => 100000, 'qty' => 1]]]);
        $filters = ['start_date' => '2026-11-24', 'end_date' => '2026-11-25', 'jenis_penjualan' => 'Online', 'payment_status' => 'Paid', 'search' => ' Matching buyer ', 'has_discount' => 'Yes'];
        $report = $this->get(route('all-sales.report', $filters))->assertOk();
        $this->assertEqualsCanonicalizing([$start->id, $end->id], $report->viewData('sales')->modelKeys());
        $this->assertEquals(2, $report->viewData('totalTransaksi'));
        $this->assertEquals(240000, $report->viewData('totalPemasukkanAsli'));
        $this->assertEquals(20000, $report->viewData('totalPotonganDiskon'));
        $this->assertEquals(220000, $report->viewData('totalPemasukkanSetelahDiskon'));
        $data = $this->getJson(route('export.all-sales', $filters))->assertOk()->assertJsonPath('success', true)->json('data');
        $rows = array_map(fn ($line) => explode("\t", $line), explode("\n", $data));
        $salesRows = array_values(array_filter($rows, fn ($row) => in_array($row[0], ['START', 'END'], true)));
        $this->assertCount(2, $salesRows);
        foreach ($salesRows as $row) {
            $this->assertCount(9, $row);
            $this->assertSame('Ya (Promo Diskon)', $row[7]);
            $this->assertSame('Rp 110.000', $row[8]);
        }
        foreach (['BEFORE', 'AFTER', 'OFFLINE', 'PENDING', 'UNFINISHED', 'OTHER-BUYER', 'NO-DISCOUNT'] as $excluded) {
            $this->assertStringNotContainsString($excluded, $data);
        }
        $this->assertStringContainsString("Total Pemasukkan Asli (Bruto)\tRp 240.000", $data);
        $this->assertStringContainsString("Total Potongan Diskon\tRp 20.000", $data);
    }

    public function test_today_preset_overrides_explicit_dates_and_no_discount_selects_regular_sales(): void
    {
        $this->travelTo(\Illuminate\Support\Carbon::parse('2026-11-25 12:00:00'));
        $regular = $this->sale('TODAY-REGULAR', ['jenis_penjualan' => 'Offline', 'items' => [['name' => 'Regular', 'price' => 110000, 'qty' => 1]]]);
        $this->sale('TODAY-DISCOUNT');
        $this->sale('YESTERDAY', ['created_at' => '2026-11-24 23:59:59']);
        $report = $this->actingAs(User::factory()->create(['role' => 'admin']))->get(route('all-sales.report', ['preset' => 'today', 'start_date' => '2020-01-01', 'end_date' => '2020-01-02', 'has_discount' => 'No']))->assertOk();
        $this->assertSame([$regular->id], $report->viewData('sales')->modelKeys());
        $this->assertSame('2026-11-25', $report->viewData('startDate'));
        $this->assertSame('2026-11-25', $report->viewData('endDate'));
        $this->assertEquals(0, $report->viewData('totalPotonganDiskon'));
    }

    public function test_raw_tsv_sanitizes_formula_and_embedded_row_delimiters(): void
    {
        $this->sale('TSV-ROW', ['customer_name' => " \t=SUM(1)\nInjected", 'email_pembeli' => 'buyer@example.test']);
        $data = $this->actingAs(User::factory()->create(['role' => 'admin']))->get(route('export.all-sales', ['format' => 'raw']))->assertOk()->assertJsonPath('success', true)->json('data');
        $rows = array_map(fn ($line) => explode("\t", $line), explode("\n", $data));
        $row = array_values(array_filter($rows, fn ($row) => $row[0] === 'TSV-ROW'));
        $this->assertCount(1, $row);
        $this->assertCount(9, $row[0]);
        $this->assertSame("'  =SUM(1) Injected", $row[0][3]);
    }

    public function test_return_csv_preserves_columns_and_escapes_formula_and_multiline_reason(): void
    {
        $reason = "Kemasan; \"rusak\"\n日本";
        $return = Retur::create(['order_id' => 'RETURN-CSV', 'return_date' => '2026-11-25', 'customer_name' => ' =SUM(1)', 'product_name' => 'Deleted product snapshot', 'reason' => $reason, 'status' => 'New']);
        $content = $this->actingAs(User::factory()->create(['role' => 'admin']))->get(route('export.returs'))->assertOk()->streamedContent();
        $stream = fopen('php://temp', 'w+');
        fwrite($stream, $content);
        rewind($stream);
        fgets($stream);
        $header = fgetcsv($stream, separator: ';', escape: '');
        $row = fgetcsv($stream, separator: ';', escape: '');
        $this->assertCount(7, $header);
        $this->assertSame((string) $return->id, $row[0]);
        $this->assertSame('RETURN-CSV', $row[1]);
        $this->assertSame("' =SUM(1)", $row[3]);
        $this->assertSame('Deleted product snapshot', $row[4]);
        $this->assertSame($reason, $row[5]);
        $this->assertSame('New', $row[6]);
        $this->assertFalse(fgetcsv($stream, separator: ';', escape: ''));
        fclose($stream);
    }
}
