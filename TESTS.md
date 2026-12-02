# Kontrak dan Registry Pengujian ZYH Corner

## 1. Status dan batas pekerjaan

Suite lama telah diganti per domain. Kasus yang dapat dijalankan, termasuk input, aktor, expected output dan efek persistence, berada pada metode `test_*`/data provider PHPUnit dan judul `TEST-*` Playwright. Matriks di bawah adalah kontrak cakupan, bukan klaim bahwa semua dimensi sudah terbukti.

Konfigurasi aktif:

- Laravel `^13.0`, PHP `^8.3`, PHPUnit `^11.5.3`; PHPUnit tetap dipakai, tanpa migrasi ke Pest.
- `tests/Unit/{Pricing,Operations}`: aturan harga diskon dan escaping spreadsheet tanpa bootstrap Laravel.
- `tests/Feature/{Identity,Catalog,Content,Commerce,Operations,Security}`: HTTP, middleware, persistence dan provider transport fake.
- `tests/TestCase.php`: fail-fast SQLite `:memory:`, larangan HTTP tak terduga, key provider kosong; tidak menonaktifkan middleware auth/role.
- `tests/Integration`: MySQL 8/InnoDB terpisah, transaksi/constraint dan konkurensi dengan observed row-lock waits.
- `tests/e2e/*.spec.js`: Playwright Chromium, server Laravel terisolasi dengan SQLite persisten dan storage dalam temporary directory. CSRF sungguhan aktif karena runtime bukan environment `testing`.
- Provider eksternal disimulasikan pada transport; hasil ini tidak membuktikan provider sandbox/live.
- Inventaris awal sebelum cutover: 48 file test bisnis lama, 250 metode; placeholder unit dan assertion source/markup tidak dipertahankan sebagai kontrak.

Dasar pemetaan: `routes/web.php`, `routes/console.php`, controller Auth/Admin/Pelanggan, model, service, konfigurasi testing, test lama, serta JavaScript keranjang/checkout/POS.

## 2. Keputusan strategi

**Hasil akhir: suite bisnis lama diganti dengan suite berbasis perilaku. Penghapusan dilakukan per fitur setelah kontrak bernilainya mempunyai pengganti yang terverifikasi, bukan menghapus semuanya di awal.** Riwayat versi mempertahankan sumber lama; jangan meninggalkan suite legacy mati atau menggandakan kontrak secara permanen.

| Lapisan | Alat / lokasi rencana | Yang dibuktikan |
|---|---|---|
| Unit | PHPUnit, `tests/Unit/` | Aturan deterministik melalui API publik tanpa database, HTTP, atau bootstrap Laravel jika memungkinkan. Jangan membuat abstraksi produksi hanya untuk memenuhi kuota unit. |
| HTTP feature/integration | PHPUnit Laravel, `tests/Feature/` | Request melalui route dan middleware asli, response HTML/JSON, persistence, ownership, stok, file, dan efek samping. Input/output bersifat black-box; assertion DB menjadi bukti integrasi tambahan. |
| Browser black-box | Playwright Chromium, `tests/e2e/` | Klik/input nyata, JavaScript, localStorage, form/modal, download, dan perpindahan halaman. Browser dan aplikasi nyata; provider eksternal disimulasikan secara eksplisit. |
| Database khusus | PHPUnit, `tests/Integration/` | SQL/constraint/transaksi dan konkurensi pada MySQL 8/InnoDB, menggunakan database testing terpisah dengan nama berakhiran `_testing`. |

Pertahankan PHPUnit; tidak perlu migrasi ke Pest. HTTP feature test tidak membuktikan JavaScript berjalan. Browser dengan provider fake tidak membuktikan integrasi provider live; uji sandbox provider menjadi pemeriksaan terpisah, bukan syarat rutin setiap test.

## 3. Definisi cakupan setiap fitur

“Semua skenario” berarti seluruh aturan, kelas input, batas, peran, dan transisi yang teridentifikasi dicatat serta memiliki bukti. Bukan klaim menguji semua kombinasi input yang tak terbatas.

Untuk setiap aksi yang relevan, turunkan kasus berikut:

1. Alur berhasil dan hasil yang benar, termasuk data/nominal/identitas yang tampil.
2. Required, tipe salah, format salah, field tak dikenal, null/kosong/omitted, duplikat dan FK tidak ada.
3. Nilai minimum−1/minimum/maksimum/maksimum+1; nol/negatif/desimal/string untuk angka.
4. Tamu, pelanggan pemilik, pelanggan lain, admin, kasir aktif/nonaktif, pelanggan diblok; HTML dan JSON jika endpoint mendukungnya.
5. Resource hilang/dihapus, daftar kosong, satu/banyak data, filter gabungan, pagination dan reset.
6. Transisi sah/tidak sah, request ulang, callback duplikat/tidak berurutan, serta kondisi bersamaan pada alur kritis.
7. Waktu sebelum/tepat/sesudah batas: OTP, resend, diskon, expiry, pembatalan, retur dan rentang laporan. Gunakan waktu beku dan timezone eksplisit.
8. Provider timeout, 4xx/5xx, payload tidak lengkap, konfigurasi tidak ada, kegagalan penyimpanan/DB; periksa hasil dan konsistensi efek samping.
9. Ditolak berarti tidak ada mutasi bisnis tak sah pada DB/stok/file/notifikasi. Counter keamanan seperti percobaan OTP boleh berubah sesuai kontraknya.
10. Payload berbahaya tidak menghasilkan privilege escalation, kebocoran data, script execution, upload executable, atau formula spreadsheet aktif.

