@extends('tata-letak.pelanggan')

@section('title', $product->product_name . ' - Zyh Corner')

@section('meta')
    @php
        $ogRawPhoto = $product->photo_1 ?: ($product->photo_2 ?: ($product->photo_3 ?: $product->photo_4));
        $ogPhoto = $ogRawPhoto ? asset('storage/' . ltrim($ogRawPhoto, '/')) : asset('image/logo.jpg');
        $ogUrl = route('product.detail', $product->product_id) . (request()->query('custom') == 1 ? '?custom=1' : '');
        $ogDesc = Str::limit(strip_tags((string) ($product->description ?? 'Pesan kue & pastry Zyh Corner')), 150);
    @endphp
    <meta property="og:type" content="product">
    <meta property="og:title" content="{{ $product->product_name }} - {{ $storeSettings['store_name'] ?? 'Zyh Corner' }}">
    <meta property="og:description" content="{{ $ogDesc }}">
    <meta property="og:image" content="{{ $ogPhoto }}">
    <meta property="og:image:secure_url" content="{{ $ogPhoto }}">
    <meta property="og:url" content="{{ $ogUrl }}">
@endsection

@section('breadcrumb')
    @if (request()->query('custom') == 1)
        <a href="{{ route('custom-products') }}">Produk Kustom</a>
    @else
        <a href="{{ route('shop') }}">Katalog Produk</a>
    @endif
    <i class="fa-solid fa-chevron-right" style="font-size: 10px; color: #999;"></i>
    @if (request()->query('custom') == 1)
        <a href="{{ route('custom-products') }}">{{ $product->category->category_name ?? 'Produk' }}</a>
    @else
        <a href="{{ route('shop') }}">{{ $product->category->category_name ?? 'Produk' }}</a>
    @endif
    <i class="fa-solid fa-chevron-right" style="font-size: 10px; color: #999;"></i>
    <span style="color: #00b207;">{{ Str::limit($product->product_name, 30) }}</span>
@endsection

