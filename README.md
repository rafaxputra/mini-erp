# Mini ERP: Inventory and Sales Management System

Aplikasi internal **PT Nusantara Distribusi** untuk mencatat pembelian, penjualan, pengiriman, penerimaan barang, dan persediaan multi-gudang dalam satu sistem terpadu.

* **Teknologi:** CodeIgniter 4.7.6, PHP 8.2+ / 8.5, PostgreSQL 16, Tabler (Bootstrap 5), Composer 2.
* **Arsitektur:** Server-rendered MVC.
* **Database:** 15 tabel (`roles`, `users`, `categories`, `warehouses`, `suppliers`, `customers`, `units`, `products`, `purchase_orders`, `goods_receipts`, `sales_orders`, `deliveries`, `stock_movements`, `restock_alerts`, `audit_logs`), tanpa tabel `items` terpisah dan tanpa kolom `total_amount` (total dihitung di query).

---

## Fitur Utama

1. **Autentikasi & RBAC (5 Peran):** Admin, Staff Purchasing, Staff Gudang, Staff Sales, dan Manajemen.
2. **Master Data (Admin Only):** Kategori, Satuan, Gudang, Produk, Pemasok, Pelanggan, Pengguna, dan Peran.
   * Kode master (`PRD-xxx`, `SUP-xxx`, `CUS-xxx`, `GDG-xxx`) digenerate otomatis oleh sistem.
   * Produk baru otomatis dimulai dengan stok `0` (tidak ada input stok awal manual).
   * Validasi panjang karakter per field, auto-trim spasi, dan pemblokiran karakter berbahaya (`'`, `"`, `;`, `<`, `>`, `\`).
   * Hak lihat harga & margin di daftar produk dipisah sesuai peran (hanya **Manajemen** yang melihat **Margin %**; **Gudang** bebas harga).
3. **Pembelian (PO) & Penerimaan Barang (GR):**
   * PO dibuat oleh Purchasing (`Draft`), disetujui/ditolak oleh Manajemen (`Approved` / `Cancelled`), lalu barang diterima di gudang melalui GR (`Received`) yang menambah stok gudang penerima.
   * Dilengkapi guard kapasitas maksimum stok dan *Double Order Guard*.
4. **Penjualan (SO) & Pengiriman Barang (DO):**
   * SO langsung berstatus **Dikonfirmasi** dan mengalokasikan stok dari gudang pengirim. Jika stok kurang, sistem otomatis mengirim peringatan restock (`restock_alerts`) ke Purchasing.
   * Perubahan harga jual/beli dari harga master memerlukan kode otorisasi Manajer dan otomatis tercatat di **Log Aktivitas** (`/audit-logs`, modul **Otorisasi Harga**).
   * Pengiriman (DO) mendukung status **Terjadwal** (`scheduled`) dan **Dalam Pengiriman** (`shipping`, untuk kirim hari ini) yang dapat diselesaikan menjadi **Terkirim** (`delivered`) atau **Dibatalkan** (revisi SO atau batal total).
   * Tersedia halaman detail **GR** (`/goods-receipts/show/(:num)`) dan **DO** (`/deliveries/show/(:num)`) bebas harga dengan klik langsung pada baris tabel.
5. **Persediaan & Log Aktivitas:**
   * Stok per produk dan per gudang, serta **Mutasi Stok** dengan kolom terpisah: **Stok Awal**, **Masuk (IN)**, **Keluar (OUT)**, dan **Stok Akhir**.
   * **Log Aktivitas** (`/audit-logs`, *read-only* untuk Admin & Manajemen) mencatat seluruh CRUD Data Master, **Otorisasi Harga** (perubahan harga PO/SO), serta Login/Logout.
6. **Dashboard, Export PDF/Excel & Command Palette (`Ctrl+K`):**
   * Dashboard terpadu sesuai peran dengan filter periode (mingguan, bulanan, tahunan), grafik tren, laporan 10 produk terlaris, serta Export PDF (A4) dan Excel (`.xlsx`).

---

## Hak Akses per Peran

`Ya` = lihat & kelola/proses, `L` = hanya lihat (*read-only*), `-` = tidak ada akses.

| Fitur | Admin | Staff Purchasing | Staff Gudang | Staff Sales | Manajemen |
| --- | --- | --- | --- | --- | --- |
| Dashboard & Laporan | Ya | Ya | Ya | Ya | Ya |
| Kelola Kategori, Satuan, Gudang | Ya | - | L *(Gudang)* | - | L *(Gudang/Satuan)* |
| Kelola Produk | Ya | L | L *(bebas harga)* | L *(tanpa harga beli)* | L *(+ Margin %)* |
| Kelola Pemasok (Supplier) | Ya | L | - | - | L |
| Kelola Pelanggan (Customer) | Ya | - | - | L | L |
| Kelola Pengguna & Peran | Ya | - | - | - | - |
| Log Aktivitas (Audit Trail) | L | - | - | - | L |
| Buat & Batalkan Purchase Order | L | Ya | - | - | L *(+ Tolak)* |
| Setujui (ACC) Purchase Order | - | - | - | - | Ya |
| Catat Goods Receipt (GR) | L | - | Ya | - | L |
| Buat, Revisi & Batalkan Sales Order | L | - | - | Ya | L |
| Catat & Proses Delivery (DO) | L | - | Ya | - | L |
| Lihat Stok & Mutasi Stok | Ya | Ya | Ya | Ya | Ya |

---

## Cara Instalasi & Menjalankan

### Prasyarat

* **PHP 8.2+** (direkomendasikan 8.3 / 8.5) dengan ekstensi `pgsql`, `intl`, `mbstring`, `xml`, `curl`, `zip`.
* **PostgreSQL 16**
* **Composer 2**

### Langkah Instalasi

1. **Clone repositori dan masuk ke folder proyek:**

```bash
git clone <url-repo-anda> mini-erp
cd mini-erp
```

2. **Buat user dan database PostgreSQL:**

```sql
CREATE USER minierp WITH PASSWORD 'isi-password-sendiri';
CREATE DATABASE minierp_dev OWNER minierp;
```

3. **Salin file template `env` menjadi `.env` di folder root proyek:**

* **Linux / macOS / Git Bash:**
  ```bash
  cp env .env
  ```
* **Windows PowerShell:**
  ```powershell
  Copy-Item env .env
  ```

4. **Sesuaikan konfigurasi database dan URL di `.env`:**

```ini
app.baseURL = 'http://localhost:8080/'
app.appTimezone = 'Asia/Jakarta'

database.default.hostname = localhost
database.default.database = minierp_dev
database.default.username = minierp
database.default.password = isi-password-sendiri
database.default.DBDriver = Postgre
database.default.port = 5432
database.default.charset = utf8
```

5. **Instal dependensi, jalankan migrasi, dan isi data awal (seeder):**

```bash
composer install
php spark migrate --all
php spark db:seed MainSeeder
```

6. **Jalankan server pengembangan:**

```bash
php spark serve --port 8080
```

7. **Buka aplikasi di browser:** `http://localhost:8080`

---

### Akun Demo Lokal

> Akun berikut hanya untuk pengujian lokal. Ganti password sebelum digunakan di lingkungan produksi.

| Peran | Email | Password |
| --- | --- | --- |
| **Admin** | `admin@nusantara.test` | `admin123` |
| **Staff Purchasing** | `purchasing@nusantara.test` | `purchasing123` |
| **Staff Gudang** | `gudang@nusantara.test` | `gudang123` |
| **Staff Sales** | `sales@nusantara.test` | `sales123` |
| **Manajemen** | `manajemen@nusantara.test` | `manajemen123` |

---

### Mengembalikan Database ke Kondisi Awal (Reset)

Jalankan dari folder root proyek:

```bash
php spark migrate:refresh --all
php spark db:seed MainSeeder
```

---

## Troubleshooting Umum

1. **Koneksi database ditolak:** Periksa isi `.env` (pastikan `DBDriver = Postgre`, `port = 5432`, `charset = utf8`), pastikan service PostgreSQL aktif, dan user/database `minierp_dev` sudah dibuat.
2. **Tabel tidak ditemukan:** Jalankan `php spark migrate --all` dari folder root proyek.
3. **Login gagal dengan akun demo:** Seeder belum dijalankan. Jalankan `php spark db:seed MainSeeder`.
4. **Port 8080 sudah terpakai:** Jalankan pada port lain, misalnya `php spark serve --port 8081` lalu sesuaikan `app.baseURL` di `.env`.
5. **Tanggal laporan bergeser:** Pastikan `app.appTimezone = 'Asia/Jakarta'` aktif di `.env`.

---

## Struktur Proyek

```text
mini-erp/
  app/                  Kode CodeIgniter 4 (Controllers, Models, Views, Migrations, Seeds, Libraries)
  public/               Document root & aset statis
  writable/             Cache, log error, dan upload
  env                   Template konfigurasi environment (salin ke .env)
  composer.json         Daftar dependensi PHP
  spark                 CLI CodeIgniter 4
```
