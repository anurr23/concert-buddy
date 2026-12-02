<?php

require_once dirname(__DIR__) . '/config/config.php';
require_permission('dashboard.view');

$user = current_user();
$userId = (int) $user['id'];
$role = $user['role'];
$range = (string) ($_GET['range'] ?? '30');
$days = in_array($range, ['7', '30', '90'], true) ? (int) $range : 30;

$scopeIds = visible_event_ids();
$scopeOrder = '';
$scopeEvent = '';

if ($scopeIds !== null) {
    $in = $scopeIds ? implode(',', array_map('intval', $scopeIds)) : '0';
    $scopeOrder = " AND EXISTS (SELECT 1 FROM order_items oi2 JOIN event_ticket_types ett2 ON ett2.id = oi2.event_ticket_type_id WHERE oi2.order_id = o.id AND ett2.event_id IN ($in))";
    $scopeEvent = " AND e.id IN ($in)";
}

$pdo = db();
$rangeStart = date('Y-m-d 00:00:00', strtotime('-' . ($days - 1) . ' days'));

$stmt = $pdo->prepare("SELECT COALESCE(SUM(total), 0) FROM orders o WHERE o.status = 'paid' AND o.paid_at >= ?$scopeOrder");
$stmt->execute([$rangeStart]);
$revenue = (float) $stmt->fetchColumn();

$stmt = $pdo->prepare("SELECT COUNT(*) FROM orders o WHERE o.status = 'paid' AND o.paid_at >= ?$scopeOrder");
$stmt->execute([$rangeStart]);
$paidOrders = (int) $stmt->fetchColumn();

$stmt = $pdo->prepare("SELECT COUNT(*) FROM tickets t JOIN orders o ON o.id = t.order_id WHERE t.issued_at >= ?$scopeOrder");
$stmt->execute([$rangeStart]);
$ticketsSold = (int) $stmt->fetchColumn();

$stmt = $pdo->prepare("SELECT COUNT(*) FROM payments p JOIN orders o ON o.id = p.order_id WHERE p.status = 'pending'$scopeOrder");
$stmt->execute();
$pendingPayments = (int) $stmt->fetchColumn();

$stmt = $pdo->prepare("SELECT COUNT(*) FROM checkins c JOIN events e ON e.id = c.event_id WHERE DATE(c.checked_in_at) = CURDATE()$scopeEvent");
$stmt->execute();
$checkinsToday = (int) $stmt->fetchColumn();

$stmt = $pdo->prepare("SELECT COUNT(*) FROM events e WHERE e.start_at >= NOW() AND e.status IN ('published','on_sale','ongoing')$scopeEvent");
$stmt->execute();
$upcomingEvents = (int) $stmt->fetchColumn();

$dailyLabels = [];
$dailyRevenue = [];
$dailyTickets = [];

for ($i = $days - 1; $i >= 0; $i--) {
    $date = date('Y-m-d', strtotime("-$i days"));
    $dailyLabels[] = date('d M', strtotime($date));
    $dailyRevenue[$date] = 0.0;
    $dailyTickets[$date] = 0;
}

$stmt = $pdo->prepare("SELECT DATE(paid_at) d, SUM(total) total FROM orders o WHERE status = 'paid' AND paid_at >= ?$scopeOrder GROUP BY DATE(paid_at)");
$stmt->execute([$rangeStart]);
foreach ($stmt->fetchAll() as $row) {
    if (isset($dailyRevenue[$row['d']])) {
        $dailyRevenue[$row['d']] = (float) $row['total'];
    }
}

$stmt = $pdo->prepare("SELECT DATE(t.issued_at) d, COUNT(*) total FROM tickets t JOIN orders o ON o.id = t.order_id WHERE t.issued_at >= ?$scopeOrder GROUP BY DATE(t.issued_at)");
$stmt->execute([$rangeStart]);
foreach ($stmt->fetchAll() as $row) {
    if (isset($dailyTickets[$row['d']])) {
        $dailyTickets[$row['d']] = (int) $row['total'];
    }
}

