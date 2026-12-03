<?php

require_once dirname(__DIR__, 2) . '/config/config.php';
require_permission('orders.view');

$pdo = db();
$q = trim((string) ($_GET['q'] ?? ''));
$status = (string) ($_GET['status'] ?? '');
$channel = (string) ($_GET['channel'] ?? '');
$eventId = (int) ($_GET['event'] ?? 0);
$visitorId = (int) ($_GET['visitor'] ?? 0);
$dateFrom = trim((string) ($_GET['date_from'] ?? ''));
$dateTo = trim((string) ($_GET['date_to'] ?? ''));
$page = max(1, (int) ($_GET['page'] ?? 1));

$where = [];
$params = [];

if ($q !== '') {
    $where[] = '(o.order_code LIKE ? OR v.name LIKE ? OR v.phone LIKE ? OR v.email LIKE ?)';
    array_push($params, "%$q%", "%$q%", "%$q%", "%$q%");
}
if (in_array($status, ['pending', 'paid', 'cancelled', 'expired', 'refunded'], true)) {
    $where[] = 'o.status = ?';
    $params[] = $status;
}
if (in_array($channel, ['online', 'pos'], true)) {
    $where[] = 'o.channel = ?';
    $params[] = $channel;
}
if ($eventId > 0) {
    $where[] = 'EXISTS (SELECT 1 FROM order_items oi2 JOIN event_ticket_types ett2 ON ett2.id = oi2.event_ticket_type_id WHERE oi2.order_id = o.id AND ett2.event_id = ?)';
    $params[] = $eventId;
}
if ($visitorId > 0) {
    $where[] = 'o.visitor_id = ?';
    $params[] = $visitorId;
}
if ($dateFrom !== '') {
    $where[] = 'o.created_at >= ?';
    $params[] = $dateFrom . ' 00:00:00';
}
if ($dateTo !== '') {
    $where[] = 'o.created_at <= ?';
    $params[] = $dateTo . ' 23:59:59';
}

$whereSql = $where ? ' WHERE ' . implode(' AND ', $where) : '';
$countStmt = $pdo->prepare("SELECT COUNT(*) FROM orders o JOIN visitors v ON v.id = o.visitor_id$whereSql");
$countStmt->execute($params);
$pager = pagination((int) $countStmt->fetchColumn(), 20, $page);

$stmt = $pdo->prepare(
    "SELECT o.*, v.name AS visitor_name, v.phone AS visitor_phone, v.email AS visitor_email,
            (SELECT COUNT(*) FROM order_items oi WHERE oi.order_id = o.id) AS item_count,
            (SELECT COALESCE(SUM(oi.quantity), 0) FROM order_items oi WHERE oi.order_id = o.id) AS ticket_count,
            (SELECT COUNT(*) FROM tickets t WHERE t.order_id = o.id) AS issued_count,
            (SELECT GROUP_CONCAT(DISTINCT e.title SEPARATOR ' Â· ') FROM order_items oi JOIN event_ticket_types ett ON ett.id = oi.event_ticket_type_id JOIN events e ON e.id = ett.event_id WHERE oi.order_id = o.id) AS event_titles,
            (SELECT COUNT(*) FROM payments p WHERE p.order_id = o.id AND p.status = 'pending') AS pending_payments
     FROM orders o JOIN visitors v ON v.id = o.visitor_id
     $whereSql ORDER BY o.created_at DESC
     LIMIT {$pager['per_page']} OFFSET {$pager['offset']}"
);
$stmt->execute($params);
$orders = $stmt->fetchAll();

$statsStmt = $pdo->prepare(
    "SELECT
        COUNT(*) AS total_orders,
        SUM(o.status = 'paid') AS paid_orders,
        SUM(o.status = 'pending') AS pending_orders,
        COALESCE(SUM(CASE WHEN o.status = 'paid' THEN o.total ELSE 0 END), 0) AS paid_total
     FROM orders o JOIN visitors v ON v.id = o.visitor_id$whereSql"
);
$statsStmt->execute($params);
$stats = $statsStmt->fetch();

