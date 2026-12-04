<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class DetailPesanan extends Model
{
    protected $table = 'detail_pesanan';

    public $timestamps = false;

    protected $fillable = ['id_produk', 'nama_produk', 'jumlah', 'harga_satuan', 'harga_asli', 'teks_kustom', 'gambar_produk', 'urutan'];

    protected $casts = ['jumlah' => 'integer', 'harga_satuan' => 'decimal:4', 'harga_asli' => 'decimal:4'];

    public function pesanan()
    {
        return $this->belongsTo(Pesanan::class, 'pesanan_id');
    }

    public function produk()
    {
        return $this->belongsTo(Produk::class, 'id_produk', 'id_produk');
    }

    public function snapshot(): array
    {
        $harga = (float) $this->harga_satuan;

        return [
            'id' => $this->id_produk,
            'id_produk' => $this->id_produk,
            'name' => $this->nama_produk,
            'nama_produk' => $this->nama_produk,
            'qty' => $this->jumlah,
            'quantity' => $this->jumlah,
            'price' => $harga,
            'original_price' => $this->harga_asli === null ? null : (float) $this->harga_asli,
            'custom_text' => $this->teks_kustom,
            'image' => $this->gambar_produk,
            'subtotal' => $this->jumlah * $harga,
        ];
    }
}
