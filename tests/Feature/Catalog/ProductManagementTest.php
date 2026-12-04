<?php

namespace Tests\Feature\Catalog;

use App\Models\Produk;
use App\Models\Pengguna;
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
            'id_kategori' => $category->category_id, 'is_signature' => 1, 'bisa_custom_teks' => 1,
            'tanggal_expired' => '2026-08-20', 'harga_max' => 75000,
        ]))->assertRedirect(route('products.index'))->assertSessionHasNoErrors();
        $product = Produk::sole();
        $this->assertDatabaseHas('produk', [
            'product_id' => $product->product_id, 'category_id' => $category->category_id,
            'is_signature' => 1, 'allows_custom_text' => 1, 'max_price' => null, 'expiry_date' => '2026-08-20',
        ]);
        $this->get(route('product.detail', $product))->assertOk()->assertSee('Butter Croissant')->assertSee('Signature Zyh Corner');
    }

    public function test_custom_product_has_price_range_no_expiry_and_can_be_converted_to_showcase(): void
    {
        $this->admin();
        $this->post(route('products.store'), $this->productInput([
            'nama_produk' => 'Custom Cupcake', 'jenis_produk' => 'kustom', 'harga' => 20000,
            'harga_max' => 75000, 'tanggal_expired' => '2026-08-20', 'status_produk' => 'Berdasarkan Pesanan',
        ]))->assertRedirect(route('products.custom'));
        $product = Produk::sole();
        $this->assertNull($product->expiry_date);
        $this->get(route('products.custom'))->assertOk()->assertSee('Rp. 20.000 - Rp. 75.000');
        $this->put(route('products.update', $product), $this->productInput([
            'nama_produk' => 'Ready Cupcake', 'harga_max' => 75000, 'tanggal_expired' => '2026-08-21',
            'is_signature' => 1,
        ]))->assertRedirect(route('products.index'));
        $this->assertDatabaseHas('produk', ['product_id' => $product->product_id, 'product_name' => 'Ready Cupcake', 'product_type' => 'showcase', 'max_price' => null, 'is_signature' => 1, 'expiry_date' => '2026-08-21']);
        $this->get(route('products.custom'))->assertDontSee('Ready Cupcake');
        $this->get(route('products.index'))->assertSee('Ready Cupcake');
    }

    public function test_update_can_clear_flags_and_convert_showcase_to_custom(): void
    {
        $this->admin();
        $product = $this->product(['is_signature' => true, 'allows_custom_text' => true, 'expiry_date' => '2026-08-20']);
        $this->put(route('products.update', $product), $this->productInput(['jenis_produk' => 'kustom', 'harga_max' => 80000]))
            ->assertRedirect(route('products.custom'));
        $this->assertDatabaseHas('produk', ['product_id' => $product->product_id, 'product_type' => 'kustom', 'is_signature' => 0, 'allows_custom_text' => 0, 'expiry_date' => null, 'max_price' => 80000]);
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
            $old[$field] = $product->{str_replace('foto_', 'photo_', $field)};
            Storage::disk('public')->assertExists($old[$field]);
        }
        $this->put(route('products.update', $product), $this->productInput(['foto_2' => UploadedFile::fake()->image('replacement.png')]))
            ->assertRedirect(route('products.index'));
        $product->refresh();
        Storage::disk('public')->assertMissing($old['foto_2']);
        foreach (array_keys($photos) as $field) {
            Storage::disk('public')->assertExists($product->{str_replace('foto_', 'photo_', $field)});
            if ($field !== 'foto_2') {
                $this->assertSame($old[$field], $product->{str_replace('foto_', 'photo_', $field)});
            }
        }
        $this->delete(route('products.destroy', $product))->assertRedirect(route('products.index'));
        $this->assertDatabaseMissing('produk', ['product_id' => $product->product_id]);
        foreach (array_keys($photos) as $field) {
            Storage::disk('public')->assertMissing($product->{str_replace('foto_', 'photo_', $field)});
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
        $product = $update ? $this->product(['photo_1' => 'products/original.jpg']) : null;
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
        $this->assertDatabaseCount('produk', $update ? 1 : 0);
        $this->assertSame(['products/original.jpg'], Storage::disk('public')->allFiles('products'));
        if ($update) {
            $this->assertSame('products/original.jpg', $product->fresh()->photo_1);
            $this->assertSame('Butter Croissant', $product->fresh()->product_name);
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
        $product = $update ? $this->product(['photo_1' => 'products/original.jpg']) : null;
        $writes = 0;
        $failingDisk = \Mockery::mock(FilesystemAdapter::class);
        $failingDisk->shouldReceive('put')->andReturnUsing(function (...$arguments) use ($disk, $failedWrite, &$writes) {
            if (++$writes === $failedWrite) {
                return false;
            }
            return $disk->put(...$arguments);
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
        $this->assertDatabaseCount('produk', $update ? 1 : 0);
        $this->assertSame(['products/original.jpg'], $disk->allFiles('products'));
        if ($update) {
            $this->assertSame('products/original.jpg', $product->fresh()->photo_1);
            $this->assertSame('Butter Croissant', $product->fresh()->product_name);
        }
    }

    public function test_original_photo_survives_until_product_write_commits_and_no_photo_edit_preserves_replacement(): void
    {
        $this->admin();
        $disk = Storage::disk('public');
        $disk->put('products/original.jpg', 'original');
        $product = $this->product(['photo_1' => 'products/original.jpg']);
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
        $replacement = $product->fresh()->photo_1;
        $disk->assertExists($replacement);
        $this->put(route('products.update', $product), $this->productInput(['nama_produk' => 'Text only edit']))
            ->assertRedirect(route('products.index'))->assertSessionHasNoErrors();
        $this->assertSame($replacement, $product->fresh()->photo_1);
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
        $this->assertDatabaseCount('produk', 1);
        $this->assertDatabaseHas('produk', ['product_id' => $product->product_id, 'product_name' => 'Butter Croissant', 'price' => 50000, 'product_status' => '8']);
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
        $product = $update ? $this->product(['expiry_date' => '2026-08-14']) : null;
        $form = $update ? route('products.edit', $product) : route('products.create');
        $date = now(config('app.timezone'))->addDays($day)->toDateString();
        $input = $this->productInput([
            'nama_produk' => 'Expiry feedback cake', 'harga' => 33000, 'status_produk' => '10',
            'id_kategori' => $category->category_id, 'tanggal_expired' => $date,
            'foto_1' => UploadedFile::fake()->image('expiry.jpg'),
        ]);
        $this->from($form);
        $response = $update
            ? $this->put(route('products.update', $product), $input)
            : $this->post(route('products.store'), $input);
        if ($day > 0) {
            $response->assertRedirect(route('products.index'))->assertSessionHasNoErrors();
            $saved = $update ? $product->fresh() : Produk::sole();
            $this->assertSame('10', $saved->product_status);
            $this->assertSame($date, $saved->expiry_date);
            Storage::disk('public')->assertExists($saved->photo_1);
            return;
        }
        $response->assertRedirect($form)->assertSessionHasErrors('tanggal_expired');
        $errors = session('errors');
        $this->assertDatabaseCount('produk', $update ? 1 : 0);
        $this->assertSame([], Storage::disk('public')->allFiles('products'));
        if ($update) {
            $this->assertSame('8', $product->fresh()->product_status);
            $this->assertSame('Butter Croissant', $product->fresh()->product_name);
            $this->assertSame('2026-08-14', $product->fresh()->expiry_date);
        }
        $html = (string) $this->view('Admin.kelola-produk.formulir-produk', [
            'product' => $product ?? new Produk(), 'categories' => collect([$category]), 'errors' => $errors,
        ])->assertSee('Tanggal kedaluwarsa harus setelah hari ini.')
            ->assertSee('Pilih ulang foto');
        $dom = new \DOMDocument();
        @$dom->loadHTML($html);
        $xpath = new \DOMXPath($dom);
        foreach (['nama_produk' => 'Expiry feedback cake', 'harga' => '33000', 'status_produk' => '10', 'tanggal_expired' => $date] as $name => $value) {
            $this->assertSame($value, $xpath->query('//input[@name="' . $name . '"]')->item(0)->getAttribute('value'));
        }
        $this->assertSame((string) $category->category_id, $xpath->query('//select[@name="id_kategori"]/option[@selected]')->item(0)->getAttribute('value'));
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
        $this->assertDatabaseCount('produk', 0);
        $this->postJson(route('products.store'), $this->productInput(['tanggal_expired' => $date, 'status_produk' => '0']))
            ->assertUnprocessable()->assertJsonValidationErrors('tanggal_expired');
        $this->assertDatabaseCount('produk', 0);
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
        $product = $this->product(['expiry_date' => $date, 'photo_1' => 'products/original.jpg']);
        $payload = $this->productInput(array_merge([
            'nama_produk' => 'Rejected edit', 'status_produk' => '10 Pcs',
            'foto_1' => UploadedFile::fake()->image('replacement.jpg'),
        ], $input));
        if ($input === []) {
            unset($payload['tanggal_expired']);
        }
        $this->putJson(route('products.update', $product), $payload)
            ->assertUnprocessable()->assertJsonValidationErrors('tanggal_expired');
        $this->assertSame('8', $product->fresh()->product_status);
        $this->assertSame($date, $product->fresh()->expiry_date);
        $this->assertSame('Butter Croissant', $product->fresh()->product_name);
        $this->assertSame(['products/original.jpg'], Storage::disk('public')->allFiles('products'));
        $this->assertDatabaseCount('produk_kedaluwarsa', 0);
    }

    public function test_product_update_rejects_invalid_dates_for_unchanged_and_reduced_stock_and_allows_future_date(): void
    {
        $this->admin();
        $product = $this->product(['expiry_date' => '2026-08-14']);
        foreach (['8', '7'] as $stock) {
            foreach ([null, '2026-08-14', '2026-08-15'] as $date) {
                $this->putJson(route('products.update', $product), $this->productInput([
                    'nama_produk' => 'Rejected edit', 'status_produk' => $stock, 'tanggal_expired' => $date,
                ]))->assertUnprocessable()->assertJsonValidationErrors('tanggal_expired');
                $this->assertSame('Butter Croissant', $product->fresh()->product_name);
                $this->assertSame('2026-08-14', $product->fresh()->expiry_date);
            }
        }
        $this->assertSame('8', $product->fresh()->product_status);
        $this->put(route('products.update', $product), $this->productInput(['status_produk' => '10 Pcs', 'tanggal_expired' => '2026-08-16']))
            ->assertRedirect(route('products.index'))->assertSessionHasNoErrors();
        $this->assertSame('10 Pcs', $product->fresh()->product_status);
        $this->assertSame('2026-08-16', $product->fresh()->expiry_date);
    }

    public function test_product_stock_expiry_validation_uses_store_timezone(): void
    {
        config(['app.timezone' => 'Asia/Jakarta']);
        $this->travelTo(\Carbon\Carbon::parse('2026-08-14 17:00:00 UTC'));
        $this->admin();
        $this->postJson(route('products.store'), $this->productInput(['tanggal_expired' => '2026-08-15']))
            ->assertUnprocessable()->assertJsonValidationErrors('tanggal_expired');
        $product = $this->product(['expiry_date' => '2026-08-15']);
        $this->putJson(route('products.update', $product), $this->productInput(['status_produk' => '9', 'tanggal_expired' => '2026-08-15']))
            ->assertUnprocessable()->assertJsonValidationErrors('tanggal_expired');
        $this->assertSame('8', $product->fresh()->product_status);
    }

    public function test_custom_to_showcase_conversion_cannot_introduce_expired_stock(): void
    {
        $this->admin();
        $product = $this->product(['product_type' => 'kustom', 'expiry_date' => null]);
        $this->putJson(route('products.update', $product), $this->productInput(['tanggal_expired' => '2026-08-15']))
            ->assertUnprocessable()->assertJsonValidationErrors('tanggal_expired');
        $this->assertSame('kustom', $product->fresh()->product_type);
        $this->assertNull($product->fresh()->expiry_date);
    }

    public function test_executable_and_oversized_uploads_are_rejected_without_file_replacement(): void
    {
        $this->admin();
        Storage::disk('public')->put('products/original.jpg', 'original');
        $product = $this->product(['photo_1' => 'products/original.jpg']);
        foreach ([UploadedFile::fake()->create('shell.php', 10, 'application/x-php'), UploadedFile::fake()->image('huge.jpg')->size(4097)] as $file) {
            $this->put(route('products.update', $product), $this->productInput(['foto_1' => $file]))->assertSessionHasErrors('foto_1');
        }
        Storage::disk('public')->assertExists('products/original.jpg');
        $this->assertSame(['products/original.jpg'], Storage::disk('public')->allFiles('products'));
        $this->assertSame('products/original.jpg', $product->fresh()->photo_1);
    }

    public function test_zero_price_and_255_character_name_are_accepted_and_unknown_fields_are_ignored(): void
    {
        $this->admin();
        $name = str_repeat('a', 255);
        $this->post(route('products.store'), $this->productInput(['nama_produk' => $name, 'harga' => 0, 'role' => 'admin']))
            ->assertRedirect(route('products.index'))->assertSessionHasNoErrors();
        $this->assertDatabaseHas('produk', ['product_name' => $name, 'price' => 0]);
    }

    public function test_bulk_delete_only_selected_products_and_files_and_rejects_missing_ids_atomically(): void
    {
        $this->admin();
        foreach (['selected', 'untouched'] as $name) {
            Storage::disk('public')->put('products/' . $name . '.jpg', 'image');
        }
        $selected = $this->product(['product_name' => 'Selected', 'photo_1' => 'products/selected.jpg']);
        $untouched = $this->product(['product_name' => 'Untouched', 'photo_1' => 'products/untouched.jpg']);
        $this->postJson(route('products.bulk-delete'), ['ids' => [$selected->product_id, 999999]])->assertUnprocessable();
        $this->postJson(route('products.bulk-delete'), ['ids' => []])->assertUnprocessable();
        $this->assertDatabaseCount('produk', 2);
        Storage::disk('public')->assertExists('products/selected.jpg');
        $this->post(route('products.bulk-delete'), ['ids' => [$selected->product_id, $selected->product_id]])->assertRedirect(route('products.index'));
        $this->assertDatabaseMissing('produk', ['product_id' => $selected->product_id]);
        $this->assertDatabaseHas('produk', ['product_id' => $untouched->product_id]);
        Storage::disk('public')->assertMissing('products/selected.jpg');
        Storage::disk('public')->assertExists('products/untouched.jpg');
    }

    public function test_cashier_cannot_edit_custom_product_by_id_or_delete_showcase(): void
    {
        $custom = $this->product(['product_type' => 'kustom']);
        $showcase = $this->product(['product_name' => 'Protected Showcase']);
        $this->actingAs($this->createStaff(['role' => 'kasir']));
        $this->get(route('products.custom'))->assertRedirect(route('orders.index'));
        $this->get(route('products.create', ['jenis' => 'kustom']))->assertRedirect(route('orders.index'));
        $this->get(route('products.edit', $custom))->assertRedirect(route('orders.index'));
        $this->put(route('products.update', $custom), $this->productInput(['nama_produk' => 'Tampered']))->assertRedirect(route('orders.index'));
        $this->deleteJson(route('products.destroy', $showcase))->assertForbidden();
        $this->assertDatabaseHas('produk', ['product_id' => $custom->product_id, 'product_type' => 'kustom', 'product_name' => 'Butter Croissant']);
        $this->assertDatabaseCount('produk', 2);
    }

    public function test_guests_and_customers_cannot_create_products_and_missing_products_return_not_found(): void
    {
        $this->postJson(route('products.store'), $this->productInput())->assertUnauthorized();
        $this->actingAs(Pengguna::factory()->create(['role' => 'pelanggan']))
            ->postJson(route('products.store'), $this->productInput())->assertForbidden();
        $this->assertDatabaseCount('produk', 0);
        $this->admin();
        $this->get(route('products.edit', 999999))->assertNotFound();
        $this->putJson(route('products.update', 999999), $this->productInput())->assertNotFound();
        $this->deleteJson(route('products.destroy', 999999))->assertNotFound();
    }
}
