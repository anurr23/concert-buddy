<?php

require_once dirname(__DIR__, 2) . '/config/config.php';
require_permission('tickets.manage');

$pdo = db();
$q = trim((string) ($_GET['q'] ?? ''));
$status = (string) ($_GET['status'] ?? '');
$eventId = (int) ($_GET['event'] ?? 0);
$page = max(1, (int) ($_GET['page'] ?? 1));

$where = [];
$params = [];

if ($q !== '') {
    $where[] = '(t.ticket_code LIKE ? OR t.qr_token LIKE ? OR t.holder_name LIKE ? OR o.order_code LIKE ? OR v.name LIKE ?)';
    array_push($params, "%$q%", "%$q%", "%$q%", "%$q%", "%$q%");
}
if (in_array($status, ['pending', 'valid', 'used', 'void', 'refunded'], true)) {
    $where[] = 't.status = ?';
    $params[] = $status;
}
if ($eventId > 0) {
    $where[] = 't.event_id = ?';
    $params[] = $eventId;
}

$whereSql = $where ? ' WHERE ' . implode(' AND ', $where) : '';
$countStmt = $pdo->prepare("SELECT COUNT(*) FROM tickets t JOIN orders o ON o.id = t.order_id JOIN visitors v ON v.id = t.visitor_id$whereSql");
$countStmt->execute($params);
$pager = pagination((int) $countStmt->fetchColumn(), 20, $page);

$stmt = $pdo->prepare(
    "SELECT t.*, o.order_code, v.name AS visitor_name, v.phone AS visitor_phone,
            e.title AS event_title, e.start_at, e.slug AS event_slug,
            ett.name AS type_name, tc.name AS category_name, tc.color,
            s.row_label, s.seat_number, z.name AS zone_name,
            ck.checked_in_at, ck.gate_name
     FROM tickets t
     JOIN orders o ON o.id = t.order_id
     JOIN visitors v ON v.id = t.visitor_id
     JOIN events e ON e.id = t.event_id
     JOIN event_ticket_types ett ON ett.id = t.event_ticket_type_id
     JOIN ticket_categories tc ON tc.id = ett.ticket_category_id
     LEFT JOIN event_seats s ON s.id = t.seat_id
     LEFT JOIN event_map_zones z ON z.id = s.zone_id
     LEFT JOIN checkins ck ON ck.ticket_id = t.id
     $whereSql ORDER BY t.created_at DESC
     LIMIT {$pager['per_page']} OFFSET {$pager['offset']}"
);
$stmt->execute($params);
$tickets = $stmt->fetchAll();

$statsStmt = $pdo->prepare(
    "SELECT COUNT(*) total,
            SUM(t.status = 'valid') valid,
            SUM(t.status = 'used') used,
            SUM(t.status = 'refunded') refunded
     FROM tickets t JOIN orders o ON o.id = t.order_id JOIN visitors v ON v.id = t.visitor_id$whereSql"
);
$statsStmt->execute($params);
$stats = $statsStmt->fetch();

$events = $pdo->query("SELECT id, title FROM events ORDER BY start_at DESC LIMIT 100")->fetchAll();

$pageTitle = 'Tiket & QR';
$pageSubtitle = 'Cari tiket, periksa status, dan tampilkan QR.';
$active = 'transactions/tickets';
require APP_ROOT . '/includes/layouts/admin_header.php';
?>
<div class="mb-5 flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
    <div>
        <p class="section-eyebrow">Transaksi</p>
        <h2 class="text-xl font-bold sm:text-2xl">Tiket & QR</h2>
        <p class="mt-0.5 text-xs text-muted">Setiap tiket memiliki kode dan QR unik yang hanya berlaku satu kali scan.</p>
    </div>
    <div class="flex gap-2">
        <a href="<?= e(url('admin/transactions/scan.php')) ?>" class="btn-outline btn-sm"><?= icon('scan', 'h-4 w-4') ?> Scan gate</a>
        <a href="<?= e(url('admin/transactions/checkins.php')) ?>" class="btn-primary btn-sm"><?= icon('user-check', 'h-4 w-4') ?> Check-in</a>
    </div>
</div>

<div class="grid gap-3 sm:grid-cols-2 xl:grid-cols-4">
    <?php foreach ([
        ['ticket', 'Total tiket', (int) $stats['total'], 'bg-brand-100 text-brand-700'],
        ['check-circle', 'Valid', (int) $stats['valid'], 'bg-emerald-100 text-emerald-700'],
        ['user-check', 'Terpakai', (int) $stats['used'], 'bg-purple-100 text-purple-700'],
        ['refund', 'Refund', (int) $stats['refunded'], 'bg-rose-100 text-rose-700'],
    ] as $stat): ?>
        <div class="stat-card"><span class="stat-icon <?= e($stat[3]) ?>"><?= icon($stat[0], 'h-5 w-5') ?></span><p class="mt-3 text-[10px] font-bold uppercase tracking-[0.14em] text-muted"><?= e($stat[1]) ?></p><p class="mt-0.5 text-xl font-bold"><?= number_format($stat[2], 0, ',', '.') ?></p></div>
    <?php endforeach; ?>
</div>

