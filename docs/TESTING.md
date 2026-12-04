# Testing

## 1. Automated checks

```bash
# PHP syntax
Get-ChildItem -Recurse -Filter *.php | ForEach-Object { php -l $_.FullName }

# JavaScript syntax
node --check assets/js/app.js
node --check assets/js/landing.js
node --check assets/js/venue-map.js

# Tailwind build
npm run build

# Migrations + seed
php database/migrate.php
php database/seed.php --force
```

## 2. Smoke test per role

### Publik

- [x] Landing hero menampilkan sorot lampu, bokeh, dan gelombang lampu penonton di belakang konten.
- [x] Strip lineup: marquee terpotong di container sendiri, tidak menabrak label "Lineup minggu ini" di semua lebar.
- [x] Pulse 124 BPM membuat beam, haze, dan lampu penonton berdenyut.
- [x] Teks hero, form pencarian, dan kartu event tetap terbaca di atas canvas.
- [x] Animasi berhenti saat hero keluar viewport dan saat tab disembunyikan.
- [x] `prefers-reduced-motion: reduce` menampilkan satu frame statis tanpa animasi.
- [x] Tanpa JavaScript, latar `bg-mesh` tetap tampil.
- [x] Mobile 360px/440px: tidak ada horizontal overflow.

### Admin

- [x] Login, dashboard, seluruh menu sidebar.
- [x] Master event: list, create, edit, delete.
- [x] Detail event: lineup, zona, setlist, staff.
- [x] Master artis, venue, kategori, harga, promo, metode pembayaran, vendor, pengunjung, user.
- [x] CRUD create/update/delete pada data uji.
- [x] POS tunai → order paid + tiket terbit.
- [x] Verifikasi pembayaran online → tiket terbit.
- [x] Refund request → approve → tiket refunded + stok kembali.
- [x] Scan valid → check-in; scan ulang → duplicate.
- [x] Live control: update lagu, volume, vibe, glowstick, pesan.
- [x] Semua halaman laporan.
- [x] Pengaturan umum + matrix role/permission.
- [x] Pengaturan ikon aplikasi: upload PNG/JPG/WebP, favicon/logo/sidebar/loader berubah, reset default.
- [x] Export CSV transaksi dan tiket belum dipakai.

### Kasir

- [x] Login diarahkan ke POS.
- [x] POS menampilkan event aktif + tipe tiket.
- [x] Transaksi tunai berhasil.
- [x] Riwayat penjualan + pesanan.
- [x] Akses halaman di luar izin → 403.

### Petugas Gate

- [x] Login diarahkan ke scan.
- [x] Scan kode tiket valid.
- [x] Scan ulang ditolak sebagai duplicate.
- [x] Riwayat check-in.
- [x] Akses tiket/order/master → 403.

### Operator Event

- [x] Hanya melihat event yang ditugaskan.
- [x] Detail event lain → 403.
- [x] Live control event sendiri berhasil.
- [x] Laporan penjualan/check-in hanya event sendiri.
- [x] Laporan finansial admin → 403.

### User

- [x] Login, home, search, detail event.
- [x] Tambah tiket ke cart, checkout, order pending.
- [x] Upload bukti pembayaran.
- [x] Tampilan e-ticket + QR + barcode.
- [x] Refund request.
- [x] Bagikan tiket ke teman lewat chat.
- [x] Chat kirim pesan.
- [x] Komunitas: gabung, kirim diskusi.
- [x] Komunitas: buat dengan cover, preview gambar, cover tampil di kartu dan hero.
- [x] Komunitas mobile: tab sticky Diskusi/Info, panel diskusi default, auto-scroll pesan terbaru.
- [x] Komunitas desktop: panel diskusi dan info tampil bersamaan.
- [x] Komunitas: owner ganti cover, hapus cover, fallback gradient.
- [x] Komunitas tanpa cover tetap tampil rapi (fallback).
- [x] Mobile 360px/440px: kartu dan hero cover tidak overflow.
- [x] Friend request: terima.
- [x] Live concert: lihat state + request encore.
- [x] Venue map langsung menampilkan peta 3D; tidak ada toggle 2D/3D.
- [x] Preview venue map di `user/event.php` dan `admin/master/event.php?tab=zones` juga tampil 3D dengan kontrol kamera + reset.
- [x] Bila WebGL tidak tersedia atau pemuatan gagal, peta 2D tampil dengan catatan fallback di semua lokasi.
- [x] Venue map 3D: zona, label, dan kursi berwarna sesuai status tampil; drag/zoom/pinch/keyboard/reset kamera bekerja.
- [x] Klik zona atau label 3D membuka accordion kursi (bila accordion tersedia).
- [x] Setelah aksi AJAX yang mengganti `<main>` (favorit, simpan zona), peta 3D ter-init ulang lewat `window.cbVenueMap()`.
- [x] Mobile 360px/440px tanpa overflow, label penting tetap terbaca.
- [x] Venue map, favorit, notifikasi, profil.

