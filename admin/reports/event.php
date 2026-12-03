<?php

require_once dirname(__DIR__, 2) . '/config/config.php';
require_permission('reports.view');

$pdo = db();
$visible = visible_event_ids();
$dateFrom = trim((string) ($_GET['date_from'] ?? date('Y-m-01')));
$dateTo = trim((string) ($_GET['date_to'] ?? date('Y-m-d')));
$status = (string) ($_GET['status'] ?? '');
$validDate = static fn (string $value): bool => (bool) preg_match('/^\d{4}-\d{2}-\d{2}$/', $value);
if (!$validDate($dateFrom)) {
    $dateFrom = date('Y-m-01');
}
if (!$validDate($dateTo)) {
    $dateTo = date('Y-m-d');
}

$where = [];
$params = [];

if ($visible !== null) {
    $where[] = 'e.id IN (' . ($visible ? implode(',', array_map('intval', $visible)) : '0') . ')';
}
if (in_array($status, ['draft', 'published', 'on_sale', 'ongoing', 'completed', 'cancelled'], true)) {
    $where[] = 'e.status = ?';
    $params[] = $status;
}

$whereSql = $where ? ' WHERE ' . implode(' AND ', $where) : '';

$stmt = $pdo->prepare(
    "SELECT e.id, e.title, e.start_at, e.status, v.name AS venue_name, v.city,
            COALESCE(SUM(ett.quota), 0) AS quota,
            COALESCE(SUM(ett.sold_count), 0) AS sold,
            COALESCE(SUM(ett.reserved_count), 0) AS reserved,
            COALESCE(SUM(CASE WHEN o.status = 'paid' AND o.paid_at BETWEEN ? AND ? THEN oi.quantity ELSE 0 END), 0) AS period_tickets,
            COALESCE(SUM(CASE WHEN o.status = 'paid' AND o.paid_at BETWEEN ? AND ? THEN oi.subtotal ELSE 0 END), 0) AS period_revenue,
            (SELECT COUNT(*) FROM checkins c WHERE c.event_id = e.id AND c.checked_in_at BETWEEN ? AND ?) AS period_checkins,
            (SELECT COALESCE(SUM(r.amount), 0) FROM refunds r
             WHERE r.status = 'processed' AND r.processed_at BETWEEN ? AND ?
               AND EXISTS (SELECT 1 FROM order_items roi JOIN event_ticket_types rett ON rett.id = roi.event_ticket_type_id
                           WHERE roi.order_id = r.order_id AND rett.event_id = e.id)) AS period_refunds
     FROM events e
     JOIN venues v ON v.id = e.venue_id
     LEFT JOIN event_ticket_types ett ON ett.event_id = e.id
     LEFT JOIN order_items oi ON oi.event_ticket_type_id = ett.id
     LEFT JOIN orders o ON o.id = oi.order_id
     $whereSql
     GROUP BY e.id
     ORDER BY e.start_at DESC"
);
$stmt->execute(array_merge(
    [$dateFrom . ' 00:00:00', $dateTo . ' 23:59:59', $dateFrom . ' 00:00:00', $dateTo . ' 23:59:59', $dateFrom . ' 00:00:00', $dateTo . ' 23:59:59', $dateFrom . ' 00:00:00', $dateTo . ' 23:59:59'],
    $params
));
$events = $stmt->fetchAll();

$totalQuota = array_sum(array_map(fn ($row) => (int) $row['quota'], $events));
$totalSold = array_sum(array_map(fn ($row) => (int) $row['sold'], $events));
$totalPeriodTickets = array_sum(array_map(fn ($row) => (int) $row['period_tickets'], $events));
$totalPeriodRevenue = array_sum(array_map(fn ($row) => (float) $row['period_revenue'], $events));
$totalCheckins = array_sum(array_map(fn ($row) => (int) $row['period_checkins'], $events));

$pageTitle = 'Tiket per Event';
$pageSubtitle = 'Performa penjualan, check-in, dan refund setiap event.';
$active = 'reports/event';
require APP_ROOT . '/includes/layouts/admin_header.php';
?>
<div class="mb-5 flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
    <div>
        <p class="section-eyebrow">Laporan</p>
        <h2 class="text-xl font-bold sm:text-2xl">Tiket per event</h2>
        <p class="mt-0.5 text-xs text-muted">Periode transaksi <?= e(format_date($dateFrom)) ?> â€” <?= e(format_date($dateTo)) ?>.</p>
    </div>
</div>

<div class="grid gap-3 sm:grid-cols-2 xl:grid-cols-4">
    <?php foreach ([
        ['calendar', 'Event', number_format(count($events), 0, ',', '.'), 'bg-brand-100 text-brand-700'],
        ['ticket', 'Terjual (periode)', number_format($totalPeriodTickets, 0, ',', '.'), 'bg-pink/10 text-pink'],
        ['user-check', 'Check-in', number_format($totalCheckins, 0, ',', '.'), 'bg-amber-100 text-amber-700'],
        ['dollar', 'Pendapatan', rupiah($totalPeriodRevenue), 'bg-emerald-100 text-emerald-700'],
    ] as $stat): ?>
        <div class="stat-card"><span class="stat-icon <?= e($stat[3]) ?>"><?= icon($stat[0], 'h-5 w-5') ?></span><p class="mt-3 text-[10px] font-bold uppercase tracking-[0.14em] text-muted"><?= e($stat[1]) ?></p><p class="mt-0.5 text-xl font-bold"><?= e($stat[2]) ?></p></div>
    <?php endforeach; ?>
