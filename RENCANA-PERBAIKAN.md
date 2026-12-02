# Rencana Perbaikan Bertahap ZYH Corner

Status: **eksekusi tahap 0–7 selesai untuk kontrak terdahulu; empat perbaikan bagian 12 sudah diterapkan, regresi HTTP/browser terisolasi lulus, dan keempat permukaan dikonfirmasi langsung pada port 8000. Rincian cakupan serta batas bukti di HASIL-UJI-BROWSER-LOKAL.md.**
Dasar: `TEST-REPORT.md` bagian 6–7 dan kontrak `TESTS.md`.  
Baseline terakhir: **597 unit/HTTP + 18 integrasi MySQL + 43 browser = 658 test lulus**. Baseline ini bukan bukti empat cacat terbuka sudah tertutup.

## 1. Sasaran dan batas pekerjaan

1. Menutup bypass verifikasi pembayaran transfer manual.
2. Mencegah invoice mengambil data pribadi pelanggan lain karena nama sama.
3. Memulihkan modal edit retur.
4. Menyamakan state checkbox filter dengan hasil tabel dan URL.
5. Menentukan aturan bisnis yang masih ambigu sebelum menambah perilaku baru.
6. Memperluas bukti atomicity/concurrency dan provider hanya sesuai kontrak yang disepakati.

Bukan bagian otomatis rencana: migrasi framework, redesign halaman, refactor besar controller, perubahan kebijakan refund/restock, pembukaan kembali order batal, pembuatan UI tambah pelanggan, atau pembayaran/email live.

## 2. Urutan dan dependensi

| Tahap | Prioritas | Prasyarat | Hasil yang harus diserahkan |
|---|---|---|---|
| 0 — Kunci kontrak dan reproduksi | Wajib | Tidak ada | Kasus regresi minimum dan keputusan kontrak per temuan |
| 1 — Integritas pembayaran | Tinggi | Tahap 0 untuk pembayaran | Update umum tidak dapat melewati verifikasi proof |
| 2 — Privasi invoice | Tinggi | Tahap 0 untuk identitas invoice | Tidak ada pencocokan pelanggan hanya berdasarkan nama |
| 3 — Modal edit retur | Sedang | Tahap 0 untuk retur | Form edit terlihat, dapat disimpan, dan bertahan setelah reload |
| 4 — Konsistensi filter pesanan | Sedang | Tahap 0 untuk filter | Query scalar/array, checkbox, dan tabel konsisten |
| 5 — Putuskan aturan bisnis terbuka | Lanjutan | Inventaris kontrak tahap 0; tidak menghambat empat perbaikan jelas | Matriks keputusan dan expected behavior yang disetujui |
| 6 — Ketahanan transaksi dan bukti integrasi | Lanjutan | Keputusan relevan tahap 5 | Regresi failure/race dan verifikasi provider terarah |
| 7 — Penutupan dan laporan | Wajib | Tahap 1–4; tahap 5–6 sesuai lingkup yang disetujui | Bukti pascaperbaikan dan status setiap temuan |

Urutan implementasi yang direkomendasikan: **0 → 1 → 2 → 3 → 4 → 5 → 6 → 7**. Tahap 1 dan 2 menyentuh `PesananController.php` serta `AdminOrdersTest.php`, sehingga dikerjakan serial. Tahap 3–4 dapat dikerjakan independen setelah kontraknya jelas, tetapi seluruh verifikasi browser harus serial karena berbagi port 8765 dan direktori artefak.

Setiap tahap perbaikan adalah perubahan kecil yang dapat direview dan dibatalkan sendiri; tidak perlu menunggu seluruh rencana untuk menyerahkan dua perbaikan berprioritas tinggi.

## 3. Tahap 0 — Kunci kontrak dan reproduksi

### Pekerjaan

- Gunakan empat temuan di laporan sebagai daftar target; jangan menganggap dua temuan review statis sudah memiliki reproduksi runtime.
- Baca caller, form update, alias route verifikasi proof, model state, dan test existing sebelum mengubah perilaku.
- Tuliskan satu kasus minimum pada seam publik yang tepat untuk setiap cacat, kemudian reproduksi sebelum fix. Untuk cacat UI yang sudah teramati, gunakan bukti tersebut dan tulis regresi yang akan gagal pada perilaku lama; jangan menjalankan ulang hanya untuk membenarkan observasi.
- Pertahankan snapshot stok, payment/order state, proof, metrik customer, dan file bila permintaan ditolak.
- Gunakan SQLite in-memory untuk HTTP, MySQL database `_testing` khusus bila perlu row-lock proof, serta runtime browser existing. Tidak memakai DB aplikasi.

### Kontrak usulan yang perlu disetujui sebelum implementasi

| Area | Rekomendasi konservatif |
|---|---|
| Pembayaran | Untuk transfer manual yang belum diverifikasi, update umum tidak boleh menandai Paid atau meloloskan fulfillment; upload proof saja bukan verifikasi. Verifikasi tetap melalui endpoint approve proof existing. |
| Transfer yang sudah diverifikasi | Update status fulfillment yang memang sah tetap boleh; tidak memblokir seluruh order transfer secara menyeluruh. Tidak menjadikan teks catatan verifikasi sebagai sumber kebenaran baru. |
| Invoice | Snapshot order yang tersedia diprioritaskan; identitas terkait harus stabil dan dapat dibuktikan. Nama sama tidak pernah menjadi bukti pemilik. Data tidak tersedia ditampilkan kosong/placeholder aman, bukan mengambil milik orang lain. |
| Filter | Bentuk scalar dari tautan notifikasi dan array dari form mewakili pilihan status yang sama. Query tidak dikenal tidak boleh menyebabkan error render. |
| Retur | Perbaikan hanya struktur/interaction modal; tidak mengubah aturan transisi, refund, atau stok. |

