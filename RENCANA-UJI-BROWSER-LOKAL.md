# Rencana Uji Browser Lokal — Admin, Kasir, Pelanggan, Guest

Status: **rencana; pengujian terhadap port 8000 belum dijalankan**.
Target tunggal: `http://127.0.0.1:8000/` pada browser perangkat pengguna.
Dasar cakupan: `routes/web.php`, middleware role, dan registry fitur `TESTS.md`.

## 1. Tujuan dan metode

Menguji fitur melalui navigasi, klik, input, upload, modal, refresh, dan download yang benar-benar terjadi pada aplikasi. Membuktikan hasil serta persistence, bukan sekadar halaman terbuka atau tombol bisa diklik.

- Gunakan koneksi browser pengguna melalui relay/Chrome yang tersedia. Buat tab pengujian baru; jangan mengambil alih tab pribadi tanpa izin.
- Verifikasi hasil koneksi menyebut browser pengguna. Jika relay/CDP tidak tersedia, catat hambatan; jangan diam-diam mengganti dengan headless dan mengklaim telah memakai browser pengguna.
- Tidak menjalankan runner `tests/e2e` existing ke target ini: runner tersebut sengaja menggunakan aplikasi/SQLite/storage terisolasi pada port 8765. Hasilnya bukan bukti port 8000.
- Tidak memalsukan state dengan JavaScript, mengubah DOM, menyetel localStorage/session untuk melewati alur, atau mengirim SQL demi membuat kasus lulus.
- Aksi bisnis melalui UI. Pengamatan DOM, console, request/response, screenshot dan file unduhan menjadi bukti tambahan.
- Skenario tanpa UI diberi `NOT-APPLICABLE-UI` atau `BLOCKED`, bukan disimulasikan sebagai klik berhasil. Kasus HTTP/DB/concurrency terpisah tidak diklaim sudah terbukti oleh browser ini.
- Peran dijalankan berurutan. Tab dalam satu profil Chrome berbagi cookie: tab berbeda bukan isolasi login. Logout lalu login ulang setiap pergantian peran; jangan hapus cookie/data situs pribadi pengguna.

## 2. Gate keselamatan sebelum eksekusi

1. Konfirmasi port 8000 benar-benar aplikasi lokal uji yang boleh dimutasi, bukan frontend lokal dengan DB/provider produksi. Identifikasi nama lingkungan dan tujuan DB tanpa mencetak password, token atau isi `.env`.
2. Pastikan backup DB dan storage unggahan tersedia serta prosedur pemulihannya diketahui. Tidak menjalankan reset/migrate:fresh/seeder destruktif atau restore tanpa izin tersendiri.
3. Sepakati penggunaan akun uji admin, kasir aktif, dan dua pelanggan A/B; tambahan kasir nonaktif/pelanggan diblok untuk pengujian akses. Jangan mengubah password/status akun pemilik aplikasi.
4. Setujui mutasi pada data bertanda `QA-BROWSER-<run>-...`: buat/edit/hapus data uji, checkout/POS dan perubahan stok yang terkait. Data existing hanya dipakai baca jika aman; tidak hapus atau bulk-select seluruh data.
5. Identifikasi efek keluar: email OTP/notifikasi, gateway pembayaran, Google, area/ongkir, WhatsApp, geolocation. Pembayaran/charge, pesan keluar dan perubahan setting global perlu izin spesifik serta mode sandbox yang dapat dibuktikan. Jangan menyalin key/OTP ke laporan.
6. Periksa sesi awal tanpa logout otomatis. Pengguna boleh login sendiri pada akun uji bila tidak ingin memberikan kredensial; simpan hanya alias akun di laporan.
7. Periksa kesiapan aset, upload dan file download. Jangan build/restart server/mengganti konfigurasi sebagai bagian audit tanpa kebutuhan dan izin perubahan.

