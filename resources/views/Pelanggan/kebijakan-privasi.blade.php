@extends('tata-letak.pelanggan')

@section('title', 'Kebijakan Privasi - ZyhCorner')

@section('breadcrumb')
    <span style="color: #00b207; font-weight: 600;">Kebijakan Privasi</span>
@endsection

@section('content')
    <div class="privacy-page">
        <div class="container">
            <article class="privacy-doc">
                <header class="privacy-doc-header">
                    <div class="privacy-doc-badge">
                        <i class="fa-solid fa-shield-halved" aria-hidden="true"></i>
                    </div>
                    <div class="privacy-doc-heading">
                        <h1>Kebijakan Privasi</h1>
                        <p class="privacy-doc-subtitle">
                            Perlindungan data pribadi pengguna di platform toko online <strong>ZyhCorner</strong>
                            (<a href="https://zyhcorner.com" target="_blank" rel="noopener noreferrer">https://zyhcorner.com</a>).
                        </p>
                        <p class="privacy-updated">
                            <i class="fa-regular fa-calendar" aria-hidden="true"></i>
                            <span>Terakhir diperbarui: 7 Desember 2026</span>
                        </p>
                    </div>
                </header>

                <div class="privacy-doc-body">
                    <section class="privacy-section" id="pendahuluan">
                        <h2 class="privacy-section-title">
                            <span class="privacy-icon" aria-hidden="true"><i class="fa-regular fa-file-lines"></i></span>
                            <span>1. Pendahuluan</span>
                        </h2>
                        <p>
                            Selamat datang di <strong>ZyhCorner</strong>. Kami berkomitmen menjaga privasi dan keamanan data pribadi
                            setiap pengunjung maupun pelanggan yang mengakses situs
                            <a href="https://zyhcorner.com" target="_blank" rel="noopener noreferrer">https://zyhcorner.com</a>.
                            Kebijakan Privasi ini menjelaskan jenis data yang kami kumpulkan, cara kami menggunakannya,
                            serta hak Anda sebagai pengguna atas data tersebut.
                        </p>
                    </section>

                    <section class="privacy-section" id="informasi-dikumpulkan">
                        <h2 class="privacy-section-title">
                            <span class="privacy-icon" aria-hidden="true"><i class="fa-solid fa-database"></i></span>
                            <span>2. Informasi yang Kami Kumpulkan</span>
                        </h2>
                        <p>Saat Anda menggunakan layanan ZyhCorner, kami dapat mengumpulkan informasi berikut:</p>
                        <ul class="privacy-list">
                            <li>
                                <strong>Data dari Google OAuth:</strong> Nama lengkap, alamat email, dan foto profil Anda
                                ketika Anda memilih masuk atau mendaftar menggunakan akun Google.
                            </li>
                            <li>
                                <strong>Data Transaksi &amp; Pengiriman:</strong> Nama penerima, alamat pengiriman lengkap,
                                nomor telepon/WhatsApp, detail pesanan, serta riwayat transaksi Anda di ZyhCorner.
                            </li>
                            <li>
                                <strong>Data Teknis &amp; Cookie/Session:</strong> Data sesi login, status keranjang belanja,
                                serta informasi teknis dasar perangkat dan browser yang diperlukan agar situs berjalan dengan baik.
                            </li>
                        </ul>
                    </section>

                    <section class="privacy-section" id="penggunaan-informasi">
                        <h2 class="privacy-section-title">
                            <span class="privacy-icon" aria-hidden="true"><i class="fa-solid fa-sliders"></i></span>
                            <span>3. Penggunaan Informasi</span>
                        </h2>
                        <p>Informasi yang dikumpulkan digunakan semata-mata untuk mendukung layanan toko kami, meliputi:</p>
                        <ul class="privacy-list">
                            <li>Melakukan autentikasi akun dan memudahkan proses login dengan aman.</li>
                            <li>Memproses pesanan, verifikasi pembayaran, pengemasan, dan pengiriman produk kepada Anda.</li>
                            <li>Memberikan layanan pelanggan, menanggapi pertanyaan, serta mengirimkan pembaruan status pesanan.</li>
                        </ul>
                    </section>

                    <section class="privacy-section" id="pembagian-data">
                        <h2 class="privacy-section-title">
                            <span class="privacy-icon" aria-hidden="true"><i class="fa-solid fa-handshake"></i></span>
                            <span>4. Pembagian Data ke Pihak Ketiga</span>
                        </h2>
                        <p>
                            <strong>ZyhCorner tidak pernah menjual, menyewakan, atau memperdagangkan data pribadi Anda kepada pihak mana pun.</strong>
                            Data Anda hanya dibagikan secara terbatas dan seperlunya kepada mitra tepercaya yang membantu penyelesaian pesanan, yaitu:
                        </p>
                        <ul class="privacy-list">
                            <li><strong>Mitra Pembayaran:</strong> Untuk memproses dan memverifikasi transaksi pembayaran secara aman.</li>
                            <li><strong>Jasa Ekspedisi / Kurir:</strong> Untuk mengantarkan pesanan ke alamat tujuan yang Anda berikan.</li>
                        </ul>
                    </section>

                    <section class="privacy-section" id="keamanan-data">
                        <h2 class="privacy-section-title">
                            <span class="privacy-icon" aria-hidden="true"><i class="fa-solid fa-lock"></i></span>
                            <span>5. Keamanan Data</span>
                        </h2>
                        <p>
                            Kami menerapkan langkah pengamanan teknis dan operasional untuk melindungi data pribadi Anda dari akses tidak sah,
                            perubahan, maupun pengungkapan tanpa izin. Seluruh pertukaran data antara perangkat Anda dan server ZyhCorner
                            dilindungi menggunakan protokol enkripsi <strong>HTTPS</strong>.
                        </p>
                    </section>

                    <section class="privacy-section" id="hak-pengguna">
                        <h2 class="privacy-section-title">
                            <span class="privacy-icon" aria-hidden="true"><i class="fa-solid fa-user-check"></i></span>
                            <span>6. Hak Pengguna &amp; Penghapusan Data</span>
                        </h2>
                        <p>Anda memiliki kendali penuh atas data pribadi Anda yang tersimpan di ZyhCorner:</p>
                        <ul class="privacy-list">
                            <li>
                                <strong>Permintaan Penghapusan Akun &amp; Data:</strong> Anda dapat meminta akses, pembaruan, atau penghapusan akun
                                beserta seluruh data terkait dengan mengirim email ke
                                <a href="mailto:damarn.h46@gmail.com">damarn.h46@gmail.com</a> menggunakan subjek
                                <em>Permintaan Penghapusan Data</em>.
                            </li>
                            <li>
                                <strong>Mencabut Akses Google OAuth:</strong> Jika Anda masuk menggunakan Google, Anda dapat mencabut izin akses
                                aplikasi <strong>ZyhCorner</strong> kapan saja melalui halaman pengaturan
                                <strong>Akun Google Anda</strong> pada menu <em>Keamanan &rarr; Koneksi ke aplikasi dan layanan pihak ketiga</em>.
                            </li>
                        </ul>
                    </section>

                    <section class="privacy-section" id="kontak">
                        <h2 class="privacy-section-title">
                            <span class="privacy-icon" aria-hidden="true"><i class="fa-regular fa-envelope"></i></span>
                            <span>7. Informasi Kontak</span>
                        </h2>
                        <p>
                            Jika Anda memiliki pertanyaan, keluhan, atau permintaan terkait Kebijakan Privasi ini,
                            silakan hubungi tim pengelola <strong>ZyhCorner</strong> melalui:
                        </p>
                        <ul class="privacy-contact-links">
                            <li>
                                <i class="fa-regular fa-envelope" aria-hidden="true"></i>
                                <span>Email: <a href="mailto:damarn.h46@gmail.com">damarn.h46@gmail.com</a></span>
                            </li>
                            <li>
                                <i class="fa-solid fa-globe" aria-hidden="true"></i>
                                <span>Website: <a href="https://zyhcorner.com" target="_blank" rel="noopener noreferrer">https://zyhcorner.com</a></span>
                            </li>
                        </ul>
                    </section>
                </div>
            </article>
        </div>
    </div>
@endsection