Jika semantik order Paid legacy atau fallback identitas tidak dapat ditentukan dari kontrak existing, tanyakan kasus tersebut secara spesifik. Jangan memperluas tahap ini menjadi desain ulang seluruh state machine.

### Kriteria keluar

- Aktor, input, hasil, efek yang dilarang, dan lokasi test setiap temuan tercatat.
- Tidak ada expected result baru yang menyalin bypass atau kebocoran existing.

## 4. Tahap 1 — Tutup bypass verifikasi pembayaran

**Target:** `app/Http/Controllers/Admin/PesananController.php::update`, aturan existing di `BuktiBayarController::{confirmProof,rejectProof}`, `quickConfirm`, form order terkait, dan `tests/Feature/Commerce/{AdminOrders,PaymentProof}Test.php`.

### Langkah

1. Tambahkan regresi admin dan kasir untuk request update langsung, bukan hanya klik menu atau quick-confirm.
2. Cakup transfer tanpa proof, proof baru diunggah tetapi belum disetujui, proof ditolak, transfer sudah diverifikasi, serta order batal. Cakup HTML dan JSON sesuai kontrak endpoint.
3. Tolak bypass sebelum mutasi; gunakan pola error/validasi existing yang konsisten.
4. Pastikan hanya jalur verifikasi yang sah dapat menaikkan pembayaran manual menjadi Paid. Jangan membuat flag verifikasi baru atau migrasi schema tanpa kebutuhan dan persetujuan eksplisit.
5. Pertahankan alur COD/gateway yang tidak terdampak, cancel/restore-once, audit Paid pada pembatalan, dan metrik customer.
6. Selaraskan kontrol UI bila form masih menawarkan perubahan yang selalu akan ditolak server. Pengamanan server tetap wajib.

### Kriteria selesai

- Forged update tidak mengubah pembayaran/order/proof/stok/metrik/file.
- Approve proof yang valid tetap membuat Paid/dikemas sesuai kontrak existing.
- Order yang sudah diverifikasi tetap dapat diproses pada transisi yang sah.
- Tidak mengaktifkan Paid→Pending atau reopen canceled sebagai efek samping.

### Verifikasi terarah

```bash
php vendor/phpunit/phpunit/phpunit tests/Feature/Commerce/AdminOrdersTest.php --no-progress
php vendor/phpunit/phpunit/phpunit tests/Feature/Commerce/PaymentProofTest.php --no-progress
php vendor/phpunit/phpunit/phpunit tests/Feature/Commerce/OrderLifecycleTest.php --no-progress
node node_modules/@playwright/test/cli.js test tests/e2e/lifecycle.spec.js
```

Tambahkan test gateway/COD caller yang spesifik bila guard menyentuh jalur tersebut. Jika penilaian state dan update memerlukan atomicity, gunakan transaction/lock pada scope minimum lalu verifikasi race yang relevan di lane MySQL, bukan klaim berdasarkan SQLite.

## 5. Tahap 2 — Hentikan kebocoran identitas invoice

**Target:** `app/Http/Controllers/Admin/PesananController.php::printInvoice`, view invoice yang dirujuk controller, `tests/Feature/Commerce/AdminOrdersTest.php`, dan `tests/e2e/provider-flow.spec.js`.

### Langkah

1. Buat order legacy/walk-in tanpa identitas lengkap dan user lain bernama sama dengan telepon, alamat, catatan, serta GPS privat.
2. Assert data pribadi user tersebut tidak muncul pada view data maupun invoice render.
3. Hapus fallback `User::where('nama', ...)->first()` beserta lookup turunannya.
4. Resolusi pemilik menggunakan hubungan stabil existing; email legacy hanya digunakan sesuai kontrak ownership yang dapat dibuktikan. Bila `user_id` dan email bertentangan, jangan memilih data pihak lain secara diam-diam.
5. Utamakan snapshot penerima/alamat pada order. Jangan mengganti informasi historis dengan alamat profil terbaru; jangan mengarang snapshot yang tidak pernah disimpan.
6. Cakup pemilik terhapus, email berubah, alamat profil berubah, dan order pickup. Jangan mengisi kontak/alamat pickup milik pelanggan senama.
7. Pertahankan snapshot item, harga, custom text, ongkir, format cetak dan fallback produk terhapus.

### Kriteria selesai

- Nama sama tidak membocorkan nomor, street, area, postal code, notes atau GPS.
- Invoice yang memiliki snapshot tetap menampilkan snapshot dengan benar.
- Pemilik yang tidak dapat diidentifikasi tidak menyebabkan error atau pengambilan data pengguna acak.
- Akses invoice tetap terbatas pada role staf existing; popup/PDF masih berfungsi.

### Verifikasi

```bash
php vendor/phpunit/phpunit/phpunit tests/Feature/Commerce/AdminOrdersTest.php --no-progress
node node_modules/@playwright/test/cli.js test tests/e2e/provider-flow.spec.js
```

## 6. Tahap 3 — Pulihkan modal edit retur

