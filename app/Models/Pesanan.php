<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use App\Services\GeoLocationService;
use App\Models\User;
use App\Models\UserAddress;
use App\Models\Customer;

class Pesanan extends Model
{
    public ?User $preloadedBuyerUser = null;
    public bool $hasPreloadedBuyerUser = false;
    public ?UserAddress $preloadedDefaultAddress = null;
    public bool $hasPreloadedDefaultAddress = false;
    public ?Customer $preloadedCustomer = null;
    public bool $hasPreloadedCustomer = false;

    /**
     * Batch-preload buyer Users, default UserAddresses, Customers, and item Produks for a collection/paginator of orders.
     *
     * @param  iterable<\App\Models\Pesanan>  $orders
     */
    public static function preloadModalContext(iterable $orders): void
    {
        $list = [];
        $userIds = [];
        $emails = [];

        foreach ($orders as $order) {
            $list[] = $order;
            if (!empty($order->user_id)) {
                $userIds[] = (int) $order->user_id;
            }
            if (!empty($order->email_pembeli)) {
                $emails[] = (string) $order->email_pembeli;
            }
        }

        $usersById = collect();
        $usersByEmail = collect();
        if (!empty($userIds) || !empty($emails)) {
            $users = User::query()
                ->when(!empty($userIds), fn($q) => $q->whereIn('user_id', array_unique($userIds)))
                ->when(!empty($emails), function ($q) use ($userIds, $emails) {
                    return !empty($userIds)
                        ? $q->orWhereIn('email', array_unique($emails))
                        : $q->whereIn('email', array_unique($emails));
                })
                ->get();

            $usersById = $users->keyBy('user_id');
            $usersByEmail = $users->filter(fn($u) => !empty($u->email))->keyBy('email');
        }

        $resolvedUserIds = $usersById->keys()->all();
        $addressesByUserId = !empty($resolvedUserIds)
            ? UserAddress::whereIn('user_id', $resolvedUserIds)
            ->orderByDesc('is_default')
            ->orderByDesc('id')
            ->get()
            ->groupBy('user_id')
            ->map(fn($group) => $group->first())
            : collect();

        $customersByUserId = !empty($resolvedUserIds)
            ? Customer::whereIn('user_id', $resolvedUserIds)->get()->keyBy('user_id')
            : collect();

        foreach ($list as $order) {
            $matchedUser = null;
            if (!empty($order->user_id) && $usersById->has((int) $order->user_id)) {
                $matchedUser = $usersById->get((int) $order->user_id);
            } elseif (!empty($order->email_pembeli) && $usersByEmail->has((string) $order->email_pembeli)) {
                $matchedUser = $usersByEmail->get((string) $order->email_pembeli);
            }

            $order->preloadedBuyerUser = $matchedUser;
            $order->hasPreloadedBuyerUser = true;
            $order->preloadedDefaultAddress = $matchedUser ? $addressesByUserId->get($matchedUser->user_id) : null;
            $order->hasPreloadedDefaultAddress = true;
            $order->preloadedCustomer = $matchedUser ? $customersByUserId->get($matchedUser->user_id) : null;
            $order->hasPreloadedCustomer = true;
        }
    }

    protected static function booted(): void
    {
        $invalidateAdminCounts = static function (): void {
            \Illuminate\Support\Facades\Cache::forget('admin_layout_badges');
            foreach ([3, 4, 6, 8, 12] as $lim) {
                \Illuminate\Support\Facades\Cache::forget("produk_best_sellers_{$lim}");
            }
        };

        static::saved($invalidateAdminCounts);
        static::deleted($invalidateAdminCounts);
    }

    protected $fillable = [
        'user_id',
        'order_number',
        'midtrans_order_id',
        'jenis_penjualan',
        'payment_method',
        'shipping_method',
        'customer_name',
        'email_pembeli',
        'alamat_pengiriman',
        'catatan_pesanan',
        'payment_status',
        'snap_token',
        'order_status',
        'total',
        'shipping_cost',
        'cancel_reason',
        'stock_restored_at',
        'bukti_pembayaran',
        'bukti_pembayaran_uploaded_at',
        'catatan_verifikasi_pembayaran',
    ];

    public function user()
    {
        return $this->belongsTo(User::class, 'user_id', 'user_id');
    }

    public function detailPesanan()
    {
        return $this->hasMany(DetailPesanan::class, 'pesanan_id')->orderBy('urutan');
    }

