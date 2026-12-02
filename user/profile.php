<?php

require_once dirname(__DIR__) . '/config/config.php';
require_login();

$user = current_user();
$userId = (int) $user['id'];

if (is_post()) {
    csrf_verify();
    $action = (string) ($_POST['_action'] ?? '');

    if ($action === 'profile') {
        $name = trim((string) ($_POST['name'] ?? ''));
        $username = strtolower(trim((string) ($_POST['username'] ?? '')));
        $email = strtolower(trim((string) ($_POST['email'] ?? '')));
        $phone = preg_replace('/[^0-9+]/', '', (string) ($_POST['phone'] ?? ''));
        $city = trim((string) ($_POST['city'] ?? ''));
        $province = trim((string) ($_POST['province'] ?? ''));
        $bio = trim((string) ($_POST['bio'] ?? ''));
        $errors = [];

        if (mb_strlen($name) < 3) {
            $errors[] = 'Nama minimal 3 karakter.';
        }
        if (!preg_match('/^[a-z0-9_]{3,30}$/', $username)) {
            $errors[] = 'Username 3-30 karakter, hanya huruf kecil, angka, dan underscore.';
        }
        if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $errors[] = 'Format email tidak valid.';
        }
        if (strlen($phone) < 9) {
            $errors[] = 'Nomor HP minimal 9 digit.';
        }
        if (mb_strlen($bio) > 255) {
            $errors[] = 'Bio maksimal 255 karakter.';
        }

        if (!$errors) {
            $stmt = db()->prepare('SELECT COUNT(*) FROM users WHERE (email = ? OR username = ?) AND id <> ?');
            $stmt->execute([$email, $username, $userId]);
            if ((int) $stmt->fetchColumn() > 0) {
                $errors[] = 'Email atau username sudah dipakai akun lain.';
            }
        }

        $avatarPath = null;

        if (!$errors) {
            try {
                $avatarPath = upload_file('avatar', 'avatars', [
                    'image/jpeg' => 'jpg',
                    'image/png' => 'png',
                    'image/webp' => 'webp',
                ], 2_097_152);
            } catch (Throwable $e) {
                $errors[] = $e->getMessage();
            }
        }

        if (!$errors) {
            $sets = 'name = ?, username = ?, email = ?, phone = ?, city = ?, province = ?, bio = ?, updated_at = NOW()';
            $params = [$name, $username, $email, $phone ?: null, $city ?: null, $province ?: null, $bio ?: null];

            if ($avatarPath) {
                $sets .= ', avatar = ?';
                $params[] = $avatarPath;
            }

            $params[] = $userId;
            db()->prepare("UPDATE users SET $sets WHERE id = ?")->execute($params);

            db()->prepare('UPDATE visitors SET name = ?, email = ?, phone = ?, city = ?, province = ?, updated_at = NOW() WHERE user_id = ?')
                ->execute([$name, $email, $phone ?: null, $city ?: null, $province ?: null, $userId]);

            if ($avatarPath) {
                delete_upload($user['avatar']);
            }

            flash_success('Profil berhasil diperbarui.');
            log_activity('users', 'update', 'Profil diperbarui', 'user', $userId);
            redirect('user/profile.php');
        }

        foreach ($errors as $error) {
            flash_error($error);
        }

        redirect('user/profile.php');
    }

    if ($action === 'password') {
        $current = (string) ($_POST['current_password'] ?? '');
        $new = (string) ($_POST['new_password'] ?? '');
        $confirm = (string) ($_POST['new_password_confirm'] ?? '');
        $errors = [];

        if (!password_verify($current, $user['password'])) {
            $errors[] = 'Password saat ini tidak sesuai.';
        }
        if (strlen($new) < 8 || !preg_match('/[A-Za-z]/', $new) || !preg_match('/[0-9]/', $new)) {
            $errors[] = 'Password baru minimal 8 karakter dan harus mengandung huruf serta angka.';
        }
        if ($new !== $confirm) {
            $errors[] = 'Konfirmasi password baru tidak sama.';
        }

        if (!$errors) {
            db()->prepare('UPDATE users SET password = ?, must_change_password = 0, updated_at = NOW() WHERE id = ?')
                ->execute([password_hash($new, PASSWORD_DEFAULT), $userId]);
            log_activity('auth', 'password', 'Password diubah', 'user', $userId);
            flash_success('Password berhasil diubah.');
            redirect('user/profile.php');
        }

        foreach ($errors as $error) {
            flash_error($error);
        }

        redirect('user/profile.php');
    }

    if ($action === 'avatar') {
        try {
            $avatarPath = upload_file('avatar', 'avatars', [
                'image/jpeg' => 'jpg',
                'image/png' => 'png',
                'image/webp' => 'webp',
            ], 2_097_152);

            if (!$avatarPath) {
                throw new RuntimeException('Pilih foto terlebih dahulu.');
            }

            db()->prepare('UPDATE users SET avatar = ?, updated_at = NOW() WHERE id = ?')->execute([$avatarPath, $userId]);
            delete_upload($user['avatar']);
            flash_success('Foto profil diperbarui.');
        } catch (Throwable $e) {
            flash_error($e->getMessage());
        }

        redirect('user/profile.php');
    }
}

