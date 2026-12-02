<?php

require_once dirname(__DIR__, 2) . '/config/config.php';

crud_run([
    'title' => 'Vendor / Organizer',
    'subtitle' => 'Perusahaan organizer dan vendor pendukung event.',
    'permission' => 'vendors.manage',
    'module' => 'vendors',
    'table' => 'vendors',
    'singular' => 'Vendor',
    'upload_dir' => 'vendors',
    'search_sql' => ['name', 'contact', 'email'],
    'order' => 'name ASC',
    'fields' => [
        ['name' => 'name', 'label' => 'Nama vendor', 'required' => true, 'placeholder' => 'PT Suara Negeri'],
        ['name' => 'vendor_type', 'label' => 'Tipe', 'type' => 'select', 'options' => ['organizer' => 'Organizer', 'vendor' => 'Vendor pendukung'], 'default' => 'organizer', 'required' => true],
        ['name' => 'contact', 'label' => 'Kontak', 'placeholder' => '0812xxxxxxx'],
        ['name' => 'email', 'label' => 'Email', 'type' => 'email', 'placeholder' => 'partner@example.com'],
        ['name' => 'logo', 'label' => 'Logo', 'type' => 'file', 'help' => 'JPG/PNG/WebP maks 3 MB.'],
        ['name' => 'status', 'label' => 'Status', 'type' => 'select', 'options' => ['active' => 'Aktif', 'inactive' => 'Nonaktif'], 'default' => 'active'],
    ],
    'list_columns' => [
        ['label' => 'Vendor', 'render' => fn ($row) => '<div class="flex items-center gap-2.5">' . ($row['logo'] && media($row['logo']) ? '<img src="' . e(media($row['logo'])) . '" class="h-9 w-9 rounded-xl object-cover" alt="">' : '<span class="flex h-9 w-9 items-center justify-center rounded-xl bg-brand-100 text-brand-700">' . icon('building', 'h-4 w-4') . '</span>') . '<div><p class="text-xs font-bold">' . e($row['name']) . '</p><p class="text-[10px] text-muted">' . e($row['email'] ?: '-') . '</p></div></div>'],
        ['label' => 'Tipe', 'render' => fn ($row) => '<span class="badge bg-brand-50 text-brand-800">' . e(ucfirst($row['vendor_type'])) . '</span>'],
        ['label' => 'Kontak', 'field' => 'contact'],
        ['label' => 'Status', 'render' => fn ($row) => status_badge($row['status'])],
    ],
]);
