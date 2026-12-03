<?php

require_once dirname(__DIR__) . '/config/config.php';
require_login();

$user = current_user();
$userId = (int) $user['id'];
$slug = trim((string) ($_GET['slug'] ?? ''));

$stmt = db()->prepare(
    'SELECT c.*, u.name AS owner_name, e.title AS event_title, e.slug AS event_slug, e.start_at
     FROM communities c
     LEFT JOIN users u ON u.id = c.created_by
     LEFT JOIN events e ON e.id = c.event_id
     WHERE c.slug = ? LIMIT 1'
);
$stmt->execute([$slug]);
$community = $stmt->fetch();

if (!$community) {
    abort(404, 'Komunitas tidak ditemukan.');
}

$communityId = (int) $community['id'];

$stmt = db()->prepare('SELECT member_role FROM community_members WHERE community_id = ? AND user_id = ?');
$stmt->execute([$communityId, $userId]);
$membership = $stmt->fetchColumn();
$isMember = $membership !== false;

if (is_post()) {
    csrf_verify();
    $action = (string) ($_POST['_action'] ?? '');

    if ($action === 'join') {
        if (!$isMember) {
            $pdo = db();
            $pdo->beginTransaction();
            try {
                $pdo->prepare('INSERT INTO community_members (community_id, user_id, member_role, joined_at) VALUES (?, ?, "member", NOW())')->execute([$communityId, $userId]);
                $pdo->prepare('UPDATE communities SET member_count = member_count + 1 WHERE id = ?')->execute([$communityId]);
                $pdo->commit();
                flash_success('Bergabung dengan ' . $community['name'] . '.');
            } catch (Throwable $e) {
                $pdo->rollBack();
                flash_error('Gagal bergabung: ' . $e->getMessage());
            }
        }
        redirect('user/community.php?slug=' . urlencode($slug));
    }

    if ($action === 'leave') {
        if ($membership === 'owner') {
            flash_error('Owner tidak dapat keluar dari komunitas.');
        } elseif ($isMember) {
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
        redirect('user/community.php?slug=' . urlencode($slug));
    }

    if ($action === 'message') {
        if (!$isMember) {
            flash_error('Gabung komunitas dulu untuk mengirim pesan.');
        } else {
            $message = trim((string) ($_POST['message'] ?? ''));

            if ($message === '') {
                flash_error('Pesan tidak boleh kosong.');
            } elseif (mb_strlen($message) > 1000) {
                flash_error('Pesan maksimal 1000 karakter.');
            } else {
                db()->prepare('INSERT INTO community_messages (community_id, user_id, message, created_at) VALUES (?, ?, ?, NOW())')
                    ->execute([$communityId, $userId, $message]);
            }
        }
        redirect('user/community.php?slug=' . urlencode($slug) . '#messages');
    }

    if ($action === 'update_cover') {
        if ($membership !== 'owner') {
            flash_error('Hanya owner yang dapat mengganti cover komunitas.');
        } else {
            $newCover = null;
            try {
                $newCover = upload_file('cover', 'communities');

                if (!$newCover) {
                    flash_error('Pilih gambar cover terlebih dahulu.');
                } else {
                    db()->prepare('UPDATE communities SET cover = ? WHERE id = ?')->execute([$newCover, $communityId]);
                    delete_upload($community['cover']);
                    log_activity('communities', 'update', 'Mengganti cover komunitas #' . $communityId, 'community', $communityId);
                    flash_success('Cover komunitas berhasil diperbarui.');
                }
            } catch (Throwable $e) {
                delete_upload($newCover);
                flash_error('Gagal mengunggah cover: ' . $e->getMessage());
            }
        }
        redirect('user/community.php?slug=' . urlencode($slug));
    }

    if ($action === 'remove_cover') {
        if ($membership !== 'owner') {
            flash_error('Hanya owner yang dapat menghapus cover komunitas.');
        } else {
            db()->prepare('UPDATE communities SET cover = NULL WHERE id = ?')->execute([$communityId]);
            delete_upload($community['cover']);
            log_activity('communities', 'update', 'Menghapus cover komunitas #' . $communityId, 'community', $communityId);
            flash_success('Cover komunitas dihapus.');
        }
        redirect('user/community.php?slug=' . urlencode($slug));
    }
}

$stmt = db()->prepare(
    'SELECT cm.*, u.name, u.username, u.avatar, u.city
     FROM community_members cm JOIN users u ON u.id = cm.user_id
     WHERE cm.community_id = ? ORDER BY FIELD(cm.member_role, "owner","moderator","member"), cm.joined_at ASC LIMIT 30'
);
$stmt->execute([$communityId]);
$members = $stmt->fetchAll();

$stmt = db()->prepare(
    'SELECT msg.*, u.name, u.username, u.avatar
     FROM community_messages msg JOIN users u ON u.id = msg.user_id
     WHERE msg.community_id = ? ORDER BY msg.created_at ASC LIMIT 200'
);
$stmt->execute([$communityId]);
$messages = $stmt->fetchAll();

$pageTitle = $community['name'];
$active = 'communities';
$cover = media($community['cover']);
require APP_ROOT . '/includes/layouts/user_header.php';
?>
<div class="flex items-center gap-2 text-xs text-muted">
    <a href="<?= e(url('user/communities.php')) ?>" class="hover:text-brand-700">Komunitas</a>
    <?= icon('chevron-right', 'h-3 w-3') ?>
    <span class="truncate text-ink"><?= e($community['name']) ?></span>
</div>

<section class="mt-4 overflow-hidden rounded-3xl bg-brand-deep text-white shadow-lift">
    <div class="relative h-40 sm:h-56">
        <?php if ($cover): ?>
            <img src="<?= e($cover) ?>" alt="Cover <?= e($community['name']) ?>" class="h-full w-full object-cover">
            <div class="absolute inset-0 bg-gradient-to-t from-brand-deep via-brand-deep/15 to-transparent"></div>
        <?php else: ?>
            <div class="absolute inset-0 bg-grid opacity-30"></div>
            <div class="absolute -right-10 -top-10 h-52 w-52 rounded-full bg-pink/25 blur-3xl"></div>
            <div class="absolute bottom-4 left-6 flex h-12 w-12 items-center justify-center rounded-2xl bg-white/10 text-white ring-1 ring-white/15"><?= icon('globe', 'h-6 w-6') ?></div>
        <?php endif; ?>
    </div>
    <div class="relative flex flex-col gap-5 p-6 sm:flex-row sm:items-end sm:justify-between sm:p-8">
        <div class="max-w-2xl">
            <span class="inline-flex items-center gap-1.5 rounded-full bg-white/10 px-3 py-1 text-[10px] font-bold uppercase tracking-[0.16em] text-white/70 ring-1 ring-white/15"><?= icon('globe', 'h-3.5 w-3.5') ?> Komunitas</span>
            <h1 class="mt-3 text-2xl font-bold leading-tight sm:text-3xl"><?= e($community['name']) ?></h1>
            <p class="mt-2 text-sm leading-relaxed text-white/65"><?= e($community['description'] ?: 'Komunitas penggemar konser Concert Buddy.') ?></p>
            <div class="mt-4 flex flex-wrap items-center gap-3 text-[11px] text-white/60">
                <span class="flex items-center gap-1"><?= icon('users', 'h-3.5 w-3.5') ?> <?= number_format((int) $community['member_count'], 0, ',', '.') ?> anggota</span>
                <span class="flex items-center gap-1"><?= icon('map-pin', 'h-3.5 w-3.5') ?> <?= e($community['city'] ?: 'Nasional') ?></span>
                <span class="flex items-center gap-1"><?= icon('user', 'h-3.5 w-3.5') ?> Owner <?= e($community['owner_name'] ?: '-') ?></span>
            </div>
        </div>
        <div class="flex flex-wrap gap-2">
            <?php if (!$isMember): ?>
                <form method="post" data-ajax-action><?= csrf_field() ?><input type="hidden" name="_action" value="join"><button class="btn bg-white text-brand-800 hover:bg-brand-50"><?= icon('plus', 'h-4 w-4') ?> Gabung komunitas</button></form>
            <?php else: ?>
                <span class="badge bg-emerald-500/20 px-3 py-2 text-emerald-100 ring-1 ring-emerald-400/30"><?= icon('check', 'h-3.5 w-3.5') ?> <?= e(ucfirst((string) $membership)) ?></span>
                <?php if ($membership !== 'owner'): ?>
                    <form method="post" data-ajax-action><?= csrf_field() ?><input type="hidden" name="_action" value="leave"><button class="btn border border-white/25 bg-white/10 text-white hover:bg-white/20" data-confirm="Keluar dari komunitas ini?">Keluar</button></form>
                <?php endif; ?>
            <?php endif; ?>
            <?php if ($community['event_slug']): ?>
                <a href="<?= e(url('user/event.php?slug=' . urlencode($community['event_slug']))) ?>" class="btn border border-white/25 bg-white/10 text-white hover:bg-white/20"><?= icon('calendar', 'h-4 w-4') ?> Event</a>
            <?php endif; ?>
        </div>
    </div>
</section>

<div class="mt-5 grid grid-cols-1 gap-5 lg:grid-cols-[1.5fr_1fr] lg:items-start">
    <div id="messages" class="card overflow-hidden">
        <div class="flex items-center justify-between border-b border-line/70 bg-brand-50/50 px-4 py-3">
            <div class="flex items-center gap-2"><span class="flex h-8 w-8 items-center justify-center rounded-xl bg-brand-100 text-brand-700"><?= icon('message', 'h-4 w-4') ?></span><h2 class="text-sm font-bold">Diskusi komunitas</h2></div>
            <span class="text-[10px] font-semibold text-muted"><?= count($messages) ?> pesan</span>
        </div>

        <div id="chat-box" class="max-h-[520px] space-y-4 overflow-y-auto p-4">
            <?php if (!$messages): ?>
                <div class="py-10 text-center text-sm text-muted">Belum ada pesan. Mulai diskusi pertama!</div>
            <?php endif; ?>
            <?php $lastDate = null; ?>
            <?php foreach ($messages as $message): ?>
                <?php
                $date = date('Y-m-d', strtotime($message['created_at']));
                if ($date !== $lastDate):
                    $lastDate = $date;
                ?>
                    <div class="flex items-center gap-3"><span class="h-px flex-1 bg-line"></span><span class="text-[10px] font-semibold text-muted"><?= e(format_date($message['created_at'])) ?></span><span class="h-px flex-1 bg-line"></span></div>
                <?php endif; ?>
                <?php $mine = (int) $message['user_id'] === $userId; ?>
                <div class="flex items-start gap-2.5 <?= $mine ? 'flex-row-reverse' : '' ?>">
                    <?= avatar($message, 'h-8 w-8 shrink-0') ?>
                    <div class="max-w-[80%]">
                        <div class="flex items-center gap-2 <?= $mine ? 'justify-end' : '' ?>">
                            <span class="text-[10px] font-bold text-ink"><?= e($mine ? 'Kamu' : $message['name']) ?></span>
                            <span class="text-[9px] text-muted"><?= e(date('H:i', strtotime($message['created_at']))) ?></span>
                        </div>
                        <div class="mt-1 whitespace-pre-line rounded-2xl px-3.5 py-2.5 text-xs leading-relaxed <?= $mine ? 'rounded-tr-sm bg-brand-gradient text-white' : 'rounded-tl-sm bg-brand-50 text-ink' ?>"><?= e($message['message']) ?></div>
                    </div>
                </div>
            <?php endforeach; ?>
        </div>

        <?php if ($isMember): ?>
            <form method="post" data-ajax-action class="border-t border-line/70 p-3">
                <?= csrf_field() ?>
                <input type="hidden" name="_action" value="message">
                <div class="flex items-end gap-2">
                    <textarea name="message" rows="1" maxlength="1000" class="input min-h-[44px] resize-none" placeholder="Tulis pesan untuk komunitas..." required data-auto-grow></textarea>
                    <button type="submit" class="btn-primary shrink-0"><?= icon('send', 'h-4 w-4') ?> Kirim</button>
                </div>
            </form>
        <?php else: ?>
            <form method="post" data-ajax-action class="border-t border-line/70 bg-brand-50/50 p-4 text-center text-xs text-muted">
                <?= csrf_field() ?>
                <input type="hidden" name="_action" value="join">
                <button type="submit" class="link">Gabung komunitas</button> untuk ikut berdiskusi.
            </form>
        <?php endif; ?>
    </div>

    <aside class="space-y-4">
        <?php if ($community['event_title']): ?>
            <a href="<?= e(url('user/event.php?slug=' . urlencode($community['event_slug']))) ?>" class="card card-hover block overflow-hidden">
                <div class="bg-brand-deep p-4 text-white">
                    <p class="text-[10px] font-bold uppercase tracking-[0.16em] text-brand-200">Event terkait</p>
                    <p class="mt-1 text-sm font-bold"><?= e($community['event_title']) ?></p>
                    <p class="mt-1 text-[11px] text-white/60"><?= e(format_datetime($community['start_at'])) ?></p>
                </div>
                <div class="flex items-center justify-between p-3 text-xs font-bold text-brand-700"><span>Lihat tiket</span><?= icon('arrow-right', 'h-4 w-4') ?></div>
            </a>
        <?php endif; ?>

        <?php if ($membership === 'owner'): ?>
            <div class="card card-pad">
                <div class="flex items-center justify-between">
                    <h2 class="text-sm font-bold">Cover komunitas</h2>
                    <span class="text-[10px] font-semibold text-muted">Owner</span>
                </div>
                <?php if ($cover): ?>
                    <img src="<?= e($cover) ?>" alt="Cover <?= e($community['name']) ?>" class="mt-3 h-28 w-full rounded-xl object-cover ring-1 ring-line">
                <?php else: ?>
                    <div class="mt-3 flex h-28 items-center justify-center rounded-xl bg-brand-50 text-brand-400 ring-1 ring-line"><?= icon('image', 'h-7 w-7') ?></div>
                <?php endif; ?>
                <form method="post" enctype="multipart/form-data" class="mt-3 space-y-2">
                    <?= csrf_field() ?>
                    <input type="hidden" name="_action" value="update_cover">
                    <input type="file" name="cover" accept="image/jpeg,image/png,image/webp" class="input file:mr-3 file:rounded-lg file:border-0 file:bg-brand-100 file:px-3 file:py-1.5 file:text-xs file:font-bold file:text-brand-700" required>
                    <p class="hint">JPG, PNG, atau WebP. Maksimal 2 MB.</p>
                    <button type="submit" class="btn-primary btn-sm w-full"><?= icon('save', 'h-4 w-4') ?> Simpan cover</button>
                </form>
                <?php if ($cover): ?>
                    <form method="post" class="mt-2">
                        <?= csrf_field() ?>
                        <input type="hidden" name="_action" value="remove_cover">
                        <button type="submit" class="btn-ghost btn-sm w-full text-rose-600" data-confirm="Hapus cover komunitas ini?"><?= icon('trash', 'h-4 w-4') ?> Hapus cover</button>
                    </form>
                <?php endif; ?>
            </div>
        <?php endif; ?>

        <div class="card card-pad">
            <div class="flex items-center justify-between"><h2 class="text-sm font-bold">Anggota</h2><span class="text-[10px] text-muted"><?= count($members) ?> terbaru</span></div>
            <div class="mt-3 space-y-2">
                <?php foreach ($members as $member): ?>
                    <div class="flex items-center gap-2.5">
                        <?= avatar($member, 'h-9 w-9') ?>
                        <div class="min-w-0 flex-1">
                            <p class="truncate text-xs font-semibold"><?= e($member['name']) ?><?= (int) $member['user_id'] === $userId ? ' (kamu)' : '' ?></p>
                            <p class="truncate text-[10px] text-muted">@<?= e($member['username']) ?> · <?= e(ucfirst($member['member_role'])) ?></p>
                        </div>
                        <?php if ((int) $member['user_id'] !== $userId): ?>
                            <a href="<?= e(url('user/chat.php?with=' . (int) $member['user_id'])) ?>" class="rounded-lg p-1.5 text-brand-600 hover:bg-brand-50" aria-label="Chat"><?= icon('chat', 'h-4 w-4') ?></a>
                        <?php endif; ?>
                    </div>
                <?php endforeach; ?>
            </div>
        </div>

        <div class="card card-pad bg-brand-50/60">
            <p class="flex items-center gap-2 text-xs font-bold text-brand-900"><?= icon('info', 'h-4 w-4') ?> Etika komunitas</p>
            <ul class="mt-2 space-y-1 text-[11px] leading-relaxed text-brand-800/75">
                <li>• Hormati sesama penggemar dan panitia.</li>
                <li>• Dilarang jual beli tiket di luar platform.</li>
                <li>• Jangan bagikan data pribadi atau QR tiket.</li>
            </ul>
        </div>
    </aside>
</div>
<?php require APP_ROOT . '/includes/layouts/user_footer.php'; ?>
