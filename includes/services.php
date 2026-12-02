<?php

/**
 * Domain services: stock, orders, payments, tickets, refunds, scan, social.
 * Every state change runs inside a transaction with row locks.
 */

function log_activity(string $module, string $action, string $description = '', ?string $entityType = null, ?int $entityId = null): void
{
    try {
        $stmt = db()->prepare(
            'INSERT INTO activity_logs (user_id, module, action, entity_type, entity_id, description, ip_address, created_at)
             VALUES (?, ?, ?, ?, ?, ?, ?, NOW())'
        );
        $stmt->execute([
            current_user()['id'] ?? null,
            $module,
            $action,
            $entityType,
            $entityId,
            $description,
            client_ip(),
        ]);
    } catch (Throwable $e) {
        error_log('activity_log failed: ' . $e->getMessage());
    }
}

function notify(int $userId, string $title, string $message, string $type = 'system', ?string $link = null): void
{
    try {
        $stmt = db()->prepare(
            'INSERT INTO notifications (user_id, title, message, type, link, is_read, created_at)
             VALUES (?, ?, ?, ?, ?, 0, NOW())'
        );
        $stmt->execute([$userId, $title, $message, $type, $link]);
    } catch (Throwable $e) {
        error_log('notify failed: ' . $e->getMessage());
    }
}

function notify_admins(string $title, string $message, string $type = 'system', ?string $link = null): void
{
    try {
        $rows = db()->query(
            "SELECT u.id FROM users u JOIN roles r ON r.id = u.role_id WHERE r.name = 'admin' AND u.status = 'active'"
        )->fetchAll();

        foreach ($rows as $row) {
            notify((int) $row['id'], $title, $message, $type, $link);
        }
    } catch (Throwable $e) {
        error_log('notify_admins failed: ' . $e->getMessage());
    }
}

function setting(string $key, mixed $default = null): mixed
{
    static $cache = null;

    if ($cache === null) {
        $cache = [];
        try {
            foreach (db()->query('SELECT setting_key, setting_value FROM settings')->fetchAll() as $row) {
                $cache[$row['setting_key']] = $row['setting_value'];
            }
        } catch (Throwable) {
        }
    }

    return $cache[$key] ?? $default;
}

function unread_notification_count(int $userId): int
{
    $stmt = db()->prepare('SELECT COUNT(*) FROM notifications WHERE user_id = ? AND is_read = 0');
    $stmt->execute([$userId]);

    return (int) $stmt->fetchColumn();
}

function unread_message_count(int $userId): int
{
    $stmt = db()->prepare('SELECT COUNT(*) FROM messages WHERE receiver_id = ? AND is_read = 0');
    $stmt->execute([$userId]);

    return (int) $stmt->fetchColumn();
}

function user_visitor(array $user): array
{
    $stmt = db()->prepare('SELECT * FROM visitors WHERE user_id = ? LIMIT 1');
    $stmt->execute([(int) $user['id']]);
    $visitor = $stmt->fetch();

    if ($visitor) {
        return $visitor;
    }

    $stmt = db()->prepare(
        'INSERT INTO visitors (user_id, name, email, phone, city, created_at, updated_at)
         VALUES (?, ?, ?, ?, ?, NOW(), NOW())'
    );
    $stmt->execute([(int) $user['id'], $user['name'], $user['email'], $user['phone'], $user['city'] ?? null]);

    $stmt = db()->prepare('SELECT * FROM visitors WHERE id = ?');
    $stmt->execute([(int) db()->lastInsertId()]);

    return $stmt->fetch();
}

function find_or_create_visitor(?int $userId, string $name, string $email, string $phone, ?string $identity = null): int
{
    if ($userId) {
        $user = db()->prepare('SELECT * FROM users WHERE id = ?');
        $user->execute([$userId]);
        $userRow = $user->fetch();

        if ($userRow) {
            $visitor = user_visitor($userRow);
            return (int) $visitor['id'];
        }
    }

    $stmt = db()->prepare('SELECT id FROM visitors WHERE (email = ? AND email <> "") OR (phone = ? AND phone <> "") LIMIT 1');
    $stmt->execute([$email, $phone]);
    $id = $stmt->fetchColumn();

    if ($id) {
        return (int) $id;
    }

    $stmt = db()->prepare(
        'INSERT INTO visitors (user_id, name, email, phone, identity_number, created_at, updated_at)
         VALUES (?, ?, ?, ?, ?, NOW(), NOW())'
    );
    $stmt->execute([$userId, $name, $email, $phone, $identity]);

    return (int) db()->lastInsertId();
}

function ticket_type_available(array $type): int
{
    return max(0, (int) $type['quota'] - (int) $type['reserved_count'] - (int) $type['sold_count']);
}

function validate_promo(string $code, float $subtotal, ?int $eventId = null): array
{
    $code = strtoupper(trim($code));

    if ($code === '') {
        return [null, 0.0];
    }

    $stmt = db()->prepare('SELECT * FROM promos WHERE UPPER(code) = ? LIMIT 1');
    $stmt->execute([$code]);
    $promo = $stmt->fetch();

    if (!$promo) {
        throw new RuntimeException('Kode promo tidak ditemukan.');
    }

    if ($promo['status'] !== 'active') {
        throw new RuntimeException('Kode promo tidak aktif.');
    }

    if ($promo['starts_at'] && strtotime($promo['starts_at']) > time()) {
        throw new RuntimeException('Promo belum berlaku.');
    }

    if ($promo['ends_at'] && strtotime($promo['ends_at']) < time()) {
        throw new RuntimeException('Promo sudah kedaluwarsa.');
    }

    if ((int) $promo['quota'] > 0 && (int) $promo['used_count'] >= (int) $promo['quota']) {
        throw new RuntimeException('Kuota promo sudah habis.');
    }

    if ($promo['event_id'] !== null && $eventId !== null && (int) $promo['event_id'] !== $eventId) {
        throw new RuntimeException('Promo tidak berlaku untuk event ini.');
    }

    if ($subtotal < (float) $promo['min_purchase']) {
        throw new RuntimeException('Minimal pembelian untuk promo ini adalah ' . rupiah($promo['min_purchase']) . '.');
    }

    if ($promo['promo_type'] === 'percent') {
        $discount = $subtotal * ((float) $promo['value'] / 100);
        if ((float) $promo['max_discount'] > 0) {
            $discount = min($discount, (float) $promo['max_discount']);
        }
    } else {
        $discount = (float) $promo['value'];
    }

    $discount = min($discount, $subtotal);

    return [$promo, round($discount, 2)];
}

