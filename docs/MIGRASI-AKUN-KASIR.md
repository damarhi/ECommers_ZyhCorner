# Akun kasir

Identitas kasir menggunakan `cassiers.user_id`, bukan kesamaan email. Akun login dan password berasal dari `users`; `cassiers` menyimpan status serta salinan nama/email yang diperbarui bersama akun. Setiap profil wajib terhubung ke satu akun berperan `kasir`. Kasir tanpa profil aktif tidak dapat mengakses aplikasi.

## Status migrasi

Pemetaan data lama pada database lokal telah selesai. Perintah pemetaan sementara beserta pengujian khususnya telah dihapus. Folder perintah yang kosong juga dihapus. Migration yang sudah diterapkan tetap dipertahankan sebagai riwayat struktur database.

Pada database baru, jalankan migration pada database kosong, kemudian seeder. Seeder membuat akun terlebih dahulu dan menghubungkan profil menggunakan ID.

Database lama dari lingkungan lain atau backup sebelum perubahan tidak lagi dapat menggunakan perintah pemetaan otomatis. Sebelum menerapkan migration terakhir, seluruh profil harus dipetakan ke akun kasir yang benar dengan prosedur rekonsiliasi tersendiri. Jangan langsung menjalankan migration terakhir pada data lama yang belum dipetakan. Pesan kesalahan dalam migration historis masih menyebut perintah lama; migration yang sudah diterapkan tidak diubah.

## Aturan hubungan

`user_id` wajib diisi dan unik. Foreign key RESTRICT mencegah penghapusan akun yang masih memiliki profil. Fitur hapus kasir menghapus profil lalu akun dalam satu transaksi. Kolom password duplikat pada `cassiers` sudah dihapus; kredensial login hanya berada di `users`.
