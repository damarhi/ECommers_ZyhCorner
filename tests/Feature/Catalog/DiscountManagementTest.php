<?php

namespace Tests\Feature\Catalog;

use App\Models\Diskon;
use App\Models\User;
use PHPUnit\Framework\Attributes\DataProvider;

class DiscountManagementTest extends CatalogTestCase
{
    private function discountInput(array $attributes = []): array
    {
        return array_replace(['nama_diskon' => 'Seasonal Promotion', 'tipe_diskon' => 'persen', 'nilai_diskon' => 20, 'status' => 'Aktif'], $attributes);
    }

    public function test_discount_can_target_single_or_multiple_products_without_duplicate_rows(): void
    {
        $this->admin();
        $first = $this->product();
        $second = $this->product(['nama_produk' => 'Chocolate Cake']);
        $this->post(route('discounts.store'), $this->discountInput(['id_produk' => [$first->id_produk, $second->id_produk, $first->id_produk]]))
            ->assertRedirect(route('discounts.index'))->assertSessionHasNoErrors();
        $this->assertDatabaseCount('diskons', 2);
        foreach ([$first, $second] as $product) {
            $this->assertDatabaseHas('diskons', ['id_produk' => $product->id_produk, 'nama_diskon' => 'Seasonal Promotion', 'nilai_diskon' => 20]);
            $this->get(route('product.detail', $product))->assertOk()->assertSee('Rp. 40.000')->assertSee('20% OFF');
        }
        $this->post(route('discounts.store'), $this->discountInput(['id_produk' => $first->id_produk, 'nama_diskon' => 'Scalar Selection']))
            ->assertRedirect(route('discounts.index'));
        $this->assertDatabaseHas('diskons', ['id_produk' => $first->id_produk, 'nama_diskon' => 'Scalar Selection']);
    }

    public static function pricingBoundaries(): array
    {
        return [
            'zero percent' => ['persen', 0, 'Rp. 50.000'],
            'full percent' => ['persen', 100, 'Rp. 0'],
            'nominal exceeds price' => ['nominal', 50001, 'Rp. 0'],
            'nominal exact price' => ['nominal', 50000, 'Rp. 0'],
        ];
    }

    #[DataProvider('pricingBoundaries')]
    public function test_discount_price_never_becomes_negative(string $type, int $value, string $price): void
    {
        $this->admin();
        $product = $this->product();
        $this->post(route('discounts.store'), $this->discountInput(['id_produk' => $product->id_produk, 'tipe_diskon' => $type, 'nilai_diskon' => $value]))
            ->assertRedirect(route('discounts.index'))->assertSessionHasNoErrors();
        $this->get(route('product.detail', $product))->assertOk()->assertSee($price)->assertDontSee('Rp. -');
    }

    public static function invalidDiscounts(): array
    {
        return [
            'over hundred' => [['nilai_diskon' => 101], 'nilai_diskon'],
            'negative value' => [['nilai_diskon' => -1], 'nilai_diskon'],
            'nonnumeric value' => [['nilai_diskon' => 'free'], 'nilai_diskon'],
            'missing name' => [['nama_diskon' => null], 'nama_diskon'],
            'long name' => [['nama_diskon' => str_repeat('a', 256)], 'nama_diskon'],
            'unknown type' => [['tipe_diskon' => 'invalid'], 'tipe_diskon'],
            'unknown status' => [['status' => 'invalid'], 'status'],
            'invalid start date' => [['tanggal_mulai' => 'invalid'], 'tanggal_mulai'],
            'reversed dates' => [['tanggal_mulai' => '2026-08-16', 'tanggal_selesai' => '2026-08-15'], 'tanggal_selesai'],
        ];
    }

    #[DataProvider('invalidDiscounts')]
    public function test_invalid_discount_create_and_update_are_non_mutating(array $changes, string $field): void
    {
        $this->admin();
        $product = $this->product();
        $discount = Diskon::create($this->discountInput(['id_produk' => $product->id_produk]));
        $payload = $this->discountInput(['id_produk' => $product->id_produk] + $changes);
        $this->postJson(route('discounts.store'), $payload)->assertUnprocessable()->assertJsonValidationErrors($field);
        $this->putJson(route('discounts.update', $discount), $payload)->assertUnprocessable()->assertJsonValidationErrors($field);
        $this->assertDatabaseCount('diskons', 1);
        $this->assertDatabaseHas('diskons', ['id_diskon' => $discount->id_diskon, 'nilai_diskon' => 20, 'nama_diskon' => 'Seasonal Promotion']);
    }

    public function test_invalid_product_selection_does_not_partially_create_discounts(): void
    {
        $this->admin();
        $product = $this->product();
        foreach ([[], [$product->id_produk, 999999]] as $ids) {
            $this->postJson(route('discounts.store'), $this->discountInput(['id_produk' => $ids]))->assertUnprocessable();
        }
        $this->assertDatabaseCount('diskons', 0);
    }

