<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Produk;
use App\Models\Kategori;
use App\Services\LayananLaporanPenjualan;
use App\Support\UnggahGambar;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;

class PengendaliProduk extends Controller
{
    public function index(Request $request)
    {
        Produk::checkAndEmptyExpiredProducts();

        $query = Produk::with(['category', 'activeDiscount'])
            ->where(function($q) {
                $q->where('product_type', 'showcase')
                  ->orWhereNull('product_type');
            });

        if ($request->has('search') && $request->search != '') {
            $searchTerm = '%' . $request->search . '%';
            $query->where(function($q) use ($searchTerm) {
                $q->where('product_name', 'like', $searchTerm)
                  ->orWhere('description', 'like', $searchTerm);
            });
        }
        if ($request->has('kategori') && !empty($request->kategori)) {
            $categoryIds = is_array($request->kategori) ? $request->kategori : [$request->kategori];
            $query->whereIn('category_id', $categoryIds);
        }

        if ($request->has('status') && is_array($request->status)) {
            $this->applyStockStatusFilter($query, $request->status);
        }

        if ($request->has('diskon')) {
            $query->whereHas('activeDiscount');
        }

        if ($request->has('terbaru')) {
            $query->latest();
        } else {
            $query->latest();
        }

        $products = $query->paginate(10)->withQueryString();
        $categories = Kategori::orderBy('category_name', 'asc')->get();
        return view('Admin.kelola-produk.produk', compact('products', 'categories'));
    }

    public function customIndex(Request $request)
    {
        $query = Produk::with(['category', 'activeDiscount'])
            ->where('product_type', 'kustom');

        if ($request->has('search') && $request->search != '') {
            $searchTerm = '%' . $request->search . '%';
            $query->where(function($q) use ($searchTerm) {
                $q->where('product_name', 'like', $searchTerm)
                  ->orWhere('description', 'like', $searchTerm);
            });
        }
        if ($request->has('kategori') && !empty($request->kategori)) {
            $categoryIds = is_array($request->kategori) ? $request->kategori : [$request->kategori];
            $query->whereIn('category_id', $categoryIds);
        }

        if ($request->has('status') && is_array($request->status)) {
            $this->applyStockStatusFilter($query, $request->status);
        }

        if ($request->has('diskon')) {
            $query->whereHas('activeDiscount');
        }

        if ($request->has('terbaru')) {
            $query->latest();
        } else {
            $query->latest();
        }

        $products = $query->paginate(10)->withQueryString();
        $categories = Kategori::orderBy('category_name', 'asc')->get();
        return view('Admin.kelola-produk.produk-kustom', compact('products', 'categories'));
    }

    public function create(Request $request)
    {
        if (auth()->check() && auth()->user()->role === 'kasir' && $request->query('jenis') === 'kustom') {
            return redirect()->route('orders.index')->with('error', 'Anda tidak memiliki hak akses ke halaman ini.');
        }

        $categories = Kategori::all();
        $product = new Produk();
        if (auth()->check() && auth()->user()->role === 'kasir') {
            $product->product_type = 'showcase';
        } elseif ($request->filled('jenis')) {
            $product->product_type = $request->query('jenis');
        }
        return view('Admin.kelola-produk.formulir-produk', compact('product', 'categories'));
    }

