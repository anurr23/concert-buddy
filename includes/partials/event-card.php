<?php
$poster = poster_url($event);
$isFav = in_array((int) $event['id'], $favoriteIds ?? [], true);
$sold = (int) ($event['sold_count'] ?? 0);
$quota = max(1, (int) ($event['quota'] ?? 1));
$percent = min(100, round($sold / $quota * 100));
?>
<article class="card card-hover group overflow-hidden" data-reveal>
    <a href="<?= e(url('user/event.php?slug=' . urlencode($event['slug']))) ?>" class="block">
        <div class="relative aspect-[4/5] overflow-hidden">
            <?php if ($poster): ?>
                <img src="<?= e($poster) ?>" alt="<?= e($event['title']) ?>" loading="lazy" class="h-full w-full object-cover transition duration-500 group-hover:scale-105">
            <?php else: ?>
                <div class="poster-fallback">
                    <span class="absolute right-4 top-4 text-white/40"><?= icon('music', 'h-16 w-16') ?></span>
                    <span class="relative text-[11px] font-bold uppercase tracking-[0.2em] text-white/70">Concert Buddy</span>
                    <span class="relative mt-1 text-xl font-bold leading-tight"><?= e($event['title']) ?></span>
                </div>
            <?php endif; ?>
            <div class="absolute inset-x-0 bottom-0 h-24 bg-gradient-to-t from-ink/70 to-transparent"></div>
            <span class="absolute left-3 top-3 flex flex-col items-center rounded-xl bg-white/95 px-2.5 py-1.5 text-center shadow-sm backdrop-blur">
                <span class="text-[10px] font-bold uppercase tracking-wide text-pink"><?= e(event_date_short($event['start_at'])) ?></span>
                <span class="text-[10px] font-semibold text-muted"><?= e(format_time($event['start_at'])) ?></span>
            </span>
            <?php if (!empty($event['status'])): ?>
                <span class="absolute right-3 top-3"><?= status_badge($event['status']) ?></span>
            <?php endif; ?>
            <div class="absolute inset-x-3 bottom-3 text-white">
                <p class="flex items-center gap-1 text-[11px] font-medium text-white/80"><?= icon('map-pin', 'h-3 w-3') ?> <?= e($event['city'] ?? $event['venue_name'] ?? '') ?></p>
                <p class="mt-0.5 truncate text-sm font-bold"><?= e($event['venue_name'] ?? '') ?></p>
            </div>
        </div>
    </a>
    <div class="p-4">
        <p class="truncate text-[11px] font-semibold text-brand-600"><?= e($event['artists'] ?: 'Special performance') ?></p>
        <a href="<?= e(url('user/event.php?slug=' . urlencode($event['slug']))) ?>" class="mt-1 block line-clamp-2 text-sm font-bold leading-snug text-ink transition hover:text-brand-700"><?= e($event['title']) ?></a>
        <div class="mt-3 flex items-end justify-between gap-2">
            <div>
                <p class="text-[10px] text-muted">Mulai dari</p>
                <p class="text-sm font-bold text-brand-800"><?= $event['min_price'] !== null ? rupiah($event['min_price']) : 'Segera' ?></p>
            </div>
            <div class="text-right">
                <p class="text-[10px] text-muted"><?= number_format($sold, 0, ',', '.') ?> terjual</p>
                <div class="mt-1 h-1.5 w-16 overflow-hidden rounded-full bg-brand-100">
                    <div class="h-full rounded-full bg-brand-gradient" style="width: <?= $percent ?>%"></div>
                </div>
            </div>
        </div>
    </div>
</article>
