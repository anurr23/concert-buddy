<?php

require_once dirname(__DIR__, 2) . '/config/config.php';
require_permission('events.manage');

$pdo = db();
$user = current_user();
$userId = (int) $user['id'];
$isAdmin = user_role() === 'admin';
$eventId = (int) ($_GET['event'] ?? $_POST['event_id'] ?? 0);
$tab = (string) ($_GET['tab'] ?? 'overview');
$tab = in_array($tab, ['overview', 'lineup', 'zones', 'setlist', 'staff'], true) ? $tab : 'overview';

if ($eventId <= 0 || !operator_can_manage_event($eventId)) {
    abort(403, 'Kamu tidak memiliki akses ke event ini.');
}

$stmt = $pdo->prepare(
    'SELECT e.*, v.name AS venue_name, v.city, v.address, v.capacity AS venue_capacity, vd.name AS vendor_name,
            ls.is_live
     FROM events e
     JOIN venues v ON v.id = e.venue_id
     LEFT JOIN vendors vd ON vd.id = e.vendor_id
     LEFT JOIN event_live_state ls ON ls.event_id = e.id
     WHERE e.id = ? LIMIT 1'
);
$stmt->execute([$eventId]);
$event = $stmt->fetch();

if (!$event) {
    abort(404, 'Event tidak ditemukan.');
}

$self = 'admin/master/event.php?event=' . $eventId . '&tab=' . $tab;