function sales_window_open(array $event): bool
{
    if (!in_array($event['status'], ['published', 'on_sale', 'ongoing'], true)) {
        return false;
    }

    if ($event['sales_start_at'] && strtotime($event['sales_start_at']) > time()) {
        return false;
    }

    if ($event['sales_end_at'] && strtotime($event['sales_end_at']) < time()) {
        return false;
    }

    return true;
}

/**
 * Create order with stock reservation.
 *
 * @param array{channel:string,items:array<int,int>,user_id?:?int,visitor?:array,promo_code?:string,notes?:string,created_by?:?int} $payload
 */
function create_order(array $payload): array
{
    $channel = $payload['channel'] === 'pos' ? 'pos' : 'online';
    $items = $payload['items'] ?? [];
    $items = array_filter(array_map('intval', $items), fn (int $qty) => $qty > 0);

    if (!$items) {
        throw new RuntimeException('Pilih minimal satu tiket.');
    }

    $pdo = db();
    $pdo->beginTransaction();

    try {
        $subtotal = 0.0;
        $locked = [];
        $eventIds = [];

        foreach ($items as $typeId => $qty) {
            $stmt = $pdo->prepare(
                'SELECT ett.*, e.title AS event_title, e.status AS event_status, e.start_at, e.sales_start_at, e.sales_end_at,
                        e.id AS event_id, tc.name AS category_name
                 FROM event_ticket_types ett
                 JOIN events e ON e.id = ett.event_id
                 JOIN ticket_categories tc ON tc.id = ett.ticket_category_id
                 WHERE ett.id = ? FOR UPDATE'
            );
            $stmt->execute([$typeId]);
            $type = $stmt->fetch();

            if (!$type || $type['status'] !== 'active') {
                throw new RuntimeException('Jenis tiket tidak tersedia.');
            }

            $event = [
                'status' => $type['event_status'],
                'sales_start_at' => $type['sales_start_at'],
                'sales_end_at' => $type['sales_end_at'],
            ];

            if (!sales_window_open($event)) {
                throw new RuntimeException('Penjualan untuk "' . $type['event_title'] . '" sedang ditutup.');
            }

            $max = max(1, (int) $type['max_per_order']);
            if ($qty > $max) {
                throw new RuntimeException('Maksimal ' . $max . ' tiket per transaksi untuk ' . $type['name'] . '.');
            }

            if ($qty > ticket_type_available($type)) {
                throw new RuntimeException('Stok ' . $type['name'] . ' tidak mencukupi. Tersisa ' . ticket_type_available($type) . ' tiket.');
            }

            if ($type['seating_mode'] === 'reserved') {
                $seatStmt = $pdo->prepare("SELECT COUNT(*) FROM event_seats WHERE event_id = ? AND event_ticket_type_id = ? AND status = 'available'");
                $seatStmt->execute([(int) $type['event_id'], $typeId]);
                $seatAvailable = (int) $seatStmt->fetchColumn();

                if ($qty > $seatAvailable) {
                    throw new RuntimeException('Kursi reserved untuk ' . $type['name'] . ' tidak mencukupi. Tersisa ' . $seatAvailable . ' kursi.');
                }
            }

            $line = (float) $type['price'] * $qty;
            $subtotal += $line;
            $eventIds[] = (int) $type['event_id'];
            $locked[$typeId] = ['type' => $type, 'qty' => $qty, 'subtotal' => $line];
        }

        $eventIdForPromo = count(array_unique($eventIds)) === 1 ? $eventIds[0] : null;
        $promo = null;
        $discount = 0.0;

        if (!empty($payload['promo_code'])) {
            [$promo, $discount] = validate_promo((string) $payload['promo_code'], $subtotal, $eventIdForPromo);
        }

        $total = max(0, $subtotal - $discount);

        $visitor = $payload['visitor'] ?? [];
        $visitorId = find_or_create_visitor(
            $payload['user_id'] ?? null,
            (string) ($visitor['name'] ?? 'Guest'),
            (string) ($visitor['email'] ?? ''),
            (string) ($visitor['phone'] ?? ''),
            $visitor['identity_number'] ?? null
        );

        $orderCode = 'ORD-' . date('ymd') . '-' . strtoupper(bin2hex(random_bytes(3)));
        $expiresAt = $channel === 'online' ? date('Y-m-d H:i:s', time() + 1800) : null;

        $stmt = $pdo->prepare(
            'INSERT INTO orders (order_code, visitor_id, user_id, channel, promo_id, subtotal, discount, total, status, expires_at, created_by, notes, created_at, updated_at)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, "pending", ?, ?, ?, NOW(), NOW())'
        );
        $stmt->execute([
            $orderCode,
            $visitorId,
            $payload['user_id'] ?? null,
            $channel,
            $promo['id'] ?? null,
            $subtotal,
            $discount,
            $total,
            $expiresAt,
            $payload['created_by'] ?? null,
            $payload['notes'] ?? null,
        ]);

        $orderId = (int) $pdo->lastInsertId();

        $insertItem = $pdo->prepare(
            'INSERT INTO order_items (order_id, event_ticket_type_id, quantity, unit_price, discount, subtotal, created_at)
             VALUES (?, ?, ?, ?, ?, ?, NOW())'
        );
        $reserve = $pdo->prepare('UPDATE event_ticket_types SET reserved_count = reserved_count + ? WHERE id = ?');

        foreach ($locked as $typeId => $line) {
            $lineDiscount = $subtotal > 0 ? round($discount * ($line['subtotal'] / $subtotal), 2) : 0;
            $insertItem->execute([$orderId, $typeId, $line['qty'], $line['type']['price'], $lineDiscount, $line['subtotal'] - $lineDiscount]);
            $reserve->execute([$line['qty'], $typeId]);
        }

        if ($promo) {
            $pdo->prepare('UPDATE promos SET used_count = used_count + 1 WHERE id = ?')->execute([$promo['id']]);
            $pdo->prepare(
                'INSERT INTO promo_redemptions (promo_id, order_id, visitor_id, amount, created_at) VALUES (?, ?, ?, ?, NOW())'
            )->execute([$promo['id'], $orderId, $visitorId, $discount]);
        }

        if (($payload['user_id'] ?? null) && $channel === 'online') {
            $placeholders = implode(',', array_fill(0, count($locked), '?'));
            $params = array_merge([(int) $payload['user_id']], array_keys($locked));
            $pdo->prepare("DELETE FROM cart_items WHERE user_id = ? AND event_ticket_type_id IN ($placeholders)")->execute($params);
        }

        $pdo->commit();

        log_activity('orders', 'create', 'Order ' . $orderCode . ' dibuat', 'order', $orderId);

        return [
            'id' => $orderId,
            'code' => $orderCode,
            'total' => $total,
            'subtotal' => $subtotal,
            'discount' => $discount,
        ];
    } catch (Throwable $e) {
        $pdo->rollBack();
        throw $e;
    }
}

