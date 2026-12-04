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

class PengendaliKasirPenjualan extends Controller
{
    public function index(Request $request)
    {
        // Auto sync expired products
        Produk::checkAndEmptyExpiredProducts();

        // Only display showcase products (ready to sell in offline store)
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

        if ($request->has('kategori') && is_array($request->kategori)) {
            $query->whereIn('category_id', $request->kategori);
        }

        // Prioritaskan produk yang memiliki stok (> 0) berada di urutan teratas
        $query->orderByRaw("CASE 
            WHEN LOWER(product_status) = 'tersedia' THEN 1 
            WHEN product_status IS NOT NULL AND product_status != '' AND product_status != '0' AND LOWER(product_status) != 'habis' THEN 1 
            ELSE 0 
        END DESC")->latest();

        $products = $query->paginate(20)->withQueryString();
        $categories = Kategori::all();
        return view('Admin.kelola-penjualan.kasir', compact('products', 'categories'));
    }

    public function checkoutPage()
    {
        return view('Admin.kelola-penjualan.checkout-kasir');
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

        $customerName = trim((string) ($request->input('customer_name') ?: 'Walk-in Pelanggan'));
        $paymentMethod = trim((string) $request->input('payment_method', 'Cash'));

        try {
            return DB::transaction(function () use ($aggregatedQty, $rawList, $customerName, $paymentMethod) {
                $productsById = Produk::with('activeDiscount')
                    ->whereIn('product_id', array_keys($aggregatedQty))
                    ->orderBy('product_id')
                    ->lockForUpdate()
                    ->get()
                    ->keyBy('product_id');
                $today = now(config('app.timezone'))->toDateString();
                $normalizedItems = [];
                $total = 0;

                foreach ($rawList as $entry) {
                    $product = $productsById->get($entry['id']);
                    if (!$product) {
                        return response()->json(['success' => false, 'message' => 'Produk tidak ditemukan!'], 404);
                    }
                    if (!in_array($product->product_type, ['showcase', null], true)) {
                        throw new \DomainException('Produk kustom tidak dapat dijual melalui POS!');
                    }
                    if ($product->expiry_date && $product->expiry_date <= $today) {
                        throw new \DomainException('Produk "' . $product->product_name . '" sudah kadaluarsa!');
                    }
                    if ($product->stock <= 0) {
                        throw new \DomainException('Produk "' . $product->product_name . '" sudah habis!');
                    }
                    if ($product->stock < $aggregatedQty[$product->product_id]) {
                        throw new \DomainException('Stok produk "' . $product->product_name . '" tidak mencukupi (tersisa ' . $product->stock . ' item).');
                    }

                    $quantity = $entry['quantity'];
                    $unitPrice = (float) ($product->discounted_price ?? $product->price);
                    $subtotal = $unitPrice * $quantity;
                    $total += $subtotal;
                    $normalizedItems[] = [
                        'id' => $product->product_id,
                        'id_produk' => $product->product_id,
                        'name' => $product->product_name,
                        'nama_produk' => $product->product_name,
                        'price' => $unitPrice,
                        'original_price' => (float) $product->price,
                        'quantity' => $quantity,
                        'qty' => $quantity,
                        'subtotal' => $subtotal,
                        'image' => $product->photo_1 ? asset('storage/' . $product->photo_1) : $entry['image'],
                    ];
                }

                do {
                    $orderNumber = '#' . strtoupper(Str::random(6));
                } while (Pesanan::where('order_number', $orderNumber)->exists());

                $order = Pesanan::create([
                    'order_number' => $orderNumber,
                    'sales_type' => 'Offline',
                    'customer_name' => $customerName,
                    'payment_method' => $paymentMethod,
                    'buyer_email' => null,
                    'payment_status' => 'Paid',
                    'order_status' => 'selesai',
                    'total' => $total,
                    'shipping_cost' => 0,
                ]);
                foreach ($productsById as $product) {
                    $product->reduceStock($aggregatedQty[$product->product_id]);
                }
                $order->storeItemSnapshots($normalizedItems);

                return response()->json([
                    'success' => true,
                    'message' => 'Checkout berhasil dengan nomor pesanan ' . $orderNumber,
                    'order' => $order->wireAttributes() + ['items' => $normalizedItems],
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
            $locked = Produk::where('product_id', $id)->lockForUpdate()->firstOrFail();
            $today = now(config('app.timezone'))->toDateString();
            $replacement = $request->filled('tanggal_expired')
                ? \Carbon\Carbon::parse($request->input('tanggal_expired'), config('app.timezone'))->toDateString()
                : null;
            if (($replacement !== null && $replacement <= $today)
                || ($locked->expiry_date && $locked->expiry_date <= $today && $replacement === null)) {
                throw ValidationException::withMessages([
                    'tanggal_expired' => 'Restok produk kadaluarsa memerlukan tanggal kedaluwarsa baru setelah hari ini.',
                ]);
            }
            $newStock = $locked->stock + $additional;
            $locked->product_status = (string) $newStock;

            if ($request->filled('tanggal_expired')) {
                $locked->expiry_date = $request->input('tanggal_expired');
            }

            $locked->save();
            return $locked;
        });

        if ($request->ajax() || $request->wantsJson()) {
            return response()->json([
                'success' => true,
                'message' => "Stok produk '{$product->product_name}' berhasil ditambah {$additional} item (Total stok: {$newStock}).",
                'new_stock' => $newStock,
                'product_id' => $product->product_id,
            ]);
        }

        return redirect()->back()->with('success', "Stok produk '{$product->product_name}' berhasil diperbarui.");
    }
}
