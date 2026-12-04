<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class DetailPesanan extends Model
{
    protected $table = 'detail_pesanan';

    public $timestamps = false;

    protected $fillable = ['product_id', 'product_name', 'quantity', 'unit_price', 'original_price', 'custom_text', 'product_image', 'sort_order'];

    protected $casts = ['quantity' => 'integer', 'unit_price' => 'decimal:4', 'original_price' => 'decimal:4'];

    public function order()
    {
        return $this->belongsTo(Pesanan::class, 'order_id');
    }

    public function product()
    {
        return $this->belongsTo(Produk::class, 'product_id', 'product_id');
    }

    public function snapshot(): array
    {
        $price = (float) $this->unit_price;

        return [
            'id' => $this->product_id,
            'id_produk' => $this->product_id,
            'name' => $this->product_name,
            'nama_produk' => $this->product_name,
            'qty' => $this->quantity,
            'quantity' => $this->quantity,
            'price' => $price,
            'original_price' => $this->original_price === null ? null : (float) $this->original_price,
            'custom_text' => $this->custom_text,
            'image' => $this->product_image,
            'subtotal' => $this->quantity * $price,
        ];
    }
}