function order_find(int $orderId): ?array
{
    $stmt = db()->prepare(
        'SELECT o.*, v.name AS visitor_name, v.email AS visitor_email, v.phone AS visitor_phone,
                p.code AS promo_code, u.name AS cashier_name
         FROM orders o
         JOIN visitors v ON v.id = o.visitor_id
         LEFT JOIN promos p ON p.id = o.promo_id
         LEFT JOIN users u ON u.id = o.created_by
         WHERE o.id = ? LIMIT 1'
    );
    $stmt->execute([$orderId]);

    return $stmt->fetch() ?: null;
}

function order_items(int $orderId): array
{
    $stmt = db()->prepare(
        'SELECT oi.*, ett.name, ett.seating_mode, e.title AS event_title, e.start_at, e.slug AS event_slug,
                v.name AS venue_name, v.city, tc.name AS category_name, tc.color
         FROM order_items oi
         JOIN event_ticket_types ett ON ett.id = oi.event_ticket_type_id
         JOIN events e ON e.id = ett.event_id
         JOIN venues v ON v.id = e.venue_id
         JOIN ticket_categories tc ON tc.id = ett.ticket_category_id
         WHERE oi.order_id = ? ORDER BY oi.id'
    );
    $stmt->execute([$orderId]);

    return $stmt->fetchAll();
}

function order_tickets(int $orderId): array
{
    $stmt = db()->prepare(
        'SELECT t.*, ett.name AS type_name, e.title AS event_title, e.start_at, v.name AS venue_name, v.city,
                s.row_label, s.seat_number, z.name AS zone_name
         FROM tickets t
         JOIN event_ticket_types ett ON ett.id = t.event_ticket_type_id
         JOIN events e ON e.id = t.event_id
         JOIN venues v ON v.id = e.venue_id
         LEFT JOIN event_seats s ON s.id = t.seat_id
         LEFT JOIN event_map_zones z ON z.id = s.zone_id
         WHERE t.order_id = ? ORDER BY t.id'
    );
    $stmt->execute([$orderId]);

    return $stmt->fetchAll();
}

function assign_seat(int $eventId, int $ticketTypeId): ?int
{
    $stmt = db()->prepare(
        "SELECT id FROM event_seats
         WHERE event_id = ? AND event_ticket_type_id = ? AND status = 'available'
         ORDER BY row_label, CAST(seat_number AS UNSIGNED) LIMIT 1 FOR UPDATE"
    );
    $stmt->execute([$eventId, $ticketTypeId]);
    $seatId = $stmt->fetchColumn();

    if (!$seatId) {
        return null;
    }

    db()->prepare("UPDATE event_seats SET status = 'sold', held_until = NULL, held_by = NULL WHERE id = ?")->execute([(int) $seatId]);

    return (int) $seatId;
}

function issue_tickets(int $orderId): int
{
    $order = order_find($orderId);

    if (!$order) {
        throw new RuntimeException('Order tidak ditemukan.');
    }

    $items = order_items($orderId);
    $insert = db()->prepare(
        'INSERT INTO tickets (order_id, order_item_id, event_id, event_ticket_type_id, visitor_id, seat_id, ticket_code, qr_token, holder_name, status, issued_at, created_at)
         VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, "valid", NOW(), NOW())'
    );

    $issued = 0;

    foreach ($items as $item) {
        $stmt = db()->prepare('SELECT event_id, seating_mode FROM event_ticket_types WHERE id = ?');
        $stmt->execute([(int) $item['event_ticket_type_id']]);
        $type = $stmt->fetch();

        for ($i = 0; $i < (int) $item['quantity']; $i++) {
            $code = 'CB-' . strtoupper(substr(bin2hex(random_bytes(4)), 0, 8));
            $token = bin2hex(random_bytes(16));
            $seatId = ($type && $type['seating_mode'] === 'reserved') ? assign_seat((int) $type['event_id'], (int) $item['event_ticket_type_id']) : null;

            if ($type && $type['seating_mode'] === 'reserved' && $seatId === null) {
                throw new RuntimeException('Kursi reserved untuk tipe tiket ini sudah habis. Pembayaran tidak dapat diselesaikan.');
            }

            $insert->execute([
                $orderId,
                (int) $item['id'],
                (int) ($type['event_id'] ?? 0),
                (int) $item['event_ticket_type_id'],
                (int) $order['visitor_id'],
                $seatId,
                $code,
                $token,
                $order['visitor_name'],
            ]);
            $issued++;
        }
    }

    return $issued;
}

