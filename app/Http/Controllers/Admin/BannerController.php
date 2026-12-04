<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Banner;
use App\Support\ImageUpload;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;

class BannerController extends Controller
{
    public function index(Request $request)
    {
        $query = Banner::query();

        if ($request->filled('search')) {
            $search = $request->input('search');
            $query->where(function($q) use ($search) {
                $q->where('judul_banner', 'like', '%' . $search . '%')
                  ->orWhere('subjudul', 'like', '%' . $search . '%');
            });
        }

        if ($request->filled('posisi')) {
            $query->where('posisi_banner', $request->input('posisi'));
        }

        if ($request->filled('status')) {
            $query->where('status', $request->input('status'));
        }

        $banners = $query->orderBy('urutan', 'asc')->latest()->paginate(10)->withQueryString();

        // Rangkuman Statistik KPI
        $totalBanners = Banner::count();
        $totalAktif = Banner::where('status', 'Aktif')->count();
        $totalPosisi = Banner::distinct('posisi_banner')->count('posisi_banner');

        return view('Admin.kelola_carousel.banners', compact(
            'banners',
            'totalBanners',
            'totalAktif',
            'totalPosisi'
        ));
    }

    private function safeBannerLinkRule(): \Closure
    {
        return function (string $attribute, mixed $value, \Closure $fail): void {
            if ($value === null || trim((string) $value) === '') {
                return;
            }
            $trimmed = trim((string) $value);
            $isRelative = str_starts_with($trimmed, '/') && !str_starts_with($trimmed, '//');
            $isHttpUrl = (bool) preg_match('#^https?://#i', $trimmed) && filter_var($trimmed, FILTER_VALIDATE_URL);
            if (!$isRelative && !$isHttpUrl) {
                $fail('URL tautan banner harus berupa path internal (diawali /) atau URL http/https yang valid.');
            }
        };
    }

    public function store(Request $request)
    {
        $validated = $request->validate([
            'judul_banner' => 'required|string|max:255',
            'subjudul' => 'nullable|string|max:255',
            'gambar_banner' => 'required|image|mimes:jpeg,png,jpg,gif,webp|extensions:jpeg,png,jpg,gif,webp|max:10240',
            'posisi_banner' => 'required|in:home_hero,shop_header,custom_header,popup_promo',
            'link_url' => ['nullable', 'string', 'max:255', $this->safeBannerLinkRule()],
            'urutan' => 'nullable|integer|min:0',
            'status' => 'required|in:Aktif,Nonaktif',
        ]);

        $validated['urutan'] = $validated['urutan'] ?? 0;

        $path = ImageUpload::store($request->file('gambar_banner'), 'banners', 'gambar_banner', 'banner');
        $validated['gambar_banner'] = $path;
        try {
            Banner::create($validated);
        } catch (\Throwable $exception) {
            Storage::disk('public')->delete($path);
            throw $exception;
        }

        return redirect()->route('banners.index')->with('success', 'Banner berhasil ditambahkan.');
    }

    public function update(Request $request, Banner $banner)
    {
        $validated = $request->validate([
            'judul_banner' => 'required|string|max:255',
            'subjudul' => 'nullable|string|max:255',
            'gambar_banner' => 'nullable|image|mimes:jpeg,png,jpg,gif,webp|extensions:jpeg,png,jpg,gif,webp|max:10240',
            'posisi_banner' => 'required|in:home_hero,shop_header,custom_header,popup_promo',
            'link_url' => ['nullable', 'string', 'max:255', $this->safeBannerLinkRule()],
            'urutan' => 'nullable|integer|min:0',
            'status' => 'required|in:Aktif,Nonaktif',
        ]);

        $oldPath = $banner->gambar_banner;
        $path = null;
        unset($validated['gambar_banner']);
        if ($request->hasFile('gambar_banner')) {
            $path = ImageUpload::store($request->file('gambar_banner'), 'banners', 'gambar_banner', 'banner');
            $validated['gambar_banner'] = $path;
        }

        $validated['urutan'] = $validated['urutan'] ?? 0;

        try {
            $banner->update($validated);
        } catch (\Throwable $exception) {
            if ($path !== null) {
                Storage::disk('public')->delete($path);
            }
            throw $exception;
        }

        if ($path !== null && $oldPath) {
            Storage::disk('public')->delete($oldPath);
        }

        return redirect()->route('banners.index')->with('success', 'Banner berhasil diperbarui.');
    }

    public function destroy(Banner $banner)
    {
        if ($banner->gambar_banner && Storage::disk('public')->exists($banner->gambar_banner)) {
            Storage::disk('public')->delete($banner->gambar_banner);
        }

        $banner->delete();

        return redirect()->route('banners.index')->with('success', 'Banner berhasil dihapus.');
    }

    public function toggleStatus(Banner $banner)
    {
        $banner->status = ($banner->status === 'Aktif') ? 'Nonaktif' : 'Aktif';
        $banner->save();

        return redirect()->route('banners.index')->with('success', 'Status banner berhasil diubah.');
    }

    public function bulkDelete(Request $request)
    {
        $validated = $request->validate([
            'ids' => 'required|array|min:1',
            'ids.*' => 'exists:banners,id_banner',
        ]);

        $banners = Banner::whereIn('id_banner', $validated['ids'])->get();

        foreach ($banners as $banner) {
            if ($banner->gambar_banner && Storage::disk('public')->exists($banner->gambar_banner)) {
                Storage::disk('public')->delete($banner->gambar_banner);
            }
            $banner->delete();
        }

        $count = count($validated['ids']);
        return redirect()->route('banners.index')->with('success', "{$count} banner berhasil dihapus.");
    }
}
