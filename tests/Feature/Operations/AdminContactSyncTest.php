<?php

namespace Tests\Feature\Operations;

use App\Models\PengaturanToko;
use App\Models\Pengguna;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AdminContactSyncTest extends TestCase
{
    use RefreshDatabase;

    public function test_wa_number_normalizes_various_formats(): void
    {
        $this->assertEquals('628123456789', PengaturanToko::getWaNumber('08123456789'));
        $this->assertEquals('628123456789', PengaturanToko::getWaNumber('+628123456789'));
        $this->assertEquals('628123456789', PengaturanToko::getWaNumber('628123456789'));
        $this->assertEquals('628123456789', PengaturanToko::getWaNumber('8123456789'));
        $this->assertEquals('628123456789', PengaturanToko::getWaNumber('0812-3456-789'));
    }

    public function test_wa_number_falls_back_to_registered_admin_phone(): void
    {
        // Pastikan tidak ada store_phone di store_settings
        PengaturanToko::where('key', 'store_phone')->delete();
        PengaturanToko::clearCache();

        $admin = Pengguna::factory()->create([
            'role' => 'admin',
            'phone_number' => '08991234567',
        ]);

        $this->assertEquals('628991234567', PengaturanToko::getWaNumber());
    }

    public function test_instagram_url_normalizes_correctly(): void
    {
        $this->assertEquals('https://instagram.com/zyhcorner', PengaturanToko::getInstagramUrl('@zyhcorner'));
        $this->assertEquals('https://instagram.com/zyhcorner', PengaturanToko::getInstagramUrl('zyhcorner'));
        $this->assertEquals('https://instagram.com/zyhcorner', PengaturanToko::getInstagramUrl('https://instagram.com/zyhcorner'));
        $this->assertEquals('https://instagram.com/zyhcorner', PengaturanToko::getInstagramUrl('http://instagram.com/zyhcorner/'));
    }

    public function test_updating_admin_profile_syncs_phone_to_store_settings(): void
    {
        $admin = Pengguna::factory()->create([
            'role' => 'admin',
            'phone_number' => '081111111111',
        ]);

        $response = $this->actingAs($admin)->post(route('settings.profile.update'), [
            'nama' => 'Admin Utama',
            'email' => $admin->email,
            'no_hp' => '087788990011',
        ]);

        $response->assertRedirect(route('settings.index'));

        $this->assertDatabaseHas('pengguna', [
            'user_id' => $admin->user_id,
            'phone_number' => '087788990011',
        ]);

        $this->assertEquals('087788990011', PengaturanToko::get('store_phone'));
        $this->assertEquals('6287788990011', PengaturanToko::getWaNumber());
    }

    public function test_updating_store_info_syncs_phone_to_admin_profile(): void
    {
        $admin = Pengguna::factory()->create([
            'role' => 'admin',
            'phone_number' => '081111111111',
        ]);

        $response = $this->actingAs($admin)->post(route('settings.store.update'), [
            'store_name' => 'Zyh Corner Official',
            'store_phone' => '085566778899',
            'store_email' => 'support@zyhcorner.com',
            'store_address' => 'Jl. Sudirman No. 45, Pekanbaru',
            'social_instagram' => 'https://instagram.com/zyhcorner.official',
        ]);

        $response->assertRedirect(route('settings.index') . '#store-tab');

        $admin->refresh();
        $this->assertEquals('085566778899', $admin->phone_number);
        $this->assertEquals('085566778899', PengaturanToko::get('store_phone'));
        $this->assertEquals('6285566778899', PengaturanToko::getWaNumber());
        $this->assertEquals('https://instagram.com/zyhcorner.official', PengaturanToko::get('social_instagram'));
    }

    public function test_customer_views_render_admin_phone_and_instagram(): void
    {
        $admin = Pengguna::factory()->create([
            'role' => 'admin',
            'phone_number' => '081299887766',
        ]);

        PengaturanToko::set('store_phone', '081299887766', 'No WA', 'contact');
        PengaturanToko::set('social_instagram', 'https://instagram.com/zyhcorner', 'IG', 'social');
        PengaturanToko::clearCache();

        // 1. Halaman Kontak
        $contactResponse = $this->get(route('contact'));
        $contactResponse->assertStatus(200);
        $contactResponse->assertSee('tel:+6281299887766', false);
        $contactResponse->assertSee('https://instagram.com/zyhcorner', false);

        // 2. Halaman FAQ
        $faqResponse = $this->get(route('faq'));
        $faqResponse->assertStatus(200);
        $faqResponse->assertSee('https://wa.me/6281299887766', false);

        $homeResponse = $this->get(route('home'));
        $homeResponse->assertStatus(200);
        $homeResponse->assertDontSee('(+62) 8123456789', false);
        $homeResponse->assertSee('href="https://wa.me/6281299887766"', false);
    }
}
