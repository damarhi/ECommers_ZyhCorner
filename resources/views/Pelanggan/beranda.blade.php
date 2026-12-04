@extends('tata-letak.pelanggan')

@section('title', 'Beranda - Zyh Corner')

@section('styles')
    <link rel="stylesheet" href="{{ asset('css/beranda.css') }}?v={{ file_exists(public_path('css/beranda.css')) ? filemtime(public_path('css/beranda.css')) : time() }}">
    <link rel="stylesheet" href="{{ asset('css/bagian-beranda.css') }}?v={{ file_exists(public_path('css/bagian-beranda.css')) ? filemtime(public_path('css/bagian-beranda.css')) : time() }}">
@endsection

@section('content')
    <div class="home-container">

        <!-- Hero Section / Dynamic Banner Slider -->
        <div class="hero-slider-wrapper position-relative overflow-hidden mb-5" style="border-radius: 24px;">
            <div class="hero-slides-container">
                @forelse($heroBanners as $index => $banner)
                    @php
                        $subtitle = $banner->subtitle;
                        $badgeText = 'Zyh Corner';
                        $calloutPrefix = null;
                        $calloutHighlight = null;
                        $descText = null;

                        if ($subtitle) {
                            if (str_contains($subtitle, '-')) {
                                $parts = explode('-', $subtitle, 2);
                                $badgeText = trim($parts[0]);
                                $calloutCandidate = trim($parts[1]);
                            } else {
                                $calloutCandidate = trim($subtitle);
                            }

                            if (preg_match('/^(.*?)(\d+%\s*OFF|\d+%\s*diskon|potongan\s*\d+%|diskon\s*\d+%.*|\d+%.*)$/i', $calloutCandidate, $matches)) {
                                $calloutPrefix = trim($matches[1]) ?: null;
                                $calloutHighlight = preg_replace('/(\d+%)\s*OFF$/i', 'Diskon $1', trim($matches[2]));
                                $descText = 'Dipanggang segar setiap pagi dengan bahan alami pilihan terbaik untuk momen spesial Anda.';
                            } else {
                                $descText = $calloutCandidate;
                            }
                        }
                    @endphp
                    <div class="hero-slide-item {{ $loop->first ? 'active' : '' }}" data-slide="{{ $index }}">
                        <div class="hero-section">
                            <div class="hero-image hero-showcase-bg">
                                <div class="hero-image-frame">
                                    @if ($banner->banner_image && Storage::disk('public')->exists($banner->banner_image))
                                        <img src="{{ asset('storage/' . $banner->banner_image) }}" alt="{{ $banner->banner_title }}">
                                    @else
                                        <img src="{{ asset('storage/banners/JMrYmKE9l5JHfJWWfbf5k0zNjjGZQZzNDKVWsG9N.png') }}" alt="{{ $banner->banner_title }}">
                                    @endif
                                </div>
                            </div>
                            <div class="hero-text hero-content">
                                <span class="hero-badge-pill">
                                    <i class="fa-solid fa-sparkles text-success"></i> {{ $badgeText }}
                                </span>
                                <h1>{{ $banner->banner_title }}</h1>
                                @if($calloutHighlight)
                                    <div class="hero-sale-callout">
                                        @if($calloutPrefix)
                                            <span>{{ $calloutPrefix }}</span>
                                        @endif
                                        <span class="hero-sale-highlight">{{ $calloutHighlight }}</span>
                                    </div>
                                @endif
                                @if($descText)
                                    <p class="desc">{{ $descText }}</p>
                                @endif
                                <a href="{{ $banner->link_url ? url($banner->link_url) : route('shop') }}" class="hero-btn">
                                    Belanja Sekarang <i class="fa-solid fa-arrow-right"></i>
                                </a>
                            </div>
                        </div>
                    </div>
                @empty
                    <div class="hero-slide-item active" data-slide="0">
                        <div class="hero-section">
                            <div class="hero-image hero-showcase-bg">
                                <div class="hero-image-frame">
                                    <img src="{{ asset('storage/banners/JMrYmKE9l5JHfJWWfbf5k0zNjjGZQZzNDKVWsG9N.png') }}" alt="Pastri Zyh Corner">
                                </div>
                            </div>
                            <div class="hero-text hero-content">
                                <span class="hero-badge-pill"><i class="fa-solid fa-sparkles text-success"></i> Zyh Corner</span>
                                <h1>Kue dan Hidangan Penutup Segar</h1>
                                <p class="desc">Nikmati aneka pilihan pastry dan cake segar kualitas terbaik dari Zyh Corner setiap hari.</p>
                                <a href="{{ route('shop') }}" class="hero-btn">Belanja Sekarang <i class="fa-solid fa-arrow-right"></i></a>
                            </div>
                        </div>
                    </div>
                @endforelse
            </div>

            @if($heroBanners->count() > 1)
                <!-- Navigation Arrows -->
                <button class="hero-slider-arrow hero-slider-prev" aria-label="Banner sebelumnya">
                    <i class="fa-solid fa-chevron-left"></i>
                </button>
                <button class="hero-slider-arrow hero-slider-next" aria-label="Banner berikutnya">
                    <i class="fa-solid fa-chevron-right"></i>
                </button>

                <!-- Indicator Dots -->
                <div class="hero-slider-dots">
                    @foreach($heroBanners as $index => $b)
                        <span class="hero-dot {{ $loop->first ? 'active' : '' }}" data-slide-to="{{ $index }}"></span>
                    @endforeach
                </div>
            @endif
        </div>

        <!-- Informasi Tambahan (Value Propositions / Features Bar) -->
        <div class="features-bar">
            <div class="feature-item">
                <div class="feature-icon-wrapper">
                    <i class="fa-solid fa-truck-fast"></i>
                </div>
                <div class="feature-content">
                    <h4>Gratis Ongkir</h4>
                    <p>Gratis ongkir untuk semua pesanan Anda</p>
                </div>
            </div>
            <div class="feature-item">
                <div class="feature-icon-wrapper">
                    <i class="fa-solid fa-headset"></i>
                </div>
                <div class="feature-content">
                    <h4>Layanan Pelanggan 24 Jam</h4>
                    <p>Hubungi kami kapan saja</p>
                </div>
            </div>
            <div class="feature-item">
                <div class="feature-icon-wrapper">
                    <i class="fa-solid fa-shield-halved"></i>
                </div>
                <div class="feature-content">
                    <h4>Pembayaran Aman</h4>
                    <p>Transaksi Anda terlindungi</p>
                </div>
            </div>
            <div class="feature-item">
                <div class="feature-icon-wrapper">
                    <i class="fa-solid fa-box-open"></i>
                </div>
                <div class="feature-content">
                    <h4>Dipanggang Setiap Hari</h4>
                    <p>Kesegaran terjamin</p>
                </div>
            </div>
        </div>

        <!-- Featured Products -->
        <div class="section-title">
            Produk Unggulan
            <div class="title-line">
                <span></span><span></span><span></span>
            </div>
        </div>

        <div class="product-grid">
            @forelse ($featuredProducts as $product)
                <div class="product-card {{ $product->stock == 0 ? 'is-out-of-stock' : '' }} {{ $product->is_signature ? 'is-signature' : '' }} scroll-reveal" style="--reveal-delay: {{ $loop->index * 0.06 }}s; cursor: pointer;"
                    onclick="window.location.href='{{ route('product.detail', $product->product_id) }}'">
                    <div class="product-image">
                        @if ($product->has_discount)
                            <div class="sale-badge">{{ $product->discount_badge }}</div>
                        @endif
                        <div class="product-actions">
                            <div class="action-btn" title="Pratinjau Produk" onclick="event.stopPropagation(); openProductModal(this)"
                                data-id="{{ $product->product_id }}" data-name="{{ $product->product_name }}"
                                data-price="{{ $product->discounted_price }}"
                                data-old-price="{{ $product->has_discount ? 'Rp. ' . number_format($product->price, 0, ',', '.') : '' }}"
                                data-discount-badge="{{ $product->discount_badge ?? '' }}"
                                data-desc="{{ $product->description }}"
                                data-cat="{{ $product->category->category_name ?? 'Tanpa Kategori' }}"
                                data-sale="{{ $product->has_discount ? '1' : '0' }}" data-stock="{{ $product->stock }}"
                                data-is-signature="{{ $product->is_signature ? '1' : '0' }}"
                                data-expired="{{ $product->expiry_date ? \Carbon\Carbon::parse($product->expiry_date)->format('d M Y') : '' }}"
                                data-f1="{{ $product->photo_1 ? asset('storage/' . $product->photo_1) : '' }}"
                                data-f2="{{ $product->photo_2 ? asset('storage/' . $product->photo_2) : '' }}"
                                data-f3="{{ $product->photo_3 ? asset('storage/' . $product->photo_3) : '' }}"
                                data-f4="{{ $product->photo_4 ? asset('storage/' . $product->photo_4) : '' }}">
                                <i class="fa-regular fa-eye"></i>
                            </div>
                        </div>
                        <a href="{{ route('product.detail', $product->product_id) }}" style="display:block;" onclick="event.stopPropagation();">
                            @if ($product->photo_1)
                                <img src="{{ asset('storage/' . $product->photo_1) }}" alt="{{ $product->product_name }}">
                            @endif
                        </a>
                    </div>
                    <div class="product-info">
                        @if ($product->is_signature)
                            <div class="product-meta-eyebrow">
                                <span class="signature-badge eyebrow-signature"><i class="fa-solid fa-crown"></i> Signature</span>
                            </div>
                        @endif
                        <a href="{{ route('product.detail', $product->product_id) }}"
                            class="product-name" onclick="event.stopPropagation();">{{ $product->product_name }}</a>
                        <div class="product-price d-flex align-items-center justify-content-between">
                            <div class="price-stack">
                                @if ($product->has_discount)
                                    <span class="price-now">Rp. {{ number_format($product->discounted_price, 0, ',', '.') }}</span>
                                    <span class="old">Rp. {{ number_format($product->price, 0, ',', '.') }}</span>
                                @else
                                    <span class="price-now">Rp. {{ number_format($product->price, 0, ',', '.') }}</span>
                                @endif
                            </div>
                            @if ($product->stock == 0)
                                <span class="stock-status-inline">Habis</span>
                            @endif
                        </div>
                        @if ($product->stock > 0)
                            <div class="cart-btn" title="Lihat Pratinjau & Pesan"
                                onclick="event.stopPropagation(); openProductModal(this);"
                                data-id="{{ $product->product_id }}" data-name="{{ $product->product_name }}"
                                data-price="{{ $product->discounted_price }}"
                                data-old-price="{{ $product->has_discount ? 'Rp. ' . number_format($product->price, 0, ',', '.') : '' }}"
                                data-discount-badge="{{ $product->discount_badge ?? '' }}"
                                data-desc="{{ $product->description }}"
                                data-cat="{{ $product->category->category_name ?? 'Tanpa Kategori' }}"
                                data-sale="{{ $product->has_discount ? '1' : '0' }}" data-stock="{{ $product->stock }}"
                                data-is-signature="{{ $product->is_signature ? '1' : '0' }}"
                                data-expired="{{ $product->expiry_date ? \Carbon\Carbon::parse($product->expiry_date)->format('d M Y') : '' }}"
                                data-f1="{{ $product->photo_1 ? asset('storage/' . $product->photo_1) : '' }}"
                                data-f2="{{ $product->photo_2 ? asset('storage/' . $product->photo_2) : '' }}"
                                data-f3="{{ $product->photo_3 ? asset('storage/' . $product->photo_3) : '' }}"
                                data-f4="{{ $product->photo_4 ? asset('storage/' . $product->photo_4) : '' }}">
                                <i class="fa-solid fa-bag-shopping"></i>
                            </div>
                        @else
                            <div class="cart-btn disabled" title="Stok Habis" onclick="event.stopPropagation();">
                                <i class="fa-solid fa-ban"></i>
                            </div>
                        @endif
                    </div>
                </div>
            @empty
                <div style="grid-column: 1 / -1; text-align: center; padding: 40px; color: #666;">
                    Belum ada produk unggulan yang tersedia saat ini.
                </div>
            @endforelse
        </div>

        <!-- 4 Columns Section -->
        <div class="four-cols">

            <!-- 1. Hot Deals -->
            <div>
                <h3 class="col-title">Penawaran Spesial</h3>
                <div class="small-product-list">
                    @forelse ($hotDeals as $product)
                        <div class="small-product-card {{ $product->stock == 0 ? 'is-out-of-stock' : '' }} {{ $product->is_signature ? 'is-signature' : '' }} scroll-reveal" style="--reveal-delay: {{ $loop->index * 0.05 }}s;"
                            onclick="window.location.href='{{ route('product.detail', $product->product_id) }}'">
                            <div class="sp-image">
                                @if ($product->photo_1)
                                    <img src="{{ asset('storage/' . $product->photo_1) }}" alt="{{ $product->product_name }}">
                                @endif
                            </div>
                            <div class="sp-info">
                                @if ($product->is_signature || $product->has_discount)
                                    <div class="product-meta-eyebrow">
                                        @if ($product->is_signature)
                                            <span class="signature-badge eyebrow-signature"><i class="fa-solid fa-crown"></i> Signature</span>
                                        @endif
                                        @if ($product->has_discount)
                                            <span class="eyebrow-discount">{{ $product->discount_badge }}</span>
                                        @endif
                                    </div>
                                @endif
                                <div class="sp-name">{{ $product->product_name }}</div>

                                <div class="sp-bottom-row">
                                    <div class="sp-price-box">
                                        @if ($product->has_discount)
                                            <span class="sp-price-current">Rp. {{ number_format($product->discounted_price, 0, ',', '.') }}</span>
                                            <span class="sp-price-old">Rp. {{ number_format($product->price, 0, ',', '.') }}</span>
                                        @else
                                            <span class="sp-price-current">Rp. {{ number_format($product->price, 0, ',', '.') }}</span>
                                        @endif
                                        @if ($product->stock == 0)
                                            <div class="mt-1"><span class="stock-status-inline">Habis</span></div>
                                        @endif
                                    </div>
                                    <div class="sp-actions">
                                        <button type="button" class="sp-action-btn" title="Pratinjau Produk"
                                            onclick="event.stopPropagation(); openProductModal(this)"
                                            data-id="{{ $product->product_id }}" data-name="{{ $product->product_name }}"
                                            data-price="{{ $product->discounted_price }}"
                                            data-old-price="{{ $product->has_discount ? 'Rp. ' . number_format($product->price, 0, ',', '.') : '' }}"
                                            data-discount-badge="{{ $product->discount_badge ?? '' }}"
                                            data-desc="{{ $product->description }}"
                                            data-cat="{{ $product->category->category_name ?? 'Tanpa Kategori' }}"
                                            data-sale="{{ $product->has_discount ? '1' : '0' }}" data-stock="{{ $product->stock }}"
                                            data-is-signature="{{ $product->is_signature ? '1' : '0' }}"
                                            data-expired="{{ $product->expiry_date ? \Carbon\Carbon::parse($product->expiry_date)->format('d M Y') : '' }}"
                                            data-f1="{{ $product->photo_1 ? asset('storage/' . $product->photo_1) : '' }}"
                                            data-f2="{{ $product->photo_2 ? asset('storage/' . $product->photo_2) : '' }}"
                                            data-f3="{{ $product->photo_3 ? asset('storage/' . $product->photo_3) : '' }}"
                                            data-f4="{{ $product->photo_4 ? asset('storage/' . $product->photo_4) : '' }}">
                                            <i class="fa-regular fa-eye" style="font-size: 11px;"></i>
                                        </button>
                                        @if ($product->stock > 0)
                                            <button type="button" class="sp-action-btn" title="Lihat Pratinjau & Pesan"
                                                onclick="event.stopPropagation(); openProductModal(this);"
                                                data-id="{{ $product->product_id }}" data-name="{{ $product->product_name }}"
                                                data-price="{{ $product->discounted_price }}"
                                                data-old-price="{{ $product->has_discount ? 'Rp. ' . number_format($product->price, 0, ',', '.') : '' }}"
                                                data-discount-badge="{{ $product->discount_badge ?? '' }}"
                                                data-desc="{{ $product->description }}"
                                                data-cat="{{ $product->category->category_name ?? 'Tanpa Kategori' }}"
                                                data-sale="{{ $product->has_discount ? '1' : '0' }}" data-stock="{{ $product->stock }}"
                                                data-is-signature="{{ $product->is_signature ? '1' : '0' }}"
                                                data-expired="{{ $product->expiry_date ? \Carbon\Carbon::parse($product->expiry_date)->format('d M Y') : '' }}"
                                                data-f1="{{ $product->photo_1 ? asset('storage/' . $product->photo_1) : '' }}"
                                                data-f2="{{ $product->photo_2 ? asset('storage/' . $product->photo_2) : '' }}"
                                                data-f3="{{ $product->photo_3 ? asset('storage/' . $product->photo_3) : '' }}"
                                                data-f4="{{ $product->photo_4 ? asset('storage/' . $product->photo_4) : '' }}">
                                                <i class="fa-solid fa-bag-shopping" style="font-size: 11px;"></i>
                                            </button>
                                        @else
                                            <button type="button" class="sp-action-btn" title="Stok Habis" disabled style="opacity: 0.5; cursor: not-allowed;" onclick="event.stopPropagation();">
                                                <i class="fa-solid fa-ban" style="font-size: 11px;"></i>
                                            </button>
                                        @endif
                                    </div>
                                </div>
                            </div>
                        </div>
                    @empty
                        <div style="padding: 15px; color: #777; font-size: 13px;">Belum ada penawaran spesial.</div>
                    @endforelse
                </div>
            </div>

            <!-- 2. Best Seller -->
            <div>
                <h3 class="col-title">Terlaris</h3>
                <div class="small-product-list">
                    @forelse ($bestSellers as $product)
                        <div class="small-product-card {{ $product->stock == 0 ? 'is-out-of-stock' : '' }} {{ $product->is_signature ? 'is-signature' : '' }} scroll-reveal" style="--reveal-delay: {{ $loop->index * 0.05 }}s;"
                            onclick="window.location.href='{{ route('product.detail', $product->product_id) }}'">
                            <div class="sp-image">
                                @if ($product->photo_1)
                                    <img src="{{ asset('storage/' . $product->photo_1) }}" alt="{{ $product->product_name }}">
                                @endif
                            </div>
                            <div class="sp-info">
                                @if ($product->is_signature || $product->has_discount)
                                    <div class="product-meta-eyebrow">
                                        @if ($product->is_signature)
                                            <span class="signature-badge eyebrow-signature"><i class="fa-solid fa-crown"></i> Signature</span>
                                        @endif
                                        @if ($product->has_discount)
                                            <span class="eyebrow-discount">{{ $product->discount_badge }}</span>
                                        @endif
                                    </div>
                                @endif
                                <div class="sp-name">{{ $product->product_name }}</div>

                                <div class="sp-bottom-row">
                                    <div class="sp-price-box">
                                        @if ($product->has_discount)
                                            <span class="sp-price-current">Rp. {{ number_format($product->discounted_price, 0, ',', '.') }}</span>
                                            <span class="sp-price-old">Rp. {{ number_format($product->price, 0, ',', '.') }}</span>
                                        @else
                                            <span class="sp-price-current">Rp. {{ number_format($product->price, 0, ',', '.') }}</span>
                                        @endif
                                        @if ($product->stock == 0)
                                            <div class="mt-1"><span class="stock-status-inline">Habis</span></div>
                                        @endif
                                    </div>
                                    <div class="sp-actions">
                                        <button type="button" class="sp-action-btn" title="Pratinjau Produk"
                                            onclick="event.stopPropagation(); openProductModal(this)"
                                            data-id="{{ $product->product_id }}" data-name="{{ $product->product_name }}"
                                            data-price="{{ $product->discounted_price }}"
                                            data-old-price="{{ $product->has_discount ? 'Rp. ' . number_format($product->price, 0, ',', '.') : '' }}"
                                            data-discount-badge="{{ $product->discount_badge ?? '' }}"
                                            data-desc="{{ $product->description }}"
                                            data-cat="{{ $product->category->category_name ?? 'Tanpa Kategori' }}"
                                            data-sale="{{ $product->has_discount ? '1' : '0' }}" data-stock="{{ $product->stock }}"
                                            data-is-signature="{{ $product->is_signature ? '1' : '0' }}"
                                            data-expired="{{ $product->expiry_date ? \Carbon\Carbon::parse($product->expiry_date)->format('d M Y') : '' }}"
                                            data-f1="{{ $product->photo_1 ? asset('storage/' . $product->photo_1) : '' }}"
                                            data-f2="{{ $product->photo_2 ? asset('storage/' . $product->photo_2) : '' }}"
                                            data-f3="{{ $product->photo_3 ? asset('storage/' . $product->photo_3) : '' }}"
                                            data-f4="{{ $product->photo_4 ? asset('storage/' . $product->photo_4) : '' }}">
                                            <i class="fa-regular fa-eye" style="font-size: 11px;"></i>
                                        </button>
                                        @if ($product->stock > 0)
                                            <button type="button" class="sp-action-btn" title="Lihat Pratinjau & Pesan"
                                                onclick="event.stopPropagation(); openProductModal(this);"
                                                data-id="{{ $product->product_id }}" data-name="{{ $product->product_name }}"
                                                data-price="{{ $product->discounted_price }}"
                                                data-old-price="{{ $product->has_discount ? 'Rp. ' . number_format($product->price, 0, ',', '.') : '' }}"
                                                data-discount-badge="{{ $product->discount_badge ?? '' }}"
                                                data-desc="{{ $product->description }}"
                                                data-cat="{{ $product->category->category_name ?? 'Tanpa Kategori' }}"
                                                data-sale="{{ $product->has_discount ? '1' : '0' }}" data-stock="{{ $product->stock }}"
                                                data-is-signature="{{ $product->is_signature ? '1' : '0' }}"
                                                data-expired="{{ $product->expiry_date ? \Carbon\Carbon::parse($product->expiry_date)->format('d M Y') : '' }}"
                                                data-f1="{{ $product->photo_1 ? asset('storage/' . $product->photo_1) : '' }}"
                                                data-f2="{{ $product->photo_2 ? asset('storage/' . $product->photo_2) : '' }}"
                                                data-f3="{{ $product->photo_3 ? asset('storage/' . $product->photo_3) : '' }}"
                                                data-f4="{{ $product->photo_4 ? asset('storage/' . $product->photo_4) : '' }}">
                                                <i class="fa-solid fa-bag-shopping" style="font-size: 11px;"></i>
                                            </button>
                                        @else
                                            <button type="button" class="sp-action-btn" title="Stok Habis" disabled style="opacity: 0.5; cursor: not-allowed;" onclick="event.stopPropagation();">
                                                <i class="fa-solid fa-ban" style="font-size: 11px;"></i>
                                            </button>
                                        @endif
                                    </div>
                                </div>
                            </div>
                        </div>
                    @empty
                        <div style="padding: 15px; color: #777; font-size: 13px;">Belum ada produk terlaris.</div>
                    @endforelse
                </div>
            </div>

            <!-- 3. Zyh Signatures -->
            <div>
                <h3 class="col-title">Signature Zyh Corner</h3>
                <div class="small-product-list">
                    @forelse (($signatureProducts ?? $topRated) as $product)
                        <div class="small-product-card {{ $product->stock == 0 ? 'is-out-of-stock' : '' }} {{ $product->is_signature ? 'is-signature' : '' }} scroll-reveal" style="--reveal-delay: {{ $loop->index * 0.05 }}s;"
                            onclick="window.location.href='{{ route('product.detail', $product->product_id) }}'">
                            <div class="sp-image">
                                @if ($product->photo_1)
                                    <img src="{{ asset('storage/' . $product->photo_1) }}" alt="{{ $product->product_name }}">
                                @endif
                            </div>
                            <div class="sp-info">
                                @if ($product->is_signature || $product->has_discount)
                                    <div class="product-meta-eyebrow">
                                        @if ($product->is_signature)
                                            <span class="signature-badge eyebrow-signature"><i class="fa-solid fa-crown"></i> Signature</span>
                                        @endif
                                        @if ($product->has_discount)
                                            <span class="eyebrow-discount">{{ $product->discount_badge }}</span>
                                        @endif
                                    </div>
                                @endif
                                <div class="sp-name">{{ $product->product_name }}</div>

                                <div class="sp-bottom-row">
                                    <div class="sp-price-box">
                                        @if ($product->has_discount)
                                            <span class="sp-price-current">Rp. {{ number_format($product->discounted_price, 0, ',', '.') }}</span>
                                            <span class="sp-price-old">Rp. {{ number_format($product->price, 0, ',', '.') }}</span>
                                        @else
                                            <span class="sp-price-current">Rp. {{ number_format($product->price, 0, ',', '.') }}</span>
                                        @endif
                                        @if ($product->stock == 0)
                                            <div class="mt-1"><span class="stock-status-inline">Habis</span></div>
                                        @endif
                                    </div>
                                    <div class="sp-actions">
                                        <button type="button" class="sp-action-btn" title="Pratinjau Produk"
                                            onclick="event.stopPropagation(); openProductModal(this)"
                                            data-id="{{ $product->product_id }}" data-name="{{ $product->product_name }}"
                                            data-price="{{ $product->discounted_price }}"
                                            data-old-price="{{ $product->has_discount ? 'Rp. ' . number_format($product->price, 0, ',', '.') : '' }}"
                                            data-discount-badge="{{ $product->discount_badge ?? '' }}"
                                            data-desc="{{ $product->description }}"
                                            data-cat="{{ $product->category->category_name ?? 'Tanpa Kategori' }}"
                                            data-sale="{{ $product->has_discount ? '1' : '0' }}" data-stock="{{ $product->stock }}"
                                            data-is-signature="{{ $product->is_signature ? '1' : '0' }}"
                                            data-expired="{{ $product->expiry_date ? \Carbon\Carbon::parse($product->expiry_date)->format('d M Y') : '' }}"
                                            data-f1="{{ $product->photo_1 ? asset('storage/' . $product->photo_1) : '' }}"
                                            data-f2="{{ $product->photo_2 ? asset('storage/' . $product->photo_2) : '' }}"
                                            data-f3="{{ $product->photo_3 ? asset('storage/' . $product->photo_3) : '' }}"
                                            data-f4="{{ $product->photo_4 ? asset('storage/' . $product->photo_4) : '' }}">
                                            <i class="fa-regular fa-eye" style="font-size: 11px;"></i>
                                        </button>
                                        @if ($product->stock > 0)
                                            <button type="button" class="sp-action-btn" title="Lihat Pratinjau & Pesan"
                                                onclick="event.stopPropagation(); openProductModal(this);"
                                                data-id="{{ $product->product_id }}" data-name="{{ $product->product_name }}"
                                                data-price="{{ $product->discounted_price }}"
                                                data-old-price="{{ $product->has_discount ? 'Rp. ' . number_format($product->price, 0, ',', '.') : '' }}"
                                                data-discount-badge="{{ $product->discount_badge ?? '' }}"
                                                data-desc="{{ $product->description }}"
                                                data-cat="{{ $product->category->category_name ?? 'Tanpa Kategori' }}"
                                                data-sale="{{ $product->has_discount ? '1' : '0' }}" data-stock="{{ $product->stock }}"
                                                data-is-signature="{{ $product->is_signature ? '1' : '0' }}"
                                                data-expired="{{ $product->expiry_date ? \Carbon\Carbon::parse($product->expiry_date)->format('d M Y') : '' }}"
                                                data-f1="{{ $product->photo_1 ? asset('storage/' . $product->photo_1) : '' }}"
                                                data-f2="{{ $product->photo_2 ? asset('storage/' . $product->photo_2) : '' }}"
                                                data-f3="{{ $product->photo_3 ? asset('storage/' . $product->photo_3) : '' }}"
                                                data-f4="{{ $product->photo_4 ? asset('storage/' . $product->photo_4) : '' }}">
                                                <i class="fa-solid fa-bag-shopping" style="font-size: 11px;"></i>
                                            </button>
                                        @else
                                            <button type="button" class="sp-action-btn" title="Stok Habis" disabled style="opacity: 0.5; cursor: not-allowed;" onclick="event.stopPropagation();">
                                                <i class="fa-solid fa-ban" style="font-size: 11px;"></i>
                                            </button>
                                        @endif
                                    </div>
                                </div>
                            </div>
                        </div>
                    @empty
                        <div style="padding: 15px; color: #777; font-size: 13px;">Belum ada produk signature.</div>
                    @endforelse
                </div>
            </div>
            <!-- 4. Promotional Banner (Ecobazar Figma Replica) -->
            <div>
                @php
                    $promoSub = 'PROMO MUSIM PANAS';
                    $promoTitle = 'DISKON 75%';
                    if (isset($popupBanner) && $popupBanner) {
                        if (!empty($popupBanner->banner_title)) {
                            if (preg_match('/(.*?)\s*(\d+%\s*OFF)/i', $popupBanner->banner_title, $matches)) {
                                $promoSub = strtoupper(trim($matches[1])) ?: 'PROMO MUSIM PANAS';
                                $promoTitle = strtoupper(preg_replace('/(\d+%)\s*OFF$/i', 'Diskon $1', trim($matches[2])));
                            } elseif (preg_match('/(\d+%\s*OFF)/i', $popupBanner->banner_title, $matches)) {
                                $promoTitle = strtoupper(preg_replace('/(\d+%)\s*OFF$/i', 'Diskon $1', trim($matches[1])));
                                $promoSub = strtoupper($popupBanner->subtitle ?? 'PROMO MUSIM PANAS');
                            } else {
                                $promoTitle = $popupBanner->banner_title;
                                $promoSub = strtoupper($popupBanner->subtitle ?? 'PROMO SPESIAL');
                            }
                        } elseif (!empty($popupBanner->subtitle)) {
                            $promoSub = strtoupper($popupBanner->subtitle);
                        }
                    }
                @endphp
                <div class="promo-banner-figma">
                    <!-- Layer 1: Background Edge-to-Edge Imagery Area -->
                    <div class="promo-figma-image-wrap">
                        @if(isset($popupBanner) && $popupBanner && $popupBanner->banner_image && Storage::disk('public')->exists($popupBanner->banner_image))
                            <img src="{{ asset('storage/' . $popupBanner->banner_image) }}" alt="{{ $popupBanner->banner_title ?? 'Promo Musim Panas' }}" class="promo-figma-img">
                        @else
                            <img src="{{ asset('storage/banners/SZFG52k6XY9FraW8KrM9ZT1zpBSrurmlFdXxV2NI.png') }}" alt="Promo Musim Panas" class="promo-figma-img">
                        @endif
                    </div>

                    <!-- Layer 3: Top Content Area (Badge, Title, Tagline, CTA Button) -->
                    <div class="promo-figma-header">
                        <span class="promo-figma-badge-pill">
                            <i class="fa-solid fa-sparkles"></i> {{ $promoSub }}
                        </span>
                        <h2 class="promo-figma-title">{{ $promoTitle }}</h2>
                        <p class="promo-figma-tagline">Aneka Pastri dan Kue Pilihan</p>
                        <a href="{{ isset($popupBanner) && $popupBanner && $popupBanner->link_url ? $popupBanner->link_url : route('shop') }}" class="promo-figma-btn">
                            Belanja Sekarang <i class="fa-solid fa-arrow-right"></i>
                        </a>
                    </div>

                    <!-- Layer 3: Floating Tag at Bottom -->
                    <div class="promo-floating-tag">
                        <i class="fa-regular fa-clock"></i> Penawaran Terbatas
                    </div>
                </div>
            </div>
        </div>

        <!-- Top Category -->
        <div class="section-title">
            Kategori Pilihan
            <div class="title-line">
                <span></span><span></span><span></span>
            </div>
        </div>

        <div class="category-grid">
            @forelse ($categories as $category)
                <div class="category-card scroll-reveal" style="--reveal-delay: {{ $loop->index * 0.05 }}s;" onclick="window.location.href='{{ route('shop', ['category' => $category->category_id]) }}'">
                    <div class="cat-icon">
                        @if ($category->category_image && Storage::disk('public')->exists($category->category_image))
                            <img src="{{ asset('storage/' . $category->category_image) }}" alt="{{ $category->category_name }}">
                        @else
                            <i class="fa-solid fa-cake-candles" style="font-size: 38px; color: #00b207;"></i>
                        @endif
                    </div>
                    <div class="cat-name">{{ $category->category_name }}</div>
                    <div class="cat-count">{{ $category->products_count }} Produk</div>
                </div>
            @empty
                <div style="grid-column: 1 / -1; text-align: center; padding: 25px; color: #777;">
                    Belum ada kategori produk tersedia.
                </div>
            @endforelse
        </div>

        <!-- Newest Products -->
        <div class="section-header">
            <div class="section-title-left" style="margin-bottom: 0;">
                Produk Terbaru
                <div class="title-line" style="justify-content: flex-start;">
                    <span></span><span></span><span></span>
                </div>
            </div>
            <a href="{{ route('shop') }}" class="view-all">Lihat Semua <i class="fa-solid fa-arrow-right"></i></a>
        </div>

        <div class="product-grid">
            @forelse ($newestProducts as $product)
                <div class="product-card {{ $product->stock == 0 ? 'is-out-of-stock' : '' }} {{ $product->is_signature ? 'is-signature' : '' }} scroll-reveal" style="--reveal-delay: {{ $loop->index * 0.06 }}s; cursor: pointer;"
                    onclick="window.location.href='{{ route('product.detail', $product->product_id) }}'">
                    <div class="product-image">
                        @if ($product->has_discount)
                            <div class="sale-badge">{{ $product->discount_badge }}</div>
                        @endif
                        <div class="product-actions">
                            <div class="action-btn" title="Pratinjau Produk" onclick="event.stopPropagation(); openProductModal(this)"
                                data-id="{{ $product->product_id }}" data-name="{{ $product->product_name }}"
                                data-price="{{ $product->discounted_price }}"
                                data-old-price="{{ $product->has_discount ? 'Rp. ' . number_format($product->price, 0, ',', '.') : '' }}"
                                data-discount-badge="{{ $product->discount_badge ?? '' }}"
                                data-desc="{{ $product->description }}"
                                data-cat="{{ $product->category->category_name ?? 'Tanpa Kategori' }}"
                                data-sale="{{ $product->has_discount ? '1' : '0' }}" data-stock="{{ $product->stock }}"
                                data-is-signature="{{ $product->is_signature ? '1' : '0' }}"
                                data-expired="{{ $product->expiry_date ? \Carbon\Carbon::parse($product->expiry_date)->format('d M Y') : '' }}"
                                data-f1="{{ $product->photo_1 ? asset('storage/' . $product->photo_1) : '' }}"
                                data-f2="{{ $product->photo_2 ? asset('storage/' . $product->photo_2) : '' }}"
                                data-f3="{{ $product->photo_3 ? asset('storage/' . $product->photo_3) : '' }}"
                                data-f4="{{ $product->photo_4 ? asset('storage/' . $product->photo_4) : '' }}">
                                <i class="fa-regular fa-eye"></i>
                            </div>
                        </div>
                        <a href="{{ route('product.detail', $product->product_id) }}" style="display:block;" onclick="event.stopPropagation();">
                            @if ($product->photo_1)
                                <img src="{{ asset('storage/' . $product->photo_1) }}" alt="{{ $product->product_name }}">
                            @endif
                        </a>
                    </div>
                    <div class="product-info">
                        @if ($product->is_signature)
                            <div class="product-meta-eyebrow">
                                <span class="signature-badge eyebrow-signature"><i class="fa-solid fa-crown"></i> Signature</span>
                            </div>
                        @endif
                        <a href="{{ route('product.detail', $product->product_id) }}"
                            class="product-name" onclick="event.stopPropagation();">{{ $product->product_name }}</a>
                        <div class="product-price d-flex align-items-center justify-content-between">
                            <div class="price-stack">
                                @if ($product->has_discount)
                                    <span class="price-now">Rp. {{ number_format($product->discounted_price, 0, ',', '.') }}</span>
                                    <span class="old">Rp. {{ number_format($product->price, 0, ',', '.') }}</span>
                                @else
                                    <span class="price-now">Rp. {{ number_format($product->price, 0, ',', '.') }}</span>
                                @endif
                            </div>
                            @if ($product->stock == 0)
                                <span class="stock-status-inline">Habis</span>
                            @endif
                        </div>

                        @if ($product->stock > 0)
                            <div class="cart-btn" title="Lihat Pratinjau & Pesan"
                                onclick="event.stopPropagation(); openProductModal(this);"
                                data-id="{{ $product->product_id }}" data-name="{{ $product->product_name }}"
                                data-price="{{ $product->discounted_price }}"
                                data-old-price="{{ $product->has_discount ? 'Rp. ' . number_format($product->price, 0, ',', '.') : '' }}"
                                data-discount-badge="{{ $product->discount_badge ?? '' }}"
                                data-desc="{{ $product->description }}"
                                data-cat="{{ $product->category->category_name ?? 'Tanpa Kategori' }}"
                                data-sale="{{ $product->has_discount ? '1' : '0' }}" data-stock="{{ $product->stock }}"
                                data-is-signature="{{ $product->is_signature ? '1' : '0' }}"
                                data-expired="{{ $product->expiry_date ? \Carbon\Carbon::parse($product->expiry_date)->format('d M Y') : '' }}"
                                data-f1="{{ $product->photo_1 ? asset('storage/' . $product->photo_1) : '' }}"
                                data-f2="{{ $product->photo_2 ? asset('storage/' . $product->photo_2) : '' }}"
                                data-f3="{{ $product->photo_3 ? asset('storage/' . $product->photo_3) : '' }}"
                                data-f4="{{ $product->photo_4 ? asset('storage/' . $product->photo_4) : '' }}">
                                <i class="fa-solid fa-bag-shopping"></i>
                            </div>
                        @else
                            <div class="cart-btn disabled" title="Stok Habis" onclick="event.stopPropagation();">
                                <i class="fa-solid fa-ban"></i>
                            </div>
                        @endif
                    </div>
                </div>
            @empty
                <div style="grid-column: 1 / -1; text-align: center; padding: 40px; color: #666;">
                    Belum ada produk terbaru saat ini.
                </div>
            @endforelse
        </div>

    </div>
@endsection

@section('scripts')
    <script src="{{ asset('js/beranda.js') }}?v={{ file_exists(public_path('js/beranda.js')) ? filemtime(public_path('js/beranda.js')) : time() }}"></script>
@endsection
