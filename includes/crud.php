<?php

/**
 * Small config-driven CRUD renderer for admin master data.
 * Handles search, pagination, create/edit form, upload, and delete.
 */
function crud_run(array $config): void
{
    require_permission($config['permission']);

    $pdo = db();
    $table = $config['table'];
    $pk = $config['pk'] ?? 'id';
    $self = current_route();
    $fields = $config['fields'];
    $searchTerm = trim((string) ($_GET['q'] ?? ''));
    $page = max(1, (int) ($_GET['page'] ?? 1));
    $perPage = (int) ($config['per_page'] ?? 15);
    $action = (string) ($_GET['action'] ?? '');
    $editId = (int) ($_GET['edit'] ?? 0);

    // Handle POST actions.
    if (is_post()) {
        csrf_verify();
        $postAction = (string) ($_POST['_action'] ?? '');

        if ($postAction === 'delete') {
            $id = (int) ($_POST['id'] ?? 0);

            try {
                $pdo->prepare("DELETE FROM `$table` WHERE `$pk` = ?")->execute([$id]);
                flash_success($config['singular'] . ' berhasil dihapus.');
                log_activity($config['module'] ?? 'master', 'delete', 'Hapus ' . $config['singular'] . ' #' . $id, $table, $id);
            } catch (Throwable $e) {
                flash_error('Data tidak dapat dihapus karena masih dipakai data lain.');
            }

            redirect($self);
        }

        if ($postAction === 'save') {
            $id = (int) ($_POST['_id'] ?? 0);
            $data = [];
            $errors = [];

            foreach ($fields as $field) {
                $name = $field['name'];
                $type = $field['type'] ?? 'text';

                if (in_array($type, ['file'], true)) {
                    continue;
                }

                $value = $_POST[$name] ?? null;

                if ($type === 'checkbox') {
                    $value = isset($_POST[$name]) ? 1 : 0;
                }

                if ($type === 'password') {
                    if ($value !== null && $value !== '') {
                        if (strlen((string) $value) < 6) {
                            $errors[] = $field['label'] . ' minimal 6 karakter.';
                        }
                        $data[$name] = password_hash((string) $value, PASSWORD_DEFAULT);
                    }
                    continue;
                }

                if (is_string($value)) {
                    $value = trim($value);
                }

                if ($value === '' && !empty($field['nullable'])) {
                    $value = null;
                }

                if (!empty($field['required']) && ($value === null || $value === '')) {
                    $errors[] = $field['label'] . ' wajib diisi.';
                }

                $data[$name] = $value;
            }

            foreach ($fields as $field) {
                if (($field['type'] ?? '') !== 'file') {
                    continue;
                }

                $name = $field['name'];

                try {
                    $uploaded = upload_file($name, $config['upload_dir'] ?? 'misc', $field['mime'] ?? [
                        'image/jpeg' => 'jpg',
                        'image/png' => 'png',
                        'image/webp' => 'webp',
                    ], $field['max_bytes'] ?? 3_145_728);

                    if ($uploaded) {
                        if ($id > 0 && !empty($field['preview'])) {
                            $oldStmt = $pdo->prepare("SELECT `$name` FROM `$table` WHERE `$pk` = ?");
                            $oldStmt->execute([$id]);
                            $old = $oldStmt->fetchColumn();
                            if ($old) {
                                delete_upload((string) $old);
                            }
                        }
                        $data[$name] = $uploaded;
                    }
                } catch (Throwable $e) {
                    $errors[] = $field['label'] . ': ' . $e->getMessage();
                }
            }

            if (isset($config['before_save']) && is_callable($config['before_save'])) {
                try {
                    $data = $config['before_save']($data, $id ?: null) ?? $data;
                } catch (Throwable $e) {
                    $errors[] = $e->getMessage();
                }
            }

            if (!$errors) {
                try {
                    if ($id > 0) {
                        $sets = implode(', ', array_map(fn (string $key) => "`$key` = ?", array_keys($data)));
                        $stmt = $pdo->prepare("UPDATE `$table` SET $sets WHERE `$pk` = ?");
                        $stmt->execute([...array_values($data), $id]);
                        flash_success($config['singular'] . ' berhasil diperbarui.');
                        log_activity($config['module'] ?? 'master', 'update', 'Update ' . $config['singular'] . ' #' . $id, $table, $id);
                    } else {
                        $columns = implode(', ', array_map(fn (string $key) => "`$key`", array_keys($data)));
                        $placeholders = implode(', ', array_fill(0, count($data), '?'));
                        $stmt = $pdo->prepare("INSERT INTO `$table` ($columns) VALUES ($placeholders)");
                        $stmt->execute(array_values($data));
                        $id = (int) $pdo->lastInsertId();
                        flash_success($config['singular'] . ' berhasil ditambahkan.');
                        log_activity($config['module'] ?? 'master', 'create', 'Tambah ' . $config['singular'] . ' #' . $id, $table, $id);
                    }

                    if (isset($config['after_save']) && is_callable($config['after_save'])) {
                        $config['after_save']($id, $data);
                    }

                    redirect($self);
                } catch (Throwable $e) {
                    $errors[] = 'Gagal menyimpan: ' . $e->getMessage();
                }
            }

            foreach ($errors as $error) {
                flash_error($error);
            }

            $_SESSION['_old_crud'] = $_POST;
            redirect($self . '?' . http_build_query(array_filter(['action' => $id ? 'edit' : 'create', 'edit' => $id ?: null])));
        }
    }

    $editing = null;

    if ($action === 'edit' && $editId > 0) {
        $stmt = $pdo->prepare("SELECT * FROM `$table` WHERE `$pk` = ? LIMIT 1");
        $stmt->execute([$editId]);
        $editing = $stmt->fetch() ?: null;

        if (!$editing) {
            abort(404, 'Data tidak ditemukan.');
        }
    }

    $showForm = $action === 'create' || $editing !== null;
    $listQuery = $config['list_query'] ?? "SELECT * FROM `$table`";
    $countQuery = $config['count_query'] ?? "SELECT COUNT(*) FROM `$table`";
    $searchColumns = $config['search_sql'] ?? [];
    $where = '';
    $params = [];

    if ($searchTerm !== '' && $searchColumns) {
        $parts = [];
        foreach ($searchColumns as $column) {
            $parts[] = "$column LIKE ?";
            $params[] = '%' . $searchTerm . '%';
        }
        $where = ' WHERE (' . implode(' OR ', $parts) . ')';
    }

    $countStmt = $pdo->prepare($countQuery . $where);
    $countStmt->execute($params);
    $total = (int) $countStmt->fetchColumn();
    $pager = pagination($total, $perPage, $page);

    $order = $config['order'] ?? "`$pk` DESC";
    $stmt = $pdo->prepare($listQuery . $where . " ORDER BY $order LIMIT {$pager['per_page']} OFFSET {$pager['offset']}");
    $stmt->execute($params);
    $rows = $stmt->fetchAll();

    $old = $_SESSION['_old_crud'] ?? [];
    unset($_SESSION['_old_crud']);

    $pageTitle = $config['title'];
    $pageSubtitle = $config['subtitle'] ?? '';
    require APP_ROOT . '/includes/layouts/admin_header.php';
    ?>
    <div class="mb-5 flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
        <div>
            <p class="section-eyebrow">Master Data</p>
            <h2 class="text-xl font-bold sm:text-2xl"><?= e($config['title']) ?></h2>
        </div>
        <div class="flex flex-wrap items-center gap-2">
            <form method="get" data-ajax-filter class="relative">
                <span class="pointer-events-none absolute left-3 top-1/2 -translate-y-1/2 text-muted"><?= icon('search', 'h-4 w-4') ?></span>
                <input type="search" name="q" value="<?= e($searchTerm) ?>" placeholder="Cari..." class="input py-2 pl-9 text-xs sm:w-60">
            </form>
            <?php if (!$showForm): ?>
                <a href="<?= e(url($self . '?action=create')) ?>" class="btn-primary btn-sm"><?= icon('plus', 'h-4 w-4') ?> Tambah</a>
            <?php else: ?>
                <a href="<?= e(url($self)) ?>" class="btn-outline btn-sm"><?= icon('arrow-left', 'h-4 w-4') ?> Kembali</a>
            <?php endif; ?>
        </div>
    </div>

    <?php if ($showForm): ?>
        <?php
        $row = $editing ?? [];
        foreach ($fields as $field) {
            if (!array_key_exists($field['name'], $row) && isset($old[$field['name']])) {
                $row[$field['name']] = $old[$field['name']];
            }
        }
        ?>
        <form method="post" enctype="multipart/form-data" class="card card-pad max-w-4xl">
            <?= csrf_field() ?>
            <input type="hidden" name="_action" value="save">
            <input type="hidden" name="_id" value="<?= (int) ($editing[$pk] ?? 0) ?>">
            <div class="grid gap-5 sm:grid-cols-2">
                <?php foreach ($fields as $field): ?>
                    <?php
                    $name = $field['name'];
                    $type = $field['type'] ?? 'text';
                    $value = $row[$name] ?? ($field['default'] ?? '');
                    $required = !empty($field['required']);
                    $col = $field['col'] ?? 'sm:col-span-1';
                    if (in_array($type, ['textarea'], true) && empty($field['col'])) {
                        $col = 'sm:col-span-2';
                    }
                    ?>
                    <div class="<?= e($col) ?>">
                        <label class="label" for="field-<?= e($name) ?>"><?= e($field['label']) ?><?= $required ? ' <span class="text-pink">*</span>' : '' ?></label>

                        <?php if ($type === 'textarea'): ?>
                            <textarea id="field-<?= e($name) ?>" name="<?= e($name) ?>" rows="<?= (int) ($field['rows'] ?? 4) ?>" class="input" <?= $required ? 'required' : '' ?>><?= e($value) ?></textarea>
                        <?php elseif ($type === 'select'): ?>
                            <?php
                            $options = [];
                            if (!empty($field['options_sql'])) {
                                foreach ($pdo->query($field['options_sql'])->fetchAll() as $optionRow) {
                                    $options[(string) $optionRow[$field['option_value'] ?? 'id']] = (string) $optionRow[$field['option_label'] ?? 'name'];
                                }
                            } else {
                                $options = $field['options'] ?? [];
                            }
                            ?>
                            <select id="field-<?= e($name) ?>" name="<?= e($name) ?>" class="input" <?= $required ? 'required' : '' ?>>
                                <?php if (!empty($field['placeholder'])): ?>
                                    <option value=""><?= e($field['placeholder']) ?></option>
                                <?php endif; ?>
                                <?php foreach ($options as $optionValue => $optionLabel): ?>
                                    <option value="<?= e($optionValue) ?>" <?= selected($value, $optionValue) ?>><?= e($optionLabel) ?></option>
                                <?php endforeach; ?>
                            </select>
                        <?php elseif ($type === 'checkbox'): ?>
                            <label class="flex cursor-pointer items-center gap-2.5 rounded-xl border border-line bg-brand-50/40 px-3.5 py-2.5">
                                <input type="checkbox" id="field-<?= e($name) ?>" name="<?= e($name) ?>" value="1" class="h-4 w-4 rounded border-brand-300 text-brand-700 focus:ring-brand-500" <?= checked($value) ?>>
                                <span class="text-sm font-medium"><?= e($field['checkbox_label'] ?? 'Aktif') ?></span>
                            </label>
                        <?php elseif ($type === 'file'): ?>
                            <?php $preview = $value ? media((string) $value) : null; ?>
                            <div class="flex items-center gap-3">
                                <?php if ($preview): ?>
                                    <img src="<?= e($preview) ?>" alt="Preview" class="h-14 w-14 rounded-xl object-cover ring-1 ring-line">
                                <?php else: ?>
                                    <span class="flex h-14 w-14 items-center justify-center rounded-xl bg-brand-50 text-brand-500"><?= icon('image', 'h-6 w-6') ?></span>
                                <?php endif; ?>
                                <div class="flex-1">
                                    <input type="file" id="field-<?= e($name) ?>" name="<?= e($name) ?>" accept="image/jpeg,image/png,image/webp" class="block w-full text-xs text-muted file:mr-3 file:rounded-lg file:border-0 file:bg-brand-100 file:px-3 file:py-2 file:text-xs file:font-semibold file:text-brand-800">
                                    <?php if (!empty($field['help'])): ?><p class="hint"><?= e($field['help']) ?></p><?php endif; ?>
                                </div>
                            </div>
                        <?php elseif ($type === 'password'): ?>
                            <input type="password" id="field-<?= e($name) ?>" name="<?= e($name) ?>" class="input" autocomplete="new-password" <?= $required && !$editing ? 'required' : '' ?>>
                            <?php if (!empty($field['help'])): ?><p class="hint"><?= e($field['help']) ?></p><?php endif; ?>
                        <?php elseif ($type === 'datetime'): ?>
                            <input type="datetime-local" id="field-<?= e($name) ?>" name="<?= e($name) ?>" value="<?= $value ? e(date('Y-m-d\TH:i', strtotime((string) $value))) : '' ?>" class="input" <?= $required ? 'required' : '' ?>>
                        <?php elseif ($type === 'date'): ?>
                            <input type="date" id="field-<?= e($name) ?>" name="<?= e($name) ?>" value="<?= e($value ? date('Y-m-d', strtotime((string) $value)) : '') ?>" class="input" <?= $required ? 'required' : '' ?>>
                        <?php elseif ($type === 'color'): ?>
                            <div class="flex items-center gap-2">
                                <input type="color" id="field-<?= e($name) ?>" name="<?= e($name) ?>" value="<?= e($value ?: '#9B51D0') ?>" class="h-10 w-14 cursor-pointer rounded-lg border border-line bg-white p-1">
                                <span class="text-xs text-muted"><?= e($value ?: '#9B51D0') ?></span>
                            </div>
                        <?php elseif ($type === 'hidden'): ?>
                            <input type="hidden" id="field-<?= e($name) ?>" name="<?= e($name) ?>" value="<?= e($value) ?>">
                        <?php else: ?>
                            <input type="<?= e($type) ?>" id="field-<?= e($name) ?>" name="<?= e($name) ?>" value="<?= e($value) ?>" class="input" <?= isset($field['step']) ? 'step="' . e($field['step']) . '"' : '' ?> <?= isset($field['min']) ? 'min="' . e($field['min']) . '"' : '' ?> <?= $required ? 'required' : '' ?> <?= isset($field['placeholder']) ? 'placeholder="' . e($field['placeholder']) . '"' : '' ?>>
                        <?php endif; ?>

                        <?php if (!empty($field['help']) && !in_array($type, ['file', 'password'], true)): ?>
                            <p class="hint"><?= e($field['help']) ?></p>
                        <?php endif; ?>
                    </div>
                <?php endforeach; ?>
            </div>

            <div class="mt-6 flex flex-wrap items-center gap-2 border-t border-line pt-5">
                <button type="submit" class="btn-primary"><?= icon('save', 'h-4 w-4') ?> Simpan</button>
                <a href="<?= e(url($self)) ?>" class="btn-ghost">Batal</a>
            </div>
        </form>
    <?php else: ?>
        <div class="table-wrap">
            <table class="table">
                <thead>
                <tr>
                    <?php foreach ($config['list_columns'] as $column): ?>
                        <th><?= e($column['label']) ?></th>
                    <?php endforeach; ?>
                    <th class="text-right">Aksi</th>
                </tr>
                </thead>
                <tbody>
                <?php if (!$rows): ?>
                    <tr><td colspan="<?= count($config['list_columns']) + 1 ?>" class="px-4 py-12 text-center text-sm text-muted">Belum ada data.</td></tr>
                <?php endif; ?>
                <?php foreach ($rows as $row): ?>
                    <tr>
                        <?php foreach ($config['list_columns'] as $column): ?>
                            <td>
                                <?php if (isset($column['render']) && is_callable($column['render'])): ?>
                                    <?= $column['render']($row) ?>
                                <?php else: ?>
                                    <?= e($row[$column['field']] ?? '-') ?>
                                <?php endif; ?>
                            </td>
                        <?php endforeach; ?>
                        <td>
                            <div class="flex items-center justify-end gap-1">
                                <?php if (isset($config['row_actions']) && is_callable($config['row_actions'])): ?>
                                    <?= $config['row_actions']($row) ?>
                                <?php endif; ?>
                                <a href="<?= e(url($self . '?action=edit&edit=' . (int) $row[$pk])) ?>" class="btn-icon inline-flex items-center justify-center rounded-lg text-brand-700 hover:bg-brand-50" title="Edit"><?= icon('edit', 'h-4 w-4') ?></a>
                                <?php if (empty($config['no_delete'])): ?>
                                    <form method="post" data-ajax-action class="inline" onsubmit="return confirm('Hapus data ini?')">
                                        <?= csrf_field() ?>
                                        <input type="hidden" name="_action" value="delete">
                                        <input type="hidden" name="id" value="<?= (int) $row[$pk] ?>">
                                        <button type="submit" class="btn-icon inline-flex items-center justify-center rounded-lg text-rose-600 hover:bg-rose-50" title="Hapus"><?= icon('trash', 'h-4 w-4') ?></button>
                                    </form>
                                <?php endif; ?>
                            </div>
                        </td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>

        <?php if ($pager['pages'] > 1): ?>
            <?php require APP_ROOT . '/includes/partials/pagination.php'; ?>
        <?php endif; ?>
    <?php endif; ?>
    <?php
    require APP_ROOT . '/includes/layouts/admin_footer.php';
}
