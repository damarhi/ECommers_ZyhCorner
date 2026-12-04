<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use App\Models\ProdukKedaluwarsa;
use App\Models\Produk;
use Carbon\Carbon;

class PengisiProdukKedaluwarsa extends Seeder
{
    /**
     * Seed the produk_kadaluarsas table with realistic expired pastry & bakery records.
     */
    public function run(): void
    {
        $products = Produk::all();

        if ($products->isEmpty()) {
            return;
        }

        $records = [
            [
                'offset_index'    => 5, // Butter Croissant
                'expiry_date' => Carbon::now()->subDays(1)->format('Y-m-d'),
                'stock_quantity'     => 4,
                'action_status' => 'Perlu Tindakan',
                'notes'         => 'Croissant batch pagi kemarin tidak terjual, perlu dipindahkan dari rak display.',
            ],
            [
                'offset_index'    => 6, // Almond Danish Pastry
                'expiry_date' => Carbon::now()->subDays(2)->format('Y-m-d'),
                'stock_quantity'     => 3,
                'action_status' => 'Dimusnahkan',
                'notes'         => 'Sudah dimusnahkan dan dicatat pada log pembuangan limbah pastry.',
            ],
            [
                'offset_index'    => 8, // Fresh Fruit Tartlet
                'expiry_date' => Carbon::now()->format('Y-m-d'),
                'stock_quantity'     => 2,
                'action_status' => 'Perlu Tindakan',
                'notes'         => 'Buah segar mencapai batas konsumsi optimal hari ini, segera lakukan penarikan.',
            ],
            [
                'offset_index'    => 9, // Garlic Cheese Bread
                'expiry_date' => Carbon::now()->subDays(3)->format('Y-m-d'),
                'stock_quantity'     => 5,
                'action_status' => 'Diarsipkan',
                'notes'         => 'Telah dicatat sebagai evaluasi penurunan kuota produksi harian.',
            ],
            [
                'offset_index'    => 0, // Black Forest Cake Classic
                'expiry_date' => Carbon::now()->subDays(4)->format('Y-m-d'),
                'stock_quantity'     => 1,
                'action_status' => 'Diretur',
                'notes'         => 'Bahan krim dari supplier memiliki aroma asam sebelum masa tanggal expired.',
            ],
        ];

        foreach ($records as $item) {
            $product = $products[$item['offset_index'] % $products->count()];

            ProdukKedaluwarsa::firstOrCreate(
                [
                    'product_id'       => $product->product_id,
                    'expiry_date' => $item['expiry_date'],
                ],
                [
                    'product_id'       => $product->product_id,
                    'expiry_date' => $item['expiry_date'],
                    'stock_quantity'     => $item['stock_quantity'],
                    'action_status' => $item['action_status'],
                    'notes'         => $item['notes'],
                ]
            );
        }
    }
}
