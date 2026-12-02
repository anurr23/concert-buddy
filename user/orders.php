<?php

require_once dirname(__DIR__) . '/config/config.php';
require_login();

$user = current_user();
$userId = (int) $user['id'];

if (is_post()) {
    csrf_verify();
    $action = (string) ($_POST['_action'] ?? '');
    $orderId = (int) ($_POST['order_id'] ?? 0);
    $order = order_find($orderId);

    if (!$order || (int) $order['user_id'] !== $userId) {
        abort(404, 'Pesanan tidak ditemukan.');
    }

    if ($action === 'cancel') {
        try {
            cancel_order($orderId, 'Dibatalkan oleh pembeli', $userId);
            flash_success('Pesanan dibatalkan.');
        } catch (Throwable $e) {
            flash_error($e->getMessage());
        }
        redirect('user/orders.php');
    }
}

expire_pending_orders();

$status = trim((string) ($_GET['status'] ?? ''));
$page = max(1, (int) ($_GET['page'] ?? 1));
$where = 'o.user_id = ?';
$params = [$userId];

if (in_array($status, ['pending', 'paid', 'cancelled', 'refunded'], true)) {
    $where .= ' AND o.status = ?';
    $params[] = $status;
}

$countStmt = db()->prepare("SELECT COUNT(*) FROM orders o WHERE $where");
$countStmt->execute($params);
$pager = pagination((int) $countStmt->fetchColumn(), 8, $page);

$stmt = db()->prepare(
    "SELECT o.* FROM orders o WHERE $where ORDER BY o.created_at DESC LIMIT {$pager['per_page']} OFFSET {$pager['offset']}"
);
$stmt->execute($params);
$orders = $stmt->fetchAll();

$pageTitle = 'Riwayat Pesanan';
$active = 'tickets';
require APP_ROOT . '/includes/layouts/user_header.php';
?>
<div class="flex flex-col gap-3 sm:flex-row sm:items-end sm:justify-between">
    <div>
        <p class="section-eyebrow">Akun saya</p>
        <h1 class="mt-1 text-2xl font-bold tracking-tight sm:text-3xl">Riwayat pesanan</h1>
        <p class="mt-1 text-sm text-muted">Pantau status pembayaran, refund, dan tiket kamu.</p>
    </div>
    <a href="<?= e(url('user/tickets.php')) ?>" class="btn-primary btn-sm self-start"><?= icon('ticket', 'h-4 w-4') ?> Tiket saya</a>
</div>

<div class="nav-scroll mt-5">
    <?php foreach (['' => 'Semua', 'pending' => 'Menunggu bayar', 'paid' => 'Lunas', 'cancelled' => 'Dibatalkan', 'refunded' => 'Refund'] as $key => $label): ?>
        <a href="<?= e(url('user/orders.php' . ($key !== '' ? '?status=' . $key : ''))) ?>" class="chip <?= $status === $key ? 'chip-active' : '' ?>"><?= e($label) ?></a>
    <?php endforeach; ?>
</div>

<div class="mt-5 space-y-3">
    <?php foreach ($orders as $order): ?>
        <?php $items = order_items((int) $order['id']); $first = $items[0] ?? null; ?>
        <div class="card overflow-hidden">
            <div class="flex flex-wrap items-center justify-between gap-2 border-b border-line/70 bg-brand-50/40 px-4 py-3">
                <div class="flex flex-wrap items-center gap-2">
                    <span class="text-xs font-bold text-ink"><?= e($order['order_code']) ?></span>
                    <?= status_badge($order['status']) ?>
                    <span class="badge bg-white text-muted"><?= e(status_label($order['channel'])) ?></span>
                </div>
                <span class="text-[11px] text-muted"><?= e(format_datetime($order['created_at'])) ?></span>
            </div>
            <div class="flex flex-col gap-4 p-4 sm:flex-row sm:items-center">
                <div class="flex min-w-0 flex-1 items-center gap-3">
                    <span class="flex h-12 w-12 shrink-0 items-center justify-center rounded-2xl bg-brand-100 text-brand-700"><?= icon('ticket', 'h-5 w-5') ?></span>
                    <div class="min-w-0">
                        <p class="truncate text-sm font-bold"><?= e($first['event_title'] ?? 'Pesanan tiket') ?></p>
                        <p class="truncate text-xs text-muted"><?= e($first['name'] ?? '') ?><?= count($items) > 1 ? ' + ' . (count($items) - 1) . ' tiket lain' : '' ?></p>
                        <p class="text-[11px] text-muted"><?= e($first['venue_name'] ?? '') ?> · <?= e(format_date($first['start_at'] ?? null)) ?></p>
                    </div>
                </div>
                <div class="flex items-center justify-between gap-4 sm:justify-end">
                    <div class="text-right">
                        <p class="text-[10px] uppercase tracking-wide text-muted">Total</p>
                        <p class="text-sm font-bold text-brand-800"><?= rupiah($order['total']) ?></p>
                    </div>
                    <div class="flex flex-wrap gap-1.5">
                        <a href="<?= e(url('user/order.php?id=' . (int) $order['id'])) ?>" class="btn-outline btn-sm">Detail</a>
                        <?php if ($order['status'] === 'pending'): ?>
                            <a href="<?= e(url('user/payment.php?order=' . (int) $order['id'])) ?>" class="btn-primary btn-sm">Bayar</a>
                        <?php elseif ($order['status'] === 'paid'): ?>
                            <a href="<?= e(url('user/tickets.php?order=' . (int) $order['id'])) ?>" class="btn-primary btn-sm">Lihat tiket</a>
                        <?php endif; ?>
                    </div>
                </div>
            </div>
            <?php if ($order['status'] === 'pending' && $order['expires_at']): ?>
                <div class="border-t border-line/60 bg-amber-50/60 px-4 py-2 text-[11px] font-medium text-amber-800">
                    <?= icon('clock', 'inline h-3.5 w-3.5') ?> Selesaikan pembayaran dalam <span data-countdown="<?= e($order['expires_at']) ?>" class="font-bold tabular-nums">--:--</span>
                </div>
            <?php endif; ?>
        </div>
    <?php endforeach; ?>
</div>

<?php if (!$orders): ?>
    <?php
    $title = $status === '' ? 'Belum ada pesanan' : 'Tidak ada pesanan dengan status ini';
    $message = 'Mulai jelajahi konser dan pesan tiket pertamamu.';
    $iconName = 'receipt';
    $action = '<a href="' . e(url('user/search.php')) . '" class="btn-primary btn-sm">Cari konser</a>';
    require APP_ROOT . '/includes/partials/empty.php';
    ?>
<?php endif; ?>

<?php if ($pager['pages'] > 1): ?>
    <?php $self = 'user/orders.php'; require APP_ROOT . '/includes/partials/pagination.php'; ?>
<?php endif; ?>
<?php require APP_ROOT . '/includes/layouts/user_footer.php'; ?>
