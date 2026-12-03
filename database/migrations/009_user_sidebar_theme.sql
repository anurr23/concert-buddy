-- 009: Per-user sidebar appearance
ALTER TABLE users
    ADD COLUMN sidebar_style ENUM('solid','gradient') NOT NULL DEFAULT 'gradient',
    ADD COLUMN sidebar_color_start CHAR(7) NOT NULL DEFAULT '#5B2A8C',
    ADD COLUMN sidebar_color_end CHAR(7) NOT NULL DEFAULT '#2E1F4A';
