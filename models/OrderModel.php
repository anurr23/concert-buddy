<?php

class OrderModel extends Model
{
    public function find(int $orderId): ?array
    {
        return $this->one(
            'SELECT o.*, v.name AS visitor_name, v.email AS visitor_email, v.phone AS visitor_phone,
                    p.code AS promo_code, u.name AS cashier_name
             FROM orders o
             JOIN visitors v ON v.id = o.visitor_id
             LEFT JOIN promos p ON p.id = o.promo_id
             LEFT JOIN users u ON u.id = o.created_by
             WHERE o.id = ? LIMIT 1',
            [$orderId]
        );
    }

    public function items(int $orderId): array
    {
        return $this->all(
            'SELECT oi.*, ett.name, ett.seating_mode, e.title AS event_title, e.start_at, e.slug AS event_slug,
                    v.name AS venue_name, v.city, tc.name AS category_name, tc.color
             FROM order_items oi
             JOIN event_ticket_types ett ON ett.id = oi.event_ticket_type_id
             JOIN events e ON e.id = ett.event_id
             JOIN venues v ON v.id = e.venue_id
             JOIN ticket_categories tc ON tc.id = ett.ticket_category_id
             WHERE oi.order_id = ? ORDER BY oi.id',
            [$orderId]
        );
    }

    public function tickets(int $orderId): array
    {
        return $this->all(
            'SELECT t.*, ett.name AS type_name, e.title AS event_title, e.start_at, v.name AS venue_name, v.city,
                    s.row_label, s.seat_number, z.name AS zone_name
             FROM tickets t
             JOIN event_ticket_types ett ON ett.id = t.event_ticket_type_id
             JOIN events e ON e.id = t.event_id
             JOIN venues v ON v.id = e.venue_id
             LEFT JOIN event_seats s ON s.id = t.seat_id
             LEFT JOIN event_map_zones z ON z.id = s.zone_id
             WHERE t.order_id = ? ORDER BY t.id',
            [$orderId]
        );
    }
}
