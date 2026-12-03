<?php

require_once dirname(__DIR__, 2) . '/config/config.php';
require_permission('orders.view');

$pdo = db();
$user = current_user();
$userId = (int) $user['id'];
$orderId = (int) ($_GET['id'] ?? 0);
$order = order_find($orderId);

if (!$order) {
    abort(404, 'Pesanan tidak ditemukan.');
}

if (is_post()) {
    csrf_verify();
    $action = (string) ($_POST['_action'] ?? '');

    try {
        if ($action === 'cancel') {
            cancel_order($orderId, trim((string) ($_POST['reason'] ?? 'Dibatalkan oleh staf')), $userId);
            flash_success('Pesanan dibatalkan dan stok dikembalikan.');
        }

        if ($action === 'verify_payment') {
            if (!user_can('payments.verify')) {
                throw new RuntimeException('Kamu tidak memiliki izin verifikasi pembayaran.');
            }

            $paymentId = (int) ($_POST['payment_id'] ?? 0);
            $stmt = $pdo->prepare('SELECT COUNT(*) FROM payments WHERE id = ? AND order_id = ? AND status = "pending"');
            $stmt->execute([$paymentId, $orderId]);

            if ((int) $stmt->fetchColumn() === 0) {
                throw new RuntimeException('Pembayaran tidak ditemukan atau sudah diproses.');
            }

            mark_order_paid($orderId, $paymentId, $userId, trim((string) ($_POST['note'] ?? 'Diverifikasi admin')));
            flash_success('Pembayaran diverifikasi dan e-tiket diterbitkan.');
        }

        if ($action === 'reject_payment') {
            if (!user_can('payments.verify')) {
                throw new RuntimeException('Kamu tidak memiliki izin verifikasi pembayaran.');
            }

            $paymentId = (int) ($_POST['payment_id'] ?? 0);
            $note = trim((string) ($_POST['note'] ?? 'Bukti pembayaran tidak valid'));
            $pdo->prepare('UPDATE payments SET status = "failed", notes = ?, verified_by = ?, verified_at = NOW() WHERE id = ? AND order_id = ? AND status = "pending"')
                ->execute([$note, $userId, $paymentId, $orderId]);
            flash_success('Pembayaran ditolak. Pembeli dapat mengunggah bukti baru.');
            log_activity('payments', 'reject', 'Pembayaran ditolak untuk ' . $order['order_code'], 'payment', $paymentId);
        }

        if ($action === 'refund') {
            if (!user_can('refunds.manage')) {
                throw new RuntimeException('Kamu tidak memiliki izin memproses refund.');
            }

            $refundId = request_refund($orderId, trim((string) ($_POST['reason'] ?? 'Refund dari admin')), $userId);
            flash_success('Pengajuan refund dibuat. Proses di menu Refund.');
            redirect('admin/transactions/refunds.php?q=' . urlencode($order['order_code']));
        }
    } catch (Throwable $e) {
        flash_error($e->getMessage());
    }

    redirect('admin/transactions/order.php?id=' . $orderId);
}

$items = order_items($orderId);
$tickets = order_tickets($orderId);

$stmt = $pdo->prepare(
    'SELECT p.*, pm.name AS method_name, pm.method_type, u.name AS verifier_name
     FROM payments p JOIN payment_methods pm ON pm.id = p.payment_method_id LEFT JOIN users u ON u.id = p.verified_by
     WHERE p.order_id = ? ORDER BY p.created_at DESC'
);
$stmt->execute([$orderId]);
$payments = $stmt->fetchAll();

$stmt = $pdo->prepare('SELECT r.*, u.name AS requester_name, a.name AS approver_name FROM refunds r LEFT JOIN users u ON u.id = r.requested_by LEFT JOIN users a ON a.id = r.approved_by WHERE r.order_id = ? ORDER BY r.created_at DESC');
$stmt->execute([$orderId]);
$refunds = $stmt->fetchAll();

$stmt = $pdo->prepare('SELECT * FROM promo_redemptions WHERE order_id = ? LIMIT 1');
$stmt->execute([$orderId]);
$redemption = $stmt->fetch();

