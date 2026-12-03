<?php

require_once dirname(__DIR__, 2) . '/config/config.php';
require_permission('reports.view');

if (user_role() !== 'admin') {
    abort(403, 'Laporan aktivitas hanya dapat diakses admin.');
}

$pdo = db();
$q = trim((string) ($_GET['q'] ?? ''));
$module = trim((string) ($_GET['module'] ?? ''));
$userId = (int) ($_GET['user'] ?? 0);
$dateFrom = trim((string) ($_GET['date_from'] ?? date('Y-m-01')));
$dateTo = trim((string) ($_GET['date_to'] ?? date('Y-m-d')));
$page = max(1, (int) ($_GET['page'] ?? 1));
$validDate = static fn (string $value): bool => (bool) preg_match('/^\d{4}-\d{2}-\d{2}$/', $value);
if (!$validDate($dateFrom)) {
    $dateFrom = date('Y-m-01');
}
if (!$validDate($dateTo)) {
    $dateTo = date('Y-m-d');
}

$where = ['l.created_at BETWEEN ? AND ?'];
$params = [$dateFrom . ' 00:00:00', $dateTo . ' 23:59:59'];

if ($q !== '') {
    $where[] = '(l.description LIKE ? OR l.action LIKE ? OR u.name LIKE ?)';
    array_push($params, "%$q%", "%$q%", "%$q%");
}
if ($module !== '') {
    $where[] = 'l.module = ?';
    $params[] = $module;
}
if ($userId > 0) {
    $where[] = 'l.user_id = ?';
    $params[] = $userId;
}

$whereSql = ' WHERE ' . implode(' AND ', $where);

$countStmt = $pdo->prepare("SELECT COUNT(*) FROM activity_logs l LEFT JOIN users u ON u.id = l.user_id$whereSql");
$countStmt->execute($params);
$pager = pagination((int) $countStmt->fetchColumn(), 30, $page);

$stmt = $pdo->prepare(
    "SELECT l.*, u.name AS user_name, u.username, u.avatar, r.label AS role_label
     FROM activity_logs l
     LEFT JOIN users u ON u.id = l.user_id
     LEFT JOIN roles r ON r.id = u.role_id
     $whereSql ORDER BY l.created_at DESC
     LIMIT {$pager['per_page']} OFFSET {$pager['offset']}"
);
$stmt->execute($params);
$logs = $stmt->fetchAll();

$statsStmt = $pdo->prepare(
    "SELECT COUNT(*) total, COUNT(DISTINCT l.user_id) users, COUNT(DISTINCT l.module) modules,
            SUM(l.created_at >= NOW() - INTERVAL 1 DAY) today
     FROM activity_logs l LEFT JOIN users u ON u.id = l.user_id$whereSql"
);
$statsStmt->execute($params);
$stats = $statsStmt->fetch();

$modules = $pdo->query('SELECT DISTINCT module FROM activity_logs ORDER BY module')->fetchAll();
$users = $pdo->query('SELECT id, name FROM users ORDER BY name')->fetchAll();

$pageTitle = 'Aktivitas User';
$pageSubtitle = 'Jejak audit tindakan staf dan pengguna.';
$active = 'reports/activity';
require APP_ROOT . '/includes/layouts/admin_header.php';
?>
<div class="mb-5 flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
    <div>
        <p class="section-eyebrow">Laporan</p>
        <h2 class="text-xl font-bold sm:text-2xl">Aktivitas user</h2>
        <p class="mt-0.5 text-xs text-muted">Periode <?= e(format_date($dateFrom)) ?> â€” <?= e(format_date($dateTo)) ?>.</p>
    </div>
</div>

<div class="grid gap-3 sm:grid-cols-2 xl:grid-cols-4">
    <?php foreach ([
        ['activity', 'Total aktivitas', number_format((int) $stats['total'], 0, ',', '.'), 'bg-brand-100 text-brand-700'],
        ['clock', '24 jam terakhir', number_format((int) $stats['today'], 0, ',', '.'), 'bg-amber-100 text-amber-700'],
        ['users', 'User aktif', number_format((int) $stats['users'], 0, ',', '.'), 'bg-pink/10 text-pink'],
        ['grid', 'Modul', number_format((int) $stats['modules'], 0, ',', '.'), 'bg-emerald-100 text-emerald-700'],
    ] as $stat): ?>
        <div class="stat-card"><span class="stat-icon <?= e($stat[3]) ?>"><?= icon($stat[0], 'h-5 w-5') ?></span><p class="mt-3 text-[10px] font-bold uppercase tracking-[0.14em] text-muted"><?= e($stat[1]) ?></p><p class="mt-0.5 text-xl font-bold"><?= e($stat[2]) ?></p></div>
    <?php endforeach; ?>
