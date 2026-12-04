<?php

namespace Tests\Feature\Catalog;

use App\Models\Diskon;
use App\Models\Pengguna;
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
        $second = $this->product(['product_name' => 'Chocolate Cake']);
        $this->post(route('discounts.store'), $this->discountInput(['id_produk' => [$first->product_id, $second->product_id, $first->product_id]]))
            ->assertRedirect(route('discounts.index'))->assertSessionHasNoErrors();
        $this->assertDatabaseCount('diskon', 2);
        foreach ([$first, $second] as $product) {
            $this->assertDatabaseHas('diskon', ['product_id' => $product->product_id, 'discount_name' => 'Seasonal Promotion', 'discount_value' => 20]);
            $this->get(route('product.detail', $product))->assertOk()->assertSee('Rp. 40.000')->assertSee('20% OFF');
        }
        $this->post(route('discounts.store'), $this->discountInput(['id_produk' => $first->product_id, 'nama_diskon' => 'Scalar Selection']))
            ->assertRedirect(route('discounts.index'));
        $this->assertDatabaseHas('diskon', ['product_id' => $first->product_id, 'discount_name' => 'Scalar Selection']);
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
        $this->post(route('discounts.store'), $this->discountInput(['id_produk' => $product->product_id, 'tipe_diskon' => $type, 'nilai_diskon' => $value]))
            ->assertRedirect(route('discounts.index'))->assertSessionHasNoErrors();
        $this->get(route('product.detail', $product))->assertOk()->assertSee($price)->assertDontSee('Rp. -');
    }

    public static function invalidDiscounts(): array
    {
        return [
            'over hundred' => [['discount_value' => 101], 'discount_value'],
            'negative value' => [['discount_value' => -1], 'discount_value'],
            'nonnumeric value' => [['discount_value' => 'free'], 'discount_value'],
            'missing name' => [['discount_name' => null], 'discount_name'],
            'long name' => [['discount_name' => str_repeat('a', 256)], 'discount_name'],
            'unknown type' => [['discount_type' => 'invalid'], 'discount_type'],
            'unknown status' => [['status' => 'invalid'], 'status'],
            'invalid start date' => [['start_date' => 'invalid'], 'start_date'],
            'reversed dates' => [['start_date' => '2026-08-16', 'end_date' => '2026-08-15'], 'end_date'],
        ];
    }

    #[DataProvider('invalidDiscounts')]
    public function test_invalid_discount_create_and_update_are_non_mutating(array $changes, string $field): void
    {
        $this->admin();
        $product = $this->product();
        $discount = Diskon::create($this->discountInput(['product_id' => $product->product_id]));
        $payload = $this->discountInput(['product_id' => $product->product_id] + $changes);
        $this->postJson(route('discounts.store'), $payload)->assertUnprocessable()->assertJsonValidationErrors($field);
        $this->putJson(route('discounts.update', $discount), $payload)->assertUnprocessable()->assertJsonValidationErrors($field);
        $this->assertDatabaseCount('diskon', 1);
        $this->assertDatabaseHas('diskon', ['discount_id' => $discount->discount_id, 'discount_value' => 20, 'discount_name' => 'Seasonal Promotion']);
    }

    public function test_invalid_product_selection_does_not_partially_create_discounts(): void
    {
        $this->admin();
        $product = $this->product();
        foreach ([[], [$product->product_id, 999999]] as $ids) {
            $this->postJson(route('discounts.store'), $this->discountInput(['id_produk' => $ids]))->assertUnprocessable();
        }
        $this->assertDatabaseCount('diskon', 0);
    }

    public function test_discount_start_and_end_dates_are_inclusive(): void
    {
        $this->admin();
        $product = $this->product();
        $this->post(route('discounts.store'), $this->discountInput(['id_produk' => $product->product_id, 'tanggal_mulai' => '2026-08-15', 'tanggal_selesai' => '2026-08-16']))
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
        $this->product(['product_name' => 'Undiscounted Pastry']);
        $discount = Diskon::create($this->discountInput(['product_id' => $product->product_id]));
        $this->get(route('products.index', ['diskon' => 1]))->assertOk()->assertSee('Butter Croissant')->assertSee('Seasonal Promotion')->assertDontSee('Undiscounted Pastry');
        $this->put(route('discounts.update', $discount), $this->discountInput(['id_produk' => $product->product_id, 'tipe_diskon' => 'nominal', 'nilai_diskon' => 10000]))
            ->assertRedirect(route('discounts.index'));
        $this->get(route('product.detail', $product))->assertSee('Rp. 40.000')->assertSee('Hemat Rp 10.000');
        $this->post(route('discounts.toggle', $discount))->assertRedirect(route('discounts.index'));
        $this->assertDatabaseHas('diskon', ['discount_id' => $discount->discount_id, 'status' => 'Nonaktif']);
        $this->get(route('product.detail', $product))->assertSee('Rp. 50.000')->assertDontSee('Hemat Rp 10.000');
        $this->post(route('discounts.toggle', $discount))->assertRedirect(route('discounts.index'));
        $this->get(route('product.detail', $product))->assertSee('Rp. 40.000');
        $this->delete(route('discounts.destroy', $discount))->assertRedirect(route('discounts.index'));
        $this->assertDatabaseCount('diskon', 0);
        $this->get(route('product.detail', $product))->assertSee('Rp. 50.000')->assertDontSee('Hemat Rp 10.000');
    }

    public function test_discount_filters_and_bulk_delete_preserve_unselected_rows(): void
    {
        $this->admin();
        $product = $this->product();
        $first = Diskon::create($this->discountInput(['product_id' => $product->product_id]));
        $other = Diskon::create($this->discountInput(['product_id' => $product->product_id, 'discount_name' => 'Inactive Nominal', 'status' => 'Nonaktif', 'discount_type' => 'nominal']));
        $this->get(route('discounts.index', ['search' => 'Butter', 'status' => 'Aktif', 'tipe' => 'persen']))->assertOk()->assertSee('Seasonal Promotion')->assertDontSee('Inactive Nominal');
        $this->postJson(route('discounts.bulk-delete'), ['ids' => []])->assertUnprocessable();
        $this->postJson(route('discounts.bulk-delete'), ['ids' => [$first->discount_id, 999999]])->assertUnprocessable();
        $this->assertDatabaseCount('diskon', 2);
        $this->post(route('discounts.bulk-delete'), ['ids' => [$first->discount_id]])->assertRedirect(route('discounts.index'));
        $this->assertDatabaseHas('diskon', ['discount_id' => $other->discount_id]);
        $this->assertDatabaseMissing('diskon', ['discount_id' => $first->discount_id]);
    }

    public function test_cashier_cannot_change_discounts(): void
    {
        $product = $this->product();
        $discount = Diskon::create($this->discountInput(['product_id' => $product->product_id]));
        $this->actingAs($this->createStaff(['role' => 'kasir']));
        $this->getJson(route('discounts.index'))->assertForbidden();
        $this->postJson(route('discounts.toggle', $discount))->assertForbidden();
        $this->deleteJson(route('discounts.destroy', $discount))->assertForbidden();
        $this->assertDatabaseHas('diskon', ['discount_id' => $discount->discount_id, 'status' => 'Aktif']);
    }
}
