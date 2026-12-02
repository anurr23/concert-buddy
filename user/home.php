<?php

require_once dirname(__DIR__) . '/config/config.php';
require_login();

$user = current_user();
$userId = (int) $user['id'];
$hour = (int) date('G');
$greeting = $hour < 11 ? 'Selamat pagi' : ($hour < 15 ? 'Selamat siang' : ($hour < 19 ? 'Selamat sore' : 'Selamat malam'));
$firstName = explode(' ', $user['name'])[0];

expire_pending_orders();

$favoriteIds = [];
$stmt = db()->prepare('SELECT event_id FROM favorites WHERE user_id = ?');
$stmt->execute([$userId]);
$favoriteIds = array_map('intval', array_column($stmt->fetchAll(), 'event_id'));

$trending = events_query(
    "e.status IN ('published','on_sale','ongoing') AND e.start_at >= NOW()",
    [],
    'sold_count DESC, e.start_at ASC',
    4
);
$upcoming = events_query(
    "e.status IN ('published','on_sale','ongoing') AND e.start_at >= NOW()",
    [],
    'e.start_at ASC',
    4
);

$liveEvent = db()->query(
    "SELECT e.*, v.name AS venue_name, v.city, ls.current_setlist_id, ls.message AS live_message, ls.glowstick_mode,
            s.title AS current_song, s.artist AS current_artist
     FROM event_live_state ls
     JOIN events e ON e.id = ls.event_id
     JOIN venues v ON v.id = e.venue_id
     LEFT JOIN event_setlist_items s ON s.id = ls.current_setlist_id
     WHERE ls.is_live = 1 LIMIT 1"
)->fetch();

$nextTicket = null;
$stmt = db()->prepare(
    "SELECT t.*, e.title AS event_title, e.start_at, e.slug AS event_slug, v.name AS venue_name, v.city, ett.name AS type_name
     FROM tickets t
     JOIN orders o ON o.id = t.order_id
     JOIN events e ON e.id = t.event_id
     JOIN venues v ON v.id = e.venue_id
     JOIN event_ticket_types ett ON ett.id = t.event_ticket_type_id
     WHERE o.user_id = ? AND t.status = 'valid' AND e.start_at >= NOW()
     ORDER BY e.start_at ASC LIMIT 1"
);
$stmt->execute([$userId]);
$nextTicket = $stmt->fetch();

$friendCount = count(friend_ids($userId));
$communityCount = (int) db()->query('SELECT COUNT(*) FROM community_members WHERE user_id = ' . $userId)->fetchColumn();

$pageTitle = 'Home';
$active = 'home';
require APP_ROOT . '/includes/layouts/user_header.php';
?>
<section class="relative overflow-hidden rounded-3xl bg-brand-deep p-6 text-white shadow-lift sm:p-8">
    <div class="absolute inset-0 bg-grid opacity-30"></div>
    <div class="absolute -right-12 -top-12 h-52 w-52 rounded-full bg-pink/25 blur-3xl"></div>
    <div class="relative flex flex-col gap-5 sm:flex-row sm:items-end sm:justify-between">
        <div>
            <p class="text-[11px] font-bold uppercase tracking-[0.2em] text-brand-200"><?= e($greeting) ?>, concert buddy</p>
            <h1 class="mt-2 text-2xl font-bold leading-tight sm:text-3xl">Hai, <?= e($firstName) ?>! <?= icon('sparkles', 'inline h-5 w-5 text-pink') ?></h1>
            <p class="mt-2 max-w-md text-sm text-white/65">Mau nonton apa minggu ini? Temukan konser baru, ajak teman, dan siapkan glowstick kamu.</p>
        </div>
        <a href="<?= e(url('user/search.php')) ?>" class="btn bg-white text-brand-800 hover:bg-brand-50"><?= icon('search', 'h-4 w-4') ?> Cari konser</a>
    </div>

    <div class="relative mt-6 flex flex-wrap gap-2 text-[11px] font-semibold">
        <a href="<?= e(url('user/friends.php')) ?>" class="inline-flex items-center gap-1.5 rounded-full bg-white/10 px-3 py-1.5 ring-1 ring-white/15 transition hover:bg-white/20"><?= icon('users', 'h-3.5 w-3.5') ?> <?= $friendCount ?> teman</a>
        <a href="<?= e(url('user/communities.php')) ?>" class="inline-flex items-center gap-1.5 rounded-full bg-white/10 px-3 py-1.5 ring-1 ring-white/15 transition hover:bg-white/20"><?= icon('globe', 'h-3.5 w-3.5') ?> <?= $communityCount ?> komunitas</a>
        <a href="<?= e(url('user/tickets.php')) ?>" class="inline-flex items-center gap-1.5 rounded-full bg-white/10 px-3 py-1.5 ring-1 ring-white/15 transition hover:bg-white/20"><?= icon('ticket', 'h-3.5 w-3.5') ?> Tiket saya</a>
    </div>
