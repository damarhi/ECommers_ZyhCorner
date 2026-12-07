<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Pelanggan extends Model
{
    protected $table = 'pelanggan';

    protected $fillable = ['user_id', 'name', 'location', 'orders_count', 'spent', 'contact', 'status'];

    public function user()
    {
        return $this->belongsTo(Pengguna::class, 'user_id');
    }

    /**
     * Build normalized exact phone candidate strings (never substring LIKE) for Indonesian numbers.
     *
     * @param  string|int|null  $phone
     * @return array<int, string>
     */
    public static function phoneVariants($phone): array
    {
        if ($phone === null || $phone === '') {
            return [];
        }

        $digits = preg_replace('/\D+/', '', (string) $phone);
        if (strlen($digits) < 7) {
            return [];
        }

        $core = $digits;
        if (str_starts_with($core, '62')) {
            $core = substr($core, 2);
        } elseif (str_starts_with($core, '0')) {
            $core = substr($core, 1);
        }

        if ($core === '') {
            return [];
        }

        return array_values(array_unique([
            (string) $phone,
            $digits,
            $core,
            '0' . $core,
            '62' . $core,
            '+62' . $core,
        ]));
    }

    /**
     * Recalculate orders_count and spent for the Pelanggan linked to a Pesanan.
     */
    public static function syncMetricsForOrder(?Pesanan $order): void
    {
        if (!$order) {
            return;
        }

        $user = null;
        if (!empty($order->user_id)) {
            $user = Pengguna::find($order->user_id);
        } elseif (!empty($order->buyer_email)) {
            $user = Pengguna::where('email', $order->buyer_email)->first();
        }

        if (!$user) {
            return;
        }

        $customer = self::where('user_id', $user->user_id)->first();
        if (!$customer) {
            return;
        }

        $nonCanceledQuery = Pesanan::ownedBy($user)
            ->whereNotIn('order_status', ['batal', 'cancel', 'cancelled', 'failed']);

        $ordersCount = (clone $nonCanceledQuery)->count();
        $spent = (clone $nonCanceledQuery)
            ->where(function ($q) {
                $q->where('payment_status', 'Paid')
                  ->orWhereIn('order_status', ['selesai', 'completed', 'delivered']);
            })
            ->sum('total');

        $customer->update([
            'orders_count' => $ordersCount,
            'spent' => $spent,
        ]);
    }

    /**
     * Ensure a Pelanggan profile row exists and is linked for a customer Pengguna account.
     */
    public static function sinkronkanUntukPengguna(?Pengguna $user): ?self
    {
        if (!$user || $user->role !== 'pelanggan') {
            return null;
        }

        $existing = self::where('user_id', $user->user_id)->first();
        if ($existing) {
            return $existing;
        }

        if (!empty($user->phone_number)) {
            $variants = self::phoneVariants($user->phone_number);
            if (!empty($variants)) {
                $legacy = self::whereNull('user_id')->whereIn('contact', $variants)->first();
                if ($legacy) {
                    $legacy->update([
                        'user_id' => $user->user_id,
                        'name' => $legacy->name ?: $user->name,
                        'location' => $legacy->location ?: $user->address,
                    ]);

                    return $legacy;
                }
            }
        }

        return self::create([
            'user_id' => $user->user_id,
            'name' => $user->name,
            'location' => $user->address,
            'orders_count' => 0,
            'spent' => 0,
            'contact' => $user->phone_number,
            'status' => 'Active',
        ]);
    }
}
