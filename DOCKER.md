# Panduan Menjalankan & Hosting dengan Docker — Clicked Picked Studios

Project ini sudah dilengkapi konfigurasi Docker siap produksi menggunakan `compose.yaml` dan `Dockerfile` multi-stage.

## Arsitektur Container

| Service | Image / Target | Fungsi |
| :--- | :--- | :--- |
| `web` | Nginx (`target: web`) | Menyajikan aset statis (`/build`, `/assets`, `/storage`) dan meneruskan request PHP ke `app`. |
| `app` | PHP 8.4 FPM (`target: app`) | Menjalankan Laravel 12, ekstensi `gd`/`pdo_mysql`/`intl`/`zip`/`opcache`, serta migrasi otomatis saat boot. |
| `queue` | PHP CLI (`target: app`) | Menjalankan worker `php artisan queue:work` secara berkelanjutan. |
| `scheduler` | PHP CLI (`target: app`) | Menjalankan `php artisan schedule:work` (`bookings:expire-pending` setiap 15 menit & `files:sweep-temp` harian). |
| `db` | MySQL 8.4 | Database persisten tersimpan pada volume `db_data`. |
| `phpmyadmin` *(opsional)* | phpMyAdmin | Aktif hanya jika memakai `--profile tools`. |

Semua berkas unggahan (QRIS, galeri studio, template frame, foto hasil edit, dan bukti bayar privat) tersimpan di volume **`app_storage`** (`/var/www/html/storage`), sehingga aman saat container diperbarui atau dibangun ulang.

---

## 1. Jalankan Cepat di Lokal / Server Uji Coba

```bash
docker compose up -d --build
```

- Aplikasi dapat diakses di **`http://localhost:8080`** (atau `http://IP-SERVER:8080`).
- Pada boot pertama saat database masih kosong, sistem otomatis menjalankan `migrate` dan mengisi data awal (`DatabaseSeeder`):
  - **Login Admin**: `http://localhost:8080/admin/login`
  - **Email**: `admin@clicked.studio`
  - **Password**: `adminclicked`

---

## 2. Langkah Wajib untuk Hosting Produksi (VPS / Domain Asli)

1. **Salin template environment Docker:**
   ```bash
   cp .env.docker.example .env.docker
   ```

2. **Generate `APP_KEY` yang aman** dan tempelkan ke `.env.docker`:
   ```bash
   docker compose run --rm --no-deps app php artisan key:generate --show
   ```

3. **Sesuaikan `.env.docker`:**
   - Isi `APP_KEY=...` hasil langkah #2.
   - Ganti `APP_URL=https://domainkamu.com` (penting agar QR Code studio dan link gambar mengarah ke domain asli!).
   - Ganti `DB_PASSWORD` dan `MYSQL_ROOT_PASSWORD` dengan password acak yang kuat.
   - Pastikan `APP_DEBUG=false` dan `APP_ENV=production`.

4. **Jalankan seluruh layanan:**
   ```bash
   docker compose up -d --build
   ```

5. **Segera ubah data / password admin default** setelah berhasil login ke portal `/admin`, lalu unggah gambar QRIS studio lewat menu **Pengaturan**.

---

## 3. Hosting di Belakang Reverse Proxy (HTTPS)

Container `web` berjalan di port `8080` (bisa diubah via `APP_PORT` di `.env.docker`).
Jika menggunakan **Nginx Proxy Manager**, **Caddy**, **Traefik**, **Coolify**, **Dokploy**, atau **Cloudflare Tunnel**:
- Arahkan domain HTTPS kamu ke `http://127.0.0.1:8080` (atau service `web:80` bila dalam satu network Docker).
- Laravel sudah dikonfigurasi dengan `trustProxies` di `bootstrap/app.php` sehingga deteksi `https://` dan *rate limiter* IP pengunjung tetap akurat.

---

## 4. Perintah Operasional & Maintenance

- **Lihat status container:**
  ```bash
  docker compose ps
  ```
- **Lihat log aplikasi:**
  ```bash
  docker compose logs -f app web queue scheduler
  ```
- **Jalankan phpMyAdmin sementara (opsional):**
  ```bash
  docker compose --profile tools up -d
  # Akses di http://IP-SERVER:8081 lalu matikan kembali setelah selesai:
  docker compose --profile tools stop phpmyadmin
  ```
- **Backup database MySQL:**
  ```bash
  docker compose exec db sh -c 'MYSQL_PWD="$MYSQL_PASSWORD" mysqldump -u "$MYSQL_USER" "$MYSQL_DATABASE"' > backup-clicked-$(date +%F).sql
  ```
- **Perbarui kode & deploy ulang tanpa kehilangan data/foto:**
  ```bash
  git pull
  docker compose up -d --build
  ```
