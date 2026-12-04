<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Cassier;
use App\Models\User;
use App\Support\ImageUpload;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;

class CassierController extends Controller
{
    public function index()
    {
        $cassiers = Cassier::latest()->get();
        return view('Admin.kelola_akun.cassiers', compact('cassiers'));
    }

    public function store(Request $request)
    {
        $request->validate([
            'name' => 'required|string|max:255',
            'email' => 'required|email|unique:cassiers,email|unique:users,email',
            'password' => 'required|string|min:6',
            'status' => 'required|string|in:Active,Deactive',
            'image' => 'nullable|image|mimes:jpeg,png,jpg,gif,webp|extensions:jpeg,png,jpg,gif,webp|max:2048'
        ]);

        $hashedPassword = Hash::make($request->password);
        $imagePath = $request->hasFile('image')
            ? ImageUpload::store($request->file('image'), 'cassier_images', 'image', 'avatar')
            : null;

        try {
            DB::transaction(function () use ($request, $imagePath, $hashedPassword) {
                $user = new User();
                $user->forceFill([
                    'nama' => $request->name,
                    'email' => $request->email,
                    'password' => $hashedPassword,
                    'role' => 'kasir',
                    'no_hp' => null,
                ])->save();
                Cassier::create([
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

        return redirect()->route('cassiers.index')->with('success', 'Cassier added successfully!');
    }

    public function update(Request $request, $id)
    {
        $cassier = Cassier::findOrFail($id);
        $user = $cassier->user;
        abort_unless($user && $user->role === 'kasir', 409, 'Akun pengguna kasir tidak valid.');
        $userId = $user->user_id;

        $request->validate([
            'name' => 'required|string|max:255',
            'email' => 'required|email|unique:cassiers,email,' . $id . '|unique:users,email,' . $userId . ',user_id',
            'password' => 'nullable|string|min:6',
            'status' => 'required|string|in:Active,Deactive',
            'image' => 'nullable|image|mimes:jpeg,png,jpg,gif,webp|extensions:jpeg,png,jpg,gif,webp|max:2048'
        ]);

        $hashedPassword = $request->filled('password') ? Hash::make($request->password) : null;
        $oldImage = $cassier->image;
        $imagePath = $request->hasFile('image')
            ? ImageUpload::store($request->file('image'), 'cassier_images', 'image', 'avatar')
            : null;

        try {
            DB::transaction(function () use ($request, $cassier, $user, $hashedPassword, $imagePath) {
                $cassier->name = $request->name;
                $cassier->email = $request->email;
                $cassier->status = $request->status;
                if ($imagePath !== null) {
                    $cassier->image = $imagePath;
                }
                $cassier->save();

                $user->nama = $request->name;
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

        return redirect()->route('cassiers.index')->with('success', 'Cassier updated successfully!');
    }

    public function destroy($id)
    {
        $cassier = Cassier::findOrFail($id);
        $user = $cassier->user;
        abort_unless($user && $user->role === 'kasir', 409, 'Akun pengguna kasir tidak valid.');
        DB::transaction(function () use ($cassier, $user) {
            $cassier->delete();
            $user->delete();
        });
        if ($cassier->image) {
            Storage::disk('public')->delete($cassier->image);
        }

        return redirect()->route('cassiers.index')->with('success', 'Cassier deleted successfully!');
    }

    public function bulkDelete(Request $request)
    {
        $validated = $request->validate([
            'ids' => 'required|array|min:1',
            'ids.*' => 'exists:cassiers,id',
        ]);

        $cassiers = Cassier::with('user')->whereIn('id', $validated['ids'])->get();
        DB::transaction(function () use ($cassiers) {
            foreach ($cassiers as $cassier) {
                $user = $cassier->user;
                abort_unless($user && $user->role === 'kasir', 409, 'Akun pengguna kasir tidak valid.');
                $cassier->delete();
                $user->delete();
            }
        });
        foreach ($cassiers as $cassier) {
            if ($cassier->image) {
                Storage::disk('public')->delete($cassier->image);
            }
        }
        $count = count($validated['ids']);
        return redirect()->route('cassiers.index')->with('success', "{$count} akun kasir berhasil dihapus.");
    }
}
