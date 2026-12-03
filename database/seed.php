<?php

/**
 * Seeder: roles, permissions, staff, demo master data, demo transactions.
 * Usage: docker exec php8.5-apache php /var/www/html/concert_buddy/database/seed.php
 *        ... seed.php --force   (wipe app data and reseed)
 */

declare(strict_types=1);

require __DIR__ . '/../config/env.php';
load_env(dirname(__DIR__) . '/.env');

date_default_timezone_set(env_required('APP_TIMEZONE'));

$host = env_required('DB_HOST');
$port = env_required('DB_PORT');
$database = env_required('DB_DATABASE');
$username = env_required('DB_USERNAME');
$password = env_required('DB_PASSWORD');

try {
    $pdo = new PDO(
        "mysql:host={$host};port={$port};dbname={$database};charset=utf8mb4",
        $username,
        $password,
        [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC]
    );
} catch (PDOException $e) {
    fwrite(STDERR, "DB connection failed: {$e->getMessage()}\n");
    exit(1);
}

$offset = (new DateTime('now', new DateTimeZone(env_required('APP_TIMEZONE'))))->format('P');
$pdo->exec('SET time_zone = ' . $pdo->quote($offset));

$force = in_array('--force', $argv, true);

$tables = [
    'activity_logs', 'event_live_requests', 'event_live_state', 'event_setlist_items',
    'notifications', 'message_attachments', 'messages', 'community_messages', 'community_members',
    'communities', 'friendships', 'favorites', 'cart_items', 'refunds', 'checkins', 'ticket_scans',
    'tickets', 'payments', 'promo_redemptions', 'order_items', 'orders', 'event_seats',
    'event_map_zones', 'promos', 'event_ticket_types', 'event_artists', 'events', 'payment_methods',
    'settings', 'ticket_categories', 'vendors', 'venues', 'artists', 'visitors', 'event_staff',
    'users', 'role_permissions', 'permissions', 'roles',
];

if ($force) {
    $pdo->exec('SET FOREIGN_KEY_CHECKS = 0');
    foreach ($tables as $table) {
        $pdo->exec("TRUNCATE TABLE `$table`");
    }
    $pdo->exec('SET FOREIGN_KEY_CHECKS = 1');
}

$existing = (int) $pdo->query('SELECT COUNT(*) FROM roles')->fetchColumn();

if ($existing > 0 && !$force) {
    fwrite(STDOUT, "Database already seeded. Use --force to reset demo data.\n");
    exit(0);
}

$pdo->beginTransaction();

