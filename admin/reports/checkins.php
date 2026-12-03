<?php

require_once dirname(__DIR__, 2) . '/config/config.php';
require_permission('reports.view');

$pdo = db();
$visible = visible_event_ids();
$dateFrom = trim((string) ($_GET['date_from'] ?? date('Y-m-01')));
$dateTo = trim((string) ($_GET['date_to'] ?? date('Y-m-d')));
$eventId = (int) ($_GET['event'] ?? 0);
$gate = trim((string) ($_GET['gate'] ?? ''));
$validDate = static fn (string $value): bool => (bool) preg_match('/^\d{4}-\d{2}-\d{2}$/', $value);
if (!$validDate($dateFrom)) {
    $dateFrom = date('Y-m-01');
}
if (!$validDate($dateTo)) {
    $dateTo = date('Y-m-d');
}

$where = ['c.checked_in_at BETWEEN ? AND ?'];
$params = [$dateFrom . ' 00:00:00', $dateTo . ' 23:59:59'];

if ($eventId > 0) {
    $where[] = 'c.event_id = ?';
    $params[] = $eventId;
}
if ($gate !== '') {
    $where[] = 'c.gate_name = ?';
    $params[] = $gate;
}
if ($visible !== null) {
    $where[] = 'c.event_id IN (' . ($visible ? implode(',', array_map('intval', $visible)) : '0') . ')';
}

$whereSql = ' WHERE ' . implode(' AND ', $where);

$stmt = $pdo->prepare(
    "SELECT COUNT(*) total, COUNT(DISTINCT c.visitor_id) visitors, COUNT(DISTINCT c.gate_name) gates,
            COUNT(DISTINCT c.event_id) events
     FROM checkins c$whereSql"
);
$stmt->execute($params);
$stats = $stmt->fetch();

$stmt = $pdo->prepare(
    "SELECT DATE(c.checked_in_at) AS day, COUNT(*) AS total
     FROM checkins c $whereSql GROUP BY DATE(c.checked_in_at) ORDER BY day ASC"
);
$stmt->execute($params);
$daily = $stmt->fetchAll();

$stmt = $pdo->prepare(
    "SELECT c.gate_name, COUNT(*) total, COUNT(DISTINCT c.event_id) events
     FROM checkins c $whereSql GROUP BY c.gate_name ORDER BY total DESC"
);
$stmt->execute($params);
$gates = $stmt->fetchAll();

$stmt = $pdo->prepare(
    "SELECT e.id, e.title, e.start_at, COUNT(c.id) total
     FROM checkins c JOIN events e ON e.id = c.event_id
     $whereSql GROUP BY e.id ORDER BY total DESC LIMIT 20"
);
$stmt->execute($params);
$byEvent = $stmt->fetchAll();

$stmt = $pdo->prepare(
    "SELECT c.checked_in_at, c.gate_name, t.ticket_code, t.holder_name, ett.name AS type_name,
            e.title AS event_title, v.name AS visitor_name, u.name AS officer_name
     FROM checkins c
     JOIN tickets t ON t.id = c.ticket_id
     JOIN events e ON e.id = c.event_id
     JOIN visitors v ON v.id = c.visitor_id
     JOIN event_ticket_types ett ON ett.id = t.event_ticket_type_id
     LEFT JOIN users u ON u.id = c.checked_in_by
     $whereSql ORDER BY c.checked_in_at DESC LIMIT 40"
);
$stmt->execute($params);
$recent = $stmt->fetchAll();

$events = [];
foreach ($pdo->query("SELECT id, title FROM events ORDER BY start_at DESC LIMIT 100")->fetchAll() as $event) {
    if ($visible === null || in_array((int) $event['id'], $visible, true)) {
        $events[] = $event;
    }
}

$gateOptions = [];
foreach ($pdo->query("SELECT DISTINCT gate_name FROM checkins WHERE gate_name IS NOT NULL ORDER BY gate_name")->fetchAll() as $row) {
    $gateOptions[] = $row['gate_name'];
}

$chartLabels = array_map(fn ($row) => date('d M', strtotime($row['day'])), $daily);
$chartValues = array_map(fn ($row) => (int) $row['total'], $daily);

