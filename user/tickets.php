<?php

require_once dirname(__DIR__) . '/config/config.php';
require_login();

$user = current_user();
$userId = (int) $user['id'];
$filter = (string) ($_GET['filter'] ?? 'active');
$orderFilter = (int) ($_GET['order'] ?? 0);

$where = 'o.user_id = ?';
$params = [$userId];

if ($orderFilter > 0) {
    $where .= ' AND t.order_id = ?';
    $params[] = $orderFilter;
}

if ($filter === 'used') {
    $where .= " AND t.status = 'used'";
} elseif ($filter === 'all') {
    $where .= " AND t.status IN ('valid','used','refunded','void')";
} else {
    $where .= " AND t.status = 'valid'";
}

$orderBy = $filter === 'active' ? 'e.start_at ASC' : 'e.start_at DESC';
$stmt = db()->prepare(
    "SELECT t.*, e.title AS event_title, e.slug AS event_slug, e.start_at, e.poster, v.name AS venue_name, v.city,
            ett.name AS type_name, tc.color, s.row_label, s.seat_number, z.name AS zone_name
     FROM tickets t
     JOIN orders o ON o.id = t.order_id
     JOIN events e ON e.id = t.event_id
     JOIN venues v ON v.id = e.venue_id
     JOIN event_ticket_types ett ON ett.id = t.event_ticket_type_id
     JOIN ticket_categories tc ON tc.id = ett.ticket_category_id
     LEFT JOIN event_seats s ON s.id = t.seat_id
     LEFT JOIN event_map_zones z ON z.id = s.zone_id
     WHERE $where ORDER BY $orderBy LIMIT 100"
);
$stmt->execute($params);
$tickets = $stmt->fetchAll();

$orderCode = null;
if ($orderFilter > 0) {
    $order = order_find($orderFilter);
    if ($order && (int) $order['user_id'] === $userId) {
        $orderCode = $order['order_code'];
    }
}

$pageTitle = 'Tiket Saya';
$active = 'tickets';
require APP_ROOT . '/includes/layouts/user_header.php';
?>
<div class="flex flex-col gap-3 sm:flex-row sm:items-end sm:justify-between">
    <div>
        <p class="section-eyebrow">E-ticket wallet</p>
        <h1 class="mt-1 text-2xl font-bold tracking-tight sm:text-3xl">Tiket saya</h1>
        <p class="mt-1 text-sm text-muted"><?= $orderCode ? 'Tiket untuk pesanan ' . e($orderCode) : 'Tunjukkan QR di gate. Setiap tiket hanya bisa dipakai sekali.' ?></p>
    </div>
    <?php if ($orderCode): ?>
        <a href="<?= e(url('user/tickets.php')) ?>" class="btn-outline btn-sm self-start"><?= icon('arrow-left', 'h-4 w-4') ?> Semua tiket</a>
    <?php else: ?>
        <a href="<?= e(url('user/search.php')) ?>" class="btn-primary btn-sm self-start"><?= icon('search', 'h-4 w-4') ?> Cari konser</a>
    <?php endif; ?>
</div>

<div class="nav-scroll mt-5">
    <a href="<?= e(url('user/tickets.php?filter=active' . ($orderFilter ? '&order=' . $orderFilter : ''))) ?>" class="chip <?= $filter === 'active' ? 'chip-active' : '' ?>">Siap dipakai</a>
    <a href="<?= e(url('user/tickets.php?filter=used' . ($orderFilter ? '&order=' . $orderFilter : ''))) ?>" class="chip <?= $filter === 'used' ? 'chip-active' : '' ?>">Sudah check-in</a>
    <a href="<?= e(url('user/tickets.php?filter=all' . ($orderFilter ? '&order=' . $orderFilter : ''))) ?>" class="chip <?= $filter === 'all' ? 'chip-active' : '' ?>">Semua</a>
</div>

