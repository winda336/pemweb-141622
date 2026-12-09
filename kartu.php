<?php
require __DIR__ . '/config.php';
require_once __DIR__ . '/availability.php';
cekKoneksi();

// Jam standar (asumsi tim, ubah di sini kalau berbeda)
const JAM_CHECKIN  = '14.00';
const JAM_CHECKOUT = '12.00';

// QR dummy: pola dibuat dari kode booking (bukan QR sungguhan, hanya ilustrasi)
if (!function_exists('qrDummySvg')) {
    function qrDummySvg(string $isi, int $px = 160): string {
        $n = 21;
        $bits = '';
        foreach (str_split(hash('sha256', $isi)) as $h) {
            $bits .= str_pad(base_convert($h, 16, 2), 4, '0', STR_PAD_LEFT);
        }
        $g = [];
        for ($y = 0; $y < $n; $y++) {
            for ($x = 0; $x < $n; $x++) {
                $g[$y][$x] = $bits[($y * $n + $x) % strlen($bits)] === '1';
            }
        }
        // pola penanda di tiga sudut
        foreach ([[0, 0], [$n - 7, 0], [0, $n - 7]] as $pos) {
            $ox = $pos[0];
            $oy = $pos[1];
            for ($dy = -1; $dy <= 7; $dy++) {
                for ($dx = -1; $dx <= 7; $dx++) {
                    $x = $ox + $dx;
                    $y = $oy + $dy;
                    if ($x < 0 || $y < 0 || $x >= $n || $y >= $n) {
                        continue;
                    }
                    $dalam = ($dx >= 0 && $dx <= 6 && $dy >= 0 && $dy <= 6);
                    $tepi  = ($dx == 0 || $dx == 6 || $dy == 0 || $dy == 6);
                    $inti  = ($dx >= 2 && $dx <= 4 && $dy >= 2 && $dy <= 4);
                    $g[$y][$x] = $dalam && ($tepi || $inti);
                }
            }
        }
        $svg = '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 ' . $n . ' ' . $n . '" width="' . $px . '" height="' . $px
             . '" shape-rendering="crispEdges" role="img" aria-label="QR dummy"><rect width="' . $n . '" height="' . $n . '" fill="#fff"/>';
        for ($y = 0; $y < $n; $y++) {
            for ($x = 0; $x < $n; $x++) {
                if ($g[$y][$x]) {
                    $svg .= '<rect x="' . $x . '" y="' . $y . '" width="1" height="1" fill="#000"/>';
                }
            }
        }
        return $svg . '</svg>';
    }
}

// Cari booking dari kode + email atau telepon
function cariBookingKartu(PDO $pdo, string $kode, string $kontak): ?array {
    $tel = preg_replace('/[\s\-]/', '', $kontak);
    $s = $pdo->prepare(
        "SELECT b.*, u.name AS unit_name, u.category AS unit_category
         FROM bookings b JOIN units u ON u.id = b.unit_id
         WHERE b.booking_code = ?
           AND (LOWER(b.contact_email) = LOWER(?)
                OR REPLACE(REPLACE(b.contact_phone, ' ', ''), '-', '') = ?)"
    );
    $s->execute([strtoupper(trim($kode)), trim($kontak), $tel]);
    $row = $s->fetch(PDO::FETCH_ASSOC);
    return $row ?: null;
}

$kode      = trim($_POST['kode'] ?? ($_GET['kode'] ?? ''));
$kontak    = trim($_POST['kontak'] ?? '');
$sudahCari = $_SERVER['REQUEST_METHOD'] === 'POST';
$b = ($sudahCari && $kode !== '' && $kontak !== '') ? cariBookingKartu($pdo, $kode, $kontak) : null;

$item = [
    'Kunci atau kartu akses unit',
    'Kasur, bantal, dan selimut',
    'Perlengkapan mandi dan handuk',
    'Listrik, lampu, dan stop kontak',
    'Air dan kamar mandi',
    'Pendingin atau pemanas ruangan',
    'Perabot (meja, kursi, lemari)',
    'Kebersihan unit',
];

