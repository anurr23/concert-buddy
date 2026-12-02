<?php
$pager = $pager ?? pagination(0);
$self = $self ?? current_route();
$queryBase = $_GET;
unset($queryBase['page']);
$pageUrl = fn (int $page) => url($self . '?' . http_build_query(array_merge($queryBase, ['page' => $page])));
$start = max(1, $pager['page'] - 2);
$end = min($pager['pages'], $pager['page'] + 2);
?>
<div class="mt-4 flex flex-col items-center justify-between gap-3 sm:flex-row">
    <p class="text-xs text-muted">Halaman <span class="font-semibold text-ink"><?= $pager['page'] ?></span> dari <?= $pager['pages'] ?> · <?= number_format($pager['total'], 0, ',', '.') ?> data</p>
    <div class="flex items-center gap-1">
        <a href="<?= e($pageUrl(max(1, $pager['page'] - 1))) ?>" class="btn-outline btn-sm <?= $pager['page'] <= 1 ? 'pointer-events-none opacity-40' : '' ?>"><?= icon('chevron-left', 'h-4 w-4') ?></a>
        <?php if ($start > 1): ?>
            <a href="<?= e($pageUrl(1)) ?>" class="btn-ghost btn-sm">1</a>
            <?php if ($start > 2): ?><span class="px-1 text-xs text-muted">…</span><?php endif; ?>
        <?php endif; ?>
        <?php for ($i = $start; $i <= $end; $i++): ?>
            <a href="<?= e($pageUrl($i)) ?>" class="btn-sm <?= $i === $pager['page'] ? 'btn-primary' : 'btn-ghost' ?>"><?= $i ?></a>
        <?php endfor; ?>
        <?php if ($end < $pager['pages']): ?>
            <?php if ($end < $pager['pages'] - 1): ?><span class="px-1 text-xs text-muted">…</span><?php endif; ?>
            <a href="<?= e($pageUrl($pager['pages'])) ?>" class="btn-ghost btn-sm"><?= $pager['pages'] ?></a>
        <?php endif; ?>
        <a href="<?= e($pageUrl(min($pager['pages'], $pager['page'] + 1))) ?>" class="btn-outline btn-sm <?= $pager['page'] >= $pager['pages'] ? 'pointer-events-none opacity-40' : '' ?>"><?= icon('chevron-right', 'h-4 w-4') ?></a>
    </div>
</div>
