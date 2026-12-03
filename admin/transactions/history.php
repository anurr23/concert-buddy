<?php

require_once dirname(__DIR__, 2) . '/config/config.php';
require_permission('orders.view');

$pdo = db();
$q = trim((string) ($_GET['q'] ?? ''));
$channel = (string) ($_GET['channel'] ?? '');
$status = (string) ($_GET['status'] ?? 'paid');
$dateFrom = trim((string) ($_GET['date_from'] ?? date('Y-m-01')));
$dateTo = trim((string) ($_GET['date_to'] ?? date('Y-m-d')));
$export = (string) ($_GET['export'] ?? '');
$page = max(1, (int) ($_GET['page'] ?? 1));

$where = [];
$params = [];

if ($q !== '') {
    $where[] = '(o.order_code LIKE ? OR v.name LIKE ? OR v.phone LIKE ?)';
    array_push($params, "%$q%", "%$q%", "%$q%");
}
if (in_array($channel, ['online', 'pos'], true)) {
    $where[] = 'o.channel = ?';
    $params[] = $channel;
}
if (in_array($status, ['pending', 'paid', 'cancelled', 'expired', 'refunded'], true)) {
    $where[] = 'o.status = ?';
    $params[] = $status;
}
if ($dateFrom !== '') {
    $where[] = 'o.created_at >= ?';
    $params[] = $dateFrom . ' 00:00:00';
}
if ($dateTo !== '') {
    $where[] = 'o.created_at <= ?';
    $params[] = $dateTo . ' 23:59:59';
}

$whereSql = $where ? ' WHERE ' . implode(' AND ', $where) : '';
$select = "SELECT o.*, v.name AS visitor_name, v.phone AS visitor_phone, v.email AS visitor_email,
            u.name AS cashier_name,
            (SELECT COALESCE(SUM(oi.quantity), 0) FROM order_items oi WHERE oi.order_id = o.id) AS ticket_count,
            (SELECT GROUP_CONCAT(DISTINCT e.title SEPARATOR ' Â· ') FROM order_items oi JOIN event_ticket_types ett ON ett.id = oi.event_ticket_type_id JOIN events e ON e.id = ett.event_id WHERE oi.order_id = o.id) AS event_titles,
            (SELECT GROUP_CONCAT(DISTINCT pm.name SEPARATOR ', ') FROM payments p JOIN payment_methods pm ON pm.id = p.payment_method_id WHERE p.order_id = o.id AND p.status = 'success') AS payment_methods
     FROM orders o JOIN visitors v ON v.id = o.visitor_id LEFT JOIN users u ON u.id = o.created_by";

if ($export === 'csv') {
    $stmt = $pdo->prepare("$select $whereSql ORDER BY o.created_at DESC");
    $stmt->execute($params);
    $rows = $stmt->fetchAll();

    header('Content-Type: text/csv; charset=UTF-8');
    header('Content-Disposition: attachment; filename="riwayat-transaksi-' . date('Ymd-His') . '.csv"');
    $out = fopen('php://output', 'w');
    fwrite($out, "\xEF\xBB\xBF");
    fputcsv($out, ['Kode Order', 'Tanggal', 'Pemesan', 'HP', 'Channel', 'Event', 'Tiket', 'Subtotal', 'Diskon', 'Total', 'Metode', 'Status']);
    foreach ($rows as $row) {
        fputcsv($out, [
            $row['order_code'],
            $row['created_at'],
            $row['visitor_name'],
            $row['visitor_phone'],
            $row['channel'],
            $row['event_titles'],
            $row['ticket_count'],
            $row['subtotal'],
            $row['discount'],
            $row['total'],
            $row['payment_methods'],
            $row['status'],
        ]);
    }
    fclose($out);
    exit;
}

$countStmt = $pdo->prepare("SELECT COUNT(*) FROM orders o JOIN visitors v ON v.id = o.visitor_id$whereSql");
$countStmt->execute($params);
$pager = pagination((int) $countStmt->fetchColumn(), 25, $page);

$stmt = $pdo->prepare("$select $whereSql ORDER BY o.created_at DESC LIMIT {$pager['per_page']} OFFSET {$pager['offset']}");
$stmt->execute($params);
$orders = $stmt->fetchAll();

$statsStmt = $pdo->prepare(
    "SELECT COUNT(*) total_orders,
            COALESCE(SUM(o.subtotal), 0) gross,
            COALESCE(SUM(o.discount), 0) discount,
            COALESCE(SUM(o.total), 0) net,
            COALESCE(SUM((SELECT COALESCE(SUM(oi.quantity), 0) FROM order_items oi WHERE oi.order_id = o.id)), 0) tickets
     FROM orders o JOIN visitors v ON v.id = o.visitor_id$whereSql"
);
$statsStmt->execute($params);
$stats = $statsStmt->fetch();

$pageTitle = 'Riwayat Transaksi';
$pageSubtitle = 'Rekap penjualan dengan filter tanggal dan channel.';
$active = 'transactions/history';
require APP_ROOT . '/includes/layouts/admin_header.php';
?>
<div class="mb-5 flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
    <div>
        <p class="section-eyebrow">Transaksi</p>
        <h2 class="text-xl font-bold sm:text-2xl">Riwayat transaksi</h2>
        <p class="mt-0.5 text-xs text-muted">Periode <?= e(format_date($dateFrom)) ?> â€” <?= e(format_date($dateTo)) ?>.</p>
    </div>
    <div class="flex flex-wrap gap-2">
        <a href="<?= e(url('admin/transactions/history.php?' . http_build_query(array_merge($_GET, ['export' => 'csv'])))) ?>" class="btn-outline btn-sm"><?= icon('download', 'h-4 w-4') ?> Export CSV</a>
        <?php if (user_can('pos.use')): ?><a href="<?= e(url('admin/transactions/pos.php')) ?>" class="btn-primary btn-sm"><?= icon('shopping-cart', 'h-4 w-4') ?> POS</a><?php endif; ?>
    </div>
