<?php
require_once __DIR__ . '/config.php';
need(['staff', 'admin']);
header('Cache-Control: private, no-store');
$title = 'Verifikasi Reservasi';
$today = (new DateTimeImmutable('now', new DateTimeZone('Asia/Jakarta')))->format('Y-m-d');
if (empty($_SESSION['lr_scan_csrf'])) {
    $_SESSION['lr_scan_csrf'] = bin2hex(random_bytes(32));
}
$code = '';
$error = '';
$booking = null;
$notice = '';
$tone = 'warn';
$labels = ['pending'=>'Menunggu pembayaran','confirmed'=>'Terkonfirmasi','completed'=>'Selesai','cancelled'=>'Dibatalkan'];
$payLabels = ['pending'=>'Menunggu pembayaran','paid'=>'Lunas','failed'=>'Gagal','refunded'=>'Dikembalikan','partially_refunded'=>'Dikembalikan sebagian'];
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $code = is_string($_POST['kode'] ?? null) ? strtoupper(trim($_POST['kode'])) : '';
    $token = $_POST['csrf'] ?? '';
    if (!is_string($token) || !hash_equals($_SESSION['lr_scan_csrf'], $token)) {
        $error = 'Permintaan tidak valid. Muat ulang halaman.';
    } elseif (!preg_match('/\A[A-Z0-9-]{1,30}\z/D', $code)) {
        $error = 'Kode booking tidak valid. Masukkan kode yang tercetak pada kartu.';
    } else {
        try {
            $s = $pdo->prepare("SELECT b.booking_code, b.guest_name, b.check_in, b.check_out,
                b.qty_units, b.nights, b.status, b.total_amount, u.name AS unit_name,
                (SELECT p.status FROM payments p WHERE p.booking_id=b.id ORDER BY p.id DESC LIMIT 1) AS payment_status
                FROM bookings b LEFT JOIN units u ON u.id=b.unit_id WHERE b.booking_code=? LIMIT 1");
            $s->execute([$code]);
            $booking = $s->fetch(PDO::FETCH_ASSOC) ?: null;
            if (!$booking) {
                $error = 'Reservasi tidak ditemukan. Periksa kode atau pindai ulang kartu.';
            } elseif ($booking['status'] === 'cancelled') {
                $notice = 'Reservasi dibatalkan. Jangan gunakan kartu ini untuk check-in.'; $tone = 'bad';
            } elseif ($booking['status'] === 'completed') {
                $notice = 'Reservasi sudah selesai. Kartu ini bukan izin check-in baru.';
            } elseif ($booking['status'] !== 'confirmed' || $booking['payment_status'] !== 'paid') {
                $notice = 'Reservasi belum memenuhi syarat check-in. Periksa status booking dan pembayaran.'; $tone = 'bad';
            } elseif ($today < $booking['check_in']) {
                $notice = 'Reservasi terkonfirmasi dan lunas, tetapi belum memasuki tanggal check-in.';
            } elseif ($today >= $booking['check_out']) {
                $notice = 'Reservasi terkonfirmasi dan lunas, tetapi tanggal check-in sudah lewat dan telah mencapai atau melewati tanggal check-out.';
            } elseif ($today === $booking['check_in']) {
                $notice = 'Reservasi terkonfirmasi, lunas, dan sesuai tanggal check-in. Cocokkan identitas tamu sebelum serah terima.'; $tone = 'good';
            } else {
                $notice = 'Reservasi terkonfirmasi dan lunas. Saat ini berada dalam periode menginap; periksa apakah tamu sudah check-in.'; $tone = 'good';
            }
        } catch (Throwable $ex) {
            error_log('Reservation verification query failed: ' . get_class($ex));
            $error = 'Data reservasi belum dapat dimuat. Silakan coba kembali.';
        }
    }
}
include __DIR__ . '/header.php';
?>
<style>
.lr-scan{width:min(1080px,calc(100% - 32px));box-sizing:border-box;margin:32px auto 48px;color:#2f4a3a}
.lr-scan *{box-sizing:border-box}.lr-scan .scan-heading{display:flex;justify-content:space-between;align-items:center;gap:16px;flex-wrap:wrap;margin-bottom:22px}
.lr-scan h2,.lr-scan h3{margin:0 0 8px}.lr-scan p{margin:8px 0 14px}.lr-scan .muted{color:#626c62;font-size:.9rem}
.lr-scan .scan-grid{display:grid;grid-template-columns:minmax(0,1fr) minmax(0,1fr);gap:20px;align-items:start}
.lr-scan .scan-card{background:#fffdfa;border:1px solid #e0e5db;border-radius:16px;padding:24px;box-shadow:0 6px 22px rgba(47,74,58,.07);min-width:0}
.lr-scan .scan-btn{display:inline-flex;align-items:center;justify-content:center;min-height:42px;padding:10px 18px;border:1px solid #2f4a3a;background:#2f4a3a;color:white;border-radius:9px;text-decoration:none;cursor:pointer;font:inherit;font-weight:600;margin:0}
.lr-scan [hidden]{display:none!important}.lr-scan .scan-outline{background:transparent;color:#2f4a3a}.lr-scan .scan-btn:focus-visible{outline:2px solid #c5663f;outline-offset:3px}
.lr-scan .scan-input{width:100%;border:1px solid #cdd5c9;border-radius:9px;padding:12px;margin:8px 0 12px;background:white;color:#23382c;font:inherit;display:block}
.lr-scan .scan-note{padding:13px 15px;border-radius:9px;border:1px solid #e1cf9e;background:#fff4d9;color:#6b4914;margin:14px 0;overflow-wrap:anywhere}
.lr-scan .scan-note.good{background:#e7f2e7;color:#245c36;border-color:#b8d8bf}.lr-scan .scan-note.bad{background:#fce8e5;color:#832a27;border-color:#ebbbb4}
.lr-scan .scan-detail{margin:14px 0 0}.lr-scan .scan-detail div{display:grid;grid-template-columns:1fr 1.3fr;gap:12px;border-bottom:1px solid #e4e7df;padding:10px 0}.lr-scan .scan-detail dt{color:#626c62}.lr-scan .scan-detail dd{margin:0;font-weight:600;overflow-wrap:anywhere}
.lr-scan #lr-reader{width:100%;min-width:0;border-radius:10px;overflow:hidden;margin:12px 0}.lr-scan #lr-reader video,.lr-scan #lr-reader canvas{max-width:100%}.lr-scan #lr-reader button{font-size:.85rem;padding:8px 12px;margin:5px;max-width:100%;white-space:normal}.lr-scan #lr-reader input{max-width:100%}
.lr-scan .scan-actions{display:flex;gap:10px;flex-wrap:wrap;margin:12px 0}.lr-scan .scan-separator{border:0;border-top:1px solid #e0e5db;margin:22px 0}
@media(max-width:760px){.lr-scan .scan-grid{grid-template-columns:1fr}.lr-scan .scan-card{padding:18px}.lr-scan{margin-top:22px}}
</style>
<section class="lr-scan">
    <div class="scan-heading">
        <div><h2>Verifikasi Reservasi</h2><p class="muted">Pindai kartu check-in tamu atau masukkan kode booking secara manual.</p></div>
        <a class="scan-btn scan-outline" href="staff_reservations.php">&larr; Jadwal Reservasi</a>
    </div>
    <div class="scan-grid">
        <div class="scan-card">
            <h3>Scan QR Code</h3>
            <p class="muted">Gunakan kamera atau pilih foto QR. Pemindaian tidak mengubah status booking.</p>
            <div class="scan-actions">
                <button type="button" class="scan-btn" id="lr-start">Buka pemindai</button>
                <button type="button" class="scan-btn scan-outline" id="lr-stop" hidden>Hentikan pemindai</button>
            </div>
            <div id="lr-reader"></div>
            <p id="lr-scan-message" class="muted" role="status"></p>
            <hr class="scan-separator">
            <h3>Masukkan kode manual</h3>
            <form method="post" action="staff_scan.php" id="lr-scan-form">
                <input type="hidden" name="csrf" value="<?= e($_SESSION['lr_scan_csrf']) ?>">
                <label for="lr-kode">Kode booking</label>
                <input class="scan-input" id="lr-kode" name="kode" maxlength="30" value="<?= e($code) ?>" placeholder="GLM-20261209-986D" autocomplete="off" required>
                <button type="submit" class="scan-btn">Verifikasi booking</button>
            </form>
        </div>
        <div class="scan-card" id="lr-result">
            <h3>Hasil Verifikasi</h3>
            <?php if ($error !== ''): ?>
                <div class="scan-note bad" role="alert"><?= e($error) ?></div>
            <?php elseif ($booking): ?>
                <div class="scan-note <?= e($tone) ?>" role="status"><?= e($notice) ?></div>
                <dl class="scan-detail">
                    <?php foreach ([
                        'Kode booking'=>$booking['booking_code'], 'Nama tamu'=>$booking['guest_name'],
                        'Unit'=>($booking['unit_name'] ?? 'Unit tidak tersedia') . ' × ' . (int)$booking['qty_units'],
                        'Check-in'=>$booking['check_in'], 'Check-out'=>$booking['check_out'],
                        'Durasi'=>(int)$booking['nights'] . ' malam',
                        'Total booking'=>rp($booking['total_amount']),
                        'Status booking'=>$labels[$booking['status']] ?? $booking['status'],
                        'Pembayaran'=>$payLabels[$booking['payment_status'] ?? ''] ?? ($booking['payment_status'] ?? 'Belum ada pembayaran')
                    ] as $label=>$value): ?>
                        <div><dt><?= e($label) ?></dt><dd><?= e($value) ?></dd></div>
                    <?php endforeach; ?>
                </dl>
                <p class="muted">QR bukan bukti identitas atau bukti bahwa tamu sudah melakukan check-in. Verifikasi identitas dan kondisi aktual secara terpisah.</p>
            <?php else: ?>
                <p class="muted">Data tamu, unit, jadwal dan status pembayaran akan ditampilkan di sini setelah verifikasi.</p>
            <?php endif; ?>
        </div>
    </div>
</section>
<script src="js/html5-qrcode.min.js"></script>
<script>
(function(){
    const start = document.getElementById('lr-start');
    const stop = document.getElementById('lr-stop');
    const message = document.getElementById('lr-scan-message');
    const input = document.getElementById('lr-kode');
    const form = document.getElementById('lr-scan-form');
    let scanner = null, handling = false;
    async function closeScanner(){
        if (!scanner) return;
        const current = scanner;
        await current.clear();
        scanner = null;
        stop.hidden = true;
        start.disabled = false;
    }
    start.addEventListener('click', function(){
        if (scanner || handling) return;
        if (typeof Html5QrcodeScanner === 'undefined') {
            message.textContent = 'Library QR belum tersedia. Gunakan input manual.';
            return;
        }
        start.disabled = true;
        stop.hidden = false;
        message.textContent = 'Pilih kamera atau gambar QR pada pemindai.';
        try {
            scanner = new Html5QrcodeScanner('lr-reader', {
                fps: 10,
                qrbox: function(w,h){ const s = Math.floor(Math.min(w,h)*0.7); return {width:s,height:s}; },
                rememberLastUsedCamera: false,
                formatsToSupport: [Html5QrcodeSupportedFormats.QR_CODE],
                supportedScanTypes: [Html5QrcodeScanType.SCAN_TYPE_CAMERA, Html5QrcodeScanType.SCAN_TYPE_FILE]
            }, false);
            scanner.render(async function(decoded){
                if (handling) return;
                const value = String(decoded).trim().toUpperCase();
                if (!/^[A-Z0-9-]{1,30}$/.test(value)) {
                    message.textContent = 'QR bukan kode booking yang didukung. Coba kartu yang benar.';
                    return;
                }
                handling = true;
                input.value = value;
                message.textContent = 'QR terbaca. Memeriksa database...';
                try { await closeScanner(); } catch (_) { /* navigasi akan melepaskan kamera */ }
                form.submit();
            }, function(){});
        } catch (_) {
            scanner = null; start.disabled = false; stop.hidden = true;
            message.textContent = 'Pemindai gagal dibuka. Gunakan kode manual.';
        }
    });
    stop.addEventListener('click', async function(){
        try { await closeScanner(); message.textContent = 'Pemindai dihentikan.'; }
        catch (_) { message.textContent = 'Tidak dapat menghentikan pemindai. Muat ulang halaman.'; }
    });
    form.addEventListener('submit', async function(event){
        if (!scanner || handling) return;
        event.preventDefault(); handling = true;
        try { await closeScanner(); } catch (_) {}
        form.submit();
    });
})();
</script>
<?php include __DIR__ . '/footer.php'; ?>
