<?php

require_once dirname(__DIR__) . '/config/config.php';
require_login();

$user = current_user();
$userId = (int) $user['id'];
$slug = trim((string) ($_GET['slug'] ?? ''));
$eventModel = new EventModel();

$event = $eventModel->findBySlug($slug);

if (!$event) {
    abort(404, 'Event tidak ditemukan.');
}

if (!in_array($event['status'], ['published', 'on_sale', 'ongoing', 'completed'], true) && !is_staff()) {
    abort(404, 'Event belum dipublikasikan.');
}

if (is_post()) {
    csrf_verify();
    $action = (string) ($_POST['_action'] ?? '');

    if ($action === 'favorite') {
        $added = $eventModel->toggleFavorite($userId, (int) $event['id']);
        flash_success($added ? 'Event ditambahkan ke favorit.' : 'Event dihapus dari favorit.');

        redirect('user/event.php?slug=' . urlencode($event['slug']));
    }

    if ($action === 'add_to_cart') {
        $typeId = (int) ($_POST['type_id'] ?? 0);
        $qty = max(1, (int) ($_POST['quantity'] ?? 1));

        $type = $eventModel->activeTicketType($typeId, (int) $event['id']);

        if (!$type) {
            flash_error('Jenis tiket tidak tersedia.');
        } elseif (!sales_window_open($event)) {
            flash_error('Penjualan tiket event ini sedang ditutup.');
        } elseif ($qty > (int) $type['max_per_order']) {
            flash_error('Maksimal ' . $type['max_per_order'] . ' tiket per transaksi.');
        } elseif ($qty > ticket_type_available($type)) {
            flash_error('Stok tidak mencukupi. Tersisa ' . ticket_type_available($type) . ' tiket.');
        } else {
            $stmt = db()->prepare(
                'INSERT INTO cart_items (user_id, event_ticket_type_id, quantity) VALUES (?, ?, ?)
                 ON DUPLICATE KEY UPDATE quantity = LEAST(quantity + VALUES(quantity), ?)'
            );
            $stmt->execute([$userId, $typeId, $qty, (int) $type['max_per_order']]);
            flash_success($qty . ' tiket ' . $type['name'] . ' masuk ke keranjang.');
            redirect('user/cart.php');
        }

        redirect('user/event.php?slug=' . urlencode($event['slug']));
    }
}

$artists = $eventModel->lineup((int) $event['id']);
$types = event_ticket_types((int) $event['id']);
$zones = $eventModel->zones((int) $event['id']);
$seatRows = $eventModel->seatRows((int) $event['id']);
$venue3d = venue_3d_payload($zones, $seatRows);
$venueJson = json_encode($venue3d, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT);
$isFavorite = $eventModel->isFavorite($userId, (int) $event['id']);
$live = $eventModel->liveState((int) $event['id']);

$poster = poster_url($event);
$pageTitle = $event['title'];
$active = 'search';
require APP_ROOT . '/includes/layouts/user_header.php';
?>
<div class="flex items-center gap-2 text-xs text-muted">
    <a href="<?= e(url('user/home.php')) ?>" class="hover:text-brand-700">Home</a>
    <?= icon('chevron-right', 'h-3 w-3') ?>
    <a href="<?= e(url('user/search.php')) ?>" class="hover:text-brand-700">Konser</a>
    <?= icon('chevron-right', 'h-3 w-3') ?>
    <span class="truncate text-ink"><?= e($event['title']) ?></span>
</div>

<?php if ($live && $live['is_live']): ?>
    <a href="<?= e(url('user/live.php?event=' . (int) $event['id'])) ?>" class="mt-4 flex items-center justify-between gap-3 rounded-2xl bg-rose-600 px-4 py-3 text-white shadow-lg shadow-rose-600/20">
        <span class="flex items-center gap-2 text-sm font-bold"><span class="h-2 w-2 animate-pulse rounded-full bg-white"></span> LIVE sekarang</span>
        <span class="flex items-center gap-2 text-xs font-medium"><?= e($live['current_song'] ?: 'Live concert') ?> <?= icon('arrow-right', 'h-4 w-4') ?></span>
    </a>