$pageTitle = 'Laporan Check-in';
$pageSubtitle = 'Kehadiran pengunjung dan aktivitas gate.';
$active = 'reports/checkins';
require APP_ROOT . '/includes/layouts/admin_header.php';
?>
<div class="mb-5 flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
    <div>
        <p class="section-eyebrow">Laporan</p>
        <h2 class="text-xl font-bold sm:text-2xl">Check-in</h2>
        <p class="mt-0.5 text-xs text-muted">Periode <?= e(format_date($dateFrom)) ?> â€” <?= e(format_date($dateTo)) ?>.</p>
    </div>
    <a href="<?= e(url('admin/transactions/checkins.php')) ?>" class="btn-outline btn-sm self-start"><?= icon('user-check', 'h-4 w-4') ?> Riwayat check-in</a>
</div>

<div class="grid gap-3 sm:grid-cols-2 xl:grid-cols-4">
    <?php foreach ([
        ['user-check', 'Total check-in', number_format((int) $stats['total'], 0, ',', '.'), 'bg-brand-100 text-brand-700'],
        ['users', 'Pengunjung unik', number_format((int) $stats['visitors'], 0, ',', '.'), 'bg-pink/10 text-pink'],
        ['gate', 'Gate aktif', number_format((int) $stats['gates'], 0, ',', '.'), 'bg-amber-100 text-amber-700'],
        ['calendar', 'Event', number_format((int) $stats['events'], 0, ',', '.'), 'bg-emerald-100 text-emerald-700'],
    ] as $stat): ?>
        <div class="stat-card"><span class="stat-icon <?= e($stat[3]) ?>"><?= icon($stat[0], 'h-5 w-5') ?></span><p class="mt-3 text-[10px] font-bold uppercase tracking-[0.14em] text-muted"><?= e($stat[1]) ?></p><p class="mt-0.5 text-xl font-bold"><?= e($stat[2]) ?></p></div>
    <?php endforeach; ?>
</div>

<form method="get" data-ajax-filter class="card mt-4 grid gap-2 p-3 sm:grid-cols-2 lg:grid-cols-6">
    <div><label class="label text-[10px]" for="date_from">Dari</label><input id="date_from" type="date" name="date_from" value="<?= e($dateFrom) ?>" class="input"></div>
    <div><label class="label text-[10px]" for="date_to">Sampai</label><input id="date_to" type="date" name="date_to" value="<?= e($dateTo) ?>" class="input"></div>
    <div><label class="label text-[10px]" for="event">Event</label><select id="event" name="event" class="input"><option value="">Semua</option><?php foreach ($events as $event): ?><option value="<?= (int) $event['id'] ?>" <?= selected($eventId, $event['id']) ?>><?= e($event['title']) ?></option><?php endforeach; ?></select></div>
    <div><label class="label text-[10px]" for="gate">Gate</label><select id="gate" name="gate" class="input"><option value="">Semua</option><?php foreach ($gateOptions as $option): ?><option value="<?= e($option) ?>" <?= selected($gate, $option) ?>><?= e($option) ?></option><?php endforeach; ?></select></div>
    <div class="flex items-end gap-2 lg:col-span-2"><button type="submit" class="btn-primary btn-sm"><?= icon('filter', 'h-4 w-4') ?> Terapkan</button><a href="<?= e(url('admin/reports/checkins.php')) ?>" class="btn-ghost btn-sm">Reset</a></div>
</form>

<div class="mt-4 grid gap-4 xl:grid-cols-[1.2fr_.8fr] xl:items-start">
    <div class="card p-4">
        <div class="flex items-center justify-between"><div><p class="text-sm font-bold">Check-in harian</p><p class="text-[11px] text-muted">Jumlah pengunjung masuk per hari</p></div><?= icon('user-check', 'h-5 w-5 text-brand-500') ?></div>
        <div class="mt-4 h-64"><canvas id="checkinChart"></canvas></div>
    </div>
    <div class="card card-pad">
        <h3 class="text-sm font-bold">Aktivitas gate</h3>
        <div class="mt-3 space-y-2">
            <?php foreach ($gates as $row): ?>
                <div class="flex items-center justify-between rounded-xl border border-line px-3 py-2.5">
                    <div><p class="text-xs font-semibold"><?= e($row['gate_name'] ?: 'Tanpa gate') ?></p><p class="text-[10px] text-muted"><?= (int) $row['events'] ?> event</p></div>
                    <span class="badge bg-brand-50 text-brand-800"><?= number_format((int) $row['total'], 0, ',', '.') ?></span>
                </div>
            <?php endforeach; ?>
            <?php if (!$gates): ?><p class="py-4 text-center text-xs text-muted">Belum ada aktivitas.</p><?php endif; ?>
        </div>
    </div>
