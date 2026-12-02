<?php

require_once dirname(__DIR__, 2) . '/config/config.php';

crud_run([
    'title' => 'Venue / Lokasi',
    'subtitle' => 'Data gedung, lapangan, dan lokasi konser.',
    'permission' => 'venues.manage',
    'module' => 'venues',
    'table' => 'venues',
    'singular' => 'Venue',
    'search_sql' => ['name', 'city', 'address'],
    'order' => 'name ASC',
    'fields' => [
        ['name' => 'name', 'label' => 'Nama venue', 'required' => true, 'placeholder' => 'Gelora Bung Karno'],
        ['name' => 'city', 'label' => 'Kota', 'required' => true, 'placeholder' => 'Jakarta'],
        ['name' => 'address', 'label' => 'Alamat', 'type' => 'textarea', 'rows' => 2],
        ['name' => 'capacity', 'label' => 'Kapasitas', 'type' => 'number', 'min' => 0, 'default' => 0],
        ['name' => 'map_url', 'label' => 'URL Google Maps', 'placeholder' => 'https://maps.google.com/...'],
        ['name' => 'latitude', 'label' => 'Latitude', 'type' => 'number', 'step' => '0.0000001', 'nullable' => true],
        ['name' => 'longitude', 'label' => 'Longitude', 'type' => 'number', 'step' => '0.0000001', 'nullable' => true],
        ['name' => 'status', 'label' => 'Status', 'type' => 'select', 'options' => ['active' => 'Aktif', 'inactive' => 'Nonaktif'], 'default' => 'active'],
    ],
    'list_columns' => [
        ['label' => 'Venue', 'render' => fn ($row) => '<div><p class="text-xs font-bold">' . e($row['name']) . '</p><p class="text-[10px] text-muted">' . e($row['address'] ?: '-') . '</p></div>'],
        ['label' => 'Kota', 'field' => 'city'],
        ['label' => 'Kapasitas', 'render' => fn ($row) => number_format((int) $row['capacity'], 0, ',', '.') . ' orang'],
        ['label' => 'Status', 'render' => fn ($row) => status_badge($row['status'])],
    ],
]);
