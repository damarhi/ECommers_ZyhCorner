<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use App\Models\Produk;
use App\Models\Kategori;
use App\Models\Pesanan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class PosController extends Controller
{
    public function index(Request $request)
    {
        // Auto sync expired products
        Produk::checkAndEmptyExpiredProducts();

        // Only display showcase products (ready to sell in offline store)
        $query = Produk::with(['kategori', 'diskonAktif'])
            ->where(function($q) {
                $q->where('jenis_produk', 'showcase')
                  ->orWhereNull('jenis_produk');
            });

        if ($request->has('search') && $request->search != '') {
            $searchTerm = '%' . $request->search . '%';
            $query->where(function($q) use ($searchTerm) {
                $q->where('nama_produk', 'like', $searchTerm)
                  ->orWhere('deskripsi', 'like', $searchTerm);
            });
        }

        if ($request->has('kategori') && is_array($request->kategori)) {
            $query->whereIn('id_kategori', $request->kategori);
        }

        // Prioritaskan produk yang memiliki stok (> 0) berada di urutan teratas
        $query->orderByRaw("CASE 
            WHEN LOWER(status_produk) = 'tersedia' THEN 1 
            WHEN status_produk IS NOT NULL AND status_produk != '' AND status_produk != '0' AND LOWER(status_produk) != 'habis' THEN 1 
            ELSE 0 
        END DESC")->latest();

        $products = $query->paginate(20)->withQueryString();
        $kategoris = Kategori::all();
        return view('Admin.kelola_penjualan.pos', compact('products', 'kategoris'));
    }

    public function checkoutPage()
    {
        return view('Admin.kelola_penjualan.pos_checkout');
    }

    public function checkout(Request $request)
    {
        $items = $request->input('items');
        if (empty($items) || !is_array($items)) {
            return response()->json([
                'success' => false,
                'message' => 'Keranjang belanja kosong!'
            ], 400);
        }

        $aggregatedQty = [];
        $rawList = [];
        $keyedCart = !array_is_list($items);
        foreach ($items as $key => $item) {
            if (!is_array($item)) {
                return response()->json(['success' => false, 'message' => 'Produk dalam keranjang tidak valid!'], 400);
            }
            $productId = $item['id'] ?? $item['id_produk'] ?? ($keyedCart ? $key : null);
            $quantity = $item['quantity'] ?? $item['qty'] ?? null;
            foreach ([$productId, $quantity] as $value) {
                if ((!is_int($value) && !is_string($value)) || filter_var($value, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]) === false) {
                    return response()->json(['success' => false, 'message' => 'Produk dan jumlah dalam keranjang harus berupa bilangan bulat positif!'], 400);
                }
            }
            $pid = (int) $productId;
            $quantity = (int) $quantity;
            if ($quantity > PHP_INT_MAX - ($aggregatedQty[$pid] ?? 0)) {
                return response()->json(['success' => false, 'message' => 'Jumlah produk dalam keranjang terlalu besar!'], 400);
            }
            $aggregatedQty[$pid] = ($aggregatedQty[$pid] ?? 0) + $quantity;
            $rawList[] = ['id' => $pid, 'quantity' => $quantity, 'image' => $item['image'] ?? null];
        }

        $customerName = trim((string) ($request->input('customer_name') ?: 'Walk-in Customer'));
        $paymentMethod = trim((string) $request->input('payment_method', 'Cash'));

        try {
            return DB::transaction(function () use ($aggregatedQty, $rawList, $customerName, $paymentMethod) {
                $productsById = Produk::with('diskonAktif')
                    ->whereIn('id_produk', array_keys($aggregatedQty))
                    ->orderBy('id_produk')
                    ->lockForUpdate()
                    ->get()
                    ->keyBy('id_produk');
                $today = now(config('app.timezone'))->toDateString();
                $normalizedItems = [];
                $total = 0;

                foreach ($rawList as $entry) {
                    $product = $productsById->get($entry['id']);
                    if (!$product) {
                        return response()->json(['success' => false, 'message' => 'Produk tidak ditemukan di database!'], 404);
                    }
                    if (!in_array($product->jenis_produk, ['showcase', null], true)) {
                        throw new \DomainException('Produk kustom tidak dapat dijual melalui POS!');
                    }
                    if ($product->tanggal_expired && $product->tanggal_expired <= $today) {
                        throw new \DomainException('Produk "' . $product->nama_produk . '" sudah kadaluarsa!');
                    }
                    if ($product->stok <= 0) {
                        throw new \DomainException('Produk "' . $product->nama_produk . '" sudah habis!');
                    }
                    if ($product->stok < $aggregatedQty[$product->id_produk]) {
                        throw new \DomainException('Stok produk "' . $product->nama_produk . '" tidak mencukupi (tersisa ' . $product->stok . ' item).');
                    }

                    $quantity = $entry['quantity'];
                    $unitPrice = (float) ($product->harga_diskon ?? $product->harga);
                    $subtotal = $unitPrice * $quantity;
                    $total += $subtotal;
                    $normalizedItems[] = [
                        'id' => $product->id_produk,
                        'id_produk' => $product->id_produk,
                        'name' => $product->nama_produk,
                        'nama_produk' => $product->nama_produk,
                        'price' => $unitPrice,
                        'original_price' => (float) $product->harga,
                        'quantity' => $quantity,
                        'qty' => $quantity,
                        'subtotal' => $subtotal,
                        'image' => $product->foto_1 ? asset('storage/' . $product->foto_1) : $entry['image'],
                    ];
                }

                do {
                    $orderNumber = '#' . strtoupper(Str::random(6));
                } while (Pesanan::where('order_number', $orderNumber)->exists());

                $pesanan = Pesanan::create([
                    'order_number' => $orderNumber,
                    'jenis_penjualan' => 'Offline',
                    'customer_name' => $customerName,
                    'payment_method' => $paymentMethod,
                    'email_pembeli' => null,
                    'payment_status' => 'Paid',
                    'order_status' => 'selesai',
                    'total' => $total,
                    'shipping_cost' => 0,
                ]);
                foreach ($productsById as $product) {
                    $product->reduceStock($aggregatedQty[$product->id_produk]);
                }
                $pesanan->storeItemSnapshots($normalizedItems);

                return response()->json([
                    'success' => true,
                    'message' => 'Checkout berhasil dengan nomor order ' . $orderNumber,
                    'order' => $pesanan->attributesToArray() + ['items' => $normalizedItems],
                ]);
            });
        } catch (\DomainException $de) {
            return response()->json(['success' => false, 'message' => $de->getMessage()], 400);
        } catch (\Exception $e) {
            Log::error('POS checkout failed: ' . $e->getMessage());
            return response()->json([
                'success' => false,
                'message' => 'Terjadi kesalahan saat memproses checkout POS.'
            ], 500);
        }
    }

    public function addStock(Request $request, $id)
    {
        $request->validate([
            'additional_stock' => 'required|integer|min:1|max:99999',
            'tanggal_expired' => 'nullable|date',
        ]);

        $additional = (int) $request->input('additional_stock');
        $newStock = 0;
        $product = DB::transaction(function () use ($request, $id, $additional, &$newStock) {
            $locked = Produk::where('id_produk', $id)->lockForUpdate()->firstOrFail();
            $today = now(config('app.timezone'))->toDateString();
            $replacement = $request->filled('tanggal_expired')
                ? \Carbon\Carbon::parse($request->input('tanggal_expired'), config('app.timezone'))->toDateString()
                : null;
            if (($replacement !== null && $replacement <= $today)
                || ($locked->tanggal_expired && $locked->tanggal_expired <= $today && $replacement === null)) {
                throw ValidationException::withMessages([
                    'tanggal_expired' => 'Restok produk kadaluarsa memerlukan tanggal expired baru setelah hari ini.',
                ]);
            }
            $newStock = $locked->stok + $additional;
            $locked->status_produk = (string) $newStock;

            if ($request->filled('tanggal_expired')) {
                $locked->tanggal_expired = $request->input('tanggal_expired');
            }

            $locked->save();
            return $locked;
        });

        if ($request->ajax() || $request->wantsJson()) {
            return response()->json([
                'success' => true,
                'message' => "Stok produk '{$product->nama_produk}' berhasil ditambah {$additional} item (Total stok: {$newStock}).",
                'new_stock' => $newStock,
                'product_id' => $product->id_produk,
            ]);
        }

        return redirect()->back()->with('success', "Stok produk '{$product->nama_produk}' berhasil diperbarui.");
    }
}
