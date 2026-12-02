<?php

require_once dirname(__DIR__, 2) . '/config/config.php';
require_permission('scan.use');

$user = current_user();
$userId = (int) $user['id'];
$events = db()->query(
    "SELECT e.id, e.title, e.start_at, v.name AS venue_name
     FROM events e JOIN venues v ON v.id = e.venue_id
     WHERE e.status IN ('on_sale','ongoing','published')
     ORDER BY FIELD(e.status, 'ongoing','on_sale','published'), e.start_at ASC"
)->fetchAll();

$eventId = (int) ($_GET['event'] ?? $_POST['event_id'] ?? 0);

if ($eventId <= 0 && $events) {
    $eventId = (int) $events[0]['id'];
}

$gate = trim((string) ($_POST['gate'] ?? $_SESSION['_scan_gate'] ?? 'Gate Utama'));
$_SESSION['_scan_gate'] = $gate;

if (is_post()) {
    csrf_verify();
    $code = trim((string) ($_POST['code'] ?? ''));

    if ($code === '') {
        flash_error('Masukkan kode tiket atau scan QR.');
    } else {
        try {
            $result = scan_ticket($code, $eventId ?: null, $gate, $userId);
            $_SESSION['_scan_result'] = $result;
        } catch (Throwable $e) {
            flash_error('Gagal memproses scan: ' . $e->getMessage());
        }
    }

    redirect('admin/transactions/scan.php?event=' . $eventId);
}

$result = $_SESSION['_scan_result'] ?? null;
unset($_SESSION['_scan_result']);

$stmt = db()->prepare(
    'SELECT ts.*, t.ticket_code, t.holder_name, u.name AS officer_name
     FROM ticket_scans ts LEFT JOIN tickets t ON t.id = ts.ticket_id LEFT JOIN users u ON u.id = ts.scanned_by
     WHERE ts.event_id = ? ORDER BY ts.scanned_at DESC LIMIT 12'
);
$stmt->execute([$eventId]);
$recentScans = $stmt->fetchAll();

$stmt = db()->prepare("SELECT SUM(result = 'valid') valid, SUM(result = 'duplicate') duplicate, COUNT(*) total FROM ticket_scans WHERE event_id = ? AND DATE(scanned_at) = CURDATE()");
$stmt->execute([$eventId]);
$scanStats = $stmt->fetch();

$resultMeta = [
    'valid' => ['check-circle', 'border-emerald-300 bg-emerald-50 text-emerald-900', 'Tiket valid', 'bg-emerald-100 text-emerald-700'],
    'duplicate' => ['alert-triangle', 'border-amber-300 bg-amber-50 text-amber-900', 'Tiket sudah dipakai', 'bg-amber-100 text-amber-700'],
    'invalid' => ['x-circle', 'border-rose-300 bg-rose-50 text-rose-900', 'Tiket tidak valid', 'bg-rose-100 text-rose-700'],
    'wrong_event' => ['alert-circle', 'border-rose-300 bg-rose-50 text-rose-900', 'Event tidak sesuai', 'bg-rose-100 text-rose-700'],
    'unpaid' => ['credit-card', 'border-amber-300 bg-amber-50 text-amber-900', 'Belum dibayar', 'bg-amber-100 text-amber-700'],
    'cancelled' => ['x-circle', 'border-rose-300 bg-rose-50 text-rose-900', 'Event dibatalkan', 'bg-rose-100 text-rose-700'],
];

$pageTitle = 'Scan Tiket';
$pageSubtitle = 'Verifikasi QR e-tiket di gate venue.';
$active = 'transactions/scan';
require APP_ROOT . '/includes/layouts/admin_header.php';
?>
<div class="mb-5 flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
    <div>
        <p class="section-eyebrow">Gate</p>
        <h2 class="text-xl font-bold sm:text-2xl">Scan Tiket</h2>
        <p class="mt-0.5 text-xs text-muted">Arahkan QR ke kamera atau ketik kode tiket manual.</p>
    </div>
    <div class="flex gap-2">
        <a href="<?= e(url('admin/transactions/checkins.php')) ?>" class="btn-outline btn-sm"><?= icon('user-check', 'h-4 w-4') ?> Check-in</a>
        <a href="<?= e(url('admin/transactions/tickets.php')) ?>" class="btn-outline btn-sm"><?= icon('qr', 'h-4 w-4') ?> Cari tiket</a>
    </div>
</div>

