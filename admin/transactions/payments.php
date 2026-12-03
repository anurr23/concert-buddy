<?php

require_once dirname(__DIR__, 2) . '/config/config.php';
require_permission('payments.verify');

$pdo = db();
$user = current_user();
$userId = (int) $user['id'];

if (is_post()) {
    csrf_verify();
    $action = (string) ($_POST['_action'] ?? '');
    $paymentId = (int) ($_POST['payment_id'] ?? 0);
    $note = trim((string) ($_POST['note'] ?? ''));

    try {
        $stmt = $pdo->prepare(
            'SELECT p.*, o.order_code, o.status AS order_status FROM payments p JOIN orders o ON o.id = p.order_id WHERE p.id = ? LIMIT 1'
        );
        $stmt->execute([$paymentId]);
        $payment = $stmt->fetch();

        if (!$payment) {
            throw new RuntimeException('Pembayaran tidak ditemukan.');
        }

        if ($payment['status'] !== 'pending') {
            throw new RuntimeException('Pembayaran sudah diproses.');
        }

        if ($action === 'verify') {
            mark_order_paid((int) $payment['order_id'], $paymentId, $userId, $note ?: 'Diverifikasi admin');
            flash_success('Pembayaran ' . $payment['order_code'] . ' diverifikasi. E-tiket diterbitkan.');
        } elseif ($action === 'reject') {
            $pdo->prepare('UPDATE payments SET status = "failed", notes = ?, verified_by = ?, verified_at = NOW() WHERE id = ?')
                ->execute([$note ?: 'Bukti pembayaran tidak valid', $userId, $paymentId]);
            notify((int) ($payment['user_id'] ?? 0), 'Pembayaran ditolak', 'Pembayaran untuk ' . $payment['order_code'] . ' ditolak. ' . ($note ?: 'Silakan unggah bukti yang valid.'), 'payment', 'user/orders.php');
            flash_success('Pembayaran ditolak.');
            log_activity('payments', 'reject', 'Pembayaran ditolak untuk ' . $payment['order_code'], 'payment', $paymentId);
        }
    } catch (Throwable $e) {
        flash_error($e->getMessage());
    }

    redirect('admin/transactions/payments.php?' . http_build_query(array_filter(['status' => $_GET['status'] ?? '', 'q' => $_GET['q'] ?? ''])));
}

$q = trim((string) ($_GET['q'] ?? ''));
$status = (string) ($_GET['status'] ?? 'pending');
$methodId = (int) ($_GET['method'] ?? 0);
$page = max(1, (int) ($_GET['page'] ?? 1));

$where = [];
$params = [];

if ($q !== '') {
    $where[] = '(o.order_code LIKE ? OR p.reference LIKE ? OR v.name LIKE ? OR v.phone LIKE ?)';
    array_push($params, "%$q%", "%$q%", "%$q%", "%$q%");
}
if (in_array($status, ['pending', 'success', 'failed', 'expired', 'refunded'], true)) {
    $where[] = 'p.status = ?';
    $params[] = $status;
}
if ($methodId > 0) {
    $where[] = 'p.payment_method_id = ?';
    $params[] = $methodId;
}

$whereSql = $where ? ' WHERE ' . implode(' AND ', $where) : '';
$countStmt = $pdo->prepare("SELECT COUNT(*) FROM payments p JOIN orders o ON o.id = p.order_id JOIN visitors v ON v.id = o.visitor_id$whereSql");
$countStmt->execute($params);
$pager = pagination((int) $countStmt->fetchColumn(), 15, $page);

$stmt = $pdo->prepare(
    "SELECT p.*, o.order_code, o.total AS order_total, o.status AS order_status, o.user_id,
            v.name AS visitor_name, v.phone AS visitor_phone, v.email AS visitor_email,
            pm.name AS method_name, pm.method_type, u.name AS verifier_name
     FROM payments p
     JOIN orders o ON o.id = p.order_id
     JOIN visitors v ON v.id = o.visitor_id
     JOIN payment_methods pm ON pm.id = p.payment_method_id
     LEFT JOIN users u ON u.id = p.verified_by
     $whereSql ORDER BY FIELD(p.status, 'pending','success','failed','expired','refunded'), p.created_at DESC
     LIMIT {$pager['per_page']} OFFSET {$pager['offset']}"
);
$stmt->execute($params);
$payments = $stmt->fetchAll();