Gunakan data provider untuk variasi input. Gunakan kombinasi penuh untuk batas keamanan dan state machine kritis; kombinasi terpilih untuk filter kosmetik. Skenario tidak relevan diberi alasan, bukan dihilangkan diam-diam.

Format kasus implementasi: **TEST-ID, sumber aturan, aktor, kondisi awal, input/aksi, output yang diharapkan, efek yang dilarang, lapisan, file/node test, command, status, bukti**. Status awal seluruh kasus baru adalah `missing`; berubah ke `covered` hanya sesudah dieksekusi dan lulus. Jika aturan bisnis belum jelas, tandai `unverified` sampai kontraknya diputuskan.

## 4. Matriks fitur dan skenario

Seluruh baris berikut mewarisi dimensi pada bagian 3. ID merupakan kelompok aturan yang akan dipecah menjadi kasus atomik, bukan jumlah test yang sudah tersedia.

| TEST-ID | Fitur | Skenario khusus dan hasil yang harus dibuktikan | Lapisan |
|---|---|---|---|
| TEST-AUTH-001 | Login/logout dan sesi | Kredensial valid/salah; redirect sesuai role dan intended URL internal; external redirect ditolak; sesi berganti saat login dan tidak berlaku setelah logout; blokir/nonaktif setelah login; throttling dan pemulihannya. | HTTP, browser |
| TEST-OTP-001 | Registrasi dan OTP email | Nama/email/HP/password/konfirmasi validasi; akun belum tercipta sebelum verifikasi; password pending bukan plaintext; kode benar/salah/kedaluwarsa/dipakai ulang; batas 5 kegagalan; expiry 5 menit; cooldown resend 30 detik; kode lama tidak berlaku setelah resend; sesi hilang; Brevo gagal; duplikasi submit. | HTTP, browser |
| TEST-OAUTH-001 | Google login dan OTP | Redirect konfigurasi tersedia/tidak; state valid/hilang/salah/replay; token dan userinfo gagal/malformed; email tak terverifikasi; existing/new user; akun diblok; larangan auto-link admin; OTP pengguna baru dan pembersihan sesi. Selalu sertakan state valid pada happy path agar bypass testing tidak menutupi proteksi produksi. | HTTP, browser |
| TEST-ACCESS-001 | Otorisasi lintas fitur | Setiap route/method menurut aktor; akses URL langsung dan forged request, bukan menu saja; HTML redirect dan JSON error tepat; ownership order/alamat/retur/proof; eskalasi role ditolak; CSRF runtime aktif kecuali webhook yang memang dikecualikan. | HTTP, browser |
| TEST-PUBLIC-001 | Beranda, about, FAQ, kontak | Data kosong/terisi; featured/hot deals/signature/best seller/fallback tanpa duplikasi; banner sesuai posisi/status/urutan; tautan kontak dari pengaturan; FAQ buka/tutup/cari dan empty state; bukan assertion class/CSS. | HTTP, browser |
| TEST-CATALOG-001 | Shop, katalog kustom, detail dan pencarian | Showcase/null vs kustom; pencarian nama/deskripsi/kategori; harga/filter/sort; stok tersedia diprioritaskan sesuai kontrak; pagination menyimpan query; suggestion pendek/kosong/tanpa hasil; detail hilang; promo aktif; produk terkait tidak memasukkan diri sendiri/duplikat; kustom mengarah konsultasi WhatsApp dan tidak checkout biasa. | HTTP, browser |
| TEST-CART-001 | Keranjang pelanggan | Tambah produk, qty, hapus, subtotal, persist setelah refresh, kosong; produk habis/expired/berubah harga; localStorage rusak; isolasi state akun sesuai kontrak; kelanjutan checkout setelah login. | Browser, HTTP checkout |
| TEST-CHECKOUT-001 | Checkout online | COD/transfer manual/gateway; keranjang malformed; alias ID/qty; qty bulat positif; agregasi ID duplikat; stok tepat habis/kurang; harga/nama/diskon dari server, bukan client; kustom/expired ditolak; custom text hanya produk eligible dan tersanitasi; total barang+ongkir; pickup gratis; rollback order/stok pada kegagalan; order-success hanya pemilik. | HTTP, browser, DB |
| TEST-SHIPPING-001 | Alamat checkout, area, ongkir, GPS dan tracking | Area API/fallback; pilihan Gojek/Grab/Maxim/pickup; tarif server mengalahkan manipulasi client; timeout/malformed/empty provider; perubahan alamat memperbarui tarif; izin GPS ditolak/tidak didukung; kurir/resi/tracking kosong/terisi dan modal menampilkan hasil yang benar. | HTTP, browser |
| TEST-MIDTRANS-001 | Token, webhook dan cek pembayaran | Token baru/reuse; pemilik vs pengguna lain; Paid/batal; nominal server; mapping order ID retry; key hilang/mock; signature valid/salah/hilang; mismatch nominal dan batas pembulatan; pending/capture/fraud challenge/settlement/deny/expire/cancel; status tidak dikenal; callback duplikat/terlambat; webhook vs polling konsisten; Paid tidak turun karena event lama; stok/notifikasi tidak terduplikasi. | HTTP, browser, DB |
| TEST-PROOF-001 | Bukti transfer dan verifikasi | Hanya pemilik dan transfer manual; upload valid/batas status; MIME/ekstensi/ukuran; upload ulang setelah reject; confirm/reject admin-kasir; alasan wajib; quick-confirm transfer diblok; kedua alias route proof; file replacement/cleanup; reject-vs-confirm-vs-cancel bersamaan; status dan histori konsisten. | HTTP, browser, DB |
| TEST-CUSTOMER-ORDER-001 | Dashboard, riwayat, detail, pembatalan | Hanya order pemilik; kontinuitas order legacy saat email berubah; filter/pagination/count; transaksi Paid/Pending/batal; alasan cancel tersanitasi; state cancel sah/tidak; Paid tetap tercatat untuk audit ketika canceled; restore sekali; auto-cancel 24 jam termasuk perpanjangan setelah reject proof sesuai kontrak. | HTTP, browser |
| TEST-ADDRESS-001 | Buku alamat dan pengaturan pelanggan | CRUD milik sendiri; alamat pertama default; ganti default; edit/hapus default mempromosikan alamat tersisa; hapus terakhir; sinkron user/customer; koordinat/input invalid; update profil/email/HP unik dan histori order; password lama/baru/konfirmasi; avatar aman dan file lama dibersihkan. | HTTP, browser |
| TEST-CUSTOMER-RETURN-001 | Pengajuan dan detail retur | Order selesai milik sendiri; batas 24 jam sebelum/tepat/sesudah; pengajuan duplikat dan bersamaan; alasan/foto validasi; detail retur pengguna lain ditolak; kegagalan file/DB dibersihkan; notifikasi gagal tidak menghilangkan retur tersimpan. | HTTP, browser, DB |
| TEST-ADMIN-PRODUCT-001 | Produk showcase/kustom | CRUD, pencarian/filter/pagination/export; kasir tidak mengakses kustom lewat ID; harga/stok/kategori; custom text/signature; empat foto dan replacement; perpindahan jenis; bulk-delete ID kosong/duplikat/hilang/campuran; produk tidak dipilih dan histori transaksi terlindungi sesuai kontrak. | HTTP, browser |
| TEST-CATEGORY-001 | Kategori | CRUD, gambar wajib/opsional sesuai aksi, jumlah produk, filter, bulk-delete; kategori terpakai dan FK; file cleanup; admin-only. | HTTP, browser |
| TEST-DISCOUNT-001 | Diskon/promo | Satu/banyak produk dan deduplikasi; persen 0/100/>100; nominal melebihi harga tidak membuat harga negatif; tanggal awal/akhir inklusif dan invalid; overlap promo; toggle/delete; perubahan terlihat di katalog, POS dan checkout. | Unit bila murni, HTTP, browser |
| TEST-EXPIRY-001 | Produk kedaluwarsa | Kemarin/hari ini/besok; showcase/null/kustom; stok numeric/legacy; sync mengarsip jumlah dan mengosongkan stok sesuai kontrak; repeated sync idempoten; restock lalu expiry ulang; status tindakan; baca kasir vs mutasi admin; command sinkronisasi yang sudah dirujuk test lama; notifikasi dan cache. | HTTP, console integration, DB |
| TEST-POS-001 | POS dan tambah stok | Search/filter; cart localStorage dan refresh; checkout kasir/admin; harga server; semua produk diverifikasi termasuk POST langsung kustom/expired; invalid qty tidak diam-diam menghasilkan transaksi parsial; pembayaran/kembalian sesuai kontrak; order Offline; rollback; batas tambah stok 1–99999; concurrent sale/restock tidak oversell atau kehilangan penambahan. | HTTP, browser, DB |
| TEST-ADMIN-ORDER-001 | Pesanan, konfirmasi dan invoice | Daftar Online, filter status/payment; transisi sah/tidak; general update tidak melewati aturan proof; quick-confirm hanya state eligible; pembatalan/restore sekali; single/bulk-delete dan efek historis sesuai kontrak; invoice memakai snapshot harga/alamat, aman saat produk terhapus; tidak bocor karena nama pelanggan sama; print nyata. | HTTP, browser, DB |
| TEST-ADMIN-RETURN-001 | Pengelolaan retur | CRUD/status/filter/count/bulk/export; relasi order/customer/product; status dan catatan; foto alias/ukuran; notifikasi; duplicate/illegal transition; dampak stok/refund/laporan hanya mengikuti kebijakan yang disepakati, bukan diasumsikan. | HTTP, browser |
| TEST-REPORT-001 | All-sales, laporan dan dashboard | Online/Offline, status/payment, date range/preset/timezone, search/diskon; empty state; pagination HTML/AJAX/JSON; KPI admin vs shift kasir; stok rendah; snapshot harga historis; ongkir/diskon/retur/expiry; rekonsiliasi rincian-total-export; perubahan master tidak diam-diam mengubah histori. | Unit bila murni, HTTP, browser |
| TEST-EXPORT-001 | Ekspor transaksi dan master | Orders/retur/produk/customer dan master sales; isi baris include/exclude tepat, bukan header saja; CSV/TSV/XML sesuai format nyata; Unicode, delimiter, kutip/newline; formula injection dengan whitespace; data kosong/relasi hilang; hak kasir vs admin; download browser. | HTTP, browser |
| TEST-STAFF-001 | Manajemen kasir | CRUD/status/avatar; User–Cassier sinkron saat nama/email/password berubah; unique lintas tabel; active/deactive memengaruhi login dan notifikasi; kegagalan salah satu penulisan rollback; delete/bulk tidak menghapus akun role lain. | HTTP, browser |
| TEST-ADMIN-CUSTOMER-001 | Manajemen pelanggan | CRUD/filter/status/export/bulk; nomor 08/62/+62 dan nomor mirip tidak salah tertaut; akun/customer terpisah; block/unblock sesi aktif; metrik order/spent tidak menerima nilai tidak sah; delete mempertahankan histori sesuai kontrak. | Unit bila murni, HTTP, browser |
| TEST-BANNER-001 | Banner/promosi | CRUD, posisi/urutan/status/toggle/filter/bulk; gambar; URL internal/http(s) sah vs javascript/data/protocol-relative; konten legacy berbahaya tidak executable; public page mengikuti perubahan. | HTTP, browser |
| TEST-CONTACT-001 | Kontak dan inbox admin/kasir | Validasi/sanitasi/throttle form HTML/AJAX; notifikasi admin; read/status Dibaca/Dibalas tidak mundur; filter/count; kasir tidak delete; bulk invalid; tampilan pesan tidak menjalankan XSS. Status Dibalas tidak dianggap otomatis mengirim email balasan. | HTTP, browser |
| TEST-SETTINGS-001 | Profil staf dan toko | Profil sendiri/unique/password/avatar; sinkron identitas kasir; admin-only store/bank; sanitasi rekening; kontak/WA/Instagram; null/kosong/omitted; cache request/sesi lain; nilai konsisten pada kontak, checkout dan invoice. | Unit bila murni, HTTP, browser |
| TEST-INTEGRATION-001 | Notifikasi, cache dan keamanan lintas batas | Penerima admin/kasir aktif, deduplikasi dan tanpa penerima; OTP melalui Brevo HTTP, notifikasi testing melalui mail, produksi melalui jalur yang berbeda; kegagalan transport; cache miss/hit/invalidation termasuk database cache dan serializable_classes=false; IDOR/XSS/upload/formula regression lama tetap terlindungi. | HTTP, integration, browser |

