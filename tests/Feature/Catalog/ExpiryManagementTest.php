<?php

namespace Tests\Feature\Catalog;

use App\Models\ProdukKadaluarsa;
use App\Models\User;
use App\Models\Produk;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\DataProvider;

class ExpiryManagementTest extends CatalogTestCase
{
    public static function expiryBoundaries(): array
    {
        return [
            'yesterday showcase' => ['showcase', '2026-08-14', true],
            'today showcase compatibility' => ['showcase', '2026-08-15', true],
            'tomorrow showcase' => ['showcase', '2026-08-16', false],
            'today legacy showcase compatibility' => [null, '2026-08-15', true],
            'custom does not expire via showcase sync' => ['kustom', '2026-08-14', false],
            'no expiry date' => ['showcase', null, false],
        ];
    }

    #[DataProvider('expiryBoundaries')]
    public function test_public_shop_sync_observes_existing_date_and_product_type_boundaries(?string $type, ?string $date, bool $expires): void
    {
        $product = $this->product(['jenis_produk' => $type, 'tanggal_expired' => $date, 'status_produk' => '6']);
        $this->get(route('shop'))->assertOk();
        $this->assertSame($expires ? '0' : '6', $product->fresh()->status_produk);
        if ($expires) {
            $this->assertDatabaseHas('produk_kadaluarsas', ['id_produk' => $product->id_produk, 'tanggal_expired' => $date, 'jumlah_stok' => '6', 'status_tindakan' => 'Perlu Tindakan']);
        } else {
            $this->assertDatabaseCount('produk_kadaluarsas', 0);
        }
    }

    public static function stockCompatibility(): array
    {
        return [['10', '10'], ['10 Pcs', '10'], ['Tersedia', '99'], ['0', null], ['Habis', null]];
    }

    #[DataProvider('stockCompatibility')]
    public function test_expiry_archives_legacy_stock_representation_once(string $stock, ?string $archived): void
    {
        $this->admin();
        $product = $this->product(['status_produk' => $stock, 'tanggal_expired' => '2026-08-14']);
        $this->get(route('products.expired.index'))->assertOk();
        $this->get(route('products.expired.index'))->assertOk();
        if ($archived === null) {
            $this->assertDatabaseCount('produk_kadaluarsas', 0);
        } else {
            $this->assertDatabaseCount('produk_kadaluarsas', 1);
            $this->assertDatabaseHas('produk_kadaluarsas', ['id_produk' => $product->id_produk, 'jumlah_stok' => $archived]);
            $this->assertSame('0', $product->fresh()->status_produk);
        }
    }

    public function test_command_syncs_expired_stock_and_repeated_sync_is_idempotent(): void
    {
        $product = $this->product(['status_produk' => '6', 'tanggal_expired' => '2026-08-14']);
        $this->artisan('products:sync-expired')->expectsOutput('Sinkronisasi produk kadaluarsa selesai.')->assertExitCode(0);
        $this->artisan('products:sync-expired')->assertExitCode(0);
        $this->assertSame('0', $product->fresh()->status_produk);
        $this->assertDatabaseCount('produk_kadaluarsas', 1);
        $this->assertDatabaseHas('produk_kadaluarsas', ['id_produk' => $product->id_produk, 'jumlah_stok' => '6']);
    }

    public function test_expiry_sync_uses_store_day_even_when_process_timezone_is_utc(): void
    {
        config(['app.timezone' => 'Asia/Jakarta']);
        $this->travelTo(\Carbon\Carbon::parse('2026-08-14 17:00:00 UTC'));
        $product = $this->product(['tanggal_expired' => '2026-08-15']);
        $this->get(route('shop'))->assertOk();
        $this->assertSame('0', $product->fresh()->status_produk);
        $this->assertDatabaseHas('produk_kadaluarsas', ['id_produk' => $product->id_produk, 'jumlah_stok' => '8']);
    }

    public function test_expiry_sync_rechecks_fresh_product_after_candidate_selection(): void
    {
        $product = $this->product(['tanggal_expired' => '2026-08-14']);
        $restocked = false;
        DB::listen(function ($query) use ($product, &$restocked) {
            if (!$restocked && str_starts_with(strtolower($query->sql), 'select')
                && str_contains($query->sql, 'produks') && str_contains($query->sql, 'tanggal_expired')) {
                $restocked = true;
                DB::table('produks')->where('id_produk', $product->id_produk)->update([
                    'tanggal_expired' => '2026-08-16', 'status_produk' => '15',
                ]);
            }
        });
        Produk::checkAndEmptyExpiredProducts();
        $this->assertTrue($restocked);
        $this->assertSame('15', $product->fresh()->status_produk);
        $this->assertSame('2026-08-16', $product->fresh()->tanggal_expired);
        $this->assertDatabaseCount('produk_kadaluarsas', 0);
    }

    public function test_expiry_archive_failure_preserves_stock_and_allows_retry(): void
    {
        $product = $this->product(['tanggal_expired' => '2026-08-14']);
        $second = $this->product(['tanggal_expired' => '2026-08-14']);
        ProdukKadaluarsa::creating(static function ($record) use ($second) {
            if ($record->id_produk === $second->id_produk) {
                throw new \RuntimeException('Archive unavailable');
            }
        });
        try {
            Produk::checkAndEmptyExpiredProducts();
            $this->fail('Archive failure should be reported.');
        } catch (\RuntimeException $exception) {
            $this->assertSame('Archive unavailable', $exception->getMessage());
        } finally {
            ProdukKadaluarsa::flushEventListeners();
        }
        $this->assertSame('8', $product->fresh()->status_produk);
        $this->assertSame('8', $second->fresh()->status_produk);
        $this->assertDatabaseCount('produk_kadaluarsas', 0);
        $this->assertFalse(Cache::has('produk_expired_sync_lock'));
        Produk::checkAndEmptyExpiredProducts();
        $this->assertSame('0', $product->fresh()->status_produk);
        $this->assertDatabaseCount('produk_kadaluarsas', 2);
    }

