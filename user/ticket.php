<?php

require_once dirname(__DIR__) . '/config/config.php';
require_login();

$user = current_user();
$userId = (int) $user['id'];
$code = trim((string) ($_GET['code'] ?? ''));

$stmt = db()->prepare(
    'SELECT t.*, o.order_code, o.user_id AS owner_id, o.status AS order_status,
            e.title AS event_title, e.slug AS event_slug, e.start_at, e.end_at, e.status AS event_status,
            e.description AS event_description, e.poster,
            v.name AS venue_name, v.city, v.address,
            ett.name AS type_name, ett.seating_mode, tc.color, tc.name AS category_name,
            s.row_label, s.seat_number, z.name AS zone_name,
            vis.name AS visitor_name, vis.email AS visitor_email, vis.phone AS visitor_phone,
            ck.checked_in_at, ck.gate_name AS checkin_gate
     FROM tickets t
     JOIN orders o ON o.id = t.order_id
     JOIN events e ON e.id = t.event_id
     JOIN venues v ON v.id = e.venue_id
     JOIN event_ticket_types ett ON ett.id = t.event_ticket_type_id
     JOIN ticket_categories tc ON tc.id = ett.ticket_category_id
     JOIN visitors vis ON vis.id = t.visitor_id
     LEFT JOIN event_seats s ON s.id = t.seat_id
     LEFT JOIN event_map_zones z ON z.id = s.zone_id
     LEFT JOIN checkins ck ON ck.ticket_id = t.id
     WHERE t.ticket_code = ? OR t.qr_token = ? LIMIT 1'
);
$stmt->execute([$code, $code]);
$ticket = $stmt->fetch();

if (!$ticket) {
    abort(404, 'Tiket tidak ditemukan.');
}

$isOwner = (int) $ticket['owner_id'] === $userId;
$shareInfo = null;

if (!$isOwner) {
    $stmt = db()->prepare(
        'SELECT m.sender_id, m.created_at, u.name AS sender_name, u.username AS sender_username
         FROM messages m JOIN users u ON u.id = m.sender_id
         WHERE m.receiver_id = ? AND m.ticket_id = ? ORDER BY m.id DESC LIMIT 1'
    );
    $stmt->execute([$userId, (int) $ticket['id']]);
    $shareInfo = $stmt->fetch() ?: null;

    if (!$shareInfo) {
        abort(403, 'Tiket ini bukan milik kamu dan tidak dibagikan kepada kamu.');
    }
}

$friends = [];
$stmt = db()->prepare(
    "SELECT u.id, u.name, u.username, u.avatar
     FROM friendships f
     JOIN users u ON u.id = CASE WHEN f.requester_id = ? THEN f.addressee_id ELSE f.requester_id END
     WHERE f.status = 'accepted' AND (f.requester_id = ? OR f.addressee_id = ?)
     ORDER BY u.name"
);
$stmt->execute([$userId, $userId, $userId]);
$friends = $stmt->fetchAll();

