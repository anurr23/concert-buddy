<?php

require_once dirname(__DIR__) . '/config/config.php';
require_login();

$user = current_user();
$userId = (int) $user['id'];

if (is_post()) {
    csrf_verify();
    $action = (string) ($_POST['_action'] ?? '');

    if ($action === 'read') {
        db()->prepare('UPDATE notifications SET is_read = 1 WHERE id = ? AND user_id = ?')->execute([(int) ($_POST['id'] ?? 0), $userId]);
        redirect('user/notifications.php');
    }

    if ($action === 'read_all') {
        db()->prepare('UPDATE notifications SET is_read = 1 WHERE user_id = ?')->execute([$userId]);
        flash_success('Semua notifikasi ditandai sudah dibaca.');
        redirect('user/notifications.php');
    }

    if ($action === 'delete') {
        db()->prepare('DELETE FROM notifications WHERE id = ? AND user_id = ?')->execute([(int) ($_POST['id'] ?? 0), $userId]);
        flash_success('Notifikasi dihapus.');
        redirect('user/notifications.php');
    }

    if ($action === 'clear_read') {
        db()->prepare('DELETE FROM notifications WHERE user_id = ? AND is_read = 1')->execute([$userId]);
        flash_success('Notifikasi yang sudah dibaca dibersihkan.');
        redirect('user/notifications.php');
    }
}

$filter = (string) ($_GET['filter'] ?? 'all');
$page = max(1, (int) ($_GET['page'] ?? 1));
$where = 'user_id = ?';
$params = [$userId];

if ($filter === 'unread') {
    $where .= ' AND is_read = 0';
} elseif ($filter !== 'all') {
    $where .= ' AND type = ?';
    $params[] = $filter;
}

$countStmt = db()->prepare("SELECT COUNT(*) FROM notifications WHERE $where");
$countStmt->execute($params);
$pager = pagination((int) $countStmt->fetchColumn(), 20, $page);

$stmt = db()->prepare("SELECT * FROM notifications WHERE $where ORDER BY created_at DESC LIMIT {$pager['per_page']} OFFSET {$pager['offset']}");
$stmt->execute($params);
$notifications = $stmt->fetchAll();

$unreadCount = unread_notification_count($userId);

$typeMeta = [
    'system' => ['info', 'bg-sky-100 text-sky-700', 'Sistem'],
    'payment' => ['credit-card', 'bg-emerald-100 text-emerald-700', 'Pembayaran'],
    'ticket' => ['ticket', 'bg-brand-100 text-brand-700', 'Tiket'],
    'refund' => ['refund', 'bg-purple-100 text-purple-700', 'Refund'],
    'friend' => ['users', 'bg-pink/10 text-pink', 'Teman'],
    'chat' => ['message', 'bg-amber-100 text-amber-700', 'Chat'],
    'order' => ['receipt', 'bg-sky-100 text-sky-700', 'Pesanan'],
];

$pageTitle = 'Notifikasi';
$active = 'notifications';
require APP_ROOT . '/includes/layouts/user_header.php';
?>
<div class="flex flex-col gap-3 sm:flex-row sm:items-end sm:justify-between">
    <div>
        <p class="section-eyebrow">Kotak masuk</p>
        <h1 class="mt-1 text-2xl font-bold tracking-tight sm:text-3xl">Notifikasi</h1>
        <p class="mt-1 text-sm text-muted"><?= $unreadCount ?> belum dibaca dari <?= number_format($pager['total'], 0, ',', '.') ?> notifikasi.</p>
    </div>
    <div class="flex flex-wrap gap-2">
        <?php if ($unreadCount > 0): ?>
            <form method="post" data-ajax-action><?= csrf_field() ?><input type="hidden" name="_action" value="read_all"><button class="btn-primary btn-sm"><?= icon('check-circle', 'h-4 w-4') ?> Tandai semua dibaca</button></form>
        <?php endif; ?>
        <form method="post" data-ajax-action><?= csrf_field() ?><input type="hidden" name="_action" value="clear_read"><button class="btn-outline btn-sm" data-confirm="Hapus semua notifikasi yang sudah dibaca?"><?= icon('trash', 'h-4 w-4') ?> Bersihkan</button></form>
    </div>
