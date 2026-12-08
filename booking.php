<?php
require __DIR__ . '/config.php';
require __DIR__ . '/availability.php';
cekKoneksi();

// Wajib login untuk booking
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}
if (empty($_SESSION['u'])) {
    header('Location: login.php');
    exit;
}

$units = $pdo->query(
    "SELECT id, name, category, capacity, total_units, price_per_night
     FROM units WHERE is_active = 1 ORDER BY category, name"
)->fetchAll(PDO::FETCH_ASSOC);

$errors = [];
$old = [
    'unit_id'   => (int)($_GET['unit'] ?? 0),
    'check_in'  => '',
    'check_out' => '',
    'qty'       => 1,
    'nama'      => '',
    'email'     => '',
    'telepon'   => '',
    'asuransi'  => 0,
];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $old['unit_id']   = (int)($_POST['unit_id'] ?? 0);
    $old['check_in']  = trim($_POST['check_in'] ?? '');
    $old['check_out'] = trim($_POST['check_out'] ?? '');
    $old['qty']       = (int)($_POST['qty'] ?? 0);
    $old['nama']      = trim($_POST['nama'] ?? '');
    $old['email']     = trim($_POST['email'] ?? '');
    $old['telepon']   = trim($_POST['telepon'] ?? '');
    $old['asuransi']  = isset($_POST['asuransi']) ? 1 : 0;

    // 1. Validasi input
    if ($old['unit_id'] < 1) {
        $errors[] = 'Pilih unit terlebih dahulu.';
    }
    if (!tanggalValid($old['check_in']) || !tanggalValid($old['check_out'])) {
        $errors[] = 'Tanggal check-in dan check-out harus diisi dengan benar.';
    } else {
        if ($old['check_in'] < date('Y-m-d')) {
            $errors[] = 'Tanggal check-in tidak boleh di masa lalu.';
        }
        if ($old['check_out'] <= $old['check_in']) {
            $errors[] = 'Tanggal check-out harus setelah check-in.';
        }
    }
    if ($old['qty'] < 1 || $old['qty'] > 50) {
        $errors[] = 'Jumlah unit minimal 1.';
    }
    if (mb_strlen($old['nama']) < 2 || mb_strlen($old['nama']) > 100) {
        $errors[] = 'Nama wajib diisi (2 sampai 100 karakter).';
    }
    if (!filter_var($old['email'], FILTER_VALIDATE_EMAIL) || mb_strlen($old['email']) > 150) {
        $errors[] = 'Format email tidak valid.';
    }
    $telBersih = preg_replace('/[\s\-]/', '', $old['telepon']);
    if (!preg_match('/^\+?[0-9]{8,15}$/', $telBersih)) {
        $errors[] = 'Nomor telepon harus 8 sampai 15 angka.';
    }

    // 2. Simpan dalam transaksi, kunci baris unit agar stok terakhir tidak diambil dua orang
    if (!$errors) {
        try {
            $pdo->beginTransaction();

            $s = $pdo->prepare("SELECT id, price_per_night FROM units WHERE id = ? AND is_active = 1 FOR UPDATE");
            $s->execute([$old['unit_id']]);
            $unit = $s->fetch(PDO::FETCH_ASSOC);

            if (!$unit) {
                $pdo->rollBack();
                $errors[] = 'Unit tidak ditemukan.';
            } else {
                $cek = cekKetersediaan($pdo, $old['unit_id'], $old['check_in'], $old['check_out'], $old['qty']);
                if (!$cek['boleh']) {
                    $pdo->rollBack();
                    $errors[] = $cek['pesan'];
                } else {
                    // Total selalu dihitung ulang di server
                    $malam = hitungMalam($old['check_in'], $old['check_out']);
                    $hit   = hitungTotal((float)$unit['price_per_night'], $old['qty'], $malam, (bool)$old['asuransi']);
                    $kode  = buatKode($pdo);

                    $ins = $pdo->prepare(
                        "INSERT INTO bookings
                         (booking_code, user_id, unit_id, check_in, check_out, nights, qty_units,
                          guest_name, contact_email, contact_phone,
                          has_insurance, insurance_fee, total_amount, status)
                         VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?, 'pending')"
                    );
                    $ins->execute([
                        $kode,
                        (int)$_SESSION['u']['id'],
                        $old['unit_id'],
                        $old['check_in'],
                        $old['check_out'],
                        $malam,
                        $old['qty'],
                        $old['nama'],
                        strtolower($old['email']),
                        $telBersih,
                        $old['asuransi'],
                        $hit['asuransi'],
                        $hit['total'],
                    ]);
                    $pdo->commit();

                    header('Location: bayar.php?kode=' . urlencode($kode));
                    exit;
                }
            }
        } catch (Throwable $ex) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            $errors[] = 'Terjadi kesalahan saat menyimpan booking. Coba lagi. (' . $ex->getMessage() . ')';
        }
    }
}