**Target:** `resources/views/Admin/kelola_penjualan/returs.blade.php`, `tests/e2e/lifecycle.spec.js`, `tests/Feature/Commerce/AdminReturnsTest.php`.

### Langkah

1. Tambahkan skenario klik Edit Retur pada baris nyata dan assert field terlihat; tidak menggunakan script untuk membuka elemen tersembunyi.
2. Perbaiki pasangan wrapper modal detail dan edit; jaga agar setiap modal berada pada struktur sibling yang benar.
3. Uji dua baris retur berbeda agar target modal/id tidak tertukar.
4. Edit nilai yang memang dapat diedit pada form existing, simpan, reload, dan periksa data aktual.
5. Uji tutup/buka kembali tanpa backdrop tertinggal, fokus dasar, serta tidak ada nested modal tak disengaja.
6. Pertahankan detail, create, status Accepted→Processed→Done, upload dan delete yang sudah teruji.

### Kriteria selesai

- Form edit terlihat dan interaktif setelah tombol diklik.
- Data retur yang tepat berubah dan bertahan setelah reload; retur lain tidak berubah.
- Detail/status/delete tidak mengalami regresi; tidak ada perubahan refund/stok.

### Verifikasi

```bash
php vendor/phpunit/phpunit/phpunit tests/Feature/Commerce/AdminReturnsTest.php --no-progress
node node_modules/@playwright/test/cli.js test tests/e2e/lifecycle.spec.js
```

## 7. Tahap 4 — Samakan filter URL, checkbox dan tabel

**Target:** `resources/views/Admin/kelola_penjualan/orders.blade.php`, normalisasi request pada `PesananController::index` bila dibutuhkan, `tests/Feature/Commerce/AdminOrdersTest.php`, dan `tests/e2e/admin.spec.js`.

### Langkah

1. Perluas test navigasi notifikasi existing: selain URL dan row include/exclude, checkbox status harus ikut tercentang.
2. Normalisasi scalar/array satu kali pada lapisan yang tepat; hindari pengulangan parsing berbeda antara query dan view.
3. Terapkan konsistensi pada `order_status` serta `payment_status` karena keduanya memakai pola scalar/array yang sama.
4. Cakup query kosong, scalar tunggal, array beberapa status, reset, reload, pagination, dan search gabungan. Tolak/tangani input malformed menurut pola validasi existing tanpa error render.
5. Pertahankan arti filter server; jangan memperbaiki tampilan dengan mengubah hasil tabel menjadi tidak terfilter.

### Kriteria selesai

- Notifikasi memilih checkbox yang sesuai dan tabel berisi order yang sesuai.
- Multi-select tetap bekerja; pilihan bertahan setelah reload/pagination.
- Reset menghapus pilihan serta filter, bukan hanya mengubah label.

### Verifikasi

```bash
php vendor/phpunit/phpunit/phpunit tests/Feature/Commerce/AdminOrdersTest.php --no-progress
node node_modules/@playwright/test/cli.js test tests/e2e/admin.spec.js
```

## 8. Tahap 5 — Putuskan aturan bisnis yang belum jelas

Tahap ini menghasilkan keputusan dan acceptance criteria, bukan langsung mengubah aplikasi. Pertanyaan dibagi menurut domain; keputusan yang saling bergantung tidak dipaksakan dalam satu putaran.

| Domain | Keputusan yang diperlukan | Rekomendasi awal untuk dibahas, belum menjadi kontrak |
|---|---|---|
| POS | Boleh/tidaknya kustom/expired via POST; pecahan; cart campuran invalid | Tolak produk tak layak dan qty noninteger; satu cart gagal seluruhnya, tanpa penjualan parsial diam-diam. |
| Pembayaran setelah cancel | Settlement terlambat, stok sudah kembali, audit dan tindak lanjut | Catat uang diterima untuk rekonsiliasi; jangan otomatis membuka order/deduct stok ulang. |
| Retur/refund | Status pemicu refund/restock, jumlah barang, duplikasi, batas waktu | Pisahkan persetujuan retur, pengembalian stok layak jual, dan pengembalian uang. |
| Expiry | Batas tanggal/timezone dan restock dengan tanggal lama | Putuskan berdasarkan operasi toko; test kompatibilitas existing bukan persetujuan kebijakan. |
| Partial failure | Efek tersisa bila DB, file, provider atau notifikasi gagal | Data bisnis tidak parsial; cleanup file eksplisit; kegagalan notifikasi tidak otomatis membatalkan transaksi tersimpan. |
| Race | Hasil approve/reject/cancel atau dua pengajuan retur bersamaan | Tepat satu hasil terminal yang sah; request kalah tidak menimpa state yang sudah commit. |

Kriteria keluar: tabel transisi dan invariant disetujui, termasuk contoh sebelum/tepat/sesudah batas waktu. Setiap keputusan mempunyai TEST-ID pada registry existing. Buat ADR hanya bila keputusan benar-benar sulit dibalik dan membutuhkan alasan trade-off; jangan membuat dokumen baru untuk hal trivial.

### Keputusan tahap 5 yang disetujui pengguna

