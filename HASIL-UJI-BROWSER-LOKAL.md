# Hasil Uji Browser Lokal

Status: berjalan; belum selesai seluruh fitur/peran.
Target: http://127.0.0.1:8000/.
Browser: Ego Lite melalui CDP lokal 9223, profil QA terpisah. Tidak memakai runner port 8765.

| Kasus | Hasil | Bukti aktual |
|---|---|---|
| Guest home | PASS terbatas | Halaman Home terbuka, navigasi dan produk terlihat; errors() sesudah load kosong. Bukan audit console semua halaman. |
| Navigasi publik | PASS terbatas | /shop, /custom-products, /about, /contact, /faq, /cart masing-masing response akhir 200 dan judul sesuai. Isi/interaksi lengkap belum semuanya diuji. |
| Guest akses dashboard pelanggan | PASS | /dashboard berakhir di /login. |
| Guest akses dashboard admin | PASS | /admin/dashboard berakhir di /login. |
| FAQ search tanpa hasil | PASS | Input QA-no-match-77291 menampilkan “Pertanyaan tidak ditemukan. Coba kata kunci lain.” |
| Detail produk | PASS terbatas | Klik Cheese Sago Cookies membuka /product/12 dengan judul yang sesuai, quantity dan tombol tersedia. |
| Tambah cart sebagai guest | OBSERVED | Klik Tambah ke Keranjang pada /product/12 berpindah ke /login. Belum membuktikan kelanjutan cart setelah login. |
| Login peran | PASS sebagian | Admin, kasir aktif dan pelanggan Siti berhasil login lewat UI; pelanggan kedua belum diuji. |

Tidak mengirim kontak/email/pembayaran, tidak submit transaksi, tidak menghapus/mengubah master atau setting. Navigasi GET dapat memicu efek aplikasi otomatis sesuai peringatan rencana; tidak dilakukan audit DB sehingga tidak mengklaim tidak ada perubahan backend sama sekali.

Masih PLANNED: interaksi katalog/filter/FAQ lengkap, auth/registrasi/provider, seluruh fitur berautentikasi, lintas peran, ownership, mobile/keyboard, download/invoice dan cleanup akhir.

## Hasil lanjutan

- Admin: 14 halaman menu (orders, POS, retur, all-sales, showcase, custom, kategori, diskon, expiry, inbox, pelanggan, kasir, settings, banner) response akhir 200 dan judul sesuai. Smoke navigation saja, bukan PASS CRUD.
- Logout admin lewat konfirmasi berhasil. Kasir aktif login ke Dashboard Shift. POS/orders/retur/showcase/inbox terbuka; custom/kategori/kasir/pelanggan/banner/laporan admin-only dialihkan ke orders, bukan halaman terlarang yang diberi akses.
- Login pelanggan default ditolak kredensial salah. Tidak reset password/seeder. Pelanggan Siti dari seeder rujukan berhasil login; dashboard/history/settings terbuka, cart kosong tidak masuk checkout, admin dashboard ditolak 403.
- Tracking ZYH015: Sedang Dikemas, pengiriman menunggu; Rincian Pesanan membuka /order-history/15, cancel disabled.
- **FAIL foto order lama:** dua gambar desktop /order-history/15 memakai http://localhost/storage/products/about_cake_coffee.png; complete=true dan naturalWidth=0. Host snapshot berbeda dari origin target 127.0.0.1:8000. Dicatat tanpa fix.
- Cart: satu Cheese Sago Cookies Rp45.000; tambah qty menjadi 2 lalu reload tetap Rp90.000. Checkout terbuka, Pick Up menghasilkan ongkir Gratis dan total Rp90.000. Tidak submit order.
- Cleanup cart lewat Hapus produk berhasil ke empty state. Tidak clear storage menggunakan script.

Status pada akhir smoke awal: CRUD/penjualan POS/pembayaran/proof/retur/export/ownership pelanggan kedua/viewport belum selesai. Hasil mutasi berikutnya dicatat di bawah; cakupan keseluruhan tetap belum lengkap.

## Mutasi QA lanjutan dan ledger

