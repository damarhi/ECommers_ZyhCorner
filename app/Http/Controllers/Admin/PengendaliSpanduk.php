<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Spanduk;
use App\Support\UnggahGambar;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;

class PengendaliSpanduk extends Controller
{
    public function index(Request $request)
    {
        $query = Spanduk::query();

        if ($request->filled('search')) {
            $search = $request->input('search');
            $query->where(function($q) use ($search) {
                $q->where('banner_title', 'like', '%' . $search . '%')
                  ->orWhere('subtitle', 'like', '%' . $search . '%');
            });
        }

        if ($request->filled('posisi')) {
            $query->where('banner_position', $request->input('posisi'));
        }

        if ($request->filled('status')) {
            $query->where('status', $request->input('status'));
        }

        $banners = $query->orderBy('sort_order', 'asc')->latest()->paginate(10)->withQueryString();

        // Rangkuman Statistik KPI
        $totalBanners = Spanduk::count();
        $totalActive = Spanduk::where('status', 'Aktif')->count();
        $totalPositions = Spanduk::distinct('banner_position')->count('banner_position');

        return view('Admin.kelola-karosel.spanduk', compact(
            'banners',
            'totalBanners',
            'totalActive',
            'totalPositions'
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
        foreach ([
            'id_banner' => 'banner_id',
            'judul_banner' => 'banner_title',
            'subjudul' => 'subtitle',
            'gambar_banner' => 'banner_image',
            'posisi_banner' => 'banner_position',
            'urutan' => 'sort_order',
        ] as $inputKey => $column) {
            if (array_key_exists($inputKey, $validated)) {
                $validated[$column] = $validated[$inputKey];
                unset($validated[$inputKey]);
            }
        }

        $validated['sort_order'] = $validated['sort_order'] ?? 0;

        $path = UnggahGambar::store($request->file('gambar_banner'), 'banners', 'gambar_banner', 'banner');
        $validated['banner_image'] = $path;
        try {
            Spanduk::create($validated);
        } catch (\Throwable $exception) {
            Storage::disk('public')->delete($path);
            throw $exception;
        }

        return redirect()->route('banners.index')->with('success', 'Spanduk berhasil ditambahkan.');
    }

    public function update(Request $request, Spanduk $banner)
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
        foreach ([
            'id_banner' => 'banner_id',
            'judul_banner' => 'banner_title',
            'subjudul' => 'subtitle',
            'gambar_banner' => 'banner_image',
            'posisi_banner' => 'banner_position',
            'urutan' => 'sort_order',
        ] as $inputKey => $column) {
            if (array_key_exists($inputKey, $validated)) {
                $validated[$column] = $validated[$inputKey];
                unset($validated[$inputKey]);
            }
        }

        $oldPath = $banner->banner_image;
        $path = null;
        unset($validated['banner_image']);
        if ($request->hasFile('gambar_banner')) {
            $path = UnggahGambar::store($request->file('gambar_banner'), 'banners', 'gambar_banner', 'banner');
            $validated['banner_image'] = $path;
        }

        $validated['sort_order'] = $validated['sort_order'] ?? 0;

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

        return redirect()->route('banners.index')->with('success', 'Spanduk berhasil diperbarui.');
    }

    public function destroy(Spanduk $banner)
    {
        if ($banner->banner_image && Storage::disk('public')->exists($banner->banner_image)) {
            Storage::disk('public')->delete($banner->banner_image);
        }

        $banner->delete();

        return redirect()->route('banners.index')->with('success', 'Spanduk berhasil dihapus.');
    }

    public function toggleStatus(Spanduk $banner)
    {
        $banner->status = ($banner->status === 'Aktif') ? 'Nonaktif' : 'Aktif';
        $banner->save();

        return redirect()->route('banners.index')->with('success', 'Status banner berhasil diubah.');
    }

    public function bulkDelete(Request $request)
    {
        $validated = $request->validate([
            'ids' => 'required|array|min:1',
            'ids.*' => 'exists:spanduk,banner_id',
        ]);
        foreach ([
            'id_banner' => 'banner_id',
            'judul_banner' => 'banner_title',
            'subjudul' => 'subtitle',
            'gambar_banner' => 'banner_image',
            'posisi_banner' => 'banner_position',
            'urutan' => 'sort_order',
        ] as $inputKey => $column) {
            if (array_key_exists($inputKey, $validated)) {
                $validated[$column] = $validated[$inputKey];
                unset($validated[$inputKey]);
            }
        }

        $banners = Spanduk::whereIn('banner_id', $validated['ids'])->get();

        foreach ($banners as $banner) {
            if ($banner->banner_image && Storage::disk('public')->exists($banner->banner_image)) {
                Storage::disk('public')->delete($banner->banner_image);
            }
            $banner->delete();
        }

        $count = count($validated['ids']);
        return redirect()->route('banners.index')->with('success', "{$count} banner berhasil dihapus.");
    }
}
