<?php

require_once dirname(__DIR__, 2) . '/config/config.php';

crud_run([
    'title' => 'Kategori Tiket',
    'subtitle' => 'Kategori seperti Regular, VIP, VVIP, dan Festival.',
    'permission' => 'categories.manage',
    'module' => 'categories',
    'table' => 'ticket_categories',
    'singular' => 'Kategori',
    'search_sql' => ['name', 'code'],
    'order' => 'sort_order ASC, name ASC',
    'fields' => [
        ['name' => 'name', 'label' => 'Nama kategori', 'required' => true, 'placeholder' => 'VIP'],
        ['name' => 'code', 'label' => 'Kode', 'required' => true, 'placeholder' => 'VIP'],
        ['name' => 'color', 'label' => 'Warna', 'type' => 'color', 'default' => '#9B51D0'],
        ['name' => 'sort_order', 'label' => 'Urutan', 'type' => 'number', 'default' => 0],
        ['name' => 'status', 'label' => 'Status', 'type' => 'select', 'options' => ['active' => 'Aktif', 'inactive' => 'Nonaktif'], 'default' => 'active'],
    ],
    'list_columns' => [
        ['label' => 'Kategori', 'render' => fn ($row) => '<span class="inline-flex items-center gap-2"><span class="h-3 w-3 rounded-full" style="background:' . e($row['color']) . '"></span><span class="text-xs font-bold">' . e($row['name']) . '</span></span>'],
        ['label' => 'Kode', 'field' => 'code'],
        ['label' => 'Urutan', 'field' => 'sort_order'],
        ['label' => 'Status', 'render' => fn ($row) => status_badge($row['status'])],
    ],
]);
