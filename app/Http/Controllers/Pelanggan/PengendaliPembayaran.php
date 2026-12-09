<?php

namespace App\Http\Controllers\Pelanggan;

use App\Http\Controllers\Controller;
use App\Models\Pelanggan;
use App\Models\Pesanan;
use App\Models\Produk;
use App\Services\LayananNotifikasi;
use App\Mail\SuratPesananBaruKasir;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

class PengendaliPembayaran extends Controller
{
    /**
     * Generate or retrieve Midtrans Snap Token for a given order.
     *
     * @param  \App\Models\Pesanan  $order
     * @return string
     * @throws \Exception
     */
    public function getMidtransSnapToken($order)
    {
        if ($order->snap_token) {
            return $order->snap_token;
        }

        $serverKey = config('services.midtrans.server_key');
        if (!$serverKey) {
            throw new \Exception('Midtrans Server Key belum dikonfigurasi di file .env (MIDTRANS_SERVER_KEY). Silakan masukkan Server Key dari dashboard Midtrans.');
        }

        // Support local sandbox demo/mock mode if specified
        if (in_array(strtolower($serverKey), ['mock', 'sandbox-demo', 'demo'])) {
            $mockToken = 'MOCK-SNAP-' . strtoupper(bin2hex(random_bytes(8)));
            $cleanMockOrderId = preg_replace('/[^a-zA-Z0-9\-\_\~\.]/', '', $order->order_number);
            $order->update([
                'snap_token' => $mockToken,
                'midtrans_order_id' => $cleanMockOrderId,
            ]);
            return $mockToken;
        }

        $isProduction = filter_var(config('services.midtrans.is_production', false), FILTER_VALIDATE_BOOLEAN);
        if (str_starts_with($serverKey, 'SB-')) {
            $isProduction = false;
        }

        $url = $isProduction 
            ? 'https://app.midtrans.com/snap/v1/transactions' 
            : 'https://app.sandbox.midtrans.com/snap/v1/transactions';

        $cleanOrderId = preg_replace('/[^a-zA-Z0-9\-\_\~\.]/', '', $order->order_number);

        $payload = [
            'transaction_details' => [
                'order_id' => $cleanOrderId,
                'gross_amount' => (int) round((float) $order->total),
            ],
            'customer_details' => [
                'first_name' => $order->customer_name ?? 'Pelanggan',
                'email' => $order->buyer_email ?? 'customer@zyhcorner.com',
                'phone' => Auth::check() ? (string) Auth::user()->phone_number : '08123456789',
            ],
            'callbacks' => [
                'finish' => route('order.history'),
            ],
        ];

        $paymentLower = strtolower((string) ($order->payment_method ?? ''));
        if (str_contains($paymentLower, 'qris') && !str_contains($paymentLower, 'dana')) {
            $payload['enabled_payments'] = ['other_qris'];
        } elseif (str_contains($paymentLower, 'dana')) {
            $payload['enabled_payments'] = ['dana'];
        }
        $response = Http::timeout(10)->withHeaders([
            'Accept' => 'application/json',
            'Content-Type' => 'application/json',
        ])->withBasicAuth($serverKey, '')
          ->post($url, $payload);

        if ($response->failed()) {
            $errBody = $response->json();
            $errMsg = isset($errBody['error_messages'][0]) ? $errBody['error_messages'][0] : $response->body();

            if (str_contains(strtolower($errMsg), 'order_id') || str_contains(strtolower($errMsg), 'already been taken')) {
                $retryOrderId = $cleanOrderId . '-' . time();
                $payload['transaction_details']['order_id'] = $retryOrderId;
                $retryRes = Http::timeout(10)->withHeaders([
                    'Accept' => 'application/json',
                    'Content-Type' => 'application/json',
                ])->withBasicAuth($serverKey, '')
                  ->post($url, $payload);

                if ($retryRes->successful()) {
                    $snapToken = $retryRes->json('token');
                    if ($snapToken) {
                        $order->update([
                            'snap_token' => $snapToken,
                            'midtrans_order_id' => $retryOrderId,
                        ]);
                        return $snapToken;
                    }
                }
            }

            throw new \Exception('Midtrans API Error: ' . $errMsg);
        }

        $result = $response->json();
        $snapToken = $result['token'] ?? null;

        if ($snapToken) {
            $order->update([
                'snap_token' => $snapToken,
                'midtrans_order_id' => $cleanOrderId,
            ]);
        }

        return $snapToken;
    }

