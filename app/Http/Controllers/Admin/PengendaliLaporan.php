<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Pesanan;
use App\Services\LayananLaporanPenjualan;
use Illuminate\Http\Request;

class PengendaliLaporan extends Controller
{
    /**
     * Halaman master seluruh penjualan toko dan endpoint live AJAX search.
     *
     * @param  \Illuminate\Http\Request  $request
     * @return \Illuminate\Contracts\View\View|\Illuminate\Http\JsonResponse|\Illuminate\Http\Response
     */
    public function allSales(Request $request)
    {
        $query = Pesanan::query();

        if ($request->has('jenis_penjualan') && is_array($request->jenis_penjualan)) {
            $types = $request->jenis_penjualan;
            $query->where(function($q) use ($types) {
                if (in_array('Offline', $types)) {
                    $q->where('sales_type', 'Offline');
                }
                if (in_array('Online', $types)) {
                    // Force online orders to be 'selesai'
                    if (in_array('Offline', $types)) {
                        $q->orWhere(function($subQ) {
                            $subQ->where('sales_type', 'Online')->where('order_status', 'selesai');
                        });
                    } else {
                        $q->where('sales_type', 'Online')->where('order_status', 'selesai');
                    }
                }
            });
        } else {
            $query->where(function($q) {
                $q->where('sales_type', 'Offline')
                  ->orWhere(function($subQ) {
                      $subQ->where('sales_type', 'Online')->where('order_status', 'selesai');
                  });
            });
        }

        if ($request->has('search') && $request->search != '') {
            $searchTerm = '%' . $request->search . '%';
            $query->where(function($q) use ($searchTerm) {
                $q->where('order_number', 'like', $searchTerm)
                  ->orWhere('customer_name', 'like', $searchTerm)
                  ->orWhere('buyer_email', 'like', $searchTerm)
                  ->orWhereHas('orderDetails', fn ($detail) => $detail->where('product_name', 'like', $searchTerm));
            });
        }

        $isAdmin = auth()->check() && auth()->user()->role === 'admin';
        $totalRevenue = $isAdmin ? (clone $query)->sum('total') : null;
        $totalOnlineCount = (clone $query)->where('sales_type', 'Online')->count();
        $totalOfflineCount = (clone $query)->where('sales_type', 'Offline')->count();

        $sales = $query->with('orderDetails')->latest()->paginate(10)->withQueryString();
        Pesanan::preloadModalContext($sales->items());

        if ($request->ajax() || $request->has('ajax') || $request->header('X-Requested-With') === 'XMLHttpRequest') {
            $tableHtml = view('Admin.kelola-penjualan.bagian.tabel-semua-penjualan', compact('sales'))->render();
            if ($request->wantsJson()) {
                return response()->json([
                    'html' => $tableHtml,
                    'total' => $sales->total(),
                    'firstItem' => $sales->firstItem() ?? 0,
                    'lastItem' => $sales->lastItem() ?? 0,
                    'totalPendapatan' => $isAdmin ? ('Rp. ' . number_format((float) $totalRevenue, 0, ',', '.')) : null,
                    'totalOnlineCount' => $totalOnlineCount,
                    'totalOfflineCount' => $totalOfflineCount,
                ]);
            }
            return response($tableHtml);
        }

        return view('Admin.kelola-penjualan.semua-penjualan', compact('sales', 'totalRevenue', 'totalOnlineCount', 'totalOfflineCount'));
    }

    /**
     * Halaman laporan penjualan komprehensif, filtering, dan metrik KPI keuangan.
     *
     * @param  \Illuminate\Http\Request  $request
     * @return \Illuminate\Contracts\View\View
     */
    public function salesReport(Request $request)
    {
        [$sales, $startDate, $endDate, $preset, $hasDiscountFilter, $discountedProductIds] = LayananLaporanPenjualan::filterSales($request);
        $metrics = LayananLaporanPenjualan::calculateMetrics($sales, $startDate, $endDate);

        $totalOriginalRevenue = $metrics['totalPemasukkanAsli'];
        $totalRevenueAfterDiscount = $metrics['totalPemasukkanSetelahDiskon'];
        $totalDiscountAmount = $metrics['totalPotonganDiskon'];

        $totalTransactions = $sales->count();
        $totalOnlineCount = $sales->where('sales_type', 'Online')->count();
        $totalOfflineCount = $sales->where('sales_type', 'Offline')->count();

        $expiredProductCount = $metrics['jumlahProdukKadaluarsa'];
        $totalExpiredValue = $metrics['totalHargaKadaluarsa'];
        $expiredProductsList = $metrics['expiredProductsList'];

        $completedReturnCount = $metrics['jumlahReturSelesai'];
        $totalCompletedReturnValue = $metrics['totalHargaReturSelesai'];
        $returnedProductsList = $metrics['returnedProductsList'];
        $returnResolvedPrices = $metrics['returResolvedPrices'];

        return view('Admin.kelola-penjualan.laporan-penjualan', compact(
            'sales',
            'totalOriginalRevenue',
            'totalRevenueAfterDiscount',
            'totalDiscountAmount',
            'totalTransactions',
            'totalOnlineCount',
            'totalOfflineCount',
            'expiredProductCount',
            'totalExpiredValue',
            'expiredProductsList',
            'completedReturnCount',
            'totalCompletedReturnValue',
            'returnedProductsList',
            'returnResolvedPrices',
            'startDate',
            'endDate',
            'preset',
            'hasDiscountFilter',
            'discountedProductIds'
        ));
    }
}
