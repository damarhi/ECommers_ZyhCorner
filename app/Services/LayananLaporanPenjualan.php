<?php

namespace App\Services;

use App\Models\Diskon;
use App\Models\Pesanan;
use App\Models\Produk;
use App\Models\ProdukKedaluwarsa;
use App\Models\Retur;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;

class LayananLaporanPenjualan
{
    /**
     * Neutralize spreadsheet formula injection characters (=, +, -, @, TAB, CR) for CSV/TSV cells.
     */
    public static function sanitizeSpreadsheetCell($value): string
    {
        $str = (string) ($value ?? '');
        if ($str === '') {
            return '';
        }

        $trimmed = ltrim($str);
        if ($trimmed !== '' && in_array($trimmed[0], ['=', '+', '-', '@'], true)) {
            return "'" . $str;
        }
        if (in_array($str[0], ["\t", "\r"], true)) {
            return "'" . $str;
        }

        return $str;
    }

    /**
     * Safely parse numeric stock count from string/int (e.g. '10', '5 Pcs', 'Tersedia').
     */
    public static function parseStockQuantity($raw): int
    {
        if (is_int($raw)) {
            return max(0, $raw);
        }
        if (is_numeric($raw)) {
            return max(0, (int) $raw);
        }

        $str = trim((string) $raw);
        if ($str === '') {
            return 0;
        }
        if (strtolower($str) === 'tersedia') {
            return 99;
        }
        if (preg_match('/(\d+)/', $str, $m)) {
            return (int) $m[1];
        }

        return 0;
    }

    /**
     * Apply standardized sales report filters and return [salesCollection, startDate, endDate, preset, hasDiscountFilter, discountedProductIds].
     *
     * @return array{0: Collection, 1: ?string, 2: ?string, 3: ?string, 4: ?string, 5: array}
     */
    public static function filterSales(Request $request): array
    {
        $query = Pesanan::query();

        // 1. Jenis Penjualan Filter
        $type = $request->input('jenis_penjualan');
        if (!empty($type) && $type !== 'All') {
            if (is_array($type)) {
                $query->where(function ($q) use ($type) {
                    if (in_array('Offline', $type, true)) {
                        $q->where('sales_type', 'Offline');
                    }
                    if (in_array('Online', $type, true)) {
                        if (in_array('Offline', $type, true)) {
                            $q->orWhere(function ($subQ) {
                                $subQ->where('sales_type', 'Online')->where('order_status', 'selesai');
                            });
                        } else {
                            $q->where('sales_type', 'Online')->where('order_status', 'selesai');
                        }
                    }
                });
            } elseif ($type === 'Online') {
                $query->where('sales_type', 'Online')->where('order_status', 'selesai');
            } elseif ($type === 'Offline') {
                $query->where('sales_type', 'Offline');
            }
        } else {
            $query->where(function ($q) {
                $q->where('sales_type', 'Offline')
                  ->orWhere(function ($subQ) {
                      $subQ->where('sales_type', 'Online')->where('order_status', 'selesai');
                  });
            });
        }

        // 2. Status Pembayaran Filter
        if ($request->filled('payment_status') && $request->payment_status !== 'All') {
            if (is_array($request->payment_status)) {
                $query->whereIn('payment_status', $request->payment_status);
            } else {
                $query->where('payment_status', $request->payment_status);
            }
        }

        // 3. Date Range & Preset Filters
        $startDate = $request->input('start_date');
        $endDate = $request->input('end_date');
        $preset = $request->input('preset');

        if ($preset === 'today') {
            $startDate = Carbon::today()->toDateString();
            $endDate = Carbon::today()->toDateString();
        } elseif ($preset === 'last_7_days') {
            $startDate = Carbon::today()->subDays(6)->toDateString();
            $endDate = Carbon::today()->toDateString();
        } elseif ($preset === 'this_month') {
            $startDate = Carbon::now()->startOfMonth()->toDateString();
            $endDate = Carbon::now()->endOfMonth()->toDateString();
        } elseif ($preset === 'this_year') {
            $startDate = Carbon::now()->startOfYear()->toDateString();
            $endDate = Carbon::now()->endOfYear()->toDateString();
        }

        if (!empty($startDate)) {
            $query->whereDate('created_at', '>=', $startDate);
        }
        if (!empty($endDate)) {
            $query->whereDate('created_at', '<=', $endDate);
        }

        // 4. Search Keyword Filter
        if ($request->filled('search')) {
            $searchTerm = '%' . trim((string) $request->search) . '%';
            $query->where(function ($q) use ($searchTerm) {
                $q->where('order_number', 'like', $searchTerm)
                  ->orWhere('customer_name', 'like', $searchTerm)
                  ->orWhere('buyer_email', 'like', $searchTerm)
                  ->orWhereHas('orderDetails', fn ($detail) => $detail->where('product_name', 'like', $searchTerm));
            });
        }

        // 5. Filter Diskon (has_discount)
        $hasDiscountFilter = $request->input('has_discount');
        $discountedProductIds = Diskon::pluck('product_id')->filter()->map(fn ($id) => (int) $id)->all();

        $allSales = $query->with('orderDetails')->latest()->get();

        if (!empty($hasDiscountFilter) && $hasDiscountFilter !== 'All') {
            $sales = $allSales->filter(function (Pesanan $order) use ($hasDiscountFilter, $discountedProductIds) {
                $hasDiscount = self::orderHasDiscount($order, $discountedProductIds);
                if ($hasDiscountFilter === 'Yes') {
                    return $hasDiscount;
                }
                if ($hasDiscountFilter === 'No') {
                    return !$hasDiscount;
                }
                return true;
            })->values();
        } else {
            $sales = $allSales;
        }

        return [$sales, $startDate, $endDate, $preset, $hasDiscountFilter, $discountedProductIds];
    }

