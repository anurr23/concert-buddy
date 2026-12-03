<?php

require_once dirname(__DIR__) . '/config/config.php';
require_permission('settings.manage');

$pdo = db();
$user = current_user();

$settingFields = [
    'general' => [
        'label' => 'Identitas situs',
        'icon' => 'settings',
        'fields' => [
            ['key' => 'site_name', 'label' => 'Nama situs', 'type' => 'text', 'required' => true],
            ['key' => 'site_tagline', 'label' => 'Tagline', 'type' => 'text'],
            ['key' => 'contact_email', 'label' => 'Email kontak', 'type' => 'email'],
            ['key' => 'contact_phone', 'label' => 'Telepon kontak', 'type' => 'text'],
            ['key' => 'address', 'label' => 'Alamat', 'type' => 'textarea'],
        ],
    ],
    'social' => [
        'label' => 'Media sosial',
        'icon' => 'share',
        'fields' => [
            ['key' => 'instagram', 'label' => 'Instagram', 'type' => 'text', 'placeholder' => '@concertbuddy'],
        ],
    ],
    'transaction' => [
        'label' => 'Aturan transaksi',
        'icon' => 'receipt',
        'fields' => [
            ['key' => 'ticket_expiry_minutes', 'label' => 'Batas bayar (menit)', 'type' => 'number', 'min' => 5, 'max' => 1440],
            ['key' => 'max_tickets_per_order', 'label' => 'Maks. tiket per order', 'type' => 'number', 'min' => 1, 'max' => 20],
            ['key' => 'refund_window_days', 'label' => 'Jendela refund (hari)', 'type' => 'number', 'min' => 0, 'max' => 90],
        ],
    ],
];

if (is_post()) {
    csrf_verify();
    $action = (string) ($_POST['_action'] ?? '');

    try {
        if ($action === 'save_settings') {
            $pdo->beginTransaction();

            foreach ($settingFields as $groupKey => $group) {
                foreach ($group['fields'] as $field) {
                    $key = $field['key'];

                    if (!array_key_exists($key, $_POST)) {
                        continue;
                    }

                    $value = trim((string) $_POST[$key]);

                    if (!empty($field['required']) && $value === '') {
                        throw new RuntimeException($field['label'] . ' wajib diisi.');
                    }

                    if (($field['type'] ?? '') === 'email' && $value !== '' && !filter_var($value, FILTER_VALIDATE_EMAIL)) {
                        throw new RuntimeException('Format email kontak tidak valid.');
                    }

                    if (($field['type'] ?? '') === 'number') {
                        $value = (string) max((int) ($field['min'] ?? 0), min((int) ($field['max'] ?? 100000), (int) $value));
                    }

                    $pdo->prepare(
                        'INSERT INTO settings (setting_key, setting_value, group_name, updated_at) VALUES (?, ?, ?, NOW())
                         ON DUPLICATE KEY UPDATE setting_value = VALUES(setting_value), group_name = VALUES(group_name), updated_at = NOW()'
                    )->execute([$key, $value, $groupKey]);
                }
            }

            $pdo->commit();
            log_activity('settings', 'update', 'Perbarui pengaturan umum');
            flash_success('Pengaturan berhasil disimpan.');
        }

        if ($action === 'save_app_icon') {
            $oldIcon = (string) setting('app_icon', '');

            $newIcon = upload_file(
                'app_icon',
                'branding',
                [
                    'image/jpeg' => 'jpg',
                    'image/png' => 'png',
                    'image/webp' => 'webp',
                ],
                1_048_576
            );

            if (!$newIcon) {
                throw new RuntimeException('Pilih file ikon terlebih dahulu.');
            }

            try {
                $pdo->prepare(
                    'INSERT INTO settings (setting_key, setting_value, group_name, updated_at) VALUES (?, ?, ?, NOW())
                     ON DUPLICATE KEY UPDATE setting_value = VALUES(setting_value), group_name = VALUES(group_name), updated_at = NOW()'
                )->execute(['app_icon', $newIcon, 'general']);
            } catch (Throwable $e) {
                delete_upload($newIcon);
                throw $e;
            }

            if ($oldIcon !== '') {
                delete_upload($oldIcon);
            }

            log_activity('settings', 'update', 'Perbarui ikon aplikasi');
            flash_success('Ikon aplikasi berhasil diperbarui.');
        }

        if ($action === 'reset_app_icon') {
            $oldIcon = (string) setting('app_icon', '');

            $pdo->prepare(
                'INSERT INTO settings (setting_key, setting_value, group_name, updated_at) VALUES (?, ?, ?, NOW())
                 ON DUPLICATE KEY UPDATE setting_value = VALUES(setting_value), group_name = VALUES(group_name), updated_at = NOW()'
            )->execute(['app_icon', '', 'general']);

            delete_upload($oldIcon);
            log_activity('settings', 'update', 'Kembalikan ikon aplikasi ke default');
            flash_success('Ikon aplikasi kembali ke default.');
        }

        if ($action === 'save_permissions') {
            $roleId = (int) ($_POST['role_id'] ?? 0);
            $permissionIds = array_values(array_unique(array_map('intval', (array) ($_POST['permissions'] ?? []))));

            $stmt = $pdo->prepare('SELECT name, label FROM roles WHERE id = ?');
            $stmt->execute([$roleId]);
            $role = $stmt->fetch();

            if (!$role) {
                throw new RuntimeException('Role tidak ditemukan.');
            }

            if ($role['name'] === 'admin') {
                throw new RuntimeException('Hak akses admin dikunci dan tidak dapat diubah.');
            }

            $allowed = $pdo->query('SELECT id FROM permissions')->fetchAll(PDO::FETCH_COLUMN);
            $allowed = array_map('intval', $allowed);
            $permissionIds = array_values(array_intersect($permissionIds, $allowed));

            $pdo->beginTransaction();
            $pdo->prepare('DELETE FROM role_permissions WHERE role_id = ?')->execute([$roleId]);

            $insert = $pdo->prepare('INSERT INTO role_permissions (role_id, permission_id) VALUES (?, ?)');
            foreach ($permissionIds as $permissionId) {
                $insert->execute([$roleId, $permissionId]);
            }

            $pdo->commit();
            log_activity('settings', 'permissions', 'Perbarui hak akses role ' . $role['label']);
            flash_success('Hak akses ' . $role['label'] . ' diperbarui.');
        }
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        flash_error($e->getMessage());
    }

    redirect('admin/settings.php' . (isset($_POST['tab']) ? '?tab=' . urlencode((string) $_POST['tab']) : ''));
}