- Pengguna menyatakan email sudah terisolasi ke log/mailbox sandbox. Pengiriman email aktual belum diverifikasi di mailbox.
- Alamat `QA-BROWSER-1202`: create berhasil, tetap ada setelah reload; delete melalui konfirmasi berhasil, reload memastikan marker hilang. Alamat utama existing tidak diubah.
- Kasir seed nonaktif: login ditolak dengan pesan akun dinonaktifkan/diblokir.
- Kategori QA ID 6: create dengan PNG berhasil; edit nama menjadi `QA-BROWSER-1202-EDIT` setelah konfirmasi Ya, Simpan berhasil dan bertahan setelah reload; delete ID 6 berhasil, marker tidak ada setelah reload. Percobaan edit sebelumnya dibatalkan sebelum konfirmasi, tidak dianggap gagal aplikasi.
- Produk QA ID 14 `QA-BROWSER-1202-PRODUCT`: dibuat melalui UI, harga Rp10.000, stok 10, expiry 15 Januari 2027, kategori 1 dan foto PNG uji.
- POS: 1 produk QA × Rp10.000, Cash, pelanggan marker QA; berhasil order `#BRTOVI`, ID 29. Stok pada form edit setelah transaksi 9. All-sales search nomor menemukan tepat satu transaksi, KPI Rp10.000, Offline, Dibayar, Selesai. Detail dan halaman invoice cocok qty/harga/total. Tidak menjalankan printer fisik. UI checkout tidak menyediakan input uang diterima sehingga kurang bayar/kembalian belum dibuktikan.
- Retur QA ID 11 untuk `#BRTOVI`: create berhasil; update Diproses dengan catatan QA setelah konfirmasi berhasil; reload dan detail menunjukkan status/catatan tersimpan.
- **FAIL filter retur kosong:** form search menghasilkan `?filter=&search=QA-BROWSER-1202` dan hasil kosong. Navigasi `?search=QA-BROWSER-1202` tanpa filter kosong menemukan dua retur QA; `?search=BRTOVI` menemukan order QA. Jadi pencarian mendukung marker/nomor, tetapi parameter `filter=` kosong menyingkirkan hasil. Reset mengembalikan baris. Tidak diperbaiki dalam audit.
- Data tersisa sengaja dipertahankan untuk perjalanan lanjutan: produk 14 (stok 9), order 29 / BRTOVI dan retur 11. Jangan hapus transaksi keuangan untuk cleanup. Kategori 6 dan alamat temporer sudah dihapus.
- Stok produk 14 setelah create/update retur tetap 9: tidak ada restock otomatis pada tahap Diproses.
- Promo QA ID 5, 10%, khusus produk 14, 1–10 Desember 2026: create berhasil; halaman publik dan POS sama-sama menampilkan Rp9.000 dari Rp10.000. Promo dihapus melalui UI; reload daftar memastikan marker hilang, detail produk kembali Rp10.000 tanpa badge 10% OFF. Checkout diskon belum diuji.
- Banner QA ID 6: create aktif urutan 99 berhasil dan terbaca ulang di admin; home text tidak memuat judul saat diamati (slider belum ditelusuri, bukan verdict gagal). Banner dihapus melalui UI; reload memastikan marker hilang.
- Pelanggan Siti: checkout COD Pick Up produk 14 qty 1 berhasil ke order-success ID 30, nomor `EQTQ26`, total Rp10.000, ongkir Gratis, Menunggu Konfirmasi. Detail setelah navigasi ulang menampilkan nomor/produk/total yang sama dan cart kosong.
- Order 30 dibatalkan melalui dialog alasan dan Confirm; reload menunjukkan Dibatalkan. Produk kembali tersedia 9 unit; setelah membuka ulang/reload order batal lalu produk tetap 9, tidak ada restock ganda pada pengamatan ini. Stok tepat sebelum pembatalan tidak diambil sehingga penurunan sementara belum dibuktikan terpisah.
- Ownership: logout Siti lalu login Budi lewat form; GET /order-history/30 mengembalikan 404 Not Found, tidak memuat rincian order Siti.
- Ledger tambahan: order 30 / EQTQ26 tetap tersimpan dalam status batal. Banner 6 dan promo 5 telah dihapus; produk 14, order 29 dan retur 11 masih tersimpan. Tidak mengubah kode aplikasi.
- Pelanggan Budi: transfer manual Pick Up qty 1 produk 14, order 31 / `X94HB3`, Rp10.000. Submit bukti kosong memunculkan Pilih Berkas; PNG sintetis berhasil diunggah, status tetap Menunggu dan bukti Terkirim, bukan langsung Paid. Tidak ada transfer uang nyata.
- Kasir Rina menolak bukti order 31 dengan quick reason Foto Buram dan konfirmasi. Setelah reload: Tertunda/Menunggu Pembayaran. Pelanggan melihat alasan dan Upload Ulang Bukti; resubmit PNG berhasil, label Ditolak hilang dan Terkirim tampil kembali setelah reload.
- Admin approve melalui Konfirmasi Lunas: reload menunjukkan Dibayar/Dikemas. Update Dikirim lalu Selesai masing-masing dikonfirmasi dan dibuktikan setelah reload. Pelanggan melihat order selesai, cancel disabled dan Ajukan Retur tersedia.
- Pelanggan mengajukan retur order 31 dengan catatan/foto sintetis, konfirmasi Ya, Kirim dan sukses. Detail order menampilkan pengajuan status New; membuka ulang URL /order-history/31/return dialihkan ke detail order, bukan formulir pengajuan kedua.
- Ledger tambahan: order 31 / X94HB3 (Dibayar/Selesai) dan pengajuan retur pelanggannya masih tersimpan. Tidak menghapus riwayat finansial.
- Kontak: submit marker `QA-BROWSER-1202-CONTACT` berhasil; admin inbox menampilkan isi/nama/email uji yang sesuai. Membuka detail lalu reload mengubah Belum Dibaca 1 menjadi 0 dan Sudah Dibaca menjadi 1. Pesan QA ID 1 dihapus lewat konfirmasi; reload memastikan marker hilang. Tidak klik Balas via Email.
- Pengukuran DOM pada /shop, /admin/pos, /admin/orders di lebar 375, 768, 1440: tidak ada document-level horizontal overflow pada sembilan kombinasi. Ini bukan screenshot baseline, audit aksesibilitas atau bukti seluruh kontrol mobile berfungsi.
- Kasir QA ID 5: create aktif berhasil; ubah Nonaktif melalui konfirmasi, reload editor menunjukkan Deactive. Login akun QA tersebut ditolak dengan pesan dinonaktifkan. Admin menghapus akun QA melalui konfirmasi; reload daftar memastikan marker hilang. Password tidak dicatat di laporan. Sesi aktif yang dinonaktifkan belum diuji.
- Produk kustom QA ID 15: create rentang Rp20.000–Rp30.000 berhasil, muncul di katalog publik; detail menampilkan Pesan via WhatsApp (Pre-Order), bukan tombol checkout biasa. Tidak klik/kirim WhatsApp. Produk 15 dihapus melalui UI dan reload memastikan marker hilang.
- Showcase QA ID 14: edit deskripsi melalui konfirmasi berhasil; detail publik menampilkan deskripsi baru. Produk tetap dipertahankan karena terkait transaksi QA.
- Laporan penjualan search BRTOVI: satu transaksi Offline, bruto/neto Rp10.000, diskon Rp0, cocok detail dan invoice. Ringkasan expiry/retur existing tetap global pada filter transaksi ini; belum ditetapkan sebagai bug tanpa kontrak filter lintas bagian.
- Tombol Ekspor ke Google Spreadsheet menampilkan klaim data disalin ke clipboard dan pilihan buka Sheets. Tidak membuka layanan Google, tidak memverifikasi isi clipboard/file; bukan PASS ekspor end-to-end.
- Retur pelanggan ID 12 / X94HB3 diproses → diterima → selesai lewat tombol detail staf; reload detail menunjukkan Selesai. Stok produk 14 tetap 8 sesudah retur selesai. Pelanggan melihat Status: Done dan pembayaran Lunas; tidak ada klaim refund uang.
- Ownership arah sebaliknya: Siti membuka order 31 dan /31/return milik Budi, keduanya 404. Sesi uji terakhir logout melalui UI; /dashboard kembali ke /login.
- Ledger terkini: produk 14 stok 8; order 29/BRTOVI selesai, 30/EQTQ26 batal, 31/X94HB3 selesai; retur 11 Diproses dan 12 Selesai dipertahankan. Semua master temporer lain yang dibuat pada sesi ini telah dihapus sebagaimana rincian di atas.
- Guest kategori Cemilan & Snack: URL category=5 bertahan setelah reload, cookies tampil dan produk QA kategori cake tidak tampil. FAQ search pembayaran menemukan pertanyaan/metode pembayaran.
- Sort price_asc bertahan setelah reload: produk tersedia Rp10.000, Rp40.000, Rp45.000 diikuti kelompok stok habis yang juga terurut naik. Urutan bukan harga global karena kelompok stok tersedia didahulukan; belum dinilai sebagai bug tanpa kontrak prioritas stok.
- Mobile 375×812: tombol Buka Menu Navigasi membuka drawer dengan menu publik/login; klik FAQ benar-benar berpindah ke /faq. Viewport dikembalikan ke ukuran awal. Ini bukti interaksi mobile terbatas, bukan audit seluruh layout.
- **FAIL keyboard FAQ:** pertanyaan memakai div.faq-q dengan onclick, tabIndex=-1 dan tanpa role. Setelah fokus tombol kategori Produk lalu Tab, fokus langsung ke Hubungi Kami, melewati pertanyaan. Pertanyaan tidak tersedia sebagai kontrol keyboard pada pengamatan ini. Screenshot desktop FAQ diamati; tidak ada baseline pembanding.

