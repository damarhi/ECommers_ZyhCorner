<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Pesanan;
use App\Models\Produk;
use App\Models\Pengguna;
use App\Models\AlamatPengguna;
use App\Models\Pelanggan;
use App\Services\LayananGeolokasi;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;

class PengendaliPesanan extends Controller
{
    /**
     * Menampilkan daftar pesanan online dengan filter pencarian dan status pembayaran.
     *
     * @param  \Illuminate\Http\Request  $request
     * @return \Illuminate\Contracts\View\View
     */
    public function index(Request $request)
    {
        foreach (['payment_status', 'order_status'] as $filter) {
            $value = $request->input($filter, []);
            $values = is_array($value) ? $value : [$value];
            $request->merge([$filter => array_values(array_unique(array_filter($values, fn ($status) => is_string($status) && $status !== '' && $status !== 'All')))]);
        }
        $query = Pesanan::query()->where('sales_type', 'Online');
        
        if ($request->has('search') && $request->search != '') {
            $searchTerm = '%' . $request->search . '%';
            $query->where(function($q) use ($searchTerm) {
                $q->where('order_number', 'like', $searchTerm)
                  ->orWhere('customer_name', 'like', $searchTerm);
            });
        }

        if ($request->payment_status !== []) {
            $query->whereIn('payment_status', $request->payment_status);
        }

        if ($request->order_status !== []) {
            $query->whereIn('order_status', $request->order_status);
        }

        $orders = $query->with('orderDetails')->latest()->paginate(10)->withQueryString();
        Pesanan::preloadModalContext($orders->items());
        return view('Admin.kelola-penjualan.pesanan', compact('orders'));
    }

    /**
     * Pengalihan ke POS kasir untuk penambahan manual transaksi.
     *
     * @param  \Illuminate\Http\Request  $request
     * @return \Illuminate\Http\RedirectResponse
     */
    public function store(Request $request)
    {
        return redirect()->route('pos.index')->with('info', 'Penambahan transaksi manual dilayani melalui sistem Kasir POS agar stock dan item product tercatat dengan benar.');
    }

    /**
     * Memperbarui informasi dan status pesanan.
     *
     * @param  \Illuminate\Http\Request  $request
     * @param  int|string  $id
     * @return \Illuminate\Http\RedirectResponse
     */
    public function update(Request $request, $id)
    {
        return \Illuminate\Support\Facades\DB::transaction(function () use ($request, $id) {
        $order = Pesanan::lockForUpdate()->findOrFail($id);
        $wasCanceled = $order->is_canceled;

        $request->validate([
            'customer_name' => 'nullable|string|max:255',
            'payment_status' => 'required|string|in:Pending,Paid',
            'order_status' => 'required|string|in:menunggu pembayaran,menunggu konfirmasi,dikemas,dikirim,selesai,batal',
            'total' => 'nullable|numeric|min:0',
        ]);

        if ($order->payment_status === 'Paid' && $request->payment_status !== 'Paid') {
            throw \Illuminate\Validation\ValidationException::withMessages(['payment_status' => 'Pembayaran yang sudah lunas tidak dapat dikembalikan ke status menunggu pembayaran.']);
        }
        if ($wasCanceled && $request->order_status !== 'batal') {
            throw \Illuminate\Validation\ValidationException::withMessages(['order_status' => 'Pesanan yang dibatalkan tidak dapat dibuka kembali.']);
        }
        if ($order->is_bank_transfer && $order->payment_status !== 'Paid'
            && ($request->payment_status === 'Paid' || in_array($request->order_status, ['dikemas', 'dikirim', 'selesai'], true))) {
            throw \Illuminate\Validation\ValidationException::withMessages(['payment_status' => 'Pesanan dengan metode Transfer Bank harus diverifikasi melalui bukti pembayaran terlebih dahulu.']);
        }

        $updateData = $request->only('payment_status', 'order_status');
        if ($request->filled('customer_name')) {
            $updateData['customer_name'] = $request->customer_name;
        }
        if ($request->filled('total')) {
            $updateData['total'] = $request->total;
        }

        $order->update($updateData);
        $order->refresh();

        if (!$wasCanceled && $order->is_canceled) {
            Produk::restoreStockForOrder($order);
        }

        Pelanggan::syncMetricsForOrder($order);

        return redirect()->route('orders.index')->with('success', 'Status pesanan berhasil diperbarui.');
        });
    }

