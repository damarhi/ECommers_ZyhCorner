# Migrasi detail pesanan

`detail_pesanan` menyimpan nama, harga, jumlah, gambar, dan tulisan kustom saat transaksi. Perubahan katalog tidak mengubah snapshot. Penghapusan produk mengosongkan referensi produk tanpa menghapus riwayat.

1. Cadangkan database dan coba migrasi pada salinan MySQL. Jalankan `php artisan orders:check-detail-backfill` sebelum menghapus kolom lama; perintah tidak menulis data dan melaporkan pesanan pertama yang perlu direkonsiliasi. Ulangi setelah setiap koreksi.
2. Dalam jendela pemeliharaan, hentikan checkout, POS, worker, serta penulis lain. Koordinasikan pengiriman ulang dan rekonsiliasi callback pembayaran saat layanan dipulihkan.
3. Terapkan migrasi pembuatan tabel dan backfill, lalu migrasi penghapusan `items` setelah semua pembaca dan penulis berpindah. Migrasi terakhir membandingkan detail dengan sumber sebelum menghapus kolom. Jangan jalankan ulang backfill setelah transaksi dengan skema baru dibuka.
4. Verifikasi checkout, POS, pembatalan, laporan, dan riwayat sebelum membuka akses.

Rollback struktur tidak dapat memulihkan kolom sumber. Setelah transaksi baru diterima, gunakan perbaikan maju atau bentuk ulang JSON dari baris detail sebelum menjalankan backend lama. Jangan memulihkan backup lama tanpa rekonsiliasi transaksi setelah backup.

## Standardisasi penamaan

Migration `2026_12_04_000004_seragamkan_nama_tabel_dan_kolom.php` mengganti nama tabel bisnis ke bahasa Indonesia dan kolom ke bahasa Inggris, tanpa membuat ulang data. Migration historis tetap memakai nama lama agar instalasi dari database kosong mengikuti urutan yang sama.

Terapkan kode dan skema dalam jendela pemeliharaan yang sama. Cadangkan database, hentikan penulis, uji migration pada salinan database, lalu jalankan `php artisan migrate`. Jangan menjalankan kode baru pada skema lama. Untuk pemulihan sebelum transaksi dibuka, rollback migration penamaan dan kembalikan versi kode bersama-sama; sesudah transaksi dibuka, utamakan perbaikan maju.

Nama tabel detail tetap `detail_pesanan`; kolom snapshot menjadi `product_name`, `quantity`, `unit_price`, `original_price`, `custom_text`, `product_image`, dan `sort_order`. Referensi menjadi `order_id` dan `product_id`. Nama serta harga snapshot tetap milik transaksi, bukan pembacaan harga katalog terbaru.
