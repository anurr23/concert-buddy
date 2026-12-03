<?php

require_once dirname(__DIR__, 2) . '/config/config.php';
require_permission('reports.view');

if (user_role() !== 'admin') {
    abort(403, 'Laporan refund hanya dapat diakses admin.');
}

$pdo = db();
$dateFrom = trim((string) ($_GET['date_from'] ?? date('Y-m-01')));
$dateTo = trim((string) ($_GET['date_to'] ?? date('Y-m-d')));
$status = (string) ($_GET['status'] ?? '');
$page = max(1, (int) ($_GET['page'] ?? 1));
$validDate = static fn (string $value): bool => (bool) preg_match('/^\d{4}-\d{2}-\d{2}$/', $value);
if (!$validDate($dateFrom)) {
    $dateFrom = date('Y-m-01');
}
if (!$validDate($dateTo)) {
    $dateTo = date('Y-m-d');
}

$where = ['r.created_at BETWEEN ? AND ?'];
$params = [$dateFrom . ' 00:00:00', $dateTo . ' 23:59:59'];

if (in_array($status, ['requested', 'approved', 'processed', 'rejected'], true)) {
    $where[] = 'r.status = ?';
    $params[] = $status;
}

$whereSql = ' WHERE ' . implode(' AND ', $where);

$statsStmt = $pdo->prepare(
    "SELECT COUNT(*) total,
            SUM(r.status = 'requested') requested_count,
            SUM(r.status = 'processed') processed_count,
            SUM(r.status = 'rejected') rejected_count,
            COALESCE(SUM(CASE WHEN r.status = 'processed' THEN r.amount ELSE 0 END), 0) processed_amount,
            COALESCE(SUM(CASE WHEN r.status IN ('requested','approved') THEN r.amount ELSE 0 END), 0) pending_amount
     FROM refunds r$whereSql"
);
$statsStmt->execute($params);
$stats = $statsStmt->fetch();

$countStmt = $pdo->prepare("SELECT COUNT(*) FROM refunds r$whereSql");
$countStmt->execute($params);
$pager = pagination((int) $countStmt->fetchColumn(), 25, $page);

$stmt = $pdo->prepare(
    "SELECT r.*, o.order_code, o.total AS order_total, v.name AS visitor_name,
            u.name AS requester_name, a.name AS approver_name,
            (SELECT COUNT(*) FROM tickets t WHERE t.order_id = o.id AND t.status = 'used') AS used_tickets,
            (SELECT COUNT(*) FROM tickets t WHERE t.order_id = o.id) AS total_tickets
     FROM refunds r
     JOIN orders o ON o.id = r.order_id
     JOIN visitors v ON v.id = o.visitor_id
     LEFT JOIN users u ON u.id = r.requested_by
     LEFT JOIN users a ON a.id = r.approved_by
     $whereSql ORDER BY r.created_at DESC
     LIMIT {$pager['per_page']} OFFSET {$pager['offset']}"
);
$stmt->execute($params);
$refunds = $stmt->fetchAll();

$stmt = $pdo->prepare(
    "SELECT DATE(r.created_at) AS day, COUNT(*) AS total,
            COALESCE(SUM(CASE WHEN r.status = 'processed' THEN r.amount ELSE 0 END), 0) AS amount
     FROM refunds r $whereSql GROUP BY DATE(r.created_at) ORDER BY day ASC"
);
$stmt->execute($params);
$daily = $stmt->fetchAll();
$chartLabels = array_map(fn ($row) => date('d M', strtotime($row['day'])), $daily);
$chartValues = array_map(fn ($row) => round((float) $row['amount']), $daily);

$pageTitle = 'Laporan Refund';
$pageSubtitle = 'Pengajuan dan pengembalian dana yang diproses.';
$active = 'reports/refunds';
require APP_ROOT . '/includes/layouts/admin_header.php';
?>
<div class="mb-5 flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
    <div>
        <p class="section-eyebrow">Laporan</p>
        <h2 class="text-xl font-bold sm:text-2xl">Refund</h2>
        <p class="mt-0.5 text-xs text-muted">Periode <?= e(format_date($dateFrom)) ?> â€” <?= e(format_date($dateTo)) ?>.</p>
    </div>
    <a href="<?= e(url('admin/transactions/refunds.php')) ?>" class="btn-outline btn-sm self-start"><?= icon('refund', 'h-4 w-4') ?> Kelola refund</a>
</div>

<div class="grid gap-3 sm:grid-cols-2 xl:grid-cols-4">
    <?php foreach ([
        ['refund', 'Total pengajuan', number_format((int) $stats['total'], 0, ',', '.'), 'bg-brand-100 text-brand-700'],
        ['check-circle', 'Diproses', number_format((int) $stats['processed_count'], 0, ',', '.') . ' Â· ' . rupiah($stats['processed_amount']), 'bg-emerald-100 text-emerald-700'],
        ['clock', 'Menunggu', number_format((int) $stats['requested_count'], 0, ',', '.') . ' Â· ' . rupiah($stats['pending_amount']), 'bg-amber-100 text-amber-700'],
        ['x-circle', 'Ditolak', number_format((int) $stats['rejected_count'], 0, ',', '.'), 'bg-rose-100 text-rose-700'],
    ] as $stat): ?>
        <div class="stat-card"><span class="stat-icon <?= e($stat[3]) ?>"><?= icon($stat[0], 'h-5 w-5') ?></span><p class="mt-3 text-[10px] font-bold uppercase tracking-[0.14em] text-muted"><?= e($stat[1]) ?></p><p class="mt-0.5 text-lg font-bold"><?= e($stat[2]) ?></p></div>
    <?php endforeach; ?>