</section>

<?php if ($liveEvent): ?>
    <a href="<?= e(url('user/live.php?event=' . (int) $liveEvent['id'])) ?>" class="mt-4 flex flex-col gap-4 rounded-3xl border border-brand-200 bg-gradient-to-r from-brand-100 via-white to-pink/10 p-4 shadow-card transition hover:shadow-lift sm:flex-row sm:items-center sm:justify-between sm:p-5">
        <div class="flex items-center gap-4">
            <span class="relative flex h-12 w-12 shrink-0 items-center justify-center rounded-2xl bg-rose-600 text-white animate-pulse-glow"><?= icon('radio', 'h-5 w-5') ?></span>
            <div>
                <p class="flex items-center gap-2 text-[10px] font-bold uppercase tracking-[0.18em] text-rose-600"><span class="h-1.5 w-1.5 rounded-full bg-rose-600"></span> Live sekarang</p>
                <p class="mt-0.5 text-sm font-bold text-ink"><?= e($liveEvent['title']) ?></p>
                <p class="text-xs text-muted"><?= e($liveEvent['current_song'] ?: 'Menunggu lagu berikutnya') ?> · <?= e($liveEvent['venue_name']) ?></p>
            </div>
        </div>
        <span class="btn-primary btn-sm self-start sm:self-auto">Masuk live <?= icon('arrow-right', 'h-4 w-4') ?></span>
    </a>
<?php endif; ?>

<?php if ($nextTicket): ?>
    <section class="mt-5 grid gap-4 lg:grid-cols-[1.5fr_1fr]">
        <div class="card overflow-hidden">
            <div class="flex items-center justify-between gap-3 border-b border-line/70 bg-brand-50/60 px-5 py-3">
                <p class="flex items-center gap-2 text-xs font-bold text-brand-800"><?= icon('ticket', 'h-4 w-4') ?> Tiket berikutnya</p>
                <span class="text-[10px] font-semibold uppercase tracking-wide text-muted">Siap digunakan</span>
            </div>
            <div class="flex flex-col gap-4 p-5 sm:flex-row sm:items-center">
                <div class="flex h-16 w-16 shrink-0 flex-col items-center justify-center rounded-2xl bg-brand-gradient text-white">
                    <span class="text-lg font-bold leading-none"><?= e(date('d', strtotime($nextTicket['start_at']))) ?></span>
                    <span class="text-[9px] font-bold uppercase"><?= e(event_date_short($nextTicket['start_at'])) ?></span>
                </div>
                <div class="min-w-0 flex-1">
                    <p class="truncate text-sm font-bold"><?= e($nextTicket['event_title']) ?></p>
                    <p class="mt-0.5 text-xs text-muted"><?= e($nextTicket['type_name']) ?> · <?= e($nextTicket['venue_name']) ?>, <?= e($nextTicket['city']) ?></p>
                    <p class="mt-1 text-[11px] text-muted"><?= e(format_datetime($nextTicket['start_at'])) ?></p>
                </div>
                <a href="<?= e(url('user/ticket.php?code=' . urlencode($nextTicket['ticket_code']))) ?>" class="btn-primary btn-sm shrink-0">Lihat QR</a>
            </div>
        </div>
        <a href="<?= e(url('user/communities.php')) ?>" class="card card-hover flex items-center gap-4 p-5">
            <span class="flex h-12 w-12 items-center justify-center rounded-2xl bg-pink/10 text-pink"><?= icon('users', 'h-6 w-6') ?></span>
            <div><p class="text-sm font-bold">Cari teman nonton</p><p class="mt-0.5 text-xs text-muted">Ada <?= $friendCount ?> teman dan <?= $communityCount ?> komunitas menunggumu.</p></div>
        </a>
    </section>
<?php endif; ?>

<section class="mt-8">
    <div class="flex items-end justify-between gap-3">
        <div>
            <p class="section-eyebrow">Lagi ramai</p>
            <h2 class="section-title mt-0.5">Trending minggu ini</h2>
        </div>
        <a href="<?= e(url('user/search.php?sort=trending')) ?>" class="text-xs font-bold text-brand-700 hover:underline">Lihat semua</a>
    </div>
    <div class="mt-4 grid grid-cols-2 gap-3 sm:gap-4 lg:grid-cols-4">
        <?php foreach ($trending as $event): ?>
            <?php require APP_ROOT . '/includes/partials/event-card.php'; ?>
        <?php endforeach; ?>
        <?php if (!$trending): ?>
            <div class="col-span-full"><div class="empty-state"><p class="text-sm text-muted">Belum ada event aktif.</p></div></div>
        <?php endif; ?>
    </div>
</section>

