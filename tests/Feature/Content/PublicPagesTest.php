<?php

namespace Tests\Feature\Content;

use App\Models\StoreSetting;
use Tests\Feature\Catalog\CatalogTestCase;

class PublicPagesTest extends CatalogTestCase
{
    public function test_about_page_explains_store_identity_without_authentication(): void
    {
        $this->get(route('about'))->assertOk()->assertSee('About Us')->assertSee('100% Trusted Organic Food Store');
    }

    public function test_faq_exposes_ordering_guidance_without_authentication(): void
    {
        $this->get(route('faq'))->assertOk()->assertSee('FAQ')->assertSee('Bagaimana cara melakukan pemesanan kue di Zyh Corner?');
    }

    public function test_contact_page_displays_established_default_contact_details(): void
    {
        $this->get(route('contact'))->assertOk()->assertSee('Contact Us - Zyh Corner')
            ->assertSee('Jl. Pemda, Pangkalan Kerinci Kota, Kec. Pangkalan Kerinci, Kabupaten Pelalawan, Riau 28654')
            ->assertSee('zyhcorner@gmail.com')->assertSee('(+62) 812-3456-789')->assertSee('Send Message');
    }

    public function test_contact_information_and_links_follow_store_settings(): void
    {
        StoreSetting::set('store_address', 'Jl. Bakery No. 42');
        StoreSetting::set('store_email', 'hello@example.test');
        StoreSetting::set('store_phone', '081234567890');
        StoreSetting::set('social_instagram', 'https://instagram.com/bakery_test');
        $this->get(route('contact'))->assertOk()->assertSee('Jl. Bakery No. 42')->assertSee('hello@example.test')
            ->assertSee('mailto:hello@example.test', false)->assertSee('tel:+6281234567890', false)
            ->assertSee('https://instagram.com/bakery_test', false)->assertDontSee('zyhcorner@gmail.com');
    }
}