    public function test_restocking_expired_batch_requires_future_date_and_preserves_archive(): void
    {
        $this->admin();
        $product = $this->product(['status_produk' => '10 Pcs', 'tanggal_expired' => '2026-08-14']);
        $this->get(route('products.expired.index'))->assertOk();
        $first = ProdukKadaluarsa::sole();
        $this->postJson(route('pos.add-stock', $product->id_produk), ['additional_stock' => 15])
            ->assertUnprocessable()->assertJsonValidationErrors('tanggal_expired');
        $this->assertSame('0', $product->fresh()->status_produk);
        $this->putJson(route('products.update', $product), $this->productInput(['status_produk' => '15 Pcs', 'tanggal_expired' => '2026-08-14']))
            ->assertUnprocessable()->assertJsonValidationErrors('tanggal_expired');
        $this->put(route('products.update', $product), $this->productInput(['status_produk' => '15', 'tanggal_expired' => '2026-08-16']))
            ->assertRedirect(route('products.index'))->assertSessionHasNoErrors();
        $this->get(route('products.expired.index'))->assertOk();
        $this->assertDatabaseCount('produk_kadaluarsas', 1);
        $this->assertDatabaseHas('produk_kadaluarsas', ['id_expired' => $first->id_expired, 'jumlah_stok' => '10']);
        $this->assertSame('15', $product->fresh()->status_produk);
        $this->assertSame('2026-08-16', $product->fresh()->tanggal_expired);
    }

    public function test_admin_updates_action_and_notes_and_filters_expiry_dataset(): void
    {
        $this->admin();
        $product = $this->product(['nama_produk' => 'Expired Brioche', 'tanggal_expired' => '2026-08-14']);
        $this->get(route('products.expired.index'))->assertOk()->assertSee('Expired Brioche');
        $record = ProdukKadaluarsa::sole();
        $this->put(route('products.expired.update', $record), ['status_tindakan' => 'Dimusnahkan', 'catatan' => 'Destroyed by warehouse'])
            ->assertRedirect(route('products.expired.index'));
        $this->assertDatabaseHas('produk_kadaluarsas', ['id_expired' => $record->id_expired, 'status_tindakan' => 'Dimusnahkan', 'catatan' => 'Destroyed by warehouse']);
        $this->get(route('products.expired.index', ['search' => 'Brioche', 'status' => 'Dimusnahkan']))->assertOk()->assertSee('Expired Brioche');
        $this->get(route('products.expired.index', ['status' => 'Perlu Tindakan']))->assertOk()->assertDontSee('Expired Brioche');
        $this->putJson(route('products.expired.update', $record), ['status_tindakan' => 'unknown'])->assertUnprocessable();
        $this->assertSame('Dimusnahkan', $record->fresh()->status_tindakan);
        $this->assertSame('0', $product->fresh()->status_produk);
    }

    public function test_bulk_delete_removes_only_expiry_records_not_products_and_rejects_invalid_selection(): void
    {
        $this->admin();
        $this->product(['nama_produk' => 'Expired First', 'tanggal_expired' => '2026-08-14']);
        $this->product(['nama_produk' => 'Expired Second', 'tanggal_expired' => '2026-08-14']);
        $this->get(route('products.expired.index'))->assertOk();
        $records = ProdukKadaluarsa::orderBy('id_expired')->get();
        $this->postJson(route('products.expired.bulk-delete'), ['ids' => []])->assertUnprocessable();
        $this->postJson(route('products.expired.bulk-delete'), ['ids' => [$records[0]->id_expired, 999999]])->assertUnprocessable();
        $this->assertDatabaseCount('produk_kadaluarsas', 2);
        $this->post(route('products.expired.bulk-delete'), ['ids' => [$records[0]->id_expired]])->assertRedirect(route('products.expired.index'));
        $this->assertDatabaseMissing('produk_kadaluarsas', ['id_expired' => $records[0]->id_expired]);
        $this->assertDatabaseHas('produk_kadaluarsas', ['id_expired' => $records[1]->id_expired]);
        $this->delete(route('products.expired.destroy', $records[1]))->assertRedirect(route('products.expired.index'));
        $this->assertDatabaseCount('produk_kadaluarsas', 0);
        $this->assertDatabaseCount('produks', 2);
    }

    public function test_cashier_can_read_but_not_mutate_expiry_record(): void
    {
        $this->product(['tanggal_expired' => '2026-08-14']);
        $this->actingAs(User::factory()->create(['role' => 'kasir']));
        $this->get(route('products.expired.index'))->assertOk()->assertSee('Butter Croissant');
        $record = ProdukKadaluarsa::sole();
        $this->putJson(route('products.expired.update', $record), ['status_tindakan' => 'Dimusnahkan'])->assertForbidden();
        $this->deleteJson(route('products.expired.destroy', $record))->assertForbidden();
        $this->assertDatabaseHas('produk_kadaluarsas', ['id_expired' => $record->id_expired, 'status_tindakan' => 'Perlu Tindakan']);
    }
}
