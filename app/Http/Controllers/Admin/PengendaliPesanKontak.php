<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\PesanKontak;
use Illuminate\Http\Request;

class PengendaliPesanKontak extends Controller
{
    public function index(Request $request)
    {
        $query = PesanKontak::query();

        if ($request->filled('search')) {
            $search = $request->input('search');
            $query->where(function ($q) use ($search) {
                $q->where('name', 'like', '%' . $search . '%')
                  ->orWhere('email', 'like', '%' . $search . '%')
                  ->orWhere('subject', 'like', '%' . $search . '%')
                  ->orWhere('message', 'like', '%' . $search . '%');
            });
        }

        if ($request->filled('status')) {
            $query->where('status', $request->input('status'));
        }

        $messages = $query->latest()->paginate(10)->withQueryString();

        $totalMessages = PesanKontak::count();
        $unreadMessages = PesanKontak::where('status', 'Belum Dibaca')->count();
        $readMessages = PesanKontak::where('status', 'Dibaca')->count();
        $repliedMessages = PesanKontak::where('status', 'Dibalas')->count();

        return view('Admin.pesan-kontak.daftar', compact(
            'messages',
            'totalMessages',
            'unreadMessages',
            'readMessages',
            'repliedMessages'
        ));
    }

    public function show($id)
    {
        $message = PesanKontak::findOrFail($id);

        if ($message->status === 'Belum Dibaca') {
            $message->update(['status' => 'Dibaca']);
        }

        if (request()->ajax() || request()->wantsJson()) {
            return response()->json([
                'success' => true,
                'data' => $message,
            ]);
        }

        return redirect()->route('messages.index');
    }

    public function updateStatus(Request $request, $id)
    {
        $request->validate([
            'status' => 'required|in:Belum Dibaca,Dibaca,Dibalas',
        ]);

        $message = PesanKontak::findOrFail($id);
        $message->update(['status' => $request->status]);

        return redirect()->back()->with('success', 'Status message berhasil diperbarui.');
    }

    public function destroy($id)
    {
        $message = PesanKontak::findOrFail($id);
        $message->delete();

        return redirect()->back()->with('success', 'Pesan kontak berhasil dihapus.');
    }

    public function bulkDelete(Request $request)
    {
        $ids = $request->input('ids');
        if (is_string($ids)) {
            $ids = explode(',', $ids);
        }

        if (!empty($ids) && is_array($ids)) {
            PesanKontak::whereIn('id', $ids)->delete();
            return redirect()->back()->with('success', count($ids) . ' message kontak berhasil dihapus.');
        }

        return redirect()->back()->with('error', 'Tidak ada message yang dipilih untuk dihapus.');
    }
}
