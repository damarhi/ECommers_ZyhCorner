<?php

namespace Tests\Feature\Security;

use App\Models\Kategori;
use App\Models\Produk;
use App\Models\User;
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
        $customer = User::factory()->create([
            'nama' => 'Buyer '.$payload,
            'alamat' => "First line\nSecond line ".$payload,
        ]);
        $category = Kategori::create(['nama_kategori' => 'Cake', 'gambar_kategori' => 'dummy.png']);
        $product = Produk::create([
            'id_kategori' => $category->id_kategori,
            'jenis_produk' => 'showcase',
            'nama_produk' => 'Cake '.$payload,
            'harga' => 55000,
            'status_produk' => '8',
        ]);

        foreach ([route('settings'), route('product.detail', $product->id_produk)] as $url) {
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
