<?php

require_once dirname(__DIR__) . '/config/config.php';
require_login();

$user = current_user();
$userId = (int) $user['id'];
$orderId = (int) ($_GET['order'] ?? 0);
$retry = isset($_GET['retry']);
$order = order_find($orderId);

if (!$order || (int) $order['user_id'] !== $userId) {
    abort(404, 'Pesanan tidak ditemukan.');
}

if ($order['status'] !== 'pending') {
    redirect('user/order.php?id=' . $orderId);
}

expire_pending_orders();
$order = order_find($orderId);

if ($order['status'] !== 'pending') {
    flash_info('Waktu pembayaran sudah habis. Silakan buat pesanan baru.');
    redirect('user/order.php?id=' . $orderId);
}

if (is_post()) {
    csrf_verify();
    $action = (string) ($_POST['_action'] ?? '');

    if ($action === 'cancel') {
        try {
            cancel_order($orderId, 'Dibatalkan oleh pembeli', $userId);
            flash_success('Pesanan dibatalkan dan stok tiket dikembalikan.');
        } catch (Throwable $e) {
            flash_error($e->getMessage());
        }
        redirect('user/orders.php');
    }

    if ($action === 'pay') {
        $methodId = (int) ($_POST['payment_method_id'] ?? 0);
        $reference = trim((string) ($_POST['reference'] ?? ''));

        try {
            $stmt = db()->prepare('SELECT * FROM payment_methods WHERE id = ? AND status = "active"');
            $stmt->execute([$methodId]);
            $method = $stmt->fetch();

            if (!$method || $method['method_type'] === 'cash') {
                throw new RuntimeException('Pilih metode pembayaran yang valid.');
            }

            $proof = upload_file('proof', 'proofs', [
                'image/jpeg' => 'jpg',
                'image/png' => 'png',
                'image/webp' => 'webp',
            ], 3_145_728);

            if (!$proof) {
                throw new RuntimeException('Bukti pembayaran wajib diunggah (JPG/PNG/WebP, maks 3 MB).');
            }

            create_payment($orderId, $methodId, $proof, $reference ?: null);
            flash_success('Bukti pembayaran diterima. Admin akan memverifikasi pesanan kamu.');
            redirect('user/order.php?id=' . $orderId);
        } catch (Throwable $e) {
            flash_error($e->getMessage());
        }
    }
}

$stmt = db()->prepare(
    'SELECT p.*, pm.name AS method_name, pm.method_type, pm.account_number, pm.account_name
     FROM payments p JOIN payment_methods pm ON pm.id = p.payment_method_id
     WHERE p.order_id = ? ORDER BY p.id DESC'
);
$stmt->execute([$orderId]);
$payments = $stmt->fetchAll();
$pendingPayment = null;

foreach ($payments as $payment) {
    if ($payment['status'] === 'pending') {
        $pendingPayment = $payment;
        break;
    }
}

$items = order_items($orderId);
$methods = db()->query("SELECT * FROM payment_methods WHERE status = 'active' AND method_type <> 'cash' ORDER BY FIELD(method_type,'transfer','ewallet','qris'), id")->fetchAll();
$selectedMethodId = (int) ($_SESSION['_checkout_method_' . $orderId] ?? ($methods[0]['id'] ?? 0));
$pageTitle = 'Pembayaran';
$active = 'tickets';
require APP_ROOT . '/includes/layouts/user_header.php';
?>
<div class="flex flex-col gap-3 sm:flex-row sm:items-end sm:justify-between">
    <div>
        <p class="section-eyebrow">Langkah 3 dari 3</p>
        <h1 class="mt-1 text-2xl font-bold tracking-tight sm:text-3xl">Selesaikan pembayaran</h1>
        <p class="mt-1 text-sm text-muted">Pesanan <span class="font-bold text-ink"><?= e($order['order_code']) ?></span></p>
    </div>
    <div class="flex items-center gap-2 rounded-xl border border-amber-200 bg-amber-50 px-3 py-2 text-xs font-bold text-amber-800">
        <?= icon('clock', 'h-4 w-4') ?> Bayar dalam <span data-countdown="<?= e($order['expires_at']) ?>" data-reload="1" class="tabular-nums">--:--</span>
    </div>