<div class="mt-5 grid gap-4 sm:grid-cols-2">
    <?php foreach ($tickets as $ticket): ?>
        <?php $poster = media($ticket['poster']); ?>
        <div class="ticket-stub <?= $ticket['status'] !== 'valid' ? 'opacity-80' : '' ?>">
            <div class="flex">
                <div class="flex w-24 shrink-0 flex-col items-center justify-center p-3 text-white sm:w-28" style="background: linear-gradient(160deg, <?= e($ticket['color']) ?>, #2E1F4A);">
                    <span class="text-2xl font-bold leading-none"><?= e(date('d', strtotime($ticket['start_at']))) ?></span>
                    <span class="mt-0.5 text-[10px] font-bold uppercase tracking-wide"><?= e(event_date_short($ticket['start_at'])) ?></span>
                    <span class="mt-2 rounded-full bg-white/20 px-2 py-0.5 text-[9px] font-bold uppercase"><?= e($ticket['type_name']) ?></span>
                    <span class="mt-3 text-[9px] opacity-70"><?= e(date('H:i', strtotime($ticket['start_at']))) ?> WIB</span>
                </div>
                <div class="min-w-0 flex-1 p-4">
                    <div class="flex items-start justify-between gap-2">
                        <div class="min-w-0">
                            <p class="truncate text-sm font-bold"><?= e($ticket['event_title']) ?></p>
                            <p class="truncate text-[11px] text-muted"><?= e($ticket['venue_name']) ?>, <?= e($ticket['city']) ?></p>
                        </div>
                        <?= status_badge($ticket['status']) ?>
                    </div>
                    <div class="mt-2 flex flex-wrap items-center gap-2 text-[10px] text-muted">
                        <span class="rounded-md bg-brand-50 px-1.5 py-0.5 font-semibold"><?= e($ticket['ticket_code']) ?></span>
                        <?php if ($ticket['seat_number']): ?>
                            <span class="flex items-center gap-0.5"><?= icon('map-pin', 'h-3 w-3') ?> <?= e(($ticket['zone_name'] ?: 'Seat') . ' ' . $ticket['row_label'] . '-' . $ticket['seat_number']) ?></span>
                        <?php endif; ?>
                    </div>
                    <div class="mt-3 flex items-center justify-between gap-2">
                        <p class="truncate text-[10px] text-muted"><?= e($ticket['holder_name']) ?></p>
                        <a href="<?= e(url('user/ticket.php?code=' . urlencode($ticket['ticket_code']))) ?>" class="btn-primary btn-sm"><?= icon('qr', 'h-3.5 w-3.5') ?> E-ticket</a>
                    </div>
                </div>
            </div>
            <?php if ($ticket['status'] === 'used' && $ticket['used_at']): ?>
                <div class="border-t border-dashed border-line bg-brand-50/50 px-4 py-2 text-[10px] text-muted"><?= icon('check-circle', 'inline h-3 w-3 text-emerald-500') ?> Check-in <?= e(format_datetime($ticket['used_at'])) ?></div>
            <?php elseif ($ticket['status'] === 'refunded'): ?>
                <div class="border-t border-dashed border-line bg-purple-50 px-4 py-2 text-[10px] text-purple-700">Tiket sudah direfund dan tidak berlaku.</div>
            <?php endif; ?>
        </div>
    <?php endforeach; ?>
</div>

<?php if (!$tickets): ?>
    <?php
    $title = $filter === 'used' ? 'Belum ada tiket yang dipakai' : 'Belum ada tiket';
    $message = $filter === 'active' ? 'Tiket aktif akan muncul di sini setelah pembayaran diverifikasi admin.' : 'Tiket kamu akan tersimpan otomatis di halaman ini.';
    $iconName = 'ticket';
    $action = '<a href="' . e(url('user/search.php')) . '" class="btn-primary btn-sm">Jelajahi konser</a>';
    require APP_ROOT . '/includes/partials/empty.php';
    ?>
<?php endif; ?>

<div class="mt-6 rounded-2xl border border-brand-200 bg-brand-50/60 p-4 text-xs leading-relaxed text-brand-900">
    <p class="flex items-center gap-2 font-bold"><?= icon('info', 'h-4 w-4') ?> Sebelum ke venue</p>
    <ul class="mt-2 list-inside list-disc space-y-1 text-brand-800/80">
        <li>Aktifkan kecerahan layar maksimal saat menunjukkan QR di gate.</li>
        <li>Satu QR hanya berlaku untuk satu orang dan satu kali scan.</li>
        <li>Pastikan nama pada tiket sesuai identitas yang dibawa.</li>
        <li>Butuh bantuan? Hubungi admin lewat menu Chat atau komunitas event.</li>
    </ul>
</div>
<?php require APP_ROOT . '/includes/layouts/user_footer.php'; ?>