    /**
     * Menghapus data pesanan berdasarkan ID.
     *
     * @param  int|string  $id
     * @return \Illuminate\Http\RedirectResponse
     */
    public function destroy($id)
    {
        $order = Pesanan::findOrFail($id);
        if ($order->payment_proof && !str_starts_with($order->payment_proof, 'http') && Storage::disk('public')->exists($order->payment_proof)) {
            Storage::disk('public')->delete($order->payment_proof);
        }
        $order->delete();

        return redirect()->route('orders.index')->with('success', 'Pesanan berhasil dihapus.');
    }

    /**
     * Konfirmasi cepat pesanan berstatus menunggu konfirmasi agar langsung diproses di dapur (dikemas).
     *
     * @param  \Illuminate\Http\Request  $request
     * @param  int|string  $id
     * @return \Illuminate\Http\JsonResponse|\Illuminate\Http\RedirectResponse
     */
    public function quickConfirm(Request $request, $id)
    {
        $order = Pesanan::findOrFail($id);

        if ($order->is_bank_transfer) {
            if ($request->ajax() || $request->wantsJson()) {
                return response()->json([
                    'success' => false,
                    'message' => 'Pesanan dengan metode Transfer Bank harus diverifikasi melalui bukti pembayaran terlebih dahulu.',
                ], 422);
            }
            return redirect()->back()->with('error', 'Pesanan dengan metode Transfer Bank harus diverifikasi melalui bukti pembayaran terlebih dahulu.');
        }

        if (!in_array(strtolower($order->order_status ?? ''), ['menunggu konfirmasi', 'unconfirmed'])) {
            if ($request->ajax() || $request->wantsJson()) {
                return response()->json([
                    'success' => false,
                    'message' => 'Pesanan ini sudah dikonfirmasi atau statusnya bukan Menunggu Konfirmasi.',
                ], 422);
            }
            return redirect()->back()->with('error', 'Status pesanan bukan Menunggu Konfirmasi.');
        }

        $order->update([
            'order_status' => 'dikemas',
        ]);

        if ($request->ajax() || $request->wantsJson()) {
            return response()->json([
                'success' => true,
                'message' => 'Pesanan ' . $order->order_number . ' berhasil dikonfirmasi dan masuk antrean dapur!',
                'order_id' => $order->id,
                'order_number' => $order->order_number,
                'order_status' => 'dikemas',
                'status_label' => 'Sedang Dikemas',
            ]);
        }

        return redirect()->back()->with('success', 'Pesanan ' . $order->order_number . ' berhasil dikonfirmasi dan masuk antrean dapur!');
    }

