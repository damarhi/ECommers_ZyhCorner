# Laporan Hasil Pengujian ZYH Corner

Tanggal: **1 Desember 2026**  
Status eksekusi akhir: **LULUS untuk seluruh kelompok test yang dijalankan**.  
Status kesiapan aplikasi: **belum dapat dinyatakan bebas cacat**, karena temuan terbuka dan batas cakupan di bawah.

Pembaruan pascaperbaikan: angka baseline di bawah adalah histori, bukan rerun sesudah perubahan terbaru. Empat temuan browser lokal sudah diperbaiki; verifikasi terarah HTTP **71 test / 627 assertions lulus** dan browser FAQ/customer/lifecycle **10 lulus**. Rincian serta batas bukti target port 8000 tersedia di `HASIL-UJI-BROWSER-LOKAL.md`.

## 1. Ringkasan

Pengujian dijalankan ulang pada sesi ini, bukan menyalin hasil sesi sebelumnya. Unit/HTTP dijalankan per domain, integrasi memakai database MySQL testing khusus, dan browser dijalankan per file secara serial.

| Lapisan | Test lulus | Gagal pada eksekusi akhir | Assertions |
|---|---:|---:|---:|
| Unit + HTTP Laravel | 597 | 0 | 4.188 |
| Integrasi MySQL | 18 | 0 | 181 |
| Browser Chromium | 43 | 0 | Tidak dihitung oleh reporter Playwright |
| **Total** | **658** | **0** | **4.369 PHPUnit** |

Semua perintah eksekusi akhir berakhir dengan **exit code 0**. Tidak ada perubahan kode aplikasi atau test untuk membuat hasil ini lulus. Persentase line coverage tidak diukur.

## 2. Lingkungan dan isolasi

- PHP **8.3.28**, PHPUnit **11.5.58**.
- Konfigurasi unit/HTTP: `phpunit.xml`, SQLite `:memory:`; HTTP eksternal tak terduga dilarang.
- Konfigurasi integrasi: `phpunit.integration.xml`, target **`zyhcorner_testing`** pada MySQL lokal port 3306. Runner mewajibkan suffix `_testing`, konfigurasi eksplisit dan izin reset; memakai transaksi/row locking InnoDB serta lock runner sepanjang suite.
- Browser: Playwright Chromium, satu worker, tanpa retry; server Laravel lokal port 8765, database SQLite dan storage pada temporary directory terisolasi. CSRF runtime aktif.
- Provider email, OAuth, pembayaran dan geocoder disimulasikan pada batas transport. Tidak ada pengiriman email atau pembayaran nyata.
- Browser memakai asset build yang sudah tersedia; build baru, lint, static analysis dan security scan baru bukan bagian eksekusi laporan ini.

## 3. Hasil unit dan HTTP

Perintah untuk setiap baris:

```bash
php vendor/phpunit/phpunit/phpunit tests/<lokasi> --no-progress
```

| Lokasi | Test | Assertions | Waktu PHPUnit | Hasil |
|---|---:|---:|---:|---|
| `Unit` | 18 | 19 | 0,033 detik | LULUS |
| `Feature/Identity` | 208 | 1.412 | 15,358 detik | LULUS |
| `Feature/Catalog` | 107 | 735 | 7,386 detik | LULUS |
| `Feature/Content` | 25 | 188 | 1,130 detik | LULUS |
| `Feature/Commerce` | 156 | 941 | 11,463 detik | LULUS |
| `Feature/Operations` | 75 | 473 | 2,697 detik | LULUS |
| `Feature/Security` | 8 | 420 | 1,004 detik | LULUS |

Cakupan utama: harga diskon dan formula spreadsheet; login/OTP/OAuth/role/ownership; profil dan alamat; katalog/promo/expiry; checkout/POS/shipping; gateway/proof/pesanan/retur; laporan/export/settings/notifikasi; route boundary, XSS dan cache.

## 4. Hasil integrasi MySQL

```bash
DB_INTEGRATION_CONNECTION=mysql DB_INTEGRATION_HOST=127.0.0.1 \
DB_INTEGRATION_PORT=3306 DB_INTEGRATION_DATABASE=zyhcorner_testing \
DB_INTEGRATION_USERNAME=root DB_INTEGRATION_PASSWORD= DB_INTEGRATION_RESET=1 \
php vendor/phpunit/phpunit/phpunit --configuration phpunit.integration.xml --testdox
```

**18 test, 181 assertions, 19,732 detik, exit code 0.** Contoh command memakai kredensial lingkungan testing lokal; jangan mengarahkannya ke database aplikasi. `RESET=1` mengizinkan pembangunan ulang schema database testing tersebut.

Perilaku yang terbukti:

- Lock suite bertahan saat koneksi Laravel diputus/disambungkan ulang dan menolak runner pesaing.
- Tujuh kasus foreign key orphan ditolak tanpa menyimpan child.
- Cascade/null-on-delete sesuai kontrak, sementara snapshot histori order tetap tersedia.
- Duplikasi nomor order membatalkan perubahan stok sebelumnya dalam transaksi.
- Dua order tidak dapat sama-sama membeli stok terakhir.
- Pemulihan order bersamaan mengembalikan stok hanya sekali.
- Penjualan yang menunggu restock menggunakan kuantitas baru yang sudah commit.
- Kegagalan item berikutnya membatalkan stok item sebelumnya dan order.
- Pemulihan stok dan penanda idempotensi rollback bersama, lalu dapat dicoba ulang.

## 5. Hasil browser

Perintah untuk setiap file:

```bash
node node_modules/@playwright/test/cli.js test tests/e2e/<nama>.spec.js
```