</div>

<form method="get" data-ajax-filter class="card mt-4 grid gap-2 p-3 sm:grid-cols-2 lg:grid-cols-5">
    <div><label class="label text-[10px]" for="date_from">Dari</label><input id="date_from" type="date" name="date_from" value="<?= e($dateFrom) ?>" class="input"></div>
    <div><label class="label text-[10px]" for="date_to">Sampai</label><input id="date_to" type="date" name="date_to" value="<?= e($dateTo) ?>" class="input"></div>
    <div><label class="label text-[10px]" for="status">Status</label><select id="status" name="status" class="input"><option value="">Semua</option><?php foreach (['requested' => 'Diminta', 'approved' => 'Disetujui', 'processed' => 'Diproses', 'rejected' => 'Ditolak'] as $key => $label): ?><option value="<?= e($key) ?>" <?= selected($status, $key) ?>><?= e($label) ?></option><?php endforeach; ?></select></div>
    <div class="flex items-end gap-2 lg:col-span-2"><button type="submit" class="btn-primary btn-sm"><?= icon('filter', 'h-4 w-4') ?> Terapkan</button><a href="<?= e(url('admin/reports/refunds.php')) ?>" class="btn-ghost btn-sm">Reset</a></div>
</form>

<?php if ($daily): ?>
    <div class="card mt-4 p-4">
        <div class="flex items-center justify-between"><div><p class="text-sm font-bold">Refund harian</p><p class="text-[11px] text-muted">Nilai refund yang sudah diproses</p></div><?= icon('trending-down', 'h-5 w-5 text-brand-500') ?></div>
        <div class="mt-4 h-56"><canvas id="refundChart"></canvas></div>
    </div>
<?php endif; ?>

<div class="table-wrap mt-4">
    <table class="table min-w-[980px]">
        <thead><tr><th>Kode refund</th><th>Order</th><th>Pemesan</th><th>Alasan</th><th>Nilai</th><th>Tiket dipakai</th><th>Status</th><th>Diproses</th></tr></thead>
        <tbody>
        <?php foreach ($refunds as $refund): ?>
            <tr>
                <td><p class="font-mono text-[11px] font-bold"><?= e($refund['refund_code']) ?></p><p class="text-[10px] text-muted"><?= e(format_datetime($refund['created_at'])) ?></p></td>
                <td><a href="<?= e(url('admin/transactions/order.php?id=' . (int) $refund['order_id'])) ?>" class="font-mono text-[11px] font-bold text-brand-700 hover:underline"><?= e($refund['order_code']) ?></a><p class="text-[10px] text-muted"><?= rupiah($refund['order_total']) ?></p></td>
                <td><p class="text-xs font-semibold"><?= e($refund['visitor_name']) ?></p></td>
                <td><p class="max-w-[220px] truncate text-[11px] text-muted" title="<?= e($refund['reason']) ?>"><?= e($refund['reason'] ?: '-') ?></p></td>
                <td><span class="text-xs font-bold"><?= rupiah($refund['amount']) ?></span></td>
                <td><span class="text-xs"><?= (int) $refund['used_tickets'] ?> / <?= (int) $refund['total_tickets'] ?></span></td>
                <td><?= status_badge($refund['status']) ?></td>
                <td><p class="text-[11px] text-muted"><?= e($refund['approver_name'] ?: '-') ?></p><p class="text-[10px] text-muted"><?= e($refund['processed_at'] ? format_datetime($refund['processed_at']) : '-') ?></p></td>
            </tr>
        <?php endforeach; ?>
        <?php if (!$refunds): ?><tr><td colspan="8" class="px-4 py-12 text-center text-sm text-muted">Tidak ada refund pada filter ini.</td></tr><?php endif; ?>
        </tbody>
    </table>
</div>
<?php if ($pager['pages'] > 1): ?><?php $self = 'admin/reports/refunds.php'; require APP_ROOT . '/includes/partials/pagination.php'; ?><?php endif; ?>

<?php if ($daily): ?>
    <?php
    $extraScripts = '<script src="' . e(asset('vendor/chart.umd.min.js')) . '"></script><script>
    (function () {
      const el = document.getElementById("refundChart");
      if (!el || !window.Chart) return;
      new Chart(el, {
        type: "bar",
        data: { labels: ' . json_encode($chartLabels, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP) . ', datasets: [{ label: "Refund", data: ' . json_encode($chartValues) . ', backgroundColor: "#E45BAF", borderRadius: 8, maxBarThickness: 36 }] },
        options: { responsive: true, maintainAspectRatio: false, plugins: { legend: { display: false } }, scales: { y: { beginAtZero: true, ticks: { callback: (v) => "Rp " + Number(v).toLocaleString("id-ID") } }, x: { grid: { display: false } } } }
      });
    })();
    </script>';
    require APP_ROOT . '/includes/layouts/admin_footer.php';
    ?>
<?php else: ?>
    <?php require APP_ROOT . '/includes/layouts/admin_footer.php'; ?>
<?php endif; ?>
