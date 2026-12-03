<?php
$user = current_user();
$pageTitle = $pageTitle ?? 'Dashboard';
$pageSubtitle = $pageSubtitle ?? '';
$active = $active ?? '';
$navGroups = admin_nav();
$currentPath = $_SERVER['SCRIPT_NAME'] ?? '';
$notifCount = unread_notification_count((int) $user['id']);
$role = $user['role'];
$homeUrl = home_for_role($role);
?>
<!doctype html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
    <meta name="theme-color" content="#2E1F4A">
    <title><?= e($pageTitle) ?> · Concert Buddy</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Poppins:wght@300;400;500;600;700;800&display=swap" rel="stylesheet">
    <link rel="icon" href="<?= e(app_icon_url()) ?>">
    <link rel="apple-touch-icon" href="<?= e(app_icon_url()) ?>">
    <link rel="stylesheet" href="<?= e(asset('vendor/flatpickr.min.css')) ?>">
    <link rel="stylesheet" href="<?= e(asset('vendor/select2.min.css')) ?>">
    <link rel="stylesheet" href="<?= e(asset('css/app.css')) ?>">
    <script>
    window.cbSidebarUserId = <?= (int) $user['id'] ?>;
    (function () {
      try {
        var theme = JSON.parse(localStorage.getItem('cb_sidebar_theme_v1_' + (window.cbSidebarUserId || 'guest')) || 'null');
        if (!theme || ['solid', 'gradient'].indexOf(theme.mode) === -1) return;
        if (!/^#[0-9A-Fa-f]{6}$/.test(theme.start || '') || !/^#[0-9A-Fa-f]{6}$/.test(theme.end || '')) return;
        var lum = function (hex) {
          var values = (hex.replace('#', '').match(/.{2}/g) || ['00', '00', '00']).map(function (part) {
            var value = parseInt(part, 16) / 255;
            return value <= 0.03928 ? value / 12.92 : Math.pow((value + 0.055) / 1.055, 2.4);
          });
          return 0.2126 * values[0] + 0.7152 * values[1] + 0.0722 * values[2];
        };
        var light = (lum(theme.start) + lum(theme.end)) / 2 > 0.48;
        var bg = theme.mode === 'solid' ? theme.start : 'linear-gradient(160deg, ' + theme.start + ' 0%, ' + theme.end + ' 100%)';
        var root = document.documentElement.style;
        root.setProperty('--sidebar-bg', bg);
        root.setProperty('--sidebar-fg', light ? '#2E1F4A' : '#FFFFFF');
        root.setProperty('--sidebar-link', light ? 'rgba(46,31,74,.68)' : 'rgba(255,255,255,.68)');
        root.setProperty('--sidebar-muted', light ? 'rgba(46,31,74,.50)' : 'rgba(255,255,255,.45)');
        root.setProperty('--sidebar-surface', light ? 'rgba(46,31,74,.06)' : 'rgba(255,255,255,.10)');
        root.setProperty('--sidebar-hover', light ? 'rgba(46,31,74,.08)' : 'rgba(255,255,255,.10)');
        root.setProperty('--sidebar-active', light ? 'rgba(46,31,74,.14)' : 'rgba(255,255,255,.15)');
        root.setProperty('--sidebar-border', light ? 'rgba(46,31,74,.12)' : 'rgba(255,255,255,.10)');
      } catch (error) {}
    })();
    </script>
    <?= $extraHead ?? '' ?>
</head>
<body class="min-h-screen bg-[#F7F4FB]">
<?php require APP_ROOT . '/includes/layouts/app_loader.php'; ?>
<div id="sidebarOverlay" class="fixed inset-0 z-40 hidden bg-ink/50 backdrop-blur-sm lg:hidden"></div>

<aside id="adminSidebar" class="sidebar-shell fixed inset-y-0 left-0 z-50 flex w-[264px] -translate-x-full flex-col transition-transform duration-300 lg:translate-x-0">
    <div class="flex h-[72px] shrink-0 items-center gap-2.5 border-b border-white/10 px-5">
        <span class="flex h-10 w-10 shrink-0 overflow-hidden rounded-2xl ring-1 ring-white/20"><img src="<?= e(app_icon_url()) ?>" alt="" class="h-10 w-10 object-cover"></span>
        <span class="leading-tight">
            <span class="block text-[15px] font-bold tracking-tight">Concert Buddy</span>
            <span class="block text-[10px] font-medium uppercase tracking-[0.18em] text-white/45"><?= e(role_label($role)) ?> Panel</span>
        </span>
    </div>

    <nav class="no-scrollbar flex-1 overflow-y-auto px-3 pb-4" data-sidebar-groups>
        <?php foreach ($navGroups as $groupIndex => $group): ?>
            <?php
            $groupKey = str_slug($group['label']) ?: 'group-' . $groupIndex;
            $groupActive = false;

            foreach ($group['items'] as $groupItem) {
                $groupItemActive = ($active !== '' && $active === $groupItem['match']) || str_contains($currentPath, $groupItem['match']);
                if ($groupItemActive) {
                    $groupActive = true;
                    break;
                }
            }

            $panelId = 'sidebar-group-' . $groupIndex;
            ?>
            <div class="sidebar-group" data-sidebar-group data-group-key="<?= e($groupKey) ?>" data-active="<?= $groupActive ? 'true' : 'false' ?>" data-open="<?= $groupActive ? 'true' : 'false' ?>">
                <button type="button" class="sidebar-group-toggle focus:outline-none focus-visible:ring-2 focus-visible:ring-white/30" data-sidebar-group-toggle aria-expanded="<?= $groupActive ? 'true' : 'false' ?>" aria-controls="<?= e($panelId) ?>">
                    <span><?= e($group['label']) ?></span>
                    <span class="flex items-center gap-2">
                        <span class="sidebar-group-active-dot" aria-hidden="true"></span>
                        <span class="sidebar-group-chevron-wrap"><?= icon('chevron-down', 'sidebar-group-chevron h-3.5 w-3.5 shrink-0') ?></span>
                    </span>
                </button>
                <div id="<?= e($panelId) ?>" class="sidebar-group-panel space-y-0.5 <?= $groupActive ? '' : 'hidden' ?>" data-sidebar-group-panel>
                    <?php foreach ($group['items'] as $item): ?>
                        <?php $isActive = ($active !== '' && $active === $item['match']) || str_contains($currentPath, $item['match']); ?>
                        <a href="<?= e(url($item['href'])) ?>" class="sidebar-link <?= $isActive ? 'sidebar-link-active' : '' ?>">
                            <?= icon($item['icon'], 'h-[18px] w-[18px] shrink-0') ?>
                            <span class="truncate"><?= e($item['label']) ?></span>
                            <?php if ($isActive): ?><span class="ml-auto h-1.5 w-1.5 rounded-full bg-pink"></span><?php endif; ?>
                        </a>
                    <?php endforeach; ?>
                </div>
            </div>
        <?php endforeach; ?>
    </nav>

    <div class="shrink-0 border-t border-white/10 p-3">
        <div class="flex items-center gap-2.5 rounded-2xl bg-white/10 p-2.5">
            <?= avatar($user, 'h-9 w-9') ?>
            <div class="min-w-0 flex-1">
                <p class="truncate text-xs font-semibold text-white"><?= e($user['name']) ?></p>
                <p class="truncate text-[10px] text-white/50"><?= e($user['email']) ?></p>
            </div>
            <a href="<?= e(url('auth/logout.php')) ?>" class="rounded-lg p-1.5 text-white/60 transition hover:bg-white/10 hover:text-white" aria-label="Keluar"><?= icon('log-out', 'h-4 w-4') ?></a>
        </div>
    </div>
</aside>

<div class="lg:pl-[264px]">
    <header class="sticky top-0 z-30 border-b border-line/70 bg-white/85 backdrop-blur-xl">
        <div class="flex h-[72px] items-center justify-between gap-3 px-4 sm:px-6 lg:px-8">
            <div class="flex min-w-0 items-center gap-3">
                <button type="button" class="inline-flex h-10 w-10 items-center justify-center rounded-xl border border-line bg-white text-ink lg:hidden" data-sidebar-toggle aria-label="Buka menu">
                    <?= icon('menu', 'h-5 w-5') ?>
                </button>
                <div class="min-w-0">
                    <h1 class="truncate text-base font-bold text-ink sm:text-lg"><?= e($pageTitle) ?></h1>
                    <?php if ($pageSubtitle !== ''): ?>
                        <p class="hidden truncate text-xs text-muted sm:block"><?= e($pageSubtitle) ?></p>
                    <?php endif; ?>
                </div>
            </div>

            <div class="flex items-center gap-1.5">
                <a href="<?= e(url('index.php')) ?>" target="_blank" rel="noopener" class="hidden items-center gap-2 rounded-xl border border-line bg-white px-3 py-2 text-xs font-semibold text-brand-800 transition hover:bg-brand-50 sm:inline-flex">
                    <?= icon('external', 'h-4 w-4') ?> Lihat Situs
                </a>
                <a href="<?= e(url('user/notifications.php')) ?>" class="relative inline-flex h-10 w-10 items-center justify-center rounded-xl text-brand-800 transition hover:bg-brand-50" aria-label="Notifikasi">
                    <?= icon('bell', 'h-5 w-5') ?>
                    <?php if ($notifCount > 0): ?><span class="absolute right-1.5 top-1.5 h-2.5 w-2.5 rounded-full bg-pink ring-2 ring-white"></span><?php endif; ?>
                </a>
                <div class="relative" data-dropdown>
                    <button type="button" class="flex items-center gap-2 rounded-xl p-1.5 transition hover:bg-brand-50" data-dropdown-toggle="adminMenu">
                        <?= avatar($user, 'h-9 w-9') ?>
                        <?= icon('chevron-down', 'h-4 w-4 text-muted') ?>
                    </button>
                    <div id="adminMenu" data-dropdown-menu class="absolute right-0 mt-2 hidden w-56 overflow-hidden rounded-2xl border border-line bg-white p-2 shadow-lift">
                        <div class="px-3 py-2">
                            <p class="truncate text-sm font-bold text-ink"><?= e($user['name']) ?></p>
                            <p class="text-[11px] text-muted"><?= e(role_label($role)) ?></p>
                        </div>
                        <div class="my-1 border-t border-line"></div>
                        <a href="<?= e(url('user/profile.php')) ?>" class="flex items-center gap-3 rounded-xl px-3 py-2.5 text-sm font-medium text-ink hover:bg-brand-50"><?= icon('user', 'h-4 w-4 text-brand-600') ?> Profil</a>
                        <a href="<?= e(url($homeUrl)) ?>" class="flex items-center gap-3 rounded-xl px-3 py-2.5 text-sm font-medium text-ink hover:bg-brand-50"><?= icon('grid', 'h-4 w-4 text-brand-600') ?> Panel Saya</a>
                        <a href="<?= e(url('admin/appearance.php')) ?>" class="flex items-center gap-3 rounded-xl px-3 py-2.5 text-sm font-medium text-ink hover:bg-brand-50"><?= icon('palette', 'h-4 w-4 text-brand-600') ?> Tampilan Sidebar</a>
                        <div class="my-1 border-t border-line"></div>
                        <a href="<?= e(url('auth/logout.php')) ?>" class="flex items-center gap-3 rounded-xl px-3 py-2.5 text-sm font-medium text-rose-600 hover:bg-rose-50"><?= icon('log-out', 'h-4 w-4') ?> Keluar</a>
                    </div>
                </div>
            </div>
        </div>
    </header>

    <main class="px-4 py-5 sm:px-6 sm:py-6 lg:px-8">
        <div id="flash-stack" class="mb-5 space-y-2"><?= render_flashes() ?></div>
