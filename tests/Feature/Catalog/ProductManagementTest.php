<?php

namespace Tests\Feature\Catalog;

use App\Models\Produk;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Filesystem\FilesystemAdapter;
use PHPUnit\Framework\Attributes\DataProvider;

class ProductManagementTest extends CatalogTestCase
{
    public function test_admin_creates_signature_and_custom_text_product_visible_to_shoppers(): void
    {
        $this->admin();
        $category = $this->category();
        $this->post(route('products.store'), $this->productInput([
            'id_kategori' => $category->id_kategori, 'is_signature' => 1, 'bisa_custom_teks' => 1,
            'tanggal_expired' => '2026-08-20', 'harga_max' => 75000,
        ]))->assertRedirect(route('products.index'))->assertSessionHasNoErrors();
        $product = Produk::sole();
        $this->assertDatabaseHas('produks', [
            'id_produk' => $product->id_produk, 'id_kategori' => $category->id_kategori,
            'is_signature' => 1, 'bisa_custom_teks' => 1, 'harga_max' => null, 'tanggal_expired' => '2026-08-20',
        ]);
        $this->get(route('product.detail', $product))->assertOk()->assertSee('Butter Croissant')->assertSee('Zyh Signature');
    }

    public function test_custom_product_has_price_range_no_expiry_and_can_be_converted_to_showcase(): void
    {
        $this->admin();
        $this->post(route('products.store'), $this->productInput([
            'nama_produk' => 'Custom Cupcake', 'jenis_produk' => 'kustom', 'harga' => 20000,
            'harga_max' => 75000, 'tanggal_expired' => '2026-08-20', 'status_produk' => 'Berdasarkan Pesanan',
        ]))->assertRedirect(route('products.custom'));
        $product = Produk::sole();
        $this->assertNull($product->tanggal_expired);
        $this->get(route('products.custom'))->assertOk()->assertSee('Rp. 20.000 - Rp. 75.000');
        $this->put(route('products.update', $product), $this->productInput([
            'nama_produk' => 'Ready Cupcake', 'harga_max' => 75000, 'tanggal_expired' => '2026-08-21',
            'is_signature' => 1,
        ]))->assertRedirect(route('products.index'));
        $this->assertDatabaseHas('produks', ['id_produk' => $product->id_produk, 'nama_produk' => 'Ready Cupcake', 'jenis_produk' => 'showcase', 'harga_max' => null, 'is_signature' => 1, 'tanggal_expired' => '2026-08-21']);
        $this->get(route('products.custom'))->assertDontSee('Ready Cupcake');
        $this->get(route('products.index'))->assertSee('Ready Cupcake');
    }

    public function test_update_can_clear_flags_and_convert_showcase_to_custom(): void
    {
        $this->admin();
        $product = $this->product(['is_signature' => true, 'bisa_custom_teks' => true, 'tanggal_expired' => '2026-08-20']);
        $this->put(route('products.update', $product), $this->productInput(['jenis_produk' => 'kustom', 'harga_max' => 80000]))
            ->assertRedirect(route('products.custom'));
        $this->assertDatabaseHas('produks', ['id_produk' => $product->id_produk, 'jenis_produk' => 'kustom', 'is_signature' => 0, 'bisa_custom_teks' => 0, 'tanggal_expired' => null, 'harga_max' => 80000]);
    }