$events = $pdo->query("SELECT id, title FROM events ORDER BY start_at DESC LIMIT 100")->fetchAll();

$pageTitle = 'Pesanan';
$pageSubtitle = 'Semua transaksi online dan POS.';
$active = 'transactions/orders';
require APP_ROOT . '/includes/layouts/admin_header.php';
?>
<div class="mb-5 flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
    <div>
        <p class="section-eyebrow">Transaksi</p>
        <h2 class="text-xl font-bold sm:text-2xl">Pesanan</h2>
        <p class="mt-0.5 text-xs text-muted">Cari, filter, dan periksa detail pesanan tiket.</p>
    </div>
    <div class="flex flex-wrap items-center gap-2">
        <a href="<?= e(url('admin/transactions/history.php')) ?>" class="btn-outline btn-sm"><?= icon('history', 'h-4 w-4') ?> Riwayat</a>
        <?php if (user_can('pos.use')): ?><a href="<?= e(url('admin/transactions/pos.php')) ?>" class="btn-primary btn-sm"><?= icon('shopping-cart', 'h-4 w-4') ?> POS</a><?php endif; ?>
    </div>
</div>

<div class="grid gap-3 sm:grid-cols-2 xl:grid-cols-4">
    <?php foreach ([
        ['receipt', 'Total pesanan', number_format((int) $stats['total_orders'], 0, ',', '.'), 'bg-brand-100 text-brand-700'],
        ['check-circle', 'Lunas', number_format((int) $stats['paid_orders'], 0, ',', '.'), 'bg-emerald-100 text-emerald-700'],
        ['clock', 'Menunggu', number_format((int) $stats['pending_orders'], 0, ',', '.'), 'bg-amber-100 text-amber-700'],
        ['dollar', 'Nilai lunas', rupiah($stats['paid_total']), 'bg-pink/10 text-pink'],
    ] as $stat): ?>
        <div class="stat-card"><span class="stat-icon <?= e($stat[3]) ?>"><?= icon($stat[0], 'h-5 w-5') ?></span><p class="mt-3 text-[10px] font-bold uppercase tracking-[0.14em] text-muted"><?= e($stat[1]) ?></p><p class="mt-0.5 text-xl font-bold"><?= e($stat[2]) ?></p></div>
    <?php endforeach; ?>
</div>

<form method="get" data-ajax-filter class="card mt-4 grid gap-2 p-3 sm:grid-cols-2 lg:grid-cols-6">
    <div class="relative lg:col-span-2">
        <span class="pointer-events-none absolute left-3 top-1/2 -translate-y-1/2 text-muted"><?= icon('search', 'h-4 w-4') ?></span>
        <input type="search" name="q" value="<?= e($q) ?>" class="input pl-9" placeholder="Kode order, nama, HP, email...">
    </div>
    <select name="status" class="input">
        <option value="">Semua status</option>
        <?php foreach (['pending', 'paid', 'cancelled', 'expired', 'refunded'] as $option): ?><option value="<?= e($option) ?>" <?= selected($status, $option) ?>><?= e(status_label($option)) ?></option><?php endforeach; ?>
    </select>
    <select name="channel" class="input">
        <option value="">Semua channel</option>
        <?php foreach (['online', 'pos'] as $option): ?><option value="<?= e($option) ?>" <?= selected($channel, $option) ?>><?= e(status_label($option)) ?></option><?php endforeach; ?>
    </select>
    <select name="event" class="input">
        <option value="">Semua event</option>
        <?php foreach ($events as $event): ?><option value="<?= (int) $event['id'] ?>" <?= selected($eventId, $event['id']) ?>><?= e($event['title']) ?></option><?php endforeach; ?>
    </select>
    <div class="flex gap-2">
        <input type="date" name="date_from" value="<?= e($dateFrom) ?>" class="input" title="Dari tanggal">
        <input type="date" name="date_to" value="<?= e($dateTo) ?>" class="input" title="Sampai tanggal">
    </div>
    <?php if ($visitorId > 0): ?><input type="hidden" name="visitor" value="<?= $visitorId ?>"><?php endif; ?>
    <div class="flex gap-2 sm:col-span-2 lg:col-span-6">
        <button type="submit" class="btn-primary btn-sm"><?= icon('filter', 'h-4 w-4') ?> Terapkan filter</button>
        <a href="<?= e(url('admin/transactions/orders.php')) ?>" class="btn-ghost btn-sm">Reset</a>
    </div>
