<?php

require_once dirname(__DIR__, 2) . '/config/config.php';
require_permission('refunds.manage');

$pdo = db();
$user = current_user();
$userId = (int) $user['id'];

if (is_post()) {
    csrf_verify();
    $refundId = (int) ($_POST['refund_id'] ?? 0);
    $action = (string) ($_POST['_action'] ?? '');
    $note = trim((string) ($_POST['note'] ?? ''));

    try {
        if ($action === 'approve') {
            process_refund($refundId, $userId, true, $note);
            flash_success('Refund diproses. Stok tiket dikembalikan.');
        } elseif ($action === 'reject') {
            process_refund($refundId, $userId, false, $note ?: 'Ditolak admin');
            flash_success('Refund ditolak.');
        }
    } catch (Throwable $e) {
        flash_error($e->getMessage());
    }

    redirect('admin/transactions/refunds.php?' . http_build_query(array_filter(['status' => $_GET['status'] ?? '', 'q' => $_GET['q'] ?? ''])));
}

$q = trim((string) ($_GET['q'] ?? ''));
$status = (string) ($_GET['status'] ?? 'requested');
$page = max(1, (int) ($_GET['page'] ?? 1));

$where = [];
$params = [];

if ($q !== '') {
    $where[] = '(r.refund_code LIKE ? OR o.order_code LIKE ? OR v.name LIKE ?)';
    array_push($params, "%$q%", "%$q%", "%$q%");
}
if (in_array($status, ['requested', 'approved', 'processed', 'rejected'], true)) {
    $where[] = 'r.status = ?';
    $params[] = $status;
}

$whereSql = $where ? ' WHERE ' . implode(' AND ', $where) : '';
$countStmt = $pdo->prepare("SELECT COUNT(*) FROM refunds r JOIN orders o ON o.id = r.order_id JOIN visitors v ON v.id = o.visitor_id$whereSql");
$countStmt->execute($params);
$pager = pagination((int) $countStmt->fetchColumn(), 15, $page);

$stmt = $pdo->prepare(
    "SELECT r.*, o.order_code, o.total AS order_total, o.paid_at, v.name AS visitor_name, v.phone AS visitor_phone,
            u.name AS requester_name, a.name AS approver_name,
            (SELECT COUNT(*) FROM tickets t WHERE t.order_id = o.id AND t.status = 'used') AS used_tickets,
            (SELECT COUNT(*) FROM tickets t WHERE t.order_id = o.id) AS total_tickets
     FROM refunds r
     JOIN orders o ON o.id = r.order_id
     JOIN visitors v ON v.id = o.visitor_id
     LEFT JOIN users u ON u.id = r.requested_by
     LEFT JOIN users a ON a.id = r.approved_by
     $whereSql ORDER BY FIELD(r.status, 'requested','approved','processed','rejected'), r.created_at DESC
     LIMIT {$pager['per_page']} OFFSET {$pager['offset']}"
);
$stmt->execute($params);
$refunds = $stmt->fetchAll();

$stmt = $pdo->query("SELECT COUNT(*) total, COALESCE(SUM(amount),0) amount FROM refunds WHERE status IN ('requested','approved')");
$pending = $stmt->fetch();
$stmt = $pdo->query("SELECT COUNT(*) total, COALESCE(SUM(amount),0) amount FROM refunds WHERE status = 'processed'");
$processed = $stmt->fetch();

$pageTitle = 'Refund';
$pageSubtitle = 'Setujui atau tolak pengajuan pengembalian dana.';
$active = 'transactions/refunds';
require APP_ROOT . '/includes/layouts/admin_header.php';
?>
<div class="mb-5 flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
    <div>
        <p class="section-eyebrow">Transaksi</p>
        <h2 class="text-xl font-bold sm:text-2xl">Refund</h2>
        <p class="mt-0.5 text-xs text-muted">Refund yang disetujui akan membatalkan tiket dan mengembalikan stok.</p>
    </div>
    <a href="<?= e(url('admin/reports/refunds.php')) ?>" class="btn-outline btn-sm self-start"><?= icon('bar-chart', 'h-4 w-4') ?> Laporan refund</a>
</div>

<div class="grid gap-3 sm:grid-cols-3">
    <div class="stat-card"><span class="stat-icon bg-amber-100 text-amber-700"><?= icon('clock', 'h-5 w-5') ?></span><p class="mt-3 text-[10px] font-bold uppercase tracking-[0.14em] text-muted">Menunggu</p><p class="mt-0.5 text-xl font-bold"><?= (int) $pending['total'] ?></p><p class="mt-1 text-[11px] text-muted"><?= rupiah($pending['amount']) ?></p></div>
    <div class="stat-card"><span class="stat-icon bg-emerald-100 text-emerald-700"><?= icon('refund', 'h-5 w-5') ?></span><p class="mt-3 text-[10px] font-bold uppercase tracking-[0.14em] text-muted">Diproses</p><p class="mt-0.5 text-xl font-bold"><?= (int) $processed['total'] ?></p><p class="mt-1 text-[11px] text-muted"><?= rupiah($processed['amount']) ?></p></div>
    <div class="stat-card"><span class="stat-icon bg-brand-100 text-brand-700"><?= icon('shield', 'h-5 w-5') ?></span><p class="mt-3 text-[10px] font-bold uppercase tracking-[0.14em] text-muted">Aturan</p><p class="mt-0.5 text-sm font-bold">Tiket belum dipakai</p><p class="mt-1 text-[11px] text-muted">Refund otomatis ditolak jika ada tiket used.</p></div>
