# Referensi Function

Dokumen ini mendata seluruh function PHP yang dipakai aplikasi. Halaman (controller) di `admin/`, `user/`, `auth/`, dan `api/` adalah entry point langsung, bukan function.

## 1. `config/env.php`

| Function | Keterangan |
| --- | --- |
| `load_env(string $path): void` | Membaca file `.env`, mengabaikan komentar/baris kosong, mendukung nilai berkutip, dan menimpa environment container (`.env` authoritative). |
| `env(string $key, mixed $default = null): mixed` | Mengambil environment variable; mengembalikan default bila kosong. |
| `env_required(string $key): string` | Mengambil variable wajib; melempar `RuntimeException` bila tidak ada. Dipakai untuk `APP_*` dan `DB_*`. |

## 2. `config/database.php`

| Function | Keterangan |
| --- | --- |
| `Db::getConnection(): PDO` | Membuka koneksi PDO MySQL, `ERRMODE_EXCEPTION`, `FETCH_ASSOC`, disable emulated prepares, set `time_zone` sesuai `APP_TIMEZONE`. |
| `db(): PDO` | Singleton koneksi database. |

## 3. `includes/helpers.php`

### Output & URL

| Function | Keterangan |
| --- | --- |
| `e(mixed $value): string` | `htmlspecialchars` dengan `ENT_QUOTES`, UTF-8. Wajib untuk semua output dinamis. |
| `url(string $path = ''): string` | URL root-relative dari `BASE_PATH` (contoh `/concert_buddy/user/home.php`). Aman untuk tunnel. |
| `current_route(): string` | Mengembalikan route relatif terhadap `BASE_PATH`. |
| `asset(string $path): string` | URL aset + cache-busting `?v=filemtime`. |
| `redirect(string $path, int $status = 302): never` | Redirect lalu `exit`. |
| `is_post(): bool` | Cek method POST. |
| `input(string $key, mixed $default = ''): mixed` | Ambil dari `$_POST` lalu `$_GET`. |
| `old(string $key, mixed $default = ''): mixed` | Ambil nilai POST untuk repopulate form. |

### Format

| Function | Keterangan |
| --- | --- |
| `rupiah(mixed $amount): string` | Format rupiah tanpa desimal, pemisah titik. |
| `format_date(?string $value): string` | `02 Des 2026`; `-` bila kosong. |
| `format_datetime(?string $value): string` | `02 Des 2026 · 19:00 WIB`. |
| `format_time(?string $value): string` | `HH:MM`. |
| `status_label(string $status): string` | Label Indonesia untuk status. |
| `status_badge(string $status): string` | HTML badge berwarna sesuai status. |
| `role_label(string $role): string` | Label role. |
| `sidebar_hex_color(string $value, string $fallback): string` | Validasi warna hex 6 digit. |
| `sidebar_hex_luminance(string $hex): float` | Hitung luminansi warna untuk kontras teks. |
| `sidebar_default_preferences(): array` | Default tema sidebar (`#5B2A8C → #2E1F4A`). |
| `sidebar_theme(array $prefs): array` | CSS variables, background, dan mode kontras sidebar. |
| `initials(string $name): string` | Inisial maksimal dua huruf untuk avatar fallback. |
| `event_date_short(?string $value): string` | Format `20 DES` untuk card. |
| `truncate_text(string $text, int $limit = 120): string` | Potong teks dengan elipsis. |

### Media

| Function | Keterangan |
| --- | --- |
| `media(?string $path): ?string` | Kembalikan URL hanya jika file ada. |
| `app_icon_url(): string` | URL ikon aplikasi dari setting `app_icon`, fallback `assets/img/app-icon.svg`. |
| `avatar(?array $user, string $class = 'h-10 w-10'): string` | Render foto avatar atau inisial. |
| `poster_url(?array $event): ?string` | URL poster event. |
| `upload_file(string $field, string $relativeDirectory, array $allowedMimeTypes, int $maxBytes): ?string` | Validasi error, ukuran, MIME via `finfo`, folder writable, nama random, pindahkan file. |
| `delete_upload(?string $path): void` | Hapus file hanya jika berada di dalam `uploads/`. |

### Form & utility