if (is_post()) {
    csrf_verify();
    $action = (string) ($_POST['_action'] ?? '');
    $redirect = 'admin/master/event.php?event=' . $eventId . '&tab=' . $tab;

    try {
        if ($action === 'add_artist') {
            $artistId = (int) ($_POST['artist_id'] ?? 0);
            $headliner = isset($_POST['is_headliner']) ? 1 : 0;

            $stmt = $pdo->prepare('SELECT COUNT(*) FROM artists WHERE id = ? AND status = "active"');
            $stmt->execute([$artistId]);

            if ((int) $stmt->fetchColumn() === 0) {
                throw new RuntimeException('Artis tidak ditemukan.');
            }

            $stmt = $pdo->prepare('SELECT COALESCE(MAX(performance_order), 0) + 1 FROM event_artists WHERE event_id = ?');
            $stmt->execute([$eventId]);
            $order = (int) $stmt->fetchColumn();

            if ($headliner) {
                $pdo->prepare('UPDATE event_artists SET is_headliner = 0 WHERE event_id = ?')->execute([$eventId]);
            }

            $pdo->prepare('INSERT IGNORE INTO event_artists (event_id, artist_id, is_headliner, performance_order) VALUES (?, ?, ?, ?)')
                ->execute([$eventId, $artistId, $headliner, $order]);
            flash_success('Artis ditambahkan ke lineup.');
        }

        if ($action === 'remove_artist') {
            $pdo->prepare('DELETE FROM event_artists WHERE event_id = ? AND artist_id = ?')->execute([$eventId, (int) ($_POST['artist_id'] ?? 0)]);
            flash_success('Artis dihapus dari lineup.');
        }

        if ($action === 'add_staff') {
            if (!$isAdmin) {
                throw new RuntimeException('Hanya admin yang dapat mengatur staf event.');
            }

            $staffId = (int) ($_POST['user_id'] ?? 0);
            $stmt = $pdo->prepare('SELECT COUNT(*) FROM users WHERE id = ? AND status = "active"');
            $stmt->execute([$staffId]);

            if ((int) $stmt->fetchColumn() === 0) {
                throw new RuntimeException('User tidak ditemukan.');
            }

            $pdo->prepare('INSERT IGNORE INTO event_staff (event_id, user_id, staff_role) VALUES (?, ?, "operator")')
                ->execute([$eventId, $staffId]);
            flash_success('Staf ditugaskan ke event.');
        }

        if ($action === 'remove_staff') {
            if (!$isAdmin) {
                throw new RuntimeException('Hanya admin yang dapat mengatur staf event.');
            }

            $pdo->prepare('DELETE FROM event_staff WHERE event_id = ? AND user_id = ?')->execute([$eventId, (int) ($_POST['user_id'] ?? 0)]);
            flash_success('Penugasan staf dihapus.');
        }

        if ($action === 'save_zone') {
            $zoneId = (int) ($_POST['zone_id'] ?? 0);
            $name = trim((string) ($_POST['name'] ?? ''));
            $zoneType = (string) ($_POST['zone_type'] ?? 'seating');
            $code = trim((string) ($_POST['code'] ?? ''));
            $color = (string) ($_POST['color'] ?? '#9B51D0');
            $x = max(0, min(100, (float) ($_POST['x_percent'] ?? 10)));
            $y = max(0, min(100, (float) ($_POST['y_percent'] ?? 10)));
            $width = max(1, min(100, (float) ($_POST['width_percent'] ?? 20)));
            $height = max(1, min(100, (float) ($_POST['height_percent'] ?? 12)));
            $capacity = max(0, (int) ($_POST['capacity'] ?? 0));
            $description = trim((string) ($_POST['description'] ?? ''));

            if (mb_strlen($name) < 2) {
                throw new RuntimeException('Nama zona minimal 2 karakter.');
            }

            if (!in_array($zoneType, ['stage', 'gate', 'facility', 'meetup', 'medical', 'merch', 'food', 'seating'], true)) {
                throw new RuntimeException('Tipe zona tidak valid.');
            }

            if (!preg_match('/^#[0-9A-Fa-f]{6}$/', $color)) {
                $color = '#9B51D0';
            }

            if ($zoneId > 0) {
                $stmt = $pdo->prepare('SELECT event_id FROM event_map_zones WHERE id = ?');
                $stmt->execute([$zoneId]);
                if ((int) $stmt->fetchColumn() !== $eventId) {
                    throw new RuntimeException('Zona tidak ditemukan pada event ini.');
                }

                $pdo->prepare('UPDATE event_map_zones SET name = ?, zone_type = ?, code = ?, color = ?, x_percent = ?, y_percent = ?, width_percent = ?, height_percent = ?, capacity = ?, description = ? WHERE id = ?')
                    ->execute([$name, $zoneType, $code ?: null, $color, $x, $y, $width, $height, $capacity, $description ?: null, $zoneId]);
                flash_success('Zona venue diperbarui.');
            } else {
                $pdo->prepare('INSERT INTO event_map_zones (event_id, name, zone_type, code, color, x_percent, y_percent, width_percent, height_percent, capacity, description) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)')
                    ->execute([$eventId, $name, $zoneType, $code ?: null, $color, $x, $y, $width, $height, $capacity, $description ?: null]);
                flash_success('Zona venue ditambahkan.');
            }
        }

        if ($action === 'delete_zone') {
            $pdo->prepare('DELETE FROM event_map_zones WHERE id = ? AND event_id = ?')->execute([(int) ($_POST['zone_id'] ?? 0), $eventId]);
            flash_success('Zona venue dihapus.');
        }

        if ($action === 'add_song') {
            $title = trim((string) ($_POST['title'] ?? ''));
            $artist = trim((string) ($_POST['artist'] ?? ''));
            $duration = max(30, min(1200, (int) ($_POST['duration_seconds'] ?? 210)));

            if ($title === '') {
                throw new RuntimeException('Judul lagu wajib diisi.');
            }

            $stmt = $pdo->prepare('SELECT COALESCE(MAX(position), 0) + 1 FROM event_setlist_items WHERE event_id = ?');
            $stmt->execute([$eventId]);

            $pdo->prepare('INSERT INTO event_setlist_items (event_id, position, title, artist, duration_seconds) VALUES (?, ?, ?, ?, ?)')
                ->execute([$eventId, (int) $stmt->fetchColumn(), $title, $artist ?: null, $duration]);
            flash_success('Lagu ditambahkan ke setlist.');
        }

        if ($action === 'delete_song') {
            $pdo->prepare('DELETE FROM event_setlist_items WHERE id = ? AND event_id = ?')->execute([(int) ($_POST['song_id'] ?? 0), $eventId]);
            flash_success('Lagu dihapus dari setlist.');
        }

        if ($action === 'update_status') {
            $status = (string) ($_POST['status'] ?? '');

            if (!in_array($status, ['draft', 'published', 'on_sale', 'ongoing', 'completed', 'cancelled'], true)) {
                throw new RuntimeException('Status tidak valid.');
            }

            $pdo->prepare('UPDATE events SET status = ?, updated_at = NOW() WHERE id = ?')->execute([$status, $eventId]);
            log_activity('events', 'status', 'Status event diubah menjadi ' . $status, 'event', $eventId);
            flash_success('Status event diperbarui.');
        }
    } catch (Throwable $e) {
        flash_error($e->getMessage());
    }

    redirect($redirect);
}

$stmt = $pdo->prepare(
    'SELECT COALESCE(SUM(ett.quota), 0) quota, COALESCE(SUM(ett.sold_count), 0) sold, COALESCE(SUM(ett.reserved_count), 0) reserved
     FROM event_ticket_types ett WHERE ett.event_id = ?'
);
$stmt->execute([$eventId]);
$stock = $stmt->fetch();

$stmt = $pdo->prepare(
    'SELECT COALESCE(SUM(oi.subtotal - oi.discount), 0)
     FROM order_items oi
     JOIN orders o ON o.id = oi.order_id
     JOIN event_ticket_types ett ON ett.id = oi.event_ticket_type_id
     WHERE ett.event_id = ? AND o.status = "paid"'
);
$stmt->execute([$eventId]);
$revenue = (float) $stmt->fetchColumn();

