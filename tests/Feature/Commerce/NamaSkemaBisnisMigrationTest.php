<?php

namespace Tests\Feature\Commerce;

use Illuminate\Support\Facades\DB;

class NamaSkemaBisnisMigrationTest extends CommerceTestCase
{
    public function test_renames_preserve_rows_and_foreign_keys_in_both_directions(): void
    {
        $owner = $this->customer(['name' => 'Schema owner', 'phone_number' => '081234567890']);
        $product = $this->product(['product_name' => 'Schema cake', 'price' => 12500]);
        $order = $this->order($owner, ['items' => [[
            'id_produk' => $product->product_id, 'nama_produk' => 'Historical cake', 'qty' => 2,
            'price' => 12500, 'custom_text' => 'Happy birthday',
        ]]]);
        $migration = require database_path('migrations/2026_12_04_000004_seragamkan_nama_tabel_dan_kolom.php');

        $migration->down();
        try {
            $this->assertDatabaseHas('users', ['user_id' => $owner->user_id, 'nama' => 'Schema owner', 'no_hp' => '081234567890']);
            $this->assertDatabaseHas('produks', ['id_produk' => $product->product_id, 'nama_produk' => 'Schema cake']);
            $this->assertDatabaseHas('detail_pesanan', ['pesanan_id' => $order->id, 'id_produk' => $product->product_id, 'nama_produk' => 'Historical cake', 'jumlah' => 2]);
        } finally {
            $migration->up();
        }

        $this->assertDatabaseHas('pengguna', ['user_id' => $owner->user_id, 'name' => 'Schema owner']);
        $this->assertDatabaseHas('detail_pesanan', ['order_id' => $order->id, 'product_id' => $product->product_id, 'product_name' => 'Historical cake', 'quantity' => 2]);
        DB::table('produk')->where('product_id', $product->product_id)->delete();
        $this->assertDatabaseHas('detail_pesanan', ['order_id' => $order->id, 'product_id' => null, 'product_name' => 'Historical cake']);
        DB::table('pesanan')->where('id', $order->id)->delete();
        $this->assertDatabaseMissing('detail_pesanan', ['order_id' => $order->id]);
    }
}
