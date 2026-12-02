<?php

class TicketModel extends Model
{
    public function findByCode(string $code): ?array
    {
        return $this->one(
            'SELECT t.*, o.order_code, o.user_id AS owner_id, o.status AS order_status,
                    e.title AS event_title, e.slug AS event_slug, e.start_at, e.end_at, e.status AS event_status,
                    e.description AS event_description, e.poster,
                    v.name AS venue_name, v.city, v.address,
                    ett.name AS type_name, ett.seating_mode, tc.color, tc.name AS category_name,
                    s.row_label, s.seat_number, z.name AS zone_name,
                    vis.name AS visitor_name, vis.email AS visitor_email, vis.phone AS visitor_phone,
                    ck.checked_in_at, ck.gate_name AS checkin_gate
             FROM tickets t
             JOIN orders o ON o.id = t.order_id
             JOIN events e ON e.id = t.event_id
             JOIN venues v ON v.id = e.venue_id
             JOIN event_ticket_types ett ON ett.id = t.event_ticket_type_id
             JOIN ticket_categories tc ON tc.id = ett.ticket_category_id
             JOIN visitors vis ON vis.id = t.visitor_id
             LEFT JOIN event_seats s ON s.id = t.seat_id
             LEFT JOIN event_map_zones z ON z.id = s.zone_id
             LEFT JOIN checkins ck ON ck.ticket_id = t.id
             WHERE t.ticket_code = ? OR t.qr_token = ? LIMIT 1',
            [$code, $code]
        );
    }

    public function forUser(int $userId, string $filter = 'active', int $orderId = 0): array
    {
        $where = 'o.user_id = ?';
        $params = [$userId];

        if ($orderId > 0) {
            $where .= ' AND t.order_id = ?';
            $params[] = $orderId;
        }

        if ($filter === 'used') {
            $where .= " AND t.status = 'used'";
        } elseif ($filter === 'all') {
            $where .= " AND t.status IN ('valid','used','refunded','void')";
        } else {
            $where .= " AND t.status = 'valid'";
        }

        $orderBy = $filter === 'active' ? 'e.start_at ASC' : 'e.start_at DESC';

        return $this->all(
            "SELECT t.*, e.title AS event_title, e.slug AS event_slug, e.start_at, e.poster, v.name AS venue_name, v.city,
                    ett.name AS type_name, tc.color, s.row_label, s.seat_number, z.name AS zone_name
             FROM tickets t
             JOIN orders o ON o.id = t.order_id
             JOIN events e ON e.id = t.event_id
             JOIN venues v ON v.id = e.venue_id
             JOIN event_ticket_types ett ON ett.id = t.event_ticket_type_id
             JOIN ticket_categories tc ON tc.id = ett.ticket_category_id
             LEFT JOIN event_seats s ON s.id = t.seat_id
             LEFT JOIN event_map_zones z ON z.id = s.zone_id
             WHERE $where ORDER BY $orderBy LIMIT 100",
            $params
        );
    }

    public function nextForUser(int $userId): ?array
    {
        return $this->one(
            "SELECT t.*, e.title AS event_title, e.start_at, e.slug AS event_slug, v.name AS venue_name, v.city, ett.name AS type_name
             FROM tickets t
             JOIN orders o ON o.id = t.order_id
             JOIN events e ON e.id = t.event_id
             JOIN venues v ON v.id = e.venue_id
             JOIN event_ticket_types ett ON ett.id = t.event_ticket_type_id
             WHERE o.user_id = ? AND t.status = 'valid' AND e.start_at >= NOW()
             ORDER BY e.start_at ASC LIMIT 1",
            [$userId]
        );
    }
}
