<?php

require_once dirname(__DIR__, 2) . '/config/config.php';
require_permission('pos.use');

$user = current_user();
$userId = (int) $user['id'];
$eventId = (int) ($_GET['event'] ?? $_POST['event_id'] ?? 0);

$events = db()->query(
    "SELECT e.id, e.title, e.start_at, v.name AS venue_name, v.city
     FROM events e JOIN venues v ON v.id = e.venue_id
     WHERE e.status IN ('published','on_sale','ongoing') AND (e.sales_end_at IS NULL OR e.sales_end_at >= NOW())
     ORDER BY e.start_at ASC"
)->fetchAll();

if ($eventId <= 0 && $events) {
    $eventId = (int) $events[0]['id'];
}

$event = null;
$types = [];

if ($eventId > 0) {
    $stmt = db()->prepare('SELECT e.*, v.name AS venue_name, v.city FROM events e JOIN venues v ON v.id = e.venue_id WHERE e.id = ? LIMIT 1');
    $stmt->execute([$eventId]);
    $event = $stmt->fetch() ?: null;

    if ($event) {
        $stmt = db()->prepare(
            'SELECT ett.*, tc.name AS category_name, tc.color
             FROM event_ticket_types ett JOIN ticket_categories tc ON tc.id = ett.ticket_category_id
             WHERE ett.event_id = ? AND ett.status = "active" ORDER BY ett.price ASC'
        );
        $stmt->execute([$eventId]);
        $types = $stmt->fetchAll();
    }
}

$cashMethods = db()->query("SELECT * FROM payment_methods WHERE status = 'active' AND method_type = 'cash' ORDER BY name")->fetchAll();

if (is_post()) {
    csrf_verify();
    $items = [];

    foreach ((array) ($_POST['items'] ?? []) as $typeId => $qty) {
        $qty = (int) $qty;
        if ($qty > 0) {
            $items[(int) $typeId] = $qty;
        }
    }

    $name = trim((string) ($_POST['visitor_name'] ?? ''));
    $phone = preg_replace('/[^0-9+]/', '', (string) ($_POST['visitor_phone'] ?? ''));
    $email = strtolower(trim((string) ($_POST['visitor_email'] ?? '')));
    $methodId = (int) ($_POST['payment_method_id'] ?? 0);
    $promoCode = strtoupper(trim((string) ($_POST['promo_code'] ?? '')));
    $notes = trim((string) ($_POST['notes'] ?? ''));
    $errors = [];

    if (!$event) {
        $errors[] = 'Event tidak ditemukan.';
    }
    if (!$items) {
        $errors[] = 'Pilih minimal satu tiket.';
    }
    if (mb_strlen($name) < 3) {
        $errors[] = 'Nama pembeli minimal 3 karakter.';
    }
    if (strlen($phone) < 9) {
        $errors[] = 'Nomor HP minimal 9 digit.';
    }
    if ($email !== '' && !filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $errors[] = 'Format email tidak valid.';
    }
    if (!$cashMethods) {
        $errors[] = 'Belum ada metode pembayaran tunai yang aktif.';
    }

    if (!$errors) {
        try {
            $order = create_order([
                'channel' => 'pos',
                'items' => $items,
                'user_id' => null,
                'visitor' => ['name' => $name, 'email' => $email, 'phone' => $phone],
                'promo_code' => $promoCode,
                'notes' => $notes ?: 'Transaksi POS oleh ' . $user['name'],
                'created_by' => $userId,
            ]);

            pay_order_pos((int) $order['id'], $methodId ?: (int) $cashMethods[0]['id']);
            flash_success('Transaksi POS ' . $order['code'] . ' berhasil. E-tiket sudah diterbitkan.');
            redirect('admin/transactions/order.php?id=' . (int) $order['id'] . '&print=1');
        } catch (Throwable $e) {
            flash_error($e->getMessage());
        }
    } else {
        foreach ($errors as $error) {
            flash_error($error);
        }
    }

    redirect('admin/transactions/pos.php?event=' . $eventId);
}

