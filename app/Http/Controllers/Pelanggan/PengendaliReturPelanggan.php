<?php

namespace App\Http\Controllers\Pelanggan;

use App\Http\Controllers\Controller;
use App\Models\Pesanan;
use App\Models\Retur;
use App\Services\LayananNotifikasi;
use App\Mail\SuratReturProdukKasir;
use App\Support\GambarItemPesanan;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Carbon\Carbon;
use RuntimeException;
use Throwable;

class PengendaliReturPelanggan extends Controller
{
    /**
     * @param  int|string  $id
     * @return \Illuminate\Contracts\View\View|\Illuminate\Http\RedirectResponse
     */
    public function returnOrder($id)
    {
        $user = Auth::user();
        $order = Pesanan::ownedBy($user)->findOrFail($id);

        // Only allow returns for completed/delivered orders
        $isDelivered = Str::contains(strtolower($order->order_status), ['selesai', 'completed', 'delivered']);
        if (!$isDelivered) {
            return redirect()->route('order.detail', $order->id)->with('error', 'Pengembalian hanya tersedia untuk pesanan yang sudah dikirim.');
        }

        // Cek apakah pesanan sudah pernah diretur
        $existingReturn = Retur::where('order_id', $order->order_number)->first();
        if ($existingReturn) {
            return redirect()->route('order.detail', $order->id)->with('error', 'Pesanan ini sudah pernah diajukan retur.');
        }

        // Cek apakah pesanan selesai lebih dari 1 hari yang lalu
        $completedAt = $order->updated_at;
        if ($completedAt && Carbon::parse($completedAt)->addDay()->isPast()) {
            return redirect()->route('order.detail', $order->id)->with('error', 'Batas waktu pengajuan retur telah lewat (maksimal 24 jam setelah pesanan selesai).');
        }

        return view('Pelanggan.pengajuan-retur', compact('user', 'order'));
    }

