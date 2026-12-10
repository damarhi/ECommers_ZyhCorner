<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

class Produk extends Model
{
    protected $table = 'produk';

    use HasFactory;

    protected $primaryKey = 'product_id';

    protected static function booted(): void
    {
        $invalidate = static function (): void {
            Cache::forget('produk_stock_map');
            Cache::forget('produk_expired_sync_lock');
            foreach ([3, 4, 6, 8, 12] as $lim) {
                Cache::forget("produk_best_sellers_{$lim}");
                Cache::forget("produk_best_sellers_v2_{$lim}");
            }
        };

        static::saved($invalidate);
        static::deleted($invalidate);
    }

    public static function getCachedStockMap(): array
    {
        return Cache::remember('produk_stock_map', 60, function () {
            return self::select(['product_id', 'product_status'])
                ->get()
                ->pluck('stock', 'product_id')
                ->toArray();
        });
    }

    protected $fillable = [
        'category_id',
        'product_type',
        'product_name',
        'price',
        'max_price',
        'product_status',
        'description',
        'expiry_date',
        'allows_custom_text',
        'photo_1',
        'photo_2',
        'photo_3',
        'photo_4',
        'is_signature',
    ];

    protected $casts = [
        'allows_custom_text' => 'boolean',
        'is_signature' => 'boolean',
    ];

    public function setExpiryDateAttribute($value)
    {
        $this->attributes['expiry_date'] = !empty($value) ? \Carbon\Carbon::parse($value)->format('Y-m-d') : null;
    }
    public function isCustomProduct(): bool
    {
        return $this->product_type === 'kustom';
    }

    public function getIsOutOfStockAttribute(): bool
    {
        return !$this->isCustomProduct() && $this->stock <= 0;
    }

    public function getStockAttribute()
    {
        $val = $this->product_status;
        if (is_numeric($val)) {
            return (int)$val;
        }
        if ($val && strtolower($val) === 'tersedia') {
            return 99;
        }
        if (is_string($val) && preg_match('/^\s*(\d+)/', $val, $m)) {
            return (int) $m[1];
        }
        return 0;
    }

    /**
     * Reduce product stock quantity by specified amount.
     *
     * @param int $qty
     * @return void
     */
    public function reduceStock(int $qty = 1)
    {
        $currentStock = $this->stock;
        $newStock = max(0, $currentStock - $qty);
        $this->product_status = (string) $newStock;
        $this->save();
    }

    /**
     * Reduce stock atomically (with row-level lock) for all items in an order.
     *
     * @param \App\Models\Pesanan $order
     * @return void
     */
    public static function reduceStockForOrder($order)
    {
        if (!$order) {
            return;
        }

        self::reduceStockForQuantities(self::stockQuantities($order->orderDetails));
    }

    /** @param array<int, int> $quantities */
    public static function reduceStockForQuantities(array $quantities): void
    {
        if (!$quantities) {
            return;
        }

        DB::transaction(function () use ($quantities) {
            ksort($quantities);
            foreach ($quantities as $productId => $qty) {
                $product = self::where('product_id', $productId)->lockForUpdate()->first();
                if (!$product) {
                    throw new \DomainException('Produk tidak ditemukan!');
                }
                if ($product->stock < $qty) {
                    throw new \DomainException('Stok produk "' . $product->product_name . '" tidak mencukupi (tersisa ' . $product->stock . ').');
                }
                $product->reduceStock($qty);
            }
        });
    }

    /**
     * Add stock back to the product.
     *
     * @param int $qty
     * @return void
     */
    public function addStock(int $qty = 1)
    {
        $currentStock = $this->stock;
        $newStock = $currentStock + $qty;
        $this->product_status = (string) $newStock;
        $this->save();
    }

    /**
     * Idempotently restore stock for all items in an order (guarded by stock_restored_at + row lock).
     *
     * @param \App\Models\Pesanan $order
     * @return void
     */
    public static function restoreStockForOrder($order)
    {
        if (!$order) {
            return;
        }

        DB::transaction(function () use ($order) {
            $lockedOrder = Pesanan::whereKey($order->getKey())->lockForUpdate()->first();
            if (!$lockedOrder || $lockedOrder->stock_restored_at !== null) {
                return;
            }

            $details = $lockedOrder->orderDetails;
            if ($details->isEmpty()) {
                return;
            }

            $aggregated = self::stockQuantities($details);

            ksort($aggregated);
            foreach ($aggregated as $productId => $qty) {
                $product = self::where('product_id', $productId)->lockForUpdate()->first();
                if ($product) {
                    $product->addStock($qty);
                }
            }

            $now = now();
            $lockedOrder->forceFill(['stock_restored_at' => $now])->save();
            $order->stock_restored_at = $now;
        });
    }

    private static function stockQuantities(iterable $details): array
    {
        $quantities = [];
        foreach ($details as $detail) {
            $productId = $detail->product_id;
            if ($productId !== null && $detail->quantity > 0) {
                $quantities[$productId] = ($quantities[$productId] ?? 0) + $detail->quantity;
            }
        }

        return $quantities;
    }

    public function category()
    {
        return $this->belongsTo(Kategori::class, 'category_id', 'category_id');
    }

    public function expiry()
    {
        return $this->hasOne(ProdukKedaluwarsa::class, 'product_id', 'product_id');
    }

    public function discounts()
    {
        return $this->hasMany(Diskon::class, 'product_id', 'product_id');
    }

    public function activeDiscount()
    {
        $today = \Carbon\Carbon::today()->toDateString();
        return $this->hasOne(Diskon::class, 'product_id', 'product_id')
            ->where('status', 'Aktif')
            ->where(function ($q) use ($today) {
                $q->whereNull('start_date')
                  ->orWhere('start_date', '<=', $today);
            })
            ->where(function ($q) use ($today) {
                $q->whereNull('end_date')
                  ->orWhere('end_date', '>=', $today);
            })
            ->orderByDesc('discount_id');
    }