**Penting: GET bukan berarti read-only.** `CustomerOrderController` dapat auto-cancel order lama dan membuat/sinkron alamat saat dashboard/riwayat/detail dibuka; halaman produk/POS menjalankan sinkronisasi expiry. Pembukaan detail inbox juga dapat mengubah status baca. Karena itu, gate data/efek samping berlaku sebelum penjelajahan fitur terkait, bukan hanya sebelum klik Simpan.

Jika target tidak aman: berhenti sebelum aksi yang berdampak; tawarkan salinan staging dengan persetujuan, tanpa mengganti target secara diam-diam.

## 3. Inventaris data dan aturan pembuktian

Catat ledger ID/nomor data uji yang dibuat: kategori, showcase, kustom, produk habis/expired, promo, akun, alamat, order, retur, pesan dan banner. Gunakan file foto uji tanpa data pribadi, dengan gambar berbeda agar salah thumbnail mudah terlihat.

Setiap kasus mencatat: ID kasus, peran, URL, kondisi awal, langkah UI, expected, actual, hasil setelah refresh/buka ulang, efek samping yang dilarang, bukti, dan status.

Status: `PLANNED`, `PASS`, `FAIL`, `BLOCKED`, `NOT-APPLICABLE-UI`. Login/provider gagal adalah `BLOCKED` untuk kasus turunannya; fitur tidak otomatis diberi PASS. Bug yang ditemukan dicatat, tidak diperbaiki diam-diam selama audit.

Untuk setiap form/list yang relevan uji:
- Happy path, required/kosong, format/batas angka/tanggal, duplikat, upload format/ukuran tidak sah.
- Search hasil ada/tidak ada, filter tunggal/gabungan, reset, pagination dan refresh mempertahankan state yang benar.
- Modal buka/tutup/batal/submit; nilai tampil, simpan, notifikasi, persistensi setelah reload.
- Harga, qty, ongkir, diskon, subtotal, total dan kembalian dihitung dari contoh data uji yang dicatat; bukan hanya menerima angka halaman.
- Akses URL langsung lintas peran/ownership dengan ID uji yang diketahui. Penolakan harus tidak menampilkan data terlarang.
- Jangan brute-force login/OTP atau memakai payload merusak. Batas throttle dengan volume aman hanya bila disetujui.

## 4. Urutan eksekusi

### Tahap 0 — Koneksi dan baseline

Gate keselamatan → sambungkan browser → catat URL/viewport/build bila terlihat → screenshot teredaksi → console/network baseline → inventaris menu tiap peran. Berhenti jika login salah peran atau ada efek keluar yang belum diizinkan.

### Tahap 1 — Guest

| Kelompok | Kasus browser |
|---|---|
| Beranda dan navigasi | Logo/menu/footer; banner/link; featured/hot deals/signature/best seller; gambar, harga, diskon, empty state yang dapat disiapkan aman. |
| Shop dan detail | Search/suggestion, kategori, harga, sort, pagination/reset; showcase/kustom; stok habis; detail/related; foto, custom text eligible; ID produk tidak ada. |
| Katalog kustom | Detail dan tautan konsultasi WA benar; tidak menjadi checkout produk biasa. Jangan mengirim pesan WA. |
| About, FAQ, kontak | Konten/link dari setting, FAQ buka/tutup/search/tanpa hasil; validasi kontak dan submit hanya ke inbox uji yang diizinkan. |
| Keranjang guest | Tambah/ubah qty/hapus/kosong, subtotal dan refresh; menuju checkout meminta login sesuai perilaku aplikasi; lanjut cart setelah login. |
| Identitas | Login salah/valid; registrasi, OTP benar/salah/resend bila email uji tersedia; Google hanya dengan akun uji dan izin provider. Logout dan back/reload tidak memberi akses sesi lama. |
| Proteksi | URL pelanggan/admin meminta login tanpa bocor data; resource hilang memiliki respons yang wajar. |

### Tahap 2 — Admin menyiapkan data uji

