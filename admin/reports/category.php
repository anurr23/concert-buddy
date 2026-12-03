<?php

require_once dirname(__DIR__, 2) . '/config/config.php';
require_permission('reports.view');

$pdo = db();
$visible = visible_event_ids();
$dateFrom = trim((string) ($_GET['date_from'] ?? date('Y-m-01')));
$dateTo = trim((string) ($_GET['date_to'] ?? date('Y-m-d')));
$eventId = (int) ($_GET['event'] ?? 0);
$validDate = static fn (string $value): bool => (bool) preg_match('/^\d{4}-\d{2}-\d{2}$/', $value);
if (!$validDate($dateFrom)) {
    $dateFrom = date('Y-m-01');
}
if (!$validDate($dateTo)) {
    $dateTo = date('Y-m-d');
}

$where = ["o.status = 'paid'", 'o.paid_at BETWEEN ? AND ?'];
$params = [$dateFrom . ' 00:00:00', $dateTo . ' 23:59:59'];

if ($eventId > 0) {
    $where[] = 'ett.event_id = ?';
    $params[] = $eventId;
}
if ($visible !== null) {
    $where[] = 'ett.event_id IN (' . ($visible ? implode(',', array_map('intval', $visible)) : '0') . ')';
}

$whereSql = ' WHERE ' . implode(' AND ', $where);

$stmt = $pdo->prepare(
    "SELECT tc.id, tc.name, tc.code, tc.color,
            COALESCE(SUM(oi.quantity), 0) AS qty,
            COALESCE(SUM(oi.subtotal), 0) AS revenue,
            COUNT(DISTINCT o.id) AS orders,
            COUNT(DISTINCT ett.id) AS types
     FROM order_items oi
     JOIN orders o ON o.id = oi.order_id
     JOIN event_ticket_types ett ON ett.id = oi.event_ticket_type_id
     JOIN ticket_categories tc ON tc.id = ett.ticket_category_id
     $whereSql
     GROUP BY tc.id ORDER BY qty DESC"
);
$stmt->execute($params);
$categories = $stmt->fetchAll();

$stmt = $pdo->prepare(
    "SELECT e.title, tc.name AS category_name, tc.color, ett.name AS type_name,
            COALESCE(SUM(oi.quantity), 0) AS qty, COALESCE(SUM(oi.subtotal), 0) AS revenue
     FROM order_items oi
     JOIN orders o ON o.id = oi.order_id
     JOIN event_ticket_types ett ON ett.id = oi.event_ticket_type_id
     JOIN events e ON e.id = ett.event_id
     JOIN ticket_categories tc ON tc.id = ett.ticket_category_id
     $whereSql
     GROUP BY ett.id ORDER BY e.start_at DESC, qty DESC"
);
$stmt->execute($params);
$breakdown = $stmt->fetchAll();

$totalQty = array_sum(array_map(fn ($row) => (int) $row['qty'], $categories));
$totalRevenue = array_sum(array_map(fn ($row) => (float) $row['revenue'], $categories));

$events = [];
foreach ($pdo->query("SELECT id, title FROM events ORDER BY start_at DESC LIMIT 100")->fetchAll() as $event) {
    if ($visible === null || in_array((int) $event['id'], $visible, true)) {
        $events[] = $event;
    }
}

$pageTitle = 'Tiket per Kategori';
$pageSubtitle = 'Distribusi penjualan berdasarkan kategori tiket.';
$active = 'reports/category';
require APP_ROOT . '/includes/layouts/admin_header.php';
?>
<div class="mb-5 flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
    <div>
        <p class="section-eyebrow">Laporan</p>
        <h2 class="text-xl font-bold sm:text-2xl">Tiket per kategori</h2>
        <p class="mt-0.5 text-xs text-muted">Periode <?= e(format_date($dateFrom)) ?> â€” <?= e(format_date($dateTo)) ?>.</p>
    </div>
</div>

<form method="get" data-ajax-filter class="card grid gap-2 p-3 sm:grid-cols-2 lg:grid-cols-6">
    <div><label class="label text-[10px]" for="date_from">Dari</label><input id="date_from" type="date" name="date_from" value="<?= e($dateFrom) ?>" class="input"></div>
    <div><label class="label text-[10px]" for="date_to">Sampai</label><input id="date_to" type="date" name="date_to" value="<?= e($dateTo) ?>" class="input"></div>
    <div class="lg:col-span-2"><label class="label text-[10px]" for="event">Event</label><select id="event" name="event" class="input"><option value="">Semua event</option><?php foreach ($events as $event): ?><option value="<?= (int) $event['id'] ?>" <?= selected($eventId, $event['id']) ?>><?= e($event['title']) ?></option><?php endforeach; ?></select></div>
    <div class="flex items-end gap-2 lg:col-span-2"><button type="submit" class="btn-primary btn-sm"><?= icon('filter', 'h-4 w-4') ?> Terapkan</button><a href="<?= e(url('admin/reports/category.php')) ?>" class="btn-ghost btn-sm">Reset</a></div>
