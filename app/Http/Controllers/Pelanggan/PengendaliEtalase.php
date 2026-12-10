<?php

namespace App\Http\Controllers\Pelanggan;

use App\Http\Controllers\Controller;
use App\Models\Spanduk;
use App\Models\PesanKontak;
use App\Models\Kategori;
use App\Models\Pesanan;
use App\Models\Produk;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use App\Services\LayananNotifikasi;
use App\Mail\SuratPesanKontakBaruAdmin;
use Illuminate\Support\Facades\Log;

class PengendaliEtalase extends Controller
{
    public function home()
    {
        Produk::checkAndEmptyExpiredProducts();

        $availableOrderSql = "CASE
            WHEN LOWER(product_status) = 'tersedia' THEN 1
            WHEN product_status IS NOT NULL AND product_status != '' AND product_status != '0' AND LOWER(product_status) != 'habis' THEN 1
            ELSE 0
        END DESC";

        $featuredProducts = Produk::with(['category', 'activeDiscount'])
            ->where(function($q) {
                $q->where('product_type', 'showcase')
                  ->orWhereNull('product_type');
            })
            ->where('product_status', '!=', '0')
            ->orderByRaw($availableOrderSql)
            ->orderBy('created_at', 'desc')
            ->orderBy('product_id', 'desc')
            ->limit(4)
            ->get();

        // Hot Deals: Real active discounted products from database (prioritize available stock)
        $hotDeals = Produk::with(['category', 'activeDiscount'])
            ->where(function($q) {
                $q->where('product_type', 'showcase')
                  ->orWhereNull('product_type');
            })
            ->whereHas('activeDiscount')
            ->orderByRaw($availableOrderSql)
            ->orderBy('product_id', 'desc')
            ->limit(3)
            ->get();

        if ($hotDeals->count() < 3) {
            $excludeIds = $hotDeals->pluck('product_id')->toArray();
            $extra = Produk::with(['category', 'activeDiscount'])
                ->whereNotIn('product_id', $excludeIds)
                ->where(function($q) {
                    $q->where('product_type', 'showcase')
                      ->orWhereNull('product_type');
                })
                ->orderByRaw($availableOrderSql)
                ->orderBy('product_id', 'desc')
                ->limit(3 - $hotDeals->count())
                ->get();
            $hotDeals = $hotDeals->concat($extra);
        }

        // Best Sellers: Real sales aggregated from completed/paid order items
        $bestSellers = Produk::getBestSellers(3);

        // Zyh Signatures: Curated master recipes with smart fallback
        $signatureProducts = Produk::with(['category', 'activeDiscount'])
            ->where('is_signature', true)
            ->where(function($q) {
                $q->where('product_type', 'showcase')
                  ->orWhereNull('product_type');
            })
            ->orderByRaw($availableOrderSql)
            ->orderBy('product_id', 'desc')
            ->limit(3)
            ->get();

        if ($signatureProducts->count() < 3) {
            $excludeIds = $signatureProducts->pluck('product_id')->toArray();
            $fillers = Produk::with(['category', 'activeDiscount'])
                ->whereNotIn('product_id', $excludeIds)
                ->where(function($q) {
                    $q->where('product_type', 'showcase')
                      ->orWhereNull('product_type');
                })
                ->orderByRaw($availableOrderSql)
                ->orderBy('price', 'desc')
                ->orderBy('product_id', 'desc')
                ->limit(3 - $signatureProducts->count())
                ->get();

            $signatureProducts = $signatureProducts->concat($fillers);
        }
        $topRated = $signatureProducts;
        $categories = Kategori::withCount('products')
            ->orderBy('products_count', 'desc')
            ->orderBy('category_id', 'asc')
            ->limit(5)
            ->get();
        $featuredIds = $featuredProducts->pluck('product_id')->toArray();
        $newestProducts = Produk::with(['category', 'activeDiscount'])
            ->where(function($q) {
                $q->where('product_type', 'showcase')
                  ->orWhereNull('product_type');
            })
            ->when(!empty($featuredIds), fn($q) => $q->whereNotIn('product_id', $featuredIds))
            ->orderByRaw($availableOrderSql)
            ->orderBy('created_at', 'desc')
            ->orderBy('product_id', 'desc')
            ->limit(4)
            ->get();

        // Home Hero Spanduk Slideshow (Dynamic from database)
        $heroBanners = Spanduk::where('banner_position', 'home_hero')
            ->where('status', 'Aktif')
            ->orderBy('sort_order', 'asc')
            ->get();

        $promoBanners = Spanduk::where('banner_position', 'popup_promo')->where('status', 'Aktif')->orderBy('sort_order', 'asc')->get();
        $popupBanner = $promoBanners->first();

        return view('Pelanggan.beranda', compact(
            'featuredProducts',
            'hotDeals',
            'bestSellers',
            'signatureProducts',
            'topRated',
            'categories',
            'newestProducts',
            'heroBanners',
            'promoBanners',
            'popupBanner'
        ));
    }

