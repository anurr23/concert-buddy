<?php

require_once dirname(__DIR__) . '/config/config.php';
require_login();

$user = current_user();
$userId = (int) $user['id'];
$orderId = (int) ($_GET['id'] ?? 0);
$order = order_find($orderId);

if (!$order || (int) $order['user_id'] !== $userId) {
    abort(404, 'Pesanan tidak ditemukan.');
}

if (is_post()) {
    csrf_verify();
    $action = (string) ($_POST['_action'] ?? '');

    if ($action === 'cancel') {
        try {
            cancel_order($orderId, 'Dibatalkan oleh pembeli', $userId);
            flash_success('Pesanan dibatalkan.');
        } catch (Throwable $e) {
            flash_error($e->getMessage());
        }
        redirect('user/order.php?id=' . $orderId);
    }

    if ($action === 'refund') {
        try {
            $reason = trim((string) ($_POST['reason'] ?? ''));
            if (mb_strlen($reason) < 10) {
                throw new RuntimeException('Alasan refund minimal 10 karakter.');
            }
            request_refund($orderId, $reason, $userId);
            flash_success('Pengajuan refund dikirim. Admin akan meninjau dalam 1-2 hari kerja.');
        } catch (Throwable $e) {
            flash_error($e->getMessage());
        }
        redirect('user/order.php?id=' . $orderId);
    }
}

$items = order_items($orderId);
$tickets = order_tickets($orderId);

$stmt = db()->prepare('SELECT p.*, pm.name AS method_name, pm.method_type FROM payments p JOIN payment_methods pm ON pm.id = p.payment_method_id WHERE p.order_id = ? ORDER BY p.id DESC');
$stmt->execute([$orderId]);
$payments = $stmt->fetchAll();

$stmt = db()->prepare('SELECT * FROM refunds WHERE order_id = ? ORDER BY id DESC');
$stmt->execute([$orderId]);
$refunds = $stmt->fetchAll();

$openRefund = false;
foreach ($refunds as $refund) {
    if (in_array($refund['status'], ['requested', 'approved'], true)) {
        $openRefund = true;
    }
}

$refundWindow = (int) setting('refund_window_days', 7);
$refundEligible = $order['status'] === 'paid' && !$openRefund && $order['paid_at'] && strtotime($order['paid_at']) >= strtotime('-' . $refundWindow . ' days');

$pageTitle = 'Detail Pesanan';
$active = 'tickets';
require APP_ROOT . '/includes/layouts/user_header.php';
?>
<div class="flex flex-col gap-3 sm:flex-row sm:items-end sm:justify-between">
    <div>
        <a href="<?= e(url('user/orders.php')) ?>" class="inline-flex items-center gap-1 text-xs font-semibold text-muted hover:text-brand-700"><?= icon('arrow-left', 'h-3.5 w-3.5') ?> Riwayat pesanan</a>
        <h1 class="mt-1 text-2xl font-bold tracking-tight sm:text-3xl"><?= e($order['order_code']) ?></h1>
        <p class="mt-1 text-sm text-muted">Dibuat <?= e(format_datetime($order['created_at'])) ?> · <?= e(status_label($order['channel'])) ?></p>
    </div>
    <div class="flex flex-wrap items-center gap-2">
        <?= status_badge($order['status']) ?>
        <button type="button" class="btn-outline btn-sm no-print" onclick="window.print()"><?= icon('printer', 'h-4 w-4') ?> Cetak</button>
        <?php if ($order['status'] === 'pending'): ?>
            <a href="<?= e(url('user/payment.php?order=' . $orderId)) ?>" class="btn-primary btn-sm no-print">Bayar sekarang</a>
        <?php endif; ?>
    </div>
</div>

<?php if ($order['status'] === 'pending'): ?>
    <div class="mt-4 flex flex-wrap items-center justify-between gap-3 rounded-2xl border border-amber-200 bg-amber-50 px-4 py-3 text-sm text-amber-900">
        <span class="flex items-center gap-2 font-semibold"><?= icon('clock', 'h-4 w-4') ?> Selesaikan pembayaran dalam <span data-countdown="<?= e($order['expires_at']) ?>" data-reload="1" class="tabular-nums">--:--</span></span>
        <form method="post" data-ajax-action class="no-print"><?= csrf_field() ?><input type="hidden" name="_action" value="cancel"><button type="submit" class="text-xs font-bold text-rose-600 hover:underline" data-confirm="Batalkan pesanan ini?">Batalkan pesanan</button></form>
    </div>
<?php elseif ($order['status'] === 'refunded'): ?>
    <div class="mt-4 rounded-2xl border border-purple-200 bg-purple-50 px-4 py-3 text-sm font-medium text-purple-800"><?= icon('refund', 'inline h-4 w-4') ?> Pesanan ini sudah direfund. Tiket terkait tidak berlaku lagi.</div>