</div>

<div class="table-wrap mt-4">
    <div class="border-b border-line/70 bg-brand-50/50 px-4 py-3"><p class="text-sm font-bold">Check-in per event</p><p class="text-[11px] text-muted">20 event teratas</p></div>
    <table class="table min-w-[640px]">
        <thead><tr><th>Event</th><th>Jadwal</th><th>Check-in</th></tr></thead>
        <tbody>
        <?php foreach ($byEvent as $row): ?>
            <tr>
                <td><p class="max-w-[320px] truncate text-xs font-semibold"><?= e($row['title']) ?></p></td>
                <td><span class="text-xs text-muted"><?= e(format_date($row['start_at'])) ?></span></td>
                <td><span class="text-xs font-bold"><?= number_format((int) $row['total'], 0, ',', '.') ?></span></td>
            </tr>
        <?php endforeach; ?>
        <?php if (!$byEvent): ?><tr><td colspan="3" class="px-4 py-10 text-center text-sm text-muted">Belum ada data.</td></tr><?php endif; ?>
        </tbody>
    </table>
</div>

<div class="table-wrap mt-4">
    <div class="border-b border-line/70 bg-brand-50/50 px-4 py-3"><p class="text-sm font-bold">Check-in terbaru</p><p class="text-[11px] text-muted">40 aktivitas terakhir</p></div>
    <table class="table min-w-[900px]">
        <thead><tr><th>Waktu</th><th>Pengunjung</th><th>Tiket</th><th>Event</th><th>Gate</th><th>Petugas</th></tr></thead>
        <tbody>
        <?php foreach ($recent as $row): ?>
            <tr>
                <td><p class="text-xs font-bold"><?= e(date('H:i', strtotime($row['checked_in_at']))) ?></p><p class="text-[10px] text-muted"><?= e(format_date($row['checked_in_at'])) ?></p></td>
                <td><p class="text-xs font-semibold"><?= e($row['visitor_name']) ?></p><p class="text-[10px] text-muted"><?= e($row['holder_name']) ?></p></td>
                <td><p class="font-mono text-[11px] font-bold"><?= e($row['ticket_code']) ?></p><p class="text-[10px] text-muted"><?= e($row['type_name']) ?></p></td>
                <td><p class="max-w-[220px] truncate text-xs"><?= e($row['event_title']) ?></p></td>
                <td><span class="badge bg-brand-50 text-brand-800"><?= e($row['gate_name'] ?: 'Gate') ?></span></td>
                <td><span class="text-[11px] text-muted"><?= e($row['officer_name'] ?: '-') ?></span></td>
            </tr>
        <?php endforeach; ?>
        <?php if (!$recent): ?><tr><td colspan="6" class="px-4 py-10 text-center text-sm text-muted">Belum ada check-in.</td></tr><?php endif; ?>
        </tbody>
    </table>
</div>

<?php
$extraScripts = '<script src="' . e(asset('vendor/chart.umd.min.js')) . '"></script><script>
(function () {
  const el = document.getElementById("checkinChart");
  if (!el || !window.Chart) return;
  new Chart(el, {
    type: "bar",
    data: { labels: ' . json_encode($chartLabels, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP) . ', datasets: [{ label: "Check-in", data: ' . json_encode($chartValues) . ', backgroundColor: "#9B51D0", borderRadius: 8, maxBarThickness: 36 }] },
    options: { responsive: true, maintainAspectRatio: false, plugins: { legend: { display: false } }, scales: { y: { beginAtZero: true, ticks: { precision: 0 } }, x: { grid: { display: false } } } }
  });
})();
</script>';
require APP_ROOT . '/includes/layouts/admin_footer.php';
?>
