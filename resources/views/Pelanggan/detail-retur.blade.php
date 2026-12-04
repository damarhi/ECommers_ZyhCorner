@extends('tata-letak.pelanggan')

@section('title', 'Detail Retur - Zyh Corner')

@section('breadcrumb')
    <a href="#">Akun</a>
    <i class="fa-solid fa-chevron-right" style="font-size: 10px; color: #999;"></i>
    <a href="{{ route('order.history') }}">Riwayat Pesanan</a>
    <i class="fa-solid fa-chevron-right" style="font-size: 10px; color: #999;"></i>
    <span style="color: #00b207;">Detail Retur</span>
@endsection

@section('styles')
    <!-- Load PurpleAdmin CSS and Icons -->
    <link rel="stylesheet" href="{{ asset('PurpleAdmin/assets/vendors/mdi/css/materialdesignicons.min.css') }}">
    <link rel="stylesheet" href="{{ asset('PurpleAdmin/assets/vendors/css/vendor.bundle.base.css') }}">
    <link rel="stylesheet" href="{{ asset('PurpleAdmin/assets/css/style.css') }}">


@endsection

@section('content')
    <div class="dashboard-wrapper">
        <div class="row">

            <!-- Left Side: Navigation Sidebar Component -->
            <x-bilah-samping-pelanggan active="order_history" />

            <!-- Right Side: Return Detail Panel -->
            <div class="col-lg-9 col-md-8">

                @php
                    $returnStatusClass = strtolower(str_replace(' ', '-', $return->status));
                    $statusMessages = [
                        'new' => [
                            'title' => 'Pengajuan pengembalian baru',
                            'desc' => 'Tim kami sedang meninjau permintaan pengembalian Anda.',
                        ],
                        'processed' => [
                            'title' => 'Sedang diproses',
                            'desc' => 'Tim kami sedang memproses pengembalian Anda.',
                        ],
                        'accepted' => [
                            'title' => 'Pengembalian diterima',
                            'desc' => 'Permintaan pengembalian Anda telah disetujui.',
                        ],
                        'rejected' => [
                            'title' => 'Pengembalian ditolak',
                            'desc' => 'Maaf, permintaan pengembalian Anda tidak dapat diproses.',
                        ],
                        'done' => ['title' => 'Pengembalian selesai', 'desc' => 'Proses pengembalian telah selesai.'],
                    ];
                    $bannerInfo = $statusMessages[$returnStatusClass] ?? [
                        'title' => $return->status_label,
                        'desc' => 'Status pengembalian Anda.',
                    ];
                @endphp

                <!-- Page Header -->
                <div class="detail-header">
                    <div class="detail-header-left">
                        <h2>Detail Retur</h2>
                        <div class="subtitle">Pesanan {{ $return->order_id }} &bull;
                            {{ $return->return_date ? \Carbon\Carbon::parse($return->return_date)->format('d M, Y') : $return->created_at->format('d M, Y') }}
                        </div>
                    </div>
                    <a href="{{ route('order.history', ['status' => 'return']) }}" class="btn-back-link">
                        <i class="fa-solid fa-arrow-left"></i> Kembali ke Riwayat Retur
                    </a>
                </div>

                <!-- Return Status Banner -->
                <div class="return-status-banner status-{{ $returnStatusClass }}">
                    <div class="banner-icon status-{{ $returnStatusClass }}">
                        @if ($returnStatusClass === 'new')
                            <i class="fa-solid fa-clock"></i>
                        @elseif($returnStatusClass === 'processed')
                            <i class="fa-solid fa-spinner"></i>
                        @elseif($returnStatusClass === 'accepted')
                            <i class="fa-solid fa-check"></i>
                        @elseif($returnStatusClass === 'rejected')
                            <i class="fa-solid fa-xmark"></i>
                        @elseif($returnStatusClass === 'done')
                            <i class="fa-solid fa-circle-check"></i>
                        @else
                            <i class="fa-solid fa-rotate-left"></i>
                        @endif
                    </div>
                    <div class="banner-text">
                        <div class="banner-title">{{ $bannerInfo['title'] }}</div>
                        <div class="banner-desc">{{ $bannerInfo['desc'] }}</div>
                    </div>
                </div>

                <!-- Info Cards -->
                <div class="info-cards-grid">
                    <!-- Return Info -->
                    <div class="info-card">
                        <div class="info-card-title">Informasi Retur</div>
                        <div class="info-row">
                            <span class="info-label">Status</span>
                            <span class="info-value">
                                <span
                                    style="
                                font-size: 12px;
                                font-weight: 600;
                                padding: 3px 12px;
                                border-radius: 50px;
                                @if ($returnStatusClass === 'new') background: #fff5eb; color: #ff8a00;
                                @elseif($returnStatusClass === 'processed') background: #eaf7fb; color: #2196f3;
                                @elseif($returnStatusClass === 'accepted') background: #edf8ee; color: #00b207;
                                @elseif($returnStatusClass === 'rejected') background: #fdf0ea; color: #ea4b48;
                                @elseif($returnStatusClass === 'done') background: #edf8ee; color: #00b207; @endif
                            ">{{ $return->status_label }}</span>
                            </span>
                        </div>
                        <div class="info-row">
                            <span class="info-label">Tanggal Retur</span>
                            <span
                                class="info-value">{{ $return->return_date ? \Carbon\Carbon::parse($return->return_date)->format('d M, Y') : '-' }}</span>
                        </div>
                        <div class="info-row">
                            <span class="info-label">Produk</span>
                            <span class="info-value">{{ $return->product_name }}</span>
                        </div>
                        <div style="margin-top: 12px;">
                            <span class="info-label" style="font-size: 13px;">Alasan:</span>
                            <div class="return-reason-box">{{ match ($return->reason) { "Doesn't match the picture" => 'Tidak sesuai dengan foto', 'Disabled' => 'Produk rusak', 'Wrong product' => 'Produk salah', 'Others' => 'Lainnya', default => $return->reason } }}</div>
                        </div>
                        @if($return->admin_notes)
                            <div style="margin-top: 14px; padding: 12px; background: #f0fdf4; border: 1px solid #bbf7d0; border-radius: 8px;">
                                <div style="font-size: 12.5px; font-weight: 600; color: #166534; display: flex; align-items: center; gap: 6px; margin-bottom: 4px;">
                                    <i class="fa-solid fa-store"></i>
                                    <span>Tanggapan / Catatan Toko:</span>
                                </div>
                                <div style="font-size: 13px; color: #1f2937; line-height: 1.45;">
                                    {{ $return->admin_notes }}
                                </div>
                            </div>
                        @endif
                    </div>

                    <!-- Order Info -->
                    <div class="info-card">
                        <div class="info-card-title">Informasi Pesanan</div>
                        @if ($order)
                            <div class="info-row">
                                <span class="info-label">ID Pesanan</span>
                                <span class="info-value" style="font-weight: 600;">{{ $order->order_number }}</span>
                            </div>
                            <div class="info-row">
                                <span class="info-label">Tanggal Pesanan</span>
                                <span class="info-value">{{ $order->created_at->format('d M, Y') }}</span>
                            </div>
                            <div class="info-row">
                                <span class="info-label">Pelanggan</span>
                                <span class="info-value">{{ $order->customer_name }}</span>
                            </div>
                            <div class="info-row">
                                <span class="info-label">Status Pesanan</span>
                                <span class="info-value highlight">{{ $order->status_label }}</span>
                            </div>
                            <div class="info-row">
                                <span class="info-label">Total</span>
                                <span class="info-value" style="font-weight: 700; color: #00b207;">Rp.
                                    {{ number_format($order->total, 0, ',', '.') }}</span>
                            </div>
                            <div style="margin-top: 12px;">
                                <a href="{{ route('order.detail', $order->id) }}"
                                    style="color: #00b207; font-size: 13px; font-weight: 600; text-decoration: none;">
                                    <i class="fa-solid fa-arrow-up-right-from-square" style="margin-right: 4px;"></i>Lihat Detail Pesanan
                                </a>
                            </div>
                        @else
                            <div style="color: #999; font-size: 14px; padding: 20px 0; text-align: center;">
                                <i class="fa-solid fa-circle-info"
                                    style="font-size: 20px; display: block; margin-bottom: 8px;"></i>
                                Data pesanan tidak tersedia
                            </div>
                        @endif
                    </div>
                </div>

                <!-- Products in this order -->
                @if ($order && count($items) > 0)
                    <div class="products-section">
                        <div class="products-section-header">Produk dalam Pesanan</div>
                        @foreach ($items as $item)
                            <div class="product-item">
                                <div class="product-thumb">
                                    <img src="{{ $item['img'] }}" alt="{{ $item['name'] }}">
                                </div>
                                <div class="product-info">
                                    <div class="product-name">{{ $item['name'] }}</div>
                                    @if($item['custom_text'] !== null && $item['custom_text'] !== '')
                                        <div class="product-price-qty">Tulisan: "{{ $item['custom_text'] }}"</div>
                                    @endif
                                    <div class="product-price-qty">Rp. {{ number_format($item['price'], 0, ',', '.') }} ×
                                        {{ $item['qty'] }}</div>
                                </div>
                                <div class="product-subtotal">Rp. {{ number_format($item['subtotal'], 0, ',', '.') }}
                                </div>
                            </div>
                        @endforeach
                        <div class="total-row">
                            <span class="total-label">Total</span>
                            <span class="total-value">Rp. {{ number_format($order->total, 0, ',', '.') }}</span>
                        </div>
                    </div>
                @endif

                <!-- Return Timeline -->
                <div class="timeline-section">
                    <div class="timeline-title">Progres Retur</div>
                    <div class="timeline-list">
                        <div class="timeline-item">
                            <div class="timeline-dot active"></div>
                            <div class="timeline-label">Retur Diajukan</div>
                            <div class="timeline-date">
                                {{ $return->return_date ? \Carbon\Carbon::parse($return->return_date)->format('d M, Y') : $return->created_at->format('d M, Y') }}
                            </div>
                        </div>

                        <div class="timeline-item">
                            <div
                                class="timeline-dot {{ in_array($returnStatusClass, ['processed', 'accepted', 'done']) ? 'active' : (in_array($returnStatusClass, ['rejected']) ? 'danger' : '') }}">
                            </div>
                            <div class="timeline-label">
                                @if ($returnStatusClass === 'rejected')
                                    Retur Ditinjau — Ditolak
                                @elseif(in_array($returnStatusClass, ['processed', 'accepted', 'done']))
                                    Retur Ditinjau
                                @else
                                    Sedang Ditinjau
                                @endif
                            </div>
                            <div class="timeline-date">
                                @if (in_array($returnStatusClass, ['processed', 'accepted', 'rejected', 'done']))
                                    {{ $return->updated_at->format('d M, Y') }}
                                @else
                                    Menunggu
                                @endif
                            </div>
                        </div>

                        @if ($returnStatusClass !== 'rejected')
                            <div class="timeline-item">
                                <div
                                    class="timeline-dot {{ in_array($returnStatusClass, ['accepted', 'done']) ? 'active' : '' }}">
                                </div>
                                <div class="timeline-label">Retur Diterima</div>
                                <div class="timeline-date">
                                    @if (in_array($returnStatusClass, ['accepted', 'done']))
                                        {{ $return->updated_at->format('d M, Y') }}
                                    @else
                                        Pending
                                    @endif
                                </div>
                            </div>

                            <div class="timeline-item">
                                <div class="timeline-dot {{ $returnStatusClass === 'done' ? 'active' : '' }}"></div>
                                <div class="timeline-label">Retur Selesai</div>
                                <div class="timeline-date">
                                    @if ($returnStatusClass === 'done')
                                        {{ $return->updated_at->format('d M, Y') }}
                                    @else
                                        Pending
                                    @endif
                                </div>
                            </div>
                        @endif
                    </div>
                </div>

            </div>

        </div>
    </div>


@endsection
