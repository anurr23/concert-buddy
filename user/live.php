<?php

require_once dirname(__DIR__) . '/config/config.php';
require_login();

$user = current_user();
$userId = (int) $user['id'];
$eventId = (int) ($_GET['event'] ?? 0);

if ($eventId <= 0) {
    $row = db()->query("SELECT event_id FROM event_live_state WHERE is_live = 1 ORDER BY updated_at DESC LIMIT 1")->fetchColumn();

    if ($row) {
        $eventId = (int) $row;
    } else {
        $row = db()->query("SELECT id FROM events WHERE status IN ('on_sale','ongoing','published') ORDER BY start_at ASC LIMIT 1")->fetchColumn();
        $eventId = (int) ($row ?: 0);
    }
}

$event = null;
$state = null;
$setlist = [];
$current = null;
$requestCounts = ['encore' => 0, 'glowstick' => 0, 'song' => 0];
$myRequests = [];

if ($eventId > 0) {
    $stmt = db()->prepare(
        'SELECT e.*, v.name AS venue_name, v.city, ls.is_live, ls.current_setlist_id, ls.volume_level, ls.vibe_level,
                ls.glowstick_mode, ls.message AS live_message, ls.updated_at AS live_updated_at,
                s.title AS current_song, s.artist AS current_artist, s.duration_seconds, s.played_at
         FROM events e
         JOIN venues v ON v.id = e.venue_id
         LEFT JOIN event_live_state ls ON ls.event_id = e.id
         LEFT JOIN event_setlist_items s ON s.id = ls.current_setlist_id
         WHERE e.id = ? LIMIT 1'
    );
    $stmt->execute([$eventId]);
    $event = $stmt->fetch();
}

if ($event) {
    $stmt = db()->prepare('SELECT * FROM event_setlist_items WHERE event_id = ? ORDER BY position ASC');
    $stmt->execute([$eventId]);
    $setlist = $stmt->fetchAll();

    $stmt = db()->prepare('SELECT request_type, COUNT(*) AS total FROM event_live_requests WHERE event_id = ? GROUP BY request_type');
    $stmt->execute([$eventId]);
    foreach ($stmt->fetchAll() as $row) {
        $requestCounts[$row['request_type']] = (int) $row['total'];
    }

    $stmt = db()->prepare('SELECT request_type, payload, created_at FROM event_live_requests WHERE event_id = ? AND user_id = ? ORDER BY id DESC LIMIT 10');
    $stmt->execute([$eventId, $userId]);
    $myRequests = $stmt->fetchAll();
}

if ($event && is_post()) {
    csrf_verify();
    $action = (string) ($_POST['_action'] ?? '');

    if ($action === 'request') {
        $type = (string) ($_POST['request_type'] ?? '');
        $payload = trim((string) ($_POST['payload'] ?? ''));

        if (!in_array($type, ['encore', 'glowstick', 'song'], true)) {
            flash_error('Jenis request tidak valid.');
        } else {
            $stmt = db()->prepare('SELECT created_at FROM event_live_requests WHERE event_id = ? AND user_id = ? AND request_type = ? ORDER BY id DESC LIMIT 1');
            $stmt->execute([$eventId, $userId, $type]);
            $last = $stmt->fetchColumn();

            if ($last && strtotime($last) > time() - 45) {
                flash_info('Sabar ya, request yang sama bisa dikirim lagi dalam beberapa detik.');
            } elseif ($type === 'song' && $payload === '') {
                flash_error('Pilih lagu yang ingin di-request.');
            } else {
                db()->prepare('INSERT INTO event_live_requests (event_id, user_id, request_type, payload, created_at) VALUES (?, ?, ?, ?, NOW())')
                    ->execute([$eventId, $userId, $type, $payload ?: null]);
                flash_success($type === 'encore' ? 'Request encore terkirim!' : ($type === 'song' ? 'Request lagu terkirim!' : 'Glowstick kamu terkirim!'));
            }
        }

        redirect('user/live.php?event=' . $eventId);
    }
}

$pageTitle = 'Live Concert';
$active = 'live';
require APP_ROOT . '/includes/layouts/user_header.php';
?>
<?php if (!$event): ?>
    <div class="empty-state mt-8">
        <span class="flex h-14 w-14 items-center justify-center rounded-2xl bg-brand-100 text-brand-600"><?= icon('radio', 'h-7 w-7') ?></span>
        <h3 class="mt-4 text-base font-bold">Belum ada live concert</h3>
        <p class="mt-1 max-w-sm text-sm text-muted">Live sync akan muncul di sini saat operator memulai konser.</p>
        <a href="<?= e(url('user/search.php')) ?>" class="btn-primary btn-sm mt-4">Cari konser</a>
    </div>