## 5. Isolasi dan infrastruktur sebelum rewrite

1. Tambahkan factory/state yang benar-benar dipakai: role user, kasir aktif/nonaktif, customer blocked, produk showcase/kustom/habis/expired, diskon, order lifecycle, alamat, retur, banner dan expiry record.
2. Pertahankan `RefreshDatabase` untuk test persistence; unit murni tidak memakai DB. Fixture kecil, deterministik, tidak bergantung seeder demo atau data lokal.
3. Pastikan database test tidak mungkin menunjuk database aplikasi: konfigurasi eksplisit, DB_URL terisolasi, fail-fast saat target tidak aman. Lane DB/browser memakai database testing khusus, bukan database aplikasi atau production.
4. Larang outbound HTTP tak terduga dengan `Http::preventStrayRequests()` dan fake terbatas pada provider yang diuji. Set key testing eksplisit, jangan mewarisi key lokal. Brevo perlu `Http::fake()`, bukan hanya `Mail::fake()`.
5. Gunakan storage/mail/queue fake pada batas yang relevan; jangan mock controller, model inti, harga, atau stok yang sedang dibuktikan. Tidak menulis avatar/upload ke direktori publik nyata.
6. Jangan menonaktifkan auth/role/ownership secara global. Feature test standar boleh mengikuti perilaku CSRF testing Laravel, tetapi proteksi CSRF harus dibuktikan oleh server/browser runtime terisolasi yang benar-benar menegakkan middleware. Menghapus `withoutMiddleware` saja belum menjadi bukti CSRF bekerja.
7. Waktu dibekukan untuk OTP/expiry/promo/report; pulihkan clock, konfigurasi, global library state, session dan localStorage di akhir kasus.
8. Tambahkan runner browser secara terpisah. Jalankan aplikasi Laravel dengan asset build testing; Vite dev server saja bukan server aplikasi. DB dipersist untuk browser dan direset terisolasi; jangan memakai SQLite `:memory:` lintas proses.
9. Uji concurrency melalui dua koneksi/proses dengan sinkronisasi deterministik dan timeout pendek, bukan sleep/race acak. SQLite tidak menjadi bukti row locking MySQL/MariaDB.