try {
    $roles = [
        ['admin', 'Admin', 'Kelola seluruh sistem, pengguna, transaksi, dan laporan'],
        ['kasir', 'Kasir', 'Penjualan tiket langsung di venue / POS'],
        ['petugas_gate', 'Petugas Gate', 'Scan QR, validasi tiket, dan check-in pengunjung'],
        ['operator_event', 'Operator Event', 'Kelola event yang ditugaskan dan pantau penjualannya'],
        ['user', 'User', 'Pembeli tiket dan pengguna aplikasi Concert Buddy'],
    ];
    $roleStmt = $pdo->prepare('INSERT INTO roles (name, label, description) VALUES (?, ?, ?)');
    foreach ($roles as $role) {
        $roleStmt->execute($role);
    }
    $roleIds = [];
    foreach ($pdo->query('SELECT id, name FROM roles')->fetchAll() as $row) {
        $roleIds[$row['name']] = (int) $row['id'];
    }

    $permissions = [
        ['dashboard.view', 'dashboard', 'Lihat dashboard'],
        ['events.manage', 'master', 'Kelola event dan jadwal'],
        ['artists.manage', 'master', 'Kelola artis'],
        ['venues.manage', 'master', 'Kelola venue'],
        ['categories.manage', 'master', 'Kelola kategori tiket'],
        ['prices.manage', 'master', 'Kelola harga tiket'],
        ['promos.manage', 'master', 'Kelola promo'],
        ['payment_methods.manage', 'master', 'Kelola metode pembayaran'],
        ['vendors.manage', 'master', 'Kelola vendor'],
        ['visitors.manage', 'master', 'Kelola data pengunjung'],
        ['users.manage', 'system', 'Kelola pengguna'],
        ['roles.manage', 'system', 'Kelola hak akses'],
        ['pos.use', 'transaction', 'Gunakan POS kasir'],
        ['orders.view', 'transaction', 'Lihat pesanan'],
        ['payments.verify', 'transaction', 'Verifikasi pembayaran'],
        ['refunds.manage', 'transaction', 'Kelola refund'],
        ['tickets.manage', 'transaction', 'Kelola tiket'],
        ['scan.use', 'gate', 'Scan tiket di gate'],
        ['checkins.view', 'gate', 'Lihat check-in'],
        ['reports.view', 'report', 'Lihat laporan'],
        ['live.manage', 'event', 'Kelola live concert'],
        ['settings.manage', 'system', 'Kelola pengaturan'],
    ];
    $permStmt = $pdo->prepare('INSERT INTO permissions (name, module, label) VALUES (?, ?, ?)');
    foreach ($permissions as $permission) {
        $permStmt->execute($permission);
    }
    $permIds = [];
    foreach ($pdo->query('SELECT id, name FROM permissions')->fetchAll() as $row) {
        $permIds[$row['name']] = (int) $row['id'];
    }

    $rolePerms = [
        'admin' => array_keys($permIds),
        'kasir' => ['dashboard.view', 'pos.use', 'orders.view', 'visitors.manage', 'reports.view'],
        'petugas_gate' => ['scan.use', 'checkins.view'],
        'operator_event' => ['dashboard.view', 'events.manage', 'prices.manage', 'reports.view', 'live.manage'],
        'user' => [],
    ];
    $rpStmt = $pdo->prepare('INSERT INTO role_permissions (role_id, permission_id) VALUES (?, ?)');
    foreach ($rolePerms as $roleName => $names) {
        foreach ($names as $name) {
            $rpStmt->execute([$roleIds[$roleName], $permIds[$name]]);
        }
    }

    $users = [
        ['admin', 'Admin Concert Buddy', 'admin', 'admin@concertbuddy.test', '081200000001', 'Admin123!', 'Jakarta'],
        ['kasir', 'Raka Kasir', 'kasir', 'kasir@concertbuddy.test', '081200000002', 'Kasir123!', 'Jakarta'],
        ['petugas_gate', 'Gita Gate', 'gate', 'gate@concertbuddy.test', '081200000003', 'Gate123!', 'Jakarta'],
        ['operator_event', 'Oka Operator', 'operator', 'operator@concertbuddy.test', '081200000004', 'Operator123!', 'Bandung'],
        ['user', 'Budi Santoso', 'budi', 'budi@concertbuddy.test', '081200000005', 'User123!', 'Jakarta'],
        ['user', 'Sinta Maharani', 'sinta', 'sinta@concertbuddy.test', '081200000006', 'User123!', 'Bandung'],
        ['user', 'Dimas Prakoso', 'dimas', 'dimas@concertbuddy.test', '081200000007', 'User123!', 'Surabaya'],
    ];
    $userStmt = $pdo->prepare(
        'INSERT INTO users (role_id, name, username, email, phone, password, city, status, created_at, updated_at)
         VALUES (?, ?, ?, ?, ?, ?, ?, "active", NOW(), NOW())'
    );
    foreach ($users as $user) {
        $userStmt->execute([
            $roleIds[$user[0]],
            $user[1],
            $user[2],
            $user[3],
            $user[4],
            password_hash($user[5], PASSWORD_DEFAULT),
            $user[6],
        ]);
    }
    $userIds = [];
    foreach ($pdo->query('SELECT id, username FROM users')->fetchAll() as $row) {
        $userIds[$row['username']] = (int) $row['id'];
    }

    $settings = [
        ['site_name', 'Concert Buddy', 'general'],
        ['site_tagline', 'Temukan konser, temukan teman, hidupkan malam.', 'general'],
        ['app_icon', '', 'general'],
        ['contact_email', 'hello@concertbuddy.test', 'general'],
        ['contact_phone', '0812-0000-0000', 'general'],
        ['address', 'Jl. Musik No. 10, Jakarta', 'general'],
        ['ticket_expiry_minutes', '30', 'transaction'],
        ['max_tickets_per_order', '6', 'transaction'],
        ['refund_window_days', '7', 'transaction'],
        ['instagram', '@concertbuddy', 'social'],
    ];
    $settingStmt = $pdo->prepare('INSERT INTO settings (setting_key, setting_value, group_name) VALUES (?, ?, ?)');
    foreach ($settings as $setting) {
        $settingStmt->execute($setting);
    }

    $categories = [
        ['Regular', 'REG', '#8A7AA5', 1],
        ['VIP', 'VIP', '#9B51D0', 2],
        ['VVIP', 'VVIP', '#E45BAF', 3],
    ];
    $catStmt = $pdo->prepare('INSERT INTO ticket_categories (name, code, color, sort_order) VALUES (?, ?, ?, ?)');
    foreach ($categories as $category) {
        $catStmt->execute($category);
    }
    $catIds = [];
    foreach ($pdo->query('SELECT id, code FROM ticket_categories')->fetchAll() as $row) {
        $catIds[$row['code']] = (int) $row['id'];
    }

    $methods = [
        ['CASH', 'Tunai', 'cash', null, null, 'Pembayaran tunai di kasir venue.'],
        ['BCA', 'Transfer Bank BCA', 'transfer', '1234567890', 'PT Concert Buddy Nusantara', 'Transfer sesuai total, lalu unggah bukti transfer.'],
        ['MANDIRI', 'Transfer Bank Mandiri', 'transfer', '9876543210', 'PT Concert Buddy Nusantara', 'Transfer sesuai total, lalu unggah bukti transfer.'],
        ['DANA', 'DANA', 'ewallet', '081200000000', 'Concert Buddy', 'Kirim saldo ke nomor DANA di atas, lalu unggah bukti.'],
        ['OVO', 'OVO', 'ewallet', '081200000000', 'Concert Buddy', 'Kirim saldo ke nomor OVO di atas, lalu unggah bukti.'],
        ['QRIS', 'QRIS', 'qris', '-', 'Concert Buddy', 'Scan QRIS pada aplikasi pembayaran, lalu unggah bukti.'],
    ];
    $methodStmt = $pdo->prepare(
        'INSERT INTO payment_methods (code, name, method_type, account_number, account_name, instructions) VALUES (?, ?, ?, ?, ?, ?)'
    );
    foreach ($methods as $method) {
        $methodStmt->execute($method);
    }
    $methodIds = [];
    foreach ($pdo->query('SELECT id, code FROM payment_methods')->fetchAll() as $row) {
        $methodIds[$row['code']] = (int) $row['id'];
    }

    $vendorStmt = $pdo->prepare('INSERT INTO vendors (name, vendor_type, contact, email) VALUES (?, ?, ?, ?)');
    $vendorStmt->execute(['Buddy Live Indonesia', 'organizer', '0812-1111-2222', 'hello@buddylive.test']);
    $vendorLive = (int) $pdo->lastInsertId();
    $vendorStmt->execute(['Soundscape Asia', 'organizer', '0812-3333-4444', 'team@soundscape.test']);
    $vendorSound = (int) $pdo->lastInsertId();

    $venueStmt = $pdo->prepare('INSERT INTO venues (name, city, address, capacity, map_url) VALUES (?, ?, ?, ?, ?)');
    $venueStmt->execute(['Gelora Bung Karno Stadium', 'Jakarta', 'Jl. Pintu Satu Senayan, Jakarta Pusat', 80000, 'https://maps.google.com/?q=Gelora+Bung+Karno']);
    $venueGbk = (int) $pdo->lastInsertId();
    $venueStmt->execute(['Istora Senayan', 'Jakarta', 'Jl. Pintu Satu Senayan, Jakarta Pusat', 10000, 'https://maps.google.com/?q=Istora+Senayan']);
    $venueIstora = (int) $pdo->lastInsertId();
    $venueStmt->execute(['Grand City Convention Hall', 'Surabaya', 'Jl. Walikota Mustajab No.1, Surabaya', 15000, 'https://maps.google.com/?q=Grand+City+Surabaya']);
    $venueSurabaya = (int) $pdo->lastInsertId();
    $venueStmt->execute(['GWK Cultural Park', 'Bali', 'Jl. Raya Uluwatu, Ungasan, Badung', 20000, 'https://maps.google.com/?q=GWK+Cultural+Park']);
    $venueBali = (int) $pdo->lastInsertId();

    $artists = [
        ['Hindia', 'hindia', 'Indie Pop', 'Baskara Putra, penulis lagu dan vokalis yang dikenal lewat lirik reflektifnya.', '#9B51D0'],
        ['Bernadya', 'bernadya', 'Pop', 'Penyanyi pop dengan suara hangat dan lirik yang dekat dengan keseharian.', '#E45BAF'],
        ['Tulus', 'tulus', 'Pop Soul', 'Penyanyi dan penulis lagu Indonesia dengan karakter vokal khas.', '#5B2A8C'],
        ['Nadin Amizah', 'nadin-amizah', 'Folk Pop', 'Penyanyi folk pop dengan puisi yang lembut dan jujur.', '#B25FE0'],
        ['Feast', 'feast', 'Rock', 'Band rock alternatif dengan energi panggung yang meledak.', '#7B3BB5'],
        ['Sheila On 7', 'sheila-on-7', 'Pop Rock', 'Band legendaris dengan lagu-lagu yang melekat di generasi.', '#8A3FC4'],
        ['Raisa', 'raisa', 'Pop', 'Diva pop Indonesia dengan suara yang kuat dan elegan.', '#E45BAF'],
        ['Pamungkas', 'pamungkas', 'Indie Pop', 'Musisi serba bisa dengan gaya panggung yang ekspresif.', '#9B51D0'],
    ];
    $artistStmt = $pdo->prepare('INSERT INTO artists (name, slug, genre, bio) VALUES (?, ?, ?, ?)');
    foreach ($artists as $artist) {
        $artistStmt->execute([$artist[0], $artist[1], $artist[2], $artist[3]]);
    }
    $artistIds = [];
    foreach ($pdo->query('SELECT id, slug FROM artists')->fetchAll() as $row) {
        $artistIds[$row['slug']] = (int) $row['id'];
    }

    $eventRows = [
        [
            'Neon Bloom Fest 2026', 'neon-bloom-fest-2026', $vendorLive, $venueGbk,
            'Festival musik dua panggung dengan lineup lintas genre. Rayakan malam dengan cahaya, suara, dan ribuan teman baru.',
            date('Y-m-d 19:00:00', strtotime('+18 days')),
            date('Y-m-d 23:59:00', strtotime('+18 days')),
            date('Y-m-d 10:00:00', strtotime('-5 days')),
            date('Y-m-d 18:00:00', strtotime('+18 days')),
            'on_sale',
            '#7B3BB5', '#E45BAF',
        ],
        [
            'Midnight Symphony: Aurora', 'midnight-symphony-aurora', $vendorSound, $venueIstora,
            'Konser intim dengan orkestra dan penampilan spesial. Malam yang tenang, suara yang megah.',
            date('Y-m-d 20:00:00', strtotime('+40 days')),
            date('Y-m-d 23:00:00', strtotime('+40 days')),
            date('Y-m-d 10:00:00', strtotime('-2 days')),
            date('Y-m-d 19:00:00', strtotime('+40 days')),
            'published',
            '#2E1F4A', '#9B51D0',
        ],
        [
            'Soundwave Surabaya', 'soundwave-surabaya', $vendorLive, $venueSurabaya,
            'Gelombang musik dari timur Jawa. Satu panggung, energi tanpa henti, dan kota yang tidak tidur.',
            date('Y-m-d 18:30:00', strtotime('+25 days')),
            date('Y-m-d 22:30:00', strtotime('+25 days')),
            date('Y-m-d 10:00:00', strtotime('-7 days')),
            date('Y-m-d 17:30:00', strtotime('+25 days')),
            'on_sale',
            '#8A3FC4', '#B25FE0',
        ],
        [
            'Acoustic Sunset Bali', 'acoustic-sunset-bali', $vendorSound, $venueBali,
            'Senja, akustik, dan laut. Konser santai di tepi budaya Bali untuk kamu dan teman-teman.',
            date('Y-m-d 17:00:00', strtotime('+60 days')),
            date('Y-m-d 21:00:00', strtotime('+60 days')),
            date('Y-m-d 10:00:00', strtotime('-1 day')),
            date('Y-m-d 16:00:00', strtotime('+60 days')),
            'on_sale',
            '#5B2A8C', '#E45BAF',
        ],
    ];

    $posterDir = dirname(__DIR__) . '/uploads/posters';
    if (!is_dir($posterDir)) {
        mkdir($posterDir, 0755, true);
    }

    $eventStmt = $pdo->prepare(
        'INSERT INTO events (vendor_id, venue_id, title, slug, description, poster, start_at, end_at, sales_start_at, sales_end_at, status, created_by, created_at, updated_at)
         VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, NOW(), NOW())'
    );
    $eventIds = [];
    foreach ($eventRows as $index => $event) {
        $slug = $event[1];
        $poster = 'uploads/posters/' . $slug . '.svg';
        $svg = '<svg xmlns="http://www.w3.org/2000/svg" width="600" height="800" viewBox="0 0 600 800">'
            . '<defs><linearGradient id="g" x1="0" y1="0" x2="1" y2="1"><stop offset="0" stop-color="' . $event[10] . '"/><stop offset="1" stop-color="' . $event[11] . '"/></linearGradient>'
            . '<radialGradient id="r" cx="50%" cy="35%" r="70%"><stop offset="0" stop-color="#ffffff" stop-opacity=".35"/><stop offset="1" stop-color="#ffffff" stop-opacity="0"/></radialGradient></defs>'
            . '<rect width="600" height="800" fill="url(#g)"/><circle cx="480" cy="140" r="190" fill="url(#r)"/>'
            . '<circle cx="90" cy="680" r="220" fill="#ffffff" opacity=".08"/><circle cx="500" cy="600" r="90" fill="#ffffff" opacity=".12"/>'
            . '<text x="48" y="120" font-family="Poppins, Arial, sans-serif" font-size="18" letter-spacing="6" fill="#ffffff" opacity=".8">CONCERT BUDDY</text>'
            . '<text x="48" y="360" font-family="Poppins, Arial, sans-serif" font-size="54" font-weight="700" fill="#ffffff">' . htmlspecialchars(explode(' ', $event[0])[0], ENT_QUOTES) . '</text>'
            . '<text x="48" y="420" font-family="Poppins, Arial, sans-serif" font-size="54" font-weight="700" fill="#ffffff">' . htmlspecialchars(implode(' ', array_slice(explode(' ', $event[0]), 1)), ENT_QUOTES) . '</text>'
            . '<text x="48" y="500" font-family="Poppins, Arial, sans-serif" font-size="20" fill="#ffffff" opacity=".85">' . htmlspecialchars(date('d M Y', strtotime($event[5])), ENT_QUOTES) . '</text>'
            . '<text x="48" y="700" font-family="Poppins, Arial, sans-serif" font-size="16" letter-spacing="3" fill="#ffffff" opacity=".7">LIVE THE MOMENT</text>'
            . '</svg>';
        file_put_contents($posterDir . '/' . $slug . '.svg', $svg);

        $eventStmt->execute([
            $event[2], $event[3], $event[0], $slug, $event[4], $poster,
            $event[5], $event[6], $event[7], $event[8], $event[9], $userIds['admin'],
        ]);
        $eventIds[$slug] = (int) $pdo->lastInsertId();
    }

    $eaStmt = $pdo->prepare('INSERT INTO event_artists (event_id, artist_id, is_headliner, performance_order) VALUES (?, ?, ?, ?)');
    $lineups = [
        'neon-bloom-fest-2026' => [['hindia', 1], ['bernadya', 0], ['feast', 0], ['pamungkas', 0]],
        'midnight-symphony-aurora' => [['tulus', 1], ['raisa', 0], ['nadin-amizah', 0]],
        'soundwave-surabaya' => [['sheila-on-7', 1], ['feast', 0], ['pamungkas', 0]],
        'acoustic-sunset-bali' => [['nadin-amizah', 1], ['hindia', 0], ['bernadya', 0]],
    ];
    foreach ($lineups as $slug => $lineup) {
        $order = 1;
        foreach ($lineup as $item) {
            $eaStmt->execute([$eventIds[$slug], $artistIds[$item[0]], $item[1], $order++]);
        }
    }

    $ttStmt = $pdo->prepare(
        'INSERT INTO event_ticket_types (event_id, ticket_category_id, name, price, quota, max_per_order, seating_mode, description, status)
         VALUES (?, ?, ?, ?, ?, ?, ?, ?, "active")'
    );
    $typeIds = [];
    $typeRows = [
        'neon-bloom-fest-2026' => [
            ['Regular', 'REG', 350000, 600, 6, 'general', 'Akses area festival dan panggung utama.'],
            ['VIP', 'VIP', 750000, 220, 4, 'general', 'Area VIP dengan akses gate khusus dan viewing deck.'],
            ['VVIP', 'VVIP', 1500000, 30, 2, 'reserved', 'Kursi bernomor di baris depan plus merchandise eksklusif.'],
        ],
        'midnight-symphony-aurora' => [
            ['Regular', 'REG', 450000, 400, 6, 'general', 'Akses tribun reguler.'],
            ['VIP', 'VIP', 900000, 150, 4, 'general', 'Tribun VIP dengan jarak pandang lebih dekat.'],
            ['VVIP', 'VVIP', 1800000, 30, 2, 'reserved', 'Kursi premium di area orkestra.'],
        ],
        'soundwave-surabaya' => [
            ['Regular', 'REG', 300000, 500, 6, 'general', 'Festival standing area.'],
            ['VIP', 'VIP', 650000, 180, 4, 'general', 'VIP deck dengan akses cepat.'],
            ['VVIP', 'VVIP', 1200000, 30, 2, 'reserved', 'Kursi bernomor di depan panggung.'],
        ],
        'acoustic-sunset-bali' => [
            ['Regular', 'REG', 275000, 350, 6, 'general', 'Area taman dengan bean bag.'],
            ['VIP', 'VIP', 600000, 120, 4, 'general', 'Area deck menghadap panggung.'],
            ['VVIP', 'VVIP', 1100000, 30, 2, 'reserved', 'Meja premium untuk dua orang.'],
        ],
    ];
    foreach ($typeRows as $slug => $rows) {
        foreach ($rows as $row) {
            $ttStmt->execute([
                $eventIds[$slug], $catIds[$row[1]], $row[0], $row[2], $row[3], $row[4], $row[5], $row[6],
            ]);
            $typeIds[$slug][$row[1]] = (int) $pdo->lastInsertId();
        }
    }

    $zoneStmt = $pdo->prepare(
        'INSERT INTO event_map_zones (event_id, name, zone_type, code, color, x_percent, y_percent, width_percent, height_percent, capacity, description)
         VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)'
    );
    $zoneIds = [];
    $zones = [
        ['Main Stage', 'stage', 'STG', '#2E1F4A', 25, 4, 50, 10, 0, 'Panggung utama dan LED screen.'],
        ['Gate A', 'gate', 'GA', '#9B51D0', 6, 86, 16, 8, 0, 'Gate masuk utama untuk e-ticket.'],
        ['Gate B', 'gate', 'GB', '#9B51D0', 78, 86, 16, 8, 0, 'Gate masuk area VIP.'],
        ['Meetup Point', 'meetup', 'MTP', '#E45BAF', 70, 62, 22, 12, 0, 'Titik kumpul Concert Buddy. Cocok untuk janjian dengan teman.'],
        ['Medical Tent', 'medical', 'MED', '#EF4444', 6, 62, 16, 10, 0, 'Pos kesehatan dan bantuan darurat.'],
        ['Merchandise', 'merch', 'MRC', '#F59E0B', 40, 80, 18, 8, 0, 'Booth merchandise resmi.'],
        ['Food Court', 'food', 'FNB', '#10B981', 70, 40, 20, 10, 0, 'Area makanan dan minuman.'],
        ['Festival Ground', 'seating', 'FEST', '#8A7AA5', 18, 24, 64, 30, 800, 'Area festival standing.'],
        ['VIP Deck', 'seating', 'VIP', '#9B51D0', 18, 56, 30, 18, 220, 'Area viewing deck VIP.'],
        ['VVIP Seating', 'seating', 'VVIP', '#E45BAF', 52, 56, 26, 18, 60, 'Kursi bernomor VVIP.'],
    ];
    foreach ($eventIds as $slug => $eventId) {
        foreach ($zones as $zone) {
            $zoneStmt->execute([$eventId, $zone[0], $zone[1], $zone[2], $zone[3], $zone[4], $zone[5], $zone[6], $zone[7], $zone[8], $zone[9]]);
            $zoneIds[$slug][$zone[2]] = (int) $pdo->lastInsertId();
        }
    }

    $seatStmt = $pdo->prepare(
        'INSERT INTO event_seats (event_id, zone_id, event_ticket_type_id, row_label, seat_number, status)
         VALUES (?, ?, ?, ?, ?, "available")'
    );
    foreach ($eventIds as $slug => $eventId) {
        if (!isset($typeIds[$slug]['VVIP'])) {
            continue;
        }
        foreach (['A', 'B', 'C'] as $row) {
            for ($number = 1; $number <= 10; $number++) {
                $seatStmt->execute([$eventId, $zoneIds[$slug]['VVIP'], $typeIds[$slug]['VVIP'], $row, (string) $number]);
            }
        }
    }

    $promoStmt = $pdo->prepare(
        'INSERT INTO promos (code, name, promo_type, value, min_purchase, max_discount, quota, event_id, starts_at, ends_at, status)
         VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, "active")'
    );
    $promoStmt->execute(['NEON10', 'Neon Bloom 10%', 'percent', 10, 250000, 100000, 200, $eventIds['neon-bloom-fest-2026'], date('Y-m-d H:i:s', strtotime('-5 days')), date('Y-m-d H:i:s', strtotime('+17 days'))]);
    $promoStmt->execute(['BUDDY50', 'Potongan Buddy 50K', 'fixed', 50000, 300000, 0, 300, null, date('Y-m-d H:i:s', strtotime('-10 days')), date('Y-m-d H:i:s', strtotime('+60 days'))]);
    $promoStmt->execute(['SUNSET15', 'Sunset 15%', 'percent', 15, 500000, 150000, 100, $eventIds['acoustic-sunset-bali'], date('Y-m-d H:i:s', strtotime('-1 day')), date('Y-m-d H:i:s', strtotime('+59 days'))]);

    $staffStmt = $pdo->prepare('INSERT INTO event_staff (event_id, user_id, staff_role) VALUES (?, ?, "operator")');
    $staffStmt->execute([$eventIds['neon-bloom-fest-2026'], $userIds['operator']]);
    $staffStmt->execute([$eventIds['soundwave-surabaya'], $userIds['operator']]);

    $commStmt = $pdo->prepare(
        'INSERT INTO communities (name, slug, description, cover, city, event_id, created_by, member_count, created_at)
         VALUES (?, ?, ?, ?, ?, ?, ?, ?, NOW())'
    );
    $commStmt->execute(['Jakarta Concert Lovers', 'jakarta-concert-lovers', 'Komunitas pecinta konser Jakarta. Share info lineup, meetup, dan tiket.', 'uploads/communities/jakarta-concert-lovers.svg', 'Jakarta', $eventIds['neon-bloom-fest-2026'], $userIds['budi'], 3]);
    $commJakarta = (int) $pdo->lastInsertId();
    $commStmt->execute(['Hindia Nation', 'hindia-nation', 'Ruang diskusi dan meetup untuk penggemar Hindia.', 'uploads/communities/hindia-nation.svg', 'Bandung', $eventIds['neon-bloom-fest-2026'], $userIds['sinta'], 3]);
    $commHindia = (int) $pdo->lastInsertId();
    $commStmt->execute(['Surabaya Music Scene', 'surabaya-music-scene', 'Dari Soundwave sampai gig kecil di Surabaya. Semua ada di sini.', 'uploads/communities/surabaya-music-scene.svg', 'Surabaya', $eventIds['soundwave-surabaya'], $userIds['dimas'], 2]);
    $commSurabaya = (int) $pdo->lastInsertId();

    $cmStmt = $pdo->prepare('INSERT INTO community_members (community_id, user_id, member_role) VALUES (?, ?, ?)');
    $cmStmt->execute([$commJakarta, $userIds['budi'], 'owner']);
    $cmStmt->execute([$commJakarta, $userIds['sinta'], 'member']);
    $cmStmt->execute([$commJakarta, $userIds['dimas'], 'member']);
    $cmStmt->execute([$commHindia, $userIds['sinta'], 'owner']);
    $cmStmt->execute([$commHindia, $userIds['budi'], 'member']);
    $cmStmt->execute([$commHindia, $userIds['dimas'], 'member']);
    $cmStmt->execute([$commSurabaya, $userIds['dimas'], 'owner']);
    $cmStmt->execute([$commSurabaya, $userIds['sinta'], 'member']);

    $cmsgStmt = $pdo->prepare('INSERT INTO community_messages (community_id, user_id, message, created_at) VALUES (?, ?, ?, ?)');
    $cmsgStmt->execute([$commJakarta, $userIds['budi'], 'Halo semua! Ada yang mau meetup di Gate A Neon Bloom nanti?', date('Y-m-d H:i:s', strtotime('-2 hours'))]);
    $cmsgStmt->execute([$commJakarta, $userIds['sinta'], 'Aku ikut! Titik kumpulnya di Meetup Point ya.', date('Y-m-d H:i:s', strtotime('-90 minutes'))]);
    $cmsgStmt->execute([$commJakarta, $userIds['dimas'], 'Bisa banget. Aku bawa glowstick purple nih.', date('Y-m-d H:i:s', strtotime('-45 minutes'))]);
    $cmsgStmt->execute([$commHindia, $userIds['sinta'], 'Lagu mana yang paling kalian tunggu?', date('Y-m-d H:i:s', strtotime('-3 hours'))]);
    $cmsgStmt->execute([$commHindia, $userIds['budi'], 'Secukupnya dan Evaluasi pasti seru.', date('Y-m-d H:i:s', strtotime('-2 hours'))]);

    $friendStmt = $pdo->prepare('INSERT INTO friendships (requester_id, addressee_id, status, created_at, responded_at) VALUES (?, ?, ?, ?, ?)');
    $friendStmt->execute([$userIds['budi'], $userIds['sinta'], 'accepted', date('Y-m-d H:i:s', strtotime('-8 days')), date('Y-m-d H:i:s', strtotime('-7 days'))]);
    $friendStmt->execute([$userIds['budi'], $userIds['dimas'], 'pending', date('Y-m-d H:i:s', strtotime('-1 day')), null]);
    $friendStmt->execute([$userIds['sinta'], $userIds['dimas'], 'accepted', date('Y-m-d H:i:s', strtotime('-4 days')), date('Y-m-d H:i:s', strtotime('-3 days'))]);

    $msgStmt = $pdo->prepare('INSERT INTO messages (sender_id, receiver_id, message, is_read, created_at) VALUES (?, ?, ?, ?, ?)');
    $msgStmt->execute([$userIds['sinta'], $userIds['budi'], 'Bud, jadi nonton Neon Bloom? Aku udah ambil tiket VIP.', 1, date('Y-m-d H:i:s', strtotime('-3 hours'))]);
    $msgStmt->execute([$userIds['budi'], $userIds['sinta'], 'Jadi dong! Aku VVIP, nanti ketemu di Meetup Point ya.', 0, date('Y-m-d H:i:s', strtotime('-2 hours'))]);
    $msgStmt->execute([$userIds['dimas'], $userIds['budi'], 'Budi, nanti aku ikut ke GBK ya. Titip tiket?', 0, date('Y-m-d H:i:s', strtotime('-1 hour'))]);

    $setlistStmt = $pdo->prepare(
        'INSERT INTO event_setlist_items (event_id, position, title, artist, duration_seconds, is_current, played_at) VALUES (?, ?, ?, ?, ?, ?, ?)'
    );
    $setlist = [
        ['Pembuka', 'Neon Bloom Orchestra', 240],
        ['Secukupnya', 'Hindia', 230],
        ['Evaluasi', 'Hindia', 220],
        ['Masa Muda', 'Feast', 260],
        ['Dia Suka Angka', 'Bernadya', 210],
        ['One Only', 'Pamungkas', 250],
        ['To The Bone', 'Pamungkas', 240],
    ];
    $setlistIds = [];
    foreach ($setlist as $index => $song) {
        $setlistStmt->execute([
            $eventIds['neon-bloom-fest-2026'], $index + 1, $song[0], $song[1], $song[2],
            $index === 1 ? 1 : 0,
            $index === 0 ? date('Y-m-d H:i:s', strtotime('-8 minutes')) : null,
        ]);
        $setlistIds[] = (int) $pdo->lastInsertId();
    }

    $pdo->prepare(
        'INSERT INTO event_live_state (event_id, is_live, current_setlist_id, volume_level, vibe_level, glowstick_mode, message, updated_by)
         VALUES (?, 1, ?, 82, 90, "purple-pulse", "Neon Bloom Fest sedang live! Nyalakan glowstick dan nyanyikan lagu berikutnya.", ?)'
    )->execute([$eventIds['neon-bloom-fest-2026'], $setlistIds[1], $userIds['operator']]);

    $reqStmt = $pdo->prepare('INSERT INTO event_live_requests (event_id, user_id, request_type, payload, created_at) VALUES (?, ?, ?, ?, ?)');
    $reqStmt->execute([$eventIds['neon-bloom-fest-2026'], $userIds['budi'], 'encore', 'Evaluasi', date('Y-m-d H:i:s', strtotime('-10 minutes'))]);
    $reqStmt->execute([$eventIds['neon-bloom-fest-2026'], $userIds['sinta'], 'glowstick', 'purple', date('Y-m-d H:i:s', strtotime('-8 minutes'))]);

    $pdo->commit();
} catch (Throwable $e) {
    $pdo->rollBack();
    fwrite(STDERR, "Seed failed: {$e->getMessage()}\n");
    exit(1);
}

