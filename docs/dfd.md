# Data Flow Diagram (DFD)

Dokumen ini menggambarkan aliran data utama aplikasi Concert Buddy.

## Konteks (Level 0)

```mermaid
flowchart LR
    U[Pengunjung / User]
    K[Kasir]
    G[Petugas Gate]
    O[Operator Event]
    A[Admin]
    S[(Concert Buddy)]

    U -->|registrasi, beli tiket, bukti bayar, chat, request live| S
    S -->|e-ticket, status order, notifikasi, live state| U

    K -->|transaksi POS tunai| S
    S -->|e-ticket, struk, riwayat| K

    G -->|scan QR / kode tiket| S
    S -->|hasil validasi, status check-in| G

    O -->|setlist, live state, harga event| S
    S -->|statistik event, request penonton| O

    A -->|verifikasi bayar, refund, master data, pengaturan| S
    S -->|laporan, antrean verifikasi, audit| A
```

## Level 1

```mermaid
flowchart TB
    U[User]
    K[Kasir]
    G[Petugas Gate]
    O[Operator Event]
    A[Admin]

    P1[1. Autentikasi & RBAC]
    P2[2. Manajemen Event & Master]
    P3[3. Pemesanan Tiket]
    P4[4. Pembayaran & Verifikasi]
    P5[5. Penerbitan & Scan Tiket]
    P6[6. Refund]
    P7[7. Live Concert]
    P8[8. Sosial & Chat]
    P9[9. Laporan & Audit]

    D1[(users, roles, permissions)]
    D2[(events, venues, artists, ticket_types, promos)]
    D3[(orders, order_items, cart_items)]
    D4[(payments, payment_methods)]
    D5[(tickets, ticket_scans, checkins, event_seats)]
    D6[(refunds)]
    D7[(event_live_state, setlist, requests)]
    D8[(friendships, communities, messages, notifications, favorites)]
    D9[(activity_logs, settings)]

    U --> P1
    K --> P1
    G --> P1
    O --> P1
    A --> P1
    P1 <--> D1

    A --> P2
    O --> P2
    P2 <--> D2

    U --> P3
    K --> P3
    P3 <--> D2
    P3 <--> D3

    U --> P4
    A --> P4
    P4 <--> D3
    P4 <--> D4
    P4 -->|order lunas| P5

    G --> P5
    P5 <--> D3
    P5 <--> D5

    U --> P6
    A --> P6
    P6 <--> D3
    P6 <--> D5
    P6 <--> D6

    O --> P7
    U --> P7
    P7 <--> D2
    P7 <--> D7

    U --> P8
    P8 <--> D8

    A --> P9
    O --> P9
    P9 <--> D3
    P9 <--> D4
    P9 <--> D5
    P9 <--> D6
    P9 <--> D9
```

## Alur pembelian online

```mermaid
sequenceDiagram
    actor User
    participant App as user/event.php, cart, checkout
    participant Order as create_order()
    participant DB as MySQL
    participant Pay as user/payment.php
    participant Admin
    participant Ticket as mark_order_paid()

    User->>App: Pilih tipe tiket & jumlah
    App->>DB: Simpan cart_items
    User->>App: Checkout + data pemesan
    App->>Order: create_order()
    Order->>DB: SELECT ... FOR UPDATE
    Order->>DB: INSERT orders (pending) + order_items
    Order->>DB: reserved_count += qty
    App-->>User: Halaman pembayaran
    User->>Pay: Pilih metode + upload bukti
    Pay->>DB: INSERT payments (pending)
    Admin->>DB: Verifikasi pembayaran
    Admin->>Ticket: mark_order_paid()
    Ticket->>DB: reserved_count -= qty, sold_count += qty
    Ticket->>DB: INSERT tickets (satu per tiket)
    Ticket->>DB: UPDATE payments success, orders paid
    Ticket-->>User: Notifikasi + e-ticket aktif
```

## Alur gate

```mermaid
sequenceDiagram
    actor Gate as Petugas Gate
    participant Scan as admin/transactions/scan.php
    participant Svc as scan_ticket()
    participant DB as MySQL

    Gate->>Scan: QR / kode tiket
    Scan->>Svc: scan_ticket(code, event)
    Svc->>DB: Cari ticket_code / qr_token
    alt Tidak ditemukan
        Svc->>DB: INSERT ticket_scans (invalid)
        Svc-->>Gate: Tiket tidak valid
    else Event tidak sesuai
        Svc->>DB: INSERT ticket_scans (wrong_event)
        Svc-->>Gate: Event tidak sesuai
    else Sudah used
        Svc->>DB: INSERT ticket_scans (duplicate)
        Svc-->>Gate: Tiket sudah dipakai
    else Valid
        Svc->>DB: UPDATE tickets used + INSERT checkins
        Svc->>DB: INSERT ticket_scans (valid)
        Svc-->>Gate: Check-in berhasil
    end
```

## Alur refund

```mermaid
flowchart LR
    R[User / staf ajukan refund] --> V{Order paid?}
    V -- tidak --> X[Tolak]
    V -- ya --> C{Ada tiket used?}
    C -- ya --> X
    C -- tidak --> P[Admin setujui]
    P --> S[orders = refunded]
    S --> T[tickets = refunded]
    T --> K[sold_count dikembalikan]
    K --> N[Notifikasi user]
```