$settings = [];
foreach ($pdo->query('SELECT setting_key, setting_value, group_name FROM settings ORDER BY setting_key')->fetchAll() as $row) {
    $settings[$row['setting_key']] = $row['setting_value'];
}

$customAppIcon = media((string) ($settings['app_icon'] ?? ''));
$appIconPreview = $customAppIcon ?: asset('img/app-icon.svg');

$roles = $pdo->query('SELECT * FROM roles ORDER BY FIELD(name, "admin","operator_event","kasir","petugas_gate","user")')->fetchAll();
$permissions = $pdo->query('SELECT * FROM permissions ORDER BY module, name')->fetchAll();
$rolePermissionRows = $pdo->query('SELECT role_id, permission_id FROM role_permissions')->fetchAll();
$rolePermissions = [];

foreach ($rolePermissionRows as $row) {
    $rolePermissions[(int) $row['role_id']][(int) $row['permission_id']] = true;
}

$permissionGroups = [];
foreach ($permissions as $permission) {
    $permissionGroups[$permission['module']][] = $permission;
}

$counts = [];
foreach ($roles as $role) {
    $counts[(int) $role['id']] = count($rolePermissions[(int) $role['id']] ?? []);
}

$tab = (string) ($_GET['tab'] ?? 'general');
$tab = in_array($tab, ['general', 'permissions', 'system'], true) ? $tab : 'general';

$dbName = env_required('DB_DATABASE');
$lastMigration = $pdo->query('SELECT migration, executed_at FROM schema_migrations ORDER BY id DESC LIMIT 1')->fetch();
$tableCount = (int) $pdo->query('SELECT COUNT(*) FROM information_schema.tables WHERE table_schema = DATABASE()')->fetchColumn();

