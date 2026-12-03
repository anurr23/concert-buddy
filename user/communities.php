<?php

require_once dirname(__DIR__) . '/config/config.php';
require_login();

$user = current_user();
$userId = (int) $user['id'];
$q = trim((string) ($_GET['q'] ?? ''));
$city = trim((string) ($_GET['city'] ?? ''));

if (is_post()) {
    csrf_verify();
    $action = (string) ($_POST['_action'] ?? '');
    $communityId = (int) ($_POST['community_id'] ?? 0);

    if ($action === 'join' && $communityId > 0) {
        $stmt = db()->prepare("SELECT * FROM communities WHERE id = ? AND status = 'active'");
        $stmt->execute([$communityId]);
        $community = $stmt->fetch();

        if (!$community) {
            flash_error('Komunitas tidak ditemukan.');
        } else {
            $stmt = db()->prepare('SELECT COUNT(*) FROM community_members WHERE community_id = ? AND user_id = ?');
            $stmt->execute([$communityId, $userId]);

            if ((int) $stmt->fetchColumn() > 0) {
                flash_info('Kamu sudah menjadi anggota komunitas ini.');
            } else {
                $pdo = db();
                $pdo->beginTransaction();
                try {
                    $pdo->prepare('INSERT INTO community_members (community_id, user_id, member_role, joined_at) VALUES (?, ?, "member", NOW())')->execute([$communityId, $userId]);
                    $pdo->prepare('UPDATE communities SET member_count = member_count + 1 WHERE id = ?')->execute([$communityId]);
                    $pdo->commit();
                    flash_success('Bergabung dengan ' . $community['name'] . '.');
                    log_activity('communities', 'join', 'Bergabung komunitas #' . $communityId, 'community', $communityId);
                } catch (Throwable $e) {
                    $pdo->rollBack();
                    flash_error('Gagal bergabung: ' . $e->getMessage());
                }
            }
        }

        redirect('user/community.php?slug=' . urlencode((string) ($community['slug'] ?? '')));
    }

    if ($action === 'leave' && $communityId > 0) {
        $stmt = db()->prepare('SELECT * FROM communities WHERE id = ?');
        $stmt->execute([$communityId]);
        $community = $stmt->fetch();

        if ($community) {
            $stmt = db()->prepare('SELECT member_role FROM community_members WHERE community_id = ? AND user_id = ?');
            $stmt->execute([$communityId, $userId]);
            $role = $stmt->fetchColumn();

            if ($role === 'owner') {
                flash_error('Owner tidak dapat keluar sebelum memindahkan kepemilikan komunitas.');
            } elseif ($role !== false) {
                $pdo = db();
                $pdo->beginTransaction();
                try {
                    $pdo->prepare('DELETE FROM community_members WHERE community_id = ? AND user_id = ?')->execute([$communityId, $userId]);
                    $pdo->prepare('UPDATE communities SET member_count = GREATEST(0, member_count - 1) WHERE id = ?')->execute([$communityId]);
                    $pdo->commit();
                    flash_success('Kamu keluar dari komunitas.');
                } catch (Throwable $e) {
                    $pdo->rollBack();
                    flash_error('Gagal keluar: ' . $e->getMessage());
                }
            }

            redirect('user/community.php?slug=' . urlencode((string) $community['slug']));
        }

        redirect('user/communities.php');
    }

    if ($action === 'create') {
        $name = trim((string) ($_POST['name'] ?? ''));
        $description = trim((string) ($_POST['description'] ?? ''));
        $communityCity = trim((string) ($_POST['city'] ?? ''));
        $eventId = (int) ($_POST['event_id'] ?? 0) ?: null;
        $errors = [];

        if (mb_strlen($name) < 3) {
            $errors[] = 'Nama komunitas minimal 3 karakter.';
        }
        if (mb_strlen($description) < 10) {
            $errors[] = 'Deskripsi minimal 10 karakter.';
        }

        $slug = str_slug($name);

        if ($slug === '') {
            $errors[] = 'Nama komunitas tidak valid.';
        }

        if (!$errors) {
            $stmt = db()->prepare('SELECT COUNT(*) FROM communities WHERE slug = ?');
            $stmt->execute([$slug]);
            if ((int) $stmt->fetchColumn() > 0) {
                $slug .= '-' . strtolower(bin2hex(random_bytes(2)));
            }
        }

        $cover = null;

        if (!$errors) {
            try {
                $cover = upload_file('cover', 'communities');
            } catch (Throwable $e) {
                $errors[] = $e->getMessage();
            }
        }

        if (!$errors) {
            $pdo = db();
            $pdo->beginTransaction();
            try {
                $stmt = $pdo->prepare(
                    "INSERT INTO communities (name, slug, description, cover, city, event_id, created_by, member_count, status, created_at)
                     VALUES (?, ?, ?, ?, ?, ?, ?, 1, 'active', NOW())"
                );
                $stmt->execute([$name, $slug, $description, $cover, $communityCity ?: null, $eventId, $userId]);
                $communityId = (int) $pdo->lastInsertId();
                $pdo->prepare('INSERT INTO community_members (community_id, user_id, member_role, joined_at) VALUES (?, ?, "owner", NOW())')->execute([$communityId, $userId]);
                $pdo->commit();
                flash_success('Komunitas berhasil dibuat.');
                log_activity('communities', 'create', 'Komunitas ' . $name . ' dibuat', 'community', $communityId);
                redirect('user/community.php?slug=' . urlencode($slug));
            } catch (Throwable $e) {
                $pdo->rollBack();
                delete_upload($cover);
                flash_error('Gagal membuat komunitas: ' . $e->getMessage());
            }
        }

        foreach ($errors as $error) {
            flash_error($error);
        }

        redirect('user/communities.php');
    }
}

