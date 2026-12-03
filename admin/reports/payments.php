<?php

require_once dirname(__DIR__, 2) . '/config/config.php';
require_permission('reports.view');

if (user_role() !== 'admin') {
    abort(403, 'Laporan pembayaran hanya dapat diakses admin.');
}

$pdo = db();
$dateFrom = trim((string) ($_GET['date_from'] ?? date('Y-m-01')));
$dateTo = trim((string) ($_GET['date_to'] ?? date('Y-m-d')));
$methodId = (int) ($_GET['method'] ?? 0);
$status = (string) ($_GET['status'] ?? '');
$page = max(1, (int) ($_GET['page'] ?? 1));
$validDate = static fn (string $value): bool => (bool) preg_match('/^\d{4}-\d{2}-\d{2}$/', $value);
if (!$validDate($dateFrom)) {
    $dateFrom = date('Y-m-01');
}
if (!$validDate($dateTo)) {
    $dateTo = date('Y-m-d');
}

$where = ['p.created_at BETWEEN ? AND ?'];
$params = [$dateFrom . ' 00:00:00', $dateTo . ' 23:59:59'];

if ($methodId > 0) {
    $where[] = 'p.payment_method_id = ?';
    $params[] = $methodId;
}
if (in_array($status, ['pending', 'success', 'failed', 'expired', 'refunded'], true)) {
    $where[] = 'p.status = ?';
    $params[] = $status;
}

$whereSql = ' WHERE ' . implode(' AND ', $where);

$statsStmt = $pdo->prepare(
    "SELECT COUNT(*) total,
            SUM(p.status = 'success') success_count,
            SUM(p.status = 'pending') pending_count,
            SUM(p.status = 'failed') failed_count,
            COALESCE(SUM(CASE WHEN p.status = 'success' THEN p.amount ELSE 0 END), 0) success_amount,
            COALESCE(SUM(CASE WHEN p.status = 'pending' THEN p.amount ELSE 0 END), 0) pending_amount
     FROM payments p$whereSql"
);
$statsStmt->execute($params);
$stats = $statsStmt->fetch();

$countStmt = $pdo->prepare("SELECT COUNT(*) FROM payments p$whereSql");
$countStmt->execute($params);
$pager = pagination((int) $countStmt->fetchColumn(), 25, $page);

$stmt = $pdo->prepare(
    "SELECT p.*, o.order_code, v.name AS visitor_name, pm.name AS method_name, pm.method_type,
            u.name AS verifier_name
     FROM payments p
     JOIN orders o ON o.id = p.order_id
     JOIN visitors v ON v.id = o.visitor_id
     JOIN payment_methods pm ON pm.id = p.payment_method_id
     LEFT JOIN users u ON u.id = p.verified_by
     $whereSql ORDER BY p.created_at DESC
     LIMIT {$pager['per_page']} OFFSET {$pager['offset']}"
);
$stmt->execute($params);
$payments = $stmt->fetchAll();

$stmt = $pdo->prepare(
    "SELECT pm.name, pm.method_type, COUNT(*) total,
            COALESCE(SUM(CASE WHEN p.status = 'success' THEN p.amount ELSE 0 END), 0) amount
     FROM payments p JOIN payment_methods pm ON pm.id = p.payment_method_id
     $whereSql GROUP BY pm.id ORDER BY amount DESC"
);
$stmt->execute($params);
$methods = $stmt->fetchAll();

$allMethods = $pdo->query('SELECT id, name FROM payment_methods ORDER BY name')->fetchAll();
$successAmount = (float) $stats['success_amount'];
$pendingAmount = (float) $stats['pending_amount'];

$pageTitle = 'Laporan Pembayaran';
$pageSubtitle = 'Status dan nilai transaksi pembayaran.';
$active = 'reports/payments';
require APP_ROOT . '/includes/layouts/admin_header.php';
?>
<div class="mb-5 flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
    <div>
        <p class="section-eyebrow">Laporan</p>
        <h2 class="text-xl font-bold sm:text-2xl">Pembayaran</h2>
        <p class="mt-0.5 text-xs text-muted">Periode <?= e(format_date($dateFrom)) ?> â€” <?= e(format_date($dateTo)) ?>.</p>
    </div>
    <a href="<?= e(url('admin/transactions/payments.php')) ?>" class="btn-outline btn-sm self-start"><?= icon('credit-card', 'h-4 w-4') ?> Antrean verifikasi</a>
</div>

<div class="grid gap-3 sm:grid-cols-2 xl:grid-cols-4">
    <?php foreach ([
        ['receipt', 'Total pembayaran', number_format((int) $stats['total'], 0, ',', '.'), 'bg-brand-100 text-brand-700'],
        ['check-circle', 'Sukses', number_format((int) $stats['success_count'], 0, ',', '.') . ' Â· ' . rupiah($successAmount), 'bg-emerald-100 text-emerald-700'],
        ['clock', 'Menunggu', number_format((int) $stats['pending_count'], 0, ',', '.') . ' Â· ' . rupiah($pendingAmount), 'bg-amber-100 text-amber-700'],
        ['x-circle', 'Gagal', number_format((int) $stats['failed_count'], 0, ',', '.'), 'bg-rose-100 text-rose-700'],
    ] as $stat): ?>
        <div class="stat-card"><span class="stat-icon <?= e($stat[3]) ?>"><?= icon($stat[0], 'h-5 w-5') ?></span><p class="mt-3 text-[10px] font-bold uppercase tracking-[0.14em] text-muted"><?= e($stat[1]) ?></p><p class="mt-0.5 text-lg font-bold"><?= e($stat[2]) ?></p></div>
    <?php endforeach; ?>
