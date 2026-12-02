<?php

require_once dirname(__DIR__, 2) . '/config/config.php';

$visible = visible_event_ids();
$scope = '';

if ($visible !== null) {
    $ids = $visible ? implode(',', array_map('intval', $visible)) : '0';
    $scope = " WHERE e.id IN ($ids)";
}

$base = 'SELECT ett.*, e.title AS event_title, e.slug AS event_slug, e.start_at,
                tc.name AS category_name, tc.color
         FROM event_ticket_types ett
         JOIN events e ON e.id = ett.event_id
         JOIN ticket_categories tc ON tc.id = ett.ticket_category_id' . $scope;

crud_run([
    'title' => 'Harga Tiket',
    'subtitle' => 'Tipe tiket, harga, kuota, dan batas pembelian per event.',
    'permission' => 'prices.manage',
    'module' => 'prices',
    'table' => 'event_ticket_types',
    'singular' => 'Tipe tiket',
    'per_page' => 20,
    'no_delete' => true,
    'search_sql' => ['name', 'event_title', 'category_name'],
    'count_query' => "SELECT COUNT(*) FROM ($base) AS x",
    'list_query' => "SELECT * FROM ($base) AS x",
    'order' => 'start_at ASC, price ASC',
    'fields' => [
        ['name' => 'event_id', 'label' => 'Event', 'type' => 'select', 'options_sql' => $visible === null
            ? 'SELECT id, title AS name FROM events ORDER BY start_at DESC'
            : 'SELECT id, title AS name FROM events WHERE id IN (' . ($visible ? implode(',', array_map('intval', $visible)) : '0') . ') ORDER BY start_at DESC', 'required' => true],
        ['name' => 'ticket_category_id', 'label' => 'Kategori', 'type' => 'select', 'options_sql' => 'SELECT id, name FROM ticket_categories WHERE status = "active" ORDER BY sort_order ASC, name ASC', 'required' => true],
        ['name' => 'name', 'label' => 'Nama tipe tiket', 'required' => true, 'placeholder' => 'VIP Day 1'],
        ['name' => 'price', 'label' => 'Harga (Rp)', 'type' => 'number', 'min' => 0, 'step' => '1000', 'required' => true, 'default' => 0],
        ['name' => 'quota', 'label' => 'Kuota', 'type' => 'number', 'min' => 0, 'required' => true, 'default' => 0],
        ['name' => 'max_per_order', 'label' => 'Maks. per order', 'type' => 'number', 'min' => 1, 'default' => 6, 'required' => true],
        ['name' => 'seating_mode', 'label' => 'Mode tempat duduk', 'type' => 'select', 'options' => ['general' => 'General admission', 'reserved' => 'Reserved seat'], 'default' => 'general'],
        ['name' => 'status', 'label' => 'Status', 'type' => 'select', 'options' => ['active' => 'Aktif', 'inactive' => 'Nonaktif'], 'default' => 'active'],
        ['name' => 'description', 'label' => 'Deskripsi', 'type' => 'textarea', 'rows' => 2],
    ],
    'before_save' => function (array $data, ?int $id): array {
        $pdo = db();
        $eventId = (int) $data['event_id'];

        if (!operator_can_manage_event($eventId)) {
            throw new RuntimeException('Kamu tidak memiliki akses ke event ini.');
        }

        if ($id !== null) {
            $stmt = $pdo->prepare('SELECT event_id FROM event_ticket_types WHERE id = ?');
            $stmt->execute([$id]);
            $oldEvent = (int) $stmt->fetchColumn();

            if (!operator_can_manage_event($oldEvent)) {
                throw new RuntimeException('Kamu tidak memiliki akses ke tipe tiket ini.');
            }
        }

        $quota = (int) $data['quota'];
        $locked = 0;

        if ($id !== null) {
            $stmt = $pdo->prepare('SELECT sold_count + reserved_count FROM event_ticket_types WHERE id = ?');
            $stmt->execute([$id]);
            $locked = (int) $stmt->fetchColumn();
        }

        if ($quota < $locked) {
            throw new RuntimeException('Kuota tidak boleh lebih kecil dari tiket terjual + ditahan (' . $locked . ').');
        }

        return $data;
    },
    'list_columns' => [
        ['label' => 'Tiket', 'render' => fn ($row) => '<div><p class="text-xs font-bold">' . e($row['name']) . '</p><p class="text-[10px] text-muted">' . e($row['event_title']) . '</p></div>'],
        ['label' => 'Kategori', 'render' => fn ($row) => '<span class="inline-flex items-center gap-1.5 text-xs"><span class="h-2.5 w-2.5 rounded-full" style="background:' . e($row['color']) . '"></span>' . e($row['category_name']) . '</span>'],
        ['label' => 'Harga', 'render' => fn ($row) => '<span class="text-xs font-bold">' . rupiah($row['price']) . '</span>'],
        ['label' => 'Terjual', 'render' => function ($row) {
            $percent = (int) $row['quota'] > 0 ? min(100, round((int) $row['sold_count'] / (int) $row['quota'] * 100)) : 0;
            return '<div class="w-28"><div class="flex items-center justify-between text-[10px]"><span class="font-semibold">' . (int) $row['sold_count'] . '/' . (int) $row['quota'] . '</span><span class="text-muted">' . $percent . '%</span></div><div class="progress-track mt-1"><div class="progress-bar" style="width:' . $percent . '%"></div></div></div>';
        }],
        ['label' => 'Status', 'render' => fn ($row) => status_badge($row['status'])],
    ],
    'row_actions' => fn ($row) => '<a href="' . e(url('admin/master/event.php?event=' . (int) $row['event_id'])) . '" class="btn-icon inline-flex items-center justify-center rounded-lg text-brand-700 hover:bg-brand-50" title="Detail event">' . icon('calendar', 'h-4 w-4') . '</a>',
]);
