<?php

require_once dirname(__DIR__, 2) . '/config/config.php';
require_permission('reports.view');

$pdo = db();
$visible = visible_event_ids();
$dateFrom = trim((string) ($_GET['date_from'] ?? date('Y-m-01')));
$dateTo = trim((string) ($_GET['date_to'] ?? date('Y-m-d')));
$eventId = (int) ($_GET['event'] ?? 0);
$channel = (string) ($_GET['channel'] ?? '');

$validDate = static fn (string $value): bool => (bool) preg_match('/^\d{4}-\d{2}-\d{2}$/', $value);
if (!$validDate($dateFrom)) {
    $dateFrom = date('Y-m-01');
}
if (!$validDate($dateTo)) {
    $dateTo = date('Y-m-d');
}

$where = ["o.status = 'paid'", 'o.paid_at >= ?', 'o.paid_at <= ?'];
$params = [$dateFrom . ' 00:00:00', $dateTo . ' 23:59:59'];

if ($eventId > 0) {
    $where[] = 'ett.event_id = ?';
    $params[] = $eventId;
}
if (in_array($channel, ['online', 'pos'], true)) {
    $where[] = 'o.channel = ?';
    $params[] = $channel;
}
if ($visible !== null) {
    $where[] = 'ett.event_id IN (' . ($visible ? implode(',', array_map('intval', $visible)) : '0') . ')';
}

$whereSql = ' WHERE ' . implode(' AND ', $where);

$stmt = $pdo->prepare(
    "SELECT e.id AS event_id, e.title, e.start_at, v.name AS venue_name,
            ett.id AS type_id, ett.name AS type_name, ett.price, ett.quota, ett.sold_count,
            tc.name AS category_name, tc.color,
            COALESCE(SUM(oi.quantity), 0) AS qty,
            COALESCE(SUM(oi.subtotal), 0) AS revenue,
            COUNT(DISTINCT o.id) AS orders
     FROM order_items oi
     JOIN orders o ON o.id = oi.order_id
     JOIN event_ticket_types ett ON ett.id = oi.event_ticket_type_id
     JOIN events e ON e.id = ett.event_id
     JOIN venues v ON v.id = e.venue_id
     JOIN ticket_categories tc ON tc.id = ett.ticket_category_id
     $whereSql
     GROUP BY ett.id
     ORDER BY e.start_at DESC, ett.price DESC"
);
$stmt->execute($params);
$rows = $stmt->fetchAll();

$totals = ['qty' => 0, 'revenue' => 0, 'orders' => 0, 'types' => count($rows)];
$byEvent = [];

foreach ($rows as $row) {
    $totals['qty'] += (int) $row['qty'];
    $totals['revenue'] += (float) $row['revenue'];
    $totals['orders'] += (int) $row['orders'];

    $key = (int) $row['event_id'];
    if (!isset($byEvent[$key])) {
        $byEvent[$key] = [
            'title' => $row['title'],
            'start_at' => $row['start_at'],
            'venue_name' => $row['venue_name'],
            'qty' => 0,
            'revenue' => 0,
            'types' => 0,
        ];
    }

    $byEvent[$key]['qty'] += (int) $row['qty'];
    $byEvent[$key]['revenue'] += (float) $row['revenue'];
    $byEvent[$key]['types']++;
}

$events = [];
foreach ($pdo->query("SELECT id, title FROM events ORDER BY start_at DESC LIMIT 100")->fetchAll() as $event) {
    if ($visible === null || in_array((int) $event['id'], $visible, true)) {
        $events[] = $event;
    }
}

$chartLabels = array_map(fn ($row) => $row['title'], array_values($byEvent));
$chartData = array_map(fn ($row) => round((float) $row['revenue']), array_values($byEvent));

$pageTitle = 'Laporan Penjualan';
$pageSubtitle = 'Rekap tiket terjual dan pendapatan per event.';
$active = 'reports/sales';
require APP_ROOT . '/includes/layouts/admin_header.php';
?>
<div class="mb-5 flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
    <div>
        <p class="section-eyebrow">Laporan</p>
        <h2 class="text-xl font-bold sm:text-2xl">Penjualan tiket</h2>
        <p class="mt-0.5 text-xs text-muted">Periode <?= e(format_date($dateFrom)) ?> â€” <?= e(format_date($dateTo)) ?>.</p>
    </div>
    <a href="<?= e(url('admin/transactions/history.php?' . http_build_query(['date_from' => $dateFrom, 'date_to' => $dateTo, 'channel' => $channel]))) ?>" class="btn-outline btn-sm self-start"><?= icon('history', 'h-4 w-4') ?> Riwayat transaksi</a>
</div>

<div class="grid gap-3 sm:grid-cols-2 xl:grid-cols-4">
    <?php foreach ([
        ['ticket', 'Tiket terjual', number_format($totals['qty'], 0, ',', '.'), 'bg-brand-100 text-brand-700'],
        ['receipt', 'Order lunas', number_format($totals['orders'], 0, ',', '.'), 'bg-pink/10 text-pink'],
        ['tag', 'Tipe tiket', number_format($totals['types'], 0, ',', '.'), 'bg-amber-100 text-amber-700'],
        ['dollar', 'Pendapatan', rupiah($totals['revenue']), 'bg-emerald-100 text-emerald-700'],
    ] as $stat): ?>
        <div class="stat-card"><span class="stat-icon <?= e($stat[3]) ?>"><?= icon($stat[0], 'h-5 w-5') ?></span><p class="mt-3 text-[10px] font-bold uppercase tracking-[0.14em] text-muted"><?= e($stat[1]) ?></p><p class="mt-0.5 text-xl font-bold"><?= e($stat[2]) ?></p></div>
    <?php endforeach; ?>