$pageTitle = 'Pengaturan';
$pageSubtitle = 'Konfigurasi situs, aturan transaksi, dan hak akses role.';
$active = 'admin/settings';
require APP_ROOT . '/includes/layouts/admin_header.php';
?>
<div class="mb-5 flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
    <div>
        <p class="section-eyebrow">Sistem</p>
        <h2 class="text-xl font-bold sm:text-2xl">Pengaturan</h2>
        <p class="mt-0.5 text-xs text-muted">Perubahan berlaku langsung untuk seluruh pengguna.</p>
    </div>
</div>

<div class="nav-scroll">
    <?php foreach (['general' => 'Umum & transaksi', 'permissions' => 'Role & hak akses', 'system' => 'Informasi sistem'] as $key => $label): ?>
        <a href="<?= e(url('admin/settings.php?tab=' . $key)) ?>" class="chip <?= $tab === $key ? 'chip-active' : '' ?>"><?= e($label) ?></a>
    <?php endforeach; ?>
</div>

<?php if ($tab === 'general'): ?>
    <div class="card card-pad mt-4">
        <div class="flex flex-col gap-4 lg:flex-row lg:items-center lg:justify-between">
            <div class="flex items-start gap-4">
                <img src="<?= e($appIconPreview) ?>" alt="Ikon aplikasi" class="h-16 w-16 shrink-0 rounded-2xl object-cover shadow-sm ring-1 ring-line">
                <div class="min-w-0">
                    <h3 class="text-sm font-bold">Ikon aplikasi</h3>
                    <p class="mt-1 max-w-md text-xs text-muted">Dipakai untuk favicon, logo, dan loader. Unggah PNG/WebP transparan minimal 128 x 128 px, maksimal 1 MB.</p>
                    <p class="mt-1 text-[10px] font-semibold <?= $customAppIcon ? 'text-emerald-600' : 'text-muted' ?>"><?= $customAppIcon ? 'Ikon kustom aktif' : 'Menggunakan ikon default' ?></p>
                </div>
            </div>
            <div class="flex flex-wrap items-end gap-2">
                <form method="post" enctype="multipart/form-data" class="flex flex-wrap items-end gap-2">
                    <?= csrf_field() ?>
                    <input type="hidden" name="_action" value="save_app_icon">
                    <input type="hidden" name="tab" value="general">
                    <div>
                        <label class="label" for="app-icon-file">Upload ikon baru</label>
                        <input type="file" id="app-icon-file" name="app_icon" accept="image/jpeg,image/png,image/webp" class="input file:mr-3 file:rounded-lg file:border-0 file:bg-brand-100 file:px-3 file:py-1.5 file:text-xs file:font-bold file:text-brand-700" required>
                    </div>
                    <button type="submit" class="btn-primary btn-sm"><?= icon('upload', 'h-4 w-4') ?> Upload</button>
                </form>
                <?php if ($customAppIcon): ?>
                    <form method="post">
                        <?= csrf_field() ?>
                        <input type="hidden" name="_action" value="reset_app_icon">
                        <input type="hidden" name="tab" value="general">
                        <button type="submit" class="btn-outline btn-sm" data-confirm="Kembalikan ikon aplikasi ke default?"><?= icon('refresh', 'h-4 w-4') ?> Reset default</button>
                    </form>
                <?php endif; ?>
            </div>
        </div>
    </div>

    <form method="post" data-ajax-action class="mt-4 space-y-4">
        <?= csrf_field() ?>
        <input type="hidden" name="_action" value="save_settings">
        <input type="hidden" name="tab" value="general">

        <div class="grid gap-4 xl:grid-cols-2 xl:items-start">
            <?php foreach (['general', 'social', 'transaction'] as $groupKey): ?>
                <?php $group = $settingFields[$groupKey]; ?>
                <div class="card card-pad <?= $groupKey === 'general' ? 'xl:col-span-2' : '' ?>">
                    <div class="flex items-center gap-2"><span class="flex h-8 w-8 items-center justify-center rounded-xl bg-brand-100 text-brand-700"><?= icon($group['icon'], 'h-4 w-4') ?></span><h3 class="text-sm font-bold"><?= e($group['label']) ?></h3></div>
                    <div class="mt-4 grid gap-4 sm:grid-cols-2">
                        <?php foreach ($group['fields'] as $field): ?>
                            <div class="<?= ($field['type'] ?? '') === 'textarea' ? 'sm:col-span-2' : '' ?>">
                                <label class="label" for="setting-<?= e($field['key']) ?>"><?= e($field['label']) ?><?= !empty($field['required']) ? ' <span class="text-pink">*</span>' : '' ?></label>
                                <?php if (($field['type'] ?? '') === 'textarea'): ?>
                                    <textarea id="setting-<?= e($field['key']) ?>" name="<?= e($field['key']) ?>" rows="3" class="input" <?= !empty($field['required']) ? 'required' : '' ?>><?= e($settings[$field['key']] ?? '') ?></textarea>
                                <?php else: ?>
                                    <input id="setting-<?= e($field['key']) ?>" type="<?= e($field['type'] ?? 'text') ?>" name="<?= e($field['key']) ?>" value="<?= e($settings[$field['key']] ?? '') ?>" class="input" <?= isset($field['min']) ? 'min="' . (int) $field['min'] . '"' : '' ?> <?= isset($field['max']) ? 'max="' . (int) $field['max'] . '"' : '' ?> placeholder="<?= e($field['placeholder'] ?? '') ?>" <?= !empty($field['required']) ? 'required' : '' ?>>
                                <?php endif; ?>
                            </div>
                        <?php endforeach; ?>
                    </div>
                </div>
            <?php endforeach; ?>
        </div>

        <div class="flex flex-wrap gap-2">
            <button type="submit" class="btn-primary"><?= icon('save', 'h-4 w-4') ?> Simpan pengaturan</button>
            <a href="<?= e(url('admin/settings.php')) ?>" class="btn-ghost">Batal</a>
        </div>
    </form>
