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
<div class="flex min-w-0 items-center gap-1.5 text-[11px] text-muted sm:text-xs">
    <a href="<?= e(url('user/communities.php')) ?>" class="shrink-0 hover:text-brand-700">Komunitas</a>
    <?= icon('chevron-right', 'h-3 w-3 shrink-0') ?>
    <span class="truncate text-ink"><?= e($community['name']) ?></span>
</div>

<section class="mt-3 overflow-hidden rounded-3xl bg-brand-deep text-white shadow-lift">
    <div class="relative h-28 sm:h-56">
        <?php if ($cover): ?>
            <img src="<?= e($cover) ?>" alt="Cover <?= e($community['name']) ?>" class="h-full w-full object-cover">
            <div class="absolute inset-0 bg-gradient-to-t from-brand-deep via-brand-deep/15 to-transparent"></div>
        <?php else: ?>
            <div class="absolute inset-0 bg-grid opacity-30"></div>
            <div class="absolute -right-10 -top-10 h-52 w-52 rounded-full bg-pink/25 blur-3xl"></div>
            <div class="absolute bottom-3 right-4 flex h-10 w-10 items-center justify-center rounded-2xl bg-white/10 text-white ring-1 ring-white/15 sm:bottom-4 sm:left-6 sm:right-auto sm:h-12 sm:w-12"><?= icon('globe', 'h-5 w-5 sm:h-6 sm:w-6') ?></div>
        <?php endif; ?>
    </div>
    <div class="relative flex flex-col gap-4 p-4 sm:flex-row sm:items-end sm:justify-between sm:gap-5 sm:p-8">
        <div class="min-w-0 max-w-2xl">
            <span class="inline-flex items-center gap-1.5 rounded-full bg-white/10 px-2.5 py-1 text-[10px] font-bold uppercase tracking-[0.16em] text-white/70 ring-1 ring-white/15"><?= icon('globe', 'h-3.5 w-3.5') ?> Komunitas</span>
            <h1 class="mt-2 text-xl font-bold leading-tight sm:mt-3 sm:text-3xl"><?= e($community['name']) ?></h1>
            <p class="mt-1.5 text-[13px] leading-relaxed text-white/65 sm:mt-2 sm:text-sm"><?= e($community['description'] ?: 'Komunitas penggemar konser Concert Buddy.') ?></p>
            <div class="mt-3 flex flex-wrap items-center gap-x-3 gap-y-1.5 text-[11px] text-white/60 sm:mt-4">
                <span class="flex shrink-0 items-center gap-1"><?= icon('users', 'h-3.5 w-3.5') ?> <?= number_format((int) $community['member_count'], 0, ',', '.') ?> anggota</span>
                <span class="flex min-w-0 items-center gap-1"><?= icon('map-pin', 'h-3.5 w-3.5 shrink-0') ?> <span class="truncate"><?= e($community['city'] ?: 'Nasional') ?></span></span>
                <span class="flex min-w-0 items-center gap-1"><?= icon('user', 'h-3.5 w-3.5 shrink-0') ?> <span class="truncate">Owner <?= e($community['owner_name'] ?: '-') ?></span></span>
            </div>
        </div>
        <div class="grid grid-cols-2 gap-2 sm:flex sm:flex-wrap">
            <?php if (!$isMember): ?>
                <form method="post" data-ajax-action class="col-span-2 sm:col-auto"><?= csrf_field() ?><input type="hidden" name="_action" value="join"><button class="btn w-full bg-white text-brand-800 hover:bg-brand-50 sm:w-auto"><?= icon('plus', 'h-4 w-4') ?> Gabung komunitas</button></form>
            <?php else: ?>
                <span class="badge col-span-2 justify-center bg-emerald-500/20 px-3 py-2 text-emerald-100 ring-1 ring-emerald-400/30 sm:col-auto"><?= icon('check', 'h-3.5 w-3.5') ?> <?= e(ucfirst((string) $membership)) ?></span>
                <?php if ($membership !== 'owner'): ?>
                    <form method="post" data-ajax-action><?= csrf_field() ?><input type="hidden" name="_action" value="leave"><button class="btn w-full border border-white/25 bg-white/10 text-white hover:bg-white/20 sm:w-auto" data-confirm="Keluar dari komunitas ini?">Keluar</button></form>
                <?php endif; ?>
            <?php endif; ?>
            <?php if ($community['event_slug']): ?>
                <a href="<?= e(url('user/event.php?slug=' . urlencode($community['event_slug']))) ?>" class="btn w-full border border-white/25 bg-white/10 text-white hover:bg-white/20 <?= (!$isMember || $membership === 'owner') ? 'col-span-2 sm:col-auto' : '' ?> sm:w-auto"><?= icon('calendar', 'h-4 w-4') ?> Event</a>
            <?php endif; ?>
        </div>
    </div>