    public function test_four_photos_are_stored_replaced_individually_and_deleted_with_product(): void
    {
        $this->admin();
        $photos = [];
        foreach (range(1, 4) as $number) {
            $photos['foto_' . $number] = UploadedFile::fake()->image('photo-' . $number . '.jpg');
        }
        $this->post(route('products.store'), $this->productInput($photos))->assertRedirect(route('products.index'));
        $product = Produk::sole();
        $old = [];
        foreach (array_keys($photos) as $field) {
            $old[$field] = $product->$field;
            Storage::disk('public')->assertExists($old[$field]);
        }
        $this->put(route('products.update', $product), $this->productInput(['foto_2' => UploadedFile::fake()->image('replacement.png')]))
            ->assertRedirect(route('products.index'));
        $product->refresh();
        Storage::disk('public')->assertMissing($old['foto_2']);
        foreach (array_keys($photos) as $field) {
            Storage::disk('public')->assertExists($product->$field);
            if ($field !== 'foto_2') {
                $this->assertSame($old[$field], $product->$field);
            }
        }
        $this->delete(route('products.destroy', $product))->assertRedirect(route('products.index'));
        $this->assertDatabaseMissing('produks', ['id_produk' => $product->id_produk]);
        foreach (array_keys($photos) as $field) {
            Storage::disk('public')->assertMissing($product->$field);
        }
    }

    public static function productWrites(): array
    {
        return ['create' => [false], 'update' => [true]];
    }

    #[DataProvider('productWrites')]
    public function test_database_failure_rolls_back_product_and_cleans_new_photos(bool $update): void
    {
        $this->admin();
        Storage::disk('public')->put('products/original.jpg', 'original');
        $product = $update ? $this->product(['foto_1' => 'products/original.jpg']) : null;
        Produk::saved(static function () {
            throw new \RuntimeException('Product database failure');
        });
        try {
            $input = $this->productInput([
                'nama_produk' => 'Rejected photo change',
                'foto_1' => UploadedFile::fake()->image('replacement.jpg'),
                'foto_2' => UploadedFile::fake()->image('second.jpg'),
            ]);
            $response = $update
                ? $this->putJson(route('products.update', $product), $input)
                : $this->postJson(route('products.store'), $input);
            $response->assertServerError();
        } finally {
            Produk::flushEventListeners();
        }
        $this->assertDatabaseCount('produks', $update ? 1 : 0);
        $this->assertSame(['products/original.jpg'], Storage::disk('public')->allFiles('products'));
        if ($update) {
            $this->assertSame('products/original.jpg', $product->fresh()->foto_1);
            $this->assertSame('Butter Croissant', $product->fresh()->nama_produk);
        }
    }

    public static function failedPhotoWrites(): array
    {
        return ['create first' => [false, 1], 'create later' => [false, 2], 'update first' => [true, 1], 'update later' => [true, 2]];
    }

    #[DataProvider('failedPhotoWrites')]
    public function test_false_upload_result_rejects_product_write_and_cleans_earlier_uploads(bool $update, int $failedWrite): void
    {
        $this->admin();
        $disk = Storage::disk('public');
        $disk->put('products/original.jpg', 'original');
        $product = $update ? $this->product(['foto_1' => 'products/original.jpg']) : null;
        $writes = 0;
        $failingDisk = \Mockery::mock(FilesystemAdapter::class);
        $failingDisk->shouldReceive('putFileAs')->andReturnUsing(function (...$arguments) use ($disk, $failedWrite, &$writes) {
            if (++$writes === $failedWrite) {
                return false;
            }
            return $disk->putFileAs(...$arguments);
        });
        $failingDisk->shouldReceive('delete')->andReturnUsing(fn ($paths) => $disk->delete($paths));
        Storage::shouldReceive('disk')->with('public')->andReturn($failingDisk);
        $input = $this->productInput([
            'nama_produk' => 'Rejected photo change',
            'foto_1' => UploadedFile::fake()->image('replacement.jpg'),
            'foto_2' => UploadedFile::fake()->image('second.jpg'),
        ]);
        $response = $update
            ? $this->putJson(route('products.update', $product), $input)
            : $this->postJson(route('products.store'), $input);
        $response->assertServerError();
        $this->assertDatabaseCount('produks', $update ? 1 : 0);
        $this->assertSame(['products/original.jpg'], $disk->allFiles('products'));
        if ($update) {
            $this->assertSame('products/original.jpg', $product->fresh()->foto_1);
            $this->assertSame('Butter Croissant', $product->fresh()->nama_produk);
        }
    }