- POS: tolak kustom/expired dan quantity noninteger; cart campuran invalid gagal seluruhnya tanpa mutasi.
- Settlement terlambat: catat Paid untuk rekonsiliasi, order tetap batal, stok tidak dikurangi ulang, tanpa refund otomatis.
- Retur: persetujuan/status tidak otomatis refund atau restock; tindakan tersebut tetap terpisah, tanpa fitur baru otomatis.
- Expiry: mulai awal tanggal expiry menurut timezone toko. Restock produk expired wajib tanggal baru setelah hari ini; omitted/lampau/hari ini ditolak.
- Atomicity: DB bisnis atomik; file baru dibersihkan bila DB gagal; notifikasi gagal tidak membatalkan bisnis yang sudah tersimpan. Approve/reject/cancel membaca state terbaru setelah lock; state terminal tidak ditimpa. Pengajuan retur bersamaan untuk order sama menghasilkan satu retur.


## 9. Tahap 6 — Ketahanan transaksi dan bukti integrasi

Pecah per domain yang keputusannya sudah selesai; jangan menunggu seluruh tahap 5 jika kontrak satu domain sudah jelas.

### Pekerjaan

- Tambahkan failure injection pada seam DB/storage/provider nyata, bukan mock controller atau harga/stok inti.
- Uji approve vs reject vs cancel dan duplikasi retur memakai proses/koneksi terpisah serta sinkronisasi deterministik. Jangan memakai sleep acak sebagai bukti race.
- Periksa atomicity state order/payment, stok, cap idempotensi, metrik customer dan lifecycle file.
- Pertahankan suite lock MySQL dan guard database testing. Tidak ada migrasi database aplikasi.
- Jika sandbox provider diperlukan: gunakan akun testing dan persetujuan operasi terpisah, jangan memakai pembayaran nyata untuk membuktikan regression rutin.
- Printer fisik, consent Google live dan provider map live adalah exit khusus bila memang diperlukan; jangan menyebut simulasi sebagai live verification.

### Kriteria selesai

- Failure/race yang disepakati mempunyai hasil deterministik dan tidak meninggalkan mutasi parsial.
- Evidence membedakan HTTP fake, browser simulation, MySQL transaction, dan sandbox/live.
- Tidak menambah retry, fallback atau kebijakan refund baru tanpa kontrak.

### Verifikasi

```bash
php vendor/phpunit/phpunit/phpunit tests/Feature/Commerce/<file-yang-berubah>.php --no-progress
# Dengan DB_INTEGRATION_* eksplisit ke database khusus _testing:
php vendor/phpunit/phpunit/phpunit --configuration phpunit.integration.xml --filter <kasus-relevan>
```

Gunakan target file/case aktual setelah test dibuat, bukan mengeksekusi placeholder command di atas secara literal.

## 10. Tahap 7 — Penutupan, review dan laporan

- Review dua sumbu: kesesuaian kontrak dan kualitas/security implementasi. Tidak menganggap jumlah test sebagai bukti kecukupan.
- Jalankan file yang berubah dan test caller setelah edit terakhir. Browser berurutan; jangan menjalankan suite besar setiap edit.
- Untuk penutupan lintas tahap, kumpulkan hasil per domain yang terdampak; lane MySQL hanya untuk kontrak yang menyentuh transaksi/locking/constraint.
- Simpan bukti gagal sebelum fix dan lulus sesudah fix dengan command, exit code, aktor/input serta efek samping.
- Perbarui `TESTS.md`: empat temuan ditutup satu per satu hanya setelah bukti pascaperbaikan; aturan yang belum disetujui tetap `unverified`.
- Pertahankan `TEST-REPORT.md` sebagai laporan baseline historis. Laporan pascaperbaikan harus membedakan baseline dan hasil baru, bukan membuat seolah test baseline sudah mencakup bug yang baru ditemukan.
- Bila screenshot dipakai sebagai bukti, salin ke lokasi per kasus sebelum runner berikutnya membersihkan output.
- Catat pelajaran tooling singkat: satu pemilik port browser; subprocess dibatasi waktu; timeout orchestration bukan kegagalan assertion dan bukan hasil lulus.

### Definisi selesai

Empat cacat utama dianggap selesai hanya jika masing-masing memiliki reproduksi/regresi, perbaikan minimum, check terarah lulus setelah edit terakhir, dan bukti UI untuk permukaan yang berubah. Tahap bisnis lanjutan tidak boleh dilabel selesai hanya karena empat cacat awal sudah ditutup.

### Hasil pascaperbaikan

- Empat temuan awal ditutup di registry `TESTS.md`; baseline `TEST-REPORT.md` dipertahankan sebagai histori, bukan hasil ulang seluruh suite.
- Review menemukan dua gap tambahan dalam scope: tujuan GPS historis tertimpa profil dan file foto produk berubah sebelum commit. Keduanya diperbaiki beserta regresi kegagalan DB/storage dan snapshot.
- PHPUnit terarah setelah edit terakhir: AdminOrders 16/319, ProductManagement 41/315, GatewayPayment 38/316, PaymentProof 29/226, OrderLifecycle 17/121, CustomerReturns 15/107. POS/expiry beserta caller lolos pada run domain terkait; jumlah test tidak dijumlahkan karena run saling overlap.
- MySQL: ProofTransactions 16/273, ReturnSubmissionTransactions 6/81, StockTransactions 6/69. Race endpoint memakai lock wait yang teramati, bukan jeda tebakan.
- Chromium final: `pos.spec.js` + `staff-flows.spec.js` 5 lulus; `lifecycle.spec.js` 4 lulus. Perbaikan awal filter notifikasi 1 dan provider-flow 4 juga lulus. Bukan klaim full-suite ulang.
- Batas: tidak ada pembayaran/email/provider live; cleanup file yang ditolak filesystem dicatat di log, tidak mengembalikan transaksi DB yang sudah commit. Tidak ada schema migration atau commit Git.


