<?php

require_once dirname(__DIR__, 2) . '/config/config.php';
require_permission('checkins.view');

$pdo = db();
$q = trim((string) ($_GET['q'] ?? ''));
$eventId = (int) ($_GET['event'] ?? 0);
$date = trim((string) ($_GET['date'] ?? ''));
$gate = trim((string) ($_GET['gate'] ?? ''));
$page = max(1, (int) ($_GET['page'] ?? 1));

$where = [];
$params = [];

if ($q !== '') {
    $where[] = '(t.ticket_code LIKE ? OR v.name LIKE ? OR v.phone LIKE ? OR o.order_code LIKE ?)';
    array_push($params, "%$q%", "%$q%", "%$q%", "%$q%");
}
if ($eventId > 0) {
    $where[] = 'c.event_id = ?';
    $params[] = $eventId;
}
if ($date !== '') {
    $where[] = 'DATE(c.checked_in_at) = ?';
    $params[] = $date;
}
if ($gate !== '') {
    $where[] = 'c.gate_name = ?';
    $params[] = $gate;
}

$whereSql = $where ? ' WHERE ' . implode(' AND ', $where) : '';
$countStmt = $pdo->prepare(
    "SELECT COUNT(*) FROM checkins c JOIN tickets t ON t.id = c.ticket_id JOIN visitors v ON v.id = c.visitor_id JOIN orders o ON o.id = t.order_id$whereSql"
);
$countStmt->execute($params);
$pager = pagination((int) $countStmt->fetchColumn(), 25, $page);

$stmt = $pdo->prepare(
    "SELECT c.*, t.ticket_code, t.holder_name, o.order_code, e.title AS event_title, e.start_at,
            v.name AS visitor_name, v.phone AS visitor_phone, u.name AS officer_name,
            ett.name AS type_name
     FROM checkins c
     JOIN tickets t ON t.id = c.ticket_id
     JOIN orders o ON o.id = t.order_id
     JOIN events e ON e.id = c.event_id
     JOIN visitors v ON v.id = c.visitor_id
     JOIN event_ticket_types ett ON ett.id = t.event_ticket_type_id
     LEFT JOIN users u ON u.id = c.checked_in_by
     $whereSql ORDER BY c.checked_in_at DESC
     LIMIT {$pager['per_page']} OFFSET {$pager['offset']}"
);
$stmt->execute($params);
$checkins = $stmt->fetchAll();

$statsStmt = $pdo->prepare(
    "SELECT COUNT(*) total,
            SUM(DATE(c.checked_in_at) = CURDATE()) today,
            COUNT(DISTINCT c.gate_name) gates
     FROM checkins c JOIN tickets t ON t.id = c.ticket_id JOIN visitors v ON v.id = c.visitor_id JOIN orders o ON o.id = t.order_id$whereSql"
);
$statsStmt->execute($params);
$stats = $statsStmt->fetch();

$events = $pdo->query("SELECT id, title FROM events ORDER BY start_at DESC LIMIT 100")->fetchAll();
$gates = $pdo->query("SELECT DISTINCT gate_name FROM checkins WHERE gate_name IS NOT NULL ORDER BY gate_name")->fetchAll();

$pageTitle = 'Check-in';
$pageSubtitle = 'Riwayat pengunjung yang masuk venue.';
$active = 'transactions/checkins';
require APP_ROOT . '/includes/layouts/admin_header.php';
?>
<div class="mb-5 flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
    <div>
        <p class="section-eyebrow">Gate</p>
        <h2 class="text-xl font-bold sm:text-2xl">Check-in</h2>
        <p class="mt-0.5 text-xs text-muted">Audit tiket yang sudah dipindai di gate.</p>
    </div>
    <div class="flex gap-2">
        <a href="<?= e(url('admin/transactions/scan.php')) ?>" class="btn-primary btn-sm"><?= icon('scan', 'h-4 w-4') ?> Scan tiket</a>
        <a href="<?= e(url('admin/reports/checkins.php')) ?>" class="btn-outline btn-sm"><?= icon('bar-chart', 'h-4 w-4') ?> Laporan</a>
    </div>
</div>

