<?php

require_once dirname(__DIR__, 2) . '/config/config.php';
require_permission('events.manage');

$pdo = db();
$user = current_user();
$userId = (int) $user['id'];
$isAdmin = user_role() === 'admin';
$action = (string) ($_GET['action'] ?? '');
$editId = (int) ($_GET['edit'] ?? 0);
$visible = visible_event_ids();
$scopeIds = $visible !== null ? ($visible ?: [0]) : null;

if (is_post()) {
    csrf_verify();
    $postAction = (string) ($_POST['_action'] ?? '');

    if ($postAction === 'delete') {
        $id = (int) ($_POST['id'] ?? 0);

        if (!$isAdmin) {
            flash_error('Hanya admin yang dapat menghapus event.');
            redirect('admin/master/events.php');
        }

        try {
            $pdo->prepare('DELETE FROM events WHERE id = ?')->execute([$id]);
            flash_success('Event berhasil dihapus.');
            log_activity('events', 'delete', 'Hapus event #' . $id, 'event', $id);
        } catch (Throwable $e) {
            flash_error('Event tidak dapat dihapus karena sudah memiliki transaksi. Ubah status menjadi cancelled.');
        }

        redirect('admin/master/events.php');
    }

    if ($postAction === 'save') {
        $id = (int) ($_POST['_id'] ?? 0);
        $title = trim((string) ($_POST['title'] ?? ''));
        $slug = str_slug((string) ($_POST['slug'] ?? ''));
        $venueId = (int) ($_POST['venue_id'] ?? 0);
        $vendorId = (int) ($_POST['vendor_id'] ?? 0) ?: null;
        $description = trim((string) ($_POST['description'] ?? ''));
        $status = (string) ($_POST['status'] ?? 'draft');
        $startAt = trim((string) ($_POST['start_at'] ?? ''));
        $endAt = trim((string) ($_POST['end_at'] ?? ''));
        $salesStart = trim((string) ($_POST['sales_start_at'] ?? ''));
        $salesEnd = trim((string) ($_POST['sales_end_at'] ?? ''));
        $artistIds = array_values(array_unique(array_map('intval', (array) ($_POST['artist_ids'] ?? []))));
        $headlinerId = (int) ($_POST['headliner_id'] ?? 0);
        $staffIds = array_values(array_unique(array_map('intval', (array) ($_POST['staff_ids'] ?? []))));
        $errors = [];

        $normalize = static fn (string $value): ?string => $value === '' ? null : date('Y-m-d H:i:s', strtotime(str_replace('T', ' ', $value)));

        if ($id === 0 && !$isAdmin) {
            $errors[] = 'Hanya admin yang dapat membuat event baru.';
        }

        if ($id > 0 && !operator_can_manage_event($id)) {
            $errors[] = 'Kamu tidak memiliki akses ke event ini.';
        }

        if (mb_strlen($title) < 3) {
            $errors[] = 'Judul event minimal 3 karakter.';
        }

        if ($slug === '') {
            $slug = str_slug($title);
        }

        if ($slug === '') {
            $errors[] = 'Slug event tidak valid.';
        }

        if (!in_array($status, ['draft', 'published', 'on_sale', 'ongoing', 'completed', 'cancelled'], true)) {
            $errors[] = 'Status event tidak valid.';
        }

        $stmt = $pdo->prepare('SELECT COUNT(*) FROM events WHERE slug = ? AND id <> ?');
        $stmt->execute([$slug, $id]);
        if ((int) $stmt->fetchColumn() > 0) {
            $slug .= '-' . strtolower(bin2hex(random_bytes(2)));
        }

        $stmt = $pdo->prepare('SELECT COUNT(*) FROM venues WHERE id = ? AND status = "active"');
        $stmt->execute([$venueId]);
        if ((int) $stmt->fetchColumn() === 0) {
            $errors[] = 'Venue wajib dipilih.';
        }

        if ($startAt === '') {
            $errors[] = 'Tanggal mulai event wajib diisi.';
        }

        $posterPath = null;

        if (!$errors) {
            try {
                $posterPath = upload_file('poster', 'events', [
                    'image/jpeg' => 'jpg',
                    'image/png' => 'png',
                    'image/webp' => 'webp',
                ], 4_194_304);
            } catch (Throwable $e) {
                $errors[] = 'Poster: ' . $e->getMessage();
            }
        }

        if ($errors) {
            foreach ($errors as $error) {
                flash_error($error);
            }
            $_SESSION['_event_old'] = $_POST;
            redirect('admin/master/events.php?' . http_build_query(array_filter(['action' => $id ? 'edit' : 'create', 'edit' => $id ?: null])));
        }

        try {
            $pdo->beginTransaction();

            $payload = [
                'vendor_id' => $vendorId,
                'venue_id' => $venueId,
                'title' => $title,
                'slug' => $slug,
                'description' => $description ?: null,
                'start_at' => $normalize($startAt),
                'end_at' => $normalize($endAt),
                'sales_start_at' => $normalize($salesStart),
                'sales_end_at' => $normalize($salesEnd),
                'status' => $status,
            ];

            if ($posterPath) {
                $payload['poster'] = $posterPath;
            }

            if ($id > 0) {
                if ($posterPath) {
                    $stmt = $pdo->prepare('SELECT poster FROM events WHERE id = ?');
                    $stmt->execute([$id]);
                    delete_upload((string) $stmt->fetchColumn());
                }

                $sets = implode(', ', array_map(fn ($key) => "`$key` = ?", array_keys($payload)));
                $pdo->prepare("UPDATE events SET $sets, updated_at = NOW() WHERE id = ?")
                    ->execute([...array_values($payload), $id]);
            } else {
                $payload['created_by'] = $userId;
                $columns = implode(', ', array_map(fn ($key) => "`$key`", array_keys($payload)));
                $placeholders = implode(', ', array_fill(0, count($payload), '?'));
                $pdo->prepare("INSERT INTO events ($columns, created_at) VALUES ($placeholders, NOW())")
                    ->execute(array_values($payload));
                $id = (int) $pdo->lastInsertId();
                $pdo->prepare('INSERT INTO event_live_state (event_id, updated_by, updated_at) VALUES (?, ?, NOW()) ON DUPLICATE KEY UPDATE updated_at = NOW()')
                    ->execute([$id, $userId]);
            }

            $pdo->prepare('DELETE FROM event_artists WHERE event_id = ?')->execute([$id]);

            foreach ($artistIds as $index => $artistId) {
                if ($artistId <= 0) {
                    continue;
                }
                $pdo->prepare('INSERT IGNORE INTO event_artists (event_id, artist_id, is_headliner, performance_order) VALUES (?, ?, ?, ?)')
                    ->execute([$id, $artistId, $artistId === $headlinerId ? 1 : 0, $index]);
            }

            if ($isAdmin) {
                $pdo->prepare('DELETE FROM event_staff WHERE event_id = ?')->execute([$id]);

                foreach ($staffIds as $staffId) {
                    if ($staffId <= 0) {
                        continue;
                    }
                    $pdo->prepare('INSERT IGNORE INTO event_staff (event_id, user_id, staff_role) VALUES (?, ?, "operator")')
                        ->execute([$id, $staffId]);
                }
            }

            $pdo->commit();
            flash_success('Event berhasil disimpan.');
            log_activity('events', $id ? 'update' : 'create', 'Simpan event ' . $title, 'event', $id);
            redirect('admin/master/events.php?action=edit&edit=' . $id);
        } catch (Throwable $e) {
            $pdo->rollBack();
            flash_error('Gagal menyimpan event: ' . $e->getMessage());
            redirect('admin/master/events.php?action=edit&edit=' . $id);
        }
    }
}