$stmt = $pdo->prepare('SELECT COUNT(*) FROM checkins WHERE event_id = ?');
$stmt->execute([$eventId]);
$checkinCount = (int) $stmt->fetchColumn();

$stmt = $pdo->prepare(
    'SELECT ett.*, tc.name AS category_name, tc.color
     FROM event_ticket_types ett JOIN ticket_categories tc ON tc.id = ett.ticket_category_id
     WHERE ett.event_id = ? ORDER BY ett.price ASC'
);
$stmt->execute([$eventId]);
$ticketTypes = $stmt->fetchAll();

$stmt = $pdo->prepare(
    'SELECT ea.*, a.name, a.genre, a.photo FROM event_artists ea JOIN artists a ON a.id = ea.artist_id
     WHERE ea.event_id = ? ORDER BY ea.performance_order ASC, a.name ASC'
);
$stmt->execute([$eventId]);
$lineup = $stmt->fetchAll();

$artists = $pdo->query('SELECT id, name, genre FROM artists WHERE status = "active" ORDER BY name')->fetchAll();

$stmt = $pdo->prepare(
    'SELECT z.*, (SELECT COUNT(*) FROM event_seats s WHERE s.zone_id = z.id) AS seat_count,
            (SELECT COUNT(*) FROM event_seats s WHERE s.zone_id = z.id AND s.status = "available") AS seat_available
     FROM event_map_zones z WHERE z.event_id = ? ORDER BY FIELD(z.zone_type, "stage","seating","gate","meetup","facility","merch","food","medical"), z.id'
);
$stmt->execute([$eventId]);
$zones = $stmt->fetchAll();
$venue3d = venue_3d_payload($zones, (new EventModel())->seatRows($eventId));
$venueJson = json_encode($venue3d, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT);

$stmt = $pdo->prepare('SELECT * FROM event_setlist_items WHERE event_id = ? ORDER BY position ASC');
$stmt->execute([$eventId]);
$setlist = $stmt->fetchAll();

$stmt = $pdo->prepare(
    'SELECT es.*, u.name, u.email, r.label AS role_label
     FROM event_staff es JOIN users u ON u.id = es.user_id JOIN roles r ON r.id = u.role_id
     WHERE es.event_id = ? ORDER BY u.name'
);
$stmt->execute([$eventId]);
$staff = $stmt->fetchAll();

$staffCandidates = $isAdmin
    ? $pdo->query('SELECT u.id, u.name, r.label AS role_label FROM users u JOIN roles r ON r.id = u.role_id WHERE u.status = "active" AND r.name IN ("operator_event","kasir","petugas_gate") ORDER BY r.name, u.name')->fetchAll()
    : [];

$pageTitle = 'Detail Event';
$pageSubtitle = $event['title'] . ' · ' . $event['venue_name'];
$active = 'master/events';
require APP_ROOT . '/includes/layouts/admin_header.php';
?>
<div class="mb-5 flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
    <div>
        <a href="<?= e(url('admin/master/events.php')) ?>" class="inline-flex items-center gap-1 text-xs font-semibold text-muted hover:text-brand-700"><?= icon('arrow-left', 'h-3.5 w-3.5') ?> Event & jadwal</a>
        <h2 class="mt-1 flex flex-wrap items-center gap-2 text-xl font-bold sm:text-2xl"><?= e($event['title']) ?> <?= status_badge($event['status']) ?><?= (int) $event['is_live'] === 1 ? '<span class="badge bg-rose-600 text-white">LIVE</span>' : '' ?></h2>
        <p class="mt-0.5 text-xs text-muted"><?= e(format_datetime($event['start_at'])) ?> · <?= e($event['venue_name']) ?>, <?= e($event['city']) ?></p>
    </div>
    <div class="flex flex-wrap items-center gap-2">
        <form method="post" data-ajax-action class="flex items-center gap-1.5">
            <?= csrf_field() ?>
            <input type="hidden" name="_action" value="update_status">
            <select name="status" class="input py-2 text-xs">
                <?php foreach (['draft', 'published', 'on_sale', 'ongoing', 'completed', 'cancelled'] as $status): ?><option value="<?= e($status) ?>" <?= selected($event['status'], $status) ?>><?= e(status_label($status)) ?></option><?php endforeach; ?>
            </select>
            <button type="submit" class="btn-secondary btn-sm"><?= icon('refresh', 'h-4 w-4') ?> Ubah</button>
        </form>
        <a href="<?= e(url('admin/master/events.php?action=edit&edit=' . $eventId)) ?>" class="btn-outline btn-sm"><?= icon('edit', 'h-4 w-4') ?> Edit</a>
        <?php if (user_can('live.manage')): ?><a href="<?= e(url('admin/transactions/live.php?event=' . $eventId)) ?>" class="btn-primary btn-sm"><?= icon('radio', 'h-4 w-4') ?> Live control</a><?php endif; ?>
    </div>