</div>

<form method="get" data-ajax-filter class="card mt-4 flex flex-col gap-2 p-3 sm:flex-row">
    <div class="relative flex-1">
        <span class="pointer-events-none absolute left-3 top-1/2 -translate-y-1/2 text-muted"><?= icon('search', 'h-4 w-4') ?></span>
        <input type="search" name="q" value="<?= e($q) ?>" class="input pl-9" placeholder="Kode refund, kode order, nama...">
    </div>
    <select name="status" class="input sm:w-44" data-auto-submit>
        <?php foreach (['requested' => 'Diminta', 'approved' => 'Disetujui', 'processed' => 'Diproses', 'rejected' => 'Ditolak'] as $key => $label): ?><option value="<?= e($key) ?>" <?= selected($status, $key) ?>><?= e($label) ?></option><?php endforeach; ?>
    </select>
    <button type="submit" class="btn-primary btn-sm"><?= icon('filter', 'h-4 w-4') ?> Filter</button>
</form>

<div class="mt-4 space-y-3">
    <?php foreach ($refunds as $refund): ?>
        <div class="card p-4">
            <div class="flex flex-col gap-3 lg:flex-row lg:items-start">
                <div class="min-w-0 flex-1">
                    <div class="flex flex-wrap items-center gap-2">
                        <p class="text-sm font-bold"><?= e($refund['refund_code']) ?></p>
                        <?= status_badge($refund['status']) ?>
                        <a href="<?= e(url('admin/transactions/order.php?id=' . (int) $refund['order_id'])) ?>" class="text-[11px] font-bold text-brand-700 hover:underline"><?= e($refund['order_code']) ?></a>
                    </div>
                    <p class="mt-1 text-xs text-muted"><?= e($refund['visitor_name']) ?> Â· <?= e($refund['visitor_phone'] ?: '-') ?> Â· diajukan <?= e(format_datetime($refund['created_at'])) ?><?= $refund['requester_name'] ? ' oleh ' . e($refund['requester_name']) : '' ?></p>
                    <p class="mt-2 rounded-xl bg-brand-50/60 p-3 text-[11px] leading-relaxed text-muted"><?= nl2br(e($refund['reason'])) ?></p>
                    <p class="mt-1 text-[10px] text-muted"><?= (int) $refund['used_tickets'] ?> dari <?= (int) $refund['total_tickets'] ?> tiket sudah dipakai<?= $refund['approver_name'] ? ' Â· diproses ' . e($refund['approver_name']) : '' ?></p>
                </div>
                <div class="shrink-0 lg:w-72">
                    <p class="text-lg font-bold text-brand-800"><?= rupiah($refund['amount']) ?></p>
                    <p class="text-[10px] text-muted">dari order <?= rupiah($refund['order_total']) ?></p>

                    <?php if (in_array($refund['status'], ['requested', 'approved'], true)): ?>
                        <form method="post" data-ajax-action class="mt-3 space-y-2">
                            <?= csrf_field() ?>
                            <input type="hidden" name="refund_id" value="<?= (int) $refund['id'] ?>">
                            <input type="text" name="note" class="input py-1.5 text-[11px]" placeholder="Catatan admin (opsional)">
                            <div class="flex gap-2">
                                <button type="submit" name="_action" value="approve" class="btn-primary btn-sm flex-1" <?= (int) $refund['used_tickets'] > 0 ? 'disabled title="Tiket sudah dipakai"' : '' ?>><?= icon('check', 'h-4 w-4') ?> Setujui</button>
                                <button type="submit" name="_action" value="reject" class="btn-outline btn-sm text-rose-600">Tolak</button>
                            </div>
                        </form>
                    <?php else: ?>
                        <p class="mt-2 text-[10px] text-muted">Diproses <?= e(format_datetime($refund['processed_at'])) ?></p>
                    <?php endif; ?>
                </div>
            </div>
        </div>
    <?php endforeach; ?>
    <?php if (!$refunds): ?><div class="empty-state"><span class="flex h-14 w-14 items-center justify-center rounded-2xl bg-emerald-100 text-emerald-600"><?= icon('check-circle', 'h-7 w-7') ?></span><h3 class="mt-4 text-base font-bold">Tidak ada refund</h3><p class="mt-1 text-sm text-muted">Tidak ada pengajuan pada filter ini.</p></div><?php endif; ?>
</div>
<?php if ($pager['pages'] > 1): ?><?php $self = 'admin/transactions/refunds.php'; require APP_ROOT . '/includes/partials/pagination.php'; ?><?php endif; ?>
<?php require APP_ROOT . '/includes/layouts/admin_footer.php'; ?>
