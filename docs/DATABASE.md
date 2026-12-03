# Database

Database: `concert_buddy` · Engine: InnoDB · Charset: `utf8mb4_unicode_ci`.

## 1. Tabel

### Autentikasi & RBAC

| Tabel | Kolom penting | Keterangan |
| --- | --- | --- |
| `roles` | `id`, `name`, `label`, `description` | 5 role: admin, kasir, petugas_gate, operator_event, user |
| `permissions` | `id`, `name`, `module`, `label` | Daftar izin granular |
| `role_permissions` | `role_id`, `permission_id` | Matrix izin per role |
| `users` | `role_id`, `name`, `username`, `email`, `phone`, `password`, `avatar`, `city`, `province`, `bio`, `status`, `last_login_at`, `must_change_password` | Akun staf & pengunjung |

### Master event

| Tabel | Kolom penting | Keterangan |
| --- | --- | --- |
| `visitors` | `user_id`, `name`, `email`, `phone`, `identity_number`, `address`, `city`, `province` | Profil pemesan; user_id unik |
| `artists` | `name`, `slug`, `genre`, `bio`, `photo`, `status` | Performer |
| `venues` | `name`, `city`, `address`, `capacity`, `map_url`, `latitude`, `longitude`, `status` | Lokasi konser |
| `vendors` | `name`, `vendor_type`, `contact`, `email`, `logo`, `status` | Organizer/vendor |
| `ticket_categories` | `name`, `code`, `color`, `sort_order`, `status` | Regular/VIP/VVIP |
| `events` | `vendor_id`, `venue_id`, `title`, `slug`, `description`, `poster`, `start_at`, `end_at`, `sales_start_at`, `sales_end_at`, `status`, `created_by` | Event/konser |
| `event_artists` | `event_id`, `artist_id`, `is_headliner`, `performance_order` | Lineup |
| `event_ticket_types` | `event_id`, `ticket_category_id`, `name`, `price`, `quota`, `reserved_count`, `sold_count`, `max_per_order`, `seating_mode`, `status` | Stok & harga tiket |
| `promos` | `code`, `name`, `promo_type`, `value`, `min_purchase`, `max_discount`, `quota`, `used_count`, `event_id`, `starts_at`, `ends_at`, `status` | Diskon |
| `payment_methods` | `code`, `name`, `method_type`, `account_number`, `account_name`, `logo`, `instructions`, `status` | Transfer, e-wallet, QRIS, cash |
| `event_staff` | `event_id`, `user_id`, `staff_role` | Scoping operator |

### Venue map & seat

| Tabel | Kolom penting | Keterangan |
| --- | --- | --- |
| `event_map_zones` | `event_id`, `name`, `zone_type`, `code`, `color`, `x_percent`, `y_percent`, `width_percent`, `height_percent`, `capacity` | Zona peta |
| `event_seats` | `event_id`, `zone_id`, `event_ticket_type_id`, `row_label`, `seat_number`, `status`, `held_until`, `held_by` | Reserved seat |

### Order & pembayaran

| Tabel | Kolom penting | Keterangan |
| --- | --- | --- |
| `orders` | `order_code`, `visitor_id`, `user_id`, `channel`, `promo_id`, `subtotal`, `discount`, `total`, `status`, `expires_at`, `paid_at`, `created_by`, `notes` | Order online/POS |
| `order_items` | `order_id`, `event_ticket_type_id`, `quantity`, `unit_price`, `discount`, `subtotal` | Rincian per tipe tiket |
| `payments` | `order_id`, `payment_method_id`, `reference`, `amount`, `status`, `proof_path`, `paid_at`, `verified_by`, `verified_at`, `notes` | Pembayaran manual |
| `promo_redemptions` | `promo_id`, `order_id`, `visitor_id`, `amount` | Pemakaian promo |

### Tiket & gate

| Tabel | Kolom penting | Keterangan |
| --- | --- | --- |
| `tickets` | `order_id`, `order_item_id`, `event_id`, `event_ticket_type_id`, `visitor_id`, `seat_id`, `ticket_code`, `qr_token`, `holder_name`, `status`, `issued_at`, `used_at` | Satu baris per tiket |
| `ticket_scans` | `ticket_id`, `scanned_code`, `event_id`, `scanned_by`, `gate_name`, `result`, `message`, `ip_address`, `scanned_at` | Audit semua scan |
| `checkins` | `ticket_id`, `event_id`, `visitor_id`, `checked_in_by`, `gate_name`, `checked_in_at` | Unik per tiket |