| Function | Keterangan |
| --- | --- |
| `nav_active(string $key, string $active): string` | Class `nav-link-active`. |
| `str_slug(string $value): string` | Slug lowercase `a-z0-9-`. |
| `generate_code(string $prefix = 'CB'): string` | Kode acak dengan tanggal. |
| `pagination(int $total, int $perPage = 15, int $page = 1): array` | Metadata page/pages/offset. |
| `query_string(array $overrides = []): string` | Bangun query string dari `$_GET` + override. |
| `client_ip(): string` | IP dari `REMOTE_ADDR`. |
| `json_response(mixed $data, int $status = 200): never` | Output JSON + exit. |
| `abort(int $status, string $message): never` | Halaman error bertema + exit. |
| `selected(mixed $value, mixed $expected): string` | Helper atribut `selected`. |
| `checked(mixed $value): string` | Helper atribut `checked`. |

## 4. `includes/auth.php`

| Function | Keterangan |
| --- | --- |
| `current_user(): ?array` | User aktif + role dari session, hanya status `active`; cache per request. |
| `is_logged_in(): bool` | Apakah ada user aktif. |
| `user_role(): string` | Nama role atau `guest`. |
| `has_role(string ...$roles): bool` | Cek salah satu role. |
| `login_user(array $user): void` | Regenerate session, set user_id, update `last_login_at`, audit login. |
| `logout_user(): void` | Audit logout, hapus session + cookie. |
| `role_permissions(string $role): array` | Daftar permission milik role; cache. |
| `user_can(string $permission): bool` | Admin selalu true; role lain dicek dari permission. |
| `require_login(?string $role = null): void` | Redirect ke login bila belum masuk; guard role opsional; user biasa diarahkan keluar admin. |
| `require_guest(): void` | Halaman auth hanya untuk tamu. |
| `require_permission(string $permission): void` | Login + permission, jika gagal `abort(403)`. |
| `home_for_role(?string $role = null): string` | Landing setelah login sesuai role. |
| `is_staff(): bool` | Role staf (admin/kasir/gate/operator). |
| `assigned_event_ids(int $userId): array` | Event dari `event_staff`. |
| `operator_can_manage_event(int $eventId): bool` | Admin bebas; operator hanya event yang ditugaskan. |
| `visible_event_ids(): ?array` | `null` untuk admin, array event untuk operator. |

## 5. `includes/csrf.php`

| Function | Keterangan |
| --- | --- |
| `csrf_token(): string` | Token per session. |
| `csrf_field(): string` | Hidden input `_token`. |
| `csrf_verify(): void` | Verifikasi token; JSON 419 untuk request API/AJAX, selain itu halaman error. |
| `require_post(): void` | Tolak selain POST. |

## 6. `includes/flash.php`

| Function | Keterangan |
| --- | --- |
| `flash(string $type, string $message): void` | Simpan flash ke session. |
| `flash_success(string $message): void` | Flash sukses. |
| `flash_error(string $message): void` | Flash error. |
| `flash_info(string $message): void` | Flash info. |
| `take_flashes(): array` | Ambil lalu hapus flash. |
| `render_flashes(): string` | Render HTML flash stack. |

## 7. `includes/services.php`

### Audit, notifikasi, setting

| Function | Keterangan |
| --- | --- |
| `log_activity(string $module, string $action, string $description = '', ?string $entityType = null, ?int $entityId = null): void` | Tulis `activity_logs`; gagal tidak menghentikan request. |
| `notify(int $userId, string $title, string $message, string $type = 'system', ?string $link = null): void` | Buat notifikasi user. |
| `notify_admins(string $title, string $message, string $type = 'system', ?string $link = null): void` | Kirim notifikasi ke semua admin aktif. |
| `setting(string $key, mixed $default = null): mixed` | Baca setting dengan cache per request. |
| `unread_notification_count(int $userId): int` | Jumlah notifikasi belum dibaca. |
| `unread_message_count(int $userId): int` | Jumlah pesan masuk belum dibaca. |

### Visitor & tiket

| Function | Keterangan |
| --- | --- |
| `user_visitor(array $user): array` | Ambil/buat profil `visitors` untuk user. |
| `find_or_create_visitor(?int $userId, string $name, string $email, string $phone, ?string $identity = null): int` | Cari visitor berdasarkan user/email/phone atau buat baru. |
| `ticket_type_available(array $type): int` | `quota - reserved_count - sold_count`. |
| `event_progress(array $type): float` | Persentase sold terhadap quota. |
| `event_ticket_types(int $eventId, bool $onlyActive = true): array` | Tipe tiket event + kategori. |

### Promo & penjualan

| Function | Keterangan |
| --- | --- |
| `validate_promo(string $code, float $subtotal, ?int $eventId = null): array` | Validasi kode, status, tanggal, kuota, event, minimum belanja; hitung diskon percent/fixed. |
| `sales_window_open(array $event): bool` | Status event + rentang penjualan. |

