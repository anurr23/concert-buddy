<?php

require_once dirname(__DIR__, 2) . '/config/config.php';

crud_run([
    'title' => 'Data Pengunjung',
    'subtitle' => 'Database pemesan tiket, baik akun online maupun pembeli POS.',
    'permission' => 'visitors.manage',
    'module' => 'visitors',
    'table' => 'visitors',
    'singular' => 'Pengunjung',
    'per_page' => 20,
    'no_delete' => true,
    'search_sql' => ['v.name', 'v.email', 'v.phone', 'v.city'],
    'count_query' => 'SELECT COUNT(*) FROM visitors v',
    'list_query' => 'SELECT v.*, u.username, u.avatar,
        (SELECT COUNT(*) FROM orders o WHERE o.visitor_id = v.id) AS order_count,
        (SELECT COALESCE(SUM(o.total), 0) FROM orders o WHERE o.visitor_id = v.id AND o.status = "paid") AS spent_total,
        (SELECT COUNT(*) FROM tickets t WHERE t.visitor_id = v.id) AS ticket_count
        FROM visitors v LEFT JOIN users u ON u.id = v.user_id',
    'order' => 'v.created_at DESC',
    'fields' => [
        ['name' => 'name', 'label' => 'Nama lengkap', 'required' => true],
        ['name' => 'email', 'label' => 'Email', 'type' => 'email'],
        ['name' => 'phone', 'label' => 'Nomor HP'],
        ['name' => 'identity_number', 'label' => 'NIK / ID', 'placeholder' => 'Opsional'],
        ['name' => 'city', 'label' => 'Kota'],
        ['name' => 'province', 'label' => 'Provinsi'],
        ['name' => 'address', 'label' => 'Alamat', 'type' => 'textarea', 'rows' => 2],
    ],
    'list_columns' => [
        ['label' => 'Pengunjung', 'render' => fn ($row) => '<div class="flex items-center gap-2.5">' . avatar($row, 'h-9 w-9') . '<div><p class="text-xs font-bold">' . e($row['name']) . '</p><p class="text-[10px] text-muted">' . e($row['email'] ?: ($row['phone'] ?: '-')) . '</p></div></div>'],
        ['label' => 'Kota', 'render' => fn ($row) => '<span class="text-xs">' . e($row['city'] ?: '-') . '</span><p class="text-[10px] text-muted">' . e($row['province'] ?: '') . '</p>'],
        ['label' => 'Pesanan', 'render' => fn ($row) => '<div><p class="text-xs font-bold">' . (int) $row['order_count'] . ' order</p><p class="text-[10px] text-muted">' . (int) $row['ticket_count'] . ' tiket</p></div>'],
        ['label' => 'Total belanja', 'render' => fn ($row) => '<span class="text-xs font-bold">' . rupiah($row['spent_total']) . '</span>'],
    ],
    'row_actions' => fn ($row) => '<a href="' . e(url('admin/transactions/orders.php?visitor=' . (int) $row['id'])) . '" class="btn-icon inline-flex items-center justify-center rounded-lg text-brand-700 hover:bg-brand-50" title="Lihat pesanan">' . icon('receipt', 'h-4 w-4') . '</a>',
]);
