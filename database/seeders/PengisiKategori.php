<?php

namespace Database\Seeders;

use App\Models\Kategori;
use App\Models\Produk;
use Illuminate\Database\Seeder;

class PengisiKategori extends Seeder
{
    /**
     * Run the database seeds.
     */
    public function run(): void
    {
        $categoriesData = [
            [
                'category_name' => 'Kue & Cake',
                'category_image' => 'kategori_images/kategori_cake.png',
            ],
            [
                'category_name' => 'Roti & Pastry',
                'category_image' => 'kategori_images/kategori_pastry.png',
            ],
            [
                'category_name' => 'Dessert & Buah Segar',
                'category_image' => 'kategori_images/kategori_dessert.png',
            ],
            [
                'category_name' => 'Produk Kustom & Gift',
                'category_image' => 'kategori_images/kategori_kustom.png',
            ],
            [
                'category_name' => 'Cemilan & Snack',
                'category_image' => 'kategori_images/kategori_snack.png',
            ],
        ];

        $categoryModels = [];
        foreach ($categoriesData as $data) {
            $categoryModels[$data['category_name']] = Kategori::firstOrCreate(
                ['category_name' => $data['category_name']],
                ['category_image' => $data['category_image']]
            );
        }

        // Terapkan/Assign kategori ke setiap produk yang ada berdasarkan kata kunci atau kategori default
        $kueCakeId = $categoryModels['Kue & Cake']->category_id;
        $rotiPastryId = $categoryModels['Roti & Pastry']->category_id;
        $dessertId = $categoryModels['Dessert & Buah Segar']->category_id;
        $kustomId = $categoryModels['Produk Kustom & Gift']->category_id;
        $snackId = $categoryModels['Cemilan & Snack']->category_id;

        $allProducts = Produk::all();

        foreach ($allProducts as $product) {
            $nameLower = strtolower($product->product_name);
            $type = strtolower($product->product_type ?? '');

            if ($type === 'kustom' || str_contains($nameLower, 'custom') || str_contains($nameLower, 'kustom')) {
                $product->category_id = $kustomId;
            } elseif (
                str_contains($nameLower, 'salad') || 
                str_contains($nameLower, 'fruit') || 
                str_contains($nameLower, 'tiramisu') || 
                str_contains($nameLower, 'parfait') || 
                str_contains($nameLower, 'dessert') ||
                str_contains($nameLower, 'pudding') ||
                str_contains($nameLower, 'yogurt')
            ) {
                $product->category_id = $dessertId;
            } elseif (
                str_contains($nameLower, 'cake') || 
                str_contains($nameLower, 'cheesecake') || 
                str_contains($nameLower, 'chiffon') || 
                str_contains($nameLower, 'red velvet')
            ) {
                $product->category_id = $kueCakeId;
            } elseif (
                str_contains($nameLower, 'tart') || 
                str_contains($nameLower, 'brownies') || 
                str_contains($nameLower, 'flan') || 
                str_contains($nameLower, 'slice') || 
                str_contains($nameLower, 'pie') || 
                str_contains($nameLower, 'puff') || 
                str_contains($nameLower, 'eclair') || 
                str_contains($nameLower, 'roll') || 
                str_contains($nameLower, 'donut') || 
                str_contains($nameLower, 'croissant') ||
                str_contains($nameLower, 'bread') ||
                str_contains($nameLower, 'pastry') ||
                str_contains($nameLower, 'pain')
            ) {
                $product->category_id = $rotiPastryId;
            } else {
                // Default ke Kue & Cake atau Snack jika tidak cocok kata kunci
                $product->category_id = ($product->product_id % 2 === 0) ? $snackId : $kueCakeId;
            }

            $product->save();
        }
    }
}
