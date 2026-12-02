<?php

require_once dirname(__DIR__) . '/config/config.php';

require_guest();

$errors = [];
$identifier = '';

if (is_post()) {
    csrf_verify();

    $identifier = trim((string) ($_POST['identifier'] ?? ''));
    $password = (string) ($_POST['password'] ?? '');
    $attempts = (int) ($_SESSION['_login_attempts'] ?? 0);
    $lockedUntil = (int) ($_SESSION['_login_locked_until'] ?? 0);

    if ($lockedUntil > time()) {
        $errors[] = 'Terlalu banyak percobaan. Coba lagi dalam ' . ceil(($lockedUntil - time()) / 60) . ' menit.';
    } elseif ($identifier === '' || $password === '') {
        $errors[] = 'Email/username dan password wajib diisi.';
    } else {
        $stmt = db()->prepare(
            'SELECT u.*, r.name AS role, r.label AS role_label
             FROM users u JOIN roles r ON r.id = u.role_id
             WHERE (u.email = ? OR u.username = ?) LIMIT 1'
        );
        $stmt->execute([$identifier, $identifier]);
        $user = $stmt->fetch();

        if (!$user || !password_verify($password, $user['password'])) {
            $_SESSION['_login_attempts'] = $attempts + 1;
            if ($_SESSION['_login_attempts'] >= 6) {
                $_SESSION['_login_locked_until'] = time() + 300;
                $_SESSION['_login_attempts'] = 0;
            }
            $errors[] = 'Email/username atau password salah.';
        } elseif ($user['status'] !== 'active') {
            $errors[] = 'Akun kamu dinonaktifkan. Hubungi admin.';
        } else {
            unset($_SESSION['_login_attempts'], $_SESSION['_login_locked_until']);
            login_user($user);

            if ($user['must_change_password']) {
                flash_info('Demi keamanan, segera ganti password awal kamu di halaman profil.');
            }

            $intended = $_SESSION['_intended'] ?? null;
            unset($_SESSION['_intended']);

            if ($intended && str_contains((string) $intended, BASE_PATH)) {
                header('Location: ' . $intended);
                exit;
            }

            flash_success('Selamat datang kembali, ' . $user['name'] . '!');
            redirect(home_for_role($user['role']));
        }
    }
}

foreach ($errors as $error) {
    flash_error($error);
}

$authTitle = 'Masuk ke Concert Buddy';
$authSubtitle = 'Selamat datang kembali';
require APP_ROOT . '/includes/layouts/auth_header.php';
?>
<form method="post" class="card space-y-4 p-6 shadow-soft sm:p-7">
    <?= csrf_field() ?>
    <div>
        <label class="label" for="identifier">Email atau username</label>
        <div class="relative">
            <span class="pointer-events-none absolute left-3.5 top-1/2 -translate-y-1/2 text-muted"><?= icon('mail', 'h-4 w-4') ?></span>
            <input type="text" id="identifier" name="identifier" value="<?= e($identifier) ?>" class="input pl-10" placeholder="nama@email.com" required autofocus autocomplete="username">
        </div>
    </div>
    <div>
        <div class="flex items-center justify-between">
            <label class="label" for="password">Password</label>
            <span class="mb-1.5 text-[11px] text-muted">Min. 8 karakter</span>
        </div>
        <div class="relative">
            <span class="pointer-events-none absolute left-3.5 top-1/2 -translate-y-1/2 text-muted"><?= icon('lock', 'h-4 w-4') ?></span>
            <input type="password" id="password" name="password" class="input px-10" placeholder="••••••••" required autocomplete="current-password">
            <button type="button" class="absolute right-2 top-1/2 -translate-y-1/2 rounded-lg p-2 text-muted hover:bg-brand-50" data-toggle-password="password" aria-label="Tampilkan password"><?= icon('eye', 'h-4 w-4') ?></button>
        </div>
    </div>
    <label class="flex items-center gap-2 text-xs font-medium text-muted">
        <input type="checkbox" name="remember" class="h-4 w-4 rounded border-brand-300 text-brand-700 focus:ring-brand-500">
        Ingat saya di perangkat ini
    </label>
    <button type="submit" class="btn-primary btn-lg w-full">Masuk <?= icon('arrow-right', 'h-4 w-4') ?></button>
</form>

<div class="mt-5 rounded-2xl border border-brand-200 bg-white/70 p-4">
    <p class="flex items-center gap-2 text-xs font-bold text-brand-800"><?= icon('sparkles', 'h-4 w-4') ?> Akun demo</p>
    <div class="mt-3 grid grid-cols-2 gap-2">
        <?php foreach ([
            ['Admin', 'admin@concertbuddy.test', 'Admin123!'],
            ['Kasir', 'kasir@concertbuddy.test', 'Kasir123!'],
            ['Gate', 'gate@concertbuddy.test', 'Gate123!'],
            ['User', 'budi@concertbuddy.test', 'User123!'],
        ] as $demo): ?>
            <button type="button" class="rounded-xl border border-line bg-white px-3 py-2 text-left text-[11px] transition hover:border-brand-300 hover:bg-brand-50" data-demo-login data-user="<?= e($demo[1]) ?>" data-pass="<?= e($demo[2]) ?>">
                <span class="block font-bold text-ink"><?= e($demo[0]) ?></span>
                <span class="block truncate text-muted"><?= e($demo[1]) ?></span>
            </button>
        <?php endforeach; ?>
    </div>
</div>

<p class="mt-6 text-center text-sm text-muted">Belum punya akun? <a class="link" href="<?= e(url('auth/register.php')) ?>">Daftar gratis</a></p>
<?php
$extraScripts = '<script>document.querySelectorAll("[data-demo-login]").forEach(b=>b.addEventListener("click",()=>{document.getElementById("identifier").value=b.dataset.user;document.getElementById("password").value=b.dataset.pass;}));</script>';
require APP_ROOT . '/includes/layouts/auth_footer.php';