function create_payment(int $orderId, int $methodId, ?string $proofPath = null, ?string $reference = null, ?float $amount = null): int
{
    $order = order_find($orderId);

    if (!$order) {
        throw new RuntimeException('Order tidak ditemukan.');
    }

    if ($order['status'] !== 'pending') {
        throw new RuntimeException('Order ini tidak menunggu pembayaran.');
    }

    $stmt = db()->prepare('SELECT * FROM payment_methods WHERE id = ? AND status = "active"');
    $stmt->execute([$methodId]);
    $method = $stmt->fetch();

    if (!$method) {
        throw new RuntimeException('Metode pembayaran tidak tersedia.');
    }

    $stmt = db()->prepare(
        'INSERT INTO payments (order_id, payment_method_id, reference, amount, status, proof_path, paid_at, notes, created_at)
         VALUES (?, ?, ?, ?, ?, ?, ?, ?, NOW())'
    );
    $stmt->execute([
        $orderId,
        $methodId,
        $reference ?: 'PAY-' . date('ymd') . '-' . strtoupper(bin2hex(random_bytes(3))),
        $amount ?? $order['total'],
        'pending',
        $proofPath,
        $proofPath ? date('Y-m-d H:i:s') : null,
        null,
    ]);

    $paymentId = (int) db()->lastInsertId();

    if ($order['channel'] === 'pos' && $method['method_type'] === 'cash') {
        mark_order_paid($orderId, $paymentId, (int) current_user()['id'], 'Tunai diterima kasir');
    }

    log_activity('payments', 'create', 'Pembayaran dibuat untuk ' . $order['order_code'], 'payment', $paymentId);

    return $paymentId;
}

function mark_order_paid(int $orderId, ?int $paymentId = null, ?int $verifiedBy = null, ?string $note = null): void
{
    $pdo = db();
    $pdo->beginTransaction();

    try {
        $stmt = $pdo->prepare('SELECT * FROM orders WHERE id = ? FOR UPDATE');
        $stmt->execute([$orderId]);
        $order = $stmt->fetch();

        if (!$order) {
            throw new RuntimeException('Order tidak ditemukan.');
        }

        if ($order['status'] === 'paid') {
            $pdo->commit();
            return;
        }

        if (!in_array($order['status'], ['pending'], true)) {
            throw new RuntimeException('Order berstatus ' . status_label($order['status']) . ' dan tidak dapat dibayar.');
        }

        if ($paymentId) {
            $pdo->prepare(
                'UPDATE payments SET status = "success", verified_by = ?, verified_at = NOW(), paid_at = COALESCE(paid_at, NOW()), notes = ? WHERE id = ? AND order_id = ?'
            )->execute([$verifiedBy, $note, $paymentId, $orderId]);
        } else {
            $pdo->prepare('UPDATE payments SET status = "success", verified_by = ?, verified_at = NOW() WHERE order_id = ? AND status = "pending"')
                ->execute([$verifiedBy, $orderId]);
        }

        $pdo->prepare('UPDATE orders SET status = "paid", paid_at = NOW(), updated_at = NOW() WHERE id = ?')->execute([$orderId]);

        $items = $pdo->prepare('SELECT event_ticket_type_id, quantity FROM order_items WHERE order_id = ?');
        $items->execute([$orderId]);
        $release = $pdo->prepare(
            'UPDATE event_ticket_types SET reserved_count = GREATEST(0, reserved_count - ?), sold_count = sold_count + ? WHERE id = ?'
        );

        foreach ($items->fetchAll() as $item) {
            $release->execute([(int) $item['quantity'], (int) $item['quantity'], (int) $item['event_ticket_type_id']]);
        }

        issue_tickets($orderId);
        $pdo->commit();

        if ($order['user_id']) {
            notify(
                (int) $order['user_id'],
                'Pembayaran berhasil',
                'Order ' . $order['order_code'] . ' sudah lunas. E-tiket kamu siap digunakan.',
                'payment',
                'user/tickets.php'
            );
        }

        log_activity('payments', 'verify', 'Order ' . $order['order_code'] . ' lunas', 'order', $orderId);
    } catch (Throwable $e) {
        $pdo->rollBack();
        throw $e;
    }
}

function pay_order_pos(int $orderId, int $methodId): void
{
    $order = order_find($orderId);

    if (!$order) {
        throw new RuntimeException('Order tidak ditemukan.');
    }

    if ($order['status'] !== 'pending') {
        throw new RuntimeException('Order tidak dapat dibayar.');
    }

    $stmt = db()->prepare('SELECT * FROM payment_methods WHERE id = ? AND status = "active"');
    $stmt->execute([$methodId]);
    $method = $stmt->fetch();

    if (!$method) {
        throw new RuntimeException('Metode pembayaran tidak tersedia.');
    }

    $stmt = db()->prepare(
        'INSERT INTO payments (order_id, payment_method_id, reference, amount, status, paid_at, verified_by, verified_at, notes, created_at)
         VALUES (?, ?, ?, ?, "pending", NULL, NULL, NULL, ?, NOW())'
    );
    $stmt->execute([
        $orderId,
        $methodId,
        'POS-' . date('ymd') . '-' . strtoupper(bin2hex(random_bytes(3))),
        $order['total'],
        'Pembayaran POS oleh ' . (current_user()['name'] ?? 'kasir'),
    ]);

    mark_order_paid($orderId, (int) db()->lastInsertId(), current_user()['id'] ?? null, 'Pembayaran POS');
}

