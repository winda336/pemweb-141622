<?php
require_once 'config.php';
need(['staff', 'admin']);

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

// 4. Dua puluh booking terbaru beserta pembayaran terakhir (jika ada).
$stmt = $pdo->query("
    SELECT b.booking_code, b.guest_name, b.check_in, b.check_out,
           b.total_amount, b.status AS booking_status,
           u.name AS unit_name, p.amount, p.method,
           p.status AS payment_status, p.paid_at,
           c.status AS cancellation_status
    FROM bookings b
    LEFT JOIN units u ON u.id = b.unit_id
    LEFT JOIN payments p ON p.id = (
        SELECT p2.id FROM payments p2
        WHERE p2.booking_id = b.id
        ORDER BY p2.created_at DESC, p2.id DESC
        LIMIT 1
    )
    LEFT JOIN cancellations c ON c.booking_id = b.id
    ORDER BY b.created_at DESC, b.id DESC
    LIMIT 20
");
$transaksi = $stmt->fetchAll();

$bookingLabels = [
    'pending' => 'Menunggu bayar', 'confirmed' => 'Terkonfirmasi',
    'cancelled' => 'Dibatalkan', 'completed' => 'Selesai'
];
$paymentLabels = [
    'paid' => 'Lunas', 'pending' => 'Menunggu', 'refunded' => 'Refund',
    'partially_refunded' => 'Refund sebagian', 'failed' => 'Gagal'
];
$cancellationLabels = [
    'pending' => 'Menunggu', 'approved' => 'Disetujui', 'rejected' => 'Ditolak'
];

// Kelas status dibatasi ke nilai yang dikenal; teks tetap di-escape.
function dashboardStatusClass($status) {
    if (in_array($status, ['confirmed', 'paid', 'approved', 'completed'], true)) return 'sd-good';
    if ($status === 'pending') return 'sd-wait';
    if (in_array($status, ['cancelled', 'rejected', 'failed'], true)) return 'sd-bad';
    if (in_array($status, ['refunded', 'partially_refunded'], true)) return 'sd-info';
    return 'sd-neutral';
}

include 'header.php';
?>
<style>
.staff-page { padding: 38px 0 56px; }
.staff-page .sd-wrap { width: 100%; max-width: 1280px; margin: 0 auto; padding: 0 24px; }
.staff-page .sd-intro { margin-bottom: 24px; }
.staff-page .sd-intro h2 { font-size: clamp(1.65rem, 3vw, 2.25rem); margin: 0 0 6px; }
.staff-page .sd-muted { color: #657068; font-size: .88rem; }
.staff-page .sd-grid { display: grid; grid-template-columns: repeat(3, minmax(0, 1fr)); gap: 16px; }
.staff-page .sd-stat, .staff-page .sd-panel { background: #fff; border: 1px solid #e6e5dc; border-radius: 14px; box-shadow: 0 4px 14px rgba(47,74,58,.045); min-width: 0; }
.staff-page .sd-stat { padding: 22px; display: flex; flex-direction: column; gap: 8px; border-top: 3px solid #52745d; }
.staff-page .sd-stat:nth-child(2) { border-top-color: #c8643c; }
.staff-page .sd-stat h3 { font-family: 'Poppins', system-ui, sans-serif; font-size: .91rem; font-weight: 600; margin: 0; }
.staff-page .sd-number { font-family: 'Fraunces', Georgia, serif; font-weight: 700; color: #2f4a3a; font-size: clamp(1.55rem, 2.8vw, 2.25rem); line-height: 1.25; overflow-wrap: anywhere; }
.staff-page .sd-actions { display: flex; flex-wrap: wrap; gap: 12px; margin: 22px 0 26px; }
.staff-page .sd-action { display: inline-flex; align-items: center; justify-content: center; gap: 8px; border-radius: 10px; padding: 11px 18px; background: #2f4a3a; color: white; font-size: .9rem; font-weight: 600; border: 1px solid #2f4a3a; }
.staff-page .sd-action-outline { background: #fff; color: #2f4a3a; }
.staff-page .sd-action:hover { filter: brightness(.95); }
.staff-page .sd-action:focus-visible, .staff-page .sd-scroll:focus-visible { outline: 3px solid #c8643c; outline-offset: 3px; }
.staff-page .sd-panel { width: 100%; overflow: hidden; }
.staff-page .sd-panel-head { padding: 22px 24px 18px; display: flex; align-items: flex-start; justify-content: space-between; flex-wrap: wrap; gap: 12px; }
.staff-page .sd-panel-head h3 { font-size: 1.3rem; margin-bottom: 5px; }
.staff-page .sd-count { font-size: .78rem; color: #2f4a3a; background: #e3ebe1; padding: 6px 10px; border-radius: 6px; white-space: nowrap; }
.staff-page .sd-scroll { width: 100%; overflow-x: auto; }
.staff-page .sd-table { width: 100%; min-width: 960px; border-collapse: collapse; text-align: left; font-size: .84rem; }
.staff-page .sd-table th { background: #e8eee7; color: #2f4a3a; font-weight: 600; padding: 12px 16px; white-space: nowrap; }
.staff-page .sd-table td { padding: 15px 16px; border-bottom: 1px solid #eeeee8; vertical-align: middle; }
.staff-page .sd-table tr:last-child td { border-bottom: 0; }
.staff-page .sd-table tbody tr:nth-child(even) { background: #fafbf8; }
.staff-page .sd-table tbody tr:hover { background: #f1f5ef; }
.staff-page .sd-line { display: block; color: #657068; font-size: .77rem; margin-top: 4px; }
.staff-page .sd-code { color: #2f4a3a; font-weight: 600; white-space: nowrap; }
.staff-page .sd-money, .staff-page .sd-date { white-space: nowrap; }
.staff-page .sd-money { font-weight: 600; }
.staff-page .sd-pill { display: inline-block; border-radius: 6px; padding: 4px 8px; font-size: .73rem; font-weight: 600; line-height: 1.45; white-space: nowrap; }
.staff-page .sd-good { color: #215c3a; background: #e5f2e8; }
.staff-page .sd-wait { color: #805013; background: #fff0d6; }
.staff-page .sd-bad { color: #913b32; background: #fbe9e5; }
.staff-page .sd-info { color: #285480; background: #e7eff8; }
.staff-page .sd-neutral { color: #555d57; background: #eef0ed; }
.staff-page .sd-empty { padding: 30px 24px; border-top: 1px solid #eeeee8; text-align: center; }
.staff-page .sd-hint { display: none; padding: 0 16px 10px; font-size: .75rem; color: #657068; }
@media (max-width: 1000px) { .staff-page .sd-hint { display: block; } }
@media (max-width: 720px) {
    .staff-page { padding: 26px 0 38px; }
    .staff-page .sd-wrap { padding: 0 16px; }
    .staff-page .sd-grid { grid-template-columns: 1fr; gap: 10px; }
    .staff-page .sd-stat { padding: 16px; gap: 4px; }
    .staff-page .sd-actions { gap: 10px; margin: 18px 0 22px; }
    .staff-page .sd-action { flex: 1 1 160px; text-align: center; }
    .staff-page .sd-panel-head { padding: 18px 16px; }
}
</style>

<section class="staff-page">
    <div class="sd-wrap">
        <div class="sd-intro">
            <h2>Dashboard Staff</h2>
            <p class="sd-muted">Ringkasan aktivitas operasional Lembah Raras Glamping.</p>
        </div>

        <div class="sd-grid">
            <div class="sd-stat">
                <h3>Check-in Hari Ini</h3>
                <div class="sd-number"><?= $checkInHariIni ?></div>
                <p class="sd-muted">Booking terkonfirmasi</p>
            </div>
            <div class="sd-stat">
                <h3>Pembatalan Menunggu</h3>
                <div class="sd-number"><?= $pembatalanMenunggu ?></div>
                <p class="sd-muted">Pengajuan perlu diproses</p>
            </div>
            <div class="sd-stat">
                <h3>Pendapatan Hari Ini</h3>
                <div class="sd-number"><?= e(rp($pendapatanHariIni)) ?></div>
                <p class="sd-muted">Pembayaran dummy berstatus lunas</p>
            </div>
        </div>

        <div class="sd-actions">
            <a class="sd-action" href="admin_units.php">Kelola Unit</a>
            <a class="sd-action sd-action-outline" href="staff_cancellations.php">Kelola Pembatalan</a>
        </div>

        <div class="sd-panel">
            <div class="sd-panel-head">
                <div>
                    <h3>Booking &amp; Pembayaran Terbaru</h3>
                    <p class="sd-muted">Maksimal 20 booking terbaru, termasuk yang belum dibayar.</p>
                </div>
                <span class="sd-count"><?= count($transaksi) ?> booking</span>
            </div>
            <?php if (!$transaksi): ?>
                <p class="sd-empty sd-muted">Belum ada booking.</p>
            <?php else: ?>
                <p class="sd-hint">Geser tabel ke samping untuk melihat seluruh kolom.</p>
                <div class="sd-scroll" tabindex="0" role="region" aria-label="Tabel booking terbaru">
                    <table class="sd-table">
                        <thead>
                            <tr>
                                <th scope="col">Booking / Pelanggan</th>
                                <th scope="col">Unit</th>
                                <th scope="col">Tanggal Menginap</th>
                                <th scope="col">Total Booking</th>
                                <th scope="col">Status Booking</th>
                                <th scope="col">Pembayaran</th>
                                <th scope="col">Pembatalan</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($transaksi as $t): ?>
                                <?php
                                $bs = $t['booking_status'];
                                $ps = $t['payment_status'] ?? '';
                                $cs = $t['cancellation_status'] ?? '';
                                ?>
                                <tr>
                                    <td>
                                        <span class="sd-code"><?= e($t['booking_code']) ?></span>
                                        <span class="sd-line"><?= e($t['guest_name']) ?></span>
                                    </td>
                                    <td><?= e($t['unit_name'] ?? '-') ?></td>
                                    <td>
                                        <span class="sd-date"><?= e($t['check_in']) ?></span>
                                        <span class="sd-line sd-date">s.d. <?= e($t['check_out']) ?></span>
                                    </td>
                                    <td class="sd-money"><?= e(rp($t['total_amount'])) ?></td>
                                    <td><span class="sd-pill <?= dashboardStatusClass($bs) ?>"><?= e($bookingLabels[$bs] ?? $bs) ?></span></td>
                                    <td>
                                        <span class="sd-pill <?= dashboardStatusClass($ps) ?>"><?= e($paymentLabels[$ps] ?? ($ps ?: 'Belum bayar')) ?></span>
                                        <?php if (!empty($t['method'])): ?><span class="sd-line"><?= e(strtoupper($t['method'])) ?></span><?php endif; ?>
                                        <?php if (!empty($t['paid_at'])): ?><span class="sd-line sd-date"><?= e($t['paid_at']) ?></span><?php endif; ?>
                                    </td>
                                    <td><span class="sd-pill <?= dashboardStatusClass($cs) ?>"><?= e($cancellationLabels[$cs] ?? ($cs ?: '-')) ?></span></td>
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