<?php elseif ($tab === 'permissions'): ?>
    <div class="mt-4 space-y-4">
        <?php foreach ($roles as $role): ?>
            <?php
            $roleId = (int) $role['id'];
            $isAdminRole = $role['name'] === 'admin';
            $activeCount = $counts[$roleId];
            ?>
            <form method="post" data-ajax-action class="card overflow-hidden">
                <?= csrf_field() ?>
                <input type="hidden" name="_action" value="save_permissions">
                <input type="hidden" name="role_id" value="<?= $roleId ?>">
                <input type="hidden" name="tab" value="permissions">

                <div class="flex flex-wrap items-center justify-between gap-3 border-b border-line/70 bg-brand-50/50 px-4 py-3">
                    <div class="flex items-center gap-2.5">
                        <span class="flex h-9 w-9 items-center justify-center rounded-xl bg-white text-brand-700 ring-1 ring-line"><?= icon($isAdminRole ? 'shield' : 'user', 'h-4 w-4') ?></span>
                        <div><p class="text-sm font-bold"><?= e($role['label']) ?> <span class="font-mono text-[10px] font-normal text-muted"><?= e($role['name']) ?></span></p><p class="text-[10px] text-muted"><?= e($role['description'] ?: '-') ?></p></div>
                    </div>
                    <div class="flex items-center gap-2">
                        <span class="badge bg-brand-100 text-brand-800"><?= $activeCount ?> / <?= count($permissions) ?> izin</span>
                        <?php if ($isAdminRole): ?><span class="badge bg-emerald-100 text-emerald-700">Terkunci</span><?php else: ?><button type="submit" class="btn-primary btn-sm"><?= icon('save', 'h-4 w-4') ?> Simpan</button><?php endif; ?>
                    </div>
                </div>

                <div class="grid gap-4 p-4 sm:grid-cols-2 xl:grid-cols-3">
                    <?php foreach ($permissionGroups as $module => $items): ?>
                        <div class="rounded-xl border border-line p-3">
                            <p class="text-[10px] font-bold uppercase tracking-[0.14em] text-muted"><?= e($module) ?></p>
                            <div class="mt-2 space-y-1.5">
                                <?php foreach ($items as $permission): ?>
                                    <?php $checked = $isAdminRole || isset($rolePermissions[$roleId][(int) $permission['id']]); ?>
                                    <label class="flex items-start gap-2 text-[11px] <?= $isAdminRole ? 'opacity-70' : '' ?>">
                                        <input type="checkbox" name="permissions[]" value="<?= (int) $permission['id'] ?>" class="mt-0.5 h-4 w-4 rounded border-brand-300 text-brand-700 focus:ring-brand-500" <?= $checked ? 'checked' : '' ?> <?= $isAdminRole ? 'disabled' : '' ?>>
                                        <span><span class="block font-semibold"><?= e($permission['label']) ?></span><span class="block font-mono text-[9px] text-muted"><?= e($permission['name']) ?></span></span>
                                    </label>
                                <?php endforeach; ?>
                            </div>
                        </div>
                    <?php endforeach; ?>
                </div>
            </form>
        <?php endforeach; ?>
    </div>

    <div class="card card-pad mt-4 bg-amber-50/60">
        <p class="flex items-center gap-2 text-xs font-bold text-amber-900"><?= icon('alert-triangle', 'h-4 w-4') ?> Catatan keamanan</p>
        <ul class="mt-2 space-y-1 text-[11px] leading-relaxed text-amber-900/75">
            <li>• Role admin selalu memiliki seluruh izin dan tidak dapat diubah dari halaman ini.</li>
            <li>• Perubahan hak akses langsung berlaku pada permintaan berikutnya.</li>
            <li>• Pastikan setiap staf hanya menerima izin sesuai tugasnya.</li>
        </ul>
    </div>
