<?php

/**
 * Migration runner.
 * Usage: docker exec php8.5-apache php /var/www/html/concert_buddy/database/migrate.php
 *        ... migrate.php --fresh   (drop app tables first)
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

$fresh = in_array('--fresh', $argv, true);

if ($fresh) {
    fwrite(STDOUT, "Dropping application tables...\n");
    $tables = [
        'activity_logs', 'event_live_requests', 'event_live_state', 'event_setlist_items',
        'notifications', 'message_attachments', 'messages', 'community_messages', 'community_members',
        'communities', 'friendships', 'favorites', 'cart_items', 'refunds', 'checkins', 'ticket_scans',
        'tickets', 'payments', 'promo_redemptions', 'order_items', 'orders', 'event_seats',
        'event_map_zones', 'promos', 'event_ticket_types', 'event_artists', 'events', 'payment_methods',
        'settings', 'ticket_categories', 'vendors', 'venues', 'artists', 'visitors', 'event_staff',
        'users', 'role_permissions', 'permissions', 'roles', 'schema_migrations',
    ];

    $pdo->exec('SET FOREIGN_KEY_CHECKS = 0');
    foreach ($tables as $table) {
        $pdo->exec("DROP TABLE IF EXISTS `$table`");
    }
    $pdo->exec('SET FOREIGN_KEY_CHECKS = 1');
}

$pdo->exec(
    'CREATE TABLE IF NOT EXISTS schema_migrations (
        id INT UNSIGNED NOT NULL AUTO_INCREMENT,
        migration VARCHAR(160) NOT NULL,
        batch INT UNSIGNED NOT NULL DEFAULT 1,
        executed_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
        PRIMARY KEY (id),
        UNIQUE KEY uq_migrations_name (migration)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci'
);

$applied = array_column($pdo->query('SELECT migration FROM schema_migrations')->fetchAll(), 'migration');
$batch = (int) $pdo->query('SELECT COALESCE(MAX(batch), 0) + 1 FROM schema_migrations')->fetchColumn();
$files = glob(__DIR__ . '/migrations/*.sql') ?: [];
sort($files);

$ran = 0;

foreach ($files as $file) {
    $name = basename($file);

    if (in_array($name, $applied, true)) {
        continue;
    }

    $sql = file_get_contents($file);

    if ($sql === false) {
        fwrite(STDERR, "Cannot read {$name}\n");
        exit(1);
    }

    fwrite(STDOUT, "Applying {$name} ... ");

    try {
        $statements = preg_split('/;\s*(?:\r?\n|$)/', $sql) ?: [];
        foreach ($statements as $statement) {
            $statement = trim((string) preg_replace('/^\s*--.*$/m', '', $statement));
            if ($statement === '') {
                continue;
            }
            $pdo->exec($statement);
        }

        $stmt = $pdo->prepare('INSERT INTO schema_migrations (migration, batch) VALUES (?, ?)');
        $stmt->execute([$name, $batch]);
        fwrite(STDOUT, "OK\n");
        $ran++;
    } catch (Throwable $e) {
        fwrite(STDERR, "FAILED\n{$e->getMessage()}\n");
        exit(1);
    }
}

if ($ran === 0) {
    fwrite(STDOUT, "Nothing to migrate. Database is up to date.\n");
} else {
    fwrite(STDOUT, "Done. {$ran} migration(s) applied in batch {$batch}.\n");
}
