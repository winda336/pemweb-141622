<?php
require_once 'config.php';
need(['staff', 'admin']);

$title = 'Kelola Pembatalan';

if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

$msg = $_SESSION['flash_msg'] ?? '';
unset($_SESSION['flash_msg']);

$err = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $token = $_POST['csrf_token'] ?? '';

    if (!hash_equals($_SESSION['csrf_token'], $token)) {
        $err = 'Permintaan tidak valid. Muat ulang halaman.';
    } else {
        $id = filter_var($_POST['id'] ?? null, FILTER_VALIDATE_INT);
        $aksi = $_POST['aksi'] ?? '';
        $catatan = trim($_POST['staff_note'] ?? '');

        if (!$id || !in_array($aksi, ['approve', 'reject'], true)) {
            $err = 'Data pembatalan tidak valid.';
        } elseif (mb_strlen($catatan) > 2000) {
            $err = 'Catatan maksimal 2.000 karakter.';
        } else {
            try {
                $pdo->beginTransaction();

                // Ambil data pembatalan dan kunci baris.
                $stmt = $pdo->prepare("
                    SELECT c.*,
                           b.check_in,
                           b.total_amount,
                           b.has_insurance,
                           b.status AS booking_status
                    FROM cancellations c
                    JOIN bookings b ON b.id = c.booking_id
                    WHERE c.id = ?
                    FOR UPDATE
                ");

                $stmt->execute([$id]);
                $data = $stmt->fetch();

                if (!$data || $data['status'] !== 'pending') {
                    throw new DomainException(
                        'Pengajuan tidak ditemukan atau sudah diproses.'
                    );
                }

                $refundPercent = 0;
                $refundAmount = 0;

                if ($aksi === 'approve') {
                    // Pastikan booking masih bisa dibatalkan.
                    if (!in_array(
                        $data['booking_status'],
                        ['pending', 'confirmed'],
                        true
                    )) {
                        throw new DomainException(
                            'Status booking tidak memungkinkan untuk dibatalkan.'
                        );
                    }

                    // Periksa tanggal check-in.
                    $today = new DateTimeImmutable('today');
                    $checkIn = new DateTimeImmutable($data['check_in']);

                    $daysLeft = (int) $today
                        ->diff($checkIn)
                        ->format('%r%a');

                    if ($daysLeft < 0) {
                        throw new DomainException(
                            'Tanggal check-in sudah lewat. Pembatalan tidak dapat diproses.'
                        );
                    }

                    // Ambil pembayaran yang sudah lunas.
                    $pay = $pdo->prepare("
                        SELECT id, amount
                        FROM payments
                        WHERE booking_id = ?
                          AND status = 'paid'
                        FOR UPDATE
                    ");

                    $pay->execute([$data['booking_id']]);
                    $payments = $pay->fetchAll();

                    $paidAmount = 0;

                    foreach ($payments as $payment) {
                        $paidAmount += (float) $payment['amount'];
                    }

                    // Hitung persentase refund.
                    if (
                        (int) $data['has_insurance'] === 1
                        && $paidAmount > 0
                    ) {
                        $refundPercent = $daysLeft > 3 ? 100 : 50;

                        $refundAmount = round(
                            $paidAmount * $refundPercent / 100,
                            2
                        );
                    }

                    // Catat refund pada setiap pembayaran.
                    $sisaRefund = $refundAmount;
                    $jumlahPayments = count($payments);

                    foreach ($payments as $index => $payment) {
                        if ($sisaRefund <= 0) {
                            break;
                        }

                        $jumlahBayar = (float) $payment['amount'];

                        // Pembayaran terakhir menampung sisa pembulatan.
                        if ($index === $jumlahPayments - 1) {
                            $jumlahRefund = min(
                                $sisaRefund,
                                $jumlahBayar
                            );
                        } else {
                            $jumlahRefund = round(
                                $jumlahBayar * $refundPercent / 100,
                                2
                            );

                            $jumlahRefund = min(
                                $jumlahRefund,
                                $sisaRefund,
                                $jumlahBayar
                            );
                        }

                        if ($jumlahRefund > 0) {
                            $statusPembayaran = (
                                $jumlahRefund >= $jumlahBayar
                            ) ? 'refunded' : 'partially_refunded';

                            $updatePay = $pdo->prepare("
                                UPDATE payments
                                SET refund_amount = ?,
                                    status = ?
                                WHERE id = ?
                                  AND status = 'paid'
                            ");

                            $updatePay->execute([
                                $jumlahRefund,
                                $statusPembayaran,
                                $payment['id']
                            ]);

                            $sisaRefund = round(
                                $sisaRefund - $jumlahRefund,
                                2
                            );
                        }
                    }

                    // Simpan hasil persetujuan pembatalan.
                    $update = $pdo->prepare("
                        UPDATE cancellations
                        SET status = 'approved',
                            refund_percent = ?,
                            refund_amount = ?,
                            staff_note = ?,
                            processed_by = ?,
                            processed_at = NOW()
                        WHERE id = ?
                          AND status = 'pending'
                    ");

                    $update->execute([
                        $refundPercent,
                        $refundAmount,
                        $catatan,
                        $_SESSION['u']['id'],
                        $id
                    ]);

                    if ($update->rowCount() !== 1) {
                        throw new DomainException(
                            'Pengajuan sudah diproses oleh pengguna lain.'
                        );
                    }

                    // Ubah status booking.
                    $booking = $pdo->prepare("
                        UPDATE bookings
                        SET status = 'cancelled'
                        WHERE id = ?
                    ");

                    $booking->execute([$data['booking_id']]);

                    $action = 'approve_cancellation';

                    $msg = 'Pembatalan disetujui. Refund sebesar '
                         . rp($refundAmount)
                         . ' berhasil dicatat.';

                } else {
                    // Tolak pengajuan pembatalan.
                    $update = $pdo->prepare("
                        UPDATE cancellations
                        SET status = 'rejected',
                            staff_note = ?,
                            processed_by = ?,
                            processed_at = NOW()
                        WHERE id = ?
                          AND status = 'pending'
                    ");

                    $update->execute([
                        $catatan,
                        $_SESSION['u']['id'],
                        $id
                    ]);

                    if ($update->rowCount() !== 1) {
                        throw new DomainException(
                            'Pengajuan sudah diproses oleh pengguna lain.'
                        );
                    }

                    $action = 'reject_cancellation';
                    $msg = 'Pengajuan pembatalan berhasil ditolak.';
                }

                // Catat aktivitas staff di audit log.
                $deskripsi = $aksi === 'approve'
                    ? 'Menyetujui pembatalan. Refund: '
                        . $refundPercent . '% ('
                        . $refundAmount . '). '
                        . $catatan
                    : 'Menolak pengajuan pembatalan. ' . $catatan;

                $log = $pdo->prepare("
                    INSERT INTO audit_logs
                    (
                        user_id,
                        action,
                        entity_type,
                        entity_id,
                        description,
                        ip_address
                    )
                    VALUES (?, ?, 'cancellation', ?, ?, ?)
                ");

                $log->execute([
                    $_SESSION['u']['id'],
                    $action,
                    $id,
                    $deskripsi,
                    $_SERVER['REMOTE_ADDR'] ?? null
                ]);

                $pdo->commit();

                // Perbarui token dan gunakan redirect setelah POST.
                $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
                $_SESSION['flash_msg'] = $msg;

                header('Location: staff_cancellations.php');
                exit;

            } catch (Throwable $e) {
                if ($pdo->inTransaction()) {
                    $pdo->rollBack();
                }

                error_log($e->getMessage());

                if ($e instanceof DomainException) {
                    $err = $e->getMessage();
                } else {
                    $err = 'Terjadi kesalahan saat memproses pembatalan. Silakan coba lagi.';
                }
            }
        }
    }
}

// Ringkasan seluruh pengajuan, tidak dipengaruhi filter.
$counts = ['pending' => 0, 'approved' => 0, 'rejected' => 0];
foreach ($pdo->query('SELECT status, COUNT(*) AS total FROM cancellations GROUP BY status')->fetchAll() as $row) {
    if (isset($counts[$row['status']])) {
        $counts[$row['status']] = (int) $row['total'];
    }
}
$statusLabels = ['pending' => 'Menunggu', 'approved' => 'Disetujui', 'rejected' => 'Ditolak'];
$bookingLabels = ['pending' => 'Menunggu bayar', 'confirmed' => 'Terkonfirmasi', 'completed' => 'Selesai', 'cancelled' => 'Dibatalkan'];
$q = is_string($_GET['q'] ?? null) ? trim($_GET['q']) : '';
$q = mb_substr($q, 0, 150);
$filter = is_string($_GET['status'] ?? null) ? $_GET['status'] : '';
if (!isset($statusLabels[$filter])) $filter = '';
$selectedId = filter_var($_GET['detail'] ?? null, FILTER_VALIDATE_INT);
if ($err && $_SERVER['REQUEST_METHOD'] === 'POST') {
    $selectedId = filter_var($_POST['id'] ?? null, FILTER_VALIDATE_INT);
}
$where = [];
$params = [];
if ($filter !== '') {
    $where[] = 'c.status = ?';
    $params[] = $filter;
}
if ($q !== '') {
    $where[] = '(b.booking_code LIKE ? OR b.guest_name LIKE ?)';
    $params[] = '%' . $q . '%';
    $params[] = '%' . $q . '%';
}
$base = ' FROM cancellations c JOIN bookings b ON b.id = c.booking_id ';
$condition = $where ? ' WHERE ' . implode(' AND ', $where) : '';
$stmt = $pdo->prepare('SELECT COUNT(*)' . $base . $condition);
$stmt->execute($params);
$total = (int) $stmt->fetchColumn();
$perPage = 20;
$pages = max(1, (int) ceil($total / $perPage));
$page = min($pages, max(1, (int) ($_GET['page'] ?? 1)));
$offset = ($page - 1) * $perPage;
$stmt = $pdo->prepare('SELECT c.id, c.status, c.requested_at, b.booking_code, b.guest_name,
    b.check_in, b.check_out, b.total_amount, b.has_insurance' . $base . $condition .
    " ORDER BY CASE WHEN c.status = 'pending' THEN 0 ELSE 1 END, c.requested_at DESC, c.id DESC LIMIT $perPage OFFSET $offset");
$stmt->execute($params);
$cancellations = $stmt->fetchAll();

$selected = null;
$estimate = 0;
$percent = 0;
$canApprove = false;
$approvalWarning = '';
if ($selectedId && $selectedId > 0) {
    $stmt = $pdo->prepare("SELECT c.*, b.booking_code, b.guest_name, b.check_in, b.check_out,
        b.total_amount, b.has_insurance, b.status AS booking_status,
        (SELECT COALESCE(SUM(p.amount),0) FROM payments p WHERE p.booking_id = b.id AND p.status = 'paid') AS paid_amount"
        . $base . ' WHERE c.id = ?');
    $stmt->execute([$selectedId]);
    $selected = $stmt->fetch() ?: null;
    if ($selected && $selected['status'] === 'pending') {
        // Estimasi mengikuti aturan yang sama dengan proses persetujuan di atas.
        $today = new DateTimeImmutable('today');
        $checkIn = new DateTimeImmutable($selected['check_in']);
        $daysLeft = (int) $today->diff($checkIn)->format('%r%a');
        $canApprove = in_array($selected['booking_status'], ['pending', 'confirmed'], true) && $daysLeft >= 0;
        if (!$canApprove) {
            $approvalWarning = $daysLeft < 0 ? 'Tanggal check-in sudah lewat. Pengajuan tidak dapat disetujui.' : 'Status booking tidak memungkinkan pembatalan.';
        } elseif ((int) $selected['has_insurance'] === 1 && (float) $selected['paid_amount'] > 0) {
            $percent = $daysLeft > 3 ? 100 : 50;
            $estimate = round((float) $selected['paid_amount'] * $percent / 100, 2);
        }
    }
}
function cancellationLink($q, $filter, $page = 1, $detail = null) {
    $query = ['q' => $q, 'status' => $filter, 'page' => $page];
    if ($detail) $query['detail'] = $detail;
    return 'staff_cancellations.php?' . http_build_query($query) . ($detail ? '#detail-pembatalan' : '');
}
include 'header.php';
?>
<style>
.cancel-page .sc-wrap { width: 100%; max-width: 1200px; margin: 0 auto; padding: 0 24px; box-sizing: border-box; }
.cancel-page .sc-intro { margin-bottom: 24px; }
.cancel-page h2, .cancel-page h3 { color: #2f4a3a; }
.cancel-page .sc-muted { color: #657068; font-size: .87rem; }
.cancel-page .sc-stats { display: grid; grid-template-columns: repeat(3,minmax(0,1fr)); gap: 16px; margin: 20px 0; }
.cancel-page .sc-stat { min-width: 0; background: #fff; border: 1px solid #e4e9e2; border-top: 4px solid #a7732c; padding: 18px 20px; border-radius: 12px; box-shadow: 0 3px 12px #25382b08; }
.cancel-page .sc-stat:nth-child(2) { border-top-color: #427653; }
.cancel-page .sc-stat:nth-child(3) { border-top-color: #a34840; }
.cancel-page .sc-number { display: block; color: #2f4a3a; font-size: 1.8rem; line-height: 1.3; margin-top: 6px; }
.cancel-page .sc-panel { min-width: 0; background: #fff; border: 1px solid #e4e9e2; border-radius: 14px; box-shadow: 0 4px 15px #25382b09; margin-top: 20px; }
.cancel-page .sc-panel-head, .cancel-page .sc-detail-body { padding: 20px; }
.cancel-page .sc-panel-head h3 { margin: 0 0 8px; }
.cancel-page .sc-filters { display: grid; grid-template-columns: minmax(0,2fr) minmax(0,1fr) auto; gap: 12px; align-items: end; margin-top: 16px; }
.cancel-page label { display: block; margin: 0; min-width: 0; font-size: .87rem; color: #2f4a3a; font-weight: 600; }
.cancel-page input[type=search], .cancel-page select, .cancel-page textarea { display: block; width: 100%; box-sizing: border-box; margin: 6px 0 0; padding: 10px 12px; border: 1px solid #d6ded5; background: #fff; border-radius: 8px; font: inherit; font-weight: 400; color: #28352d; }
.cancel-page .sc-buttons, .cancel-page .sc-pagination { display: flex; gap: 10px; flex-wrap: wrap; align-items: center; }
.cancel-page .sc-button { display: inline-flex; align-items: center; justify-content: center; gap: 6px; box-sizing: border-box; border: 1px solid #2f4a3a; background: #2f4a3a; color: #fff; padding: 10px 15px; border-radius: 9px; text-decoration: none; font: inherit; font-size: .85rem; font-weight: 600; cursor: pointer; white-space: nowrap; }
.cancel-page .sc-alt { background: #fff; color: #2f4a3a; }
.cancel-page .sc-reject { background: #fff; color: #a34840; border-color: #a34840; }
.cancel-page .sc-button:disabled { opacity: .5; cursor: not-allowed; }
.cancel-page .sc-button:focus-visible { outline: 2px solid #a7732c; outline-offset: 3px; }
.cancel-page .sc-scroll { overflow-x: auto; }
.cancel-page .sc-table { width: 100%; min-width: 820px; border-collapse: collapse; font-size: .88rem; }
.cancel-page .sc-table th, .cancel-page .sc-table td { text-align: left; vertical-align: middle; padding: 13px 16px; border-bottom: 1px solid #eceeea; }
.cancel-page .sc-table th { background: #e8eee7; color: #2f4a3a; font-weight: 600; white-space: nowrap; }
.cancel-page .sc-table tr:hover td { background: #f8faf7; }
.cancel-page .sc-table .sc-code, .cancel-page .sc-nowrap { white-space: nowrap; }
.cancel-page .sc-code { font-weight: 600; color: #2f4a3a; }
.cancel-page .sc-status { display: inline-block; border-radius: 7px; padding: 4px 9px; font-size: .78rem; font-weight: 600; white-space: nowrap; background: #edf0ec; color: #465349; }
.cancel-page .sc-pending { color: #805313; background: #fff3d9; }
.cancel-page .sc-approved { color: #286344; background: #e3f0e5; }
.cancel-page .sc-rejected { color: #9c3f36; background: #fbe9e6; }
.cancel-page .sc-summary { padding: 15px 20px; display: flex; flex-wrap: wrap; align-items: center; justify-content: space-between; gap: 12px; }
.cancel-page .sc-empty { text-align: center; padding: 28px 16px; color: #657068; }
.cancel-page .sc-detail-head { display: flex; justify-content: space-between; align-items: center; flex-wrap: wrap; gap: 10px; }
.cancel-page .sc-detail-grid { display: grid; grid-template-columns: repeat(2,minmax(0,1fr)); gap: 14px 24px; margin: 20px 0; }
.cancel-page .sc-detail-grid div { overflow-wrap: anywhere; }
.cancel-page .sc-detail-grid strong { display: block; margin-top: 3px; }
.cancel-page .sc-reason { padding: 14px; background: #f5f7f3; border-radius: 9px; margin: 14px 0; overflow-wrap: anywhere; }
.cancel-page .sc-reason p { margin: 6px 0 0; }
.cancel-page .sc-refund { display: flex; justify-content: space-between; gap: 14px; flex-wrap: wrap; background: #e8eee7; padding: 16px; border-radius: 10px; margin: 18px 0; }
.cancel-page .sc-refund strong { font-size: 1.15rem; color: #2f4a3a; }
.cancel-page .sc-actions { margin-top: 14px; }
.cancel-page #detail-pembatalan { scroll-margin-top: 95px; }
.cancel-page .sc-bottom { margin-top: 20px; }
@media(max-width:850px) { .cancel-page .sc-filters { grid-template-columns: repeat(2,minmax(0,1fr)); } .cancel-page .sc-filters .sc-buttons { grid-column: 1/-1; } }
@media(max-width:600px) { .cancel-page .sc-wrap { padding: 0 14px; } .cancel-page .sc-stats { gap: 8px; } .cancel-page .sc-stat { padding: 12px 9px; } .cancel-page .sc-stat .sc-muted { font-size: .72rem; overflow-wrap: anywhere; } .cancel-page .sc-number { font-size: 1.4rem; } .cancel-page .sc-panel-head, .cancel-page .sc-detail-body, .cancel-page .sc-summary { padding: 14px; } .cancel-page .sc-filters, .cancel-page .sc-detail-grid { grid-template-columns: 1fr; } .cancel-page .sc-actions .sc-button { flex: 1 1 100%; } }
</style>
<section class="cancel-page">
    <div class="sc-wrap">
        <div class="sc-intro">
            <h2>Kelola Pembatalan</h2>
            <p class="sc-muted">Kelola pengajuan pembatalan dan pengembalian dana reservasi.</p>
        </div>
        <?php if ($msg): ?><div class="ok" role="status"><?= e($msg) ?></div><?php endif; ?>
        <?php if ($err): ?><div class="err" role="alert"><?= e($err) ?></div><?php endif; ?>
        <div class="sc-stats">
            <?php foreach ($statusLabels as $key => $label): ?>
                <div class="sc-stat"><span class="sc-muted"><?= e($label) ?></span><strong class="sc-number"><?= $counts[$key] ?></strong></div>
            <?php endforeach; ?>
        </div>
        <div class="sc-panel">
            <div class="sc-panel-head">
                <h3>Daftar Pengajuan</h3>
                <p class="sc-muted">Pengajuan yang menunggu ditampilkan terlebih dahulu.</p>
                <form method="get" class="sc-filters">
                    <label>Cari booking atau pelanggan<input type="search" name="q" maxlength="150" placeholder="Kode booking atau nama" value="<?= e($q) ?>"></label>
                    <label>Status<select name="status"><option value="">Semua status</option>
                        <?php foreach ($statusLabels as $key => $label): ?><option value="<?= e($key) ?>" <?= $filter === $key ? 'selected' : '' ?>><?= e($label) ?></option><?php endforeach; ?>
                    </select></label>
                    <div class="sc-buttons"><button type="submit" class="sc-button">Terapkan</button><a class="sc-button sc-alt" href="staff_cancellations.php">Reset</a></div>
                </form>
            </div>
            <?php if (!$cancellations): ?>
                <p class="sc-empty">Tidak ada pengajuan yang sesuai.</p>
            <?php else: ?>
                <div class="sc-scroll" tabindex="0" aria-label="Tabel pembatalan, dapat digulir ke samping">
                    <table class="sc-table">
                        <thead><tr><th>Booking / Pelanggan</th><th>Tanggal menginap</th><th>Total booking</th><th>Status</th><th>Aksi</th></tr></thead>
                        <tbody>
                        <?php foreach ($cancellations as $c): ?>
                            <tr>
                                <td><span class="sc-code"><?= e($c['booking_code']) ?></span><br><span class="sc-muted"><?= e($c['guest_name']) ?></span></td>
                                <td class="sc-nowrap"><?= e($c['check_in']) ?> s.d. <?= e($c['check_out']) ?></td>
                                <td class="sc-nowrap"><?= e(rp($c['total_amount'])) ?></td>
                                <td><span class="sc-status sc-<?= e($c['status']) ?>"><?= e($statusLabels[$c['status']] ?? $c['status']) ?></span></td>
                                <td><a class="sc-button sc-alt" href="<?= e(cancellationLink($q,$filter,$page,$c['id'])) ?>">Detail</a></td>
                            </tr>
                        <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            <?php endif; ?>
            <div class="sc-summary">
                <span class="sc-muted"><?= $total ?> pengajuan &middot; Halaman <?= $page ?> dari <?= $pages ?></span>
                <div class="sc-pagination">
                    <?php if ($page > 1): ?><a class="sc-button sc-alt" href="<?= e(cancellationLink($q,$filter,$page-1)) ?>">Sebelumnya</a><?php endif; ?>
                    <?php if ($page < $pages): ?><a class="sc-button sc-alt" href="<?= e(cancellationLink($q,$filter,$page+1)) ?>">Berikutnya</a><?php endif; ?>
                </div>
            </div>
        </div>
        <?php if ($selected): ?>
            <div class="sc-panel" id="detail-pembatalan">
                <div class="sc-detail-body">
                    <div class="sc-detail-head"><h3>Detail Pembatalan</h3><a class="sc-button sc-alt" href="<?= e(cancellationLink($q,$filter,$page)) ?>">Tutup detail</a></div>
                    <div class="sc-detail-grid">
                        <div><span class="sc-muted">Kode booking</span><strong><?= e($selected['booking_code']) ?></strong></div>
                        <div><span class="sc-muted">Pelanggan</span><strong><?= e($selected['guest_name']) ?></strong></div>
                        <div><span class="sc-muted">Tanggal menginap</span><strong><?= e($selected['check_in']) ?> s.d. <?= e($selected['check_out']) ?></strong></div>
                        <div><span class="sc-muted">Diajukan pada</span><strong><?= e($selected['requested_at']) ?></strong></div>
                        <div><span class="sc-muted">Total booking</span><strong><?= e(rp($selected['total_amount'])) ?></strong></div>
                        <div><span class="sc-muted">Asuransi</span><strong><?= (int) $selected['has_insurance'] === 1 ? 'Ya' : 'Tidak' ?></strong></div>
                        <div><span class="sc-muted">Status booking</span><strong><?= e($bookingLabels[$selected['booking_status']] ?? $selected['booking_status']) ?></strong></div>
                        <div><span class="sc-muted">Status pengajuan</span><strong><span class="sc-status sc-<?= e($selected['status']) ?>"><?= e($statusLabels[$selected['status']] ?? $selected['status']) ?></span></strong></div>
                    </div>
                    <div class="sc-reason"><strong>Alasan pembatalan</strong><p><?= nl2br(e($selected['reason'] ?: '-')) ?></p></div>
                    <?php if ($selected['status'] === 'pending'): ?>
                        <?php if ($canApprove): ?>
                            <div class="sc-refund"><div><span class="sc-muted">Estimasi refund (<?= $percent ?>%)</span><br><small>Dasar pembayaran lunas: <?= e(rp($selected['paid_amount'])) ?></small></div><strong><?= e(rp($estimate)) ?></strong></div>
                            <p class="sc-muted">Simulasi saja. Nominal dihitung ulang saat persetujuan sesuai kondisi pembayaran dan tanggal check-in.</p>
                        <?php else: ?><div class="err" role="alert"><?= e($approvalWarning) ?></div><?php endif; ?>
                        <form method="post" action="<?= e(cancellationLink($q,$filter,$page,$selected['id'])) ?>">
                            <input type="hidden" name="csrf_token" value="<?= e($_SESSION['csrf_token']) ?>">
                            <input type="hidden" name="id" value="<?= (int) $selected['id'] ?>">
                            <label>Catatan Staff<textarea name="staff_note" maxlength="2000" rows="3" placeholder="Tambahkan catatan bila diperlukan..."><?= e($err && is_string($_POST['staff_note'] ?? null) ? $_POST['staff_note'] : '') ?></textarea></label>
                            <div class="sc-buttons sc-actions">
                                <button type="submit" class="sc-button" name="aksi" value="approve" <?= !$canApprove ? 'disabled' : '' ?> onclick="return confirm('Setujui pembatalan dan catat refund?')">Terima Pembatalan</button>
                                <button type="submit" class="sc-button sc-reject" name="aksi" value="reject" onclick="return confirm('Tolak pengajuan pembatalan ini?')">Tolak Pembatalan</button>
                            </div>
                        </form>
                    <?php else: ?>
                        <div class="sc-refund"><span>Refund tercatat (<?= (int) $selected['refund_percent'] ?>%)</span><strong><?= e(rp($selected['refund_amount'])) ?></strong></div>
                        <div class="sc-reason"><strong>Catatan Staff</strong><p><?= nl2br(e($selected['staff_note'] ?: '-')) ?></p></div>
                    <?php endif; ?>
                </div>
            </div>
        <?php elseif ($selectedId): ?><p class="sc-empty">Detail pengajuan tidak ditemukan.</p><?php endif; ?>
        <div class="sc-bottom"><a class="sc-button sc-alt" href="staff_dashboard.php">Kembali ke Dashboard</a></div>
    </div>
</section>
<?php include 'footer.php'; ?>
