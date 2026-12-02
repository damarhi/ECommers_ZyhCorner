<?php

namespace Tests\Feature\Catalog;

use App\Models\Pesanan;
use App\Models\User;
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
        $this->actingAs(User::factory()->create(['role' => 'pelanggan']));
        $product = $this->product(['bisa_custom_teks' => $eligible]);
        $this->postJson(route('checkout.post'), [
            'items' => [['id' => $product->id_produk, 'qty' => 1, 'bisa_custom_teks' => true, 'custom_text' => $text]],
            'address' => 'Jl. Bakery No. 42', 'payment_method' => 'COD', 'shipping_method' => 'Pick Up',
        ])->assertOk()->assertJsonPath('success', true);
        $order = Pesanan::sole();
        $item = $order->items[0];
        if ($expected === null) {
            $this->assertArrayNotHasKey('custom_text', $item);
        } else {
            $this->assertSame($expected, $item['custom_text']);
        }
        $this->assertSame($eligible, $item['bisa_custom_teks'] ?? false);
        $this->assertSame('7', $product->fresh()->status_produk);
    }

    public function test_custom_products_cannot_be_added_to_normal_checkout(): void
    {
        $this->actingAs(User::factory()->create(['role' => 'pelanggan']));
        $product = $this->product(['jenis_produk' => 'kustom']);
        $this->postJson(route('checkout.post'), [
            'items' => [['id' => $product->id_produk, 'qty' => 1]],
            'payment_method' => 'COD', 'shipping_method' => 'Pick Up',
        ])->assertStatus(400)->assertJsonPath('success', false);
        $this->assertDatabaseCount('pesanans', 0);
        $this->assertSame('8', $product->fresh()->status_produk);
    }
}
