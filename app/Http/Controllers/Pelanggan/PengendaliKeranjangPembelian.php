<?php

namespace App\Http\Controllers\Pelanggan;

use App\Http\Controllers\Controller;
use App\Models\Produk;
use App\Models\Pelanggan;
use App\Models\Pesanan;
use App\Services\LayananBiteship;
use App\Services\LayananNotifikasi;
use App\Mail\SuratPesananBaruKasir;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;

class PengendaliKeranjangPembelian extends Controller
{
    /**
     * Cancel expired orders older than 24 hours.
     */
    private function cancelExpiredOrders()
    {
        if (Auth::check()) {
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
                Pelanggan::syncMetricsForOrder($order);
            }
        }
    }

    public function userChart()
    {
        if (Auth::check() && in_array(Auth::user()->role, ['admin', 'kasir'], true)) {
            abort(403, 'Akses Ditolak: Halaman keranjang belanja hanya diperuntukkan bagi pelanggan toko.');
        }

        return view('Pelanggan.keranjang');
    }

    /**
     * Validate and synchronize client-side localStorage cart items with authoritative DB price, discount, stock, and expiry.
     */
    public function syncCart(Request $request)
    {
        if (Auth::check() && in_array(Auth::user()->role, ['admin', 'kasir'], true)) {
            return response()->json([
                'success' => false,
                'message' => 'Akses ditolak untuk akun pengelola toko.',
            ], 403);
        }

        $rawItems = $request->input('items', []);
        if (!is_array($rawItems)) {
            return response()->json([
                'success' => false,
                'message' => 'Format keranjang tidak valid.',
            ], 422);
        }

        Produk::checkAndEmptyExpiredProducts();

        $parsedItems = [];
        $productIds = [];
        foreach ($rawItems as $item) {
            if (!is_array($item)) {
                continue;
            }
            $rawId = $item['id'] ?? $item['id_produk'] ?? null;
            $rawQty = $item['qty'] ?? $item['quantity'] ?? 1;
            if ($rawId === null || $rawId === '') {
                continue;
            }
            $pid = (int) $rawId;
            $qty = max(1, (int) $rawQty);
            $clientPrice = isset($item['price']) && is_numeric($item['price']) ? (float) $item['price'] : null;

            $productIds[$pid] = $pid;
            $parsedItems[] = [
                'id' => $pid,
                'client_id' => (string) $rawId,
                'qty' => $qty,
                'client_price' => $clientPrice,
                'custom_text' => $item['custom_text'] ?? null,
                'name' => $item['name'] ?? null,
            ];
        }

        if ($parsedItems === []) {
            return response()->json([
                'success' => true,
                'items' => [],
                'notices' => [],
            ]);
        }

        $productsById = Produk::with('activeDiscount')
            ->whereIn('product_id', array_values($productIds))
            ->get()
            ->keyBy('product_id');

        $today = \Carbon\Carbon::today();
        $syncedItems = [];
        $notices = [];

        foreach ($parsedItems as $entry) {
            $product = $productsById->get($entry['id']);
            $fallbackName = $entry['name'] ? '"' . $entry['name'] . '"' : 'Produk #' . $entry['id'];

            if (!$product) {
                $notices[] = "{$fallbackName} tidak lagi tersedia dan dihapus dari keranjang.";
                $syncedItems[] = ['id' => $entry['client_id'], 'valid' => false];
                continue;
            }

            if (strtolower((string) $product->product_type) === 'kustom') {
                $notices[] = "Produk \"{$product->product_name}\" adalah produk kustom dan dihapus dari keranjang.";
                $syncedItems[] = ['id' => $entry['client_id'], 'valid' => false];
                continue;
            }

            if (!empty($product->expiry_date) && \Carbon\Carbon::parse($product->expiry_date)->lte($today)) {
                $notices[] = "Produk \"{$product->product_name}\" sudah melewati masa layak jual dan dihapus dari keranjang.";
                $syncedItems[] = ['id' => $entry['client_id'], 'valid' => false];
                continue;
            }

            $availableStock = (int) $product->stock;
            if ($availableStock <= 0) {
                $notices[] = "Stok \"{$product->product_name}\" saat ini habis dan dihapus dari keranjang.";
                $syncedItems[] = ['id' => $entry['client_id'], 'valid' => false];
                continue;
            }

            $adjustedQty = min($entry['qty'], $availableStock);
            if ($adjustedQty < $entry['qty']) {
                $notices[] = "Jumlah \"{$product->product_name}\" disesuaikan ke {$adjustedQty} unit sesuai sisa stok.";
            }

            $unitPrice = (float) $product->discounted_price;
            $originalPrice = (float) $product->price;
            if ($entry['client_price'] !== null && abs($entry['client_price'] - $unitPrice) >= 0.01) {
                $notices[] = "Harga \"{$product->product_name}\" diperbarui ke Rp. " . number_format($unitPrice, 0, ',', '.') . '.';
            }

            $img = $product->photo_1
                ? asset('storage/' . ltrim((string) $product->photo_1, '/'))
                : asset('image/logo_circle.png');

            $syncedItems[] = [
                'id' => (string) $product->product_id,
                'client_id' => $entry['client_id'],
                'valid' => true,
                'name' => $product->product_name,
                'price' => $unitPrice,
                'original_price' => $originalPrice,
                'stock' => $availableStock,
                'qty' => $adjustedQty,
                'bisa_custom_teks' => (bool) $product->allows_custom_text,
                'custom_text' => $entry['custom_text'],
                'img' => $img,
            ];
        }

        return response()->json([
            'success' => true,
            'items' => $syncedItems,
            'notices' => array_values(array_unique($notices)),
        ]);
    }

    public function checkout()
    {
        if (!Auth::check() || in_array(Auth::user()->role, ['admin', 'kasir'], true)) {
            abort(403, 'Akses Ditolak: Halaman checkout hanya diperuntukkan bagi pelanggan toko.');
        }

        $customTextProductIds = Produk::where('allows_custom_text', true)->pluck('product_id')->map(fn($id) => (string)$id)->toArray();
        $user = Auth::user();
        $userAddresses = $user ? $user->addresses()->get() : collect();
        return view('Pelanggan.checkout', compact('customTextProductIds', 'userAddresses'));
    }

    public function processCheckout(Request $request)
    {
        if (!Auth::check() || in_array(Auth::user()->role, ['admin', 'kasir'], true)) {
            return response()->json([
                'success' => false,
                'message' => 'Akses Ditolak: Fitur checkout online hanya diperuntukkan bagi pelanggan toko.'
            ], 403);
        }

        $rawItems = $request->input('items');
        if (empty($rawItems) || !is_array($rawItems)) {
            return response()->json([
                'success' => false,
                'message' => 'Keranjang belanja kosong!'
            ], 400);
        }

        $metaValidator = Validator::make($request->all(), [
            'address' => ['nullable', 'string', 'max:1000'],
            'notes' => ['nullable', 'string', 'max:1000'],
            'payment_method' => ['nullable', 'string', 'max:100'],
            'shipping_method' => ['nullable', 'string', 'max:100'],
            'recipient_name' => ['nullable', 'string', 'max:255'],
            'recipient_phone' => ['nullable', 'string', 'max:30'],
            'destination_area_id' => ['nullable', 'string', 'max:100'],
            'destination_area_name' => ['nullable', 'string', 'max:255'],
            'postal_code' => ['nullable', 'string', 'max:20'],
            'shipping_cost' => ['nullable', 'numeric', 'min:0'],
            'address_label' => ['nullable', 'string', 'max:100'],
            'latitude' => ['nullable', 'numeric', 'between:-90,90'],
            'longitude' => ['nullable', 'numeric', 'between:-180,180'],
        ], [
            'shipping_cost.min' => 'Ongkos kirim tidak boleh bernilai negatif.',
        ]);

        if ($metaValidator->fails()) {
            return response()->json([
                'success' => false,
                'message' => $metaValidator->errors()->first(),
            ], 422);
        }

        $itemsList = array_values($rawItems);
        $aggregatedQty = [];
        $parsedItems = [];

        foreach ($itemsList as $item) {
            if (!is_array($item)) {
                return response()->json([
                    'success' => false,
                    'message' => 'Format item pesanan tidak valid.'
                ], 422);
            }

            $rawId = $item['id'] ?? $item['id_produk'] ?? null;
            $rawQty = $item['qty'] ?? $item['quantity'] ?? null;

            if ($rawId === null || $rawId === '' || !is_numeric($rawQty) || (int) $rawQty != $rawQty || (int) $rawQty <= 0) {
                return response()->json([
                    'success' => false,
                    'message' => 'Jumlah produk pada keranjang tidak valid (minimal 1).'
                ], 422);
            }

            $pid = (int) $rawId;
            $qty = (int) $rawQty;
            $aggregatedQty[$pid] = ($aggregatedQty[$pid] ?? 0) + $qty;
            $parsedItems[] = [
                'id' => $pid,
                'qty' => $qty,
                'custom_text' => $item['custom_text'] ?? null,
            ];
        }

        $productsById = Produk::with('activeDiscount')
            ->whereIn('product_id', array_keys($aggregatedQty))
            ->get()
            ->keyBy('product_id');

        // Validate existence, product type, expiry, and aggregated stock; compute authoritative price with active discount
        $total = 0;
        $serverItems = [];
        $today = \Carbon\Carbon::today();

        foreach ($parsedItems as $parsed) {
            $product = $productsById->get($parsed['id']);
            if (!$product) {
                return response()->json([
                    'success' => false,
                    'message' => 'Produk tidak ditemukan!'
                ], 404);
            }

            if (strtolower((string) $product->product_type) === 'kustom') {
                return response()->json([
                    'success' => false,
                    'message' => 'Produk "' . $product->product_name . '" adalah produk kustom yang dipesan melalui konsultasi langsung.'
                ], 400);
            }

            if (!empty($product->expiry_date) && \Carbon\Carbon::parse($product->expiry_date)->lte($today)) {
                return response()->json([
                    'success' => false,
                    'message' => 'Produk "' . $product->product_name . '" sudah melewati masa layak jual!'
                ], 400);
            }

            if ($product->stock <= 0) {
                return response()->json([
                    'success' => false,
                    'message' => 'Produk "' . $product->product_name . '" sudah habis!'
                ], 400);
            }

            $totalRequestedForProduct = $aggregatedQty[$product->product_id];
            if ($product->stock < $totalRequestedForProduct) {
                return response()->json([
                    'success' => false,
                    'message' => 'Stok produk "' . $product->product_name . '" tidak mencukupi (tersisa ' . $product->stock . ').'
                ], 400);
            }

            $unitPrice = (float) $product->discounted_price;
            $originalPrice = (float) $product->price;
            $total += $unitPrice * $parsed['qty'];

            $normalizedItem = [
                'id' => $product->product_id,
                'name' => $product->product_name,
                'nama_produk' => $product->product_name,
                'price' => $unitPrice,
                'original_price' => $originalPrice,
                'qty' => $parsed['qty'],
                'image' => $product->photo_1 ? asset('storage/' . $product->photo_1) : asset('image/logo_circle.png'),
            ];

            if ($product->allows_custom_text) {
                $normalizedItem['bisa_custom_teks'] = true;
                $cleanCustomText = $parsed['custom_text'] !== null
                    ? trim(strip_tags((string) $parsed['custom_text']))
                    : '';
                if ($cleanCustomText !== '') {
                    $normalizedItem['custom_text'] = mb_substr($cleanCustomText, 0, 200);
                }
            }

            $serverItems[] = $normalizedItem;
        }

        $address = $request->input('address');
        $notes = $request->input('notes');
        $paymentMethod = trim((string) $request->input('payment_method', 'COD'));
        $shippingMethod = trim((string) $request->input('shipping_method', 'Pick Up'));
        $recipientName = $request->input('recipient_name');
        $recipientPhone = $request->input('recipient_phone');
        $postalCode = $request->input('postal_code');
        $shippingCost = 0;

        // Enforce authoritative server-side shipping rates (Pick Up & Delivery both keep order shipping_cost = 0)
        $shippingLower = strtolower($shippingMethod);
        if (str_contains($shippingLower, 'pick up') || str_contains($shippingLower, 'pickup') || str_contains($shippingLower, 'ambil') || $shippingLower === 'delivery') {
            $shippingCost = 0;
        } elseif (in_array($shippingMethod, ['J&T', 'JNE', 'SiCepat', 'Maxim'], true)) {
            $destinationAreaId = trim((string) $request->input('destination_area_id', ''));
            $destinationAreaName = trim((string) $request->input('destination_area_name', ''));

            if ($destinationAreaId === '' && $destinationAreaName !== '') {
                $matchedAreas = LayananBiteship::searchAreas($destinationAreaName);
                if (!empty($matchedAreas)) {
                    $destinationAreaId = (string) ($matchedAreas[0]['id'] ?? '');
                }
            }

            if ($destinationAreaId === '') {
                return response()->json([
                    'success' => false,
                    'message' => 'Area tujuan pengiriman belum valid atau tidak ditemukan.',
                ], 422);
            }

            $ratesPayloadItems = array_map(fn (array $si) => [
                'name' => $si['name'],
                'value' => (int) $si['price'],
                'weight' => 500,
                'quantity' => (int) $si['qty'],
            ], $serverItems);

            $rawLat = $request->input('latitude');
            $rawLng = $request->input('longitude');
            $destLat = is_numeric($rawLat) ? (float) $rawLat : null;
            $destLng = is_numeric($rawLng) ? (float) $rawLng : null;

            $ratesResult = LayananBiteship::getRates($destinationAreaId, $ratesPayloadItems, null, $destLat, $destLng);
            $authoritativeCouriers = LayananBiteship::formatCheckoutRates($ratesResult, $destinationAreaId, $destinationAreaName);
            if (!isset($authoritativeCouriers[$shippingMethod])) {
                return response()->json([
                    'success' => false,
                    'message' => 'Tarif kurir tidak tersedia untuk alamat tujuan ini.',
                ], 422);
            }
            $shippingCost = (int) $authoritativeCouriers[$shippingMethod];
        }

        $authenticatedUserId = null;
        if (Auth::check()) {
            /** @var \App\Models\Pengguna $user */
            $user = Auth::user();
            $authenticatedUserId = $user->user_id;
            $customerName = !empty($recipientName) ? $recipientName : $user->name;
            $email = $user->email;

            // Save address to user if not set
            if ($address) {
                if (!$user->address) {
                    $user->update(['address' => $address]);
                }
                if ($recipientPhone && !$user->phone_number) {
                    $user->update(['phone_number' => $recipientPhone]);
                }
                // Sync to customer profile
                $customer = Pelanggan::where('user_id', $user->user_id)->first();
                if ($customer) {
                    if (!$customer->location) {
                        $customer->update(['location' => $address]);
                    }
                    if ($recipientPhone && !$customer->contact) {
                        $customer->update(['contact' => $recipientPhone]);
                    }
                } else {
                    Pelanggan::create([
                        'user_id' => $user->user_id,
                        'name' => $customerName,
                        'contact' => $recipientPhone ?: $user->phone_number,
                        'location' => $address
                    ]);
                }
                // Auto-save to address book if requested or if user has no addresses saved yet
                if ($address && ($request->boolean('save_address') || !\App\Models\AlamatPengguna::where('user_id', $user->user_id)->exists())) {
                    $hasAddress = \App\Models\AlamatPengguna::where('user_id', $user->user_id)->exists();
                    \App\Models\AlamatPengguna::create([
                        'user_id' => $user->user_id,
                        'label' => $request->input('address_label') ?: 'Alamat Utama',
                        'recipient_name' => $customerName,
                        'recipient_phone' => $recipientPhone ?: ($user->phone_number ?? ''),
                        'destination_area_id' => $request->input('destination_area_id'),
                        'destination_area_name' => $request->input('destination_area_name'),
                        'postal_code' => $postalCode,
                        'street_address' => $address,
                        'notes' => $notes ?: null,
                        'latitude' => $request->input('latitude'),
                        'longitude' => $request->input('longitude'),
                        'is_default' => !$hasAddress,
                    ]);
                }
            }
        } else {
            $customerName = !empty($recipientName) ? $recipientName : 'Guest Pelanggan';
            $email = null;
        }

        $fullAddress = $address;
        if ($postalCode && !str_contains($fullAddress, $postalCode)) {
            $fullAddress .= ' (Kode Pos: ' . $postalCode . ')';
        }

        $finalNotes = $notes;
        if ($recipientPhone) {
            $contactNote = '[Penerima: ' . $customerName . ' (' . $recipientPhone . ')]';
            $finalNotes = $finalNotes ? ($finalNotes . ' ' . $contactNote) : $contactNote;
        }
        if ($request->filled('latitude') && $request->filled('longitude')) {
            $lat = $request->input('latitude');
            $lng = $request->input('longitude');
            $mapLink = "https://maps.google.com/?q={$lat},{$lng}";
            $gpsNote = "[Titik GPS: {$lat}, {$lng} | {$mapLink}]";
            $finalNotes = $finalNotes ? ($finalNotes . ' ' . $gpsNote) : $gpsNote;
        }
        do {
            $orderNumber = '#' . strtoupper(Str::random(6));
        } while (Pesanan::where('order_number', $orderNumber)->exists());

        try {
            $orderStatus = (strtoupper($paymentMethod) === 'COD') ? 'menunggu konfirmasi' : 'menunggu pembayaran';

            $order = DB::transaction(function () use (
                $authenticatedUserId,
                $orderNumber,
                $paymentMethod,
                $shippingMethod,
                $customerName,
                $email,
                $fullAddress,
                $finalNotes,
                $orderStatus,
                $total,
                $shippingCost,
                $serverItems,
                $aggregatedQty
            ) {
                $created = Pesanan::create([
                    'user_id' => $authenticatedUserId,
                    'order_number' => $orderNumber,
                    'sales_type' => 'Online',
                    'payment_method' => $paymentMethod,
                    'shipping_method' => $shippingMethod,
                    'customer_name' => $customerName,
                    'buyer_email' => $email,
                    'shipping_address' => $fullAddress,
                    'order_notes' => $finalNotes,
                    'payment_status' => 'Pending',
                    'order_status' => $orderStatus,
                    'total' => $total + $shippingCost,
                    'shipping_cost' => $shippingCost,
                ]);

                // Lock product rows before inserting details with product foreign keys.
                Produk::reduceStockForQuantities($aggregatedQty);
                $created->storeItemSnapshots($serverItems);

                return $created;
            });

            Pelanggan::syncMetricsForOrder($order);

            // Generate Midtrans Snap token only for online gateway methods (not COD and not manual Bank Transfer)
            $snapToken = null;
            if (strtoupper($paymentMethod) !== 'COD' && !$order->is_bank_transfer) {
                try {
                    $snapToken = app(\App\Http\Controllers\Pelanggan\PengendaliPembayaran::class)->getMidtransSnapToken($order);
                } catch (\Exception $me) {
                    Log::error('Midtrans Snap Token generation failed: ' . $me->getMessage());
                }
            }

            // Kirim notifikasi email ke kasir untuk pesanan COD atau Paid
            if (strtoupper($paymentMethod) === 'COD' || $order->payment_status === 'Paid') {
                LayananNotifikasi::sendToCashier(new SuratPesananBaruKasir($order));
            }
            return response()->json([
                'success' => true,
                'message' => 'Pesanan berhasil dibuat dengan nomor order ' . $orderNumber,
                'order' => $order->wireAttributes() + ['items' => $serverItems],
                'snap_token' => $snapToken
            ]);
        } catch (\DomainException $de) {
            return response()->json([
                'success' => false,
                'message' => $de->getMessage(),
            ], 400);
        } catch (\Exception $e) {
            Log::error('Checkout process failed: ' . $e->getMessage());
            return response()->json([
                'success' => false,
                'message' => 'Terjadi kesalahan saat memproses pesanan. Silakan coba beberapa saat lagi.'
            ], 500);
        }
    }

    public function orderSuccess(Request $request)
    {
        if (!Auth::check() || in_array(Auth::user()->role, ['admin', 'kasir'], true)) {
            abort(403, 'Akses Ditolak: Halaman pesanan pelanggan hanya diperuntukkan bagi pelanggan toko.');
        }

        $this->cancelExpiredOrders();
        $orderId = $request->query('order_id');
        $order = null;
        if ($orderId) {
            $user = Auth::user();
            $cleanId = preg_replace('/[^a-zA-Z0-9\-\_\~\.]/', '', $orderId);

            $order = Pesanan::ownedBy($user)
                ->with('orderDetails')
                ->where(function ($q) use ($orderId, $cleanId) {
                    $q->where('id', $orderId)
                      ->orWhere('order_number', $orderId)
                      ->orWhere('order_number', '#' . $orderId)
                      ->orWhere('order_number', $cleanId)
                      ->orWhere('order_number', '#' . $cleanId);
                })
                ->first();
        }

        if (!$order) {
            return redirect()->route('home')->with('error', 'Pesanan tidak ditemukan.');
        }

        if ($order->payment_status !== 'Paid' && strtoupper((string)$order->payment_method) !== 'COD' && !$order->is_bank_transfer) {
            app(\App\Http\Controllers\Pelanggan\PengendaliPembayaran::class)->verifyAndSyncOrderPayment($order);
            $order->refresh();
        }

        $deadline = $order->created_at->addHours(24);
        $remainingSeconds = max(0, now()->diffInSeconds($deadline, false));

        $storeBank = [
            'name' => \App\Models\PengaturanToko::get('bank_name', 'Bank Central Asia (BCA)'),
            'account_number' => \App\Models\PengaturanToko::get('bank_account_number', '8295-0192-38'),
            'account_holder' => \App\Models\PengaturanToko::get('bank_account_holder', 'ZYH CORNER PASTRY'),
        ];

        return view('Pelanggan.pesanan-berhasil', compact('order', 'deadline', 'remainingSeconds', 'storeBank'));
    }

    /**
     * Search areas using LayananBiteship (API with local fallback).
     *
     * @param \Illuminate\Http\Request $request
     * @return \Illuminate\Http\JsonResponse
     */
    public function biteshipAreas(Request $request)
    {
        $query = (string) $request->query('search', $request->query('q', ''));
        $areas = \App\Services\LayananBiteship::searchAreas($query);
        return response()->json($areas);
    }

    /**
     * Get calculated courier rates for checkout.
     *
     * @param \Illuminate\Http\Request $request
     * @return \Illuminate\Http\JsonResponse
     */
    public function biteshipRates(Request $request)
    {
        $destinationAreaId = (string) $request->input('destination_area_id', '');
        $destinationAreaName = (string) $request->input('destination_area_name', '');
        $items = $request->input('items', []);

        // Resolve area ID if empty but name provided
        if (empty($destinationAreaId) && !empty($destinationAreaName)) {
            $matchedAreas = \App\Services\LayananBiteship::searchAreas($destinationAreaName);
            if (!empty($matchedAreas)) {
                $destinationAreaId = $matchedAreas[0]['id'] ?? '';
            }
        }

        if (empty($destinationAreaId)) {
            return response()->json([
                'success' => false,
                'message' => 'Area tujuan pengiriman diperlukan untuk cek ongkir.',
                'couriers' => ['Pick Up' => 0],
                'rates' => [],
            ], 422);
        }

        $rawLat = $request->input('latitude', $request->input('destination_latitude'));
        $rawLng = $request->input('longitude', $request->input('destination_longitude'));
        $destLat = is_numeric($rawLat) ? (float) $rawLat : null;
        $destLng = is_numeric($rawLng) ? (float) $rawLng : null;

        $ratesResult = \App\Services\LayananBiteship::getRates($destinationAreaId, $items, null, $destLat, $destLng);
        $couriers = \App\Services\LayananBiteship::formatCheckoutRates($ratesResult, $destinationAreaId, $destinationAreaName);

        return response()->json([
            'success' => (bool) ($ratesResult['success'] ?? false),
            'source' => $ratesResult['source'] ?? 'biteship_api',
            'destination_area_id' => $destinationAreaId,
            'destination_area_name' => $destinationAreaName,
            'couriers' => $couriers,
            'rates' => $ratesResult['rates'] ?? []
        ]);
    }

    /**
     * Handle Biteship Public Webhook Callback (order.status, order.waybill_id, order.price).
     */
    public function biteshipCallback(Request $request)
    {
        $configuredSecret = trim((string) config('services.biteship.webhook_secret', ''));
        if ($configuredSecret !== '') {
            $headerName = (string) config('services.biteship.webhook_header', 'X-Biteship-Signature');
            $incomingSecret = (string) $request->header($headerName, '');
            if ($incomingSecret === '' || !hash_equals($configuredSecret, $incomingSecret)) {
                Log::warning('Biteship Webhook rejected: invalid signature header.');
                return response()->json(['success' => false, 'message' => 'Invalid signature'], 403);
            }
        }

        $event = trim((string) $request->input('event', ''));
        $biteshipOrderId = trim((string) ($request->input('order_id') ?? $request->input('id') ?? ''));
        $referenceId = trim((string) ($request->input('reference_id') ?? $request->input('external_id') ?? $request->input('order_number') ?? ''));
        $waybillId = trim((string) ($request->input('courier_waybill_id') ?? $request->input('waybill_id') ?? ''));
        $courierStatus = strtolower(trim((string) $request->input('status', '')));

        // Accept installation/test pings from Biteship Dashboard immediately with HTTP 200.
        if ($biteshipOrderId === '' && $referenceId === '' && $waybillId === '') {
            Log::info('Biteship Webhook ping received.', ['event' => $event]);
            return response()->json(['success' => true, 'message' => 'Biteship webhook active']);
        }

        return DB::transaction(function () use ($request, $event, $biteshipOrderId, $referenceId, $waybillId, $courierStatus) {
            $hasBiteshipCol = Schema::hasColumn('pesanan', 'biteship_order_id');
            $hasResiCol = Schema::hasColumn('pesanan', 'no_resi');

            $order = $this->resolveOrderForBiteshipWebhook($biteshipOrderId, $referenceId, $waybillId, $hasBiteshipCol, $hasResiCol);
            if (!$order) {
                Log::info('Biteship Webhook ignored: matching order not found.', [
                    'event' => $event,
                    'biteship_order_id' => $biteshipOrderId,
                    'reference_id' => $referenceId,
                ]);
                return response()->json(['success' => true, 'message' => 'Order not found'], 200);
            }

            $updates = [];
            if ($hasBiteshipCol && $biteshipOrderId !== '' && empty($order->biteship_order_id)) {
                $updates['biteship_order_id'] = mb_substr($biteshipOrderId, 0, 100);
            }
            if ($hasResiCol && $waybillId !== '' && $order->no_resi !== $waybillId) {
                $updates['no_resi'] = mb_substr($waybillId, 0, 100);
            }

            $mappedStatus = $this->mapBiteshipOrderStatus($courierStatus);
            if ($mappedStatus !== null && $this->shouldAdvanceBiteshipStatus($order, $mappedStatus)) {
                $updates['order_status'] = $mappedStatus;
            }

            if ($event === 'order.price' || $request->filled('price')) {
                Log::info('Biteship Webhook order.price notice received.', [
                    'order_number' => $order->order_number,
                    'reported_price' => $request->input('price'),
                    'stored_shipping_cost' => $order->shipping_cost,
                ]);
            }

            if (!empty($updates)) {
                $wasCanceled = $order->is_canceled;
                $order->update($updates);
                $order->refresh();

                if (!$wasCanceled && $order->is_canceled) {
                    Produk::restoreStockForOrder($order);
                }
                if (isset($updates['order_status'])) {
                    Pelanggan::syncMetricsForOrder($order);
                }
            }

            return response()->json(['success' => true, 'message' => 'Biteship callback processed']);
        });
    }

    private function resolveOrderForBiteshipWebhook(
        string $biteshipOrderId,
        string $referenceId,
        string $waybillId,
        bool $hasBiteshipCol,
        bool $hasResiCol
    ): ?Pesanan {
        if ($hasBiteshipCol && $biteshipOrderId !== '') {
            $matched = Pesanan::where('biteship_order_id', $biteshipOrderId)->lockForUpdate()->first();
            if ($matched) {
                return $matched;
            }
        }

        $candidates = array_values(array_unique(array_filter([$referenceId, $biteshipOrderId], fn ($v) => $v !== '')));
        if (!empty($candidates)) {
            $order = Pesanan::where(function ($query) use ($candidates) {
                foreach ($candidates as $candidate) {
                    $normalized = ltrim($candidate, '#');
                    $query->orWhere('order_number', $candidate)
                        ->orWhere('order_number', '#' . $normalized);
                }
            })->lockForUpdate()->first();

            if ($order) {
                return $order;
            }
        }

        if ($hasResiCol && $waybillId !== '') {
            return Pesanan::where('no_resi', $waybillId)->lockForUpdate()->first();
        }

        return null;
    }

    private function mapBiteshipOrderStatus(string $status): ?string
    {
        return match ($status) {
            'confirmed', 'allocated', 'picking_up', 'picking up' => 'dikemas',
            'picked', 'dropping_off', 'dropping off', 'on_hold', 'return_in_transit' => 'dikirim',
            'delivered' => 'selesai',
            'cancelled', 'rejected', 'disposed' => 'batal',
            default => null,
        };
    }

    private function shouldAdvanceBiteshipStatus(Pesanan $order, string $targetStatus): bool
    {
        if ($order->is_canceled || $order->is_completed) {
            return false;
        }

        $isPaidOrCod = strtoupper((string) ($order->payment_status ?? '')) === 'PAID'
            || strtoupper((string) ($order->payment_method ?? '')) === 'COD';

        if (!$isPaidOrCod && $targetStatus !== 'batal') {
            return false;
        }

        $rank = ['dikemas' => 1, 'dikirim' => 2, 'selesai' => 3];
        if ($targetStatus === 'batal') {
            return !$order->is_shipping;
        }

        $currentStatus = $order->is_shipping ? 'dikirim' : ($order->is_processing ? 'dikemas' : null);
        $currentRank = $currentStatus ? ($rank[$currentStatus] ?? 0) : 0;

        return ($rank[$targetStatus] ?? 0) > $currentRank;
    }
}
