<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;

class Pengguna extends Authenticatable
{
    protected $table = 'pengguna';

    use HasFactory, Notifiable;

    protected $primaryKey = 'user_id';

    protected static function newFactory(): \Database\Factories\PabrikPengguna
    {
        return \Database\Factories\PabrikPengguna::new();
    }

    protected $attributes = [
        'role' => 'pelanggan',
    ];

    protected $fillable = [
        'name',
        'email',
        'phone_number',
        'password',
        'address',
        'avatar',
    ];

    protected $hidden = [
        'password',
        'remember_token',
    ];

    protected function casts(): array
    {
        return [
            'password' => 'hashed',
        ];
    }

    public function cashier()
    {
        return $this->hasOne(Kasir::class, 'user_id', 'user_id');
    }

    public function customer()
    {
        return $this->hasOne(Pelanggan::class, 'user_id');
    }

    public function addresses()
    {
        return $this->hasMany(AlamatPengguna::class, 'user_id', 'user_id')->orderByDesc('is_default')->orderByDesc('id');
    }

    public function defaultAddress()
    {
        return $this->hasOne(AlamatPengguna::class, 'user_id', 'user_id')->where('is_default', true);
    }

    public function getPhotoAttribute(): ?string
    {
        if (empty($this->avatar)) {
            return null;
        }

        return preg_replace('#^storage/#', '', (string) $this->avatar);
    }

    public function isBlocked(): bool
    {
        if ($this->role === 'kasir') {
            return ! $this->cashier()->where('status', 'Active')->exists();
        }

        if ($this->role !== 'pelanggan') {
            return false;
        }

        $customer = $this->customer()->first();
        if ($customer && $customer->status === 'Blocked') {
            return true;
        }

        if (!empty($this->phone_number)) {
            $variants = Pelanggan::phoneVariants($this->phone_number);
            if (!empty($variants)) {
                $isBlockedByPhone = Pelanggan::whereNull('user_id')
                    ->whereIn('contact', $variants)
                    ->where('status', 'Blocked')
                    ->exists();

                if ($isBlockedByPhone) {
                    return true;
                }
            }
        }

        return false;
    }
}
