<?php

namespace Tests\Feature\Catalog;

use App\Models\Kategori;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use PHPUnit\Framework\Attributes\DataProvider;

class CategoryManagementTest extends CatalogTestCase
{
    public function test_admin_creates_category_edits_name_without_image_then_replaces_image_and_deletes(): void
    {
        $this->admin();
        $this->post(route('categories.store'), ['nama_kategori' => 'Fresh Pastry', 'gambar_kategori' => UploadedFile::fake()->image('pastry.jpg')])
            ->assertRedirect(route('categories.index'))->assertSessionHasNoErrors();
        $category = Kategori::sole();
        $original = $category->gambar_kategori;
        Storage::disk('public')->assertExists($original);
        $this->get(route('categories.index'))->assertOk()->assertSee('Fresh Pastry');
        $this->put(route('categories.update', $category), ['nama_kategori' => 'Premium Pastry'])->assertRedirect(route('categories.index'));
        $this->assertSame($original, $category->fresh()->gambar_kategori);
        $this->put(route('categories.update', $category), ['nama_kategori' => 'Premium Pastry', 'gambar_kategori' => UploadedFile::fake()->image('premium.png')])
            ->assertRedirect(route('categories.index'));
        $replacement = $category->fresh()->gambar_kategori;
        $this->assertNotSame($original, $replacement);
        Storage::disk('public')->assertMissing($original);
        Storage::disk('public')->assertExists($replacement);
        $this->delete(route('categories.destroy', $category))->assertRedirect(route('categories.index'));
        $this->assertDatabaseCount('kategoris', 0);
        Storage::disk('public')->assertMissing($replacement);
    }

    public static function invalidCategories(): array
    {
        return [
            'required name' => [null],
            'maximum name' => [str_repeat('a', 256)],
            'array name' => [['invalid']],
        ];
    }

    #[DataProvider('invalidCategories')]
    public function test_invalid_category_name_does_not_write_database_or_files(mixed $name): void
    {
        $this->admin();
        $category = $this->category();
        $this->post(route('categories.store'), ['nama_kategori' => $name, 'gambar_kategori' => UploadedFile::fake()->image('new.jpg')])->assertSessionHasErrors('nama_kategori');
        $this->put(route('categories.update', $category), ['nama_kategori' => $name])->assertSessionHasErrors('nama_kategori');
        $this->assertDatabaseCount('kategoris', 1);
        $this->assertSame('Artisan Bakery', $category->fresh()->nama_kategori);
        $this->assertSame([], Storage::disk('public')->allFiles());
    }

    public function test_category_requires_image_on_create_and_rejects_invalid_and_oversized_uploads(): void
    {
        $this->admin();
        $this->postJson(route('categories.store'), ['nama_kategori' => 'New Category'])->assertUnprocessable()->assertJsonValidationErrors('gambar_kategori');
        foreach ([UploadedFile::fake()->create('script.php', 1, 'application/x-php'), UploadedFile::fake()->image('large.jpg')->size(2049)] as $file) {
            $this->post(route('categories.store'), ['nama_kategori' => 'New Category', 'gambar_kategori' => $file])->assertSessionHasErrors('gambar_kategori');
        }
        $this->assertDatabaseCount('kategoris', 0);
        $this->assertSame([], Storage::disk('public')->allFiles());
    }

    public function test_deleting_used_category_retains_products_with_nullable_category(): void
    {
        $this->admin();
        $category = $this->category();
        $product = $this->product(['id_kategori' => $category->id_kategori]);
        $this->delete(route('categories.destroy', $category))->assertRedirect(route('categories.index'));
        $this->assertDatabaseMissing('kategoris', ['id_kategori' => $category->id_kategori]);
        $this->assertDatabaseHas('produks', ['id_produk' => $product->id_produk, 'id_kategori' => null]);
        $this->get(route('product.detail', $product))->assertOk()->assertSee('Butter Croissant');
    }

    public function test_bulk_delete_validates_entire_selection_and_preserves_unselected_category_image(): void
    {
        $this->admin();
        $selected = $this->category(['nama_kategori' => 'Selected Category', 'gambar_kategori' => 'kategori_images/selected.jpg']);
        $untouched = $this->category(['nama_kategori' => 'Untouched Category', 'gambar_kategori' => 'kategori_images/untouched.jpg']);
        foreach ([$selected, $untouched] as $category) {
            Storage::disk('public')->put($category->gambar_kategori, 'image');
        }
        $this->postJson(route('categories.bulk-delete'), ['ids' => []])->assertUnprocessable();
        $this->postJson(route('categories.bulk-delete'), ['ids' => [$selected->id_kategori, 999999]])->assertUnprocessable();
        $this->assertDatabaseCount('kategoris', 2);
        Storage::disk('public')->assertExists($selected->gambar_kategori);
        $this->post(route('categories.bulk-delete'), ['ids' => [$selected->id_kategori, $selected->id_kategori]])->assertRedirect(route('categories.index'));
        $this->assertDatabaseHas('kategoris', ['id_kategori' => $untouched->id_kategori]);
        $this->assertDatabaseMissing('kategoris', ['id_kategori' => $selected->id_kategori]);
        Storage::disk('public')->assertMissing($selected->gambar_kategori);
        Storage::disk('public')->assertExists($untouched->gambar_kategori);
    }

    public function test_category_product_count_is_rendered_from_related_products(): void
    {
        $this->admin();
        $category = $this->category(['nama_kategori' => 'Counted Category']);
        $this->product(['id_kategori' => $category->id_kategori]);
        $this->product(['id_kategori' => $category->id_kategori, 'nama_produk' => 'Second Pastry']);
        $response = $this->get(route('categories.index'))->assertOk()->assertSee('Counted Category');
        $this->assertSame(2, $response->viewData('kategoris')->firstWhere('id_kategori', $category->id_kategori)->produks_count);
    }

    public function test_guests_customers_and_cashiers_cannot_manage_categories(): void
    {
        $category = $this->category();
        $this->get(route('categories.index'))->assertRedirect(route('login'));
        foreach (['pelanggan', 'kasir'] as $role) {
            $this->actingAs(User::factory()->create(['role' => $role]));
            $this->getJson(route('categories.index'))->assertForbidden();
            $this->putJson(route('categories.update', $category), ['nama_kategori' => 'Tampered'])->assertForbidden();
            $this->deleteJson(route('categories.destroy', $category))->assertForbidden();
        }
        $this->assertDatabaseHas('kategoris', ['id_kategori' => $category->id_kategori, 'nama_kategori' => 'Artisan Bakery']);
    }

    public function test_unknown_category_is_not_found(): void
    {
        $this->admin();
        $this->get(route('categories.edit', 999999))->assertNotFound();
        $this->putJson(route('categories.update', 999999), ['nama_kategori' => 'Missing'])->assertNotFound();
        $this->deleteJson(route('categories.destroy', 999999))->assertNotFound();
    }
}
