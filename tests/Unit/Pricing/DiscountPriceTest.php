<?php

namespace Tests\Unit\Pricing;

use App\Models\Diskon;
use App\Models\Produk;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class DiscountPriceTest extends TestCase
{
    #[DataProvider('prices')]
    public function test_discounted_price_never_charges_more_than_expected_or_goes_negative(string $type, int $value, int $price, float $expected): void
    {
        $discount = new Diskon(['discount_type' => $type, 'discount_value' => $value]);
        $discount->setRelation('product', new Produk(['price' => $price]));

        $this->assertSame($expected, (float) $discount->discounted_price);
    }

    public static function prices(): array
    {
        return [
            'zero percent' => ['persen', 0, 100000, 100000.0],
            'percentage' => ['persen', 25, 100000, 75000.0],
            'full discount' => ['persen', 100, 100000, 0.0],
            'fixed amount' => ['nominal', 10000, 65000, 55000.0],
            'fixed discount exceeds price' => ['nominal', 90000, 65000, 0.0],
            'free product' => ['nominal', 1000, 0, 0.0],
        ];
    }

    public function test_deleted_product_relation_has_no_charge(): void
    {
        $discount = new Diskon(['discount_type' => 'persen', 'discount_value' => 25]);
        $discount->setRelation('product', null);
        $this->assertSame(0, $discount->discounted_price);
        $this->assertSame(0, $discount->discount_amount);
    }
}
