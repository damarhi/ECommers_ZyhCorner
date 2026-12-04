<?php

namespace Database\Seeders;

use App\Models\Kategori;
use App\Models\Produk;
use Illuminate\Database\Seeder;

class PengisiProduk extends Seeder
{
    /**
     * Run the database seeds.
     */
    public function run(): void
    {
        $kueCake = Kategori::where('category_name', 'Kue & Cake')->first();
        $rotiPastry = Kategori::where('category_name', 'Roti & Pastry')->first();
        $dessert = Kategori::where('category_name', 'Dessert & Buah Segar')->first();
        $kustom = Kategori::where('category_name', 'Produk Kustom & Gift')->first();
        $snack = Kategori::where('category_name', 'Cemilan & Snack')->first();

        $products = [
            // Kategori: Kue & Cake
            [
                'category_id' => $kueCake ? $kueCake->category_id : null,
                'product_name' => 'Black Forest Cake Classic',
                'price' => 125000,
                'product_status' => 'Tersedia',
                 'description' => 'Kue bolu cokelat klasik khas Jerman dengan lapisan krim segar dan buah ceri manis yang lembut.',
                 'allows_custom_text' => true,
                 'product_type' => 'showcase',
                'is_signature' => true,
                 'expiry_date' => now()->addDays(7),
                'photo_1' => 'products/about_cake_coffee.png',
                'photo_2' => null,
                'photo_3' => null,
                'photo_4' => null,
            ],
            [
                'category_id' => $kueCake ? $kueCake->category_id : null,
                'product_name' => 'Red Velvet Special Cream Cheese',
                'price' => 140000,
                'product_status' => 'Tersedia',
                'description' => 'Kue red velvet lembut dengan lapisan krim keju premium yang gurih, wangi dan manis seimbang.',
                'allows_custom_text' => true,
                'product_type' => 'showcase',
                'expiry_date' => now()->addDays(6),
                'photo_1' => 'products/about_cake_coffee.png',
                'photo_2' => 'products/about_cake_showcase.png',
                'photo_3' => null,
                'photo_4' => null,
            ],
            [
                'category_id' => $kueCake ? $kueCake->category_id : null,
                'product_name' => 'New York Baked Cheesecake',
                'price' => 150000,
                'product_status' => 'Tersedia',
                'description' => 'Cheesecake panggang otentik dengan tekstur lembut, padat dan lumer di mulut berbalut remah biskuit mentega.',
                'allows_custom_text' => false,
                'product_type' => 'showcase',
                'expiry_date' => now()->addDays(5),
                'photo_1' => 'products/about_cake_coffee.png',
                'photo_2' => 'products/about_cake_showcase.png',
                'photo_3' => 'products/about_cake_coffee.png',
                'photo_4' => null,
            ],
            [
                'category_id' => $kueCake ? $kueCake->category_id : null,
                'product_name' => 'Matcha Green Tea Layer Cake',
                'price' => 135000,
                'product_status' => 'Tersedia',
                'description' => 'Kue lapis teh hijau matcha Jepang asli dengan aroma menenangkan dan manis yang pas di setiap gigitan.',
                'allows_custom_text' => true,
                'product_type' => 'showcase',
                'expiry_date' => now()->addDays(7),
                'photo_1' => 'products/about_cake_coffee.png',
                'photo_2' => 'products/about_cake_showcase.png',
                'photo_3' => 'products/about_cake_coffee.png',
                'photo_4' => 'products/about_cake_showcase.png',
            ],

            // Kategori: Roti & Pastry
            [
                'category_id' => $rotiPastry ? $rotiPastry->category_id : null,
                'product_name' => 'Butter Croissant Paris',
                'price' => 22000,
                'product_status' => 'Tersedia',
                'description' => 'Croissant renyah berlapis dengan mentega Prancis aromatik berkualitas tinggi, renyah di luar dan lembut di dalam.',
                 'allows_custom_text' => false,
                 'product_type' => 'showcase',
                'is_signature' => true,
                 'expiry_date' => now()->addDays(3),
                'photo_2' => null,
                'photo_3' => null,
                'photo_4' => null,
            ],
            [
                'category_id' => $rotiPastry ? $rotiPastry->category_id : null,
                'product_name' => 'Pain Au Chocolat',
                'price' => 26000,
                'product_status' => 'Tersedia',
                'description' => 'Pastry renyah dengan isian cokelat hitam leleh premium di bagian tengahnya.',
                 'allows_custom_text' => false,
                 'product_type' => 'showcase',
                'is_signature' => true,
                 'expiry_date' => now()->addDays(3),
                'photo_2' => 'products/about_cake_showcase.png',
                'photo_3' => null,
                'photo_4' => null,
            ],
            [
                'category_id' => $rotiPastry ? $rotiPastry->category_id : null,
                'product_name' => 'Almond Danish Pastry',
                'price' => 28000,
                'product_status' => 'Tersedia',
                'description' => 'Pastry manis dengan krim custard lembut dan taburan kacang almond renyah yang dipanggang keemasan.',
                'allows_custom_text' => false,
                'product_type' => 'showcase',
                'expiry_date' => now()->addDays(3),
                'photo_1' => 'products/about_cake_coffee.png',
                'photo_2' => 'products/about_cake_showcase.png',
                'photo_3' => 'products/about_cake_coffee.png',
                'photo_4' => null,
            ],

            // Kategori: Dessert & Buah Segar
            [
                'category_id' => $dessert ? $dessert->category_id : null,
                'product_name' => 'Tiramisu Cup Tradizionale',
                'price' => 38000,
                'product_status' => 'Tersedia',
                'description' => 'Dessert khas Italia dalam cup dengan biskuit kopi ladyfinger dan keju mascarpone bertabur bubuk cokelat kakao murni.',
                'allows_custom_text' => false,
                'product_type' => 'showcase',
                'expiry_date' => now()->addDays(4),
                'photo_1' => 'products/about_cake_coffee.png',
                'photo_2' => 'products/about_cake_showcase.png',
                'photo_3' => 'products/about_cake_coffee.png',
                'photo_4' => 'products/about_cake_showcase.png',
            ],
            [
                'category_id' => $dessert ? $dessert->category_id : null,
                'product_name' => 'Fresh Fruit Tartlet',
                'price' => 32000,
                'product_status' => 'Tersedia',
                'description' => 'Tartlet mini renyah diisi krim vanilla dan dihias aneka potongan buah segar musiman segar.',
                'allows_custom_text' => false,
                'product_type' => 'showcase',
                'expiry_date' => now()->addDays(2),
                'photo_1' => 'products/about_cake_coffee.png',
                'photo_2' => null,
                'photo_3' => null,
                'photo_4' => null,
            ],

            // Kategori: Produk Kustom & Gift
            [
                'category_id' => $kustom ? $kustom->category_id : null,
                'product_name' => 'Custom Birthday Cake Tingkat',
                'price' => 250000,
                'product_status' => 'Tersedia',
                'description' => 'Kue ulang tahun bertingkat dengan desain kustom, pilihan warna tema, dan tulisan ucapan sesuai permintaan Anda.',
                'allows_custom_text' => true,
                'product_type' => 'kustom',
                'expiry_date' => now()->addDays(7),
                'photo_1' => 'products/about_cake_coffee.png',
                'photo_2' => 'products/about_cake_showcase.png',
                'photo_3' => null,
                'photo_4' => null,
            ],
            [
                'category_id' => $kustom ? $kustom->category_id : null,
                'product_name' => 'Custom Cupcake Box Hampers',
                'price' => 110000,
                'product_status' => 'Tersedia',
                'description' => 'Satu kotak hampers isi 6 cupcake lezat berhiaskan ornamen kustom dan kartu ucapan spesial.',
                'allows_custom_text' => true,
                'product_type' => 'kustom',
                'expiry_date' => now()->addDays(5),
                'photo_1' => 'products/about_cake_coffee.png',
                'photo_2' => 'products/about_cake_showcase.png',
                'photo_3' => 'products/about_cake_coffee.png',
                'photo_4' => null,
            ],

            // Kategori: Cemilan & Snack
            [
                'category_id' => $snack ? $snack->category_id : null,
                'product_name' => 'Cheese Sago Cookies',
                'price' => 45000,
                'product_status' => 'Tersedia',
                'description' => 'Kue kering sagu keju renyah lumer di mulut dengan parutan keju edam gurih khas Zyh Corner.',
                'allows_custom_text' => false,
                'product_type' => 'showcase',
                'expiry_date' => now()->addDays(30),
                'photo_1' => 'products/about_cake_coffee.png',
                'photo_2' => 'products/about_cake_showcase.png',
                'photo_3' => 'products/about_cake_coffee.png',
                'photo_4' => 'products/about_cake_showcase.png',
            ],
            [
                'category_id' => $snack ? $snack->category_id : null,
                'product_name' => 'Chocolate Almond Biscotti',
                'price' => 40000,
                'product_status' => 'Tersedia',
                'description' => 'Biskuit garing khas Italia panggang ganda dengan potongan almond renyah dan cokelat lezat, cocok untuk teman kopi.',
                'allows_custom_text' => false,
                'product_type' => 'showcase',
                'expiry_date' => now()->addDays(30),
                'photo_1' => 'products/about_cake_coffee.png',
                'photo_2' => 'products/about_cake_showcase.png',
                'photo_3' => 'products/about_cake_coffee.png',
                'photo_4' => 'products/about_cake_showcase.png',
            ],
        ];

        foreach ($products as $data) {
            Produk::updateOrCreate(
                ['product_name' => $data['product_name']],
                $data
            );
        }
    }
}