## 11. Strategi pembatalan perubahan

| Kelompok | Cara membatalkan | Risiko yang harus tetap terlihat |
|---|---|---|
| Pembayaran/invoice | Revert perubahan tahap terkait melalui prosedur repo, tanpa reset data transaksi | Revert membuka kembali bypass/kebocoran; bukan solusi aman permanen. |
| Modal/filter | Revert perubahan view/controller tahap terkait | Cacat UI lama kembali; tidak membutuhkan rollback DB. |
| Tahap bisnis lanjutan | Rancang rollback khusus saat keputusan dan perubahan schema diketahui | Jangan mengarang rollback refund/stok atau menghapus histori keuangan. |

Tidak ada migrasi schema yang direncanakan untuk empat cacat awal. Jika implementasi membuktikan migrasi diperlukan, revisi scope, risiko dan rollback sebelum menjalankannya.

## 12. Rencana perbaikan temuan browser lokal terbaru

Status: **implementasi selesai; hasil verifikasi terarah dan batas target lokal dicatat pada HASIL-UJI-BROWSER-LOKAL.md. Bukti awal tetap dipertahankan sebagai histori.**
Sumber bukti: `HASIL-UJI-BROWSER-LOKAL.md`, khususnya foto order lama, filter retur kosong, keyboard FAQ, dan percobaan tanggal lampau yang diisolasi ulang. Hasil tahap terdahulu maupun jumlah test baseline tidak menutup temuan baru ini.

### 12.1 Sasaran dan batas

- Perbaiki empat masalah yang mempunyai bukti aktual, tanpa redesign, perubahan schema, reset database, atau penggantian seluruh suite test.
- Pertahankan kontrak pembayaran, ownership, snapshot historis, stok, refund, dan expiry yang sudah disepakati pada bagian 8.
- Pekerjaan dimulai dengan memperluas test existing pada seam perilaku yang relevan; bukti browser lama tetap menjadi bukti gagal, bukan dijalankan ulang sekadar mengonfirmasi temuan.
- Pemeriksaan kode di bawah adalah dasar rencana, bukan hasil implementasi. Keputusan teknis final mengikuti penelusuran caller dan test saat implementasi.
- Tidak melakukan migrasi massal URL snapshot, menyalin foto produk terbaru ke order lama, atau mengubah konfigurasi global untuk menutupi bug tampilan.
- Tidak menjalankan pembayaran nyata, pengiriman email tambahan, atau provider eksternal untuk empat perbaikan lokal ini.

### 12.2 Matriks bukti dan target

| ID lokal | Prioritas | Bukti runtime | Bukti kode yang sudah dibaca | Target minimum |
|---|---|---|---|---|
| FIX-LOCAL-01 | Tinggi | `?filter=&search=...` tidak menemukan retur; tanpa `filter=` pencarian yang sama menemukan data. | `ReturController::index` memakai `has('filter')`, lalu memfilter status selain All; form retur mengirim hidden filter bernilai kosong. | `app/Http/Controllers/Admin/ReturController.php`, `resources/views/Admin/kelola_penjualan/returs.blade.php`, `tests/Feature/Commerce/AdminReturnsTest.php`, kasus retur di `tests/e2e/lifecycle.spec.js`. |
| FIX-LOCAL-02 | Sedang | Gambar order 15 memakai `http://localhost/storage/...` dan `naturalWidth=0` pada origin port 8000. | `OrderItemImage::url` mengembalikan URL http/https apa adanya; helper dipakai dashboard, history, dan pemetaan item pada controller pelanggan. | `app/Support/OrderItemImage.php`, caller gambar order, `tests/Feature/Commerce/CustomerOrdersTest.php`, kasus gambar pada browser pelanggan. |
| FIX-LOCAL-03 | Sedang | Tab melewati pertanyaan FAQ; pertanyaan berupa div onclick tanpa role dan tidak fokusable. | `faq.blade.php` memakai `.faq-q` berupa div; `faq.spec.js` existing menguji klik/search, belum keyboard. | `resources/views/Pelanggan/faq.blade.php`, script/style accordion yang dirujuk view, `tests/e2e/faq.spec.js`. |
| FIX-LOCAL-04 | Sedang | Submit tanggal lampau tetap di form tanpa feedback yang ditemukan; mengubah hanya tanggal menjadi mendatang berhasil. | `ProdukController::validateStockExpiry` melempar ValidationException untuk penambahan stok dengan expiry tidak sah; field tanggal pada `products_form.blade.php` belum menampilkan error per field. | `resources/views/Admin/kelola_produk/products_form.blade.php`, pesan validasi controller bila diperlukan, `tests/Feature/Catalog/ProductManagementTest.php`, kasus produk di `tests/e2e/staff-flows.spec.js`. |

FIX-LOCAL-02 belum membuktikan file aslinya hilang: bedakan kesalahan origin URL, berkas lokal tidak ada, dan URL eksternal sebelum memilih penanganan.

### 12.3 Urutan pelaksanaan

1. **Filter retur:** perubahan terlokalisasi dan menghalangi staf menemukan pengajuan.
2. **Gambar historis:** telusuri semua pemakai helper sebelum mengubah keluaran bersama.
3. **Feedback tanggal:** tampilkan penolakan server tanpa melonggarkan aturan stok/expiry.
4. **FAQ keyboard:** perbaiki semantik dan state interaksi tanpa mengubah isi FAQ atau desain.
5. **Penutupan:** review kontrak dan kualitas, verifikasi terarah, lalu catat hasil per temuan.