    public function test_original_photo_survives_until_product_write_commits_and_no_photo_edit_preserves_replacement(): void
    {
        $this->admin();
        $disk = Storage::disk('public');
        $disk->put('products/original.jpg', 'original');
        $product = $this->product(['foto_1' => 'products/original.jpg']);
        $observedSave = false;
        Produk::saved(function () use ($disk, &$observedSave) {
            $observedSave = true;
            $disk->assertExists('products/original.jpg');
        });
        try {
            $this->put(route('products.update', $product), $this->productInput(['foto_1' => UploadedFile::fake()->image('replacement.jpg')]))
                ->assertRedirect(route('products.index'))->assertSessionHasNoErrors();
        } finally {
            Produk::flushEventListeners();
        }
        $this->assertTrue($observedSave);
        $disk->assertMissing('products/original.jpg');
        $replacement = $product->fresh()->foto_1;
        $disk->assertExists($replacement);
        $this->put(route('products.update', $product), $this->productInput(['nama_produk' => 'Text only edit']))
            ->assertRedirect(route('products.index'))->assertSessionHasNoErrors();
        $this->assertSame($replacement, $product->fresh()->foto_1);
        $this->assertSame([$replacement], $disk->allFiles('products'));
    }

    public static function invalidProducts(): array
    {
        return [
            'missing name' => [['nama_produk' => null], 'nama_produk'],
            'long name' => [['nama_produk' => str_repeat('a', 256)], 'nama_produk'],
            'negative price' => [['harga' => -1], 'harga'],
            'fractional price' => [['harga' => 1.5], 'harga'],
            'nonnumeric price' => [['harga' => 'free'], 'harga'],
            'negative maximum' => [['harga_max' => -1], 'harga_max'],
            'unknown category' => [['id_kategori' => 999999], 'id_kategori'],
            'unknown type' => [['jenis_produk' => 'other'], 'jenis_produk'],
            'missing stock' => [['status_produk' => null], 'status_produk'],
            'missing date' => [['tanggal_expired' => null], 'tanggal_expired'],
            'invalid date' => [['tanggal_expired' => 'not-a-date'], 'tanggal_expired'],
            'invalid signature flag' => [['is_signature' => 'yes'], 'is_signature'],
            'invalid text flag' => [['bisa_custom_teks' => 'yes'], 'bisa_custom_teks'],
        ];
    }

    #[DataProvider('invalidProducts')]
    public function test_invalid_create_and_update_do_not_mutate_product(array $changes, string $field): void
    {
        $this->admin();
        $product = $this->product();
        $input = $this->productInput($changes);
        $this->postJson(route('products.store'), $input)->assertUnprocessable()->assertJsonValidationErrors($field);
        $this->putJson(route('products.update', $product), $input)->assertUnprocessable()->assertJsonValidationErrors($field);
        $this->assertDatabaseCount('produks', 1);
        $this->assertDatabaseHas('produks', ['id_produk' => $product->id_produk, 'nama_produk' => 'Butter Croissant', 'harga' => 50000, 'status_produk' => '8']);
    }

    public static function stockExpiryFeedbackCases(): array
    {
        $cases = [];
        foreach ([false, true] as $update) {
            foreach ([-1, 0, 1] as $day) {
                $cases[($update ? 'restock' : 'create') . ' / day ' . $day] = [$update, $day];
            }
        }
        return $cases;
    }