<?php else: ?>
    <div class="flex flex-col gap-3 sm:flex-row sm:items-end sm:justify-between">
        <div>
            <a href="<?= e(url('user/event.php?slug=' . urlencode($event['slug']))) ?>" class="inline-flex items-center gap-1 text-xs font-semibold text-muted hover:text-brand-700"><?= icon('arrow-left', 'h-3.5 w-3.5') ?> Event detail</a>
            <h1 class="mt-1 flex items-center gap-2 text-2xl font-bold tracking-tight sm:text-3xl">
                <?php if ($event['is_live']): ?><span class="flex items-center gap-1.5 rounded-full bg-rose-600 px-2.5 py-1 text-[10px] font-bold uppercase tracking-wide text-white"><span class="h-1.5 w-1.5 animate-pulse rounded-full bg-white"></span> Live</span><?php endif; ?>
                <?= e($event['title']) ?>
            </h1>
            <p class="mt-1 text-sm text-muted"><?= e($event['venue_name']) ?>, <?= e($event['city']) ?> · <?= e(format_datetime($event['start_at'])) ?></p>
        </div>
        <div class="flex flex-wrap gap-2">
            <a href="<?= e(url('user/map.php?event=' . $eventId)) ?>" class="btn-outline btn-sm"><?= icon('venue', 'h-4 w-4') ?> Venue map</a>
            <a href="<?= e(url('user/event.php?slug=' . urlencode($event['slug']))) ?>" class="btn-outline btn-sm"><?= icon('ticket', 'h-4 w-4') ?> Tiket</a>
        </div>
    </div>

    <section class="relative mt-5 overflow-hidden rounded-3xl bg-brand-deep p-6 text-white shadow-lift sm:p-8" data-live-root data-event="<?= $eventId ?>">
        <div class="absolute inset-0 bg-grid opacity-30"></div>
        <div class="absolute -right-16 -top-16 h-64 w-64 rounded-full bg-pink/25 blur-3xl"></div>
        <div class="absolute -bottom-20 left-1/3 h-56 w-56 rounded-full bg-brand-500/30 blur-3xl"></div>

        <div class="relative grid grid-cols-1 gap-8 lg:grid-cols-[1fr_260px] lg:items-center">
            <div>
                <p class="flex items-center gap-2 text-[10px] font-bold uppercase tracking-[0.2em] text-brand-200">
                    <?= icon('radio', 'h-4 w-4') ?> Sedang diputar
                </p>
                <h2 class="mt-2 text-3xl font-bold leading-tight sm:text-4xl" data-live-song><?= e($event['current_song'] ?: 'Menunggu lagu berikutnya') ?></h2>
                <p class="mt-1 text-sm text-white/60" data-live-artist><?= e($event['current_artist'] ?: 'Concert Buddy Live') ?></p>

                <div class="mt-5 max-w-md">
                    <div class="flex items-center justify-between text-[10px] font-semibold text-white/50">
                        <span>Progress lagu</span>
                        <span data-live-progress-label>--:--</span>
                    </div>
                    <div class="mt-1.5 h-1.5 overflow-hidden rounded-full bg-white/15">
                        <div class="h-full rounded-full bg-gradient-to-r from-brand-300 to-pink transition-all duration-1000" data-live-progress style="width: 0%"></div>
                    </div>
                </div>

                <p class="mt-5 max-w-xl text-sm leading-relaxed text-white/70" data-live-message><?= e($event['live_message'] ?: 'Nikmati konser dan nyalakan glowstick kamu.') ?></p>

                <div class="mt-5 flex flex-wrap gap-2">
                    <form method="post">
                        <?= csrf_field() ?>
                        <input type="hidden" name="_action" value="request">
                        <input type="hidden" name="request_type" value="encore">
                        <button type="submit" class="btn bg-white text-brand-800 hover:bg-brand-50"><?= icon('party', 'h-4 w-4') ?> Request encore</button>
                    </form>
                    <form method="post">
                        <?= csrf_field() ?>
                        <input type="hidden" name="_action" value="request">
                        <input type="hidden" name="request_type" value="glowstick">
                        <input type="hidden" name="payload" value="<?= e($event['glowstick_mode'] ?: 'purple') ?>">
                        <button type="submit" class="btn border border-white/25 bg-white/10 text-white hover:bg-white/20"><?= icon('glowstick', 'h-4 w-4') ?> Kirim glowstick</button>
                    </form>
                    <span class="inline-flex items-center gap-1.5 rounded-full bg-white/10 px-3 py-2 text-[11px] font-semibold text-white/70 ring-1 ring-white/15"><?= icon('users', 'h-3.5 w-3.5') ?> <span data-live-requests><?= array_sum($requestCounts) ?></span> request</span>
                </div>
            </div>

            <div class="relative mx-auto flex h-56 w-40 items-end justify-center">
                <div class="absolute bottom-0 h-24 w-24 rounded-full bg-pink/30 blur-2xl"></div>
                <div class="glowstick relative z-10 h-40 w-3 animate-pulse-glow" data-glowstick></div>
                <span class="absolute bottom-2 rounded-full bg-white/10 px-3 py-1 text-[10px] font-bold uppercase tracking-wide text-white/70 ring-1 ring-white/15" data-glowstick-label><?= e($event['glowstick_mode'] ?: 'purple-pulse') ?></span>
            </div>
        </div>
    </section>

    <div class="mt-5 grid grid-cols-1 gap-5 lg:grid-cols-[1.3fr_1fr] lg:items-start">
        <section class="card overflow-hidden">
            <div class="flex items-center justify-between border-b border-line/70 bg-brand-50/50 px-4 py-3">
                <div class="flex items-center gap-2"><span class="flex h-8 w-8 items-center justify-center rounded-xl bg-brand-100 text-brand-700"><?= icon('list', 'h-4 w-4') ?></span><h2 class="text-sm font-bold">Setlist</h2></div>
                <span class="text-[10px] font-semibold text-muted"><?= count($setlist) ?> lagu</span>
            </div>
            <div class="divide-y divide-line/60">
                <?php foreach ($setlist as $index => $song): ?>
                    <?php $isCurrent = (int) $song['id'] === (int) $event['current_setlist_id']; ?>
                    <div class="flex items-center gap-3 px-4 py-3 <?= $isCurrent ? 'bg-brand-50/70' : '' ?>" data-setlist-item="<?= (int) $song['id'] ?>">
                        <span class="flex h-8 w-8 shrink-0 items-center justify-center rounded-xl text-[11px] font-bold <?= $isCurrent ? 'bg-brand-gradient text-white' : 'bg-brand-50 text-brand-700' ?>">
                            <?php if ($isCurrent): ?><span class="flex gap-0.5"><?= icon('radio', 'h-3.5 w-3.5') ?></span><?php else: ?><?= $index + 1 ?><?php endif; ?>
                        </span>
                        <div class="min-w-0 flex-1">
                            <p class="truncate text-xs font-bold <?= $isCurrent ? 'text-brand-800' : '' ?>"><?= e($song['title']) ?></p>
                            <p class="truncate text-[10px] text-muted"><?= e($song['artist'] ?: 'Performer') ?></p>
                        </div>
                        <div class="text-right">
                            <p class="text-[10px] font-semibold text-muted"><?= gmdate('i:s', (int) $song['duration_seconds']) ?></p>
                            <?php if ($song['played_at']): ?><p class="text-[9px] text-emerald-600"><?= e(date('H:i', strtotime($song['played_at']))) ?></p><?php endif; ?>
                        </div>
                    </div>
                <?php endforeach; ?>
                <?php if (!$setlist): ?><div class="p-8 text-center text-sm text-muted">Setlist belum diisi operator.</div><?php endif; ?>
            </div>
        </section>

        <aside class="space-y-4">
            <div class="card card-pad">
                <h2 class="text-sm font-bold">Request lagu</h2>
                <p class="mt-1 text-[11px] text-muted">Pilih lagu dari setlist untuk didorong ke panggung.</p>
                <form method="post" class="mt-3 space-y-2">
                    <?= csrf_field() ?>
                    <input type="hidden" name="_action" value="request">
                    <input type="hidden" name="request_type" value="song">
                    <select name="payload" class="input" required>
                        <option value="">— Pilih lagu —</option>
                        <?php foreach ($setlist as $song): ?><option value="<?= e($song['title']) ?>"><?= e($song['title']) ?> · <?= e($song['artist']) ?></option><?php endforeach; ?>
                    </select>
                    <button type="submit" class="btn-secondary btn-sm w-full"><?= icon('send', 'h-4 w-4') ?> Kirim request</button>
                </form>
            </div>

            <div class="card card-pad">
                <h2 class="text-sm font-bold">Vibe penonton</h2>
                <div class="mt-3 space-y-3">
                    <div>
                        <div class="flex items-center justify-between text-[10px] font-semibold text-muted"><span>Volume</span><span data-live-volume-label><?= (int) ($event['volume_level'] ?? 70) ?>%</span></div>
                        <div class="progress-track mt-1"><div class="progress-bar" data-live-volume style="width: <?= (int) ($event['volume_level'] ?? 70) ?>%"></div></div>
                    </div>
                    <div>
                        <div class="flex items-center justify-between text-[10px] font-semibold text-muted"><span>Energi</span><span data-live-vibe-label><?= (int) ($event['vibe_level'] ?? 60) ?>%</span></div>
                        <div class="progress-track mt-1"><div class="progress-bar" data-live-vibe style="width: <?= (int) ($event['vibe_level'] ?? 60) ?>%"></div></div>
                    </div>
                </div>
                <div class="mt-4 grid grid-cols-3 gap-2 text-center">
                    <div class="rounded-xl bg-brand-50 p-2"><p class="text-lg font-bold text-brand-800"><?= $requestCounts['encore'] ?></p><p class="text-[9px] font-semibold uppercase tracking-wide text-muted">Encore</p></div>
                    <div class="rounded-xl bg-brand-50 p-2"><p class="text-lg font-bold text-brand-800"><?= $requestCounts['glowstick'] ?></p><p class="text-[9px] font-semibold uppercase tracking-wide text-muted">Glow</p></div>
                    <div class="rounded-xl bg-brand-50 p-2"><p class="text-lg font-bold text-brand-800"><?= $requestCounts['song'] ?></p><p class="text-[9px] font-semibold uppercase tracking-wide text-muted">Lagu</p></div>
                </div>
            </div>

            <div class="card card-pad bg-brand-50/60">
                <p class="flex items-center gap-2 text-xs font-bold text-brand-900"><?= icon('glowstick', 'h-4 w-4') ?> Glowstick sync</p>
                <p class="mt-1 text-[11px] leading-relaxed text-brand-800/70">Glowstick digital kamu mengikuti mode yang dipilih operator. Tunjukkan layar ini saat momen spesial.</p>
            </div>
        </aside>
    </div>

    <?php
    $extraScripts = <<<'HTML'