function cancel_order(int $orderId, string $reason, ?int $byUserId = null): void
{
    $pdo = db();
    $pdo->beginTransaction();

    try {
        $stmt = $pdo->prepare('SELECT * FROM orders WHERE id = ? FOR UPDATE');
        $stmt->execute([$orderId]);
        $order = $stmt->fetch();

        if (!$order || $order['status'] !== 'pending') {
            throw new RuntimeException('Hanya order menunggu yang bisa dibatalkan.');
        }

        $items = $pdo->prepare('SELECT event_ticket_type_id, quantity FROM order_items WHERE order_id = ?');
        $items->execute([$orderId]);
        $release = $pdo->prepare('UPDATE event_ticket_types SET reserved_count = GREATEST(0, reserved_count - ?) WHERE id = ?');

        foreach ($items->fetchAll() as $item) {
            $release->execute([(int) $item['quantity'], (int) $item['event_ticket_type_id']]);
        }

        if ($order['promo_id']) {
            $pdo->prepare('UPDATE promos SET used_count = GREATEST(0, used_count - 1) WHERE id = ?')->execute([(int) $order['promo_id']]);
        }

        $pdo->prepare('UPDATE orders SET status = "cancelled", notes = CONCAT(COALESCE(notes, ""), "\n[Cancel] ", ?), updated_at = NOW() WHERE id = ?')
            ->execute([$reason, $orderId]);
        $pdo->prepare('UPDATE payments SET status = "failed", notes = ? WHERE order_id = ? AND status = "pending"')
            ->execute([$reason, $orderId]);

        $pdo->commit();

        if ($order['user_id']) {
            notify((int) $order['user_id'], 'Order dibatalkan', 'Order ' . $order['order_code'] . ' dibatalkan. ' . $reason, 'order', 'user/orders.php');
        }

        log_activity('orders', 'cancel', 'Order ' . $order['order_code'] . ' dibatalkan: ' . $reason, 'order', $orderId);
    } catch (Throwable $e) {
        $pdo->rollBack();
        throw $e;
    }
}

function expire_pending_orders(): int
{
    try {
        $stmt = db()->query(
            "SELECT id FROM orders WHERE status = 'pending' AND channel = 'online' AND expires_at IS NOT NULL AND expires_at < NOW() LIMIT 50"
        );
        $ids = array_column($stmt->fetchAll(), 'id');
        $count = 0;

        foreach ($ids as $id) {
            try {
                cancel_order((int) $id, 'Order kedaluwarsa otomatis');
                $count++;
            } catch (Throwable) {
            }
        }

        return $count;
    } catch (Throwable) {
        return 0;
    }
}

function request_refund(int $orderId, string $reason, int $userId): int
{
    $order = order_find($orderId);

    if (!$order) {
        throw new RuntimeException('Order tidak ditemukan.');
    }

    if ($order['status'] !== 'paid') {
        throw new RuntimeException('Hanya order lunas yang bisa diajukan refund.');
    }

    $stmt = db()->prepare("SELECT COUNT(*) FROM refunds WHERE order_id = ? AND status IN ('requested','approved')");
    $stmt->execute([$orderId]);

    if ((int) $stmt->fetchColumn() > 0) {
        throw new RuntimeException('Sudah ada pengajuan refund untuk order ini.');
    }

    $stmt = db()->prepare(
        'INSERT INTO refunds (order_id, payment_id, refund_code, amount, reason, status, requested_by, created_at)
         VALUES (?, (SELECT id FROM payments WHERE order_id = ? AND status = "success" LIMIT 1), ?, ?, ?, "requested", ?, NOW())'
    );
    $stmt->execute([
        $orderId,
        $orderId,
        'RFD-' . date('ymd') . '-' . strtoupper(bin2hex(random_bytes(3))),
        $order['total'],
        $reason,
        $userId,
    ]);

    $refundId = (int) db()->lastInsertId();
    notify_admins('Pengajuan refund baru', $order['visitor_name'] . ' mengajukan refund untuk ' . $order['order_code'] . '.', 'refund', 'admin/transactions/refunds.php');
    log_activity('refunds', 'request', 'Refund diminta untuk ' . $order['order_code'], 'refund', $refundId);

    return $refundId;
}

