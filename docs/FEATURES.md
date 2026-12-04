# Fitur Concert Buddy

Dokumen ini merinci fitur yang benar-benar tersedia di aplikasi, halaman yang menaunginya, serta aturan bisnis penting.

## 1. Role & hak akses

| Role | Label | Fokus |
| --- | --- | --- |
| `admin` | Admin | Seluruh sistem, master data, transaksi, laporan, pengaturan, role & permission |
| `kasir` | Kasir | POS tunai, pesanan, riwayat penjualan |
| `petugas_gate` | Petugas Gate | Scan QR, validasi tiket, check-in |
| `operator_event` | Operator Event | Event yang ditugaskan, harga tiket, live concert, laporan event tersebut |
| `user` | User | Beli tiket, e-ticket, refund, sosial, live concert |

Admin selalu lolos `user_can()` tanpa membaca tabel permission. Operator dibatasi oleh `event_staff` melalui `visible_event_ids()` dan `operator_can_manage_event()`.

## 2. Publik

| Fitur | Halaman | Keterangan |
| --- | --- | --- |
| Landing page | `index.php` | Hero dengan animasi sorot lampu canvas, pencarian event, event unggulan, fitur, alur pembelian, CTA |
| Katalog event | `user/search.php` | Cari berdasarkan kata kunci, kategori, tanggal, rentang harga, sorting |
| Detail event | `user/event.php` | Poster, lineup, venue, harga, kategori, preview venue map 3D, favorit, tambah ke keranjang |
| Login | `auth/login.php` | Email/username + password, remember me, akun demo |
| Registrasi | `auth/register.php` | Nama, username, email, telepon, kota, password |
| Logout | `auth/logout.php` | Menghapus sesi + audit log |

Landing page memakai canvas 2D di belakang hero: empat sorot lampu panggung yang menyapu lebar, partikel debu naik, bokeh besar melayang, dan gelombang lampu penonton di dasar hero. Semua berdenyut mengikuti pulse 124 BPM. Canvas hanya aktif selama hero terlihat, berhenti saat tab tersembunyi, dan menampilkan satu frame statis bila `prefers-reduced-motion: reduce`. Tanpa JavaScript, `bg-mesh` tetap menjadi latar.

## 3. User

| Fitur | Halaman | Keterangan |
| --- | --- | --- |
| Home | `user/home.php` | Greeting, live event, tiket berikutnya, trending, jadwal terdekat |
| Keranjang | `user/cart.php` | Ubah quantity, hapus item, kosongkan, kode promo |
| Checkout | `user/checkout.php` | Data pemesan, metode pembayaran, syarat & ketentuan |
| Pembayaran | `user/payment.php` | Pilih metode, unggah bukti, referensi, batalkan order |
| Riwayat pesanan | `user/orders.php` | Status order, countdown pembayaran, filter |
| Detail pesanan | `user/order.php` | Rincian tiket, pembayaran, refund, cetak |
| Tiket saya | `user/tickets.php` | Daftar e-ticket, status valid/used/refunded |
| E-ticket | `user/ticket.php` | QR, barcode, detail event, bagikan tiket, ubah nama pemegang |
| Profil | `user/profile.php` | Avatar, data diri, password, konser favorit |
| Teman | `user/friends.php` | Cari user, kirim/terima/tolak permintaan, hapus teman |
| Komunitas | `user/communities.php` | Cari/filter komunitas, buat komunitas dengan cover, gabung |
| Detail komunitas | `user/community.php` | Cover, diskusi, tab mobile Diskusi/Info, anggota, event terkait, kelola cover owner, keluar komunitas |
| Chat | `user/chat.php` | Percakapan dengan teman, polling 4 detik, kirim tiket |
| Live concert | `user/live.php` | Lagu aktif, progress, setlist, request encore/glowstick/lagu, glowstick sync |
| Venue map | `user/map.php` | Zona venue, stage, gate, meetup point, ketersediaan kursi, tampilan 3D Three.js + fallback 2D |
| Notifikasi | `user/notifications.php` | Filter semua/belum dibaca, tandai dibaca, hapus |