$editing = null;
$old = $_SESSION['_event_old'] ?? [];
unset($_SESSION['_event_old']);

if ($action === 'edit' && $editId > 0) {
    if (!operator_can_manage_event($editId)) {
        abort(403, 'Kamu tidak memiliki akses ke event ini.');
    }

    $stmt = $pdo->prepare('SELECT * FROM events WHERE id = ?');
    $stmt->execute([$editId]);
    $editing = $stmt->fetch() ?: null;

    if (!$editing) {
        abort(404, 'Event tidak ditemukan.');
    }
}

$showForm = $action === 'create' || $editing !== null;
$search = trim((string) ($_GET['q'] ?? ''));
$statusFilter = (string) ($_GET['status'] ?? '');
$page = max(1, (int) ($_GET['page'] ?? 1));
$where = [];
$params = [];

if ($scopeIds !== null) {
    $where[] = 'e.id IN (' . implode(',', array_map('intval', $scopeIds)) . ')';
}

if ($search !== '') {
    $where[] = '(e.title LIKE ? OR v.name LIKE ? OR v.city LIKE ?)';
    array_push($params, "%$search%", "%$search%", "%$search%");
}

if (in_array($statusFilter, ['draft', 'published', 'on_sale', 'ongoing', 'completed', 'cancelled'], true)) {
    $where[] = 'e.status = ?';
    $params[] = $statusFilter;
}

