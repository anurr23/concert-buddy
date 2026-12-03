<?php

require_once dirname(__DIR__) . '/config/config.php';
require_login();

$user = current_user();
$userId = (int) $user['id'];
$withId = (int) ($_GET['with'] ?? 0);
$friendIds = friend_ids($userId);

if ($withId > 0 && !in_array($withId, $friendIds, true)) {
    flash_error('Kamu hanya dapat mengobrol dengan teman yang sudah terhubung.');
    redirect('user/chat.php');
}

if (is_post()) {
    csrf_verify();
    $action = (string) ($_POST['_action'] ?? '');
    $receiverId = (int) ($_POST['receiver_id'] ?? 0);
    $message = trim((string) ($_POST['message'] ?? ''));

    if ($action === 'send' && in_array($receiverId, $friendIds, true)) {
        if ($message === '') {
            flash_error('Pesan tidak boleh kosong.');
        } elseif (mb_strlen($message) > 2000) {
            flash_error('Pesan maksimal 2000 karakter.');
        } else {
            $ticketId = null;
            if (preg_match('/ticket\.php\?code=([A-Za-z0-9\-]+)/', $message, $matches)) {
                $stmt = db()->prepare('SELECT t.id FROM tickets t JOIN orders o ON o.id = t.order_id WHERE t.ticket_code = ? AND o.user_id = ? LIMIT 1');
                $stmt->execute([$matches[1], $userId]);
                $ticketId = $stmt->fetchColumn() ?: null;
            }

            db()->prepare('INSERT INTO messages (sender_id, receiver_id, message, ticket_id, is_read, created_at) VALUES (?, ?, ?, ?, 0, NOW())')
                ->execute([$userId, $receiverId, $message, $ticketId]);

            $stmt = db()->prepare('SELECT name FROM users WHERE id = ?');
            $stmt->execute([$userId]);
            notify($receiverId, 'Pesan baru', $stmt->fetchColumn() . ' mengirim pesan kepada kamu.', 'chat', 'user/chat.php?with=' . $userId);
        }
    }

    if ($action === 'read') {
        db()->prepare('UPDATE messages SET is_read = 1 WHERE sender_id = ? AND receiver_id = ?')->execute([$receiverId, $userId]);
    }

    redirect('user/chat.php?with=' . $receiverId);
}

if ($withId > 0) {
    db()->prepare('UPDATE messages SET is_read = 1 WHERE sender_id = ? AND receiver_id = ? AND is_read = 0')->execute([$withId, $userId]);
}

$stmt = db()->prepare(
    "SELECT u.id, u.name, u.username, u.avatar, u.city, u.last_login_at,
            (SELECT m.message FROM messages m WHERE (m.sender_id = ? AND m.receiver_id = u.id) OR (m.sender_id = u.id AND m.receiver_id = ?) ORDER BY m.id DESC LIMIT 1) AS last_message,
            (SELECT m.created_at FROM messages m WHERE (m.sender_id = ? AND m.receiver_id = u.id) OR (m.sender_id = u.id AND m.receiver_id = ?) ORDER BY m.id DESC LIMIT 1) AS last_at,
            (SELECT COUNT(*) FROM messages m WHERE m.sender_id = u.id AND m.receiver_id = ? AND m.is_read = 0) AS unread
     FROM users u WHERE u.id IN (" . (count($friendIds) ? implode(',', array_map('intval', $friendIds)) : '0') . ")
     ORDER BY last_at DESC, u.name"
);
$stmt->execute([$userId, $userId, $userId, $userId, $userId]);
$conversations = $stmt->fetchAll();

$activeFriend = null;
$messages = [];

if ($withId > 0) {
    $stmt = db()->prepare('SELECT id, name, username, avatar, city, bio, last_login_at FROM users WHERE id = ?');
    $stmt->execute([$withId]);
    $activeFriend = $stmt->fetch();

    if (!$activeFriend) {
        abort(404, 'Teman tidak ditemukan.');
    }

    $stmt = db()->prepare(
        'SELECT m.*, u.name, u.username, u.avatar
         FROM messages m JOIN users u ON u.id = m.sender_id
         WHERE (m.sender_id = ? AND m.receiver_id = ?) OR (m.sender_id = ? AND m.receiver_id = ?)
         ORDER BY m.created_at ASC LIMIT 300'
    );
    $stmt->execute([$userId, $withId, $withId, $userId]);
    $messages = $stmt->fetchAll();
}