</div>

<div class="grid gap-3 sm:grid-cols-2 xl:grid-cols-4">
    <?php foreach ([
        ['ticket', 'Tiket terjual', number_format((int) $stock['sold'], 0, ',', '.') . ' / ' . number_format((int) $stock['quota'], 0, ',', '.'), 'reserved ' . (int) $stock['reserved'], 'bg-brand-100 text-brand-700'],
        ['dollar', 'Pendapatan', rupiah($revenue), 'dari order lunas', 'bg-emerald-100 text-emerald-700'],
        ['user-check', 'Check-in', number_format($checkinCount, 0, ',', '.'), 'pengunjung masuk', 'bg-pink/10 text-pink'],
        ['mic', 'Lineup', (string) count($lineup), 'performer terdaftar', 'bg-amber-100 text-amber-700'],
    ] as $stat): ?>
        <div class="stat-card">
            <span class="stat-icon <?= e($stat[4]) ?>"><?= icon($stat[0], 'h-5 w-5') ?></span>
            <p class="mt-3 text-[10px] font-bold uppercase tracking-[0.14em] text-muted"><?= e($stat[1]) ?></p>
            <p class="mt-0.5 text-xl font-bold leading-tight"><?= e($stat[2]) ?></p>
            <p class="mt-1 text-[11px] text-muted"><?= e($stat[3]) ?></p>
        </div>
    <?php endforeach; ?>
</div>

<div class="nav-scroll mt-5">
    <?php foreach (['overview' => 'Ringkasan', 'lineup' => 'Lineup (' . count($lineup) . ')', 'zones' => 'Venue map (' . count($zones) . ')', 'setlist' => 'Setlist (' . count($setlist) . ')', 'staff' => 'Staf (' . count($staff) . ')'] as $key => $label): ?>
        <a href="<?= e(url('admin/master/event.php?event=' . $eventId . '&tab=' . $key)) ?>" class="chip <?= $tab === $key ? 'chip-active' : '' ?>"><?= e($label) ?></a>
    <?php endforeach; ?>
</div>