<?php endif; ?>

<section class="mt-4 grid grid-cols-1 gap-6 lg:grid-cols-[380px_1fr] lg:items-start">
    <div class="relative overflow-hidden rounded-3xl bg-brand-deep shadow-lift lg:sticky lg:top-24">
        <div class="aspect-[4/5]">
            <?php if ($poster): ?>
                <img src="<?= e($poster) ?>" alt="<?= e($event['title']) ?>" class="h-full w-full object-cover">
            <?php else: ?>
                <div class="poster-fallback h-full"><span class="relative text-2xl font-bold"><?= e($event['title']) ?></span></div>
            <?php endif; ?>
        </div>
        <div class="absolute inset-x-0 top-0 flex items-start justify-between p-4">
            <?= status_badge($event['status']) ?>
            <form method="post" data-ajax-action>
                <?= csrf_field() ?>
                <input type="hidden" name="_action" value="favorite">
                <button type="submit" class="flex h-10 w-10 items-center justify-center rounded-full bg-white/90 text-pink shadow-sm backdrop-blur transition hover:scale-105" aria-label="Favorit">
                    <?= icon('heart', 'h-5 w-5', 2) ?>
                </button>
            </form>
        </div>
        <div class="absolute inset-x-0 bottom-0 bg-gradient-to-t from-ink via-ink/60 to-transparent p-5 pt-20 text-white">
            <p class="text-[10px] font-bold uppercase tracking-[0.2em] text-brand-200"><?= e($event['vendor_name'] ?: 'Concert Buddy') ?></p>
            <h1 class="mt-1 text-2xl font-bold leading-tight"><?= e($event['title']) ?></h1>
            <p class="mt-2 flex items-center gap-1.5 text-xs text-white/70"><?= icon('map-pin', 'h-3.5 w-3.5') ?> <?= e($event['venue_name']) ?>, <?= e($event['city']) ?></p>
        </div>
    </div>

    <div>
        <div class="grid grid-cols-2 gap-3 sm:grid-cols-3">
            <div class="card p-4">
                <span class="flex h-9 w-9 items-center justify-center rounded-xl bg-brand-100 text-brand-700"><?= icon('calendar', 'h-4 w-4') ?></span>
                <p class="mt-2 text-[10px] uppercase tracking-wide text-muted">Tanggal</p>
                <p class="text-sm font-bold"><?= e(format_date($event['start_at'])) ?></p>
                <p class="text-[11px] text-muted"><?= e(format_time($event['start_at'])) ?> WIB</p>
            </div>
            <div class="card p-4">
                <span class="flex h-9 w-9 items-center justify-center rounded-xl bg-brand-100 text-brand-700"><?= icon('venue', 'h-4 w-4') ?></span>
                <p class="mt-2 text-[10px] uppercase tracking-wide text-muted">Venue</p>
                <p class="truncate text-sm font-bold"><?= e($event['venue_name']) ?></p>
                <p class="text-[11px] text-muted"><?= e($event['city']) ?></p>
            </div>
            <div class="card col-span-2 p-4 sm:col-span-1">
                <span class="flex h-9 w-9 items-center justify-center rounded-xl bg-brand-100 text-brand-700"><?= icon('ticket', 'h-4 w-4') ?></span>
                <p class="mt-2 text-[10px] uppercase tracking-wide text-muted">Harga mulai</p>
                <p class="text-sm font-bold text-brand-800"><?= $types ? rupiah(min(array_column($types, 'price'))) : '-' ?></p>
                <p class="text-[11px] text-muted"><?= count($types) ?> kategori</p>
            </div>
        </div>

        <?php if ($artists): ?>
            <div class="mt-5">
                <p class="section-eyebrow">Lineup</p>
                <div class="mt-2 flex flex-wrap gap-2">
                    <?php foreach ($artists as $artist): ?>
                        <span class="inline-flex items-center gap-2 rounded-full border border-brand-200 bg-white px-3 py-1.5 text-xs font-semibold <?= $artist['is_headliner'] ? 'text-brand-800 ring-1 ring-brand-300' : 'text-muted' ?>">
                            <?= icon('mic', 'h-3.5 w-3.5') ?> <?= e($artist['name']) ?>
                            <?php if ($artist['is_headliner']): ?><span class="rounded-full bg-pink/10 px-1.5 py-0.5 text-[9px] font-bold text-pink">HEADLINER</span><?php endif; ?>
                        </span>
                    <?php endforeach; ?>
                </div>
            </div>
        <?php endif; ?>

        <div class="mt-6 card card-pad">
            <p class="section-eyebrow">Tentang event</p>
            <div class="mt-2 text-sm leading-relaxed text-muted"><?= nl2br(e($event['description'] ?: 'Informasi event akan segera diperbarui.')) ?></div>
            <dl class="mt-4 grid gap-x-6 gap-y-1 border-t border-line/70 pt-3 sm:grid-cols-2">
                <div class="kv"><dt>Gate dibuka</dt><dd><?= e(format_time($event['start_at'])) ?> WIB</dd></div>
                <div class="kv"><dt>Penjualan berakhir</dt><dd><?= e($event['sales_end_at'] ? format_datetime($event['sales_end_at']) : '-') ?></dd></div>
                <div class="kv"><dt>Kapasitas venue</dt><dd><?= number_format((int) $event['capacity'], 0, ',', '.') ?> orang</dd></div>
                <div class="kv"><dt>Alamat</dt><dd class="max-w-[220px]"><?= e($event['address'] ?: $event['city']) ?></dd></div>
            </dl>
            <div class="mt-3 flex flex-wrap gap-2">
                <?php if ($event['map_url']): ?>
                    <a href="<?= e($event['map_url']) ?>" target="_blank" rel="noopener" class="btn-outline btn-sm"><?= icon('map-pin', 'h-4 w-4') ?> Buka Maps</a>
                <?php endif; ?>
                <a href="<?= e(url('user/map.php?event=' . (int) $event['id'])) ?>" class="btn-outline btn-sm"><?= icon('venue', 'h-4 w-4') ?> Venue map</a>
                <button type="button" class="btn-outline btn-sm" data-share-event data-title="<?= e($event['title']) ?>" data-url="<?= e(url('user/event.php?slug=' . urlencode($event['slug']))) ?>"><?= icon('share', 'h-4 w-4') ?> Bagikan</button>
            </div>
        </div>

        <div class="mt-6" id="tickets">
            <div class="flex items-end justify-between">
                <div><p class="section-eyebrow">Pilih tiket</p><h2 class="section-title mt-0.5">Kategori & harga</h2></div>
                <?php if (!sales_window_open($event)): ?><span class="badge bg-rose-100 text-rose-700">Penjualan ditutup</span><?php endif; ?>
            </div>

            <div class="mt-3 space-y-3">
                <?php foreach ($types as $type): ?>
                    <?php $available = ticket_type_available($type); $progress = event_progress($type); ?>
                    <div class="card overflow-hidden <?= $available <= 0 ? 'opacity-70' : '' ?>">
                        <div class="flex flex-col gap-4 p-4 sm:flex-row sm:items-center sm:p-5">
                            <div class="flex items-start gap-3 sm:w-52 sm:shrink-0">
                                <span class="mt-0.5 h-10 w-1.5 rounded-full" style="background: <?= e($type['color']) ?>"></span>
                                <div>
                                    <p class="text-sm font-bold"><?= e($type['name']) ?></p>
                                    <p class="text-[11px] text-muted"><?= e($type['description'] ?: $type['category_name']) ?></p>
                                    <p class="mt-1 text-[10px] font-semibold <?= $available > 0 ? 'text-emerald-600' : 'text-rose-600' ?>">
                                        <?= $available > 0 ? 'Tersisa ' . number_format($available, 0, ',', '.') . ' tiket' : 'Sold out' ?>
                                    </p>
                                </div>
                            </div>
                            <div class="flex-1">
                                <div class="flex items-center justify-between text-[10px] text-muted"><span><?= number_format((int) $type['sold_count'], 0, ',', '.') ?> terjual</span><span><?= $progress ?>%</span></div>
                                <div class="progress-track mt-1"><div class="progress-bar" style="width: <?= $progress ?>%"></div></div>
                            </div>
                            <div class="flex items-center justify-between gap-4 sm:flex-col sm:items-end">
                                <p class="text-base font-bold text-brand-800"><?= rupiah($type['price']) ?></p>
                                <?php if ($available > 0 && sales_window_open($event)): ?>
                                    <form method="post" class="flex items-center gap-2">
                                        <?= csrf_field() ?>
                                        <input type="hidden" name="_action" value="add_to_cart">
                                        <input type="hidden" name="type_id" value="<?= (int) $type['id'] ?>">
                                        <div class="flex items-center rounded-lg border border-line bg-white">
                                            <button type="button" class="px-2 py-1.5 text-muted" data-qty-target="qty-<?= (int) $type['id'] ?>" data-qty-step="-1"><?= icon('minus', 'h-3.5 w-3.5') ?></button>
                                            <input id="qty-<?= (int) $type['id'] ?>" type="number" name="quantity" value="1" min="1" max="<?= min($available, (int) $type['max_per_order']) ?>" class="w-10 border-0 bg-transparent p-0 text-center text-xs font-bold focus:ring-0">
                                            <button type="button" class="px-2 py-1.5 text-muted" data-qty-target="qty-<?= (int) $type['id'] ?>" data-qty-step="1"><?= icon('plus', 'h-3.5 w-3.5') ?></button>
                                        </div>
                                        <button type="submit" class="btn-primary btn-sm"><?= icon('shopping-cart', 'h-3.5 w-3.5') ?> Tambah</button>
                                    </form>
                                <?php else: ?>
                                    <button type="button" disabled class="btn-outline btn-sm opacity-50">Tidak tersedia</button>
                                <?php endif; ?>
                            </div>
                        </div>
                    </div>
                <?php endforeach; ?>
                <?php if (!$types): ?><div class="empty-state"><p class="text-sm text-muted">Tiket belum tersedia untuk event ini.</p></div><?php endif; ?>
            </div>
        </div>

        <?php if ($zones): ?>
            <script type="application/json" data-venue-data><?= $venueJson ?></script>
            <div class="mt-6 card card-pad">
                <div class="flex items-center justify-between">
                    <div><p class="section-eyebrow">Venue map</p><h2 class="text-base font-bold">Lihat area & titik kumpul</h2></div>
                    <a href="<?= e(url('user/map.php?event=' . (int) $event['id'])) ?>" class="text-xs font-bold text-brand-700 hover:underline">Perbesar</a>
                </div>
                <div class="mt-3" data-map-2d>
                    <div class="relative aspect-[16/10] overflow-hidden rounded-2xl bg-[#241536] bg-grid">
                        <?php foreach ($zones as $zone): ?>
                            <div class="absolute flex items-center justify-center overflow-hidden rounded-lg border border-white/20 p-1 text-center text-[7px] font-bold text-white sm:text-[9px]"
                                 style="left: <?= (float) $zone['x_percent'] ?>%; top: <?= (float) $zone['y_percent'] ?>%; width: <?= (float) $zone['width_percent'] ?>%; height: <?= (float) $zone['height_percent'] ?>%; background: <?= e($zone['color']) ?>CC;">
                                <?= e($zone['name']) ?>
                            </div>
                        <?php endforeach; ?>
                    </div>
                    <p class="mt-2 hidden rounded-xl bg-amber-50 px-3 py-2 text-[11px] font-semibold text-amber-700" data-map-fallback-note>Tampilan 3D tidak tersedia di browser ini. Menampilkan peta 2D.</p>
                </div>
                <div class="mt-3 hidden" data-map-3d>
                    <div class="relative aspect-[16/10] w-full overflow-hidden rounded-2xl bg-[#140b24] ring-1 ring-brand-900/10"
                         data-venue-3d
                         data-three-url="<?= e(asset('vendor/three.module.min.js')) ?>">
                        <div class="absolute inset-0" data-venue-canvas></div>
                        <div class="pointer-events-none absolute inset-0 z-10" data-venue-labels></div>
                        <div class="absolute inset-0 z-20 grid place-items-center bg-[#140b24]/80 px-4 text-center text-xs font-semibold text-white/80" data-venue-loading>Memuat peta 3D...</div>
                        <div class="absolute inset-0 z-20 place-items-center bg-[#140b24]/90 px-4 text-center text-xs font-semibold text-white/80" style="display: none;" data-venue-error>Peta 3D tidak dapat dimuat. Gunakan tampilan 2D.</div>
                    </div>
                    <div class="mt-2 flex items-center justify-between gap-2">
                        <p class="text-[10px] text-muted">Seret untuk memutar, scroll atau pinch untuk zoom.</p>
                        <button type="button" class="btn-outline btn-sm shrink-0" data-venue-reset><?= icon('refresh', 'h-3.5 w-3.5') ?> Reset kamera</button>
                    </div>
                </div>
                <div class="mt-3 flex flex-wrap gap-3 text-[10px] text-muted">
                    <span class="flex items-center gap-1"><span class="h-2 w-2 rounded-full bg-pink"></span> Meetup point</span>
                    <span class="flex items-center gap-1"><span class="h-2 w-2 rounded-full bg-brand-600"></span> Gate masuk</span>
                    <span class="flex items-center gap-1"><span class="h-2 w-2 rounded-full bg-ink"></span> Stage</span>
                </div>
            </div>
        <?php endif; ?>
    </div>