</div>

<form method="get" data-ajax-filter class="card mt-4 grid gap-2 p-3 sm:grid-cols-2 lg:grid-cols-7">
    <div class="relative lg:col-span-2">
        <span class="pointer-events-none absolute left-3 top-1/2 -translate-y-1/2 text-muted"><?= icon('search', 'h-4 w-4') ?></span>
        <input type="search" name="q" value="<?= e($q) ?>" class="input pl-9" placeholder="Deskripsi, aksi, nama...">
    </div>
    <select name="module" class="input"><option value="">Semua modul</option><?php foreach ($modules as $row): ?><option value="<?= e($row['module']) ?>" <?= selected($module, $row['module']) ?>><?= e(ucfirst($row['module'])) ?></option><?php endforeach; ?></select>
    <select name="user" class="input"><option value="">Semua user</option><?php foreach ($users as $row): ?><option value="<?= (int) $row['id'] ?>" <?= selected($userId, $row['id']) ?>><?= e($row['name']) ?></option><?php endforeach; ?></select>
    <input type="date" name="date_from" value="<?= e($dateFrom) ?>" class="input">
    <input type="date" name="date_to" value="<?= e($dateTo) ?>" class="input">
    <div class="flex gap-2"><button type="submit" class="btn-primary btn-sm"><?= icon('filter', 'h-4 w-4') ?> Filter</button><a href="<?= e(url('admin/reports/activity.php')) ?>" class="btn-ghost btn-sm">Reset</a></div>
</form>

<div class="table-wrap mt-4">
    <table class="table min-w-[900px]">
        <thead><tr><th>Waktu</th><th>User</th><th>Modul</th><th>Aksi</th><th>Deskripsi</th><th>IP</th></tr></thead>
        <tbody>
        <?php foreach ($logs as $log): ?>
            <tr>
                <td><p class="text-xs font-semibold"><?= e(date('H:i', strtotime($log['created_at']))) ?></p><p class="text-[10px] text-muted"><?= e(format_date($log['created_at'])) ?></p></td>
                <td><div class="flex items-center gap-2"><?= $log['user_name'] ? avatar(['name' => $log['user_name'], 'avatar' => $log['avatar']], 'h-8 w-8') : '<span class="flex h-8 w-8 items-center justify-center rounded-full bg-brand-50 text-brand-600">' . icon('user', 'h-4 w-4') . '</span>' ?><div><p class="text-xs font-semibold"><?= e($log['user_name'] ?: 'Sistem') ?></p><p class="text-[10px] text-muted"><?= e($log['role_label'] ?: '-') ?></p></div></div></td>
                <td><span class="badge bg-brand-50 text-brand-800"><?= e(ucfirst($log['module'])) ?></span></td>
                <td><span class="text-[11px] font-semibold"><?= e($log['action']) ?></span></td>
                <td><p class="max-w-[320px] truncate text-[11px] text-muted" title="<?= e($log['description']) ?>"><?= e($log['description'] ?: '-') ?></p></td>
                <td><span class="font-mono text-[10px] text-muted"><?= e($log['ip_address'] ?: '-') ?></span></td>
            </tr>
        <?php endforeach; ?>
        <?php if (!$logs): ?><tr><td colspan="6" class="px-4 py-12 text-center text-sm text-muted">Tidak ada aktivitas pada filter ini.</td></tr><?php endif; ?>
        </tbody>
    </table>
</div>
<?php if ($pager['pages'] > 1): ?><?php $self = 'admin/reports/activity.php'; require APP_ROOT . '/includes/partials/pagination.php'; ?><?php endif; ?>
<?php require APP_ROOT . '/includes/layouts/admin_footer.php'; ?>
