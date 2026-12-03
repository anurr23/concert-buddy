<?php

require_once dirname(__DIR__, 2) . '/config/config.php';
require_permission('live.manage');

$pdo = db();
$user = current_user();
$userId = (int) $user['id'];
$visible = visible_event_ids();
$scopeIds = $visible !== null ? ($visible ?: [0]) : null;

$events = [];
$stmt = $pdo->query(
    "SELECT e.id, e.title, e.start_at, e.status, v.name AS venue_name, v.city
     FROM events e JOIN venues v ON v.id = e.venue_id
     WHERE e.status IN ('published','on_sale','ongoing')
     ORDER BY FIELD(e.status, 'ongoing','on_sale','published'), e.start_at ASC"
);

foreach ($stmt->fetchAll() as $row) {
    if ($scopeIds === null || in_array((int) $row['id'], $scopeIds, true)) {
        $events[] = $row;
    }
}

$eventId = (int) ($_GET['event'] ?? $_POST['event_id'] ?? 0);

if ($eventId <= 0 && $events) {
    $eventId = (int) $events[0]['id'];
}

if ($eventId > 0 && !operator_can_manage_event($eventId)) {
    abort(403, 'Kamu tidak memiliki akses ke event ini.');
}

$event = null;
$state = null;
$setlist = [];
$requests = [];
$requestStats = ['encore' => 0, 'glowstick' => 0, 'song' => 0];

if ($eventId > 0) {
    $stmt = $pdo->prepare(
        'SELECT e.*, v.name AS venue_name, v.city, ls.is_live, ls.current_setlist_id, ls.volume_level,
                ls.vibe_level, ls.glowstick_mode, ls.message AS live_message, ls.updated_at AS live_updated_at,
                u.name AS updated_by_name
         FROM events e
         JOIN venues v ON v.id = e.venue_id
         LEFT JOIN event_live_state ls ON ls.event_id = e.id
         LEFT JOIN users u ON u.id = ls.updated_by
         WHERE e.id = ? LIMIT 1'
    );
    $stmt->execute([$eventId]);
    $event = $stmt->fetch() ?: null;
}

if ($event && is_post()) {
    csrf_verify();
    $action = (string) ($_POST['_action'] ?? '');

    try {
        if ($action === 'start' || $action === 'stop') {
            $isLive = $action === 'start' ? 1 : 0;
            $pdo->prepare(
                'INSERT INTO event_live_state (event_id, is_live, updated_by, updated_at)
                 VALUES (?, ?, ?, NOW())
                 ON DUPLICATE KEY UPDATE is_live = VALUES(is_live), updated_by = VALUES(updated_by), updated_at = NOW()'
            )->execute([$eventId, $isLive, $userId]);

            if ($isLive) {
                $pdo->prepare("UPDATE events SET status = 'ongoing', updated_at = NOW() WHERE id = ? AND status IN ('published','on_sale')")
                    ->execute([$eventId]);
            }

            log_activity('live', $isLive ? 'start' : 'stop', ($isLive ? 'Mulai' : 'Hentikan') . ' live concert ' . $event['title'], 'event', $eventId);
            flash_success($isLive ? 'Live concert dimulai. Pengunjung dapat menyinkronkan malam ini.' : 'Live concert dihentikan.');
        }

        if ($action === 'update') {
            $volume = max(0, min(100, (int) ($_POST['volume_level'] ?? 70)));
            $vibe = max(0, min(100, (int) ($_POST['vibe_level'] ?? 60)));
            $glow = (string) ($_POST['glowstick_mode'] ?? 'purple');
            $message = trim((string) ($_POST['message'] ?? ''));
            $setlistId = (int) ($_POST['current_setlist_id'] ?? 0);

            if (!in_array($glow, ['purple', 'pink', 'rainbow', 'pulse', 'off'], true)) {
                $glow = 'purple';
            }

            if ($setlistId > 0) {
                $stmt = $pdo->prepare('SELECT COUNT(*) FROM event_setlist_items WHERE id = ? AND event_id = ?');
                $stmt->execute([$setlistId, $eventId]);

                if ((int) $stmt->fetchColumn() === 0) {
                    throw new RuntimeException('Lagu tidak ditemukan pada setlist event ini.');
                }
            }

            $pdo->prepare(
                'INSERT INTO event_live_state (event_id, is_live, current_setlist_id, volume_level, vibe_level, glowstick_mode, message, updated_by, updated_at)
                 VALUES (?, 0, ?, ?, ?, ?, ?, ?, NOW())
                 ON DUPLICATE KEY UPDATE current_setlist_id = VALUES(current_setlist_id), volume_level = VALUES(volume_level),
                    vibe_level = VALUES(vibe_level), glowstick_mode = VALUES(glowstick_mode), message = VALUES(message),
                    updated_by = VALUES(updated_by), updated_at = NOW()'
            )->execute([$eventId, $setlistId ?: null, $volume, $vibe, $glow, $message ?: null, $userId]);

            if ($setlistId > 0) {
                $pdo->prepare('UPDATE event_setlist_items SET is_current = 0 WHERE event_id = ?')->execute([$eventId]);
                $pdo->prepare('UPDATE event_setlist_items SET is_current = 1, played_at = COALESCE(played_at, NOW()) WHERE id = ? AND event_id = ?')
                    ->execute([$setlistId, $eventId]);
            }

            log_activity('live', 'update', 'Perbarui live state ' . $event['title'], 'event', $eventId);
            flash_success('Live state diperbarui.');
        }

        if ($action === 'clear_requests') {
            $pdo->prepare('DELETE FROM event_live_requests WHERE event_id = ?')->execute([$eventId]);
            flash_success('Request penonton dibersihkan.');
        }
    } catch (Throwable $e) {
        flash_error($e->getMessage());
    }

    redirect('admin/transactions/live.php?event=' . $eventId);
}

