# Screenshot Aplikasi

Screenshot diambil dari data demo bawaan (`seed.php --force`).

## Landing page

![Landing page](screenshots/01-landing.jpg)

Hero memakai canvas 2D: sorot lampu panggung menyapu lebar, partikel debu, bokeh, dan gelombang lampu penonton, semua berdenyut mengikuti pulse 124 BPM. Animasi berhenti saat hero keluar viewport atau tab disembunyikan, dan tampil statis bila pengguna memilih `prefers-reduced-motion`.

## User

### Home

![User home](screenshots/02-user-home.jpg)

### Home mobile

![Home mobile](screenshots/15-home-mobile.jpg)

### App loader

![App loader](screenshots/18-app-loader.jpg)

### Detail event

![Detail event](screenshots/03-event-detail.jpg)

### Live concert

![Live concert](screenshots/04-live-concert.jpg)

### E-ticket

![E-ticket](screenshots/12-eticket.jpg)

### Venue map 3D

![Venue map 3D](screenshots/23-venue-map-3d.jpg)

Peta zona dirender dengan Three.js lokal dan langsung tampil sebagai view utama. Zona menjadi balok dengan tinggi berbeda, kursi reserved tampil sebagai blok warna sesuai status, dan label HTML mengikuti posisi zona. Bila WebGL tidak tersedia, peta 2D otomatis dipakai sebagai fallback.

Preview venue map pada detail event juga memakai renderer yang sama:

![Preview venue map 3D di detail event](screenshots/24-event-venue-preview-3d.jpg)

Preview peta di editor zona admin juga 3D; form koordinat persen tetap menjadi cara mengedit:

![Preview venue map 3D di editor zona admin](screenshots/25-admin-venue-preview-3d.jpg)

### Chat

![Chat](screenshots/13-chat.jpg)

### Komunitas

![Komunitas](screenshots/16-communities-cover.jpg)

### Detail komunitas

![Detail komunitas](screenshots/17-community-cover.jpg)

### Detail komunitas mobile

![Detail komunitas mobile](screenshots/20-community-mobile.jpg)

## Admin

### Dashboard

![Admin dashboard](screenshots/05-admin-dashboard.jpg)

### POS

![POS](screenshots/06-pos.jpg)

### Live control

![Live control](screenshots/07-live-control.jpg)

### Verifikasi pembayaran

![Pembayaran](screenshots/08-payments.jpg)

### Laporan penjualan

![Laporan penjualan](screenshots/09-reports.jpg)

### Role & permission

![Role permission](screenshots/10-settings-permissions.jpg)

### Ikon aplikasi

![Ikon aplikasi](screenshots/19-app-icon-settings.jpg)

### Tampilan sidebar

![Tampilan sidebar](screenshots/14-sidebar-theme.jpg)

### Grup sidebar

![Grup sidebar](screenshots/21-sidebar-groups.jpg)

### Grup sidebar mobile

![Grup sidebar mobile](screenshots/22-sidebar-mobile.jpg)

### Gate scan

![Gate scan](screenshots/11-gate-scan.jpg)
