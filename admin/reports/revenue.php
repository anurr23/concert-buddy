<?php

require_once dirname(__DIR__, 2) . '/config/config.php';
require_permission('reports.view');

if (user_role() !== 'admin') {
    abort(403, 'Laporan pendapatan hanya dapat diakses admin.');
}

$pdo = db();
$dateFrom = trim((string) ($_GET['date_from'] ?? date('Y-m-01')));
$dateTo = trim((string) ($_GET['date_to'] ?? date('Y-m-d')));
$validDate = static fn (string $value): bool => (bool) preg_match('/^\d{4}-\d{2}-\d{2}$/', $value);
if (!$validDate($dateFrom)) {
    $dateFrom = date('Y-m-01');
}
if (!$validDate($dateTo)) {
    $dateTo = date('Y-m-d');
}

$range = [$dateFrom . ' 00:00:00', $dateTo . ' 23:59:59'];

$stmt = $pdo->prepare(
    "SELECT DATE(o.paid_at) AS day, COUNT(DISTINCT o.id) AS orders,
            COALESCE(SUM(oi.quantity), 0) AS tickets, COALESCE(SUM(oi.subtotal), 0) AS revenue
     FROM orders o JOIN order_items oi ON oi.order_id = o.id
     WHERE o.status = 'paid' AND o.paid_at BETWEEN ? AND ?
     GROUP BY DATE(o.paid_at) ORDER BY day ASC"
);
$stmt->execute($range);
$daily = $stmt->fetchAll();

$stmt = $pdo->prepare(
    "SELECT o.channel, COUNT(DISTINCT o.id) AS orders, COALESCE(SUM(oi.quantity), 0) AS tickets, COALESCE(SUM(oi.subtotal), 0) AS revenue
     FROM orders o JOIN order_items oi ON oi.order_id = o.id
     WHERE o.status = 'paid' AND o.paid_at BETWEEN ? AND ?
     GROUP BY o.channel"
);
$stmt->execute($range);
$channels = ['online' => ['orders' => 0, 'tickets' => 0, 'revenue' => 0], 'pos' => ['orders' => 0, 'tickets' => 0, 'revenue' => 0]];
foreach ($stmt->fetchAll() as $row) {
    $channels[$row['channel']] = ['orders' => (int) $row['orders'], 'tickets' => (int) $row['tickets'], 'revenue' => (float) $row['revenue']];
}

$stmt = $pdo->prepare(
    "SELECT pm.name, pm.method_type, COUNT(DISTINCT p.id) AS payments, COALESCE(SUM(p.amount), 0) AS amount
     FROM payments p JOIN payment_methods pm ON pm.id = p.payment_method_id
     WHERE p.status = 'success' AND p.verified_at BETWEEN ? AND ?
     GROUP BY pm.id ORDER BY amount DESC"
);
$stmt->execute($range);
$methods = $stmt->fetchAll();

$stmt = $pdo->prepare(
    "SELECT e.title, v.name AS venue_name, e.start_at,
            COALESCE(SUM(oi.quantity), 0) AS tickets, COALESCE(SUM(oi.subtotal), 0) AS revenue
     FROM order_items oi
     JOIN orders o ON o.id = oi.order_id
     JOIN event_ticket_types ett ON ett.id = oi.event_ticket_type_id
     JOIN events e ON e.id = ett.event_id
     JOIN venues v ON v.id = e.venue_id
     WHERE o.status = 'paid' AND o.paid_at BETWEEN ? AND ?
     GROUP BY e.id ORDER BY revenue DESC LIMIT 8"
);
$stmt->execute($range);
$topEvents = $stmt->fetchAll();

$stmt = $pdo->prepare("SELECT COALESCE(SUM(amount), 0) FROM refunds WHERE status = 'processed' AND processed_at BETWEEN ? AND ?");
$stmt->execute($range);
$refundTotal = (float) $stmt->fetchColumn();

$totalRevenue = array_sum(array_column($daily, 'revenue'));
$totalOrders = array_sum(array_column($daily, 'orders'));
$totalTickets = array_sum(array_column($daily, 'tickets'));
$avgOrder = $totalOrders > 0 ? $totalRevenue / $totalOrders : 0;