## 6. Urutan implementasi dan dependensi

| Tahap | Prasyarat | Pekerjaan | Kriteria keluar |
|---|---|---|---|
| A — Kontrak dan pemetaan | Tidak ada | Pecah kelompok TEST-ID menjadi kasus; petakan kontrak lama ke pengganti; putuskan aturan ambigu pada bagian 7. | Setiap fitur punya kasus positif/negatif/batas/akses; setiap kontrak regresi lama punya tujuan migrasi atau alasan tidak relevan. |
| B — Fondasi | A untuk kontrak lingkungan | Isolasi DB/provider/storage/waktu; factory/state minimum; penataan folder; runner browser dan lane DB terpisah. | Kasus nyata minimal membuktikan isolasi dan runner bekerja; tidak ada akses provider/DB/upload lokal tak sengaja. |
| C — Identitas dan akses | B | Login/logout, registrasi/OTP/Google, blocked/deactive, role matrix, ownership, profile dan alamat. | Akses sah bekerja; akses silang/eskalasi ditolak tanpa perubahan bisnis tak sah; browser login/form terverifikasi. |
| D — Katalog dan stok | C | Produk/kategori/diskon/expiry, public catalog/detail/search, banner dan keranjang. | Harga/stok/promo konsisten dari admin ke pelanggan; batas waktu dan file lifecycle terlindungi. |
| E — Transaksi kritis | D | Checkout online/POS, ongkir, Midtrans, proof, order/cancel/restore, invoice dan retur. | Total otoritatif; tidak oversell; restore/callback idempoten; state dan rollback sesuai kontrak; perjalanan browser nyata lulus. |
| F — Operasional dan pelaporan | E | Dashboard/report/export, kasir/customer management, inbox/notifikasi, settings dan cache. | Angka dan filter rekonsiliasi; histori dan batas keuangan role terlindungi; perubahan setting/cache terlihat konsisten. |
| G — Penutupan penggantian | Seluruh tahap | Hapus sisa test placeholder/markup/wiring dan suite lama yang kontraknya telah digantikan; perbarui runner/registry; review Standards dan Spec. | Tidak ada suite legacy mati; setiap kasus wajib memiliki bukti dan command yang dapat direproduksi. |

