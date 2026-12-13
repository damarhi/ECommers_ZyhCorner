<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Diskon;
use App\Models\Produk;
use Illuminate\Http\Request;

class PengendaliDiskon extends Controller
{
    public function index(Request $request)
    {
        $query = Diskon::with('product');

        if ($request->filled('search')) {
            $search = $request->input('search');
            $query->where(function($q) use ($search) {
                $q->where('discount_name', 'like', '%' . $search . '%')
                  ->orWhereHas('product', function($pQuery) use ($search) {
                      $pQuery->where('product_name', 'like', '%' . $search . '%');
                  });
            });
        }

        if ($request->filled('status')) {
            $query->where('status', $request->input('status'));
        }

        if ($request->filled('tipe')) {
            $query->where('discount_type', $request->input('tipe'));
        }

        $discounts = $query->latest()->paginate(10)->withQueryString();
        $products = Produk::all();

        // Statistical Data
        $totalActive = Diskon::where('status', 'Aktif')->count();
        $totalDiscountedProducts = Diskon::where('status', 'Aktif')->distinct('product_id')->count('product_id');
        $averageDiscountPercent = Diskon::where('status', 'Aktif')->where('discount_type', 'persen')->avg('discount_value') ?? 0;

        return view('Admin.kelola-produk.diskon', compact(
            'discounts',
            'products',
            'totalActive',
            'totalDiscountedProducts',
            'averageDiscountPercent'
        ));
    }

    public function store(Request $request)
    {
        $valueRules = ['required', 'numeric', 'min:0'];
        if ($request->input('tipe_diskon') === 'persen') {
            $valueRules[] = 'max:100';
        }

        $validated = $request->validate([
            'id_produk' => 'required',
            'nama_diskon' => 'required|string|max:255',
            'tipe_diskon' => 'required|in:persen,nominal',
            'nilai_diskon' => $valueRules,
            'tanggal_mulai' => 'nullable|date',
            'tanggal_selesai' => 'nullable|date|after_or_equal:tanggal_mulai',
            'status' => 'required|in:Aktif,Nonaktif',
        ]);
        foreach ([
            'id_diskon' => 'discount_id',
            'id_produk' => 'product_id',
            'nama_diskon' => 'discount_name',
            'tipe_diskon' => 'discount_type',
            'nilai_diskon' => 'discount_value',
            'tanggal_mulai' => 'start_date',
            'tanggal_selesai' => 'end_date',
        ] as $inputKey => $column) {
            if (array_key_exists($inputKey, $validated)) {
                $validated[$column] = $validated[$inputKey];
                unset($validated[$inputKey]);
            }
        }

        $rawIds = $request->input('id_produk');
        $productIds = is_array($rawIds) ? array_values(array_unique($rawIds)) : [$rawIds];

        // Ensure each selected product exists (works for both scalar and array input)
        \Illuminate\Support\Facades\Validator::make(
            ['product_ids' => $productIds],
            [
                'product_ids' => 'required|array|min:1',
                'product_ids.*' => 'required|exists:produk,product_id',
            ]
        )->validate();

        unset($validated['product_id']);

        foreach ($productIds as $productId) {
            Diskon::create(array_merge($validated, [
                'product_id' => $productId,
            ]));
        }

        $count = count($productIds);
        return redirect()->route('discounts.index')->with('success', "Diskon berhasil ditambahkan untuk {$count} product.");
    }

    public function update(Request $request, Diskon $discount)
    {
        $valueRules = ['required', 'numeric', 'min:0'];
        if ($request->input('tipe_diskon') === 'persen') {
            $valueRules[] = 'max:100';
        }

        $validated = $request->validate([
            'id_produk' => 'required|exists:produk,product_id',
            'nama_diskon' => 'required|string|max:255',
            'tipe_diskon' => 'required|in:persen,nominal',
            'nilai_diskon' => $valueRules,
            'tanggal_mulai' => 'nullable|date',
            'tanggal_selesai' => 'nullable|date|after_or_equal:tanggal_mulai',
            'status' => 'required|in:Aktif,Nonaktif',
        ]);
        foreach ([
            'id_diskon' => 'discount_id',
            'id_produk' => 'product_id',
            'nama_diskon' => 'discount_name',
            'tipe_diskon' => 'discount_type',
            'nilai_diskon' => 'discount_value',
            'tanggal_mulai' => 'start_date',
            'tanggal_selesai' => 'end_date',
        ] as $inputKey => $column) {
            if (array_key_exists($inputKey, $validated)) {
                $validated[$column] = $validated[$inputKey];
                unset($validated[$inputKey]);
            }
        }

        $discount->update($validated);

        return redirect()->route('discounts.index')->with('success', 'Diskon berhasil diperbarui.');
    }

    public function destroy(Diskon $discount)
    {
        $discount->delete();

        return redirect()->route('discounts.index')->with('success', 'Diskon berhasil dihapus.');
    }

    public function toggleStatus(Diskon $discount)
    {
        $discount->status = ($discount->status === 'Aktif') ? 'Nonaktif' : 'Aktif';
        $discount->save();

        return redirect()->route('discounts.index')->with('success', 'Status diskon berhasil diubah.');
    }

    public function bulkDelete(Request $request)
    {
        $validated = $request->validate([
            'ids' => 'required|array|min:1',
            'ids.*' => 'exists:diskon,discount_id',
        ]);
        foreach ([
            'id_diskon' => 'discount_id',
            'id_produk' => 'product_id',
            'nama_diskon' => 'discount_name',
            'tipe_diskon' => 'discount_type',
            'nilai_diskon' => 'discount_value',
            'tanggal_mulai' => 'start_date',
            'tanggal_selesai' => 'end_date',
        ] as $inputKey => $column) {
            if (array_key_exists($inputKey, $validated)) {
                $validated[$column] = $validated[$inputKey];
                unset($validated[$inputKey]);
            }
        }

        $count = count($validated['ids']);
        Diskon::whereIn('discount_id', $validated['ids'])->delete();

        return redirect()->route('discounts.index')->with('success', "{$count} diskon berhasil dihapus.");
    }
}