    public function store(Request $request)
    {
        $validated = $request->validate([
            'nama_produk' => 'required|string|max:255',
            'id_kategori' => 'nullable|exists:kategori,category_id',
            'jenis_produk' => 'nullable|string|in:showcase,kustom',
            'harga' => 'required|integer|min:0',
            'harga_max' => 'nullable|integer|min:0',
            'status_produk' => 'required',
            'deskripsi' => 'nullable|string',
            'tanggal_expired' => 'nullable|date',
            'bisa_custom_teks' => 'nullable|boolean',
            'is_signature' => 'nullable|boolean',
            'foto_1' => 'nullable|image|mimes:jpeg,png,jpg,gif,webp|extensions:jpeg,png,jpg,gif,webp|max:4096',
            'foto_2' => 'nullable|image|mimes:jpeg,png,jpg,gif,webp|extensions:jpeg,png,jpg,gif,webp|max:4096',
            'foto_3' => 'nullable|image|mimes:jpeg,png,jpg,gif,webp|extensions:jpeg,png,jpg,gif,webp|max:4096',
            'foto_4' => 'nullable|image|mimes:jpeg,png,jpg,gif,webp|extensions:jpeg,png,jpg,gif,webp|max:4096',
        ]);
        foreach ([
            'id_produk' => 'product_id',
            'id_kategori' => 'category_id',
            'nama_produk' => 'product_name',
            'harga' => 'price',
            'status_produk' => 'product_status',
            'deskripsi' => 'description',
            'tanggal_expired' => 'expiry_date',
            'foto_1' => 'photo_1',
            'foto_2' => 'photo_2',
            'foto_3' => 'photo_3',
            'foto_4' => 'photo_4',
            'jenis_produk' => 'product_type',
            'harga_max' => 'max_price',
            'bisa_custom_teks' => 'allows_custom_text',
        ] as $inputKey => $column) {
            if (array_key_exists($inputKey, $validated)) {
                $validated[$column] = $validated[$inputKey];
                unset($validated[$inputKey]);
            }
        }

        $validated['allows_custom_text'] = $request->boolean('bisa_custom_teks');
        $validated['is_signature'] = $request->boolean('is_signature');

        if (auth()->check() && auth()->user()->role === 'kasir') {
            $validated['product_type'] = 'showcase';
        } elseif (empty($validated['product_type'])) {
            $validated['product_type'] = $request->input('jenis_produk', 'showcase');
        }

        if ($validated['product_type'] === 'showcase') {
            $validated['max_price'] = null;
        } else if ($validated['product_type'] === 'kustom') {
            $validated['expiry_date'] = null;
        }

        $this->validateStockExpiry(new Produk(), $validated);

        $newPhotos = [];
        try {
            $this->storeProductPhotos($request, $validated, $newPhotos);
            DB::transaction(static function () use ($validated) {
                Produk::create($validated);
            });
        } catch (\Throwable $exception) {
            $this->deleteProductPhotos($newPhotos);
            throw $exception;
        }

        $redirectRoute = ($validated['product_type'] === 'kustom') ? 'products.custom' : 'products.index';
        return redirect()->route($redirectRoute)->with('success', 'Produk berhasil ditambahkan');
    }

    public function edit(Produk $product)
    {
        if (auth()->check() && auth()->user()->role === 'kasir' && $product->product_type === 'kustom') {
            return redirect()->route('orders.index')->with('error', 'Anda tidak memiliki hak akses ke halaman ini.');
        }

        $categories = Kategori::all();
        return view('Admin.kelola-produk.formulir-produk', ['product' => $product, 'categories' => $categories]);
    }

    public function update(Request $request, Produk $product)
    {
        if (auth()->check() && auth()->user()->role === 'kasir' && $product->product_type === 'kustom') {
            return redirect()->route('orders.index')->with('error', 'Anda tidak memiliki hak akses ke halaman ini.');
        }

        $validated = $request->validate([
            'nama_produk' => 'required|string|max:255',
            'id_kategori' => 'nullable|exists:kategori,category_id',
            'jenis_produk' => 'nullable|string|in:showcase,kustom',
            'harga' => 'required|integer|min:0',
            'harga_max' => 'nullable|integer|min:0',
            'status_produk' => 'required',
            'deskripsi' => 'nullable|string',
            'tanggal_expired' => 'nullable|date',
            'bisa_custom_teks' => 'nullable|boolean',
            'is_signature' => 'nullable|boolean',
            'foto_1' => 'nullable|image|mimes:jpeg,png,jpg,gif,webp|extensions:jpeg,png,jpg,gif,webp|max:4096',
            'foto_2' => 'nullable|image|mimes:jpeg,png,jpg,gif,webp|extensions:jpeg,png,jpg,gif,webp|max:4096',
            'foto_3' => 'nullable|image|mimes:jpeg,png,jpg,gif,webp|extensions:jpeg,png,jpg,gif,webp|max:4096',
            'foto_4' => 'nullable|image|mimes:jpeg,png,jpg,gif,webp|extensions:jpeg,png,jpg,gif,webp|max:4096',
        ]);
        foreach ([
            'id_produk' => 'product_id',
            'id_kategori' => 'category_id',
            'nama_produk' => 'product_name',
            'harga' => 'price',
            'status_produk' => 'product_status',
            'deskripsi' => 'description',
            'tanggal_expired' => 'expiry_date',
            'foto_1' => 'photo_1',
            'foto_2' => 'photo_2',
            'foto_3' => 'photo_3',
            'foto_4' => 'photo_4',
            'jenis_produk' => 'product_type',
            'harga_max' => 'max_price',
            'bisa_custom_teks' => 'allows_custom_text',
        ] as $inputKey => $column) {
            if (array_key_exists($inputKey, $validated)) {
                $validated[$column] = $validated[$inputKey];
                unset($validated[$inputKey]);
            }
        }

        $newPhotos = [];
        try {
            DB::transaction(function () use ($request, $product, $validated, &$newPhotos) {
                $locked = Produk::where('product_id', $product->product_id)->lockForUpdate()->firstOrFail();
                if (auth()->user()->role === 'kasir' && $locked->product_type === 'kustom') {
                    abort(403);
                }
                $validated['allows_custom_text'] = $request->boolean('bisa_custom_teks');
                $validated['is_signature'] = $request->boolean('is_signature');

                if (auth()->user()->role === 'kasir') {
                    $validated['product_type'] = 'showcase';
                } elseif (empty($validated['product_type'])) {
                    $validated['product_type'] = $locked->product_type ?? 'showcase';
                }

                if ($validated['product_type'] === 'showcase') {
                    $validated['max_price'] = null;
                } elseif ($validated['product_type'] === 'kustom') {
                    $validated['expiry_date'] = null;
                }

                $this->validateStockExpiry($locked, $validated);

                $oldPhotos = [];
                foreach (['foto_1', 'foto_2', 'foto_3', 'foto_4'] as $photo) {
                    if ($request->hasFile($photo) && $locked->{str_replace('foto_', 'photo_', $photo)}) {
                        $oldPhotos[] = $locked->{str_replace('foto_', 'photo_', $photo)};
                    }
                }
                $this->storeProductPhotos($request, $validated, $newPhotos);

                $locked->update($validated);
                $product->setRawAttributes($locked->getAttributes(), true);
                DB::afterCommit(function () use ($oldPhotos) {
                    $this->deleteProductPhotos($oldPhotos);
                });
            });
        } catch (\Throwable $exception) {
            $this->deleteProductPhotos($newPhotos);
            throw $exception;
        }

        $redirectRoute = ($product->product_type === 'kustom') ? 'products.custom' : 'products.index';
        return redirect()->route($redirectRoute)->with('success', 'Produk berhasil diperbarui');
    }

