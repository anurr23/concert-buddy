<?php

require_once dirname(__DIR__) . '/config/config.php';
require_login();

$user = current_user();
$userId = (int) $user['id'];

if (is_post()) {
    csrf_verify();
    $action = (string) ($_POST['_action'] ?? '');

    if ($action === 'update') {
        foreach (($_POST['qty'] ?? []) as $cartId => $qty) {
            $cartId = (int) $cartId;
            $qty = (int) $qty;
            $stmt = db()->prepare(
                'SELECT ci.*, ett.max_per_order, ett.quota, ett.reserved_count, ett.sold_count
                 FROM cart_items ci JOIN event_ticket_types ett ON ett.id = ci.event_ticket_type_id
                 WHERE ci.id = ? AND ci.user_id = ?'
            );
            $stmt->execute([$cartId, $userId]);
            $item = $stmt->fetch();

            if (!$item) {
                continue;
            }

            if ($qty <= 0) {
                db()->prepare('DELETE FROM cart_items WHERE id = ?')->execute([$cartId]);
                continue;
            }

            $available = ticket_type_available($item);
            $qty = min($qty, max(1, (int) $item['max_per_order']), max(1, $available));
            db()->prepare('UPDATE cart_items SET quantity = ? WHERE id = ?')->execute([$qty, $cartId]);
        }

        flash_success('Keranjang diperbarui.');
        redirect('user/cart.php');
    }

    if ($action === 'remove') {
        db()->prepare('DELETE FROM cart_items WHERE id = ? AND user_id = ?')->execute([(int) ($_POST['id'] ?? 0), $userId]);
        flash_success('Tiket dihapus dari keranjang.');
        redirect('user/cart.php');
    }

    if ($action === 'clear') {
        db()->prepare('DELETE FROM cart_items WHERE user_id = ?')->execute([$userId]);
        unset($_SESSION['cart_promo']);
        flash_success('Keranjang dikosongkan.');
        redirect('user/cart.php');
    }

    if ($action === 'promo') {
        $code = strtoupper(trim((string) ($_POST['promo_code'] ?? '')));

        if ($code === '') {
            unset($_SESSION['cart_promo']);
            flash_info('Kode promo dihapus.');
            redirect('user/cart.php');
        }

        try {
            $stmt = db()->prepare(
                'SELECT ci.*, ett.event_id, ett.price FROM cart_items ci JOIN event_ticket_types ett ON ett.id = ci.event_ticket_type_id WHERE ci.user_id = ?'
            );
            $stmt->execute([$userId]);
            $cartRows = $stmt->fetchAll();
            $subtotal = array_sum(array_map(fn ($row) => (float) $row['price'] * (int) $row['quantity'], $cartRows));
            $eventIds = array_unique(array_map(fn ($row) => (int) $row['event_id'], $cartRows));
            $eventId = count($eventIds) === 1 ? $eventIds[0] : null;

            [$promo, $discount] = validate_promo($code, $subtotal, $eventId);

            if (!$promo) {
                throw new RuntimeException('Kode promo tidak valid.');
            }

            $_SESSION['cart_promo'] = $code;
            flash_success('Promo ' . $promo['code'] . ' diterapkan. Hemat ' . rupiah($discount) . '.');
        } catch (Throwable $e) {
            unset($_SESSION['cart_promo']);
            flash_error($e->getMessage());
        }

        redirect('user/cart.php');
    }
}

$stmt = db()->prepare(
    'SELECT ci.*, ett.name AS type_name, ett.price, ett.quota, ett.reserved_count, ett.sold_count, ett.max_per_order,
            ett.event_id, e.title AS event_title, e.slug AS event_slug, e.start_at, e.status AS event_status,
            e.sales_start_at, e.sales_end_at, v.name AS venue_name, v.city, tc.name AS category_name, tc.color
     FROM cart_items ci
     JOIN event_ticket_types ett ON ett.id = ci.event_ticket_type_id
     JOIN events e ON e.id = ett.event_id
     JOIN venues v ON v.id = e.venue_id
     JOIN ticket_categories tc ON tc.id = ett.ticket_category_id
     WHERE ci.user_id = ?
     ORDER BY e.start_at ASC, ci.id ASC'
);
$stmt->execute([$userId]);
$items = $stmt->fetchAll();

$subtotal = 0.0;
$groups = [];