### Venue map 3D

`user/map.php` langsung menampilkan peta 3D sebagai tampilan utama. Tidak ada toggle 2D/3D. Three.js lokal (`assets/vendor/three.module.min.js`) dimuat otomatis dan merender:

- lantai venue + grid,
- zona sebagai balok dengan tinggi berbeda menurut `zone_type` (stage paling tinggi),
- kursi reserved sebagai `InstancedMesh` berwarna sesuai status (tersedia/ditahan/terjual/diblokir),
- label zona HTML yang diproyeksikan ke layar, di-clamp agar tidak keluar peta, dan diberi collision avoidance.

Kamera bisa diputar dengan drag, di-zoom dengan scroll/pinch, digeser dengan tombol panah saat canvas fokus, dan dikembalikan lewat **Reset kamera**. Klik zona atau label membuka accordion kursi yang sama. Render hanya berjalan saat ada perubahan kamera/ukuran/selection (on-demand), bukan animasi terus-menerus. Bila WebGL tidak tersedia, pemuatan Three.js gagal, atau data zona kosong, halaman otomatis menampilkan peta 2D dengan catatan bahwa tampilan 3D tidak tersedia.

Payload 3D dibangun oleh helper bersama `venue_3d_payload()` sehingga semua preview venue map memakai renderer yang sama:

- `user/map.php` — peta utama + accordion kursi.
- `user/event.php` — preview venue map pada detail event, langsung 3D dengan tombol **Reset kamera**.
- `admin/master/event.php?tab=zones` — preview peta pada editor zona, langsung 3D; form koordinat persen tetap menjadi cara mengedit zona.

Preview di `user/event.php` dan admin memakai fallback 2D yang sama. Setelah aksi AJAX (misalnya favorit atau simpan zona) yang mengganti `<main>`, `window.cbVenueMap()` dipanggil ulang oleh `assets/js/app.js` agar peta 3D ter-init kembali dengan data terbaru.

### Aturan pembelian online

1. Tiket masuk keranjang dengan quantity maksimal `max_per_order`.
2. Checkout membuat order `pending` dan menahan stok (`reserved_count`).
3. Order online memiliki batas bayar (`expires_at`, default 30 menit).
4. User memilih transfer bank/e-wallet/QRIS lalu mengunggah bukti.
5. Admin memverifikasi. Stok berpindah `reserved → sold`, tiket diterbitkan.
6. Jika order kedaluwarsa, stok dikembalikan otomatis saat halaman user diakses.

### Refund

- Hanya order `paid` yang bisa diajukan.
- Tidak boleh ada pengajuan aktif lain untuk order yang sama.
- Admin dapat menyetujui atau menolak.
- Persetujuan ditolak bila ada tiket berstatus `used`.
- Persetujuan mengubah order/tiket/pembayaran menjadi `refunded`, mengembalikan `sold_count`, dan membebaskan reserved seat.

## 4. Kasir

| Fitur | Halaman | Keterangan |
| --- | --- | --- |
| POS | `admin/transactions/pos.php` | Pilih event, quantity tiket, data pembeli, promo, pembayaran tunai |
| Riwayat | `admin/transactions/history.php` | Filter tanggal/channel/status + export CSV |
| Pesanan | `admin/transactions/orders.php` | Pencarian dan filter seluruh order |

POS hanya menampilkan metode pembayaran `method_type = cash` yang aktif. Setelah pembayaran, e-ticket langsung diterbitkan dan halaman order dibuka dengan mode cetak.

## 5. Petugas Gate

| Fitur | Halaman | Keterangan |
| --- | --- | --- |
| Scan tiket | `admin/transactions/scan.php` | Input manual atau kamera (html5-qrcode), pilih event, gate |
| Check-in | `admin/transactions/checkins.php` | Riwayat check-in, filter event/tanggal/gate |