</form>

<div class="mt-4 grid gap-4 xl:grid-cols-[.9fr_1.1fr] xl:items-start">
    <div class="card p-4">
        <div class="flex items-center justify-between"><div><p class="text-sm font-bold">Komposisi tiket</p><p class="text-[11px] text-muted"><?= number_format($totalQty, 0, ',', '.') ?> tiket terjual</p></div><?= icon('ticket', 'h-5 w-5 text-brand-500') ?></div>
        <div class="mt-4 h-64"><canvas id="categoryChart"></canvas></div>
    </div>

    <div class="space-y-2">
        <?php foreach ($categories as $category): ?>
            <?php $percent = $totalQty > 0 ? round((int) $category['qty'] / $totalQty * 100) : 0; ?>
            <div class="card p-4">
                <div class="flex items-center justify-between gap-3">
                    <div class="flex items-center gap-2.5">
                        <span class="h-9 w-1.5 rounded-full" style="background:<?= e($category['color']) ?>"></span>
                        <div><p class="text-sm font-bold"><?= e($category['name']) ?></p><p class="text-[10px] text-muted"><?= e($category['code']) ?> Â· <?= (int) $category['types'] ?> tipe tiket Â· <?= (int) $category['orders'] ?> order</p></div>
                    </div>
                    <div class="text-right"><p class="text-sm font-bold"><?= number_format((int) $category['qty'], 0, ',', '.') ?></p><p class="text-[10px] text-muted"><?= $percent ?>%</p></div>
                </div>
                <div class="progress-track mt-3"><div class="progress-bar" style="width:<?= $percent ?>%;background:<?= e($category['color']) ?>"></div></div>
                <p class="mt-1.5 text-[10px] text-muted">Pendapatan <?= rupiah($category['revenue']) ?></p>
            </div>
        <?php endforeach; ?>
        <?php if (!$categories): ?><div class="empty-state"><p class="text-sm font-bold">Belum ada data</p><p class="mt-1 text-xs text-muted">Tidak ada penjualan pada periode ini.</p></div><?php endif; ?>
    </div>
</div>

<div class="table-wrap mt-4">
    <div class="border-b border-line/70 bg-brand-50/50 px-4 py-3"><p class="text-sm font-bold">Rincian per event</p><p class="text-[11px] text-muted">Semua tipe tiket yang terjual</p></div>
    <table class="table min-w-[760px]">
        <thead><tr><th>Event</th><th>Kategori</th><th>Tipe tiket</th><th>Terjual</th><th>Pendapatan</th></tr></thead>
        <tbody>
        <?php foreach ($breakdown as $row): ?>
            <tr>
                <td><p class="max-w-[240px] truncate text-xs font-semibold"><?= e($row['title']) ?></p></td>
                <td><span class="inline-flex items-center gap-1.5 text-xs"><span class="h-2.5 w-2.5 rounded-full" style="background:<?= e($row['color']) ?>"></span><?= e($row['category_name']) ?></span></td>
                <td><span class="text-xs"><?= e($row['type_name']) ?></span></td>
                <td><span class="text-xs font-bold"><?= number_format((int) $row['qty'], 0, ',', '.') ?></span></td>
                <td><span class="text-xs font-bold"><?= rupiah($row['revenue']) ?></span></td>
            </tr>
        <?php endforeach; ?>
        <?php if (!$breakdown): ?><tr><td colspan="5" class="px-4 py-10 text-center text-sm text-muted">Belum ada data.</td></tr><?php endif; ?>
        </tbody>
        <?php if ($breakdown): ?><tfoot><tr class="bg-brand-50/50 font-bold"><td colspan="3" class="px-4 py-3 text-xs">Total</td><td class="px-4 py-3 text-xs"><?= number_format($totalQty, 0, ',', '.') ?></td><td class="px-4 py-3 text-xs"><?= rupiah($totalRevenue) ?></td></tr></tfoot><?php endif; ?>
    </table>
</div>

<?php
$chartLabels = array_map(fn ($row) => $row['name'], $categories);
$chartValues = array_map(fn ($row) => (int) $row['qty'], $categories);
$chartColors = array_map(fn ($row) => $row['color'], $categories);
$extraScripts = '<script src="' . e(asset('vendor/chart.umd.min.js')) . '"></script><script>
(function () {
  const el = document.getElementById("categoryChart");
  if (!el || !window.Chart) return;
  new Chart(el, {
    type: "doughnut",
    data: { labels: ' . json_encode($chartLabels, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP) . ', datasets: [{ data: ' . json_encode($chartValues) . ', backgroundColor: ' . json_encode($chartColors) . ', borderWidth: 0 }] },
    options: { responsive: true, maintainAspectRatio: false, cutout: "66%", plugins: { legend: { position: "bottom", labels: { boxWidth: 10, font: { size: 10 } } } } }
  });
})();
</script>';
require APP_ROOT . '/includes/layouts/admin_footer.php';
?>