</div>

<div class="grid gap-3 sm:grid-cols-2 xl:grid-cols-4">
    <?php foreach ([
        ['receipt', 'Transaksi', number_format((int) $stats['total_orders'], 0, ',', '.'), 'bg-brand-100 text-brand-700'],
        ['ticket', 'Tiket', number_format((int) $stats['tickets'], 0, ',', '.'), 'bg-pink/10 text-pink'],
        ['dollar', 'Penjualan bersih', rupiah($stats['net']), 'bg-emerald-100 text-emerald-700'],
        ['percent', 'Total diskon', rupiah($stats['discount']), 'bg-amber-100 text-amber-700'],
    ] as $stat): ?>
        <div class="stat-card"><span class="stat-icon <?= e($stat[3]) ?>"><?= icon($stat[0], 'h-5 w-5') ?></span><p class="mt-3 text-[10px] font-bold uppercase tracking-[0.14em] text-muted"><?= e($stat[1]) ?></p><p class="mt-0.5 text-xl font-bold"><?= e($stat[2]) ?></p></div>
    <?php endforeach; ?>
</div>

<form method="get" data-ajax-filter class="card mt-4 grid gap-2 p-3 sm:grid-cols-2 lg:grid-cols-6">
    <div class="relative lg:col-span-2">
        <span class="pointer-events-none absolute left-3 top-1/2 -translate-y-1/2 text-muted"><?= icon('search', 'h-4 w-4') ?></span>
        <input type="search" name="q" value="<?= e($q) ?>" class="input pl-9" placeholder="Kode order, nama, HP...">
    </div>
    <select name="channel" class="input">
        <option value="">Semua channel</option>
        <?php foreach (['online', 'pos'] as $option): ?><option value="<?= e($option) ?>" <?= selected($channel, $option) ?>><?= e(status_label($option)) ?></option><?php endforeach; ?>
    </select>
    <select name="status" class="input">
        <?php foreach (['paid', 'pending', 'cancelled', 'expired', 'refunded'] as $option): ?><option value="<?= e($option) ?>" <?= selected($status, $option) ?>><?= e(status_label($option)) ?></option><?php endforeach; ?>
    </select>
    <input type="date" name="date_from" value="<?= e($dateFrom) ?>" class="input">
    <input type="date" name="date_to" value="<?= e($dateTo) ?>" class="input">
    <div class="flex gap-2 sm:col-span-2 lg:col-span-6"><button type="submit" class="btn-primary btn-sm"><?= icon('filter', 'h-4 w-4') ?> Terapkan</button><a href="<?= e(url('admin/transactions/history.php')) ?>" class="btn-ghost btn-sm">Reset</a></div>
</form>

<div class="table-wrap mt-4">
    <table class="table min-w-[1000px]">
        <thead><tr><th>Tanggal</th><th>Order</th><th>Pemesan</th><th>Event</th><th>Metode</th><th>Total</th><th>Status</th></tr></thead>
        <tbody>
        <?php foreach ($orders as $order): ?>
            <tr>
                <td><p class="text-xs"><?= e(format_date($order['created_at'])) ?></p><p class="text-[10px] text-muted"><?= e(format_time($order['created_at'])) ?></p></td>
                <td><a href="<?= e(url('admin/transactions/order.php?id=' . (int) $order['id'])) ?>" class="font-mono text-[11px] font-bold text-brand-700 hover:underline"><?= e($order['order_code']) ?></a><p class="text-[10px] text-muted"><?= e(status_label($order['channel'])) ?><?= $order['cashier_name'] ? ' Â· ' . e($order['cashier_name']) : '' ?></p></td>
                <td><p class="text-xs font-semibold"><?= e($order['visitor_name']) ?></p><p class="text-[10px] text-muted"><?= e($order['visitor_phone'] ?: '-') ?></p></td>
                <td><p class="max-w-[220px] truncate text-xs"><?= e($order['event_titles'] ?: '-') ?></p><p class="text-[10px] text-muted"><?= (int) $order['ticket_count'] ?> tiket</p></td>
                <td><span class="text-[11px]"><?= e($order['payment_methods'] ?: '-') ?></span></td>
                <td><p class="text-xs font-bold"><?= rupiah($order['total']) ?></p><?php if ((float) $order['discount'] > 0): ?><p class="text-[9px] text-emerald-600">-<?= rupiah($order['discount']) ?></p><?php endif; ?></td>
                <td><?= status_badge($order['status']) ?></td>
            </tr>
        <?php endforeach; ?>
        <?php if (!$orders): ?><tr><td colspan="7" class="px-4 py-12 text-center text-sm text-muted">Tidak ada transaksi pada periode ini.</td></tr><?php endif; ?>
        </tbody>
    </table>
</div>
<?php if ($pager['pages'] > 1): ?><?php $self = 'admin/transactions/history.php'; require APP_ROOT . '/includes/partials/pagination.php'; ?><?php endif; ?>
<?php require APP_ROOT . '/includes/layouts/admin_footer.php'; ?>
