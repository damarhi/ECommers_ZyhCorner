<?php

namespace Tests\Feature\Catalog;

use App\Models\Pesanan;
use App\Models\Pengguna;
use PHPUnit\Framework\Attributes\DataProvider;

class CustomCakeTextCheckoutTest extends CatalogTestCase
{
    public static function customTextCases(): array
    {
        return [
            'ordinary text' => ['Thank you for everything', 'Thank you for everything', true],
            'strip markup' => ['  <b>Thank you</b>  ', 'Thank you', true],
            'unicode length boundary' => [str_repeat('é', 201), str_repeat('é', 200), true],
            'empty text' => ['   ', null, true],
            'client cannot enable custom text' => ['Unpermitted message', null, false],
        ];
    }

    #[DataProvider('customTextCases')]
    public function test_checkout_persists_only_server_eligible_sanitized_custom_text(string $text, ?string $expected, bool $eligible): void
    {
        $this->actingAs(Pengguna::factory()->create(['role' => 'pelanggan']));
        $product = $this->product(['allows_custom_text' => $eligible]);
        $this->postJson(route('checkout.post'), [
            'items' => [['id' => $product->product_id, 'qty' => 1, 'bisa_custom_teks' => true, 'custom_text' => $text]],
            'address' => 'Jl. Bakery No. 42', 'payment_method' => 'COD', 'shipping_method' => 'Pick Up',
        ])->assertOk()->assertJsonPath('success', true);
        $detail = Pesanan::sole()->orderDetails()->sole();
        $this->assertSame($expected, $detail->custom_text);
        $this->assertSame('7', $product->fresh()->product_status);
    }

    public function test_custom_products_cannot_be_added_to_normal_checkout(): void
    {
        $this->actingAs(Pengguna::factory()->create(['role' => 'pelanggan']));
        $product = $this->product(['product_type' => 'kustom']);
        $this->postJson(route('checkout.post'), [
            'items' => [['id' => $product->product_id, 'qty' => 1]],
            'payment_method' => 'COD', 'shipping_method' => 'Pick Up',
        ])->assertStatus(400)->assertJsonPath('success', false);
        $this->assertDatabaseCount('pesanan', 0);
        $this->assertSame('8', $product->fresh()->product_status);
    }
}
