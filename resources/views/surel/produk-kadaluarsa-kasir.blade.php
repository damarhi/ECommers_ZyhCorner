@extends('surel.tata-letak')

@section('title', 'Notifikasi Produk Kadaluarsa')

@section('header-style', 'background: linear-gradient(135deg, #ef4444, #dc2626);')
@section('header-title', '⚠️ PERINGATAN PRODUK KADALUARSA')
@section('header-subtitle', 'Dashboard Kasir & Stok Zyh Corner')

@section('content')
    <div class="alert-badge" style="background: #fee2e2; color: #dc2626;">PERHATIAN: PERLU TINDAKAN STOK</div>
    
    <p style="font-size: 14px; line-height: 1.5; margin-top: 0;">Halo Tim Kasir, sistem mendeteksi produk yang telah melewati tanggal kadaluarsa dan perlu segera ditindaklanjuti dari etalase toko:</p>
    
    <table class="info-table">
        <tr>
            <td class="label">Nama Produk</td>
            <td class="value"><strong>{{ $expiredProduct->product->product_name ?? 'Produk' }}</strong></td>
        </tr>
        <tr>
            <td class="label">Kategori</td>
            <td class="value">{{ $expiredProduct->product->category->category_name ?? '-' }}</td>
        </tr>
        <tr>
            <td class="label">Tanggal Kadaluarsa</td>
            <td class="value" style="color: #dc2626; font-weight: 700;">{{ $expiredProduct->expiry_date ? \Carbon\Carbon::parse($expiredProduct->expiry_date)->format('d F Y') : '-' }}</td>
        </tr>
        <tr>
            <td class="label">Jumlah Stok Terpengaruh</td>
            <td class="value">{{ $expiredProduct->stock_quantity ?? '-' }}</td>
        </tr>
        <tr>
            <td class="label">Status Penanganan</td>
            <td class="value"><strong>{{ $expiredProduct->action_status ?? 'Perlu Tindakan' }}</strong></td>
        </tr>
        <tr>
            <td class="label">Catatan</td>
            <td class="value">{{ $expiredProduct->notes ?? 'Telah otomatis disinkronkan oleh sistem.' }}</td>
        </tr>
    </table>

    <a href="{{ route('products.expired.index') }}" class="btn-action" style="width: 220px; background: #dc2626;">Kelola Produk Kadaluarsa</a>
@endsection

@section('footer', 'Email ini dikirim secara otomatis oleh Sistem Pemantauan Stok Zyh Corner.')