include __DIR__ . '/header.php';
gayaBooking();
?>
<style>
.kartu{border:2px solid #2f4a3c;border-radius:14px;padding:20px;margin:16px 0;background:#fff}
.kartu-atas{display:flex;gap:20px;flex-wrap:wrap;align-items:center;justify-content:space-between}
.kartu h3{margin:0 0 6px}
.cek-tabel{width:100%;border-collapse:collapse;margin:10px 0 18px}
.cek-tabel th,.cek-tabel td{border:1px solid #bbb;padding:6px 8px;text-align:left;font-size:.95rem}
.cek-tabel th{background:#f1ece2}
.cek-kotak{display:inline-block;width:16px;height:16px;border:2px solid #333;vertical-align:middle}
.ttd{display:flex;gap:24px;margin-top:10px}
.ttd div{flex:1;border-top:1px solid #333;padding-top:6px;text-align:center;margin-top:48px;font-size:.9rem}
.catatan-kecil{font-size:.9rem;color:#555}
@media print{
    header,footer,.no-print{display:none !important}
    .bk-wrap{margin:0;max-width:100%}
    .kartu{border-color:#000;break-inside:avoid}
    .ganti-halaman{break-before:page}
}
</style>

<div class="bk-wrap">
    <h2 class="no-print">Kartu Check-in dan Serah Terima Kamar</h2>

    <?php if (!$b): ?>
        <form method="post" action="kartu.php" class="no-print">
            <label for="kode">Kode booking</label>
            <input type="text" name="kode" id="kode" maxlength="20" value="<?= e($kode) ?>" required>

            <label for="kontak">Email atau nomor telepon saat booking</label>
            <input type="text" name="kontak" id="kontak" maxlength="150" value="<?= e($kontak) ?>" required>

            <p><button type="submit" class="btn">Tampilkan kartu</button></p>
        </form>
        <?php if ($sudahCari): ?>
            <div class="bk-err no-print">Data tidak ditemukan. Periksa kembali kode booking dan email atau telepon kamu.</div>
        <?php endif; ?>

    <?php elseif (!in_array($b['status'], ['confirmed', 'completed'], true)): ?>
        <div class="bk-err">
            Kartu hanya tersedia untuk booking yang sudah dibayar. Status booking ini:
            <?= e(labelStatus($b['status'])) ?>.
        </div>
        <?php if ($b['status'] === 'pending'): ?>
            <p><a class="btn" href="bayar.php?kode=<?= urlencode($b['booking_code']) ?>">Lanjut bayar</a></p>
        <?php endif; ?>

    <?php else: ?>
        <p class="no-print">
            <button type="button" class="btn" onclick="window.print()">Cetak kartu</button>
            <a class="btn" href="status.php">Kembali</a>
        </p>

        <!-- Kartu check-in -->
        <div class="kartu">
            <div class="kartu-atas">
                <div>
                    <h3>Lembah Raras Glamping</h3>
                    <div class="catatan-kecil">Kartu check-in</div>
                    <div class="bk-kode"><?= e($b['booking_code']) ?></div>
                </div>
                <div style="text-align:center">
                    <?= qrDummySvg($b['booking_code']) ?>
                    <div class="catatan-kecil">QR dummy untuk simulasi pemindaian</div>
                </div>
            </div>

            <table class="bk-tabel">
                <tr><td>Atas nama</td><td><?= e($b['guest_name']) ?></td></tr>
                <tr><td>Unit</td><td><?= e($b['unit_name']) ?> x <?= (int)$b['qty_units'] ?> (<?= e($b['unit_category']) ?>)</td></tr>
                <tr><td>Check-in</td><td><?= e($b['check_in']) ?>, mulai pukul <?= JAM_CHECKIN ?></td></tr>
                <tr><td>Check-out</td><td><?= e($b['check_out']) ?>, paling lambat pukul <?= JAM_CHECKOUT ?></td></tr>
                <tr><td>Lama menginap</td><td><?= (int)$b['nights'] ?> malam</td></tr>
                <tr><td>Asuransi</td><td><?= $b['has_insurance'] ? 'Ya' : 'Tidak' ?></td></tr>
                <tr><td>Status</td><td><?= e(labelStatus($b['status'])) ?></td></tr>
            </table>
            <div class="catatan-kecil">Tunjukkan kartu ini kepada petugas saat tiba.</div>
        </div>

        <!-- Checklist serah terima saat check-in -->
        <div class="kartu">
            <h3>Checklist serah terima kamar (saat check-in)</h3>
            <div class="catatan-kecil">Diisi petugas bersama tamu. Catat setiap kondisi yang tidak baik atau barang yang kurang.</div>
            <table class="cek-tabel">
                <tr><th style="width:44%">Item</th><th style="width:12%">Baik</th><th>Catatan kondisi</th></tr>
                <?php foreach ($item as $it): ?>
                    <tr><td><?= e($it) ?></td><td><span class="cek-kotak"></span></td><td></td></tr>
                <?php endforeach; ?>
            </table>
            <div class="ttd">
                <div>Tamu</div>
                <div>Petugas</div>
            </div>
        </div>

        <!-- Checklist pengembalian saat check-out -->
        <div class="kartu ganti-halaman">
            <h3>Checklist pengembalian kamar (saat check-out)</h3>
            <div class="catatan-kecil">
                Dibandingkan dengan kondisi saat check-in. Kerusakan atau kehilangan dicatat di kolom catatan.
            </div>
            <table class="cek-tabel">
                <tr><th style="width:44%">Item</th><th style="width:12%">Baik</th><th>Catatan kerusakan atau kehilangan</th></tr>
                <?php foreach ($item as $it): ?>
                    <tr><td><?= e($it) ?></td><td><span class="cek-kotak"></span></td><td></td></tr>
                <?php endforeach; ?>
                <tr><td>Kunci atau kartu akses dikembalikan</td><td><span class="cek-kotak"></span></td><td></td></tr>
            </table>
            <div class="ttd">
                <div>Tamu</div>
                <div>Petugas</div>
            </div>
        </div>
    <?php endif; ?>
</div>
<?php include __DIR__ . '/footer.php'; ?>