<?php if ($tab === 'overview'): ?>
    <div class="mt-4 grid gap-4 xl:grid-cols-[1.4fr_1fr] xl:items-start">
        <div class="space-y-4">
            <div class="card overflow-hidden">
                <div class="grid sm:grid-cols-[180px_1fr]">
                    <?php $poster = $event['poster'] ? media($event['poster']) : null; ?>
                    <?php if ($poster): ?><img src="<?= e($poster) ?>" alt="" class="h-full max-h-[260px] w-full object-cover"><?php else: ?><div class="flex min-h-[180px] items-center justify-center bg-brand-100 text-brand-500"><?= icon('image', 'h-10 w-10') ?></div><?php endif; ?>
                    <div class="p-5">
                        <p class="text-[10px] font-bold uppercase tracking-[0.16em] text-muted">Deskripsi</p>
                        <p class="mt-1 whitespace-pre-line text-xs leading-relaxed text-ink/80"><?= e($event['description'] ?: 'Belum ada deskripsi event.') ?></p>
                        <div class="mt-4 grid gap-x-6 gap-y-1 border-t border-line pt-3 text-xs sm:grid-cols-2">
                            <div class="kv"><dt>Venue</dt><dd><?= e($event['venue_name']) ?></dd></div>
                            <div class="kv"><dt>Kota</dt><dd><?= e($event['city']) ?></dd></div>
                            <div class="kv"><dt>Organizer</dt><dd><?= e($event['vendor_name'] ?: 'Internal') ?></dd></div>
                            <div class="kv"><dt>Kapasitas venue</dt><dd><?= number_format((int) $event['venue_capacity'], 0, ',', '.') ?></dd></div>
                            <div class="kv"><dt>Mulai</dt><dd><?= e(format_datetime($event['start_at'])) ?></dd></div>
                            <div class="kv"><dt>Selesai</dt><dd><?= e(format_datetime($event['end_at'])) ?></dd></div>
                            <div class="kv"><dt>Penjualan</dt><dd><?= e(format_datetime($event['sales_start_at'])) ?> — <?= e(format_datetime($event['sales_end_at'])) ?></dd></div>
                            <div class="kv"><dt>Slug</dt><dd class="truncate"><?= e($event['slug']) ?></dd></div>
                        </div>
                    </div>
                </div>
            </div>

            <div class="table-wrap">
                <div class="flex items-center justify-between border-b border-line/70 px-4 py-3">
                    <div><p class="text-sm font-bold">Tipe tiket</p><p class="text-[11px] text-muted">Harga dan kuota per kategori</p></div>
                    <a href="<?= e(url('admin/master/prices.php?q=' . urlencode($event['title']))) ?>" class="text-[11px] font-bold text-brand-700 hover:underline">Kelola harga</a>
                </div>
                <table class="table min-w-[560px]">
                    <thead><tr><th>Tiket</th><th>Harga</th><th>Terjual</th><th>Status</th></tr></thead>
                    <tbody>
                    <?php foreach ($ticketTypes as $type): ?>
                        <tr>
                            <td><div><p class="text-xs font-bold"><?= e($type['name']) ?></p><p class="text-[10px] text-muted"><?= e($type['category_name']) ?> · <?= e($type['seating_mode']) ?></p></div></td>
                            <td class="text-xs font-bold"><?= rupiah($type['price']) ?></td>
                            <td><span class="text-xs font-semibold"><?= (int) $type['sold_count'] ?></span><span class="text-[10px] text-muted"> / <?= (int) $type['quota'] ?></span></td>
                            <td><?= status_badge($type['status']) ?></td>
                        </tr>
                    <?php endforeach; ?>
                    <?php if (!$ticketTypes): ?><tr><td colspan="4" class="px-4 py-8 text-center text-xs text-muted">Belum ada tipe tiket. <a class="link" href="<?= e(url('admin/master/prices.php?action=create')) ?>">Tambah tipe tiket</a>.</td></tr><?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>

        <div class="space-y-4">
            <div class="card card-pad">
                <h3 class="text-sm font-bold">Akses cepat</h3>
                <div class="mt-3 grid grid-cols-2 gap-2">
                    <a href="<?= e(url('admin/transactions/scan.php?event=' . $eventId)) ?>" class="btn-outline btn-sm"><?= icon('scan', 'h-4 w-4') ?> Scan gate</a>
                    <a href="<?= e(url('admin/transactions/tickets.php?event=' . $eventId)) ?>" class="btn-outline btn-sm"><?= icon('qr', 'h-4 w-4') ?> Tiket</a>
                    <a href="<?= e(url('admin/reports/sales.php?event=' . $eventId)) ?>" class="btn-outline btn-sm"><?= icon('bar-chart', 'h-4 w-4') ?> Laporan</a>
                    <a href="<?= e(url('user/event.php?slug=' . urlencode($event['slug']))) ?>" target="_blank" rel="noopener" class="btn-outline btn-sm"><?= icon('external', 'h-4 w-4') ?> Halaman publik</a>
                </div>
            </div>

            <div class="card card-pad bg-brand-50/60">
                <p class="flex items-center gap-2 text-xs font-bold text-brand-900"><?= icon('info', 'h-4 w-4') ?> Alur event</p>
                <ol class="mt-2 space-y-1.5 text-[11px] leading-relaxed text-brand-800/75">
                    <li>1. Lengkapi lineup dan tipe tiket.</li>
                    <li>2. Atur zona venue dan reserved seat.</li>
                    <li>3. Ubah status ke on_sale agar bisa dibeli.</li>
                    <li>4. Saat konser, buka live control untuk setlist & glowstick.</li>
                </ol>
            </div>
        </div>
    </div>
<?php elseif ($tab === 'lineup'): ?>
    <div class="mt-4 grid gap-4 xl:grid-cols-[1.3fr_1fr] xl:items-start">
        <div class="space-y-3">
            <?php foreach ($lineup as $item): ?>
                <div class="card flex items-center gap-3 p-3">
                    <?php if ($item['photo'] && media($item['photo'])): ?><img src="<?= e(media($item['photo'])) ?>" alt="" class="h-11 w-11 rounded-xl object-cover"><?php else: ?><span class="flex h-11 w-11 items-center justify-center rounded-xl bg-brand-100 text-brand-700"><?= icon('mic', 'h-5 w-5') ?></span><?php endif; ?>
                    <div class="min-w-0 flex-1">
                        <p class="truncate text-sm font-bold"><?= e($item['name']) ?> <?= (int) $item['is_headliner'] === 1 ? '<span class="badge bg-pink/10 text-pink">Headliner</span>' : '' ?></p>
                        <p class="text-[11px] text-muted"><?= e($item['genre'] ?: 'Performer') ?> · urutan <?= (int) $item['performance_order'] ?></p>
                    </div>
                    <form method="post" data-ajax-action>
                        <?= csrf_field() ?>
                        <input type="hidden" name="_action" value="remove_artist">
                        <input type="hidden" name="artist_id" value="<?= (int) $item['artist_id'] ?>">
                        <button type="submit" class="btn-icon inline-flex items-center justify-center rounded-lg text-rose-600 hover:bg-rose-50" title="Hapus dari lineup"><?= icon('trash', 'h-4 w-4') ?></button>
                    </form>
                </div>
            <?php endforeach; ?>
            <?php if (!$lineup): ?><div class="empty-state"><p class="text-sm font-bold">Lineup masih kosong</p><p class="mt-1 text-xs text-muted">Tambahkan performer dari panel kanan.</p></div><?php endif; ?>
        </div>

        <form method="post" data-ajax-action class="card card-pad">
            <?= csrf_field() ?>
            <input type="hidden" name="_action" value="add_artist">
            <h3 class="text-sm font-bold">Tambah performer</h3>
            <div class="mt-3 space-y-3">
                <div>
                    <label class="label" for="artist_id">Artis</label>
                    <select id="artist_id" name="artist_id" class="input" required>
                        <option value="">— Pilih artis —</option>
                        <?php foreach ($artists as $artist): ?><option value="<?= (int) $artist['id'] ?>"><?= e($artist['name']) ?> · <?= e($artist['genre'] ?: 'Performer') ?></option><?php endforeach; ?>
                    </select>
                    <p class="hint">Belum ada artis? <a class="link" href="<?= e(url('admin/master/artists.php?action=create')) ?>">Tambah artis baru</a>.</p>
                </div>
                <label class="flex items-center gap-2.5 rounded-xl border border-line px-3 py-2.5 text-xs">
                    <input type="checkbox" name="is_headliner" value="1" class="h-4 w-4 rounded border-brand-300 text-brand-700 focus:ring-brand-500">
                    <span class="font-semibold">Jadikan headliner</span>
                </label>
                <button type="submit" class="btn-primary w-full"><?= icon('plus', 'h-4 w-4') ?> Tambah ke lineup</button>
            </div>
        </form>
    </div>