## Verdict sementara

Belum dapat menyatakan seluruh skenario selesai. Tiga temuan reproduktif: gambar snapshot order lama gagal dimuat, filter retur kosong menghilangkan hasil, dan pertanyaan FAQ tidak terjangkau Tab. Tidak mengubah kode aplikasi dalam audit ini.

Belum teruji lengkap: registrasi/OTP/Google/gateway pembayaran, validasi batas dan upload invalid setiap form, seluruh kombinasi filter/pagination/bulk, expiry/restock, blok pelanggan/sesi kasir aktif, perubahan password/avatar, setting global, unduhan/print end-to-end, keyboard dan screenshot lintas viewport. Bukti di atas hanya berlaku pada langkah yang benar-benar dijalankan.

## Sesi pengujian berikutnya

- Registrasi kosong diblok lima required input; password confirmation berbeda menampilkan Konfirmasi password tidak cocok. Submit valid untuk alamat QA menuju /register/verify; satu OTP 000000 ditolak dengan pesan kode salah. Tidak brute-force. Registrasi belum selesai, akun belum dibuktikan terbentuk.
- Log aplikasi menyatakan OTP dikirim melalui Brevo API; pengguna menegaskan Brevo sandbox/recipient override terisolasi. Isi mailbox/OTP valid belum tersedia sehingga verifikasi sukses/resend/reset belum dibuktikan. OTP tidak diambil dari database.
- Produk kosong diblok nama/stok required; stok -1 dan harga -100 diblok min 0. Percobaan tanggal lampau tetap berada pada form tanpa pesan yang ditemukan; belum ditetapkan bug karena percobaan final juga mengisi kategori.
- Fixture produk 16 QA-BROWSER-1202-EXPIRY dibuat dengan stok 3, harga Rp5.000, tanggal 1 Januari 2027, kategori 1. Restock 0 diblok min 1; restock +2 tersimpan sebagai stok 5 pada form edit. Produk 16 dihapus melalui UI; reload daftar memastikan marker hilang. Expiry aktual belum diuji karena fixture final tidak expired.
- Tanggal lampau diisolasi ulang dengan kategori terisi: tanggal 1 Desember 2026 tetap di form, tidak ada input :invalid atau pesan error yang ditemukan. Mengubah hanya tanggal menjadi 1 Januari 2027 berhasil membuat produk 17. Ini menunjukkan penolakan tanggal lampau tanpa feedback terlihat pada pengamatan ini. Produk 17 dihapus lewat UI; reload memastikan marker hilang.
- Kasir QA ID 6 diuji pada browser context terisolasi: login aktif berhasil ke dashboard. Admin menonaktifkan akun dari sesi utama; request POS berikutnya pada sesi kasir aktif dialihkan ke /login dengan pesan dinonaktifkan. Akun 6 dihapus, reload memastikan marker hilang; context terisolasi ditutup.
- Search pesanan marker tidak ada menunjukkan empty state. Modal tambah kategori: setelah transisi selesai, Tab berada di dalam modal; Escape menutup. Percobaan fokus sebelum transisi selesai tidak dipakai sebagai verdict.
- Screenshot POS 375×812 setelah load diamati: dua kolom kartu, search/filter dan ringkasan cart tampil; nama produk terpotong dengan elipsis. Tidak ada baseline visual sehingga bukan visual regression PASS. Viewport dikembalikan ke 1524×728.