$whereSql = $where ? ' WHERE ' . implode(' AND ', $where) : '';
$countStmt = $pdo->prepare("SELECT COUNT(*) FROM events e JOIN venues v ON v.id = e.venue_id$whereSql");
$countStmt->execute($params);
$pager = pagination((int) $countStmt->fetchColumn(), 15, $page);

$stmt = $pdo->prepare(
    "SELECT e.*, v.name AS venue_name, v.city, vd.name AS vendor_name,
            COALESCE(SUM(ett.quota), 0) AS quota, COALESCE(SUM(ett.sold_count), 0) AS sold,
            (SELECT COUNT(*) FROM event_artists ea WHERE ea.event_id = e.id) AS artist_count
     FROM events e
     JOIN venues v ON v.id = e.venue_id
     LEFT JOIN vendors vd ON vd.id = e.vendor_id
     LEFT JOIN event_ticket_types ett ON ett.event_id = e.id
     $whereSql
     GROUP BY e.id
     ORDER BY e.start_at DESC
     LIMIT {$pager['per_page']} OFFSET {$pager['offset']}"
);
$stmt->execute($params);
$events = $stmt->fetchAll();

$venues = $pdo->query('SELECT id, name, city FROM venues WHERE status = "active" ORDER BY name')->fetchAll();
$vendors = $pdo->query('SELECT id, name FROM vendors WHERE status = "active" ORDER BY name')->fetchAll();
$artists = $pdo->query('SELECT id, name, genre FROM artists WHERE status = "active" ORDER BY name')->fetchAll();
$staffUsers = $isAdmin
    ? $pdo->query('SELECT u.id, u.name, r.label AS role_label FROM users u JOIN roles r ON r.id = u.role_id WHERE u.status = "active" AND r.name IN ("operator_event","kasir","petugas_gate") ORDER BY r.name, u.name')->fetchAll()
    : [];

$selectedArtists = [];
$selectedHeadliner = 0;
$selectedStaff = [];

if ($editing) {
    $stmt = $pdo->prepare('SELECT artist_id, is_headliner FROM event_artists WHERE event_id = ? ORDER BY performance_order');
    $stmt->execute([(int) $editing['id']]);
    foreach ($stmt->fetchAll() as $row) {
        $selectedArtists[] = (int) $row['artist_id'];
        if ((int) $row['is_headliner'] === 1) {
            $selectedHeadliner = (int) $row['artist_id'];
        }
    }

    $stmt = $pdo->prepare('SELECT user_id FROM event_staff WHERE event_id = ?');
    $stmt->execute([(int) $editing['id']]);
    $selectedStaff = array_map('intval', array_column($stmt->fetchAll(), 'user_id'));
}

if ($old) {
    $selectedArtists = array_map('intval', (array) ($old['artist_ids'] ?? []));
    $selectedHeadliner = (int) ($old['headliner_id'] ?? 0);
    $selectedStaff = array_map('intval', (array) ($old['staff_ids'] ?? []));
}

