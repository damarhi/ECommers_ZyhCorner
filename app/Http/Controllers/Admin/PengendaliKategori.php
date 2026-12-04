<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Kategori;
use App\Support\UnggahGambar;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;

class PengendaliKategori extends Controller
{
    public function index()
    {
        $categories = Kategori::withCount('products')->get();
        return view('Admin.kelola-produk.kategori', compact('categories'));
    }

    public function create()
    {
        $categories = Kategori::withCount('products')->get();
        return view('Admin.kelola-produk.kategori', compact('categories'));
    }

    public function store(Request $request)
    {
        $request->validate([
            'nama_kategori' => 'required|string|max:255',
            'gambar_kategori' => 'required|image|mimes:jpeg,png,jpg,gif,webp|extensions:jpeg,png,jpg,gif,webp|max:2048',
        ]);

        $imagePath = UnggahGambar::store($request->file('gambar_kategori'), 'kategori_images', 'gambar_kategori');

        try {
            Kategori::create([
                'category_name' => $request->nama_kategori,
                'category_image' => $imagePath,
            ]);
        } catch (\Throwable $exception) {
            Storage::disk('public')->delete($imagePath);
            throw $exception;
        }

        return redirect()->route('categories.index')->with('success', 'Kategori berhasil ditambahkan.');
    }

    public function show(Kategori $category)
    {
        return redirect()->route('categories.index');
    }

    public function edit($id)
    {
        $category = Kategori::findOrFail($id);
        $categories = Kategori::withCount('products')->get();
        return view('Admin.kelola-produk.kategori', compact('category', 'categories'));
    }

    public function update(Request $request, $id)
    {
        $category = Kategori::findOrFail($id);

        $request->validate([
            'nama_kategori' => 'required|string|max:255',
            'gambar_kategori' => 'nullable|image|mimes:jpeg,png,jpg,gif,webp|extensions:jpeg,png,jpg,gif,webp|max:2048',
        ]);

        $oldImage = $category->category_image;
        $imagePath = null;
        if ($request->hasFile('gambar_kategori')) {
            $imagePath = UnggahGambar::store($request->file('gambar_kategori'), 'kategori_images', 'gambar_kategori');
            $category->category_image = $imagePath;
        }

        $category->category_name = $request->nama_kategori;
        try {
            $category->save();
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
        $category = Kategori::findOrFail($id);
        if ($category->category_image) {
            Storage::disk('public')->delete($category->category_image);
        }
        $category->delete();

        return redirect()->route('categories.index')->with('success', 'Kategori berhasil dihapus.');
    }

    public function bulkDelete(Request $request)
    {
        $validated = $request->validate([
            'ids' => 'required|array|min:1',
            'ids.*' => 'exists:kategori,category_id',
        ]);

        $categories = Kategori::whereIn('category_id', $validated['ids'])->get();
        foreach ($categories as $cat) {
            if ($cat->category_image && Storage::disk('public')->exists($cat->category_image)) {
                Storage::disk('public')->delete($cat->category_image);
            }
            $cat->delete();
        }

        $count = count($validated['ids']);
        return redirect()->route('categories.index')->with('success', "{$count} category berhasil dihapus.");
    }
}