    #[DataProvider('stockExpiryFeedbackCases')]
    public function test_stock_expiry_feedback_retains_input_without_rejected_writes(bool $update, int $day): void
    {
        config(['app.timezone' => 'Asia/Jakarta']);
        $this->travelTo(\Carbon\Carbon::parse('2026-08-15 12:00:00', 'Asia/Jakarta'));
        $this->admin();
        $category = $this->category();
        $product = $update ? $this->product(['tanggal_expired' => '2026-08-14']) : null;
        $form = $update ? route('products.edit', $product) : route('products.create');
        $date = now(config('app.timezone'))->addDays($day)->toDateString();
        $input = $this->productInput([
            'nama_produk' => 'Expiry feedback cake', 'harga' => 33000, 'status_produk' => '10',
            'id_kategori' => $category->id_kategori, 'tanggal_expired' => $date,
            'foto_1' => UploadedFile::fake()->image('expiry.jpg'),
        ]);
        $this->from($form);
        $response = $update
            ? $this->put(route('products.update', $product), $input)
            : $this->post(route('products.store'), $input);
        if ($day > 0) {
            $response->assertRedirect(route('products.index'))->assertSessionHasNoErrors();
            $saved = $update ? $product->fresh() : Produk::sole();
            $this->assertSame('10', $saved->status_produk);
            $this->assertSame($date, $saved->tanggal_expired);
            Storage::disk('public')->assertExists($saved->foto_1);
            return;
        }
        $response->assertRedirect($form)->assertSessionHasErrors('tanggal_expired');
        $errors = session('errors');
        $this->assertDatabaseCount('produks', $update ? 1 : 0);
        $this->assertSame([], Storage::disk('public')->allFiles('products'));
        if ($update) {
            $this->assertSame('8', $product->fresh()->status_produk);
            $this->assertSame('Butter Croissant', $product->fresh()->nama_produk);
            $this->assertSame('2026-08-14', $product->fresh()->tanggal_expired);
        }
        $html = (string) $this->view('Admin.kelola_produk.products_form', [
            'produk' => $product ?? new Produk(), 'kategoris' => collect([$category]), 'errors' => $errors,
        ])->assertSee('Tanggal kedaluwarsa harus setelah hari ini.')
            ->assertSee('Pilih ulang foto');
        $dom = new \DOMDocument();
        @$dom->loadHTML($html);
        $xpath = new \DOMXPath($dom);
        foreach (['nama_produk' => 'Expiry feedback cake', 'harga' => '33000', 'status_produk' => '10', 'tanggal_expired' => $date] as $name => $value) {
            $this->assertSame($value, $xpath->query('//input[@name="' . $name . '"]')->item(0)->getAttribute('value'));
        }
        $this->assertSame((string) $category->id_kategori, $xpath->query('//select[@name="id_kategori"]/option[@selected]')->item(0)->getAttribute('value'));
        $dateInput = $xpath->query('//input[@name="tanggal_expired"]')->item(0);
        $this->assertSame('true', $dateInput->getAttribute('aria-invalid'));
        $this->assertStringContainsString('tanggal_expired_error', $dateInput->getAttribute('aria-describedby'));
        $this->assertSame(1, $xpath->query('//*[@id="tanggal_expired_error"]')->length);
    }

    public static function expiredStockDates(): array
    {
        return ['yesterday' => ['2026-08-14'], 'today' => ['2026-08-15']];
    }

    #[DataProvider('expiredStockDates')]
    public function test_expired_date_is_rejected_even_with_empty_stock(string $date): void
    {
        $this->admin();
        $this->postJson(route('products.store'), $this->productInput(['tanggal_expired' => $date]))
            ->assertUnprocessable()->assertJsonValidationErrors('tanggal_expired');
        $this->assertDatabaseCount('produks', 0);
        $this->postJson(route('products.store'), $this->productInput(['tanggal_expired' => $date, 'status_produk' => '0']))
            ->assertUnprocessable()->assertJsonValidationErrors('tanggal_expired');
        $this->assertDatabaseCount('produks', 0);
    }

    public static function expiredStockIncreases(): array
    {
        $cases = [];
        foreach (['yesterday' => '2026-08-14', 'today' => '2026-08-15'] as $label => $date) {
            foreach (['omitted' => [], 'cleared' => ['tanggal_expired' => null], 'old' => ['tanggal_expired' => '2026-08-14'], 'today' => ['tanggal_expired' => '2026-08-15']] as $replacement => $input) {
                $cases[$label . ' / ' . $replacement] = [$date, $input];
            }
        }
        return $cases;
    }