</div>

<form method="get" data-ajax-filter class="card mt-4 grid gap-2 p-3 sm:grid-cols-2 lg:grid-cols-6">
    <div><label class="label text-[10px]" for="date_from">Dari</label><input id="date_from" type="date" name="date_from" value="<?= e($dateFrom) ?>" class="input"></div>
    <div><label class="label text-[10px]" for="date_to">Sampai</label><input id="date_to" type="date" name="date_to" value="<?= e($dateTo) ?>" class="input"></div>
    <div class="lg:col-span-2"><label class="label text-[10px]" for="event">Event</label><select id="event" name="event" class="input"><option value="">Semua event</option><?php foreach ($events as $event): ?><option value="<?= (int) $event['id'] ?>" <?= selected($eventId, $event['id']) ?>><?= e($event['title']) ?></option><?php endforeach; ?></select></div>
    <div><label class="label text-[10px]" for="channel">Channel</label><select id="channel" name="channel" class="input"><option value="">Semua</option><option value="online" <?= selected($channel, 'online') ?>>Online</option><option value="pos" <?= selected($channel, 'pos') ?>>POS</option></select></div>
    <div class="flex items-end gap-2"><button type="submit" class="btn-primary btn-sm"><?= icon('filter', 'h-4 w-4') ?> Terapkan</button><a href="<?= e(url('admin/reports/sales.php')) ?>" class="btn-ghost btn-sm">Reset</a></div>
</form>

<?php if ($byEvent): ?>
    <div class="card mt-4 p-4">
        <div class="flex items-center justify-between"><div><p class="text-sm font-bold">Pendapatan per event</p><p class="text-[11px] text-muted">Berdasarkan order lunas pada periode</p></div><?= icon('bar-chart', 'h-5 w-5 text-brand-500') ?></div>
        <div class="mt-4 h-64"><canvas id="salesChart"></canvas></div>
    </div>
<?php endif; ?>

<div class="table-wrap mt-4">
    <table class="table min-w-[900px]">
        <thead><tr><th>Event</th><th>Tipe tiket</th><th>Kategori</th><th>Terjual</th><th>Kuota</th><th>Pendapatan</th></tr></thead>
        <tbody>
        <?php foreach ($rows as $row): ?>
            <tr>
                <td><p class="max-w-[220px] truncate text-xs font-bold"><?= e($row['title']) ?></p><p class="text-[10px] text-muted"><?= e(format_date($row['start_at'])) ?> Â· <?= e($row['venue_name']) ?></p></td>
                <td><p class="text-xs font-semibold"><?= e($row['type_name']) ?></p><p class="text-[10px] text-muted"><?= rupiah($row['price']) ?></p></td>
                <td><span class="inline-flex items-center gap-1.5 text-xs"><span class="h-2.5 w-2.5 rounded-full" style="background:<?= e($row['color']) ?>"></span><?= e($row['category_name']) ?></span></td>
                <td><span class="text-xs font-bold"><?= number_format((int) $row['qty'], 0, ',', '.') ?></span></td>
                <td><span class="text-xs"><?= number_format((int) $row['quota'], 0, ',', '.') ?></span></td>
                <td><span class="text-xs font-bold"><?= rupiah($row['revenue']) ?></span></td>
            </tr>
        <?php endforeach; ?>
        <?php if (!$rows): ?><tr><td colspan="6" class="px-4 py-12 text-center text-sm text-muted">Belum ada penjualan pada periode ini.</td></tr><?php endif; ?>
        </tbody>
        <?php if ($rows): ?><tfoot><tr class="bg-brand-50/50 font-bold"><td colspan="3" class="px-4 py-3 text-xs">Total</td><td class="px-4 py-3 text-xs"><?= number_format($totals['qty'], 0, ',', '.') ?></td><td></td><td class="px-4 py-3 text-xs"><?= rupiah($totals['revenue']) ?></td></tr></tfoot><?php endif; ?>
    </table>
</div>

<?php if ($byEvent): ?>
    <?php
    $extraScripts = '<script src="' . e(asset('vendor/chart.umd.min.js')) . '"></script><script>
    (function () {
      const el = document.getElementById("salesChart");
      if (!el || !window.Chart) return;
      new Chart(el, {
        type: "bar",
        data: {
          labels: ' . json_encode($chartLabels, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP) . ',
          datasets: [{ label: "Pendapatan", data: ' . json_encode($chartData) . ', backgroundColor: "#9B51D0", borderRadius: 8, maxBarThickness: 42 }]
        },
        options: { responsive: true, maintainAspectRatio: false, plugins: { legend: { display: false } }, scales: { y: { beginAtZero: true, ticks: { callback: (v) => "Rp " + Number(v).toLocaleString("id-ID") } }, x: { grid: { display: false } } } }
      });
    })();
    </script>';
    require APP_ROOT . '/includes/layouts/admin_footer.php';
    ?>
<?php else: ?>
    <?php require APP_ROOT . '/includes/layouts/admin_footer.php'; ?>
<?php endif; ?>