Pada C–F, penggantian dilakukan per fitur, bukan menunggu G untuk semua penghapusan:

1. Catat kontrak lama yang bernilai.
2. Tulis kasus baru yang membuktikan perilaku publik, bukan teks source/class HTML.
3. Untuk bug/aturan yang belum terpenuhi: satu red-green-refactor slice, pastikan gagal karena perilaku yang benar lalu perbaiki seminimal mungkin. Perubahan produksi bukan bagian otomatis dari rencana rewrite ini; cacat/kontrak baru harus tercatat eksplisit sebelum diubah.
4. Untuk perilaku existing yang benar, test baru boleh langsung hijau; jangan sengaja merusak produksi untuk memalsukan tahap red.
5. Setelah edit slice selesai, jalankan file fitur terkait dan test caller yang terdampak. Jangan menjalankan seluruh suite untuk perubahan satu fitur.
6. Hapus test lama fitur itu dalam cutover yang sama setelah kontraknya dipetakan; jalankan kembali check terarah sesudah penghapusan terakhir.
7. Pindahkan assertion JS/markup ke tindakan browser nyata. Buang assertion implementation-only, jangan menyalin atau menggantinya dengan substring baru.

Kontrak lama yang wajib ditelusuri khusus: `Wave2SecurityAndCheckoutTest.php`, `Wave3StockSchemaAndReportTest.php`, `Wave4XssPerformanceAndCleanupTest.php`, seluruh stock/order/payment-proof/access tests. Nama Wave diganti kelompok domain; riwayat risiko tidak dihapus bersama nama file.

## 7. Keputusan bisnis yang tidak boleh ditebak

Pemetaan kode menemukan area berikut membutuhkan expected behavior eksplisit sebelum assertion final. Ini bukan alasan menghentikan seluruh pekerjaan; lanjutkan kontrak lain yang sudah jelas.

- **State machine pesanan/pembayaran:** transisi legal, override admin/kasir, paid→pending, reopen canceled, koreksi total, dan perlakuan settlement yang datang setelah cancel/restore.
- **Expiry/stok:** batas awal/akhir tanggal dan timezone; makna legacy `Tersedia = 99`; restock dengan tanggal lama; pemulihan barang yang sudah expired; aturan batch bila memang diperlukan bisnis.
- **Idempotensi checkout:** double-click versus dua pembelian sengaja; saat ini jangan menganggap semua request ulang otomatis satu order.
- **POS:** penolakan produk kustom/expired melalui POST langsung dan kebijakan cart campuran invalid; quantity pecahan tidak boleh diam-diam dijadikan harapan tanpa keputusan.
- **Retur/refund:** status/kuantitas/duplikasi, titik awal batas 24 jam, dampak stok dan pengakuan uang. Jangan mengasumsikan accepted otomatis refund/restock.
- **Laporan:** arti omzet/penerimaan/ongkir/diskon/kerugian, status yang dihitung, snapshot historis dan scope filter retur/expiry; sentinel stok legacy bukan angka penjualan riil tanpa aturan.
- **Delete dan ekspor:** hard-delete vs arsip untuk data terpakai, pengaruh metrik/histori, filter ekspor sama dengan daftar atau seluruh cakupan.
- **Identitas dan privasi:** hubungan stabil User–Cassier–Customer, larangan link karena nomor/nama mirip, snapshot alamat order, dan cakupan informasi keuangan yang boleh dilihat kasir.
- **Partial failure:** order/stok/profile/address/file harus menyisakan state apa jika DB/storage/provider gagal; pengiriman notifikasi gagal tidak disamakan dengan transaksi gagal secara otomatis.
- **Settings:** makna kosong/null/nonaktif, sumber kebenaran password staf dan kontak/bank, konsistensi cache/session terhadap nilai tersanitasi.

## 8. Perintah verifikasi

Jalankan dari root repository. Gunakan PHP 8.3+ dengan `pdo_sqlite`; browser membutuhkan Node.js, dependency npm dan Chromium Playwright.

```bash
php vendor/phpunit/phpunit/phpunit tests/Unit --no-progress
php vendor/phpunit/phpunit/phpunit tests/Feature/Identity --no-progress
php vendor/phpunit/phpunit/phpunit tests/Feature/Catalog --no-progress
php vendor/phpunit/phpunit/phpunit tests/Feature/Content --no-progress
php vendor/phpunit/phpunit/phpunit tests/Feature/Commerce --no-progress
php vendor/phpunit/phpunit/phpunit tests/Feature/Operations --no-progress
php vendor/phpunit/phpunit/phpunit tests/Feature/Security --no-progress

npm run build
npx playwright install chromium
node node_modules/@playwright/test/cli.js test tests/e2e/<fitur>.spec.js
```

Target DB harus sudah dibuat khusus pengujian; **jangan** memakai database aplikasi. Runner menolak nama tanpa suffix `_testing`, konfigurasi tidak eksplisit, engine bukan MySQL 8, atau reset tanpa otorisasi. Akun memerlukan hak schema pada database tersebut dan baca `performance_schema` untuk observasi lock. Contoh bash berikut mengizinkan `migrate:fresh` hanya pada target testing:

```bash
DB_INTEGRATION_CONNECTION=mysql DB_INTEGRATION_HOST=127.0.0.1 \
DB_INTEGRATION_PORT=3306 DB_INTEGRATION_DATABASE=zyhcorner_testing \
DB_INTEGRATION_USERNAME=root DB_INTEGRATION_PASSWORD= DB_INTEGRATION_RESET=1 \
php vendor/phpunit/phpunit/phpunit --configuration phpunit.integration.xml --testdox
```

