<?php

require_once __DIR__ . '/config/config.php';

$user = current_user();
$featured = [];
$stats = ['events' => 0, 'tickets' => 0, 'users' => 0, 'cities' => 0];

try {
    $featured = events_query(
        "e.status IN ('published','on_sale','ongoing') AND e.start_at >= NOW()",
        [],
        'e.start_at ASC',
        3
    );
    $stats['events'] = (int) db()->query("SELECT COUNT(*) FROM events WHERE status IN ('published','on_sale','ongoing')")->fetchColumn();
    $stats['tickets'] = (int) db()->query("SELECT COALESCE(SUM(sold_count), 0) FROM event_ticket_types")->fetchColumn();
    $stats['users'] = (int) db()->query("SELECT COUNT(*) FROM users WHERE status = 'active'")->fetchColumn();
    $stats['cities'] = (int) db()->query("SELECT COUNT(DISTINCT city) FROM venues WHERE status = 'active'")->fetchColumn();
} catch (Throwable) {
}

$heroEvent = $featured[0] ?? null;
$heroPoster = $heroEvent ? poster_url($heroEvent) : null;
?>
<!doctype html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
    <meta name="theme-color" content="#2E1F4A">
    <meta name="description" content="Concert Buddy - beli tiket konser, cari teman nonton, dan rasakan live concert experience.">
    <title>Concert Buddy · Live the moment</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Poppins:wght@300;400;500;600;700;800&display=swap" rel="stylesheet">
    <link rel="icon" href="<?= e(app_icon_url()) ?>">
    <link rel="apple-touch-icon" href="<?= e(app_icon_url()) ?>">
    <link rel="stylesheet" href="<?= e(asset('css/app.css')) ?>">
</head>
<body class="bg-surface">
<?php require APP_ROOT . '/includes/layouts/app_loader.php'; ?>
<header class="sticky top-0 z-30 border-b border-line/60 bg-white/80 backdrop-blur-xl">
    <div class="mx-auto flex h-16 max-w-7xl items-center justify-between px-4 sm:px-6 lg:h-[76px]">
        <a href="<?= e(url('index.php')) ?>"><?= logo() ?></a>
        <nav class="hidden items-center gap-1 md:flex">
            <a class="nav-link" href="#events">Konser</a>
            <a class="nav-link" href="#features">Fitur</a>
            <a class="nav-link" href="#how">Cara Kerja</a>
        </nav>
        <div class="flex items-center gap-2">
            <?php if ($user): ?>
                <a href="<?= e(url(home_for_role($user['role']))) ?>" class="btn-primary btn-sm">Buka Aplikasi <?= icon('arrow-right', 'h-4 w-4') ?></a>
            <?php else: ?>
                <a href="<?= e(url('auth/login.php')) ?>" class="btn-ghost btn-sm">Masuk</a>
                <a href="<?= e(url('auth/register.php')) ?>" class="btn-primary btn-sm">Daftar</a>
            <?php endif; ?>
        </div>
    </div>
</header>

