<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Retur;
use App\Models\Pesanan;
use App\Models\Produk;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use App\Services\LayananNotifikasi;
use App\Mail\SuratReturProdukKasir;

class PengendaliRetur extends Controller
{
    public function index(Request $request)
    {
        $query = Retur::query();
        
        if ($request->filled('search')) {
            $rawTerm = trim($request->search);
            $searchTerm = '%' . $rawTerm . '%';
            
            $statusMap = [
                'baru'      => 'New',
                'diproses'  => 'Processed',
                'diterima'  => 'Accepted',
                'disetujui' => 'Accepted',
                'ditolak'   => 'Rejected',
                'selesai'   => 'Done',
            ];
            $mappedStatus = $statusMap[strtolower($rawTerm)] ?? null;

            $query->where(function($q) use ($searchTerm, $mappedStatus) {
                $q->where('customer_name', 'like', $searchTerm)
                  ->orWhere('order_id', 'like', $searchTerm)
                  ->orWhere('product_name', 'like', $searchTerm)
                  ->orWhere('reason', 'like', $searchTerm)
                  ->orWhere('status', 'like', $searchTerm);
                  
                if ($mappedStatus) {
                    $q->orWhere('status', $mappedStatus);
                }
            });
        }

        if ($request->has('status') && is_array($request->status)) {
            $query->whereIn('status', $request->status);
        } elseif ($request->filled('filter') && $request->filter != 'All') {
            $query->where('status', $request->filter);
        }

        $returns = $query->latest()->paginate(10)->withQueryString();

        // Status counts for tab navigation
        $statusCounts = [
            'All'       => Retur::count(),
            'New'       => Retur::where('status', 'New')->count(),
            'Processed' => Retur::where('status', 'Processed')->count(),
            'Accepted'  => Retur::where('status', 'Accepted')->count(),
            'Rejected'  => Retur::where('status', 'Rejected')->count(),
            'Done'      => Retur::where('status', 'Done')->count(),
        ];

        // Completed orders for smart selection
        $completedOrders = Pesanan::whereIn(DB::raw('LOWER(order_status)'), ['selesai', 'completed', 'delivered'])
            ->latest()
            ->limit(50)
            ->get();

        // Active products for quick selector
        $allProducts = Produk::orderBy('product_name')->get();

        return view('Admin.kelola-penjualan.retur', compact('returns', 'statusCounts', 'completedOrders', 'allProducts'));
    }

    private function deleteReturnPhoto(?string $photoPath): void
    {
        if (empty($photoPath)) {
            return;
        }

        if (str_starts_with($photoPath, 'storage/')) {
            $diskPath = substr($photoPath, 8);
            if ($diskPath !== '' && Storage::disk('public')->exists($diskPath)) {
                Storage::disk('public')->delete($diskPath);
            }
        } elseif (str_starts_with($photoPath, 'uploads/retur/') && !str_contains($photoPath, '..')) {
            $fullPath = public_path($photoPath);
            if (is_file($fullPath)) {
                @unlink($fullPath);
            }
        }
    }

    public function store(Request $request)
    {
        $unexpectedFileKeys = array_diff(array_keys($request->allFiles()), ['foto_retur', 'photo']);
        if (!empty($unexpectedFileKeys)) {
            throw ValidationException::withMessages([
                'foto_retur' => 'Field berkas unggahan tidak valid.',
            ]);
        }

        $request->validate([
            'customer_name' => 'required|string|max:255',
            'order_id' => 'required|string|max:255',
            'reason' => 'required|string|max:255',
            'return_date' => 'required|date',
            'product_name' => 'required|string|max:255',
            'status' => 'required|string|in:New,Processed,Accepted,Rejected,Done,rejected',
            'foto_retur' => 'nullable|image|mimes:jpeg,png,jpg,gif,webp|extensions:jpeg,png,jpg,gif,webp|max:5120',
            'photo' => 'nullable|image|mimes:jpeg,png,jpg,gif,webp|extensions:jpeg,png,jpg,gif,webp|max:5120',
        ]);

        $data = $request->only(['customer_name', 'order_id', 'reason', 'return_date', 'product_name', 'status']);
        $file = $request->file('foto_retur') ?? $request->file('photo');

        if ($file) {
            $storedPath = \App\Support\UnggahGambar::store($file, 'uploads/returs', $request->hasFile('foto_retur') ? 'foto_retur' : 'photo', 'evidence');
            $data['return_photo'] = 'storage/' . $storedPath;
        }

        // Simpan retur ke database - gunakan cara eksplisit
        $return = new Retur();
        $return->customer_name = $data['customer_name'];
        $return->order_id = $data['order_id'];
        $return->reason = $data['reason'];
        $return->return_date = $data['return_date'];
        $return->product_name = $data['product_name'];
        $return->status = $data['status'];
        $return->return_photo = $data['return_photo'] ?? null;
        try {
            $return->save();
        } catch (\Throwable $error) {
            $this->deleteReturnPhoto($return->return_photo);
            throw $error;
        }

        $savedReturn = Retur::findOrFail($return->id);

        // Kirim notifikasi email berdasarkan data tersimpan tersebut
        try {
            LayananNotifikasi::sendToCashier(new SuratReturProdukKasir($savedReturn));
        } catch (\Exception $e) {
            Log::error('Gagal mengirim email retur kasir: ' . $e->getMessage());
        }

        return redirect()->route('returs.index')->with('success', 'Retur berhasil ditambahkan.');
    }

