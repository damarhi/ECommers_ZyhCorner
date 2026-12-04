<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Produk;
use App\Models\ProdukKedaluwarsa;
use Illuminate\Http\Request;
use Carbon\Carbon;

class PengendaliProdukKadaluarsa extends Controller
{
    /**
     * Otomatis melakukan sinkronisasi produk showcase yang telah memasuki tanggal kadaluarsa ke tabel dataset produk_kadaluarsas.
     */
    protected function syncExpiredProducts()
    {
        Produk::checkAndEmptyExpiredProducts();
    }

    public function index(Request $request)
    {
        // Jalankan sinkronisasi otomatis setiap halaman diakses
        $this->syncExpiredProducts();

        $query = ProdukKedaluwarsa::with('product.category');

        if ($request->filled('search')) {
            $search = $request->input('search');
            $query->whereHas('product', function($q) use ($search) {
                $q->where('product_name', 'like', '%' . $search . '%');
            });
        }

        if ($request->filled('status')) {
            $query->where('action_status', $request->input('status'));
        }

        $expiredItems = $query->latest('expiry_date')->paginate(10)->withQueryString();

        // Data KPI Rangkuman
        $totalExpired = ProdukKedaluwarsa::count();
        $needsAction = ProdukKedaluwarsa::where('action_status', 'Perlu Tindakan')->count();
        $actionTaken = ProdukKedaluwarsa::where('action_status', '!=', 'Perlu Tindakan')->count();

        return view('Admin.kelola-produk.produk-kedaluwarsa', compact(
            'expiredItems',
            'totalExpired',
            'needsAction',
            'actionTaken'
        ));
    }

    public function update(Request $request, $id)
    {
        $validated = $request->validate([
            'status_tindakan' => 'required|in:Perlu Tindakan,Diarsipkan,Dimusnahkan,Diretur',
            'catatan' => 'nullable|string',
        ]);
        foreach ([
            'id_expired' => 'expiry_id',
            'id_produk' => 'product_id',
            'tanggal_expired' => 'expiry_date',
            'jumlah_stok' => 'stock_quantity',
            'status_tindakan' => 'action_status',
            'catatan' => 'notes',
        ] as $inputKey => $column) {
            if (array_key_exists($inputKey, $validated)) {
                $validated[$column] = $validated[$inputKey];
                unset($validated[$inputKey]);
            }
        }

        $item = ProdukKedaluwarsa::findOrFail($id);
        $item->update($validated);

        return redirect()->route('products.expired.index')->with('success', 'Status product expiry berhasil diperbarui.');
    }

    public function destroy($id)
    {
        $item = ProdukKedaluwarsa::findOrFail($id);
        $item->delete();

        return redirect()->route('products.expired.index')->with('success', 'Data product expiry berhasil dihapus.');
    }

    public function bulkDelete(Request $request)
    {
        $validated = $request->validate([
            'ids' => 'required|array|min:1',
            'ids.*' => 'exists:produk_kedaluwarsa,expiry_id',
        ]);
        foreach ([
            'id_expired' => 'expiry_id',
            'id_produk' => 'product_id',
            'tanggal_expired' => 'expiry_date',
            'jumlah_stok' => 'stock_quantity',
            'status_tindakan' => 'action_status',
            'catatan' => 'notes',
        ] as $inputKey => $column) {
            if (array_key_exists($inputKey, $validated)) {
                $validated[$column] = $validated[$inputKey];
                unset($validated[$inputKey]);
            }
        }

        $count = count($validated['ids']);
        ProdukKedaluwarsa::whereIn('expiry_id', $validated['ids'])->delete();

        return redirect()->route('products.expired.index')->with('success', "{$count} data product expiry berhasil dihapus.");
    }
}