Script Composer `test:unit`, `test:identity`, `test:catalog`, `test:commerce`, `test:operations`, `test:security`, `test:integration` dan npm `test:e2e` tersedia. Gunakan file/node terarah saat mengubah satu fitur. `composer test` mencakup unit+HTTP; lane database dan browser selalu eksplisit/terpisah.

Line coverage belum diukur; tidak ada persentase yang diklaim. Pakai Xdebug/PCOV jika pengukuran diperlukan. Bukti lulus per kelompok tidak berarti semua kombinasi bisnis telah ditentukan.

### Bukti eksekusi pasca-cutover

PHP 8.3.28 / PHPUnit 11.5.58; kelompok dijalankan terpisah setelah edit terakhir kelompoknya. Angka mencakup ekspansi data provider, bukan sekadar jumlah metode.

| Kelompok / command di atas | Test lulus | Assertions | Bukti utama |
|---|---:|---:|---|
| Unit | 18 | 19 | Batas harga diskon; escaping formula/whitespace spreadsheet. |
| Identity | 208 | 1412 | Login/role/OTP/OAuth/blocked; profil, alamat, ownership dan sinkronisasi. |
| Catalog | 107 | 735 | Katalog/admin CRUD, filter, promo, expiry, detail dan custom text. |
| Content | 25 | 188 | Halaman publik dan lifecycle banner. |
| Commerce | 156 | 941 | Checkout/POS, shipping, gateway, proof, cancel/restore, invoice, retur. |
| Operations | 75 | ≥471 | Dashboard/report/export, staff/customer, settings, inbox/notifikasi, file safety. |
| Security | 8 | ≥237 | Penolakan route/method, geocoder, rendered XSS dan invalidasi cache stok. |
| MySQL integration | 18 | 181 | FK/cascade/snapshot/unique rollback; last-stock race, restore-once, POS restock-vs-sale, rollback multi-item dan lock runner sepanjang suite. |
| Browser Chromium — base | 26 | — | Auth/CSRF, search/cart, COD checkout/alamat/ongkir, POS/restock, kategori CRUD, ekspor/notifikasi, FAQ, alamat pelanggan, proof upload dan retur. |
| Browser Chromium — identity/provider tambahan | 10 | — | Registrasi/OTP/resend/lockout; OAuth hybrid API/browser; GPS izin ditolak/koordinat berhasil; gateway pending/error/close; invoice popup, print media dan PDF. |
| Browser Chromium — staff/lifecycle tambahan | 7 | — | Produk/banner create/edit, edit pelanggan, proof approve/reject, pembatalan dan retur create/status/delete. |

### Indeks TEST-ID ke bukti executable

Status `covered` di sini berlaku pada perilaku yang disebutkan pada file dan bukti kelompok, bukan semua kombinasi tak terbatas. `unverified` berarti masih ada dimensi wajib/keputusan terbuka pada baris kontrak asal.

| TEST-ID | Lokasi bukti utama | Penilaian |
|---|---|---|
| TEST-AUTH/OTP/OAUTH/ACCESS-001 | `Identity/{LoginSession,Registration,OtpVerification,GoogleAuthentication,RoleAccess,AccountStatus}Test.php`; `Security/ProtectedRouteBoundaryTest.php`; browser auth | HTTP covered; browser auth/CSRF terpisah, browser OTP/OAuth belum lengkap. |
| TEST-PUBLIC/CATALOG/CART-001 | `Content/PublicPagesTest.php`; `Catalog/{StorefrontCatalog,HomeCollections,ProductDetail,CustomCakeTextCheckout}Test.php`; browser catalog/FAQ | HTTP covered; cart memerlukan bukti browser, bukan assertion source JS. |
| TEST-CHECKOUT/SHIPPING/MIDTRANS-001 | `Commerce/{Checkout,Shipping,GatewayPayment}Test.php`; `Integration/StockTransactionsTest.php`; browser checkout | Jalur normal/penolakan/nominal/callback covered; kebijakan settlement sesudah cancel unverified. |
| TEST-PROOF/CUSTOMER-ORDER/ADMIN-ORDER-001 | `Commerce/{PaymentProof,CustomerOrders,OrderLifecycle,AdminOrders}Test.php` | covered untuk jalur teruji; update-proof bypass, invoice senama dan race verifikasi unverified/terbuka. |
| TEST-ADDRESS-001 | `Identity/{AddressBook,CustomerProfile}Test.php`; browser customer | CRUD/ownership/sinkron default covered; rollback DB/file lintas penulisan belum lengkap. |
| TEST-CUSTOMER-RETURN/ADMIN-RETURN-001 | `Commerce/{CustomerReturns,AdminReturns}Test.php`; browser customer | Alur normal/akses/batas/input covered; pengajuan bersamaan, failure atomik dan refund/restock unverified. |
| TEST-ADMIN-PRODUCT/CATEGORY/DISCOUNT/EXPIRY-001 | `Catalog/{ProductManagement,CategoryManagement,DiscountManagement,ExpiryManagement,StaffListingAccess}Test.php`; `Unit/Pricing/DiscountPriceTest.php` | CRUD/input/role/kompatibilitas covered; kebijakan expiry bisnis perlu konfirmasi. |
| TEST-POS-001 | `Commerce/PointOfSaleTest.php`; `Integration/StockTransactionsTest.php`; browser pos | Harga/stok/transaksi/restock covered; input langsung kustom/expired/pecahan/campuran unverified. |
| TEST-REPORT/EXPORT-001 | `Operations/{AdminDashboard,ReportFilters,ExportRows,AdminExport,OperationsRegression}Test.php`; `Unit/Operations/SpreadsheetSafetyTest.php`; browser admin download | Filter/angka/snapshot/escaping covered; kebijakan pengakuan refund mengikuti keputusan bisnis. |
| TEST-STAFF/ADMIN-CUSTOMER/CONTACT/SETTINGS/INTEGRATION-001 | `Operations/*Test.php`; `Security/{GeolocationBoundary,StockCacheConsistency,RenderedPayloadSecurity}Test.php` | Jalur HTTP/cache/notifikasi/keamanan covered; tidak menyatakan seluruh partial failure dan live transport teruji. |
| TEST-BANNER-001 | `Content/BannerManagementTest.php` | CRUD/filter/status/link/file dan tampilan publik covered pada HTTP; interaksi admin browser belum menyeluruh. |


