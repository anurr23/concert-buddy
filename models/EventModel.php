<?php

class EventModel extends Model
{
    public function findBySlug(string $slug): ?array
    {
        return $this->one(
            'SELECT e.*, v.name AS venue_name, v.city, v.address, v.capacity, v.map_url, vd.name AS vendor_name
             FROM events e
             JOIN venues v ON v.id = e.venue_id
             LEFT JOIN vendors vd ON vd.id = e.vendor_id
             WHERE e.slug = ? LIMIT 1',
            [$slug]
        );
    }

    public function find(int $eventId): ?array
    {
        return $this->one(
            'SELECT e.*, v.name AS venue_name, v.city, v.address, v.capacity, v.map_url, vd.name AS vendor_name
             FROM events e
             JOIN venues v ON v.id = e.venue_id
             LEFT JOIN vendors vd ON vd.id = e.vendor_id
             WHERE e.id = ? LIMIT 1',
            [$eventId]
        );
    }

    public function lineup(int $eventId): array
    {
        return $this->all(
            'SELECT a.*, ea.is_headliner, ea.performance_order, ea.performance_at
             FROM event_artists ea JOIN artists a ON a.id = ea.artist_id
             WHERE ea.event_id = ? ORDER BY ea.is_headliner DESC, ea.performance_order ASC',
            [$eventId]
        );
    }

    public function zones(int $eventId): array
    {
        return $this->all(
            'SELECT * FROM event_map_zones WHERE event_id = ?
             ORDER BY FIELD(zone_type, "stage","seating","gate","meetup","facility","merch","food","medical"), id',
            [$eventId]
        );
    }

    public function seatRows(int $eventId): array
    {
        return $this->all(
            'SELECT s.*, z.name AS zone_name, z.color AS zone_color, z.zone_type,
                    ett.name AS type_name, ett.price
             FROM event_seats s
             JOIN event_map_zones z ON z.id = s.zone_id
             LEFT JOIN event_ticket_types ett ON ett.id = s.event_ticket_type_id
             WHERE s.event_id = ?
             ORDER BY z.name, s.row_label, CAST(s.seat_number AS UNSIGNED)',
            [$eventId]
        );
    }

    public function isFavorite(int $userId, int $eventId): bool
    {
        return (bool) $this->scalar(
            'SELECT id FROM favorites WHERE user_id = ? AND event_id = ? LIMIT 1',
            [$userId, $eventId]
        );
    }

    public function toggleFavorite(int $userId, int $eventId): bool
    {
        $favoriteId = $this->scalar(
            'SELECT id FROM favorites WHERE user_id = ? AND event_id = ?',
            [$userId, $eventId]
        );

        if ($favoriteId) {
            $this->db->prepare('DELETE FROM favorites WHERE id = ?')->execute([(int) $favoriteId]);
            return false;
        }

        $this->db->prepare('INSERT INTO favorites (user_id, event_id) VALUES (?, ?)')->execute([$userId, $eventId]);
        return true;
    }

    public function favoriteIds(int $userId): array
    {
        return array_map('intval', array_column(
            $this->all('SELECT event_id FROM favorites WHERE user_id = ?', [$userId]),
            'event_id'
        ));
    }

    public function favoriteEvents(int $userId, int $limit = 6): array
    {
        return $this->all(
            'SELECT e.*, v.name AS venue_name, v.city, MIN(ett.price) AS min_price,
                    COALESCE(SUM(ett.sold_count), 0) AS sold_count,
                    COALESCE(SUM(ett.quota), 0) AS quota,
                    GROUP_CONCAT(DISTINCT a.name SEPARATOR ", ") AS artists
             FROM favorites f
             JOIN events e ON e.id = f.event_id
             JOIN venues v ON v.id = e.venue_id
             LEFT JOIN event_ticket_types ett ON ett.event_id = e.id
             LEFT JOIN event_artists ea ON ea.event_id = e.id
             LEFT JOIN artists a ON a.id = ea.artist_id
             WHERE f.user_id = ? GROUP BY e.id ORDER BY MAX(f.created_at) DESC LIMIT ' . max(1, $limit),
            [$userId]
        );
    }

    public function liveState(int $eventId): ?array
    {
        return $this->one(
            'SELECT ls.*, s.title AS current_song, s.artist AS current_artist
             FROM event_live_state ls LEFT JOIN event_setlist_items s ON s.id = ls.current_setlist_id
             WHERE ls.event_id = ? LIMIT 1',
            [$eventId]
        );
    }

    public function liveEvent(): ?array
    {
        return $this->one(
            "SELECT e.*, v.name AS venue_name, v.city, ls.current_setlist_id, ls.message AS live_message, ls.glowstick_mode,
                    s.title AS current_song, s.artist AS current_artist
             FROM event_live_state ls
             JOIN events e ON e.id = ls.event_id
             JOIN venues v ON v.id = e.venue_id
             LEFT JOIN event_setlist_items s ON s.id = ls.current_setlist_id
             WHERE ls.is_live = 1 LIMIT 1"
        );
    }

    public function ticketTypes(int $eventId, bool $onlyActive = true): array
    {
        $sql = 'SELECT ett.*, tc.name AS category_name, tc.color
                FROM event_ticket_types ett
                JOIN ticket_categories tc ON tc.id = ett.ticket_category_id
                WHERE ett.event_id = ?';

        if ($onlyActive) {
            $sql .= ' AND ett.status = "active"';
        }

        $sql .= ' ORDER BY ett.price ASC';

        return $this->all($sql, [$eventId]);
    }

    public function activeTicketType(int $typeId, int $eventId): ?array
    {
        return $this->one(
            'SELECT * FROM event_ticket_types WHERE id = ? AND event_id = ? AND status = "active"',
            [$typeId, $eventId]
        );
    }
}
