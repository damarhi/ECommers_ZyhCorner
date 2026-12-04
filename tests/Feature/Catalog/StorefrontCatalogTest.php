<?php

namespace Tests\Feature\Catalog;

use PHPUnit\Framework\Attributes\DataProvider;

class StorefrontCatalogTest extends CatalogTestCase
{
    public function test_showcase_and_custom_catalogs_separate_products_including_legacy_showcase(): void
    {
        $this->product(['product_name' => 'Regular Showcase']);
        $this->product(['product_name' => 'Legacy Showcase', 'product_type' => null]);
        $this->product(['product_name' => 'Wedding Consultation', 'product_type' => 'kustom']);

        $this->get(route('shop'))->assertOk()->assertSee('Regular Showcase')
            ->assertSee('Legacy Showcase')->assertDontSee('Wedding Consultation');
        $this->get(route('custom-products'))->assertOk()->assertSee('Wedding Consultation')
            ->assertDontSee('Regular Showcase')->assertDontSee('Legacy Showcase');
    }

    public static function searchableFields(): array
    {
        return [['Croissant'], ['handmade'], ['Artisan Bakery']];
    }

    #[DataProvider('searchableFields')]
    public function test_search_matches_name_description_and_category(string $keyword): void
    {
        $category = $this->category();
        $this->product(['category_id' => $category->category_id]);
        $this->product(['product_name' => 'Unrelated Biscuit', 'description' => 'Crisp cookie']);

        $this->get(route('shop', ['search' => $keyword]))->assertOk()
            ->assertSee('Butter Croissant')->assertDontSee('Unrelated Biscuit');
    }

    public function test_price_boundaries_category_and_stock_priority_are_combined(): void
    {
        $category = $this->category();
        $this->product(['product_name' => 'Sold Out Bargain', 'price' => 50000, 'product_status' => '0', 'category_id' => $category->category_id]);
        $this->product(['product_name' => 'Available Premium', 'price' => 100000, 'category_id' => $category->category_id]);
        $this->product(['product_name' => 'Below Minimum', 'price' => 49999, 'category_id' => $category->category_id]);
        $this->product(['product_name' => 'Above Maximum', 'price' => 100001, 'category_id' => $category->category_id]);
        $this->product(['product_name' => 'Other Category', 'price' => 75000]);

        $this->get(route('shop', ['category' => $category->category_id, 'min_price' => '50.000', 'max_price' => '100.000', 'sort_by' => 'price_asc']))
            ->assertOk()->assertSeeInOrder(['Available Premium', 'Sold Out Bargain'])
            ->assertDontSee('Below Minimum')->assertDontSee('Above Maximum')->assertDontSee('Other Category');
    }

    public function test_minimum_only_and_maximum_only_filters_are_inclusive(): void
    {
        $this->product(['product_name' => 'Affordable Pastry', 'price' => 25000]);
        $this->product(['product_name' => 'Premium Pastry', 'price' => 75000]);
        $this->get(route('shop', ['min_price' => 75000]))->assertOk()->assertSee('Premium Pastry')->assertDontSee('Affordable Pastry');
        $this->get(route('shop', ['max_price' => 25000]))->assertOk()->assertSee('Affordable Pastry')->assertDontSee('Premium Pastry');
    }

    public function test_custom_search_price_range_and_price_sort_are_applied(): void
    {
        $category = $this->category(['category_name' => 'Wedding Cakes']);
        foreach ([50000 => 'Mini Wedding', 150000 => 'Medium Wedding', 200000 => 'Large Wedding', 300000 => 'Luxury Wedding'] as $price => $name) {
            $this->product(['product_name' => $name, 'price' => $price, 'product_type' => 'kustom', 'category_id' => $category->category_id]);
        }
        $this->get(route('custom-products', ['search' => 'Wedding', 'category' => $category->category_id, 'min_price' => '100.000', 'max_price' => '200.000', 'sort_by' => 'price_desc']))
            ->assertOk()->assertSeeInOrder(['Large Wedding', 'Medium Wedding'])
            ->assertDontSee('Mini Wedding')->assertDontSee('Luxury Wedding');
    }

    public function test_empty_catalog_and_search_have_no_matching_products(): void
    {
        $this->get(route('shop'))->assertOk();
        $this->get(route('custom-products'))->assertOk();
        $this->product(['product_name' => 'Existing Pastry']);
        $this->get(route('shop', ['search' => 'unmatchable']))->assertOk()->assertDontSee('Existing Pastry');
        $this->getJson(route('search.suggestions', ['q' => 'unmatchable']))->assertOk()->assertExactJson([]);
    }

    public static function shortQueries(): array
    {
        return [[''], ['a'], [' ']];
    }

    #[DataProvider('shortQueries')]
    public function test_suggestions_ignore_queries_shorter_than_two_characters(string $query): void
    {
        $this->product();
        $this->getJson(route('search.suggestions', ['q' => $query]))->assertOk()->assertExactJson([]);
    }

    public function test_suggestions_return_public_product_data_custom_price_range_and_detail_destination(): void
    {
        $category = $this->category(['category_name' => 'Dessert']);
        $product = $this->product(['product_name' => 'Tiramisu Layer Cake', 'category_id' => $category->category_id, 'product_type' => 'kustom', 'price' => 45000, 'max_price' => 85000]);
        $this->getJson(route('search.suggestions', ['q' => 'Tiramisu']))->assertOk()->assertExactJson([[
            'id' => $product->product_id, 'name' => 'Tiramisu Layer Cake', 'category' => 'Dessert',
            'price' => 'Rp. 45.000 - Rp. 85.000', 'image' => null,
            'url' => route('product.detail', $product->product_id) . '?custom=1', 'stok' => '8', 'is_kustom' => true,
        ]]);
    }

    public function test_suggestions_limit_results_and_prioritize_stock(): void
    {
        $this->product(['product_name' => 'Cake Sold Out', 'product_status' => '0']);
        for ($i = 1; $i <= 7; $i++) {
            $this->product(['product_name' => 'Cake Available ' . $i]);
        }
        $response = $this->getJson(route('search.suggestions', ['q' => 'Cake']))->assertOk()->assertJsonCount(6);
        foreach ($response->json() as $suggestion) {
            $this->assertNotSame('Cake Sold Out', $suggestion['name']);
            $this->assertSame('8', $suggestion['stok']);
        }
    }

    public function test_public_pagination_retains_filters_and_second_page_is_disjoint(): void
    {
        for ($i = 1; $i <= 17; $i++) {
            $this->product(['product_name' => sprintf('Paginated Cake %02d', $i), 'price' => $i * 1000]);
        }
        $query = ['search' => 'Paginated', 'sort_by' => 'price_asc', 'min_price' => 1000];
        $first = $this->get(route('shop', $query))->assertOk()->assertSee('Paginated Cake 01')->assertDontSee('Paginated Cake 17');
        $first->assertSee('search=Paginated', false)->assertSee('sort_by=price_asc', false)->assertSee('min_price=1000', false);
        $this->get(route('shop', $query + ['page' => 2]))->assertOk()->assertSee('Paginated Cake 17')->assertDontSee('Paginated Cake 01');
    }
}