Buat master minimum melalui UI: kategori, showcase dengan stok/foto/tanggal jelas, produk custom, diskon terjadwal, kasir uji, dan banner/pesan bila dibutuhkan. Catat kondisi sebelum/sesudah. Jangan mengubah master existing untuk memaksa skenario.

### Tahap 3 — Pelanggan A dan B

| Kelompok | Kasus browser |
|---|---|
| Dashboard/riwayat/detail | Hanya order sendiri, filter/pagination, count/nominal, foto snapshot konsisten dashboard–riwayat–detail desktop/mobile; foto data lama dan fallback bila data uji tersedia. |
| Keranjang | Qty positif/batas stok, hapus, refresh, custom text, stok/harga berubah oleh staf uji; tidak ada cart akun lain yang ikut tampil menurut kontrak isolasi aplikasi. |
| Alamat dan ongkir | Tambah/edit/hapus/default/terakhir; profil tersinkron; area, pickup gratis, kurir/rate, perubahan alamat, izin GPS ditolak dan diberikan bila diizinkan. Catat mana provider nyata/sandbox/tidak tersedia. |
| Checkout | COD, transfer manual dan gateway sandbox bila tersedia; total barang+ongkir−diskon; upload/form invalid tidak membuat order; sukses menuju nomor order yang sama setelah reload. Tidak ada charge uang nyata. |
| Bukti bayar | Upload valid, invalid, ganti bukti, kirim ulang setelah reject; bukti yang tampil milik order sendiri; status menunggu verifikasi, bukan langsung Paid. |
| Tracking | Menunggu pembayaran/konfirmasi, dikemas, dikirim, selesai, batal; satu tahap Dalam Pengiriman, tidak aktif saat dikemas; tidak ada klaim kurir menerima/waktu pickup buatan. |
| Pembatalan | Alur konfirmasi/alasan/batal dialog; eligible berhasil, status tidak eligible tidak bisa dibatalkan; stok dipulihkan sekali diamati lewat UI staf. |
| Retur | Order selesai dalam jendela uji: alasan/foto/qty sesuai form; invalid, duplikat, status/detail; tidak otomatis refund/restock. Kasus waktu kedaluwarsa perlu data yang sah, bukan mengubah jam sistem. |
| Settings | Nama/email/HP/alamat/avatar, validasi unik/upload; password lama salah/konfirmasi salah/perubahan valid hanya akun uji, lalu login ulang. |
| Ownership | Pelanggan B membuka order/proof/retur A dan sebaliknya ditolak; alamat A tidak dapat dibaca/dimodifikasi melalui UI B. |

### Tahap 4 — Kasir aktif dan nonaktif

| Kelompok | Kasus browser |
|---|---|
| Login/dashboard | Redirect benar, ringkasan shift/operasional sesuai scope kasir; nonaktif tidak dapat login/lanjut sesi yang sudah dinonaktifkan. |
| POS | Cari/filter, cart/qty/hapus/refresh, checkout, kurang/cukup/lebih uang dibayar dan kembalian; invoice; stok turun sesuai jumlah; restock batas dan expiry baru wajib pada produk expired. |
| Produk showcase | Create/edit sesuai hak existing, foto/harga/stok/custom text; perubahan terlihat di guest/pelanggan. Produk custom/delete/export admin-only tidak boleh diakses lewat URL langsung. |
| Pesanan online | Filter/search, detail, COD quick-confirm, approve/reject bukti manual dengan alasan, update dikemas→dikirim→selesai, cancel bila UI mengizinkan, invoice/print. General update tidak dapat melewati verifikasi transfer. |
| Retur | Daftar/filter, modal detail/edit sibling, simpan/reload, progres status, operasi yang memang diberikan UI; tidak otomatis refund/restock. |
| Data penjualan | List/search/filter/pagination/export yang diizinkan; tidak bisa laporan/ekspor keuangan admin-only. |
| Expiry | Baca daftar; mutasi/delete khusus admin tidak tersedia dan direct URL ditolak. |
| Pesan | Baca/detail/status, status tidak mundur; delete/bulk-delete admin-only ditolak. Dibalas bukan bukti email telah dikirim. |
| Settings/notifikasi | Edit profil/password akun sendiri, sinkron identitas kasir, notification→filter sesuai; setting toko ditolak. |

