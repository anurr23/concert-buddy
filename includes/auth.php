<?php

function current_user(): ?array
{
    static $cache = null;
    static $loadedId = null;

    $id = (int) ($_SESSION['user_id'] ?? 0);

    if ($id <= 0) {
        return null;
    }

    if ($loadedId === $id && $cache !== null) {
        return $cache;
    }

    $stmt = db()->prepare(
        'SELECT u.*, r.name AS role, r.label AS role_label
         FROM users u JOIN roles r ON r.id = u.role_id
         WHERE u.id = ? AND u.status = "active" LIMIT 1'
    );
    $stmt->execute([$id]);
    $user = $stmt->fetch();

    if (!$user) {
        unset($_SESSION['user_id']);
        return null;
    }

    $loadedId = $id;
    $cache = $user;

    return $user;
}

function is_logged_in(): bool
{
    return current_user() !== null;
}

function user_role(): string
{
    return (string) (current_user()['role'] ?? 'guest');
}

function has_role(string ...$roles): bool
{
    return in_array(user_role(), $roles, true);
}

function login_user(array $user): void
{
    session_regenerate_id(true);
    $_SESSION['user_id'] = (int) $user['id'];
    $_SESSION['_permissions'] = null;

    $stmt = db()->prepare('UPDATE users SET last_login_at = NOW() WHERE id = ?');
    $stmt->execute([(int) $user['id']]);

    log_activity('auth', 'login', 'Login berhasil', 'user', (int) $user['id']);
}

function logout_user(): void
{
    if (is_logged_in()) {
        log_activity('auth', 'logout', 'Logout', 'user', (int) current_user()['id']);
    }

    $_SESSION = [];

    if (ini_get('session.use_cookies')) {
        $params = session_get_cookie_params();
        setcookie(session_name(), '', time() - 42000, $params['path'], $params['domain'], $params['secure'], $params['httponly']);
    }

    session_destroy();
}

function role_permissions(string $role): array
{
    static $cache = [];

    if (isset($cache[$role])) {
        return $cache[$role];
    }

    $stmt = db()->prepare(
        'SELECT p.name FROM permissions p
         JOIN role_permissions rp ON rp.permission_id = p.id
         JOIN roles r ON r.id = rp.role_id
         WHERE r.name = ?'
    );
    $stmt->execute([$role]);
    $cache[$role] = array_column($stmt->fetchAll(), 'name');

    return $cache[$role];
}

function user_can(string $permission): bool
{
    $user = current_user();

    if (!$user) {
        return false;
    }

    if ($user['role'] === 'admin') {
        return true;
    }

    return in_array($permission, role_permissions($user['role']), true);
}

function require_login(?string $role = null): void
{
    if (!is_logged_in()) {
        $_SESSION['_intended'] = $_SERVER['REQUEST_URI'] ?? null;
        flash_info('Silakan masuk terlebih dahulu.');
        redirect('auth/login.php');
    }

    if ($role !== null && !has_role($role)) {
        abort(403, 'Akun Anda tidak memiliki akses ke halaman ini.');
    }

    if (user_role() === 'user' && !str_starts_with($_SERVER['REQUEST_URI'] ?? '', parse_url(url('user/'), PHP_URL_PATH))) {
        // Users are redirected to their app instead of staff area.
        if (str_contains($_SERVER['REQUEST_URI'] ?? '', '/admin/')) {
            redirect('user/home.php');
        }
    }
}

function require_guest(): void
{
    if (is_logged_in()) {
        redirect(home_for_role(user_role()));
    }
}

function require_permission(string $permission): void
{
    require_login();

    if (!user_can($permission)) {
        abort(403, 'Anda tidak memiliki izin untuk tindakan ini.');
    }
}

function home_for_role(?string $role = null): string
{
    return match ($role ?? user_role()) {
        'admin', 'operator_event' => 'admin/dashboard.php',
        'kasir' => 'admin/transactions/pos.php',
        'petugas_gate' => 'admin/transactions/scan.php',
        'user' => 'user/home.php',
        default => 'index.php',
    };
}

function is_staff(): bool
{
    return in_array(user_role(), ['admin', 'kasir', 'petugas_gate', 'operator_event'], true);
}

function assigned_event_ids(int $userId): array
{
    $stmt = db()->prepare('SELECT event_id FROM event_staff WHERE user_id = ?');
    $stmt->execute([$userId]);

    return array_map('intval', array_column($stmt->fetchAll(), 'event_id'));
}

function operator_can_manage_event(int $eventId): bool
{
    if (user_role() === 'admin') {
        return true;
    }

    if (user_role() !== 'operator_event') {
        return false;
    }

    return in_array($eventId, assigned_event_ids((int) current_user()['id']), true);
}

function visible_event_ids(): ?array
{
    if (user_role() === 'operator_event') {
        return assigned_event_ids((int) current_user()['id']);
    }

    return null;
}