## Bukti pascaperbaikan empat temuan

Implementasi filter retur kosong, resolver snapshot lokal lama, keyboard FAQ, dan feedback tanggal expiry sudah diterapkan. Bukti audit awal di atas tetap historis.

- HTTP: `AdminReturnsTest.php` + `ProductManagementTest.php`: **52 test / 516 assertions lulus**; `CustomerOrdersTest.php`: **15 / 92 lulus**; `PublicPagesTest.php`: **4 / 19 lulus**. Total terarah **71 / 627**, bukan rerun baseline penuh.
- Browser terisolasi: `npx playwright test tests/e2e/faq.spec.js tests/e2e/customer.spec.js tests/e2e/lifecycle.spec.js`: **10 lulus**. Snapshot dimuat nyata pada desktop/mobile; pencarian retur kosong/All/status valid/reload/reset dan keyboard FAQ lulus.
- Browser expiry: `npx playwright test tests/e2e/staff-flows.spec.js --grep TEST-PRODUCT-001`: **1 lulus**. Tanggal kemarin/hari ini ditolak dengan feedback dan input tetap tersimpan; koreksi besok berhasil disimpan. Total browser terarah sesi ini **11 lulus**, bukan full-suite run.
- Target port 8000: FAQ diperiksa langsung dengan Tab, Enter membuka, Space menutup, outline fokus solid; search tanpa hasil dan pemulihan enam pertanyaan berfungsi. Viewport 375 px tidak overflow; kategori Pengiriman menampilkan dua pertanyaan dan state tertutup. Screenshot desktop/mobile diamati.
- Verifikasi lanjutan port 8000 selesai untuk tiga permukaan di bawah. Gap provider live/OTP dan cakupan lain tetap mengikuti batas bukti historis, bukan dianggap gagal atau otomatis lulus.

