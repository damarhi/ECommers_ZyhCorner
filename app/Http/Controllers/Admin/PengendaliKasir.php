<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Kasir;
use App\Models\Pengguna;
use App\Support\UnggahGambar;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;

class PengendaliKasir extends Controller
{
    public function index()
    {
        $cashiers = Kasir::latest()->get();
        return view('Admin.kelola-akun.kasir', compact('cashiers'));
    }

    public function store(Request $request)
    {
        $request->validate([
            'name' => 'required|string|max:255',
            'email' => 'required|email|unique:kasir,email|unique:pengguna,email',
            'password' => 'required|string|min:6',
            'status' => 'required|string|in:Active,Deactive',
            'image' => 'nullable|image|mimes:jpeg,png,jpg,gif,webp|extensions:jpeg,png,jpg,gif,webp|max:2048'
        ]);

        $hashedPassword = Hash::make($request->password);
        $imagePath = $request->hasFile('image')
            ? UnggahGambar::store($request->file('image'), 'cassier_images', 'image', 'avatar')
            : null;

        try {
            DB::transaction(function () use ($request, $imagePath, $hashedPassword) {
                $user = new Pengguna();
                $user->forceFill([
                    'name' => $request->name,
                    'email' => $request->email,
                    'password' => $hashedPassword,
                    'role' => 'kasir',
                    'phone_number' => null,
                ])->save();
                Kasir::create([
                    'user_id' => $user->user_id,
                    'name' => $request->name,
                    'email' => $request->email,
                    'status' => $request->status,
                    'image' => $imagePath,
                ]);
            });
        } catch (\Throwable $exception) {
            if ($imagePath !== null) {
                Storage::disk('public')->delete($imagePath);
            }
            throw $exception;
        }

        return redirect()->route('cassiers.index')->with('success', 'Akun kasir berhasil ditambahkan.');
    }

    public function update(Request $request, $id)
    {
        $cashier = Kasir::findOrFail($id);
        $user = $cashier->user;
        abort_unless($user && $user->role === 'kasir', 409, 'Akun pengguna kasir tidak valid.');
        $userId = $user->user_id;

        $request->validate([
            'name' => 'required|string|max:255',
            'email' => 'required|email|unique:kasir,email,' . $id . '|unique:pengguna,email,' . $userId . ',user_id',
            'password' => 'nullable|string|min:6',
            'status' => 'required|string|in:Active,Deactive',
            'image' => 'nullable|image|mimes:jpeg,png,jpg,gif,webp|extensions:jpeg,png,jpg,gif,webp|max:2048'
        ]);

        $hashedPassword = $request->filled('password') ? Hash::make($request->password) : null;
        $oldImage = $cashier->image;
        $imagePath = $request->hasFile('image')
            ? UnggahGambar::store($request->file('image'), 'cassier_images', 'image', 'avatar')
            : null;

        try {
            DB::transaction(function () use ($request, $cashier, $user, $hashedPassword, $imagePath) {
                $cashier->name = $request->name;
                $cashier->email = $request->email;
                $cashier->status = $request->status;
                if ($imagePath !== null) {
                    $cashier->image = $imagePath;
                }
                $cashier->save();

                $user->name = $request->name;
                $user->email = $request->email;
                if ($hashedPassword !== null) {
                    $user->password = $hashedPassword;
                }
                $user->save();
            });
        } catch (\Throwable $exception) {
            if ($imagePath !== null) {
                Storage::disk('public')->delete($imagePath);
            }
            throw $exception;
        }

        if ($imagePath !== null && $oldImage) {
            Storage::disk('public')->delete($oldImage);
        }

        return redirect()->route('cassiers.index')->with('success', 'Akun kasir berhasil diperbarui.');
    }

    public function destroy($id)
    {
        $cashier = Kasir::findOrFail($id);
        $user = $cashier->user;
        abort_unless($user && $user->role === 'kasir', 409, 'Akun pengguna kasir tidak valid.');
        DB::transaction(function () use ($cashier, $user) {
            $cashier->delete();
            $user->delete();
        });
        if ($cashier->image) {
            Storage::disk('public')->delete($cashier->image);
        }

        return redirect()->route('cassiers.index')->with('success', 'Akun kasir berhasil dihapus.');
    }

    public function bulkDelete(Request $request)
    {
        $validated = $request->validate([
            'ids' => 'required|array|min:1',
            'ids.*' => 'exists:kasir,id',
        ]);

        $cashiers = Kasir::with('user')->whereIn('id', $validated['ids'])->get();
        DB::transaction(function () use ($cashiers) {
            foreach ($cashiers as $cashier) {
                $user = $cashier->user;
                abort_unless($user && $user->role === 'kasir', 409, 'Akun pengguna kasir tidak valid.');
                $cashier->delete();
                $user->delete();
            }
        });
        foreach ($cashiers as $cashier) {
            if ($cashier->image) {
                Storage::disk('public')->delete($cashier->image);
            }
        }
        $count = count($validated['ids']);
        return redirect()->route('cassiers.index')->with('success', "{$count} akun kasir berhasil dihapus.");
    }
}