$where = "c.status = 'active'";
$params = [];

if ($q !== '') {
    $where .= ' AND (c.name LIKE ? OR c.description LIKE ?)';
    array_push($params, "%$q%", "%$q%");
}
if ($city !== '') {
    $where .= ' AND c.city = ?';
    $params[] = $city;
}

$stmt = db()->prepare(
    "SELECT c.*, u.name AS owner_name, e.title AS event_title, e.slug AS event_slug,
            (SELECT COUNT(*) FROM community_members cm WHERE cm.community_id = c.id AND cm.user_id = ?) AS is_member,
            (SELECT COUNT(*) FROM community_messages msg WHERE msg.community_id = c.id) AS message_count
     FROM communities c
     LEFT JOIN users u ON u.id = c.created_by
     LEFT JOIN events e ON e.id = c.event_id
     WHERE $where ORDER BY c.member_count DESC, c.created_at DESC LIMIT 40"
);
$stmt->execute(array_merge([$userId], $params));
$communities = $stmt->fetchAll();

$cities = db()->query("SELECT DISTINCT city FROM communities WHERE status = 'active' AND city IS NOT NULL ORDER BY city")->fetchAll();
$events = db()->query("SELECT id, title FROM events WHERE status IN ('published','on_sale','ongoing') ORDER BY start_at ASC LIMIT 30")->fetchAll();
$myCommunities = array_values(array_filter($communities, fn ($community) => (int) $community['is_member'] > 0));

$pageTitle = 'Komunitas';
$active = 'communities';
require APP_ROOT . '/includes/layouts/user_header.php';
?>
<div class="flex flex-col gap-3 sm:flex-row sm:items-end sm:justify-between">
    <div>
        <p class="section-eyebrow">Ruang bersama</p>
        <h1 class="mt-1 text-2xl font-bold tracking-tight sm:text-3xl">Komunitas konser</h1>
        <p class="mt-1 text-sm text-muted">Gabung ruang diskusi per kota atau artis. Bagikan lineup, tips, dan rencana meetup.</p>
    </div>
    <button type="button" class="btn-primary btn-sm self-start" data-modal-open="createCommunity"><?= icon('plus', 'h-4 w-4') ?> Buat komunitas</button>
</div>

<form method="get" data-ajax-filter class="card mt-5 flex flex-col gap-2 p-3 sm:flex-row">
    <div class="relative flex-1">
        <span class="pointer-events-none absolute left-3.5 top-1/2 -translate-y-1/2 text-muted"><?= icon('search', 'h-4 w-4') ?></span>
        <input type="search" name="q" value="<?= e($q) ?>" class="input pl-10" placeholder="Cari komunitas...">
    </div>
    <select name="city" class="input sm:w-48" data-auto-submit>
        <option value="">Semua kota</option>
        <?php foreach ($cities as $cityRow): ?>
            <option value="<?= e($cityRow['city']) ?>" <?= selected($city, $cityRow['city']) ?>><?= e($cityRow['city']) ?></option>
        <?php endforeach; ?>
    </select>
    <button type="submit" class="btn-primary">Filter</button>
