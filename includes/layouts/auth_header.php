<?php
$authTitle = $authTitle ?? 'Masuk';
$authSubtitle = $authSubtitle ?? '';
?>
<!doctype html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
    <meta name="theme-color" content="#2E1F4A">
    <title><?= e($authTitle) ?> · Concert Buddy</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Poppins:wght@300;400;500;600;700;800&display=swap" rel="stylesheet">
    <link rel="icon" href="<?= e(app_icon_url()) ?>">
    <link rel="apple-touch-icon" href="<?= e(app_icon_url()) ?>">
    <link rel="stylesheet" href="<?= e(asset('css/app.css')) ?>">
</head>
<body class="min-h-screen bg-surface">
<?php require APP_ROOT . '/includes/layouts/app_loader.php'; ?>
<div class="grid min-h-screen lg:grid-cols-[1.02fr_1fr]">
    <aside class="relative hidden overflow-hidden bg-brand-deep p-10 text-white lg:flex lg:flex-col lg:justify-between">
        <div class="absolute inset-0 bg-grid opacity-40"></div>
        <div class="absolute -right-24 top-20 h-80 w-80 rounded-full bg-brand-500/30 blur-3xl"></div>
        <div class="absolute -bottom-24 -left-16 h-80 w-80 rounded-full bg-pink/20 blur-3xl"></div>

        <a href="<?= e(url('index.php')) ?>" class="relative flex items-center gap-3">
            <span class="flex h-11 w-11 shrink-0 overflow-hidden rounded-2xl ring-1 ring-white/20"><img src="<?= e(app_icon_url()) ?>" alt="" class="h-11 w-11 object-cover"></span>
            <span>
                <span class="block text-base font-bold">Concert Buddy</span>
                <span class="block text-[10px] uppercase tracking-[0.2em] text-white/50">Live the moment</span>
            </span>
        </a>

        <div class="relative max-w-md">
            <span class="inline-flex items-center gap-2 rounded-full border border-white/15 bg-white/10 px-3 py-1.5 text-[11px] font-semibold text-white/80">
                <?= icon('sparkles', 'h-3.5 w-3.5 text-pink') ?> Lebih dari sekadar tiket
            </span>
            <h1 class="mt-5 text-4xl font-bold leading-[1.15] tracking-tight">Konser makin seru kalau nonton bareng.</h1>
            <p class="mt-4 text-sm leading-relaxed text-white/65">Temukan konser favorit, beli tiket dalam hitungan menit, cari teman nonton, dan rasakan pengalaman live yang terhubung langsung dengan panggung.</p>

            <div class="mt-8 grid gap-3 sm:grid-cols-2">
                <div class="glass rounded-2xl p-4">
                    <div class="flex items-center gap-2 text-xs font-semibold text-white/80"><?= icon('ticket', 'h-4 w-4 text-brand-300') ?> E-ticket instan</div>
                    <p class="mt-2 text-2xl font-bold">1 menit</p>
                    <p class="text-[11px] text-white/50">dari checkout ke tiket siap scan</p>
                </div>
                <div class="glass rounded-2xl p-4">
                    <div class="flex items-center gap-2 text-xs font-semibold text-white/80"><?= icon('users', 'h-4 w-4 text-pink') ?> Concert buddies</div>
                    <p class="mt-2 text-2xl font-bold">2.4k+</p>
                    <p class="text-[11px] text-white/50">teman baru di komunitas</p>
                </div>
            </div>
        </div>

        <div class="relative flex items-center gap-2 text-[11px] text-white/45">
            <?= icon('shield', 'h-4 w-4') ?> Pembayaran diverifikasi admin · QR tiket anti-duplikat
        </div>
    </aside>

    <main class="relative flex items-center justify-center px-5 py-10 sm:px-8">
        <div class="w-full max-w-md">
            <a href="<?= e(url('index.php')) ?>" class="mb-8 flex items-center gap-2 lg:hidden"><?= logo() ?></a>
            <div class="mb-6">
                <p class="section-eyebrow"><?= e($authSubtitle) ?></p>
                <h2 class="mt-1 text-2xl font-bold tracking-tight sm:text-3xl"><?= e($authTitle) ?></h2>
            </div>
            <div class="mb-4 space-y-2"><?= render_flashes() ?></div>