</section>

<?php
$related = events_query(
    "e.id <> ? AND e.status IN ('published','on_sale','ongoing') AND (v.city = ? OR e.start_at >= NOW())",
    [(int) $event['id'], $event['city']],
    'e.start_at ASC',
    4
);
if ($related):
?>
<section class="mt-10">
    <div class="flex items-end justify-between">
        <div><p class="section-eyebrow">Mungkin kamu suka</p><h2 class="section-title mt-0.5">Konser lain di <?= e($event['city']) ?></h2></div>
        <a href="<?= e(url('user/search.php?city=' . urlencode($event['city']))) ?>" class="text-xs font-bold text-brand-700 hover:underline">Lihat semua</a>
    </div>
    <div class="mt-4 grid grid-cols-2 gap-3 sm:gap-4 lg:grid-cols-4">
        <?php foreach ($related as $eventItem): ?>
            <?php $event = $eventItem; require APP_ROOT . '/includes/partials/event-card.php'; ?>
        <?php endforeach; ?>
    </div>
</section>
<?php endif; ?>
<?php
$venueScript = e(asset('js/venue-map.js'));
$venueMarkup = $zones ? '<script src="' . $venueScript . '"></script>' : '';
$extraScripts = <<<HTML
<script>
document.querySelectorAll('[data-share-event]').forEach((button) => {
  button.addEventListener('click', async () => {
    const data = { title: button.dataset.title, text: 'Nonton bareng yuk!', url: button.dataset.url };
    try {
      if (navigator.share) { await navigator.share(data); }
      else { await navigator.clipboard.writeText(data.url); alert('Link event tersalin.'); }
    } catch (e) {}
  });
});
</script>
{$venueMarkup}
HTML;
require APP_ROOT . '/includes/layouts/user_footer.php';
?>