</form>

<?php if ($myCommunities): ?>
    <div class="mt-6">
        <p class="section-eyebrow">Komunitas kamu</p>
        <div class="nav-scroll mt-2">
            <?php foreach ($myCommunities as $community): ?>
                <a href="<?= e(url('user/community.php?slug=' . urlencode($community['slug']))) ?>" class="chip">
                    <?= icon('globe', 'h-3.5 w-3.5') ?> <?= e($community['name']) ?>
                </a>
            <?php endforeach; ?>
        </div>
    </div>
<?php endif; ?>

<div class="mt-5 grid gap-3 sm:grid-cols-2 lg:grid-cols-3">
    <?php foreach ($communities as $community): ?>
        <?php $cover = media($community['cover']); ?>
        <div class="card card-hover group overflow-hidden">
            <a href="<?= e(url('user/community.php?slug=' . urlencode($community['slug']))) ?>" class="block">
                <div class="relative h-32 overflow-hidden bg-brand-deep">
                    <?php if ($cover): ?>
                        <img src="<?= e($cover) ?>" alt="Cover <?= e($community['name']) ?>" class="absolute inset-0 h-full w-full object-cover transition duration-500 group-hover:scale-105" loading="lazy">
                        <div class="absolute inset-0 bg-gradient-to-t from-brand-deep/85 via-brand-deep/25 to-transparent"></div>
                    <?php else: ?>
                        <div class="absolute inset-0 bg-grid opacity-30"></div>
                        <div class="absolute -right-8 -top-8 h-28 w-28 rounded-full bg-pink/25 blur-2xl"></div>
                    <?php endif; ?>
                    <div class="absolute inset-x-4 bottom-3 flex items-center justify-between">
                        <?php if ($cover): ?>
                            <span></span>
                        <?php else: ?>
                            <span class="flex h-10 w-10 items-center justify-center rounded-2xl bg-white/15 text-white ring-1 ring-white/20 backdrop-blur"><?= icon('globe', 'h-5 w-5') ?></span>
                        <?php endif; ?>
                        <?php if ((int) $community['is_member'] > 0): ?><span class="badge bg-white/90 text-brand-800">Anggota</span><?php endif; ?>
                    </div>
                </div>
            </a>
            <div class="p-4">
                <a href="<?= e(url('user/community.php?slug=' . urlencode($community['slug']))) ?>" class="block truncate text-sm font-bold hover:text-brand-700"><?= e($community['name']) ?></a>
                <p class="mt-1 line-clamp-2 min-h-[32px] text-[11px] leading-relaxed text-muted"><?= e(truncate_text($community['description'] ?: 'Komunitas penggemar konser.', 100)) ?></p>
                <div class="mt-3 flex items-center justify-between text-[10px] text-muted">
                    <span class="flex items-center gap-1"><?= icon('users', 'h-3 w-3') ?> <?= number_format((int) $community['member_count'], 0, ',', '.') ?> anggota</span>
                    <span class="flex items-center gap-1"><?= icon('message', 'h-3 w-3') ?> <?= (int) $community['message_count'] ?></span>
                </div>
                <div class="mt-2 flex items-center gap-1 text-[10px] text-muted">
                    <?= icon('map-pin', 'h-3 w-3') ?> <?= e($community['city'] ?: 'Nasional') ?>
                    <?php if ($community['event_title']): ?><span class="mx-1">·</span><span class="truncate"><?= e($community['event_title']) ?></span><?php endif; ?>
                </div>
                <?php if ((int) $community['is_member'] === 0): ?>
                    <form method="post" class="mt-3">
                        <?= csrf_field() ?>
                        <input type="hidden" name="_action" value="join">
                        <input type="hidden" name="community_id" value="<?= (int) $community['id'] ?>">
                        <button class="btn-secondary btn-sm w-full"><?= icon('plus', 'h-4 w-4') ?> Gabung</button>
                    </form>
                <?php else: ?>
                    <a href="<?= e(url('user/community.php?slug=' . urlencode($community['slug']))) ?>" class="btn-outline btn-sm mt-3 w-full">Buka komunitas</a>
                <?php endif; ?>
            </div>
        </div>
    <?php endforeach; ?>