<?php elseif ($tab === 'zones'): ?>
    <div class="mt-4 grid gap-4 xl:grid-cols-[1.3fr_1fr] xl:items-start">
        <div class="space-y-3">
            <div class="card overflow-hidden">
                <div class="flex items-center justify-between border-b border-line/70 px-4 py-3">
                    <div><p class="text-sm font-bold">Preview peta</p><p class="text-[11px] text-muted">Posisi zona dalam persen</p></div>
                    <a href="<?= e(url('user/map.php?event=' . $eventId)) ?>" target="_blank" rel="noopener" class="text-[11px] font-bold text-brand-700 hover:underline">Lihat publik</a>
                </div>
                <div class="p-4">
                    <script type="application/json" data-venue-data><?= $venueJson ?></script>
                    <div data-map-2d>
                        <div class="relative aspect-[16/10] w-full overflow-hidden rounded-2xl bg-[#241536] bg-grid ring-1 ring-brand-900/10">
                            <?php foreach ($zones as $zone): ?>
                                <span class="absolute overflow-hidden rounded-md border border-white/25 px-1 py-0.5 text-[8px] font-bold text-white" style="left:<?= (float) $zone['x_percent'] ?>%;top:<?= (float) $zone['y_percent'] ?>%;width:<?= (float) $zone['width_percent'] ?>%;height:<?= (float) $zone['height_percent'] ?>%;background:<?= e($zone['color']) ?>CC"><?= e($zone['name']) ?></span>
                            <?php endforeach; ?>
                            <?php if (!$zones): ?><span class="absolute inset-0 flex items-center justify-center text-xs text-white/60">Belum ada zona.</span><?php endif; ?>
                        </div>
                        <p class="mt-2 hidden rounded-xl bg-amber-50 px-3 py-2 text-[11px] font-semibold text-amber-700" data-map-fallback-note>Tampilan 3D tidak tersedia di browser ini. Menampilkan peta 2D.</p>
                    </div>
                    <?php if ($zones): ?>
                        <div class="hidden" data-map-3d>
                            <div class="relative aspect-[16/10] w-full overflow-hidden rounded-2xl bg-[#140b24] ring-1 ring-brand-900/10"
                                 data-venue-3d
                                 data-three-url="<?= e(asset('vendor/three.module.min.js')) ?>">
                                <div class="absolute inset-0" data-venue-canvas></div>
                                <div class="pointer-events-none absolute inset-0 z-10" data-venue-labels></div>
                                <div class="absolute inset-0 z-20 grid place-items-center bg-[#140b24]/80 px-4 text-center text-xs font-semibold text-white/80" data-venue-loading>Memuat peta 3D...</div>
                                <div class="absolute inset-0 z-20 place-items-center bg-[#140b24]/90 px-4 text-center text-xs font-semibold text-white/80" style="display: none;" data-venue-error>Peta 3D tidak dapat dimuat. Gunakan tampilan 2D.</div>
                            </div>
                            <div class="mt-2 flex items-center justify-between gap-2">
                                <p class="text-[10px] text-muted">Seret untuk memutar, scroll untuk zoom. Klik zona untuk melihat detail.</p>
                                <button type="button" class="btn-outline btn-sm shrink-0" data-venue-reset><?= icon('refresh', 'h-3.5 w-3.5') ?> Reset</button>
                            </div>
                        </div>
                    <?php endif; ?>
                </div>
            </div>

            <div class="space-y-2">
                <?php foreach ($zones as $zone): ?>
                    <div class="card flex items-center gap-3 p-3">
                        <span class="h-9 w-1.5 shrink-0 rounded-full" style="background:<?= e($zone['color']) ?>"></span>
                        <div class="min-w-0 flex-1">
                            <p class="truncate text-xs font-bold"><?= e($zone['name']) ?> <span class="badge bg-brand-50 text-brand-800"><?= e(ucfirst($zone['zone_type'])) ?></span></p>
                            <p class="text-[10px] text-muted"><?= (int) $zone['seat_count'] ?> kursi · <?= (int) $zone['seat_available'] ?> tersedia · posisi <?= (float) $zone['x_percent'] ?>%,<?= (float) $zone['y_percent'] ?>%</p>
                        </div>
                        <form method="post" data-ajax-action>
                            <?= csrf_field() ?>
                            <input type="hidden" name="_action" value="delete_zone">
                            <input type="hidden" name="zone_id" value="<?= (int) $zone['id'] ?>">
                            <button type="submit" class="btn-icon inline-flex items-center justify-center rounded-lg text-rose-600 hover:bg-rose-50" data-confirm="Hapus zona ini beserta kursinya?" title="Hapus"><?= icon('trash', 'h-4 w-4') ?></button>
                        </form>
                    </div>
                <?php endforeach; ?>
            </div>
        </div>

        <form method="post" data-ajax-action class="card card-pad">
            <?= csrf_field() ?>
            <input type="hidden" name="_action" value="save_zone">
            <input type="hidden" name="zone_id" value="0">
            <h3 class="text-sm font-bold">Tambah zona</h3>
            <p class="mt-1 text-[11px] text-muted">Zona tampil di peta venue publik.</p>
            <div class="mt-3 grid gap-3 sm:grid-cols-2">
                <div class="sm:col-span-2"><label class="label" for="zone-name">Nama zona</label><input id="zone-name" type="text" name="name" class="input" required placeholder="VIP Kanan"></div>
                <div><label class="label" for="zone-type">Tipe</label><select id="zone-type" name="zone_type" class="input"><?php foreach (['seating' => 'Seating', 'stage' => 'Stage', 'gate' => 'Gate', 'meetup' => 'Meetup point', 'facility' => 'Fasilitas', 'merch' => 'Merch', 'food' => 'Food court', 'medical' => 'Medis'] as $key => $label): ?><option value="<?= e($key) ?>"><?= e($label) ?></option><?php endforeach; ?></select></div>
                <div><label class="label" for="zone-color">Warna</label><input id="zone-color" type="color" name="color" value="#9B51D0" class="h-10 w-full cursor-pointer rounded-lg border border-line bg-white p-1"></div>
                <div><label class="label" for="zone-x">X (%)</label><input id="zone-x" type="number" name="x_percent" value="10" min="0" max="100" step="0.1" class="input"></div>
                <div><label class="label" for="zone-y">Y (%)</label><input id="zone-y" type="number" name="y_percent" value="10" min="0" max="100" step="0.1" class="input"></div>
                <div><label class="label" for="zone-w">Lebar (%)</label><input id="zone-w" type="number" name="width_percent" value="20" min="1" max="100" step="0.1" class="input"></div>
                <div><label class="label" for="zone-h">Tinggi (%)</label><input id="zone-h" type="number" name="height_percent" value="12" min="1" max="100" step="0.1" class="input"></div>
                <div><label class="label" for="zone-cap">Kapasitas</label><input id="zone-cap" type="number" name="capacity" value="0" min="0" class="input"></div>
                <div><label class="label" for="zone-code">Kode</label><input id="zone-code" type="text" name="code" class="input" placeholder="VIP-R"></div>
                <div class="sm:col-span-2"><label class="label" for="zone-desc">Deskripsi</label><textarea id="zone-desc" name="description" rows="2" class="input"></textarea></div>
            </div>
            <button type="submit" class="btn-primary mt-4 w-full"><?= icon('plus', 'h-4 w-4') ?> Tambah zona</button>
        </form>
    </div>