</section>

<div class="sticky top-16 z-20 -mx-4 mt-4 border-y border-line/70 bg-[#F7F4FB]/90 px-4 py-2 backdrop-blur sm:-mx-6 lg:hidden">
    <div class="grid grid-cols-2 gap-1 rounded-2xl bg-white p-1 shadow-soft ring-1 ring-line" role="tablist" aria-label="Bagian komunitas">
        <button type="button" id="community-tab-diskusi" data-community-tab="diskusi" role="tab" aria-controls="messages" aria-selected="true" class="flex min-h-[40px] items-center justify-center gap-1.5 rounded-xl bg-brand-gradient px-3 text-xs font-bold text-white shadow-soft transition">
            <?= icon('message', 'h-4 w-4') ?> Diskusi <span class="text-[10px] font-semibold opacity-75"><?= count($messages) ?></span>
        </button>
        <button type="button" id="community-tab-info" data-community-tab="info" role="tab" aria-controls="community-info" aria-selected="false" class="flex min-h-[40px] items-center justify-center gap-1.5 rounded-xl px-3 text-xs font-bold text-muted transition hover:bg-brand-50">
            <?= icon('users', 'h-4 w-4') ?> Info <span class="text-[10px] font-semibold opacity-75"><?= count($members) ?></span>
        </button>
    </div>
</div>

