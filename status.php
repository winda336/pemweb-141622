<?php
require __DIR__ . '/config.php';
require __DIR__ . '/availability.php';
cekKoneksi();

$kode   = trim($_POST['kode'] ?? ($_GET['kode'] ?? ''));
$kontak = trim($_POST['kontak'] ?? '');
$sudahCari = $_SERVER['REQUEST_METHOD'] === 'POST';
$b = null;
$bayar = null;
$batal = null;

if ($sudahCari && $kode !== '' && $kontak !== '') {
    $telBersih = preg_replace('/[\s\-]/', '', $kontak);
    $s = $pdo->prepare(
        "SELECT b.*, u.name AS unit_name
         FROM bookings b JOIN units u ON u.id = b.unit_id
         WHERE b.booking_code = ?
           AND (LOWER(b.contact_email) = LOWER(?)
                OR REPLACE(REPLACE(b.contact_phone, ' ', ''), '-', '') = ?)"
    );
    $s->execute([strtoupper($kode), $kontak, $telBersih]);
    $b = $s->fetch(PDO::FETCH_ASSOC) ?: null;

    if ($b) {
        $p = $pdo->prepare("SELECT status, reference, paid_at FROM payments WHERE booking_id = ? ORDER BY id DESC LIMIT 1");
        $p->execute([$b['id']]);
        $bayar = $p->fetch(PDO::FETCH_ASSOC) ?: null;

        // Status pembatalan (tabel cancellations); dilewati kalau belum tersedia
        try {
            $c = $pdo->prepare("SELECT status FROM cancellations WHERE booking_id = ? LIMIT 1");
            $c->execute([$b['id']]);
            $batal = $c->fetch(PDO::FETCH_ASSOC) ?: null;
        } catch (Throwable $ex) {
            $batal = null;
        }
    }
}

include __DIR__ . '/header.php';
gayaBooking();
?>
<div class="bk-wrap">
    <h2>Cek Status Booking</h2>

    <form method="post" action="status.php">
        <label for="kode">Kode booking</label>
        <input type="text" name="kode" id="kode" maxlength="20" placeholder="GLM-20261202-A7K2"
               value="<?= e($kode) ?>" required>

        <label for="kontak">Email atau nomor telepon saat booking</label>
        <input type="text" name="kontak" id="kontak" maxlength="150" value="<?= e($kontak) ?>" required>

        <p style="margin-top:24px"><button type="submit" class="btn tombol">Cek status</button></p>
    </form>

    <?php if ($sudahCari && !$b): ?>
        <!-- Pesan umum agar tidak membocorkan bagian mana yang salah -->
        <div class="bk-err">Data tidak ditemukan. Periksa kembali kode booking dan email atau telepon kamu.</div>
    <?php endif; ?>

    <?php if ($b): ?>
        <h3>Booking <?= e($b['booking_code']) ?></h3>
        <table class="bk-tabel">
            <tr><td>Status</td><td><strong><?= e(labelStatus($b['status'])) ?></strong></td></tr>
            <tr><td>Atas nama</td><td><?= e($b['guest_name']) ?></td></tr>
            <tr><td>Unit</td><td><?= e($b['unit_name']) ?> x <?= (int)$b['qty_units'] ?></td></tr>
            <tr><td>Check-in</td><td><?= e($b['check_in']) ?></td></tr>
            <tr><td>Check-out</td><td><?= e($b['check_out']) ?> (<?= (int)$b['nights'] ?> malam)</td></tr>
            <tr><td>Asuransi</td><td><?= $b['has_insurance'] ? 'Ya' : 'Tidak' ?></td></tr>
            <tr><td>Total</td><td><?= e(rp($b['total_amount'])) ?></td></tr>
            <tr><td>Pembayaran</td><td><?= $bayar ? e($bayar['status']) . ' (' . e($bayar['reference']) . ')' : 'Belum ada pembayaran' ?></td></tr>
            <?php if ($batal): ?>
                <tr><td>Pengajuan pembatalan</td><td><?= e($batal['status']) ?></td></tr>
            <?php endif; ?>
        </table>

        <?php if ($b['status'] === 'pending'): ?>
            <p><a class="tombol" href="bayar.php?kode=<?= urlencode($b['booking_code']) ?>">Lanjut bayar</a></p>
        <?php endif; ?>
    <?php endif; ?>
</div>
<?php include __DIR__ . '/footer.php'; ?>