<?php

require_once dirname(__DIR__) . '/config/config.php';
require_login();

$user = current_user();
$userId = (int) $user['id'];

$q = trim((string) ($_GET['q'] ?? ''));
$city = trim((string) ($_GET['city'] ?? ''));
$category = trim((string) ($_GET['category'] ?? ''));
$date = trim((string) ($_GET['date'] ?? ''));
$sort = trim((string) ($_GET['sort'] ?? 'soon'));
$minPrice = (int) ($_GET['min_price'] ?? 0);
$maxPrice = (int) ($_GET['max_price'] ?? 0);

$where = ["e.status IN ('published','on_sale','ongoing')"];
$params = [];

if ($q !== '') {
    $where[] = '(e.title LIKE ? OR v.name LIKE ? OR v.city LIKE ? OR EXISTS (SELECT 1 FROM event_artists ea2 JOIN artists a2 ON a2.id = ea2.artist_id WHERE ea2.event_id = e.id AND a2.name LIKE ?))';
    array_push($params, "%$q%", "%$q%", "%$q%", "%$q%");
}
if ($city !== '') {
    $where[] = 'v.city = ?';
    $params[] = $city;
}
if ($category !== '') {
    $where[] = 'EXISTS (SELECT 1 FROM event_ticket_types ett2 JOIN ticket_categories tc2 ON tc2.id = ett2.ticket_category_id WHERE ett2.event_id = e.id AND tc2.code = ?)';
    $params[] = $category;
}
if ($date === 'today') {
    $where[] = 'DATE(e.start_at) = CURDATE()';
} elseif ($date === 'week') {
    $where[] = 'e.start_at BETWEEN NOW() AND DATE_ADD(NOW(), INTERVAL 7 DAY)';
} elseif ($date === 'month') {
    $where[] = 'e.start_at BETWEEN NOW() AND DATE_ADD(NOW(), INTERVAL 30 DAY)';
} else {
    $where[] = 'e.start_at >= NOW()';
}
if ($minPrice > 0) {
    $where[] = 'EXISTS (SELECT 1 FROM event_ticket_types ett3 WHERE ett3.event_id = e.id AND ett3.price >= ?)';
    $params[] = $minPrice;
}
if ($maxPrice > 0) {
    $where[] = 'EXISTS (SELECT 1 FROM event_ticket_types ett4 WHERE ett4.event_id = e.id AND ett4.price <= ?)';
    $params[] = $maxPrice;
}

$order = match ($sort) {
    'trending' => 'sold_count DESC, e.start_at ASC',
    'price_low' => 'min_price ASC, e.start_at ASC',
    'price_high' => 'max_price DESC, e.start_at ASC',
    default => 'e.start_at ASC',
};

$events = events_query(implode(' AND ', $where), $params, $order, 60);

$favoriteIds = [];
$stmt = db()->prepare('SELECT event_id FROM favorites WHERE user_id = ?');
$stmt->execute([$userId]);
$favoriteIds = array_map('intval', array_column($stmt->fetchAll(), 'event_id'));

$cities = db()->query("SELECT DISTINCT city FROM venues WHERE status = 'active' ORDER BY city")->fetchAll();
$categories = db()->query("SELECT * FROM ticket_categories WHERE status = 'active' ORDER BY sort_order")->fetchAll();
$hasFilter = $q !== '' || $city !== '' || $category !== '' || $date !== '' || $minPrice > 0 || $maxPrice > 0;

$pageTitle = 'Cari Konser';
$active = 'search';
require APP_ROOT . '/includes/layouts/user_header.php';
?>
<div class="flex flex-col gap-4 sm:flex-row sm:items-end sm:justify-between">
    <div>
        <p class="section-eyebrow">Jelajahi</p>
        <h1 class="mt-1 text-2xl font-bold tracking-tight sm:text-3xl">Cari konser berikutnya</h1>
        <p class="mt-1 text-sm text-muted">Berdasarkan artis, kota, kategori tiket, atau tanggal.</p>
    </div>
    <a href="<?= e(url('user/home.php')) ?>" class="btn-outline btn-sm self-start"><?= icon('arrow-left', 'h-4 w-4') ?> Home</a>
</div>