| File | Test lulus | Durasi reporter | Perilaku utama |
|---|---:|---:|---|
| `auth.spec.js` | 9 | 1,5 menit | Login/logout, role, blocked/inactive, CSRF |
| `catalog.spec.js` | 5 | 42,1 detik | Search/detail, cart/persist, sold-out/custom, XSS |
| `checkout.spec.js` | 3 | 50,2 detik | Alamat, summary/pickup/COD, validasi form |
| `admin.spec.js` | 3 | 1,0 menit | Kategori CRUD, export, navigasi filter notifikasi |
| `pos.spec.js` | 2 | 30,5 detik | Cart POS, penjualan/stok, restock |
| `customer.spec.js` | 3 | 1,1 menit | Alamat CRUD/default, proof upload/replacement, retur |
| `faq.spec.js` | 1 | 11,1 detik | Accordion, kategori/search, empty state |
| `identity-flow.spec.js` | 6 | 1,4 menit | Registrasi/OTP/resend/lockout, OAuth hybrid |
| `provider-flow.spec.js` | 4 | 58,0 detik | GPS denied/success, gateway pending/error/close, invoice PDF |
| `staff-flows.spec.js` | 3 | 1,1 menit | Produk/banner create/edit, edit pelanggan |
| `lifecycle.spec.js` | 4 | 1,5 menit | Approve/reject proof, cancel order, retur create/status/delete |
| **Total** | **43** | — | Seluruh file exit code 0 |

Durasi adalah keluaran reporter per file, bukan benchmark performa aplikasi dan bukan waktu satu full-suite run.

### Gangguan eksekusi dan penanganan

Pemanggilan awal melalui shell loop mengalami timeout orchestration: loop PHPUnit berhenti pada label Unit (240 detik), dan loop browser berhenti pada label auth (600 detik). Log browser sudah menunjukkan kasus auth lulus, tetapi penyelesaian proses loop tidak dapat dipakai sebagai bukti exit sukses. Eksekusi diselesaikan menggunakan subprocess langsung dengan batas waktu per file; seluruh kelompok akhir mencapai exit code 0. Satu batch subprocess browser juga mencapai batas waktu induk setelah lima file selesai; file tersisa kemudian dijalankan terpisah. Tidak ada assertion aplikasi yang diubah atau kegagalan test yang disembunyikan.

## 6. Temuan aplikasi terbuka

Temuan berikut berasal dari review/pengujian sebelumnya dan **tidak diperbaiki**, sesuai keputusan report-only. Hasil hijau di atas tidak membuktikan temuan ini sudah hilang.

| Prioritas | Temuan | Lokasi | Status bukti |
|---|---|---|---|
| Tinggi | Update pesanan umum dapat menandai transfer manual Paid/dikemas tanpa jalur verifikasi proof. | `app/Http/Controllers/Admin/PesananController.php:75–90` | Temuan review statis; kontrak penolakan belum terbukti. |
| Tinggi | Invoice minim identitas dapat mengambil telepon/alamat user lain hanya karena nama sama. | `app/Http/Controllers/Admin/PesananController.php:247–266` | Temuan review statis; regresi privasi jalur ini masih terbuka. |
| Sedang | Checkbox status tidak mengikuti query scalar dari notifikasi, walaupun tabel terfilter. | `resources/views/Admin/kelola_penjualan/orders.blade.php:62` | Teramati pada browser sebelumnya; report-only. |
| Sedang | Modal edit retur berada dalam modal detail tersembunyi sehingga form tidak terlihat. | `resources/views/Admin/kelola_penjualan/returs.blade.php:421–425` | Teramati pada browser sebelumnya; edit browser belum terverifikasi. |

## 7. Batas cakupan

- “658 lulus” adalah hasil kasus executable saat ini, bukan bukti semua kombinasi input/aturan bisnis telah tercakup.
- OAuth adalah hybrid API/browser dengan cookie/state asli dan provider simulasi; bukan consent Google live end-to-end.
- Gateway browser membuktikan pending/error/close, bukan charge/settlement live. Signature/nominal/settlement diuji pada lapisan HTTP.
- GPS/geocoder disimulasikan; map tiles/provider live tidak diverifikasi.
- Invoice menghasilkan PDF Chromium dan memeriksa print media; printer fisik/native print dialog tidak diuji.
- Admin pelanggan tidak memiliki UI create existing; HTTP create dan browser edit teruji.
- Kebijakan POS direct POST kustom/expired/quantity pecahan/cart campuran, settlement setelah cancel, refund/restock retur, partial failure file/DB, race proof-confirm/reject/cancel dan pengajuan retur bersamaan masih memerlukan keputusan atau bukti tambahan. Detail ada di `TESTS.md`.

## 8. Bukti yang disimpan

Log eksekusi tersedia di `storage/logs/test-report/`:

- `Unit.log`, `Identity.log`, `Catalog.log`, `Content.log`, `Commerce.log`, `Operations.log`, `Security.log`.
- `mysql.log`.
- `browser-<nama>.log`; eksekusi auth final: `browser-auth-final.log`.

Artefak browser berada di `tests/BrowserSupport/artifacts/`. Output Playwright dapat ditimpa oleh file test berikutnya; log per file di atas dipisahkan agar bukti ringkasan tetap tersedia.

## 9. Kesimpulan

**Seluruh test executable yang dijalankan ulang selesai lulus: 658 test, tanpa kegagalan pada eksekusi akhir.** Gangguan shell/orchestration telah dibedakan dari hasil assertion. Aplikasi belum direkomendasikan dinyatakan bebas cacat atau seluruh kriteria cakupan terpenuhi sampai temuan keamanan/UI dan aturan yang belum terverifikasi ditangani.