$stmt = $pdo->prepare(
    "SELECT tc.name, tc.color, COALESCE(SUM(oi.quantity), 0) qty
     FROM order_items oi
     JOIN orders o ON o.id = oi.order_id
     JOIN event_ticket_types ett ON ett.id = oi.event_ticket_type_id
     JOIN ticket_categories tc ON tc.id = ett.ticket_category_id
     WHERE o.status = 'paid' AND o.paid_at >= ?$scopeOrder
     GROUP BY tc.id ORDER BY qty DESC"
);
$stmt->execute([$rangeStart]);
$categoryRows = $stmt->fetchAll();

$stmt = $pdo->prepare(
    "SELECT e.id, e.title, e.start_at, v.name AS venue_name, v.city,
            COALESCE(SUM(ett.sold_count), 0) sold, COALESCE(SUM(ett.quota), 0) quota,
            COALESCE((SELECT SUM(o2.total) FROM orders o2 JOIN order_items oi3 ON oi3.order_id = o2.id JOIN event_ticket_types ett3 ON ett3.id = oi3.event_ticket_type_id WHERE ett3.event_id = e.id AND o2.status = 'paid'), 0) revenue
     FROM events e JOIN venues v ON v.id = e.venue_id
     LEFT JOIN event_ticket_types ett ON ett.event_id = e.id
     WHERE e.status IN ('published','on_sale','ongoing')$scopeEvent
     GROUP BY e.id ORDER BY sold DESC LIMIT 5"
);
$stmt->execute();
$topEvents = $stmt->fetchAll();

$stmt = $pdo->prepare(
    "SELECT o.*, v.name AS visitor_name FROM orders o JOIN visitors v ON v.id = o.visitor_id
     WHERE 1=1$scopeOrder ORDER BY o.created_at DESC LIMIT 8"
);
$stmt->execute();
$recentOrders = $stmt->fetchAll();

$stmt = $pdo->prepare(
    "SELECT p.*, o.order_code, o.total, v.name AS visitor_name, pm.name AS method_name
     FROM payments p JOIN orders o ON o.id = p.order_id JOIN visitors v ON v.id = o.visitor_id JOIN payment_methods pm ON pm.id = p.payment_method_id
     WHERE p.status = 'pending'$scopeOrder ORDER BY p.created_at ASC LIMIT 6"
);
$stmt->execute();
$paymentQueue = $stmt->fetchAll();

$stmt = $pdo->prepare(
    "SELECT e.id, e.title, e.start_at, v.name AS venue_name, v.city, COALESCE(SUM(ett.quota),0) quota, COALESCE(SUM(ett.sold_count),0) sold
     FROM events e JOIN venues v ON v.id = e.venue_id LEFT JOIN event_ticket_types ett ON ett.event_id = e.id
     WHERE e.start_at >= NOW() AND e.status IN ('published','on_sale','ongoing')$scopeEvent
     GROUP BY e.id ORDER BY e.start_at ASC LIMIT 5"
);
$stmt->execute();
$upcoming = $stmt->fetchAll();

$pageTitle = 'Dashboard';
$pageSubtitle = 'Ringkasan performa penjualan dan operasional konser.';
$active = 'dashboard';
require APP_ROOT . '/includes/layouts/admin_header.php';
?>
<div class="mb-5 flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
    <div>
        <p class="section-eyebrow"><?= e(role_label($role)) ?> overview</p>
        <h2 class="text-xl font-bold sm:text-2xl">Halo, <?= e(explode(' ', $user['name'])[0]) ?> 👋</h2>
        <p class="mt-0.5 text-xs text-muted">Data <?= $days ?> hari terakhir · <?= e(format_datetime(date('Y-m-d H:i:s'))) ?></p>
    </div>
    <div class="flex flex-wrap items-center gap-2">
        <div class="nav-scroll">
            <?php foreach (['7' => '7 hari', '30' => '30 hari', '90' => '90 hari'] as $key => $label): ?>
                <a href="<?= e(url('admin/dashboard.php?range=' . $key)) ?>" class="chip <?= $range === $key ? 'chip-active' : '' ?>"><?= e($label) ?></a>
            <?php endforeach; ?>
        </div>
        <?php if (user_can('pos.use')): ?><a href="<?= e(url('admin/transactions/pos.php')) ?>" class="btn-primary btn-sm"><?= icon('shopping-cart', 'h-4 w-4') ?> Buka POS</a><?php endif; ?>
    </div>