    public function shop(Request $request)
    {
        Produk::checkAndEmptyExpiredProducts();

        $query = Produk::with(['category', 'activeDiscount'])
            ->where(function($q) {
                $q->where('product_type', 'showcase')
                  ->orWhereNull('product_type');
            });

        // Filter by Search Query
        if ($request->filled('search')) {
            $search = trim($request->input('search'));
            $query->where(function($q) use ($search) {
                $q->where('product_name', 'like', '%' . $search . '%')
                  ->orWhere('description', 'like', '%' . $search . '%')
                  ->orWhereHas('category', function($catQuery) use ($search) {
                      $catQuery->where('category_name', 'like', '%' . $search . '%');
                  });
            });
        }

        // Filter by Category
        if ($request->filled('category')) {
            $query->where('category_id', $request->input('category'));
        }

        // Filter by Price Range (Custom Min/Max & Preset)
        if ($request->filled('min_price') || $request->filled('max_price')) {
            $rawMin = $request->input('min_price');
            $rawMax = $request->input('max_price');
            $minPrice = $rawMin !== null && $rawMin !== '' ? intval(preg_replace('/[^0-9]/', '', (string)$rawMin)) : null;
            $maxPrice = $rawMax !== null && $rawMax !== '' ? intval(preg_replace('/[^0-9]/', '', (string)$rawMax)) : null;

            if ($minPrice !== null && $maxPrice !== null && $maxPrice >= $minPrice) {
                $query->whereBetween('price', [$minPrice, $maxPrice]);
            } elseif ($minPrice !== null && $minPrice > 0) {
                $query->where('price', '>=', $minPrice);
            } elseif ($maxPrice !== null && $maxPrice > 0) {
                $query->where('price', '<=', $maxPrice);
            }
        } elseif ($request->filled('price')) {
            $priceRange = explode('-', $request->input('price'));
            if (count($priceRange) === 2) {
                $minPrice = intval($priceRange[0]) * 1000;
                $maxPrice = intval($priceRange[1]) * 1000;
                $query->whereBetween('price', [$minPrice, $maxPrice]);
            }
        }

        // Sorting (Prioritaskan produk yang memiliki stok)
        $query->orderByRaw("CASE 
            WHEN LOWER(product_status) = 'tersedia' THEN 1 
            WHEN product_status IS NOT NULL AND product_status != '' AND product_status != '0' AND LOWER(product_status) != 'habis' THEN 1 
            ELSE 0 
        END DESC");

        $sortBy = $request->input('sort_by', 'latest');
        if ($sortBy === 'price_asc') {
            $query->orderBy('price', 'asc');
        } elseif ($sortBy === 'price_desc') {
            $query->orderBy('price', 'desc');
        } else {
            $query->orderBy('created_at', 'desc');
        }

        // Pagination page size
        $perPage = intval($request->input('show', 16));
        if (!in_array($perPage, [16, 32])) {
            $perPage = 16;
        }

        $products = $query->paginate($perPage)->withQueryString();
        $categories = Kategori::all();

        $shopBanners = Spanduk::where('banner_position', 'shop_header')->where('status', 'Aktif')->orderBy('sort_order', 'asc')->get();
        $shopBanner = $shopBanners->first();

        return view('Pelanggan.toko', compact('products', 'categories', 'shopBanners', 'shopBanner'));
    }

    public function customProducts(Request $request)
    {
        Produk::checkAndEmptyExpiredProducts();

        $query = Produk::with('category')
            ->where('product_type', 'kustom');

        // Filter by Search Query
        if ($request->filled('search')) {
            $search = trim($request->input('search'));
            $query->where(function($q) use ($search) {
                $q->where('product_name', 'like', '%' . $search . '%')
                  ->orWhere('description', 'like', '%' . $search . '%')
                  ->orWhereHas('category', function($catQuery) use ($search) {
                      $catQuery->where('category_name', 'like', '%' . $search . '%');
                  });
            });
        }

        // Filter by Category
        if ($request->filled('category')) {
            $query->where('category_id', $request->input('category'));
        }

        // Filter by Price Range (Custom Min/Max & Preset)
        if ($request->filled('min_price') || $request->filled('max_price')) {
            $rawMin = $request->input('min_price');
            $rawMax = $request->input('max_price');
            $minPrice = $rawMin !== null && $rawMin !== '' ? intval(preg_replace('/[^0-9]/', '', (string)$rawMin)) : null;
            $maxPrice = $rawMax !== null && $rawMax !== '' ? intval(preg_replace('/[^0-9]/', '', (string)$rawMax)) : null;

            if ($minPrice !== null && $maxPrice !== null && $maxPrice >= $minPrice) {
                $query->whereBetween('price', [$minPrice, $maxPrice]);
            } elseif ($minPrice !== null && $minPrice > 0) {
                $query->where('price', '>=', $minPrice);
            } elseif ($maxPrice !== null && $maxPrice > 0) {
                $query->where('price', '<=', $maxPrice);
            }
        } elseif ($request->filled('price')) {
            $priceRange = explode('-', $request->input('price'));
            if (count($priceRange) === 2) {
                $minPrice = intval($priceRange[0]) * 1000;
                $maxPrice = intval($priceRange[1]) * 1000;
                $query->whereBetween('price', [$minPrice, $maxPrice]);
            }
        }

        // Sorting
        $sortBy = $request->input('sort_by', 'latest');
        if ($sortBy === 'price_asc') {
            $query->orderBy('price', 'asc');
        } elseif ($sortBy === 'price_desc') {
            $query->orderBy('price', 'desc');
        } else {
            $query->orderBy('created_at', 'desc');
        }

        // Pagination page size
        $perPage = intval($request->input('show', 16));
        if (!in_array($perPage, [16, 32])) {
            $perPage = 16;
        }

        $products = $query->paginate($perPage)->withQueryString();
        $categories = Kategori::all();
        $customBanners = Spanduk::where('banner_position', 'custom_header')->where('status', 'Aktif')->orderBy('sort_order', 'asc')->get();
        $customBanner = $customBanners->first();

        return view('Pelanggan.produk-kustom', compact('products', 'categories', 'customBanners', 'customBanner'));
    }

    public function about()
    {
        return view('Pelanggan.tentang');
    }

    public function contact()
    {
        return view('Pelanggan.kontak');
    }

    public function sendContactMessage(Request $request)
    {
        $validated = $request->validate([
            'nama' => 'required|string|max:255',
            'email' => 'required|email|max:255',
            'subjek' => 'required|string|max:255',
            'pesan' => 'required|string|max:3000',
        ], [
            'nama.required' => 'Nama lengkap wajib diisi.',
            'email.required' => 'Email wajib diisi.',
            'email.email' => 'Format email tidak valid.',
            'subjek.required' => 'Subjek pesan wajib diisi.',
            'pesan.required' => 'Isi pesan wajib diisi.',
            'pesan.max' => 'Pesan maksimal 3000 karakter.',
        ]);

        $message = PesanKontak::create([
            'name' => strip_tags($validated['nama']),
            'email' => filter_var($validated['email'], FILTER_SANITIZE_EMAIL),
            'subject' => strip_tags($validated['subjek']),
            'message' => strip_tags($validated['pesan']),
            'status' => 'Belum Dibaca',
        ]);

        try {
            LayananNotifikasi::sendToAdmin(new SuratPesanKontakBaruAdmin($message));
        } catch (\Exception $e) {
            Log::error('Gagal mengirim notifikasi email admin untuk pesan kontak: ' . $e->getMessage());
        }

        if ($request->ajax() || $request->wantsJson()) {
            return response()->json([
                'success' => true,
                'message' => 'Terima kasih atas pesan Anda! Tim Zyh Corner akan segera merespons melalui email.',
                'data' => $message,
            ]);
        }

        return back()->with('success', 'Terima kasih atas message Anda! Tim Zyh Corner akan segera merespons melalui email.');
    }

    public function faq()
    {
        return view('Pelanggan.tanya-jawab');
    }

    public function privacyPolicy()
    {
        return view('Pelanggan.kebijakan-privasi');
    }

    /**
     * @param  int|string  $id
     * @return \Illuminate\Contracts\View\View
     */
    public function detail($id)
    {
        Produk::checkAndEmptyExpiredProducts();

        $product = Produk::with(['category', 'activeDiscount'])->findOrFail($id);

        $isCustom = request()->query('custom') == 1 || ($product->product_type ?? '') === 'kustom';

        $relatedProducts = Produk::with(['category', 'activeDiscount'])
            ->where('category_id', $product->category_id)
            ->where('product_id', '!=', $product->product_id)
            ->when($isCustom, function ($q) {
                $q->where('product_type', 'kustom');
            }, function ($q) {
                $q->where(function ($sq) {
                    $sq->where('product_type', 'showcase')
                       ->orWhereNull('product_type');
                });
            })
            ->inRandomOrder()
            ->limit(4)
            ->get();

        if ($relatedProducts->count() < 4) {
            $excludeIds = array_merge([$product->product_id], $relatedProducts->pluck('product_id')->toArray());
            $extra = Produk::with(['category', 'activeDiscount'])
                ->whereNotIn('product_id', $excludeIds)
                ->when($isCustom, function ($q) {
                    $q->where('product_type', 'kustom');
                }, function ($q) {
                    $q->where(function ($sq) {
                        $sq->where('product_type', 'showcase')
                           ->orWhereNull('product_type');
                    });
                })
                ->inRandomOrder()
                ->limit(4 - $relatedProducts->count())
                ->get();

            $relatedProducts = $relatedProducts->concat($extra);
        }

        $unpaidOrder = null;
        if (Auth::check()) {
            // Cancel expired orders older than 24 hours
            $user = Auth::user();
            $expiredOrders = Pesanan::ownedBy($user)
                ->whereIn('order_status', ['menunggu pembayaran', 'menunggu', 'pending'])
                ->where('payment_status', '!=', 'Paid')
                ->where('created_at', '<', now()->subHours(24))
                ->get();
                
            foreach ($expiredOrders as $order) {
                if ($order->is_payment_proof_rejected && $order->updated_at && $order->updated_at->gt(now()->subHours(24))) {
                    continue;
                }
                $order->update([
                    'order_status' => 'batal',
                    'payment_status' => 'Cancelled'
                ]);
                Produk::restoreStockForOrder($order);
                \App\Models\Pelanggan::syncMetricsForOrder($order);
            }

            $orders = Pesanan::ownedBy($user)
                ->whereIn('order_status', ['menunggu pembayaran', 'menunggu', 'pending'])
                ->where('payment_status', '!=', 'Paid')
                ->whereHas('orderDetails', fn ($detail) => $detail->where('product_id', $product->product_id))
                ->orderBy('created_at', 'desc')
                ->get();

            $paymentController = app(\App\Http\Controllers\Pelanggan\PengendaliPembayaran::class);
            foreach ($orders as $order) {
                if ($paymentController->verifyAndSyncOrderPayment($order)) {
                    continue;
                }

                $order = $order->fresh();
                if ($order && $order->payment_status !== 'Paid' && !in_array($order->order_status, ['batal', 'cancelled', 'failed'])) {
                    $unpaidOrder = $order;
                    break;
                }
            }
        }

        return view('Pelanggan.detail-produk', compact('product', 'relatedProducts', 'unpaidOrder'));
    }

    /**
     * Return JSON suggestions for live search bar.
     */
    public function searchSuggestions(Request $request)
    {
        $keyword = trim($request->input('q', $request->input('search', '')));

        if (mb_strlen($keyword) < 2) {
            return response()->json([]);
        }

        Produk::checkAndEmptyExpiredProducts();

        $products = Produk::with('category')
            ->where(function ($query) use ($keyword) {
                $query->where('product_name', 'like', '%' . $keyword . '%')
                    ->orWhere('description', 'like', '%' . $keyword . '%')
                    ->orWhereHas('category', function ($catQuery) use ($keyword) {
                        $catQuery->where('category_name', 'like', '%' . $keyword . '%');
                    });
            })
            ->orderByRaw("CASE 
                WHEN LOWER(product_status) = 'tersedia' THEN 1 
                WHEN product_status IS NOT NULL AND product_status != '' AND product_status != '0' AND LOWER(product_status) != 'habis' THEN 1 
                ELSE 0 
            END DESC")
            ->latest()
            ->limit(6)
            ->get();

        $results = $products->map(function ($item) {
            $image = $item->photo_1 ? asset('storage/' . $item->photo_1) : null;

            $isCustom = $item->product_type === 'kustom';
            $detailUrl = route('product.detail', $item->product_id) . ($isCustom ? '?custom=1' : '');

            $formattedPrice = 'Rp. ' . number_format($item->price, 0, ',', '.');
            if ($isCustom && $item->max_price && $item->max_price > $item->price) {
                $formattedPrice = 'Rp. ' . number_format($item->price, 0, ',', '.') . ' - Rp. ' . number_format($item->max_price, 0, ',', '.');
            }

            return [
                'id' => $item->product_id,
                'name' => $item->product_name,
                'category' => $item->category->category_name ?? 'Umum',
                'price' => $formattedPrice,
                'image' => $image,
                'url' => $detailUrl,
                'stok' => $item->product_status,
                'is_kustom' => $isCustom,
            ];
        });

        return response()->json($results);
    }
}