$stmt = db()->prepare(
    "SELECT o.id, o.order_code, o.total, o.created_at, v.name AS visitor_name,
            (SELECT COUNT(*) FROM tickets t WHERE t.order_id = o.id) AS ticket_count
     FROM orders o JOIN visitors v ON v.id = o.visitor_id
     WHERE o.channel = 'pos' AND o.created_by = ? ORDER BY o.created_at DESC LIMIT 6"
);
$stmt->execute([$userId]);
$recentOrders = $stmt->fetchAll();

$pageTitle = 'POS Penjualan';
$pageSubtitle = 'Penjualan tiket langsung di venue dengan pembayaran tunai.';
$active = 'transactions/pos';
require APP_ROOT . '/includes/layouts/admin_header.php';
?>
<div class="mb-5 flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
    <div>
        <p class="section-eyebrow">Kasir</p>
        <h2 class="text-xl font-bold sm:text-2xl">POS Penjualan</h2>
        <p class="mt-0.5 text-xs text-muted">Pilih event, masukkan jumlah tiket, lalu proses pembayaran tunai.</p>
    </div>
    <div class="flex flex-wrap items-center gap-2">
        <a href="<?= e(url('admin/transactions/history.php?channel=pos')) ?>" class="btn-outline btn-sm"><?= icon('history', 'h-4 w-4') ?> Riwayat POS</a>
    </div>
</div>

<form method="get" class="card mb-4 flex flex-col gap-2 p-3 sm:flex-row sm:items-center">
    <label class="text-[11px] font-bold uppercase tracking-wide text-muted sm:w-28">Event aktif</label>
    <select name="event" class="input flex-1" data-auto-submit>
        <?php foreach ($events as $option): ?>
            <option value="<?= (int) $option['id'] ?>" <?= selected($eventId, $option['id']) ?>><?= e($option['title'] . ' · ' . $option['venue_name'] . ' · ' . format_date($option['start_at'])) ?></option>
        <?php endforeach; ?>
        <?php if (!$events): ?><option value="">Belum ada event yang dijual</option><?php endif; ?>
    </select>
</form>

<?php if (!$event): ?>
    <div class="empty-state">
        <span class="flex h-14 w-14 items-center justify-center rounded-2xl bg-brand-100 text-brand-600"><?= icon('calendar', 'h-7 w-7') ?></span>
        <h3 class="mt-4 text-base font-bold">Belum ada event aktif</h3>
        <p class="mt-1 max-w-sm text-sm text-muted">Aktifkan event dan atur tipe tiket terlebih dahulu untuk membuka POS.</p>
    </div>