</div>

<div class="mt-5 grid gap-5 lg:grid-cols-[1.4fr_1fr] lg:items-start">
    <div class="space-y-4">
        <?php if ($pendingPayment && !$retry): ?>
            <div class="card card-pad">
                <div class="flex items-start gap-3">
                    <span class="flex h-11 w-11 shrink-0 items-center justify-center rounded-2xl bg-amber-100 text-amber-700"><?= icon('clock', 'h-5 w-5') ?></span>
                    <div class="flex-1">
                        <h2 class="text-base font-bold">Menunggu verifikasi admin</h2>
                        <p class="mt-1 text-sm text-muted">Bukti pembayaran kamu sudah diterima. Admin akan memeriksa dan menerbitkan e-ticket setelah pembayaran valid.</p>
                    </div>
                </div>
                <dl class="mt-4 grid gap-x-6 gap-y-1 border-t border-line/70 pt-3 sm:grid-cols-2">
                    <div class="kv"><dt>Metode</dt><dd><?= e($pendingPayment['method_name']) ?></dd></div>
                    <div class="kv"><dt>Jumlah</dt><dd><?= rupiah($pendingPayment['amount']) ?></dd></div>
                    <div class="kv"><dt>Referensi</dt><dd><?= e($pendingPayment['reference']) ?></dd></div>
                    <div class="kv"><dt>Diunggah</dt><dd><?= e(format_datetime($pendingPayment['created_at'])) ?></dd></div>
                </dl>
                <?php if ($pendingPayment['proof_path']): ?>
                    <a href="<?= e(media($pendingPayment['proof_path']) ?: '#') ?>" target="_blank" rel="noopener" class="mt-3 inline-flex items-center gap-2 text-xs font-bold text-brand-700 hover:underline"><?= icon('image', 'h-4 w-4') ?> Lihat bukti pembayaran</a>
                <?php endif; ?>
                <div class="mt-5 flex flex-wrap gap-2">
                    <a href="<?= e(url('user/order.php?id=' . $orderId)) ?>" class="btn-primary btn-sm">Lihat pesanan</a>
                    <a href="<?= e(url('user/payment.php?order=' . $orderId . '&retry=1')) ?>" class="btn-outline btn-sm">Unggah ulang bukti</a>
                </div>
            </div>
        <?php else: ?>
            <form method="post" enctype="multipart/form-data" class="card card-pad space-y-5">
                <?= csrf_field() ?>
                <input type="hidden" name="_action" value="pay">
                <div>
                    <h2 class="text-base font-bold">1. Pilih metode pembayaran</h2>
                    <div class="mt-3 grid gap-2 sm:grid-cols-2">
                        <?php foreach ($methods as $method): ?>
                            <label class="flex cursor-pointer items-start gap-3 rounded-2xl border border-line bg-white p-3.5 transition has-[:checked]:border-brand-500 has-[:checked]:bg-brand-50 has-[:checked]:ring-2 has-[:checked]:ring-brand-500/20">
                                <input type="radio" name="payment_method_id" value="<?= (int) $method['id'] ?>" class="mt-1 h-4 w-4 border-brand-300 text-brand-700 focus:ring-brand-500" <?= (int) $method['id'] === $selectedMethodId ? 'checked' : '' ?> required>
                                <span class="flex-1">
                                    <span class="block text-xs font-bold"><?= e($method['name']) ?></span>
                                    <?php if ($method['account_number']): ?>
                                        <span class="mt-1 flex items-center gap-1 text-[11px] text-muted">
                                            <?= e($method['account_number']) ?>
                                            <button type="button" class="rounded p-0.5 text-brand-600 hover:bg-brand-100" data-copy="<?= e($method['account_number']) ?>" aria-label="Salin nomor"><?= icon('copy', 'h-3 w-3') ?></button>
                                        </span>
                                        <span class="block text-[10px] text-muted">a.n. <?= e($method['account_name']) ?></span>
                                    <?php endif; ?>
                                </span>
                            </label>
                        <?php endforeach; ?>
                    </div>
                </div>

                <div class="rounded-2xl bg-brand-50/60 p-4 text-xs leading-relaxed text-brand-900">
                    <?= icon('info', 'inline h-4 w-4 text-brand-600') ?>
                    Transfer <strong>tepat sesuai total</strong> ke rekening metode yang dipilih, lalu unggah bukti. Pembayaran diverifikasi manual oleh admin.
                </div>

                <div>
                    <h2 class="text-base font-bold">2. Unggah bukti pembayaran</h2>
                    <div class="mt-3">
                        <label class="label" for="proof">Bukti transfer / e-wallet <span class="text-pink">*</span></label>
                        <input type="file" id="proof" name="proof" accept="image/jpeg,image/png,image/webp" class="block w-full rounded-xl border border-dashed border-brand-300 bg-brand-50/40 p-4 text-xs text-muted file:mr-3 file:rounded-lg file:border-0 file:bg-brand-700 file:px-4 file:py-2 file:text-xs file:font-semibold file:text-white" required>
                        <p class="hint">JPG, PNG, atau WebP. Maksimal 3 MB. Pastikan nominal dan tanggal terlihat jelas.</p>
                    </div>
                    <div class="mt-3">
                        <label class="label" for="reference">Nomor referensi (opsional)</label>
                        <input type="text" id="reference" name="reference" class="input" placeholder="Contoh: TRX-123456">
                    </div>
                </div>

                <div class="flex flex-wrap items-center gap-2 border-t border-line pt-5">
                    <button type="submit" class="btn-primary">Kirim bukti pembayaran <?= icon('upload', 'h-4 w-4') ?></button>
                    <button type="submit" form="cancel-order-form" class="btn-ghost text-rose-600" data-confirm="Batalkan pesanan ini? Stok tiket akan dilepas.">Batalkan pesanan</button>
                </div>
            </form>
        <?php endif; ?>
    </div>

    <aside class="card card-pad lg:sticky lg:top-24">
        <div class="flex items-center justify-between">
            <h2 class="text-base font-bold">Detail pesanan</h2>
            <?= status_badge($order['status']) ?>
        </div>
        <div class="mt-4 space-y-3">
            <?php foreach ($items as $item): ?>
                <div class="flex items-start gap-2">
                    <span class="mt-1 h-8 w-1.5 shrink-0 rounded-full" style="background: <?= e($item['color']) ?>"></span>
                    <div class="min-w-0 flex-1">
                        <p class="truncate text-xs font-bold"><?= e($item['event_title']) ?></p>
                        <p class="text-[11px] text-muted"><?= e($item['name']) ?> × <?= (int) $item['quantity'] ?></p>
                    </div>
                    <p class="text-xs font-semibold"><?= rupiah($item['subtotal']) ?></p>
                </div>
            <?php endforeach; ?>
        </div>
        <dl class="mt-4 space-y-2 border-t border-line pt-3 text-sm">
            <div class="flex justify-between"><dt class="text-muted">Subtotal</dt><dd><?= rupiah($order['subtotal']) ?></dd></div>
            <?php if ((float) $order['discount'] > 0): ?><div class="flex justify-between text-emerald-600"><dt>Diskon</dt><dd>− <?= rupiah($order['discount']) ?></dd></div><?php endif; ?>
            <div class="flex items-end justify-between border-t border-line pt-3"><dt class="text-xs font-bold uppercase tracking-wide text-muted">Total</dt><dd class="text-lg font-bold text-brand-800"><?= rupiah($order['total']) ?></dd></div>
        </dl>
        <div class="mt-4 rounded-xl bg-brand-50 p-3 text-[11px] text-muted">
            <p class="font-bold text-ink"><?= e($order['visitor_name']) ?></p>
            <p><?= e($order['visitor_email']) ?></p>
            <p><?= e($order['visitor_phone']) ?></p>
        </div>
    </aside>
</div>

<form id="cancel-order-form" method="post" class="hidden">
    <?= csrf_field() ?>
    <input type="hidden" name="_action" value="cancel">
</form>
<?php require APP_ROOT . '/includes/layouts/user_footer.php'; ?>
