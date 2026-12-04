<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\StoreSetting;
use App\Support\ImageUpload;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
class AdminSettingsController extends Controller
{
    public function index()
    {
        $admin = auth()->user();

        // Ambil informasi toko langsung dari database store_settings
        $storeInfo = [
            'name' => StoreSetting::get('store_name', config('app.store_name', 'Zyh Corner')),
            'phone' => StoreSetting::get('store_phone', $admin->no_hp ?? config('app.store_phone', '08123456789')),
            'email' => StoreSetting::get('store_email', config('app.store_email', 'contact@zyhcorner.com')),
            'address' => StoreSetting::get('store_address', config('app.store_address', 'Jl. Pemda, Pangkalan Kerinci Kota, Kec. Pangkalan Kerinci, Kabupaten Pelalawan, Riau 28654')),
            'operating_hours' => StoreSetting::get('store_hours', config('app.store_hours', 'Senin - Minggu (08:00 - 21:00)')),
            'tagline' => StoreSetting::get('store_tagline', 'Pastry & Bakery Berkualitas'),
            'social_instagram' => StoreSetting::get('social_instagram', 'https://instagram.com/zyhcorner'),
            'social_facebook' => StoreSetting::get('social_facebook', 'https://facebook.com/zyhcorner'),
            'social_tiktok' => StoreSetting::get('social_tiktok', 'https://tiktok.com/@zyhcorner'),
            'bank_name' => StoreSetting::get('bank_name', 'Bank Central Asia (BCA)'),
            'bank_account_number' => StoreSetting::get('bank_account_number', '8295-0192-38'),
            'bank_account_holder' => StoreSetting::get('bank_account_holder', 'ZYH CORNER PASTRY'),
        ];
        return view('Admin.kelola_akun.settings', compact('admin', 'storeInfo'));
    }

    public function updateProfile(Request $request)
    {
        $admin = auth()->user();
        $existingCassier = null;

        $emailRules = ['required', 'email', 'unique:users,email,' . $admin->user_id . ',user_id'];
        if ($admin->role === 'kasir') {
            $existingCassier = $admin->cassier;
            abort_unless($existingCassier && $existingCassier->status === 'Active', 403);
            $emailRules[] = 'unique:cassiers,email,' . $existingCassier->id;
        }

        $validated = $request->validate([
            'nama' => 'required|string|max:255',
            'email' => $emailRules,
            'no_hp' => 'nullable|string|max:20',
            'foto' => 'nullable|image|mimes:jpeg,png,jpg,gif,webp|extensions:jpeg,png,jpg,gif,webp|max:4096',
        ]);

        $oldPhoto = $admin->foto;
        $oldAvatar = $admin->avatar;
        $storedProfile = null;
        if ($request->hasFile('foto')) {
            $storedProfile = ImageUpload::store($request->file('foto'), 'profiles', 'foto', 'avatar');
            $validated['avatar'] = 'storage/' . $storedProfile;
        }
        unset($validated['foto']);

        $syncStorePhone = $admin->role === 'admin' && !empty($validated['no_hp']);
        try {
            DB::transaction(function () use ($admin, $validated, $existingCassier, $syncStorePhone) {
                $admin->update($validated);
                if ($existingCassier) {
                    $existingCassier->update([
                        'name' => $validated['nama'],
                        'email' => $validated['email'],
                    ]);
                }
                if ($syncStorePhone) {
                    StoreSetting::set('store_phone', $validated['no_hp'], 'Nomor WhatsApp / Telepon', 'contact');
                }
            });
        } catch (\Throwable $exception) {
            if ($storedProfile !== null) {
                Storage::disk('public')->delete($storedProfile);
            }
            throw $exception;
        }

        if ($storedProfile !== null) {
            if ($oldPhoto && Storage::disk('public')->exists($oldPhoto)) {
                Storage::disk('public')->delete($oldPhoto);
            } elseif ($oldAvatar && str_starts_with($oldAvatar, 'uploads/avatars/') && !str_contains($oldAvatar, '..') && is_file(public_path($oldAvatar))) {
                @unlink(public_path($oldAvatar));
            }
        }

        if ($syncStorePhone) {
            session(['store_phone' => $validated['no_hp']]);
        }

        return redirect()->route('settings.index')->with('success', 'Profil Admin berhasil diperbarui.');
    }
    public function updatePassword(Request $request)
    {
        $admin = auth()->user();
        if ($admin->role === 'kasir') {
            abort_unless($admin->cassier && $admin->cassier->status === 'Active', 403);
        }

        $validated = $request->validate([
            'current_password' => 'required|string',
            'new_password' => 'required|string|min:6|confirmed',
        ]);

        if (!Hash::check($validated['current_password'], $admin->password)) {
            return back()->withErrors(['current_password' => 'Password saat ini tidak cocok.']);
        }

        $admin->update([
            'password' => Hash::make($validated['new_password']),
        ]);

        return redirect()->route('settings.index')->with('success', 'Password Admin berhasil diperbarui.');
    }