### Order

| Function | Keterangan |
| --- | --- |
| `create_order(array $payload): array` | Transaksi: lock tipe tiket, validasi stok/kursi/promo, buat order + item, reserve stok, hapus cart, audit. |
| `order_find(int $orderId): ?array` | Order + visitor + promo + kasir. |
| `order_items(int $orderId): array` | Item order + info tiket/event/venue/kategori. |
| `order_tickets(int $orderId): array` | Tiket order + kursi/zona. |
| `assign_seat(int $eventId, int $ticketTypeId): ?int` | Ambil kursi available pertama `FOR UPDATE`, tandai sold. |
| `issue_tickets(int $orderId): int` | Terbitkan satu tiket per quantity, generate `ticket_code`/`qr_token`, assign kursi reserved. |
| `create_payment(int $orderId, int $methodId, ?string $proofPath = null, ?string $reference = null, ?float $amount = null): int` | Buat pembayaran pending untuk order pending. |
| `mark_order_paid(int $orderId, ?int $paymentId = null, ?int $verifiedBy = null, ?string $note = null): void` | Transaksi pembayaran sukses: pindah stok, terbitkan tiket, update order/payment, notifikasi. |
| `pay_order_pos(int $orderId, int $methodId): void` | Buat payment POS lalu panggil `mark_order_paid()`. |
| `cancel_order(int $orderId, string $reason, ?int $byUserId = null): void` | Batalkan order pending, kembalikan reserved stock & promo, gagalkan payment pending. |
| `expire_pending_orders(): int` | Batalkan order online yang lewat `expires_at` (maks 50 per request). |

### Refund

| Function | Keterangan |
| --- | --- |
| `request_refund(int $orderId, string $reason, int $userId): int` | Buat pengajuan refund untuk order paid; cegah duplikasi. |
| `process_refund(int $refundId, int $adminId, bool $approve, string $note = ''): void` | Setujui/tolak refund; validasi tiket used; restore stok/kursi; update payment/order. |

### Gate

| Function | Keterangan |
| --- | --- |
| `scan_ticket(string $code, ?int $eventId, string $gate, ?int $userId): array` | Cari tiket, validasi event/status/order, cegah duplikat, lock tiket, buat check-in, catat scan. |

### Sosial & event query

| Function | Keterangan |
| --- | --- |
| `friendship_status(int $viewerId, int $targetId): ?array` | Relasi pertemanan dua arah. |
| `friend_ids(int $userId): array` | ID teman accepted. |
| `events_query(string $where = '', array $params = [], string $order = 'e.start_at ASC', int $limit = 50): array` | Query event + venue + harga min/max + sold/quota + lineup. |
| `venue_3d_payload(array $zones, array $seatRows = []): array` | Payload JSON peta 3D dari zona persen + kursi reserved; dipakai `user/map.php`, `user/event.php`, dan `admin/master/event.php`. |
| `admin_nav(): array` | Menu admin sesuai role. |

## 8. `models/`

| Class | Method | Keterangan |
| --- | --- | --- |
| `Model` | `one(string $sql, array $params): ?array` | Ambil satu row. |
| `Model` | `all(string $sql, array $params): array` | Ambil banyak row. |
| `Model` | `scalar(string $sql, array $params): mixed` | Ambil satu nilai. |
| `EventModel` | `findBySlug`, `find` | Detail event + venue + vendor. |
| `EventModel` | `lineup`, `zones`, `seatRows` | Lineup, zona peta, kursi. |
| `EventModel` | `isFavorite`, `toggleFavorite`, `favoriteIds`, `favoriteEvents` | Favorit user. |
| `EventModel` | `liveState`, `liveEvent` | State live per event / live aktif. |
| `EventModel` | `ticketTypes`, `activeTicketType` | Tipe tiket aktif. |
| `OrderModel` | `find`, `items`, `tickets` | Order + item + tiket. |
| `TicketModel` | `findByCode`, `forUser`, `nextForUser` | E-ticket dan daftar tiket user. |
| `UserModel` | `findActive`, `friendIds`, `friends`, `communityCount` | User aktif + sosial. |
| `PaymentMethodModel` | `active`, `activeCash`, `activeNonCash` | Metode pembayaran. |

## 9. `includes/crud.php`

| Function | Keterangan |
| --- | --- |
| `crud_run(array $config): void` | Renderer CRUD generik: permission, search, pagination, create/edit, upload, delete, audit. Konfigurasi mendukung `fields`, `list_columns`, `list_query`, `count_query`, `before_save`, `after_save`, `row_actions`, `no_delete`, `upload_dir`. |

