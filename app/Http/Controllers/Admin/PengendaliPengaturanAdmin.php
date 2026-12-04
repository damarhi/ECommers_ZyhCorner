<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\PengaturanToko;
use App\Support\UnggahGambar;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
class PengendaliPengaturanAdmin extends Controller
{
    public function index()
    {
        $admin = auth()->user();

        // Ambil informasi toko langsung dari database store_settings
        $storeInfo = [
            'name' => PengaturanToko::get('store_name', config('app.store_name', 'Zyh Corner')),
            'phone' => PengaturanToko::get('store_phone', $admin->phone_number ?? config('app.store_phone', '08123456789')),
            'email' => PengaturanToko::get('store_email', config('app.store_email', 'contact@zyhcorner.com')),
            'address' => PengaturanToko::get('store_address', config('app.store_address', 'Jl. Pemda, Pangkalan Kerinci Kota, Kec. Pangkalan Kerinci, Kabupaten Pelalawan, Riau 28654')),
            'operating_hours' => PengaturanToko::get('store_hours', config('app.store_hours', 'Senin - Minggu (08:00 - 21:00)')),
            'tagline' => PengaturanToko::get('store_tagline', 'Pastry & Bakery Berkualitas'),
            'social_instagram' => PengaturanToko::get('social_instagram', 'https://instagram.com/zyhcorner'),
            'social_facebook' => PengaturanToko::get('social_facebook', 'https://facebook.com/zyhcorner'),
            'social_tiktok' => PengaturanToko::get('social_tiktok', 'https://tiktok.com/@zyhcorner'),
            'bank_name' => PengaturanToko::get('bank_name', 'Bank Central Asia (BCA)'),
            'bank_account_number' => PengaturanToko::get('bank_account_number', '8295-0192-38'),
            'bank_account_holder' => PengaturanToko::get('bank_account_holder', 'ZYH CORNER PASTRY'),
        ];
        return view('Admin.kelola-akun.pengaturan', compact('admin', 'storeInfo'));
    }