<?php else: ?>
    <div class="mt-4 grid gap-4 xl:grid-cols-2 xl:items-start">
        <div class="card card-pad">
            <h3 class="text-sm font-bold">Informasi aplikasi</h3>
            <div class="mt-3 space-y-1">
                <div class="kv"><dt>Nama situs</dt><dd><?= e(setting('site_name', 'Concert Buddy')) ?></dd></div>
                <div class="kv"><dt>URL aplikasi</dt><dd class="truncate"><?= e(env_required('APP_URL')) ?></dd></div>
                <div class="kv"><dt>Timezone</dt><dd><?= e(env_required('APP_TIMEZONE')) ?></dd></div>
                <div class="kv"><dt>Environment</dt><dd><?= e(env_required('APP_ENV')) ?></dd></div>
                <div class="kv"><dt>PHP</dt><dd><?= e(PHP_VERSION) ?></dd></div>
                <div class="kv"><dt>Database</dt><dd><?= e($dbName) ?></dd></div>
                <div class="kv"><dt>Tabel</dt><dd><?= number_format($tableCount, 0, ',', '.') ?></dd></div>
                <div class="kv"><dt>Migrasi terakhir</dt><dd class="truncate"><?= e($lastMigration['migration'] ?? '-') ?></dd></div>
                <div class="kv"><dt>Diterapkan</dt><dd><?= e($lastMigration ? format_datetime($lastMigration['executed_at']) : '-') ?></dd></div>
            </div>
        </div>

        <div class="space-y-4">
            <div class="card card-pad">
                <h3 class="text-sm font-bold">Akun saya</h3>
                <div class="mt-3 flex items-center gap-3">
                    <?= avatar($user, 'h-12 w-12') ?>
                    <div><p class="text-sm font-bold"><?= e($user['name']) ?></p><p class="text-[11px] text-muted"><?= e($user['email']) ?> · <?= e($user['role_label']) ?></p></div>
                </div>
                <a href="<?= e(url('user/profile.php')) ?>" class="btn-outline btn-sm mt-3 w-full"><?= icon('user', 'h-4 w-4') ?> Buka profil</a>
            </div>

            <div class="card card-pad bg-brand-50/60">
                <p class="flex items-center gap-2 text-xs font-bold text-brand-900"><?= icon('shield', 'h-4 w-4') ?> Menambah pengaturan baru</p>
                <p class="mt-1 text-[11px] leading-relaxed text-brand-800/70">Pengaturan inti dikelola dari halaman ini. Untuk pengaturan baru, tambahkan baris pada tabel <code class="rounded bg-white/70 px-1 py-0.5 font-mono text-[10px]">settings</code> dan daftarkan field-nya di <code class="rounded bg-white/70 px-1 py-0.5 font-mono text-[10px]">admin/settings.php</code>.</p>
            </div>
        </div>
    </div>
<?php endif; ?>
<?php require APP_ROOT . '/includes/layouts/admin_footer.php'; ?>