$stmt = db()->prepare('SELECT COUNT(*) FROM orders WHERE user_id = ?');
$stmt->execute([$userId]);
$orderCount = (int) $stmt->fetchColumn();

$stmt = db()->prepare('SELECT COUNT(*) FROM tickets t JOIN orders o ON o.id = t.order_id WHERE o.user_id = ?');
$stmt->execute([$userId]);
$ticketCount = (int) $stmt->fetchColumn();

$friendCount = count(friend_ids($userId));

$stmt = db()->prepare('SELECT COUNT(*) FROM community_members WHERE user_id = ?');
$stmt->execute([$userId]);
$communityCount = (int) $stmt->fetchColumn();

$stmt = db()->prepare(
    'SELECT e.*, v.name AS venue_name, v.city, MIN(ett.price) AS min_price, COALESCE(SUM(ett.sold_count), 0) AS sold_count,
            COALESCE(SUM(ett.quota), 0) AS quota, GROUP_CONCAT(DISTINCT a.name SEPARATOR ", ") AS artists
     FROM favorites f
     JOIN events e ON e.id = f.event_id
     JOIN venues v ON v.id = e.venue_id
     LEFT JOIN event_ticket_types ett ON ett.event_id = e.id
     LEFT JOIN event_artists ea ON ea.event_id = e.id
     LEFT JOIN artists a ON a.id = ea.artist_id
     WHERE f.user_id = ? GROUP BY e.id ORDER BY MAX(f.created_at) DESC LIMIT 6'
);
$stmt->execute([$userId]);
$favorites = $stmt->fetchAll();

$pageTitle = 'Profil Saya';
$active = 'profile';
require APP_ROOT . '/includes/layouts/user_header.php';
?>
<div class="flex flex-col gap-3 sm:flex-row sm:items-end sm:justify-between">
    <div>
        <p class="section-eyebrow">Akun saya</p>
        <h1 class="mt-1 text-2xl font-bold tracking-tight sm:text-3xl">Profil & preferensi</h1>
        <p class="mt-1 text-sm text-muted">Kelola data akun, keamanan, dan konser favoritmu.</p>
    </div>
    <a href="<?= e(url('user/orders.php')) ?>" class="btn-outline btn-sm self-start"><?= icon('receipt', 'h-4 w-4') ?> Riwayat pesanan</a>
</div>

<?php if ((int) $user['must_change_password'] === 1): ?>
    <div class="mt-4 rounded-2xl border border-amber-200 bg-amber-50 px-4 py-3 text-sm font-medium text-amber-900">
        <?= icon('shield', 'inline h-4 w-4') ?> Password kamu masih password awal. Segera ganti melalui form keamanan di bawah.
    </div>
