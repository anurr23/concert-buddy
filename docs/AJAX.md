# AJAX Sync

Concert Buddy memakai **progressive enhancement AJAX** untuk mengurangi reload halaman tanpa mengubah arsitektur server-rendered PHP.

## 1. Prinsip

- Server tetap merender HTML lengkap.
- AJAX mengambil HTML halaman/aksi, lalu mengganti `<main>` dan chrome halaman.
- Tidak ada SPA framework, tidak ada API baru untuk filter.
- Jika AJAX gagal, aplikasi fallback ke navigasi/form biasa.

## 2. Attribute

### Filter GET

```html
<form method="get" data-ajax-filter>
```

Dipakai pada filter laporan, transaksi, master data, pencarian user, komunitas, dan teman.

Perilaku:

1. Form di-submit via `fetch`.
2. HTML hasil di-parse.
3. `<main>`, `header`, dan `.bottom-nav` (jika ada) diganti.
4. URL di-update dengan `history.pushState`.
5. Widget dan script halaman dijalankan ulang.

### Aksi POST

```html
<form method="post" data-ajax-action>
```

Dipakai untuk aksi yang **redirect kembali ke path yang sama**, contoh:

- favorit event
- cart update/promo/clear
- notifikasi
- pertemanan
- komunitas (join/leave/pesan)
- cancel/refund order user
- profil/password
- rename pemegang tiket
- settings admin
- verifikasi/tolak pembayaran
- cancel/refund/verify order admin
- approve/reject refund
- aksi detail event
- delete CRUD
- live control admin

Jika server redirect ke **path berbeda**, AJAX melakukan navigasi penuh ke URL hasil.

## 3. File utama

| File | Peran |
| --- | --- |
| `assets/js/app.js` | Handler AJAX, history, re-init widget, execution of inline scripts |
| `assets/css/input.css` | Loading bar `body.ajax-loading::before` |
| `includes/layouts/*` | Markup header/main/footer yang di-swap |

App loader (`includes/layouts/app_loader.php`) hanya tampil pada pemuatan halaman penuh. Swap AJAX tidak merender ulang loader dan tetap memakai loading bar di atas.

## 4. Alur

```text
submit form
  ├── data-ajax-filter / data-ajax-action?
  │     ├── tidak → submit biasa
  │     └── ya
  │           ├── fetch(url, X-Requested-With)
  │           ├── path berubah? → location.assign
  │           ├── parse HTML
  │           ├── replace header + main + bottom-nav
  │           ├── pushState / replace history
  │           ├── destroy Select2/Flatpickr lama
  │           ├── init ulang widget
  │           └── jalankan inline script halaman
  └── selesai
```

## 5. Widget yang di-reinit

- Select2
- Flatpickr
- auto-submit filter
- countdown pembayaran
- auto-grow textarea
- fade-in observer
- QR code
- barcode
- modal (delegated)
- dropdown (delegated)
- confirm (delegated)
- quantity stepper (delegated)
- copy clipboard (delegated)

Chart dibuat ulang oleh inline script halaman yang dieksekusi ulang. Chart lama di-destroy sebelum `<main>` diganti.

## 6. Hal yang sengaja tidak di-AJAX

| Kasus | Alasan |
| --- | --- |
| Form `multipart/form-data` | Upload file lebih aman lewat submit biasa |
| Checkout & pembayaran | Navigasi state penting, menghindari duplikasi order |
| POS submit | Harus membuka halaman order/print |
| Scan kamera | Perlu inisialisasi ulang kamera |
| Download/export | Browser harus menangani file |
| Login/register | Navigasi auth penuh |
| Redirect ke path berbeda | Fallback navigasi penuh |

## 7. Menambah aksi AJAX baru

1. Pastikan aksi mengembalikan redirect ke **path yang sama**.
2. Pastikan form tidak memakai `multipart/form-data` (atau biarkan submit biasa).
3. Tambahkan `data-ajax-action` (POST) atau `data-ajax-filter` (GET).
4. Pastikan halaman tidak memiliki script yang membuat interval/global listener berulang.
5. Uji:
   - tidak reload penuh,
   - URL/history benar,
   - flash muncul,
   - widget baru berfungsi,
   - back/forward benar.

## 8. Fallback

- GET gagal → `window.location.assign(url)`.
- POST gagal → reload halaman (tidak mengulang POST untuk menghindari double side effect).
- Multipart → submit native.
- Redirect beda path → navigasi penuh.

## 9. Checklist testing

- [x] Filter laporan + chart.
- [x] Filter tiket + modal QR.
- [x] Filter status event + Select2.
- [x] Filter POS + quantity/total.
- [x] Notifikasi.
- [x] Cart.
- [x] Settings.
- [x] Verifikasi pembayaran.
- [x] Refund approve.
- [x] Favorite.
- [x] Friend accept.
- [x] Community message.
- [x] Back/forward browser.
- [x] Fallback redirect beda path.
- [x] Loading bar.
