<?php
$iconName = $iconName ?? 'ticket';
$title = $title ?? 'Belum ada data';
$message = $message ?? 'Data akan muncul di sini setelah tersedia.';
$action = $action ?? '';
?>
<div class="empty-state">
    <span class="flex h-14 w-14 items-center justify-center rounded-2xl bg-brand-100 text-brand-600"><?= icon($iconName, 'h-7 w-7') ?></span>
    <h3 class="mt-4 text-base font-bold"><?= e($title) ?></h3>
    <p class="mt-1 max-w-sm text-sm text-muted"><?= e($message) ?></p>
    <?php if ($action !== ''): ?>
        <div class="mt-5"><?= $action ?></div>
    <?php endif; ?>
</div>