    /**
     * Menampilkan lembar invoice cetak untuk pesanan tertentu.
     *
     * @param  int|string  $id
     * @return \Illuminate\Contracts\View\View
     */
    public function printInvoice($id)
    {
        $order = Pesanan::with('orderDetails')->findOrFail($id);
        $items = $order->itemSnapshots();

        $customerPhone = null;
        $customerAddress = [
            'label' => null,
            'street' => $order->shipping_address,
            'area' => null,
            'postal_code' => null,
            'notes' => null,
            'gps' => null,
            'is_pickup' => ($order->sales_type === 'Offline' && empty($order->shipping_address)),
        ];
        if (preg_match('/\[Titik GPS:\s*([-\d.]+),\s*([-\d.]+)/i', $order->order_notes ?? '', $matches)) {
            $customerAddress['gps'] = $matches[1] . ', ' . $matches[2];
        }

        // Only a stable owner ID proves identity; names and legacy email alone do not.
        $customerUser = $order->user_id ? Pengguna::find($order->user_id) : null;
        if (!$customerAddress['is_pickup']) {
            if ($customerUser) {
                if (!empty($customerUser->phone_number)) {
                    $customerPhone = $customerUser->phone_number;
                }

                $userAddr = empty($order->shipping_address) && empty($customerAddress['gps'])
                    ? AlamatPengguna::where('user_id', $customerUser->user_id)->orderByDesc('is_default')->first()
                    : null;

                if ($userAddr) {
                    $customerAddress['label'] = $userAddr->label;
                    if (empty($customerAddress['street'])) {
                        $customerAddress['street'] = $userAddr->street_address;
                    }
                    $customerAddress['area'] = $userAddr->destination_area_name;
                    $customerAddress['postal_code'] = $userAddr->postal_code;
                    $customerAddress['notes'] = $userAddr->notes;
                    if ($userAddr->latitude && $userAddr->longitude) {
                        $customerAddress['gps'] = $userAddr->latitude . ', ' . $userAddr->longitude;
                    }
                } elseif (empty($customerAddress['street']) && empty($customerAddress['gps'])) {
                    $customerAddress['street'] = $customerUser->address;
                    $customerRec = Pelanggan::where('user_id', $customerUser->user_id)->first();
                    if (empty($customerAddress['street']) && $customerRec && !empty($customerRec->location)) {
                        $customerAddress['street'] = $customerRec->location;
                    }
                }
            }
        }


        if (!empty($order->order_notes)) {
            if (preg_match('/\[Penerima:\s*[^()]*\(([^)]+)\)\]/i', $order->order_notes, $matches)) {
                $customerPhone = trim($matches[1]);
            }
        }
        $customerAddress['detected_place'] = null;
        $customerAddress['detected_road'] = null;

        if (!empty($customerAddress['gps'])) {
            $coords = explode(',', (string) $customerAddress['gps']);
            if (count($coords) === 2) {
                $lat = trim($coords[0]);
                $lng = trim($coords[1]);
                $geoInfo = LayananGeolokasi::reverseGeocode($lat, $lng);
                if ($geoInfo) {
                    $customerAddress['detected_place'] = $geoInfo['place_name'];
                    $customerAddress['detected_road'] = $geoInfo['road'];

                    $cleanStreet = trim(preg_replace('/\(Kode Pos:.*?\)/i', '', (string)$customerAddress['street']));
                    $isDummyStreet = false;
                    if (empty($cleanStreet) || (strlen($cleanStreet) <= 8 && preg_match('/^[a-z0-9_-]+$/i', $cleanStreet))) {
                        $isDummyStreet = true;
                    }

                    if ($isDummyStreet) {
                        $resolvedParts = array_filter([$geoInfo['place_name'], $geoInfo['road']]);
                        if (!empty($resolvedParts)) {
                            $customerAddress['street'] = implode(', ', $resolvedParts);
                        } elseif (!empty($geoInfo['display_name'])) {
                            $customerAddress['street'] = $geoInfo['display_name'];
                        }
                    }

                    if (empty($customerAddress['area']) && !empty($geoInfo['area'])) {
                        $customerAddress['area'] = $geoInfo['area'];
                    }
                    if (empty($customerAddress['postal_code']) && !empty($geoInfo['postal_code'])) {
                        $customerAddress['postal_code'] = $geoInfo['postal_code'];
                    }
                }
            }
        }

        if (empty($customerAddress['postal_code']) && !empty($customerAddress['street'])) {
            if (preg_match('/(?:Kode Pos:\s*|,\s*)(\d{5})/i', $customerAddress['street'], $matches)) {
                $customerAddress['postal_code'] = $matches[1];
            }
        }

        // Sanitize catatan_pesanan for the customer note box (strip internal brackets [Penerima: ...] & [Titik GPS: ...])
        $cleanNotes = $order->order_notes ?? '';
        $cleanNotes = preg_replace('/\[Penerima:\s*[^()]*\([^)]+\)\]/i', '', $cleanNotes);
        $cleanNotes = preg_replace('/\[Titik GPS:\s*[^\]]+\]/i', '', $cleanNotes);
        $cleanNotes = trim($cleanNotes);

        return view('Admin.kelola-penjualan.faktur', compact('order', 'items', 'customerPhone', 'customerAddress', 'cleanNotes'));
    }

    /**
     * Menghapus pesanan secara massal berdasarkan daftar ID.
     *
     * @param  \Illuminate\Http\Request  $request
     * @return \Illuminate\Http\RedirectResponse
     */
    public function bulkDelete(Request $request)
    {
        $validated = $request->validate([
            'ids' => 'required|array|min:1',
            'ids.*' => 'exists:pesanan,id',
        ]);

        $orders = Pesanan::whereIn('id', $validated['ids'])->get();
        foreach ($orders as $order) {
            if ($order->payment_proof && !str_starts_with($order->payment_proof, 'http') && Storage::disk('public')->exists($order->payment_proof)) {
                Storage::disk('public')->delete($order->payment_proof);
            }
            $order->delete();
        }

        $count = count($validated['ids']);
        return redirect()->route('orders.index')->with('success', "{$count} data pesanan berhasil dihapus.");
    }
}