<?php elseif ($order['status'] === 'cancelled'): ?>
    <div class="mt-4 rounded-2xl border border-rose-200 bg-rose-50 px-4 py-3 text-sm font-medium text-rose-800"><?= icon('x-circle', 'inline h-4 w-4') ?> Pesanan dibatalkan. Stok tiket sudah dikembalikan.</div>
<?php endif; ?>

<div class="mt-5 grid grid-cols-1 gap-5 lg:grid-cols-[1.5fr_1fr] lg:items-start">
    <div class="space-y-4">
        <div class="card card-pad">
            <h2 class="text-sm font-bold">Tiket dalam pesanan</h2>
            <div class="mt-4 space-y-3">
                <?php foreach ($items as $item): ?>
                    <div class="flex items-start gap-3 rounded-2xl bg-brand-50/50 p-3.5">
                        <span class="mt-1 h-10 w-1.5 shrink-0 rounded-full" style="background: <?= e($item['color']) ?>"></span>
                        <div class="min-w-0 flex-1">
                            <p class="text-sm font-bold"><?= e($item['event_title']) ?></p>
                            <p class="text-[11px] text-muted"><?= e($item['name']) ?> · <?= (int) $item['quantity'] ?> tiket · <?= e($item['venue_name']) ?>, <?= e($item['city']) ?></p>
                            <p class="mt-1 text-[11px] text-muted"><?= e(format_datetime($item['start_at'])) ?></p>
                        </div>
                        <p class="text-xs font-bold"><?= rupiah($item['subtotal']) ?></p>
                    </div>
                <?php endforeach; ?>
            </div>
        </div>

        <?php if ($tickets): ?>
            <div class="card card-pad">
                <div class="flex items-center justify-between">
                    <h2 class="text-sm font-bold">E-ticket</h2>
                    <a href="<?= e(url('user/tickets.php?order=' . $orderId)) ?>" class="text-[11px] font-bold text-brand-700 hover:underline">Buka semua</a>
                </div>
                <div class="mt-3 grid gap-2 sm:grid-cols-2">
                    <?php foreach ($tickets as $ticket): ?>
                        <a href="<?= e(url('user/ticket.php?code=' . urlencode($ticket['ticket_code']))) ?>" class="flex items-center gap-3 rounded-xl border border-line p-3 transition hover:border-brand-300 hover:bg-brand-50">
                            <span class="flex h-10 w-10 items-center justify-center rounded-xl bg-brand-100 text-brand-700"><?= icon('qr', 'h-5 w-5') ?></span>
                            <span class="min-w-0 flex-1">
                                <span class="block truncate text-xs font-bold"><?= e($ticket['type_name']) ?></span>
                                <span class="block text-[10px] text-muted"><?= e($ticket['ticket_code']) ?></span>
                            </span>
                            <?= status_badge($ticket['status']) ?>
                        </a>
                    <?php endforeach; ?>
                </div>
            </div>
        <?php endif; ?>

        <div class="card card-pad">
            <h2 class="text-sm font-bold">Pembayaran</h2>
            <?php if (!$payments): ?>
                <p class="mt-3 text-xs text-muted">Belum ada pembayaran. <a class="link" href="<?= e(url('user/payment.php?order=' . $orderId)) ?>">Bayar sekarang</a>.</p>
            <?php endif; ?>
            <div class="mt-3 space-y-2">
                <?php foreach ($payments as $payment): ?>
                    <div class="flex items-center gap-3 rounded-xl border border-line p-3">
                        <span class="flex h-9 w-9 items-center justify-center rounded-xl bg-brand-100 text-brand-700"><?= icon('credit-card', 'h-4 w-4') ?></span>
                        <div class="min-w-0 flex-1">
                            <p class="text-xs font-bold"><?= e($payment['method_name']) ?></p>
                            <p class="text-[10px] text-muted"><?= e($payment['reference']) ?> · <?= e(format_datetime($payment['created_at'])) ?></p>
                        </div>
                        <div class="text-right">
                            <?= status_badge($payment['status']) ?>
                            <?php if ($payment['proof_path']): ?><a href="<?= e(media($payment['proof_path']) ?: '#') ?>" target="_blank" rel="noopener" class="mt-1 block text-[10px] font-bold text-brand-700 hover:underline">Lihat bukti</a><?php endif; ?>
                        </div>
                    </div>
                <?php endforeach; ?>
            </div>
        </div>

        <?php if ($refunds): ?>
            <div class="card card-pad">
                <h2 class="text-sm font-bold">Refund</h2>
                <div class="mt-3 space-y-2">
                    <?php foreach ($refunds as $refund): ?>
                        <div class="rounded-xl border border-line p-3">
                            <div class="flex items-center justify-between gap-2"><p class="text-xs font-bold"><?= e($refund['refund_code']) ?></p><?= status_badge($refund['status']) ?></div>
                            <p class="mt-1 text-[11px] text-muted"><?= e($refund['reason']) ?></p>
                            <p class="mt-1 text-[10px] text-muted">Diajukan <?= e(format_datetime($refund['created_at'])) ?> · <?= rupiah($refund['amount']) ?></p>
                        </div>
                    <?php endforeach; ?>
                </div>
            </div>
        <?php endif; ?>
    </div>

    <aside class="card card-pad lg:sticky lg:top-24">
        <h2 class="text-base font-bold">Ringkasan</h2>
        <dl class="mt-4 space-y-2 text-sm">
            <div class="flex justify-between"><dt class="text-muted">Subtotal</dt><dd><?= rupiah($order['subtotal']) ?></dd></div>
            <?php if ((float) $order['discount'] > 0): ?><div class="flex justify-between text-emerald-600"><dt>Diskon <?= e($order['promo_code'] ?: '') ?></dt><dd>− <?= rupiah($order['discount']) ?></dd></div><?php endif; ?>
            <div class="flex items-end justify-between border-t border-line pt-3"><dt class="text-xs font-bold uppercase tracking-wide text-muted">Total</dt><dd class="text-xl font-bold text-brand-800"><?= rupiah($order['total']) ?></dd></div>
        </dl>
        <div class="mt-4 space-y-1 rounded-xl bg-brand-50/60 p-3 text-xs">
            <p class="font-bold"><?= e($order['visitor_name']) ?></p>
            <p class="text-muted"><?= e($order['visitor_email']) ?></p>
            <p class="text-muted"><?= e($order['visitor_phone']) ?></p>
        </div>

        <?php if ($order['status'] === 'paid'): ?>
            <div class="mt-4 border-t border-line pt-4">
                <?php if ($openRefund): ?>
                    <p class="rounded-xl bg-amber-50 p-3 text-[11px] font-medium text-amber-800"><?= icon('clock', 'inline h-3.5 w-3.5') ?> Pengajuan refund sedang ditinjau admin.</p>
                <?php elseif ($refundEligible): ?>
                    <button type="button" class="btn-outline btn-sm w-full no-print" data-modal-open="refundModal"><?= icon('refund', 'h-4 w-4') ?> Ajukan refund</button>
                    <p class="mt-2 text-center text-[10px] text-muted">Refund dapat diajukan maksimal <?= $refundWindow ?> hari setelah pembayaran.</p>
                <?php else: ?>
                    <p class="text-center text-[10px] text-muted">Masa pengajuan refund sudah berakhir.</p>
                <?php endif; ?>
            </div>
        <?php endif; ?>

        <div class="mt-4 rounded-xl bg-brand-50 p-3 text-[11px] leading-relaxed text-muted">
            <?= icon('shield', 'inline h-3.5 w-3.5 text-brand-600') ?> Simpan halaman ini sebagai bukti transaksi. E-ticket dapat diakses kapan saja dari menu Tiket Saya.
        </div>
    </aside>
