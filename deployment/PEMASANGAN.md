# Pemasangan produksi

## Prasyarat

Hosting harus memenuhi composer.lock (PHP >= 8.3 dan ekstensi dependency), MySQL, HTTPS, cron, dan document root ke public/. Aktifkan GD beserta decoder/encoder JPEG, PNG, WebP untuk kompresi gambar. Periksa batas upload PHP, post_max_size, memory_limit, serta batas request web server; batas input harus cukup untuk gambar sumber sebelum dikompresi. Jangan gunakan permission 777.

## Membuat paket

Dari root proyek, gunakan Node yang didukung Vite 8 dan Composer:

```sh
npm ci
npm run build
node deployment/package.mjs
```

Script mencetak direktori rilis sementara di luar proyek. Bisa menentukan direktori baru sebagai argumen. Script menginstal dependency produksi dari lock tanpa mengubah vendor lokal. Paket tidak menyertakan .env, data database, unggahan, cache lokal, tests, docs atau node_modules. composer.json/lock tetap asli agar instalasi dependency dapat direproduksi. Unggah isi direktori rilis; jangan unggah seluruh repository. Build lokal Windows tidak membuktikan kompatibilitas server Linux: jalankan composer check-platform-reqs --no-dev pada server.

## Instalasi server

1. Backup database dan storage/app sebelum pembaruan. Jika public/uploads masih berisi gambar yang digunakan aplikasi, backup dan pindahkan juga direktori tersebut secara terpisah. Jangan menimpa unggahan produksi dengan direktori kosong rilis.
2. Pasang proyek di luar public_html, lalu arahkan document root domain ke public/ proyek. Jika panel tidak mengizinkannya, minta penyedia mengatur root dengan benar; jangan mengekspos root proyek.
3. Salin .env.example paket menjadi .env; isi domain HTTPS, database khusus aplikasi, key integrasi, lokasi toko, alamat email pengirim dan notifikasi. Placeholder example.com dan nilai kosong harus diganti. Rahasiakan .env.
4. Instalasi baru: php artisan key:generate --force. Pemindahan instalasi: gunakan APP_KEY lama jika ada data terenkripsi; jangan menggantinya pada setiap deploy.
5. Beri user web izin tulis storage/ dan bootstrap/cache/ saja sesuai kebutuhan hosting.
6. Jalankan perintah berikut dari root aplikasi setelah .env siap:

```sh
composer check-platform-reqs --no-dev
php artisan package:discover --ansi
php artisan migrate --force
php artisan storage:link
php artisan config:cache
php artisan route:cache
php artisan view:cache
```

Untuk pindah data lokal, impor salinan database dan file unggahan sebelum migration, setelah diuji di staging. Jangan gunakan migrate:fresh, migrate:refresh atau menjalankan semua seeder contoh. Pembuatan akun admin baru harus dilakukan melalui prosedur yang ditinjau, bukan kredensial contoh.

## Integrasi dan pekerjaan berkala

- Google: redirect URI harus persis sesuai GOOGLE_REDIRECT_URL yang digunakan aplikasi.
- Midtrans: atur notification URL https://DOMAIN/midtrans-callback. Uji sandbox dahulu; key dan flag produksi harus cocok sebelum transaksi nyata.
- SMTP Email: isi `MAIL_MAILER=smtp`, `MAIL_HOST`, `MAIL_PORT`, `MAIL_SCHEME` (`smtps` untuk port 465 SSL atau `null` untuk port 587 STARTTLS), `MAIL_USERNAME`, `MAIL_PASSWORD`, dan `MAIL_FROM_ADDRESS` sesuai akun email hosting/SMTP, lalu uji OTP; mailer `log` tidak mengirim email.
- Pengiriman: konfirmasi lokasi asal, kredensial, dan mode lingkungan.
- Cron setiap menit, dengan path PHP dan aplikasi dari hosting:

```cron
* * * * * cd /PATH/APLIKASI && /PATH/PHP artisan schedule:run >> /PATH/APLIKASI/storage/logs/scheduler.log 2>&1
```

Scheduler menyinkronkan produk kedaluwarsa setiap jam. Notifikasi afterResponse tidak memerlukan worker untuk jalur tersebut; audit job antrean lain sebelum memutuskan kebutuhan worker permanen. Atur rotasi log scheduler dan aplikasi serta backup database/unggahan dengan retensi dan salinan di luar server.

## Gerbang sebelum membuka website

- /up merespons sukses; periksa database juga, bukan /up saja.
- .env, composer.json, log dan backup SQL tidak dapat diakses lewat web.
- Guest: katalog, gambar dan detail produk.
- Pelanggan: registrasi/OTP, login, Google, checkout, ongkir, pembayaran sandbox/callback, riwayat dan bukti bayar.
- Kasir: login, POS, transaksi dan stok.
- Admin: produk, kompresi gambar, banner, pesanan, laporan dan pengaturan.
- Pastikan cookie secure, tidak ada mixed content atau kebocoran stack trace.
- Uji produk kedaluwarsa dan pemulihan backup di staging.

## Pembaruan dan pemulihan

Siapkan rilis baru di direktori terpisah dan pertahankan storage serta .env produksi. Untuk perubahan skema yang tidak kompatibel, gunakan jendela pemeliharaan (artisan down), backup, migration, cache, pemeriksaan singkat, lalu artisan up. Simpan rilis sebelumnya. Jangan rollback migration secara membabi buta; pemulihan kode harus kompatibel dengan skema atau disertai prosedur restore database yang memperhitungkan transaksi setelah backup.

Pemasangan nyata dan bukti uji hosting belum dapat dilakukan tanpa domain, jenis hosting, serta akses server. Paket bukan backup data bisnis.