<section class="mt-9 grid gap-5 lg:grid-cols-[1.4fr_1fr]">
    <div>
        <div class="flex items-end justify-between gap-3">
            <div>
                <p class="section-eyebrow">Jadwal terdekat</p>
                <h2 class="section-title mt-0.5">Segera berlangsung</h2>
            </div>
            <a href="<?= e(url('user/search.php')) ?>" class="text-xs font-bold text-brand-700 hover:underline">Kalender</a>
        </div>
        <div class="mt-4 space-y-3">
            <?php foreach ($upcoming as $event): ?>
                <a href="<?= e(url('user/event.php?slug=' . urlencode($event['slug']))) ?>" class="card card-hover flex items-center gap-4 p-3.5">
                    <div class="flex h-14 w-14 shrink-0 flex-col items-center justify-center rounded-2xl bg-brand-100 text-brand-800">
                        <span class="text-lg font-bold leading-none"><?= e(date('d', strtotime($event['start_at']))) ?></span>
                        <span class="text-[9px] font-bold uppercase"><?= e(event_date_short($event['start_at'])) ?></span>
                    </div>
                    <div class="min-w-0 flex-1">
                        <p class="truncate text-sm font-bold"><?= e($event['title']) ?></p>
                        <p class="truncate text-xs text-muted"><?= e($event['venue_name']) ?>, <?= e($event['city']) ?> · <?= e(format_time($event['start_at'])) ?></p>
                        <p class="mt-1 truncate text-[11px] font-semibold text-brand-600"><?= e($event['artists'] ?: 'Special performance') ?></p>
                    </div>
                    <div class="text-right">
                        <p class="text-[10px] text-muted">Mulai</p>
                        <p class="text-xs font-bold text-brand-800"><?= $event['min_price'] !== null ? rupiah($event['min_price']) : '-' ?></p>
                    </div>
                </a>
            <?php endforeach; ?>
            <?php if (!$upcoming): ?><div class="empty-state"><p class="text-sm text-muted">Belum ada jadwal terdekat.</p></div><?php endif; ?>
        </div>
    </div>

    <div class="space-y-4">
        <div class="card card-pad">
            <div class="flex items-center justify-between">
                <p class="text-sm font-bold">Kota populer</p>
                <?= icon('map-pin', 'h-4 w-4 text-brand-500') ?>
            </div>
            <div class="mt-3 flex flex-wrap gap-2">
                <?php
                $cities = db()->query("SELECT city, COUNT(*) AS total FROM events e JOIN venues v ON v.id = e.venue_id WHERE e.status IN ('published','on_sale','ongoing') GROUP BY city ORDER BY total DESC LIMIT 6")->fetchAll();
                foreach ($cities as $city): ?>
                    <a href="<?= e(url('user/search.php?city=' . urlencode($city['city']))) ?>" class="chip"><?= e($city['city']) ?> <span class="text-[10px] text-muted"><?= (int) $city['total'] ?></span></a>
                <?php endforeach; ?>
            </div>
        </div>

        <div class="card overflow-hidden bg-brand-deep p-5 text-white">
            <div class="flex items-center gap-2 text-[10px] font-bold uppercase tracking-[0.18em] text-brand-200"><?= icon('glowstick', 'h-4 w-4') ?> Concert tip</div>
            <p class="mt-2 text-sm font-semibold leading-relaxed">Datang lebih awal, aktifkan QR di e-ticket, dan janjian di Meetup Point biar nggak nyasar.</p>
            <a href="<?= e(url('user/tickets.php')) ?>" class="mt-4 inline-flex items-center gap-1 text-xs font-bold text-pink">Buka tiket saya <?= icon('arrow-right', 'h-3.5 w-3.5') ?></a>
        </div>

        <?php if ($favoriteIds): ?>
            <div class="card card-pad">
                <p class="text-sm font-bold">Favorit kamu</p>
                <div class="mt-3 space-y-2">
                    <?php
                    $favStmt = db()->prepare('SELECT e.id, e.title, e.slug, e.start_at FROM favorites f JOIN events e ON e.id = f.event_id WHERE f.user_id = ? ORDER BY f.created_at DESC LIMIT 3');
                    $favStmt->execute([$userId]);
                    foreach ($favStmt->fetchAll() as $fav): ?>
                        <a href="<?= e(url('user/event.php?slug=' . urlencode($fav['slug']))) ?>" class="flex items-center gap-2 rounded-xl px-2 py-1.5 text-xs font-semibold text-ink hover:bg-brand-50">
                            <?= icon('heart', 'h-3.5 w-3.5 text-pink') ?><span class="truncate"><?= e($fav['title']) ?></span>
                        </a>
                    <?php endforeach; ?>
                </div>
            </div>
        <?php endif; ?>
    </div>
</section>
<?php require APP_ROOT . '/includes/layouts/user_footer.php'; ?>