Nama test yang konkret beserta data providernya adalah registry kasus atomik yang executable. Mapping kontrak test lama:

| Sumber lama | Tujuan aktif |
|---|---|
| RegisterOtp, GoogleAuth, CustomerBlockedLogin, CassierRedirect/AccessControl | `Identity/{Registration,OtpVerification,GoogleAuthentication,AccountStatus,LoginSession,RoleAccess}Test.php` |
| CustomerSettings/AddressManagement/Dashboard | `Identity/{CustomerProfile,AddressBook}Test.php`, `Commerce/CustomerOrdersTest.php` |
| ShopStockPriority, SignatureProducts, CustomProducts, ProductDetailStockInfo, CustomCakeText | `Catalog/{StorefrontCatalog,HomeCollections,ProductDetail,CustomCakeTextCheckout}Test.php` |
| AdminFilterStandardization, AdminCustomProducts, AdminDiskon, ExpiredProducts | `Catalog/{StaffListingAccess,ProductManagement,CategoryManagement,DiscountManagement,ExpiryManagement}Test.php` |
| AboutUs, Faq, ContactUs, AdminBanner | `Content/{PublicPages,BannerManagement}Test.php`, browser `faq.spec.js` |
| CheckoutDesign, ProductStockReduction, OrderStockManagement, BiteshipService | `Commerce/{Checkout,PointOfSale,OrderLifecycle,Shipping}Test.php`, `Integration/StockTransactionsTest.php` |
| AdminOrder, BankTransferPaymentProof, OrderConfirmationWorkflow, Pembayaran, OrderHistory/DetailLayout, AdminReturStatus | `Commerce/{AdminOrders,PaymentProof,GatewayPayment,CustomerOrders,CustomerReturns,AdminReturns}Test.php` |
| Test operasional existing | `Operations/*Test.php`; kontrak bernilai dipertahankan, assertion markup global diganti dataset/aksi nyata. |
| Wave2/Wave3/Wave4 | `Commerce` (otoritas nominal, ownership, stock/callback/cancel), `Operations` (report/export/database cache), `Security` (akses, XSS/cache), browser (JS/cart/CSRF), `Integration` (FK/locking/rollback). |
| Unit ExampleTest | Dihapus: `assertTrue(true)` bukan kontrak; aturan murni berada di `Unit/{Pricing,Operations}`. |

Perubahan aplikasi yang ditemukan melalui regresi dan disetujui: `AuthController` menangani koneksi Google gagal; penghapusan alamat default menyinkronkan `User.alamat` dan `Customer.location`. Tidak mengubah kebijakan refund/restock/transisi yang belum diputuskan.

### Temuan yang ditutup setelah izin eksekusi bertahap

| Temuan | Perbaikan dan bukti pascaperbaikan | Status |
|---|---|---|
| Bypass transfer manual melalui update umum | Guard Paid/fulfillment, larangan downgrade/reopen, transaksi dan lock state terbaru. `AdminOrdersTest.php` 16 test/319 assertions; jalur proof diverifikasi browser dan MySQL. | Ditutup untuk kasus regresi terdaftar. |
| Invoice memakai identitas pelanggan senama atau profil terbaru menggantikan tujuan snapshot | Ownership hanya `user_id`; snapshot alamat/telepon/GPS diprioritaskan. Regresi namesake dan perubahan alamat di `AdminOrdersTest.php`; invoice popup/PDF Chromium teruji. | Ditutup untuk kasus regresi terdaftar. |
| Checkbox tidak mengikuti query scalar | Normalisasi scalar/array dipakai SQL dan checkbox. Browser notifikasi, reload, combined filter, reset lulus. | Ditutup. |
| Form edit retur tersembunyi | Modal detail/edit menjadi sibling. Browser dua retur menguji edit, persistensi reload, isolasi baris, status/delete. | Ditutup. |

Penguatan assertion pascareview telah diverifikasi: `ProtectedRouteBoundaryTest.php` **2 test / 398 assertions** (target admin/daftar route pelanggan tidak dipilih berdasarkan keberadaan middleware auth), `OperationsRegressionTest.php` **6 test / 45 assertions** (tidak ada email terpisah yang boleh terkirim ke kasir nonaktif).

### Bukti browser tambahan dan batas simulasi

Sesudah perubahan terakhir harness, `identity-flow.spec.js` **6**, `provider-flow.spec.js` **4**, `auth.spec.js` **9**, `checkout.spec.js` **3** lulus, masing-masing dijalankan melalui `npx playwright test tests/e2e/<file>.spec.js`. `staff-flows.spec.js` + `lifecycle.spec.js` **7** lulus; regresi `customer.spec.js` + `admin.spec.js` + `pos.spec.js` **8** lulus. Base catalog **5** dan FAQ **1** sebelumnya lulus; total skenario browser unik **43**, bukan satu klaim full-suite run.