</div>

<div class="grid gap-3 sm:grid-cols-2 xl:grid-cols-4">
    <?php foreach ([
        ['dollar', 'Pendapatan', rupiah($revenue), $paidOrders . ' order lunas', 'bg-emerald-100 text-emerald-700'],
        ['ticket', 'Tiket terjual', number_format($ticketsSold, 0, ',', '.'), 'diterbitkan ' . $days . ' hari terakhir', 'bg-brand-100 text-brand-700'],
        ['credit-card', 'Menunggu verifikasi', number_format($pendingPayments, 0, ',', '.'), 'pembayaran perlu dicek', 'bg-amber-100 text-amber-700'],
        ['user-check', 'Check-in hari ini', number_format($checkinsToday, 0, ',', '.'), $upcomingEvents . ' event mendatang', 'bg-pink/10 text-pink'],
    ] as $stat): ?>
        <div class="stat-card">
            <div class="flex items-start justify-between">
                <span class="stat-icon <?= e($stat[4]) ?>"><?= icon($stat[0], 'h-5 w-5') ?></span>
                <?= icon('trending-up', 'h-4 w-4 text-emerald-500') ?>
            </div>
            <p class="mt-3 text-[10px] font-bold uppercase tracking-[0.14em] text-muted"><?= e($stat[1]) ?></p>
            <p class="mt-0.5 text-xl font-bold leading-tight text-ink"><?= e($stat[2]) ?></p>
            <p class="mt-1 text-[11px] text-muted"><?= e($stat[3]) ?></p>
        </div>
    <?php endforeach; ?>
</div>

<div class="mt-4 grid gap-4 xl:grid-cols-[1.55fr_1fr]">
    <div class="card card-pad">
        <div class="flex flex-wrap items-center justify-between gap-2">
            <div><p class="text-sm font-bold">Tren pendapatan</p><p class="text-[11px] text-muted">Pendapatan dan tiket terbit per hari</p></div>
            <span class="badge bg-brand-100 text-brand-800"><?= rupiah($revenue) ?></span>
        </div>
        <div class="mt-4 h-64"><canvas id="revenueChart"></canvas></div>
    </div>

    <div class="card card-pad">
        <div class="flex items-center justify-between"><div><p class="text-sm font-bold">Komposisi kategori</p><p class="text-[11px] text-muted">Tiket lunas per kategori</p></div><?= icon('tag', 'h-4 w-4 text-brand-500') ?></div>
        <div class="mt-3 h-52"><canvas id="categoryChart"></canvas></div>
        <div class="mt-3 space-y-1.5">
            <?php foreach (array_slice($categoryRows, 0, 4) as $row): ?>
                <div class="flex items-center justify-between text-[11px]">
                    <span class="flex items-center gap-1.5"><span class="h-2 w-2 rounded-full" style="background: <?= e($row['color']) ?>"></span><?= e($row['name']) ?></span>
                    <span class="font-semibold text-ink"><?= number_format((int) $row['qty'], 0, ',', '.') ?> tiket</span>
                </div>
            <?php endforeach; ?>
            <?php if (!$categoryRows): ?><p class="text-center text-[11px] text-muted">Belum ada penjualan.</p><?php endif; ?>
        </div>
    </div>
</div>