<script>
(function () {
  const root = document.querySelector('[data-live-root]');
  if (!root) return;
  const eventId = root.dataset.event;
  const setText = (selector, value) => { const el = document.querySelector(selector); if (el && value) el.textContent = value; };
  const setWidth = (selector, value) => { const el = document.querySelector(selector); if (el) el.style.width = value + '%'; };

  const applyState = (state) => {
    if (!state) return;
    setText('[data-live-song]', state.song || 'Menunggu lagu berikutnya');
    setText('[data-live-artist]', state.artist || 'Concert Buddy Live');
    setText('[data-live-message]', state.message || '');
    setText('[data-live-requests]', state.request_total);
    setText('[data-glowstick-label]', state.glowstick_mode || 'purple');
    setText('[data-live-volume-label]', (state.volume || 0) + '%');
    setText('[data-live-vibe-label]', (state.vibe || 0) + '%');
    setWidth('[data-live-volume]', state.volume || 0);
    setWidth('[data-live-vibe]', state.vibe || 0);

    const glow = document.querySelector('[data-glowstick]');
    if (glow) {
      const colors = {
        'purple-pulse': 'linear-gradient(to bottom, #D9BDF0, #9B51D0, #E45BAF)',
        'pink-wave': 'linear-gradient(to bottom, #F9C5E4, #E45BAF, #9B51D0)',
        'rainbow': 'linear-gradient(to bottom, #FDE68A, #34D399, #60A5FA, #C084FC)',
        'off': 'linear-gradient(to bottom, #4B5563, #1F2937)',
      };
      glow.style.background = colors[state.glowstick_mode] || colors['purple-pulse'];
    }

    const started = state.played_at ? new Date(state.played_at.replace(' ', 'T')).getTime() : null;
    const duration = Number(state.duration || 210) * 1000;
    const tick = () => {
      if (!started) return;
      const elapsed = Math.max(0, Date.now() - started);
      const percent = Math.min(100, elapsed / duration * 100);
      const left = Math.max(0, Math.floor((duration - elapsed) / 1000));
      setWidth('[data-live-progress]', percent);
      setText('[data-live-progress-label]', String(Math.floor(left / 60)).padStart(2, '0') + ':' + String(left % 60).padStart(2, '0'));
    };
    tick();
    clearInterval(window.__cbLiveTick);
    window.__cbLiveTick = setInterval(tick, 1000);
  };

  const poll = async () => {
    try {
      const response = await fetch('<?= e(url('api/live.php')) ?>?event=' + eventId, { headers: { 'Accept': 'application/json' } });
      if (!response.ok) return;
      const data = await response.json();
      applyState(data.state);
    } catch (error) {}
  };

  poll();
  setInterval(poll, 5000);
})();
</script>
HTML;
    require APP_ROOT . '/includes/layouts/user_footer.php';
    ?>
<?php endif; ?>