foreach ($items as $item) {
    $lineTotal = (float) $item['price'] * (int) $item['quantity'];
    $subtotal += $lineTotal;
    $groups[$item['event_id']]['event'] = $item;
    $groups[$item['event_id']]['items'][] = $item;
}

$discount = 0.0;
$promoError = null;
$appliedPromo = null;

if (!empty($_SESSION['cart_promo']) && $subtotal > 0) {
    try {
        $eventIds = array_unique(array_map(fn ($row) => (int) $row['event_id'], $items));
        [$appliedPromo, $discount] = validate_promo($_SESSION['cart_promo'], $subtotal, count($eventIds) === 1 ? $eventIds[0] : null);
    } catch (Throwable $e) {
        $promoError = $e->getMessage();
        unset($_SESSION['cart_promo']);
    }
}

$total = max(0, $subtotal - $discount);
$pageTitle = 'Keranjang';
$active = 'tickets';
require APP_ROOT . '/includes/layouts/user_header.php';
?>
<div class="flex flex-col gap-3 sm:flex-row sm:items-end sm:justify-between">
    <div>
        <p class="section-eyebrow">Langkah 1 dari 3</p>
        <h1 class="mt-1 text-2xl font-bold tracking-tight sm:text-3xl">Keranjang belanja</h1>
        <p class="mt-1 text-sm text-muted"><?= count($items) ?> jenis tiket · cek lagi sebelum checkout.</p>
    </div>
    <a href="<?= e(url('user/search.php')) ?>" class="btn-outline btn-sm self-start"><?= icon('arrow-left', 'h-4 w-4') ?> Lanjut cari konser</a>
</div>

<?php if (!$items): ?>
    <?php
    $title = 'Keranjang masih kosong';
    $message = 'Pilih konser favoritmu dan tambahkan tiket ke keranjang.';
    $iconName = 'shopping-cart';
    $action = '<a href="' . e(url('user/search.php')) . '" class="btn-primary btn-sm">Cari konser</a>';
    require APP_ROOT . '/includes/partials/empty.php';
    ?>
