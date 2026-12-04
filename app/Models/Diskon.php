<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class Diskon extends Model
{
    protected $table = 'diskon';

    use HasFactory;

    protected $primaryKey = 'discount_id';

    protected $fillable = [
        'product_id',
        'discount_name',
        'discount_type',
        'discount_value',
        'start_date',
        'end_date',
        'status',
    ];

    public function product()
    {
        return $this->belongsTo(Produk::class, 'product_id', 'product_id');
    }

    public function getDiscountedPriceAttribute()
    {
        if (!$this->product) {
            return 0;
        }

        $originalPrice = $this->product->price;
        if ($this->discount_type === 'persen') {
            $discountAmount = ($originalPrice * $this->discount_value) / 100;
        } else {
            $discountAmount = $this->discount_value;
        }

        $finalPrice = $originalPrice - $discountAmount;
        return max(0, $finalPrice);
    }

    public function getDiscountAmountAttribute()
    {
        if (!$this->product) {
            return 0;
        }

        $originalPrice = $this->product->price;
        if ($this->discount_type === 'persen') {
            return ($originalPrice * $this->discount_value) / 100;
        }
        return $this->discount_value;
    }
}
