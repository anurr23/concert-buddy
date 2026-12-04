# Arsitektur

## 1. Ringkasan

Concert Buddy adalah aplikasi **PHP native** tanpa framework. Setiap halaman adalah entry point PHP yang memuat bootstrap bersama, memvalidasi akses, lalu merender HTML. Logika domain berat dipusatkan di `includes/services.php`.

```text
Browser
  │
  ├── public pages (index, auth)
  ├── user pages (user/*.php)
  ├── staff pages (admin/**/*.php)
  └── JSON APIs (api/chat.php, api/live.php)
        │
        ▼
config/config.php
  ├── .env loader
  ├── timezone + error handling
  ├── session
  ├── database.php
  └── includes (helpers, csrf, flash, auth, services, icons, crud)
        │
        ▼
MySQL (PDO, prepared statements, transactions)
```

## 2. Request lifecycle

1. Entry point memanggil `require_once config/config.php`.
2. `load_env()` membaca `.env`; `.env` menimpa environment container.
3. `BASE_URL` (path + host untuk referensi) dan `BASE_PATH` (root-relative) dibentuk dari `APP_URL`.
4. Session dimulai dengan cookie `HttpOnly` + `SameSite=Lax`.
5. Koneksi PDO dibuat. Sesi MySQL disetel ke offset `APP_TIMEZONE`.
6. `require_login()` / `require_permission()` memvalidasi sesi dan izin.
7. Aksi POST diverifikasi dengan `csrf_verify()`.
8. Logika domain dijalankan (transaksi, stok, tiket, refund, scan).
9. Flash message disimpan di session dan dirender di layout.
10. Redirect memakai `redirect()` (Location root-relative).

## 3. Lapisan aplikasi

| Lapisan | Lokasi | Tanggung jawab |
| --- | --- | --- |
| Bootstrap | `config/` | Env, timezone, session, database, autoload include |
| HTTP/UI | `index.php`, `auth/`, `user/`, `admin/` | Render halaman, form, filter, validasi input ringan |
| Domain services | `includes/services.php` | Order, stok, pembayaran, tiket, refund, scan, notifikasi, sosial |
| Model | `models/` | Query baca per entity: event, order, ticket, user, payment method |
| Helpers | `includes/helpers.php` | Escape, URL, format, upload, pagination, JSON, error |
| Auth/RBAC | `includes/auth.php` | User aktif, role, permission, scoping operator |
| CRUD engine | `includes/crud.php` | Master data berbasis konfigurasi |
| API | `api/` | JSON chat dan live polling |
| Aset | `assets/` | Tailwind build, JS, vendor lokal |
| Database | `database/` | Migration runner, seeder, SQL migrations |

## 4. Routing

Tidak ada router terpusat. URL mengikuti struktur file:

```text
/concert_buddy/index.php
/concert_buddy/auth/login.php
/concert_buddy/user/home.php
/concert_buddy/user/event.php?slug=...
/concert_buddy/admin/dashboard.php
/concert_buddy/admin/reports/sales.php
/concert_buddy/api/live.php?event=1
```

Karena itu `.htaccess` memblokir akses langsung ke `config/`, `database/`, dan `includes/`.

## 5. RBAC

- `current_user()` mengambil user aktif + role, di-cache per request.
- `role_permissions($role)` membaca permission dari database.
- `user_can($permission)`:
  - admin → selalu `true`;
  - role lain → cek permission.
- `require_permission()` memanggil `require_login()` lalu `abort(403)` bila tidak berizin.
- Operator event:
  - `assigned_event_ids($userId)` dari `event_staff`;
  - `visible_event_ids()` mengembalikan daftar event untuk operator, `null` untuk admin;
  - `operator_can_manage_event($eventId)` guard detail/edit/live.

## 6. Alur transaksi

### Online