</div>

<form method="get" data-ajax-filter class="card mt-4 grid gap-2 p-3 sm:grid-cols-2 lg:grid-cols-6">
    <div><label class="label text-[10px]" for="date_from">Dari</label><input id="date_from" type="date" name="date_from" value="<?= e($dateFrom) ?>" class="input"></div>
    <div><label class="label text-[10px]" for="date_to">Sampai</label><input id="date_to" type="date" name="date_to" value="<?= e($dateTo) ?>" class="input"></div>
    <div><label class="label text-[10px]" for="method">Metode</label><select id="method" name="method" class="input"><option value="">Semua</option><?php foreach ($allMethods as $method): ?><option value="<?= (int) $method['id'] ?>" <?= selected($methodId, $method['id']) ?>><?= e($method['name']) ?></option><?php endforeach; ?></select></div>
    <div><label class="label text-[10px]" for="status">Status</label><select id="status" name="status" class="input"><option value="">Semua</option><?php foreach (['pending', 'success', 'failed', 'expired', 'refunded'] as $option): ?><option value="<?= e($option) ?>" <?= selected($status, $option) ?>><?= e(status_label($option)) ?></option><?php endforeach; ?></select></div>
    <div class="flex items-end gap-2 lg:col-span-2"><button type="submit" class="btn-primary btn-sm"><?= icon('filter', 'h-4 w-4') ?> Terapkan</button><a href="<?= e(url('admin/reports/payments.php')) ?>" class="btn-ghost btn-sm">Reset</a></div>
</form>

<div class="card mt-4 card-pad">
    <h3 class="text-sm font-bold">Per metode</h3>
    <div class="mt-3 space-y-2">
        <?php foreach ($methods as $method): ?>
            <div class="flex items-center justify-between rounded-xl border border-line px-3 py-2.5">
                <div class="flex items-center gap-2"><span class="flex h-8 w-8 items-center justify-center rounded-lg bg-brand-50 text-brand-700"><?= icon($method['method_type'] === 'cash' ? 'banknote' : 'wallet', 'h-4 w-4') ?></span><div><p class="text-xs font-semibold"><?= e($method['name']) ?></p><p class="text-[10px] text-muted"><?= (int) $method['total'] ?> transaksi</p></div></div>
                <span class="text-xs font-bold"><?= rupiah($method['amount']) ?></span>
            </div>
        <?php endforeach; ?>
        <?php if (!$methods): ?><p class="py-4 text-center text-xs text-muted">Belum ada data.</p><?php endif; ?>
    </div>
</div>

<div class="table-wrap mt-4">
    <table class="table min-w-[980px]">
        <thead><tr><th>Tanggal</th><th>Order</th><th>Pemesan</th><th>Metode</th><th>Referensi</th><th>Jumlah</th><th>Status</th><th>Verifikator</th></tr></thead>
        <tbody>
        <?php foreach ($payments as $payment): ?>
            <tr>
                <td><p class="text-xs"><?= e(format_date($payment['created_at'])) ?></p><p class="text-[10px] text-muted"><?= e(format_time($payment['created_at'])) ?></p></td>
                <td><a href="<?= e(url('admin/transactions/order.php?id=' . (int) $payment['order_id'])) ?>" class="font-mono text-[11px] font-bold text-brand-700 hover:underline"><?= e($payment['order_code']) ?></a></td>
                <td><p class="text-xs font-semibold"><?= e($payment['visitor_name']) ?></p></td>
                <td><span class="text-xs"><?= e($payment['method_name']) ?></span></td>
                <td><span class="font-mono text-[10px] text-muted"><?= e($payment['reference']) ?></span></td>
                <td><span class="text-xs font-bold"><?= rupiah($payment['amount']) ?></span></td>
                <td><?= status_badge($payment['status']) ?></td>
                <td><span class="text-[11px] text-muted"><?= e($payment['verifier_name'] ?: '-') ?></span></td>
            </tr>
        <?php endforeach; ?>
        <?php if (!$payments): ?><tr><td colspan="8" class="px-4 py-12 text-center text-sm text-muted">Tidak ada pembayaran pada filter ini.</td></tr><?php endif; ?>
        </tbody>
    </table>
</div>
<?php if ($pager['pages'] > 1): ?><?php $self = 'admin/reports/payments.php'; require APP_ROOT . '/includes/partials/pagination.php'; ?><?php endif; ?>
<?php require APP_ROOT . '/includes/layouts/admin_footer.php'; ?>
