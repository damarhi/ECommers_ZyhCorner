<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    private const TABLES = [
        'users' => 'pengguna',
        'produks' => 'produk',
        'pesanans' => 'pesanan',
        'returs' => 'retur',
        'kategoris' => 'kategori',
        'cassiers' => 'kasir',
        'customers' => 'pelanggan',
        'otp_verifications' => 'verifikasi_otp',
        'diskons' => 'diskon',
        'produk_kadaluarsas' => 'produk_kedaluwarsa',
        'banners' => 'spanduk',
        'store_settings' => 'pengaturan_toko',
        'contact_messages' => 'pesan_kontak',
        'user_addresses' => 'alamat_pengguna',
    ];

    private const COLUMNS = [
        'users' => [
            'nama' => 'name',
            'no_hp' => 'phone_number',
            'alamat' => 'address',
        ],
        'produks' => [
            'id_produk' => 'product_id',
            'id_kategori' => 'category_id',
            'nama_produk' => 'product_name',
            'harga' => 'price',
            'status_produk' => 'product_status',
            'deskripsi' => 'description',
            'tanggal_expired' => 'expiry_date',
            'foto_1' => 'photo_1',
            'foto_2' => 'photo_2',
            'foto_3' => 'photo_3',
            'foto_4' => 'photo_4',
            'jenis_produk' => 'product_type',
            'harga_max' => 'max_price',
            'bisa_custom_teks' => 'allows_custom_text',
        ],
        'pesanans' => [
            'jenis_penjualan' => 'sales_type',
            'email_pembeli' => 'buyer_email',
            'alamat_pengiriman' => 'shipping_address',
            'catatan_pesanan' => 'order_notes',
            'bukti_pembayaran' => 'payment_proof',
            'bukti_pembayaran_uploaded_at' => 'payment_proof_uploaded_at',
            'catatan_verifikasi_pembayaran' => 'payment_verification_notes',
        ],
        'returs' => [
            'foto_retur' => 'return_photo',
            'catatan_admin' => 'admin_notes',
        ],
        'kategoris' => [
            'id_kategori' => 'category_id',
            'nama_kategori' => 'category_name',
            'gambar_kategori' => 'category_image',
        ],
        'diskons' => [
            'id_diskon' => 'discount_id',
            'id_produk' => 'product_id',
            'nama_diskon' => 'discount_name',
            'tipe_diskon' => 'discount_type',
            'nilai_diskon' => 'discount_value',
            'tanggal_mulai' => 'start_date',
            'tanggal_selesai' => 'end_date',
        ],
        'produk_kadaluarsas' => [
            'id_expired' => 'expiry_id',
            'id_produk' => 'product_id',
            'tanggal_expired' => 'expiry_date',
            'jumlah_stok' => 'stock_quantity',
            'status_tindakan' => 'action_status',
            'catatan' => 'notes',
        ],
        'banners' => [
            'id_banner' => 'banner_id',
            'judul_banner' => 'banner_title',
            'subjudul' => 'subtitle',
            'gambar_banner' => 'banner_image',
            'posisi_banner' => 'banner_position',
            'urutan' => 'sort_order',
        ],
        'contact_messages' => [
            'nama' => 'name',
            'subjek' => 'subject',
            'pesan' => 'message',
        ],
        'detail_pesanan' => [
            'pesanan_id' => 'order_id',
            'id_produk' => 'product_id',
            'nama_produk' => 'product_name',
            'jumlah' => 'quantity',
            'harga_satuan' => 'unit_price',
            'harga_asli' => 'original_price',
            'teks_kustom' => 'custom_text',
            'gambar_produk' => 'product_image',
            'urutan' => 'sort_order',
        ],
    ];

    public function up(): void
    {
        foreach (self::COLUMNS as $tableName => $columns) {
            foreach ($columns as $oldName => $newName) {
                Schema::table($tableName, function (Blueprint $table) use ($oldName, $newName): void {
                    $table->renameColumn($oldName, $newName);
                });
            }
        }

        foreach (self::TABLES as $oldName => $newName) {
            Schema::rename($oldName, $newName);
        }
    }

    public function down(): void
    {
        foreach (array_reverse(self::TABLES, true) as $oldName => $newName) {
            Schema::rename($newName, $oldName);
        }

        foreach (array_reverse(self::COLUMNS, true) as $tableName => $columns) {
            foreach (array_reverse($columns, true) as $oldName => $newName) {
                Schema::table($tableName, function (Blueprint $table) use ($oldName, $newName): void {
                    $table->renameColumn($newName, $oldName);
                });
            }
        }
    }
};