<form method="get" data-ajax-filter class="card mt-4 grid gap-2 p-3 sm:grid-cols-2 lg:grid-cols-5">
    <div class="relative lg:col-span-2">
        <span class="pointer-events-none absolute left-3 top-1/2 -translate-y-1/2 text-muted"><?= icon('search', 'h-4 w-4') ?></span>
        <input type="search" name="q" value="<?= e($q) ?>" class="input pl-9" placeholder="Kode tiket, QR, order, nama...">
    </div>
    <select name="event" class="input">
        <option value="">Semua event</option>
        <?php foreach ($events as $event): ?><option value="<?= (int) $event['id'] ?>" <?= selected($eventId, $event['id']) ?>><?= e($event['title']) ?></option><?php endforeach; ?>
    </select>
    <select name="status" class="input">
        <option value="">Semua status</option>
        <?php foreach (['valid', 'used', 'refunded', 'void'] as $option): ?><option value="<?= e($option) ?>" <?= selected($status, $option) ?>><?= e(status_label($option)) ?></option><?php endforeach; ?>
    </select>
    <div class="flex gap-2"><button type="submit" class="btn-primary btn-sm"><?= icon('filter', 'h-4 w-4') ?> Filter</button><a href="<?= e(url('admin/transactions/tickets.php')) ?>" class="btn-ghost btn-sm">Reset</a></div>
</form>

<div class="table-wrap mt-4">
    <table class="table min-w-[960px]">
        <thead><tr><th>Tiket</th><th>Pemegang</th><th>Event</th><th>Kursi</th><th>Status</th><th>Check-in</th><th class="text-right">Aksi</th></tr></thead>
        <tbody>
        <?php foreach ($tickets as $ticket): ?>
            <tr>
                <td><p class="font-mono text-xs font-bold tracking-wide"><?= e($ticket['ticket_code']) ?></p><p class="text-[10px] text-muted"><?= e($ticket['order_code']) ?> Â· <?= e(format_datetime($ticket['issued_at'])) ?></p></td>
                <td><p class="text-xs font-semibold"><?= e($ticket['holder_name']) ?></p><p class="text-[10px] text-muted"><?= e($ticket['visitor_phone'] ?: '-') ?></p></td>
                <td><p class="max-w-[220px] truncate text-xs"><?= e($ticket['event_title']) ?></p><p class="text-[10px] text-muted"><?= e($ticket['type_name']) ?> Â· <?= e(format_date($ticket['start_at'])) ?></p></td>
                <td><span class="text-[11px]"><?= $ticket['seat_number'] ? e(($ticket['zone_name'] ? $ticket['zone_name'] . ' ' : '') . $ticket['row_label'] . '-' . $ticket['seat_number']) : '<span class="text-muted">General</span>' ?></span></td>
                <td><?= status_badge($ticket['status']) ?></td>
                <td><p class="text-[10px] text-muted"><?= $ticket['checked_in_at'] ? e(format_datetime($ticket['checked_in_at'])) : '-' ?></p><?php if ($ticket['gate_name']): ?><p class="text-[9px] text-muted"><?= e($ticket['gate_name']) ?></p><?php endif; ?></td>
                <td><div class="flex items-center justify-end gap-1">
                    <button type="button" class="btn-icon inline-flex items-center justify-center rounded-lg text-brand-700 hover:bg-brand-50" data-modal-open="ticket-<?= (int) $ticket['id'] ?>" title="Lihat QR"><?= icon('qr', 'h-4 w-4') ?></button>
                    <a href="<?= e(url('admin/transactions/order.php?id=' . (int) $ticket['order_id'])) ?>" class="btn-icon inline-flex items-center justify-center rounded-lg text-brand-700 hover:bg-brand-50" title="Order"><?= icon('receipt', 'h-4 w-4') ?></a>
                </div></td>
            </tr>
        <?php endforeach; ?>
        <?php if (!$tickets): ?><tr><td colspan="7" class="px-4 py-12 text-center text-sm text-muted">Tidak ada tiket yang cocok.</td></tr><?php endif; ?>
        </tbody>
    </table>
</div>
<?php if ($pager['pages'] > 1): ?><?php $self = 'admin/transactions/tickets.php'; require APP_ROOT . '/includes/partials/pagination.php'; ?><?php endif; ?>

<?php foreach ($tickets as $ticket): ?>
    <div id="ticket-<?= (int) $ticket['id'] ?>" class="modal-backdrop hidden" data-modal aria-hidden="true">
        <div class="modal-panel max-w-sm text-center">
            <div class="flex items-start justify-between">
                <div class="text-left"><h2 class="text-lg font-bold"><?= e($ticket['holder_name']) ?></h2><p class="text-[11px] text-muted"><?= e($ticket['event_title']) ?></p></div>
                <button type="button" class="rounded-lg p-2 text-muted hover:bg-brand-50" data-modal-close><?= icon('x', 'h-5 w-5') ?></button>
            </div>
            <div class="mx-auto mt-4 w-fit rounded-2xl bg-white p-3 shadow-sm ring-1 ring-line">
                <div data-qr="<?= e($ticket['qr_token']) ?>" data-size="200"></div>
            </div>
            <p class="mt-3 font-mono text-sm font-bold tracking-wider"><?= e($ticket['ticket_code']) ?></p>
            <p class="mt-1 text-[10px] text-muted"><?= e($ticket['type_name']) ?> Â· <?= $ticket['seat_number'] ? e($ticket['row_label'] . '-' . $ticket['seat_number']) : 'General admission' ?></p>
            <div class="mt-3 flex items-center justify-center gap-2"><?= status_badge($ticket['status']) ?><span class="badge bg-brand-50 text-brand-800"><?= e($ticket['category_name']) ?></span></div>
            <p class="mt-3 text-[10px] leading-relaxed text-muted">QR hanya berlaku satu kali. Jangan bagikan ke publik.</p>
        </div>
    </div>
<?php endforeach; ?>
<?php require APP_ROOT . '/includes/layouts/admin_footer.php'; ?>