### Verifikasi lanjutan langsung port 8000

| Perbaikan | Langkah aktual dan hasil |
|---|---|
| Filter retur | Admin mencari marker QA-BROWSER-1202 dengan filter omitted, kosong dan All: ketiganya menampilkan dua retur yang sama. New memberi empty state; Done hanya satu retur Selesai. Submit search menghapus parameter filter kosong. Reset mengembalikan daftar; reload menampilkan 10 baris dan Next membuka page=2 dengan dua baris. Tidak mengubah retur. |
| Snapshot foto | Pelanggan uji membuka dashboard dan riwayat: empat thumbnail memiliki complete=true dan naturalWidth>0, seluruh URL storage memakai 127.0.0.1:8000. Detail order historis #ZYH001 menampilkan foto produk storage/products/about_cake_coffee.png; gambar desktop 1440 px dan mobile 375 px benar-benar dimuat dan screenshot elemen diamati. Tidak mengubah snapshot/DB untuk membuat bukti. |
| Feedback expiry | Form produk baru memakai marker QA-LOCAL-FIX-EXPIRY, stok 1, harga Rp5.000, kategori terisi. Tanggal 1 dan 2 Desember 2026 ditolak dengan pesan terlihat “Penambahan stok memerlukan tanggal kedaluwarsa setelah hari ini.” Nama/stok/kategori/harga tetap terisi. Koreksi 3 Desember berhasil menyimpan; pencarian hanya menampilkan satu produk dan editor ID 18 memastikan tanggal tersimpan 2026-12-03. Produk uji tersebut dihapus melalui dialog UI. |

Batas bukti: tidak menguji ulang restock/upload foto invalid di port 8000; kasus tersebut tetap mengacu pada regresi terisolasi yang telah dicatat. Load gambar membuktikan tampilan order existing pulih, bukan audit seluruh snapshot atau baseline visual otomatis. Histori finansial QA produk 14/order 29–31/retur 11–12 tidak dihapus.

### Feedback langsung saat memilih tanggal

Form produk kini menampilkan peringatan di bawah tanggal melalui event input/change untuk hari ini atau tanggal sebelumnya, memakai tanggal toko dari server. Peringatan berlaku juga ketika stok tidak berubah; tidak mengubah aturan penolakan server. Tanggal kosong/besok menghapus peringatan, dan jenis kustom menonaktifkannya. Bukti port 8000 di bagian sebelumnya adalah submit form sebelum perubahan feedback langsung ini, bukan verifikasi langsung versi terbaru.

### Penguatan wajib tanggal showcase

Showcase sekarang memakai required dan custom validity; kosong/hari ini/lampau memblokir validasi form. Server menolak pada create/update tanpa bergantung perubahan stok; kustom tetap dinormalisasi null. Pemeriksaan setelah perubahan: PHPUnit Catalog + RoleAccessTest + FileUploadSecurityTest **201 test / 1268 assertions lulus**; Playwright TEST-PRODUCT-001 **1 lulus**, mencakup blokir Simpan/Enter, konfirmasi edit, tanggal kosong/kemarin/hari ini/besok, serta pergantian jenis. Browser port 8000 context admin terisolasi: kosong/1 Desember/2 Desember invalid, 3 Desember valid; tidak menyimpan fixture. Tidak mengulang penyimpanan valid/cleanup produk di port 8000 pada pemeriksaan terbaru ini.