<?php else: ?>
    <form method="post" id="pos-form" class="grid gap-4 xl:grid-cols-[1.35fr_1fr] xl:items-start">
        <?= csrf_field() ?>
        <input type="hidden" name="event_id" value="<?= $eventId ?>">

        <div class="space-y-4">
            <div class="card overflow-hidden">
                <div class="relative overflow-hidden bg-brand-deep p-5 text-white">
                    <div class="absolute inset-0 bg-grid opacity-25"></div>
                    <div class="absolute -right-8 -top-8 h-32 w-32 rounded-full bg-pink/25 blur-2xl"></div>
                    <div class="relative flex items-start justify-between gap-3">
                        <div>
                            <p class="text-[10px] font-bold uppercase tracking-[0.18em] text-brand-200">POS · <?= e($event['venue_name']) ?></p>
                            <h3 class="mt-1 text-xl font-bold"><?= e($event['title']) ?></h3>
                            <p class="mt-1 text-xs text-white/65"><?= e(format_datetime($event['start_at'])) ?> · <?= e($event['city']) ?></p>
                        </div>
                        <span class="badge bg-white/15 text-white ring-1 ring-white/20"><?= e(status_label($event['status'])) ?></span>
                    </div>
                </div>

                <div class="divide-y divide-line/60">
                    <?php foreach ($types as $type): ?>
                        <?php $available = ticket_type_available($type); ?>
                        <div class="flex flex-col gap-3 p-4 sm:flex-row sm:items-center" data-pos-row data-price="<?= (float) $type['price'] ?>">
                            <span class="hidden h-10 w-1.5 shrink-0 rounded-full sm:block" style="background:<?= e($type['color']) ?>"></span>
                            <div class="min-w-0 flex-1">
                                <p class="text-sm font-bold"><?= e($type['name']) ?></p>
                                <p class="text-[11px] text-muted"><?= e($type['category_name']) ?> · <?= e($type['seating_mode'] === 'reserved' ? 'Reserved seat' : 'General admission') ?> · sisa <?= $available ?> tiket</p>
                                <p class="mt-0.5 text-sm font-bold text-brand-800"><?= rupiah($type['price']) ?></p>
                            </div>
                            <div class="flex items-center gap-2">
                                <button type="button" class="btn-icon inline-flex h-9 w-9 items-center justify-center rounded-lg border border-line text-ink" data-qty-step="-1" data-qty-target="qty-<?= (int) $type['id'] ?>"><?= icon('minus', 'h-4 w-4') ?></button>
                                <input type="number" id="qty-<?= (int) $type['id'] ?>" name="items[<?= (int) $type['id'] ?>]" value="0" min="0" max="<?= max(0, min($available, (int) $type['max_per_order'])) ?>" class="input w-16 py-2 text-center text-sm" data-pos-qty <?= $available <= 0 ? 'disabled' : '' ?>>
                                <button type="button" class="btn-icon inline-flex h-9 w-9 items-center justify-center rounded-lg border border-line text-ink" data-qty-step="1" data-qty-target="qty-<?= (int) $type['id'] ?>"><?= icon('plus', 'h-4 w-4') ?></button>
                            </div>
                            <?php if ($available <= 0): ?><span class="badge bg-rose-100 text-rose-700">Habis</span><?php endif; ?>
                        </div>
                    <?php endforeach; ?>
                    <?php if (!$types): ?><div class="p-8 text-center text-sm text-muted">Event ini belum memiliki tipe tiket aktif. <a class="link" href="<?= e(url('admin/master/prices.php?action=create')) ?>">Tambah tipe tiket</a>.</div><?php endif; ?>
                </div>
            </div>

            <div class="card card-pad">
                <div class="flex items-center gap-2"><span class="flex h-8 w-8 items-center justify-center rounded-xl bg-brand-100 text-brand-700"><?= icon('user', 'h-4 w-4') ?></span><h3 class="text-sm font-bold">Data pembeli</h3></div>
                <div class="mt-4 grid gap-4 sm:grid-cols-2">
                    <div class="sm:col-span-2">
                        <label class="label" for="visitor_name">Nama lengkap <span class="text-pink">*</span></label>
                        <input type="text" id="visitor_name" name="visitor_name" class="input" required maxlength="100" placeholder="Nama sesuai identitas">
                    </div>
                    <div>
                        <label class="label" for="visitor_phone">Nomor HP <span class="text-pink">*</span></label>
                        <input type="tel" id="visitor_phone" name="visitor_phone" class="input" required placeholder="0812xxxxxxx">
                    </div>
                    <div>
                        <label class="label" for="visitor_email">Email</label>
                        <input type="email" id="visitor_email" name="visitor_email" class="input" placeholder="opsional@email.com">
                    </div>
                    <div class="sm:col-span-2">
                        <label class="label" for="notes">Catatan transaksi</label>
                        <input type="text" id="notes" name="notes" class="input" maxlength="200" placeholder="Opsional">
                    </div>
                </div>
            </div>
        </div>

        <aside class="space-y-4">
            <div class="card card-pad">
                <div class="flex items-center justify-between">
                    <h3 class="text-sm font-bold">Ringkasan pembayaran</h3>
                    <?= icon('receipt', 'h-4 w-4 text-brand-500') ?>
                </div>
                <div class="mt-3 space-y-2" data-pos-summary>
                    <div class="flex items-center justify-between text-xs text-muted"><span>Subtotal</span><span class="font-semibold text-ink" data-pos-subtotal>Rp 0</span></div>
                    <div class="flex items-center justify-between text-xs text-muted"><span>Jumlah tiket</span><span class="font-semibold text-ink" data-pos-count>0</span></div>
                </div>
                <div class="mt-3 border-t border-dashed border-line pt-3">
                    <div class="flex items-center justify-between">
                        <span class="text-xs font-bold uppercase tracking-wide text-muted">Total</span>
                        <span class="text-xl font-bold text-brand-800" data-pos-total>Rp 0</span>
                    </div>
                </div>

                <div class="mt-4 space-y-3">
                    <div>
                        <label class="label" for="promo_code">Kode promo</label>
                        <input type="text" id="promo_code" name="promo_code" class="input uppercase" placeholder="Opsional">
                        <p class="hint">Diskon dihitung ulang oleh server saat transaksi.</p>
                    </div>
                    <div>
                        <label class="label" for="payment_method_id">Metode pembayaran</label>
                        <select id="payment_method_id" name="payment_method_id" class="input" required>
                            <?php foreach ($cashMethods as $method): ?><option value="<?= (int) $method['id'] ?>"><?= e($method['name']) ?></option><?php endforeach; ?>
                            <?php if (!$cashMethods): ?><option value="">Belum ada metode tunai</option><?php endif; ?>
                        </select>
                    </div>
                </div>

                <button type="submit" class="btn-primary mt-4 w-full" <?= !$cashMethods || !$types ? 'disabled' : '' ?>><?= icon('shopping-cart', 'h-4 w-4') ?> Proses pembayaran tunai</button>
                <p class="mt-2 text-center text-[10px] text-muted">E-tiket diterbitkan otomatis setelah pembayaran.</p>
            </div>

            <div class="card card-pad">
                <div class="flex items-center justify-between"><h3 class="text-sm font-bold">Transaksi POS terakhir</h3><a href="<?= e(url('admin/transactions/history.php?channel=pos')) ?>" class="text-[10px] font-bold text-brand-700 hover:underline">Semua</a></div>
                <div class="mt-3 space-y-2">
                    <?php foreach ($recentOrders as $order): ?>
                        <a href="<?= e(url('admin/transactions/order.php?id=' . (int) $order['id'])) ?>" class="flex items-center gap-2 rounded-xl border border-line p-2.5 transition hover:bg-brand-50/50">
                            <span class="flex h-8 w-8 items-center justify-center rounded-lg bg-brand-50 text-brand-700"><?= icon('receipt', 'h-4 w-4') ?></span>
                            <div class="min-w-0 flex-1"><p class="truncate text-[11px] font-bold"><?= e($order['visitor_name']) ?></p><p class="text-[9px] text-muted"><?= e($order['order_code']) ?> · <?= (int) $order['ticket_count'] ?> tiket</p></div>
                            <span class="text-[10px] font-bold"><?= rupiah($order['total']) ?></span>
                        </a>
                    <?php endforeach; ?>
                    <?php if (!$recentOrders): ?><p class="py-4 text-center text-[11px] text-muted">Belum ada transaksi POS.</p><?php endif; ?>
                </div>
            </div>
        </aside>
    </form>

    <?php
    $extraScripts = <<<'HTML'
<script>
(function () {
  const format = (value) => 'Rp ' + Math.round(value).toLocaleString('id-ID');
  const update = () => {
    let subtotal = 0;
    let count = 0;
    document.querySelectorAll('[data-pos-row]').forEach((row) => {
      const input = row.querySelector('[data-pos-qty]');
      const qty = Number(input?.value || 0);
      subtotal += qty * Number(row.dataset.price || 0);
      count += qty;
    });
    document.querySelectorAll('[data-pos-subtotal]').forEach((el) => el.textContent = format(subtotal));
    document.querySelectorAll('[data-pos-total]').forEach((el) => el.textContent = format(subtotal));
    document.querySelectorAll('[data-pos-count]').forEach((el) => el.textContent = count);
  };
  document.querySelectorAll('[data-pos-qty]').forEach((input) => input.addEventListener('input', update));
  update();
})();
</script>
HTML;
    require APP_ROOT . '/includes/layouts/admin_footer.php';
    ?>
<?php endif; ?>