<div class="mt-4 grid gap-4 xl:grid-cols-2">
    <div class="table-wrap">
        <div class="flex items-center justify-between border-b border-line/70 px-4 py-3">
            <div><p class="text-sm font-bold">Pesanan terbaru</p><p class="text-[11px] text-muted">8 transaksi terakhir</p></div>
            <?php if (user_can('orders.view')): ?><a href="<?= e(url('admin/transactions/orders.php')) ?>" class="text-[11px] font-bold text-brand-700 hover:underline">Lihat semua</a><?php endif; ?>
        </div>
        <table class="table min-w-[560px]">
            <thead><tr><th>Order</th><th>Pemesan</th><th>Total</th><th>Status</th></tr></thead>
            <tbody>
            <?php foreach ($recentOrders as $order): ?>
                <tr>
                    <td><p class="text-xs font-bold"><?= e($order['order_code']) ?></p><p class="text-[10px] text-muted"><?= e(format_datetime($order['created_at'])) ?></p></td>
                    <td><p class="text-xs font-semibold"><?= e($order['visitor_name']) ?></p><p class="text-[10px] text-muted"><?= e(status_label($order['channel'])) ?></p></td>
                    <td class="text-xs font-bold"><?= rupiah($order['total']) ?></td>
                    <td><?= status_badge($order['status']) ?></td>
                </tr>
            <?php endforeach; ?>
            <?php if (!$recentOrders): ?><tr><td colspan="4" class="py-8 text-center text-xs text-muted">Belum ada pesanan.</td></tr><?php endif; ?>
            </tbody>
        </table>
    </div>

    <div class="card card-pad">
        <div class="flex items-center justify-between">
            <div><p class="text-sm font-bold">Perlu verifikasi</p><p class="text-[11px] text-muted">Pembayaran menunggu dicek</p></div>
            <?php if (user_can('payments.verify')): ?><a href="<?= e(url('admin/transactions/payments.php?status=pending')) ?>" class="text-[11px] font-bold text-brand-700 hover:underline">Buka</a><?php endif; ?>
        </div>
        <div class="mt-3 space-y-2">
            <?php foreach ($paymentQueue as $payment): ?>
                <div class="flex items-center gap-3 rounded-xl border border-line p-3">
                    <span class="flex h-9 w-9 items-center justify-center rounded-xl bg-amber-100 text-amber-700"><?= icon('clock', 'h-4 w-4') ?></span>
                    <div class="min-w-0 flex-1">
                        <p class="truncate text-xs font-bold"><?= e($payment['order_code']) ?> · <?= e($payment['visitor_name']) ?></p>
                        <p class="text-[10px] text-muted"><?= e($payment['method_name']) ?> · <?= e(format_datetime($payment['created_at'])) ?></p>
                    </div>
                    <div class="text-right"><p class="text-xs font-bold"><?= rupiah($payment['amount']) ?></p><p class="text-[10px] text-amber-600">Pending</p></div>
                </div>
            <?php endforeach; ?>
            <?php if (!$paymentQueue): ?><div class="rounded-xl bg-emerald-50 p-4 text-center text-xs font-medium text-emerald-700"><?= icon('check-circle', 'inline h-4 w-4') ?> Semua pembayaran sudah diverifikasi.</div><?php endif; ?>
        </div>
    </div>
</div>

<div class="mt-4 grid gap-4 xl:grid-cols-2">
    <div class="table-wrap">
        <div class="flex items-center justify-between border-b border-line/70 px-4 py-3">
            <div><p class="text-sm font-bold">Event terlaris</p><p class="text-[11px] text-muted">Berdasarkan tiket terjual</p></div>
            <a href="<?= e(url('admin/reports/event.php')) ?>" class="text-[11px] font-bold text-brand-700 hover:underline">Laporan</a>
        </div>
        <div class="divide-y divide-line/60">
            <?php foreach ($topEvents as $event): ?>
                <?php $percent = (int) $event['quota'] > 0 ? min(100, round((int) $event['sold'] / (int) $event['quota'] * 100)) : 0; ?>
                <div class="px-4 py-3">
                    <div class="flex items-center justify-between gap-3">
                        <div class="min-w-0"><p class="truncate text-xs font-bold"><?= e($event['title']) ?></p><p class="truncate text-[10px] text-muted"><?= e($event['venue_name']) ?>, <?= e($event['city']) ?> · <?= e(format_date($event['start_at'])) ?></p></div>
                        <div class="text-right"><p class="text-xs font-bold"><?= number_format((int) $event['sold'], 0, ',', '.') ?></p><p class="text-[10px] text-muted">tiket</p></div>
                    </div>
                    <div class="mt-2 flex items-center gap-2"><div class="progress-track"><div class="progress-bar" style="width: <?= $percent ?>%"></div></div><span class="text-[10px] font-semibold text-muted"><?= $percent ?>%</span></div>
                </div>
            <?php endforeach; ?>
            <?php if (!$topEvents): ?><p class="p-8 text-center text-xs text-muted">Belum ada event.</p><?php endif; ?>
        </div>
    </div>

    <div class="card card-pad">
        <div class="flex items-center justify-between"><div><p class="text-sm font-bold">Event mendatang</p><p class="text-[11px] text-muted">Jadwal terdekat</p></div><?= icon('calendar', 'h-4 w-4 text-brand-500') ?></div>
        <div class="mt-3 space-y-2">
            <?php foreach ($upcoming as $event): ?>
                <div class="flex items-center gap-3 rounded-xl border border-line p-3">
                    <span class="flex h-11 w-11 shrink-0 flex-col items-center justify-center rounded-xl bg-brand-100 text-brand-800"><span class="text-sm font-bold leading-none"><?= e(date('d', strtotime($event['start_at']))) ?></span><span class="text-[8px] font-bold uppercase"><?= e(date('M', strtotime($event['start_at']))) ?></span></span>
                    <div class="min-w-0 flex-1"><p class="truncate text-xs font-bold"><?= e($event['title']) ?></p><p class="truncate text-[10px] text-muted"><?= e($event['venue_name']) ?>, <?= e($event['city']) ?> · <?= e(format_time($event['start_at'])) ?></p></div>
                    <span class="text-[10px] font-semibold text-muted"><?= number_format((int) $event['sold'], 0, ',', '.') ?>/<?= number_format((int) $event['quota'], 0, ',', '.') ?></span>
                </div>
            <?php endforeach; ?>
            <?php if (!$upcoming): ?><p class="py-8 text-center text-xs text-muted">Belum ada event mendatang.</p><?php endif; ?>
        </div>
    </div>