- OTP dibaca dari capture transport Brevo pada temporary runtime, bukan mengubah session/DB aplikasi. Form dan state Laravel tetap nyata.
- OAuth memakai hybrid API/browser: state asli dibuat controller dengan cookie browser bersama, provider consent diintersep lalu kembali ke callback asli. Bukan bukti full click-navigation Google live.
- Gateway menggunakan SDK/halaman provider simulasi eksplisit untuk pending/error/close; tidak membuat aplikasi tampak sukses atau memalsukan settlement. Keamanan nominal/signature/settlement diuji pada HTTP, bukan pembayaran live.
- GPS memakai permission/geolocation browser dan geocoder transport simulasi. Map tiles/provider live tidak diuji.
- Print dibuktikan lewat popup invoice, print media dan PDF Chromium; printer fisik/native dialog tetap di luar bukti.
- Tidak ada UI tambah pelanggan pada halaman admin existing; HTTP create teruji, browser hanya edit. Edit retur telah diverifikasi setelah perbaikan struktur modal.
- `TEST-TRACKING-001` memeriksa modal detail, riwayat, dan dashboard: status dikemas menunggu pengiriman; dikirim mengaktifkan satu tahap **Dalam Pengiriman**; selesai menuntaskan pengiriman. Langkah kurir dialokasikan/picked-up terpisah dan waktu penjemputan buatan dihapus. Modal memakai status pengiriman/selesai, bukan angka `status_step` yang berarti tahap pemrosesan pesanan.


Keputusan tahap 5 disetujui pengguna: POS menolak kustom/expired/quantity noninteger dan seluruh cart campuran invalid; expired sejak awal tanggal toko, restock expired wajib tanggal setelah hari ini; settlement setelah cancel dicatat Paid namun order tetap batal tanpa pengurangan stok ulang/refund otomatis; status retur tidak otomatis refund/restock. DB bisnis atomik, upload gagal tidak boleh meninggalkan mutasi bisnis, file baru dibersihkan bila DB gagal, notifikasi gagal tidak membatalkan transaksi tersimpan. Lock state terbaru melindungi proof/cancel dan duplikasi retur. Bukti tambahan: `PointOfSaleTest`, `ProductManagementTest`, `ExpiryManagementTest`, `GatewayPaymentTest` (38/316), `PaymentProofTest` (29/226), `OrderLifecycleTest` (17/121), `CustomerReturnsTest` (15/107); MySQL `ProofTransactionsTest` (16/273), `ReturnSubmissionTransactionsTest` (6/81), caller `StockTransactionsTest` (6/69). Ini hasil file terarah terpisah, bukan total baru full-suite. Jendela retur tetap memakai kontrak 24 jam existing; provider live tetap di luar bukti.




## Regresi temuan browser lokal

- Filter retur: `AdminReturnsTest.php` (5 test / 119 assertions); `TEST-RETURN-ADMIN-001` membuktikan omitted/kosong/All, status valid, reload dan reset lewat UI.
- Snapshot gambar: `CustomerOrdersTest.php` (15 / 92) mencakup dashboard, riwayat dan detail, URL lokal lama, URL eksternal serta file hilang; browser `legacy local order snapshot loads on desktop and mobile` membuktikan gambar benar-benar dimuat.
- FAQ: `PublicPagesTest.php` (4 / 19); `TEST-PUBLIC-001` diperluas untuk Tab/Enter/Space, state panel dan filter/search.
- Expiry: `ProductManagementTest.php` (47 / 397) menguji kemarin/hari ini/besok pada create dan restock, feedback serta tidak adanya mutasi invalid. Bukti browser terbaru dicatat di `HASIL-UJI-BROWSER-LOKAL.md`.
- Runner `npx playwright test tests/e2e/faq.spec.js tests/e2e/customer.spec.js tests/e2e/lifecycle.spec.js`: **10 lulus** pada runtime SQLite terisolasi port 8765; bukan pengujian ulang seluruh suite atau bukti DB aplikasi port 8000.
- Browser expiry `npx playwright test tests/e2e/staff-flows.spec.js --grep TEST-PRODUCT-001`: **1 lulus**, mencakup feedback tanggal kemarin/hari ini dan koreksi besok; total browser terarah **11 lulus**.

## 9. Kriteria selesai

- Semua fitur pada matriks memiliki kasus terdaftar beserta input/output, status, file/node, command dan hasil aktual.
- Seluruh aturan akses/ownership dan transisi transaksi kritis memiliki kasus berhasil serta penolakan/batas; setiap kontrak lama bernilai telah dimigrasikan.
- Assertion membuktikan hasil bisnis dan efek samping; HTTP 200, file test ada, atau jumlah test bertambah bukan bukti cukup.
- Test deterministic dan independen; tidak mengirim pembayaran/email nyata atau menyentuh database/file aplikasi.
- Browser membuktikan interaksi JS penting termasuk cart, checkout, POS, modal/form, upload, filter dan download; kegagalan menyimpan screenshot/trace yang relevan.
- Lane DB target membuktikan constraint/rollback/konkurensi yang tidak dapat dibuktikan SQLite.
- Tidak ada skipped test untuk menyembunyikan cacat, test sementara, fallback palsu, atau expected result yang menyalin bug.
- Coverage skenario wajib lengkap terhadap matriks yang disepakati; line coverage digunakan mencari celah tambahan, bukan pengganti bukti perilaku. Target persentase baru ditetapkan setelah baseline terukur dan scope jelas.
- Bukti provider yang disimulasikan dibedakan dari sandbox live. Bagian yang belum teruji tetap `unverified`, tidak dilabel lulus.
- Suite lama selesai diganti; infrastruktur yang masih diperlukan dipertahankan; tidak ada perubahan bisnis tersembunyi demi membuat test hijau.