`scan_ticket()` menerima `ticket_code` atau `qr_token`. Hasil yang dicatat: `valid`, `invalid`, `duplicate`, `wrong_event`, `unpaid`, `cancelled`. Tiket valid diubah menjadi `used` dan check-in dibuat sekali.

## 6. Operator Event

Operator hanya dapat membuka event yang ditugaskan.

| Fitur | Halaman | Keterangan |
| --- | --- | --- |
| Dashboard | `admin/dashboard.php` | Statistik event yang ditugaskan |
| Event & jadwal | `admin/master/events.php` | Edit event sendiri; tidak bisa membuat/menghapus event |
| Harga tiket | `admin/master/prices.php` | Tipe tiket untuk event sendiri |
| Live concert | `admin/transactions/live.php` | Setlist, volume, vibe, glowstick, pesan, request |
| Laporan penjualan | `admin/reports/sales.php` | Hanya event sendiri |
| Laporan check-in | `admin/reports/checkins.php` | Hanya event sendiri |

## 7. Admin

### Master data

- Event & jadwal: create/edit/delete, poster, status, lineup, headliner, staff, live state.
- Detail event: tab overview, lineup, zona venue, setlist, staff.
- Artis/performer, venue, kategori tiket, harga tiket, promo, metode pembayaran, vendor, pengunjung, user.
- CRUD berbasis konfigurasi `includes/crud.php`, upload gambar, pencarian, pagination.

### Transaksi

- Pesanan: filter status/channel/event/tanggal, detail, cancel, refund.
- Pembayaran: antrean verifikasi bukti transfer/e-wallet.
- Refund: setujui/tolak dengan catatan.
- Tiket & QR: pencarian, modal QR, barcode, status.
- Scan & check-in.
- Riwayat transaksi + export CSV.
- Live control.

### Laporan

- Penjualan tiket per event/tipe.
- Pendapatan harian, channel, metode pembayaran.
- Tiket per kategori.
- Performa per event.
- Pembayaran, refund, check-in.
- Tiket belum dipakai + export CSV.
- Audit aktivitas user.

### Pengaturan

- Identitas situs, kontak, sosial.
- Ikon aplikasi: upload PNG/JPG/WebP maksimal 1 MB; dipakai favicon, logo, sidebar staf, dan app loader. Tersedia reset ke ikon default.
- Batas bayar, maksimal tiket per order, jendela refund.
- Matrix role-permission. Role admin terkunci.
- Informasi sistem: PHP, database, migrasi terakhir, jumlah tabel.

## 8. Live concert

- Operator memilih event lalu menekan **Mulai live**.
- Status event `published`/`on_sale` diubah menjadi `ongoing`.
- Operator memilih lagu aktif, volume, vibe, mode glowstick, dan pesan.
- User membuka `user/live.php`; halaman melakukan polling `api/live.php` setiap 5 detik.
- Request penonton: encore, glowstick, lagu. Rate limit request sama 45 detik.
- Operator dapat membersihkan request.

## 9. Sosial

- Pertemanan dua arah dengan status `pending`, `accepted`, `blocked`.
- Chat hanya dengan teman; pesan maksimal 2000 karakter.
- Tiket dapat dibagikan ke teman lewat chat. Penerima dapat membuka e-ticket jika ada pesan dengan `ticket_id`.
- Komunitas memiliki owner/moderator/member, pesan diskusi, dan event terkait.
- Halaman detail komunitas di mobile memakai tab sticky **Diskusi** / **Info**. Diskusi tampil default, composer memakai tombol kirim ikon, dan chat auto-scroll ke pesan terbaru. Tab Info memuat event terkait, cover owner, anggota, dan etika komunitas; di desktop kedua panel tampil bersamaan.
- Setiap komunitas dapat memiliki cover (`uploads/communities/`). Cover diunggah saat membuat komunitas atau oleh owner dari halaman detail. Format JPG/PNG/WebP, maksimal 2 MB. Komunitas tanpa cover memakai fallback gradient.
- Favorit event disimpan per user.
- Notifikasi dibuat untuk pembayaran, tiket, refund, chat, dan sistem.

