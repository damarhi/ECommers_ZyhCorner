<?php

namespace Tests\Feature\Commerce;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use PHPUnit\Framework\Attributes\DataProvider;
use RuntimeException;
use Tests\TestCase;

class DetailPesananMigrationTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        foreach ([
            '2026_04_18_170459_create_produks_table.php',
            '2026_04_18_170617_create_pesanans_table.php',
            '2026_04_25_185650_add_columns_to_pesanans_table.php',
            '2026_06_24_172529_add_items_to_pesanans_table.php',
            '2026_12_04_000001_create_detail_pesanan_table.php',
        ] as $file) {
            (require database_path('migrations/'.$file))->up();
        }
    }

    public function test_backfill_preserves_historical_values_order_and_orphaned_items_after_dropping_json(): void
    {
        $productId = DB::table('produks')->insertGetId([
            'nama_produk' => 'Current catalog cake', 'harga' => 95000, 'status_produk' => '5',
        ], 'id_produk');
        $orderId = $this->legacyOrder('LEGACY-SNAPSHOTS', json_encode([
            [
                'id_produk' => (string) $productId, 'nama_produk' => 'Historical tart', 'quantity' => '2',
                'price' => '25000.50', 'original_price' => 30000, 'custom_text' => 'Selamat ulang tahun!',
                'img' => 'http://localhost/storage/historical.png',
            ],
            ['id' => $productId + 1, 'name' => 'Deleted Choux', 'qty' => 1, 'price' => 12000, 'image' => 'pastries/choux.png'],
            ['name' => 'Walk-in Cake', 'qty' => 1, 'price' => 9000],
        ], JSON_THROW_ON_ERROR));
        $emptyId = $this->legacyOrder('LEGACY-EMPTY', '[]');
        $nullId = $this->legacyOrder('LEGACY-NULL', null);

        $backfill = require database_path('migrations/2026_12_04_000002_backfill_detail_pesanan.php');
        $backfill->up();
        $backfill->up();
        (require database_path('migrations/2026_12_04_000003_drop_items_from_pesanans_table.php'))->up();

        $this->assertFalse(Schema::hasColumn('pesanans', 'items'));
        $items = DB::table('detail_pesanan')->where('pesanan_id', $orderId)->orderBy('urutan')->get()->map(static fn ($detail) => [
            'id' => $detail->id_produk === null ? null : (int) $detail->id_produk,
            'name' => $detail->nama_produk,
            'qty' => (int) $detail->jumlah,
            'price' => (float) $detail->harga_satuan,
            'original_price' => $detail->harga_asli === null ? null : (float) $detail->harga_asli,
            'subtotal' => $detail->jumlah * (float) $detail->harga_satuan,
            'custom_text' => $detail->teks_kustom,
            'image' => $detail->gambar_produk,
        ])->all();
        $this->assertSame(['Historical tart', 'Deleted Choux', 'Walk-in Cake'], array_column($items, 'name'));
        $this->assertSame([2, 1, 1], array_column($items, 'qty'));
        $this->assertSame([25000.5, 12000.0, 9000.0], array_column($items, 'price'));
        $this->assertSame([30000.0, null, null], array_column($items, 'original_price'));
        $this->assertSame([50001.0, 12000.0, 9000.0], array_column($items, 'subtotal'));
        $this->assertSame([(int) $productId, null, null], array_column($items, 'id'));
        $this->assertSame(['Selamat ulang tahun!', null, null], array_column($items, 'custom_text'));
        $this->assertSame(['http://localhost/storage/historical.png', 'pastries/choux.png', null], array_column($items, 'image'));
        $this->assertDatabaseMissing('detail_pesanan', ['pesanan_id' => $emptyId]);
        $this->assertDatabaseMissing('detail_pesanan', ['pesanan_id' => $nullId]);
    }

    public static function invalidLegacyItems(): array
    {
        return [
            'malformed JSON' => ['not JSON'],
            'numeric-key object is not a list' => ['{"0":{"name":"Not a list","price":100,"qty":1}}'],
            'conflicting aliases' => ['[{"name":"One cake","nama_produk":"Another cake","price":100,"qty":1}]'],
        ];
    }

    #[DataProvider('invalidLegacyItems')]
    public function test_invalid_legacy_items_abort_backfill_without_losing_source_data(string $items): void
    {
        $validOrderId = $this->legacyOrder('LEGACY-VALID', '[{"name":"Valid cake","price":100,"qty":1}]');
        $invalidOrderId = $this->legacyOrder('LEGACY-INVALID', $items);
        $backfill = require database_path('migrations/2026_12_04_000002_backfill_detail_pesanan.php');

        try {
            $backfill->up();
            $this->fail('Invalid legacy items did not abort the backfill.');
        } catch (RuntimeException $error) {
            $this->assertStringContainsString("Cannot migrate order {$invalidOrderId}:", $error->getMessage());
        }

        $this->assertDatabaseHas('pesanans', ['id' => $invalidOrderId, 'items' => $items]);
        $this->assertDatabaseMissing('detail_pesanan', ['pesanan_id' => $validOrderId]);
    }

    private function legacyOrder(string $number, ?string $items): int
    {
        return DB::table('pesanans')->insertGetId([
            'order_number' => $number, 'customer_name' => 'Legacy buyer', 'total' => 71001, 'items' => $items,
        ]);
    }
}
