<?php
require __DIR__ . '/config.php';
require __DIR__ . '/availability.php';
cekKoneksi();

$kode = strtoupper(trim($_GET['kode'] ?? ''));
$b = $kode !== '' ? ambilBooking($pdo, $kode) : null;

$bayar = null;
if ($b) {
    $s = $pdo->prepare("SELECT method, status, reference, paid_at FROM payments WHERE booking_id = ? ORDER BY id DESC LIMIT 1");
    $s->execute([$b['id']]);
    $bayar = $s->fetch(PDO::FETCH_ASSOC) ?: null;
}

include __DIR__ . '/header.php';
gayaBooking();
?>
<div class="bk-wrap">
    <?php if (!$b): ?>
        <h2>Booking tidak ditemukan</h2>
        <p><a href="booking.php">Buat booking baru</a></p>

    <?php elseif ($b['status'] === 'pending'): ?>
        <h2>Pembayaran belum selesai</h2>
        <div class="bk-err">Booking <?= e($b['booking_code']) ?> masih menunggu pembayaran.</div>
        <p><a class="tombol" href="bayar.php?kode=<?= urlencode($b['booking_code']) ?>">Lanjut bayar</a></p>

    <?php else: ?>
        <h2>Booking berhasil</h2>
        <div class="bk-ok">Terima kasih, <?= e($b['guest_name']) ?>. Pembayaran sudah kami terima.</div>

        <div>Kode booking kamu:</div>
        <div class="bk-kode" id="kode-booking"><?= e($b['booking_code']) ?></div>
        <p><button type="button" class="tombol" id="btn-salin">Salin kode</button></p>
        <p><strong>Simpan kode ini</strong> untuk cek status booking (bersama email atau nomor telepon yang kamu isi). Kode
            juga tersimpan di <a href="profil.php">halaman Profil</a>.</p>

        <table class="bk-tabel">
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
                <td>Status</td>
                <td><?= e(labelStatus($b['status'])) ?></td>
            </tr>
            <?php if ($bayar): ?>
                <tr>
                    <td>Referensi bayar</td>
                    <td><?= e($bayar['reference']) ?></td>
                </tr>
            <?php endif; ?>
        </table>

        <p>
            <a class="tombol" href="status.php">Cek status booking</a>
            <a class="tombol" href="profil.php">Lihat di profil</a>
            <a class="tombol" href="index.php">Kembali ke beranda</a>
        </p>

        <script>
            document.getElementById('btn-salin').addEventListener('click', function () {
                var btn = this, teks = document.getElementById('kode-booking').textContent.trim();
                var x = document.createElement('textarea');
                x.value = teks; document.body.appendChild(x); x.select();
                document.execCommand('copy'); document.body.removeChild(x);
                btn.textContent = 'Tersalin ✓';
            });
        </script>
    <?php endif; ?>
</div>
<?php include __DIR__ . '/footer.php'; ?>