    #[DataProvider('expiredStockIncreases')]
    public function test_product_update_cannot_restock_expired_product_without_future_date(string $date, array $input): void
    {
        $this->admin();
        Storage::disk('public')->put('products/original.jpg', 'original');
        $product = $this->product(['tanggal_expired' => $date, 'foto_1' => 'products/original.jpg']);
        $payload = $this->productInput(array_merge([
            'nama_produk' => 'Rejected edit', 'status_produk' => '10 Pcs',
            'foto_1' => UploadedFile::fake()->image('replacement.jpg'),
        ], $input));
        if ($input === []) {
            unset($payload['tanggal_expired']);
        }
        $this->putJson(route('products.update', $product), $payload)
            ->assertUnprocessable()->assertJsonValidationErrors('tanggal_expired');
        $this->assertSame('8', $product->fresh()->status_produk);
        $this->assertSame($date, $product->fresh()->tanggal_expired);
        $this->assertSame('Butter Croissant', $product->fresh()->nama_produk);
        $this->assertSame(['products/original.jpg'], Storage::disk('public')->allFiles('products'));
        $this->assertDatabaseCount('produk_kadaluarsas', 0);
    }

    public function test_product_update_rejects_invalid_dates_for_unchanged_and_reduced_stock_and_allows_future_date(): void
    {
        $this->admin();
        $product = $this->product(['tanggal_expired' => '2026-08-14']);
        foreach (['8', '7'] as $stock) {
            foreach ([null, '2026-08-14', '2026-08-15'] as $date) {
                $this->putJson(route('products.update', $product), $this->productInput([
                    'nama_produk' => 'Rejected edit', 'status_produk' => $stock, 'tanggal_expired' => $date,
                ]))->assertUnprocessable()->assertJsonValidationErrors('tanggal_expired');
                $this->assertSame('Butter Croissant', $product->fresh()->nama_produk);
                $this->assertSame('2026-08-14', $product->fresh()->tanggal_expired);
            }
        }
        $this->assertSame('8', $product->fresh()->status_produk);
        $this->put(route('products.update', $product), $this->productInput(['status_produk' => '10 Pcs', 'tanggal_expired' => '2026-08-16']))
            ->assertRedirect(route('products.index'))->assertSessionHasNoErrors();
        $this->assertSame('10 Pcs', $product->fresh()->status_produk);
        $this->assertSame('2026-08-16', $product->fresh()->tanggal_expired);
    }

    public function test_product_stock_expiry_validation_uses_store_timezone(): void
    {
        config(['app.timezone' => 'Asia/Jakarta']);
        $this->travelTo(\Carbon\Carbon::parse('2026-08-14 17:00:00 UTC'));
        $this->admin();
        $this->postJson(route('products.store'), $this->productInput(['tanggal_expired' => '2026-08-15']))
            ->assertUnprocessable()->assertJsonValidationErrors('tanggal_expired');
        $product = $this->product(['tanggal_expired' => '2026-08-15']);
        $this->putJson(route('products.update', $product), $this->productInput(['status_produk' => '9', 'tanggal_expired' => '2026-08-15']))
            ->assertUnprocessable()->assertJsonValidationErrors('tanggal_expired');
        $this->assertSame('8', $product->fresh()->status_produk);
    }

    public function test_custom_to_showcase_conversion_cannot_introduce_expired_stock(): void
    {
        $this->admin();
        $product = $this->product(['jenis_produk' => 'kustom', 'tanggal_expired' => null]);
        $this->putJson(route('products.update', $product), $this->productInput(['tanggal_expired' => '2026-08-15']))
            ->assertUnprocessable()->assertJsonValidationErrors('tanggal_expired');
        $this->assertSame('kustom', $product->fresh()->jenis_produk);
        $this->assertNull($product->fresh()->tanggal_expired);
    }

