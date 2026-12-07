<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Pelanggan;
use App\Models\Pengguna;
use App\Services\LayananLaporanPenjualan;
use Illuminate\Http\Request;

class PengendaliPelanggan extends Controller
{
    public function index(Request $request)
    {
        $query = Pelanggan::with('user');

        if ($request->has('search') && $request->search != '') {
            $searchTerm = '%' . $request->search . '%';
            $query->where(function($q) use ($searchTerm) {
                $q->where('name', 'like', $searchTerm)
                  ->orWhere('location', 'like', $searchTerm)
                  ->orWhere('contact', 'like', $searchTerm)
                  ->orWhereHas('user', function ($userQuery) use ($searchTerm) {
                      $userQuery->where('email', 'like', $searchTerm);
                  });
            });
        }

        if ($request->has('status') && is_array($request->status)) {
            $query->whereIn('status', $request->status);
        } elseif ($request->has('filter') && $request->filter != 'All') {
            $query->where('status', $request->filter);
        }

        $customers = $query->latest()->paginate(10)->withQueryString();
        $statusGroups = Pelanggan::selectRaw('status, COUNT(*) as cnt')
            ->groupBy('status')
            ->pluck('cnt', 'status');
        $activeCount = (int) ($statusGroups['Active'] ?? 0);
        $blockedCount = (int) ($statusGroups['Blocked'] ?? 0);
        $customerCounts = [
            'All' => (int) $statusGroups->sum(),
            'Active' => $activeCount,
            'Blocked' => $blockedCount,
        ];
        return view('Admin.kelola-akun.pelanggan', compact('customers', 'customerCounts'));
    }

    public function store(Request $request)
    {
        $request->validate([
            'name' => 'required|string|max:255',
            'location' => 'nullable|string|max:255',
            'orders_count' => 'nullable|integer|min:0',
            'spent' => 'nullable|numeric|min:0',
            'contact' => 'nullable|string|max:255',
            'status' => 'required|string|in:Active,Blocked'
        ]);

        $userId = null;
        if ($request->filled('contact')) {
            $variants = Pelanggan::phoneVariants($request->contact);
            if (!empty($variants)) {
                $matchedUser = Pengguna::whereIn('phone_number', $variants)->first();
                if ($matchedUser) {
                    $userId = $matchedUser->user_id;
                }
            }
        }

        Pelanggan::create([
            'user_id' => $userId,
            'name' => $request->name,
            'location' => $request->location,
            'orders_count' => $request->orders_count ?? 0,
            'spent' => $request->spent ?? 0,
            'contact' => $request->contact,
            'status' => $request->status
        ]);

        return redirect()->route('customers.index')->with('success', 'Pelanggan berhasil ditambahkan.');
    }

    public function update(Request $request, $id)
    {
        $customer = Pelanggan::findOrFail($id);

        $request->validate([
            'name' => 'required|string|max:255',
            'location' => 'nullable|string|max:255',
            'orders_count' => 'nullable|integer|min:0',
            'spent' => 'nullable|numeric|min:0',
            'contact' => 'nullable|string|max:255',
            'status' => 'required|string|in:Active,Blocked'
        ]);

        $userId = $customer->user_id;
        if (!$userId && $request->filled('contact')) {
            $variants = Pelanggan::phoneVariants($request->contact);
            if (!empty($variants)) {
                $matchedUser = Pengguna::whereIn('phone_number', $variants)->first();
                if ($matchedUser) {
                    $userId = $matchedUser->user_id;
                }
            }
        }

        $customer->update([
            'user_id' => $userId,
            'name' => $request->name,
            'location' => $request->location,
            'orders_count' => $request->orders_count ?? 0,
            'spent' => $request->spent ?? 0,
            'contact' => $request->contact,
            'status' => $request->status
        ]);

        return redirect()->route('customers.index')->with('success', 'Pelanggan berhasil diperbarui.');
    }

    public function destroy($id)
    {
        $customer = Pelanggan::findOrFail($id);
        $customer->delete();

        return redirect()->route('customers.index')->with('success', 'Pelanggan berhasil dihapus.');
    }

    public function exportCustomers()
    {
        $fileName = 'data-pelanggan-' . date('Y-m-d-His') . '.csv';
        $customers = Pelanggan::with('user')->latest()->get();

        $headers = [
            "Content-type" => "text/csv; charset=UTF-8",
            "Content-Disposition" => "attachment; filename=$fileName",
            "Pragma" => "no-cache",
            "Cache-Control" => "must-revalidate, post-check=0, pre-check=0",
            "Expires" => "0"
        ];

        $callback = function () use ($customers) {
            $file = fopen('php://output', 'w');
            fputs($file, "\xEF\xBB\xBF");
            fputs($file, "sep=;\n");
            fputcsv($file, ['ID Pelanggan', 'Nama Pelanggan', 'Email', 'Kontak/Telepon', 'Lokasi', 'Total Pesanan', 'Total Transaksi', 'Status'], ';');

            foreach ($customers as $c) {
                fputcsv($file, [
                    $c->id,
                    LayananLaporanPenjualan::sanitizeSpreadsheetCell($c->name),
                    LayananLaporanPenjualan::sanitizeSpreadsheetCell($c->user?->email ?? '-'),
                    LayananLaporanPenjualan::sanitizeSpreadsheetCell($c->contact ?? '-'),
                    LayananLaporanPenjualan::sanitizeSpreadsheetCell($c->location ?? '-'),
                    $c->orders_count ?? 0,
                    'Rp ' . number_format($c->spent ?? 0, 0, ',', '.'),
                    LayananLaporanPenjualan::sanitizeSpreadsheetCell($c->status ?? 'Active')
                ], ';');
            }
            fclose($file);
        };

        return response()->stream($callback, 200, $headers);
    }

    public function bulkDelete(Request $request)
    {
        $validated = $request->validate([
            'ids' => 'required|array|min:1',
            'ids.*' => 'exists:pelanggan,id',
        ]);

        $count = count($validated['ids']);
        Pelanggan::whereIn('id', $validated['ids'])->delete();

        return redirect()->route('customers.index')->with('success', "{$count} data pelanggan berhasil dihapus.");
    }
}
