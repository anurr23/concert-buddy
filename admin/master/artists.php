<?php

require_once dirname(__DIR__, 2) . '/config/config.php';

crud_run([
    'title' => 'Artis / Performer',
    'subtitle' => 'Kelola data artis, band, dan performer event.',
    'permission' => 'artists.manage',
    'module' => 'artists',
    'table' => 'artists',
    'singular' => 'Artis',
    'upload_dir' => 'artists',
    'search_sql' => ['name', 'genre'],
    'order' => 'name ASC',
    'fields' => [
        ['name' => 'name', 'label' => 'Nama artis', 'required' => true, 'placeholder' => 'Nama band / penyanyi'],
        ['name' => 'slug', 'label' => 'Slug', 'required' => true, 'help' => 'URL-friendly, contoh: hindia'],
        ['name' => 'genre', 'label' => 'Genre', 'placeholder' => 'Pop, Rock, Indie...'],
        ['name' => 'photo', 'label' => 'Foto', 'type' => 'file', 'help' => 'JPG/PNG/WebP maks 3 MB.'],
        ['name' => 'status', 'label' => 'Status', 'type' => 'select', 'options' => ['active' => 'Aktif', 'inactive' => 'Nonaktif'], 'default' => 'active'],
        ['name' => 'bio', 'label' => 'Bio', 'type' => 'textarea', 'rows' => 4],
    ],
    'list_columns' => [
        ['label' => 'Artis', 'render' => fn ($row) => '<div class="flex items-center gap-2.5">' . ($row['photo'] && media($row['photo']) ? '<img src="' . e(media($row['photo'])) . '" class="h-9 w-9 rounded-xl object-cover" alt="">' : '<span class="flex h-9 w-9 items-center justify-center rounded-xl bg-brand-100 text-brand-700">' . icon('mic', 'h-4 w-4') . '</span>') . '<div><p class="text-xs font-bold">' . e($row['name']) . '</p><p class="text-[10px] text-muted">' . e($row['slug']) . '</p></div></div>'],
        ['label' => 'Genre', 'field' => 'genre'],
        ['label' => 'Status', 'render' => fn ($row) => status_badge($row['status'])],
    ],
]);