<?php else: ?>
    <div class="mt-5 grid grid-cols-1 gap-5 lg:grid-cols-[1.5fr_1fr] lg:items-start">
        <form method="post" data-ajax-action class="space-y-4">
            <?= csrf_field() ?>
            <input type="hidden" name="_action" value="update">
            <?php foreach ($groups as $groupId => $group): ?>
                <?php $ev = $group['event']; ?>
                <div class="card overflow-hidden">
                    <div class="flex items-center justify-between gap-3 border-b border-line/70 bg-brand-50/50 px-4 py-3">
                        <div class="min-w-0">
                            <a href="<?= e(url('user/event.php?slug=' . urlencode($ev['event_slug']))) ?>" class="truncate text-sm font-bold hover:text-brand-700"><?= e($ev['event_title']) ?></a>
                            <p class="text-[11px] text-muted"><?= e(format_datetime($ev['start_at'])) ?> · <?= e($ev['venue_name']) ?>, <?= e($ev['city']) ?></p>
                        </div>
                        <?= status_badge($ev['event_status']) ?>
                    </div>
                    <div class="divide-y divide-line/60">
                        <?php foreach ($group['items'] as $item): ?>
                            <?php $available = ticket_type_available($item); ?>
                            <div class="flex flex-col gap-3 p-4 sm:flex-row sm:items-center">
                                <span class="h-10 w-1.5 shrink-0 rounded-full" style="background: <?= e($item['color']) ?>"></span>
                                <div class="min-w-0 flex-1">
                                    <p class="text-sm font-bold"><?= e($item['type_name']) ?></p>
                                    <p class="text-[11px] text-muted"><?= rupiah($item['price']) ?> / tiket · stok <?= $available ?></p>
                                </div>
                                <div class="flex items-center gap-3">
                                    <div class="flex items-center rounded-xl border border-line bg-white">
                                        <button type="button" class="px-2.5 py-2 text-muted" data-qty-target="cart-qty-<?= (int) $item['id'] ?>" data-qty-step="-1"><?= icon('minus', 'h-3.5 w-3.5') ?></button>
                                        <input id="cart-qty-<?= (int) $item['id'] ?>" type="number" name="qty[<?= (int) $item['id'] ?>]" value="<?= (int) $item['quantity'] ?>" min="1" max="<?= min($available, (int) $item['max_per_order']) ?>" class="w-10 border-0 bg-transparent p-0 text-center text-sm font-bold focus:ring-0">
                                        <button type="button" class="px-2.5 py-2 text-muted" data-qty-target="cart-qty-<?= (int) $item['id'] ?>" data-qty-step="1"><?= icon('plus', 'h-3.5 w-3.5') ?></button>
                                    </div>
                                    <p class="w-24 text-right text-sm font-bold text-brand-800"><?= rupiah((float) $item['price'] * (int) $item['quantity']) ?></p>
                                </div>
                            </div>
                        <?php endforeach; ?>
                    </div>
                </div>
            <?php endforeach; ?>

            <div class="flex flex-wrap items-center justify-between gap-2">
                <div class="flex gap-2">
                    <button type="submit" class="btn-secondary btn-sm"><?= icon('refresh', 'h-4 w-4') ?> Perbarui keranjang</button>
                    <button type="submit" form="clear-cart-form" class="btn-ghost btn-sm text-rose-600" data-confirm="Kosongkan seluruh keranjang?"><?= icon('trash', 'h-4 w-4') ?> Kosongkan</button>
                </div>
                <a href="<?= e(url('user/search.php')) ?>" class="text-xs font-bold text-brand-700 hover:underline">+ Tambah tiket lain</a>
            </div>
        </form>

        <form id="clear-cart-form" method="post" data-ajax-action class="hidden">
            <?= csrf_field() ?>
            <input type="hidden" name="_action" value="clear">
        </form>

        <aside class="card card-pad lg:sticky lg:top-24">
            <h2 class="text-base font-bold">Ringkasan pesanan</h2>
            <dl class="mt-4 space-y-2 text-sm">
                <div class="flex justify-between"><dt class="text-muted">Subtotal</dt><dd class="font-semibold"><?= rupiah($subtotal) ?></dd></div>
                <?php if ($discount > 0): ?>
                    <div class="flex justify-between text-emerald-600"><dt>Diskon promo</dt><dd class="font-semibold">− <?= rupiah($discount) ?></dd></div>
                <?php endif; ?>
                <div class="flex justify-between"><dt class="text-muted">Biaya layanan</dt><dd class="font-semibold text-emerald-600">Gratis</dd></div>
                <div class="border-t border-line pt-3"><div class="flex items-end justify-between"><dt class="text-xs font-bold uppercase tracking-wide text-muted">Total</dt><dd class="text-xl font-bold text-brand-800"><?= rupiah($total) ?></dd></div></div>
            </dl>

            <form method="post" data-ajax-action class="mt-4">
                <?= csrf_field() ?>
                <input type="hidden" name="_action" value="promo">
                <label class="label" for="promo_code">Kode promo</label>
                <div class="flex gap-2">
                    <input type="text" id="promo_code" name="promo_code" value="<?= e($_SESSION['cart_promo'] ?? '') ?>" class="input uppercase" placeholder="NEON10">
                    <button type="submit" class="btn-secondary shrink-0">Pakai</button>
                </div>
                <?php if ($appliedPromo): ?>
                    <p class="mt-2 flex items-center gap-1 text-[11px] font-semibold text-emerald-600"><?= icon('check-circle', 'h-3.5 w-3.5') ?> <?= e($appliedPromo['code']) ?> aktif · hemat <?= rupiah($discount) ?></p>
                <?php endif; ?>
                <?php if ($promoError): ?><p class="mt-2 text-[11px] font-semibold text-rose-600"><?= e($promoError) ?></p><?php endif; ?>
            </form>

            <a href="<?= e(url('user/checkout.php')) ?>" class="btn-primary btn-lg mt-5 w-full">Lanjut ke checkout <?= icon('arrow-right', 'h-4 w-4') ?></a>
            <div class="mt-4 space-y-2 text-[11px] text-muted">
                <p class="flex items-center gap-1.5"><?= icon('shield', 'h-3.5 w-3.5 text-emerald-500') ?> Pembayaran diverifikasi admin</p>
                <p class="flex items-center gap-1.5"><?= icon('qr', 'h-3.5 w-3.5 text-brand-500') ?> E-ticket dengan QR unik per tiket</p>
                <p class="flex items-center gap-1.5"><?= icon('clock', 'h-3.5 w-3.5 text-amber-500') ?> Selesaikan pembayaran dalam 30 menit</p>
            </div>
        </aside>
    </div>
<?php endif; ?>
<?php require APP_ROOT . '/includes/layouts/user_footer.php'; ?>