</div>

<?php
$chartData = [
    'labels' => $dailyLabels,
    'revenue' => array_values($dailyRevenue),
    'tickets' => array_values($dailyTickets),
    'categoryLabels' => array_column($categoryRows, 'name'),
    'categoryValues' => array_map('intval', array_column($categoryRows, 'qty')),
    'categoryColors' => array_column($categoryRows, 'color'),
];

$extraScripts = '<script>
(function () {
  const data = ' . json_encode($chartData, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) . ';
  if (window.cbChart) {
    window.cbChart("revenueChart", {
      type: "line",
      data: {
        labels: data.labels,
        datasets: [
          { label: "Pendapatan (Rp)", data: data.revenue, borderColor: "#9B51D0", backgroundColor: "rgba(155,81,208,.12)", fill: true, tension: .38, pointRadius: 2, pointHoverRadius: 5, yAxisID: "y" },
          { label: "Tiket", data: data.tickets, borderColor: "#E45BAF", backgroundColor: "rgba(228,91,175,.10)", fill: true, tension: .38, pointRadius: 2, pointHoverRadius: 5, yAxisID: "y1" }
        ]
      },
      options: {
        responsive: true, maintainAspectRatio: false, interaction: { mode: "index", intersect: false },
        plugins: { legend: { labels: { usePointStyle: true, boxWidth: 8, font: { size: 10, family: "Poppins" } } } },
        scales: {
          x: { grid: { display: false }, ticks: { font: { size: 9, family: "Poppins" }, maxRotation: 0, autoSkip: true, maxTicksLimit: 8 } },
          y: { beginAtZero: true, grid: { color: "rgba(234,220,246,.6)" }, ticks: { font: { size: 9, family: "Poppins" }, callback: v => "Rp " + Number(v).toLocaleString("id-ID") } },
          y1: { beginAtZero: true, position: "right", grid: { display: false }, ticks: { font: { size: 9, family: "Poppins" }, precision: 0 } }
        }
      }
    });
    window.cbChart("categoryChart", {
      type: "doughnut",
      data: { labels: data.categoryLabels.length ? data.categoryLabels : ["Belum ada data"], datasets: [{ data: data.categoryValues.length ? data.categoryValues : [1], backgroundColor: data.categoryColors.length ? data.categoryColors : ["#EADCF6"], borderWidth: 0, hoverOffset: 6 }] },
      options: { responsive: true, maintainAspectRatio: false, cutout: "68%", plugins: { legend: { display: false } } }
    });
  }
})();
</script>';
require APP_ROOT . '/includes/layouts/admin_footer.php';
?>
