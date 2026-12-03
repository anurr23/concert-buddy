-- 010: Sidebar theme moves to localStorage
ALTER TABLE users
    DROP COLUMN sidebar_style,
    DROP COLUMN sidebar_color_start,
    DROP COLUMN sidebar_color_end;
