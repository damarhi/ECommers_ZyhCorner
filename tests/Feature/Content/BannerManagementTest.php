<?php

namespace Tests\Feature\Content;

use App\Models\Spanduk;
use App\Models\Pengguna;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Feature\Catalog\CatalogTestCase;

class BannerManagementTest extends CatalogTestCase
{
    private function bannerInput(array $attributes = []): array
    {
        return array_replace(['judul_banner' => 'Seasonal Banner', 'subjudul' => 'Fresh Pastry Promotion', 'posisi_banner' => 'home_hero', 'link_url' => '/shop', 'urutan' => 1, 'status' => 'Aktif'], $attributes);
    }

    private function banner(array $attributes = []): Spanduk
    {
        return Spanduk::create($this->bannerInput(array_replace(['banner_image' => 'spanduk/fixture.jpg'], $attributes)));
    }

    public function test_admin_creates_banner_and_public_home_observes_update_toggle_and_delete(): void
    {
        $this->admin();
        $this->post(route('banners.store'), $this->bannerInput(['gambar_banner' => UploadedFile::fake()->image('banner.jpg')]))
            ->assertRedirect(route('spanduk.index'))->assertSessionHasNoErrors();
        $banner = Spanduk::sole();
        $image = $banner->banner_image;
        Storage::disk('public')->assertExists($image);
        $this->get(route('home'))->assertOk()->assertSee('Seasonal Spanduk')->assertSee('Fresh Pastry Promotion');
        $this->put(route('banners.update', $banner), $this->bannerInput(['judul_banner' => 'Updated Public Banner']))->assertRedirect(route('spanduk.index'));
        $this->assertSame($image, $banner->fresh()->banner_image);
        $this->get(route('home'))->assertOk()->assertSee('Updated Public Spanduk')->assertDontSee('Seasonal Spanduk');
        $this->post(route('banners.toggle', $banner))->assertRedirect(route('spanduk.index'));
        $this->assertDatabaseHas('spanduk', ['banner_id' => $banner->banner_id, 'status' => 'Nonaktif']);
        $this->get(route('home'))->assertOk()->assertDontSee('Updated Public Spanduk');
        $this->post(route('banners.toggle', $banner))->assertRedirect(route('spanduk.index'));
        $this->get(route('home'))->assertSee('Updated Public Spanduk');
        $this->delete(route('banners.destroy', $banner))->assertRedirect(route('spanduk.index'));
        $this->assertDatabaseCount('spanduk', 0);
        Storage::disk('public')->assertMissing($image);
        $this->get(route('home'))->assertDontSee('Updated Public Spanduk');
    }

    public function test_replacement_deletes_old_image_and_keeps_unrelated_file(): void
    {
        $this->admin();
        $banner = $this->banner(['banner_image' => 'spanduk/original.jpg']);
        Storage::disk('public')->put('banners/original.jpg', 'old');
        Storage::disk('public')->put('banners/unrelated.jpg', 'unrelated');
        $this->put(route('banners.update', $banner), $this->bannerInput(['gambar_banner' => UploadedFile::fake()->image('replacement.png')]))
            ->assertRedirect(route('spanduk.index'));
        Storage::disk('public')->assertMissing('spanduk/original.jpg');
        Storage::disk('public')->assertExists($banner->fresh()->banner_image);
        Storage::disk('public')->assertExists('spanduk/unrelated.jpg');
    }

    public static function unsafeLinks(): array
    {
        return [['javascript:alert(1)'], ['data:text/html,<script>alert(1)</script>'], ['//attacker.example/path'], ['ftp://attacker.example/file']];
    }

    #[DataProvider('unsafeLinks')]
    public function test_unsafe_banner_links_are_rejected_on_create_and_update_without_files_or_database_changes(string $link): void
    {
        $this->admin();
        $banner = $this->banner();
        $this->post(route('banners.store'), $this->bannerInput(['link_url' => $link, 'gambar_banner' => UploadedFile::fake()->image('new.jpg')]))->assertSessionHasErrors('link_url');
        $this->putJson(route('banners.update', $banner), $this->bannerInput(['link_url' => $link]))->assertUnprocessable()->assertJsonValidationErrors('link_url');
        $this->assertDatabaseCount('spanduk', 1);
        $this->assertSame('/shop', $banner->fresh()->link_url);
        $this->assertSame([], Storage::disk('public')->allFiles());
    }

    public static function safeLinks(): array
    {
        return [['/shop'], ['https://example.com/promo'], ['http://example.com/promo']];
    }

    #[DataProvider('safeLinks')]
    public function test_internal_and_http_links_are_accepted(string $link): void
    {
        $this->admin();
        $this->post(route('banners.store'), $this->bannerInput(['link_url' => $link, 'gambar_banner' => UploadedFile::fake()->image('banner.jpg')]))
            ->assertRedirect(route('spanduk.index'))->assertSessionHasNoErrors();
        $this->assertDatabaseHas('spanduk', ['link_url' => $link]);
    }

    public function test_legacy_javascript_link_is_not_rendered_as_executable_destination(): void
    {
        $this->banner(['link_url' => 'javascript:alert(document.cookie)']);
        $this->get(route('home'))->assertOk()->assertSee('Seasonal Spanduk')->assertDontSee('javascript:alert(document.cookie)', false);
    }

