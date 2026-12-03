
<?php
require_once 'config.php';
need(['staff']);

$title = 'Dashboard Staff';

// 1. Jumlah booking check-in hari ini
$stmt = $pdo->prepare("
    SELECT COUNT(*)
    FROM bookings
    WHERE check_in = CURDATE()
      AND status = 'confirmed'
");
$stmt->execute();
$checkInHariIni = (int) $stmt->fetchColumn();

// 2. Jumlah pembatalan yang menunggu
$stmt = $pdo->prepare("
    SELECT COUNT(*)
    FROM cancellations
    WHERE status = 'pending'
");
$stmt->execute();
$pembatalanMenunggu = (int) $stmt->fetchColumn();

// 3. Pendapatan dummy hari ini
$stmt = $pdo->prepare("
    SELECT COALESCE(SUM(amount), 0)
    FROM payments
    WHERE status = 'paid'
      AND DATE(paid_at) = CURDATE()
");
$stmt->execute();
$pendapatanHariIni = (float) $stmt->fetchColumn();

// 4. Dua puluh transaksi pembayaran terbaru
$stmt = $pdo->prepare("
    SELECT
        p.id,
        p.amount,
        p.method,
        p.status AS payment_status,
        p.paid_at,
        p.created_at,
        b.booking_code,
        b.guest_name,
        b.check_in,
        b.check_out,
        u.name AS unit_name
    FROM payments p
    INNER JOIN bookings b ON p.booking_id = b.id
    INNER JOIN units u ON b.unit_id = u.id
    ORDER BY p.created_at DESC
    LIMIT 20
");
$stmt->execute();
$transaksi = $stmt->fetchAll();

include 'header.php';
?>

<section>
    <div class="wrap">

        <h2>Dashboard Staff</h2>
        <p>Ringkasan aktivitas operasional Lembah Raras Glamping.</p>

        <div class="grid">
            <div class="box">
                <h3>Check-in Hari Ini</h3>
                <h2><?= $checkInHariIni ?></h2>
                <p>Booking terkonfirmasi</p>
            </div>

            <div class="box">
                <h3>Pembatalan Menunggu</h3>
                <h2><?= $pembatalanMenunggu ?></h2>
                <p>Pengajuan perlu diproses</p>
            </div>

            <div class="box">
                <h3>Pendapatan Hari Ini</h3>
                <h2><?= rp($pendapatanHariIni) ?></h2>
                <p>Data pembayaran dummy</p>
            </div>
        </div>

        <div style="margin:20px 0">
            <a class="btn" href="admin_units.php">Kelola Unit</a>

            <a class="btn" href="staff_cancellations.php">
                Kelola Pembatalan
            </a>
        </div>

        <div class="box">
            <h3>Transaksi Terbaru</h3>
            <p>Menampilkan maksimal 20 transaksi pembayaran terbaru.</p>

            <?php if (empty($transaksi)): ?>

                <p>Belum ada transaksi pembayaran.</p>

            <?php else: ?>

                <div style="overflow-x:auto">
                    <table style="width:100%; border-collapse:collapse; min-width:850px">
                        <thead>
                            <tr>
                                <th style="padding:12px; text-align:left">Kode Booking</th>
                                <th style="padding:12px; text-align:left">Pelanggan</th>
                                <th style="padding:12px; text-align:left">Unit</th>
                                <th style="padding:12px; text-align:left">Check-in</th>
                                <th style="padding:12px; text-align:left">Check-out</th>
                                <th style="padding:12px; text-align:left">Tanggal Bayar</th>
                                <th style="padding:12px; text-align:left">Metode</th>
                                <th style="padding:12px; text-align:left">Nominal</th>
                                <th style="padding:12px; text-align:left">Status</th>
                            </tr>
                        </thead>

                        <tbody>
                            <?php foreach ($transaksi as $t): ?>
                                <tr>
                                    <td style="padding:12px">
                                        <?= e($t['booking_code']) ?>
                                    </td>

                                    <td style="padding:12px">
                                        <?= e($t['guest_name']) ?>
                                    </td>

                                    <td style="padding:12px">
                                        <?= e($t['unit_name']) ?>
                                    </td>

                                    <td style="padding:12px">
                                        <?= e($t['check_in']) ?>
                                    </td>

                                    <td style="padding:12px">
                                        <?= e($t['check_out']) ?>
                                    </td>

                                    <td style="padding:12px">
                                        <?= e($t['paid_at'] ?? '-') ?>
                                    </td>

                                    <td style="padding:12px">
                                        <?= e($t['method']) ?>
                                    </td>

                                    <td style="padding:12px; white-space:nowrap">
                                        <?= rp($t['amount']) ?>
                                    </td>

                                    <td style="padding:12px">
                                        <?php
                                        $status = $t['payment_status'];

                                        if ($status === 'paid') {
                                            echo '<span style="color:green;font-weight:bold">Lunas</span>';
                                        } elseif ($status === 'pending') {
                                            echo '<span style="color:orange;font-weight:bold">Menunggu</span>';
                                        } elseif ($status === 'refunded') {
                                            echo '<span style="color:blue;font-weight:bold">Refund</span>';
                                        } else {
                                            echo '<span style="color:red;font-weight:bold">Gagal</span>';
                                        }
                                        ?>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>

            <?php endif; ?>
        </div>

    </div>
</section>

<?php include 'footer.php'; ?>
