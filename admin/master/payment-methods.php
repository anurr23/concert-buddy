<?php

require_once dirname(__DIR__, 2) . '/config/config.php';

crud_run([
    'title' => 'Metode Pembayaran',
    'subtitle' => 'Transfer bank, e-wallet, QRIS, dan pembayaran tunai POS.',
    'permission' => 'payment_methods.manage',
    'module' => 'payment_methods',
    'table' => 'payment_methods',
    'singular' => 'Metode pembayaran',
    'upload_dir' => 'payments',
    'search_sql' => ['code', 'name', 'account_name'],
    'order' => 'FIELD(method_type, "transfer","ewallet","qris","cash"), name ASC',
    'no_delete' => true,
    'fields' => [
        ['name' => 'code', 'label' => 'Kode metode', 'required' => true, 'placeholder' => 'BCA-TRANSFER'],
        ['name' => 'name', 'label' => 'Nama metode', 'required' => true, 'placeholder' => 'Transfer Bank BCA'],
        ['name' => 'method_type', 'label' => 'Tipe', 'type' => 'select', 'options' => ['transfer' => 'Transfer bank', 'ewallet' => 'E-wallet', 'qris' => 'QRIS', 'cash' => 'Tunai (POS)'], 'default' => 'transfer', 'required' => true],
        ['name' => 'account_number', 'label' => 'Nomor rekening / akun', 'placeholder' => '1234567890'],
        ['name' => 'account_name', 'label' => 'Atas nama', 'placeholder' => 'PT Concert Buddy Indonesia'],
        ['name' => 'logo', 'label' => 'Logo', 'type' => 'file', 'help' => 'Opsional. JPG/PNG/WebP maks 2 MB.'],
        ['name' => 'instructions', 'label' => 'Instruksi pembayaran', 'type' => 'textarea', 'rows' => 4, 'help' => 'Ditampilkan ke pembeli saat memilih metode ini.'],
        ['name' => 'status', 'label' => 'Status', 'type' => 'select', 'options' => ['active' => 'Aktif', 'inactive' => 'Nonaktif'], 'default' => 'active'],
    ],
    'list_columns' => [
        ['label' => 'Metode', 'render' => fn ($row) => '<div class="flex items-center gap-2.5">' . ($row['logo'] && media($row['logo']) ? '<img src="' . e(media($row['logo'])) . '" class="h-9 w-9 rounded-xl object-contain ring-1 ring-line" alt="">' : '<span class="flex h-9 w-9 items-center justify-center rounded-xl bg-brand-100 text-brand-700">' . icon($row['method_type'] === 'cash' ? 'banknote' : 'wallet', 'h-4 w-4') . '</span>') . '<div><p class="text-xs font-bold">' . e($row['name']) . '</p><p class="text-[10px] text-muted">' . e($row['code']) . '</p></div></div>'],
        ['label' => 'Tipe', 'render' => fn ($row) => '<span class="badge bg-brand-50 text-brand-800">' . e(ucfirst($row['method_type'])) . '</span>'],
        ['label' => 'Rekening', 'render' => fn ($row) => '<div><p class="text-xs font-semibold">' . e($row['account_number'] ?: '-') . '</p><p class="text-[10px] text-muted">' . e($row['account_name'] ?: '') . '</p></div>'],
        ['label' => 'Status', 'render' => fn ($row) => status_badge($row['status'])],
    ],
]);