    public function test_public_banners_follow_position_status_and_display_order(): void
    {
        $this->banner(['banner_title' => 'Second Hero', 'sort_order' => 2]);
        $this->banner(['banner_title' => 'First Hero', 'sort_order' => 1]);
        $this->banner(['banner_title' => 'Inactive Hero', 'status' => 'Nonaktif']);
        $this->banner(['banner_title' => 'Shop Header Spanduk', 'banner_position' => 'shop_header']);
        $this->banner(['banner_title' => 'Custom Header Spanduk', 'banner_position' => 'custom_header']);
        $this->banner(['banner_title' => 'Popup Promotion', 'banner_position' => 'popup_promo']);
        $home = $this->get(route('home'))->assertOk()->assertSeeInOrder(['First Hero', 'Second Hero'])->assertDontSee('Inactive Hero')->assertDontSee('Shop Header Spanduk')->assertDontSee('Custom Header Spanduk');
        $this->assertSame('Popup Promotion', $home->viewData('popupBanner')->banner_title);
        $this->get(route('shop'))->assertOk()->assertSee('Shop Header Spanduk')->assertDontSee('First Hero')->assertDontSee('Custom Header Spanduk');
        $this->get(route('custom-products'))->assertOk()->assertSee('Custom Header Spanduk')->assertDontSee('Shop Header Spanduk');
    }

    public function test_admin_filters_by_search_position_and_status_and_all_positions_remain_accessible(): void
    {
        $this->admin();
        foreach (['home_hero', 'shop_header', 'custom_header', 'popup_promo'] as $position) {
            $this->banner(['banner_title' => 'Spanduk ' . $position, 'banner_position' => $position]);
        }
        $this->banner(['banner_title' => 'Disabled Shop Spanduk', 'banner_position' => 'shop_header', 'status' => 'Nonaktif']);
        $response = $this->get(route('banners.index'))->assertOk();
        foreach (['home_hero', 'shop_header', 'custom_header', 'popup_promo'] as $position) {
            $response->assertSee('Spanduk ' . $position);
        }
        $this->get(route('banners.index', ['search' => 'Spanduk', 'posisi' => 'shop_header', 'status' => 'Aktif']))
            ->assertOk()->assertSee('Spanduk shop_header')->assertDontSee('Spanduk home_hero')->assertDontSee('Disabled Shop Spanduk');
    }

    public static function invalidBanners(): array
    {
        return [
            [['banner_title' => null], 'banner_title'],
            [['banner_title' => str_repeat('a', 256)], 'banner_title'],
            [['banner_position' => 'other'], 'banner_position'],
            [['status' => 'other'], 'status'],
            [['sort_order' => -1], 'sort_order'],
            [['sort_order' => 1.5], 'sort_order'],
        ];
    }

    #[DataProvider('invalidBanners')]
    public function test_invalid_banner_input_is_non_mutating(array $changes, string $field): void
    {
        $this->admin();
        $banner = $this->banner();
        $this->post(route('banners.store'), $this->bannerInput($changes + ['gambar_banner' => UploadedFile::fake()->image('new.jpg')]))->assertSessionHasErrors($field);
        $this->putJson(route('banners.update', $banner), $this->bannerInput($changes))->assertUnprocessable()->assertJsonValidationErrors($field);
        $this->assertDatabaseCount('spanduk', 1);
        $this->assertDatabaseHas('spanduk', ['banner_id' => $banner->banner_id, 'banner_title' => 'Seasonal Spanduk']);
        $this->assertSame([], Storage::disk('public')->allFiles());
    }

    public function test_image_required_on_create_and_invalid_or_oversized_images_are_rejected(): void
    {
        $this->admin();
        $this->postJson(route('banners.store'), $this->bannerInput())->assertUnprocessable()->assertJsonValidationErrors('gambar_banner');
        foreach ([UploadedFile::fake()->create('shell.php', 1, 'application/x-php'), UploadedFile::fake()->image('large.jpg')->size(10241)] as $file) {
            $this->post(route('banners.store'), $this->bannerInput(['gambar_banner' => $file]))->assertSessionHasErrors('banner_image');
        }
        $this->assertDatabaseCount('spanduk', 0);
    }

    public function test_bulk_delete_validates_selection_and_cleans_only_selected_images(): void
    {
        $this->admin();
        $selected = $this->banner(['banner_title' => 'Selected Spanduk', 'banner_image' => 'spanduk/selected.jpg']);
        $other = $this->banner(['banner_title' => 'Other Spanduk', 'banner_image' => 'spanduk/other.jpg']);
        foreach ([$selected, $other] as $banner) {
            Storage::disk('public')->put($banner->banner_image, 'image');
        }
        $this->postJson(route('banners.bulk-delete'), ['ids' => []])->assertUnprocessable();
        $this->postJson(route('banners.bulk-delete'), ['ids' => [$selected->banner_id, 999999]])->assertUnprocessable();
        $this->assertDatabaseCount('spanduk', 2);
        $this->post(route('banners.bulk-delete'), ['ids' => [$selected->banner_id]])->assertRedirect(route('spanduk.index'));
        $this->assertDatabaseHas('spanduk', ['banner_id' => $other->banner_id]);
        $this->assertDatabaseMissing('spanduk', ['banner_id' => $selected->banner_id]);
        Storage::disk('public')->assertExists($other->banner_image);
        Storage::disk('public')->assertMissing($selected->banner_image);
    }

    public function test_cashier_cannot_manage_banner(): void
    {
        $banner = $this->banner();
        $this->actingAs($this->createStaff(['role' => 'kasir']));
        $this->getJson(route('banners.index'))->assertForbidden();
        $this->postJson(route('banners.toggle', $banner))->assertForbidden();
        $this->deleteJson(route('banners.destroy', $banner))->assertForbidden();
        $this->assertDatabaseHas('spanduk', ['banner_id' => $banner->banner_id, 'status' => 'Aktif']);
    }
}