if (is_post()) {
    csrf_verify();
    $action = (string) ($_POST['_action'] ?? '');

    if ($action === 'share') {
        if (!$isOwner) {
            flash_error('Hanya pemilik tiket yang dapat membagikan tiket.');
            redirect('user/ticket.php?code=' . urlencode($ticket['ticket_code']));
        }

        $friendId = (int) ($_POST['friend_id'] ?? 0);
        $note = trim((string) ($_POST['note'] ?? ''));

        if (!in_array($friendId, friend_ids($userId), true)) {
            flash_error('Pilih teman yang sudah terhubung dengan kamu.');
        } elseif (!in_array($ticket['status'], ['valid'], true)) {
            flash_error('Tiket ini tidak dapat dibagikan karena statusnya ' . status_label($ticket['status']) . '.');
        } else {
            $message = $note !== '' ? $note : 'Aku bagikan e-tiket ' . $ticket['event_title'] . ' (' . $ticket['type_name'] . ') untuk kamu. Tunjukkan QR ini di gate.';
            $message .= "\n\nE-ticket: " . url('user/ticket.php?code=' . urlencode($ticket['ticket_code']));

            $stmt = db()->prepare('INSERT INTO messages (sender_id, receiver_id, message, ticket_id, is_read, created_at) VALUES (?, ?, ?, ?, 0, NOW())');
            $stmt->execute([$userId, $friendId, $message, (int) $ticket['id']]);

            notify($friendId, 'E-ticket dibagikan', $user['name'] . ' membagikan tiket ' . $ticket['event_title'] . ' kepada kamu.', 'ticket', 'user/ticket.php?code=' . urlencode($ticket['ticket_code']));
            log_activity('tickets', 'share', 'Tiket ' . $ticket['ticket_code'] . ' dibagikan ke user #' . $friendId, 'ticket', (int) $ticket['id']);

            flash_success('E-ticket berhasil dibagikan ke teman kamu.');
            redirect('user/chat.php?with=' . $friendId);
        }

        redirect('user/ticket.php?code=' . urlencode($ticket['ticket_code']));
    }

    if ($action === 'rename_holder') {
        if (!$isOwner) {
            flash_error('Hanya pemilik tiket yang dapat mengubah nama pemegang tiket.');
            redirect('user/ticket.php?code=' . urlencode($ticket['ticket_code']));
        }

        $holder = trim((string) ($_POST['holder_name'] ?? ''));

        if (mb_strlen($holder) < 3) {
            flash_error('Nama pemegang tiket minimal 3 karakter.');
        } elseif ($ticket['status'] !== 'valid') {
            flash_error('Nama tidak dapat diubah karena tiket sudah ' . status_label($ticket['status']) . '.');
        } else {
            db()->prepare('UPDATE tickets SET holder_name = ? WHERE id = ?')->execute([$holder, (int) $ticket['id']]);
            flash_success('Nama pemegang tiket diperbarui.');
        }

        redirect('user/ticket.php?code=' . urlencode($ticket['ticket_code']));
    }
}

$poster = media($ticket['poster']);
$zone = $ticket['zone_name'] ?: null;
$pageTitle = 'E-Ticket';
$active = 'tickets';
require APP_ROOT . '/includes/layouts/user_header.php';
?>
<div class="no-print flex flex-col gap-3 sm:flex-row sm:items-end sm:justify-between">
    <div>
        <a href="<?= e(url('user/tickets.php')) ?>" class="inline-flex items-center gap-1 text-xs font-semibold text-muted hover:text-brand-700"><?= icon('arrow-left', 'h-3.5 w-3.5') ?> Tiket saya</a>
        <h1 class="mt-1 text-2xl font-bold tracking-tight sm:text-3xl">E-Ticket</h1>
        <p class="mt-1 text-sm text-muted">Tunjukkan QR code di gate. Setiap tiket hanya berlaku satu kali scan.</p>
    </div>
    <div class="flex flex-wrap items-center gap-2">
        <?= status_badge($ticket['status']) ?>
        <button type="button" class="btn-outline btn-sm" onclick="window.print()"><?= icon('printer', 'h-4 w-4') ?> Cetak</button>
        <button type="button" class="btn-outline btn-sm" data-download-qr><?= icon('download', 'h-4 w-4') ?> Unduh QR</button>
    </div>
</div>

<?php if ($shareInfo): ?>
    <div class="no-print mt-4 flex items-start gap-3 rounded-2xl border border-sky-200 bg-sky-50 px-4 py-3 text-sm text-sky-900">
        <?= icon('share', 'h-5 w-5 shrink-0') ?>
        <div>
            <p class="font-bold">Tiket ini dibagikan kepada kamu</p>
            <p class="mt-0.5 text-xs">Dibagikan oleh <?= e($shareInfo['sender_name']) ?> pada <?= e(format_datetime($shareInfo['created_at'])) ?>. Tiket tetap milik pemesan; gunakan QR dengan bijak.</p>
        </div>
    </div>
<?php endif; ?>

