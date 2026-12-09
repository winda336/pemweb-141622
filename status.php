<?php
require __DIR__ . '/config.php';
require __DIR__ . '/availability.php';

cekKoneksi();

$kode = strtoupper(trim($_POST['kode'] ?? $_GET['kode'] ?? ''));
$kontak = trim($_POST['kontak'] ?? '');
$alasan = trim($_POST['alasan'] ?? '');

$sudahCari = $_SERVER['REQUEST_METHOD'] === 'POST';
$b = null;
$bayar = null;
$batal = null;
$errors = [];
$pesan = '';

if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

if ($sudahCari && $kode !== '' && $kontak !== '') {
    $telBersih = preg_replace('/[\s\-]/', '', $kontak);

    $s = $pdo->prepare(
        "SELECT b.*, u.name AS unit_name
         FROM bookings b
         JOIN units u ON u.id = b.unit_id
         WHERE b.booking_code = ?
           AND (
               LOWER(b.contact_email) = LOWER(?)
               OR REPLACE(REPLACE(b.contact_phone, ' ', ''), '-', '') = ?
           )"
    );

    $s->execute([$kode, $kontak, $telBersih]);
    $b = $s->fetch(PDO::FETCH_ASSOC) ?: null;

    if ($b) {
        $p = $pdo->prepare(
            "SELECT status, reference, paid_at
             FROM payments
             WHERE booking_id = ?
             ORDER BY id DESC
             LIMIT 1"
        );
        $p->execute([$b['id']]);
        $bayar = $p->fetch(PDO::FETCH_ASSOC) ?: null;

        $c = $pdo->prepare(
            "SELECT status, reason
             FROM cancellations
             WHERE booking_id = ?
             LIMIT 1"
        );
        $c->execute([$b['id']]);
        $batal = $c->fetch(PDO::FETCH_ASSOC) ?: null;

        // Proses pengajuan pembatalan
        if (($_POST['aksi'] ?? '') === 'ajukan_pembatalan') {
            $token = $_POST['csrf_token'] ?? '';

            if (!hash_equals($_SESSION['csrf_token'], $token)) {
                $errors[] = 'Permintaan tidak valid. Silakan muat ulang halaman.';
            }

            if (strlen($alasan) < 5) {
                $errors[] = 'Alasan pembatalan minimal 5 karakter.';
            }

            if (strlen($alasan) > 1000) {
                $errors[] = 'Alasan pembatalan maksimal 1000 karakter.';
            }

            if (!in_array($b['status'], ['pending', 'confirmed'], true)) {
                $errors[] = 'Booking ini tidak dapat diajukan pembatalan.';
            }

            if ($b['check_in'] < date('Y-m-d')) {
                $errors[] = 'Booking yang tanggal check-in-nya sudah lewat tidak dapat dibatalkan.';
            }

            if ($batal) {
                $errors[] = 'Pengajuan pembatalan untuk booking ini sudah pernah dibuat.';
            }

            if (!$errors) {
                try {
                    if (empty($b['user_id'])) {
                        throw new Exception('Akun pemesan tidak ditemukan.');
                    }

                    $insert = $pdo->prepare(
                        "INSERT INTO cancellations
                         (booking_id, requested_by, reason, status, requested_at)
                         VALUES (?, ?, ?, 'pending', NOW())"
                    );

                    $insert->execute([
                        $b['id'],
                        $b['user_id'],
                        $alasan
                    ]);

                    $pesan = 'Pengajuan pembatalan berhasil dikirim. Silakan tunggu proses dari staff.';

                    $c = $pdo->prepare(
                        "SELECT status, reason
                         FROM cancellations
                         WHERE booking_id = ?
                         LIMIT 1"
                    );
                    $c->execute([$b['id']]);
                    $batal = $c->fetch(PDO::FETCH_ASSOC) ?: null;

                } catch (Throwable $ex) {
                    $errors[] = 'Pengajuan pembatalan gagal disimpan. Silakan coba lagi.';
                }
            }
        }
    }
}

include __DIR__ . '/header.php';
gayaBooking();
?>