function process_refund(int $refundId, int $adminId, bool $approve, string $note = ''): void
{
    $pdo = db();
    $pdo->beginTransaction();

    try {
        $stmt = $pdo->prepare('SELECT * FROM refunds WHERE id = ? FOR UPDATE');
        $stmt->execute([$refundId]);
        $refund = $stmt->fetch();

        if (!$refund) {
            throw new RuntimeException('Refund tidak ditemukan.');
        }

        if (!in_array($refund['status'], ['requested', 'approved'], true)) {
            throw new RuntimeException('Refund sudah diproses.');
        }

        $stmt = $pdo->prepare('SELECT * FROM orders WHERE id = ? FOR UPDATE');
        $stmt->execute([(int) $refund['order_id']]);
        $order = $stmt->fetch();

        if (!$order) {
            throw new RuntimeException('Order tidak ditemukan.');
        }

        if (!$approve) {
            $pdo->prepare('UPDATE refunds SET status = "rejected", approved_by = ?, processed_at = NOW(), reason = CONCAT(reason, "\n[Catatan admin] ", ?) WHERE id = ?')
                ->execute([$adminId, $note, $refundId]);
            $pdo->commit();

            if ($order['user_id']) {
                notify((int) $order['user_id'], 'Refund ditolak', 'Pengajuan refund ' . $order['order_code'] . ' ditolak. ' . $note, 'refund', 'user/orders.php');
            }

            log_activity('refunds', 'reject', 'Refund ditolak untuk ' . $order['order_code'], 'refund', $refundId);
            return;
        }

        if ($order['status'] === 'refunded') {
            throw new RuntimeException('Order sudah direfund.');
        }

        $tickets = $pdo->prepare('SELECT * FROM tickets WHERE order_id = ? FOR UPDATE');
        $tickets->execute([(int) $order['id']]);
        $ticketRows = $tickets->fetchAll();

        if (!$ticketRows) {
            $tickets = $pdo->prepare('SELECT t.* FROM tickets t JOIN order_items oi ON oi.id = t.order_item_id WHERE oi.order_id = ? FOR UPDATE');
            $tickets->execute([(int) $order['id']]);
            $ticketRows = $tickets->fetchAll();
        }

        $qtyByType = [];
        foreach ($ticketRows as $ticket) {
            if (in_array($ticket['status'], ['used'], true)) {
                throw new RuntimeException('Tiket sudah digunakan, refund tidak dapat diproses.');
            }

            $qtyByType[(int) $ticket['event_ticket_type_id']] = ($qtyByType[(int) $ticket['event_ticket_type_id']] ?? 0) + 1;
            $pdo->prepare('UPDATE tickets SET status = "refunded" WHERE id = ?')->execute([(int) $ticket['id']]);

            if ($ticket['seat_id']) {
                $pdo->prepare("UPDATE event_seats SET status = 'available', held_until = NULL, held_by = NULL WHERE id = ?")->execute([(int) $ticket['seat_id']]);
            }
        }

        $restore = $pdo->prepare('UPDATE event_ticket_types SET sold_count = GREATEST(0, sold_count - ?) WHERE id = ?');
        foreach ($qtyByType as $typeId => $qty) {
            $restore->execute([$qty, $typeId]);
        }

        if ($order['promo_id']) {
            $pdo->prepare('UPDATE promos SET used_count = GREATEST(0, used_count - 1) WHERE id = ?')->execute([(int) $order['promo_id']]);
        }

        $pdo->prepare('UPDATE payments SET status = "refunded" WHERE order_id = ? AND status = "success"')->execute([(int) $order['id']]);
        $pdo->prepare('UPDATE orders SET status = "refunded", updated_at = NOW() WHERE id = ?')->execute([(int) $order['id']]);
        $pdo->prepare('UPDATE refunds SET status = "processed", approved_by = ?, processed_at = NOW(), reason = CONCAT(reason, IF(? = "", "", CONCAT("\n[Catatan admin] ", ?))) WHERE id = ?')
            ->execute([$adminId, $note, $note, $refundId]);

        $pdo->commit();

        if ($order['user_id']) {
            notify((int) $order['user_id'], 'Refund disetujui', 'Refund ' . $order['order_code'] . ' sebesar ' . rupiah($refund['amount']) . ' telah diproses.', 'refund', 'user/orders.php');
        }

        log_activity('refunds', 'approve', 'Refund diproses untuk ' . $order['order_code'], 'refund', $refundId);
    } catch (Throwable $e) {
        $pdo->rollBack();
        throw $e;
    }
}

function scan_ticket(string $code, ?int $eventId, string $gate, ?int $userId): array
{
    $code = trim($code);
    $eventId = $eventId ?: null;

    $record = function (array $result) use ($code, $eventId, $gate, $userId): array {
        try {
            db()->prepare(
                'INSERT INTO ticket_scans (ticket_id, scanned_code, event_id, scanned_by, gate_name, result, message, ip_address, scanned_at)
                 VALUES (?, ?, ?, ?, ?, ?, ?, ?, NOW())'
            )->execute([
                $result['ticket']['id'] ?? null,
                $code,
                $eventId,
                $userId,
                $gate,
                $result['status'],
                $result['message'],
                client_ip(),
            ]);
        } catch (Throwable $e) {
            error_log('scan log failed: ' . $e->getMessage());
        }

        return $result;
    };

    $stmt = db()->prepare(
        'SELECT t.*, o.status AS order_status, o.order_code, e.title AS event_title, e.status AS event_status,
                e.start_at, v.name AS visitor_name, v.phone, v.email, ett.name AS type_name, vn.name AS venue_name
         FROM tickets t
         JOIN orders o ON o.id = t.order_id
         JOIN events e ON e.id = t.event_id
         JOIN visitors v ON v.id = t.visitor_id
         JOIN event_ticket_types ett ON ett.id = t.event_ticket_type_id
         JOIN venues vn ON vn.id = e.venue_id
         WHERE t.qr_token = ? OR t.ticket_code = ? LIMIT 1'
    );
    $stmt->execute([$code, $code]);
    $ticket = $stmt->fetch();

    if (!$ticket) {
        return $record(['ok' => false, 'status' => 'invalid', 'message' => 'Tiket tidak ditemukan. QR tidak valid.']);
    }

    if ($eventId && (int) $ticket['event_id'] !== $eventId) {
        return $record(['ok' => false, 'status' => 'wrong_event', 'message' => 'Tiket ini untuk event lain: ' . $ticket['event_title'] . '.', 'ticket' => $ticket]);
    }

    if (in_array($ticket['event_status'], ['cancelled', 'completed'], true)) {
        return $record(['ok' => false, 'status' => 'cancelled', 'message' => 'Event sudah dibatalkan atau selesai.', 'ticket' => $ticket]);
    }

    if ($ticket['order_status'] !== 'paid') {
        return $record(['ok' => false, 'status' => 'unpaid', 'message' => 'Pembayaran order belum lunas.', 'ticket' => $ticket]);
    }

    if ($ticket['status'] === 'used') {
        $stmt = db()->prepare('SELECT checked_in_at, gate_name FROM checkins WHERE ticket_id = ? LIMIT 1');
        $stmt->execute([(int) $ticket['id']]);
        $checkin = $stmt->fetch();
        $message = 'Tiket sudah dipakai' . ($checkin ? ' pada ' . format_datetime($checkin['checked_in_at']) . ' di ' . $checkin['gate_name'] : '') . '.';

        return $record(['ok' => false, 'status' => 'duplicate', 'message' => $message, 'ticket' => $ticket]);
    }

    if ($ticket['status'] !== 'valid') {
        return $record(['ok' => false, 'status' => 'invalid', 'message' => 'Status tiket: ' . status_label($ticket['status']) . '.', 'ticket' => $ticket]);
    }

    $pdo = db();
    $pdo->beginTransaction();

    try {
        $lock = $pdo->prepare('SELECT status FROM tickets WHERE id = ? FOR UPDATE');
        $lock->execute([(int) $ticket['id']]);
        $current = $lock->fetchColumn();

        if ($current !== 'valid') {
            $pdo->rollBack();
            return $record(['ok' => false, 'status' => 'duplicate', 'message' => 'Tiket baru saja dipakai di gate lain.', 'ticket' => $ticket]);
        }

        $pdo->prepare('UPDATE tickets SET status = "used", used_at = NOW() WHERE id = ?')->execute([(int) $ticket['id']]);
        $pdo->prepare(
            'INSERT INTO checkins (ticket_id, event_id, visitor_id, checked_in_by, gate_name, checked_in_at)
             VALUES (?, ?, ?, ?, ?, NOW())'
        )->execute([(int) $ticket['id'], (int) $ticket['event_id'], (int) $ticket['visitor_id'], $userId, $gate]);

        $pdo->commit();
    } catch (Throwable $e) {
        $pdo->rollBack();
        throw $e;
    }

    log_activity('checkins', 'scan', 'Check-in tiket ' . $ticket['ticket_code'], 'ticket', (int) $ticket['id']);

    return $record([
        'ok' => true,
        'status' => 'valid',
        'message' => 'Tiket valid. Selamat datang, ' . $ticket['visitor_name'] . '!',
        'ticket' => $ticket,
    ]);
}

