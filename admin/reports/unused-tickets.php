<?php

require_once dirname(__DIR__, 2) . '/config/config.php';
require_permission('reports.view');

$pdo = db();
$visible = visible_event_ids();
$eventId = (int) ($_GET['event'] ?? 0);
$q = trim((string) ($_GET['q'] ?? ''));
$dateFrom = trim((string) ($_GET['date_from'] ?? ''));
$dateTo = trim((string) ($_GET['date_to'] ?? ''));
$export = (string) ($_GET['export'] ?? '');
$page = max(1, (int) ($_GET['page'] ?? 1));
$validDate = static fn (string $value): bool => $value === '' || (bool) preg_match('/^\d{4}-\d{2}-\d{2}$/', $value);
if (!$validDate($dateFrom)) {
    $dateFrom = '';
}
if (!$validDate($dateTo)) {
    $dateTo = '';
}

$where = ["t.status = 'valid'", "o.status = 'paid'"];
$params = [];

if ($eventId > 0) {
    $where[] = 't.event_id = ?';
    $params[] = $eventId;
}
if ($q !== '') {
    $where[] = '(t.ticket_code LIKE ? OR t.holder_name LIKE ? OR o.order_code LIKE ? OR v.name LIKE ?)';
    array_push($params, "%$q%", "%$q%", "%$q%", "%$q%");
}
if ($dateFrom !== '') {
    $where[] = 'e.start_at >= ?';
    $params[] = $dateFrom . ' 00:00:00';
}
if ($dateTo !== '') {
    $where[] = 'e.start_at <= ?';
    $params[] = $dateTo . ' 23:59:59';
}
if ($visible !== null) {
    $where[] = 't.event_id IN (' . ($visible ? implode(',', array_map('intval', $visible)) : '0') . ')';
}

$whereSql = ' WHERE ' . implode(' AND ', $where);
$select = "SELECT t.*, o.order_code, v.name AS visitor_name, v.phone AS visitor_phone,
                  e.title AS event_title, e.start_at, e.slug AS event_slug,
                  ett.name AS type_name, ett.price, tc.name AS category_name, tc.color,
                  s.row_label, s.seat_number, z.name AS zone_name
           FROM tickets t
           JOIN orders o ON o.id = t.order_id
           JOIN visitors v ON v.id = t.visitor_id
           JOIN events e ON e.id = t.event_id
           JOIN event_ticket_types ett ON ett.id = t.event_ticket_type_id
           JOIN ticket_categories tc ON tc.id = ett.ticket_category_id
           LEFT JOIN event_seats s ON s.id = t.seat_id
           LEFT JOIN event_map_zones z ON z.id = s.zone_id";

if ($export === 'csv') {
    $stmt = $pdo->prepare("$select $whereSql ORDER BY e.start_at ASC, t.ticket_code ASC");
    $stmt->execute($params);
    $rows = $stmt->fetchAll();

    header('Content-Type: text/csv; charset=UTF-8');
    header('Content-Disposition: attachment; filename="tiket-belum-dipakai-' . date('Ymd-His') . '.csv"');
    $out = fopen('php://output', 'w');
    fwrite($out, "\xEF\xBB\xBF");
    fputcsv($out, ['Kode Tiket', 'Pemegang', 'Order', 'Event', 'Jadwal', 'Tipe', 'Kursi', 'Harga']);
    foreach ($rows as $row) {
        fputcsv($out, [
            $row['ticket_code'],
            $row['holder_name'],
            $row['order_code'],
            $row['event_title'],
            $row['start_at'],
            $row['type_name'],
            $row['seat_number'] ? $row['row_label'] . '-' . $row['seat_number'] : 'General',
            $row['price'],
        ]);
    }
    fclose($out);
    exit;
}

$countStmt = $pdo->prepare("SELECT COUNT(*) FROM tickets t JOIN orders o ON o.id = t.order_id JOIN visitors v ON v.id = t.visitor_id JOIN events e ON e.id = t.event_id$whereSql");
$countStmt->execute($params);
$pager = pagination((int) $countStmt->fetchColumn(), 25, $page);

$stmt = $pdo->prepare("$select $whereSql ORDER BY e.start_at ASC, t.ticket_code ASC LIMIT {$pager['per_page']} OFFSET {$pager['offset']}");
$stmt->execute($params);
$tickets = $stmt->fetchAll();

$statsStmt = $pdo->prepare(
    "SELECT COUNT(*) total, COALESCE(SUM(ett.price), 0) value, COUNT(DISTINCT t.event_id) events
     FROM tickets t JOIN orders o ON o.id = t.order_id JOIN visitors v ON v.id = t.visitor_id
     JOIN events e ON e.id = t.event_id JOIN event_ticket_types ett ON ett.id = t.event_ticket_type_id
     $whereSql"
);
$statsStmt->execute($params);
$stats = $statsStmt->fetch();

$events = [];
foreach ($pdo->query("SELECT id, title FROM events ORDER BY start_at DESC LIMIT 100")->fetchAll() as $event) {
    if ($visible === null || in_array((int) $event['id'], $visible, true)) {
        $events[] = $event;
    }
}

$pageTitle = 'Tiket Belum Dipakai';
$pageSubtitle = 'Daftar tiket valid yang belum check-in.';
$active = 'reports/unused';
require APP_ROOT . '/includes/layouts/admin_header.php';
?>
<div class="mb-5 flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
    <div>
        <p class="section-eyebrow">Laporan</p>
        <h2 class="text-xl font-bold sm:text-2xl">Tiket belum dipakai</h2>
        <p class="mt-0.5 text-xs text-muted">Gunakan untuk audit gate dan follow-up pengunjung.</p>
    </div>
    <a href="<?= e(url('admin/reports/unused-tickets.php?' . http_build_query(array_merge($_GET, ['export' => 'csv'])))) ?>" class="btn-outline btn-sm self-start"><?= icon('download', 'h-4 w-4') ?> Export CSV</a>