<?php if ($ticket['status'] === 'used'): ?>
    <div class="mt-4 rounded-2xl border border-purple-200 bg-purple-50 px-4 py-3 text-sm text-purple-900">
        <?= icon('check-circle', 'inline h-4 w-4') ?> Tiket sudah check-in<?= $ticket['checked_in_at'] ? ' pada ' . e(format_datetime($ticket['checked_in_at'])) : '' ?><?= $ticket['checkin_gate'] ? ' di gate ' . e($ticket['checkin_gate']) : '' ?>.
    </div>
<?php elseif ($ticket['status'] === 'refunded'): ?>
    <div class="mt-4 rounded-2xl border border-rose-200 bg-rose-50 px-4 py-3 text-sm text-rose-900">
        <?= icon('refund', 'inline h-4 w-4') ?> Tiket sudah direfund dan tidak berlaku untuk masuk venue.
    </div>
<?php elseif ($ticket['order_status'] !== 'paid'): ?>
    <div class="mt-4 rounded-2xl border border-amber-200 bg-amber-50 px-4 py-3 text-sm text-amber-900">
        <?= icon('clock', 'inline h-4 w-4') ?> Pembayaran pesanan belum lunas. QR baru aktif setelah pembayaran diverifikasi.
    </div>
<?php endif; ?>