$chartLabels = array_map(fn ($row) => date('d M', strtotime($row['day'])), $daily);
$chartRevenue = array_map(fn ($row) => round((float) $row['revenue']), $daily);

$pageTitle = 'Laporan Pendapatan';
$pageSubtitle = 'Tren pendapatan, channel penjualan, dan metode pembayaran.';
$active = 'reports/revenue';
require APP_ROOT . '/includes/layouts/admin_header.php';
?>
<div class="mb-5 flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
    <div>
        <p class="section-eyebrow">Laporan</p>
        <h2 class="text-xl font-bold sm:text-2xl">Pendapatan</h2>
        <p class="mt-0.5 text-xs text-muted">Periode <?= e(format_date($dateFrom)) ?> â€” <?= e(format_date($dateTo)) ?>.</p>
    </div>
    <a href="<?= e(url('admin/reports/sales.php?' . http_build_query(['date_from' => $dateFrom, 'date_to' => $dateTo]))) ?>" class="btn-outline btn-sm self-start"><?= icon('bar-chart', 'h-4 w-4') ?> Laporan penjualan</a>
</div>

<div class="grid gap-3 sm:grid-cols-2 xl:grid-cols-4">
    <?php foreach ([
        ['dollar', 'Pendapatan bersih', rupiah($totalRevenue), 'bg-emerald-100 text-emerald-700'],
        ['receipt', 'Order lunas', number_format($totalOrders, 0, ',', '.'), 'bg-brand-100 text-brand-700'],
        ['ticket', 'Tiket terjual', number_format($totalTickets, 0, ',', '.'), 'bg-pink/10 text-pink'],
        ['chart', 'Rata-rata order', rupiah($avgOrder), 'bg-amber-100 text-amber-700'],
    ] as $stat): ?>
        <div class="stat-card"><span class="stat-icon <?= e($stat[3]) ?>"><?= icon($stat[0], 'h-5 w-5') ?></span><p class="mt-3 text-[10px] font-bold uppercase tracking-[0.14em] text-muted"><?= e($stat[1]) ?></p><p class="mt-0.5 text-xl font-bold"><?= e($stat[2]) ?></p></div>
    <?php endforeach; ?>
</div>

<form method="get" data-ajax-filter class="card mt-4 grid gap-2 p-3 sm:grid-cols-2 lg:grid-cols-4">
    <div><label class="label text-[10px]" for="date_from">Dari</label><input id="date_from" type="date" name="date_from" value="<?= e($dateFrom) ?>" class="input"></div>
    <div><label class="label text-[10px]" for="date_to">Sampai</label><input id="date_to" type="date" name="date_to" value="<?= e($dateTo) ?>" class="input"></div>
    <div class="flex items-end gap-2 lg:col-span-2"><button type="submit" class="btn-primary btn-sm"><?= icon('filter', 'h-4 w-4') ?> Terapkan</button><a href="<?= e(url('admin/reports/revenue.php')) ?>" class="btn-ghost btn-sm">Reset</a></div>
</form>

<div class="card mt-4 p-4">
    <div class="flex items-center justify-between"><div><p class="text-sm font-bold">Tren pendapatan harian</p><p class="text-[11px] text-muted">Order lunas pada periode</p></div><?= icon('trending-up', 'h-5 w-5 text-brand-500') ?></div>
    <div class="mt-4 h-72"><canvas id="revenueChart"></canvas></div>
</div>