```text
cart → checkout → create_order()
  ├── lock ticket type FOR UPDATE
  ├── validasi sales window, quota, max_per_order, kursi reserved
  ├── insert orders + order_items (pending)
  └── reserved_count += qty
        ↓
payment → create_payment() (pending)
        ↓
admin verify → mark_order_paid()
  ├── reserved_count -= qty
  ├── sold_count += qty
  ├── issue_tickets() (dalam transaksi yang sama)
  ├── assign reserved seat bila perlu
  └── payments success + orders paid
```

### POS

```text
create_order(channel=pos) → pay_order_pos()
  ├── insert payment pending
  └── mark_order_paid() → tiket terbit
```

### Cancel / expiry

`cancel_order()` mengembalikan `reserved_count`, membatalkan promo, dan menandai payment pending sebagai `failed`. `expire_pending_orders()` dipanggil dari halaman user untuk membatalkan order online yang lewat `expires_at`.

### Refund

`request_refund()` membuat pengajuan. `process_refund()`:
- menolak jika ada tiket `used`;
- menandai tiket `refunded`;
- mengembalikan `sold_count`;
- membebaskan kursi;
- mengubah payment sukses menjadi `refunded`;
- mengubah order menjadi `refunded`.

## 7. Tiket & gate

- Satu ticket type dengan quantity N menghasilkan N baris `tickets`.
- `ticket_code` dan `qr_token` unik.
- `scan_ticket()`:
  - mencari berdasarkan token/kode;
  - memvalidasi event, status event, status order, status tiket;
  - mengunci tiket `FOR UPDATE` sebelum `used`;
  - membuat `checkins` unik;
  - mencatat semua percobaan ke `ticket_scans`.

## 8. Reserved seat

- `event_seats.status`: `available`, `held`, `sold`, `blocked`.
- Order creation memastikan jumlah kursi tersedia ≥ quantity.
- `assign_seat()` mengambil kursi pertama yang tersedia dengan `FOR UPDATE`, lalu menandai `sold`.
- Refund mengembalikan kursi ke `available`.

## 9. Live concert

- `event_live_state` menyimpan status live, lagu aktif, volume, vibe, glowstick, pesan.
- `event_setlist_items` menyimpan urutan lagu.
- `event_live_requests` menyimpan request encore/glowstick/lagu.
- Operator mengubah state lewat `admin/transactions/live.php`.
- User melakukan polling `api/live.php` setiap 5 detik.

## 10. Sosial & chat

- `friendships` menyimpan relasi dua arah.
- Chat hanya untuk teman.
- `messages.ticket_id` menghubungkan pesan dengan tiket yang dibagikan.
- `notifications` menyimpan notifikasi per user.
- Polling chat memakai `api/chat.php` setiap 4 detik.
- Komunitas: `communities`, `community_members`, `community_messages`.
- Detail komunitas mobile memakai tab client-side `data-community-tab` (`diskusi`/`info`); desktop menampilkan kedua panel tanpa tab.

## 11. AJAX sync

- Filter GET memakai `data-ajax-filter`.
- Aksi POST memakai `data-ajax-action`.
- Handler mengambil HTML server, mengganti `<main>` + header + bottom-nav, lalu re-init widget dan inline script.
- URL/history disinkronkan; `popstate` memuat ulang konten via AJAX.
- Fallback ke navigasi penuh bila path berubah, request gagal, atau form multipart.
- Detail: `docs/AJAX.md`.

## 12. Tema & grup sidebar

- Tema **tidak disimpan di database**. Preferensi disimpan di `localStorage` key `cb_sidebar_theme_v1_<userId>`.
- `sidebar_theme()` hanya menyediakan default server-side (`#5B2A8C → #2E1F4A`).
- `window.cbSidebarTheme` menyediakan `read`, `save`, `reset`, `normalize`, `variables`, dan `apply`.
- Script kecil di `<head>` `admin_header.php` membaca localStorage sebelum sidebar dirender untuk mencegah flash.
- Solid: satu warna. Gradasi: dua warna 160°.
- Kontras teks otomatis: luminansi rata-rata > 0.48 memakai teks gelap `#2E1F4A`; selain itu putih.
- Halaman `admin/appearance.php` khusus staf; role `user` ditolak/redirect.
- Tombol **Reset default** menghapus localStorage.
- Preset termasuk `#713BB0` + `#DC5576`.
- Grup sidebar collapse/expand; hanya grup dengan menu aktif yang auto-open. State buka/tutup manual berlaku di halaman aktif dan reset setelah reload.