    public function test_executable_and_oversized_uploads_are_rejected_without_file_replacement(): void
    {
        $this->admin();
        Storage::disk('public')->put('products/original.jpg', 'original');
        $product = $this->product(['foto_1' => 'products/original.jpg']);
        foreach ([UploadedFile::fake()->create('shell.php', 10, 'application/x-php'), UploadedFile::fake()->image('huge.jpg')->size(4097)] as $file) {
            $this->put(route('products.update', $product), $this->productInput(['foto_1' => $file]))->assertSessionHasErrors('foto_1');
        }
        Storage::disk('public')->assertExists('products/original.jpg');
        $this->assertSame(['products/original.jpg'], Storage::disk('public')->allFiles('products'));
        $this->assertSame('products/original.jpg', $product->fresh()->foto_1);
    }

    public function test_zero_price_and_255_character_name_are_accepted_and_unknown_fields_are_ignored(): void
    {
        $this->admin();
        $name = str_repeat('a', 255);
        $this->post(route('products.store'), $this->productInput(['nama_produk' => $name, 'harga' => 0, 'role' => 'admin']))
            ->assertRedirect(route('products.index'))->assertSessionHasNoErrors();
        $this->assertDatabaseHas('produks', ['nama_produk' => $name, 'harga' => 0]);
    }

    public function test_bulk_delete_only_selected_products_and_files_and_rejects_missing_ids_atomically(): void
    {
        $this->admin();
        foreach (['selected', 'untouched'] as $name) {
            Storage::disk('public')->put('products/' . $name . '.jpg', 'image');
        }
        $selected = $this->product(['nama_produk' => 'Selected', 'foto_1' => 'products/selected.jpg']);
        $untouched = $this->product(['nama_produk' => 'Untouched', 'foto_1' => 'products/untouched.jpg']);
        $this->postJson(route('products.bulk-delete'), ['ids' => [$selected->id_produk, 999999]])->assertUnprocessable();
        $this->postJson(route('products.bulk-delete'), ['ids' => []])->assertUnprocessable();
        $this->assertDatabaseCount('produks', 2);
        Storage::disk('public')->assertExists('products/selected.jpg');
        $this->post(route('products.bulk-delete'), ['ids' => [$selected->id_produk, $selected->id_produk]])->assertRedirect(route('products.index'));
        $this->assertDatabaseMissing('produks', ['id_produk' => $selected->id_produk]);
        $this->assertDatabaseHas('produks', ['id_produk' => $untouched->id_produk]);
        Storage::disk('public')->assertMissing('products/selected.jpg');
        Storage::disk('public')->assertExists('products/untouched.jpg');
    }

    public function test_cashier_cannot_edit_custom_product_by_id_or_delete_showcase(): void
    {
        $custom = $this->product(['jenis_produk' => 'kustom']);
        $showcase = $this->product(['nama_produk' => 'Protected Showcase']);
        $this->actingAs(User::factory()->create(['role' => 'kasir']));
        $this->get(route('products.custom'))->assertRedirect(route('orders.index'));
        $this->get(route('products.create', ['jenis' => 'kustom']))->assertRedirect(route('orders.index'));
        $this->get(route('products.edit', $custom))->assertRedirect(route('orders.index'));
        $this->put(route('products.update', $custom), $this->productInput(['nama_produk' => 'Tampered']))->assertRedirect(route('orders.index'));
        $this->deleteJson(route('products.destroy', $showcase))->assertForbidden();
        $this->assertDatabaseHas('produks', ['id_produk' => $custom->id_produk, 'jenis_produk' => 'kustom', 'nama_produk' => 'Butter Croissant']);
        $this->assertDatabaseCount('produks', 2);
    }

    public function test_guests_and_customers_cannot_create_products_and_missing_products_return_not_found(): void
    {
        $this->postJson(route('products.store'), $this->productInput())->assertUnauthorized();
        $this->actingAs(User::factory()->create(['role' => 'pelanggan']))
            ->postJson(route('products.store'), $this->productInput())->assertForbidden();
        $this->assertDatabaseCount('produks', 0);
        $this->admin();
        $this->get(route('products.edit', 999999))->assertNotFound();
        $this->putJson(route('products.update', 999999), $this->productInput())->assertNotFound();
        $this->deleteJson(route('products.destroy', 999999))->assertNotFound();
    }
}