Keempatnya dapat dipisah menjadi perubahan kecil. Jika dikerjakan paralel, tetapkan pemilik file dan jalankan browser serial karena runner berbagi runtime/artefak. Tidak perlu memecah menjadi proyek multi-sesi atau refactor lintas domain.

### 12.4 FIX-LOCAL-01 — Filter retur kosong

Langkah:

1. Tambahkan regresi HTTP untuk filter omitted, kosong, dan All dengan pencarian yang sama; hasil harus identik dan hanya berisi baris yang cocok.
2. Cakup filter status tunggal, multiselect status existing, kombinasi search, reset, reload, dan pagination. Jangan mengubah prioritas status multiselect secara tidak sengaja.
3. Perlakukan nilai filter kosong/null sebagai tanpa filter. Jangan menghasilkan kondisi status kosong/null pada query database.
4. Selaraskan form agar tidak menyimpan filter kosong sebagai pilihan aktif; perbaikan backend tetap wajib untuk tautan lama yang sudah mempunyai `filter=`.
5. Pertahankan count tab dan pembatasan role; status valid masih harus menyaring data, bukan seluruh request dipaksa menjadi All.

Kriteria penerimaan:

- Pencarian nomor/pelanggan/produk yang diketahui menghasilkan hasil sama dengan dan tanpa `filter=` kosong.
- Filter valid menyertakan/mengeluarkan baris yang tepat; URL, kontrol terpilih, dan hasil konsisten sesudah reload/pagination.
- Reset menghapus filter/pencarian. Tidak ada mutasi retur, order, stok atau pembayaran.

### 12.5 FIX-LOCAL-02 — Gambar snapshot order lama

Langkah:

1. Petakan sumber `image`, `img`, fallback produk, dan fallback logo; telusuri dashboard, history, detail desktop/mobile, serta order-success bila menggunakan snapshot yang sama. Gunakan referensi simbol bila language server tersedia; jangan membuat resolver kedua.
2. Buat fixture file gambar yang benar-benar tersedia pada storage terisolasi dan snapshot URL host/port lokal lama. Pisahkan kasus file ada dari file hilang.
3. Normalisasi hanya URL aset lokal yang dapat dikenali sebagai milik aplikasi ke origin/path aset yang benar. Jangan menghapus host dari setiap URL http/https: URL CDN/eksternal yang sah harus tetap utuh.
4. Pertahankan snapshot sebagai prioritas. Perubahan foto produk setelah order, atau produk terhapus, tidak boleh mengganti foto historis yang masih tersedia.
5. Untuk berkas lokal yang benar-benar hilang, gunakan fallback aplikasi yang sudah ada. Hindari request jaringan server ke URL eksternal hanya untuk mengecek keberadaan gambar dan hindari penambahan query produk berulang yang tidak diperlukan.
6. Jika ditemukan origin legacy nonlokal yang tidak bisa dipetakan pasti, laporkan sebelum rewrite data; jangan menebak bahwa semua host lama milik aplikasi.

Kasus regresi dan penerimaan:

- Snapshot relatif `storage/...`, bare path storage, image/img, dan URL lokal lama memuat gambar yang benar.
- Snapshot tetap benar setelah foto produk diganti atau produknya dihapus.
- URL eksternal tidak diam-diam dialihkan ke storage lokal.
- Snapshot kosong/file lokal hilang memakai fallback; gambar fallback tidak memicu loop error.
- Pada dashboard, history, dan detail desktop/mobile, gambar yang diharapkan selesai load dengan `naturalWidth > 0`; bukan hanya assert atribut src.
- Tidak ada perubahan nilai harga, item order, ownership, atau snapshot tersimpan untuk memperbaiki presentasi.

### 12.6 FIX-LOCAL-04 — Feedback tanggal kedaluwarsa

Langkah:

1. Pertahankan guard server existing. Untuk penambahan stok, expiry yang tidak kosong harus setelah hari ini; restock produk expired wajib tanggal baru setelah hari ini, menurut timezone toko.
2. Kunci waktu pada HTTP test agar tanggal kemarin/hari ini/besok deterministik. Jangan mengubah jam sistem perangkat.
3. Verifikasi penolakan menghasilkan session error `tanggal_expired` dan tidak meninggalkan produk, perubahan stok, atau upload baru.
4. Render pesan server dekat input tanggal, tandai invalid, hubungkan pesan ke input, dan pertahankan nilai input non-file setelah redirect. Jelaskan bila foto perlu dipilih ulang, bukan mengklaim file input bertahan.
5. Jika pesan restock dipakai pada create, sesuaikan wording agar menyebut operasi yang benar atau gunakan pesan umum penambahan stok. Jangan mengubah kebijakan expiry agar form terlihat sukses.
6. Uji create dan edit/restock yang relevan; jangan mewajibkan tanggal pada produk kustom atau kasus lain yang memang dibolehkan kontrak existing.

Kriteria penerimaan:

- Tanggal kemarin/hari ini yang ditolak menampilkan alasan jelas, tanpa mutasi bisnis/file yang tersisa.
- Tanggal besok yang sah tersimpan dengan qty yang benar.
- Nama/harga/qty/kategori/tanggal yang diisi tetap tersedia untuk koreksi; field tanggal dapat diakses keyboard dan pesan terkait terbaca.
- Pengeditan biasa tanpa penambahan stok tidak mendapat kebijakan baru yang tidak diminta.