</div>

<?php if ($refundEligible): ?>
    <div id="refundModal" class="modal-backdrop hidden" data-modal aria-hidden="true">
        <div class="modal-panel">
            <div class="flex items-start justify-between">
                <div><h2 class="text-lg font-bold">Ajukan refund</h2><p class="mt-1 text-xs text-muted">Order <?= e($order['order_code']) ?> · <?= rupiah($order['total']) ?></p></div>
                <button type="button" class="rounded-lg p-2 text-muted hover:bg-brand-50" data-modal-close><?= icon('x', 'h-5 w-5') ?></button>
            </div>
            <form method="post" data-ajax-action class="mt-4">
                <?= csrf_field() ?>
                <input type="hidden" name="_action" value="refund">
                <label class="label" for="reason">Alasan refund</label>
                <textarea id="reason" name="reason" rows="4" class="input" placeholder="Ceritakan alasan kamu (minimal 10 karakter)..." required></textarea>
                <p class="hint">Tiket yang sudah dipakai tidak dapat direfund. Dana dikembalikan maksimal 3 hari kerja setelah disetujui.</p>
                <div class="mt-4 flex gap-2">
                    <button type="submit" class="btn-primary">Kirim pengajuan</button>
                    <button type="button" class="btn-ghost" data-modal-close>Batal</button>
                </div>
            </form>
        </div>
    </div>
<?php endif; ?>
<?php require APP_ROOT . '/includes/layouts/user_footer.php'; ?>
