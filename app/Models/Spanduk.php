<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class Spanduk extends Model
{
    protected $table = 'spanduk';

    use HasFactory;

    protected $primaryKey = 'banner_id';

    protected $fillable = [
        'banner_title',
        'subtitle',
        'banner_image',
        'banner_position',
        'link_url',
        'sort_order',
        'status',
    ];

    public function getPositionLabelAttribute()
    {
        $labels = [
            'home_hero' => 'Home Hero Spanduk',
            'shop_header' => 'Header Produk Showcase',
            'custom_header' => 'Header Produk Kustom',
            'popup_promo' => 'Pop-up Promo',
        ];

        return $labels[$this->banner_position] ?? ucfirst($this->banner_position);
    }

    public function getLinkUrlAttribute($value): ?string
    {
        if ($value === null || trim((string) $value) === '') {
            return null;
        }

        $trimmed = trim((string) $value);
        if ((str_starts_with($trimmed, '/') && !str_starts_with($trimmed, '//'))
            || preg_match('#^https?://#i', $trimmed)) {
            return $trimmed;
        }

        return null;
    }
}