<div class="mt-5 grid gap-5 lg:grid-cols-[1.15fr_.85fr] lg:items-start">
    <div class="ticket-stub">
        <div class="relative overflow-hidden p-6 text-white sm:p-7" style="background: linear-gradient(150deg, <?= e($ticket['color']) ?> 0%, #2E1F4A 92%);">
            <?php if ($poster): ?>
                <img src="<?= e($poster) ?>" alt="" class="absolute inset-0 h-full w-full object-cover opacity-20">
            <?php endif; ?>
            <div class="absolute inset-0 bg-grid opacity-20"></div>
            <div class="relative flex items-start justify-between gap-3">
                <div>
                    <p class="text-[10px] font-bold uppercase tracking-[0.22em] text-white/60">Concert Buddy · E-Ticket</p>
                    <h2 class="mt-1 text-2xl font-bold leading-tight"><?= e($ticket['event_title']) ?></h2>
                    <p class="mt-1 flex items-center gap-1.5 text-xs text-white/75"><?= icon('map-pin', 'h-3.5 w-3.5') ?> <?= e($ticket['venue_name']) ?>, <?= e($ticket['city']) ?></p>
                </div>
                <span class="rounded-xl bg-white/15 px-2.5 py-1 text-[10px] font-bold uppercase tracking-wide ring-1 ring-white/20"><?= e($ticket['type_name']) ?></span>
            </div>

            <div class="relative mt-6 grid grid-cols-2 gap-3 sm:grid-cols-4">
                <div>
                    <p class="text-[9px] font-bold uppercase tracking-[0.16em] text-white/45">Tanggal</p>
                    <p class="mt-0.5 text-sm font-bold"><?= e(format_date($ticket['start_at'])) ?></p>
                </div>
                <div>
                    <p class="text-[9px] font-bold uppercase tracking-[0.16em] text-white/45">Jam</p>
                    <p class="mt-0.5 text-sm font-bold"><?= e(format_time($ticket['start_at'])) ?> WIB</p>
                </div>
                <div>
                    <p class="text-[9px] font-bold uppercase tracking-[0.16em] text-white/45">Pemegang</p>
                    <p class="mt-0.5 truncate text-sm font-bold"><?= e($ticket['holder_name']) ?></p>
                </div>
                <div>
                    <p class="text-[9px] font-bold uppercase tracking-[0.16em] text-white/45"><?= $ticket['seat_number'] ? 'Kursi' : 'Zona' ?></p>
                    <p class="mt-0.5 text-sm font-bold"><?= $ticket['seat_number'] ? e(($zone ? $zone . ' ' : '') . $ticket['row_label'] . '-' . $ticket['seat_number']) : e($zone ?: 'Free standing') ?></p>
                </div>
            </div>
        </div>

        <div class="relative border-t border-dashed border-line p-6 sm:p-7">
            <div class="flex flex-col items-center gap-6 sm:flex-row sm:items-start">
                <div class="shrink-0 rounded-2xl bg-white p-3 shadow-sm ring-1 ring-line">
                    <div id="ticket-qr" data-qr="<?= e($ticket['qr_token']) ?>" data-size="196"></div>
                    <p class="mt-2 text-center text-[9px] font-bold uppercase tracking-[0.16em] text-muted">Scan di gate</p>
                </div>
                <div class="min-w-0 flex-1">
                    <p class="text-[10px] font-bold uppercase tracking-[0.18em] text-muted">Kode tiket</p>
                    <p class="mt-1 font-mono text-lg font-bold tracking-wider text-ink"><?= e($ticket['ticket_code']) ?></p>
                    <div class="mt-3 rounded-xl bg-brand-50/70 p-3">
                        <p class="text-[10px] font-bold uppercase tracking-wide text-muted">Order</p>
                        <p class="text-xs font-semibold text-ink"><?= e($ticket['order_code']) ?></p>
                        <p class="mt-2 text-[10px] font-bold uppercase tracking-wide text-muted">Diterbitkan</p>
                        <p class="text-xs font-semibold text-ink"><?= e(format_datetime($ticket['issued_at'])) ?></p>
                    </div>
                    <div class="mt-4">
                        <p class="text-[10px] font-bold uppercase tracking-[0.18em] text-muted">Barcode</p>
                        <svg data-barcode="<?= e($ticket['ticket_code']) ?>" class="mt-1 h-14 w-full max-w-[260px]"></svg>
                    </div>
                </div>
            </div>

            <div class="mt-5 grid gap-x-6 gap-y-1 border-t border-line/70 pt-3 text-xs sm:grid-cols-2">
                <div class="kv"><dt>Kategori</dt><dd><?= e($ticket['category_name']) ?></dd></div>
                <div class="kv"><dt>Status</dt><dd><?= e(status_label($ticket['status'])) ?></dd></div>
                <div class="kv"><dt>Pintu</dt><dd><?= e($ticket['checkin_gate'] ?: 'Gate utama') ?></dd></div>
                <div class="kv"><dt>Venue</dt><dd class="max-w-[220px]"><?= e($ticket['address'] ?: $ticket['city']) ?></dd></div>
            </div>
        </div>

        <div class="border-t border-line/70 bg-brand-50/40 px-6 py-4 text-[10px] leading-relaxed text-muted sm:px-7">
            <p class="flex items-center gap-1.5 font-semibold text-ink"><?= icon('shield', 'h-3.5 w-3.5 text-brand-600') ?> Tiket resmi Concert Buddy</p>
            <p class="mt-1">QR hanya dapat dipakai satu kali. Jangan bagikan kode tiket ke publik. Petugas gate berhak menolak tiket yang sudah dipakai atau tidak sesuai identitas.</p>
        </div>
    </div>

    <div class="no-print space-y-4">
        <div class="card card-pad">
            <h2 class="text-sm font-bold">Detail event</h2>
            <div class="mt-3 space-y-1">
                <div class="kv"><dt>Event</dt><dd class="max-w-[200px]"><?= e($ticket['event_title']) ?></dd></div>
                <div class="kv"><dt>Jadwal</dt><dd><?= e(format_datetime($ticket['start_at'])) ?></dd></div>
                <div class="kv"><dt>Venue</dt><dd class="max-w-[200px]"><?= e($ticket['venue_name']) ?></dd></div>
                <div class="kv"><dt>Kota</dt><dd><?= e($ticket['city']) ?></dd></div>
                <div class="kv"><dt>Pemegang</dt><dd><?= e($ticket['holder_name']) ?></dd></div>
                <div class="kv"><dt>Email</dt><dd class="max-w-[200px] truncate"><?= e($ticket['visitor_email']) ?></dd></div>
            </div>
            <div class="mt-4 grid grid-cols-2 gap-2">
                <a href="<?= e(url('user/map.php?event=' . (int) $ticket['event_id'])) ?>" class="btn-outline btn-sm"><?= icon('venue', 'h-4 w-4') ?> Venue map</a>
                <a href="<?= e(url('user/event.php?slug=' . urlencode($ticket['event_slug']))) ?>" class="btn-outline btn-sm"><?= icon('calendar', 'h-4 w-4') ?> Event</a>
            </div>
        </div>

        <?php if ($isOwner && $ticket['status'] === 'valid'): ?>
            <div class="card card-pad">
                <h2 class="flex items-center gap-2 text-sm font-bold"><?= icon('share', 'h-4 w-4 text-brand-600') ?> Bagikan tiket</h2>
                <p class="mt-1 text-[11px] leading-relaxed text-muted">Kirim e-ticket ini ke teman lewat chat. Tiket tetap tercatat atas nama pemesan.</p>
                <?php if ($friends): ?>
                    <form method="post" class="mt-3 space-y-3">
                        <?= csrf_field() ?>
                        <input type="hidden" name="_action" value="share">
                        <div>
                            <label class="label" for="friend_id">Pilih teman</label>
                            <select id="friend_id" name="friend_id" class="input" required>
                                <option value="">— Pilih teman —</option>
                                <?php foreach ($friends as $friend): ?>
                                    <option value="<?= (int) $friend['id'] ?>"><?= e($friend['name']) ?> (@<?= e($friend['username']) ?>)</option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div>
                            <label class="label" for="note">Pesan (opsional)</label>
                            <textarea id="note" name="note" rows="2" class="input" placeholder="Nanti ketemu di meetup point ya!"></textarea>
                        </div>
                        <button type="submit" class="btn-primary btn-sm w-full"><?= icon('send', 'h-4 w-4') ?> Kirim ke chat</button>
                    </form>
                <?php else: ?>
                    <p class="mt-3 rounded-xl bg-brand-50 p-3 text-[11px] text-muted">Belum ada teman. <a class="link" href="<?= e(url('user/friends.php')) ?>">Cari teman dulu</a> untuk berbagi tiket.</p>
                <?php endif; ?>
            </div>

            <div class="card card-pad">
                <h2 class="text-sm font-bold">Ubah nama pemegang</h2>
                <p class="mt-1 text-[11px] text-muted">Nama ini yang akan terlihat petugas gate saat scan.</p>
                <form method="post" class="mt-3 flex gap-2">
                    <?= csrf_field() ?>
                    <input type="hidden" name="_action" value="rename_holder">
                    <input type="text" name="holder_name" value="<?= e($ticket['holder_name']) ?>" class="input" maxlength="100" required>
                    <button type="submit" class="btn-secondary shrink-0">Simpan</button>
                </form>
            </div>
        <?php endif; ?>

        <div class="card card-pad bg-brand-deep text-white">
            <p class="flex items-center gap-2 text-[10px] font-bold uppercase tracking-[0.18em] text-brand-200"><?= icon('glowstick', 'h-4 w-4') ?> Tips malam konser</p>
            <ul class="mt-2 space-y-1.5 text-xs leading-relaxed text-white/70">
                <li>• Datang 1 jam lebih awal untuk hindari antrean gate.</li>
                <li>• Naikkan kecerahan layar saat menunjukkan QR.</li>
                <li>• Simpan screenshot e-ticket sebagai cadangan.</li>
                <li>• Janjian dengan teman di Meetup Point venue.</li>
            </ul>
        </div>
    </div>
</div>

<?php
$extraScripts = <<<'HTML'
<script>
(function () {
  const button = document.querySelector('[data-download-qr]');
  if (!button) return;
  button.addEventListener('click', () => {
    const wrapper = document.getElementById('ticket-qr');
    const canvas = wrapper ? wrapper.querySelector('canvas') : null;
    const image = wrapper ? wrapper.querySelector('img') : null;
    const link = document.createElement('a');
    link.download = 'concert-buddy-ticket.png';
    link.href = canvas ? canvas.toDataURL('image/png') : (image ? image.src : '');
    if (link.href) link.click();
  });
})();
</script>
HTML;
require APP_ROOT . '/includes/layouts/user_footer.php';
?>
