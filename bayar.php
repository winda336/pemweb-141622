
<?php
require __DIR__ . '/config.php';
require __DIR__ . '/availability.php';

cekKoneksi();

$kode = strtoupper(trim($_GET['kode'] ?? ($_POST['kode'] ?? '')));
$b = null;
$errors = [];

// Membuat CSRF token
if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

// Validasi format kode booking
if ($kode !== '' && preg_match('/^[A-Z0-9-]{1,30}$/', $kode)) {
    $b = ambilBooking($pdo, $kode);
}

// Booking sudah dibayar
if ($b && $b['status'] === 'confirmed') {
    header('Location: sukses.php?kode=' . urlencode($b['booking_code']));
    exit;
}

// Proses pembayaran
if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    if (!$b) {
        $errors[] = 'Booking tidak ditemukan.';
    } elseif ($b['status'] !== 'pending') {
        $errors[] = 'Booking sudah tidak dapat dibayar.';
    } else {
        $token = $_POST['csrf_token'] ?? '';

        if (!hash_equals($_SESSION['csrf_token'], $token)) {
            $errors[] = 'Permintaan tidak valid. Silakan muat ulang halaman.';
        }

        $metodeBoleh = ['dummy_transfer', 'dummy_qris'];
        $metode = $_POST['metode'] ?? '';

        if (!in_array($metode, $metodeBoleh, true)) {
            $errors[] = 'Pilih metode pembayaran yang tersedia.';
        }

        if (!$errors) {
            try {
                $pdo->beginTransaction();

                // Kunci booking dan periksa status terbaru
                $s = $pdo->prepare(
                    "SELECT id, total_amount, status
                     FROM bookings
                     WHERE id = ?
                     FOR UPDATE"
                );
                $s->execute([$b['id']]);
                $now = $s->fetch();

                if (!$now || $now['status'] !== 'pending') {
                    throw new Exception('Booking sudah tidak dapat dibayar.');
                }

                // Simpan pembayaran dummy
                $ref = 'REF' . date('ymdHis') . random_int(10, 99);

                $s = $pdo->prepare(
                    "INSERT INTO payments
                     (booking_id, amount, method, status, reference, paid_at)
                     VALUES (?, ?, ?, 'paid', ?, NOW())"
                );

                $s->execute([
                    $now['id'],
                    $now['total_amount'],
                    $metode,
                    $ref
                ]);

                // Ubah status booking
                $s = $pdo->prepare(
                    "UPDATE bookings
                     SET status = 'confirmed'
                     WHERE id = ? AND status = 'pending'"
                );

                $s->execute([$now['id']]);

                if ($s->rowCount() !== 1) {
                    throw new Exception('Status booking gagal diperbarui.');
                }

                $pdo->commit();

                header(
                    'Location: sukses.php?kode=' .
                    urlencode($b['booking_code'])
                );
                exit;

            } catch (Throwable $ex) {
                if ($pdo->inTransaction()) {
                    $pdo->rollBack();
                }

                $errors[] = 'Pembayaran gagal diproses. Silakan coba lagi.';
            }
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

        <div class="bk-err">
            Booking <?= e($b['booking_code']) ?> berstatus
            <strong><?= e(labelStatus($b['status'])) ?></strong>
            dan tidak bisa dibayar.
        </div>
        <p><a href="status.php">Cek status booking</a></p>

    <?php else: ?>

        <?php foreach ($errors as $er): ?>
            <div class="bk-err"><?= e($er) ?></div>
        <?php endforeach; ?>

        <table class="bk-tabel">
            <tr>
                <td>Kode booking</td>
                <td><strong><?= e($b['booking_code']) ?></strong></td>
            </tr>
            <tr>
                <td>Unit</td>
                <td><?= e($b['unit_name']) ?> x <?= (int)$b['qty_units'] ?></td>
            </tr>
            <tr>
                <td>Check-in</td>
                <td><?= e($b['check_in']) ?></td>
            </tr>
            <tr>
                <td>Check-out</td>
                <td>
                    <?= e($b['check_out']) ?>
                    (<?= (int)$b['nights'] ?> malam)
                </td>
            </tr>
            <tr>
                <td>Atas nama</td>
                <td><?= e($b['guest_name']) ?></td>
            </tr>
            <tr>
                <td>Asuransi</td>
                <td>
                    <?= $b['has_insurance']
                        ? 'Ya (' . e(rp($b['insurance_fee'])) . ')'
                        : 'Tidak' ?>
                </td>
            </tr>
            <tr>
                <td>Total bayar</td>
                <td><strong><?= e(rp($b['total_amount'])) ?></strong></td>
            </tr>
        </table>

        <form method="post" action="bayar.php?kode=<?= urlencode($b['booking_code']) ?>">
            <input type="hidden" name="kode"
                   value="<?= e($b['booking_code']) ?>">

            <input type="hidden" name="csrf_token"
                   value="<?= e($_SESSION['csrf_token']) ?>">

            <label for="metode">Metode pembayaran (dummy)</label>

            <select name="metode" id="metode" required>
                <option value="dummy_transfer">Transfer (dummy)</option>
                <option value="dummy_qris">QRIS (dummy)</option>
            </select>

            <p style="color:#555">
                Ini pembayaran simulasi. Tidak ada uang yang dipotong.
            </p>

            <button type="submit">Bayar (dummy)</button>
        </form>

    <?php endif; ?>
</div>

<?php include __DIR__ . '/footer.php'; ?>