    public function getDiscountedPriceAttribute()
    {
        if ($this->activeDiscount) {
            return $this->activeDiscount->discounted_price;
        }
        return (float) $this->price;
    }

    public function getHasDiscountAttribute()
    {
        return $this->activeDiscount !== null;
    }

    public function getDiscountBadgeAttribute()
    {
        if (!$this->activeDiscount) {
            return null;
        }
        $diskon = $this->activeDiscount;
        if ($diskon->discount_type === 'persen') {
            return (int) $diskon->discount_value . '% OFF';
        }
        return 'Hemat Rp ' . number_format($diskon->discount_value, 0, ',', '.');
    }

    public static function getBestSellers(int $limit = 3)
    {
        $availableOrderSql = "CASE
            WHEN LOWER(produk.product_status) = 'tersedia' THEN 1
            WHEN produk.product_status IS NOT NULL AND produk.product_status != '' AND produk.product_status != '0' AND LOWER(produk.product_status) != 'habis' THEN 1
            ELSE 0
        END DESC";

        $computeBestSellerIds = static function () use ($limit, $availableOrderSql): array {
            $orderedIds = DetailPesanan::query()
                ->join('pesanan', 'pesanan.id', '=', 'detail_pesanan.order_id')
                ->join('produk', 'produk.product_id', '=', 'detail_pesanan.product_id')
                ->where('pesanan.payment_status', 'Paid')
                ->where('pesanan.order_status', '!=', 'batal')
                ->where(function ($q) {
                    $q->where('produk.product_type', 'showcase')
                      ->orWhereNull('produk.product_type');
                })
                ->whereNotNull('detail_pesanan.product_id')
                ->groupBy('detail_pesanan.product_id', 'produk.product_status')
                ->orderByRaw($availableOrderSql)
                ->orderByRaw('SUM(detail_pesanan.quantity) DESC, MIN(detail_pesanan.id) ASC')
                ->limit($limit)
                ->pluck('detail_pesanan.product_id')
                ->map(fn ($id) => (int) $id)
                ->all();

            if (count($orderedIds) >= $limit) {
                return $orderedIds;
            }

            $fallbackIds = self::whereNotIn('product_id', $orderedIds)
                ->where(function ($q) {
                    $q->where('product_type', 'showcase')
                      ->orWhereNull('product_type');
                })
                ->orderByRaw($availableOrderSql)
                ->orderBy('product_id', 'desc')
                ->limit($limit - count($orderedIds))
                ->pluck('product_id')
                ->map(fn ($id) => (int) $id)
                ->all();

            return array_values(array_merge($orderedIds, $fallbackIds));
        };

        $cacheKey = "produk_best_sellers_v2_{$limit}";
        $orderedIds = Cache::remember($cacheKey, 300, $computeBestSellerIds);

        if (!is_array($orderedIds)) {
            Cache::forget($cacheKey);
            $orderedIds = Cache::remember($cacheKey, 300, $computeBestSellerIds);
        }

        if (empty($orderedIds)) {
            return collect();
        }

        $productsById = self::with(['category', 'activeDiscount'])
            ->whereIn('product_id', $orderedIds)
            ->get()
            ->keyBy('product_id');

        $orderedProducts = collect();
        foreach ($orderedIds as $id) {
            if ($productsById->has($id)) {
                $orderedProducts->push($productsById->get($id));
            }
        }

        return $orderedProducts;
    }

    public static function checkAndEmptyExpiredProducts()
    {
        if (!Cache::add('produk_expired_sync_lock', true, 60)) {
            return;
        }

        try {
            $today = now(config('app.timezone'))->toDateString();
            $candidateIds = self::where(function ($query) {
                    $query->where('product_type', 'showcase')->orWhereNull('product_type');
                })
                ->whereNotNull('expiry_date')
                ->where('expiry_date', '<=', $today)
                ->pluck('product_id');

            $expiredRecords = DB::transaction(function () use ($candidateIds) {
                $products = self::whereIn('product_id', $candidateIds)
                    ->orderBy('product_id')
                    ->lockForUpdate()
                    ->get();
                $today = now(config('app.timezone'))->toDateString();
                $records = [];
                foreach ($products as $product) {
                    if (!in_array($product->product_type, ['showcase', null], true)
                        || !$product->expiry_date || $product->expiry_date > $today
                        || $product->product_status === '0' || strtolower((string) $product->product_status) === 'habis') {
                        continue;
                    }

                    $records[] = ProdukKedaluwarsa::create([
                        'product_id' => $product->product_id,
                        'expiry_date' => $product->expiry_date,
                        'stock_quantity' => (string) $product->stock,
                        'action_status' => 'Perlu Tindakan',
                        'notes' => 'Otomatis masuk dataset produk kadaluarsa & stok dikosongkan.',
                    ]);
                    $product->product_status = '0';
                    $product->save();
                }
                return $records;
            });
        } catch (\Throwable $exception) {
            Cache::forget('produk_expired_sync_lock');
            throw $exception;
        }

        foreach ($expiredRecords as $expiredRecord) {
            DB::afterCommit(static function () use ($expiredRecord) {
                try {
                    \App\Services\LayananNotifikasi::sendToKasir(new \App\Mail\SuratProdukKadaluarsaKasir($expiredRecord));
                } catch (\Throwable $exception) {
                    \Illuminate\Support\Facades\Log::error('Expired product notification failed: ' . $exception->getMessage());
                }
            });
        }
    }
}
