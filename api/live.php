<?php

require_once dirname(__DIR__) . '/config/config.php';

if (!is_logged_in()) {
    json_response(['error' => 'Unauthorized'], 401);
}

$eventId = (int) ($_GET['event'] ?? 0);

if ($eventId <= 0) {
    json_response(['error' => 'Event tidak valid.'], 422);
}

$stmt = db()->prepare(
    'SELECT ls.is_live, ls.volume_level, ls.vibe_level, ls.glowstick_mode, ls.message, ls.updated_at,
            s.title AS song, s.artist, s.duration_seconds, s.played_at
     FROM event_live_state ls
     LEFT JOIN event_setlist_items s ON s.id = ls.current_setlist_id
     WHERE ls.event_id = ? LIMIT 1'
);
$stmt->execute([$eventId]);
$state = $stmt->fetch();

if (!$state) {
    $event = db()->prepare('SELECT id FROM events WHERE id = ?');
    $event->execute([$eventId]);

    if (!$event->fetchColumn()) {
        json_response(['error' => 'Event tidak ditemukan.'], 404);
    }

    json_response(['state' => null]);
}

$stmt = db()->prepare('SELECT COUNT(*) FROM event_live_requests WHERE event_id = ?');
$stmt->execute([$eventId]);
$requestTotal = (int) $stmt->fetchColumn();

json_response([
    'state' => [
        'is_live' => (int) $state['is_live'],
        'song' => $state['song'],
        'artist' => $state['artist'],
        'duration' => (int) ($state['duration_seconds'] ?? 210),
        'played_at' => $state['played_at'],
        'volume' => (int) $state['volume_level'],
        'vibe' => (int) $state['vibe_level'],
        'glowstick_mode' => $state['glowstick_mode'],
        'message' => $state['message'],
        'request_total' => $requestTotal,
        'updated_at' => $state['updated_at'],
    ],
]);