<?php endif; ?>

<div class="mt-5 grid gap-5 lg:grid-cols-[.85fr_1.15fr] lg:items-start">
    <aside class="space-y-4">
        <div class="card overflow-hidden">
            <div class="relative h-28 bg-brand-deep">
                <div class="absolute inset-0 bg-grid opacity-30"></div>
                <div class="absolute -right-6 -top-6 h-32 w-32 rounded-full bg-pink/25 blur-2xl"></div>
            </div>
            <div class="relative px-5 pb-5">
                <div class="-mt-10 flex items-end justify-between">
                    <?= avatar($user, 'h-20 w-20 text-xl ring-4 ring-white') ?>
                    <span class="badge bg-brand-100 text-brand-800"><?= e(role_label($user['role'])) ?></span>
                </div>
                <h2 class="mt-3 text-lg font-bold"><?= e($user['name']) ?></h2>
                <p class="text-xs text-muted">@<?= e($user['username']) ?> · <?= e($user['email']) ?></p>
                <?php if ($user['bio']): ?><p class="mt-2 text-xs leading-relaxed text-muted"><?= e($user['bio']) ?></p><?php endif; ?>
                <p class="mt-2 flex items-center gap-1 text-[11px] text-muted"><?= icon('map-pin', 'h-3.5 w-3.5') ?> <?= e(($user['city'] ?: 'Kota belum diisi') . ($user['province'] ? ', ' . $user['province'] : '')) ?></p>

                <form method="post" enctype="multipart/form-data" class="mt-4 flex items-center gap-2">
                    <?= csrf_field() ?>
                    <input type="hidden" name="_action" value="avatar">
                    <input type="file" name="avatar" accept="image/jpeg,image/png,image/webp" class="block w-full text-[10px] text-muted file:mr-2 file:rounded-lg file:border-0 file:bg-brand-100 file:px-2.5 file:py-1.5 file:text-[10px] file:font-semibold file:text-brand-800" required>
                    <button type="submit" class="btn-secondary btn-sm shrink-0">Upload</button>
                </form>
            </div>
        </div>

        <div class="grid grid-cols-2 gap-3">
            <?php foreach ([
                ['ticket', $ticketCount, 'Tiket'],
                ['receipt', $orderCount, 'Pesanan'],
                ['users', $friendCount, 'Teman'],
                ['globe', $communityCount, 'Komunitas'],
            ] as $stat): ?>
                <div class="card p-4">
                    <span class="flex h-8 w-8 items-center justify-center rounded-xl bg-brand-100 text-brand-700"><?= icon($stat[0], 'h-4 w-4') ?></span>
                    <p class="mt-2 text-xl font-bold leading-none"><?= number_format((int) $stat[1], 0, ',', '.') ?></p>
                    <p class="mt-1 text-[10px] font-semibold uppercase tracking-wide text-muted"><?= e($stat[2]) ?></p>
                </div>
            <?php endforeach; ?>
        </div>

        <div class="card card-pad">
            <h2 class="text-sm font-bold">Keamanan akun</h2>
            <p class="mt-1 text-[11px] text-muted">Login terakhir <?= e(format_datetime($user['last_login_at'])) ?></p>
            <form method="post" class="mt-3 space-y-3">
                <?= csrf_field() ?>
                <input type="hidden" name="_action" value="password">
                <div>
                    <label class="label" for="current_password">Password saat ini</label>
                    <input type="password" id="current_password" name="current_password" class="input" required autocomplete="current-password">
                </div>
                <div>
                    <label class="label" for="new_password">Password baru</label>
                    <input type="password" id="new_password" name="new_password" class="input" required minlength="8" autocomplete="new-password">
                    <p class="hint">Min. 8 karakter, kombinasi huruf dan angka.</p>
                </div>
                <div>
                    <label class="label" for="new_password_confirm">Ulangi password baru</label>
                    <input type="password" id="new_password_confirm" name="new_password_confirm" class="input" required autocomplete="new-password">
                </div>
                <button type="submit" class="btn-primary btn-sm w-full"><?= icon('lock', 'h-4 w-4') ?> Ganti password</button>
            </form>
        </div>
    </aside>

    <div class="space-y-5">
        <form method="post" class="card card-pad">
            <?= csrf_field() ?>
            <input type="hidden" name="_action" value="profile">
            <div class="flex items-center gap-2"><span class="flex h-8 w-8 items-center justify-center rounded-xl bg-brand-100 text-brand-700"><?= icon('user', 'h-4 w-4') ?></span><h2 class="text-sm font-bold">Data profil</h2></div>
            <div class="mt-4 grid gap-4 sm:grid-cols-2">
                <div class="sm:col-span-2">
                    <label class="label" for="name">Nama lengkap</label>
                    <input type="text" id="name" name="name" value="<?= e($user['name']) ?>" class="input" required>
                </div>
                <div>
                    <label class="label" for="username">Username</label>
                    <input type="text" id="username" name="username" value="<?= e($user['username']) ?>" class="input" required pattern="[a-z0-9_]{3,30}">
                </div>
                <div>
                    <label class="label" for="phone">Nomor HP</label>
                    <input type="tel" id="phone" name="phone" value="<?= e($user['phone']) ?>" class="input" required>
                </div>
                <div class="sm:col-span-2">
                    <label class="label" for="email">Email</label>
                    <input type="email" id="email" name="email" value="<?= e($user['email']) ?>" class="input" required>
                </div>
                <div>
                    <label class="label" for="city">Kota</label>
                    <input type="text" id="city" name="city" value="<?= e($user['city']) ?>" class="input" placeholder="Jakarta">
                </div>
                <div>
                    <label class="label" for="province">Provinsi</label>
                    <input type="text" id="province" name="province" value="<?= e($user['province']) ?>" class="input" placeholder="DKI Jakarta">
                </div>
                <div class="sm:col-span-2">
                    <label class="label" for="bio">Bio</label>
                    <textarea id="bio" name="bio" rows="3" maxlength="255" class="input" placeholder="Ceritakan selera musikmu..."><?= e($user['bio']) ?></textarea>
                </div>
            </div>
            <div class="mt-5 flex flex-wrap items-center gap-2 border-t border-line pt-4">
                <button type="submit" class="btn-primary"><?= icon('save', 'h-4 w-4') ?> Simpan perubahan</button>
                <a href="<?= e(url('user/home.php')) ?>" class="btn-ghost">Batal</a>
            </div>
        </form>

        <div>
            <div class="flex items-end justify-between">
                <div><p class="section-eyebrow">Disimpan</p><h2 class="section-title mt-0.5">Konser favorit</h2></div>
                <a href="<?= e(url('user/search.php')) ?>" class="text-xs font-bold text-brand-700 hover:underline">Tambah favorit</a>
            </div>
            <div class="mt-4 grid grid-cols-2 gap-3 sm:grid-cols-3">
                <?php foreach ($favorites as $event): ?>
                    <?php require APP_ROOT . '/includes/partials/event-card.php'; ?>
                <?php endforeach; ?>
            </div>
            <?php if (!$favorites): ?>
                <div class="empty-state mt-4">
                    <span class="flex h-12 w-12 items-center justify-center rounded-2xl bg-brand-100 text-brand-600"><?= icon('heart', 'h-6 w-6') ?></span>
                    <p class="mt-3 text-sm font-bold">Belum ada favorit</p>
                    <p class="mt-1 text-xs text-muted">Tekan ikon hati di halaman event untuk menyimpannya di sini.</p>
                </div>
            <?php endif; ?>
        </div>
    </div>
</div>
<?php require APP_ROOT . '/includes/layouts/user_footer.php'; ?>
