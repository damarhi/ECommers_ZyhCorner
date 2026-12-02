<?php

namespace Tests\Feature\Catalog;

use PHPUnit\Framework\Attributes\DataProvider;

class ProductDetailTest extends CatalogTestCase
{
    public static function stockMessages(): array
    {
        return [
            'ready stock' => ['8', 'Tersedia: 8 unit', '8 unit (Ready Stock / Siap Kirim)'],
            'low stock boundary' => ['3', 'Sisa 3 unit lagi (Segera Habis!)', 'Sisa 3 unit (Segera Habis)'],
            'above low stock boundary' => ['4', 'Tersedia: 4 unit', '4 unit (Ready Stock / Siap Kirim)'],
            'last item' => ['1', 'Sisa 1 unit lagi (Segera Habis!)', 'Sisa 1 unit (Segera Habis)'],
            'empty' => ['0', 'Stok Habis', 'Habis (Sedang Diproduksi Ulang)'],
        ];
    }

    #[DataProvider('stockMessages')]
    public function test_detail_communicates_stock_quantity_and_availability(string $stock, string $availability, string $specification): void
    {
        $product = $this->product(['status_produk' => $stock]);
        $this->get(route('product.detail', $product))->assertOk()->assertSee('Butter Croissant')
            ->assertSee($availability)->assertSee($specification);
    }

    public function test_signature_identity_is_visible_only_for_curated_product(): void
    {
        $signature = $this->product(['nama_produk' => 'Royal Velvet Cake', 'is_signature' => true]);
        $this->get(route('product.detail', $signature))->assertOk()->assertSee('Zyh Signature');
        $signature->update(['is_signature' => false]);
        $response = $this->get(route('product.detail', $signature))->assertOk()->assertViewHas('product', fn ($product) => ! $product->is_signature);
        $document = new \DOMDocument();
        @$document->loadHTML($response->getContent());
        $panel = (new \DOMXPath($document))->query('//h1/parent::*')->item(0);
        $this->assertNotNull($panel);
        $this->assertStringNotContainsString('Zyh Signature', $panel->textContent);
    }

    public function test_expired_signature_detail_shows_date_and_empty_stock(): void
    {
        $product = $this->product(['is_signature' => true, 'tanggal_expired' => '2026-08-14']);
        $this->get(route('product.detail', $product))->assertOk()->assertSee('Expired')->assertSee('14 Aug 2026')->assertSee('Stok Habis');
        $this->assertDatabaseHas('produks', ['id_produk' => $product->id_produk, 'status_produk' => '0']);
    }

    public function test_custom_detail_offers_whatsapp_consultation_instead_of_normal_purchase(): void
    {
        $product = $this->product(['nama_produk' => 'Three Tier Wedding Cake', 'jenis_produk' => 'kustom', 'harga' => 750000]);
        $this->get(route('product.detail', $product))->assertOk()->assertSee('Pre-Order / Dibuat Sesuai Pesanan')
            ->assertSee('Pre-Order (Dibuat Sesuai Pesanan)')->assertSee('Pesan via WhatsApp')->assertDontSee('Beli Sekarang');
    }

    public function test_custom_query_keeps_existing_consultation_entry_point(): void
    {
        $product = $this->product();
        $this->get(route('product.detail', ['id' => $product->id_produk, 'custom' => 1]))->assertOk()
            ->assertSee('Custom Products')->assertSee('Pesan via WhatsApp')->assertDontSee('Beli Sekarang');
    }

    public function test_related_products_exclude_current_product_duplicates_and_other_catalog_type(): void
    {
        $category = $this->category();
        $current = $this->product(['id_kategori' => $category->id_kategori, 'nama_produk' => 'Current Cake']);
        $same = $this->product(['id_kategori' => $category->id_kategori, 'nama_produk' => 'Same Category Cake']);
        $fallback = $this->product(['nama_produk' => 'Fallback Cake', 'jenis_produk' => null]);
        $this->product(['id_kategori' => $category->id_kategori, 'nama_produk' => 'Other Type Cake', 'jenis_produk' => 'kustom']);
        $response = $this->get(route('product.detail', $current))->assertOk()->assertSee('Same Category Cake')->assertSee('Fallback Cake')->assertDontSee('Other Type Cake');
        $ids = $response->viewData('relatedProducts')->pluck('id_produk')->all();
        $this->assertEqualsCanonicalizing([$same->id_produk, $fallback->id_produk], $ids);
        $this->assertNotContains($current->id_produk, $ids);
        $this->assertSame(count($ids), count(array_unique($ids)));
    }

    public function test_missing_product_returns_not_found(): void
    {
        $this->get(route('product.detail', 999999))->assertNotFound();
    }
}