$stmt = $pdo->query("SELECT COUNT(*) AS total, COALESCE(SUM(amount), 0) AS amount FROM payments WHERE status = 'pending'");
$pendingStats = $stmt->fetch();

$stmt = $pdo->query("SELECT COUNT(*) AS total, COALESCE(SUM(amount), 0) AS amount FROM payments WHERE status = 'success' AND DATE(verified_at) = CURDATE()");
$todayStats = $stmt->fetch();

$methods = $pdo->query('SELECT id, name FROM payment_methods ORDER BY name')->fetchAll();

$pageTitle = 'Pembayaran';
$pageSubtitle = 'Verifikasi bukti transfer dan e-wallet.';
$active = 'transactions/payments';
require APP_ROOT . '/includes/layouts/admin_header.php';
?>
<div class="mb-5 flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
    <div>
        <p class="section-eyebrow">Transaksi</p>
        <h2 class="text-xl font-bold sm:text-2xl">Pembayaran</h2>
        <p class="mt-0.5 text-xs text-muted">Cek bukti bayar, lalu verifikasi untuk menerbitkan e-tiket.</p>
    </div>
    <a href="<?= e(url('admin/transactions/orders.php')) ?>" class="btn-outline btn-sm self-start"><?= icon('receipt', 'h-4 w-4') ?> Semua pesanan</a>
</div>

<div class="grid gap-3 sm:grid-cols-3">
    <div class="stat-card"><span class="stat-icon bg-amber-100 text-amber-700"><?= icon('clock', 'h-5 w-5') ?></span><p class="mt-3 text-[10px] font-bold uppercase tracking-[0.14em] text-muted">Menunggu verifikasi</p><p class="mt-0.5 text-xl font-bold"><?= number_format((int) $pendingStats['total'], 0, ',', '.') ?></p><p class="mt-1 text-[11px] text-muted"><?= rupiah($pendingStats['amount']) ?> tertahan</p></div>
    <div class="stat-card"><span class="stat-icon bg-emerald-100 text-emerald-700"><?= icon('check-circle', 'h-5 w-5') ?></span><p class="mt-3 text-[10px] font-bold uppercase tracking-[0.14em] text-muted">Diverifikasi hari ini</p><p class="mt-0.5 text-xl font-bold"><?= number_format((int) $todayStats['total'], 0, ',', '.') ?></p><p class="mt-1 text-[11px] text-muted"><?= rupiah($todayStats['amount']) ?></p></div>
    <div class="stat-card"><span class="stat-icon bg-brand-100 text-brand-700"><?= icon('credit-card', 'h-5 w-5') ?></span><p class="mt-3 text-[10px] font-bold uppercase tracking-[0.14em] text-muted">Metode aktif</p><p class="mt-0.5 text-xl font-bold"><?= count($methods) ?></p><p class="mt-1 text-[11px] text-muted">transfer, e-wallet, QRIS</p></div>
</div>

<form method="get" data-ajax-filter class="card mt-4 grid gap-2 p-3 sm:grid-cols-2 lg:grid-cols-5">
    <div class="relative lg:col-span-2">
        <span class="pointer-events-none absolute left-3 top-1/2 -translate-y-1/2 text-muted"><?= icon('search', 'h-4 w-4') ?></span>
        <input type="search" name="q" value="<?= e($q) ?>" class="input pl-9" placeholder="Kode order, referensi, nama...">
    </div>
    <select name="status" class="input">
        <?php foreach (['pending', 'success', 'failed', 'expired', 'refunded'] as $option): ?><option value="<?= e($option) ?>" <?= selected($status, $option) ?>><?= e(status_label($option)) ?></option><?php endforeach; ?>
    </select>
    <select name="method" class="input">
        <option value="">Semua metode</option>
        <?php foreach ($methods as $method): ?><option value="<?= (int) $method['id'] ?>" <?= selected($methodId, $method['id']) ?>><?= e($method['name']) ?></option><?php endforeach; ?>
    </select>
    <div class="flex gap-2"><button type="submit" class="btn-primary btn-sm"><?= icon('filter', 'h-4 w-4') ?> Filter</button><a href="<?= e(url('admin/transactions/payments.php')) ?>" class="btn-ghost btn-sm">Reset</a></div>
</form>