// Demo transactions use the real domain services so stock, tickets, and logs stay consistent.
require __DIR__ . '/../config/config.php';

try {
    $adminId = $userIds['admin'];
    $kasirId = $userIds['kasir'];
    $gateId = $userIds['gate'];
    $budiId = $userIds['budi'];
    $sintaId = $userIds['sinta'];
    $dimasId = $userIds['dimas'];

    $usersById = [];
    foreach ($pdo->query('SELECT * FROM users')->fetchAll() as $row) {
        $usersById[(int) $row['id']] = $row;
    }

    $mkVisitor = function (int $userId) use ($usersById): array {
        $user = $usersById[$userId];
        return ['name' => $user['name'], 'email' => $user['email'], 'phone' => $user['phone']];
    };

    $onlineOrder = function (int $userId, string $slug, string $category, int $qty, ?string $promo = null) use ($mkVisitor, $typeIds, $eventIds): array {
        return create_order([
            'channel' => 'online',
            'items' => [$typeIds[$slug][$category] => $qty],
            'user_id' => $userId,
            'visitor' => $mkVisitor($userId),
            'promo_code' => $promo,
        ]);
    };

    $paidOrders = [];

    $order1 = $onlineOrder($budiId, 'neon-bloom-fest-2026', 'VVIP', 1, 'NEON10');
    $payment1 = create_payment($order1['id'], $methodIds['BCA'], null, 'TRX-NEON-001');
    mark_order_paid($order1['id'], $payment1, $adminId, 'Bukti transfer valid');
    $paidOrders[] = $order1['id'];

    $order2 = $onlineOrder($budiId, 'soundwave-surabaya', 'REG', 1);
    create_payment($order2['id'], $methodIds['DANA'], 'uploads/proofs/demo-proof.svg', 'TRX-SW-002');

    $order3 = $onlineOrder($sintaId, 'midnight-symphony-aurora', 'REG', 2, 'BUDDY50');
    $payment3 = create_payment($order3['id'], $methodIds['MANDIRI'], null, 'TRX-AURORA-003');
    mark_order_paid($order3['id'], $payment3, $adminId, 'Transfer terverifikasi');
    $paidOrders[] = $order3['id'];

    $order4 = $onlineOrder($sintaId, 'acoustic-sunset-bali', 'VVIP', 1, 'SUNSET15');
    $payment4 = create_payment($order4['id'], $methodIds['OVO'], null, 'TRX-SUNSET-004');
    mark_order_paid($order4['id'], $payment4, $adminId, 'Pembayaran OVO valid');
    $paidOrders[] = $order4['id'];

    $order5 = $onlineOrder($dimasId, 'neon-bloom-fest-2026', 'REG', 2);
    $payment5 = create_payment($order5['id'], $methodIds['QRIS'], null, 'TRX-NEON-005');
    mark_order_paid($order5['id'], $payment5, $adminId, 'QRIS sukses');
    $paidOrders[] = $order5['id'];

    $posVisitor = ['name' => 'Rina Wijaya', 'email' => 'rina@example.test', 'phone' => '081277700011'];
    $order6 = create_order([
        'channel' => 'pos',
        'items' => [$typeIds['soundwave-surabaya']['VIP'] => 2],
        'visitor' => $posVisitor,
        'created_by' => $kasirId,
        'notes' => 'Pembelian di booth venue',
    ]);
    pay_order_pos($order6['id'], $methodIds['CASH']);
    $paidOrders[] = $order6['id'];

    $posVisitor2 = ['name' => 'Andi Pratama', 'email' => 'andi@example.test', 'phone' => '081277700022'];
    $order7 = create_order([
        'channel' => 'pos',
        'items' => [$typeIds['acoustic-sunset-bali']['REG'] => 1],
        'visitor' => $posVisitor2,
        'created_by' => $kasirId,
        'notes' => 'Walk-in customer',
    ]);
    pay_order_pos($order7['id'], $methodIds['CASH']);
    $paidOrders[] = $order7['id'];

    $proofDir = dirname(__DIR__) . '/uploads/proofs';
    if (!is_dir($proofDir)) {
        mkdir($proofDir, 0755, true);
    }
    file_put_contents($proofDir . '/demo-proof.svg', '<svg xmlns="http://www.w3.org/2000/svg" width="600" height="800"><rect width="600" height="800" fill="#F6EEFC"/><rect x="40" y="40" width="520" height="720" rx="24" fill="#fff"/><text x="80" y="130" font-family="Arial" font-size="28" font-weight="bold" fill="#2E1F4A">Bukti Transfer Demo</text><text x="80" y="190" font-family="Arial" font-size="18" fill="#8A7AA5">DANA · 081200000000</text><text x="80" y="250" font-family="Arial" font-size="18" fill="#2E1F4A">Nominal: Rp 300.000</text><text x="80" y="300" font-family="Arial" font-size="18" fill="#2E1F4A">Status: Berhasil</text><text x="80" y="700" font-family="Arial" font-size="14" fill="#8A7AA5">Gambar demo untuk verifikasi pembayaran.</text></svg>');

    $dates = [
        $order1['id'] => 6,
        $order3['id'] => 5,
        $order4['id'] => 3,
        $order5['id'] => 4,
        $order6['id'] => 2,
        $order7['id'] => 1,
    ];
    foreach ($dates as $orderId => $daysAgo) {
        $created = date('Y-m-d H:i:s', strtotime("-{$daysAgo} days 19:30"));
        $pdo->prepare('UPDATE orders SET created_at = ?, paid_at = ? WHERE id = ?')->execute([$created, $created, $orderId]);
        $pdo->prepare('UPDATE payments SET created_at = ?, paid_at = ?, verified_at = ? WHERE order_id = ?')->execute([$created, $created, $created, $orderId]);
        $pdo->prepare('UPDATE tickets SET issued_at = ?, created_at = ? WHERE order_id = ?')->execute([$created, $created, $orderId]);
        $pdo->prepare('UPDATE promo_redemptions SET created_at = ? WHERE order_id = ?')->execute([$created, $orderId]);
    }

    $pendingCreated = date('Y-m-d H:i:s', strtotime('-30 minutes'));
    $pdo->prepare('UPDATE orders SET created_at = ?, expires_at = ? WHERE id = ?')
        ->execute([$pendingCreated, date('Y-m-d H:i:s', strtotime('+30 minutes')), $order2['id']]);
    $pdo->prepare('UPDATE payments SET created_at = ? WHERE order_id = ?')->execute([date('Y-m-d H:i:s', strtotime('-20 minutes')), $order2['id']]);

    $refundId = request_refund($order3['id'], 'Berhalangan hadir karena sakit. Mohon refund.', $sintaId);
    process_refund($refundId, $adminId, true, 'Disetujui. Dana dikembalikan maksimal 3 hari kerja.');

    $checkinStmt = $pdo->prepare("SELECT t.qr_token, t.event_id FROM tickets t WHERE t.order_id = ? AND t.status = 'valid' LIMIT 1");
    foreach ([$order1['id'], $order5['id']] as $orderId) {
        $checkinStmt->execute([$orderId]);
        $ticket = $checkinStmt->fetch();
        if ($ticket) {
            scan_ticket($ticket['qr_token'], (int) $ticket['event_id'], 'Gate A', $gateId);
        }
    }

    $notifStmt = $pdo->prepare('INSERT INTO notifications (user_id, title, message, type, link, is_read, created_at) VALUES (?, ?, ?, ?, ?, ?, ?)');
    $notifStmt->execute([$budiId, 'Selamat datang di Concert Buddy', 'Lengkapi profil dan temukan konser favoritmu minggu ini.', 'system', 'user/home.php', 0, date('Y-m-d H:i:s', strtotime('-1 day'))]);
    $notifStmt->execute([$budiId, 'Tiket kamu sudah terbit', 'E-tiket Neon Bloom Fest 2026 sudah bisa dilihat.', 'ticket', 'user/tickets.php', 0, date('Y-m-d H:i:s', strtotime('-5 days'))]);
    $notifStmt->execute([$sintaId, 'Refund disetujui', 'Refund order Midnight Symphony telah diproses.', 'refund', 'user/orders.php', 0, date('Y-m-d H:i:s', strtotime('-2 days'))]);

    $cartStmt = $pdo->prepare('INSERT INTO cart_items (user_id, event_ticket_type_id, quantity) VALUES (?, ?, ?)');
    $cartStmt->execute([$budiId, $typeIds['acoustic-sunset-bali']['REG'], 1]);
    $cartStmt->execute([$sintaId, $typeIds['soundwave-surabaya']['VIP'], 2]);

    $favStmt = $pdo->prepare('INSERT INTO favorites (user_id, event_id) VALUES (?, ?)');
    $favStmt->execute([$budiId, $eventIds['neon-bloom-fest-2026']]);
    $favStmt->execute([$budiId, $eventIds['soundwave-surabaya']]);
    $favStmt->execute([$sintaId, $eventIds['midnight-symphony-aurora']]);

    $pdo->prepare('UPDATE communities SET member_count = (SELECT COUNT(*) FROM community_members WHERE community_id = communities.id)')->execute();

    fwrite(STDOUT, "Seed complete.\n");
    fwrite(STDOUT, "Login demo:\n");
    fwrite(STDOUT, "  admin    admin@concertbuddy.test / Admin123!\n");
    fwrite(STDOUT, "  kasir    kasir@concertbuddy.test / Kasir123!\n");
    fwrite(STDOUT, "  gate     gate@concertbuddy.test / Gate123!\n");
    fwrite(STDOUT, "  operator operator@concertbuddy.test / Operator123!\n");
    fwrite(STDOUT, "  user     budi@concertbuddy.test / User123!\n");
} catch (Throwable $e) {
    fwrite(STDERR, "Demo seed failed: {$e->getMessage()}\n");
    exit(1);
}
