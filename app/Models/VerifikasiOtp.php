<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class VerifikasiOtp extends Model
{
    protected $table = 'verifikasi_otp';

    protected $primaryKey = 'email';

    public $incrementing = false;

    protected $keyType = 'string';

    protected $fillable = [
        'email',
        'otp_code',
        'attempts',
        'expires_at',
    ];

    protected $casts = [
        'attempts' => 'integer',
        'expires_at' => 'datetime',
    ];
}