<?php elseif ($tab === 'setlist'): ?>
    <div class="mt-4 grid gap-4 xl:grid-cols-[1.3fr_1fr] xl:items-start">
        <div class="card overflow-hidden">
            <div class="flex items-center justify-between border-b border-line/70 bg-brand-50/50 px-4 py-3">
                <div><p class="text-sm font-bold">Setlist konser</p><p class="text-[11px] text-muted"><?= count($setlist) ?> lagu</p></div>
                <?php if (user_can('live.manage')): ?><a href="<?= e(url('admin/transactions/live.php?event=' . $eventId)) ?>" class="text-[11px] font-bold text-brand-700 hover:underline">Buka live control</a><?php endif; ?>
            </div>
            <div class="divide-y divide-line/60">
                <?php foreach ($setlist as $index => $song): ?>
                    <div class="flex items-center gap-3 px-4 py-3">
                        <span class="flex h-8 w-8 shrink-0 items-center justify-center rounded-xl bg-brand-50 text-[11px] font-bold text-brand-700"><?= $index + 1 ?></span>
                        <div class="min-w-0 flex-1"><p class="truncate text-xs font-bold"><?= e($song['title']) ?></p><p class="truncate text-[10px] text-muted"><?= e($song['artist'] ?: 'Performer') ?> · <?= gmdate('i:s', (int) $song['duration_seconds']) ?></p></div>
                        <form method="post" data-ajax-action>
                            <?= csrf_field() ?>
                            <input type="hidden" name="_action" value="delete_song">
                            <input type="hidden" name="song_id" value="<?= (int) $song['id'] ?>">
                            <button type="submit" class="btn-icon inline-flex items-center justify-center rounded-lg text-rose-600 hover:bg-rose-50" title="Hapus lagu"><?= icon('trash', 'h-4 w-4') ?></button>
                        </form>
                    </div>
                <?php endforeach; ?>
                <?php if (!$setlist): ?><div class="p-8 text-center text-sm text-muted">Setlist belum diisi.</div><?php endif; ?>
            </div>
        </div>

        <form method="post" data-ajax-action class="card card-pad">
            <?= csrf_field() ?>
            <input type="hidden" name="_action" value="add_song">
            <h3 class="text-sm font-bold">Tambah lagu</h3>
            <div class="mt-3 space-y-3">
                <div><label class="label" for="song-title">Judul lagu</label><input id="song-title" type="text" name="title" class="input" required maxlength="160"></div>
                <div><label class="label" for="song-artist">Artis</label><input id="song-artist" type="text" name="artist" class="input" maxlength="120"></div>
                <div><label class="label" for="song-duration">Durasi (detik)</label><input id="song-duration" type="number" name="duration_seconds" value="210" min="30" max="1200" class="input"></div>
                <button type="submit" class="btn-primary w-full"><?= icon('plus', 'h-4 w-4') ?> Tambah lagu</button>
            </div>
        </form>
    </div>