### 12.7 FIX-LOCAL-03 — FAQ dapat dioperasikan keyboard

Langkah:

1. Ganti kontrol pertanyaan dengan button type=button; pertahankan tampilan melalui kelas existing, bukan redesign.
2. Hubungkan tombol dan panel dengan ID unik, aria-controls dan aria-expanded. Sinkronkan state ketika klik, Enter/Space, filter kategori, dan pencarian mengubah tampilan.
3. Gunakan perilaku keyboard native; jangan menambah handler keydown yang menggandakan toggle bawaan button.
4. Pertahankan indikator fokus yang terlihat. Panel tertutup tidak boleh menyisakan konten interaktif yang bisa difokuskan secara tersembunyi.
5. Perluas kasus browser existing untuk Tab, Enter, Space, buka/tutup, perpindahan kategori, search tanpa hasil dan pemulihannya.

Kriteria penerimaan:

- Semua pertanyaan yang terlihat dapat dicapai Tab dan dioperasikan Enter/Space.
- Label tombol sesuai pertanyaan, aria-expanded mengikuti panel, dan fokus terlihat.
- Search/kategori/empty state existing tetap bekerja pada desktop dan mobile.
- Hasil bukan klaim kepatuhan WCAG penuh; pemeriksaan ini hanya menutup kendala keyboard accordion yang terbukti.

### 12.8 Verifikasi terarah saat implementasi

Tidak menjalankan command berikut saat penyusunan rencana. Setelah perubahan domain selesai, jalankan hanya file/kasus yang mencakup perilaku berubah dan caller-nya; seluruh suite tidak menjadi default.

| Perubahan | Pemeriksaan HTTP/PHP | Pemeriksaan browser |
|---|---|---|
| Filter retur | `php vendor/phpunit/phpunit/phpunit tests/Feature/Commerce/AdminReturnsTest.php --no-progress` | Kasus retur terpilih dari `tests/e2e/lifecycle.spec.js`, termasuk input kosong, status valid, reset, reload/pagination. |
| Resolver gambar | `php vendor/phpunit/phpunit/phpunit tests/Feature/Commerce/CustomerOrdersTest.php --no-progress`; tambah kasus helper terisolasi bila belum ada, lalu jalankan test caller lain yang ditemukan. | Kasus gambar order pelanggan yang diperluas pada test existing; verifikasi load aktual pada desktop/mobile. |
| Feedback tanggal | `php vendor/phpunit/phpunit/phpunit tests/Feature/Catalog/ProductManagementTest.php --no-progress` | Kasus produk terpilih dari `tests/e2e/staff-flows.spec.js`: submit invalid → pesan → koreksi → simpan. |
| FAQ keyboard | `php vendor/phpunit/phpunit/phpunit tests/Feature/Content/PublicPagesTest.php --no-progress` bila render terdampak | `node node_modules/@playwright/test/cli.js test tests/e2e/faq.spec.js` |

Untuk kasus terpilih, gunakan `node node_modules/@playwright/test/cli.js test <file-aktual> --grep <judul-kasus-aktual>` setelah nama kasus tersedia; jangan mengeksekusi placeholder.

- Runner E2E memakai lingkungan terisolasi existing port 8765; bukan DB aplikasi port 8000.
- Konfirmasi hasil pada browser lokal port 8000 dilakukan sesudah fix, hanya untuk permukaan yang berubah dan dengan izin mutasi QA existing. Jangan menyebut hasil runner 8765 sebagai bukti target 8000.
- Jalankan setiap edge case di atas, bukan hanya menalar hasil. Catat command, hasil aktual, role/input, dan bukti screenshot bila relevan.
- Untuk perubahan output helper, jalankan test caller yang mengonsumsi output tersebut; jangan hanya test helper secara langsung.
- Tidak perlu MySQL concurrency untuk empat perubahan presentasi/filter ini kecuali diagnosis menemukan perubahan transaksi/locking yang benar-benar diperlukan.

### 12.9 Hal yang tidak otomatis dimasukkan sebagai bug

| Observasi | Perlakuan dalam rencana |
|---|---|
| POS tanpa input uang diterima/kembalian | Permintaan fitur/keputusan kebutuhan terpisah, bukan memperluas fix transaksi saat ini. |
| Sort harga mendahulukan stok tersedia | Pertahankan perilaku sampai kontrak urutan diputuskan. |
| Ringkasan expiry/retur tetap global pada filter penjualan | Klarifikasi cakupan filter sebelum mengubah laporan. |
| Ekspor Sheets hanya sampai dialog penyalinan | Kekurangan bukti end-to-end; jangan menyebut ekspor rusak atau lulus. |
| OTP valid/resend/reset, Google, gateway, expiry otomatis, upload invalid/bulk/account lainnya belum lengkap | Backlog verifikasi terpisah. Status belum teruji bukan temuan gagal. |

### 12.10 Definisi selesai dan pembatalan