$pageTitle = 'Event & Jadwal';
$pageSubtitle = 'Kelola konser, lineup, penjualan tiket, dan penugasan staf.';
$active = 'master/events';
require APP_ROOT . '/includes/layouts/admin_header.php';
?>
<div class="mb-5 flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
    <div>
        <p class="section-eyebrow">Master Data</p>
        <h2 class="text-xl font-bold sm:text-2xl"><?= $showForm ? ($editing ? 'Edit event' : 'Event baru') : 'Event & jadwal' ?></h2>
        <p class="mt-0.5 text-xs text-muted"><?= $showForm ? 'Lengkapi detail event, lineup, dan penjualan.' : 'Semua konser yang kamu kelola.' ?></p>
    </div>
    <div class="flex flex-wrap items-center gap-2">
        <?php if (!$showForm): ?>
            <form method="get" data-ajax-filter class="relative">
                <span class="pointer-events-none absolute left-3 top-1/2 -translate-y-1/2 text-muted"><?= icon('search', 'h-4 w-4') ?></span>
                <input type="search" name="q" value="<?= e($search) ?>" placeholder="Cari event / venue..." class="input py-2 pl-9 text-xs sm:w-56">
            </form>
            <select name="status" form="event-filter" class="input py-2 text-xs sm:w-36" data-auto-submit>
                <option value="">Semua status</option>
                <?php foreach (['draft', 'published', 'on_sale', 'ongoing', 'completed', 'cancelled'] as $status): ?>
                    <option value="<?= e($status) ?>" <?= selected($statusFilter, $status) ?>><?= e(status_label($status)) ?></option>
                <?php endforeach; ?>
            </select>
            <?php if ($isAdmin): ?><a href="<?= e(url('admin/master/events.php?action=create')) ?>" class="btn-primary btn-sm"><?= icon('plus', 'h-4 w-4') ?> Event baru</a><?php endif; ?>
        <?php else: ?>
            <a href="<?= e(url('admin/master/events.php')) ?>" class="btn-outline btn-sm"><?= icon('arrow-left', 'h-4 w-4') ?> Kembali</a>
            <?php if ($editing): ?><a href="<?= e(url('admin/master/event.php?event=' . (int) $editing['id'])) ?>" class="btn-primary btn-sm"><?= icon('grid', 'h-4 w-4') ?> Detail event</a><?php endif; ?>
        <?php endif; ?>
    </div>
</div>
<form id="event-filter" method="get" data-ajax-filter class="hidden"></form>