<div class="mt-4 space-y-3">
    <?php foreach ($payments as $payment): ?>
        <?php $proof = $payment['proof_path'] ? media($payment['proof_path']) : null; ?>
        <div class="card overflow-hidden">
            <div class="flex flex-col gap-4 p-4 sm:flex-row sm:items-start">
                <div class="flex h-24 w-full shrink-0 items-center justify-center overflow-hidden rounded-xl bg-brand-50 ring-1 ring-line sm:w-28">
                    <?php if ($proof): ?>
                        <a href="<?= e($proof) ?>" target="_blank" rel="noopener" class="block h-full w-full"><img src="<?= e($proof) ?>" alt="Bukti bayar" class="h-full w-full object-cover"></a>
                    <?php else: ?>
                        <span class="flex flex-col items-center gap-1 text-brand-400"><?= icon($payment['method_type'] === 'cash' ? 'banknote' : 'wallet', 'h-7 w-7') ?><span class="text-[9px] font-semibold uppercase"><?= e($payment['method_type']) ?></span></span>
                    <?php endif; ?>
                </div>
                <div class="min-w-0 flex-1">
                    <div class="flex flex-wrap items-center gap-2">
                        <p class="text-sm font-bold"><?= e($payment['order_code']) ?></p>
                        <?= status_badge($payment['status']) ?>
                        <span class="badge bg-brand-50 text-brand-800"><?= e($payment['method_name']) ?></span>
                    </div>
                    <p class="mt-1 text-xs text-muted"><?= e($payment['visitor_name']) ?> Â· <?= e($payment['visitor_phone'] ?: $payment['visitor_email'] ?: '-') ?></p>
                    <p class="mt-1 text-[10px] text-muted">Ref <?= e($payment['reference']) ?> Â· dibuat <?= e(format_datetime($payment['created_at'])) ?><?= $payment['verifier_name'] ? ' Â· diproses ' . e($payment['verifier_name']) : '' ?></p>
                    <?php if ($payment['notes']): ?><p class="mt-1 rounded-lg bg-brand-50/60 px-2 py-1 text-[10px] text-muted"><?= nl2br(e($payment['notes'])) ?></p><?php endif; ?>
                </div>
                <div class="text-left sm:text-right">
                    <p class="text-lg font-bold text-brand-800"><?= rupiah($payment['amount']) ?></p>
                    <p class="text-[10px] text-muted">dari total <?= rupiah($payment['order_total']) ?></p>
                    <?php if ($payment['status'] === 'pending'): ?>
                        <div class="mt-2 flex flex-col gap-2 sm:items-end">
                            <form method="post" data-ajax-action class="flex flex-wrap items-center gap-2">
                                <?= csrf_field() ?>
                                <input type="hidden" name="_action" value="verify">
                                <input type="hidden" name="payment_id" value="<?= (int) $payment['id'] ?>">
                                <input type="text" name="note" value="Diverifikasi admin" class="input py-1.5 text-[11px] sm:w-44">
                                <button type="submit" class="btn-primary btn-sm"><?= icon('check', 'h-4 w-4') ?> Verifikasi</button>
                            </form>
                            <form method="post" data-ajax-action onsubmit="return confirm('Tolak pembayaran ini?')">
                                <?= csrf_field() ?>
                                <input type="hidden" name="_action" value="reject">
                                <input type="hidden" name="payment_id" value="<?= (int) $payment['id'] ?>">
                                <input type="hidden" name="note" value="Bukti pembayaran tidak valid">
                                <button type="submit" class="btn-ghost btn-sm text-rose-600">Tolak pembayaran</button>
                            </form>
                        </div>
                    <?php else: ?>
                        <a href="<?= e(url('admin/transactions/order.php?id=' . (int) $payment['order_id'])) ?>" class="btn-outline btn-sm mt-2"><?= icon('eye', 'h-4 w-4') ?> Detail order</a>
                    <?php endif; ?>
                </div>
            </div>
        </div>
    <?php endforeach; ?>
    <?php if (!$payments): ?>
        <div class="empty-state"><span class="flex h-14 w-14 items-center justify-center rounded-2xl bg-emerald-100 text-emerald-600"><?= icon('check-circle', 'h-7 w-7') ?></span><h3 class="mt-4 text-base font-bold">Tidak ada pembayaran</h3><p class="mt-1 text-sm text-muted">Tidak ada data pada filter ini.</p></div>
    <?php endif; ?>
</div>
<?php if ($pager['pages'] > 1): ?><?php $self = 'admin/transactions/payments.php'; require APP_ROOT . '/includes/partials/pagination.php'; ?><?php endif; ?>
<?php require APP_ROOT . '/includes/layouts/admin_footer.php'; ?>