    private function storeProductPhotos(Request $request, array &$attributes, array &$newPhotos): void
    {
        foreach (['foto_1', 'foto_2', 'foto_3', 'foto_4'] as $photo) {
            if (!$request->hasFile($photo)) {
                unset($attributes[str_replace('foto_', 'photo_', $photo)]);
                continue;
            }
            $path = UnggahGambar::store($request->file($photo), 'products', $photo);
            $newPhotos[] = $path;
            $attributes[str_replace('foto_', 'photo_', $photo)] = $path;
        }
    }

    private function deleteProductPhotos(array $paths): void
    {
        if ($paths === []) {
            return;
        }
        try {
            if (!Storage::disk('public')->delete($paths)) {
                \Illuminate\Support\Facades\Log::error('Product photo cleanup failed.');
            }
        } catch (\Throwable $exception) {
            \Illuminate\Support\Facades\Log::error('Product photo cleanup failed: ' . $exception->getMessage());
        }
    }

    private function applyStockStatusFilter($query, array $statuses): void
    {
        $normalized = array_map(static fn ($s) => strtolower(trim((string) $s)), $statuses);
        $wantTersedia = in_array('tersedia', $normalized, true);
        $wantHabis = in_array('habis', $normalized, true);

        if ($wantTersedia === $wantHabis) {
            return;
        }

        if ($wantTersedia) {
            $query->whereNotNull('product_status')
                ->whereRaw("LOWER(TRIM(product_status)) NOT IN ('', '0', 'habis')");
            return;
        }

        $query->where(function ($q) {
            $q->whereNull('product_status')
              ->orWhereRaw("LOWER(TRIM(product_status)) IN ('', '0', 'habis')");
        });
    }

    private function validateStockExpiry(Produk $product, array $attributes): void
    {
        if (($attributes['product_type'] ?? $product->product_type) === 'kustom') {
            return;
        }

        $today = now(config('app.timezone'))->toDateString();
        $newExpiry = $attributes['expiry_date'] ?? null;
        if (!$newExpiry || $newExpiry <= $today) {
            throw ValidationException::withMessages([
                'tanggal_expired' => !$newExpiry
                    ? 'Tanggal kedaluwarsa wajib diisi untuk produk etalase.'
                    : 'Tanggal kedaluwarsa harus setelah hari ini.',
            ]);
        }
    }

    public function destroy(Produk $product)
    {
        $isCustom = ($product->product_type === 'kustom');
        foreach (['foto_1', 'foto_2', 'foto_3', 'foto_4'] as $photo) {
            if ($product->{str_replace('foto_', 'photo_', $photo)}) {
                Storage::disk('public')->delete($product->{str_replace('foto_', 'photo_', $photo)});
            }
        }
        $product->delete();

        $redirectRoute = $isCustom ? 'products.custom' : 'products.index';
        return redirect()->route($redirectRoute)->with('success', 'Produk berhasil dihapus');
    }