### Refund

| Tabel | Kolom penting | Keterangan |
| --- | --- | --- |
| `refunds` | `order_id`, `payment_id`, `refund_code`, `amount`, `reason`, `status`, `requested_by`, `approved_by`, `processed_at` | Pengembalian dana |

### Sosial & chat

| Tabel | Kolom penting | Keterangan |
| --- | --- | --- |
| `cart_items` | `user_id`, `event_ticket_type_id`, `quantity` | Keranjang unik per user+tipe |
| `favorites` | `user_id`, `event_id` | Favorit unik |
| `friendships` | `requester_id`, `addressee_id`, `status`, `responded_at` | Pertemanan |
| `communities` | `name`, `slug`, `description`, `cover`, `city`, `event_id`, `created_by`, `member_count`, `status` | Komunitas |
| `community_members` | `community_id`, `user_id`, `member_role`, `joined_at` | Anggota |
| `community_messages` | `community_id`, `user_id`, `message`, `created_at` | Diskusi |
| `messages` | `sender_id`, `receiver_id`, `message`, `ticket_id`, `is_read`, `created_at` | Chat |
| `message_attachments` | `message_id`, `attachment_type`, `ticket_id`, `file_path` | Lampiran chat |
| `notifications` | `user_id`, `title`, `message`, `type`, `link`, `is_read` | Notifikasi |

### Live concert

| Tabel | Kolom penting | Keterangan |
| --- | --- | --- |
| `event_setlist_items` | `event_id`, `position`, `title`, `artist`, `duration_seconds`, `is_current`, `played_at` | Setlist |
| `event_live_state` | `event_id` PK, `is_live`, `current_setlist_id`, `volume_level`, `vibe_level`, `glowstick_mode`, `message`, `updated_by` | State live |
| `event_live_requests` | `event_id`, `user_id`, `request_type`, `payload` | Request penonton |

### Sistem

| Tabel | Kolom penting | Keterangan |
| --- | --- | --- |
| `activity_logs` | `user_id`, `module`, `action`, `entity_type`, `entity_id`, `description`, `ip_address` | Audit trail |
| `settings` | `setting_key` unik, `setting_value`, `group_name` | Konfigurasi aplikasi, termasuk `app_icon` |
| `schema_migrations` | `migration` unik, `batch`, `executed_at` | Riwayat migrasi |

## 2. Enum penting

| Tabel.kolom | Nilai |
| --- | --- |
| `events.status` | draft, published, on_sale, ongoing, completed, cancelled |
| `event_ticket_types.seating_mode` | general, reserved |
| `orders.status` | pending, paid, cancelled, expired, refunded |
| `orders.channel` | online, pos |
| `payments.status` | pending, success, failed, expired, refunded |
| `tickets.status` | pending, valid, used, void, refunded |
| `ticket_scans.result` | valid, invalid, duplicate, wrong_event, unpaid, cancelled |
| `refunds.status` | requested, approved, rejected, processed |
| `friendships.status` | pending, accepted, blocked |
| `event_seats.status` | available, held, sold, blocked |

## 3. Rumus stok

```text
tersedia = quota - reserved_count - sold_count
```

- `reserved_count` naik saat order `pending`.
- Saat lunas: `reserved_count -= qty`, `sold_count += qty`.
- Saat cancel: `reserved_count -= qty`.
- Saat refund: `sold_count -= qty`.

## 4. Aturan unik

- `users.username`, `users.email`
- `events.slug`
- `orders.order_code`
- `payments.reference`
- `tickets.ticket_code`, `tickets.qr_token`
- `checkins.ticket_id`
- `refunds.refund_code`
- `role_permissions (role_id, permission_id)`
- `cart_items (user_id, event_ticket_type_id)`
- `favorites (user_id, event_id)`
- `event_seats (event_id, zone_id, row_label, seat_number)`

## 5. Migrasi

File migrasi berada di `database/migrations/` dan dijalankan berurutan:

1. `001_auth_rbac.sql`
2. `002_master_data.sql`
3. `003_orders_payments.sql`
4. `004_venue_map_seats.sql`
5. `005_tickets_refunds.sql`
6. `006_social_chat.sql`
7. `007_live_concert.sql`
8. `008_activity_logs.sql`
9. `009_user_sidebar_theme.sql` (menambah kolom tema sidebar)
10. `010_drop_user_sidebar_theme.sql` (menghapus kolom; tema pindah ke localStorage)

Jangan mengedit migrasi yang sudah diterapkan. Tambahkan file baru bernomor urut.