<div class="mt-4 grid grid-cols-1 gap-4 lg:grid-cols-[1.5fr_1fr] lg:items-start lg:gap-5">
    <div id="messages" data-community-panel="diskusi" role="tabpanel" aria-labelledby="community-tab-diskusi" class="card flex min-w-0 flex-col overflow-hidden">
        <div class="flex items-center justify-between gap-2 border-b border-line/70 bg-brand-50/50 px-3.5 py-2.5 sm:px-4 sm:py-3">
            <div class="flex min-w-0 items-center gap-2"><span class="flex h-8 w-8 shrink-0 items-center justify-center rounded-xl bg-brand-100 text-brand-700"><?= icon('message', 'h-4 w-4') ?></span><h2 class="truncate text-sm font-bold">Diskusi komunitas</h2></div>
            <span class="shrink-0 text-[10px] font-semibold text-muted"><?= count($messages) ?> pesan</span>
        </div>

        <div id="chat-box" class="<?= $messages ? 'h-[52dvh] min-h-[320px]' : 'min-h-[200px]' ?> max-h-[560px] overflow-y-auto overscroll-contain p-3 sm:h-auto sm:min-h-[320px] sm:max-h-[520px] sm:p-4" role="log" aria-label="Pesan komunitas">
            <?php if (!$messages): ?>
                <div class="flex min-h-[176px] flex-col items-center justify-center px-6 text-center">
                    <span class="flex h-12 w-12 items-center justify-center rounded-2xl bg-brand-50 text-brand-400"><?= icon('message', 'h-6 w-6') ?></span>
                    <p class="mt-3 text-sm font-semibold text-ink">Belum ada pesan</p>
                    <p class="mt-1 text-[11px] text-muted">Mulai diskusi pertama dengan anggota komunitas.</p>
                </div>
            <?php endif; ?>
            <?php $lastDate = null; $prevUserId = null; $prevTime = 0; ?>
            <?php foreach ($messages as $message): ?>
                <?php
                $messageTime = strtotime($message['created_at']);
                $date = date('Y-m-d', $messageTime);
                $newDay = $date !== $lastDate;
                if ($newDay) {
                    $lastDate = $date;
                    $prevUserId = null;
                }
                $grouped = !$newDay && $prevUserId === (int) $message['user_id'] && ($messageTime - $prevTime) < 300;
                $prevUserId = (int) $message['user_id'];
                $prevTime = $messageTime;
                ?>
                <?php if ($newDay): ?>
                    <div class="my-3 flex items-center gap-3 first:mt-0"><span class="h-px flex-1 bg-line"></span><span class="shrink-0 text-[10px] font-semibold text-muted"><?= e(format_date($message['created_at'])) ?></span><span class="h-px flex-1 bg-line"></span></div>
                <?php endif; ?>
                <?php $mine = (int) $message['user_id'] === $userId; ?>
                <div class="flex items-start gap-2 <?= $mine ? 'flex-row-reverse' : '' ?> <?= $grouped ? 'mt-1' : 'mt-3' ?>">
                    <?php if (!$grouped): ?>
                        <?= avatar($message, 'h-8 w-8 shrink-0') ?>
                    <?php else: ?>
                        <span class="h-8 w-8 shrink-0" aria-hidden="true"></span>
                    <?php endif; ?>
                    <div class="min-w-0 max-w-[85%] sm:max-w-[78%]">
                        <?php if (!$grouped): ?>
                            <div class="flex items-center gap-2 <?= $mine ? 'justify-end' : '' ?>">
                                <span class="truncate text-[10px] font-bold text-ink"><?= e($mine ? 'Kamu' : $message['name']) ?></span>
                                <span class="shrink-0 text-[9px] text-muted"><?= e(date('H:i', $messageTime)) ?></span>
                            </div>
                        <?php endif; ?>
                        <div class="whitespace-pre-line break-words rounded-2xl px-3.5 py-2.5 text-xs leading-relaxed <?= $grouped ? 'mt-0.5' : 'mt-1' ?> <?= $mine ? 'rounded-tr-sm bg-brand-gradient text-white' : 'rounded-tl-sm bg-brand-50 text-ink' ?>" title="<?= e(date('H:i', $messageTime)) ?>"><?= e($message['message']) ?></div>
                    </div>
                </div>
            <?php endforeach; ?>
        </div>

        <?php if ($isMember): ?>
            <form method="post" data-ajax-action class="sticky bottom-0 border-t border-line/70 bg-white/95 p-2.5 backdrop-blur sm:p-3">
                <?= csrf_field() ?>
                <input type="hidden" name="_action" value="message">
                <div class="flex items-end gap-2">
                    <textarea name="message" rows="1" maxlength="1000" class="input min-h-[44px] flex-1 resize-none text-base leading-snug sm:text-sm" placeholder="Tulis pesan..." enterkeyhint="send" required data-auto-grow></textarea>
                    <button type="submit" class="btn-primary h-11 min-h-[44px] w-11 shrink-0 px-0 sm:w-auto sm:px-4" aria-label="Kirim pesan"><?= icon('send', 'h-4 w-4') ?><span class="hidden sm:inline">Kirim</span></button>
                </div>
            </form>
        <?php else: ?>
            <div class="border-t border-line/70 bg-brand-50/50 p-3 text-center">
                <p class="text-[11px] text-muted">Gabung komunitas untuk ikut berdiskusi.</p>
                <form method="post" data-ajax-action class="mt-2"><?= csrf_field() ?><input type="hidden" name="_action" value="join"><button type="submit" class="btn-primary btn-sm w-full sm:w-auto"><?= icon('plus', 'h-4 w-4') ?> Gabung komunitas</button></form>
            </div>
        <?php endif; ?>
    </div>

    <aside id="community-info" data-community-panel="info" role="tabpanel" aria-labelledby="community-tab-info" class="min-w-0 space-y-4 lg:block">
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
                    <img src="<?= e($cover) ?>" alt="Cover <?= e($community['name']) ?>" class="mt-3 h-32 w-full rounded-xl object-cover ring-1 ring-line">
                <?php else: ?>
                    <div class="mt-3 flex h-32 items-center justify-center rounded-xl bg-brand-50 text-brand-400 ring-1 ring-line"><?= icon('image', 'h-7 w-7') ?></div>
                <?php endif; ?>
                <form method="post" enctype="multipart/form-data" class="mt-3 min-w-0 space-y-2">
                    <?= csrf_field() ?>
                    <input type="hidden" name="_action" value="update_cover">
                    <input type="file" name="cover" accept="image/jpeg,image/png,image/webp" class="input w-full min-w-0 text-xs file:mr-3 file:rounded-lg file:border-0 file:bg-brand-100 file:px-3 file:py-1.5 file:text-xs file:font-bold file:text-brand-700" required>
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
            <div class="mt-3 grid grid-cols-1 gap-2 sm:grid-cols-2 lg:grid-cols-1">
                <?php foreach ($members as $member): ?>
                    <div class="flex items-center gap-2.5 rounded-xl border border-line/60 p-2">
                        <?= avatar($member, 'h-9 w-9') ?>
                        <div class="min-w-0 flex-1">
                            <p class="truncate text-xs font-semibold"><?= e($member['name']) ?><?= (int) $member['user_id'] === $userId ? ' (kamu)' : '' ?></p>
                            <p class="truncate text-[10px] text-muted">@<?= e($member['username']) ?> · <?= e(ucfirst($member['member_role'])) ?></p>
                        </div>
                        <?php if ((int) $member['user_id'] !== $userId): ?>
                            <a href="<?= e(url('user/chat.php?with=' . (int) $member['user_id'])) ?>" class="inline-flex h-9 w-9 shrink-0 items-center justify-center rounded-lg bg-brand-50 text-brand-700 transition hover:bg-brand-100" aria-label="Chat dengan <?= e($member['name']) ?>"><?= icon('chat', 'h-4 w-4') ?></a>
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

