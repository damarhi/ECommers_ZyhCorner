<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use App\Models\Diskon;
use App\Models\Produk;
use Carbon\Carbon;

class PengisiDiskon extends Seeder
{
    public function run(): void
    {
        $products = Produk::all();

        if ($products->isEmpty()) {
            return;
        }

        $samplePromos = [
            [
                'discount_name' => 'Promo Spesial 20%',
                'discount_type' => 'persen',
                'discount_value' => 20,
                'start_date' => Carbon::now()->subDays(5)->format('Y-m-d'),
                'end_date' => Carbon::now()->addDays(20)->format('Y-m-d'),
                'status' => 'Aktif',
            ],
            [
                'discount_name' => 'Flash Sale Rp 15.000',
                'discount_type' => 'nominal',
                'discount_value' => 15000,
                'start_date' => Carbon::now()->subDays(2)->format('Y-m-d'),
                'end_date' => Carbon::now()->addDays(10)->format('Y-m-d'),
                'status' => 'Aktif',
            ],
            [
                'discount_name' => 'Diskon Akhir Pekan 10%',
                'discount_type' => 'persen',
                'discount_value' => 10,
                'start_date' => Carbon::now()->subDays(1)->format('Y-m-d'),
                'end_date' => Carbon::now()->addDays(5)->format('Y-m-d'),
                'status' => 'Aktif',
            ],
            [
                'discount_name' => 'Promo Pelanggan Baru Rp 10.000',
                'discount_type' => 'nominal',
                'discount_value' => 10000,
                'start_date' => Carbon::now()->subMonth()->format('Y-m-d'),
                'end_date' => Carbon::now()->subDays(1)->format('Y-m-d'),
                'status' => 'Nonaktif',
            ],
        ];

        foreach ($samplePromos as $index => $promo) {
            $product = $products[$index % $products->count()];
            
            Diskon::firstOrCreate(
                [
                    'product_id' => $product->product_id,
                    'discount_name' => $promo['discount_name'],
                ],
                array_merge($promo, [
                    'product_id' => $product->product_id,
                ])
            );
        }
    }
}