<div class="grid gap-3 sm:grid-cols-3">
    <div class="stat-card"><span class="stat-icon bg-brand-100 text-brand-700"><?= icon('user-check', 'h-5 w-5') ?></span><p class="mt-3 text-[10px] font-bold uppercase tracking-[0.14em] text-muted">Total check-in</p><p class="mt-0.5 text-xl font-bold"><?= number_format((int) $stats['total'], 0, ',', '.') ?></p></div>
    <div class="stat-card"><span class="stat-icon bg-emerald-100 text-emerald-700"><?= icon('calendar', 'h-5 w-5') ?></span><p class="mt-3 text-[10px] font-bold uppercase tracking-[0.14em] text-muted">Hari ini</p><p class="mt-0.5 text-xl font-bold"><?= number_format((int) $stats['today'], 0, ',', '.') ?></p></div>
    <div class="stat-card"><span class="stat-icon bg-amber-100 text-amber-700"><?= icon('gate', 'h-5 w-5') ?></span><p class="mt-3 text-[10px] font-bold uppercase tracking-[0.14em] text-muted">Gate aktif</p><p class="mt-0.5 text-xl font-bold"><?= (int) $stats['gates'] ?></p></div>
</div>

<form method="get" data-ajax-filter class="card mt-4 grid gap-2 p-3 sm:grid-cols-2 lg:grid-cols-6">
    <div class="relative lg:col-span-2">
        <span class="pointer-events-none absolute left-3 top-1/2 -translate-y-1/2 text-muted"><?= icon('search', 'h-4 w-4') ?></span>
        <input type="search" name="q" value="<?= e($q) ?>" class="input pl-9" placeholder="Kode tiket, nama, HP, order...">
    </div>
    <select name="event" class="input">
        <option value="">Semua event</option>
        <?php foreach ($events as $event): ?><option value="<?= (int) $event['id'] ?>" <?= selected($eventId, $event['id']) ?>><?= e($event['title']) ?></option><?php endforeach; ?>
    </select>
    <input type="date" name="date" value="<?= e($date) ?>" class="input">
    <select name="gate" class="input">
        <option value="">Semua gate</option>
        <?php foreach ($gates as $gateRow): ?><option value="<?= e($gateRow['gate_name']) ?>" <?= selected($gate, $gateRow['gate_name']) ?>><?= e($gateRow['gate_name']) ?></option><?php endforeach; ?>
    </select>
    <div class="flex gap-2"><button type="submit" class="btn-primary btn-sm"><?= icon('filter', 'h-4 w-4') ?> Filter</button><a href="<?= e(url('admin/transactions/checkins.php')) ?>" class="btn-ghost btn-sm">Reset</a></div>
</form>

<div class="table-wrap mt-4">
    <table class="table min-w-[900px]">
        <thead><tr><th>Waktu</th><th>Pengunjung</th><th>Tiket</th><th>Event</th><th>Gate</th><th>Petugas</th></tr></thead>
        <tbody>
        <?php foreach ($checkins as $checkin): ?>
            <tr>
                <td><p class="text-xs font-bold"><?= e(date('H:i', strtotime($checkin['checked_in_at']))) ?></p><p class="text-[10px] text-muted"><?= e(format_date($checkin['checked_in_at'])) ?></p></td>
                <td><p class="text-xs font-semibold"><?= e($checkin['visitor_name']) ?></p><p class="text-[10px] text-muted"><?= e($checkin['visitor_phone'] ?: '-') ?></p></td>
                <td><p class="font-mono text-[11px] font-bold"><?= e($checkin['ticket_code']) ?></p><p class="text-[10px] text-muted"><?= e($checkin['type_name']) ?></p></td>
                <td><p class="max-w-[220px] truncate text-xs"><?= e($checkin['event_title']) ?></p><p class="text-[10px] text-muted"><?= e(format_date($checkin['start_at'])) ?></p></td>
                <td><span class="badge bg-brand-50 text-brand-800"><?= e($checkin['gate_name'] ?: 'Gate') ?></span></td>
                <td><p class="text-[11px]"><?= e($checkin['officer_name'] ?: '-') ?></p></td>
            </tr>
        <?php endforeach; ?>
        <?php if (!$checkins): ?><tr><td colspan="6" class="px-4 py-12 text-center text-sm text-muted">Belum ada check-in pada filter ini.</td></tr><?php endif; ?>
        </tbody>
    </table>
</div>
<?php if ($pager['pages'] > 1): ?><?php $self = 'admin/transactions/checkins.php'; require APP_ROOT . '/includes/partials/pagination.php'; ?><?php endif; ?>
<?php require APP_ROOT . '/includes/layouts/admin_footer.php'; ?>