include __DIR__ . '/header.php';
gayaBooking();
?>
<div class="bk-wrap">
    <h2>Form Booking</h2>

    <?php if ($errors): ?>
        <div class="bk-err">
            <?php foreach ($errors as $er): ?>
                <div><?= e($er) ?></div>
            <?php endforeach; ?>
        </div>
    <?php endif; ?>

    <form method="post" action="booking.php" id="form-booking" novalidate>
        <label for="unit_id">Unit</label>
        <select name="unit_id" id="unit_id" required>
            <option value="">-- Pilih unit --</option>
            <?php foreach ($units as $u): ?>
                <option value="<?= (int)$u['id'] ?>"
                        data-harga="<?= (float)$u['price_per_night'] ?>"
                        <?= $old['unit_id'] === (int)$u['id'] ? 'selected' : '' ?>>
                    <?= e($u['name']) ?> - <?= e(rp($u['price_per_night'])) ?>/malam
                </option>
            <?php endforeach; ?>
        </select>

        <label for="check_in">Check-in</label>
        <input type="date" name="check_in" id="check_in" min="<?= date('Y-m-d') ?>" value="<?= e($old['check_in']) ?>" required>

        <label for="check_out">Check-out</label>
        <input type="date" name="check_out" id="check_out" min="<?= date('Y-m-d', strtotime('+1 day')) ?>" value="<?= e($old['check_out']) ?>" required>

        <label for="qty">Jumlah unit</label>
        <input type="number" name="qty" id="qty" min="1" max="50" value="<?= (int)$old['qty'] ?>" required>

        <label for="nama">Nama</label>
        <input type="text" name="nama" id="nama" maxlength="100" value="<?= e($old['nama']) ?>" required>

        <label for="email">Email</label>
        <input type="email" name="email" id="email" maxlength="150" value="<?= e($old['email']) ?>" required>

        <label for="telepon">Telepon</label>
        <input type="tel" name="telepon" id="telepon" maxlength="20" value="<?= e($old['telepon']) ?>" required>

        <div class="cek">
            <input type="checkbox" name="asuransi" id="asuransi" value="1" <?= $old['asuransi'] ? 'checked' : '' ?>>
            <label for="asuransi">Pakai asuransi (+<?= (int)(PERSEN_ASURANSI * 100) ?>%, refund 100% jika batal lebih dari 3 hari sebelum check-in, 50% jika 3 hari atau kurang)</label>
        </div>

        <div class="bk-total">Total: <span id="total">Rp 0</span></div>
        <div id="rincian" style="color:#555"></div>

        <button type="submit">Lanjut Bayar</button>
    </form>
</div>

<script>
// Total live hanya tampilan. Server menghitung ulang saat disimpan.
(function () {
    var persen = <?= PERSEN_ASURANSI ?>;
    var f = document.getElementById('form-booking');
    var out = document.getElementById('total');
    var rinc = document.getElementById('rincian');
    function rp(n) { return 'Rp ' + Math.round(n).toString().replace(/\B(?=(\d{3})+(?!\d))/g, '.'); }
    function hitung() {
        var opt = f.unit_id.options[f.unit_id.selectedIndex];
        var harga = opt && opt.dataset.harga ? parseFloat(opt.dataset.harga) : 0;
        var qty = parseInt(f.qty.value, 10) || 0;
        var a = f.check_in.value, b = f.check_out.value;
        var malam = 0;
        if (a && b) { malam = Math.round((new Date(b) - new Date(a)) / 86400000); }
        if (malam < 1 || qty < 1 || !harga) { out.textContent = 'Rp 0'; rinc.textContent = ''; return; }
        var sub = harga * qty * malam;
        var asu = f.asuransi.checked ? Math.round(sub * persen) : 0;
        out.textContent = rp(sub + asu);
        rinc.textContent = qty + ' unit x ' + malam + ' malam x ' + rp(harga) + (asu ? ' + asuransi ' + rp(asu) : '');
    }
    ['unit_id', 'check_in', 'check_out', 'qty', 'asuransi'].forEach(function (id) {
        document.getElementById(id).addEventListener('input', hitung);
        document.getElementById(id).addEventListener('change', hitung);
    });
    hitung();
})();
</script>
<?php include __DIR__ . '/footer.php'; ?>