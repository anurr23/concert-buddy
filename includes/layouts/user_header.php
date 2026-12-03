<?php
$user = current_user();
$active = $active ?? '';
$pageTitle = $pageTitle ?? 'Concert Buddy';
$hideChrome = $hideChrome ?? false;
$notifCount = $user ? unread_notification_count((int) $user['id']) : 0;
$msgCount = $user ? unread_message_count((int) $user['id']) : 0;
$cartCount = 0;

if ($user && $user['role'] === 'user') {
    $stmt = db()->prepare('SELECT COALESCE(SUM(quantity), 0) FROM cart_items WHERE user_id = ?');
    $stmt->execute([(int) $user['id']]);
    $cartCount = (int) $stmt->fetchColumn();
}
?>
<!doctype html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
    <meta name="theme-color" content="#5B2A8C">
    <meta name="description" content="Concert Buddy - temukan konser, beli tiket, dan cari teman nonton.">
    <title><?= e($pageTitle) ?> · Concert Buddy</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Poppins:wght@300;400;500;600;700;800&display=swap" rel="stylesheet">
    <link rel="icon" href="<?= e(app_icon_url()) ?>">
    <link rel="apple-touch-icon" href="<?= e(app_icon_url()) ?>">
    <link rel="stylesheet" href="<?= e(asset('vendor/flatpickr.min.css')) ?>">
    <link rel="stylesheet" href="<?= e(asset('vendor/select2.min.css')) ?>">
    <link rel="stylesheet" href="<?= e(asset('css/app.css')) ?>">
    <?= $extraHead ?? '' ?>
</head>
<body class="min-h-screen">
<?php require APP_ROOT . '/includes/layouts/app_loader.php'; ?>
<div class="flex min-h-screen flex-col">
    <header class="sticky top-0 z-30 border-b border-line/70 bg-white/85 backdrop-blur-xl">
        <div class="mx-auto flex h-16 max-w-7xl items-center justify-between gap-4 px-4 sm:px-6 lg:h-[72px]">
            <a href="<?= e(url('user/home.php')) ?>" class="shrink-0"><?= logo() ?></a>

            <nav class="hidden items-center gap-0.5 lg:flex">
                <a class="nav-link <?= nav_active('home', $active) ?>" href="<?= e(url('user/home.php')) ?>">Home</a>
                <a class="nav-link <?= nav_active('search', $active) ?>" href="<?= e(url('user/search.php')) ?>">Cari Konser</a>
                <a class="nav-link <?= nav_active('friends', $active) ?>" href="<?= e(url('user/friends.php')) ?>">Teman</a>
                <a class="nav-link <?= nav_active('communities', $active) ?>" href="<?= e(url('user/communities.php')) ?>">Komunitas</a>
                <a class="nav-link <?= nav_active('chat', $active) ?>" href="<?= e(url('user/chat.php')) ?>">Chat</a>
                <a class="nav-link <?= nav_active('tickets', $active) ?>" href="<?= e(url('user/tickets.php')) ?>">Tiket Saya</a>
            </nav>

            <div class="flex items-center gap-1.5">
                <a href="<?= e(url('user/cart.php')) ?>" class="relative hidden h-10 w-10 items-center justify-center rounded-xl text-brand-800 transition hover:bg-brand-50 sm:inline-flex" aria-label="Keranjang">
                    <?= icon('shopping-cart', 'h-5 w-5') ?>
                    <?php if ($cartCount > 0): ?>
                        <span class="absolute -right-0.5 -top-0.5 flex h-5 min-w-5 items-center justify-center rounded-full bg-pink px-1 text-[10px] font-bold text-white"><?= $cartCount ?></span>
                    <?php endif; ?>
                </a>
                <a href="<?= e(url('user/notifications.php')) ?>" class="relative inline-flex h-10 w-10 items-center justify-center rounded-xl text-brand-800 transition hover:bg-brand-50" aria-label="Notifikasi">
                    <?= icon('bell', 'h-5 w-5') ?>
                    <?php if ($notifCount > 0): ?>
                        <span class="absolute right-1 top-1 flex h-2.5 w-2.5 rounded-full bg-pink ring-2 ring-white"></span>
                    <?php endif; ?>
                </a>

                <?php if ($user): ?>
                    <div class="relative ml-0.5" data-dropdown>
                        <button type="button" class="flex items-center gap-2 rounded-full p-1 transition hover:bg-brand-50" data-dropdown-toggle="userMenu" aria-label="Menu akun">
                            <?= avatar($user, 'h-9 w-9') ?>
                            <span class="hidden text-left md:block">
                                <span class="block max-w-[110px] truncate text-xs font-bold text-ink"><?= e($user['name']) ?></span>
                                <span class="block text-[10px] font-medium text-muted"><?= e(role_label($user['role'])) ?></span>
                            </span>
                            <?= icon('chevron-down', 'hidden h-4 w-4 text-muted md:block') ?>
                        </button>
                        <div id="userMenu" data-dropdown-menu class="absolute right-0 mt-2 hidden w-56 overflow-hidden rounded-2xl border border-line bg-white p-2 shadow-lift">
                            <a href="<?= e(url('user/profile.php')) ?>" class="flex items-center gap-3 rounded-xl px-3 py-2.5 text-sm font-medium text-ink hover:bg-brand-50"><?= icon('user', 'h-4 w-4 text-brand-600') ?> Profil Saya</a>
                            <a href="<?= e(url('user/orders.php')) ?>" class="flex items-center gap-3 rounded-xl px-3 py-2.5 text-sm font-medium text-ink hover:bg-brand-50"><?= icon('receipt', 'h-4 w-4 text-brand-600') ?> Riwayat Pesanan</a>
                            <a href="<?= e(url('user/tickets.php')) ?>" class="flex items-center gap-3 rounded-xl px-3 py-2.5 text-sm font-medium text-ink hover:bg-brand-50"><?= icon('ticket', 'h-4 w-4 text-brand-600') ?> Tiket Saya</a>
                            <?php if (is_staff()): ?>
                                <a href="<?= e(url('admin/dashboard.php')) ?>" class="flex items-center gap-3 rounded-xl px-3 py-2.5 text-sm font-medium text-ink hover:bg-brand-50"><?= icon('grid', 'h-4 w-4 text-brand-600') ?> Panel Admin</a>
                            <?php endif; ?>
                            <div class="my-1 border-t border-line"></div>
                            <a href="<?= e(url('auth/logout.php')) ?>" class="flex items-center gap-3 rounded-xl px-3 py-2.5 text-sm font-medium text-rose-600 hover:bg-rose-50"><?= icon('log-out', 'h-4 w-4') ?> Keluar</a>
                        </div>
                    </div>
                <?php endif; ?>
            </div>
        </div>
    </header>

    <main class="mx-auto w-full max-w-7xl flex-1 px-4 pb-28 pt-5 sm:px-6 sm:pt-7 lg:pb-12">
        <?php if ($msgCount > 0 && $active !== 'chat'): ?>
            <a href="<?= e(url('user/chat.php')) ?>" class="mb-4 flex items-center justify-between gap-3 rounded-2xl border border-brand-200 bg-brand-50 px-4 py-3 text-sm font-medium text-brand-800">
                <span class="flex items-center gap-2"><?= icon('message', 'h-4 w-4') ?> <?= $msgCount ?> pesan belum dibaca</span>
                <?= icon('chevron-right', 'h-4 w-4') ?>
            </a>
        <?php endif; ?>

        <div id="flash-stack" class="mb-4 space-y-2"><?= render_flashes() ?></div>
