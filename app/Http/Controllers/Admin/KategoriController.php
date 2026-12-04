<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Kategori;
use App\Support\ImageUpload;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;

class KategoriController extends Controller
{
    public function index()
    {
        $kategoris = Kategori::withCount('produks')->get();
        return view('Admin.kelola_produk.categories', compact('kategoris'));
    }

    public function create()
    {
        $kategoris = Kategori::withCount('produks')->get();
        return view('Admin.kelola_produk.categories', compact('kategoris'));
    }

    public function store(Request $request)
    {
        $request->validate([
            'nama_kategori' => 'required|string|max:255',
            'gambar_kategori' => 'required|image|mimes:jpeg,png,jpg,gif,webp|extensions:jpeg,png,jpg,gif,webp|max:2048',
        ]);

        $imagePath = ImageUpload::store($request->file('gambar_kategori'), 'kategori_images', 'gambar_kategori');

        try {
            Kategori::create([
                'nama_kategori' => $request->nama_kategori,
                'gambar_kategori' => $imagePath,
            ]);
        } catch (\Throwable $exception) {
            Storage::disk('public')->delete($imagePath);
            throw $exception;
        }

        return redirect()->route('categories.index')->with('success', 'Kategori berhasil ditambahkan.');
    }

    public function show(Kategori $kategori)
    {
        return redirect()->route('categories.index');
    }

    public function edit($id)
    {
        $kategori = Kategori::findOrFail($id);
        $kategoris = Kategori::withCount('produks')->get();
        return view('Admin.kelola_produk.categories', compact('kategori', 'kategoris'));
    }

    public function update(Request $request, $id)
    {
        $kategori = Kategori::findOrFail($id);

        $request->validate([
            'nama_kategori' => 'required|string|max:255',
            'gambar_kategori' => 'nullable|image|mimes:jpeg,png,jpg,gif,webp|extensions:jpeg,png,jpg,gif,webp|max:2048',
        ]);

        $oldImage = $kategori->gambar_kategori;
        $imagePath = null;
        if ($request->hasFile('gambar_kategori')) {
            $imagePath = ImageUpload::store($request->file('gambar_kategori'), 'kategori_images', 'gambar_kategori');
            $kategori->gambar_kategori = $imagePath;
        }

        $kategori->nama_kategori = $request->nama_kategori;
        try {
            $kategori->save();
        } catch (\Throwable $exception) {
            if ($imagePath !== null) {
                Storage::disk('public')->delete($imagePath);
            }
            throw $exception;
        }

        if ($imagePath !== null && $oldImage) {
            Storage::disk('public')->delete($oldImage);
        }

        return redirect()->route('categories.index')->with('success', 'Kategori berhasil diperbarui.');
    }

    public function destroy($id)
    {
        $kategori = Kategori::findOrFail($id);
        if ($kategori->gambar_kategori) {
            Storage::disk('public')->delete($kategori->gambar_kategori);
        }
        $kategori->delete();

        return redirect()->route('categories.index')->with('success', 'Kategori berhasil dihapus.');
    }

    public function bulkDelete(Request $request)
    {
        $validated = $request->validate([
            'ids' => 'required|array|min:1',
            'ids.*' => 'exists:kategoris,id_kategori',
        ]);

        $categories = Kategori::whereIn('id_kategori', $validated['ids'])->get();
        foreach ($categories as $cat) {
            if ($cat->gambar_kategori && Storage::disk('public')->exists($cat->gambar_kategori)) {
                Storage::disk('public')->delete($cat->gambar_kategori);
            }
            $cat->delete();
        }

        $count = count($validated['ids']);
        return redirect()->route('categories.index')->with('success', "{$count} kategori berhasil dihapus.");
    }
}