    public function exportProducts(Request $request)
    {
        $type = $request->get('jenis', 'showcase');
        $fileName = 'data-produk-' . $type . '-' . date('Y-m-d-His') . '.csv';

        $query = Produk::with('category');
        if ($type === 'kustom') {
            $query->where('product_type', 'kustom');
        } else {
            $query->where(function($q) {
                $q->where('product_type', 'showcase')->orWhereNull('product_type');
            });
        }
        $products = $query->latest()->get();

        $headers = [
            "Content-type" => "text/csv; charset=UTF-8",
            "Content-Disposition" => "attachment; filename=$fileName",
            "Pragma" => "no-cache",
            "Cache-Control" => "must-revalidate, post-check=0, pre-check=0",
            "Expires" => "0"
        ];

        $callback = function () use ($products, $type) {
            $file = fopen('php://output', 'w');
            fputs($file, "\xEF\xBB\xBF");
            fputs($file, "sep=;\n");
            if ($type === 'kustom') {
                fputcsv($file, ['ID Produk', 'Nama Produk', 'Kategori', 'Jenis', 'Status Stok', 'Harga Minimum', 'Harga Maksimum'], ';');
                foreach ($products as $p) {
                    fputcsv($file, [
                        $p->product_id,
                        LayananLaporanPenjualan::sanitizeSpreadsheetCell($p->product_name),
                        LayananLaporanPenjualan::sanitizeSpreadsheetCell($p->category ? $p->category->category_name : 'Tanpa Kategori'),
                        'Kustom',
                        LayananLaporanPenjualan::sanitizeSpreadsheetCell($p->product_status),
                        'Rp ' . number_format($p->price ?? 0, 0, ',', '.'),
                        'Rp ' . number_format($p->max_price ?? $p->price ?? 0, 0, ',', '.')
                    ], ';');
                }
            } else {
                fputcsv($file, ['ID Produk', 'Nama Produk', 'Kategori', 'Jenis', 'Status Stok', 'Harga Produk', 'Tanggal Kedaluwarsa'], ';');
                foreach ($products as $p) {
                    fputcsv($file, [
                        $p->product_id,
                        LayananLaporanPenjualan::sanitizeSpreadsheetCell($p->product_name),
                        LayananLaporanPenjualan::sanitizeSpreadsheetCell($p->category ? $p->category->category_name : 'Tanpa Kategori'),
                        'Etalase',
                        LayananLaporanPenjualan::sanitizeSpreadsheetCell($p->product_status),
                        'Rp ' . number_format($p->price ?? 0, 0, ',', '.'),
                        $p->expiry_date ? date('d-m-Y', strtotime($p->expiry_date)) : '-'
                    ], ';');
                }
            }
            fclose($file);
        };

        return response()->stream($callback, 200, $headers);
    }

    public function bulkDelete(Request $request)
    {
        $validated = $request->validate([
            'ids' => 'required|array|min:1',
            'ids.*' => 'exists:produk,product_id',
        ]);
        foreach ([
            'id_produk' => 'product_id',
            'id_kategori' => 'category_id',
            'nama_produk' => 'product_name',
            'harga' => 'price',
            'status_produk' => 'product_status',
            'deskripsi' => 'description',
            'tanggal_expired' => 'expiry_date',
            'foto_1' => 'photo_1',
            'foto_2' => 'photo_2',
            'foto_3' => 'photo_3',
            'foto_4' => 'photo_4',
            'jenis_produk' => 'product_type',
            'harga_max' => 'max_price',
            'bisa_custom_teks' => 'allows_custom_text',
        ] as $inputKey => $column) {
            if (array_key_exists($inputKey, $validated)) {
                $validated[$column] = $validated[$inputKey];
                unset($validated[$inputKey]);
            }
        }

        $products = Produk::whereIn('product_id', $validated['ids'])->get();
        foreach ($products as $product) {
            foreach (['foto_1', 'foto_2', 'foto_3', 'foto_4'] as $photo) {
                if ($product->{str_replace('foto_', 'photo_', $photo)} && Storage::disk('public')->exists($product->{str_replace('foto_', 'photo_', $photo)})) {
                    Storage::disk('public')->delete($product->{str_replace('foto_', 'photo_', $photo)});
                }
            }
            $product->delete();
        }

        $count = count($validated['ids']);
        $redirectRoute = $request->input('redirect_to') === 'custom' ? 'products.custom' : 'products.index';

        return redirect()->route($redirectRoute)->with('success', "{$count} product berhasil dihapus.");
    }
}
