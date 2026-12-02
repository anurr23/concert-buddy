<?php

require_once dirname(__DIR__, 2) . '/config/config.php';

crud_run([
    'title' => 'User & Hak Akses',
    'subtitle' => 'Kelola akun staf dan pengunjung beserta role aksesnya.',
    'permission' => 'users.manage',
    'module' => 'users',
    'table' => 'users',
    'singular' => 'User',
    'upload_dir' => 'avatars',
    'per_page' => 20,
    'no_delete' => true,
    'search_sql' => ['u.name', 'u.username', 'u.email'],
    'count_query' => 'SELECT COUNT(*) FROM users u',
    'list_query' => 'SELECT u.*, r.name AS role, r.label AS role_label,
        (SELECT COUNT(*) FROM orders o WHERE o.user_id = u.id) AS order_count
        FROM users u JOIN roles r ON r.id = u.role_id',
    'order' => 'FIELD(r.name, "admin","operator_event","kasir","petugas_gate","user"), u.name ASC',
    'fields' => [
        ['name' => 'name', 'label' => 'Nama lengkap', 'required' => true],
        ['name' => 'username', 'label' => 'Username', 'required' => true, 'help' => 'Huruf kecil, angka, underscore.'],
        ['name' => 'email', 'label' => 'Email', 'type' => 'email', 'required' => true],
        ['name' => 'phone', 'label' => 'Nomor HP'],
        ['name' => 'role_id', 'label' => 'Role', 'type' => 'select', 'options_sql' => 'SELECT id, label AS name FROM roles ORDER BY FIELD(name, "admin","operator_event","kasir","petugas_gate","user")', 'required' => true],
        ['name' => 'status', 'label' => 'Status akun', 'type' => 'select', 'options' => ['active' => 'Aktif', 'inactive' => 'Nonaktif'], 'default' => 'active'],
        ['name' => 'password', 'label' => 'Password', 'type' => 'password', 'help' => 'Kosongkan saat edit jika tidak ingin mengganti. Minimal 6 karakter.'],
        ['name' => 'must_change_password', 'label' => 'Wajib ganti password', 'type' => 'checkbox', 'checkbox_label' => 'Minta user mengganti password saat login berikutnya', 'default' => 1],
        ['name' => 'city', 'label' => 'Kota'],
        ['name' => 'province', 'label' => 'Provinsi'],
        ['name' => 'avatar', 'label' => 'Avatar', 'type' => 'file', 'help' => 'JPG/PNG/WebP maks 2 MB.'],
    ],
    'before_save' => function (array $data, ?int $id): array {
        $pdo = db();
        $selfId = (int) current_user()['id'];

        if (!$id && empty($data['password'])) {
            throw new RuntimeException('Password wajib diisi untuk user baru.');
        }

        if (!preg_match('/^[a-z0-9_]{3,30}$/', (string) $data['username'])) {
            throw new RuntimeException('Username 3-30 karakter, hanya huruf kecil, angka, dan underscore.');
        }

        $stmt = $pdo->prepare('SELECT COUNT(*) FROM users WHERE (username = ? OR email = ?) AND id <> ?');
        $stmt->execute([$data['username'], $data['email'], $id ?? 0]);
        if ((int) $stmt->fetchColumn() > 0) {
            throw new RuntimeException('Username atau email sudah dipakai user lain.');
        }

        if ($id !== null && $id === $selfId && ($data['status'] ?? 'active') !== 'active') {
            throw new RuntimeException('Kamu tidak dapat menonaktifkan akun sendiri.');
        }

        $stmt = $pdo->prepare('SELECT name FROM roles WHERE id = ?');
        $stmt->execute([(int) $data['role_id']]);
        if (!$stmt->fetchColumn()) {
            throw new RuntimeException('Role tidak valid.');
        }

        return $data;
    },
    'after_save' => function (int $id, array $data): void {
        $pdo = db();
        $stmt = $pdo->prepare('SELECT u.name, u.email, u.phone, u.city, u.province, r.name AS role FROM users u JOIN roles r ON r.id = u.role_id WHERE u.id = ?');
        $stmt->execute([$id]);
        $user = $stmt->fetch();

        if (!$user || $user['role'] !== 'user') {
            return;
        }

        $stmt = $pdo->prepare('SELECT id FROM visitors WHERE user_id = ?');
        $stmt->execute([$id]);

        if ($stmt->fetchColumn()) {
            $pdo->prepare('UPDATE visitors SET name = ?, email = ?, phone = ?, city = ?, province = ?, updated_at = NOW() WHERE user_id = ?')
                ->execute([$user['name'], $user['email'], $user['phone'], $user['city'], $user['province'], $id]);
        } else {
            $pdo->prepare('INSERT INTO visitors (user_id, name, email, phone, city, province, created_at) VALUES (?, ?, ?, ?, ?, ?, NOW())')
                ->execute([$id, $user['name'], $user['email'], $user['phone'], $user['city'], $user['province']]);
        }
    },
    'list_columns' => [
        ['label' => 'User', 'render' => fn ($row) => '<div class="flex items-center gap-2.5">' . avatar($row, 'h-9 w-9') . '<div><p class="text-xs font-bold">' . e($row['name']) . '</p><p class="text-[10px] text-muted">@' . e($row['username']) . ' · ' . e($row['email']) . '</p></div></div>'],
        ['label' => 'Role', 'render' => fn ($row) => '<span class="badge bg-brand-100 text-brand-800">' . e($row['role_label']) . '</span>'],
        ['label' => 'Aktivitas', 'render' => fn ($row) => '<div><p class="text-xs">' . (int) $row['order_count'] . ' order</p><p class="text-[10px] text-muted">Login ' . e($row['last_login_at'] ? format_datetime($row['last_login_at']) : 'belum pernah') . '</p></div>'],
        ['label' => 'Status', 'render' => fn ($row) => status_badge($row['status'])],
    ],
]);