    public function updateStoreInfo(Request $request)
    {
        $validated = $request->validate([
            'store_name' => 'required|string|max:255',
            'store_phone' => 'required|string|max:30',
            'store_email' => 'required|email|max:255',
            'store_address' => 'required|string|max:500',
            'store_hours' => 'nullable|string|max:255',
            'store_tagline' => 'nullable|string|max:255',
            'social_instagram' => 'nullable|string|max:255',
            'social_facebook' => 'nullable|string|max:255',
            'social_tiktok' => 'nullable|string|max:255',
            'bank_name' => 'nullable|string|max:100',
            'bank_account_number' => ['nullable', 'string', 'max:50', 'regex:/^[0-9\-\s]+$/'],
            'bank_account_holder' => 'nullable|string|max:150',
        ]);
        // Simpan langsung ke database store_settings
        StoreSetting::set('store_name', $validated['store_name'], 'Nama Toko', 'general');
        StoreSetting::set('store_phone', $validated['store_phone'], 'Nomor WhatsApp / Telepon', 'contact');
        StoreSetting::set('store_email', $validated['store_email'], 'Email Layanan Pelanggan', 'contact');
        StoreSetting::set('store_address', $validated['store_address'], 'Alamat Lengkap Toko', 'contact');
        StoreSetting::set('store_hours', $validated['store_hours'] ?? '', 'Jam Operasional Toko', 'general');

        if ($request->has('store_tagline')) {
            StoreSetting::set('store_tagline', $validated['store_tagline'] ?? '', 'Slogan / Tagline Toko', 'general');
        }
        if ($request->has('social_instagram')) {
            StoreSetting::set('social_instagram', $validated['social_instagram'] ?? '', 'Instagram', 'social');
        }
        if ($request->has('social_facebook')) {
            StoreSetting::set('social_facebook', $validated['social_facebook'] ?? '', 'Facebook', 'social');
        }
        if ($request->has('social_tiktok')) {
            StoreSetting::set('social_tiktok', $validated['social_tiktok'] ?? '', 'TikTok', 'social');
        }
        if ($request->has('bank_name') || $request->has('bank_account_number')) {
            $sanitizeBankText = function($text, $default = '') {
                if (empty($text)) return $default;
                $clean = preg_replace('/<script\b[^>]*>(.*?)<\/script>/is', '', $text);
                return strip_tags(trim($clean));
            };
            StoreSetting::set('bank_name', $sanitizeBankText($validated['bank_name'] ?? '', 'Bank Central Asia (BCA)'), 'Nama Bank Toko', 'payment');
            StoreSetting::set('bank_account_number', $sanitizeBankText($validated['bank_account_number'] ?? '', '8295-0192-38'), 'Nomor Rekening Bank', 'payment');
            StoreSetting::set('bank_account_holder', $sanitizeBankText($validated['bank_account_holder'] ?? '', 'ZYH CORNER PASTRY'), 'Atas Nama Rekening', 'payment');
        }

        // Sinkronkan nomor toko ke profil admin yang sedang login
        $admin = auth()->user();
        if ($admin && !empty($validated['store_phone'])) {
            $admin->update(['no_hp' => $validated['store_phone']]);
        }

        // Tetap sinkronkan session untuk kompatibilitas
        session([
            'store_name' => $validated['store_name'],
            'store_phone' => $validated['store_phone'],
            'store_email' => $validated['store_email'],
            'store_address' => $validated['store_address'],
            'store_hours' => $validated['store_hours'] ?? '',
            'bank_name' => $validated['bank_name'] ?? 'Bank Central Asia (BCA)',
            'bank_account_number' => $validated['bank_account_number'] ?? '8295-0192-38',
            'bank_account_holder' => $validated['bank_account_holder'] ?? 'ZYH CORNER PASTRY',
        ]);

        return redirect(route('settings.index') . '#store-tab')->with('success', 'Informasi Toko berhasil disimpan ke database.');
    }
}
