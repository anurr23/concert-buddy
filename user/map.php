<?php

require_once dirname(__DIR__) . '/config/config.php';
require_login();

$eventId = (int) ($_GET['event'] ?? 0);
$eventModel = new EventModel();

$event = $eventModel->find($eventId);

if (!$event) {
    abort(404, 'Event tidak ditemukan.');
}

$zones = $eventModel->zones($eventId);
$seatRows = $eventModel->seatRows($eventId);

$seatsByZone = [];
foreach ($seatRows as $seat) {
    $seatsByZone[$seat['zone_id']]['zone'] = $seat;
    $seatsByZone[$seat['zone_id']]['seats'][] = $seat;
}

$seatStats = ['available' => 0, 'held' => 0, 'sold' => 0, 'blocked' => 0];
foreach ($seatRows as $seat) {
    $seatStats[$seat['status']] = ($seatStats[$seat['status']] ?? 0) + 1;
}

$meetupZones = array_values(array_filter($zones, fn ($zone) => $zone['zone_type'] === 'meetup'));

$seatStatus = ['available' => 0, 'held' => 1, 'sold' => 2, 'blocked' => 3];
$seatPayload = [];
foreach ($seatRows as $seat) {
    $seatPayload[(int) $seat['zone_id']][] = [
        (string) $seat['row_label'],
        (string) $seat['seat_number'],
        $seatStatus[$seat['status']] ?? 0,
    ];
}

$venue3d = [
    'zones' => array_map(static fn (array $zone): array => [
        'id' => (int) $zone['id'],
        'name' => $zone['name'],
        'type' => $zone['zone_type'],
        'color' => $zone['color'],
        'x' => (float) $zone['x_percent'],
        'y' => (float) $zone['y_percent'],
        'w' => (float) $zone['width_percent'],
        'h' => (float) $zone['height_percent'],
    ], $zones),
    'seats' => (object) $seatPayload,
];

$pageTitle = 'Venue Map';
$active = 'tickets';
require APP_ROOT . '/includes/layouts/user_header.php';
?>
<div class="flex flex-col gap-3 sm:flex-row sm:items-end sm:justify-between">
    <div>
        <a href="<?= e(url('user/event.php?slug=' . urlencode($event['slug']))) ?>" class="inline-flex items-center gap-1 text-xs font-semibold text-muted hover:text-brand-700"><?= icon('arrow-left', 'h-3.5 w-3.5') ?> Event detail</a>
        <h1 class="mt-1 text-2xl font-bold tracking-tight sm:text-3xl">Venue map</h1>
        <p class="mt-1 text-sm text-muted"><?= e($event['title']) ?> · <?= e($event['venue_name']) ?>, <?= e($event['city']) ?></p>
    </div>
    <?php if ($event['map_url']): ?>
        <a href="<?= e($event['map_url']) ?>" target="_blank" rel="noopener" class="btn-outline btn-sm self-start"><?= icon('map-pin', 'h-4 w-4') ?> Buka Google Maps</a>
    <?php endif; ?>
</div>

<div class="mt-5 flex flex-wrap items-center gap-x-3 gap-y-1.5">
    <span class="text-[10px] font-bold uppercase tracking-[0.14em] text-muted">Tampilan peta</span>
    <div class="inline-flex rounded-xl border border-line bg-white p-0.5" role="group" aria-label="Mode tampilan peta">
        <button type="button" class="map-mode-btn" data-map-mode="2d" aria-pressed="true">2D</button>
        <button type="button" class="map-mode-btn hidden" data-map-mode="3d" data-map-3d-toggle aria-pressed="false">3D</button>
    </div>
    <span class="hidden text-[10px] font-semibold text-rose-600" data-map-3d-note>Mode 3D butuh WebGL. Aktifkan hardware acceleration di browser.</span>
</div>