$pageTitle = 'Chat';
$active = 'chat';
require APP_ROOT . '/includes/layouts/user_header.php';
?>
<div class="flex flex-col gap-3 sm:flex-row sm:items-end sm:justify-between">
    <div>
        <p class="section-eyebrow">Ngobrol</p>
        <h1 class="mt-1 text-2xl font-bold tracking-tight sm:text-3xl">Chat concert buddy</h1>
        <p class="mt-1 text-sm text-muted">Atur rencana nonton, bagi tiket, dan janjian meetup.</p>
    </div>
    <a href="<?= e(url('user/friends.php?tab=discover')) ?>" class="btn-outline btn-sm self-start"><?= icon('user-plus', 'h-4 w-4') ?> Tambah teman</a>
</div>

<div class="mt-5 grid grid-cols-1 gap-4 lg:grid-cols-[320px_1fr] lg:items-start">
    <aside class="card overflow-hidden <?= $withId > 0 ? 'hidden lg:block' : '' ?>">
        <div class="border-b border-line/70 bg-brand-50/50 px-4 py-3">
            <p class="text-xs font-bold text-ink">Percakapan</p>
            <p class="text-[10px] text-muted"><?= count($conversations) ?> teman</p>
        </div>
        <div class="max-h-[560px] overflow-y-auto">
            <?php foreach ($conversations as $conversation): ?>
                <a href="<?= e(url('user/chat.php?with=' . (int) $conversation['id'])) ?>" class="flex items-center gap-3 border-b border-line/50 px-4 py-3 transition hover:bg-brand-50/60 <?= (int) $conversation['id'] === $withId ? 'bg-brand-50' : '' ?>">
                    <?= avatar($conversation, 'h-10 w-10') ?>
                    <div class="min-w-0 flex-1">
                        <div class="flex items-center justify-between gap-2">
                            <p class="truncate text-xs font-bold"><?= e($conversation['name']) ?></p>
                            <?php if ((int) $conversation['unread'] > 0): ?><span class="flex h-4 min-w-4 items-center justify-center rounded-full bg-pink px-1 text-[9px] font-bold text-white"><?= (int) $conversation['unread'] ?></span><?php endif; ?>
                        </div>
                        <p class="truncate text-[10px] text-muted"><?= e($conversation['last_message'] ?: 'Mulai percakapan baru') ?></p>
                    </div>
                </a>
            <?php endforeach; ?>
            <?php if (!$conversations): ?>
                <div class="p-6 text-center">
                    <span class="mx-auto flex h-11 w-11 items-center justify-center rounded-2xl bg-brand-100 text-brand-600"><?= icon('chat', 'h-5 w-5') ?></span>
                    <p class="mt-3 text-xs font-bold">Belum ada percakapan</p>
                    <p class="mt-1 text-[10px] text-muted">Tambah teman untuk mulai chat.</p>
                </div>
            <?php endif; ?>
        </div>
    </aside>

    <?php if ($activeFriend): ?>
        <section class="card flex min-h-[520px] flex-col overflow-hidden">
            <div class="flex items-center gap-3 border-b border-line/70 bg-white px-4 py-3">
                <a href="<?= e(url('user/chat.php')) ?>" class="rounded-lg p-1.5 text-muted hover:bg-brand-50 lg:hidden"><?= icon('arrow-left', 'h-5 w-5') ?></a>
                <?= avatar($activeFriend, 'h-10 w-10') ?>
                <div class="min-w-0 flex-1">
                    <p class="truncate text-sm font-bold"><?= e($activeFriend['name']) ?></p>
                    <p class="truncate text-[10px] text-muted">@<?= e($activeFriend['username']) ?> · <?= e($activeFriend['city'] ?: 'Indonesia') ?></p>
                </div>
                <a href="<?= e(url('user/friends.php')) ?>" class="rounded-lg p-2 text-brand-600 hover:bg-brand-50" aria-label="Info teman"><?= icon('info', 'h-4 w-4') ?></a>
            </div>

            <div id="chat-box" class="flex-1 space-y-3 overflow-y-auto bg-brand-50/30 p-4" style="max-height: 480px;" data-chat-thread data-with="<?= $withId ?>" data-last-id="<?= $messages ? (int) end($messages)['id'] : 0 ?>">
                <?php if (!$messages): ?>
                    <div class="py-12 text-center text-xs text-muted">Belum ada pesan. Sapa <?= e(explode(' ', $activeFriend['name'])[0]) ?> duluan!</div>
                <?php endif; ?>
                <?php foreach ($messages as $message): ?>
                    <?php $mine = (int) $message['sender_id'] === $userId; ?>
                    <div class="flex <?= $mine ? 'justify-end' : 'justify-start' ?>" data-message-id="<?= (int) $message['id'] ?>">
                        <div class="max-w-[80%]">
                            <div class="whitespace-pre-line rounded-2xl px-3.5 py-2.5 text-xs leading-relaxed <?= $mine ? 'rounded-br-sm bg-brand-gradient text-white' : 'rounded-bl-sm bg-white text-ink shadow-sm ring-1 ring-line/60' ?>"><?= e($message['message']) ?></div>
                            <p class="mt-1 text-[9px] text-muted <?= $mine ? 'text-right' : '' ?>"><?= e(date('H:i', strtotime($message['created_at']))) ?><?= $mine ? ' · kamu' : '' ?></p>
                        </div>
                    </div>
                <?php endforeach; ?>
            </div>

            <form method="post" class="border-t border-line/70 bg-white p-3">
                <?= csrf_field() ?>
                <input type="hidden" name="_action" value="send">
                <input type="hidden" name="receiver_id" value="<?= $withId ?>">
                <div class="flex items-end gap-2">
                    <textarea name="message" rows="1" maxlength="2000" class="input min-h-[44px] resize-none" placeholder="Tulis pesan..." required data-auto-grow></textarea>
                    <button type="submit" class="btn-primary shrink-0" aria-label="Kirim"><?= icon('send', 'h-4 w-4') ?> <span class="hidden sm:inline">Kirim</span></button>
                </div>
                <p class="mt-1.5 text-[10px] text-muted">Tips: buka e-ticket lalu pilih “Bagikan tiket” untuk mengirim QR ke chat ini.</p>
            </form>
        </section>
    <?php else: ?>
        <section class="card hidden min-h-[520px] flex-col items-center justify-center p-8 text-center lg:flex">
            <span class="flex h-16 w-16 items-center justify-center rounded-3xl bg-brand-100 text-brand-600"><?= icon('chat', 'h-8 w-8') ?></span>
            <h2 class="mt-4 text-lg font-bold">Pilih percakapan</h2>
            <p class="mt-1 max-w-sm text-sm text-muted">Pilih teman di samping untuk mulai mengobrol dan merencanakan konser bersama.</p>
            <a href="<?= e(url('user/friends.php?tab=discover')) ?>" class="btn-primary btn-sm mt-5">Cari teman baru</a>
        </section>
    <?php endif; ?>
