<?php

require_once dirname(__DIR__) . '/config/config.php';
require_login();

$user = current_user();
$userId = (int) $user['id'];
$visitor = user_visitor($user);

$stmt = db()->prepare(
    'SELECT ci.*, ett.name AS type_name, ett.price, ett.max_per_order, ett.quota, ett.reserved_count, ett.sold_count,
            ett.event_id, e.title AS event_title, e.slug AS event_slug, e.start_at, v.name AS venue_name, v.city, tc.name AS category_name, tc.color
     FROM cart_items ci
     JOIN event_ticket_types ett ON ett.id = ci.event_ticket_type_id
     JOIN events e ON e.id = ett.event_id
     JOIN venues v ON v.id = e.venue_id
     JOIN ticket_categories tc ON tc.id = ett.ticket_category_id
     WHERE ci.user_id = ? ORDER BY e.start_at ASC'
);
$stmt->execute([$userId]);
$items = $stmt->fetchAll();

if (!$items) {
    flash_info('Keranjang kamu kosong. Pilih tiket terlebih dahulu.');
    redirect('user/cart.php');
}

$subtotal = 0.0;
$orderItems = [];

foreach ($items as $item) {
    $subtotal += (float) $item['price'] * (int) $item['quantity'];
    $orderItems[(int) $item['event_ticket_type_id']] = (int) $item['quantity'];
}

$discount = 0.0;
$promo = null;

if (!empty($_SESSION['cart_promo'])) {
    try {
        $eventIds = array_unique(array_map(fn ($row) => (int) $row['event_id'], $items));
        [$promo, $discount] = validate_promo($_SESSION['cart_promo'], $subtotal, count($eventIds) === 1 ? $eventIds[0] : null);
    } catch (Throwable $e) {
        unset($_SESSION['cart_promo']);
        flash_error('Promo tidak lagi berlaku: ' . $e->getMessage());
        redirect('user/cart.php');
    }
}

$total = max(0, $subtotal - $discount);
$methods = db()->query("SELECT * FROM payment_methods WHERE status = 'active' AND method_type <> 'cash' ORDER BY FIELD(method_type,'transfer','ewallet','qris'), id")->fetchAll();

if (is_post()) {
    csrf_verify();

    $name = trim((string) ($_POST['name'] ?? ''));
    $email = trim((string) ($_POST['email'] ?? ''));
    $phone = trim((string) ($_POST['phone'] ?? ''));
    $methodId = (int) ($_POST['payment_method_id'] ?? 0);
    $terms = isset($_POST['terms']);

    $errors = [];
    if (mb_strlen($name) < 3) {
        $errors[] = 'Nama pemesan wajib diisi.';
    }
    if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $errors[] = 'Email tidak valid.';
    }
    if (strlen(preg_replace('/[^0-9]/', '', $phone)) < 9) {
        $errors[] = 'Nomor HP tidak valid.';
    }
    if (!$methodId) {
        $errors[] = 'Pilih metode pembayaran.';
    }
    if (!$terms) {
        $errors[] = 'Setujui syarat dan ketentuan untuk melanjutkan.';
    }

    if (!$errors) {
        try {
            $order = create_order([
                'channel' => 'online',
                'items' => $orderItems,
                'user_id' => $userId,
                'visitor' => ['name' => $name, 'email' => $email, 'phone' => $phone],
                'promo_code' => $_SESSION['cart_promo'] ?? null,
                'created_by' => null,
            ]);

            unset($_SESSION['cart_promo']);
            $_SESSION['_checkout_method_' . $order['id']] = $methodId;
            flash_success('Pesanan dibuat. Selesaikan pembayaran sebelum waktu habis.');
            redirect('user/payment.php?order=' . $order['id']);
        } catch (Throwable $e) {
            flash_error($e->getMessage());
        }
    }

    foreach ($errors as $error) {
        flash_error($error);
    }
}

$pageTitle = 'Checkout';
$active = 'tickets';
require APP_ROOT . '/includes/layouts/user_header.php';
?>
<div class="flex flex-col gap-3 sm:flex-row sm:items-end sm:justify-between">
    <div>
        <p class="section-eyebrow">Langkah 2 dari 3</p>
        <h1 class="mt-1 text-2xl font-bold tracking-tight sm:text-3xl">Checkout pesanan</h1>
        <p class="mt-1 text-sm text-muted">Pastikan data pemesan dan metode pembayaran sudah benar.</p>
    </div>
    <a href="<?= e(url('user/cart.php')) ?>" class="btn-outline btn-sm self-start"><?= icon('arrow-left', 'h-4 w-4') ?> Kembali ke keranjang</a>
</div>