<main>
    <section class="relative overflow-hidden">
        <div class="absolute inset-0 bg-mesh"></div>
        <canvas id="stageCanvas" class="pointer-events-none absolute inset-0 h-full w-full" aria-hidden="true"></canvas>
        <div class="pointer-events-none absolute inset-0 bg-gradient-to-b from-surface/45 via-surface/15 to-surface/50"></div>
        <div class="relative mx-auto grid max-w-7xl gap-10 px-4 pb-16 pt-10 sm:px-6 sm:pt-14 lg:grid-cols-[1.05fr_.95fr] lg:items-center lg:pb-24 lg:pt-20">
            <div class="animate-fade-up">
                <span class="inline-flex items-center gap-2 rounded-full border border-brand-200 bg-white px-3.5 py-1.5 text-[11px] font-bold text-brand-700 shadow-sm">
                    <?= icon('sparkles', 'h-3.5 w-3.5 text-pink') ?> Tiket resmi · verifikasi admin · QR aman
                </span>
                <h1 class="mt-5 max-w-xl text-balance text-4xl font-extrabold leading-[1.08] tracking-tight text-ink sm:text-5xl lg:text-[56px]">
                    Nonton konser<br>
                    <span class="bg-brand-gradient bg-clip-text text-transparent">bareng buddy</span> kamu.
                </h1>
                <p class="mt-5 max-w-lg text-sm leading-relaxed text-muted sm:text-base">
                    Cari konser berdasarkan artis atau kota, pilih tiket, bayar dengan transfer atau e-wallet, lalu tunjukkan QR di gate. Semua dalam satu aplikasi.
                </p>

                <form action="<?= e(url('user/search.php')) ?>" method="get" class="mt-7 flex max-w-lg flex-col gap-2 rounded-2xl border border-line bg-white p-2 shadow-soft sm:flex-row">
                    <div class="relative flex-1">
                        <span class="pointer-events-none absolute left-3.5 top-1/2 -translate-y-1/2 text-muted"><?= icon('search', 'h-4 w-4') ?></span>
                        <input type="search" name="q" placeholder="Cari artis, konser, atau kota..." class="w-full rounded-xl border-0 bg-transparent py-2.5 pl-10 pr-3 text-sm outline-none placeholder:text-muted/70" aria-label="Cari konser">
                    </div>
                    <button type="submit" class="btn-primary shrink-0">Cari Konser</button>
                </form>

                <div class="mt-7 flex flex-wrap items-center gap-x-7 gap-y-3">
                    <div><p class="text-xl font-bold text-ink"><?= number_format($stats['events'], 0, ',', '.') ?>+</p><p class="text-[11px] text-muted">Event aktif</p></div>
                    <div class="h-8 w-px bg-line"></div>
                    <div><p class="text-xl font-bold text-ink"><?= number_format($stats['tickets'], 0, ',', '.') ?>+</p><p class="text-[11px] text-muted">Tiket terjual</p></div>
                    <div class="h-8 w-px bg-line"></div>
                    <div><p class="text-xl font-bold text-ink"><?= number_format($stats['cities'], 0, ',', '.') ?></p><p class="text-[11px] text-muted">Kota</p></div>
                </div>
            </div>

            <div class="relative mx-auto w-full max-w-md lg:max-w-none">
                <div class="relative aspect-[4/5] overflow-hidden rounded-[2rem] bg-brand-deep shadow-lift">
                    <?php if ($heroPoster): ?>
                        <img src="<?= e($heroPoster) ?>" alt="<?= e($heroEvent['title'] ?? 'Concert') ?>" class="h-full w-full object-cover">
                    <?php else: ?>
                        <div class="poster-fallback h-full"><span class="relative text-3xl font-bold">Neon nights,<br>live music.</span></div>
                    <?php endif; ?>
                    <div class="absolute inset-x-0 bottom-0 bg-gradient-to-t from-ink via-ink/50 to-transparent p-6 pt-20 text-white">
                        <p class="text-[11px] font-bold uppercase tracking-[0.18em] text-brand-200">Featured event</p>
                        <h2 class="mt-1 text-2xl font-bold leading-tight"><?= e($heroEvent['title'] ?? 'Konser berikutnya') ?></h2>
                        <p class="mt-1 flex items-center gap-1.5 text-xs text-white/70"><?= icon('map-pin', 'h-3.5 w-3.5') ?> <?= e(($heroEvent['venue_name'] ?? '') . ', ' . ($heroEvent['city'] ?? '')) ?></p>
                        <div class="mt-4 flex items-center justify-between rounded-2xl bg-white/10 p-3 backdrop-blur">
                            <div><p class="text-[10px] uppercase tracking-wide text-white/50">Mulai dari</p><p class="text-sm font-bold"><?= $heroEvent && $heroEvent['min_price'] !== null ? rupiah($heroEvent['min_price']) : 'Segera' ?></p></div>
                            <a href="<?= e(url('user/event.php?slug=' . urlencode($heroEvent['slug'] ?? ''))) ?>" class="btn bg-white text-brand-800 btn-sm hover:bg-brand-50">Lihat tiket <?= icon('arrow-right', 'h-3.5 w-3.5') ?></a>
                        </div>
                    </div>
                </div>

                <div class="absolute -left-4 top-10 hidden animate-float rounded-2xl border border-line bg-white/95 p-3 shadow-lift backdrop-blur sm:block">
                    <div class="flex items-center gap-2">
                        <span class="flex h-9 w-9 items-center justify-center rounded-xl bg-emerald-100 text-emerald-600"><?= icon('check-circle', 'h-4 w-4') ?></span>
                        <div><p class="text-[10px] text-muted">Pembayaran</p><p class="text-xs font-bold">Terverifikasi</p></div>
                    </div>
                </div>
                <div class="absolute -right-3 bottom-24 hidden animate-float rounded-2xl border border-line bg-white/95 p-3 shadow-lift backdrop-blur sm:block" style="animation-delay: 1.2s">
                    <div class="flex items-center gap-2">
                        <span class="flex h-9 w-9 items-center justify-center rounded-xl bg-brand-100 text-brand-700"><?= icon('qr', 'h-4 w-4') ?></span>
                        <div><p class="text-[10px] text-muted">E-ticket</p><p class="text-xs font-bold">Siap scan</p></div>
                    </div>
                </div>
            </div>
        </div>
    </section>

    <div class="border-y border-line/70 bg-white/60">
        <div class="mx-auto flex max-w-7xl items-center gap-6 overflow-hidden px-4 py-4 text-[11px] font-bold uppercase tracking-[0.18em] text-muted sm:px-6">
            <span class="relative z-10 shrink-0 text-brand-700">Lineup minggu ini</span>
            <div class="relative flex-1 overflow-hidden">
                <div class="flex min-w-max animate-marquee items-center gap-8">
                    <?php foreach (['Hindia', 'Bernadya', 'Tulus', 'Nadin Amizah', 'Feast', 'Sheila On 7', 'Raisa', 'Pamungkas'] as $artistName): ?>
                        <span class="flex items-center gap-2"><span class="h-1 w-1 rounded-full bg-pink"></span><?= e($artistName) ?></span>
                    <?php endforeach; ?>
                    <?php foreach (['Hindia', 'Bernadya', 'Tulus', 'Nadin Amizah', 'Feast', 'Sheila On 7', 'Raisa', 'Pamungkas'] as $artistName): ?>
                        <span class="flex items-center gap-2"><span class="h-1 w-1 rounded-full bg-pink"></span><?= e($artistName) ?></span>
                    <?php endforeach; ?>
                </div>
            </div>
        </div>
    </div>

    <section id="events" class="mx-auto max-w-7xl px-4 py-14 sm:px-6 lg:py-20">
        <div class="flex flex-col gap-3 sm:flex-row sm:items-end sm:justify-between">
            <div>
                <p class="section-eyebrow">Jangan sampai kehabisan</p>
                <h2 class="mt-1 text-2xl font-bold sm:text-3xl">Konser yang paling ditunggu</h2>
                <p class="mt-2 max-w-xl text-sm text-muted">Pilih event, cek lineup dan harga, lalu amankan tiketmu sebelum sold out.</p>
            </div>
            <a href="<?= e(url('user/search.php')) ?>" class="btn-outline btn-sm self-start sm:self-auto">Lihat semua <?= icon('arrow-right', 'h-4 w-4') ?></a>
        </div>

        <div class="mt-7 grid grid-cols-2 gap-3 sm:gap-5 lg:grid-cols-3">
            <?php if (!$featured): ?>
                <div class="col-span-full rounded-2xl border border-dashed border-brand-200 bg-white/60 p-10 text-center text-sm text-muted">Belum ada event aktif. Jalankan seeder untuk melihat demo.</div>
            <?php endif; ?>
            <?php foreach ($featured as $event): ?>
                <?php $favoriteIds = []; require APP_ROOT . '/includes/partials/event-card.php'; ?>
            <?php endforeach; ?>
        </div>
    </section>

    <section id="features" class="border-y border-line/60 bg-white/70 py-14 lg:py-20">
        <div class="mx-auto max-w-7xl px-4 sm:px-6">
            <div class="mx-auto max-w-2xl text-center">
                <p class="section-eyebrow">Lebih dari tiket</p>
                <h2 class="mt-1 text-2xl font-bold sm:text-3xl">Semua yang kamu butuhkan untuk malam konser</h2>
                <p class="mt-2 text-sm text-muted">Dari cari tiket sampai pulang bawa cerita, Concert Buddy menemani.</p>
            </div>
            <div class="mt-9 grid gap-4 sm:grid-cols-2 lg:grid-cols-4">
                <?php foreach ([
                    ['ticket', 'E-ticket & QR', 'Tiket terbit otomatis setelah pembayaran diverifikasi. Satu QR untuk satu tiket.'],
                    ['users', 'Cari teman nonton', 'Temukan penggemar dengan selera musik yang sama dan ajak meetup di venue.'],
                    ['globe', 'Komunitas', 'Gabung ruang diskusi per kota atau artis. Share lineup, tips, dan cerita konser.'],
                    ['radio', 'Live concert sync', 'Ikuti setlist real-time, nyalakan glowstick digital, dan request encore dari aplikasi.'],
                ] as $feature): ?>
                    <div class="card card-hover p-5">
                        <span class="flex h-11 w-11 items-center justify-center rounded-2xl bg-brand-100 text-brand-700"><?= icon($feature[0], 'h-5 w-5') ?></span>
                        <h3 class="mt-4 text-sm font-bold"><?= e($feature[1]) ?></h3>
                        <p class="mt-1.5 text-xs leading-relaxed text-muted"><?= e($feature[2]) ?></p>
                    </div>
                <?php endforeach; ?>
            </div>
        </div>
    </section>

    <section id="how" class="mx-auto max-w-7xl px-4 py-14 sm:px-6 lg:py-20">
        <div class="grid gap-8 lg:grid-cols-[.8fr_1.2fr] lg:items-center">
            <div>
                <p class="section-eyebrow">Cara kerja</p>
                <h2 class="mt-1 text-2xl font-bold sm:text-3xl">Tiga langkah, tiket aman di tangan.</h2>
                <p class="mt-3 text-sm leading-relaxed text-muted">Pembayaran manual diverifikasi admin agar setiap transaksi jelas. Tiket hanya bisa dipakai sekali dan langsung tercatat di gate.</p>
                <a href="<?= e(url('auth/register.php')) ?>" class="btn-primary mt-6">Mulai sekarang <?= icon('arrow-right', 'h-4 w-4') ?></a>
            </div>
            <div class="space-y-3">
                <?php foreach ([
                    ['01', 'Pilih konser & tiket', 'Cari berdasarkan artis, kota, atau tanggal. Pilih kategori Regular, VIP, atau VVIP.'],
                    ['02', 'Bayar & unggah bukti', 'Transfer bank, e-wallet, QRIS, atau tunai di venue. Admin memverifikasi pembayaran.'],
                    ['03', 'Scan QR di gate', 'E-ticket muncul otomatis. Tunjukkan QR ke petugas gate dan check-in tercatat real-time.'],
                ] as $step): ?>
                    <div class="card flex gap-4 p-5">
                        <span class="flex h-11 w-11 shrink-0 items-center justify-center rounded-2xl bg-brand-gradient text-sm font-bold text-white"><?= e($step[0]) ?></span>
                        <div><h3 class="text-sm font-bold"><?= e($step[1]) ?></h3><p class="mt-1 text-xs leading-relaxed text-muted"><?= e($step[2]) ?></p></div>
                    </div>
                <?php endforeach; ?>
            </div>
        </div>
    </section>

    <section class="px-4 pb-16 sm:px-6">
        <div class="relative mx-auto max-w-7xl overflow-hidden rounded-[2rem] bg-brand-deep p-8 text-white sm:p-12 lg:p-16">
            <div class="absolute inset-0 bg-grid opacity-30"></div>
            <div class="absolute -right-16 -top-16 h-64 w-64 rounded-full bg-pink/25 blur-3xl"></div>
            <div class="relative max-w-2xl">
                <p class="text-[11px] font-bold uppercase tracking-[0.2em] text-brand-200">Siap untuk konser berikutnya?</p>
                <h2 class="mt-3 text-3xl font-bold leading-tight sm:text-4xl">Malam ini bisa jadi cerita yang kamu ulang terus.</h2>
                <p class="mt-3 text-sm text-white/65">Buat akun gratis, temukan konser favorit, dan ajak teman nonton. Tiket pertama kamu menunggu.</p>
                <div class="mt-7 flex flex-wrap gap-2">
                    <a href="<?= e(url('auth/register.php')) ?>" class="btn bg-white text-brand-800 hover:bg-brand-50">Daftar gratis</a>
                    <a href="<?= e(url('auth/login.php')) ?>" class="btn border border-white/25 bg-white/10 text-white hover:bg-white/20">Masuk</a>
                </div>
            </div>
        </div>
    </section>
</main>

<footer class="border-t border-line/70 bg-white/60">
    <div class="mx-auto flex max-w-7xl flex-col items-center justify-between gap-4 px-4 py-8 text-xs text-muted sm:flex-row sm:px-6">
        <?= logo() ?>
        <p>© <?= date('Y') ?> Concert Buddy. Dibangun dengan PHP native, MySQL, dan Tailwind.</p>
        <div class="flex items-center gap-4"><a class="hover:text-brand-700" href="<?= e(url('auth/login.php')) ?>">Masuk</a><a class="hover:text-brand-700" href="<?= e(url('auth/register.php')) ?>">Daftar</a></div>
    </div>
</footer>
<script src="<?= e(asset('js/app.js')) ?>"></script>
<script src="<?= e(asset('js/landing.js')) ?>"></script>
</body>
</html>