### Tahap 5 — Admin lengkap

| Kelompok | Kasus browser |
|---|---|
| Dashboard | KPI/filter/rentang, ringkasan online/offline, stok rendah/notifikasi; cocokkan contoh transaksi QA dengan rincian, tanpa mengklaim seluruh omzet existing tervalidasi. |
| Produk showcase/kustom | CRUD, empat foto bila tersedia, replacement, jenis, custom text/signature, validasi, filter/pagination/export; single/bulk-delete hanya ID QA. |
| Kategori | CRUD/gambar, pencarian, jumlah produk, kategori terpakai dan penghapusan aman. |
| Diskon | Persen/nominal, satu/banyak produk, tanggal aktif/nonaktif, toggle/edit/delete; harga katalog/POS/checkout konsisten. |
| Expiry | Daftar/filter, stok kosong/arsip sesuai tanggal, repeated reload tidak menggandakan; tindakan/edit/delete yang disediakan; restock dengan tanggal valid. |
| Pesanan | Search/filter scalar notifikasi dan multiselect/reset, detail/update/proof/quick-confirm, invoice/PDF; paid→pending/reopen batal/bypass proof ditolak; delete/bulk hanya order QA yang disetujui. |
| Retur | Create/edit/detail/status/filter/count/export/delete/bulk hanya QA; perubahan bertahan, baris retur lain tidak berubah. |
| Penjualan/laporan | Online/offline, date preset/range, payment/status/search/diskon, empty/pagination; rincian-total-ekspor cocok untuk data QA; invoice snapshot/alamat aman. |
| Kasir | Create/edit/avatar/status/password/duplikat/delete/bulk; sinkron login dan nonaktif saat sesi aktif. |
| Pelanggan | List/filter/detail/edit/block/unblock/export/delete QA; metrik sesuai transaksi QA. Create hanya jika UI tersedia; endpoint create tanpa UI tidak dibuat-buat sebagai kasus browser. |
| Banner | CRUD/upload/posisi/urutan/toggle/link/filter/bulk; perubahan benar-benar terlihat di publik. |
| Inbox | Pesan guest tiba, baca/status/filter/count; delete/bulk QA; tidak menjalankan konten HTML sebagai script. |
| Profil/toko | Profil/password/avatar sendiri. Setting toko/bank/kontak hanya dengan izin khusus karena efek global; nilai awal dicatat dan dikembalikan setelah bukti pada kontak/checkout/invoice. |
| Notifikasi | Counter, daftar, tujuan link order/proof/retur/pesan/expiry yang tersedia; tujuan dan filter sesuai event. Email keluar diverifikasi hanya pada mailbox uji bila diizinkan. |

### Tahap 6 — Perjalanan lintas peran

1. Admin membuat produk/foto/promo QA → guest melihat katalog → pelanggan membeli → kasir memverifikasi → pelanggan melihat dikemas/dikirim/selesai → admin mencocokkan laporan/invoice.
2. Pelanggan upload proof → kasir reject dengan alasan → pelanggan memperbaiki → admin approve → kedua sisi status/nominal/foto sama.
3. Pelanggan cancel order eligible → kasir melihat batal dan stok pulih → reload tidak menggandakan stok.
4. Pelanggan mengajukan retur → staf memproses → pelanggan melihat hasil; stok/pembayaran tidak berubah otomatis.
5. Guest mengirim pesan QA → kasir membaca → admin mengelola status; tidak menganggap status Dibalas mengirim email.
6. Admin nonaktifkan kasir/blok pelanggan QA → sesi akun itu ditolak pada request berikutnya → pulihkan akun QA setelah bukti.

Setiap perjalanan memakai order terpisah agar cancel/retur/delete tidak merusak prasyarat skenario berikutnya.