</div>

<?php if (!$communities): ?>
    <div class="empty-state mt-5">
        <span class="flex h-14 w-14 items-center justify-center rounded-2xl bg-brand-100 text-brand-600"><?= icon('globe', 'h-7 w-7') ?></span>
        <h3 class="mt-4 text-base font-bold">Belum ada komunitas</h3>
        <p class="mt-1 max-w-sm text-sm text-muted">Jadilah yang pertama membuat komunitas untuk kota atau artis favoritmu.</p>
    </div>
<?php endif; ?>

<div id="createCommunity" class="modal-backdrop hidden" data-modal aria-hidden="true">
    <div class="modal-panel">
        <div class="flex items-start justify-between">
            <div><h2 class="text-lg font-bold">Buat komunitas</h2><p class="mt-1 text-xs text-muted">Kumpulkan penggemar dengan minat yang sama.</p></div>
            <button type="button" class="rounded-lg p-2 text-muted hover:bg-brand-50" data-modal-close><?= icon('x', 'h-5 w-5') ?></button>
        </div>
        <form method="post" enctype="multipart/form-data" class="mt-4 space-y-3">
            <?= csrf_field() ?>
            <input type="hidden" name="_action" value="create">
            <div>
                <label class="label" for="community-name">Nama komunitas</label>
                <input type="text" id="community-name" name="name" class="input" placeholder="Misal: Hindia Jakarta Fans" required minlength="3">
            </div>
            <div>
                <label class="label" for="community-description">Deskripsi</label>
                <textarea id="community-description" name="description" rows="3" class="input" placeholder="Tentang komunitas ini..." required minlength="10"></textarea>
            </div>
            <div>
                <label class="label" for="community-cover">Cover komunitas</label>
                <input type="file" id="community-cover" name="cover" accept="image/jpeg,image/png,image/webp" class="input file:mr-3 file:rounded-lg file:border-0 file:bg-brand-100 file:px-3 file:py-1.5 file:text-xs file:font-bold file:text-brand-700" data-cover-input>
                <p class="hint">JPG, PNG, atau WebP. Maksimal 2 MB. Rekomendasi rasio 16:6.</p>
                <div class="mt-2 hidden overflow-hidden rounded-xl border border-line" data-cover-preview-wrap>
                    <img src="" alt="Preview cover" class="h-28 w-full object-cover" data-cover-preview>
                </div>
            </div>
            <div class="grid gap-3 sm:grid-cols-2">
                <div>
                    <label class="label" for="community-city">Kota</label>
                    <input type="text" id="community-city" name="city" class="input" placeholder="Jakarta">
                </div>
                <div>
                    <label class="label" for="community-event">Event terkait</label>
                    <select id="community-event" name="event_id" class="input">
                        <option value="">Tidak ada</option>
                        <?php foreach ($events as $event): ?><option value="<?= (int) $event['id'] ?>"><?= e($event['title']) ?></option><?php endforeach; ?>
                    </select>
                </div>
            </div>
            <div class="flex gap-2 pt-2">
                <button type="submit" class="btn-primary">Buat komunitas</button>
                <button type="button" class="btn-ghost" data-modal-close>Batal</button>
            </div>
        </form>
    </div>
</div>
<?php
$extraScripts = <<<'HTML'
<script>
(function () {
  const input = document.querySelector('[data-cover-input]');
  const wrap = document.querySelector('[data-cover-preview-wrap]');
  const image = document.querySelector('[data-cover-preview]');
  if (!input || !wrap || !image) return;

  input.addEventListener('change', () => {
    const file = input.files && input.files[0];
    if (!file) {
      wrap.classList.add('hidden');
      image.removeAttribute('src');
      return;
    }

    const reader = new FileReader();
    reader.onload = (event) => {
      image.src = String(event.target.result || '');
      wrap.classList.remove('hidden');
    };
    reader.readAsDataURL(file);
  });
})();
</script>
HTML;
require APP_ROOT . '/includes/layouts/user_footer.php';
?>
