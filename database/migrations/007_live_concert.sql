-- 007: Live concert experience
CREATE TABLE IF NOT EXISTS event_setlist_items (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT,
    event_id INT UNSIGNED NOT NULL,
    position INT NOT NULL DEFAULT 0,
    title VARCHAR(160) NOT NULL,
    artist VARCHAR(120) NULL,
    duration_seconds INT UNSIGNED NOT NULL DEFAULT 210,
    is_current TINYINT(1) NOT NULL DEFAULT 0,
    played_at DATETIME NULL,
    PRIMARY KEY (id),
    KEY idx_setlist_event (event_id, position),
    CONSTRAINT fk_setlist_event FOREIGN KEY (event_id) REFERENCES events (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS event_live_state (
    event_id INT UNSIGNED NOT NULL,
    is_live TINYINT(1) NOT NULL DEFAULT 0,
    current_setlist_id INT UNSIGNED NULL,
    volume_level TINYINT UNSIGNED NOT NULL DEFAULT 70,
    vibe_level TINYINT UNSIGNED NOT NULL DEFAULT 60,
    glowstick_mode VARCHAR(30) NOT NULL DEFAULT 'purple',
    message VARCHAR(255) NULL,
    updated_by INT UNSIGNED NULL,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (event_id),
    CONSTRAINT fk_live_event FOREIGN KEY (event_id) REFERENCES events (id) ON DELETE CASCADE,
    CONSTRAINT fk_live_setlist FOREIGN KEY (current_setlist_id) REFERENCES event_setlist_items (id) ON DELETE SET NULL,
    CONSTRAINT fk_live_user FOREIGN KEY (updated_by) REFERENCES users (id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS event_live_requests (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT,
    event_id INT UNSIGNED NOT NULL,
    user_id INT UNSIGNED NOT NULL,
    request_type ENUM('encore','glowstick','song') NOT NULL DEFAULT 'encore',
    payload VARCHAR(160) NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    KEY idx_requests_event (event_id, created_at),
    CONSTRAINT fk_requests_event FOREIGN KEY (event_id) REFERENCES events (id) ON DELETE CASCADE,
    CONSTRAINT fk_requests_user FOREIGN KEY (user_id) REFERENCES users (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