<div class="mt-3 grid grid-cols-1 gap-5 lg:grid-cols-[1.5fr_1fr] lg:items-start">
    <section class="card overflow-hidden" data-map-2d>
        <div class="flex flex-wrap items-center justify-between gap-2 border-b border-line/70 bg-brand-50/50 px-4 py-3">
            <div class="flex items-center gap-2"><span class="flex h-8 w-8 items-center justify-center rounded-xl bg-brand-100 text-brand-700"><?= icon('venue', 'h-4 w-4') ?></span><h2 class="text-sm font-bold">Peta area</h2></div>
            <div class="flex flex-wrap gap-2 text-[9px] font-semibold text-muted">
                <span class="flex items-center gap-1"><span class="h-2 w-2 rounded-full bg-ink"></span> Stage</span>
                <span class="flex items-center gap-1"><span class="h-2 w-2 rounded-full bg-brand-600"></span> Gate</span>
                <span class="flex items-center gap-1"><span class="h-2 w-2 rounded-full bg-pink"></span> Meetup</span>
                <span class="flex items-center gap-1"><span class="h-2 w-2 rounded-full bg-emerald-500"></span> Fasilitas</span>
            </div>
        </div>

        <div class="p-4">
            <div class="relative aspect-[16/10] w-full overflow-hidden rounded-2xl bg-[#241536] bg-grid ring-1 ring-brand-900/10">
                <?php foreach ($zones as $zone): ?>
                    <button type="button"
                            class="group absolute overflow-hidden rounded-lg border border-white/25 p-1 text-center text-[7px] font-bold leading-tight text-white transition hover:z-10 hover:scale-[1.03] hover:ring-2 hover:ring-white/60 sm:text-[9px]"
                            style="left: <?= (float) $zone['x_percent'] ?>%; top: <?= (float) $zone['y_percent'] ?>%; width: <?= (float) $zone['width_percent'] ?>%; height: <?= (float) $zone['height_percent'] ?>%; background: <?= e($zone['color']) ?>CC;"
                            data-zone-target="zone-<?= (int) $zone['id'] ?>"
                            title="<?= e($zone['name'] . ' · ' . ucfirst($zone['zone_type'])) ?>">
                        <span class="flex h-full flex-col items-center justify-center gap-0.5">
                            <?= icon(match ($zone['zone_type']) {
                                'stage' => 'music',
                                'gate' => 'gate',
                                'meetup' => 'users',
                                'medical' => 'shield',
                                'merch' => 'shopping-cart',
                                'food' => 'party',
                                default => 'venue',
                            }, 'h-3 w-3 opacity-80 sm:h-4 sm:w-4') ?>
                            <span class="line-clamp-2"><?= e($zone['name']) ?></span>
                        </span>
                    </button>
                <?php endforeach; ?>
                <?php if (!$zones): ?>
                    <div class="absolute inset-0 flex items-center justify-center text-sm text-white/60">Peta venue belum tersedia.</div>
                <?php endif; ?>
            </div>
            <p class="mt-3 flex items-center gap-1.5 text-[11px] text-muted"><?= icon('info', 'h-3.5 w-3.5') ?> Ketuk area pada peta untuk melihat detail dan ketersediaan kursi.</p>
        </div>
    </section>

    <section class="card hidden overflow-hidden" data-map-3d>
        <div class="flex flex-wrap items-center justify-between gap-2 border-b border-line/70 bg-brand-50/50 px-4 py-3">
            <div class="flex items-center gap-2"><span class="flex h-8 w-8 items-center justify-center rounded-xl bg-brand-100 text-brand-700"><?= icon('venue', 'h-4 w-4') ?></span><h2 class="text-sm font-bold">Peta 3D</h2></div>
            <button type="button" class="btn-outline btn-sm" data-venue-reset><?= icon('refresh', 'h-3.5 w-3.5') ?> Reset kamera</button>
        </div>
        <div class="p-4">
            <div class="relative aspect-[16/10] w-full overflow-hidden rounded-2xl bg-[#140b24] ring-1 ring-brand-900/10"
                 data-venue-3d
                 data-three-url="<?= e(asset('vendor/three.module.min.js')) ?>">
                <div class="absolute inset-0" data-venue-canvas></div>
                <div class="pointer-events-none absolute inset-0 z-10" data-venue-labels></div>
                <div class="absolute inset-0 z-20 grid place-items-center bg-[#140b24]/80 px-4 text-center text-xs font-semibold text-white/80" data-venue-loading>Memuat peta 3D...</div>
                <div class="absolute inset-0 z-20 place-items-center bg-[#140b24]/90 px-4 text-center text-xs font-semibold text-white/80" style="display: none;" data-venue-error>Peta 3D tidak dapat dimuat. Gunakan tampilan 2D.</div>
            </div>
            <p class="mt-3 flex items-center gap-1.5 text-[11px] text-muted"><?= icon('info', 'h-3.5 w-3.5') ?> Seret untuk memutar, scroll atau pinch untuk zoom. Ketuk area untuk melihat kursi.</p>
        </div>
    </section>

    <aside class="space-y-4">
        <div class="card card-pad">
            <h2 class="text-sm font-bold">Informasi venue</h2>
            <div class="mt-3 space-y-1">
                <div class="kv"><dt>Venue</dt><dd><?= e($event['venue_name']) ?></dd></div>
                <div class="kv"><dt>Kota</dt><dd><?= e($event['city']) ?></dd></div>
                <div class="kv"><dt>Kapasitas</dt><dd><?= number_format((int) $event['capacity'], 0, ',', '.') ?> orang</dd></div>
                <div class="kv"><dt>Jadwal</dt><dd><?= e(format_datetime($event['start_at'])) ?></dd></div>
            </div>
            <?php if ($event['address']): ?><p class="mt-3 rounded-xl bg-brand-50 p-3 text-[11px] leading-relaxed text-muted"><?= e($event['address']) ?></p><?php endif; ?>
        </div>

        <?php if ($seatRows): ?>
            <div class="card card-pad">
                <h2 class="text-sm font-bold">Ketersediaan kursi</h2>
                <div class="mt-3 grid grid-cols-2 gap-2">
                    <div class="rounded-xl bg-emerald-50 p-2.5 text-center"><p class="text-lg font-bold text-emerald-700"><?= $seatStats['available'] ?></p><p class="text-[9px] font-semibold uppercase tracking-wide text-emerald-700/70">Tersedia</p></div>
                    <div class="rounded-xl bg-slate-100 p-2.5 text-center"><p class="text-lg font-bold text-slate-600"><?= $seatStats['sold'] ?></p><p class="text-[9px] font-semibold uppercase tracking-wide text-slate-500">Terjual</p></div>
                </div>
                <div class="mt-3 flex flex-wrap gap-2 text-[10px] text-muted">
                    <span class="flex items-center gap-1"><span class="h-3 w-3 rounded bg-emerald-400"></span> Tersedia</span>
                    <span class="flex items-center gap-1"><span class="h-3 w-3 rounded bg-amber-400"></span> Ditahan</span>
                    <span class="flex items-center gap-1"><span class="h-3 w-3 rounded bg-slate-400"></span> Terjual</span>
                    <span class="flex items-center gap-1"><span class="h-3 w-3 rounded bg-rose-400"></span> Diblokir</span>
                </div>
            </div>
        <?php endif; ?>

        <?php if ($meetupZones): ?>
            <div class="card card-pad bg-gradient-to-br from-pink/10 via-white to-brand-50">
                <p class="flex items-center gap-2 text-xs font-bold text-pink"><?= icon('users', 'h-4 w-4') ?> Meetup point</p>
                <?php foreach ($meetupZones as $zone): ?>
                    <p class="mt-2 text-sm font-bold"><?= e($zone['name']) ?></p>
                    <p class="mt-0.5 text-[11px] leading-relaxed text-muted"><?= e($zone['description'] ?: 'Titik kumpul resmi Concert Buddy. Cari teman dan foto bersama di sini.') ?></p>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>
    </aside>
