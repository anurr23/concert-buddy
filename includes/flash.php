<?php

function flash(string $type, string $message): void
{
    $_SESSION['_flash'][] = ['type' => $type, 'message' => $message];
}

function flash_success(string $message): void
{
    flash('success', $message);
}

function flash_error(string $message): void
{
    flash('error', $message);
}

function flash_info(string $message): void
{
    flash('info', $message);
}

function take_flashes(): array
{
    $flashes = $_SESSION['_flash'] ?? [];
    unset($_SESSION['_flash']);

    return $flashes;
}

function render_flashes(): string
{
    $html = '';

    foreach (take_flashes() as $flash) {
        $type = $flash['type'] ?? 'info';
        $styles = [
            'success' => 'border-emerald-200 bg-emerald-50 text-emerald-800',
            'error' => 'border-rose-200 bg-rose-50 text-rose-800',
            'info' => 'border-sky-200 bg-sky-50 text-sky-800',
            'warning' => 'border-amber-200 bg-amber-50 text-amber-800',
        ];
        $icons = ['success' => 'check-circle', 'error' => 'alert-circle', 'info' => 'info', 'warning' => 'alert-triangle'];

        $html .= '<div class="flash-item flex items-start gap-3 rounded-2xl border px-4 py-3 text-sm font-medium shadow-sm '
            . ($styles[$type] ?? $styles['info']) . '" role="status">'
            . icon($icons[$type] ?? 'info', 'h-5 w-5 shrink-0')
            . '<span class="flex-1">' . e($flash['message']) . '</span>'
            . '<button type="button" class="opacity-60 transition hover:opacity-100" data-dismiss-flash aria-label="Tutup">'
            . icon('x', 'h-4 w-4') . '</button></div>';
    }

    return $html;
}
