<?php

require_once dirname(__DIR__) . '/config/config.php';
require_login();

$user = current_user();
$userId = (int) $user['id'];
$tab = (string) ($_GET['tab'] ?? 'friends');
$q = trim((string) ($_GET['q'] ?? ''));

if (is_post()) {
    csrf_verify();
    $action = (string) ($_POST['_action'] ?? '');
    $targetId = (int) ($_POST['user_id'] ?? 0);

    if ($targetId === $userId || $targetId <= 0) {
        flash_error('User tidak valid.');
        redirect('user/friends.php');
    }

    $existing = friendship_status($userId, $targetId);

    if ($action === 'request') {
        if ($existing) {
            if ($existing['status'] === 'pending' && (int) $existing['addressee_id'] === $userId) {
                db()->prepare("UPDATE friendships SET status = 'accepted', responded_at = NOW() WHERE id = ?")->execute([(int) $existing['id']]);
                notify($targetId, 'Pertemanan diterima', $user['name'] . ' menerima permintaan pertemanan kamu.', 'friend', 'user/friends.php');
                flash_success('Permintaan pertemanan diterima.');
            } else {
                flash_info('Sudah ada hubungan pertemanan atau permintaan dengan user ini.');
            }
        } else {
            db()->prepare("INSERT INTO friendships (requester_id, addressee_id, status, created_at) VALUES (?, ?, 'pending', NOW())")
                ->execute([$userId, $targetId]);
            notify($targetId, 'Permintaan pertemanan', $user['name'] . ' ingin berteman dengan kamu.', 'friend', 'user/friends.php');
            log_activity('friends', 'request', 'Permintaan pertemanan ke user #' . $targetId, 'user', $targetId);
            flash_success('Permintaan pertemanan dikirim.');
        }
    }

    if ($action === 'accept' && $existing && (int) $existing['addressee_id'] === $userId && $existing['status'] === 'pending') {
        db()->prepare("UPDATE friendships SET status = 'accepted', responded_at = NOW() WHERE id = ?")->execute([(int) $existing['id']]);
        notify($targetId, 'Pertemanan diterima', $user['name'] . ' menerima permintaan pertemanan kamu.', 'friend', 'user/friends.php');
        flash_success('Sekarang kamu berteman dengan ' . ($existing['requester_id'] ? 'user tersebut' : 'teman baru') . '.');
    }

    if ($action === 'reject' && $existing && (int) $existing['addressee_id'] === $userId && $existing['status'] === 'pending') {
        db()->prepare('DELETE FROM friendships WHERE id = ?')->execute([(int) $existing['id']]);
        flash_success('Permintaan pertemanan ditolak.');
    }

    if ($action === 'remove' && $existing && $existing['status'] === 'accepted') {
        db()->prepare('DELETE FROM friendships WHERE id = ?')->execute([(int) $existing['id']]);
        flash_success('Pertemanan dihapus.');
    }

    if ($action === 'block' && $existing) {
        db()->prepare("UPDATE friendships SET status = 'blocked', responded_at = NOW() WHERE id = ?")->execute([(int) $existing['id']]);
        flash_success('User diblokir.');
    }

    redirect('user/friends.php?tab=' . urlencode($tab));
}

$friendIds = friend_ids($userId);
$friends = [];

if ($friendIds) {
    $placeholders = implode(',', array_fill(0, count($friendIds), '?'));
    $stmt = db()->prepare(
        "SELECT u.id, u.name, u.username, u.avatar, u.city, u.bio, u.last_login_at,
                (SELECT COUNT(*) FROM tickets t JOIN orders o ON o.id = t.order_id WHERE o.user_id = u.id AND t.status = 'valid') AS ticket_count
         FROM users u WHERE u.id IN ($placeholders) AND u.status = 'active' ORDER BY u.name"
    );
    $stmt->execute($friendIds);
    $friends = $stmt->fetchAll();
}

$stmt = db()->prepare(
    "SELECT f.id AS friendship_id, f.created_at, u.id, u.name, u.username, u.avatar, u.city, u.bio
     FROM friendships f JOIN users u ON u.id = f.requester_id
     WHERE f.addressee_id = ? AND f.status = 'pending' ORDER BY f.created_at DESC"
);
$stmt->execute([$userId]);
$incoming = $stmt->fetchAll();

$stmt = db()->prepare(
    "SELECT f.id AS friendship_id, f.created_at, u.id, u.name, u.username, u.avatar, u.city
     FROM friendships f JOIN users u ON u.id = f.addressee_id
     WHERE f.requester_id = ? AND f.status = 'pending' ORDER BY f.created_at DESC"
);
$stmt->execute([$userId]);
$sent = $stmt->fetchAll();

$discoverWhere = "u.id <> ? AND u.status = 'active' AND u.role_id = (SELECT id FROM roles WHERE name = 'user' LIMIT 1)";
$discoverParams = [$userId];

if ($q !== '') {
    $discoverWhere .= ' AND (u.name LIKE ? OR u.username LIKE ? OR u.city LIKE ?)';
    array_push($discoverParams, "%$q%", "%$q%", "%$q%");
}