function friendship_status(int $viewerId, int $targetId): ?array
{
    $stmt = db()->prepare(
        'SELECT * FROM friendships
         WHERE (requester_id = ? AND addressee_id = ?) OR (requester_id = ? AND addressee_id = ?)
         LIMIT 1'
    );
    $stmt->execute([$viewerId, $targetId, $targetId, $viewerId]);

    return $stmt->fetch() ?: null;
}

function friend_ids(int $userId): array
{
    $stmt = db()->prepare(
        "SELECT CASE WHEN requester_id = ? THEN addressee_id ELSE requester_id END AS friend_id
         FROM friendships WHERE status = 'accepted' AND (requester_id = ? OR addressee_id = ?)"
    );
    $stmt->execute([$userId, $userId, $userId]);

    return array_map('intval', array_column($stmt->fetchAll(), 'friend_id'));
}

function event_progress(array $type): float
{
    $quota = max(1, (int) $type['quota']);
    $sold = (int) $type['sold_count'];

    return min(100, round($sold / $quota * 100, 1));
}

function event_ticket_types(int $eventId, bool $onlyActive = true): array
{
    $sql = 'SELECT ett.*, tc.name AS category_name, tc.color
            FROM event_ticket_types ett
            JOIN ticket_categories tc ON tc.id = ett.ticket_category_id
            WHERE ett.event_id = ?';

    if ($onlyActive) {
        $sql .= ' AND ett.status = "active"';
    }

    $sql .= ' ORDER BY ett.price ASC';
    $stmt = db()->prepare($sql);
    $stmt->execute([$eventId]);

    return $stmt->fetchAll();
}

function events_query(string $where = '', array $params = [], string $order = 'e.start_at ASC', int $limit = 50): array
{
    $sql = "SELECT e.*, v.name AS venue_name, v.city, MIN(ett.price) AS min_price, MAX(ett.price) AS max_price,
                   COALESCE(SUM(ett.sold_count), 0) AS sold_count, COALESCE(SUM(ett.quota), 0) AS quota,
                   GROUP_CONCAT(DISTINCT a.name ORDER BY ea.is_headliner DESC SEPARATOR ', ') AS artists
            FROM events e
            JOIN venues v ON v.id = e.venue_id
            LEFT JOIN event_ticket_types ett ON ett.event_id = e.id AND ett.status = 'active'
            LEFT JOIN event_artists ea ON ea.event_id = e.id
            LEFT JOIN artists a ON a.id = ea.artist_id";

    if ($where !== '') {
        $sql .= ' WHERE ' . $where;
    }

    $sql .= " GROUP BY e.id ORDER BY $order LIMIT $limit";
    $stmt = db()->prepare($sql);
    $stmt->execute($params);

    return $stmt->fetchAll();
}

