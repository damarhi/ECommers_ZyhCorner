<?php

namespace Tests\Feature\Content;

use App\Models\PengaturanToko;
use Tests\Feature\Catalog\CatalogTestCase;

class PublicPagesTest extends CatalogTestCase
{
    public function test_about_page_explains_store_identity_without_authentication(): void
    {
        $this->get(route('about'))->assertOk()->assertSee('Tentang Kami')->assertSee('Toko Kue Organik Terpercaya');
    }

    public function test_faq_exposes_ordering_guidance_without_authentication(): void
    {
        $this->get(route('faq'))->assertOk()->assertSee('FAQ')->assertSee('Bagaimana cara melakukan pemesanan kue di Zyh Corner?');
    }

    public function test_privacy_policy_page_is_public_and_contains_required_google_oauth_disclosures(): void
    {
        $this->get('/privacy-policy')->assertOk()
            ->assertSee('Kebijakan Privasi')
            ->assertSee('ZyhCorner')
            ->assertSee('https://zyhcorner.com')
            ->assertSee('damarn.h46@gmail.com')
            ->assertSee('Google OAuth')
            ->assertSee('HTTPS');
    }

    public function test_contact_page_displays_established_default_contact_details(): void
    {
        $this->get(route('contact'))->assertOk()->assertSee('Kontak Kami - Zyh Corner')
            ->assertSee('Jl. Pemda, Pangkalan Kerinci Kota, Kec. Pangkalan Kerinci, Kabupaten Pelalawan, Riau 28654')
            ->assertSee('zyhcorner@gmail.com')->assertSee('(+62) 812-3456-789')->assertSee('Kirim Pesan');
    }

    public function test_contact_information_and_links_follow_store_settings(): void
    {
        PengaturanToko::set('store_address', 'Jl. Bakery No. 42');
        PengaturanToko::set('store_email', 'hello@example.test');
        PengaturanToko::set('store_phone', '081234567890');
        PengaturanToko::set('social_instagram', 'https://instagram.com/bakery_test');
        $this->get(route('contact'))->assertOk()->assertSee('Jl. Bakery No. 42')->assertSee('hello@example.test')
            ->assertSee('mailto:hello@example.test', false)->assertSee('tel:+6281234567890', false)
            ->assertSee('https://instagram.com/bakery_test', false)->assertDontSee('zyhcorner@gmail.com');
    }
}
