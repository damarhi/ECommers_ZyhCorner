# Skema Database & Panduan ERD Notasi Chen — Zyh Corner

Dokumen ini merangkum daftar tabel, atribut, *Primary Key (PK)*, *Foreign Key (FK)*, *constraint*, dan relasi/kardinalitas database Zyh Corner berdasarkan migrasi terbaru hingga `2026_12_08_000001_add_biteship_tracking_columns_to_pesanan_table.php` dan model Eloquent di `app/Models/` untuk kebutuhan pembuatan **ERD Notasi Chen**.

---

## 1. Panduan Simbol Notasi Chen

- **Persegi Panjang:** Entitas kuat (*Strong Entity*), misalnya `pengguna`, `kategori`, `produk`, `pesanan`.
- **Persegi Panjang Garis Ganda:** Entitas lemah (*Weak Entity*), misalnya `detail_pesanan`.
- **Oval Garis Bawah:** Atribut *Primary Key (PK)*.
- **Oval Biasa / Putus-putus:** Atribut biasa / atribut turunan/opsional (*Foreign Key* ditulis pada entitas dan/atau dijelaskan di relasi).
- **Belah Ketupat (*Diamond*):** Relasi (kata kerja) + garis kardinalitas (`1 : 1`, `1 : N`, atau `M : N`).
- **Belah Ketupat Garis Ganda:** *Identifying Relationship* (relasi pemilik entitas lemah, misalnya `pesanan` — `detail_pesanan`).

---

## 2. Daftar Entitas & Atribut (Domain Utama)

| No | Tabel (Entitas) | Primary Key (PK) | Foreign Key (FK) | Atribut & Constraint |
|---|---|---|---|---|
| 1 | `pengguna` | `user_id` | - | `name`, `email` (`UNIQUE`), `phone_number` (`VARCHAR(30) NULL`, `UNIQUE`), `password`, `remember_token`, `role` (`VARCHAR(20)`, `DEFAULT 'pelanggan'`, `INDEX`), `address`, `avatar`, `created_at`, `updated_at` |
| 2 | `kasir` | `id` | `user_id` -> `pengguna.user_id` | `user_id` (`NOT NULL`, `UNIQUE`), `name`, `email` (`INDEX`), `status` (`INDEX`), `image`, `created_at`, `updated_at` |
| 3 | `pelanggan` | `id` | `user_id` -> `pengguna.user_id` | `user_id` (`NULL`), `name`, `location`, `orders_count`, `spent`, `contact` (`INDEX`), `status` (`INDEX`), `created_at`, `updated_at` |
| 4 | `alamat_pengguna` | `id` | `user_id` -> `pengguna.user_id` | `label`, `recipient_name`, `recipient_phone`, `destination_area_id`, `destination_area_name`, `postal_code`, `street_address`, `notes`, `latitude`, `longitude`, `is_default`, `created_at`, `updated_at` |
| 5 | `kategori` | `category_id` | - | `category_name`, `category_image`, `created_at`, `updated_at` |
| 6 | `produk` | `product_id` | `category_id` -> `kategori.category_id` | `category_id` (`NULL`), `product_type` (`INDEX`), `product_name`, `price`, `max_price` (`NULL`), `product_status` (`INDEX`), `description`, `expiry_date` (`INDEX`), `allows_custom_text` (`BOOL`), `is_signature` (`BOOL`), `photo_1`, `photo_2`, `photo_3`, `photo_4`, `created_at`, `updated_at` |
| 7 | `diskon` | `discount_id` | `product_id` -> `produk.product_id` | `discount_name`, `discount_type`, `discount_value`, `start_date`, `end_date`, `status`, `created_at`, `updated_at` + `INDEX(status, start_date, end_date)` |
| 8 | `produk_kedaluwarsa` | `expiry_id` | `product_id` -> `produk.product_id` | `expiry_date`, `stock_quantity`, `action_status`, `notes`, `created_at`, `updated_at` |
| 9 | `pesanan` | `id` | `user_id` -> `pengguna.user_id` | `user_id` (`NULL`), `order_number`, `midtrans_order_id`, `biteship_order_id` (`INDEX`), `no_resi` (`INDEX`), `sales_type` (`INDEX`), `payment_method`, `shipping_method`, `customer_name`, `buyer_email` (`INDEX`), `shipping_address`, `order_notes`, `payment_status` (`INDEX`), `snap_token`, `order_status` (`INDEX`), `total` (`DECIMAL(15,2)`), `shipping_cost`, `cancel_reason`, `stock_restored_at`, `payment_proof`, `payment_proof_uploaded_at`, `payment_verification_notes`, `created_at`, `updated_at` |
| 10 | `detail_pesanan` *(Weak Entity)* | `id` | `order_id` -> `pesanan.id`, `product_id` -> `produk.product_id` | `product_id` (`NULL`), `product_name`, `quantity` (`UINT`), `unit_price` (`DECIMAL(17,4)`), `original_price` (`DECIMAL(17,4) NULL`), `custom_text`, `product_image`, `sort_order` + `UNIQUE(order_id, sort_order)` |
| 11 | `retur` | `id` | `user_id` -> `pengguna.user_id` *(relasi logis `order_id` -> `pesanan.order_number`)* | `user_id` (`NULL`), `customer_name`, `order_id` (`INDEX`), `reason`, `return_date` (`INDEX`), `product_name`, `status` (`INDEX`), `admin_notes`, `return_photo`, `created_at`, `updated_at` |