$print = isset($_GET['print']) && (string) $_GET['print'] === '1';
$pageTitle = 'Detail Pesanan';
$pageSubtitle = $order['order_code'];
$active = 'transactions/orders';
$extraHead = '<style>@media print{#adminSidebar,header.sticky{display:none!important}.lg\\:pl-\\[264px\\]{padding-left:0!important}main{padding:0!important}.no-print{display:none!important}}</style>';
require APP_ROOT . '/includes/layouts/admin_header.php';
?>
<div class="mb-5 flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
    <div>
        <a href="<?= e(url('admin/transactions/orders.php')) ?>" class="no-print inline-flex items-center gap-1 text-xs font-semibold text-muted hover:text-brand-700"><?= icon('arrow-left', 'h-3.5 w-3.5') ?> Pesanan</a>
        <h2 class="mt-1 flex flex-wrap items-center gap-2 text-xl font-bold sm:text-2xl"><?= e($order['order_code']) ?> <?= status_badge($order['status']) ?></h2>
        <p class="mt-0.5 text-xs text-muted"><?= e(format_datetime($order['created_at'])) ?> · <?= e(status_label($order['channel'])) ?> · <?= e($order['cashier_name'] ? 'kasir ' . $order['cashier_name'] : 'pembelian mandiri') ?></p>
    </div>
    <div class="no-print flex flex-wrap items-center gap-2">
        <button type="button" class="btn-outline btn-sm" onclick="window.print()"><?= icon('printer', 'h-4 w-4') ?> Cetak</button>
        <?php if ($order['status'] === 'pending' && user_can('pos.use')): ?>
            <form method="post" data-ajax-action onsubmit="return confirm('Batalkan pesanan ini? Stok akan dikembalikan.')">
                <?= csrf_field() ?>
                <input type="hidden" name="_action" value="cancel">
                <input type="hidden" name="reason" value="Dibatalkan staf">
                <button type="submit" class="btn-outline btn-sm text-rose-600"><?= icon('x-circle', 'h-4 w-4') ?> Batalkan</button>
            </form>
        <?php endif; ?>
        <?php if ($order['status'] === 'paid' && user_can('refunds.manage') && !$refunds): ?>
            <form method="post" data-ajax-action onsubmit="return confirm('Buat pengajuan refund untuk pesanan ini?')">
                <?= csrf_field() ?>
                <input type="hidden" name="_action" value="refund">
                <input type="hidden" name="reason" value="Refund diproses admin">
                <button type="submit" class="btn-outline btn-sm"><?= icon('refund', 'h-4 w-4') ?> Ajukan refund</button>
            </form>
        <?php endif; ?>
    </div>
</div>

<?php if ($print): ?><script>window.addEventListener('load', () => window.print());</script><?php endif; ?>

