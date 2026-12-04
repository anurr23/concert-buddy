# 🎫 Concert Buddy

**Platform tiket konser — beli tiket, verifikasi pembayaran, scan gate, live concert, dan cari teman nonton dalam satu aplikasi.**

Dibangun dengan **PHP native + MySQL PDO + Tailwind CSS**, tanpa framework PHP. Fokus pada alur transaksi yang aman, UI responsif, dan pengalaman konser yang terhubung.

[![PHP](https://img.shields.io/badge/PHP-8.5-777BB4?logo=php&logoColor=white)](https://www.php.net/)
[![MySQL](https://img.shields.io/badge/MySQL-8-4479A1?logo=mysql&logoColor=white)](https://www.mysql.com/)
[![Tailwind CSS](https://img.shields.io/badge/Tailwind-3.4-06B6D4?logo=tailwindcss&logoColor=white)](https://tailwindcss.com/)
[![Native PHP](https://img.shields.io/badge/framework-none-9B51D0)](https://www.php.net/)
[![Status](https://img.shields.io/badge/status-production--ready-22C55E)]()
[![CI](https://github.com/anurr23/concert-buddy/actions/workflows/ci.yml/badge.svg)](https://github.com/anurr23/concert-buddy/actions/workflows/ci.yml)

![Landing page](docs/screenshots/01-landing.jpg)

## ✨ Fitur utama

- **5 role RBAC** — admin, kasir, petugas gate, operator event, user.
- **Pembelian online** — cart, checkout, promo, pembayaran transfer/e-wallet/QRIS, upload bukti, verifikasi admin.
- **POS tunai** — penjualan langsung di venue, e-ticket terbit otomatis.
- **E-ticket** — QR unik per tiket, barcode, status valid/used/refunded, share ke teman.
- **Gate & check-in** — scan kamera/manual, anti double-scan, audit semua percobaan.
- **Refund** — pengajuan user, persetujuan admin, stok & kursi kembali.
- **Venue map** — zona stage/gate/meetup/fasilitas + reserved seat, tampil langsung dalam 3D Three.js yang bisa diputar di halaman peta, preview detail event, dan preview editor zona admin; fallback 2D bila WebGL tidak tersedia.
- **Live concert** — setlist aktif, volume, vibe, glowstick, pesan operator, request penonton.
- **Sosial** — teman, komunitas dengan cover + tab mobile Diskusi/Info, chat polling, notifikasi, favorit.
- **Laporan lengkap** — penjualan, pendapatan, kategori, event, pembayaran, refund, check-in, tiket belum dipakai, audit aktivitas.
- **Pengaturan** — identitas situs, ikon aplikasi (favicon/logo/loader), aturan transaksi, matrix role & permission.
- **Tema sidebar per akun** — solid atau gradasi, warna bebas, kontras otomatis, disimpan di localStorage + tombol reset. Grup menu collapsible dengan header tombol, grup aktif otomatis terbuka.
- **AJAX sync** — filter dan aksi utama tanpa reload penuh, dengan fallback aman.
- **Landing hero hidup** — sorot lampu panggung, bokeh, dan gelombang lampu penonton di canvas 2D, berdenyut 124 BPM, ringan, berhenti saat tidak terlihat, dan hormati `prefers-reduced-motion`.

## 🖼️ Screenshot

| User | Admin |
| --- | --- |
| ![User home](docs/screenshots/02-user-home.jpg) | ![Admin dashboard](docs/screenshots/05-admin-dashboard.jpg) |
| ![Detail event](docs/screenshots/03-event-detail.jpg) | ![POS](docs/screenshots/06-pos.jpg) |
| ![Live concert](docs/screenshots/04-live-concert.jpg) | ![Live control](docs/screenshots/07-live-control.jpg) |
| ![E-ticket](docs/screenshots/12-eticket.jpg) | ![Laporan](docs/screenshots/09-reports.jpg) |

Lihat semua screenshot di **[docs/SCREENSHOTS.md](docs/SCREENSHOTS.md)**.

## 🧱 Stack

| Komponen | Teknologi |
| --- | --- |
| Backend | PHP 8.5 native, PDO prepared statements |
| Database | MySQL 8 / MariaDB, InnoDB, utf8mb4 |
| UI | Tailwind CSS 3.4, Poppins |
| Chart | Chart.js (vendor lokal) |
| QR | qrcodejs, html5-qrcode |
| Barcode | JsBarcode |
| Datepicker | Flatpickr + locale Indonesia |
| Select | Select2 + jQuery (vendor lokal) |
| Live/chat | HTTP polling (tanpa WebSocket) |

## 🚀 Quick start

### 1. Clone

```bash
git clone https://github.com/anurr23/concert-buddy.git
cd concert-buddy
```

### 2. Konfigurasi

```bash
cp .env.example .env
```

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

> `.env` adalah sumber konfigurasi tunggal. Tidak ada fallback kredensial di kode.

### 3. Database

```sql
CREATE DATABASE concert_buddy
  CHARACTER SET utf8mb4
  COLLATE utf8mb4_unicode_ci;
```

```bash
php database/migrate.php
php database/seed.php
```

Reset data demo:

```bash
php database/migrate.php --fresh
php database/seed.php --force
```

### 4. Asset

```bash
npm install
npm run build
```

### 5. Jalankan

Arahkan Apache ke folder proyek, lalu buka:

```text
http://localhost/concert_buddy/
```

Panduan lengkap: **[docs/INSTALLATION.md](docs/INSTALLATION.md)**.

## 🔑 Akun demo

| Role | Email | Password |
| --- | --- | --- |
| Admin | `admin@concertbuddy.test` | `Admin123!` |
| Kasir | `kasir@concertbuddy.test` | `Kasir123!` |
| Petugas Gate | `gate@concertbuddy.test` | `Gate123!` |
| Operator Event | `operator@concertbuddy.test` | `Operator123!` |
| User | `budi@concertbuddy.test` | `User123!` |

## 🧭 Alur bisnis

### Pembelian online

```text
Pilih tiket → cart → checkout → order pending
→ upload bukti → admin verifikasi
→ stok reserved → sold → e-ticket terbit
```

### POS

```text
Kasir pilih event & tiket → bayar tunai
→ order paid → e-ticket terbit
```

### Gate

```text
Scan QR/kode → validasi event & status
→ tiket used → check-in sekali
→ scan ulang = duplicate
```

### Refund

```text
User/staf ajukan → admin review
→ jika tidak ada tiket used: approve
→ tiket refunded, stok & kursi kembali
```

## 🎨 Design system

| Token | Nilai |
| --- | --- |
| Primary | `#9B51D0` |
| Dark primary | `#7B3BB5` |
| Deep | `#5B2A8C` / `#2E1F4A` |
| Surface | `#F6EEFC` |
| Line | `#EADCF6` |
| Muted | `#8A7AA5` |
| Accent | `#E45BAF` |
| Gradient | `#B25FE0 → #8A3FC4` |

Komponen utama: `card`, `btn-primary`, `btn-outline`, `input`, `badge`, `table`, `stat-card`, `empty-state`, `chip`, `modal`.

## 🗂️ Struktur

```text
admin/                 panel staf
  master/              event, artis, venue, kategori, harga, promo, user, dll.
  transactions/        POS, order, payment, refund, ticket, scan, live
  reports/             laporan
api/                   JSON chat & live
assets/                CSS build, JS, vendor lokal
auth/                  login, register, logout
config/                env, database, bootstrap
database/              migrate.php, seed.php, migrations/
docs/                  dokumentasi + screenshot
includes/              helper, auth, services, crud, layout, partial
models/                model layer: EventModel, OrderModel, TicketModel, UserModel, PaymentMethodModel
user/                  aplikasi pengunjung
uploads/               poster, avatar, bukti pembayaran
```

## 📚 Dokumentasi

| Dokumen | Isi |
| --- | --- |
| [INSTALLATION](docs/INSTALLATION.md) | Instalasi lokal, Docker, Apache, tunnel, troubleshooting |
| [FEATURES](docs/FEATURES.md) | Detail fitur per role dan aturan bisnis |
| [ARCHITECTURE](docs/ARCHITECTURE.md) | Arsitektur, request lifecycle, transaksi, keamanan |
| [AJAX](docs/AJAX.md) | Sync filter/aksi tanpa reload, history, fallback |
| [FUNCTIONS](docs/FUNCTIONS.md) | Referensi seluruh function PHP & komponen JS |
| [DATABASE](docs/DATABASE.md) | Tabel, enum, relasi, rumus stok |
| [DFD](docs/dfd.md) | Data Flow Diagram |
| [ERD](docs/erd.md) | Entity Relationship Diagram |
| [API](docs/API.md) | Endpoint JSON chat & live |
| [TESTING](docs/TESTING.md) | Checklist dan hasil pengujian |
| [SCREENSHOTS](docs/SCREENSHOTS.md) | Galeri screenshot |
| [AGENTS](AGENTS.md) | Panduan kerja developer/AI + invariant sistem |

## 🔒 Keamanan

- PDO prepared statements di seluruh query.
- CSRF token pada semua form POST.
- Escape output dengan `e()`.
- Upload divalidasi MIME (`finfo`), ukuran, dan folder writable.
- `.htaccess` memblokir `.env`, `config/`, `database/`, `includes/`.
- Session regeneration saat login.
- Permission dicek di server, bukan hanya menyembunyikan menu.
- Error browser disembunyikan saat `APP_ENV=production`.

## 🌐 Tunnel

URL internal dibuat root-relative, jadi aplikasi tetap berjalan di localhost maupun domain tunnel.

```bash
cloudflared tunnel --url http://localhost:80
# buka https://domain-tunnel/concert_buddy/
```

Jika tunnel mengekspos aplikasi di root, set `APP_URL` path menjadi `/`.

## 🧪 Testing

```bash
# PHP lint
Get-ChildItem -Recurse -Filter *.php | ForEach-Object { php -l $_.FullName }

# JS syntax
node --check assets/js/app.js

# Build
npm run build
```

Checklist lengkap: **[docs/TESTING.md](docs/TESTING.md)**.

## 📝 Catatan

- Container pengembangan memakai OPcache dengan `validate_timestamps=Off`. Setelah mengubah PHP, jalankan `apachectl -k graceful`.
- `seed.php --force` menghapus data aplikasi. Jangan jalankan di production.
- Tidak ada dependency PHP eksternal; seluruh vendor frontend disimpan lokal.

---

Dibuat untuk pengalaman konser yang lebih terhubung. **Live the moment.** 🎶