function admin_nav(): array
{
    $role = user_role();

    if ($role === 'kasir') {
        return [
            ['label' => 'Kasir', 'items' => [
                ['label' => 'POS Penjualan', 'href' => 'admin/transactions/pos.php', 'icon' => 'shopping-cart', 'match' => 'transactions/pos'],
                ['label' => 'Riwayat Penjualan', 'href' => 'admin/transactions/history.php', 'icon' => 'history', 'match' => 'transactions/history'],
                ['label' => 'Pesanan', 'href' => 'admin/transactions/orders.php', 'icon' => 'receipt', 'match' => 'transactions/orders'],
            ]],
        ];
    }

    if ($role === 'petugas_gate') {
        return [
            ['label' => 'Gate', 'items' => [
                ['label' => 'Scan Tiket', 'href' => 'admin/transactions/scan.php', 'icon' => 'scan', 'match' => 'transactions/scan'],
                ['label' => 'Check-in', 'href' => 'admin/transactions/checkins.php', 'icon' => 'user-check', 'match' => 'transactions/checkins'],
            ]],
        ];
    }

    if ($role === 'operator_event') {
        return [
            ['label' => 'Event Saya', 'items' => [
                ['label' => 'Dashboard', 'href' => 'admin/dashboard.php', 'icon' => 'grid', 'match' => 'admin/dashboard'],
                ['label' => 'Event & Jadwal', 'href' => 'admin/master/events.php', 'icon' => 'calendar', 'match' => 'master/events'],
                ['label' => 'Harga Tiket', 'href' => 'admin/master/prices.php', 'icon' => 'tag', 'match' => 'master/prices'],
                ['label' => 'Live Concert', 'href' => 'admin/transactions/live.php', 'icon' => 'radio', 'match' => 'transactions/live'],
            ]],
            ['label' => 'Laporan', 'items' => [
                ['label' => 'Penjualan Event', 'href' => 'admin/reports/sales.php', 'icon' => 'bar-chart', 'match' => 'reports/sales'],
                ['label' => 'Check-in', 'href' => 'admin/reports/checkins.php', 'icon' => 'user-check', 'match' => 'reports/checkins'],
            ]],
        ];
    }

    return [
        ['label' => 'Utama', 'items' => [
            ['label' => 'Dashboard', 'href' => 'admin/dashboard.php', 'icon' => 'grid', 'match' => 'admin/dashboard'],
            ['label' => 'POS Kasir', 'href' => 'admin/transactions/pos.php', 'icon' => 'shopping-cart', 'match' => 'transactions/pos'],
        ]],
        ['label' => 'Master', 'items' => [
            ['label' => 'Event / Konser', 'href' => 'admin/master/events.php', 'icon' => 'calendar', 'match' => 'master/events'],
            ['label' => 'Artis / Performer', 'href' => 'admin/master/artists.php', 'icon' => 'mic', 'match' => 'master/artists'],
            ['label' => 'Venue / Lokasi', 'href' => 'admin/master/venues.php', 'icon' => 'venue', 'match' => 'master/venues'],
            ['label' => 'Kategori Tiket', 'href' => 'admin/master/categories.php', 'icon' => 'ticket', 'match' => 'master/categories'],
            ['label' => 'Harga Tiket', 'href' => 'admin/master/prices.php', 'icon' => 'tag', 'match' => 'master/prices'],
            ['label' => 'Promo / Diskon', 'href' => 'admin/master/promos.php', 'icon' => 'percent', 'match' => 'master/promos'],
            ['label' => 'Metode Pembayaran', 'href' => 'admin/master/payment-methods.php', 'icon' => 'wallet', 'match' => 'master/payment-methods'],
            ['label' => 'Vendor / Organizer', 'href' => 'admin/master/vendors.php', 'icon' => 'building', 'match' => 'master/vendors'],
            ['label' => 'Data Pengunjung', 'href' => 'admin/master/visitors.php', 'icon' => 'users', 'match' => 'master/visitors'],
            ['label' => 'User & Hak Akses', 'href' => 'admin/master/users.php', 'icon' => 'shield', 'match' => 'master/users'],
        ]],
        ['label' => 'Transaksi', 'items' => [
            ['label' => 'Pemesanan Tiket', 'href' => 'admin/transactions/orders.php', 'icon' => 'receipt', 'match' => 'transactions/orders'],
            ['label' => 'Pembayaran', 'href' => 'admin/transactions/payments.php', 'icon' => 'credit-card', 'match' => 'transactions/payments'],
            ['label' => 'Refund', 'href' => 'admin/transactions/refunds.php', 'icon' => 'refund', 'match' => 'transactions/refunds'],
            ['label' => 'Tiket & QR', 'href' => 'admin/transactions/tickets.php', 'icon' => 'qr', 'match' => 'transactions/tickets'],
            ['label' => 'Scan Tiket', 'href' => 'admin/transactions/scan.php', 'icon' => 'scan', 'match' => 'transactions/scan'],
            ['label' => 'Check-in', 'href' => 'admin/transactions/checkins.php', 'icon' => 'user-check', 'match' => 'transactions/checkins'],
            ['label' => 'Riwayat Transaksi', 'href' => 'admin/transactions/history.php', 'icon' => 'history', 'match' => 'transactions/history'],
            ['label' => 'Live Concert', 'href' => 'admin/transactions/live.php', 'icon' => 'radio', 'match' => 'transactions/live'],
        ]],
        ['label' => 'Laporan', 'items' => [
            ['label' => 'Penjualan Tiket', 'href' => 'admin/reports/sales.php', 'icon' => 'bar-chart', 'match' => 'reports/sales'],
            ['label' => 'Pendapatan', 'href' => 'admin/reports/revenue.php', 'icon' => 'dollar', 'match' => 'reports/revenue'],
            ['label' => 'Tiket per Kategori', 'href' => 'admin/reports/category.php', 'icon' => 'ticket', 'match' => 'reports/category'],
            ['label' => 'Tiket per Event', 'href' => 'admin/reports/event.php', 'icon' => 'calendar', 'match' => 'reports/event'],
            ['label' => 'Pembayaran', 'href' => 'admin/reports/payments.php', 'icon' => 'credit-card', 'match' => 'reports/payments'],
            ['label' => 'Refund', 'href' => 'admin/reports/refunds.php', 'icon' => 'refund', 'match' => 'reports/refunds'],
            ['label' => 'Check-in', 'href' => 'admin/reports/checkins.php', 'icon' => 'user-check', 'match' => 'reports/checkins'],
            ['label' => 'Tiket Belum Dipakai', 'href' => 'admin/reports/unused-tickets.php', 'icon' => 'qr', 'match' => 'reports/unused'],
            ['label' => 'Aktivitas User', 'href' => 'admin/reports/activity.php', 'icon' => 'activity', 'match' => 'reports/activity'],
        ]],
        ['label' => 'Sistem', 'items' => [
            ['label' => 'Pengaturan', 'href' => 'admin/settings.php', 'icon' => 'settings', 'match' => 'admin/settings'],
        ]],
    ];
}