## 13. Asset pipeline

- Tailwind CLI membaca `assets/css/input.css`, menulis `assets/css/app.css`.
- Vendor JS/CSS disimpan lokal di `assets/vendor/`:
  - Chart.js
  - qrcodejs
  - html5-qrcode
  - JsBarcode
  - Flatpickr + locale Indonesia
  - jQuery + Select2 + locale Indonesia
  - Three.js `0.160.0` (`three.module.min.js`) untuk venue map 3D
- `asset()` menambahkan `?v=filemtime` untuk cache busting.
- URL aset root-relative agar kompatibel dengan localhost dan tunnel.
- `assets/js/landing.js` hanya dimuat di `index.php`: canvas 2D sorot lampu + partikel + bokeh + gelombang lampu penonton dengan pulse 124 BPM, berhenti saat hero offscreen atau tab tersembunyi, dan hormati `prefers-reduced-motion`.
- `assets/js/venue-map.js` dimuat di `user/map.php`, `user/event.php`, dan `admin/master/event.php?tab=zones`: memuat Three.js secara dinamis via `import()`, membangun scene dari payload JSON zona/kursi, mengatur kamera orbit kustom, dan merender on-demand. Peta 3D langsung aktif; peta 2D hanya menjadi fallback bila WebGL tidak tersedia atau pemuatan gagal. Payload dibangun oleh `venue_3d_payload()`; setelah AJAX swap, `window.cbVenueMap()` dipanggil ulang dari `assets/js/app.js`.

## 14. Keamanan

- PDO prepared statements; tidak ada query dari input mentah.
- CSRF token di semua form POST.
- `e()` untuk seluruh output dinamis.
- Upload divalidasi MIME via `finfo`, ukuran, dan folder writable.
- `.htaccess` memblokir `.env`, `config/`, `database/`, `includes/`.
- Session regeneration saat login.
- Role/permission dicek di server, bukan hanya menyembunyikan menu.
- Error browser disembunyikan saat `APP_ENV=production`.

## 15. Timezone

- `date_default_timezone_set(APP_TIMEZONE)`.
- PDO menjalankan `SET time_zone = '+07:00'` (offset dari `APP_TIMEZONE`).
- Seed dan migration runner melakukan hal yang sama.
- Format tanggal Indonesia dipusatkan di helper.

## 16. Catatan deployment

- Document root harus mengarah ke folder aplikasi.
- `uploads/` harus writable.
- Jalankan migrasi sebelum aplikasi dipakai.
- Build Tailwind sebelum deploy.
- Jika OPcache tidak memvalidasi timestamp, reload Apache setelah deploy.

## 17. Branding & app loader

- Ikon aplikasi adalah setting `app_icon` (`settings` table). File kustom disimpan di `uploads/branding/`.
- `app_icon_url()` mengembalikan URL ikon kustom atau fallback `assets/img/app-icon.svg`.
- Ikon dipakai untuk favicon, `apple-touch-icon`, `logo()`, sidebar staf, dan app loader.
- Admin upload/reset ikon dari `admin/settings.php?tab=general`; file lama dihapus saat diganti.
- Loader `includes/layouts/app_loader.php` dirender tepat setelah `<body>` di layout publik, auth, user, dan admin.
- Loader memakai CSS `app-loader` dan script inline; hilang setelah `DOMContentLoaded` (minimal 1500 ms, fallback CSS 6 detik).
- Loader hanya untuk navigasi halaman penuh; AJAX tetap memakai loading bar di `body.ajax-loading`.
