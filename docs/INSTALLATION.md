# Instalasi

Aplikasi dapat dijalankan di stack Apache/PHP/MySQL yang sudah ada, atau memakai container sendiri. Panduan ini mencakup keduanya.

## 1. Kebutuhan sistem

### Wajib

- PHP 8.2+ (proyek diuji pada PHP 8.5)
- MySQL 8+ atau MariaDB 10.6+
- Ekstensi PHP: `pdo_mysql`, `fileinfo`, `mbstring`, `json`, `session`, `openssl`
- Apache dengan `mod_rewrite` (disarankan)
- Node.js 18+ untuk build Tailwind
- Git

### Tidak wajib

- GD/Imagick: QR dibuat di browser memakai qrcodejs.
- Composer: tidak ada dependency PHP eksternal.

## 2. Clone repository

```bash
git clone https://github.com/anurr23/concert-buddy.git
cd concert-buddy
```

## 3. Konfigurasi `.env`

```bash
cp .env.example .env
```

Isi `.env`:

```dotenv
APP_URL=http://localhost/concert_buddy/
APP_TIMEZONE=Asia/Jakarta
APP_ENV=production

DB_HOST=127.0.0.1
DB_PORT=3306
DB_DATABASE=concert_buddy
DB_USERNAME=root
DB_PASSWORD=
```

Catatan:

- `APP_URL` menentukan **base path**. Host tidak dipakai untuk link internal karena aplikasi memakai URL root-relative, sehingga tetap aman di balik tunnel/reverse proxy.
- `.env` adalah sumber konfigurasi tunggal. Tidak ada fallback kredensial database di kode.
- `APP_ENV=production` menyembunyikan error dari browser; gunakan `development` saat debugging.
- Jangan commit `.env` (sudah masuk `.gitignore`).

## 4. Database

### Membuat database

```sql
CREATE DATABASE concert_buddy
  CHARACTER SET utf8mb4
  COLLATE utf8mb4_unicode_ci;
```

### Menjalankan migrasi

```bash
php database/migrate.php
```

Reset seluruh tabel aplikasi lalu migrasi ulang:

```bash
php database/migrate.php --fresh
```

### Mengisi data demo

```bash
php database/seed.php
```

Gunakan `--force` untuk mengosongkan data demo dan mengisi ulang:

```bash
php database/seed.php --force
```

> `seed.php --force` menghapus data aplikasi. Jangan jalankan di production.

## 5. Build asset

```bash
npm install
npm run build
```

Untuk development:

```bash
npm run dev
```

Tailwind akan mengawasi file PHP/JS dan menulis `assets/css/app.css`.

## 6. Permission folder

Apache/PHP harus bisa menulis:

```bash
chmod -R 775 uploads
chown -R www-data:www-data uploads
```

Folder yang dipakai:

- `uploads/posters/`
- `uploads/avatars/`
- `uploads/proofs/`
- `uploads/vendors/`
- `uploads/payments/`

## 7. Apache

Document root diarahkan ke folder proyek. Contoh VirtualHost:

```apache
<VirtualHost *:80>
    ServerName concert-buddy.local
    DocumentRoot "/var/www/html/concert_buddy"

    <Directory "/var/www/html/concert_buddy">
        AllowOverride All
        Require all granted
    </Directory>

    ErrorLog ${APACHE_LOG_DIR}/concert-buddy-error.log
    CustomLog ${APACHE_LOG_DIR}/concert-buddy-access.log combined
</VirtualHost>
```

Pastikan `mod_rewrite` dan `mod_headers` aktif. File `.htaccess` memblokir akses langsung ke `.env`, `config/`, `database/`, dan `includes/`.

Jika aplikasi dipasang di subdirektori `/concert_buddy/`, `APP_URL` harus memakai path tersebut.

## 8. Menjalankan dengan container yang sudah ada

Proyek ini dikembangkan dengan container:

- `php8.5-apache` pada port 80
- `mysql-server` pada port 3306
- network `pos-net`

`.env` untuk container:

```dotenv
APP_URL=http://localhost/concert_buddy/
APP_TIMEZONE=Asia/Jakarta
APP_ENV=production
DB_HOST=mysql-server
DB_PORT=3306
DB_DATABASE=concert_buddy
DB_USERNAME=root
DB_PASSWORD=root123
```

Jalankan migrasi dan seeder dari dalam container:

```bash
docker exec php8.5-apache php /var/www/html/concert_buddy/database/migrate.php
docker exec php8.5-apache php /var/www/html/concert_buddy/database/seed.php --force
docker exec php8.5-apache chmod -R 777 /var/www/html/concert_buddy/uploads
```

Jika OPcache memakai `validate_timestamps=Off`, reload Apache setelah mengubah PHP:

```bash
docker exec php8.5-apache apachectl -k graceful
```

## 9. Akses aplikasi

- Landing: `http://localhost/concert_buddy/`
- Login: `http://localhost/concert_buddy/auth/login.php`

### Akun demo

| Role | Email | Password |
| --- | --- | --- |
| Admin | `admin@concertbuddy.test` | `Admin123!` |
| Kasir | `kasir@concertbuddy.test` | `Kasir123!` |
| Petugas Gate | `gate@concertbuddy.test` | `Gate123!` |
| Operator Event | `operator@concertbuddy.test` | `Operator123!` |
| User | `budi@concertbuddy.test` | `User123!` |

## 10. Tunnel / reverse proxy

Aplikasi menghasilkan URL internal root-relative (`/concert_buddy/...`), jadi domain tunnel otomatis dipakai browser.

Cloudflare Tunnel:

```bash
cloudflared tunnel --url http://localhost:80
```

Ngrok:

```bash
ngrok http 80
```

Buka `https://domain-tunnel/concert_buddy/`.

Jika tunnel mengekspos aplikasi di root (`/`, bukan `/concert_buddy/`), ubah path pada `APP_URL` menjadi `/`.

## 11. Troubleshooting

### CSS tidak muncul

1. Pastikan `npm run build` sudah dijalankan.
2. Buka `http://host/concert_buddy/assets/css/app.css`.
3. Cek `APP_URL` — path harus sama dengan lokasi aplikasi.
4. Hard refresh browser.

### 403 saat membuka aplikasi

Periksa permission folder dan konfigurasi Apache `Require all granted`.

### 500 / koneksi database gagal

- Pastikan MySQL berjalan.
- Cocokkan `DB_HOST`, `DB_PORT`, `DB_DATABASE`, `DB_USERNAME`, `DB_PASSWORD`.
- Di container, gunakan `DB_HOST=mysql-server`, bukan `localhost`.

### Upload gagal

```bash
chmod -R 775 uploads
```

Pastikan `upload_max_filesize` dan `post_max_size` PHP minimal 4 MB.

### Perubahan PHP tidak aktif

OPcache dapat menyimpan file lama:

```bash
apachectl -k graceful
```

### Tanggal bergeser 7 jam

Aplikasi menyetel timezone PHP dan sesi MySQL dari `APP_TIMEZONE`. Pastikan nilainya `Asia/Jakarta` dan jangan mencampur `date()` dengan waktu UTC.

### QR tidak tampil

QR dibuat client-side. Pastikan `assets/vendor/qrcode.min.js` termuat dan JavaScript tidak diblokir browser.

### Peta/venue tidak tampil

Pastikan event memiliki `event_map_zones`. Untuk reserved seat, pastikan `event_seats` terisi.
