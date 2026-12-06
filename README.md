<div align="center">

# Clicked Picked Studios — Web Booking & Layanan Edit Foto

**Sistem Informasi Reservasi Self-Photo Studio, Photo Booth, dan Manajemen Edit Foto & Frame**

[![Laravel 12](https://img.shields.io/badge/Laravel-12.x-FF2D20?style=for-the-badge&logo=laravel&logoColor=white)](https://laravel.com)
[![PHP 8.2+](https://img.shields.io/badge/PHP-8.2%2B-777BB4?style=for-the-badge&logo=php&logoColor=white)](https://www.php.net)
[![Tailwind CSS v4](https://img.shields.io/badge/Tailwind_CSS-v4-06B6D4?style=for-the-badge&logo=tailwindcss&logoColor=white)](https://tailwindcss.com)
[![Vite 7](https://img.shields.io/badge/Vite-7.x-646CFF?style=for-the-badge&logo=vite&logoColor=white)](https://vite.dev)
[![Docker Ready](https://img.shields.io/badge/Docker-Compose-2496ED?style=for-the-badge&logo=docker&logoColor=white)](DOCKER.md)

</div>

---

## Tentang Project

Aplikasi web **Clicked Picked Studios** adalah platform reservasi sesi foto studio (*self-photo studio*), katalog cabang & ruangan, serta manajemen permintaan edit foto dan *custom frame* berbasis web.

> [!NOTE]
> Website ini dikembangkan sebagai **Project Akhir Mata Kuliah Perancangan Web** oleh Mahasiswa Program Studi **Teknik Informatika**.

### Dosen Pembimbing
- **Muhammad Radzi Rathomi, S.Kom., M.Cs.**

### Anggota Tim Pengembang

| No | Nama Mahasiswa | NIM |
| :---: | :--- | :--- |
| 1 | **Siti Muharramah** | `2401020116` |
| 2 | **Roni Pati Nasrani Tampubolon** | `2401020129` |
| 3 | **Mohd Ikhsan Sadillah** | `2401020133` |
| 4 | **Bunga Salsabila Pebriyani** | `2401020150` |
| 5 | **Christian Aprilio Sihite** | `2401020151` |

---

## Fitur Utama

### Sisi Pengunjung & Pelanggan
- **Beranda & Katalog Multi-Cabang:** Menampilkan informasi lengkap lokasi cabang studio (*Batu 5* & *Jalan Merdeka*), jam operasional, integrasi tautan Google Maps, serta kartu ruangan dengan slider multi-foto dan tampilan gambar `4:3` yang utuh (*fit*).
- **Booking Online Wizard (2 Langkah):** Pemilihan ruangan Photo Studio, tanggal & slot jam dinamis berdasarkan jadwal operasional cabang dan jeda antar sesi, perhitungan tarif per orang, pencegahan bentrok slot (*double-booking*), serta pengunggahan bukti pembayaran QRIS ke penyimpanan privat.
- **Lacak Pesanan (`BK-XXXXXXXX` & `ED-XXXXXXXX`):** Pelanggan dapat memantau status verifikasi booking maupun progres pengerjaan edit foto kapan saja melalui satu halaman pelacakan.
- **Formulir Request Edit Foto & Pilih Frame (QR Studio):** Pelanggan di studio cukup memindai QR Code ruangan untuk memilih template frame atau layanan *custom frame*, memasukkan nomor/file foto dari sesi Google Drive, dan melampirkan catatan khusus.

### Panel Admin Studio
- **Dashboard & Manajemen Operasional:** Ringkasan antrean verifikasi pembayaran, antrean edit foto, statistik transaksi, serta akses cepat tindakan admin.
- **Manajemen Cabang, Studio, Photo Booth & Template Frame:** Pengaturan jadwal/lokasi cabang, tarif & kapasitas ruangan, pratinjau foto studio `4:3` beserta pengaturan *fit/zoom* sebelum unggah, dan QR Code cetak per ruangan (PNG/SVG).
- **Integrasi Google Drive (OAuth 2.0 / Service Account):** Pembuatan folder foto mentah privat per booking (`Cabang / Tanggal / Nama - Kode Booking`) dan subfolder hasil edit otomatis saat klaim antrean, dengan dukungan worker antrean latar belakang maupun fallback otomatis.
- **Notifikasi WhatsApp Gateway (WAHA):** Pengiriman notifikasi otomatis status booking dan tautan Google Drive hasil edit melalui `.env`, lengkap dengan webhook pelacakan status pesan (*sent/delivered/read*) dan tombol fallback manual `wa.me`.

---

## Teknologi & Arsitektur

| Lapisan | Teknologi |
| :--- | :--- |
| **Backend Framework** | PHP `^8.2` (Docker: PHP 8.4 FPM), Laravel `^12.0` |
| **Frontend Styling & Build** | Blade Templates, Tailwind CSS `^4.0`, Vite `^7.0`, FontAwesome `^7.3` |
| **Database & Queue** | MySQL 8.4 (`database` queue & cache driver), SQLite `:memory:` untuk PHPUnit |
| **Pustaka & API** | `chillerlan/php-qrcode` `^6.0`, Google Drive REST API, WAHA (WhatsApp HTTP API) |
| **Deployment & CI/CD** | Docker Compose (`web`, `app`, `queue`, `scheduler`, `db`) & GitHub Actions SSH Deploy |

---

## Cara Clone & Menjalankan Project

### 1. Clone Repository

```bash
git clone https://github.com/SpyHolder/clickedpicked-booking.git
cd clickedpicked-booking
```

---

### 2. Menjalankan di Lokal (PHP + Composer + Node.js + MySQL)

#### Prasyarat
- **PHP >= 8.2** dengan ekstensi `mbstring`, `pdo_mysql`, `gd`, `zip`, `intl`, `curl`, `openssl`
- **Composer**
- **Node.js & npm**
- **MySQL Server** (atau Laragon / XAMPP / MariaDB)

#### Langkah Instalasi

1. **Install dependensi backend & frontend:**
   ```bash
   composer install
   npm install
   ```

2. **Buat file environment `.env` dan generate `APP_KEY`:**
   ```bash
   # Linux / macOS / Git Bash
   cp .env.example .env

   # Windows PowerShell / CMD
   copy .env.example .env
   ```
   Lalu generate application key:
   ```bash
   php artisan key:generate
   ```

3. **Buat database MySQL & sesuaikan `.env`:**
   Buat database baru bernama `clicked_booking` di MySQL, kemudian sesuaikan konfigurasi pada file `.env`:
   ```env
   DB_CONNECTION=mysql
   DB_HOST=127.0.0.1
   DB_PORT=3306
   DB_DATABASE=clicked_booking
   DB_USERNAME=root
   DB_PASSWORD=
   ```

4. **Jalankan migrasi, seeder data awal, & storage link:**
   ```bash
   php artisan migrate --seed
   php artisan storage:link
   ```

5. **Build aset frontend (Vite) dan jalankan aplikasi:**
   ```bash
   npm run build
   ```
   Untuk menjalankan server aplikasi beserta worker antrean & Vite dev server sekaligus:
   ```bash
   composer run dev
   ```
   Atau jalankan secara manual di terminal terpisah:
   ```bash
   php artisan serve
   php artisan queue:work
   ```
   Akses aplikasi di browser melalui **`http://127.0.0.1:8000`**.

---

### 3. Menjalankan dengan Docker Compose (Opsional / Produksi)

Project ini juga siap dijalankan dengan container (`Nginx`, `PHP-FPM`, `Queue Worker`, `Scheduler`, dan `MySQL 8.4`):

1. **Salin template environment Docker:**
   ```bash
   cp .env.docker.example .env.docker
   ```
2. **Generate `APP_KEY` dan masukkan ke `.env.docker`:**
   ```bash
   docker compose run --rm --no-deps app php artisan key:generate --show
   ```
3. **Jalankan seluruh container:**
   ```bash
   docker compose up -d --build
   ```
   Aplikasi otomatis menjalankan migrasi dan seeder pada saat boot pertama dan dapat diakses di **`http://localhost:8080`**. Panduan lengkap Docker tersedia di [DOCKER.md](DOCKER.md).

---

## Akun Admin Default (Seeder Awal)

Setelah menjalankan `php artisan migrate --seed` (atau boot Docker pertama kali):
- **URL Login Admin:** `/admin/login`
- **Email:** `admin@clicked.studio`
- **Password:** `adminclicked`

> [!WARNING]
> Segera ubah email dan password akun admin tersebut jika aplikasi dijalankan pada server publik/produksi.

---

## Konfigurasi Integrasi Tambahan (`.env`)

Seluruh kredensial integrasi eksternal bersifat opsional dan dapat diatur melalui `.env` / `.env.docker`:
- **Google Drive (`GOOGLE_DRIVE_*`):** `GOOGLE_DRIVE_CLIENT_ID`, `GOOGLE_DRIVE_CLIENT_SECRET`, `GOOGLE_DRIVE_REFRESH_TOKEN` (atau Service Account `GOOGLE_DRIVE_CLIENT_EMAIL` & `GOOGLE_DRIVE_PRIVATE_KEY`), serta ID folder induk (`GOOGLE_DRIVE_FOLDER_ID` dan `GOOGLE_DRIVE_RAW_FOLDER_ID`).
- **WhatsApp Gateway WAHA (`WHATSAPP_*`):** `WHATSAPP_PROVIDER=waha`, `WHATSAPP_API_URL`, `WHATSAPP_API_KEY`, `WHATSAPP_SESSION`, dan `WHATSAPP_WEBHOOK_SECRET`.

---

## Menjalankan Pengujian Otomatis

Untuk menjalankan seluruh test suite PHPUnit:

```bash
php vendor/phpunit/phpunit/phpunit
```
atau:
```bash
composer test
```