<form method="post" class="mt-5 grid gap-5 lg:grid-cols-[1.4fr_1fr] lg:items-start">
    <?= csrf_field() ?>
    <div class="space-y-4">
        <div class="card card-pad">
            <div class="flex items-center gap-2"><span class="flex h-8 w-8 items-center justify-center rounded-xl bg-brand-100 text-brand-700"><?= icon('user', 'h-4 w-4') ?></span><h2 class="text-sm font-bold">Data pemesan</h2></div>
            <div class="mt-4 grid gap-4 sm:grid-cols-2">
                <div class="sm:col-span-2">
                    <label class="label" for="name">Nama lengkap</label>
                    <input type="text" id="name" name="name" value="<?= e($visitor['name'] ?? $user['name']) ?>" class="input" required>
                </div>
                <div>
                    <label class="label" for="email">Email</label>
                    <input type="email" id="email" name="email" value="<?= e($visitor['email'] ?? $user['email']) ?>" class="input" required>
                    <p class="hint">E-ticket dikirim ke email ini.</p>
                </div>
                <div>
                    <label class="label" for="phone">Nomor HP</label>
                    <input type="tel" id="phone" name="phone" value="<?= e($visitor['phone'] ?? $user['phone']) ?>" class="input" required>
                </div>
            </div>
            <p class="mt-3 flex items-center gap-1.5 text-[11px] text-muted"><?= icon('info', 'h-3.5 w-3.5') ?> Nama pada tiket mengikuti nama pemesan. Bisa diubah saat pembayaran diverifikasi.</p>
        </div>

        <div class="card card-pad">
            <div class="flex items-center gap-2"><span class="flex h-8 w-8 items-center justify-center rounded-xl bg-brand-100 text-brand-700"><?= icon('wallet', 'h-4 w-4') ?></span><h2 class="text-sm font-bold">Metode pembayaran</h2></div>
            <p class="mt-1 text-xs text-muted">Pilih satu. Bukti pembayaran diunggah di langkah berikutnya.</p>
            <div class="mt-4 grid gap-2 sm:grid-cols-2">
                <?php foreach ($methods as $index => $method): ?>
                    <label class="flex cursor-pointer items-center gap-3 rounded-2xl border border-line bg-white p-3.5 transition has-[:checked]:border-brand-500 has-[:checked]:bg-brand-50 has-[:checked]:ring-2 has-[:checked]:ring-brand-500/20">
                        <input type="radio" name="payment_method_id" value="<?= (int) $method['id'] ?>" class="h-4 w-4 border-brand-300 text-brand-700 focus:ring-brand-500" <?= $index === 0 ? 'checked' : '' ?> required>
                        <span class="flex h-9 w-9 items-center justify-center rounded-xl bg-brand-100 text-brand-700">
                            <?= icon($method['method_type'] === 'transfer' ? 'building' : ($method['method_type'] === 'qris' ? 'qr' : 'wallet'), 'h-4 w-4') ?>
                        </span>
                        <span class="min-w-0">
                            <span class="block truncate text-xs font-bold"><?= e($method['name']) ?></span>
                            <span class="block truncate text-[10px] text-muted"><?= e($method['account_number'] ?: 'Scan QRIS') ?></span>
                        </span>
                    </label>
                <?php endforeach; ?>
            </div>
        </div>

        <div class="card card-pad">
            <div class="flex items-center gap-2"><span class="flex h-8 w-8 items-center justify-center rounded-xl bg-brand-100 text-brand-700"><?= icon('ticket', 'h-4 w-4') ?></span><h2 class="text-sm font-bold">Tiket yang dipesan</h2></div>
            <div class="mt-3 space-y-3">
                <?php foreach ($items as $item): ?>
                    <div class="flex items-center gap-3 rounded-xl bg-brand-50/50 p-3">
                        <span class="h-9 w-1.5 rounded-full" style="background: <?= e($item['color']) ?>"></span>
                        <div class="min-w-0 flex-1">
                            <p class="truncate text-xs font-bold"><?= e($item['event_title']) ?></p>
                            <p class="text-[11px] text-muted"><?= e($item['type_name']) ?> × <?= (int) $item['quantity'] ?> · <?= e($item['venue_name']) ?></p>
                        </div>
                        <p class="text-xs font-bold"><?= rupiah((float) $item['price'] * (int) $item['quantity']) ?></p>
                    </div>
                <?php endforeach; ?>
            </div>
            <label class="mt-4 flex items-start gap-2.5 text-xs leading-relaxed text-muted">
                <input type="checkbox" name="terms" class="mt-0.5 h-4 w-4 rounded border-brand-300 text-brand-700 focus:ring-brand-500" required>
                <span>Saya menyetujui <span class="font-semibold text-brand-700">syarat & ketentuan</span> pembelian tiket dan kebijakan refund Concert Buddy.</span>
            </label>
        </div>
    </div>

    <aside class="card card-pad lg:sticky lg:top-24">
        <h2 class="text-base font-bold">Ringkasan pembayaran</h2>
        <dl class="mt-4 space-y-2 text-sm">
            <div class="flex justify-between"><dt class="text-muted">Subtotal</dt><dd class="font-semibold"><?= rupiah($subtotal) ?></dd></div>
            <?php if ($discount > 0): ?><div class="flex justify-between text-emerald-600"><dt>Promo <?= e($promo['code'] ?? '') ?></dt><dd class="font-semibold">− <?= rupiah($discount) ?></dd></div><?php endif; ?>
            <div class="flex justify-between"><dt class="text-muted">Biaya layanan</dt><dd class="font-semibold text-emerald-600">Gratis</dd></div>
            <div class="border-t border-line pt-3"><div class="flex items-end justify-between"><dt class="text-xs font-bold uppercase tracking-wide text-muted">Total bayar</dt><dd class="text-xl font-bold text-brand-800"><?= rupiah($total) ?></dd></div></div>
        </dl>
        <button type="submit" class="btn-primary btn-lg mt-5 w-full">Buat pesanan <?= icon('arrow-right', 'h-4 w-4') ?></button>
        <p class="mt-3 text-center text-[11px] text-muted">Kamu akan diarahkan ke halaman pembayaran dan upload bukti.</p>
        <div class="mt-4 rounded-xl bg-amber-50 p-3 text-[11px] leading-relaxed text-amber-800">
            <?= icon('clock', 'inline h-3.5 w-3.5') ?> Pesanan berlaku 30 menit. Stok tiket ditahan sementara sampai pembayaran diverifikasi.
        </div>
    </aside>
</form>
<?php require APP_ROOT . '/includes/layouts/user_footer.php'; ?>