if ($event) {
    $stmt = $pdo->prepare('SELECT * FROM event_setlist_items WHERE event_id = ? ORDER BY position ASC');
    $stmt->execute([$eventId]);
    $setlist = $stmt->fetchAll();

    $stmt = $pdo->prepare(
        'SELECT r.*, u.name AS user_name, u.username
         FROM event_live_requests r JOIN users u ON u.id = r.user_id
         WHERE r.event_id = ? ORDER BY r.created_at DESC LIMIT 40'
    );
    $stmt->execute([$eventId]);
    $requests = $stmt->fetchAll();

    $stmt = $pdo->prepare('SELECT request_type, COUNT(*) AS total FROM event_live_requests WHERE event_id = ? GROUP BY request_type');
    $stmt->execute([$eventId]);

    foreach ($stmt->fetchAll() as $row) {
        $requestStats[$row['request_type']] = (int) $row['total'];
    }
}

$isLive = $event && (int) ($event['is_live'] ?? 0) === 1;
$glowModes = ['purple' => 'Purple wave', 'pink' => 'Pink flash', 'rainbow' => 'Rainbow', 'pulse' => 'Pulse beat', 'off' => 'Mati'];
$currentSong = null;

if ($event && (int) ($event['current_setlist_id'] ?? 0) > 0) {
    foreach ($setlist as $song) {
        if ((int) $song['id'] === (int) $event['current_setlist_id']) {
            $currentSong = $song;
            break;
        }
    }
}

$pageTitle = 'Live Concert';
$pageSubtitle = 'Kendalikan setlist, glowstick, dan suasana panggung secara real-time.';
$active = 'transactions/live';
require APP_ROOT . '/includes/layouts/admin_header.php';
?>
<div class="mb-5 flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
    <div>
        <p class="section-eyebrow">Operator</p>
        <h2 class="text-xl font-bold sm:text-2xl">Live concert</h2>
        <p class="mt-0.5 text-xs text-muted">Perubahan langsung tampil di halaman live pengunjung melalui polling.</p>
    </div>
    <?php if ($event): ?>
        <div class="flex flex-wrap gap-2">
            <a href="<?= e(url('user/live.php?event=' . $eventId)) ?>" target="_blank" rel="noopener" class="btn-outline btn-sm"><?= icon('external', 'h-4 w-4') ?> Lihat halaman live</a>
            <a href="<?= e(url('admin/master/event.php?event=' . $eventId . '&tab=setlist')) ?>" class="btn-outline btn-sm"><?= icon('music', 'h-4 w-4') ?> Kelola setlist</a>
        </div>
    <?php endif; ?>
