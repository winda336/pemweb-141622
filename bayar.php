<?php
require __DIR__ . '/config.php';
require __DIR__ . '/availability.php';
cekKoneksi();

$kode = strtoupper(trim($_GET['kode'] ?? ($_POST['kode'] ?? '')));
$b = $kode !== '' ? ambilBooking($pdo, $kode) : null;
$errors = [];

// Booking sudah dibayar: langsung ke halaman sukses
if ($b && $b['status'] === 'confirmed') {
    header('Location: sukses.php?kode=' . urlencode($b['booking_code']));
    exit;
}

if ($b && $b['status'] === 'pending' && $_SERVER['REQUEST_METHOD'] === 'POST') {
    $metodeBoleh = ['dummy_transfer', 'dummy_qris'];
    $metode = $_POST['metode'] ?? '';
    if (!in_array($metode, $metodeBoleh, true)) {
        $errors[] = 'Pilih metode pembayaran.';
    } else {
        try {
            $pdo->beginTransaction();

            // Kunci baris booking dan cek ulang statusnya (mencegah bayar dua kali)
            $s = $pdo->prepare("SELECT id, total_amount, status FROM bookings WHERE id = ? FOR UPDATE");
            $s->execute([$b['id']]);
            $now = $s->fetch(PDO::FETCH_ASSOC);

            if (!$now || $now['status'] !== 'pending') {
                $pdo->rollBack();
                $errors[] = 'Booking ini tidak bisa dibayar (status sudah berubah).';
            } else {
                $ref = 'REF' . date('ymdHis') . random_int(10, 99);
                $pdo->prepare(
                    "INSERT INTO payments (booking_id, amount, method, status, reference, paid_at)
                     VALUES (?, ?, ?, 'paid', ?, NOW())"
                )->execute([$now['id'], $now['total_amount'], $metode, $ref]);

                $pdo->prepare("UPDATE bookings SET status = 'confirmed' WHERE id = ?")
                    ->execute([$now['id']]);

                $pdo->commit();
                header('Location: sukses.php?kode=' . urlencode($b['booking_code']));
                exit;
            }
        } catch (Throwable $ex) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            $errors[] = 'Pembayaran gagal diproses. Coba lagi. (' . $ex->getMessage() . ')';
        }
    }
}

include __DIR__ . '/header.php';
gayaBooking();
?>
<div class="bk-wrap">
    <h2>Pembayaran</h2>

    <?php if (!$b): ?>
        <div class="bk-err">Booking tidak ditemukan.</div>
        <p><a href="booking.php">Buat booking baru</a></p>

    <?php elseif ($b['status'] !== 'pending'): ?>
        <div class="bk-err">Booking <?= e($b['booking_code']) ?> berstatus
            <strong><?= e(labelStatus($b['status'])) ?></strong> dan tidak bisa dibayar.</div>
        <p><a href="status.php">Cek status booking</a></p>

    <?php else: ?>
        <?php foreach ($errors as $er): ?>
            <div class="bk-err"><?= e($er) ?></div>
        <?php endforeach; ?>

        <table class="bk-tabel">
            <tr><td>Kode booking</td><td><strong><?= e($b['booking_code']) ?></strong></td></tr>
            <tr><td>Unit</td><td><?= e($b['unit_name']) ?> x <?= (int)$b['qty_units'] ?></td></tr>
            <tr><td>Check-in</td><td><?= e($b['check_in']) ?></td></tr>
            <tr><td>Check-out</td><td><?= e($b['check_out']) ?> (<?= (int)$b['nights'] ?> malam)</td></tr>
            <tr><td>Atas nama</td><td><?= e($b['guest_name']) ?></td></tr>
            <tr><td>Asuransi</td><td><?= $b['has_insurance'] ? 'Ya (' . e(rp($b['insurance_fee'])) . ')' : 'Tidak' ?></td></tr>
            <tr><td>Total bayar</td><td><strong><?= e(rp($b['total_amount'])) ?></strong></td></tr>
        </table>

        <form method="post" action="bayar.php">
            <input type="hidden" name="kode" value="<?= e($b['booking_code']) ?>">
            <label for="metode">Metode pembayaran (dummy)</label>
            <select name="metode" id="metode" required>
                <option value="dummy_transfer">Transfer (dummy)</option>
                <option value="dummy_qris">QRIS (dummy)</option>
            </select>
            <p style="color:#555">Ini pembayaran simulasi. Tidak ada uang yang dipotong.</p>
            <button type="submit">Bayar (dummy)</button>
        </form>
    <?php endif; ?>
</div>
<?php include __DIR__ . '/footer.php'; ?>