<div class="grid gap-4 xl:grid-cols-[1.4fr_1fr] xl:items-start">
    <div class="space-y-4">
        <div class="card card-pad">
            <div class="flex flex-wrap items-start justify-between gap-3">
                <div>
                    <p class="text-[10px] font-bold uppercase tracking-[0.16em] text-muted">Pemesan</p>
                    <p class="mt-1 text-base font-bold"><?= e($order['visitor_name']) ?></p>
                    <p class="text-xs text-muted"><?= e($order['visitor_email'] ?: '-') ?> · <?= e($order['visitor_phone'] ?: '-') ?></p>
                </div>
                <div class="text-right">
                    <p class="text-[10px] font-bold uppercase tracking-[0.16em] text-muted">Total</p>
                    <p class="mt-1 text-2xl font-bold text-brand-800"><?= rupiah($order['total']) ?></p>
                    <?php if ((float) $order['discount'] > 0): ?><p class="text-[11px] text-emerald-600">Diskon <?= rupiah($order['discount']) ?><?= $order['promo_code'] ? ' · ' . e($order['promo_code']) : '' ?></p><?php endif; ?>
                </div>
            </div>

            <div class="mt-4 overflow-x-auto">
                <table class="table min-w-[520px]">
                    <thead><tr><th>Tiket</th><th>Harga</th><th>Qty</th><th class="text-right">Subtotal</th></tr></thead>
                    <tbody>
                    <?php foreach ($items as $item): ?>
                        <tr>
                            <td><p class="text-xs font-bold"><?= e($item['name']) ?></p><p class="text-[10px] text-muted"><?= e($item['event_title']) ?> · <?= e($item['category_name']) ?></p></td>
                            <td class="text-xs"><?= rupiah($item['unit_price']) ?></td>
                            <td class="text-xs font-semibold"><?= (int) $item['quantity'] ?></td>
                            <td class="text-right text-xs font-bold"><?= rupiah($item['subtotal']) ?></td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            </div>

            <div class="mt-4 ml-auto max-w-xs space-y-1.5 text-xs">
                <div class="flex justify-between text-muted"><span>Subtotal</span><span><?= rupiah($order['subtotal']) ?></span></div>
                <div class="flex justify-between text-muted"><span>Diskon</span><span>-<?= rupiah($order['discount']) ?></span></div>
                <div class="flex justify-between border-t border-line pt-1.5 text-sm font-bold"><span>Total</span><span><?= rupiah($order['total']) ?></span></div>
            </div>

            <?php if ($order['notes']): ?><p class="mt-4 rounded-xl bg-brand-50/70 p-3 text-[11px] leading-relaxed text-muted"><strong class="text-ink">Catatan:</strong> <?= nl2br(e($order['notes'])) ?></p><?php endif; ?>
        </div>

        <div class="card overflow-hidden">
            <div class="flex items-center justify-between border-b border-line/70 bg-brand-50/50 px-4 py-3">
                <div><p class="text-sm font-bold">E-tiket</p><p class="text-[11px] text-muted"><?= count($tickets) ?> tiket diterbitkan</p></div>
                <?php if (user_can('tickets.manage')): ?><a href="<?= e(url('admin/transactions/tickets.php?q=' . urlencode($order['order_code']))) ?>" class="text-[11px] font-bold text-brand-700 hover:underline">Kelola</a><?php endif; ?>
            </div>
            <div class="divide-y divide-line/60">
                <?php foreach ($tickets as $ticket): ?>
                    <div class="flex flex-col gap-2 px-4 py-3 sm:flex-row sm:items-center">
                        <div class="min-w-0 flex-1">
                            <p class="text-xs font-bold"><?= e($ticket['holder_name']) ?> <span class="text-[10px] font-normal text-muted">· <?= e($ticket['type_name']) ?></span></p>
                            <p class="font-mono text-[10px] tracking-wide text-muted"><?= e($ticket['ticket_code']) ?><?= $ticket['seat_number'] ? ' · ' . e(($ticket['zone_name'] ? $ticket['zone_name'] . ' ' : '') . $ticket['row_label'] . '-' . $ticket['seat_number']) : '' ?></p>
                        </div>
                        <div class="flex items-center gap-2"><?= status_badge($ticket['status']) ?><span class="text-[10px] text-muted"><?= e(format_datetime($ticket['issued_at'])) ?></span></div>
                    </div>
                <?php endforeach; ?>
                <?php if (!$tickets): ?><p class="px-4 py-8 text-center text-xs text-muted">Tiket terbit setelah pembayaran lunas.</p><?php endif; ?>
            </div>
        </div>

        <div class="card overflow-hidden">
            <div class="border-b border-line/70 bg-brand-50/50 px-4 py-3"><p class="text-sm font-bold">Pembayaran</p><p class="text-[11px] text-muted"><?= count($payments) ?> percobaan pembayaran</p></div>
            <div class="divide-y divide-line/60">
                <?php foreach ($payments as $payment): ?>
                    <div class="px-4 py-3">
                        <div class="flex flex-wrap items-center justify-between gap-2">
                            <div>
                                <p class="text-xs font-bold"><?= e($payment['method_name']) ?> · <?= rupiah($payment['amount']) ?></p>
                                <p class="text-[10px] text-muted"><?= e($payment['reference']) ?> · <?= e(format_datetime($payment['created_at'])) ?><?= $payment['verifier_name'] ? ' · oleh ' . e($payment['verifier_name']) : '' ?></p>
                            </div>
                            <?= status_badge($payment['status']) ?>
                        </div>
                        <?php if ($payment['proof_path'] && media($payment['proof_path'])): ?>
                            <a href="<?= e(media($payment['proof_path'])) ?>" target="_blank" rel="noopener" class="mt-2 inline-flex items-center gap-1.5 text-[11px] font-bold text-brand-700 hover:underline"><?= icon('image', 'h-3.5 w-3.5') ?> Lihat bukti transfer</a>
                        <?php endif; ?>
                        <?php if ($payment['notes']): ?><p class="mt-1 text-[10px] text-muted"><?= nl2br(e($payment['notes'])) ?></p><?php endif; ?>
                        <?php if ($payment['status'] === 'pending' && user_can('payments.verify')): ?>
                            <div class="mt-2 flex flex-wrap gap-2">
                                <form method="post" data-ajax-action class="flex flex-wrap items-center gap-2">
                                    <?= csrf_field() ?>
                                    <input type="hidden" name="_action" value="verify_payment">
                                    <input type="hidden" name="payment_id" value="<?= (int) $payment['id'] ?>">
                                    <input type="text" name="note" class="input py-1.5 text-[11px]" placeholder="Catatan verifikasi" value="Diverifikasi admin">
                                    <button type="submit" class="btn-primary btn-sm"><?= icon('check', 'h-4 w-4') ?> Verifikasi</button>
                                </form>
                                <form method="post" data-ajax-action onsubmit="return confirm('Tolak pembayaran ini?')">
                                    <?= csrf_field() ?>
                                    <input type="hidden" name="_action" value="reject_payment">
                                    <input type="hidden" name="payment_id" value="<?= (int) $payment['id'] ?>">
                                    <input type="hidden" name="note" value="Bukti pembayaran tidak valid">
                                    <button type="submit" class="btn-outline btn-sm text-rose-600">Tolak</button>
                                </form>
                            </div>
                        <?php endif; ?>
                    </div>
                <?php endforeach; ?>
                <?php if (!$payments): ?><p class="px-4 py-8 text-center text-xs text-muted">Belum ada pembayaran.</p><?php endif; ?>
            </div>
        </div>
    </div>

    <aside class="space-y-4">
        <div class="card card-pad">
            <h3 class="text-sm font-bold">Informasi pesanan</h3>
            <div class="mt-3 space-y-1">
                <div class="kv"><dt>Kode</dt><dd class="font-mono"><?= e($order['order_code']) ?></dd></div>
                <div class="kv"><dt>Channel</dt><dd><?= e(status_label($order['channel'])) ?></dd></div>
                <div class="kv"><dt>Dibuat</dt><dd><?= e(format_datetime($order['created_at'])) ?></dd></div>
                <div class="kv"><dt>Kedaluwarsa</dt><dd><?= e(format_datetime($order['expires_at'])) ?></dd></div>
                <div class="kv"><dt>Dibayar</dt><dd><?= e(format_datetime($order['paid_at'])) ?></dd></div>
                <div class="kv"><dt>Promo</dt><dd><?= e($order['promo_code'] ?: '-') ?></dd></div>
                <div class="kv"><dt>Kasir</dt><dd><?= e($order['cashier_name'] ?: '-') ?></dd></div>
            </div>
        </div>

        <?php if ($refunds): ?>
            <div class="card card-pad">
                <h3 class="text-sm font-bold">Refund</h3>
                <div class="mt-3 space-y-2">
                    <?php foreach ($refunds as $refund): ?>
                        <div class="rounded-xl border border-line p-3">
                            <div class="flex items-center justify-between gap-2"><p class="text-xs font-bold"><?= e($refund['refund_code']) ?></p><?= status_badge($refund['status']) ?></div>
                            <p class="mt-1 text-[10px] text-muted"><?= rupiah($refund['amount']) ?> · <?= e(format_datetime($refund['created_at'])) ?></p>
                            <p class="mt-1 text-[11px] leading-relaxed text-muted"><?= nl2br(e($refund['reason'])) ?></p>
                        </div>
                    <?php endforeach; ?>
                </div>
            </div>
        <?php endif; ?>

        <?php if ($order['status'] === 'pending' && user_can('payments.verify')): ?>
            <div class="no-print card card-pad bg-amber-50/60">
                <p class="flex items-center gap-2 text-xs font-bold text-amber-900"><?= icon('clock', 'h-4 w-4') ?> Menunggu pembayaran</p>
                <p class="mt-1 text-[11px] leading-relaxed text-amber-900/75">Verifikasi bukti transfer di panel pembayaran. E-tiket otomatis terbit setelah lunas.</p>
                <a href="<?= e(url('admin/transactions/payments.php?status=pending&q=' . urlencode($order['order_code']))) ?>" class="btn-primary btn-sm mt-3 w-full">Buka antrean pembayaran</a>
            </div>
        <?php endif; ?>

        <div class="no-print card card-pad bg-brand-50/60">
            <p class="flex items-center gap-2 text-xs font-bold text-brand-900"><?= icon('info', 'h-4 w-4') ?> Bantuan</p>
            <p class="mt-1 text-[11px] leading-relaxed text-brand-800/70">Gunakan menu Tiket untuk mencari QR, atau Scan Tiket saat proses masuk venue. Refund hanya dapat diproses jika tiket belum dipakai.</p>
        </div>
    </aside>
</div>
<?php require APP_ROOT . '/includes/layouts/admin_footer.php'; ?>