    /**
     * Handle Midtrans Webhook Callback.
     *
     * @param  \Illuminate\Http\Request  $request
     * @return \Illuminate\Http\JsonResponse
     */
    public function midtransCallback(Request $request)
    {
        $serverKey = (string) config('services.midtrans.server_key', '');
        $incomingSignature = (string) $request->input('signature_key', '');

        if ($serverKey === '' || in_array(strtolower($serverKey), ['mock', 'sandbox-demo', 'demo'], true) || $incomingSignature === '') {
            Log::warning('Midtrans Webhook rejected: missing or mock server key / empty signature.');
            return response()->json(['message' => 'Invalid signature'], 403);
        }

        $hashed = hash('sha512', (string) $request->order_id . (string) $request->status_code . (string) $request->gross_amount . $serverKey);

        if (!hash_equals($hashed, $incomingSignature)) {
            Log::warning('Midtrans Webhook: Invalid signature key.');
            return response()->json(['message' => 'Invalid signature'], 403);
        }

        $rawOrderId = (string) $request->order_id;
        $baseOrderId = str_contains($rawOrderId, '-') ? explode('-', $rawOrderId)[0] : $rawOrderId;

        return DB::transaction(function () use ($request, $rawOrderId, $baseOrderId) {
            $order = Pesanan::where('midtrans_order_id', $rawOrderId)->lockForUpdate()->first()
                ?? Pesanan::where(function ($query) use ($rawOrderId, $baseOrderId) {
                    $query->where('order_number', $rawOrderId)
                        ->orWhere('order_number', '#' . $rawOrderId)
                        ->orWhere('order_number', $baseOrderId)
                        ->orWhere('order_number', '#' . $baseOrderId);
                })->lockForUpdate()->first();

            if (!$order) {
                if (str_starts_with($rawOrderId, 'payment_notif_test_')) {
                    return response()->json(['message' => 'Test notification received'], 200);
                }

                return response()->json(['message' => 'Order not found'], 404);
            }

            if ($request->filled('gross_amount') && ((float) $request->gross_amount + 1.0) < (float) $order->total) {
                Log::warning("Midtrans Webhook: Gross amount mismatch for {$order->order_number} ({$request->gross_amount} vs {$order->total})");
                return response()->json(['message' => 'Gross amount mismatch'], 400);
            }

            $this->syncGatewayState(
                $order,
                (string) $request->transaction_status,
                strtolower((string) ($request->fraud_status ?? 'accept')),
                $request->payment_type === 'credit_card' && (string) ($request->fraud_status ?? 'accept') !== '',
            );

            return response()->json(['message' => 'Callback processed successfully']);
        });
    }

    private function syncGatewayState(Pesanan $order, string $status, string $fraudStatus, bool $captureAllowed = true): void
    {
        if ($order->payment_status === 'Paid') {
            return;
        }

        $accepted = ($status === 'settlement' || ($status === 'capture' && $captureAllowed))
            && in_array($fraudStatus, ['accept', ''], true);

        if ($accepted) {
            // A late settlement remains a payment audit; it never reopens a canceled or fulfilled order.
            $order->update([
                'payment_status' => 'Paid',
                'order_status' => $order->can_be_canceled ? 'menunggu konfirmasi' : $order->order_status,
            ]);
            Pelanggan::syncMetricsForOrder($order);

            if (!$order->is_canceled) {
                DB::afterCommit(function () use ($order): void {
                    try {
                        LayananNotifikasi::sendToCashier(new SuratPesananBaruKasir($order));
                    } catch (\Throwable $error) {
                        Log::error('Failed to notify kasir after gateway payment: ' . $error->getMessage());
                    }
                });
            }
            return;
        }

        if (!$order->can_be_canceled) {
            return;
        }

        if ($status === 'pending' || ($status === 'capture' && $captureAllowed && $fraudStatus === 'challenge')) {
            $order->update([
                'payment_status' => 'Pending',
                'order_status' => 'menunggu pembayaran',
            ]);
        } elseif (in_array($status, ['deny', 'expire', 'cancel'], true)) {
            $order->update([
                'payment_status' => 'Failed',
                'order_status' => 'batal',
            ]);
            Produk::restoreStockForOrder($order);
            Pelanggan::syncMetricsForOrder($order);
        }
    }