<div class="grid gap-4 xl:grid-cols-[1.1fr_.9fr] xl:items-start">
    <div class="space-y-4">
        <form method="post" id="scan-form" class="card card-pad">
            <?= csrf_field() ?>
            <div class="grid gap-4 sm:grid-cols-2">
                <div>
                    <label class="label" for="scan-event">Event</label>
                    <select id="scan-event" name="event_id" class="input" onchange="window.location='<?= e(url('admin/transactions/scan.php')) ?>?event='+this.value">
                        <option value="">Semua event</option>
                        <?php foreach ($events as $event): ?><option value="<?= (int) $event['id'] ?>" <?= selected($eventId, $event['id']) ?>><?= e($event['title']) ?></option><?php endforeach; ?>
                    </select>
                </div>
                <div>
                    <label class="label" for="gate">Gate</label>
                    <input type="text" id="gate" name="gate" value="<?= e($gate) ?>" class="input" maxlength="60" placeholder="Gate Utama">
                </div>
                <div class="sm:col-span-2">
                    <label class="label" for="scan-code">Kode tiket / QR token</label>
                    <div class="flex gap-2">
                        <input type="text" id="scan-code" name="code" class="input font-mono" placeholder="CB-XXXXXX atau tempel QR token" autofocus autocomplete="off">
                        <button type="submit" class="btn-primary shrink-0"><?= icon('scan', 'h-4 w-4') ?> Scan</button>
                    </div>
                    <p class="hint">Scanner kamera aktif otomatis jika browser mendukung. Hasil scan langsung disimpan ke log.</p>
                </div>
            </div>
        </form>

        <div class="card overflow-hidden">
            <div class="flex items-center justify-between border-b border-line/70 bg-brand-50/50 px-4 py-3">
                <div><p class="text-sm font-bold">Kamera scanner</p><p class="text-[11px] text-muted">Izinkan akses kamera saat diminta</p></div>
                <span class="badge bg-brand-100 text-brand-800">Live</span>
            </div>
            <div class="p-3"><div id="qr-reader" class="overflow-hidden rounded-xl"></div></div>
        </div>

        <?php if ($result): ?>
            <?php $meta = $resultMeta[$result['status']] ?? $resultMeta['invalid']; ?>
            <div class="rounded-2xl border p-4 <?= e($meta[1]) ?>">
                <div class="flex items-start gap-3">
                    <span class="flex h-11 w-11 shrink-0 items-center justify-center rounded-2xl bg-white/70"><?= icon($meta[0], 'h-6 w-6') ?></span>
                    <div class="min-w-0 flex-1">
                        <p class="text-sm font-bold"><?= e($meta[2]) ?></p>
                        <p class="mt-0.5 text-xs leading-relaxed opacity-80"><?= e($result['message']) ?></p>
                        <?php if (!empty($result['ticket'])): $ticket = $result['ticket']; ?>
                            <div class="mt-3 grid gap-x-4 gap-y-1 rounded-xl bg-white/60 p-3 text-[11px] sm:grid-cols-2">
                                <p><span class="font-semibold opacity-60">Pemegang:</span> <?= e($ticket['holder_name']) ?></p>
                                <p><span class="font-semibold opacity-60">Tiket:</span> <?= e($ticket['ticket_code']) ?></p>
                                <p><span class="font-semibold opacity-60">Event:</span> <?= e($ticket['event_title']) ?></p>
                                <p><span class="font-semibold opacity-60">Tipe:</span> <?= e($ticket['type_name']) ?></p>
                                <p><span class="font-semibold opacity-60">Order:</span> <?= e($ticket['order_code']) ?></p>
                                <p><span class="font-semibold opacity-60">Venue:</span> <?= e($ticket['venue_name']) ?></p>
                            </div>
                        <?php endif; ?>
                    </div>
                </div>
            </div>
        <?php endif; ?>
    </div>

    <aside class="space-y-4">
        <div class="card card-pad">
            <h3 class="text-sm font-bold">Statistik gate hari ini</h3>
            <div class="mt-3 grid grid-cols-3 gap-2 text-center">
                <div class="rounded-xl bg-emerald-50 p-2.5"><p class="text-xl font-bold text-emerald-700"><?= (int) ($scanStats['valid'] ?? 0) ?></p><p class="text-[9px] font-bold uppercase tracking-wide text-emerald-700/70">Valid</p></div>
                <div class="rounded-xl bg-amber-50 p-2.5"><p class="text-xl font-bold text-amber-700"><?= (int) ($scanStats['duplicate'] ?? 0) ?></p><p class="text-[9px] font-bold uppercase tracking-wide text-amber-700/70">Duplikat</p></div>
                <div class="rounded-xl bg-brand-50 p-2.5"><p class="text-xl font-bold text-brand-800"><?= (int) ($scanStats['total'] ?? 0) ?></p><p class="text-[9px] font-bold uppercase tracking-wide text-brand-800/70">Total scan</p></div>
            </div>
            <p class="mt-3 text-[10px] leading-relaxed text-muted">Satu tiket hanya dapat check-in satu kali. Scan ulang akan ditandai duplikat dan tidak menambah check-in.</p>
        </div>

        <div class="card overflow-hidden">
            <div class="border-b border-line/70 bg-brand-50/50 px-4 py-3"><p class="text-sm font-bold">Scan terakhir</p><p class="text-[11px] text-muted">12 aktivitas terbaru</p></div>
            <div class="divide-y divide-line/60">
                <?php foreach ($recentScans as $scan): ?>
                    <?php $meta = $resultMeta[$scan['result']] ?? $resultMeta['invalid']; ?>
                    <div class="flex items-center gap-2.5 px-4 py-2.5">
                        <span class="flex h-7 w-7 shrink-0 items-center justify-center rounded-lg <?= e($meta[3]) ?>"><?= icon($meta[0], 'h-3.5 w-3.5') ?></span>
                        <div class="min-w-0 flex-1"><p class="truncate text-[11px] font-semibold"><?= e($scan['ticket_code'] ?: $scan['scanned_code']) ?></p><p class="truncate text-[9px] text-muted"><?= e($scan['holder_name'] ?: $scan['message']) ?></p></div>
                        <span class="text-[9px] text-muted"><?= e(date('H:i', strtotime($scan['scanned_at']))) ?></span>
                    </div>
                <?php endforeach; ?>
                <?php if (!$recentScans): ?><p class="p-6 text-center text-[11px] text-muted">Belum ada scan untuk event ini.</p><?php endif; ?>
            </div>
        </div>
    </aside>
</div>
<?php require APP_ROOT . '/includes/layouts/admin_footer.php'; ?>
