<?php

namespace Tests\Feature\Security;

use App\Models\Kategori;
use App\Models\Produk;
use App\Models\Pengguna;
use DOMDocument;
use DOMXPath;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class RenderedPayloadSecurityTest extends TestCase
{
    use RefreshDatabase;

    public function test_customer_data_cannot_create_executable_elements_in_settings_or_product_detail(): void
    {
        $payload = '</script><script data-injected="yes">window.payloadExecuted=true</script><img src=x onerror="window.payloadExecuted=true">';
        $customer = Pengguna::factory()->create([
            'name' => 'Buyer '.$payload,
            'address' => "First line\nSecond line ".$payload,
        ]);
        $category = Kategori::create(['category_name' => 'Cake', 'category_image' => 'dummy.png']);
        $product = Produk::create([
            'category_id' => $category->category_id,
            'product_type' => 'showcase',
            'product_name' => 'Cake '.$payload,
            'price' => 55000,
            'product_status' => '8',
        ]);

        foreach ([route('settings'), route('product.detail', $product->product_id)] as $url) {
            $response = $this->actingAs($customer)->get($url)->assertOk();
            $document = new DOMDocument;
            $previous = libxml_use_internal_errors(true);
            try {
                $document->loadHTML($response->getContent());
                $xpath = new DOMXPath($document);
                $this->assertSame(0, $xpath->query('//script[@data-injected="yes"] | //img[@onerror="window.payloadExecuted=true"]')->length);
            } finally {
                libxml_clear_errors();
                libxml_use_internal_errors($previous);
            }
        }
    }
}
