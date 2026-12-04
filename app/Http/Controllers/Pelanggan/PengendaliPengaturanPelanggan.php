<?php

namespace App\Http\Controllers\Pelanggan;

use App\Http\Controllers\Controller;
use App\Models\Pelanggan;
use App\Models\Pesanan;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;

class PengendaliPengaturanPelanggan extends Controller
{
    public function settings()
    {
        /** @var \App\Models\Pengguna $user */
        $user = Auth::user();
        $defaultAddress = \App\Models\AlamatPengguna::where('user_id', $user->user_id)->where('is_default', true)->first();

        // If user has default address in user_addresses, ensure $user->address is synced
        if ($defaultAddress && $defaultAddress->street_address) {
            if ($user->address !== $defaultAddress->street_address) {
                $user->update(['address' => $defaultAddress->street_address]);
                $user->address = $defaultAddress->street_address;
            }
        } elseif (!$user->address) {
            $customer = Pelanggan::where('user_id', $user->user_id)->first();
            if (!$customer && !empty($user->phone_number)) {
                $variants = Pelanggan::phoneVariants($user->phone_number);
                if (!empty($variants)) {
                    $customer = Pelanggan::whereNull('user_id')->whereIn('contact', $variants)->first();
                }
            }
            if ($customer) {
                if (!$customer->user_id) {
                    $customer->update(['user_id' => $user->user_id]);
                }
                if ($customer->location) {
                    $user->update(['address' => $customer->location]);
                    $user->address = $customer->location;
                }
            }
        }

        // If user has alamat but no user_addresses record yet, auto-seed default address
        if ($user->address && !$defaultAddress) {
            $defaultAddress = \App\Models\AlamatPengguna::create([
                'user_id' => $user->user_id,
                'label' => 'Alamat Utama',
                'recipient_name' => $user->name,
                'recipient_phone' => $user->phone_number ?? '',
                'street_address' => $user->address,
                'is_default' => true,
            ]);
        }

        $allAddresses = \App\Models\AlamatPengguna::where('user_id', $user->user_id)->orderByDesc('is_default')->get();

        return view('Pelanggan.pengaturan', compact('user', 'defaultAddress', 'allAddresses'));
    }

    public function updateAccount(Request $request)
    {
        /** @var \App\Models\Pengguna $user */
        $user = Auth::user();
        $oldEmail = $user->email;

        $request->validate([
            'nama' => 'required|string|max:255',
            'email' => 'required|email|unique:pengguna,email,' . $user->user_id . ',user_id',
            'no_hp' => 'required|numeric|unique:pengguna,phone_number,' . $user->user_id . ',user_id',
        ]);

        $user->update([
            'name' => $request->nama,
            'email' => $request->email,
            'phone_number' => $request->no_hp,
        ]);

        // Keep legacy orders & customer profile synchronized across email/phone/name changes
        if ($oldEmail && $oldEmail !== $request->email) {
            Pesanan::where(function ($q) use ($user, $oldEmail) {
                $q->where('user_id', $user->user_id)
                  ->orWhere(function ($sub) use ($oldEmail) {
                      $sub->whereNull('user_id')->where('buyer_email', $oldEmail);
                  });
            })->update([
                'user_id' => $user->user_id,
                'buyer_email' => $request->email,
            ]);
        }

        Pelanggan::where('user_id', $user->user_id)->update([
            'name' => $request->nama,
            'contact' => $request->no_hp,
        ]);

        return response()->json([
            'success' => true,
            'message' => 'Akun berhasil diperbarui!',
            'user' => array_diff_key($user->toArray(), array_flip(['name', 'phone_number', 'address'])) + [
                'nama' => $user->name, 'no_hp' => $user->phone_number, 'alamat' => $user->address,
            ]
        ]);
    }