    public function storeItemSnapshots(array $items): void
    {
        $rows = [];
        foreach (array_values($items) as $index => $item) {
            $rows[] = [
                'id_produk' => $item['id'] ?? $item['id_produk'] ?? null,
                'nama_produk' => $item['name'] ?? $item['nama_produk'],
                'jumlah' => $item['qty'] ?? $item['quantity'],
                'harga_satuan' => $item['price'],
                'harga_asli' => $item['original_price'] ?? null,
                'teks_kustom' => $item['custom_text'] ?? null,
                'gambar_produk' => $item['image'] ?? $item['img'] ?? null,
                'urutan' => $index,
            ];
        }
        $this->setRelation('detailPesanan', $this->detailPesanan()->createMany($rows));
    }

    public function itemSnapshots(): array
    {
        return $this->detailPesanan->map(static fn (DetailPesanan $detail) => $detail->snapshot())->all();
    }

    public function scopeOwnedBy($query, User $user)
    {
        return $query->where(function ($q) use ($user) {
            $q->where('user_id', $user->user_id)
                ->orWhere(function ($legacy) use ($user) {
                    $legacy->whereNull('user_id')
                        ->where('email_pembeli', $user->email);
                });
        });
    }

    public function getIsCanceledAttribute(): bool
    {
        $status = strtolower($this->order_status ?? '');
        return \Illuminate\Support\Str::contains($status, ['batal', 'cancel', 'failed']);
    }

    public function getIsCompletedAttribute(): bool
    {
        $status = strtolower($this->order_status ?? '');
        return \Illuminate\Support\Str::contains($status, ['selesai', 'completed', 'delivered']);
    }

    public function getIsShippingAttribute(): bool
    {
        $status = strtolower($this->order_status ?? '');
        return \Illuminate\Support\Str::contains($status, ['otw', 'way', 'kirim', 'sedang dikirim']);
    }

    public function getIsProcessingAttribute(): bool
    {
        $status = strtolower($this->order_status ?? '');
        return \Illuminate\Support\Str::contains($status, ['proses', 'processing', 'ready', 'dikemas']);
    }

    public function getIsPendingAttribute(): bool
    {
        $status = strtolower($this->order_status ?? '');
        return \Illuminate\Support\Str::contains($status, ['menunggu pembayaran', 'pending']) && !\Illuminate\Support\Str::contains($status, ['konfirmasi']);
    }

    public function getIsAwaitingConfirmationAttribute(): bool
    {
        $status = strtolower($this->order_status ?? '');
        return \Illuminate\Support\Str::contains($status, ['menunggu konfirmasi', 'unconfirmed']);
    }

    public function getCanBeCanceledAttribute(): bool
    {
        return $this->is_pending || $this->is_awaiting_confirmation;
    }

    public function getStatusStepAttribute(): int
    {
        if ($this->is_canceled) return 0;
        if ($this->is_completed) return 5;
        if ($this->is_shipping) return 4;
        if ($this->is_processing) return 3;

        // Step 2: Verifikasi Pembayaran (Midtrans lunas atau metode COD terverifikasi)
        $isPaid = strtoupper($this->payment_status ?? '') === 'PAID';
        $isCod = strtoupper($this->payment_method ?? '') === 'COD';

        if ($isPaid || $isCod) {
            return 2;
        }

        return 1;
    }

    public function getCourierIconAttribute(): string
    {
        $sm = strtolower($this->shipping_method ?? '');
        if (\Illuminate\Support\Str::contains($sm, ['jne', 'sicepat', 'j&t', 'antar', 'reguler'])) {
            return 'fa-truck';
        }
        if (\Illuminate\Support\Str::contains($sm, ['ambil', 'pickup', 'pick up'])) {
            return 'fa-shop';
        }
        return 'fa-motorcycle';
    }

    public function getStatusLabelAttribute(): string
    {
        if ($this->is_canceled) return 'Dibatalkan';
        if ($this->is_completed) return 'Selesai';
        if ($this->is_shipping) return 'Dalam Perjalanan';
        if ($this->is_processing) return 'Sedang Dikemas';
        if ($this->is_awaiting_confirmation) return 'Menunggu Konfirmasi';
        if ($this->is_pending) return 'Menunggu Pembayaran';
        return ucfirst($this->order_status ?? 'Diproses');
    }