<script>
(function () {
    var tabs = Array.prototype.slice.call(document.querySelectorAll('[data-community-tab]'));
    var panels = Array.prototype.slice.call(document.querySelectorAll('[data-community-panel]'));
    if (!tabs.length || !panels.length) return;

    var current = 'diskusi';
    var mobile = window.matchMedia('(max-width: 1023px)');
    var activeClasses = ['bg-brand-gradient', 'text-white', 'shadow-soft'];
    var idleClasses = ['text-muted', 'hover:bg-brand-50'];

    var render = function () {
        tabs.forEach(function (tab) {
            var on = tab.getAttribute('data-community-tab') === current;
            tab.setAttribute('aria-selected', on ? 'true' : 'false');
            activeClasses.forEach(function (name) { tab.classList.toggle(name, on); });
            idleClasses.forEach(function (name) { tab.classList.toggle(name, !on); });
        });

        panels.forEach(function (panel) {
            var show = !mobile.matches || panel.getAttribute('data-community-panel') === current;
            panel.classList.toggle('hidden', !show);
        });
    };

    tabs.forEach(function (tab) {
        tab.addEventListener('click', function () {
            current = tab.getAttribute('data-community-tab') || 'diskusi';
            render();
        });
    });

    if (mobile.addEventListener) {
        mobile.addEventListener('change', render);
    } else if (mobile.addListener) {
        mobile.addListener(render);
    }

    render();

    var chatBox = document.getElementById('chat-box');
    if (chatBox) chatBox.scrollTop = chatBox.scrollHeight;
})();
</script>
<?php require APP_ROOT . '/includes/layouts/user_footer.php'; ?>