## 10. Venue & reserved seat

- Setiap event memiliki zona bertipe `stage`, `seating`, `gate`, `meetup`, `facility`, `merch`, `food`, `medical`.
- Reserved ticket type dapat memiliki baris/nomor kursi di `event_seats`.
- Saat order reserved dibuat, sistem memastikan kursi tersedia.
- Saat pembayaran sukses, kursi otomatis di-assign dan ditandai `sold`.
- Refund mengembalikan kursi ke `available`.

## 11. AJAX sync

- Filter GET memakai `data-ajax-filter`.
- Aksi POST tertentu memakai `data-ajax-action`.
- Halaman diganti tanpa reload penuh; URL, back/forward, Select2, Flatpickr, QR, chart, dan modal disinkronkan.
- Upload file, checkout, POS submit, scan kamera, auth, dan export tetap navigasi biasa.
- Detail: `docs/AJAX.md`.

## 12. Tema & grup sidebar

- Hanya role dengan sidebar admin (`admin`, `kasir`, `petugas_gate`, `operator_event`) yang dapat membuka `admin/appearance.php`.
- Grup menu sidebar bisa **collapse/expand**. Grup yang berisi menu aktif otomatis terbuka.
- Header grup tampil sebagai baris tombol dengan chevron; grup aktif memakai aksen pink di sisi kiri, sedangkan menu aktif memakai pill penuh agar level hierarki jelas.
- Status grup buka/tutup manual hanya berlaku di halaman aktif; reload mengembalikan sidebar ke kondisi hanya grup aktif yang terbuka.
- Grup aktif yang ditutup manual akan terbuka lagi saat halaman dimuat ulang; saat ditutup, titik pink pada header grup menandai lokasi menu aktif.
- Di mobile, drawer sidebar memakai perilaku collapse yang sama.
- Mode: **solid** atau **gradasi**.
- Dua warna hex dapat dipilih bebas; tersedia preset cepat termasuk `#713BB0` → `#DC5576` (violet-pink), solid `#713BB0`, dan solid `#DC5576`.
- Warna teks, ikon, hover, active, border, dan surface dihitung otomatis dari luminansi warna.
- Preferensi tema disimpan **hanya di localStorage** browser (`cb_sidebar_theme_v1_<userId>`), bukan database.
- Tombol **Reset default** menghapus preferensi dan mengembalikan gradient default.
- Clear cache/localStorage juga mengembalikan tema default.
- Perubahan hanya berlaku untuk akun tersebut, bukan global.
- User biasa diarahkan keluar dari halaman ini.

## 13. App loader & ikon aplikasi

- Semua layout utama (publik, auth, user, admin) merender `includes/layouts/app_loader.php` tepat setelah `<body>`.
- Loader menampilkan ikon aplikasi, nama situs, animasi titik, dan teks “Menyiapkan panggung...”.
- Loader hilang otomatis setelah `DOMContentLoaded` dengan durasi minimal 1500 ms; ada fallback CSS 6 detik bila JavaScript gagal.
- Ikon aplikasi diambil dari setting `app_icon`. Jika kosong, fallback ke `assets/img/app-icon.svg`.
- Admin dapat upload ikon baru dan reset ke default dari `admin/settings.php?tab=general`.
- File ikon disimpan di `uploads/branding/`; file lama dihapus saat diganti atau di-reset.
- Ikon yang sama dipakai untuk `<link rel="icon">`, `apple-touch-icon`, `logo()`, sidebar staf, dan loader.
- Loader hanya muncul pada pemuatan halaman penuh, bukan swap AJAX (AJAX memakai loading bar yang sudah ada).