    public function getStatusClassAttribute(): string
    {
        if ($this->is_canceled) return 'cancelled';
        if ($this->is_completed) return 'completed';
        if ($this->is_shipping) return 'on_the_way';
        if ($this->is_processing) return 'processing';
        if ($this->is_awaiting_confirmation) return 'awaiting_confirmation';
        if ($this->is_pending) return 'pending';
        return 'pending';
    }

    public function getFormattedCourierNameAttribute(): string
    {
        return $this->shipping_method ?: 'Kurir Toko / Pengiriman Standar';
    }

    public function getResiCodeAttribute(): string
    {
        if (!empty($this->no_resi)) {
            return (string) $this->no_resi;
        }
        return 'BS-' . strtoupper(str_replace('#', '', (string)$this->order_number));
    }

    public function getItemsSubtotalAttribute(): float
    {
        return $this->detailPesanan->sum(static fn (DetailPesanan $detail) => $detail->jumlah * (float) $detail->harga_satuan);
    }

    public function getShippingCostAttribute(): float
    {
        if (array_key_exists('shipping_cost', $this->attributes) && $this->attributes['shipping_cost'] !== null) {
            return max(0.0, floatval($this->attributes['shipping_cost']));
        }
        $total = floatval($this->total ?? 0);
        $subtotal = $this->items_subtotal;
        return max(0.0, $total - $subtotal);
    }
    public function getHasPaymentProofAttribute(): bool
    {
        return !empty($this->bukti_pembayaran);
    }

    public function getPaymentProofUrlAttribute(): ?string
    {
        if (empty($this->bukti_pembayaran)) {
            return null;
        }
        if (str_starts_with($this->bukti_pembayaran, 'http://') || str_starts_with($this->bukti_pembayaran, 'https://')) {
            return $this->bukti_pembayaran;
        }
        return asset('storage/' . ltrim($this->bukti_pembayaran, '/'));
    }

    public function getIsBankTransferAttribute(): bool
    {
        $method = strtoupper((string) ($this->payment_method ?? ''));
        return str_contains($method, 'TRANSFER') || str_contains($method, 'BANK');
    }

    public function getIsPaymentProofRejectedAttribute(): bool
    {
        if (empty($this->catatan_verifikasi_pembayaran)) {
            return false;
        }
        return str_contains(strtolower($this->catatan_verifikasi_pembayaran), 'ditolak') && empty($this->bukti_pembayaran);
    }

    public function getPaymentProofRejectionReasonAttribute(): ?string
    {
        if (!$this->is_payment_proof_rejected) {
            return null;
        }
        $text = $this->catatan_verifikasi_pembayaran;
        // Format biasanya: "Bukti ditolak: <alasan> (<timestamp> WIB)"
        if (preg_match('/Bukti ditolak:\s*(.*?)(?:\s*\([^\)]+\))?$/i', $text, $matches)) {
            return trim($matches[1]);
        }
        return $text;
    }
    public function getCleanNotesAttribute(): string
    {
        $raw = $this->catatan_pesanan ?? '';
        $clean = preg_replace('/\[Penerima:\s*[^()]*\([^)]+\)\]/i', '', $raw);
        $clean = preg_replace('/\[Titik GPS:\s*[^\]]+\]/i', '', $clean);
        return trim($clean);
    }

    public function getCustomerPhoneAttribute(): ?string
    {
        if (!empty($this->catatan_pesanan) && preg_match('/\[Penerima:\s*[^()]*\(([^)]+)\)\]/i', $this->catatan_pesanan, $m)) {
            return trim($m[1]);
        }

        if ($this->hasPreloadedBuyerUser) {
            $user = $this->preloadedBuyerUser;
        } else {
            $user = null;
            if (!empty($this->user_id)) {
                $user = User::find($this->user_id);
            }
            if (!$user && !empty($this->email_pembeli)) {
                $user = User::where('email', $this->email_pembeli)->first();
            }
        }

        if ($user) {
            if (!empty($user->no_hp)) {
                return (string) $user->no_hp;
            }
            $customer = $this->hasPreloadedCustomer
                ? $this->preloadedCustomer
                : Customer::where('user_id', $user->user_id)->first();
            if ($customer && !empty($customer->contact)) {
                return (string) $customer->contact;
            }
        }

        return null;
    }