## 3. Business rule tests

| Skenario | Hasil yang diharapkan |
| --- | --- |
| Beli melebihi stok | Ditolak |
| Beli melebihi `max_per_order` | Ditolak |
| Promo tidak valid/kedaluwarsa | Ditolak |
| Promo event lain | Ditolak |
| Reserved seat tidak cukup | Ditolak saat checkout |
| Scan tiket event lain | `wrong_event` |
| Scan order belum lunas | `unpaid` |
| Scan event selesai | `cancelled` |
| Scan tiket used | `duplicate` |
| Refund tiket used | Ditolak |
| Refund ganda | Ditolak |
| Order kedaluwarsa | Stok kembali |
| Cancel order pending | Stok kembali |
| Verifikasi bayar ganda | Ditolak |

## 4. UI tests

- [x] Responsive layout Tailwind.
- [x] Dropdown profil tidak menghilangkan tombol.
- [x] Heading pada card gelap berwarna putih.
- [x] Input teks/select/date memakai tema ungu.
- [x] Flatpickr Indonesia untuk tanggal & datetime.
- [x] Select2 untuk semua select.
- [x] QR tampil di e-ticket.
- [x] Barcode tampil.
- [x] Modal QR tiket admin.
- [x] Export CSV terbaca.
- [x] Akses via host berbeda (simulasi tunnel) tetap memuat CSS/JS.
- [x] Mobile 360px & 440px: tidak ada horizontal overflow.
- [x] Home mobile: header, hero, live card, trending, jadwal, bottom nav rapi.
- [x] App loader tampil dengan ikon aplikasi sebelum konten, bertahan minimal 1,5 detik, lalu hilang otomatis.
- [x] Loader tidak muncul saat swap AJAX; loading bar AJAX tetap bekerja.
- [x] Ikon aplikasi tampil di favicon, logo, sidebar staf, dan loader.
- [x] Ikon custom di-reset ke default dan file lama terhapus.

## 5. AJAX tests

- [x] Filter laporan + chart re-render.
- [x] Filter tiket + modal QR.
- [x] Filter status event + Select2.
- [x] Filter POS + quantity total.
- [x] Filter date range via Flatpickr.
- [x] Notifikasi.
- [x] Cart.
- [x] Settings.
- [x] Verifikasi pembayaran.
- [x] Refund approve.
- [x] Favorite.
- [x] Friend accept.
- [x] Community message.
- [x] CRUD delete.
- [x] Back/forward browser.
- [x] Fallback redirect beda path.
- [x] Loading bar.

## 6. Sidebar theme tests

- [x] Admin membuka `admin/appearance.php`.
- [x] Kasir/operator/gate dapat membuka halaman.
- [x] User biasa tidak bisa akses.
- [x] Mode solid menyimpan satu warna.
- [x] Mode gradasi menyimpan dua warna.
- [x] Preset `#713BB0` → `#DC5576`.
- [x] Solid `#713BB0` dan `#DC5576`.
- [x] Warna custom via color picker + input hex.
- [x] Text otomatis gelap pada sidebar terang.
- [x] Text otomatis putih pada sidebar gelap.
- [x] Preferensi hanya mengubah browser/akun tersebut.
- [x] Grup sidebar collapse/expand.
- [x] Grup dengan menu aktif otomatis terbuka.
- [x] Grup yang dibuka manual tetap terbuka selama berada di halaman yang sama.
- [x] Reload mengembalikan sidebar ke kondisi hanya grup aktif yang terbuka.
- [x] Grup aktif yang ditutup manual terbuka lagi saat reload.
- [x] Titik pink tampil di header grup saat grup aktif ditutup manual.
- [x] Grup non-aktif default tertutup, termasuk Master dan Transaksi.
- [x] Collapse berfungsi di drawer mobile.
- [x] Tema tetap aktif setelah navigasi/AJAX.
- [x] Tombol reset menghapus localStorage.
- [x] Clear cache/localStorage mengembalikan default.
- [x] Tidak ada perubahan database untuk tema.

## 7. Catatan trial

Pengujian manual terakhir dilakukan pada:

- Admin: seluruh halaman admin dan 31 link sidebar.
- Kasir: POS + riwayat.
- Gate: scan valid/duplikat.
- Operator: scoping event.
- User: pembelian online, upload bukti, verifikasi admin, refund, share, chat, komunitas, live.

Database demo dikembalikan ke kondisi bersih setelah trial:

```text
users=7  events=4  orders=7  tickets=9  migrations=8
```