<?php else: ?>
    <div class="mt-4 grid gap-4 xl:grid-cols-[1.3fr_1fr] xl:items-start">
        <div class="space-y-2">
            <?php foreach ($staff as $member): ?>
                <div class="card flex items-center gap-3 p-3">
                    <?= avatar($member, 'h-10 w-10') ?>
                    <div class="min-w-0 flex-1"><p class="truncate text-xs font-bold"><?= e($member['name']) ?></p><p class="truncate text-[10px] text-muted"><?= e($member['email']) ?> · <?= e($member['role_label']) ?></p></div>
                    <?php if ($isAdmin): ?>
                        <form method="post" data-ajax-action>
                            <?= csrf_field() ?>
                            <input type="hidden" name="_action" value="remove_staff">
                            <input type="hidden" name="user_id" value="<?= (int) $member['user_id'] ?>">
                            <button type="submit" class="btn-icon inline-flex items-center justify-center rounded-lg text-rose-600 hover:bg-rose-50" data-confirm="Hapus penugasan staf ini?" title="Hapus"><?= icon('trash', 'h-4 w-4') ?></button>
                        </form>
                    <?php endif; ?>
                </div>
            <?php endforeach; ?>
            <?php if (!$staff): ?><div class="empty-state"><p class="text-sm font-bold">Belum ada staf</p><p class="mt-1 text-xs text-muted"><?= $isAdmin ? 'Tugaskan operator, kasir, atau petugas gate.' : 'Hubungi admin untuk penugasan.' ?></p></div><?php endif; ?>
        </div>

        <?php if ($isAdmin): ?>
            <form method="post" data-ajax-action class="card card-pad">
                <?= csrf_field() ?>
                <input type="hidden" name="_action" value="add_staff">
                <h3 class="text-sm font-bold">Tugaskan staf</h3>
                <div class="mt-3">
                    <label class="label" for="staff-user">User</label>
                    <select id="staff-user" name="user_id" class="input" required>
                        <option value="">— Pilih user —</option>
                        <?php foreach ($staffCandidates as $candidate): ?><option value="<?= (int) $candidate['id'] ?>"><?= e($candidate['name']) ?> · <?= e($candidate['role_label']) ?></option><?php endforeach; ?>
                    </select>
                </div>
                <button type="submit" class="btn-primary mt-4 w-full"><?= icon('user-plus', 'h-4 w-4') ?> Tugaskan</button>
            </form>
        <?php endif; ?>
    </div>
<?php endif; ?>
<?php if ($tab === 'zones' && $zones): ?>
    <?php $extraScripts = '<script src="' . e(asset('js/venue-map.js')) . '"></script>'; ?>
<?php endif; ?>
<?php require APP_ROOT . '/includes/layouts/admin_footer.php'; ?>
