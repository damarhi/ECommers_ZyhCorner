<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use App\Models\Spanduk;
use Illuminate\Support\Facades\Storage;

class PengisiSpanduk extends Seeder
{
    /**
     * Run the database seeds.
     */
    public function run(): void
    {
        // Sample default banner images (create directory if needed)
        Storage::disk('public')->makeDirectory('spanduk');

        $banners = [
            // Home Hero Spanduk 1
            [
                'banner_title' => 'Delicious & Fresh Cakes and Desserts',
                'subtitle' => 'Welcome to Zyh Corner - Sale up to 30% OFF',
                'banner_image' => 'banners/JMrYmKE9l5JHfJWWfbf5k0zNjjGZQZzNDKVWsG9N.png',
                'banner_position' => 'home_hero',
                'link_url' => '/shop',
                'sort_order' => 1,
                'status' => 'Aktif',
            ],
            // Home Hero Spanduk 2 (Slideshow)
            [
                'banner_title' => 'Special Artisanal Pastry & Bakery',
                'subtitle' => 'Fresh Every Day - Diskon Spesial 25% OFF',
                'banner_image' => 'banners/FwCnRdyIVKpLvKe5xCLVEujVcIgcvPxmU4LfZisj.png',
                'banner_position' => 'home_hero',
                'link_url' => '/shop',
                'sort_order' => 2,
                'status' => 'Aktif',
            ],

            // Shop Header Spanduk
            [
                'banner_title' => 'Sale of the Month - Potongan hingga 50%',
                'subtitle' => 'Best Deals - Potongan Spesial Bulan Ini',
                'banner_image' => 'banners/FwCnRdyIVKpLvKe5xCLVEujVcIgcvPxmU4LfZisj.png',
                'banner_position' => 'shop_header',
                'link_url' => '/shop',
                'sort_order' => 1,
                'status' => 'Aktif',
            ],

            // Custom Header Spanduk
            [
                'banner_title' => 'Kue Kustom Spesial Acara Anda',
                'subtitle' => 'Desain Kustom & Rasa Pilihan Terbaik',
                'banner_image' => 'banners/4KCToSkGBZDsUvU9Z8oBu13EhAQtABOn1oJhmOOa.png',
                'banner_position' => 'custom_header',
                'link_url' => '/custom-products',
                'sort_order' => 1,
                'status' => 'Aktif',
            ],

            // Pop-up / Middle Promo Spanduk
            [
                'banner_title' => 'Summer Sale 75% OFF',
                'subtitle' => 'Promo Diskon Terbatas Akhir Bulan',
                'banner_image' => 'banners/SZFG52k6XY9FraW8KrM9ZT1zpBSrurmlFdXxV2NI.png',
                'banner_position' => 'popup_promo',
                'link_url' => '/shop',
                'sort_order' => 1,
                'status' => 'Aktif',
            ],
        ];
        foreach ($banners as $b) {
            Spanduk::firstOrCreate(
                [
                    'banner_title' => $b['banner_title'],
                    'banner_position' => $b['banner_position'],
                ],
                $b
            );
        }
    }
}
