<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use App\Models\Pesanan;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;

class PengisiPesanan extends Seeder
{
    /**
     * Seed the pesanans (orders/sales) table with dummy data.
     * Covers both Online and Offline sales types with various statuses.
     */
    public function run(): void
    {
        $pesanans = [
            // ── Online Orders ──────────────────────────────────────
            [
                'order_number'    => '#ZYH001',
                'sales_type' => 'Online',
                'customer_name'   => 'Siti Nurhaliza',
                'buyer_email'   => 'siti.nurhaliza@gmail.com',
                'payment_status'  => 'Paid',
                'order_status'    => 'selesai',
                'total'           => 185000.00,
                'created_at'      => Carbon::now()->subDays(30),
            ],
            [
                'order_number'    => '#ZYH002',
                'sales_type' => 'Online',
                'customer_name'   => 'Siti Nurhaliza',
                'buyer_email'   => 'siti.nurhaliza@gmail.com',
                'payment_status'  => 'Paid',
                'order_status'    => 'selesai',
                'total'           => 95000.00,
                'created_at'      => Carbon::now()->subDays(25),
            ],
            [
                'order_number'    => '#ZYH003',
                'sales_type' => 'Online',
                'customer_name'   => 'Budi Santoso',
                'buyer_email'   => 'budi.santoso@gmail.com',
                'payment_status'  => 'Paid',
                'order_status'    => 'delivered',
                'total'           => 120000.00,
                'created_at'      => Carbon::now()->subDays(20),
            ],
            [
                'order_number'    => '#ZYH004',
                'sales_type' => 'Online',
                'customer_name'   => 'Dewi Lestari',
                'buyer_email'   => 'dewi.lestari@gmail.com',
                'payment_status'  => 'Pending',
                'order_status'    => 'menunggu pembayaran',
                'total'           => 250000.00,
                'created_at'      => Carbon::now()->subDays(2),
            ],
            [
                'order_number'    => '#ZYH005',
                'sales_type' => 'Online',
                'customer_name'   => 'Ahmad Hidayat',
                'buyer_email'   => 'ahmad.hidayat@gmail.com',
                'payment_status'  => 'Paid',
                'order_status'    => 'proses',
                'total'           => 75000.00,
                'created_at'      => Carbon::now()->subDays(3),
            ],
            [
                'order_number'    => '#ZYH006',
                'sales_type' => 'Online',
                'customer_name'   => 'Rina Wulandari',
                'buyer_email'   => 'rina.wulandari@gmail.com',
                'payment_status'  => 'Paid',
                'order_status'    => 'on the way',
                'total'           => 160000.00,
                'created_at'      => Carbon::now()->subDays(5),
            ],
            [
                'order_number'    => '#ZYH007',
                'sales_type' => 'Online',
                'customer_name'   => 'Fajar Pratama',
                'buyer_email'   => 'fajar.pratama@gmail.com',
                'payment_status'  => 'Paid',
                'order_status'    => 'selesai',
                'total'           => 340000.00,
                'created_at'      => Carbon::now()->subDays(15),
            ],
            [
                'order_number'    => '#ZYH008',
                'sales_type' => 'Online',
                'customer_name'   => 'Fajar Pratama',
                'buyer_email'   => 'fajar.pratama@gmail.com',
                'payment_status'  => 'Paid',
                'order_status'    => 'delivered',
                'total'           => 210000.00,
                'created_at'      => Carbon::now()->subDays(10),
            ],
            [
                'order_number'    => '#ZYH009',
                'sales_type' => 'Online',
                'customer_name'   => 'Lina Marlina',
                'buyer_email'   => 'lina.marlina@gmail.com',
                'payment_status'  => 'Cancelled',
                'order_status'    => 'batal',
                'total'           => 85000.00,
                'created_at'      => Carbon::now()->subDays(8),
            ],
            [
                'order_number'    => '#ZYH010',
                'sales_type' => 'Online',
                'customer_name'   => 'Hendra Gunawan',
                'buyer_email'   => 'hendra.gunawan@gmail.com',
                'payment_status'  => 'Paid',
                'order_status'    => 'sedang dikirim',
                'total'           => 135000.00,
                'created_at'      => Carbon::now()->subDays(4),
            ],
            [
                'order_number'    => '#ZYH011',
                'sales_type' => 'Online',
                'customer_name'   => 'Maya Sari',
                'buyer_email'   => 'maya.sari@gmail.com',
                'payment_status'  => 'Pending',
                'order_status'    => 'ready',
                'total'           => 45000.00,
                'created_at'      => Carbon::now()->subDays(1),
            ],
            [
                'order_number'    => '#ZYH012',
                'sales_type' => 'Online',
                'customer_name'   => 'Rizky Ramadhan',
                'buyer_email'   => 'rizky.ramadhan@gmail.com',
                'payment_status'  => 'Paid',
                'order_status'    => 'selesai',
                'total'           => 290000.00,
                'created_at'      => Carbon::now()->subDays(18),
            ],
            [
                'order_number'    => '#ZYH013',
                'sales_type' => 'Online',
                'customer_name'   => 'Dewi Lestari',
                'buyer_email'   => 'dewi.lestari@gmail.com',
                'payment_status'  => 'Paid',
                'order_status'    => 'selesai',
                'total'           => 175000.00,
                'created_at'      => Carbon::now()->subDays(22),
            ],
            [
                'order_number'    => '#ZYH014',
                'sales_type' => 'Online',
                'customer_name'   => 'Budi Santoso',
                'buyer_email'   => 'budi.santoso@gmail.com',
                'payment_status'  => 'Pending',
                'order_status'    => 'menunggu pembayaran',
                'total'           => 65000.00,
                'created_at'      => Carbon::now()->subHours(6),
            ],
            [
                'order_number'    => '#ZYH015',
                'sales_type' => 'Online',
                'customer_name'   => 'Siti Nurhaliza',
                'buyer_email'   => 'siti.nurhaliza@gmail.com',
                'payment_status'  => 'Paid',
                'order_status'    => 'proses',
                'total'           => 320000.00,
                'created_at'      => Carbon::now()->subDays(1),
            ],

            // ── Offline (POS) Orders ──────────────────────────────
            [
                'order_number'    => '#ZYH016',
                'sales_type' => 'Offline',
                'customer_name'   => 'Walk-in Pelanggan',
                'buyer_email'   => null,
                'payment_status'  => 'Paid',
                'order_status'    => 'selesai',
                'total'           => 55000.00,
                'created_at'      => Carbon::now()->subDays(28),
            ],
            [
                'order_number'    => '#ZYH017',
                'sales_type' => 'Offline',
                'customer_name'   => 'Walk-in Pelanggan',
                'buyer_email'   => null,
                'payment_status'  => 'Paid',
                'order_status'    => 'selesai',
                'total'           => 30000.00,
                'created_at'      => Carbon::now()->subDays(27),
            ],
            [
                'order_number'    => '#ZYH018',
                'sales_type' => 'Offline',
                'customer_name'   => 'Putri Ayu',
                'buyer_email'   => null,
                'payment_status'  => 'Paid',
                'order_status'    => 'selesai',
                'total'           => 145000.00,
                'created_at'      => Carbon::now()->subDays(14),
            ],
            [
                'order_number'    => '#ZYH019',
                'sales_type' => 'Offline',
                'customer_name'   => 'Eko Prasetyo',
                'buyer_email'   => null,
                'payment_status'  => 'Paid',
                'order_status'    => 'selesai',
                'total'           => 90000.00,
                'created_at'      => Carbon::now()->subDays(12),
            ],
            [
                'order_number'    => '#ZYH020',
                'sales_type' => 'Offline',
                'customer_name'   => 'Walk-in Pelanggan',
                'buyer_email'   => null,
                'payment_status'  => 'Paid',
                'order_status'    => 'selesai',
                'total'           => 40000.00,
                'created_at'      => Carbon::now()->subDays(7),
            ],
            [
                'order_number'    => '#ZYH021',
                'sales_type' => 'Offline',
                'customer_name'   => 'Nur Fadilah',
                'buyer_email'   => null,
                'payment_status'  => 'Paid',
                'order_status'    => 'selesai',
                'total'           => 200000.00,
                'created_at'      => Carbon::now()->subDays(6),
            ],
            [
                'order_number'    => '#ZYH022',
                'sales_type' => 'Offline',
                'customer_name'   => 'Walk-in Pelanggan',
                'buyer_email'   => null,
                'payment_status'  => 'Paid',
                'order_status'    => 'selesai',
                'total'           => 25000.00,
                'created_at'      => Carbon::now()->subDays(3),
            ],
            [
                'order_number'    => '#ZYH023',
                'sales_type' => 'Offline',
                'customer_name'   => 'Dian Permata',
                'buyer_email'   => null,
                'payment_status'  => 'Paid',
                'order_status'    => 'selesai',
                'total'           => 150000.00,
                'created_at'      => Carbon::now()->subDays(1),
            ],
            [
                'order_number'    => '#ZYH024',
                'sales_type' => 'Offline',
                'customer_name'   => 'Walk-in Pelanggan',
                'buyer_email'   => null,
                'payment_status'  => 'Paid',
                'order_status'    => 'selesai',
                'total'           => 70000.00,
                'created_at'      => Carbon::now()->subHours(3),
            ],
            [
                'order_number'    => '#ZYH025',
                'sales_type' => 'Offline',
                'customer_name'   => 'Yoga Aditya',
                'buyer_email'   => null,
                'payment_status'  => 'Paid',
                'order_status'    => 'selesai',
                'total'           => 115000.00,
                'created_at'      => Carbon::now(),
            ],
        ];

        DB::transaction(function () use ($pesanans) {
            Pesanan::query()->delete();

            $products = \App\Models\Produk::all();
            foreach ($pesanans as $index => $pesananData) {
                $orderItems = [];
                if ($products->isNotEmpty()) {
                    $selected = $products->slice($index % $products->count(), 2);
                    $calcTotal = 0;
                    foreach ($selected as $prod) {
                        $qty = (($index + $prod->product_id) % 2) + 1;
                        $price = $prod->price;
                        $orderItems[] = [
                            'id' => $prod->product_id,
                            'product_name' => $prod->product_name,
                            'price' => $price,
                            'qty' => $qty,
                            'image' => $prod->photo_1 ? asset('storage/' . $prod->photo_1) : asset('image/logo_circle.png'),
                        ];
                        $calcTotal += $price * $qty;
                    }
                    $pesananData['total'] = $calcTotal;
                }

                $order = Pesanan::create($pesananData);
                $order->storeItemSnapshots($orderItems);
            }
        });
    }
}