<div class="mt-4 grid gap-4 xl:grid-cols-2">
    <div class="card card-pad">
        <h3 class="text-sm font-bold">Channel penjualan</h3>
        <div class="mt-3 space-y-3">
            <?php foreach (['online' => 'Online', 'pos' => 'POS / venue'] as $key => $label): ?>
                <?php $row = $channels[$key]; $percent = $totalRevenue > 0 ? round($row['revenue'] / $totalRevenue * 100) : 0; ?>
                <div>
                    <div class="flex items-center justify-between text-xs"><span class="font-semibold"><?= e($label) ?></span><span class="font-bold"><?= rupiah($row['revenue']) ?></span></div>
                    <div class="progress-track mt-1.5"><div class="progress-bar" style="width:<?= $percent ?>%"></div></div>
                    <p class="mt-1 text-[10px] text-muted"><?= (int) $row['orders'] ?> order Â· <?= (int) $row['tickets'] ?> tiket Â· <?= $percent ?>%</p>
                </div>
            <?php endforeach; ?>
        </div>
        <div class="mt-4 rounded-xl bg-rose-50 p-3">
            <div class="flex items-center justify-between text-xs"><span class="font-semibold text-rose-900">Refund diproses</span><span class="font-bold text-rose-900"><?= rupiah($refundTotal) ?></span></div>
            <p class="mt-1 text-[10px] text-rose-900/70">Tidak mengurangi nilai pendapatan historis pada tabel di atas.</p>
        </div>
    </div>

    <div class="card card-pad">
        <h3 class="text-sm font-bold">Metode pembayaran</h3>
        <div class="mt-3 space-y-2">
            <?php foreach ($methods as $method): ?>
                <div class="flex items-center justify-between rounded-xl border border-line px-3 py-2.5">
                    <div class="flex items-center gap-2"><span class="flex h-8 w-8 items-center justify-center rounded-lg bg-brand-50 text-brand-700"><?= icon($method['method_type'] === 'cash' ? 'banknote' : 'wallet', 'h-4 w-4') ?></span><div><p class="text-xs font-semibold"><?= e($method['name']) ?></p><p class="text-[10px] text-muted"><?= (int) $method['payments'] ?> pembayaran</p></div></div>
                    <span class="text-xs font-bold"><?= rupiah($method['amount']) ?></span>
                </div>
            <?php endforeach; ?>
            <?php if (!$methods): ?><p class="py-6 text-center text-xs text-muted">Belum ada pembayaran sukses.</p><?php endif; ?>
        </div>
    </div>
</div>

<div class="table-wrap mt-4">
    <div class="border-b border-line/70 bg-brand-50/50 px-4 py-3"><p class="text-sm font-bold">Event paling menghasilkan</p><p class="text-[11px] text-muted">Top 8 berdasarkan pendapatan</p></div>
    <table class="table min-w-[640px]">
        <thead><tr><th>Event</th><th>Venue</th><th>Tiket</th><th>Pendapatan</th></tr></thead>
        <tbody>
        <?php foreach ($topEvents as $event): ?>
            <tr>
                <td><p class="max-w-[280px] truncate text-xs font-bold"><?= e($event['title']) ?></p><p class="text-[10px] text-muted"><?= e(format_date($event['start_at'])) ?></p></td>
                <td><span class="text-xs"><?= e($event['venue_name']) ?></span></td>
                <td><span class="text-xs font-semibold"><?= number_format((int) $event['tickets'], 0, ',', '.') ?></span></td>
                <td><span class="text-xs font-bold"><?= rupiah($event['revenue']) ?></span></td>
            </tr>
        <?php endforeach; ?>
        <?php if (!$topEvents): ?><tr><td colspan="4" class="px-4 py-10 text-center text-sm text-muted">Belum ada data.</td></tr><?php endif; ?>
        </tbody>
    </table>
</div>

<?php
$extraScripts = '<script src="' . e(asset('vendor/chart.umd.min.js')) . '"></script><script>
(function () {
  const el = document.getElementById("revenueChart");
  if (!el || !window.Chart) return;
  new Chart(el, {
    type: "line",
    data: {
      labels: ' . json_encode($chartLabels, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP) . ',
      datasets: [{ label: "Pendapatan", data: ' . json_encode($chartRevenue) . ', borderColor: "#7B3BB5", backgroundColor: "rgba(155,81,208,.16)", fill: true, tension: .35, pointRadius: 3, pointBackgroundColor: "#9B51D0" }]
    },
    options: { responsive: true, maintainAspectRatio: false, plugins: { legend: { display: false } }, scales: { y: { beginAtZero: true, ticks: { callback: (v) => "Rp " + Number(v).toLocaleString("id-ID") } }, x: { grid: { display: false } } } }
  });
})();
</script>';
require APP_ROOT . '/includes/layouts/admin_footer.php';
?>