</div>

<form method="get" data-ajax-filter class="card mb-4 flex flex-col gap-2 p-3 sm:flex-row sm:items-center">
    <label class="text-[11px] font-bold uppercase tracking-wide text-muted sm:w-28">Event</label>
    <select name="event" class="input flex-1" data-auto-submit>
        <?php foreach ($events as $option): ?>
            <option value="<?= (int) $option['id'] ?>" <?= selected($eventId, $option['id']) ?>><?= e($option['title'] . ' Â· ' . $option['venue_name'] . ' Â· ' . format_date($option['start_at'])) ?></option>
        <?php endforeach; ?>
        <?php if (!$events): ?><option value="">Belum ada event aktif</option><?php endif; ?>
    </select>
</form>

<?php if (!$event): ?>
    <div class="empty-state">
        <span class="flex h-14 w-14 items-center justify-center rounded-2xl bg-brand-100 text-brand-600"><?= icon('radio', 'h-7 w-7') ?></span>
        <h3 class="mt-4 text-base font-bold">Belum ada event untuk live control</h3>
        <p class="mt-1 max-w-sm text-sm text-muted">Ubah status event menjadi on_sale atau ongoing terlebih dahulu.</p>
    </div>
<?php else: ?>
    <section class="relative overflow-hidden rounded-3xl bg-brand-deep p-5 text-white shadow-lift sm:p-7">
        <div class="absolute inset-0 bg-grid opacity-25"></div>
        <div class="absolute -right-12 -top-12 h-52 w-52 rounded-full bg-pink/25 blur-3xl"></div>
        <div class="relative flex flex-col gap-4 sm:flex-row sm:items-center sm:justify-between">
            <div>
                <p class="flex items-center gap-2 text-[10px] font-bold uppercase tracking-[0.2em] text-brand-200">
                    <?php if ($isLive): ?><span class="flex items-center gap-1.5 rounded-full bg-rose-600 px-2 py-0.5 text-[9px] text-white"><span class="h-1.5 w-1.5 animate-pulse rounded-full bg-white"></span> LIVE</span><?php endif; ?>
                    <?= e($event['venue_name']) ?>, <?= e($event['city']) ?>
                </p>
                <h3 class="mt-2 text-2xl font-bold sm:text-3xl"><?= e($event['title']) ?></h3>
                <p class="mt-1 text-xs text-white/65"><?= e(format_datetime($event['start_at'])) ?> Â· <?= e(status_label($event['status'])) ?></p>
                <?php if ($event['live_message']): ?><p class="mt-2 rounded-xl bg-white/10 px-3 py-1.5 text-[11px] ring-1 ring-white/15">â€œ<?= e($event['live_message']) ?>â€</p><?php endif; ?>
            </div>
            <form method="post" data-ajax-action class="shrink-0">
                <?= csrf_field() ?>
                <input type="hidden" name="_action" value="<?= $isLive ? 'stop' : 'start' ?>">
                <button type="submit" class="<?= $isLive ? 'btn-outline border-white/30 text-white hover:bg-white/10' : 'btn-primary' ?> btn-sm" <?= $isLive ? 'data-confirm="Hentikan live concert ini?"' : '' ?>>
                    <?= icon($isLive ? 'pause' : 'play', 'h-4 w-4') ?> <?= $isLive ? 'Hentikan live' : 'Mulai live' ?>
                </button>
            </form>
        </div>
    </section>

    <div class="mt-4 grid gap-3 sm:grid-cols-2 xl:grid-cols-4">
        <?php foreach ([
            ['mic', 'Lagu aktif', $currentSong ? $currentSong['title'] : 'Belum dipilih', 'bg-brand-100 text-brand-700'],
            ['volume', 'Volume', (int) ($event['volume_level'] ?? 70) . '%', 'bg-amber-100 text-amber-700'],
            ['sparkles', 'Vibe', (int) ($event['vibe_level'] ?? 60) . '%', 'bg-pink/10 text-pink'],
            ['heart', 'Request', number_format(array_sum($requestStats), 0, ',', '.'), 'bg-emerald-100 text-emerald-700'],
        ] as $stat): ?>
            <div class="stat-card">
                <span class="stat-icon <?= e($stat[3]) ?>"><?= icon($stat[0], 'h-5 w-5') ?></span>
                <p class="mt-3 text-[10px] font-bold uppercase tracking-[0.14em] text-muted"><?= e($stat[1]) ?></p>
                <p class="mt-0.5 text-lg font-bold leading-tight"><?= e($stat[2]) ?></p>
            </div>
        <?php endforeach; ?>
    </div>

    <div class="mt-4 grid gap-4 xl:grid-cols-[1.15fr_.85fr] xl:items-start">
        <form method="post" data-ajax-action class="card card-pad">
            <?= csrf_field() ?>
            <input type="hidden" name="_action" value="update">
            <div class="flex items-center gap-2"><span class="flex h-8 w-8 items-center justify-center rounded-xl bg-brand-100 text-brand-700"><?= icon('sliders', 'h-4 w-4') ?></span><h3 class="text-sm font-bold">Kontrol panggung</h3></div>

            <div class="mt-4 space-y-4">
                <div>
                    <label class="label" for="current_setlist_id">Lagu yang sedang tampil</label>
                    <select id="current_setlist_id" name="current_setlist_id" class="input">
                        <option value="">â€” Tidak ada / jeda â€”</option>
                        <?php foreach ($setlist as $song): ?>
                            <option value="<?= (int) $song['id'] ?>" <?= selected($event['current_setlist_id'], $song['id']) ?>><?= e($song['title']) ?><?= $song['artist'] ? ' Â· ' . e($song['artist']) : '' ?></option>
                        <?php endforeach; ?>
                    </select>
                    <?php if (!$setlist): ?><p class="hint">Setlist belum diisi. <a class="link" href="<?= e(url('admin/master/event.php?event=' . $eventId . '&tab=setlist')) ?>">Tambah lagu</a>.</p><?php endif; ?>
                </div>

                <div class="grid gap-4 sm:grid-cols-2">
                    <div>
                        <label class="label" for="volume_level">Volume panggung <span class="text-brand-700" data-range-output="volume_level"><?= (int) ($event['volume_level'] ?? 70) ?>%</span></label>
                        <input id="volume_level" type="range" name="volume_level" min="0" max="100" value="<?= (int) ($event['volume_level'] ?? 70) ?>" class="w-full accent-brand-700" data-range>
                    </div>
                    <div>
                        <label class="label" for="vibe_level">Intensitas vibe <span class="text-brand-700" data-range-output="vibe_level"><?= (int) ($event['vibe_level'] ?? 60) ?>%</span></label>
                        <input id="vibe_level" type="range" name="vibe_level" min="0" max="100" value="<?= (int) ($event['vibe_level'] ?? 60) ?>" class="w-full accent-brand-700" data-range>
                    </div>
                </div>

                <div>
                    <label class="label" for="glowstick_mode">Mode glowstick</label>
                    <select id="glowstick_mode" name="glowstick_mode" class="input">
                        <?php foreach ($glowModes as $key => $label): ?><option value="<?= e($key) ?>" <?= selected($event['glowstick_mode'] ?? 'purple', $key) ?>><?= e($label) ?></option><?php endforeach; ?>
                    </select>
                    <p class="hint">Mode menentukan animasi dan warna glowstick di perangkat penonton.</p>
                </div>

                <div>
                    <label class="label" for="message">Pesan ke penonton</label>
                    <input id="message" type="text" name="message" value="<?= e($event['live_message'] ?? '') ?>" class="input" maxlength="255" placeholder="Contoh: Nyanyikan chorus terakhir bersama!">
                </div>
            </div>

            <div class="mt-5 flex flex-wrap gap-2">
                <button type="submit" class="btn-primary"><?= icon('save', 'h-4 w-4') ?> Terapkan perubahan</button>
                <a href="<?= e(url('admin/transactions/live.php?event=' . $eventId)) ?>" class="btn-ghost">Reset</a>
            </div>
        </form>

        <div class="space-y-4">
            <div class="card overflow-hidden">
                <div class="flex items-center justify-between border-b border-line/70 bg-brand-50/50 px-4 py-3">
                    <div><p class="text-sm font-bold">Request penonton</p><p class="text-[11px] text-muted">Encore, lagu, dan glowstick</p></div>
                    <?php if ($requests): ?>
                        <form method="post" data-ajax-action><?= csrf_field() ?><input type="hidden" name="_action" value="clear_requests"><button type="submit" class="text-[10px] font-bold text-rose-600 hover:underline" data-confirm="Hapus semua request event ini?">Bersihkan</button></form>
                    <?php endif; ?>
                </div>
                <div class="grid grid-cols-3 divide-x divide-line/60 border-b border-line/60 text-center">
                    <div class="p-3"><p class="text-lg font-bold text-brand-800"><?= (int) $requestStats['encore'] ?></p><p class="text-[9px] font-bold uppercase tracking-wide text-muted">Encore</p></div>
                    <div class="p-3"><p class="text-lg font-bold text-pink"><?= (int) $requestStats['glowstick'] ?></p><p class="text-[9px] font-bold uppercase tracking-wide text-muted">Glowstick</p></div>
                    <div class="p-3"><p class="text-lg font-bold text-amber-600"><?= (int) $requestStats['song'] ?></p><p class="text-[9px] font-bold uppercase tracking-wide text-muted">Lagu</p></div>
                </div>
                <div class="max-h-[420px] divide-y divide-line/60 overflow-y-auto">
                    <?php foreach ($requests as $request): ?>
                        <div class="flex items-start gap-2.5 px-4 py-2.5">
                            <span class="flex h-7 w-7 shrink-0 items-center justify-center rounded-lg <?= $request['request_type'] === 'encore' ? 'bg-brand-100 text-brand-700' : ($request['request_type'] === 'glowstick' ? 'bg-pink/10 text-pink' : 'bg-amber-100 text-amber-700') ?>">
                                <?= icon($request['request_type'] === 'encore' ? 'repeat' : ($request['request_type'] === 'glowstick' ? 'sparkles' : 'music'), 'h-3.5 w-3.5') ?>
                            </span>
                            <div class="min-w-0 flex-1">
                                <p class="truncate text-[11px] font-semibold"><?= e($request['user_name']) ?> <span class="font-normal text-muted">Â· <?= e($request['request_type']) ?></span></p>
                                <p class="truncate text-[10px] text-muted"><?= e($request['payload'] ?: 'Tanpa pesan') ?></p>
                            </div>
                            <span class="shrink-0 text-[9px] text-muted"><?= e(date('H:i', strtotime($request['created_at']))) ?></span>
                        </div>
                    <?php endforeach; ?>
                    <?php if (!$requests): ?><p class="p-6 text-center text-[11px] text-muted">Belum ada request dari penonton.</p><?php endif; ?>
                </div>
            </div>

            <div class="card card-pad bg-brand-50/60">
                <p class="flex items-center gap-2 text-xs font-bold text-brand-900"><?= icon('info', 'h-4 w-4') ?> Cara kerja live sync</p>
                <ul class="mt-2 space-y-1 text-[11px] leading-relaxed text-brand-800/75">
                    <li>â€¢ Penonton membuka halaman Live Concert dan menerima pembaruan tiap beberapa detik.</li>
                    <li>â€¢ Perubahan setlist, volume, vibe, dan glowstick tersimpan di event_live_state.</li>
                    <li>â€¢ Hentikan live setelah konser selesai agar polling berhenti.</li>
                </ul>
            </div>
        </div>
    </div>

    <?php
    $extraScripts = <<<'HTML'
<script>
document.querySelectorAll('[data-range]').forEach((input) => {
  const output = document.querySelector('[data-range-output="' + input.name + '"]');
  const sync = () => { if (output) output.textContent = input.value + '%'; };
  input.addEventListener('input', sync);
  sync();
});
</script>
HTML;
    require APP_ROOT . '/includes/layouts/admin_footer.php';
    ?>
<?php endif; ?>