    /**
     * Determine whether an order received a discount (either via historical original_price > price or discounted product list).
     */
    public static function orderHasDiscount(Pesanan $order, array $discountedProductIds): bool
    {
        foreach ($order->orderDetails as $detail) {
            if ($detail->original_price !== null && (float) $detail->original_price > (float) $detail->unit_price) {
                return true;
            }
            if ($detail->product_id !== null && in_array((int) $detail->product_id, $discountedProductIds, true)) {
                return true;
            }
        }

        return false;
    }

    /**
     * Compute comprehensive financial, expired-stock, and completed-return metrics without shipping distortion or PHP 8.3 TypeError.
     */
    public static function calculateMetrics(Collection $sales, ?string $startDate, ?string $endDate): array
    {
        $totalRevenueAfterDiscount = (float) $sales->sum('total');
        $allProducts = Produk::query()->get(['product_id', 'product_name', 'price'])->keyBy('product_id');

        $totalDiscountAmount = 0.0;
        foreach ($sales as $order) {
            foreach ($order->orderDetails as $detail) {
                $paidUnitPrice = (float) $detail->unit_price;
                $originalUnitPrice = (float) $detail->original_price;
                if ($originalUnitPrice <= 0) {
                    $originalUnitPrice = (float) ($allProducts->get($detail->product_id)?->price ?? $paidUnitPrice);
                }

                if ($originalUnitPrice > $paidUnitPrice) {
                    $totalDiscountAmount += ($originalUnitPrice - $paidUnitPrice) * $detail->quantity;
                }
            }
        }

        // Gross revenue before discount includes shipping so Bruto - Diskon == Net holds even when shipping > discount
        $totalOriginalRevenue = $totalRevenueAfterDiscount + $totalDiscountAmount;

        // Expired Products Calculation (type-safe on PHP 8.3 even when jumlah_stok is '5 Pcs' or 'Tersedia')
        $expiredQuery = ProdukKedaluwarsa::with('product');
        if (!empty($startDate)) {
            $expiredQuery->whereDate('expiry_date', '>=', $startDate);
        }
        if (!empty($endDate)) {
            $expiredQuery->whereDate('expiry_date', '<=', $endDate);
        }
        $expiredProductsList = $expiredQuery->get();

        $expiredProductCount = $expiredProductsList->sum(fn ($exp) => self::parseStockQuantity($exp->stock_quantity));
        $totalExpiredValue = $expiredProductsList->sum(function ($exp) {
            $price = $exp->product ? (float) $exp->product->price : 0.0;
            return self::parseStockQuantity($exp->stock_quantity) * $price;
        });

        // Returned Products Calculation (Completed/Accepted)
        $returQuery = Retur::query();
        if (!empty($startDate)) {
            $returQuery->whereDate('return_date', '>=', $startDate);
        }
        if (!empty($endDate)) {
            $returQuery->whereDate('return_date', '<=', $endDate);
        }
        $allRetursList = $returQuery->latest()->get();

        $returnedProductsList = $allRetursList->filter(function ($r) {
            $status = strtolower((string) ($r->status ?? ''));
            return in_array($status, ['done', 'accepted', 'completed', 'selesai', 'disetujui'], true);
        })->values();

        $completedReturnCount = $returnedProductsList->count();
        $productMapByName = $allProducts->keyBy('product_name');

        $returOrderIds = $returnedProductsList->pluck('order_id')->filter()->unique()->values()->all();
        $orderMapByNumber = !empty($returOrderIds)
            ? Pesanan::with('orderDetails')->whereIn('order_number', $returOrderIds)->get()->keyBy('order_number')
            : collect();

        $returnResolvedPrices = [];
        $totalCompletedReturnValue = 0.0;

        foreach ($returnedProductsList as $return) {
            $price = self::resolveReturnNominal($return, $productMapByName, $orderMapByNumber);
            $returnResolvedPrices[$return->id] = $price;
            $totalCompletedReturnValue += $price;
        }

        return [
            'totalPemasukkanAsli' => $totalOriginalRevenue,
            'totalPemasukkanSetelahDiskon' => $totalRevenueAfterDiscount,
            'totalPotonganDiskon' => $totalDiscountAmount,
            'expiredProductsList' => $expiredProductsList,
            'jumlahProdukKadaluarsa' => $expiredProductCount,
            'totalHargaKadaluarsa' => $totalExpiredValue,
            'returnedProductsList' => $returnedProductsList,
            'jumlahReturSelesai' => $completedReturnCount,
            'totalHargaReturSelesai' => $totalCompletedReturnValue,
            'productMapByName' => $productMapByName,
            'orderMapByNumber' => $orderMapByNumber,
            'returResolvedPrices' => $returnResolvedPrices,
        ];
    }

    public static function resolveReturnNominal(Retur $return, Collection $productMapByName, Collection $orderMapByNumber): float
    {
        $items = $orderMapByNumber->get($return->order_id)?->orderDetails;
        if ($items && $items->isNotEmpty()) {
            foreach ($items as $item) {
                if (strcasecmp($item->product_name, (string) $return->product_name) === 0) {
                    return (float) $item->unit_price;
                }
            }

            // A customer return can name the whole order rather than a single line.
            return (float) $items->first()->unit_price;
        }

        return (float) ($productMapByName->get($return->product_name)?->price ?? 0);
    }
}