</div>

<form method="get" data-ajax-filter class="card mt-4 grid gap-2 p-3 sm:grid-cols-2 lg:grid-cols-5">
    <div><label class="label text-[10px]" for="date_from">Dari</label><input id="date_from" type="date" name="date_from" value="<?= e($dateFrom) ?>" class="input"></div>
    <div><label class="label text-[10px]" for="date_to">Sampai</label><input id="date_to" type="date" name="date_to" value="<?= e($dateTo) ?>" class="input"></div>
    <div><label class="label text-[10px]" for="status">Status event</label><select id="status" name="status" class="input"><option value="">Semua</option><?php foreach (['draft', 'published', 'on_sale', 'ongoing', 'completed', 'cancelled'] as $option): ?><option value="<?= e($option) ?>" <?= selected($status, $option) ?>><?= e(status_label($option)) ?></option><?php endforeach; ?></select></div>
    <div class="flex items-end gap-2 lg:col-span-2"><button type="submit" class="btn-primary btn-sm"><?= icon('filter', 'h-4 w-4') ?> Terapkan</button><a href="<?= e(url('admin/reports/event.php')) ?>" class="btn-ghost btn-sm">Reset</a></div>
</form>

<div class="mt-4 space-y-3">
    <?php foreach ($events as $event): ?>
        <?php $soldPercent = (int) $event['quota'] > 0 ? min(100, round((int) $event['sold'] / (int) $event['quota'] * 100)) : 0; ?>
        <div class="card p-4">
            <div class="flex flex-col gap-4 lg:flex-row lg:items-center">
                <div class="min-w-0 flex-1">
                    <div class="flex flex-wrap items-center gap-2">
                        <p class="truncate text-sm font-bold"><?= e($event['title']) ?></p>
                        <?= status_badge($event['status']) ?>
                    </div>
                    <p class="mt-1 text-[11px] text-muted"><?= e(format_datetime($event['start_at'])) ?> Â· <?= e($event['venue_name']) ?>, <?= e($event['city']) ?></p>
                    <div class="mt-3 max-w-sm">
                        <div class="flex items-center justify-between text-[10px]"><span class="font-semibold"><?= number_format((int) $event['sold'], 0, ',', '.') ?> / <?= number_format((int) $event['quota'], 0, ',', '.') ?> tiket</span><span class="text-muted"><?= $soldPercent ?>%</span></div>
                        <div class="progress-track mt-1"><div class="progress-bar" style="width:<?= $soldPercent ?>%"></div></div>
                    </div>
                </div>
                <div class="grid shrink-0 grid-cols-2 gap-x-6 gap-y-2 text-right sm:grid-cols-4 lg:w-[440px]">
                    <div><p class="text-[9px] font-bold uppercase tracking-wide text-muted">Terjual</p><p class="text-sm font-bold"><?= number_format((int) $event['period_tickets'], 0, ',', '.') ?></p></div>
                    <div><p class="text-[9px] font-bold uppercase tracking-wide text-muted">Pendapatan</p><p class="text-sm font-bold"><?= rupiah($event['period_revenue']) ?></p></div>
                    <div><p class="text-[9px] font-bold uppercase tracking-wide text-muted">Check-in</p><p class="text-sm font-bold"><?= number_format((int) $event['period_checkins'], 0, ',', '.') ?></p></div>
                    <div><p class="text-[9px] font-bold uppercase tracking-wide text-muted">Refund</p><p class="text-sm font-bold text-rose-600"><?= rupiah($event['period_refunds']) ?></p></div>
                </div>
                <a href="<?= e(url('admin/reports/sales.php?' . http_build_query(['event' => $event['id'], 'date_from' => $dateFrom, 'date_to' => $dateTo]))) ?>" class="btn-outline btn-sm shrink-0"><?= icon('bar-chart', 'h-4 w-4') ?> Detail</a>
            </div>
        </div>
    <?php endforeach; ?>
    <?php if (!$events): ?><div class="empty-state"><p class="text-sm font-bold">Belum ada event</p><p class="mt-1 text-xs text-muted">Tidak ada event yang cocok dengan filter.</p></div><?php endif; ?>
</div>

<div class="card mt-4 p-4">
    <div class="flex items-center justify-between"><div><p class="text-sm font-bold">Ringkasan kuota</p><p class="text-[11px] text-muted">Total tiket terjual sepanjang waktu</p></div><?= icon('ticket', 'h-5 w-5 text-brand-500') ?></div>
    <div class="mt-3 flex items-end justify-between"><div><p class="text-2xl font-bold"><?= number_format($totalSold, 0, ',', '.') ?></p><p class="text-[11px] text-muted">dari <?= number_format($totalQuota, 0, ',', '.') ?> kuota</p></div><span class="badge bg-brand-100 text-brand-800"><?= $totalQuota > 0 ? round($totalSold / $totalQuota * 100) : 0 ?>%</span></div>
    <div class="progress-track mt-2"><div class="progress-bar" style="width:<?= $totalQuota > 0 ? min(100, round($totalSold / $totalQuota * 100)) : 0 ?>%"></div></div>
</div>

<?php require APP_ROOT . '/includes/layouts/admin_footer.php'; ?>