</form>

<div class="table-wrap mt-4">
    <table class="table min-w-[900px]">
        <thead><tr><th>Order</th><th>Pemesan</th><th>Event</th><th>Total</th><th>Pembayaran</th><th>Status</th><th class="text-right">Aksi</th></tr></thead>
        <tbody>
        <?php foreach ($orders as $order): ?>
            <tr>
                <td><p class="text-xs font-bold"><?= e($order['order_code']) ?></p><p class="text-[10px] text-muted"><?= e(format_datetime($order['created_at'])) ?> Â· <?= e(status_label($order['channel'])) ?></p></td>
                <td><p class="text-xs font-semibold"><?= e($order['visitor_name']) ?></p><p class="text-[10px] text-muted"><?= e($order['visitor_phone'] ?: $order['visitor_email'] ?: '-') ?></p></td>
                <td><p class="max-w-[220px] truncate text-xs"><?= e($order['event_titles'] ?: '-') ?></p><p class="text-[10px] text-muted"><?= (int) $order['ticket_count'] ?> tiket Â· <?= (int) $order['issued_count'] ?> terbit</p></td>
                <td><p class="text-xs font-bold"><?= rupiah($order['total']) ?></p><?php if ((float) $order['discount'] > 0): ?><p class="text-[10px] text-emerald-600">-<?= rupiah($order['discount']) ?></p><?php endif; ?></td>
                <td>
                    <?php if ((int) $order['pending_payments'] > 0): ?><span class="badge bg-amber-100 text-amber-700">Perlu verifikasi</span>
                    <?php elseif ($order['status'] === 'paid'): ?><span class="badge bg-emerald-100 text-emerald-700">Lunas</span>
                    <?php else: ?><span class="text-[10px] text-muted">-</span><?php endif; ?>
                </td>
                <td><?= status_badge($order['status']) ?></td>
                <td><div class="flex items-center justify-end gap-1">
                    <a href="<?= e(url('admin/transactions/order.php?id=' . (int) $order['id'])) ?>" class="btn-icon inline-flex items-center justify-center rounded-lg text-brand-700 hover:bg-brand-50" title="Detail"><?= icon('eye', 'h-4 w-4') ?></a>
                    <?php if ((int) $order['pending_payments'] > 0 && user_can('payments.verify')): ?><a href="<?= e(url('admin/transactions/payments.php?status=pending&q=' . urlencode($order['order_code']))) ?>" class="btn-icon inline-flex items-center justify-center rounded-lg text-amber-600 hover:bg-amber-50" title="Verifikasi"><?= icon('credit-card', 'h-4 w-4') ?></a><?php endif; ?>
                </div></td>
            </tr>
        <?php endforeach; ?>
        <?php if (!$orders): ?><tr><td colspan="7" class="px-4 py-12 text-center text-sm text-muted">Tidak ada pesanan yang cocok.</td></tr><?php endif; ?>
        </tbody>
    </table>
</div>
<?php if ($pager['pages'] > 1): ?><?php $self = 'admin/transactions/orders.php'; require APP_ROOT . '/includes/partials/pagination.php'; ?><?php endif; ?>
<?php require APP_ROOT . '/includes/layouts/admin_footer.php'; ?>