</div>

<div class="nav-scroll mt-5">
    <?php foreach (['all' => 'Semua', 'unread' => 'Belum dibaca', 'payment' => 'Pembayaran', 'ticket' => 'Tiket', 'friend' => 'Teman', 'refund' => 'Refund'] as $key => $label): ?>
        <a href="<?= e(url('user/notifications.php?filter=' . $key)) ?>" class="chip <?= $filter === $key ? 'chip-active' : '' ?>"><?= e($label) ?></a>
    <?php endforeach; ?>
</div>

<div class="mt-5 space-y-2">
    <?php $lastDate = null; ?>
    <?php foreach ($notifications as $notification): ?>
        <?php
        $date = date('Y-m-d', strtotime($notification['created_at']));
        $meta = $typeMeta[$notification['type']] ?? $typeMeta['system'];
        ?>
        <?php if ($date !== $lastDate): $lastDate = $date; ?>
            <p class="px-1 pt-3 text-[10px] font-bold uppercase tracking-[0.16em] text-muted"><?= e(format_date($notification['created_at'])) ?></p>
        <?php endif; ?>
        <div class="card flex items-start gap-3 p-4 <?= (int) $notification['is_read'] === 0 ? 'border-brand-200 bg-brand-50/30' : '' ?>">
            <span class="flex h-10 w-10 shrink-0 items-center justify-center rounded-2xl <?= e($meta[1]) ?>"><?= icon($meta[0], 'h-5 w-5') ?></span>
            <div class="min-w-0 flex-1">
                <div class="flex flex-wrap items-center gap-2">
                    <p class="text-sm font-bold"><?= e($notification['title']) ?></p>
                    <?php if ((int) $notification['is_read'] === 0): ?><span class="h-1.5 w-1.5 rounded-full bg-pink"></span><?php endif; ?>
                    <span class="badge bg-white text-muted"><?= e($meta[2]) ?></span>
                </div>
                <p class="mt-1 text-xs leading-relaxed text-muted"><?= e($notification['message']) ?></p>
                <p class="mt-1.5 text-[10px] text-muted"><?= e(date('H:i', strtotime($notification['created_at']))) ?> WIB</p>
                <div class="mt-2 flex flex-wrap gap-2">
                    <?php if ($notification['link']): ?>
                        <a href="<?= e(url($notification['link'])) ?>" class="btn-secondary btn-sm">Buka <?= icon('arrow-right', 'h-3.5 w-3.5') ?></a>
                    <?php endif; ?>
                    <?php if ((int) $notification['is_read'] === 0): ?>
                        <form method="post" data-ajax-action><?= csrf_field() ?><input type="hidden" name="_action" value="read"><input type="hidden" name="id" value="<?= (int) $notification['id'] ?>"><button class="btn-ghost btn-sm">Tandai dibaca</button></form>
                    <?php endif; ?>
                    <form method="post" data-ajax-action><?= csrf_field() ?><input type="hidden" name="_action" value="delete"><input type="hidden" name="id" value="<?= (int) $notification['id'] ?>"><button class="btn-ghost btn-sm text-rose-600">Hapus</button></form>
                </div>
            </div>
        </div>
    <?php endforeach; ?>
</div>

<?php if (!$notifications): ?>
    <div class="empty-state mt-5">
        <span class="flex h-14 w-14 items-center justify-center rounded-2xl bg-brand-100 text-brand-600"><?= icon('bell', 'h-7 w-7') ?></span>
        <h3 class="mt-4 text-base font-bold"><?= $filter === 'unread' ? 'Semua notifikasi sudah dibaca' : 'Belum ada notifikasi' ?></h3>
        <p class="mt-1 max-w-sm text-sm text-muted">Info pembayaran, tiket, dan aktivitas teman akan muncul di sini.</p>
        <a href="<?= e(url('user/home.php')) ?>" class="btn-primary btn-sm mt-4">Ke home</a>
    </div>
<?php endif; ?>

<?php if ($pager['pages'] > 1): ?>
    <?php $self = 'user/notifications.php'; require APP_ROOT . '/includes/partials/pagination.php'; ?>
<?php endif; ?>
<?php require APP_ROOT . '/includes/layouts/user_footer.php'; ?>
