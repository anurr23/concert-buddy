<?php

require_once dirname(__DIR__) . '/config/config.php';

if (!is_logged_in()) {
    json_response(['error' => 'Unauthorized'], 401);
}

$user = current_user();
$userId = (int) $user['id'];
$withId = (int) ($_GET['with'] ?? $_POST['with'] ?? 0);

if ($withId <= 0 || !in_array($withId, friend_ids($userId), true)) {
    json_response(['error' => 'Teman tidak valid.'], 422);
}

if (is_post()) {
    csrf_verify();
    $message = trim((string) ($_POST['message'] ?? ''));

    if ($message === '' || mb_strlen($message) > 2000) {
        json_response(['error' => 'Pesan tidak valid.'], 422);
    }

    $ticketId = null;
    if (preg_match('/ticket\.php\?code=([A-Za-z0-9\-]+)/', $message, $matches)) {
        $stmt = db()->prepare('SELECT t.id FROM tickets t JOIN orders o ON o.id = t.order_id WHERE t.ticket_code = ? AND o.user_id = ? LIMIT 1');
        $stmt->execute([$matches[1], $userId]);
        $ticketId = $stmt->fetchColumn() ?: null;
    }

    db()->prepare('INSERT INTO messages (sender_id, receiver_id, message, ticket_id, is_read, created_at) VALUES (?, ?, ?, ?, 0, NOW())')
        ->execute([$userId, $withId, $message, $ticketId]);

    $id = (int) db()->lastInsertId();
    notify($withId, 'Pesan baru', $user['name'] . ' mengirim pesan kepada kamu.', 'chat', 'user/chat.php?with=' . $userId);

    json_response([
        'message' => [
            'id' => $id,
            'html' => nl2br(e($message)),
            'time' => date('H:i'),
            'mine' => true,
        ],
    ]);
}

$after = (int) ($_GET['after'] ?? 0);

$stmt = db()->prepare(
    'SELECT id, sender_id, message, created_at FROM messages
     WHERE ((sender_id = ? AND receiver_id = ?) OR (sender_id = ? AND receiver_id = ?)) AND id > ?
     ORDER BY id ASC LIMIT 60'
);
$stmt->execute([$userId, $withId, $withId, $userId, $after]);
$rows = $stmt->fetchAll();

db()->prepare('UPDATE messages SET is_read = 1 WHERE sender_id = ? AND receiver_id = ? AND is_read = 0')->execute([$withId, $userId]);

json_response([
    'messages' => array_map(fn (array $row) => [
        'id' => (int) $row['id'],
        'html' => nl2br(e($row['message'])),
        'time' => date('H:i', strtotime($row['created_at'])),
        'mine' => (int) $row['sender_id'] === $userId,
    ], $rows),
]);