### Tahap 7 — UI lintas ukuran dan akses

- Ukuran desktop 1440, tablet 768, mobile 375 untuk permukaan utama: navigasi, katalog, cart/checkout, dashboard/history/detail, POS, tabel admin dan modal.
- Periksa overflow, scroll modal, tombol tertutup/backdrop, menu mobile, upload preview, pagination dan orientasi layout.
- Keyboard Tab/Enter/Escape, label form, fokus modal dan pesan kesalahan. Audit otomatis aksesibilitas bila alat tersedia; bukan klaim kepatuhan WCAG penuh.
- Tanpa screenshot baseline resmi, hasil visual berupa observasi/screenshot awal, bukan klaim visual regression PASS.
- Catat error console dan response gagal yang relevan per langkah; pisahkan provider/CDN diblok dan error aplikasi. Jangan menaruh cookie/header/PII/kredensial dalam bukti.
- Download dibuka dan isinya diperiksa: nomor QA, baris/kolom/nominal/filter, format file. Print diuji preview/PDF; tidak memerintahkan printer fisik.

### Tahap 8 — Cleanup dan laporan

- Daftar data QA yang dibuat/diubah/dihapus, stok awal/akhir dan setting yang dipulihkan. Jangan menghapus histori transaksi keuangan secara massal demi cleanup.
- Hapus master temporer yang aman melalui UI setelah dependensinya selesai, hanya bila telah diizinkan. Data finansial/relasi yang tidak aman dihapus tetap dicatat untuk tindakan pengguna.
- Logout akun uji, tutup hanya tab milik pengujian, biarkan tab pribadi pengguna utuh. Jangan menjalankan clear-all browser data atau rollback backup otomatis.
- Simpan laporan baru `HASIL-UJI-BROWSER-LOKAL.md` saat eksekusi, dengan matriks seluruh fitur/peran, langkah reproduksi FAIL, kondisi BLOCKED dan bukti teredaksi. Baseline `TEST-REPORT.md` tidak ditimpa.
- Kelompok temuan: kritis (akses/data/uang/stok), tinggi (alur inti gagal), sedang (fitur/form/filter), rendah (presentasi). Perbaikan memerlukan instruksi lanjutan, bukan otomatis bagian audit.

## 5. Batas bukti dan kriteria selesai

Selesai ketika setiap kelompok fitur empat peran dipetakan ke kasus aktual dan mempunyai hasil, semua FAIL dapat direproduksi, semua BLOCKED menjelaskan dependensi yang hilang, dan cleanup/perubahan tersisa tercatat. Fitur yang belum dijalankan tidak diberi PASS.

Browser tidak membuktikan atomicity pada kegagalan DB, seluruh race request, webhook signature, semua bypass forged POST, expiry/OTP boundary dengan waktu beku atau isolasi SQL. Bukti test terisolasi existing tetap terpisah. Provider live hanya boleh diklaim bila alur provider nyata benar-benar dijalankan dengan izin; sandbox tidak sama dengan live.

Tidak menetapkan target jumlah test sebelum inventaris aktual. Tidak mengklaim semua kombinasi input tak terbatas tercakup. Laporan menutup dengan verdict sesuai bukti: siap dalam cakupan teruji, perlu perbaikan, atau belum dapat disimpulkan.

## 6. Persetujuan yang diperlukan saat mulai

- Lingkungan port 8000 aman dimutasi dan backup tersedia.
- Akun uji/peran dan dua pelanggan untuk ownership dapat digunakan.
- Batas data QA/stok/delete, provider/email, serta setting global yang boleh diubah jelas.
- Koneksi browser perangkat tersedia; bila belum, pengguna menghubungkan browser/login sendiri. Jangan kirim password atau OTP ke dokumen rencana.

Pembuatan rencana ini tidak memberi izin melakukan pembayaran, menghapus data existing, mengubah setting global, atau mulai eksekusi seluruh skenario.
