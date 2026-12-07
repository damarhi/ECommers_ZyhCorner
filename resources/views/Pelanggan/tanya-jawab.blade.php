@extends('tata-letak.pelanggan')

@section('title', 'FAQ - Zyh Corner')

@section('styles')
    <link rel="stylesheet" href="{{ asset('css/tanya-jawab.css') }}?v={{ file_exists(public_path('css/tanya-jawab.css')) ? filemtime(public_path('css/tanya-jawab.css')) : time() }}">
@endsection

@section('breadcrumb')
    <span style="color: #00b207; font-weight: 600;">FAQ</span>
@endsection

@section('content')
    <div class="faq-page">
        <div class="container faq-container">

            <!-- Search & Filter -->
            <div class="faq-controls">
                <div class="faq-search-wrapper">
                    <i class="fa-solid fa-magnifying-glass faq-search-icon"></i>
                    <input type="text" id="faqSearchInput" class="faq-search-input" onkeyup="filterFaqs()"
                           placeholder="Cari pertanyaan...">
                </div>
                <div class="faq-tabs">
                    <button type="button" class="faq-tab active" onclick="filterCategory('All', this)">Semua</button>
                    <button type="button" class="faq-tab" onclick="filterCategory('Pemesanan', this)">Pemesanan</button>
                    <button type="button" class="faq-tab" onclick="filterCategory('Pengiriman', this)">Pengiriman</button>
                    <button type="button" class="faq-tab" onclick="filterCategory('Pembayaran', this)">Pembayaran</button>
                    <button type="button" class="faq-tab" onclick="filterCategory('Produk', this)">Produk</button>
                </div>
            </div>
            <!-- FAQ List -->
            <div id="faqAccordion">
                <div class="faq-card" data-category="Pemesanan">
                    <button type="button" class="faq-q" id="faqQuestion0" aria-controls="faqAnswer0" aria-expanded="false" onclick="toggleFaq(0)">
                        <span class="faq-title">Bagaimana cara melakukan pemesanan kue di Zyh Corner?</span>
                        <span class="faq-icon" id="faqIcon0" aria-hidden="true"><i class="fa-solid fa-chevron-down"></i></span>
                    </button>
                    <div class="faq-a" id="faqAnswer0" aria-labelledby="faqQuestion0" aria-hidden="true" inert>
                        <div class="faq-a-inner">Anda dapat memilih produk kue favorit Anda melalui halaman Katalog Produk, masukkan ke keranjang belanja, lalu selesaikan proses checkout secara mudah.</div>
                    </div>
                </div>

                <div class="faq-card" data-category="Pemesanan">
                    <button type="button" class="faq-q" id="faqQuestion1" aria-controls="faqAnswer1" aria-expanded="false" onclick="toggleFaq(1)">
                        <span class="faq-title">Apakah bisa pesan kue kustom sesuai keinginan?</span>
                        <span class="faq-icon" id="faqIcon1" aria-hidden="true"><i class="fa-solid fa-chevron-down"></i></span>
                    </button>
                    <div class="faq-a" id="faqAnswer1" aria-labelledby="faqQuestion1" aria-hidden="true" inert>
                        <div class="faq-a-inner">Tentu saja! Kami menerima pesanan kue ulang tahun kustom dan untuk acara khusus melalui menu Produk Kustom atau langsung hubungi WhatsApp kami.</div>
                    </div>
                </div>

                <div class="faq-card" data-category="Pengiriman">
                    <button type="button" class="faq-q" id="faqQuestion2" aria-controls="faqAnswer2" aria-expanded="false" onclick="toggleFaq(2)">
                        <span class="faq-title">Bagaimana proses dan estimasi pengiriman kue?</span>
                        <span class="faq-icon" id="faqIcon2" aria-hidden="true"><i class="fa-solid fa-chevron-down"></i></span>
                    </button>
                    <div class="faq-a" id="faqAnswer2" aria-labelledby="faqQuestion2" aria-hidden="true" inert>
                        <div class="faq-a-inner">Pengiriman dilakukan via kurir instan/khusus makanan untuk menjamin kondisi kue tetap segar dan tidak rusak sampai di tujuan Anda.</div>
                    </div>
                </div>

                <div class="faq-card" data-category="Pengiriman">
                    <button type="button" class="faq-q" id="faqQuestion3" aria-controls="faqAnswer3" aria-expanded="false" onclick="toggleFaq(3)">
                        <span class="faq-title">Apakah kemasan pengiriman aman?</span>
                        <span class="faq-icon" id="faqIcon3" aria-hidden="true"><i class="fa-solid fa-chevron-down"></i></span>
                    </button>
                    <div class="faq-a" id="faqAnswer3" aria-labelledby="faqQuestion3" aria-hidden="true" inert>
                        <div class="faq-a-inner">Ya, setiap produk dikemas menggunakan kemasan kokoh, higienis, dan dilengkapi penyangga khusus untuk memastikan keamanan saat diperjalanan.</div>
                    </div>
                </div>

                <div class="faq-card" data-category="Pembayaran">
                    <button type="button" class="faq-q" id="faqQuestion4" aria-controls="faqAnswer4" aria-expanded="false" onclick="toggleFaq(4)">
                        <span class="faq-title">Metode pembayaran apa saja yang didukung?</span>
                        <span class="faq-icon" id="faqIcon4" aria-hidden="true"><i class="fa-solid fa-chevron-down"></i></span>
                    </button>
                    <div class="faq-a" id="faqAnswer4" aria-labelledby="faqQuestion4" aria-hidden="true" inert>
                        <div class="faq-a-inner">Kami mendukung pembayaran online melalui Midtrans (Transfer Bank, QRIS, dompet digital GoPay/ShopeePay) serta pembayaran tunai saat transaksi langsung di toko.</div>
                    </div>
                </div>

                <div class="faq-card" data-category="Produk">
                    <button type="button" class="faq-q" id="faqQuestion5" aria-controls="faqAnswer5" aria-expanded="false" onclick="toggleFaq(5)">
                        <span class="faq-title">Apakah bahan-bahan kue yang digunakan halal & berkualitas?</span>
                        <span class="faq-icon" id="faqIcon5" aria-hidden="true"><i class="fa-solid fa-chevron-down"></i></span>
                    </button>
                    <div class="faq-a" id="faqAnswer5" aria-labelledby="faqQuestion5" aria-hidden="true" inert>
                        <div class="faq-a-inner">Pasti! Zyh Corner hanya menggunakan bahan baku 100% premium, halal, dan tanpa pengawet buatan untuk menjaga rasa alami dan kesegaran terbaik.</div>
                    </div>
                </div>
            </div>

            <!-- No Results -->
            <div id="noResultsMsg" class="faq-no-results" style="display: none;">
                <p>Pertanyaan tidak ditemukan. Coba kata kunci lain.</p>
            </div>

            <!-- CTA -->
            <div class="faq-cta-card">
                <h3 class="faq-cta-title">Masih punya pertanyaan?</h3>
                <p class="faq-cta-desc">Hubungi tim kami untuk bantuan lebih lanjut.</p>
                <div class="faq-cta-actions">
                    <a href="{{ route('contact') }}" class="faq-cta-btn faq-cta-btn-primary">
                        <i class="fa-solid fa-paper-plane"></i> Hubungi Kami
                    </a>
                    <a href="https://wa.me/{{ $storeSettings['wa_number'] ?? \App\Models\PengaturanToko::getWaNumber() }}" target="_blank" rel="noopener noreferrer" class="faq-cta-btn faq-cta-btn-secondary">
                        <i class="fa-brands fa-whatsapp"></i> WhatsApp
                    </a>
                </div>
            </div>

            <div class="faq-privacy-note">
                <i class="fa-solid fa-shield-halved" aria-hidden="true"></i>
                <span>Ingin mengetahui bagaimana data Anda dikelola? Baca <a href="{{ route('privacy-policy') }}">Kebijakan Privasi</a>.</span>
            </div>

        </div>
    </div>
@endsection

@section('scripts')
<script src="{{ asset('js/tanya-jawab.js') }}?v={{ file_exists(public_path('js/tanya-jawab.js')) ? filemtime(public_path('js/tanya-jawab.js')) : time() }}"></script>
@endsection