## 10. `includes/icons.php`

| Function | Keterangan |
| --- | --- |
| `icon(string $name, string $class = 'h-5 w-5', float $stroke = 1.8): string` | Inline SVG Lucide-style. Fallback ke `info`. |
| `logo(bool $compact = false): string` | Logo Concert Buddy. |

## 11. Entry point penting

| File | Tanggung jawab |
| --- | --- |
| `index.php` | Landing page publik |
| `auth/login.php` | Login + remember me + demo account |
| `auth/register.php` | Registrasi user + visitor |
| `auth/logout.php` | Logout |
| `user/home.php` | Dashboard user, expiry order |
| `user/search.php` | Pencarian/filter event |
| `user/event.php` | Detail event, favorit, add to cart, venue map |
| `user/cart.php` | Update/hapus cart, promo |
| `user/checkout.php` | Buat order online |
| `user/payment.php` | Upload bukti pembayaran |
| `user/orders.php` | Riwayat order + expiry |
| `user/order.php` | Detail order + refund |
| `user/tickets.php` | Daftar tiket |
| `user/ticket.php` | E-ticket, QR, share, rename holder |
| `user/profile.php` | Profil, avatar, password, favorit |
| `user/friends.php` | Friend request/accept/reject |
| `user/communities.php` | List/create/join komunitas |
| `user/community.php` | Diskusi + anggota |
| `user/chat.php` | Chat + polling |
| `user/live.php` | Live sync + request |
| `user/map.php` | Venue map 3D Three.js + fallback 2D + kursi |
| `user/notifications.php` | Notifikasi |
| `api/chat.php` | JSON chat |
| `api/live.php` | JSON live state |
| `admin/dashboard.php` | Statistik admin/operator |
| `admin/master/*.php` | Master data |
| `admin/transactions/*.php` | POS, order, payment, refund, tiket, scan, check-in, history, live |
| `admin/reports/*.php` | Laporan |
| `admin/settings.php` | Setting + role matrix |
| `admin/appearance.php` | Tema sidebar per akun staf |

## 12. JavaScript utama

| Komponen | Lokasi | Fungsi |
| --- | --- | --- |
| Dropdown | `assets/js/app.js` | Toggle menu, tutup saat klik luar/Escape |
| Sidebar mobile | `assets/js/app.js` | Drawer admin |
| Modal | `assets/js/app.js` | Buka/tutup modal |
| Confirm | `assets/js/app.js` | Konfirmasi aksi destruktif |
| Quantity stepper | `assets/js/app.js` | Tambah/kurang qty |
| Copy | `assets/js/app.js` | Copy ke clipboard |
| Auto-submit | `assets/js/app.js` | Submit filter saat change |
| Password toggle | `assets/js/app.js` | Tampilkan password |
| Flatpickr | `assets/js/app.js` | Datepicker Indonesia + tema |
| Select2 | `assets/js/app.js` | Semua `select.input` menjadi dropdown bertema + locale Indonesia |
| Sidebar theme | `assets/js/app.js` | `window.cbSidebarTheme`: baca/simpan/reset localStorage, kontras otomatis |
| Sidebar groups | `assets/js/app.js` | `window.cbSidebarGroups`: collapse/expand grup, grup aktif auto-open, state hanya di halaman aktif |
| QR | `assets/js/app.js` | Generate QR via qrcodejs |
| Barcode | `assets/js/app.js` | JsBarcode CODE128 |
| Countdown | `assets/js/app.js` | Hitung mundur pembayaran |
| QR scanner | `assets/js/app.js` | html5-qrcode |
| Auto-grow textarea | `assets/js/app.js` | Chat input |
| Chart | `assets/js/app.js` | Helper Chart.js |
| AJAX sync | `assets/js/app.js` | Filter/aksi tanpa reload, history, re-init widget |
| Landing hero | `assets/js/landing.js` | Canvas 2D sorot lampu + bokeh + gelombang lampu penonton, pulse 124 BPM, pause saat offscreen, hormati reduced motion |
| Venue map 3D | `assets/js/venue-map.js` | Three.js lokal via `import()`, zona extruded, kursi `InstancedMesh`, label HTML, orbit/zoom/pinch/reset, render on-demand, 2D fallback bila WebGL/pemuatan gagal; dipakai di `user/map.php`, `user/event.php`, dan `admin/master/event.php?tab=zones` |
| Live polling | `user/live.php` | Polling 5 detik |
| Chat polling | `user/chat.php` | Polling 4 detik |