<form method="get" data-ajax-filter class="card mt-5 p-4 sm:p-5">
    <div class="flex flex-col gap-2 sm:flex-row">
        <div class="relative flex-1">
            <span class="pointer-events-none absolute left-3.5 top-1/2 -translate-y-1/2 text-muted"><?= icon('search', 'h-4 w-4') ?></span>
            <input type="search" name="q" value="<?= e($q) ?>" class="input pl-10" placeholder="Cari artis, konser, atau venue...">
        </div>
        <select name="sort" class="input sm:w-44" data-auto-submit>
            <option value="soon" <?= selected($sort, 'soon') ?>>Terdekat</option>
            <option value="trending" <?= selected($sort, 'trending') ?>>Paling populer</option>
            <option value="price_low" <?= selected($sort, 'price_low') ?>>Harga terendah</option>
            <option value="price_high" <?= selected($sort, 'price_high') ?>>Harga tertinggi</option>
        </select>
        <button type="submit" class="btn-primary">Terapkan</button>
    </div>

    <div class="nav-scroll mt-3">
        <a href="<?= e(url('user/search.php' . ($q !== '' ? '?q=' . urlencode($q) : ''))) ?>" class="chip <?= $city === '' && $category === '' ? 'chip-active' : '' ?>">Semua</a>
        <?php foreach ($cities as $cityRow): ?>
            <a href="<?= e(url('user/search.php?' . http_build_query(array_filter(['q' => $q, 'city' => $cityRow['city'], 'category' => $category, 'date' => $date])))) ?>" class="chip <?= $city === $cityRow['city'] ? 'chip-active' : '' ?>"><?= e($cityRow['city']) ?></a>
        <?php endforeach; ?>
    </div>

    <details class="mt-3 rounded-xl bg-brand-50/50 px-3 py-2" <?= ($category !== '' || $date !== '' || $minPrice > 0 || $maxPrice > 0) ? 'open' : '' ?>>
        <summary class="flex cursor-pointer items-center gap-2 text-xs font-bold text-brand-800"><?= icon('filter', 'h-3.5 w-3.5') ?> Filter lanjutan</summary>
        <div class="mt-3 grid grid-cols-1 gap-3 sm:grid-cols-4">
            <div>
                <label class="label" for="category">Kategori</label>
                <select id="category" name="category" class="input input-sm">
                    <option value="">Semua kategori</option>
                    <?php foreach ($categories as $categoryRow): ?>
                        <option value="<?= e($categoryRow['code']) ?>" <?= selected($category, $categoryRow['code']) ?>><?= e($categoryRow['name']) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div>
                <label class="label" for="date">Tanggal</label>
                <select id="date" name="date" class="input input-sm">
                    <option value="">Kapan saja</option>
                    <option value="today" <?= selected($date, 'today') ?>>Hari ini</option>
                    <option value="week" <?= selected($date, 'week') ?>>7 hari ke depan</option>
                    <option value="month" <?= selected($date, 'month') ?>>30 hari ke depan</option>
                </select>
            </div>
            <div>
                <label class="label" for="min_price">Harga minimum</label>
                <input type="number" id="min_price" name="min_price" value="<?= $minPrice ?: '' ?>" min="0" step="50000" class="input input-sm" placeholder="0">
            </div>
            <div>
                <label class="label" for="max_price">Harga maksimum</label>
                <input type="number" id="max_price" name="max_price" value="<?= $maxPrice ?: '' ?>" min="0" step="50000" class="input input-sm" placeholder="Tanpa batas">
            </div>
        </div>
        <?php if ($hasFilter): ?>
            <a href="<?= e(url('user/search.php')) ?>" class="mt-3 inline-flex items-center gap-1 text-[11px] font-bold text-rose-600"><?= icon('x', 'h-3 w-3') ?> Reset semua filter</a>
        <?php endif; ?>
    </details>
</form>

<div class="mt-6 flex items-center justify-between">
    <p class="text-xs text-muted"><span class="font-bold text-ink"><?= count($events) ?></span> konser ditemukan<?= $city !== '' ? ' di ' . e($city) : '' ?></p>
    <?php if ($q !== ''): ?><p class="text-xs text-muted">Hasil untuk “<span class="font-semibold text-ink"><?= e($q) ?></span>”</p><?php endif; ?>
</div>

<div class="mt-4 grid grid-cols-2 gap-3 sm:gap-4 lg:grid-cols-4">
    <?php foreach ($events as $event): ?>
        <?php require APP_ROOT . '/includes/partials/event-card.php'; ?>
    <?php endforeach; ?>
</div>

<?php if (!$events): ?>
    <?php
    $title = 'Konser tidak ditemukan';
    $message = 'Coba kata kunci lain, ubah kota, atau reset filter pencarian.';
    $iconName = 'search';
    $action = '<a href="' . e(url('user/search.php')) . '" class="btn-primary btn-sm">Reset pencarian</a>';
    require APP_ROOT . '/includes/partials/empty.php';
    ?>
<?php endif; ?>
<?php require APP_ROOT . '/includes/layouts/user_footer.php'; ?>
