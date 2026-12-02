<?php

namespace Tests\Feature\Content;

use App\Models\Banner;
use App\Models\User;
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

    private function banner(array $attributes = []): Banner
    {
        return Banner::create($this->bannerInput(array_replace(['gambar_banner' => 'banners/fixture.jpg'], $attributes)));
    }

    public function test_admin_creates_banner_and_public_home_observes_update_toggle_and_delete(): void
    {
        $this->admin();
        $this->post(route('banners.store'), $this->bannerInput(['gambar_banner' => UploadedFile::fake()->image('banner.jpg')]))
            ->assertRedirect(route('banners.index'))->assertSessionHasNoErrors();
        $banner = Banner::sole();
        $image = $banner->gambar_banner;
        Storage::disk('public')->assertExists($image);
        $this->get(route('home'))->assertOk()->assertSee('Seasonal Banner')->assertSee('Fresh Pastry Promotion');
        $this->put(route('banners.update', $banner), $this->bannerInput(['judul_banner' => 'Updated Public Banner']))->assertRedirect(route('banners.index'));
        $this->assertSame($image, $banner->fresh()->gambar_banner);
        $this->get(route('home'))->assertOk()->assertSee('Updated Public Banner')->assertDontSee('Seasonal Banner');
        $this->post(route('banners.toggle', $banner))->assertRedirect(route('banners.index'));
        $this->assertDatabaseHas('banners', ['id_banner' => $banner->id_banner, 'status' => 'Nonaktif']);
        $this->get(route('home'))->assertOk()->assertDontSee('Updated Public Banner');
        $this->post(route('banners.toggle', $banner))->assertRedirect(route('banners.index'));
        $this->get(route('home'))->assertSee('Updated Public Banner');
        $this->delete(route('banners.destroy', $banner))->assertRedirect(route('banners.index'));
        $this->assertDatabaseCount('banners', 0);
        Storage::disk('public')->assertMissing($image);
        $this->get(route('home'))->assertDontSee('Updated Public Banner');
    }

    public function test_replacement_deletes_old_image_and_keeps_unrelated_file(): void
    {
        $this->admin();
        $banner = $this->banner(['gambar_banner' => 'banners/original.jpg']);
        Storage::disk('public')->put('banners/original.jpg', 'old');
        Storage::disk('public')->put('banners/unrelated.jpg', 'unrelated');
        $this->put(route('banners.update', $banner), $this->bannerInput(['gambar_banner' => UploadedFile::fake()->image('replacement.png')]))
            ->assertRedirect(route('banners.index'));
        Storage::disk('public')->assertMissing('banners/original.jpg');
        Storage::disk('public')->assertExists($banner->fresh()->gambar_banner);
        Storage::disk('public')->assertExists('banners/unrelated.jpg');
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
        $this->assertDatabaseCount('banners', 1);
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
            ->assertRedirect(route('banners.index'))->assertSessionHasNoErrors();
        $this->assertDatabaseHas('banners', ['link_url' => $link]);
    }

    public function test_legacy_javascript_link_is_not_rendered_as_executable_destination(): void
    {
        $this->banner(['link_url' => 'javascript:alert(document.cookie)']);
        $this->get(route('home'))->assertOk()->assertSee('Seasonal Banner')->assertDontSee('javascript:alert(document.cookie)', false);
    }

    public function test_public_banners_follow_position_status_and_display_order(): void
    {
        $this->banner(['judul_banner' => 'Second Hero', 'urutan' => 2]);
        $this->banner(['judul_banner' => 'First Hero', 'urutan' => 1]);
        $this->banner(['judul_banner' => 'Inactive Hero', 'status' => 'Nonaktif']);
        $this->banner(['judul_banner' => 'Shop Header Banner', 'posisi_banner' => 'shop_header']);
        $this->banner(['judul_banner' => 'Custom Header Banner', 'posisi_banner' => 'custom_header']);
        $this->banner(['judul_banner' => 'Popup Promotion', 'posisi_banner' => 'popup_promo']);
        $home = $this->get(route('home'))->assertOk()->assertSeeInOrder(['First Hero', 'Second Hero'])->assertDontSee('Inactive Hero')->assertDontSee('Shop Header Banner')->assertDontSee('Custom Header Banner');
        $this->assertSame('Popup Promotion', $home->viewData('popupBanner')->judul_banner);
        $this->get(route('shop'))->assertOk()->assertSee('Shop Header Banner')->assertDontSee('First Hero')->assertDontSee('Custom Header Banner');
        $this->get(route('custom-products'))->assertOk()->assertSee('Custom Header Banner')->assertDontSee('Shop Header Banner');
    }

    public function test_admin_filters_by_search_position_and_status_and_all_positions_remain_accessible(): void
    {
        $this->admin();
        foreach (['home_hero', 'shop_header', 'custom_header', 'popup_promo'] as $position) {
            $this->banner(['judul_banner' => 'Banner ' . $position, 'posisi_banner' => $position]);
        }
        $this->banner(['judul_banner' => 'Disabled Shop Banner', 'posisi_banner' => 'shop_header', 'status' => 'Nonaktif']);
        $response = $this->get(route('banners.index'))->assertOk();
        foreach (['home_hero', 'shop_header', 'custom_header', 'popup_promo'] as $position) {
            $response->assertSee('Banner ' . $position);
        }
        $this->get(route('banners.index', ['search' => 'Banner', 'posisi' => 'shop_header', 'status' => 'Aktif']))
            ->assertOk()->assertSee('Banner shop_header')->assertDontSee('Banner home_hero')->assertDontSee('Disabled Shop Banner');
    }

    public static function invalidBanners(): array
    {
        return [
            [['judul_banner' => null], 'judul_banner'],
            [['judul_banner' => str_repeat('a', 256)], 'judul_banner'],
            [['posisi_banner' => 'other'], 'posisi_banner'],
            [['status' => 'other'], 'status'],
            [['urutan' => -1], 'urutan'],
            [['urutan' => 1.5], 'urutan'],
        ];
    }

    #[DataProvider('invalidBanners')]
    public function test_invalid_banner_input_is_non_mutating(array $changes, string $field): void
    {
        $this->admin();
        $banner = $this->banner();
        $this->post(route('banners.store'), $this->bannerInput($changes + ['gambar_banner' => UploadedFile::fake()->image('new.jpg')]))->assertSessionHasErrors($field);
        $this->putJson(route('banners.update', $banner), $this->bannerInput($changes))->assertUnprocessable()->assertJsonValidationErrors($field);
        $this->assertDatabaseCount('banners', 1);
        $this->assertDatabaseHas('banners', ['id_banner' => $banner->id_banner, 'judul_banner' => 'Seasonal Banner']);
        $this->assertSame([], Storage::disk('public')->allFiles());
    }

    public function test_image_required_on_create_and_invalid_or_oversized_images_are_rejected(): void
    {
        $this->admin();
        $this->postJson(route('banners.store'), $this->bannerInput())->assertUnprocessable()->assertJsonValidationErrors('gambar_banner');
        foreach ([UploadedFile::fake()->create('shell.php', 1, 'application/x-php'), UploadedFile::fake()->image('large.jpg')->size(4097)] as $file) {
            $this->post(route('banners.store'), $this->bannerInput(['gambar_banner' => $file]))->assertSessionHasErrors('gambar_banner');
        }
        $this->assertDatabaseCount('banners', 0);
    }

    public function test_bulk_delete_validates_selection_and_cleans_only_selected_images(): void
    {
        $this->admin();
        $selected = $this->banner(['judul_banner' => 'Selected Banner', 'gambar_banner' => 'banners/selected.jpg']);
        $other = $this->banner(['judul_banner' => 'Other Banner', 'gambar_banner' => 'banners/other.jpg']);
        foreach ([$selected, $other] as $banner) {
            Storage::disk('public')->put($banner->gambar_banner, 'image');
        }
        $this->postJson(route('banners.bulk-delete'), ['ids' => []])->assertUnprocessable();
        $this->postJson(route('banners.bulk-delete'), ['ids' => [$selected->id_banner, 999999]])->assertUnprocessable();
        $this->assertDatabaseCount('banners', 2);
        $this->post(route('banners.bulk-delete'), ['ids' => [$selected->id_banner]])->assertRedirect(route('banners.index'));
        $this->assertDatabaseHas('banners', ['id_banner' => $other->id_banner]);
        $this->assertDatabaseMissing('banners', ['id_banner' => $selected->id_banner]);
        Storage::disk('public')->assertExists($other->gambar_banner);
        Storage::disk('public')->assertMissing($selected->gambar_banner);
    }

    public function test_cashier_cannot_manage_banner(): void
    {
        $banner = $this->banner();
        $this->actingAs(User::factory()->create(['role' => 'kasir']));
        $this->getJson(route('banners.index'))->assertForbidden();
        $this->postJson(route('banners.toggle', $banner))->assertForbidden();
        $this->deleteJson(route('banners.destroy', $banner))->assertForbidden();
        $this->assertDatabaseHas('banners', ['id_banner' => $banner->id_banner, 'status' => 'Aktif']);
    }
}