<?php if ($showForm): ?>
    <?php $row = $editing ?? $old; ?>
    <form method="post" enctype="multipart/form-data" class="space-y-4">
        <?= csrf_field() ?>
        <input type="hidden" name="_action" value="save">
        <input type="hidden" name="_id" value="<?= (int) ($editing['id'] ?? 0) ?>">

        <div class="grid gap-4 xl:grid-cols-[1.5fr_1fr] xl:items-start">
            <div class="space-y-4">
                <div class="card card-pad">
                    <div class="flex items-center gap-2"><span class="flex h-8 w-8 items-center justify-center rounded-xl bg-brand-100 text-brand-700"><?= icon('calendar', 'h-4 w-4') ?></span><h3 class="text-sm font-bold">Informasi event</h3></div>
                    <div class="mt-4 grid gap-4 sm:grid-cols-2">
                        <div class="sm:col-span-2">
                            <label class="label" for="title">Judul event <span class="text-pink">*</span></label>
                            <input type="text" id="title" name="title" value="<?= e($row['title'] ?? '') ?>" class="input" required maxlength="160" placeholder="Neon Nights 2026">
                        </div>
                        <div>
                            <label class="label" for="slug">Slug</label>
                            <input type="text" id="slug" name="slug" value="<?= e($row['slug'] ?? '') ?>" class="input" placeholder="neon-nights-2026">
                            <p class="hint">Kosongkan untuk dibuat otomatis dari judul.</p>
                        </div>
                        <div>
                            <label class="label" for="status">Status</label>
                            <select id="status" name="status" class="input">
                                <?php foreach (['draft', 'published', 'on_sale', 'ongoing', 'completed', 'cancelled'] as $status): ?>
                                    <option value="<?= e($status) ?>" <?= selected($row['status'] ?? 'draft', $status) ?>><?= e(status_label($status)) ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div>
                            <label class="label" for="venue_id">Venue <span class="text-pink">*</span></label>
                            <select id="venue_id" name="venue_id" class="input" required>
                                <option value="">â€” Pilih venue â€”</option>
                                <?php foreach ($venues as $venue): ?><option value="<?= (int) $venue['id'] ?>" <?= selected($row['venue_id'] ?? '', $venue['id']) ?>><?= e($venue['name'] . ' Â· ' . $venue['city']) ?></option><?php endforeach; ?>
                            </select>
                        </div>
                        <div>
                            <label class="label" for="vendor_id">Organizer / vendor</label>
                            <select id="vendor_id" name="vendor_id" class="input">
                                <option value="">â€” Tanpa vendor â€”</option>
                                <?php foreach ($vendors as $vendor): ?><option value="<?= (int) $vendor['id'] ?>" <?= selected($row['vendor_id'] ?? '', $vendor['id']) ?>><?= e($vendor['name']) ?></option><?php endforeach; ?>
                            </select>
                        </div>
                        <div>
                            <label class="label" for="start_at">Mulai event <span class="text-pink">*</span></label>
                            <input type="datetime-local" id="start_at" name="start_at" value="<?= !empty($row['start_at']) ? e(date('Y-m-d\TH:i', strtotime($row['start_at']))) : '' ?>" class="input" required>
                        </div>
                        <div>
                            <label class="label" for="end_at">Selesai event</label>
                            <input type="datetime-local" id="end_at" name="end_at" value="<?= !empty($row['end_at']) ? e(date('Y-m-d\TH:i', strtotime($row['end_at']))) : '' ?>" class="input">
                        </div>
                        <div>
                            <label class="label" for="sales_start_at">Mulai penjualan</label>
                            <input type="datetime-local" id="sales_start_at" name="sales_start_at" value="<?= !empty($row['sales_start_at']) ? e(date('Y-m-d\TH:i', strtotime($row['sales_start_at']))) : '' ?>" class="input">
                        </div>
                        <div>
                            <label class="label" for="sales_end_at">Akhir penjualan</label>
                            <input type="datetime-local" id="sales_end_at" name="sales_end_at" value="<?= !empty($row['sales_end_at']) ? e(date('Y-m-d\TH:i', strtotime($row['sales_end_at']))) : '' ?>" class="input">
                        </div>
                        <div class="sm:col-span-2">
                            <label class="label" for="description">Deskripsi</label>
                            <textarea id="description" name="description" rows="5" class="input" placeholder="Ceritakan pengalaman konser ini..."><?= e($row['description'] ?? '') ?></textarea>
                        </div>
                    </div>
                </div>

                <div class="card card-pad">
                    <div class="flex items-center gap-2"><span class="flex h-8 w-8 items-center justify-center rounded-xl bg-brand-100 text-brand-700"><?= icon('mic', 'h-4 w-4') ?></span><h3 class="text-sm font-bold">Lineup</h3></div>
                    <p class="mt-1 text-[11px] text-muted">Pilih performer yang tampil. Tandai satu sebagai headliner.</p>
                    <div class="mt-3 grid gap-2 sm:grid-cols-2">
                        <?php foreach ($artists as $artist): ?>
                            <?php $checkedArtist = in_array((int) $artist['id'], $selectedArtists, true); ?>
                            <label class="flex items-center gap-2.5 rounded-xl border border-line px-3 py-2.5 text-xs <?= $checkedArtist ? 'border-brand-300 bg-brand-50/60' : '' ?>">
                                <input type="checkbox" name="artist_ids[]" value="<?= (int) $artist['id'] ?>" class="h-4 w-4 rounded border-brand-300 text-brand-700 focus:ring-brand-500" <?= $checkedArtist ? 'checked' : '' ?>>
                                <span class="min-w-0 flex-1"><span class="block truncate font-semibold"><?= e($artist['name']) ?></span><span class="block text-[10px] text-muted"><?= e($artist['genre'] ?: 'Performer') ?></span></span>
                            </label>
                        <?php endforeach; ?>
                        <?php if (!$artists): ?><p class="text-xs text-muted">Belum ada artis. <a class="link" href="<?= e(url('admin/master/artists.php?action=create')) ?>">Tambah artis</a>.</p><?php endif; ?>
                    </div>
                    <div class="mt-3">
                        <label class="label" for="headliner_id">Headliner</label>
                        <select id="headliner_id" name="headliner_id" class="input">
                            <option value="">â€” Tidak ada â€”</option>
                            <?php foreach ($artists as $artist): ?><option value="<?= (int) $artist['id'] ?>" <?= selected($selectedHeadliner, $artist['id']) ?>><?= e($artist['name']) ?></option><?php endforeach; ?>
                        </select>
                    </div>
                </div>
            </div>

            <div class="space-y-4">
                <div class="card card-pad">
                    <h3 class="text-sm font-bold">Poster event</h3>
                    <?php $poster = !empty($row['poster']) ? media($row['poster']) : null; ?>
                    <div class="mt-3 overflow-hidden rounded-2xl bg-brand-50 ring-1 ring-line">
                        <?php if ($poster): ?><img src="<?= e($poster) ?>" alt="Poster" class="aspect-[3/4] w-full object-cover"><?php else: ?><div class="flex aspect-[3/4] items-center justify-center text-brand-400"><?= icon('image', 'h-12 w-12') ?></div><?php endif; ?>
                    </div>
                    <input type="file" name="poster" accept="image/jpeg,image/png,image/webp" class="mt-3 block w-full text-[11px] text-muted file:mr-3 file:rounded-lg file:border-0 file:bg-brand-100 file:px-3 file:py-2 file:text-[11px] file:font-semibold file:text-brand-800">
                    <p class="hint">JPG/PNG/WebP maks 4 MB. Rasio poster 3:4 paling optimal.</p>
                </div>

                <?php if ($isAdmin): ?>
                    <div class="card card-pad">
                        <h3 class="text-sm font-bold">Staf event</h3>
                        <p class="mt-1 text-[11px] text-muted">Operator hanya melihat event yang ditugaskan kepadanya.</p>
                        <div class="mt-3 max-h-64 space-y-1.5 overflow-y-auto pr-1">
                            <?php foreach ($staffUsers as $staff): ?>
                                <label class="flex items-center gap-2.5 rounded-xl border border-line px-3 py-2 text-xs">
                                    <input type="checkbox" name="staff_ids[]" value="<?= (int) $staff['id'] ?>" class="h-4 w-4 rounded border-brand-300 text-brand-700 focus:ring-brand-500" <?= in_array((int) $staff['id'], $selectedStaff, true) ? 'checked' : '' ?>>
                                    <span class="min-w-0 flex-1"><span class="block truncate font-semibold"><?= e($staff['name']) ?></span><span class="block text-[10px] text-muted"><?= e($staff['role_label']) ?></span></span>
                                </label>
                            <?php endforeach; ?>
                            <?php if (!$staffUsers): ?><p class="text-xs text-muted">Belum ada staf.</p><?php endif; ?>
                        </div>
                    </div>
                <?php endif; ?>

                <div class="card card-pad bg-brand-50/50">
                    <p class="flex items-center gap-2 text-xs font-bold text-brand-900"><?= icon('info', 'h-4 w-4') ?> Setelah event disimpan</p>
                    <ul class="mt-2 space-y-1 text-[11px] leading-relaxed text-brand-800/75">
                        <li>â€¢ Tambahkan tipe tiket di menu Harga Tiket atau detail event.</li>
                        <li>â€¢ Atur zona venue dan setlist di halaman detail event.</li>
                        <li>â€¢ Event berstatus on_sale langsung tampil di halaman publik.</li>
                    </ul>
                </div>

                <div class="flex flex-wrap gap-2">
                    <button type="submit" class="btn-primary"><?= icon('save', 'h-4 w-4') ?> Simpan event</button>
                    <a href="<?= e(url('admin/master/events.php')) ?>" class="btn-ghost">Batal</a>
                </div>
            </div>
        </div>
    </form>
