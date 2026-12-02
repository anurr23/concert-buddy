<?php

require_once dirname(__DIR__, 2) . '/config/config.php';

crud_run([
    'title' => 'Promo / Diskon',
    'subtitle' => 'Kode promo persen atau nominal dengan kuota dan masa berlaku.',
    'permission' => 'promos.manage',
    'module' => 'promos',
    'table' => 'promos',
    'singular' => 'Promo',
    'search_sql' => ['code', 'name'],
    'order' => 'created_at DESC',
    'fields' => [
        ['name' => 'code', 'label' => 'Kode promo', 'required' => true, 'placeholder' => 'NEON10'],
        ['name' => 'name', 'label' => 'Nama promo', 'required' => true, 'placeholder' => 'Diskon Neon 10%'],
        ['name' => 'promo_type', 'label' => 'Tipe', 'type' => 'select', 'options' => ['percent' => 'Persen (%)', 'fixed' => 'Nominal (Rp)'], 'default' => 'percent'],
        ['name' => 'value', 'label' => 'Nilai', 'type' => 'number', 'step' => '0.01', 'required' => true, 'default' => 0],
        ['name' => 'min_purchase', 'label' => 'Min. pembelian', 'type' => 'number', 'step' => '1000', 'default' => 0],
        ['name' => 'max_discount', 'label' => 'Maks. diskon (0 = tanpa batas)', 'type' => 'number', 'step' => '1000', 'default' => 0],
        ['name' => 'quota', 'label' => 'Kuota (0 = tanpa batas)', 'type' => 'number', 'default' => 0],
        ['name' => 'event_id', 'label' => 'Khusus event', 'type' => 'select', 'options_sql' => 'SELECT id, title AS name FROM events ORDER BY start_at DESC', 'placeholder' => 'Semua event', 'nullable' => true],
        ['name' => 'starts_at', 'label' => 'Mulai', 'type' => 'datetime', 'nullable' => true],
        ['name' => 'ends_at', 'label' => 'Berakhir', 'type' => 'datetime', 'nullable' => true],
        ['name' => 'status', 'label' => 'Status', 'type' => 'select', 'options' => ['active' => 'Aktif', 'inactive' => 'Nonaktif'], 'default' => 'active'],
    ],
    'list_columns' => [
        ['label' => 'Promo', 'render' => fn ($row) => '<div><p class="text-xs font-bold">' . e($row['code']) . '</p><p class="text-[10px] text-muted">' . e($row['name']) . '</p></div>'],
        ['label' => 'Diskon', 'render' => fn ($row) => $row['promo_type'] === 'percent' ? (float) $row['value'] . '%' : rupiah($row['value'])],
        ['label' => 'Terpakai', 'render' => fn ($row) => (int) $row['used_count'] . ' / ' . ((int) $row['quota'] > 0 ? (int) $row['quota'] : '∞')],
        ['label' => 'Status', 'render' => fn ($row) => status_badge($row['status'])],
    ],
]);