</div>

<?php if ($seatsByZone): ?>
    <section class="mt-6">
        <div class="flex items-end justify-between">
            <div><p class="section-eyebrow">Reserved seating</p><h2 class="section-title mt-0.5">Pilih area & lihat kursi</h2></div>
            <span class="text-xs text-muted"><?= count($seatRows) ?> kursi</span>
        </div>
        <div class="mt-4 space-y-3">
            <?php foreach ($seatsByZone as $zoneId => $group): ?>
                <?php $zone = $group['zone']; $seats = $group['seats']; ?>
                <div id="zone-<?= (int) $zoneId ?>" class="card overflow-hidden">
                    <button type="button" class="flex w-full items-center justify-between gap-3 px-4 py-3 text-left transition hover:bg-brand-50/50" data-zone-toggle="zone-body-<?= (int) $zoneId ?>">
                        <div class="flex items-center gap-3">
                            <span class="h-8 w-1.5 rounded-full" style="background: <?= e($zone['color']) ?>"></span>
                            <div>
                                <p class="text-sm font-bold"><?= e($zone['zone_name']) ?></p>
                                <p class="text-[10px] text-muted"><?= e($zone['type_name'] ?: 'Reserved seat') ?> · <?= count($seats) ?> kursi</p>
                            </div>
                        </div>
                        <div class="flex items-center gap-2">
                            <?php $availableCount = count(array_filter($seats, fn ($seat) => $seat['status'] === 'available')); ?>
                            <span class="badge <?= $availableCount > 0 ? 'bg-emerald-100 text-emerald-700' : 'bg-rose-100 text-rose-700' ?>"><?= $availableCount ?> tersedia</span>
                            <?= icon('chevron-down', 'h-4 w-4 text-muted') ?>
                        </div>
                    </button>
                    <div id="zone-body-<?= (int) $zoneId ?>" class="hidden border-t border-line/60 p-4">
                        <div class="flex flex-wrap gap-1.5">
                            <?php foreach ($seats as $seat): ?>
                                <?php
                                $seatClass = match ($seat['status']) {
                                    'available' => 'bg-emerald-100 text-emerald-700 ring-emerald-200',
                                    'held' => 'bg-amber-100 text-amber-700 ring-amber-200',
                                    'sold' => 'bg-slate-200 text-slate-500 ring-slate-200',
                                    default => 'bg-rose-100 text-rose-600 ring-rose-200',
                                };
                                ?>
                                <span class="flex h-8 min-w-8 items-center justify-center rounded-lg px-1 text-[9px] font-bold ring-1 <?= $seatClass ?>" title="<?= e('Baris ' . $seat['row_label'] . ' nomor ' . $seat['seat_number'] . ' · ' . status_label($seat['status'])) ?>">
                                    <?= e($seat['row_label'] . $seat['seat_number']) ?>
                                </span>
                            <?php endforeach; ?>
                        </div>
                        <p class="mt-3 text-[10px] text-muted">Kursi dipilih otomatis saat pembayaran tiket reserved diverifikasi.</p>
                    </div>
                </div>
            <?php endforeach; ?>
        </div>
    </section>
<?php endif; ?>

<?php
$venueJson = json_encode($venue3d, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT);
$venueScript = e(asset('js/venue-map.js'));
$extraScripts = <<<HTML
<script type="application/json" data-venue-data>{$venueJson}</script>
<script>
document.querySelectorAll('[data-zone-toggle]').forEach((button) => {
  button.addEventListener('click', () => {
    const body = document.getElementById(button.dataset.zoneToggle);
    if (body) body.classList.toggle('hidden');
  });
});
document.querySelectorAll('[data-zone-target]').forEach((button) => {
  button.addEventListener('click', () => {
    const target = document.getElementById(button.dataset.zoneTarget);
    if (target) {
      target.scrollIntoView({ behavior: 'smooth', block: 'center' });
      const body = target.querySelector('[id^="zone-body-"]');
      if (body) body.classList.remove('hidden');
    }
  });
});
</script>
<script src="{$venueScript}"></script>
HTML;
require APP_ROOT . '/includes/layouts/user_footer.php';
?>