- Masing-masing FIX-LOCAL mempunyai regresi perilaku, perubahan minimum, test terarah lulus setelah edit terakhir, dan bukti UI sesuai kriteria penerimaannya.
- Review memeriksa kontrak serta kualitas/security: jangan memperbaiki gambar dengan membocorkan data, filter dengan menghapus pembatasan, atau tanggal dengan menonaktifkan validasi.
- Perbarui registry `TESTS.md` menggunakan konvensi ID existing, lalu tambahkan hasil pascaperbaikan pada laporan browser. Bukti awal dipertahankan sebagai histori, bukan diganti seolah sejak awal lulus.
- Rapikan status historis laporan yang masih menulis kasus sudah diuji sebagai belum diuji; verdict akhir harus mengikuti bukti terbaru dan tetap menyebut gap provider.
- Pertahankan ledger finansial QA: produk 14, order 29–31, retur 11–12. Tidak menghapus histori finansial demi hasil cleanup bersih.
- Tidak ada migrasi schema/data yang direncanakan. Jika diperlukan, revisi risiko/izin sebelum menjalankannya.
- Pembatalan perubahan dilakukan per kelompok file melalui prosedur repo yang aman, tanpa reset DB; konsekuensinya bug kelompok tersebut kembali. Tidak melakukan rollback atau commit pada tahap perencanaan.

## 13. Rencana penguatan validasi tanggal kedaluwarsa

Status: **diimplementasikan**. Showcase wajib tanggal setelah hari ini; kustom tidak wajib. Regresi Catalog dan caller akses/upload: **201 test / 1268 assertions lulus**; Playwright `TEST-PRODUCT-001`: **1 lulus**. Pemeriksaan browser port 8000 pada context admin terisolasi membuktikan kosong/kemarin/hari ini invalid dan besok valid tanpa menulis produk.

### 13.1 Kontrak yang disepakati

- Produk showcase: tanggal kedaluwarsa **wajib diisi** dan harus **setelah hari ini**, berdasarkan zona waktu toko. Kosong, hari ini, kemarin, dan tanggal lebih lama ditolak pada tambah maupun edit, termasuk ketika stok tetap atau berkurang.
- Produk kustom: tanggal **opsional/tidak berlaku**, input dinonaktifkan dan tidak required; server menyimpan null seperti perilaku existing. Tidak ada tanggal buatan otomatis.
- Produk showcase lama bertanggal kosong/kedaluwarsa harus diperbaiki dengan tanggal yang benar sebelum perubahan form dapat disimpan. Jangan memigrasikan atau mengarang tanggal untuk meloloskan validasi.

### 13.2 Perubahan browser

1. Pada `resources/views/Admin/kelola_produk/products_form.blade.php`, tampilkan label wajib untuk showcase; gunakan label opsional/tidak berlaku untuk kustom.
2. Sinkronkan required, disabled, pesan inline, aria-invalid, dan custom validity saat jenis produk atau tanggal berubah. Showcase kosong memakai pesan wajib; tanggal hari ini/lampau memakai pesan harus setelah hari ini.
3. Gunakan setCustomValidity agar bukan sekadar peringatan visual. Tanggal besok/setelahnya menghapus error; mengosongkan tanggal showcase tetap invalid.
4. Periksa validitas sebelum konfirmasi edit maupun pengiriman form. Tombol Simpan dan Enter harus sama-sama diblokir; alur konfirmasi tidak boleh melewati validasi dengan submit langsung.
5. Beralih ke kustom membersihkan custom validity dan required agar tidak ada blokir input tersembunyi; kembali ke showcase menerapkan ulang aturan wajib dan batas tanggal.

### 13.3 Perubahan server

1. Pada `app/Http/Controllers/Admin/ProdukController.php`, terapkan aturan wajib dan tanggal setelah hari ini untuk showcase pada create/update tanpa bergantung pada kenaikan stok.
2. Pertahankan normalisasi kustom ke null serta pemeriksaan restock yang masih relevan. Penolakan terjadi sebelum mutasi bisnis/upload file; pesan tidak terbatas pada penambahan stok.
3. Request langsung atau JavaScript nonaktif harus tetap ditolak untuk showcase kosong/hari ini/lampau. Jangan hanya mengandalkan required atau setCustomValidity browser.

### 13.4 Regresi dan kriteria penerimaan

| Skenario | Hasil wajib |
|---|---|
| Tambah showcase: tanggal kosong | Pesan wajib; submit diblokir; request langsung ditolak |
| Tambah/edit showcase: hari ini, kemarin atau lebih lama | Pesan langsung; Simpan/Enter tidak menyimpan; server menolak |
| Edit showcase: stok naik, tetap, turun | Aturan tanggal wajib dan batas berlaku pada semuanya |
| Showcase: besok/setelahnya | Error bersih dan penyimpanan berhasil |
| Showcase valid lalu tanggal dikosongkan | Kembali invalid; tidak boleh tersimpan |
| Kustom: tanggal kosong | Tidak required; dapat disimpan sebagai null |
| Showcase → kustom → showcase | Required, disabled dan custom validity mengikuti jenis tanpa blokir tersembunyi |
| Penolakan server dengan upload | Input teks dipertahankan; tidak ada mutasi DB/file baru yang tertinggal |

Perluas `tests/Feature/Catalog/ProductManagementTest.php` dan kasus produk pada `tests/e2e/staff-flows.spec.js`; perbarui assertion/fixture caller yang sebelumnya mengandalkan showcase tanpa tanggal. Jalankan test produk dan caller terdampak secara terarah setelah edit terakhir, lalu verifikasi browser port 8000 memakai fixture QA baru. Bersihkan hanya fixture baru, pertahankan histori finansial QA, dan catat terpisah bukti pesan langsung, submit diblokir, serta penolakan server. Tidak ada perubahan kode, migrasi data, atau eksekusi test pada tahap penyusunan rencana ini.