<?php else: ?>
    <div class="table-wrap">
        <table class="table min-w-[900px]">
            <thead><tr><th>Event</th><th>Jadwal</th><th>Venue</th><th>Penjualan</th><th>Status</th><th class="text-right">Aksi</th></tr></thead>
            <tbody>
            <?php foreach ($events as $event): ?>
                <?php
                $percent = (int) $event['quota'] > 0 ? min(100, round((int) $event['sold'] / (int) $event['quota'] * 100)) : 0;
                $poster = $event['poster'] ? media($event['poster']) : null;
                ?>
                <tr>
                    <td>
                        <div class="flex items-center gap-3">
                            <?php if ($poster): ?><img src="<?= e($poster) ?>" alt="" class="h-12 w-9 rounded-lg object-cover ring-1 ring-line"><?php else: ?><span class="flex h-12 w-9 items-center justify-center rounded-lg bg-brand-100 text-brand-600"><?= icon('calendar', 'h-5 w-5') ?></span><?php endif; ?>
                            <div class="min-w-0"><p class="max-w-[240px] truncate text-xs font-bold"><?= e($event['title']) ?></p><p class="text-[10px] text-muted"><?= (int) $event['artist_count'] ?> performer Â· <?= e($event['vendor_name'] ?: 'Internal') ?></p></div>
                        </div>
                    </td>
                    <td><p class="text-xs font-semibold"><?= e(format_date($event['start_at'])) ?></p><p class="text-[10px] text-muted"><?= e(format_time($event['start_at'])) ?> WIB</p></td>
                    <td><p class="text-xs"><?= e($event['venue_name']) ?></p><p class="text-[10px] text-muted"><?= e($event['city']) ?></p></td>
                    <td>
                        <div class="w-28"><div class="flex items-center justify-between text-[10px]"><span class="font-semibold"><?= (int) $event['sold'] ?>/<?= (int) $event['quota'] ?></span><span class="text-muted"><?= $percent ?>%</span></div><div class="progress-track mt-1"><div class="progress-bar" style="width:<?= $percent ?>%"></div></div></div>
                    </td>
                    <td><?= status_badge($event['status']) ?></td>
                    <td>
                        <div class="flex items-center justify-end gap-1">
                            <a href="<?= e(url('admin/master/event.php?event=' . (int) $event['id'])) ?>" class="btn-icon inline-flex items-center justify-center rounded-lg text-brand-700 hover:bg-brand-50" title="Detail"><?= icon('grid', 'h-4 w-4') ?></a>
                            <a href="<?= e(url('admin/master/events.php?action=edit&edit=' . (int) $event['id'])) ?>" class="btn-icon inline-flex items-center justify-center rounded-lg text-brand-700 hover:bg-brand-50" title="Edit"><?= icon('edit', 'h-4 w-4') ?></a>
                            <a href="<?= e(url('user/event.php?slug=' . urlencode($event['slug']))) ?>" target="_blank" rel="noopener" class="btn-icon inline-flex items-center justify-center rounded-lg text-brand-700 hover:bg-brand-50" title="Lihat publik"><?= icon('external', 'h-4 w-4') ?></a>
                            <?php if ($isAdmin): ?>
                                <form method="post" data-ajax-action class="inline" onsubmit="return confirm('Hapus event ini? Tindakan tidak dapat dibatalkan.')">
                                    <?= csrf_field() ?>
                                    <input type="hidden" name="_action" value="delete">
                                    <input type="hidden" name="id" value="<?= (int) $event['id'] ?>">
                                    <button type="submit" class="btn-icon inline-flex items-center justify-center rounded-lg text-rose-600 hover:bg-rose-50" title="Hapus"><?= icon('trash', 'h-4 w-4') ?></button>
                                </form>
                            <?php endif; ?>
                        </div>
                    </td>
                </tr>
            <?php endforeach; ?>
            <?php if (!$events): ?><tr><td colspan="6" class="px-4 py-12 text-center text-sm text-muted">Belum ada event. <?= $isAdmin ? 'Buat event pertama kamu.' : 'Hubungi admin untuk penugasan event.' ?></td></tr><?php endif; ?>
            </tbody>
        </table>
    </div>
    <?php if ($pager['pages'] > 1): ?><?php $self = 'admin/master/events.php'; require APP_ROOT . '/includes/partials/pagination.php'; ?><?php endif; ?>
<?php endif; ?>
<?php require APP_ROOT . '/includes/layouts/admin_footer.php'; ?>
