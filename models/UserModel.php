<?php

class UserModel extends Model
{
    public function findActive(int $userId): ?array
    {
        return $this->one(
            'SELECT u.*, r.name AS role, r.label AS role_label
             FROM users u JOIN roles r ON r.id = u.role_id
             WHERE u.id = ? AND u.status = "active" LIMIT 1',
            [$userId]
        );
    }

    public function friendIds(int $userId): array
    {
        return array_map('intval', array_column(
            $this->all(
                "SELECT CASE WHEN requester_id = ? THEN addressee_id ELSE requester_id END AS friend_id
                 FROM friendships WHERE status = 'accepted' AND (requester_id = ? OR addressee_id = ?)",
                [$userId, $userId, $userId]
            ),
            'friend_id'
        ));
    }

    public function friends(int $userId): array
    {
        return $this->all(
            "SELECT u.id, u.name, u.username, u.avatar
             FROM friendships f
             JOIN users u ON u.id = CASE WHEN f.requester_id = ? THEN f.addressee_id ELSE f.requester_id END
             WHERE f.status = 'accepted' AND (f.requester_id = ? OR f.addressee_id = ?)
             ORDER BY u.name",
            [$userId, $userId, $userId]
        );
    }

    public function communityCount(int $userId): int
    {
        return (int) $this->scalar('SELECT COUNT(*) FROM community_members WHERE user_id = ?', [$userId]);
    }

    public function updateSidebarTheme(int $userId, string $style, string $start, string $end): void
    {
        $this->db->prepare(
            'UPDATE users SET sidebar_style = ?, sidebar_color_start = ?, sidebar_color_end = ?, updated_at = NOW() WHERE id = ?'
        )->execute([$style, $start, $end, $userId]);
    }
}
