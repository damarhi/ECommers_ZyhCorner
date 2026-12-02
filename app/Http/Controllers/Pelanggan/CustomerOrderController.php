<?php

namespace App\Http\Controllers\Pelanggan;

use App\Http\Controllers\Controller;
use App\Models\Pesanan;
use App\Models\Customer;
use App\Models\User;
use App\Models\Produk;
use App\Models\Retur;
use App\Models\UserAddress;
use App\Models\StoreSetting;
use App\Mail\PesananBaruKasirMail;
use App\Services\NotificationService;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

class CustomerOrderController extends Controller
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
                DB::transaction(function () use ($order, $user): void {
                    $order = Pesanan::ownedBy($user)->whereKey($order->id)
                        ->whereIn('order_status', ['menunggu pembayaran', 'menunggu', 'pending'])
                        ->where('payment_status', '!=', 'Paid')
                        ->where('created_at', '<', now()->subHours(24))
                        ->lockForUpdate()->first();
                    if (!$order || ($order->is_payment_proof_rejected && $order->updated_at && $order->updated_at->gt(now()->subHours(24)))) {
                        return;
                    }
                    $order->update([
                        'order_status' => 'batal',
                        'payment_status' => 'Cancelled',
                    ]);
                    Produk::restoreStockForOrder($order);
                    Customer::syncMetricsForOrder($order);
                });
            }
        }
    }

    public function dashboard()
    {
        $this->cancelExpiredOrders();
        $user = Auth::user();

        // Fallback to customer table location ONLY when explicitly linked by user_id or exact normalized phone (never loose name / null contact)
        if (!$user->alamat) {
            $customer = Customer::where('user_id', $user->user_id)->first();
            if (!$customer && !empty($user->no_hp)) {
                $variants = Customer::phoneVariants($user->no_hp);
                if (!empty($variants)) {
                    $customer = Customer::whereNull('user_id')->whereIn('contact', $variants)->first();
                }
            }

            if ($customer && $customer->location) {
                User::where('user_id', $user->user_id)->update(['alamat' => $customer->location]);
                $user->alamat = $customer->location;
                if (!$customer->user_id) {
                    $customer->user_id = $user->user_id;
                    $customer->save();
                }
            }
        }

        // Auto-seed user_addresses if user has alamat but no addresses
        if ($user->alamat && !UserAddress::where('user_id', $user->user_id)->exists()) {
            UserAddress::create([
                'user_id' => $user->user_id,
                'label' => 'Alamat Utama',
                'recipient_name' => $user->nama,
                'recipient_phone' => $user->no_hp ?? '',
                'street_address' => $user->alamat,
                'is_default' => true,
            ]);
        }

        $addresses = $user->addresses()->get();

        $recentOrders = Pesanan::ownedBy($user)
            ->orderBy('created_at', 'desc')
            ->limit(5)
            ->get();

        return view('Pelanggan.dashboard', compact('user', 'recentOrders', 'addresses'));
    }

    public function orderHistory(Request $request)
    {
        $this->cancelExpiredOrders();
        $user = Auth::user();
        $statusFilter = $request->query('status');

        $query = Pesanan::ownedBy($user);

        if ($statusFilter) {
            if ($statusFilter === 'processing') {
                $query->whereIn('order_status', ['menunggu pembayaran', 'menunggu konfirmasi', 'dikemas', 'processing', 'proses', 'ready']);
            } elseif ($statusFilter === 'on_the_way') {
                $query->whereIn('order_status', ['on the way', 'otw', 'kirim', 'sedang dikirim']);
            } elseif ($statusFilter === 'completed') {
                $query->whereIn('order_status', ['selesai', 'completed', 'delivered']);
            } elseif ($statusFilter === 'canceled') {
                $query->whereIn('order_status', ['batal', 'cancel', 'failed']);
            }
        }

        $orders = $query->orderBy('created_at', 'desc')->paginate(5);

        // Fetch returns strictly owned by the authenticated customer (anti-IDOR)
        $returs = collect();
        if ($statusFilter === 'return' || is_null($statusFilter)) {
            $returs = Retur::ownedBy($user)
                ->orderBy('created_at', 'desc')
                ->get();
        }

        $storePhone = StoreSetting::getWaNumber();
        $storeName = StoreSetting::get('store_name', 'Zyh Corner');
        $storeBank = [
            'name' => StoreSetting::get('bank_name', 'Bank Central Asia (BCA)'),
            'account_number' => StoreSetting::get('bank_account_number', '8295-0192-38'),
            'account_holder' => StoreSetting::get('bank_account_holder', 'ZYH CORNER PASTRY'),
        ];

        return view('Pelanggan.order_history', compact('user', 'orders', 'statusFilter', 'returs', 'storePhone', 'storeName', 'storeBank'));
    }
    /**
     * @param  int|string  $id
     * @return \Illuminate\Contracts\View\View
     */
    public function orderDetail($id)
    {
        $this->cancelExpiredOrders();
        $user = Auth::user();
        $order = Pesanan::ownedBy($user)->findOrFail($id);

        if ($order->payment_status !== 'Paid' && strtoupper((string)$order->payment_method) !== 'COD' && !$order->is_bank_transfer) {
            app(\App\Http\Controllers\Pelanggan\PembayaranController::class)->verifyAndSyncOrderPayment($order);
            $order->refresh();
        }
        $items = [];
        $orderItems = $order->items;

        if (is_array($orderItems) && count($orderItems) > 0) {
            foreach ($orderItems as $item) {
                $product = Produk::find($item['id'] ?? null);
                if (!$product) {
                    $product = new Produk();
                    $product->id_produk = $item['id'] ?? null;
                    $product->nama_produk = $item['name'] ?? 'Product Removed';
                    $product->harga = $item['price'] ?? 0;
                    $product->foto_1 = null;
                }

                $qty = isset($item['qty']) ? intval($item['qty']) : 1;
                $price = isset($item['price']) ? floatval($item['price']) : floatval($product->harga);

                $items[] = [
                    'product' => $product,
                    'qty' => $qty,
                    'price' => $price,
                    'subtotal' => $price * $qty,
                    'img' => \App\Support\OrderItemImage::url($item, $product),
                    'custom_text' => $item['custom_text'] ?? null,
                ];
            }
        }

        $itemsSubtotal = array_sum(array_column($items, 'subtotal'));
        $shippingCost = max(0, floatval($order->total) - $itemsSubtotal);

        Carbon::setLocale('id');
        $estimatedArrival = $order->created_at->addDays(1)->translatedFormat('l') . ', 14:00 - 16:00 WIB';
        $expiryTimestamp = $order->created_at->addHours(24)->timestamp;

        $storePhone = StoreSetting::getWaNumber();
        $storeName = StoreSetting::get('store_name', 'Zyh Corner');
        $storeBank = [
            'name' => StoreSetting::get('bank_name', 'Bank Central Asia (BCA)'),
            'account_number' => StoreSetting::get('bank_account_number', '8295-0192-38'),
            'account_holder' => StoreSetting::get('bank_account_holder', 'ZYH CORNER PASTRY'),
        ];

        return view('Pelanggan.order_detail', compact(
            'user',
            'order',
            'items',
            'estimatedArrival',
            'expiryTimestamp',
            'shippingCost',
            'itemsSubtotal',
            'storePhone',
            'storeName',
            'storeBank'
        ));
    }

    /**
     * @param  \Illuminate\Http\Request  $request
     * @param  int|string  $id
     * @return \Illuminate\Http\JsonResponse
     */
    public function cancelOrder(Request $request, $id)
    {
        $user = Auth::user();
        return DB::transaction(function () use ($request, $id, $user) {
            $order = Pesanan::ownedBy($user)->lockForUpdate()->findOrFail($id);

            if ($order->can_be_canceled) {
                $cancelReason = $request->input('cancel_reason');
                $wasPaid = strtoupper((string) $order->payment_status) === 'PAID';

                $updateData = [
                    'order_status' => 'batal',
                ];
                // Preserve 'Paid' payment_status for audit/refund tracking; only mark unpaid orders as 'Cancelled'
                if (!$wasPaid) {
                    $updateData['payment_status'] = 'Cancelled';
                }
                if (!empty($cancelReason)) {
                    $updateData['cancel_reason'] = mb_substr(strip_tags(trim((string) $cancelReason)), 0, 255);
                }

                $order->update($updateData);
                Produk::restoreStockForOrder($order);
                Customer::syncMetricsForOrder($order);

                return response()->json([
                    'success' => true,
                    'message' => 'Pesanan berhasil dibatalkan!'
                ]);
            }

            return response()->json([
                'success' => false,
                'message' => 'Pesanan tidak dapat dibatalkan.'
            ], 400);
        });
    }

    /**
     * Upload payment proof for manual bank transfer orders.
     *
     * @param  \Illuminate\Http\Request  $request
     * @param  int|string  $id
     * @return \Illuminate\Http\JsonResponse|\Illuminate\Http\RedirectResponse
     */
    public function uploadPaymentProof(Request $request, $id)
    {
        $user = Auth::user();
        $path = null;
        try {
            return DB::transaction(function () use ($request, $id, $user, &$path) {
                $order = Pesanan::ownedBy($user)->lockForUpdate()->findOrFail($id);

                if (!$order->is_bank_transfer) {
                    if ($request->ajax() || $request->wantsJson()) {
                        return response()->json([
                            'success' => false,
                            'message' => 'Unggah bukti pembayaran hanya berlaku untuk metode Transfer Bank manual.',
                        ], 422);
                    }
                    return redirect()->back()->with('error', 'Unggah bukti pembayaran hanya berlaku untuk metode Transfer Bank manual.');
                }

                if ($order->payment_status === 'Paid') {
                    if ($request->ajax() || $request->wantsJson()) {
                        return response()->json([
                            'success' => false,
                            'message' => 'Pesanan ini sudah berstatus lunas.',
                        ], 422);
                    }
                    return redirect()->back()->with('error', 'Pesanan ini sudah berstatus lunas.');
                }
                if ($order->is_canceled || in_array(strtolower($order->order_status ?? ''), ['batal', 'cancelled'])) {
                    if ($request->ajax() || $request->wantsJson()) {
                        return response()->json([
                            'success' => false,
                            'message' => 'Pesanan telah dibatalkan.',
                        ], 422);
                    }
                    return redirect()->back()->with('error', 'Pesanan telah dibatalkan.');
                }

                if (in_array(strtolower($order->order_status ?? ''), ['dikemas', 'dikirim', 'selesai'])) {
                    if ($request->ajax() || $request->wantsJson()) {
                        return response()->json([
                            'success' => false,
                            'message' => 'Pesanan telah dikonfirmasi dan sedang diproses. Pengunggahan bukti pembayaran sudah ditutup.',
                        ], 422);
                    }
                    return redirect()->back()->with('error', 'Pesanan telah dikonfirmasi dan sedang diproses.');
                }

                $request->validate([
                    'bukti_pembayaran' => 'required|image|mimes:jpeg,png,jpg,webp|extensions:jpeg,png,jpg,webp|max:2048',
                ], [
                    'bukti_pembayaran.required' => 'Pilih file gambar bukti pembayaran terlebih dahulu.',
                    'bukti_pembayaran.image' => 'File bukti harus berupa gambar.',
                    'bukti_pembayaran.mimes' => 'Format file yang didukung: JPG, PNG, WEBP.',
                    'bukti_pembayaran.extensions' => 'Ekstensi berkas bukti pembayaran tidak valid.',
                    'bukti_pembayaran.max' => 'Ukuran file maksimal adalah 2MB.',
                ]);

                if ($request->hasFile('bukti_pembayaran')) {
                    $oldProof = $order->bukti_pembayaran;

                    $path = $request->file('bukti_pembayaran')->store('bukti_pembayaran', 'public');
                    if (!$path) {
                        throw new \RuntimeException('Gagal menyimpan berkas bukti pembayaran.');
                    }

                    $order->update([
                        'bukti_pembayaran' => $path,
                        'bukti_pembayaran_uploaded_at' => now(),
                        'order_status' => 'menunggu konfirmasi',
                        'catatan_verifikasi_pembayaran' => null,
                    ]);

                    DB::afterCommit(function () use ($order, $oldProof): void {
                        if ($oldProof) {
                            try {
                                Storage::disk('public')->delete($oldProof);
                            } catch (\Throwable $error) {
                                Log::error('Failed to remove replaced payment proof: ' . $error->getMessage());
                            }
                        }
                        try {
                            NotificationService::sendToKasir(new PesananBaruKasirMail($order));
                        } catch (\Throwable $error) {
                            Log::error('Failed to notify kasir after payment proof upload: ' . $error->getMessage());
                        }
                    });

                    if ($request->ajax() || $request->wantsJson()) {
                        return response()->json([
                            'success' => true,
                            'message' => 'Bukti pembayaran berhasil diunggah! Kasir kami akan segera memverifikasi.',
                            'proof_url' => asset('storage/' . $path),
                            'uploaded_at' => now()->isoFormat('D MMMM YYYY, HH:mm') . ' WIB',
                        ]);
                    }

                    return redirect()->back()->with('success', 'Bukti pembayaran berhasil diunggah! Kasir kami akan segera memverifikasi.');
                }

                if ($request->ajax() || $request->wantsJson()) {
                    return response()->json([
                        'success' => false,
                        'message' => 'Gagal mengunggah file. Silakan coba kembali.',
                    ], 400);
                }

                return redirect()->back()->with('error', 'Gagal mengunggah berkas bukti pembayaran.');
            });
        } catch (\Throwable $error) {
            if ($path) {
                try {
                    Storage::disk('public')->delete($path);
                } catch (\Throwable $cleanupError) {
                    Log::error('Failed to remove uncommitted payment proof: ' . $cleanupError->getMessage());
                }
            }
            throw $error;
        }
    }
}
