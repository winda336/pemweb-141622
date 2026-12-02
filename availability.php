<?php
// Fungsi bagian Winda (Booking & Transaksi).
// Dipakai oleh booking.php, bayar.php, sukses.php, status.php.
// Syarat: config.php (milik Alis) harus menyediakan variabel $pdo (objek PDO).

date_default_timezone_set('Asia/Jakarta');
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

if (!defined('PERSEN_ASURANSI')) {
    define('PERSEN_ASURANSI', 0.10); // usulan 10%, putuskan bersama tim dan catat sebagai asumsi
}

if (!function_exists('e')) {
    function e($teks) {
        return htmlspecialchars((string)$teks, ENT_QUOTES, 'UTF-8');
    }
}

if (!function_exists('rp')) {
    function rp($angka): string {
        return 'Rp ' . number_format((float)$angka, 0, ',', '.');
    }
}

// Pastikan $pdo dari config.php tersedia
function cekKoneksi(): void {
    global $pdo;
    if (!isset($pdo) || !($pdo instanceof PDO)) {
        die('config.php harus menyediakan variabel $pdo (objek PDO). Cek nama variabel koneksi di config.php.');
    }
    $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
}

function tanggalValid(string $tgl): bool {
    $d = DateTime::createFromFormat('Y-m-d', $tgl);
    return $d && $d->format('Y-m-d') === $tgl;
}

function hitungMalam(string $masuk, string $keluar): int {
    return (int)(new DateTime($masuk))->diff(new DateTime($keluar))->days;
}

// Sisa unit pada rentang tanggal. check_out dianggap hari keluar,
// jadi check-in di hari check-out orang lain tidak bertabrakan.
function sisaUnit(PDO $pdo, int $unitId, string $masuk, string $keluar): int {
    $s = $pdo->prepare("SELECT total_units FROM units WHERE id = ? AND is_active = 1");
    $s->execute([$unitId]);
    $total = $s->fetchColumn();
    if ($total === false) {
        return 0;
    }
    $s = $pdo->prepare(
        "SELECT COALESCE(SUM(qty_units), 0) FROM bookings
         WHERE unit_id = ? AND status IN ('pending','confirmed')
           AND check_in < ? AND check_out > ?"
    );
    $s->execute([$unitId, $keluar, $masuk]);
    return (int)$total - (int)$s->fetchColumn();
}

// Input: unit, tanggal masuk, tanggal keluar, jumlah.
// Output: ['sisa' => int, 'boleh' => bool, 'pesan' => string]
function cekKetersediaan(PDO $pdo, int $unitId, string $masuk, string $keluar, int $qty): array {
    if (!tanggalValid($masuk) || !tanggalValid($keluar) || $keluar <= $masuk || $qty < 1) {
        return ['sisa' => 0, 'boleh' => false, 'pesan' => 'Tanggal atau jumlah tidak valid.'];
    }
    $s = $pdo->prepare("SELECT COUNT(*) FROM units WHERE id = ? AND is_active = 1");
    $s->execute([$unitId]);
    if (!$s->fetchColumn()) {
        return ['sisa' => 0, 'boleh' => false, 'pesan' => 'Unit tidak ditemukan.'];
    }
    $sisa = sisaUnit($pdo, $unitId, $masuk, $keluar);
    if ($sisa < $qty) {
        return ['sisa' => max($sisa, 0), 'boleh' => false,
                'pesan' => $sisa > 0 ? "Sisa unit hanya $sisa untuk tanggal tersebut." : 'Unit habis untuk tanggal tersebut.'];
    }
    return ['sisa' => $sisa, 'boleh' => true, 'pesan' => ''];
}

// total = qty x malam x tarif + biaya asuransi
function hitungTotal(float $tarif, int $qty, int $malam, bool $asuransi): array {
    $subtotal = $qty * $malam * $tarif;
    $biaya    = $asuransi ? round($subtotal * PERSEN_ASURANSI) : 0;
    return ['subtotal' => $subtotal, 'asuransi' => $biaya, 'total' => $subtotal + $biaya];
}

// Contoh: GLM-20261202-A7K2
function buatKode(PDO $pdo): string {
    do {
        $kode = 'GLM-' . date('Ymd') . '-' . strtoupper(substr(bin2hex(random_bytes(3)), 0, 4));
        $s = $pdo->prepare("SELECT 1 FROM bookings WHERE booking_code = ?");
        $s->execute([$kode]);
    } while ($s->fetchColumn());
    return $kode;
}

// ID user yang sedang login (null kalau belum login atau tidak ditemukan di tabel users).
// Mencoba beberapa nama kunci session yang umum dipakai.
function userLoginId(PDO $pdo): ?int {
    $id = $_SESSION['user_id']
        ?? ($_SESSION['user']['id'] ?? ($_SESSION['id'] ?? null));
    if (!$id) {
        return null;
    }
    $s = $pdo->prepare("SELECT id FROM users WHERE id = ? AND is_active = 1");
    $s->execute([(int)$id]);
    $ada = $s->fetchColumn();
    return $ada ? (int)$ada : null;
}

function ambilBooking(PDO $pdo, string $kode): ?array {
    $s = $pdo->prepare(
        "SELECT b.*, u.name AS unit_name, u.category AS unit_category
         FROM bookings b JOIN units u ON u.id = b.unit_id
         WHERE b.booking_code = ?"
    );
    $s->execute([strtoupper(trim($kode))]);
    $row = $s->fetch(PDO::FETCH_ASSOC);
    return $row ?: null;
}

function labelStatus(string $status): string {
    $map = [
        'pending'   => 'Menunggu pembayaran',
        'confirmed' => 'Terkonfirmasi (sudah dibayar)',
        'cancelled' => 'Dibatalkan',
        'completed' => 'Selesai',
    ];
    return $map[$status] ?? $status;
}

// Gaya ringan untuk halaman booking (tidak mengubah CSS milik Prisca)
function gayaBooking(): void {
    echo <<<'HTML'
<style>
.bk-wrap{max-width:720px;margin:24px auto;padding:0 16px}
.bk-wrap label{display:block;margin:12px 0 4px;font-weight:600}
.bk-wrap input[type=text],.bk-wrap input[type=email],.bk-wrap input[type=tel],
.bk-wrap input[type=date],.bk-wrap input[type=number],.bk-wrap select{width:100%;padding:8px;box-sizing:border-box}
.bk-wrap .cek{display:flex;gap:8px;align-items:flex-start;margin-top:14px}
.bk-wrap .cek input{margin-top:4px}
.bk-wrap .cek label{margin:0;font-weight:400}
.bk-total{font-size:1.25rem;font-weight:700;margin:18px 0}
.bk-err{background:#fde8e8;border:1px solid #e3a0a0;padding:10px 14px;margin:12px 0}
.bk-ok{background:#e8f6ec;border:1px solid #9fcfae;padding:10px 14px;margin:12px 0}
.bk-kode{font-size:2rem;font-weight:800;letter-spacing:2px;margin:12px 0}
.bk-tabel{width:100%;border-collapse:collapse;margin:12px 0}
.bk-tabel td{padding:6px 4px;border-bottom:1px solid #ddd;vertical-align:top}
.bk-tabel td:first-child{width:38%;color:#555}
.bk-wrap button,.bk-wrap .tombol{padding:10px 20px;cursor:pointer;display:inline-block}
</style>
HTML;
}