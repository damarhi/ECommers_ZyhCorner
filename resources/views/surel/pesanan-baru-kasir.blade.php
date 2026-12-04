@extends('surel.tata-letak')

@section('title', 'Notifikasi Pesanan Baru')

@section('header-style', 'background: linear-gradient(135deg, #00b207, #008a05);')
@section('header-title', '🛒 Pesanan Baru Masuk!')
@section('header-subtitle', 'Dashboard Kasir Zyh Corner')

@section('content')
    @php
        $paymentStatusLabel = match (strtolower($order->payment_status ?? '')) {
            'paid', 'dibayar' => 'Lunas',
            'cancelled', 'canceled' => 'Dibatalkan',
            'refunded' => 'Dikembalikan',
            default => 'Menunggu Pembayaran',
        };
    @endphp
    <div class="order-badge" style="background: #e6f7e8; color: #00b207;">Status: {{ strtoupper($paymentStatusLabel) }}</div>
    
    <p style="font-size: 14px; line-height: 1.5; margin-top: 0;">Halo Tim Kasir, terdapat pesanan baru yang siap diproses:</p>
    
    <table class="info-table">
        <tr>
            <td class="label">Nomor Pesanan</td>
            <td class="value"><strong>{{ $order->order_number }}</strong></td>
        </tr>
        <tr>
            <td class="label">Nama Pembeli</td>
            <td class="value">{{ $order->customer_name }}</td>
        </tr>
        <tr>
            <td class="label">Metode Pembayaran</td>
            <td class="value">{{ strtolower($order->payment_method ?? '') === 'cash' ? 'Tunai' : ($order->payment_method ?? '-') }}</td>
        </tr>
        <tr>
            <td class="label">Status Pembayaran</td>
            <td class="value"><span style="color: {{ $order->payment_status === 'Paid' ? '#00b207' : '#d97706' }}; font-weight: 700;">{{ $paymentStatusLabel }}</span></td>
        </tr>
        <tr>
            <td class="label">Total Pembayaran</td>
            <td class="value" style="font-size: 16px; color: #00b207;"><strong>Rp {{ number_format($order->total, 0, ',', '.') }}</strong></td>
        </tr>
        <tr>
            <td class="label">Alamat Pengiriman</td>
            <td class="value">{{ $order->shipping_address ?? '-' }}</td>
        </tr>
    </table>

    @php($items = $order->itemSnapshots())
    @if($items !== [])
        <div class="items-header">Rincian Produk:</div>
        <table class="items-table">
            <thead>
                <tr>
                    <th>Produk</th>
                    <th style="text-align: center;">Jumlah</th>
                    <th style="text-align: right;">Harga</th>
                </tr>
            </thead>
            <tbody>
                @foreach($items as $item)
                    <tr>
                        <td>
                            {{ $item['name'] }}
                            @if($item['custom_text'] !== null && $item['custom_text'] !== '')
                                <br>Tulisan: "{{ $item['custom_text'] }}"
                            @endif
                        </td>
                        <td style="text-align: center;">{{ $item['qty'] }}</td>
                        <td style="text-align: right;">Rp {{ number_format($item['subtotal'], 0, ',', '.') }}</td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    @endif

    <a href="{{ url('admin/orders') }}" class="btn-action" style="width: 200px; background: #00b207;">Buka Dashboard Kasir</a>
@endsection

@section('footer', 'Email ini dikirim secara otomatis oleh Sistem Toko Zyh Corner.')
