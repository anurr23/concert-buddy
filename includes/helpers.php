<?php

function e(mixed $value): string
{
    return htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8');
}

function url(string $path = ''): string
{
    return BASE_PATH . ltrim($path, '/');
}

function current_route(): string
{
    $basePath = BASE_PATH;
    $script = (string) ($_SERVER['SCRIPT_NAME'] ?? '');

    if ($basePath !== '/' && str_starts_with($script, $basePath)) {
        $script = substr($script, strlen($basePath));
    }

    return ltrim($script, '/');
}

function asset(string $path): string
{
    $relative = ltrim($path, '/');
    $full = APP_ROOT . '/assets/' . $relative;
    $version = is_file($full) ? (string) filemtime($full) : APP_VERSION;

    return BASE_PATH . 'assets/' . $relative . '?v=' . rawurlencode($version);
}

function redirect(string $path, int $status = 302): never
{
    header('Location: ' . url($path), true, $status);
    exit;
}

function is_post(): bool
{
    return ($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST';
}

function input(string $key, mixed $default = ''): mixed
{
    return $_POST[$key] ?? $_GET[$key] ?? $default;
}

function old(string $key, mixed $default = ''): mixed
{
    return $_POST[$key] ?? $default;
}

function rupiah(mixed $amount): string
{
    return 'Rp ' . number_format((float) $amount, 0, ',', '.');
}

function format_date(?string $value): string
{
    if (!$value) {
        return '-';
    }

    $time = strtotime($value);

    if ($time === false) {
        return $value;
    }

    $months = [
        1 => 'Jan', 2 => 'Feb', 3 => 'Mar', 4 => 'Apr',
        5 => 'Mei', 6 => 'Jun', 7 => 'Jul', 8 => 'Agu',
        9 => 'Sep', 10 => 'Okt', 11 => 'Nov', 12 => 'Des',
    ];

    $day = date('d', $time);
    $month = $months[(int) date('n', $time)] ?? date('M', $time);
    $year = date('Y', $time);

    return "{$day} {$month} {$year}";
}

function format_datetime(?string $value): string
{
    if (!$value) {
        return '-';
    }

    $time = strtotime($value);

    if ($time === false) {
        return $value;
    }

    return format_date($value) . ' · ' . date('H:i', $time) . ' WIB';
}

function format_time(?string $value): string
{
    if (!$value) {
        return '-';
    }

    $time = strtotime($value);

    return $time === false ? '-' : date('H:i', $time);
}

function status_label(string $status): string
{
    $labels = [
        'draft' => 'Draft',
        'published' => 'Published',
        'on_sale' => 'On Sale',
        'ongoing' => 'Berlangsung',
        'completed' => 'Selesai',
        'cancelled' => 'Dibatalkan',
        'active' => 'Aktif',
        'inactive' => 'Nonaktif',
        'sold_out' => 'Habis',
        'aktif' => 'Aktif',
        'nonaktif' => 'Nonaktif',
        'pending' => 'Menunggu',
        'paid' => 'Lunas',
        'success' => 'Berhasil',
        'failed' => 'Gagal',
        'expired' => 'Kedaluwarsa',
        'refunded' => 'Refund',
        'valid' => 'Valid',
        'used' => 'Terpakai',
        'void' => 'Void',
        'available' => 'Tersedia',
        'held' => 'Ditahan',
        'sold' => 'Terjual',
        'blocked' => 'Diblokir',
        'requested' => 'Diminta',
        'approved' => 'Disetujui',
        'rejected' => 'Ditolak',
        'processed' => 'Diproses',
        'accepted' => 'Diterima',
        'online' => 'Online',
        'pos' => 'POS',
    ];

    return $labels[$status] ?? ucfirst(str_replace('_', ' ', $status));
}

function status_badge(string $status): string
{
    $classes = [
        'draft' => 'bg-slate-100 text-slate-600',
        'published' => 'bg-sky-100 text-sky-700',
        'on_sale' => 'bg-emerald-100 text-emerald-700',
        'ongoing' => 'bg-amber-100 text-amber-700',
        'completed' => 'bg-slate-100 text-slate-600',
        'cancelled' => 'bg-rose-100 text-rose-700',
        'active' => 'bg-emerald-100 text-emerald-700',
        'inactive' => 'bg-slate-100 text-slate-600',
        'aktif' => 'bg-emerald-100 text-emerald-700',
        'nonaktif' => 'bg-slate-100 text-slate-600',
        'sold_out' => 'bg-rose-100 text-rose-700',
        'pending' => 'bg-amber-100 text-amber-700',
        'paid' => 'bg-emerald-100 text-emerald-700',
        'success' => 'bg-emerald-100 text-emerald-700',
        'failed' => 'bg-rose-100 text-rose-700',
        'expired' => 'bg-slate-100 text-slate-600',
        'refunded' => 'bg-purple-100 text-purple-700',
        'valid' => 'bg-emerald-100 text-emerald-700',
        'used' => 'bg-purple-100 text-purple-700',
        'void' => 'bg-rose-100 text-rose-700',
        'available' => 'bg-emerald-100 text-emerald-700',
        'held' => 'bg-amber-100 text-amber-700',
        'sold' => 'bg-slate-100 text-slate-600',
        'blocked' => 'bg-rose-100 text-rose-700',
        'requested' => 'bg-amber-100 text-amber-700',
        'approved' => 'bg-sky-100 text-sky-700',
        'rejected' => 'bg-rose-100 text-rose-700',
        'processed' => 'bg-emerald-100 text-emerald-700',
        'accepted' => 'bg-emerald-100 text-emerald-700',
        'online' => 'bg-sky-100 text-sky-700',
        'pos' => 'bg-purple-100 text-purple-700',
    ];

    $class = $classes[$status] ?? 'bg-slate-100 text-slate-600';

    return '<span class="inline-flex items-center rounded-full px-2.5 py-1 text-[11px] font-semibold ' . $class . '">'
        . e(status_label($status)) . '</span>';
}

function role_label(string $role): string
{
    return [
        'admin' => 'Admin',
        'kasir' => 'Kasir',
        'petugas_gate' => 'Petugas Gate',
        'operator_event' => 'Operator Event',
        'user' => 'User',
    ][$role] ?? ucfirst($role);
}

function sidebar_hex_color(string $value, string $fallback): string
{
    return preg_match('/^#[0-9A-Fa-f]{6}$/', $value) === 1 ? strtoupper($value) : $fallback;
}

function sidebar_hex_luminance(string $hex): float
{
    $hex = ltrim($hex, '#');
    $channels = [];

    foreach (str_split($hex, 2) as $channel) {
        $value = hexdec($channel) / 255;
        $channels[] = $value <= 0.03928
            ? $value / 12.92
            : (($value + 0.055) / 1.055) ** 2.4;
    }

    return 0.2126 * ($channels[0] ?? 0) + 0.7152 * ($channels[1] ?? 0) + 0.0722 * ($channels[2] ?? 0);
}

function sidebar_preferences(?array $user = null): array
{
    $style = (string) ($user['sidebar_style'] ?? 'gradient');

    return [
        'style' => in_array($style, ['solid', 'gradient'], true) ? $style : 'gradient',
        'start' => sidebar_hex_color((string) ($user['sidebar_color_start'] ?? ''), '#5B2A8C'),
        'end' => sidebar_hex_color((string) ($user['sidebar_color_end'] ?? ''), '#2E1F4A'),
    ];
}

function sidebar_theme(array $prefs): array
{
    $start = sidebar_hex_color((string) ($prefs['start'] ?? ''), '#5B2A8C');
    $end = sidebar_hex_color((string) ($prefs['end'] ?? ''), '#2E1F4A');
    $style = ($prefs['style'] ?? 'gradient') === 'solid' ? 'solid' : 'gradient';
    $average = (sidebar_hex_luminance($start) + sidebar_hex_luminance($end)) / 2;
    $light = $average > 0.48;

    $background = $style === 'solid'
        ? $start
        : "linear-gradient(160deg, {$start} 0%, {$end} 100%)";

    $variables = [
        '--sidebar-bg' => $background,
        '--sidebar-fg' => $light ? '#2E1F4A' : '#FFFFFF',
        '--sidebar-link' => $light ? 'rgba(46,31,74,.68)' : 'rgba(255,255,255,.68)',
        '--sidebar-muted' => $light ? 'rgba(46,31,74,.50)' : 'rgba(255,255,255,.45)',
        '--sidebar-surface' => $light ? 'rgba(46,31,74,.06)' : 'rgba(255,255,255,.10)',
        '--sidebar-hover' => $light ? 'rgba(46,31,74,.08)' : 'rgba(255,255,255,.10)',
        '--sidebar-active' => $light ? 'rgba(46,31,74,.14)' : 'rgba(255,255,255,.15)',
        '--sidebar-border' => $light ? 'rgba(46,31,74,.12)' : 'rgba(255,255,255,.10)',
    ];

    $css = '';

    foreach ($variables as $name => $value) {
        $css .= $name . ':' . $value . ';';
    }

    return [
        'style' => $css . 'background:var(--sidebar-bg);color:var(--sidebar-fg);',
        'background' => $background,
        'light' => $light,
        'start' => $start,
        'end' => $end,
        'mode' => $style,
    ];
}

function initials(string $name): string
{
    $parts = preg_split('/\s+/', trim($name)) ?: [];
    $letters = '';

    foreach (array_slice($parts, 0, 2) as $part) {
        $letters .= strtoupper(substr($part, 0, 1));
    }

    return $letters !== '' ? $letters : 'CB';
}

function media(?string $path): ?string
{
    if (!$path) {
        return null;
    }

    $full = APP_ROOT . '/' . ltrim($path, '/');

    return is_file($full) ? url($path) : null;
}

function avatar(?array $user, string $class = 'h-10 w-10'): string
{
    $name = (string) ($user['name'] ?? 'Concert Buddy');
    $photo = media($user['avatar'] ?? null);

    if ($photo) {
        return '<img src="' . e($photo) . '" alt="' . e($name) . '" class="' . e($class) . ' rounded-full object-cover ring-2 ring-white">';
    }

    return '<span class="' . e($class) . ' inline-flex items-center justify-center rounded-full bg-gradient-to-br from-brand-500 to-brand-800 text-xs font-bold text-white ring-2 ring-white">'
        . e(initials($name)) . '</span>';
}

function nav_active(string $key, string $active): string
{
    return $key === $active ? 'nav-link-active' : '';
}

function poster_url(?array $event): ?string
{
    return media($event['poster'] ?? null);
}

function event_date_short(?string $value): string
{
    $time = $value ? strtotime($value) : false;

    if (!$time) {
        return '-';
    }

    $months = [1 => 'JAN', 2 => 'FEB', 3 => 'MAR', 4 => 'APR', 5 => 'MEI', 6 => 'JUN', 7 => 'JUL', 8 => 'AGU', 9 => 'SEP', 10 => 'OKT', 11 => 'NOV', 12 => 'DES'];

    return date('d', $time) . ' ' . ($months[(int) date('n', $time)] ?? '');
}

function str_slug(string $value): string
{
    $value = strtolower(trim($value));
    $value = preg_replace('/[^a-z0-9]+/', '-', $value) ?? '';
    return trim($value, '-');
}

function generate_code(string $prefix = 'CB'): string
{
    return $prefix . '-' . date('Ymd') . '-' . strtoupper(bin2hex(random_bytes(4)));
}

function pagination(int $total, int $perPage = 15, int $page = 1): array
{
    $perPage = max(1, $perPage);
    $pages = max(1, (int) ceil($total / $perPage));
    $page = min(max(1, $page), $pages);

    return [
        'page' => $page,
        'pages' => $pages,
        'per_page' => $perPage,
        'offset' => ($page - 1) * $perPage,
        'total' => $total,
    ];
}

function query_string(array $overrides = []): string
{
    $params = $_GET;

    foreach ($overrides as $key => $value) {
        if ($value === null) {
            unset($params[$key]);
        } else {
            $params[$key] = $value;
        }
    }

    return http_build_query($params);
}

function upload_file(
    string $field,
    string $relativeDirectory,
    array $allowedMimeTypes = [
        'image/jpeg' => 'jpg',
        'image/png' => 'png',
        'image/webp' => 'webp',
    ],
    int $maxBytes = 2_097_152
): ?string {
    if (empty($_FILES[$field]) || ($_FILES[$field]['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_NO_FILE) {
        return null;
    }

    $file = $_FILES[$field];

    if (($file['error'] ?? UPLOAD_ERR_OK) !== UPLOAD_ERR_OK) {
        throw new RuntimeException('Upload file gagal.');
    }

    if (($file['size'] ?? 0) > $maxBytes) {
        throw new RuntimeException('Ukuran file melebihi batas ' . round($maxBytes / 1_048_576, 1) . ' MB.');
    }

    $finfo = new finfo(FILEINFO_MIME_TYPE);
    $mime = $finfo->file($file['tmp_name']);

    if (!is_string($mime) || !isset($allowedMimeTypes[$mime])) {
        throw new RuntimeException('Format file tidak diizinkan.');
    }

    $directory = APP_ROOT . '/uploads/' . trim($relativeDirectory, '/');

    if (!is_dir($directory) && !mkdir($directory, 0755, true) && !is_dir($directory)) {
        throw new RuntimeException('Folder upload tidak dapat dibuat.');
    }

    $fileName = bin2hex(random_bytes(12)) . '.' . $allowedMimeTypes[$mime];
    $target = $directory . '/' . $fileName;

    if (!is_writable($directory)) {
        throw new RuntimeException('Folder upload tidak dapat ditulis. Hubungi admin.');
    }

    if (!@move_uploaded_file($file['tmp_name'], $target)) {
        throw new RuntimeException('File gagal disimpan.');
    }

    return 'uploads/' . trim($relativeDirectory, '/') . '/' . $fileName;
}

function delete_upload(?string $path): void
{
    if (!$path) {
        return;
    }

    $full = APP_ROOT . '/' . ltrim($path, '/');
    $uploads = realpath(APP_ROOT . '/uploads');
    $real = realpath($full);

    if ($uploads && $real && str_starts_with($real, $uploads . DIRECTORY_SEPARATOR) && is_file($real)) {
        unlink($real);
    }
}

function client_ip(): string
{
    return $_SERVER['REMOTE_ADDR'] ?? '0.0.0.0';
}

function json_response(mixed $data, int $status = 200): never
{
    http_response_code($status);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

function abort(int $status, string $message): never
{
    http_response_code($status);
    echo '<!doctype html><html lang="id"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><title>Error</title><link rel="stylesheet" href="' . e(asset('css/app.css')) . '"></head><body class="grid min-h-screen place-items-center bg-surface p-6"><div class="card max-w-md p-8 text-center"><h1 class="text-2xl font-bold text-ink">' . $status . '</h1><p class="mt-3 text-sm text-muted">' . e($message) . '</p><a class="btn-primary mt-6" href="' . e(url('index.php')) . '">Kembali</a></div></body></html>';
    exit;
}

function selected(mixed $value, mixed $expected): string
{
    return (string) $value === (string) $expected ? 'selected' : '';
}

function checked(mixed $value): string
{
    return $value ? 'checked' : '';
}

function truncate_text(string $text, int $limit = 120): string
{
    if (mb_strlen($text) <= $limit) {
        return $text;
    }

    return mb_substr($text, 0, $limit - 1) . '…';
}
