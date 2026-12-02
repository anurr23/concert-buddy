# Entity Relationship Diagram (ERD)

Diagram konseptual tabel utama Concert Buddy. Tipe ENUM disederhanakan.

```mermaid
erDiagram
    ROLES ||--o{ USERS : has
    ROLES ||--o{ ROLE_PERMISSIONS : grants
    PERMISSIONS ||--o{ ROLE_PERMISSIONS : included

    USERS ||--o| VISITORS : profile
    USERS ||--o{ FAVORITES : creates
    USERS ||--o{ CART_ITEMS : owns
    USERS ||--o{ MESSAGES : sends
    USERS ||--o{ MESSAGES : receives
    USERS ||--o{ NOTIFICATIONS : receives
    USERS ||--o{ FRIENDSHIPS : requests
    USERS ||--o{ FRIENDSHIPS : accepts
    USERS ||--o{ COMMUNITY_MEMBERS : joins
    USERS ||--o{ COMMUNITY_MESSAGES : writes
    USERS ||--o{ EVENT_STAFF : assigned
    USERS ||--o{ ACTIVITY_LOGS : performs
    USERS ||--o{ CHECKINS : validates
    USERS ||--o{ TICKET_SCANS : scans
    USERS ||--o{ EVENT_LIVE_REQUESTS : requests
    USERS ||--o{ EVENT_LIVE_STATE : updates

    VENUES ||--o{ EVENTS : hosts
    VENDORS ||--o{ EVENTS : organizes
    EVENTS ||--o{ EVENT_ARTISTS : lineup
    ARTISTS ||--o{ EVENT_ARTISTS : performs
    EVENTS ||--o{ EVENT_TICKET_TYPES : offers
    TICKET_CATEGORIES ||--o{ EVENT_TICKET_TYPES : classifies
    EVENTS ||--o{ EVENT_STAFF : assigns
    EVENTS ||--o{ EVENT_MAP_ZONES : maps
    EVENTS ||--o{ EVENT_SEATS : seats
    EVENTS ||--o{ FAVORITES : favorited
    EVENTS ||--o{ COMMUNITIES : relates
    EVENTS ||--o{ PROMOS : scopes
    EVENTS ||--o| EVENT_LIVE_STATE : live
    EVENTS ||--o{ EVENT_SETLIST_ITEMS : setlist
    EVENTS ||--o{ EVENT_LIVE_REQUESTS : requests

    EVENT_MAP_ZONES ||--o{ EVENT_SEATS : contains
    EVENT_TICKET_TYPES ||--o{ EVENT_SEATS : reserves
    EVENT_SETLIST_ITEMS ||--o| EVENT_LIVE_STATE : current

    VISITORS ||--o{ ORDERS : places
    ORDERS ||--o{ ORDER_ITEMS : contains
    EVENT_TICKET_TYPES ||--o{ ORDER_ITEMS : sold_as
    ORDERS ||--o{ PAYMENTS : paid_by
    PAYMENT_METHODS ||--o{ PAYMENTS : method
    ORDERS ||--o{ PROMO_REDEMPTIONS : applies
    PROMOS ||--o{ PROMO_REDEMPTIONS : redeemed

    ORDERS ||--o{ TICKETS : issues
    ORDER_ITEMS ||--o{ TICKETS : generates
    EVENT_TICKET_TYPES ||--o{ TICKETS : type
    VISITORS ||--o{ TICKETS : owns
    EVENT_SEATS ||--o| TICKETS : seat
    TICKETS ||--o| CHECKINS : checked_in
    TICKETS ||--o{ TICKET_SCANS : scanned
    TICKETS ||--o{ MESSAGES : shared

    ORDERS ||--o{ REFUNDS : refunds
    PAYMENTS ||--o| REFUNDS : source

    COMMUNITIES ||--o{ COMMUNITY_MEMBERS : has
    COMMUNITIES ||--o{ COMMUNITY_MESSAGES : contains
    MESSAGES ||--o{ MESSAGE_ATTACHMENTS : attaches

    SETTINGS {
        int id PK
        varchar setting_key UK
        text setting_value
        varchar group_name
    }

    SCHEMA_MIGRATIONS {
        int id PK
        varchar migration UK
        int batch
        datetime executed_at
    }
```

## Entitas inti

| Entitas | Fungsi |
| --- | --- |
| `users`, `roles`, `permissions`, `role_permissions` | Autentikasi dan RBAC lima role |
| `visitors` | Profil pemesan; terhubung ke akun user bila ada |
| `events`, `venues`, `vendors`, `artists`, `event_artists` | Master dan lineup konser |
| `ticket_categories`, `event_ticket_types` | Kategori dan tipe tiket beserta kuota/harga |
| `event_map_zones`, `event_seats` | Peta venue dan reserved seat |
| `orders`, `order_items` | Transaksi online/POS dan rincian tiket |
| `payments`, `payment_methods` | Pembayaran manual dan verifikasi |
| `promos`, `promo_redemptions` | Diskon dan pemakaian promo |
| `tickets`, `ticket_scans`, `checkins` | E-ticket, audit scan, dan kehadiran |
| `refunds` | Pengajuan dan pemrosesan pengembalian dana |
| `event_live_state`, `event_setlist_items`, `event_live_requests` | Live concert sync |
| `friendships`, `communities`, `community_members`, `community_messages` | Sosial |
| `messages`, `message_attachments`, `notifications`, `favorites` | Chat, notifikasi, favorit |
| `activity_logs`, `settings` | Audit trail dan konfigurasi |

## Catatan integritas

- `tickets.ticket_code` dan `tickets.qr_token` unik.
- `checkins.ticket_id` unik sehingga satu tiket hanya dapat check-in sekali.
- `event_seats` unik per `(event_id, zone_id, row_label, seat_number)`.
- `order_items` menyimpan harga satuan dan subtotal setelah diskon per baris.
- `orders.total` adalah total akhir setelah diskon order.
- `role_permissions` memakai primary key gabungan `(role_id, permission_id)`.
- `settings.setting_key` unik.
- `event_live_state.event_id` adalah primary key sekaligus foreign key ke `events`.