---

## 3. Tabel Pendukung (Non-Relasional) & Sistem Laravel

### Tabel Konten / Operasional Toko
| Nama Tabel | Primary Key (PK) | Atribut & Constraint |
|---|---|---|
| `spanduk` | `banner_id` | `banner_title`, `subtitle`, `banner_image`, `banner_position`, `link_url`, `sort_order`, `status`, `created_at`, `updated_at` + `INDEX(status, banner_position, sort_order)` |
| `pengaturan_toko` | `id` | `key` (`UNIQUE`), `value` (`TEXT`), `label`, `group`, `created_at`, `updated_at` |
| `pesan_kontak` | `id` | `name`, `email`, `subject`, `message`, `status` (`INDEX`), `created_at`, `updated_at` |
| `verifikasi_otp` | `email` *(string, non-increment)* | `otp_code`, `attempts` (`INT`), `expires_at`, `created_at`, `updated_at` |

### Tabel Bawaan Laravel
- `password_reset_tokens` (`email` PK)
- `sessions` (`id` PK, `user_id` ber-`INDEX`, `ip_address`, `user_agent`, `payload`, `last_activity` ber-`INDEX`)
- `cache`, `cache_locks`, `jobs`, `job_batches`, `failed_jobs`

---

## 4. Relasi, Kardinalitas, & Foreign Key Constraint

| Entitas 1 | Kata Kerja Relasi (Belah Ketupat) | Kardinalitas (Chen) | Entitas 2 | Referensi FK & Constraint `ON DELETE` |
|---|---|---|---|---|
| `pengguna` | `memiliki_profil_kasir` | **1 : 1** | `kasir` | `kasir.user_id` (`NOT NULL`, `UNIQUE`) -> `pengguna.user_id` (`ON DELETE RESTRICT`) |
| `pengguna` | `memiliki_profil_pelanggan` | **1 : 1** *(opsional)* | `pelanggan` | `pelanggan.user_id` (`NULL`) -> `pengguna.user_id` (`ON DELETE SET NULL`) |
| `pengguna` | `menyimpan` | **1 : N** | `alamat_pengguna` | `alamat_pengguna.user_id` -> `pengguna.user_id` (`ON DELETE CASCADE`) |
| `pengguna` | `membuat` | **1 : N** | `pesanan` | `pesanan.user_id` (`NULL`) -> `pengguna.user_id` (`ON DELETE SET NULL`) |
| `pengguna` | `mengajukan` | **1 : N** | `retur` | `retur.user_id` (`NULL`) -> `pengguna.user_id` (`ON DELETE SET NULL`) |
| `kategori` | `mengelompokkan` | **1 : N** | `produk` | `produk.category_id` (`NULL`) -> `kategori.category_id` (`ON DELETE SET NULL`) |
| `produk` | `memiliki_diskon` | **1 : N** | `diskon` | `diskon.product_id` -> `produk.product_id` (`ON DELETE CASCADE`) |
| `produk` | `tercatat_kedaluwarsa` | **1 : N** | `produk_kedaluwarsa` | `produk_kedaluwarsa.product_id` -> `produk.product_id` (`ON DELETE CASCADE`) |
| `pesanan` | `memiliki_item` *(Identifying)* | **1 : N** | `detail_pesanan` | `detail_pesanan.order_id` -> `pesanan.id` (`ON DELETE CASCADE`) |
| `produk` | `dipesan_dalam` | **1 : N** | `detail_pesanan` | `detail_pesanan.product_id` (`NULL`) -> `produk.product_id` (`ON DELETE SET NULL`) |
| `pesanan` | `diretur_melalui` *(Relasi Logis/Non-FK)* | **1 : N** | `retur` | `retur.order_id` merujuk string `pesanan.order_number` (`INDEX`, tanpa FK fisik di DB) |

> **Catatan Konsep M : N (Many-to-Many) untuk Chen ERD:**
> Secara konseptual, `pesanan` dan `produk` berelasi **M : N** yang telah dinormalisasi melalui entitas lemah/asosiatif `detail_pesanan` (menyimpan *snapshot* `product_name`, `unit_price`, `original_price`, `quantity`, `custom_text`, dan `product_image` agar riwayat transaksi tetap akurat meskipun master produk diubah atau dihapus).

---

## 5. Diagram Relasi Ringkas (Mermaid ER)

```mermaid
erDiagram
    pengguna ||--o| kasir : "user_id (RESTRICT)"
    pengguna ||--o| pelanggan : "user_id (SET NULL)"
    pengguna ||--o{ alamat_pengguna : "user_id (CASCADE)"
    pengguna ||--o{ pesanan : "user_id (SET NULL)"
    pengguna ||--o{ retur : "user_id (SET NULL)"
    kategori ||--o{ produk : "category_id (SET NULL)"
    produk ||--o{ diskon : "product_id (CASCADE)"
    produk ||--o{ produk_kedaluwarsa : "product_id (CASCADE)"
    pesanan ||--|{ detail_pesanan : "order_id (CASCADE)"
    produk ||--o{ detail_pesanan : "product_id (SET NULL)"
    pesanan ||--o{ retur : "order_number (logis)"
```