    /**
     * Get Midtrans Snap Token for an unpaid order from customer order history.
     *
     * @param  int|string  $id
     * @return \Illuminate\Http\JsonResponse
     */
    public function getSnapTokenForOrder($id)
    {
        $user = Auth::user();
        $order = Pesanan::ownedBy($user)->findOrFail($id);

        if ($order->payment_status === 'Paid') {
            return response()->json([
                'success' => false,
                'message' => 'Pesanan ini sudah dibayar.'
            ], 400);
        }

        if ($order->is_canceled) {
            return response()->json([
                'success' => false,
                'message' => 'Pesanan ini telah dibatalkan.'
            ], 400);
        }

        try {
            $snapToken = $this->getMidtransSnapToken($order);
            return response()->json([
                'success' => true,
                'snap_token' => $snapToken
            ]);
        } catch (\Exception $e) {
            Log::error('getSnapTokenForOrder failed: ' . $e->getMessage());
            return response()->json([
                'success' => false,
                'message' => 'Gagal mendapatkan token pembayaran. Silakan coba lagi beberapa saat.'
            ], 500);
        }
    }

    /**
     * Verify order payment status directly with Midtrans API and update database.
     *
     * @param  \App\Models\Pesanan  $order
     * @return bool Returns true if order is Paid
     */
    public function verifyAndSyncOrderPayment($order)
    {
        $order = DB::transaction(fn () => Pesanan::lockForUpdate()->findOrFail($order->id));

        if ($order->payment_status === 'Paid') {
            return true;
        }

        $serverKey = config('services.midtrans.server_key');
        if (!$serverKey || in_array(strtolower($serverKey), ['mock', 'sandbox-demo', 'demo'], true)) {
            return false;
        }

        $isProduction = filter_var(config('services.midtrans.is_production', false), FILTER_VALIDATE_BOOLEAN);
        if (str_starts_with($serverKey, 'SB-')) {
            $isProduction = false;
        }

        $lookupOrderId = $order->midtrans_order_id ?: preg_replace('/[^a-zA-Z0-9\-\_\~\.]/', '', $order->order_number);
        $url = $isProduction
            ? "https://api.midtrans.com/v2/{$lookupOrderId}/status"
            : "https://api.sandbox.midtrans.com/v2/{$lookupOrderId}/status";

        try {
            $response = Http::timeout(10)->withHeaders([
                'Accept' => 'application/json',
                'Content-Type' => 'application/json',
            ])->withBasicAuth($serverKey, '')
              ->get($url);

            if ($response->successful()) {
                $result = $response->json();
                return DB::transaction(function () use ($order, $result): bool {
                    $lockedOrder = Pesanan::lockForUpdate()->findOrFail($order->id);
                    if (isset($result['gross_amount']) && abs((float) $result['gross_amount'] - (float) $lockedOrder->total) >= 1.0) {
                        Log::warning("verifyAndSyncOrderPayment gross_amount mismatch for {$lockedOrder->order_number}");
                        return $lockedOrder->payment_status === 'Paid';
                    }

                    $status = (string) ($result['transaction_status'] ?? '');
                    $fraud = strtolower((string) ($result['fraud_status'] ?? 'accept'));
                    if (in_array($status, ['deny', 'expire', 'cancel'], true)
                        || (in_array($status, ['capture', 'settlement'], true) && in_array($fraud, ['accept', ''], true))) {
                        $this->syncGatewayState(
                            $lockedOrder,
                            $status,
                            $fraud,
                        );
                    }

                    return $lockedOrder->payment_status === 'Paid';
                });
            }
        } catch (\Exception $e) {
            Log::error('Verify and Sync Order Payment failed: ' . $e->getMessage());
        }

        return false;
    }

    /**
     * Check Midtrans Payment Status for an order manually.
     *
     * @param  int|string  $id
     * @return \Illuminate\Http\JsonResponse
     */
    public function checkPaymentStatus($id)
    {
        $user = Auth::user();
        $order = Pesanan::ownedBy($user)->findOrFail($id);

        $isPaid = $this->verifyAndSyncOrderPayment($order);
        $order->refresh();

        if ($isPaid || $order->payment_status === 'Paid') {
            return response()->json([
                'success' => true,
                'status' => 'Paid',
                'message' => 'Pembayaran Anda telah lunas!'
            ]);
        }

        if ($order->payment_status === 'Failed' || $order->is_canceled) {
            return response()->json([
                'success' => false,
                'status' => 'Failed',
                'message' => 'Pembayaran gagal atau kedaluwarsa.'
            ]);
        }

        return response()->json([
            'success' => false,
            'status' => $order->payment_status,
            'message' => 'Pembayaran masih pending atau belum dilakukan.'
        ]);
    }
}