    public function test_discount_start_and_end_dates_are_inclusive(): void
    {
        $this->admin();
        $product = $this->product();
        $this->post(route('discounts.store'), $this->discountInput(['id_produk' => $product->id_produk, 'tanggal_mulai' => '2026-08-15', 'tanggal_selesai' => '2026-08-16']))
            ->assertRedirect(route('discounts.index'));
        foreach (['2026-08-14 23:59:59' => false, '2026-08-15 00:00:00' => true, '2026-08-16 23:59:59' => true, '2026-08-17 00:00:00' => false] as $time => $active) {
            $this->travelTo(\Carbon\Carbon::parse($time, config('app.timezone')));
            $response = $this->get(route('product.detail', $product))->assertOk();
            if ($active) {
                $response->assertSee('Rp. 40.000')->assertSee('20% OFF');
            } else {
                $response->assertSee('Rp. 50.000')->assertDontSee('20% OFF');
            }
        }
    }

    public function test_update_toggle_delete_change_public_price_and_discount_filter(): void
    {
        $this->admin();
        $product = $this->product();
        $this->product(['nama_produk' => 'Undiscounted Pastry']);
        $discount = Diskon::create($this->discountInput(['id_produk' => $product->id_produk]));
        $this->get(route('products.index', ['diskon' => 1]))->assertOk()->assertSee('Butter Croissant')->assertSee('Seasonal Promotion')->assertDontSee('Undiscounted Pastry');
        $this->put(route('discounts.update', $discount), $this->discountInput(['id_produk' => $product->id_produk, 'tipe_diskon' => 'nominal', 'nilai_diskon' => 10000]))
            ->assertRedirect(route('discounts.index'));
        $this->get(route('product.detail', $product))->assertSee('Rp. 40.000')->assertSee('Hemat Rp 10.000');
        $this->post(route('discounts.toggle', $discount))->assertRedirect(route('discounts.index'));
        $this->assertDatabaseHas('diskons', ['id_diskon' => $discount->id_diskon, 'status' => 'Nonaktif']);
        $this->get(route('product.detail', $product))->assertSee('Rp. 50.000')->assertDontSee('Hemat Rp 10.000');
        $this->post(route('discounts.toggle', $discount))->assertRedirect(route('discounts.index'));
        $this->get(route('product.detail', $product))->assertSee('Rp. 40.000');
        $this->delete(route('discounts.destroy', $discount))->assertRedirect(route('discounts.index'));
        $this->assertDatabaseCount('diskons', 0);
        $this->get(route('product.detail', $product))->assertSee('Rp. 50.000')->assertDontSee('Hemat Rp 10.000');
    }

    public function test_discount_filters_and_bulk_delete_preserve_unselected_rows(): void
    {
        $this->admin();
        $product = $this->product();
        $first = Diskon::create($this->discountInput(['id_produk' => $product->id_produk]));
        $other = Diskon::create($this->discountInput(['id_produk' => $product->id_produk, 'nama_diskon' => 'Inactive Nominal', 'status' => 'Nonaktif', 'tipe_diskon' => 'nominal']));
        $this->get(route('discounts.index', ['search' => 'Butter', 'status' => 'Aktif', 'tipe' => 'persen']))->assertOk()->assertSee('Seasonal Promotion')->assertDontSee('Inactive Nominal');
        $this->postJson(route('discounts.bulk-delete'), ['ids' => []])->assertUnprocessable();
        $this->postJson(route('discounts.bulk-delete'), ['ids' => [$first->id_diskon, 999999]])->assertUnprocessable();
        $this->assertDatabaseCount('diskons', 2);
        $this->post(route('discounts.bulk-delete'), ['ids' => [$first->id_diskon]])->assertRedirect(route('discounts.index'));
        $this->assertDatabaseHas('diskons', ['id_diskon' => $other->id_diskon]);
        $this->assertDatabaseMissing('diskons', ['id_diskon' => $first->id_diskon]);
    }

    public function test_cashier_cannot_change_discounts(): void
    {
        $product = $this->product();
        $discount = Diskon::create($this->discountInput(['id_produk' => $product->id_produk]));
        $this->actingAs(User::factory()->create(['role' => 'kasir']));
        $this->getJson(route('discounts.index'))->assertForbidden();
        $this->postJson(route('discounts.toggle', $discount))->assertForbidden();
        $this->deleteJson(route('discounts.destroy', $discount))->assertForbidden();
        $this->assertDatabaseHas('diskons', ['id_diskon' => $discount->id_diskon, 'status' => 'Aktif']);
    }
}