    /**
     * @param  \Illuminate\Http\Request  $request
     * @param  int|string  $id
     * @return \Illuminate\Http\JsonResponse
     */
    public function submitReturn(Request $request, $id)
    {
        $user = Auth::user();

        $unexpectedFileKeys = array_diff(array_keys($request->allFiles()), ['photo', 'foto_retur']);
        if (!empty($unexpectedFileKeys)) {
            return response()->json([
                'success' => false,
                'message' => 'Field berkas unggahan tidak valid.',
            ], 422);
        }

        $validator = Validator::make($request->all(), [
            'reason' => ['required', 'string', 'max:255'],
            'description' => ['nullable', 'string', 'max:1000'],
            'photo' => ['nullable', 'image', 'mimes:jpg,jpeg,png,gif,webp', 'extensions:jpg,jpeg,png,gif,webp', 'max:5120'],
            'foto_retur' => ['nullable', 'image', 'mimes:jpg,jpeg,png,gif,webp', 'extensions:jpg,jpeg,png,gif,webp', 'max:5120'],
        ], [
            'reason.required' => 'Alasan pengembalian wajib dipilih.',
            'photo.image' => 'Berkas foto bukti retur harus berupa gambar yang valid.',
            'photo.mimes' => 'Format foto retur hanya mendukung JPG, PNG, GIF, atau WEBP.',
            'photo.extensions' => 'Ekstensi berkas foto retur tidak diizinkan.',
            'photo.max' => 'Ukuran foto retur maksimal adalah 5MB.',
            'foto_retur.image' => 'Berkas foto bukti retur harus berupa gambar yang valid.',
            'foto_retur.mimes' => 'Format foto retur hanya mendukung JPG, PNG, GIF, atau WEBP.',
            'foto_retur.extensions' => 'Ekstensi berkas foto retur tidak diizinkan.',
            'foto_retur.max' => 'Ukuran foto retur maksimal adalah 5MB.',
        ]);

        if ($validator->fails()) {
            return response()->json([
                'success' => false,
                'message' => $validator->errors()->first(),
                'errors' => $validator->errors(),
            ], 422);
        }

        $storedRelativePath = null;
        try {
            $result = DB::transaction(function () use ($request, $id, $user, &$storedRelativePath) {
                // The parent order exists before any return; lock it to serialize first submissions too.
                $order = Pesanan::ownedBy($user)->lockForUpdate()->findOrFail($id);

                $isDelivered = Str::contains(strtolower($order->order_status), ['selesai', 'completed', 'delivered']);
                if (!$isDelivered) {
                    return response()->json([
                        'success' => false,
                        'message' => 'Pengembalian hanya tersedia untuk pesanan yang sudah dikirim.',
                    ], 400);
                }

                if (Retur::where('order_id', $order->order_number)->exists()) {
                    return response()->json([
                        'success' => false,
                        'message' => 'Pesanan ini sudah pernah diajukan retur.',
                    ], 400);
                }

                $completedAt = $order->updated_at;
                if ($completedAt && Carbon::parse($completedAt)->addDay()->isPast()) {
                    return response()->json([
                        'success' => false,
                        'message' => 'Batas waktu pengajuan retur telah lewat (maksimal 24 jam setelah pesanan selesai).',
                    ], 400);
                }

                $photoPath = null;
                $file = $request->file('foto_retur') ?? $request->file('photo');
                if ($file) {
                    $path = \App\Support\UnggahGambar::store($file, 'uploads/returs', $request->hasFile('foto_retur') ? 'foto_retur' : 'photo', 'evidence');
                    $storedRelativePath = $path;
                    $photoPath = 'storage/' . $storedRelativePath;
                }

                $combinedReason = trim((string) $request->input('reason'));
                if ($request->filled('description')) {
                    $combinedReason .= ' - ' . trim((string) $request->input('description'));
                }
                $combinedReason = Str::limit($combinedReason, 250, '...');

                $itemNames = [];
                foreach ($order->orderDetails as $detail) {
                    $itemNames[] = $detail->product_name;
                }
                $resolvedProductName = !empty($itemNames)
                    ? Str::limit(implode(', ', $itemNames), 250, '...')
                    : ('Order ' . $order->order_number);

                $return = new Retur();
                $return->user_id = $user->user_id;
                $return->customer_name = $user->name;
                $return->order_id = $order->order_number;
                $return->reason = $combinedReason;
                $return->return_date = now()->toDateString();
                $return->product_name = $resolvedProductName;
                $return->status = 'New';
                $return->return_photo = $photoPath;
                $return->save();

                return $return->refresh();
            });
        } catch (Throwable $e) {
            if ($storedRelativePath !== null) {
                try {
                    Storage::disk('public')->delete($storedRelativePath);
                } catch (Throwable $cleanupError) {
                    Log::error('Gagal menghapus foto retur yang dibatalkan: ' . $cleanupError->getMessage());
                }
            }
            if ($e instanceof ModelNotFoundException && $e->getModel() === Pesanan::class) {
                throw $e;
            }
            if ($e instanceof \Illuminate\Validation\ValidationException) {
                return response()->json(['success' => false, 'message' => $e->getMessage(), 'errors' => $e->errors()], 422);
            }
            Log::error('Pelanggan submitReturn error: ' . $e->getMessage());
            return response()->json([
                'success' => false,
                'message' => 'Terjadi kesalahan saat mengajukan pengembalian. Silakan coba kembali.'
            ], 500);
        }

        if (!$result instanceof Retur) {
            return $result;
        }

        // Notification failures must never undo committed return data or remove its evidence.
        try {
            LayananNotifikasi::sendToCashier(new SuratReturProdukKasir($result));
        } catch (Throwable $e) {
            Log::error('Gagal mengirim email retur kasir: ' . $e->getMessage());
        }

        return response()->json([
            'success' => true,
            'message' => 'Pengembalian berhasil diajukan! Tim kami akan segera memprosesnya.',
        ]);
    }

    /**
     * @param  int|string  $id
     * @return \Illuminate\Contracts\View\View
     */
    public function returnDetail($id)
    {
        $user = Auth::user();
        $return = Retur::ownedBy($user)->findOrFail($id);

        // Find the associated order owned by this user
        $order = Pesanan::ownedBy($user)
            ->with('orderDetails')
            ->where('order_number', $return->order_id)
            ->first();

        $items = $order?->itemSnapshots() ?? [];
        foreach ($items as &$item) {
            $item['img'] = GambarItemPesanan::url($item['image']);
        }
        unset($item);

        return view('Pelanggan.detail-retur', compact('user', 'return', 'order', 'items'));
    }
}