$stmt = db()->prepare(
    "SELECT u.id, u.name, u.username, u.avatar, u.city, u.bio,
            (SELECT status FROM friendships f WHERE (f.requester_id = ? AND f.addressee_id = u.id) OR (f.requester_id = u.id AND f.addressee_id = ?) LIMIT 1) AS relation
     FROM users u WHERE $discoverWhere ORDER BY u.last_login_at DESC LIMIT 24"
);
$stmt->execute(array_merge([$userId, $userId], $discoverParams));
$discover = $stmt->fetchAll();

$pageTitle = 'Teman';
$active = 'friends';
require APP_ROOT . '/includes/layouts/user_header.php';
?>
<div class="flex flex-col gap-3 sm:flex-row sm:items-end sm:justify-between">
    <div>
        <p class="section-eyebrow">Concert buddies</p>
        <h1 class="mt-1 text-2xl font-bold tracking-tight sm:text-3xl">Teman nonton</h1>
        <p class="mt-1 text-sm text-muted"><?= count($friends) ?> teman Â· <?= count($incoming) ?> permintaan baru. Cari buddy dengan selera musik yang sama.</p>
    </div>
    <div class="flex gap-2">
        <a href="<?= e(url('user/chat.php')) ?>" class="btn-outline btn-sm"><?= icon('chat', 'h-4 w-4') ?> Buka chat</a>
        <a href="#discover" class="btn-primary btn-sm"><?= icon('user-plus', 'h-4 w-4') ?> Cari teman</a>
    </div>
</div>

<div class="nav-scroll mt-5">
    <?php foreach (['friends' => 'Teman (' . count($friends) . ')', 'requests' => 'Permintaan (' . count($incoming) . ')', 'sent' => 'Terkirim (' . count($sent) . ')', 'discover' => 'Temukan'] as $key => $label): ?>
        <a href="<?= e(url('user/friends.php?tab=' . $key . ($q !== '' ? '&q=' . urlencode($q) : ''))) ?>" class="chip <?= $tab === $key ? 'chip-active' : '' ?>"><?= e($label) ?></a>
    <?php endforeach; ?>
</div>

<?php if ($tab === 'requests'): ?>
    <div class="mt-5 space-y-3">
        <?php foreach ($incoming as $request): ?>
            <div class="card flex flex-col gap-3 p-4 sm:flex-row sm:items-center">
                <?= avatar($request, 'h-12 w-12') ?>
                <div class="min-w-0 flex-1">
                    <p class="text-sm font-bold"><?= e($request['name']) ?></p>
                    <p class="text-[11px] text-muted">@<?= e($request['username']) ?> Â· <?= e($request['city'] ?: 'Kota belum diisi') ?></p>
                    <p class="mt-1 text-[10px] text-muted">Meminta berteman <?= e(format_datetime($request['created_at'])) ?></p>
                </div>
                <div class="flex gap-2">
                    <form method="post" data-ajax-action><?= csrf_field() ?><input type="hidden" name="_action" value="accept"><input type="hidden" name="user_id" value="<?= (int) $request['id'] ?>"><button class="btn-primary btn-sm"><?= icon('check', 'h-4 w-4') ?> Terima</button></form>
                    <form method="post" data-ajax-action><?= csrf_field() ?><input type="hidden" name="_action" value="reject"><input type="hidden" name="user_id" value="<?= (int) $request['id'] ?>"><button class="btn-ghost btn-sm text-rose-600">Tolak</button></form>
                </div>
            </div>
        <?php endforeach; ?>
        <?php if (!$incoming): ?>
            <div class="empty-state"><span class="flex h-12 w-12 items-center justify-center rounded-2xl bg-brand-100 text-brand-600"><?= icon('user-check', 'h-6 w-6') ?></span><p class="mt-3 text-sm font-bold">Tidak ada permintaan baru</p><p class="mt-1 text-xs text-muted">Permintaan pertemanan yang masuk akan muncul di sini.</p></div>
        <?php endif; ?>
    </div>
<?php elseif ($tab === 'sent'): ?>
    <div class="mt-5 space-y-3">
        <?php foreach ($sent as $request): ?>
            <div class="card flex items-center gap-3 p-4">
                <?= avatar($request, 'h-11 w-11') ?>
                <div class="min-w-0 flex-1">
                    <p class="text-sm font-bold"><?= e($request['name']) ?></p>
                    <p class="text-[11px] text-muted">@<?= e($request['username']) ?> Â· dikirim <?= e(format_datetime($request['created_at'])) ?></p>
                </div>
                <span class="badge bg-amber-100 text-amber-700">Menunggu</span>
            </div>
        <?php endforeach; ?>
        <?php if (!$sent): ?>
            <div class="empty-state"><p class="text-sm text-muted">Belum ada permintaan terkirim.</p></div>
        <?php endif; ?>
    </div>
