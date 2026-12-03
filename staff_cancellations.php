
<?php
require_once 'config.php';
need(['staff']);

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

// Ambil daftar pengajuan pembatalan.
$stmt = $pdo->query("
    SELECT c.id,
           c.booking_id,
           c.reason,
           c.status,
           c.refund_percent,
           c.refund_amount,
           c.staff_note,
           c.requested_at,
           b.booking_code,
           b.guest_name,
           b.check_in,
           b.check_out,
           b.total_amount,
           b.has_insurance
    FROM cancellations c
    JOIN bookings b ON b.id = c.booking_id
    ORDER BY
        CASE WHEN c.status = 'pending' THEN 0 ELSE 1 END,
        c.requested_at DESC
");

$cancellations = $stmt->fetchAll();

include 'header.php';
?>

<section>
    <div class="wrap">
        <h2>Kelola Pembatalan</h2>

        <?php if ($msg): ?>
            <div class="ok"><?= e($msg) ?></div>
        <?php endif; ?>

        <?php if ($err): ?>
            <div class="err"><?= e($err) ?></div>
        <?php endif; ?>

        <?php if (!$cancellations): ?>
            <div class="box">
                Belum ada pengajuan pembatalan.
            </div>
        <?php else: ?>

            <?php foreach ($cancellations as $c): ?>
                <div class="box" style="margin-bottom:20px">

                    <h3><?= e($c['booking_code']) ?></h3>

                    <p>
                        <b>Nama:</b>
                        <?= e($c['guest_name']) ?>
                    </p>

                    <p>
                        <b>Tanggal menginap:</b>
                        <?= e($c['check_in']) ?>
                        sampai
                        <?= e($c['check_out']) ?>
                    </p>

                    <p>
                        <b>Total booking:</b>
                        <?= e(rp($c['total_amount'])) ?>
                    </p>

                    <p>
                        <b>Asuransi:</b>
                        <?= $c['has_insurance'] ? 'Ya' : 'Tidak' ?>
                    </p>

                    <p>
                        <b>Alasan:</b>
                        <?= nl2br(e($c['reason'])) ?>
                    </p>

                    <p>
                        <b>Status:</b>
                        <?= e(ucfirst($c['status'])) ?>
                    </p>

                    <?php if ($c['status'] === 'pending'): ?>

                        <form method="post">
                            <input
                                type="hidden"
                                name="csrf_token"
                                value="<?= e($_SESSION['csrf_token']) ?>"
                            >

                            <input
                                type="hidden"
                                name="id"
                                value="<?= (int) $c['id'] ?>"
                            >

                            <label>
                                Catatan Staff
                                <textarea
                                    name="staff_note"
                                    maxlength="2000"
                                    rows="3"
                                ></textarea>
                            </label>

                            <button
                                class="btn"
                                name="aksi"
                                value="approve"
                                onclick="return confirm('Setujui pembatalan dan catat refund?')"
                            >
                                Terima Pembatalan
                            </button>

                            <button
                                class="btn"
                                name="aksi"
                                value="reject"
                                onclick="return confirm('Tolak pembatalan ini?')"
                            >
                                Tolak Pembatalan
                            </button>
                        </form>

                    <?php else: ?>

                        <p>
                            <b>Refund:</b>
                            <?= (int) $c['refund_percent'] ?>%
                            (<?= e(rp($c['refund_amount'])) ?>)
                        </p>

                        <p>
                            <b>Catatan staff:</b>
                            <?= e($c['staff_note'] ?? '-') ?>
                        </p>

                    <?php endif; ?>

                </div>
            <?php endforeach; ?>

        <?php endif; ?>

        <a class="btn" href="staff_dashboard.php">
            Kembali ke Dashboard
        </a>
    </div>
</section>

<?php include 'footer.php'; ?>
