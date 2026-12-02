<?php

require_once dirname(__DIR__) . '/config/config.php';

require_guest();

$errors = [];
$old = ['name' => '', 'username' => '', 'email' => '', 'phone' => '', 'city' => ''];

if (is_post()) {
    csrf_verify();

    $old = [
        'name' => trim((string) ($_POST['name'] ?? '')),
        'username' => strtolower(trim((string) ($_POST['username'] ?? ''))),
        'email' => strtolower(trim((string) ($_POST['email'] ?? ''))),
        'phone' => preg_replace('/[^0-9+]/', '', (string) ($_POST['phone'] ?? '')),
        'city' => trim((string) ($_POST['city'] ?? '')),
    ];
    $password = (string) ($_POST['password'] ?? '');
    $confirm = (string) ($_POST['password_confirm'] ?? '');
    $terms = isset($_POST['terms']);

    if (mb_strlen($old['name']) < 3) {
        $errors[] = 'Nama minimal 3 karakter.';
    }
    if (!preg_match('/^[a-z0-9_]{3,30}$/', $old['username'])) {
        $errors[] = 'Username 3-30 karakter, hanya huruf kecil, angka, dan underscore.';
    }
    if (!filter_var($old['email'], FILTER_VALIDATE_EMAIL)) {
        $errors[] = 'Format email tidak valid.';
    }
    if (strlen($old['phone']) < 9) {
        $errors[] = 'Nomor HP minimal 9 digit.';
    }
    if (strlen($password) < 8 || !preg_match('/[A-Za-z]/', $password) || !preg_match('/[0-9]/', $password)) {
        $errors[] = 'Password minimal 8 karakter dan harus mengandung huruf serta angka.';
    }
    if ($password !== $confirm) {
        $errors[] = 'Konfirmasi password tidak sama.';
    }
    if (!$terms) {
        $errors[] = 'Kamu harus menyetujui syarat dan ketentuan.';
    }

    if (!$errors) {
        $stmt = db()->prepare('SELECT COUNT(*) FROM users WHERE email = ? OR username = ?');
        $stmt->execute([$old['email'], $old['username']]);
        if ((int) $stmt->fetchColumn() > 0) {
            $errors[] = 'Email atau username sudah terdaftar.';
        }
    }

    if (!$errors) {
        try {
            $pdo = db();
            $pdo->beginTransaction();
            $roleId = (int) $pdo->query("SELECT id FROM roles WHERE name = 'user' LIMIT 1")->fetchColumn();
            $stmt = $pdo->prepare(
                'INSERT INTO users (role_id, name, username, email, phone, password, city, status, created_at, updated_at)
                 VALUES (?, ?, ?, ?, ?, ?, ?, "active", NOW(), NOW())'
            );
            $stmt->execute([
                $roleId,
                $old['name'],
                $old['username'],
                $old['email'],
                $old['phone'],
                password_hash($password, PASSWORD_DEFAULT),
                $old['city'] ?: null,
            ]);
            $userId = (int) $pdo->lastInsertId();

            $pdo->prepare(
                'INSERT INTO visitors (user_id, name, email, phone, city, created_at, updated_at) VALUES (?, ?, ?, ?, ?, NOW(), NOW())'
            )->execute([$userId, $old['name'], $old['email'], $old['phone'], $old['city'] ?: null]);

            $pdo->commit();

            $stmt = $pdo->prepare('SELECT u.*, r.name AS role, r.label AS role_label FROM users u JOIN roles r ON r.id = u.role_id WHERE u.id = ?');
            $stmt->execute([$userId]);
            $user = $stmt->fetch();

            login_user($user);
            notify($userId, 'Selamat datang di Concert Buddy', 'Lengkapi profil dan temukan konser pertamamu.', 'system', 'user/home.php');
            flash_success('Akun berhasil dibuat. Selamat datang, ' . $user['name'] . '!');
            redirect('user/home.php');
        } catch (Throwable $e) {
            if (isset($pdo) && $pdo->inTransaction()) {
                $pdo->rollBack();
            }
            $errors[] = 'Registrasi gagal. Coba lagi atau gunakan email lain.';
        }
    }
}

foreach ($errors as $error) {
    flash_error($error);
}

$authTitle = 'Buat akun baru';
$authSubtitle = 'Gabung Concert Buddy';
require APP_ROOT . '/includes/layouts/auth_header.php';
?>
<form method="post" class="card space-y-4 p-6 shadow-soft sm:p-7">
    <?= csrf_field() ?>
    <div class="grid gap-4 sm:grid-cols-2">
        <div class="sm:col-span-2">
            <label class="label" for="name">Nama lengkap</label>
            <input type="text" id="name" name="name" value="<?= e($old['name']) ?>" class="input" placeholder="Nama kamu" required autofocus>
        </div>
        <div>
            <label class="label" for="username">Username</label>
            <input type="text" id="username" name="username" value="<?= e($old['username']) ?>" class="input" placeholder="username" required pattern="[a-z0-9_]{3,30}">
        </div>
        <div>
            <label class="label" for="phone">Nomor HP</label>
            <input type="tel" id="phone" name="phone" value="<?= e($old['phone']) ?>" class="input" placeholder="0812xxxxxxx" required>
        </div>
        <div class="sm:col-span-2">
            <label class="label" for="email">Email</label>
            <input type="email" id="email" name="email" value="<?= e($old['email']) ?>" class="input" placeholder="nama@email.com" required>
        </div>
        <div class="sm:col-span-2">
            <label class="label" for="city">Kota</label>
            <input type="text" id="city" name="city" value="<?= e($old['city']) ?>" class="input" placeholder="Jakarta">
        </div>
        <div>
            <label class="label" for="password">Password</label>
            <div class="relative">
                <input type="password" id="password" name="password" class="input pr-10" placeholder="Min. 8 karakter" required autocomplete="new-password">
                <button type="button" class="absolute right-2 top-1/2 -translate-y-1/2 rounded-lg p-2 text-muted hover:bg-brand-50" data-toggle-password="password" aria-label="Tampilkan password"><?= icon('eye', 'h-4 w-4') ?></button>
            </div>
        </div>
        <div>
            <label class="label" for="password_confirm">Ulangi password</label>
            <input type="password" id="password_confirm" name="password_confirm" class="input" placeholder="Ulangi password" required autocomplete="new-password">
        </div>
    </div>
    <label class="flex items-start gap-2.5 text-xs leading-relaxed text-muted">
        <input type="checkbox" name="terms" class="mt-0.5 h-4 w-4 rounded border-brand-300 text-brand-700 focus:ring-brand-500" required>
        <span>Saya setuju dengan <span class="font-semibold text-brand-700">Syarat & Ketentuan</span> serta kebijakan privasi Concert Buddy.</span>
    </label>
    <button type="submit" class="btn-primary btn-lg w-full">Daftar sekarang <?= icon('arrow-right', 'h-4 w-4') ?></button>
</form>
<p class="mt-6 text-center text-sm text-muted">Sudah punya akun? <a class="link" href="<?= e(url('auth/login.php')) ?>">Masuk di sini</a></p>
<?php require APP_ROOT . '/includes/layouts/auth_footer.php'; ?>
