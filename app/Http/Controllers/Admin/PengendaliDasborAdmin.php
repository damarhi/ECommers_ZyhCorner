<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\PesanKontak;
use App\Models\Pesanan;
use App\Models\Produk;
use App\Models\ProdukKedaluwarsa;
use App\Models\Retur;
use App\Models\Pengguna;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

class PengendaliDasborAdmin extends Controller
{
    public function index()
    {
        $now = Carbon::now();

        if (Auth::check() && Auth::user()->role === 'kasir') {
            return $this->cashierDashboard($now);
        }

        $startOfWeek = $now->copy()->startOfWeek();

        // 1. KPI Cards
        $weeklySales = Pesanan::where('payment_status', 'Paid')
            ->where('created_at', '>=', $startOfWeek)
            ->sum('total');

        $weeklyOrders = Pesanan::where('created_at', '>=', $startOfWeek)->count();

        $totalCustomers = Pengguna::where('role', 'pelanggan')->count();

        // 2. Data Grafik Penjualan 7 Hari Terakhir (1 agregasi GROUP BY menggantikan 7 query berulang)
        $sevenDaysStart = $now->copy()->subDays(6)->startOfDay();
        $dailyTotalsMap = Pesanan::where('payment_status', 'Paid')
            ->where('created_at', '>=', $sevenDaysStart)
            ->selectRaw('DATE(created_at) as sale_date, SUM(total) as daily_sum')
            ->groupByRaw('DATE(created_at)')
            ->pluck('daily_sum', 'sale_date');

        $chartLabels = [];
        $chartData = [];
        for ($i = 6; $i >= 0; $i--) {
            $day = $now->copy()->subDays($i);
            $dateKey = $day->format('Y-m-d');
            $chartLabels[] = $day->translatedFormat('d M');
            $chartData[] = (float) ($dailyTotalsMap[$dateKey] ?? 0);
        }

        // 3. Sumber Transaksi (Online vs Offline) dalam 1 query GROUP BY
        $channelCounts = Pesanan::selectRaw('sales_type, COUNT(*) as cnt')
            ->groupBy('sales_type')
            ->pluck('cnt', 'sales_type');
        $onlineCount = (int) ($channelCounts['Online'] ?? 0);
        $offlineCount = (int) ($channelCounts['Offline'] ?? 0);

        // 4. Pesanan Terbaru (5 transaksi terakhir)
        $recentOrders = Pesanan::latest('created_at')->take(5)->get();

        return view('Admin.dashboard.dashboard', compact(
            'weeklySales',
            'weeklyOrders',
            'totalCustomers',
            'chartLabels',
            'chartData',
            'onlineCount',
            'offlineCount',
            'recentOrders'
        ));
    }

    private function cashierDashboard(Carbon $now)
    {
        Produk::checkAndEmptyExpiredProducts();

        $startOfDay = $now->copy()->startOfDay();

        $needsConfirmation = Pesanan::whereIn('order_status', [
            'menunggu konfirmasi',
            'Menunggu Konfirmasi',
            'unconfirmed',
            'Unconfirmed',
        ])->count();

        $ordersToPack = Pesanan::whereIn('order_status', ['dikemas', 'Dikemas'])->count();

        $todayPosTransactions = Pesanan::where('sales_type', 'Offline')
            ->where('created_at', '>=', $startOfDay)
            ->count();

        $todayPosDeposits = Pesanan::where('sales_type', 'Offline')
            ->where('payment_status', 'Paid')
            ->where('created_at', '>=', $startOfDay)
            ->sum('total');

        $newReturnCount = Retur::where('status', 'New')->count();
        $expiredNeedsAction = ProdukKedaluwarsa::where('action_status', 'Perlu Tindakan')->count();
        $unreadMessagesCount = PesanKontak::where('status', 'Belum Dibaca')->count();

        $lowStockProducts = Produk::with('category')
            ->where(function ($q) {
                $q->where('product_type', 'showcase')
                  ->orWhereNull('product_type');
            })
            ->get()
            ->filter(fn (Produk $p) => $p->stock <= 3)
            ->sortBy('stok')
            ->take(6)
            ->values();

        $recentOrders = Pesanan::latest('created_at')->take(5)->get();

        return view('Admin.dashboard.dashboard-kasir', compact(
            'needsConfirmation',
            'ordersToPack',
            'todayPosTransactions',
            'todayPosDeposits',
            'newReturnCount',
            'expiredNeedsAction',
            'unreadMessagesCount',
            'lowStockProducts',
            'recentOrders'
        ));
    }
}