    public function updateProfile(Request $request)
    {
        $admin = auth()->user();
        $existingCashier = null;

        $emailRules = ['required', 'email', 'unique:pengguna,email,' . $admin->user_id . ',user_id'];
        if ($admin->role === 'kasir') {
            $existingCashier = $admin->cashier;
            abort_unless($existingCashier && $existingCashier->status === 'Active', 403);
            $emailRules[] = 'unique:kasir,email,' . $existingCashier->id;
        }

        $validated = $request->validate([
            'nama' => 'required|string|max:255',
            'email' => $emailRules,
            'no_hp' => 'nullable|string|max:20',
            'foto' => 'nullable|image|mimes:jpeg,png,jpg,gif,webp|extensions:jpeg,png,jpg,gif,webp|max:4096',
        ]);
        foreach ([
            'nama' => 'name',
            'no_hp' => 'phone_number',
            'alamat' => 'address',
        ] as $inputKey => $column) {
            if (array_key_exists($inputKey, $validated)) {
                $validated[$column] = $validated[$inputKey];
                unset($validated[$inputKey]);
            }
        }

        $oldPhoto = $admin->photo;
        $oldAvatar = $admin->avatar;
        $storedProfile = null;
        if ($request->hasFile('foto')) {
            $storedProfile = UnggahGambar::store($request->file('foto'), 'profiles', 'foto', 'avatar');
            $validated['avatar'] = 'storage/' . $storedProfile;
        }
        unset($validated['foto']);

        $syncStorePhone = $admin->role === 'admin' && !empty($validated['phone_number']);
        try {
            DB::transaction(function () use ($admin, $validated, $existingCashier, $syncStorePhone) {
                $admin->update($validated);
                if ($existingCashier) {
                    $existingCashier->update([
                        'name' => $validated['name'],
                        'email' => $validated['email'],
                    ]);
                }
                if ($syncStorePhone) {
                    PengaturanToko::set('store_phone', $validated['phone_number'], 'Nomor WhatsApp / Telepon', 'contact');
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
            session(['store_phone' => $validated['phone_number']]);
        }

        return redirect()->route('settings.index')->with('success', 'Profil Admin berhasil diperbarui.');
    }
    public function updatePassword(Request $request)
    {
        $admin = auth()->user();
        if ($admin->role === 'kasir') {
            abort_unless($admin->cashier && $admin->cashier->status === 'Active', 403);
        }

        $validated = $request->validate([
            'current_password' => 'required|string',
            'new_password' => 'required|string|min:6|confirmed',
        ]);
        foreach ([
            'nama' => 'name',
            'no_hp' => 'phone_number',
            'alamat' => 'address',
        ] as $inputKey => $column) {
            if (array_key_exists($inputKey, $validated)) {
                $validated[$column] = $validated[$inputKey];
                unset($validated[$inputKey]);
            }
        }

        if (!Hash::check($validated['current_password'], $admin->password)) {
            return back()->withErrors(['current_password' => 'Kata sandi saat ini tidak cocok.']);
        }

        $admin->update([
            'password' => Hash::make($validated['new_password']),
        ]);

        return redirect()->route('settings.index')->with('success', 'Kata sandi admin berhasil diperbarui.');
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
        foreach ([
            'nama' => 'name',
            'no_hp' => 'phone_number',
            'alamat' => 'address',
        ] as $inputKey => $column) {
            if (array_key_exists($inputKey, $validated)) {
                $validated[$column] = $validated[$inputKey];
                unset($validated[$inputKey]);
            }
        }
        // Simpan langsung ke database store_settings
        PengaturanToko::set('store_name', $validated['store_name'], 'Nama Toko', 'general');
        PengaturanToko::set('store_phone', $validated['store_phone'], 'Nomor WhatsApp / Telepon', 'contact');
        PengaturanToko::set('store_email', $validated['store_email'], 'Email Layanan Pelanggan', 'contact');
        PengaturanToko::set('store_address', $validated['store_address'], 'Alamat Lengkap Toko', 'contact');
        PengaturanToko::set('store_hours', $validated['store_hours'] ?? '', 'Jam Operasional Toko', 'general');

        if ($request->has('store_tagline')) {
            PengaturanToko::set('store_tagline', $validated['store_tagline'] ?? '', 'Slogan Toko', 'general');
        }
        if ($request->has('social_instagram')) {
            PengaturanToko::set('social_instagram', $validated['social_instagram'] ?? '', 'Instagram', 'social');
        }
        if ($request->has('social_facebook')) {
            PengaturanToko::set('social_facebook', $validated['social_facebook'] ?? '', 'Facebook', 'social');
        }
        if ($request->has('social_tiktok')) {
            PengaturanToko::set('social_tiktok', $validated['social_tiktok'] ?? '', 'TikTok', 'social');
        }
        if ($request->has('bank_name') || $request->has('bank_account_number')) {
            $sanitizeBankText = function($text, $default = '') {
                if (empty($text)) return $default;
                $clean = preg_replace('/<script\b[^>]*>(.*?)<\/script>/is', '', $text);
                return strip_tags(trim($clean));
            };
            PengaturanToko::set('bank_name', $sanitizeBankText($validated['bank_name'] ?? '', 'Bank Central Asia (BCA)'), 'Nama Bank Toko', 'payment');
            PengaturanToko::set('bank_account_number', $sanitizeBankText($validated['bank_account_number'] ?? '', '8295-0192-38'), 'Nomor Rekening Bank', 'payment');
            PengaturanToko::set('bank_account_holder', $sanitizeBankText($validated['bank_account_holder'] ?? '', 'ZYH CORNER PASTRY'), 'Atas Nama Rekening', 'payment');
        }

        // Sinkronkan nomor toko ke profil admin yang sedang login
        $admin = auth()->user();
        if ($admin && !empty($validated['store_phone'])) {
            $admin->update(['phone_number' => $validated['store_phone']]);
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

        return redirect(route('settings.index') . '#store-tab')->with('success', 'Informasi toko berhasil disimpan.');
    }
}