</div>

<div class="grid gap-3 sm:grid-cols-3">
    <div class="stat-card"><span class="stat-icon bg-brand-100 text-brand-700"><?= icon('qr', 'h-5 w-5') ?></span><p class="mt-3 text-[10px] font-bold uppercase tracking-[0.14em] text-muted">Tiket valid</p><p class="mt-0.5 text-xl font-bold"><?= number_format((int) $stats['total'], 0, ',', '.') ?></p></div>
    <div class="stat-card"><span class="stat-icon bg-pink/10 text-pink"><?= icon('calendar', 'h-5 w-5') ?></span><p class="mt-3 text-[10px] font-bold uppercase tracking-[0.14em] text-muted">Event</p><p class="mt-0.5 text-xl font-bold"><?= number_format((int) $stats['events'], 0, ',', '.') ?></p></div>
    <div class="stat-card"><span class="stat-icon bg-emerald-100 text-emerald-700"><?= icon('dollar', 'h-5 w-5') ?></span><p class="mt-3 text-[10px] font-bold uppercase tracking-[0.14em] text-muted">Nilai tiket</p><p class="mt-0.5 text-xl font-bold"><?= rupiah($stats['value']) ?></p></div>
</div>

<form method="get" data-ajax-filter class="card mt-4 grid gap-2 p-3 sm:grid-cols-2 lg:grid-cols-6">
    <div class="relative lg:col-span-2">
        <span class="pointer-events-none absolute left-3 top-1/2 -translate-y-1/2 text-muted"><?= icon('search', 'h-4 w-4') ?></span>
        <input type="search" name="q" value="<?= e($q) ?>" class="input pl-9" placeholder="Kode tiket, nama, order...">
    </div>
    <select name="event" class="input"><option value="">Semua event</option><?php foreach ($events as $event): ?><option value="<?= (int) $event['id'] ?>" <?= selected($eventId, $event['id']) ?>><?= e($event['title']) ?></option><?php endforeach; ?></select>
    <input type="date" name="date_from" value="<?= e($dateFrom) ?>" class="input" title="Event dari tanggal">
    <input type="date" name="date_to" value="<?= e($dateTo) ?>" class="input" title="Event sampai tanggal">
    <div class="flex gap-2"><button type="submit" class="btn-primary btn-sm"><?= icon('filter', 'h-4 w-4') ?> Filter</button><a href="<?= e(url('admin/reports/unused-tickets.php')) ?>" class="btn-ghost btn-sm">Reset</a></div>
</form>

<div class="table-wrap mt-4">
    <table class="table min-w-[1000px]">
        <thead><tr><th>Tiket</th><th>Pemegang</th><th>Event</th><th>Tipe</th><th>Kursi</th><th>Harga</th><th class="text-right">Aksi</th></tr></thead>
        <tbody>
        <?php foreach ($tickets as $ticket): ?>
            <tr>
                <td><p class="font-mono text-[11px] font-bold"><?= e($ticket['ticket_code']) ?></p><p class="text-[10px] text-muted"><?= e($ticket['order_code']) ?></p></td>
                <td><p class="text-xs font-semibold"><?= e($ticket['holder_name']) ?></p><p class="text-[10px] text-muted"><?= e($ticket['visitor_phone'] ?: '-') ?></p></td>
                <td><p class="max-w-[220px] truncate text-xs"><?= e($ticket['event_title']) ?></p><p class="text-[10px] text-muted"><?= e(format_date($ticket['start_at'])) ?></p></td>
                <td><p class="text-[11px]"><?= e($ticket['type_name']) ?></p><p class="text-[10px] text-muted"><?= e($ticket['category_name']) ?></p></td>
                <td><span class="text-[11px]"><?= $ticket['seat_number'] ? e(($ticket['zone_name'] ? $ticket['zone_name'] . ' ' : '') . $ticket['row_label'] . '-' . $ticket['seat_number']) : '<span class="text-muted">General</span>' ?></span></td>
                <td><span class="text-xs font-bold"><?= rupiah($ticket['price']) ?></span></td>
                <td><div class="flex items-center justify-end gap-1"><a href="<?= e(url('admin/transactions/tickets.php?q=' . urlencode($ticket['ticket_code']))) ?>" class="btn-icon inline-flex items-center justify-center rounded-lg text-brand-700 hover:bg-brand-50" title="Lihat QR"><?= icon('qr', 'h-4 w-4') ?></a><a href="<?= e(url('admin/transactions/order.php?id=' . (int) $ticket['order_id'])) ?>" class="btn-icon inline-flex items-center justify-center rounded-lg text-brand-700 hover:bg-brand-50" title="Order"><?= icon('receipt', 'h-4 w-4') ?></a></div></td>
            </tr>
        <?php endforeach; ?>
        <?php if (!$tickets): ?><tr><td colspan="7" class="px-4 py-12 text-center text-sm text-muted">Tidak ada tiket valid yang belum dipakai.</td></tr><?php endif; ?>
        </tbody>
    </table>
</div>
<?php if ($pager['pages'] > 1): ?><?php $self = 'admin/reports/unused-tickets.php'; require APP_ROOT . '/includes/partials/pagination.php'; ?><?php endif; ?>
<?php require APP_ROOT . '/includes/layouts/admin_footer.php'; ?>
