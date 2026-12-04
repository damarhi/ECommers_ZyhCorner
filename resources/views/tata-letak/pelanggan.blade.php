<!DOCTYPE html>
<html lang="id">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>@yield('title', 'Zyh Corner')</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Poppins:wght@300;400;500;600;700&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <link rel="stylesheet"
        href="{{ asset('css/pelanggan.css') }}?v={{ file_exists(public_path('css/pelanggan.css')) ? filemtime(public_path('css/pelanggan.css')) : time() }}">
    <link rel="shortcut icon" href="{{ asset('image/logo_circle.png') }}" type="image/png" />
    <!-- GSAP & SweetAlert2 -->
    <script src="https://cdnjs.cloudflare.com/ajax/libs/gsap/3.12.5/gsap.min.js"></script>
    <script src="https://cdn.jsdelivr.net/npm/sweetalert2@11"></script>
    @yield('styles')
    @vite(['resources/css/halaman-pelanggan.css', 'resources/js/halaman-pelanggan.js'])
    <style>
        .search-bar {
            overflow: visible !important;
            position: relative !important;
        }
        .search-input-wrapper {
            display: flex;
            align-items: center;
            border: 1px solid var(--border-color, #e6e6e6);
            border-radius: 4px;
            overflow: hidden;
            width: 100%;
            background: #ffffff;
        }
        .search-suggestions-dropdown {
            position: absolute !important;
            top: calc(100% + 6px) !important;
            left: 0 !important;
            right: 0 !important;
            width: 100% !important;
            background: #ffffff !important;
            border: 1px solid #e2e8f0 !important;
            border-radius: 10px !important;
            box-shadow: 0 12px 30px rgba(0, 0, 0, 0.15) !important;
            z-index: 9999 !important;
            overflow: hidden !important;
        }
        .search-suggestion-item:hover {
            background-color: #f0fdf4 !important;
        }
        .search-suggestion-footer:hover {
            background-color: #e6f7ec !important;
        }
    </style>
    <script>
        window.storePhone = @json((string) ($storeSettings['wa_number'] ?? \App\Models\PengaturanToko::getWaNumber()));
        window.storeName = @json($storeSettings['store_name'] ?? 'Zyh Corner');
    </script>
</head>

<body>

    <!-- Header -->
    <header>
        <div class="container top-header">
            <div class="logo">
                <button class="mobile-menu-btn" onclick="toggleMobileMenu(true)" aria-label="Buka Menu Navigasi">
                    <i class="fa-solid fa-bars"></i>
                </button>
                <img src="{{ asset('image/logo.jpg') }}" alt="Logo Zyh Corner"
                    style="width: 40px; height: 40px; object-fit: cover; border-radius: 50%;">
                <div class="logo-text">{{ $storeSettings['store_name'] ?? 'Zyh Corner' }}</div>
            </div>

            <form id="headerSearchForm" action="{{ request()->routeIs('custom-products') ? route('custom-products') : route('shop') }}" method="GET" class="search-bar" style="margin: 0; position: relative; overflow: visible !important;">
                <div class="search-input-wrapper">
                    <span style="padding-left: 15px; color: #999;"><i class="fa-solid fa-magnifying-glass"></i></span>
                    <input type="text" name="search" id="headerSearchInput" autocomplete="off" placeholder="Cari produk..." value="{{ request('search') }}" style="flex: 1; padding: 10px 15px; border: none; outline: none; background: transparent;">
                    <button type="submit" style="background-color: #00b207; color: white; border: none; padding: 11px 25px; font-weight: 500; cursor: pointer;">Cari</button>
                </div>
                <div id="headerSearchSuggestions" class="search-suggestions-dropdown" style="display: none;"></div>
            </form>

            <div class="header-actions">
                <div class="cart-info" style="cursor: pointer;" onclick="toggleCart(true)">
                    <div class="cart-icon-wrapper">
                        <i class="fa-solid fa-bag-shopping action-icon"></i>
                        <span class="cart-badge" id="cartBadge">0</span>
                    </div>
                    <div class="cart-text">
                        <span>Keranjang belanja:</span>
                        <span id="cartSubtotalHeader">Rp. 0</span>
                    </div>
                </div>
                <div class="profile-dropdown-wrapper" id="profileDropdownWrapper">
                    <div id="profileDropdownBtn"
                        style="color: inherit; cursor: pointer; display: flex; align-items: center;">
                        @auth
                            <img src="{{ Auth::user()->avatar ? asset(Auth::user()->avatar) : asset('image/default-avatar.svg') }}" 
                                 alt="Foto profil" 
                                 style="width: 36px; height: 36px; border-radius: 50%; object-fit: cover; border: 1.5px solid #00b207;">
                        @else
                            <i class="fa-regular fa-user action-icon"></i>
                        @endauth
                    </div>
                    <div class="profile-dropdown-menu" id="profileDropdownMenu">
                        @auth
                            <div class="profile-dropdown-item profile-dropdown-name">{{ Auth::user()->name ?? 'Pengguna' }}
                            </div>
                            @if(Auth::user()->role === 'admin')
                                <a href="{{ url('/admin/dashboard') }}" class="profile-dropdown-item"><i class="fa-solid fa-gauge-high me-1"></i> Dashboard Admin</a>
                            @elseif(Auth::user()->role === 'kasir')
                                <a href="{{ route('orders.index') }}" class="profile-dropdown-item"><i class="fa-solid fa-cash-register me-1"></i> Kelola Pesanan</a>
                            @else
                                <a href="{{ route('dashboard') }}" class="profile-dropdown-item {{ request()->routeIs('dashboard') ? 'active' : '' }}"><i class="fa-solid fa-table-cells-large profile-dropdown-icon"></i> Dashboard</a>
                                <a href="{{ route('order.history') }}" class="profile-dropdown-item profile-dropdown-mobile-only {{ request()->routeIs('order.history', 'order.detail', 'order.return') ? 'active' : '' }}"><i class="fa-solid fa-clock-rotate-left profile-dropdown-icon"></i> Riwayat Pesanan</a>
                                <a href="{{ route('userChart') }}" class="profile-dropdown-item profile-dropdown-mobile-only {{ request()->routeIs('userChart') ? 'active' : '' }}"><i class="fa-solid fa-bag-shopping profile-dropdown-icon"></i> Keranjang Belanja</a>
                                <a href="{{ route('settings') }}" class="profile-dropdown-item profile-dropdown-mobile-only {{ request()->routeIs('settings') ? 'active' : '' }}"><i class="fa-solid fa-gear profile-dropdown-icon"></i> Pengaturan</a>
                            @endif
                            <form id="logoutForm" action="{{ route('logout') }}" method="POST" style="margin: 0;">
                                @csrf
                                <button type="button" onclick="confirmLogout()" class="profile-dropdown-item"
                                    style="width: 100%; text-align: left; background: none; border: none; font-family: inherit; cursor: pointer;"><i class="fa-solid fa-right-from-bracket profile-dropdown-icon"></i> Keluar</button>
                            </form>
                        @else
                            <a href="{{ route('login') }}" class="profile-dropdown-item">Masuk</a>
                            <a href="#" class="profile-dropdown-item">Pengaturan</a>
                        @endauth
                    </div>
                </div>
            </div>
        </div>

    </header>

    <nav class="navigation">
        <div class="container nav-container">
            <div class="nav-links">
                <a href="{{ route('home') }}" class="{{ request()->routeIs('home') ? 'active' : '' }}">Beranda </a>
                <a href="{{ route('shop') }}" class="{{ request()->routeIs('shop') ? 'active' : '' }}">Katalog Produk </a>
                <a href="{{ route('custom-products') }}" class="{{ request()->routeIs('custom-products') ? 'active' : '' }}">Produk Kustom </a>
                <a href="{{ route('about') }}" class="{{ request()->routeIs('about') ? 'active' : '' }}">Tentang Kami</a>
                <a href="{{ route('contact') }}" class="{{ request()->routeIs('contact') ? 'active' : '' }}">Kontak Kami</a>
                <a href="{{ route('faq') }}" class="{{ request()->routeIs('faq') ? 'active' : '' }}">FAQ</a>
            </div>
            <a href="https://wa.me/{{ $storeSettings['wa_number'] ?? \App\Models\PengaturanToko::getWaNumber() }}" target="_blank" rel="noopener noreferrer" class="nav-phone" style="color: inherit; text-decoration: none;" title="Chat WhatsApp Toko">
                <i class="fa-solid fa-phone-volume"></i>
                <span>{{ $storeSettings['store_phone'] ?? '(+62) 812-3456-789' }}</span>
            </a>
        </div>
    </nav>

    <!-- Breadcrumb Area -->
    @if (!request()->routeIs('home', 'shop', 'custom-products'))
        <div class="breadcrumb-wrapper">
            <div class="breadcrumb-area">
                <div class="breadcrumb">
                    <a href="#" aria-label="Beranda"><i class="fa-solid fa-house"></i></a>
                    <i class="fa-solid fa-chevron-right" style="font-size: 10px; color: #999;"></i>
                    @hasSection('breadcrumb')
                        @yield('breadcrumb')
                    @else
                        <a href="#">Akun</a>
                        <i class="fa-solid fa-chevron-right" style="font-size: 10px; color: #999;"></i>
                        <span>Masuk</span>
                    @endif
                </div>
            </div>
        </div>
    @endif

    @yield('content')

    <!-- Footer -->
    <footer class="footer">
        <div class="container">
            <div class="footer-top">
                <div class="footer-col-1">
                    <div class="logo" style="color: white;">
                        <img src="{{ asset('image/logo.jpg') }}" alt="Logo Zyh Corner"
                            style="width: 40px; height: 40px; object-fit: cover; border-radius: 50%;">
                        <div class="logo-text">{{ $storeSettings['store_name'] ?? 'Zyh Corner' }}</div>
                    </div>
                    <p style="margin: 15px 0; color: #999; font-size: 14px; line-height: 1.6; max-width: 320px;">{{ $storeSettings['store_tagline'] ?? 'Toko Pastry & Bakery pilihan terbaik di Pangkalan Kerinci, Pelalawan. Menyediakan aneka cake, kue ulang tahun, dessert, dan pesanan kue kustom berkualitas tinggi.' }}</p>
                    <div style="display: flex; flex-direction: column; gap: 12px; margin-top: 15px;">
                        <a href="https://wa.me/{{ $storeSettings['wa_number'] ?? \App\Models\PengaturanToko::getWaNumber() }}" target="_blank" rel="noopener noreferrer" style="display: inline-flex; align-items: center; gap: 10px; color: #cccccc; font-size: 14px; font-weight: 500; text-decoration: none;" title="Chat WhatsApp Toko">
                            <i class="fa-solid fa-phone-volume" style="width: 32px; height: 32px; border-radius: 50%; background-color: rgba(255, 255, 255, 0.08); color: #00b207; display: inline-flex; align-items: center; justify-content: center; font-size: 14px; flex-shrink: 0;"></i>
                            <span>{{ $storeSettings['store_phone'] ?? '(+62) 812-3456-789' }}</span>
                        </a>
                        <a href="mailto:{{ $storeSettings['store_email'] ?? 'contact@zyhcorner.com' }}" style="display: inline-flex; align-items: center; gap: 10px; color: #cccccc; font-size: 14px; font-weight: 500; text-decoration: none;">
                            <i class="fa-regular fa-envelope" style="width: 32px; height: 32px; border-radius: 50%; background-color: rgba(255, 255, 255, 0.08); color: #00b207; display: inline-flex; align-items: center; justify-content: center; font-size: 14px; flex-shrink: 0;"></i>
                            <span>{{ $storeSettings['store_email'] ?? 'contact@zyhcorner.com' }}</span>
                        </a>
                        @if (!empty($storeSettings['social_instagram']))
                        <a href="{{ $storeSettings['social_instagram'] }}" target="_blank" style="display: inline-flex; align-items: center; gap: 10px; color: #cccccc; font-size: 14px; font-weight: 500; text-decoration: none;">
                            <i class="fa-brands fa-instagram" style="width: 32px; height: 32px; border-radius: 50%; background-color: rgba(255, 255, 255, 0.08); color: #00b207; display: inline-flex; align-items: center; justify-content: center; font-size: 14px; flex-shrink: 0;"></i>
                            <span>Instagram</span>
                        </a>
                        @endif
                    </div>
                </div>

                <div class="footer-col">
                    <h3>Akun Saya</h3>
                    <div class="footer-links">
                        <a href="{{ Auth::check() && in_array(Auth::user()->role, ['admin', 'kasir']) ? url('/admin/dashboard') : route('dashboard') }}">Akun Saya</a>
                        <a href="{{ Auth::check() && in_array(Auth::user()->role, ['admin', 'kasir']) ? route('orders.index') : route('order.history') }}">Riwayat Pesanan</a>
                        <a href="{{ route('userChart') }}">Keranjang Belanja</a>
                        <a href="{{ Auth::check() && in_array(Auth::user()->role, ['admin', 'kasir']) ? route('settings.index') : route('settings') }}">Pengaturan Profil</a>
                    </div>
                </div>

                <div class="footer-col">
                    <h3>Bantuan</h3>
                    <div class="footer-links">
                        <a href="{{ route('contact') }}">Kontak Kami</a>
                        <a href="{{ route('faq') }}">FAQ / Tanya Jawab</a>
                        <a href="{{ route('contact') }}">Lokasi Toko</a>
                    </div>
                </div>

                <div class="footer-col">
                    <h3>{{ $storeSettings['store_name'] ?? 'Zyh Corner' }}</h3>
                    <div class="footer-links">
                        <a href="{{ route('about') }}">Tentang Kami</a>
                        <a href="{{ route('shop') }}">Katalog Produk</a>
                        <a href="{{ route('custom-products') }}">Produk Kustom</a>
                    </div>
                </div>
            </div>

            <div class="footer-bottom" style="justify-content: center; text-align: center; border-top: 1px solid #262626; padding: 20px 0;">
                <div style="color: #888; font-size: 13.5px;">
                    {{ $storeSettings['store_name'] ?? 'Zyh Corner' }} © {{ date('Y') }}. Hak cipta dilindungi.
                </div>
            </div>
        </div>
    </footer>

    <!-- Mobile Navigation Drawer -->
    <div class="mobile-nav-overlay" id="mobileNavOverlay" onclick="toggleMobileMenu(false)"></div>
    <div class="mobile-nav-drawer" id="mobileNavDrawer">
        <div class="mobile-nav-header">
            <div class="logo">
                <img src="{{ asset('image/logo.jpg') }}" alt="Logo Zyh Corner"
                    style="width: 35px; height: 35px; object-fit: cover; border-radius: 50%;">
                <div class="logo-text" style="font-size: 18px;">{{ $storeSettings['store_name'] ?? 'Zyh Corner' }}</div>
            </div>
            <button class="close-mobile-menu" onclick="toggleMobileMenu(false)" aria-label="Tutup menu navigasi"><i
                    class="fa-solid fa-xmark"></i></button>
        </div>
        <div class="mobile-nav-body">
            <div class="mobile-nav-links">
                <a href="{{ route('home') }}" class="{{ request()->routeIs('home') ? 'active' : '' }}">Beranda</a>
                <a href="{{ route('shop') }}" class="{{ request()->routeIs('shop') ? 'active' : '' }}">Katalog Produk</a>
                <a href="{{ route('custom-products') }}" class="{{ request()->routeIs('custom-products') ? 'active' : '' }}">Produk Kustom</a>
                <a href="{{ route('about') }}" class="{{ request()->routeIs('about') ? 'active' : '' }}">Tentang Kami</a>
                <a href="{{ route('contact') }}" class="{{ request()->routeIs('contact') ? 'active' : '' }}">Kontak Kami</a>
                <a href="{{ route('faq') }}" class="{{ request()->routeIs('faq') ? 'active' : '' }}">FAQ</a>
            </div>

            <div class="mobile-nav-account-section">
                <div class="mobile-nav-section-title">Navigasi Akun</div>
                <div class="mobile-nav-account-links">
                    @auth
                        @if(Auth::user()->role === 'admin')
                            <a href="{{ url('/admin/dashboard') }}"><i class="fa-solid fa-gauge-high"></i> Dashboard Admin</a>
                        @elseif(Auth::user()->role === 'kasir')
                            <a href="{{ route('orders.index') }}"><i class="fa-solid fa-cash-register"></i> Kelola Pesanan</a>
                        @else
                            <a href="{{ route('dashboard') }}" class="{{ request()->routeIs('dashboard') ? 'active' : '' }}">
                                <i class="fa-solid fa-table-cells-large"></i> Dashboard
                            </a>
                            <a href="{{ route('order.history') }}" class="{{ request()->routeIs('order.history', 'order.detail', 'order.return') ? 'active' : '' }}">
                                <i class="fa-solid fa-clock-rotate-left"></i> Riwayat Pesanan
                            </a>
                            <a href="{{ route('userChart') }}" class="{{ request()->routeIs('userChart') ? 'active' : '' }}">
                                <i class="fa-solid fa-bag-shopping"></i> Keranjang Belanja
                            </a>
                            <a href="{{ route('settings') }}" class="{{ request()->routeIs('settings') ? 'active' : '' }}">
                                <i class="fa-solid fa-gear"></i> Pengaturan
                            </a>
                        @endif
                        <a href="#" onclick="event.preventDefault(); toggleMobileMenu(false); confirmLogout();" class="mobile-nav-logout-link">
                            <i class="fa-solid fa-right-from-bracket"></i> Keluar
                        </a>
                    @else
                        <a href="{{ route('login') }}" class="{{ request()->routeIs('login') ? 'active' : '' }}">
                            <i class="fa-solid fa-right-to-bracket"></i> Masuk
                        </a>
                    @endauth
                </div>
            </div>
            <div class="mobile-nav-phone"
                style="margin-top: 25px; padding-top: 16px; border-top: 1px solid #f2f2f2; display: flex; flex-direction: column; gap: 12px; font-size: 14px; color: #666;">
                <a href="https://wa.me/{{ $storeSettings['wa_number'] ?? \App\Models\PengaturanToko::getWaNumber() }}" target="_blank" rel="noopener noreferrer" style="display: inline-flex; align-items: center; gap: 10px; color: #444; text-decoration: none; font-weight: 500;" title="Chat WhatsApp Toko">
                    <i class="fa-solid fa-phone-volume" style="color: #00b207; width: 20px; text-align: center;"></i>
                    <span>{{ $storeSettings['store_phone'] ?? '(+62) 812-3456-789' }}</span>
                </a>
                @if (!empty($storeSettings['social_instagram']))
                <a href="{{ $storeSettings['social_instagram'] }}" target="_blank" rel="noopener noreferrer" style="display: inline-flex; align-items: center; gap: 10px; color: #444; text-decoration: none; font-weight: 500;">
                    <i class="fa-brands fa-instagram" style="color: #e1306c; width: 20px; text-align: center; font-size: 16px;"></i>
                    <span>Instagram</span>
                </a>
                @endif
            </div>
        </div>
    </div>

    <!-- Shopping Cart Sidebar -->
    <div class="cart-sidebar-overlay" id="cartOverlay" onclick="toggleCart(false)"></div>
    <div class="cart-sidebar" id="cartSidebar">
        <div class="cart-sidebar-header">
            <h2>Keranjang Belanja (<span id="cartCount">0</span>)</h2>
            <button class="close-cart" onclick="toggleCart(false)" aria-label="Tutup keranjang belanja"><i class="fa-solid fa-xmark"></i></button>
        </div>

        <div class="cart-items-list" id="cartItemsList">
            <!-- Cart items injected here -->
        </div>

        <div class="cart-sidebar-footer">
            <div class="cart-total-row">
                <span>Subtotal:</span>
                <span id="cartSubtotal">Rp. 0</span>
            </div>
            <div class="cart-btns">
                @if(Auth::check() && in_array(Auth::user()->role, ['admin', 'kasir']))
                    <button type="button" class="btn-checkout" onclick="showAdminShoppingNotice()" style="cursor: pointer; border: none; font-family: inherit;">Checkout</button>
                    <button type="button" class="btn-view-cart" onclick="showAdminShoppingNotice()" style="cursor: pointer; border: none; font-family: inherit;">Lihat Keranjang</button>
                @else
                    <a href="{{ route('userChart') }}" class="btn-checkout">Checkout</a>
                    <a href="{{ route('userChart') }}" class="btn-view-cart">Lihat Keranjang</a>
                @endif
            </div>
        </div>
    </div>

    <!-- Product Quick View Modal -->
    <div class="product-modal-overlay" id="productModal" onclick="if(event.target === this) closeProductModal();">
        <div class="product-modal" role="dialog" aria-modal="true" aria-labelledby="pmName">
            <button type="button" class="close-modal" onclick="closeProductModal()" aria-label="Tutup pratinjau produk">
                <i class="fa-solid fa-xmark"></i>
            </button>
            <div class="product-modal-content">
                <!-- Gallery Section -->
                <div class="pm-gallery">
                    <div class="pm-thumbnails-container" id="pmThumbnailsContainer">
                        <button type="button" class="pm-thumb-nav" id="pmThumbPrev" onclick="scrollModalThumbs(-1)" aria-label="Foto sebelumnya">
                            <i class="fa-solid fa-chevron-up"></i>
                        </button>
                        <div class="pm-thumbnails" id="pmThumbnails">
                            <!-- Thumbnails injected dynamically -->
                        </div>
                        <button type="button" class="pm-thumb-nav" id="pmThumbNext" onclick="scrollModalThumbs(1)" aria-label="Foto berikutnya">
                            <i class="fa-solid fa-chevron-down"></i>
                        </button>
                    </div>
                    <div class="pm-main-image">
                        <img id="pmMainImage" src="" alt="Pratinjau Produk">
                    </div>
                </div>

                <!-- Product Details Section -->
                <div class="pm-details">
                    <div class="pm-header-group">
                        <div class="pm-eyebrow-row">
                            <span class="pm-eyebrow" id="pmEyebrow">Kategori Produk</span>
                            <span class="signature-badge eyebrow-signature pm-signature-badge is-hidden" id="pmSignatureBadge" style="display: none !important;">
                                <i class="fa-solid fa-crown"></i> Signature Zyh Corner
                            </span>
                        </div>
                        <h2 class="pm-title" id="pmName">Nama Produk</h2>
                        <div class="pm-meta-vertical">
                            <div class="pm-meta-item">
                                <span class="pm-meta-label">Stok</span>
                                <span class="pm-meta-colon">:</span>
                                <span class="pm-meta-val">
                                    <span class="pm-stock-pill" id="pmStock">
                                        <span class="pm-status-dot"></span>
                                        <span class="pm-stock-text">Tersedia</span>
                                    </span>
                                </span>
                            </div>
                            <div class="pm-meta-item">
                                <span class="pm-meta-label">Kode Produk</span>
                                <span class="pm-meta-colon">:</span>
                                <span class="pm-meta-val pm-sku-text"><strong id="pmSku">ZYH-0001</strong></span>
                            </div>
                            <div class="pm-meta-item" id="pmExpired" style="display: none;">
                                <span class="pm-meta-label">Kedaluwarsa</span>
                                <span class="pm-meta-colon">:</span>
                                <span class="pm-meta-val pm-expired-text"><strong id="pmExpiredVal">-</strong></span>
                            </div>
                            <span id="pmExpiredSep" style="display: none;"></span>
                        </div>
                    </div>

                    <!-- Price Box -->
                    <div class="pm-price-area">
                        <span class="pm-new-price" id="pmNewPrice"></span>
                        <span class="pm-old-price" id="pmOldPrice" style="display: none;"></span>
                        <span class="pm-discount-badge" id="pmDiscountBadge" style="display: none;"></span>
                    </div>
                    <!-- Description -->
                    <div class="pm-desc" id="pmDesc"></div>

                    <!-- Action Controls (Aligned 48px Height) -->
                    <div class="pm-actions">
                        <div class="pm-qty">
                            <button type="button" class="pm-qty-btn" onclick="updateModalQty(-1)" aria-label="Kurangi kuantitas">
                                <i class="fa-solid fa-minus"></i>
                            </button>
                            <input type="text" value="1" id="pmQtyInput" class="pm-qty-input" readonly aria-label="Jumlah pesanan">
                            <button type="button" class="pm-qty-btn" onclick="updateModalQty(1)" aria-label="Tambah kuantitas">
                                <i class="fa-solid fa-plus"></i>
                            </button>
                        </div>
                        @php
                            $isCustomContext = request()->query('custom') == 1 || request()->routeIs('custom-products') || (isset($product) && isset($product->product_type) && $product->product_type === 'kustom');
                        @endphp
                        <div class="pm-btn-group">
                            <button type="button" class="pm-cart-btn" id="pmCartBtn" title="Tambah ke Keranjang" aria-label="Tambah ke keranjang">
                                <i class="fa-solid fa-cart-shopping"></i>
                            </button>
                            <button type="button" class="pm-buy-btn" id="pmBuyBtn" style="{{ $isCustomContext ? 'background-color: #25d366;' : '' }}">
                                @if ($isCustomContext)
                                    Pesan via WhatsApp <i class="fa-brands fa-whatsapp"></i>
                                @else
                                    Beli Sekarang <i class="fa-solid fa-bag-shopping"></i>
                                @endif
                            </button>
                        </div>
                        <div id="pmStockWarning" class="pm-stock-warning" style="display: none;">
                            <i class="fa-solid fa-circle-exclamation" style="margin-right: 3px;"></i> Maksimal stok produk tercapai
                        </div>
                    </div>

                    <!-- Metadata Footer -->
                    <div class="pm-info-footer">
                        <div class="pm-info-item">
                            <span class="pm-info-label">Kategori:</span>
                            <span class="pm-chip pm-chip-primary" id="pmCategory">-</span>
                        </div>
                        <div class="pm-info-item pm-tags-item">
                            <span class="pm-info-label">Label:</span>
                            <div class="pm-tags-list" id="pmTag">
                                <!-- Tag chips injected dynamically -->
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>
    <script>
        window.layoutConfig = {
            isLoggedIn: {{ Auth::check() ? 'true' : 'false' }},
            userRole: @json(Auth::check() ? Auth::user()->role : 'guest'),
            loginRoute: @json(route('login')),
            checkoutRoute: @json(route('checkout')),
            cartRoute: @json(route('userChart')),
            posRoute: @json(route('pos.index')),
            adminDashboardRoute: @json(url('/admin/dashboard')),
            successMessage: @json(session('success')),
            searchSuggestionsRoute: @json(route('search.suggestions')),
            productsStockMap: @json(\App\Models\Produk::getCachedStockMap())
        };
    </script>

    <!-- Anti-bfcache Back Button Protection -->
    <script>
        window.addEventListener('pageshow', function (event) {
            if (event.persisted || (window.performance && window.performance.navigation && window.performance.navigation.type === 2)) {
                window.location.reload();
            }
        });
    </script>
    <script src="{{ asset('js/pencarian-langsung.js') }}"></script>
    @yield('scripts')
</body>

</html>