@section('content')


    <div class="detail-container">
        @if (isset($unpaidOrder) && $unpaidOrder)
            <div class="product-payment-warning-banner" style="background: linear-gradient(135deg, #fdf0ea, #fbe5db); border-left: 5px solid #ea4b48; border-radius: 8px; padding: 15px 20px; margin-bottom: 25px; display: flex; align-items: center; justify-content: space-between; gap: 15px; box-shadow: 0 4px 6px rgba(0,0,0,0.05); flex-wrap: wrap;">
                <div style="display: flex; align-items: center; gap: 12px; min-width: 280px; flex: 1;">
                    <i class="fa-solid fa-circle-exclamation" style="font-size: 24px; color: #ea4b48; animation: heartBeat 2.5s infinite;"></i>
                    <div>
                        <h4 style="margin: 0; font-size: 15px; color: #721c24; font-weight: 700;">Pesanan Belum Dibayar</h4>
                        <p style="margin: 3px 0 0 0; font-size: 13px; color: #721c24;">Anda sudah memesan produk ini sebelumnya (ID Pesanan: <strong>{{ $unpaidOrder->order_number }}</strong>). Selesaikan pembayaran agar pesanan tidak otomatis dibatalkan.</p>
                    </div>
                </div>
                <div style="display: flex; align-items: center; gap: 15px; flex-shrink: 0;">
                    <div style="text-align: right;">
                        <span style="font-size: 11px; text-transform: uppercase; letter-spacing: 0.5px; color: #721c24; font-weight: 600; display: block; margin-bottom: 2px;">Sisa Waktu</span>
                        <span id="productPaymentCountdown" style="font-size: 18px; font-weight: 800; color: #ea4b48; font-family: monospace; background: rgba(255,255,255,0.7); padding: 4px 8px; border-radius: 4px; border: 1px solid rgba(0,0,0,0.05); display: inline-block;">00:00:00</span>
                    </div>
                    <a href="{{ route('order.detail', $unpaidOrder->id) }}" class="btn-pay-now-banner" style="background-color: #00b207; color: white; border: none; border-radius: 6px; padding: 10px 18px; font-size: 13px; font-weight: 600; cursor: pointer; transition: 0.3s; text-decoration: none; display: inline-flex; align-items: center; gap: 6px; box-shadow: 0 2px 4px rgba(0, 178, 7, 0.2);">
                        <i class="fa-solid fa-credit-card"></i> Bayar Sekarang
                    </a>
                </div>
            </div>
            <style>
                @keyframes heartBeat {
                    0% { transform: scale(1); }
                    14% { transform: scale(1.1); }
                    28% { transform: scale(1); }
                    42% { transform: scale(1.1); }
                    70% { transform: scale(1); }
                }
                .btn-pay-now-banner:hover {
                    background-color: #008f05 !important;
                    box-shadow: 0 4px 8px rgba(0, 178, 7, 0.4) !important;
                }
            </style>
        @endif

        {{-- PRODUCT MAIN --}}
        <div class="product-main">

            {{-- Gallery --}}
            @php
                $photos = array_filter([
                    $product->photo_1 ? asset('storage/' . $product->photo_1) : null,
                    $product->photo_2 ? asset('storage/' . $product->photo_2) : null,
                    $product->photo_3 ? asset('storage/' . $product->photo_3) : null,
                    $product->photo_4 ? asset('storage/' . $product->photo_4) : null,
                ]);
                if (empty($photos) && $product->photo_1) {
                    $photos = [asset('storage/' . $product->photo_1)];
                }
            @endphp
            <div class="gallery-wrapper">
                @if (count($photos) > 1)
                    <div class="gallery-thumbs" id="thumbsContainer">
                        @foreach ($photos as $i => $photo)
                            <div class="gallery-thumb {{ $i === array_key_first($photos) ? 'active' : '' }}"
                                onclick="switchImage('{{ $photo }}', this)">
                                <img src="{{ $photo }}" alt="Foto {{ $loop->iteration }}">
                            </div>
                        @endforeach
                    </div>
                @endif
                <div class="gallery-main">
                    @if ($product->product_type === 'kustom' || request()->query('custom') == 1)
                        <div class="gallery-badge custom">Pesan Dahulu</div>
                    @elseif ($product->stock == 0)
                        <div class="gallery-badge out">Stok Habis</div>
                    @elseif ($product->stock <= 3)
                        <div class="gallery-badge warning">Sisa {{ $product->stock }} Unit</div>
                    @else
                        <div class="gallery-badge green">Tersedia</div>
                    @endif
                    <img id="mainProductImage" src="{{ reset($photos) }}" alt="{{ $product->product_name }}">
                </div>
            </div>

            {{-- Info --}}
            <div class="product-info-panel">
                <div class="pi-eyebrow-row">
                    <div class="pi-category">{{ $product->category->category_name ?? 'Produk' }}</div>
                    @if ($product->is_signature)
                        <span class="signature-badge eyebrow-signature detail-signature-badge">
                            <i class="fa-solid fa-crown"></i> Signature Zyh Corner
                        </span>
                    @endif
                </div>
                <h1 class="pi-name">{{ $product->product_name }}</h1>

                <div class="pi-price-block">
                    @if ($product->has_discount)
                        <span class="pi-price">Rp. {{ number_format($product->discounted_price, 0, ',', '.') }}</span>
                        <span class="pi-old-price">Rp. {{ number_format($product->price, 0, ',', '.') }}</span>
                        <span class="pi-discount">{{ $product->discount_badge }}</span>
                    @else
                        <span class="pi-price">Rp. {{ number_format($product->price, 0, ',', '.') }}</span>
                    @endif
                </div>

                <hr class="pi-divider">

                <p class="pi-desc">
                    {{ $product->description ?? 'Tidak ada deskripsi tersedia untuk produk ini.' }}
                </p>

                <div class="pi-info-row"><strong>Kategori</strong><span>:
                        {{ $product->category->category_name ?? '-' }}</span></div>
                @if ($product->expiry_date)
                    <div class="pi-info-row"><strong>Kedaluwarsa</strong><span>:
                            {{ \Carbon\Carbon::parse($product->expiry_date)->format('d M Y') }}</span></div>
                @endif
                <div class="pi-info-row"><strong>SKU</strong><span>:
                        ZYH-{{ str_pad($product->product_id, 4, '0', STR_PAD_LEFT) }}</span></div>
                <div class="pi-info-row"><strong>Stok</strong><span>:
                        @if ($product->product_type === 'kustom' || request()->query('custom') == 1)
                            <span class="pi-stock custom">Dibuat Sesuai Pesanan</span>
                        @elseif ($product->stock <= 0)
                            <span class="pi-stock out">Stok Habis</span>
                        @elseif ($product->stock <= 3)
                            <span class="pi-stock low">Sisa {{ $product->stock }} unit lagi (Segera Habis!)</span>
                        @else
                            <span class="pi-stock in">Tersedia: {{ $product->stock }} unit</span>
                        @endif
                    </span></div>
                @if ($product->allows_custom_text)
                    <div style="background: #f0fdf4; border: 1px solid #bbf7d0; border-radius: 8px; padding: 12px 14px; margin: 15px 0; font-size: 12.5px; color: #166534; line-height: 1.45;">
                        <div style="font-weight: 600; font-size: 13px; color: #15803d; display: flex; align-items: center; gap: 6px; margin-bottom: 4px;">
                            <i class="fa-solid fa-pen-nib" style="color: #00b207;"></i> Bisa Tambah Tulisan di Atas Kue
                        </div>
                        <div style="font-size: 11.5px; color: #475569;">
                            <span style="color: #b45309; font-weight: 600;">Catatan Ketentuan:</span> Tidak menerima permintaan ucapan <em>Selamat Ulang Tahun (HBD/Ultah)</em>, <em>Barakallah Fii Umrik</em>, <em>Anniversary (Anniv)</em>, serta <strong>angka</strong> dalam bentuk apa pun. Tulisan ucapan diisi saat Checkout.
                        </div>
                    </div>
                @endif

                <div class="pi-actions {{ $product->stock <= 0 && $product->product_type !== 'kustom' && request()->query('custom') != 1 ? 'is-out-of-stock' : '' }}">
                    @if (request()->query('custom') == 1 || $product->product_type === 'kustom')
                        <div class="qty-box">
                            <button type="button" class="qty-btn" onclick="changeQty(-1)"><i class="fa-solid fa-minus"></i></button>
                            <input class="qty-input" type="text" value="1" id="qtyInput" min="1" max="{{ $product->stock > 0 ? $product->stock : 999 }}" oninput="changeQty(0)">
                            <button type="button" class="qty-btn" onclick="changeQty(1)"><i class="fa-solid fa-plus"></i></button>
                        </div>
                        <div class="pi-btn-group">
                            <button class="btn-buy btn-buy-wa" onclick="buyCustomNow()" style="background-color: #25d366 !important;">
                                <i class="fa-brands fa-whatsapp"></i>
                                <span>Pesan via WhatsApp</span>
                            </button>
                        </div>
                        <div id="qtyStockWarning" class="qty-stock-warning" style="display: none;">
                            <i class="fa-solid fa-circle-exclamation" style="margin-right: 3px;"></i> Maksimal stok tercapai (tersisa {{ $product->stock }} unit)
                        </div>
                    @elseif ($product->stock > 0)
                        <div class="qty-box">
                            <button type="button" class="qty-btn" onclick="changeQty(-1)"><i class="fa-solid fa-minus"></i></button>
                            <input class="qty-input" type="text" value="1" id="qtyInput" min="1" max="{{ $product->stock }}" oninput="changeQty(0)">
                            <button type="button" class="qty-btn" onclick="changeQty(1)"><i class="fa-solid fa-plus"></i></button>
                        </div>
                        <div class="pi-btn-group">
                            <button type="button" class="btn-cart-detail" onclick="addToCartFromDetail()" title="Tambah ke Keranjang" aria-label="Tambah ke keranjang">
                                <i class="fa-solid fa-cart-shopping"></i>
                            </button>
                            <button class="btn-buy" onclick="buyNow()">
                                <i class="fa-solid fa-bag-shopping"></i>
                                <span>Beli Sekarang</span>
                            </button>
                        </div>
                        <div id="qtyStockWarning" class="qty-stock-warning" style="display: none;">
                            <i class="fa-solid fa-circle-exclamation" style="margin-right: 3px;"></i> Maksimal stok tercapai (tersisa {{ $product->stock }} unit)
                        </div>
                    @else
                        <div class="qty-box" style="opacity: 0.5; pointer-events: none; background-color: #f5f5f5;">
                            <button class="qty-btn" disabled><i class="fa-solid fa-minus"></i></button>
                            <input class="qty-input" type="text" value="0" id="qtyInput" disabled style="background-color: #f5f5f5;">
                            <button class="qty-btn" disabled><i class="fa-solid fa-plus"></i></button>
                        </div>
                        <div class="pi-btn-group">
                            <button type="button" class="btn-cart-detail disabled" disabled title="Stok Habis" aria-label="Stok habis">
                                <i class="fa-solid fa-cart-shopping"></i>
                            </button>
                            <button class="btn-buy disabled" disabled style="background-color: #e6e6e6 !important; color: #999999 !important; cursor: not-allowed;">
                                <i class="fa-solid fa-ban"></i> Stok Habis
                            </button>
                        </div>
                    @endif
            </div>
        </div>
    </div>

    {{-- TABS --}}
        <div class="tabs-section">
            <div class="tab-nav">
                <button class="tab-btn active" onclick="switchTab('desc', this)">Deskripsi</button>
                <button class="tab-btn" onclick="switchTab('spec', this)">Spesifikasi</button>
            </div>

            <div id="tab-desc" class="tab-content active">
                <div class="desc-text">
                    <p>{{ $product->description ?? 'Tidak ada deskripsi tersedia untuk produk ini.' }}</p>
                </div>
            </div>

            <div id="tab-spec" class="tab-content">
                <table class="spec-table">
                    <tr>
                        <td>Nama Produk</td>
                        <td>{{ $product->product_name }}</td>
                    </tr>
                    <tr>
                        <td>Kategori</td>
                        <td>{{ $product->category->category_name ?? '-' }}</td>
                    </tr>
                    <tr>
                        <td>Harga</td>
                        <td>Rp. {{ number_format($product->price, 0, ',', '.') }}</td>
                    </tr>
                    <tr>
                        <td>Ketersediaan Stok</td>
                        <td>
                            @if ($product->product_type === 'kustom' || request()->query('custom') == 1)
                                <span class="spec-stock-badge custom">Dibuat Sesuai Pesanan</span>
                            @elseif ($product->stock <= 0)
                                <span class="spec-stock-badge out">Habis (Sedang Diproduksi Ulang)</span>
                            @elseif ($product->stock <= 3)
                                <span class="spec-stock-badge low">Sisa {{ $product->stock }} unit (Segera Habis)</span>
                            @else
                                <span class="spec-stock-badge in">{{ $product->stock }} unit (Siap Kirim)</span>
                            @endif
                        </td>
                    </tr>
                    @if ($product->expiry_date)
                        <tr>
                            <td>Tanggal Kedaluwarsa</td>
                            <td>{{ \Carbon\Carbon::parse($product->expiry_date)->format('d M Y') }}</td>
                        </tr>
                    @endif
                    <tr>
                        <td>SKU</td>
                        <td>ZYH-{{ str_pad($product->product_id, 4, '0', STR_PAD_LEFT) }}</td>
                    </tr>
                </table>
            </div>


        </div>

        {{-- RELATED PRODUCTS --}}
        @if ($relatedProducts->count() > 0)
            <div style="margin-top: 50px;">
                <div class="section-header">
                    <h2>Produk Terkait</h2>
                    <a href="{{ request()->query('custom') == 1 ? route('custom-products') : route('shop') }}" class="view-all-link">
                        Lihat Semua <i class="fa-solid fa-arrow-right"></i>
                    </a>
                </div>
                <div class="product-grid related-grid">
                    @foreach ($relatedProducts as $rp)
                        @php
                            $isCustomRelated = $rp->isCustomProduct() || request()->query('custom') == 1;
                            $isOutOfStockRelated = !$isCustomRelated && $rp->stock <= 0;
                            $rpHasPriceRange = $isCustomRelated && $rp->max_price && $rp->max_price > $rp->price;
                        @endphp
                        <div class="product-card {{ $isOutOfStockRelated ? 'is-out-of-stock' : '' }} {{ $rp->is_signature ? 'is-signature' : '' }}" style="cursor: pointer;"
                            onclick="window.location.href='{{ route('product.detail', $rp->product_id) }}{{ $isCustomRelated ? '?custom=1' : '' }}'">
                            <div class="product-image">
                                @if ($rp->has_discount)
                                    <div class="sale-badge">{{ $rp->discount_badge }}</div>
                                @elseif ($isOutOfStockRelated)
                                    <div class="sale-badge out-of-stock">Habis</div>
                                @endif

                                <div class="product-actions">
                                    <div class="action-btn" title="Pratinjau Produk" onclick="event.stopPropagation(); openProductModal(this)"
                                        data-id="{{ $rp->product_id }}" data-name="{{ $rp->product_name }}"
                                        data-price="{{ $rp->discounted_price }}"
                                        data-old-price="{{ $rp->has_discount ? 'Rp. ' . number_format($rp->price, 0, ',', '.') : '' }}"
                                        data-discount-badge="{{ $rp->discount_badge ?? '' }}"
                                        data-desc="{{ $rp->description }}"
                                        data-cat="{{ $rp->category->category_name ?? 'Tanpa Kategori' }}"
                                        data-sale="{{ $rp->has_discount ? '1' : '0' }}" data-stock="{{ $rp->stock }}"
                                        data-is-signature="{{ $rp->is_signature ? '1' : '0' }}"
                                        data-expired="{{ $rp->expiry_date ? \Carbon\Carbon::parse($rp->expiry_date)->format('d M Y') : '' }}"
                                        @if($isCustomRelated) data-custom="1" @endif
                                        data-f1="{{ $rp->photo_1 ? asset('storage/' . $rp->photo_1) : '' }}"
                                        data-f2="{{ $rp->photo_2 ? asset('storage/' . $rp->photo_2) : '' }}"
                                        data-f3="{{ $rp->photo_3 ? asset('storage/' . $rp->photo_3) : '' }}"
                                        data-f4="{{ $rp->photo_4 ? asset('storage/' . $rp->photo_4) : '' }}">
                                        <i class="fa-regular fa-eye"></i>
                                    </div>
                                </div>

                                <a href="{{ route('product.detail', $rp->product_id) }}{{ $isCustomRelated ? '?custom=1' : '' }}" style="display:block;" onclick="event.stopPropagation();">
                                    @if ($rp->photo_1)
                                        <img src="{{ asset('storage/' . $rp->photo_1) }}" alt="{{ $rp->product_name }}">
                                    @endif
                                </a>
                            </div>
                            <div class="product-info">
                                @if ($rp->is_signature || $isOutOfStockRelated)
                                    <div class="product-meta-eyebrow mb-1">
                                        @if ($rp->is_signature)
                                            <span class="signature-badge eyebrow-signature"><i class="fa-solid fa-crown"></i> Signature</span>
                                        @endif
                                        @if ($isOutOfStockRelated)
                                            <span class="stock-status-inline">Habis</span>
                                        @endif
                                    </div>
                                @endif
                                <a href="{{ route('product.detail', $rp->product_id) }}{{ $isCustomRelated ? '?custom=1' : '' }}"
                                    class="product-name" onclick="event.stopPropagation();">{{ $rp->product_name }}</a>
                                <div class="product-price {{ $rpHasPriceRange ? 'is-price-range' : '' }}">
                                    @if ($rpHasPriceRange)
                                        <span class="price-now">Rp. {{ number_format($rp->price, 0, ',', '.') }}</span>
                                        <span class="price-range-sep">-</span>
                                        <span class="price-now price-max">Rp. {{ number_format($rp->max_price, 0, ',', '.') }}</span>
                                    @elseif ($rp->has_discount)
                                        <span class="price-now">Rp. {{ number_format($rp->discounted_price, 0, ',', '.') }}</span>
                                        <span class="old">Rp. {{ number_format($rp->price, 0, ',', '.') }}</span>
                                    @else
                                        <span class="price-now">Rp. {{ number_format($rp->price, 0, ',', '.') }}</span>
                                    @endif
                                </div>

                                @if ($isCustomRelated)
                                    @php
                                        $storeName = $storeSettings['store_name'] ?? 'Zyh Corner';
                                        $rpDetailUrl = route('product.detail', $rp->product_id) . '?custom=1';
                                        $rpMessage = urlencode("Halo " . $storeName . ", saya tertarik untuk memesan Custom Product: " . $rp->product_name . " (Harga: Rp. " . number_format($rp->has_discount ? $rp->discounted_price : $rp->price, 0, ',', '.') . ").\nLink produk: " . $rpDetailUrl . "\nMohon info lebih lanjut.");
                                        $rpWaUrl = "https://wa.me/" . ($storeSettings['wa_number'] ?? \App\Models\PengaturanToko::getWaNumber()) . "?text=" . $rpMessage;
                                    @endphp
                                    <a href="{{ $rpWaUrl }}" target="_blank" class="cart-btn" style="background-color: #25d366; color: white;" title="Pesan via WhatsApp" onclick="event.stopPropagation();">
                                        <i class="fa-brands fa-whatsapp"></i>
                                    </a>
                                @else
                                    @if ($rp->stock > 0)
                                        <div class="cart-btn" title="Lihat Pratinjau & Pesan"
                                            onclick="event.stopPropagation(); openProductModal(this);"
                                            data-id="{{ $rp->product_id }}" data-name="{{ $rp->product_name }}"
                                            data-price="{{ $rp->discounted_price }}"
                                            data-old-price="{{ $rp->has_discount ? 'Rp. ' . number_format($rp->price, 0, ',', '.') : '' }}"
                                            data-discount-badge="{{ $rp->discount_badge ?? '' }}"
                                            data-desc="{{ $rp->description }}"
                                            data-cat="{{ $rp->category->category_name ?? 'Tanpa Kategori' }}"
                                            data-sale="{{ $rp->has_discount ? '1' : '0' }}" data-stock="{{ $rp->stock }}"
                                            data-is-signature="{{ $rp->is_signature ? '1' : '0' }}"
                                            data-expired="{{ $rp->expiry_date ? \Carbon\Carbon::parse($rp->expiry_date)->format('d M Y') : '' }}"
                                            data-f1="{{ $rp->photo_1 ? asset('storage/' . $rp->photo_1) : '' }}"
                                            data-f2="{{ $rp->photo_2 ? asset('storage/' . $rp->photo_2) : '' }}"
                                            data-f3="{{ $rp->photo_3 ? asset('storage/' . $rp->photo_3) : '' }}"
                                            data-f4="{{ $rp->photo_4 ? asset('storage/' . $rp->photo_4) : '' }}">
                                            <i class="fa-solid fa-bag-shopping"></i>
                                        </div>
                                    @else
                                        <div class="cart-btn disabled" title="Stok Habis" onclick="event.stopPropagation();">
                                            <i class="fa-solid fa-ban"></i>
                                        </div>
                                    @endif
                                @endif
                            </div>
                        </div>
                    @endforeach
                </div>
            </div>
        @endif

    </div>

    <script>
        window.detailConfig = {
            productId: @json((string) $product->product_id),
            productName: @json($product->product_name),
            productPrice: {{ (float) ($product->has_discount ? $product->discounted_price : $product->price) }},
            productStock: {{ (int) $product->stock }},
            bisaCustomTeks: {{ $product->allows_custom_text ? 'true' : 'false' }},
            productImg: @json(reset($photos) ?: asset('image/logo_circle.png')),
            productUrl: @json(route('product.detail', $product->product_id) . '?custom=1'),
            checkoutRoute: @json(route('checkout')),
            cartRoute: @json(route('userChart')),
            loginRoute: @json(route('login'))
        };
        @if (isset($unpaidOrder) && $unpaidOrder)
        (function() {
            const expiryTime = {{ $unpaidOrder->created_at->addHours(24)->timestamp }} * 1000;
            const timerElement = document.getElementById('productPaymentCountdown');

            function updateTimer() {
                const now = new Date().getTime();
                const distance = expiryTime - now;

                if (distance <= 0) {
                    if (timerElement) {
                        timerElement.innerHTML = "00:00:00";
                        timerElement.style.color = "#ea4b48";
                    }
                    clearInterval(timerInterval);
                    setTimeout(() => {
                        window.location.reload();
                    }, 2000);
                    return;
                }

                const hours = Math.floor(distance / (1000 * 60 * 60));
                const minutes = Math.floor((distance % (1000 * 60 * 60)) / (1000 * 60));
                const seconds = Math.floor((distance % (1000 * 60)) / 1000);

                const formattedHours = String(hours).padStart(2, '0');
                const formattedMinutes = String(minutes).padStart(2, '0');
                const formattedSeconds = String(seconds).padStart(2, '0');

                if (timerElement) {
                    timerElement.innerHTML = `${formattedHours}:${formattedMinutes}:${formattedSeconds}`;
                }
            }

            updateTimer();
            const timerInterval = setInterval(updateTimer, 1000);
        })();
        @endif
    </script>
@endsection
