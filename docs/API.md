# API JSON

API dipakai oleh halaman user untuk polling. Semua endpoint membutuhkan sesi login.

## 1. `GET api/live.php`

Mengambil state live sebuah event.

### Query

| Parameter | Tipe | Wajib | Keterangan |
| --- | --- | --- | --- |
| `event` | int | ya | ID event |

### Response `200`

```json
{
  "state": {
    "is_live": 1,
    "song": "Secukupnya",
    "artist": "Hindia",
    "duration": 230,
    "played_at": "2026-12-02 22:30:00",
    "volume": 82,
    "vibe": 90,
    "glowstick_mode": "purple",
    "message": "Nyalakan glowstick!",
    "request_total": 12,
    "updated_at": "2026-12-02 22:31:00"
  }
}
```

Jika event belum punya `event_live_state`, response:

```json
{ "state": null }
```

### Error

| Status | Body |
| --- | --- |
| 401 | `{"error":"Unauthorized"}` |
| 404 | `{"error":"Event tidak ditemukan."}` |
| 422 | `{"error":"Event tidak valid."}` |

## 2. `GET api/chat.php`

Mengambil pesan baru dengan seorang teman.

### Query

| Parameter | Tipe | Wajib | Keterangan |
| --- | --- | --- | --- |
| `with` | int | ya | ID teman |
| `after` | int | tidak | Ambil pesan dengan `id > after` |

### Response

```json
{
  "messages": [
    {
      "id": 42,
      "html": "Halo!<br>Ketemu di gate ya.",
      "time": "22:31",
      "mine": false
    }
  ]
}
```

Pesan yang diambil ditandai sudah dibaca.

## 3. `POST api/chat.php`

Mengirim pesan.

### Body

| Field | Tipe | Wajib | Keterangan |
| --- | --- | --- | --- |
| `_token` | string | ya | CSRF token |
| `with` | int | ya | ID teman |
| `message` | string | ya | Maks 2000 karakter |

Jika pesan berisi URL `ticket.php?code=...` dan tiket milik pengirim, `ticket_id` otomatis diisi.

### Response

```json
{
  "message": {
    "id": 43,
    "html": "Halo!",
    "time": "22:32",
    "mine": true
  }
}
```

### Error

| Status | Body |
| --- | --- |
| 401 | `{"error":"Unauthorized"}` |
| 419 | `{"ok":false,"message":"Sesi kedaluwarsa. Muat ulang halaman."}` |
| 422 | `{"error":"Teman tidak valid."}` atau `{"error":"Pesan tidak valid."}` |

## 4. Catatan polling

- Live: setiap 5 detik.
- Chat: setiap 4 detik.
- Tidak ada WebSocket; semua memakai HTTP polling.