<div class="bk-wrap">
    <h2>Cek Status Booking</h2>

    <form method="post" action="status.php">
        <input type="hidden" name="csrf_token" value="<?= e($_SESSION['csrf_token']) ?>">

        <label for="kode">Kode booking</label>
        <input type="text" name="kode" id="kode" maxlength="30" placeholder="GLM-20261202-A7K2" value="<?= e($kode) ?>"
            required>

        <label for="kontak">Email atau nomor telepon saat booking</label>
        <input type="text" name="kontak" id="kontak" maxlength="150" value="<?= e($kontak) ?>" required>

        <p style="margin-top:24px"><button type="submit" class="btn">Cek status</button></p>
    </form>

    <?php if ($sudahCari && !$b): ?>
        <div class="bk-err">
            Data tidak ditemukan. Periksa kembali kode booking dan email atau telepon kamu.
        </div>
    <?php endif; ?>

    <?php if ($pesan): ?>
        <div class="bk-ok">
            <?= e($pesan) ?>
        </div>
    <?php endif; ?>

    <?php foreach ($errors as $er): ?>
        <div class="bk-err"><?= e($er) ?></div>
    <?php endforeach; ?>

    <?php if ($b): ?>
        <h3>Booking <?= e($b['booking_code']) ?></h3>

        <table class="bk-tabel">
            <tr>
                <td>Status</td>
                <td><strong><?= e(labelStatus($b['status'])) ?></strong></td>
            </tr>
            <tr>
                <td>Atas nama</td>
                <td><?= e($b['guest_name']) ?></td>
            </tr>
            <tr>
                <td>Unit</td>
                <td><?= e($b['unit_name']) ?> x <?= (int) $b['qty_units'] ?></td>
            </tr>
            <tr>
                <td>Check-in</td>
                <td><?= e($b['check_in']) ?></td>
            </tr>
            <tr>
                <td>Check-out</td>
                <td><?= e($b['check_out']) ?> (<?= (int) $b['nights'] ?> malam)</td>
            </tr>
            <tr>
                <td>Asuransi</td>
                <td><?= $b['has_insurance'] ? 'Ya' : 'Tidak' ?></td>
            </tr>
            <tr>
                <td>Total</td>
                <td><?= e(rp($b['total_amount'])) ?></td>
            </tr>
            <tr>
                <td>Pembayaran</td>
                <td>
                    <?= $bayar
                        ? e($bayar['status']) . ' (' . e($bayar['reference']) . ')'
                        : 'Belum ada pembayaran' ?>
                </td>
            </tr>

            <?php if ($batal): ?>
                <tr>
                    <td>Pengajuan pembatalan</td>
                    <td><strong><?= e(ucfirst($batal['status'])) ?></strong></td>
                </tr>
                <tr>
                    <td>Alasan pembatalan</td>
                    <td><?= e($batal['reason']) ?></td>
                </tr>
            <?php endif; ?>
        </table>

        <?php if ($b['status'] === 'pending'): ?>
            <p>
                <a class="btn" href="bayar.php?kode=<?= urlencode($b['booking_code']) ?>">
                    Lanjut bayar
                </a>
            </p>
        <?php endif; ?>

        <?php if ($b['status'] === 'confirmed' || $b['status'] === 'completed'): ?>
            <div style="margin:16px 0 28px">
                <form method="post" action="kartu.php" style="display:inline">
                    <input type="hidden" name="kode" value="<?= e($b['booking_code']) ?>">
                    <input type="hidden" name="kontak" value="<?= e($kontak) ?>">
                    <button type="submit" class="btn">Kartu check-in</button>
                </form>
            </div>
        <?php endif; ?>

        <?php if (
            in_array($b['status'], ['pending', 'confirmed'], true)
            && !$batal
            && $b['check_in'] >= date('Y-m-d')
        ): ?>
            <hr style="margin:28px 0">

            <h3>Ajukan Pembatalan</h3>
            <p>Jika ingin membatalkan booking, silakan isi alasan pembatalan berikut.</p>

            <form method="post" action="status.php">
                <input type="hidden" name="kode" value="<?= e($b['booking_code']) ?>">

                <input type="hidden" name="kontak" value="<?= e($kontak) ?>">

                <input type="hidden" name="csrf_token" value="<?= e($_SESSION['csrf_token']) ?>">

                <input type="hidden" name="aksi" value="ajukan_pembatalan">

                <label for="alasan">Alasan pembatalan</label>
                <textarea name="alasan" id="alasan" rows="4" maxlength="1000" placeholder="Tuliskan alasan pembatalan..."
                    required><?= e($alasan) ?></textarea>

                <p style="margin-top:16px">
                    <button type="submit" class="btn"
                        onclick="return confirm('Yakin ingin mengajukan pembatalan booking ini?')">
                        Ajukan Pembatalan
                    </button>
                </p>
            </form>

        <?php elseif ($batal): ?>
            <p>Pengajuan pembatalan sudah tercatat. Status saat ini:
                <strong><?= e(ucfirst($batal['status'])) ?></strong>.
            </p>
        <?php endif; ?>

    <?php endif; ?>
</div>
<?php include __DIR__ . '/footer.php'; ?>