<?php elseif ($tab === 'discover'): ?>
    <div class="mt-5">
        <form method="get" data-ajax-filter class="card flex flex-col gap-2 p-3 sm:flex-row">
            <input type="hidden" name="tab" value="discover">
            <div class="relative flex-1">
                <span class="pointer-events-none absolute left-3.5 top-1/2 -translate-y-1/2 text-muted"><?= icon('search', 'h-4 w-4') ?></span>
                <input type="search" name="q" value="<?= e($q) ?>" class="input pl-10" placeholder="Cari nama, username, atau kota...">
            </div>
            <button type="submit" class="btn-primary">Cari</button>
        </form>

        <div class="mt-4 grid gap-3 sm:grid-cols-2 lg:grid-cols-3">
            <?php foreach ($discover as $person): ?>
                <div class="card card-hover p-4">
                    <div class="flex items-start gap-3">
                        <?= avatar($person, 'h-12 w-12') ?>
                        <div class="min-w-0 flex-1">
                            <p class="truncate text-sm font-bold"><?= e($person['name']) ?></p>
                            <p class="truncate text-[11px] text-muted">@<?= e($person['username']) ?> Â· <?= e($person['city'] ?: 'Indonesia') ?></p>
                        </div>
                    </div>
                    <p class="mt-3 line-clamp-2 min-h-[32px] text-[11px] leading-relaxed text-muted"><?= e($person['bio'] ?: 'Siap cari teman nonton konser baru.') ?></p>
                    <div class="mt-3 flex items-center gap-2">
                        <?php if ($person['relation'] === 'accepted'): ?>
                            <a href="<?= e(url('user/chat.php?with=' . (int) $person['id'])) ?>" class="btn-secondary btn-sm flex-1"><?= icon('chat', 'h-4 w-4') ?> Chat</a>
                        <?php elseif ($person['relation'] === 'pending'): ?>
                            <span class="badge flex-1 justify-center bg-amber-100 py-2 text-amber-700">Menunggu</span>
                        <?php elseif ($person['relation'] === 'blocked'): ?>
                            <span class="badge flex-1 justify-center bg-rose-100 py-2 text-rose-700">Diblokir</span>
                        <?php else: ?>
                            <form method="post" data-ajax-action class="flex-1"><?= csrf_field() ?><input type="hidden" name="_action" value="request"><input type="hidden" name="user_id" value="<?= (int) $person['id'] ?>"><button class="btn-primary btn-sm w-full"><?= icon('user-plus', 'h-4 w-4') ?> Tambah teman</button></form>
                        <?php endif; ?>
                    </div>
                </div>
            <?php endforeach; ?>
        </div>
        <?php if (!$discover): ?><div class="empty-state mt-4"><p class="text-sm text-muted">Tidak ada user yang cocok dengan pencarian.</p></div><?php endif; ?>
    </div>
<?php else: ?>
    <div class="mt-5 grid gap-3 sm:grid-cols-2 lg:grid-cols-3">
        <?php foreach ($friends as $friend): ?>
            <div class="card card-hover p-4">
                <div class="flex items-start gap-3">
                    <?= avatar($friend, 'h-12 w-12') ?>
                    <div class="min-w-0 flex-1">
                        <p class="truncate text-sm font-bold"><?= e($friend['name']) ?></p>
                        <p class="truncate text-[11px] text-muted">@<?= e($friend['username']) ?> Â· <?= e($friend['city'] ?: 'Indonesia') ?></p>
                        <p class="mt-1 text-[10px] text-brand-600"><?= (int) $friend['ticket_count'] ?> tiket aktif</p>
                    </div>
                </div>
                <p class="mt-3 line-clamp-2 min-h-[32px] text-[11px] leading-relaxed text-muted"><?= e($friend['bio'] ?: 'Teman nonton kamu di Concert Buddy.') ?></p>
                <div class="mt-3 flex gap-1.5">
                    <a href="<?= e(url('user/chat.php?with=' . (int) $friend['id'])) ?>" class="btn-primary btn-sm flex-1"><?= icon('chat', 'h-4 w-4') ?> Chat</a>
                    <form method="post" data-ajax-action><?= csrf_field() ?><input type="hidden" name="_action" value="remove"><input type="hidden" name="user_id" value="<?= (int) $friend['id'] ?>"><button class="btn-ghost btn-sm text-rose-600" data-confirm="Hapus pertemanan dengan <?= e($friend['name']) ?>?"><?= icon('trash', 'h-4 w-4') ?></button></form>
                </div>
            </div>
        <?php endforeach; ?>
    </div>
    <?php if (!$friends): ?>
        <div class="empty-state mt-5">
            <span class="flex h-14 w-14 items-center justify-center rounded-2xl bg-brand-100 text-brand-600"><?= icon('users', 'h-7 w-7') ?></span>
            <h3 class="mt-4 text-base font-bold">Belum punya teman</h3>
            <p class="mt-1 max-w-sm text-sm text-muted">Temukan penggemar konser lain dan mulai percakapan.</p>
            <a href="<?= e(url('user/friends.php?tab=discover')) ?>" class="btn-primary btn-sm mt-4">Cari teman</a>
        </div>
    <?php endif; ?>
<?php endif; ?>
<?php require APP_ROOT . '/includes/layouts/user_footer.php'; ?>
