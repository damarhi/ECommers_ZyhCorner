<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class ProdukKedaluwarsa extends Model
{
    use HasFactory;

    protected $table = 'produk_kedaluwarsa';
    protected $primaryKey = 'expiry_id';

    protected $fillable = [
        'product_id',
        'expiry_date',
        'stock_quantity',
        'action_status',
        'notes',
    ];

    public function product()
    {
        return $this->belongsTo(Produk::class, 'product_id', 'product_id');
    }
}