    /**
     * @param  \Illuminate\Http\Request  $request
     * @param  int|string  $id
     * @return \Illuminate\Http\RedirectResponse
     */
    public function update(Request $request, $id)
    {
        $return = Retur::findOrFail($id);

        $unexpectedFileKeys = array_diff(array_keys($request->allFiles()), ['foto_retur', 'photo']);
        if (!empty($unexpectedFileKeys)) {
            throw ValidationException::withMessages([
                'foto_retur' => 'Field berkas unggahan tidak valid.',
            ]);
        }

        $request->validate([
            'status' => 'required|string|in:New,Processed,Accepted,Rejected,Done,rejected',
            'catatan_admin' => 'nullable|string|max:2000',
            'customer_name' => 'nullable|string|max:255',
            'order_id' => 'nullable|string|max:255',
            'reason' => 'nullable|string|max:255',
            'return_date' => 'nullable|date',
            'product_name' => 'nullable|string|max:255',
            'foto_retur' => 'nullable|image|mimes:jpeg,png,jpg,gif,webp|extensions:jpeg,png,jpg,gif,webp|max:5120',
            'photo' => 'nullable|image|mimes:jpeg,png,jpg,gif,webp|extensions:jpeg,png,jpg,gif,webp|max:5120',
        ]);

        $data = [
            'status' => $request->status,
            'admin_notes' => $request->catatan_admin,
        ];

        // Fallback untuk pemanggilan legacy/test
        if ($request->filled('customer_name')) {
            $data['customer_name'] = $request->customer_name;
        }
        if ($request->filled('order_id')) {
            $data['order_id'] = $request->order_id;
        }
        if ($request->filled('reason')) {
            $data['reason'] = $request->reason;
        }
        if ($request->filled('return_date')) {
            $data['return_date'] = $request->return_date;
        }
        if ($request->filled('product_name')) {
            $data['product_name'] = $request->product_name;
        }

        $file = $request->file('foto_retur') ?? $request->file('photo');
        $oldPhoto = $return->return_photo;
        if ($file) {
            $storedPath = \App\Support\UnggahGambar::store($file, 'uploads/returs', $request->hasFile('foto_retur') ? 'foto_retur' : 'photo', 'evidence');
            $data['return_photo'] = 'storage/' . $storedPath;
        }

        try {
            $return->update($data);
        } catch (\Throwable $error) {
            if ($file) {
                $this->deleteReturnPhoto($data['return_photo']);
            }
            throw $error;
        }
        if ($file) {
            $this->deleteReturnPhoto($oldPhoto);
        }

        return redirect()->route('returs.index')->with('success', 'Retur berhasil diperbarui.');
    }

    /**
     * Quick update return status from modal or detail view
     */
    public function updateStatus(Request $request, $id)
    {
        $request->validate([
            'status' => 'required|string|in:New,Processed,Accepted,Rejected,Done,rejected',
            'catatan_admin' => 'nullable|string|max:2000',
        ]);

        $return = Retur::findOrFail($id);
        $return->status = $request->status;
        if ($request->has('catatan_admin')) {
            $return->admin_notes = $request->catatan_admin;
        }
        $return->save();

        return redirect()->back()->with('success', 'Status retur #' . $return->id . ' berhasil diubah menjadi ' . $return->status_label . '.');
    }


    /**
     * @param  int|string  $id
     * @return \Illuminate\Http\RedirectResponse
     */
    public function destroy($id)
    {
        $return = Retur::findOrFail($id);
        $this->deleteReturnPhoto($return->return_photo);
        $return->delete();

        return redirect()->route('returs.index')->with('success', 'Retur berhasil dihapus.');
    }

    public function exportReturns()
    {
        $fileName = 'data-retur-produk-' . date('Y-m-d-His') . '.csv';
        $returns = Retur::latest()->get();

        $headers = [
            "Content-type" => "text/csv; charset=UTF-8",
            "Content-Disposition" => "attachment; filename=$fileName",
            "Pragma" => "no-cache",
            "Cache-Control" => "must-revalidate, post-check=0, pre-check=0",
            "Expires" => "0"
        ];

        $callback = function () use ($returns) {
            $file = fopen('php://output', 'w');
            fputs($file, "\xEF\xBB\xBF");
            fputs($file, "sep=;\n");
            fputcsv($file, ['ID Retur', 'No. Pesanan', 'Tanggal Retur', 'Nama Pelanggan', 'Nama Produk', 'Alasan Retur', 'Status'], ';');

            foreach ($returns as $r) {
                fputcsv($file, [
                    $r->id,
                    \App\Services\LayananLaporanPenjualan::sanitizeSpreadsheetCell($r->order_id ?? '-'),
                    $r->return_date ? date('d-m-Y', strtotime($r->return_date)) : '-',
                    \App\Services\LayananLaporanPenjualan::sanitizeSpreadsheetCell($r->customer_name ?? '-'),
                    \App\Services\LayananLaporanPenjualan::sanitizeSpreadsheetCell($r->product_name ?? '-'),
                    \App\Services\LayananLaporanPenjualan::sanitizeSpreadsheetCell($r->reason ?? '-'),
                    \App\Services\LayananLaporanPenjualan::sanitizeSpreadsheetCell($r->status ?? 'New')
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
            'ids.*' => 'exists:retur,id',
        ]);

        $returns = Retur::whereIn('id', $validated['ids'])->get();
        foreach ($returns as $return) {
            $this->deleteReturnPhoto($return->return_photo);
            $return->delete();
        }

        $count = count($validated['ids']);
        return redirect()->route('returs.index')->with('success', "{$count} data retur berhasil dihapus.");
    }
}
