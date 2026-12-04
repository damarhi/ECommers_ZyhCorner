# Migrasi detail pesanan

`detail_pesanan` menyimpan nama, harga, jumlah, gambar, dan tulisan kustom saat transaksi. Perubahan katalog tidak mengubah snapshot. Penghapusan produk mengosongkan referensi produk tanpa menghapus riwayat.

1. Cadangkan database dan coba migrasi pada salinan MySQL. Jalankan `php artisan orders:check-detail-backfill` sebelum menghapus kolom lama; perintah tidak menulis data dan melaporkan pesanan pertama yang perlu direkonsiliasi. Ulangi setelah setiap koreksi.
2. Dalam jendela pemeliharaan, hentikan checkout, POS, worker, serta penulis lain. Koordinasikan pengiriman ulang dan rekonsiliasi callback pembayaran saat layanan dipulihkan.
3. Terapkan migrasi pembuatan tabel dan backfill, lalu migrasi penghapusan `items` setelah semua pembaca dan penulis berpindah. Migrasi terakhir membandingkan detail dengan sumber sebelum menghapus kolom. Jangan jalankan ulang backfill setelah transaksi dengan skema baru dibuka.
4. Verifikasi checkout, POS, pembatalan, laporan, dan riwayat sebelum membuka akses.

Rollback struktur tidak dapat memulihkan kolom sumber. Setelah transaksi baru diterima, gunakan perbaikan maju atau bentuk ulang JSON dari baris detail sebelum menjalankan backend lama. Jangan memulihkan backup lama tanpa rekonsiliasi transaksi setelah backup.
