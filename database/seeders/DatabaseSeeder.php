<?php

namespace Database\Seeders;

use App\Models\Pengguna;
use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    use WithoutModelEvents;

    /**
     * Seed the application's database.
     */
    public function run(): void
    {
        // ── Admin & Default Pengguna Accounts ─────────────────────────
        Pengguna::unguarded(function () {
            Pengguna::firstOrCreate(
                ['email' => 'nama@gmail.com'],
                [
                    'name' => 'nama_nama',
                    'phone_number' => 8123123123,
                    'password' => bcrypt('password'),
                    'role' => 'pelanggan',
                ]
            );

            Pengguna::firstOrCreate(
                ['email' => 'admin@gmail.com'],
                [
                    'name' => 'Admin Zyh Corner',
                    'phone_number' => 8123456789,
                    'password' => bcrypt('password'),
                    'role' => 'admin',
                ]
            );
        });

        // ── Call Individual Seeders ────────────────────────────────
        $this->call([
            PengisiKategori::class,         // Data kategori produk
            PengisiProduk::class,           // Data produk riil
            PengisiPenggunaPelanggan::class,   // Akun pelanggan dummy
            PengisiKasir::class,         // Akun kasir POS & user kasir
            PengisiPelanggan::class,         // Data customer (admin panel)
            PengisiPesanan::class,          // Pesanan & transaksi penjualan
            PengisiRetur::class,            // Data retur produk
            PengisiDiskon::class,           // Data diskon promo
            PengisiProdukKedaluwarsa::class, // Data produk kadaluarsa
            PengisiSpanduk::class,           // Data banner hero & promo
            PengisiPengaturanToko::class,     // Pengaturan profil toko
        ]);
    }
}
