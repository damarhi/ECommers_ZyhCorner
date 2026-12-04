<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class AlamatPengguna extends Model
{
    use HasFactory;

    protected $table = 'alamat_pengguna';

    protected $fillable = [
        'user_id',
        'label',
        'recipient_name',
        'recipient_phone',
        'destination_area_id',
        'destination_area_name',
        'postal_code',
        'street_address',
        'notes',
        'latitude',
        'longitude',
        'is_default',
    ];

    protected function casts(): array
    {
        return [
            'is_default' => 'boolean',
            'latitude' => 'float',
            'longitude' => 'float',
        ];
    }

    public function user()
    {
        return $this->belongsTo(Pengguna::class, 'user_id', 'user_id');
    }
}