</div>

<?php
$extraScripts = $activeFriend ? <<<'HTML'
<script>
(function () {
  const thread = document.querySelector('[data-chat-thread]');
  if (!thread) return;
  const withId = thread.dataset.with;
  const box = thread;

  const append = (message) => {
    if (document.querySelector('[data-message-id="' + message.id + '"]')) return;
    const wrap = document.createElement('div');
    wrap.className = 'flex ' + (message.mine ? 'justify-end' : 'justify-start');
    wrap.dataset.messageId = message.id;
    const bubbleClass = message.mine
      ? 'rounded-br-sm bg-brand-gradient text-white'
      : 'rounded-bl-sm bg-white text-ink shadow-sm ring-1 ring-line/60';
    wrap.innerHTML = '<div class="max-w-[80%]"><div class="whitespace-pre-line rounded-2xl px-3.5 py-2.5 text-xs leading-relaxed ' + bubbleClass + '">' + message.html + '</div><p class="mt-1 text-[9px] text-muted ' + (message.mine ? 'text-right' : '') + '">' + message.time + (message.mine ? ' · kamu' : '') + '</p></div>';
    box.appendChild(wrap);
    box.scrollTop = box.scrollHeight;
  };

  box.scrollTop = box.scrollHeight;
  let lastId = Number(thread.dataset.lastId || 0);

  setInterval(async () => {
    try {
      const response = await fetch('<?= e(url('api/chat.php')) ?>?with=' + withId + '&after=' + lastId, { headers: { 'Accept': 'application/json' } });
      if (!response.ok) return;
      const data = await response.json();
      (data.messages || []).forEach((message) => {
        append(message);
        lastId = Math.max(lastId, Number(message.id));
      });
    } catch (error) {}
  }, 4000);
})();
</script>
HTML : '';
require APP_ROOT . '/includes/layouts/user_footer.php';
?>