    public function getResolvedAddressAttribute(): array
    {
        $data = [
            'street' => $this->alamat_pengiriman,
            'label' => null,
            'area' => null,
            'postal_code' => null,
            'notes' => null,
            'gps' => null,
            'maps_url' => null,
            'detected_place' => null,
            'detected_road' => null,
            'is_dummy_replaced' => false,
            'recipient_phone' => $this->customer_phone,
            'clean_notes' => $this->clean_notes,
        ];

        // 1. Extract GPS from catatan_pesanan if available
        if (!empty($this->catatan_pesanan) && preg_match('/\[Titik GPS:\s*([-\d.]+),\s*([-\d.]+)(?:\s*\|\s*([^\]]+))?\]/i', $this->catatan_pesanan, $m)) {
            $data['gps'] = $m[1] . ', ' . $m[2];
            if (!empty($m[3]) && str_starts_with(trim($m[3]), 'http')) {
                $data['maps_url'] = trim($m[3]);
            }
        }

        // 2. If authenticated buyer exists (by user_id or email_pembeli ONLY; never loose name match), inspect UserAddress
        if (empty($data['gps'])) {
            if ($this->hasPreloadedBuyerUser) {
                $matchedUser = $this->preloadedBuyerUser;
            } else {
                $matchedUser = null;
                if (!empty($this->user_id)) {
                    $matchedUser = User::find($this->user_id);
                }
                if (!$matchedUser && !empty($this->email_pembeli)) {
                    $matchedUser = User::where('email', $this->email_pembeli)->first();
                }
            }
            if ($matchedUser) {
                $userAddr = $this->hasPreloadedDefaultAddress
                    ? $this->preloadedDefaultAddress
                    : UserAddress::where('user_id', $matchedUser->user_id)->orderByDesc('is_default')->first();
                if ($userAddr) {
                    $data['label'] = $userAddr->label;
                    if (empty($data['street'])) {
                        $data['street'] = $userAddr->street_address;
                    }
                    $data['area'] = $userAddr->destination_area_name;
                    $data['postal_code'] = $userAddr->postal_code;
                    $data['notes'] = $userAddr->notes;
                    if ($userAddr->latitude && $userAddr->longitude) {
                        $data['gps'] = $userAddr->latitude . ', ' . $userAddr->longitude;
                    }
                }
            }
        }

        // 3. Fallback maps URL if GPS is present
        if (!empty($data['gps']) && empty($data['maps_url'])) {
            $data['maps_url'] = 'https://maps.google.com/?q=' . urlencode($data['gps']);
        }

        // 4. Reverse Geocode via GeoLocationService
        if (!empty($data['gps'])) {
            $coords = explode(',', (string) $data['gps']);
            if (count($coords) === 2) {
                $lat = trim($coords[0]);
                $lng = trim($coords[1]);
                $geoInfo = GeoLocationService::reverseGeocode($lat, $lng);
                if ($geoInfo) {
                    $data['detected_place'] = $geoInfo['place_name'];
                    $data['detected_road'] = $geoInfo['road'];

                    $cleanStreet = trim(preg_replace('/\(Kode Pos:.*?\)/i', '', (string)$data['street']));
                    $isDummyStreet = false;
                    if (empty($cleanStreet) || (strlen($cleanStreet) <= 8 && preg_match('/^[a-z0-9_-]+$/i', $cleanStreet))) {
                        $isDummyStreet = true;
                    }

                    if ($isDummyStreet) {
                        $resolvedParts = array_filter([$geoInfo['place_name'], $geoInfo['road']]);
                        if (!empty($resolvedParts)) {
                            $data['street'] = implode(', ', $resolvedParts);
                            $data['is_dummy_replaced'] = true;
                        } elseif (!empty($geoInfo['display_name'])) {
                            $data['street'] = $geoInfo['display_name'];
                            $data['is_dummy_replaced'] = true;
                        }
                    }

                    if (empty($data['area']) && !empty($geoInfo['area'])) {
                        $data['area'] = $geoInfo['area'];
                    }
                    if (empty($data['postal_code']) && !empty($geoInfo['postal_code'])) {
                        $data['postal_code'] = $geoInfo['postal_code'];
                    }
                }
            }
        }

        if (empty($data['postal_code']) && !empty($data['street'])) {
            if (preg_match('/(?:Kode Pos:\s*|,\s*)(\d{5})/i', $data['street'], $matches)) {
                $data['postal_code'] = $matches[1];
            }
        }

        return $data;
    }

    protected $casts = [
        'stock_restored_at' => 'datetime',
        'bukti_pembayaran_uploaded_at' => 'datetime',
    ];
}