    public function updatePassword(Request $request)
    {
        /** @var \App\Models\Pengguna $user */
        $user = Auth::user();
        $request->validate([
            'current_password' => 'required',
            'new_password' => 'required|min:6|different:current_password',
            'confirm_password' => 'required|same:new_password',
        ]);

        if (!Hash::check($request->current_password, $user->password)) {
            return response()->json([
                'success' => false,
                'message' => 'Password saat ini salah.'
            ], 400);
        }

        $user->update([
            'password' => Hash::make($request->new_password)
        ]);

        return response()->json([
            'success' => true,
            'message' => 'Password berhasil diperbarui!'
        ]);
    }

    public function updateAddress(Request $request)
    {
        /** @var \App\Models\Pengguna $user */
        $user = Auth::user();
        $request->validate([
            'alamat' => 'required|string',
            'notes' => 'nullable|string',
        ]);
        $user->update([
            'address' => $request->alamat,
        ]);

        $customer = Pelanggan::where('user_id', $user->user_id)->first();
        if ($customer) {
            $customer->update(['location' => $request->alamat]);
        }
        // Sync or update default address in user_addresses
        $defaultAddr = \App\Models\AlamatPengguna::where('user_id', $user->user_id)->where('is_default', true)->first();
        if ($defaultAddr) {
            $dataToUpdate = ['street_address' => $request->alamat];
            if ($request->has('notes')) {
                $dataToUpdate['notes'] = $request->notes;
            }
            $defaultAddr->update($dataToUpdate);
        } else {
            \App\Models\AlamatPengguna::create([
                'user_id' => $user->user_id,
                'label' => 'Alamat Utama',
                'recipient_name' => $user->name,
                'recipient_phone' => $user->phone_number ?? '',
                'street_address' => $request->alamat,
                'notes' => $request->notes ?? null,
                'is_default' => true,
            ]);
        }
        return response()->json([
            'success' => true,
            'message' => 'Alamat tagihan berhasil diperbarui!',
            'user' => array_diff_key($user->toArray(), array_flip(['name', 'phone_number', 'address'])) + [
                'nama' => $user->name, 'no_hp' => $user->phone_number, 'alamat' => $user->address,
            ]
        ]);
    }

    public function updateAvatar(Request $request)
    {
        /** @var \App\Models\Pengguna $user */
        $user = Auth::user();
        $request->validate([
            'avatar' => 'required|image|mimes:jpeg,png,jpg,gif,webp|extensions:jpeg,png,jpg,gif,webp|max:2048',
        ]);

        if ($request->hasFile('avatar')) {
            $file = $request->file('avatar');
            $oldAvatar = $user->avatar;
            $storedPath = \App\Support\UnggahGambar::store($file, 'uploads/avatars', 'avatar', 'avatar');
            $avatarPath = 'storage/' . $storedPath;
            try {
                $user->update(['avatar' => $avatarPath]);
            } catch (\Throwable $error) {
                Storage::disk('public')->delete($storedPath);
                throw $error;
            }

            // Delete old avatar safely if exists and not default static asset
            if (!empty($oldAvatar)) {
                if (str_starts_with($oldAvatar, 'storage/')) {
                    $oldDiskPath = substr($oldAvatar, 8);
                    if ($oldDiskPath !== '' && Storage::disk('public')->exists($oldDiskPath)) {
                        Storage::disk('public')->delete($oldDiskPath);
                    }
                } elseif (str_starts_with($oldAvatar, 'uploads/avatars/') && !str_contains($oldAvatar, '..')) {
                    $oldFullPath = public_path($oldAvatar);
                    if (is_file($oldFullPath)) {
                        @unlink($oldFullPath);
                    }
                }
            }

            return response()->json([
                'success' => true,
                'message' => 'Foto profil berhasil diperbarui!',
                'avatar_url' => asset($avatarPath)
            ]);
        }

        return response()->json([
            'success' => false,
            'message' => 'Tidak ada file yang diunggah.'
        ], 400);
    }
}
