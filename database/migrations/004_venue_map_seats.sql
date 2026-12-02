-- 004: Venue map zones and reserved seats
CREATE TABLE IF NOT EXISTS event_map_zones (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT,
    event_id INT UNSIGNED NOT NULL,
    name VARCHAR(80) NOT NULL,
    zone_type ENUM('stage','gate','facility','meetup','medical','merch','food','seating') NOT NULL DEFAULT 'seating',
    code VARCHAR(20) NULL,
    color VARCHAR(20) NOT NULL DEFAULT '#9B51D0',
    x_percent DECIMAL(5,2) NOT NULL DEFAULT 10,
    y_percent DECIMAL(5,2) NOT NULL DEFAULT 10,
    width_percent DECIMAL(5,2) NOT NULL DEFAULT 20,
    height_percent DECIMAL(5,2) NOT NULL DEFAULT 12,
    capacity INT UNSIGNED NOT NULL DEFAULT 0,
    description VARCHAR(255) NULL,
    PRIMARY KEY (id),
    KEY idx_zones_event (event_id),
    CONSTRAINT fk_zones_event FOREIGN KEY (event_id) REFERENCES events (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS event_seats (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT,
    event_id INT UNSIGNED NOT NULL,
    zone_id INT UNSIGNED NOT NULL,
    event_ticket_type_id INT UNSIGNED NULL,
    row_label VARCHAR(5) NOT NULL,
    seat_number VARCHAR(10) NOT NULL,
    status ENUM('available','held','sold','blocked') NOT NULL DEFAULT 'available',
    held_until DATETIME NULL,
    held_by INT UNSIGNED NULL,
    PRIMARY KEY (id),
    UNIQUE KEY uq_event_seat (event_id, zone_id, row_label, seat_number),
    KEY idx_seats_type (event_ticket_type_id),
    CONSTRAINT fk_seats_event FOREIGN KEY (event_id) REFERENCES events (id) ON DELETE CASCADE,
    CONSTRAINT fk_seats_zone FOREIGN KEY (zone_id) REFERENCES event_map_zones (id) ON DELETE CASCADE,
    CONSTRAINT fk_seats_type FOREIGN KEY (event_ticket_type_id) REFERENCES event_ticket_types (id) ON DELETE SET NULL,
    CONSTRAINT fk_seats_holder FOREIGN KEY (held_by) REFERENCES users (id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
