<?php
require_once __DIR__ . '/config.php';
need(['staff', 'admin']);
header('Cache-Control: private, no-store');

$title = 'Jadwal Reservasi';
$tz = new DateTimeZone('Asia/Jakarta');
$today = new DateTimeImmutable('today', $tz);
$todayStr = $today->format('Y-m-d');
$labels = ['pending' => 'Menunggu bayar', 'confirmed' => 'Terkonfirmasi', 'completed' => 'Selesai', 'cancelled' => 'Dibatalkan'];
$months = [1=>'Januari','Februari','Maret','April','Mei','Juni','Juli','Agustus','September','Oktober','November','Desember'];

function lrResParam($name, $default = '') {
    return isset($_GET[$name]) && is_string($_GET[$name]) ? trim($_GET[$name]) : $default;
}
function lrResDate($value, DateTimeZone $tz) {
    if (!preg_match('/^\d{4}-\d{2}-\d{2}$/D', $value)) return null;
    $date = DateTimeImmutable::createFromFormat('!Y-m-d', $value, $tz);
    return $date && $date->format('Y-m-d') === $value && (int)$date->format('Y') >= 1000 && (int)$date->format('Y') <= 9998 ? $date : null;
}
function lrResUrl(array $state, array $change = [], $anchor = '') {
    $params = array_merge($state, $change);
    return 'staff_reservations.php?' . http_build_query($params, '', '&', PHP_QUERY_RFC3986) . $anchor;
}
function lrResDateLabel($value, $months) {
    $parts = explode('-', $value);
    return count($parts) === 3 ? (int)$parts[2] . ' ' . ($months[(int)$parts[1]] ?? '') . ' ' . $parts[0] : $value;
}
function lrResClass($status) {
    return in_array($status, ['pending','confirmed','completed','cancelled'], true) ? $status : 'other';
}

$warnings = [];
$from = lrResDate(lrResParam('from', $todayStr), $tz);
$to = lrResDate(lrResParam('to', $today->modify('+13 days')->format('Y-m-d')), $tz);
if (!$from || !$to || $from > $to) {
    $warnings[] = 'Rentang tanggal tidak valid. Ditampilkan jadwal 14 hari mulai hari ini.';
    $from = $today;
    $to = $today->modify('+13 days');
}
$monthParam = lrResParam('month', $from->format('Y-m'));
$month = lrResDate($monthParam . '-01', $tz) ?: $from->modify('first day of this month');
$monthEnd = $month->modify('last day of this month');
$q = substr(lrResParam('q'), 0, 150);
$status = lrResParam('status', 'active');
if (!in_array($status, array_merge(['active','all'], array_keys($labels)), true)) $status = 'active';
$unit = lrResParam('unit');
if (!ctype_digit($unit) || strlen($unit) > 19 || (int)$unit <= 0) $unit = '';
$page = max(1, (int)lrResParam('page', '1'));
$perPage = 12;
$state = ['q'=>$q, 'from'=>$from->format('Y-m-d'), 'to'=>$to->format('Y-m-d'), 'unit'=>$unit, 'status'=>$status, 'month'=>$month->format('Y-m')];

// Filter nama/kode, unit, dan status dipakai bersama oleh tabel serta kalender.
$baseWhere = [];
$baseParams = [];
if ($q !== '') {
    // Escape wildcard supaya pencarian adalah potongan teks literal.
    $like = '%' . strtr($q, ['!'=>'!!', '%'=>'!%', '_'=>'!_']) . '%';
    $baseWhere[] = "(b.guest_name LIKE ? ESCAPE '!' OR b.booking_code LIKE ? ESCAPE '!')";
    $baseParams[] = $like;
    $baseParams[] = $like;
}
if ($unit !== '') {
    $baseWhere[] = 'b.unit_id = ?';
    $baseParams[] = $unit;
}
if ($status === 'active') {
    $baseWhere[] = "b.status IN ('pending','confirmed')";
} elseif ($status !== 'all') {
    $baseWhere[] = 'b.status = ?';
    $baseParams[] = $status;
}
// Jadwal operasional mencakup hari check-in DAN check-out (bukan hitungan okupansi).
$tableWhere = implode(' AND ', array_merge($baseWhere, ['b.check_in <= ?', 'b.check_out >= ?']));
$tableParams = array_merge($baseParams, [$state['to'], $state['from']]);
$calWhere = implode(' AND ', array_merge($baseWhere, ['b.check_in <= ?', 'b.check_out >= ?']));
$calParams = array_merge($baseParams, [$monthEnd->format('Y-m-d'), $month->format('Y-m-d')]);

try {
    $units = $pdo->query('SELECT id, name FROM units ORDER BY name, id')->fetchAll();
    $stats = $pdo->prepare("SELECT
        COALESCE(SUM(CASE WHEN status = 'confirmed' AND check_in = ? THEN 1 ELSE 0 END), 0) AS arrivals,
        COALESCE(SUM(CASE WHEN status IN ('confirmed','completed') AND check_out = ? THEN 1 ELSE 0 END), 0) AS departures,
        COALESCE(SUM(CASE WHEN status IN ('pending','confirmed') AND check_out >= ? THEN 1 ELSE 0 END), 0) AS active_count
        FROM bookings");
    $stats->execute([$todayStr, $todayStr, $todayStr]);
    $summary = $stats->fetch();
    $count = $pdo->prepare('SELECT COUNT(*) FROM bookings b WHERE ' . $tableWhere);
    $count->execute($tableParams);
    $total = (int)$count->fetchColumn();
    $pages = max(1, (int)ceil($total / $perPage));
    $page = min($page, $pages);
    $offset = ($page - 1) * $perPage;
    // LIMIT dan OFFSET berasal dari integer internal, bukan SQL dari pengguna.
    $list = $pdo->prepare("SELECT b.id, b.booking_code, b.guest_name, b.contact_email, b.contact_phone,
        b.check_in, b.check_out, b.nights, b.qty_units, b.status, b.total_amount, u.name AS unit_name
        FROM bookings b LEFT JOIN units u ON u.id=b.unit_id
        WHERE $tableWhere ORDER BY b.check_in, b.check_out, b.id LIMIT $perPage OFFSET $offset");
    $list->execute($tableParams);
    $rows = $list->fetchAll();
    $cal = $pdo->prepare("SELECT b.booking_code, b.guest_name, b.check_in, b.check_out, b.status, b.qty_units, u.name AS unit_name
        FROM bookings b LEFT JOIN units u ON u.id=b.unit_id
        WHERE $calWhere ORDER BY b.check_in, b.guest_name, b.id");
    $cal->execute($calParams);
    $calendar = [];
    $first = $month->format('Y-m-d');
    $last = $monthEnd->format('Y-m-d');
    // Simpan maksimal dua contoh per hari; hitung seluruh reservasi yang cocok.
    while ($r = $cal->fetch()) {
        $start = lrResDate(max($first, $r['check_in']), $tz);
        $end = lrResDate(min($last, $r['check_out']), $tz);
        if (!$start || !$end || $start > $end) continue;
        for ($d = $start; $d <= $end; $d = $d->modify('+1 day')) {
            $key = $d->format('Y-m-d');
            if (!isset($calendar[$key])) $calendar[$key] = ['count'=>0, 'items'=>[]];
            $calendar[$key]['count']++;
            if (count($calendar[$key]['items']) < 2) {
                $r['event'] = $key === $r['check_in'] ? 'Masuk' : ($key === $r['check_out'] ? 'Keluar' : 'Menginap');
                $calendar[$key]['items'][] = $r;
            }
        }
    }
} catch (PDOException $ex) {
    error_log('Jadwal reservasi: ' . $ex->getMessage());
    http_response_code(500);
    include __DIR__ . '/header.php';
    echo '<section><div class="wrap"><h2>Jadwal Reservasi</h2><p class="err">Jadwal belum dapat dimuat. Silakan coba lagi atau hubungi administrator.</p></div></section>';
    include __DIR__ . '/footer.php';
    exit;
}

include __DIR__ . '/header.php';
?>
<style>
.lr-res {width:100%; min-width:0; padding:36px 0 52px; color:#2b2b2b;}
.lr-res * {box-sizing:border-box;}
.lr-res .lr-inner {width:100%; max-width:1320px; margin:0 auto; padding:0 24px;}
.lr-res .lr-intro {display:flex; align-items:flex-start; justify-content:space-between; flex-wrap:wrap; gap:14px; margin-bottom:22px;}
.lr-res h2 {font-size:clamp(1.7rem,3vw,2.25rem); margin:0 0 7px;}
.lr-res h3 {font-size:1.25rem; margin:0 0 5px;}
.lr-res .lr-muted {color:#647068; font-size:.83rem; line-height:1.6;}
.lr-res .lr-stats {display:grid; grid-template-columns:repeat(3,minmax(0,1fr)); gap:14px; margin-bottom:20px;}
.lr-res .lr-stat,.lr-res .lr-panel {background:#fff; border:1px solid #e2e5dc; border-radius:14px; box-shadow:0 4px 14px rgba(47,74,58,.045); min-width:0;}
.lr-res .lr-stat {padding:18px 22px; border-top:3px solid #52745d;}
.lr-res .lr-stat:nth-child(2) {border-top-color:#c8643c;}
.lr-res .lr-stat:nth-child(3) {border-top-color:#91a18b;}
.lr-res .lr-stat strong {display:block; font-family:'Fraunces',Georgia,serif; color:#2f4a3a; font-size:2rem; line-height:1.35;}
.lr-res .lr-stat label {margin:0; color:#2f4a3a; font-size:.9rem;}
.lr-res .lr-panel {margin-bottom:20px; overflow:hidden;}
.lr-res .lr-pad {padding:20px 22px;}
.lr-res .lr-head {display:flex; justify-content:space-between; align-items:center; gap:12px; flex-wrap:wrap;}
.lr-res .lr-fields {display:grid; grid-template-columns:minmax(200px,1.6fr) repeat(4,minmax(125px,1fr)); gap:12px; margin:13px 0;}
.lr-res .lr-fields label {margin:0; font-size:.8rem; color:#2f4a3a;}
.lr-res .lr-fields input,.lr-res .lr-fields select {width:100%; min-width:0; height:42px; font-size:.85rem; margin:5px 0 0; padding:8px 10px; border:1px solid #d3d9cf; border-radius:8px; background:#fff; color:#2b2b2b;}
.lr-res .lr-actions,.lr-res .lr-nav,.lr-res .lr-legend {display:flex; align-items:center; flex-wrap:wrap; gap:9px;}
.lr-res .lr-button {display:inline-flex; align-items:center; justify-content:center; gap:5px; background:#2f4a3a; color:#fff; border:1px solid #2f4a3a; border-radius:8px; padding:9px 14px; font:600 .82rem/1.5 'Poppins',system-ui,sans-serif; cursor:pointer; text-decoration:none; white-space:nowrap; margin:0; box-shadow:none;}
.lr-res .lr-outline {background:#fff; color:#2f4a3a; border-color:#d5ded1;}
.lr-res .lr-button:hover {filter:brightness(.96);}
.lr-res a:focus-visible,.lr-res button:focus-visible,.lr-res input:focus-visible,.lr-res select:focus-visible,.lr-res summary:focus-visible,.lr-res .lr-scroll:focus-visible {outline:2px solid #c8643c; outline-offset:2px;}
.lr-res .lr-scroll {width:100%; overflow-x:auto;}
.lr-res .lr-calendar {display:grid; grid-template-columns:repeat(7,minmax(0,1fr)); min-width:850px; border-top:1px solid #e2e5dc; border-left:1px solid #e2e5dc;}
.lr-res .lr-week {font-size:.79rem; font-weight:600; color:#2f4a3a; text-align:center; padding:10px; background:#e8eee7; border-right:1px solid #e2e5dc;}
.lr-res .lr-day {min-height:113px; padding:8px; border-right:1px solid #e2e5dc; border-bottom:1px solid #e2e5dc; min-width:0; display:block; text-decoration:none; color:#2b2b2b; background:#fff;}
.lr-res .lr-day:not(.lr-empty-day):hover {background:#f4f7f2;}
.lr-res .lr-empty-day {background:#f6f7f3;}
.lr-res .lr-today {box-shadow:inset 0 0 0 2px #52745d;}
.lr-res .lr-selected {background:#eaf0e8;}
.lr-res .lr-dayhead {display:flex; justify-content:space-between; align-items:center; font-size:.85rem; font-weight:600; margin-bottom:6px;}
.lr-res .lr-count {color:#52685a; font-size:.69rem; font-weight:500;}
.lr-res .lr-event {display:block; border-radius:5px; border-left:3px solid currentColor; margin-bottom:4px; padding:3px 5px; font-size:.69rem; line-height:1.4; overflow:hidden; white-space:nowrap; text-overflow:ellipsis;}
.lr-res .lr-event small {display:block; overflow:hidden; text-overflow:ellipsis; font-size:.64rem;}
.lr-res .lr-pill {display:inline-block; border-radius:5px; padding:4px 8px; font-size:.73rem; font-weight:600; white-space:nowrap;}
.lr-res .lr-confirmed {color:#215c3a; background:#e5f2e8;}
.lr-res .lr-pending {color:#805013; background:#fff0d6;}
.lr-res .lr-completed {color:#285480; background:#e7eff8;}
.lr-res .lr-cancelled {color:#913b32; background:#fbe9e5;}
.lr-res .lr-other {color:#555d57; background:#eef0ed;}
.lr-res .lr-table {width:100%; min-width:920px; border-collapse:collapse; text-align:left; font-size:.84rem;}
.lr-res .lr-table th {background:#e8eee7; color:#2f4a3a; font-weight:600; padding:12px 15px; white-space:nowrap;}
.lr-res .lr-table td {padding:14px 15px; border-bottom:1px solid #eeeee8; vertical-align:top;}
.lr-res .lr-table tbody tr:nth-child(even) {background:#fafbf8;}
.lr-res .lr-code {display:block; color:#657068; font-size:.75rem; margin-top:4px; white-space:nowrap;}
.lr-res .lr-date {white-space:nowrap;}
.lr-res .lr-table details {min-width:130px; max-width:230px;}
.lr-res .lr-table summary {cursor:pointer; color:#2f4a3a; font-weight:600;}
.lr-res .lr-detail {margin-top:9px; overflow-wrap:anywhere; font-size:.78rem; color:#4d5a51;}
.lr-res .lr-detail dt {font-weight:600; margin-top:5px;}
.lr-res .lr-empty {text-align:center; padding:30px 20px!important; color:#657068;}
.lr-res .lr-paging {display:flex; align-items:center; justify-content:space-between; flex-wrap:wrap; gap:10px; padding:15px 22px;}
.lr-res #daftar-reservasi {scroll-margin-top:90px;}
@media(max-width:1000px){.lr-res .lr-fields{grid-template-columns:repeat(2,minmax(0,1fr));}.lr-res .lr-search{grid-column:1/-1;}}
@media(max-width:620px){.lr-res{padding:24px 0 36px;}.lr-res .lr-inner{padding:0 12px;}.lr-res .lr-stats{grid-template-columns:1fr;gap:8px;}.lr-res .lr-stat{padding:12px 15px;}.lr-res .lr-pad,.lr-res .lr-paging{padding:14px;}.lr-res .lr-fields{gap:9px;}.lr-res .lr-button{padding:8px 10px;}.lr-res .lr-stat strong{font-size:1.7rem;}}
</style>
<section class="lr-res">
<div class="lr-inner">
    <div class="lr-intro">
        <div><h2>Jadwal Reservasi</h2><p class="lr-muted">Pantau nama tamu, unit, dan jadwal menginap dalam satu halaman.</p></div>
        <div style="display:flex; gap:10px; flex-wrap:wrap;">
            <a class="lr-button lr-outline" href="staff_dashboard.php">
                &larr; Dashboard Staff
            </a>

            <a class="lr-button" href="staff_scan.php">
                Scan QR
            </a>
        </div>
    </div>
    <div class="lr-stats">
        <div class="lr-stat"><label>Check-in hari ini</label><strong><?= (int)$summary['arrivals'] ?></strong><p class="lr-muted">Reservasi terkonfirmasi</p></div>
        <div class="lr-stat"><label>Check-out hari ini</label><strong><?= (int)$summary['departures'] ?></strong><p class="lr-muted">Terkonfirmasi atau selesai</p></div>
        <div class="lr-stat"><label>Reservasi aktif &amp; mendatang</label><strong><?= (int)$summary['active_count'] ?></strong><p class="lr-muted">Menunggu bayar atau terkonfirmasi</p></div>
    </div>
    <?php foreach ($warnings as $warning): ?><p class="err"><?= e($warning) ?></p><?php endforeach; ?>
    <div class="lr-panel lr-pad">
        <h3>Filter Reservasi</h3>
        <p class="lr-muted">Cari berdasarkan nama, kode, unit, dan status. Rentang tanggal berlaku untuk daftar reservasi.</p>
        <form method="get" action="staff_reservations.php">
            <div class="lr-fields">
                <label class="lr-search">Cari nama / kode booking<input type="search" name="q" maxlength="150" value="<?= e($q) ?>" placeholder="Contoh: Andi atau GLM-..."></label>
                <label>Dari tanggal<input type="date" name="from" required value="<?= e($state['from']) ?>"></label>
                <label>Sampai tanggal<input type="date" name="to" required value="<?= e($state['to']) ?>"></label>
                <label>Unit<select name="unit"><option value="">Semua unit</option><?php foreach ($units as $u): ?><option value="<?= e($u['id']) ?>" <?= (string)$u['id'] === $unit ? 'selected' : '' ?>><?= e($u['name']) ?></option><?php endforeach; ?></select></label>
                <label>Status<select name="status"><option value="active" <?= $status==='active'?'selected':'' ?>>Aktif (pending &amp; confirmed)</option><option value="all" <?= $status==='all'?'selected':'' ?>>Semua status</option><?php foreach ($labels as $k=>$v): ?><option value="<?= e($k) ?>" <?= $status===$k?'selected':'' ?>><?= e($v) ?></option><?php endforeach; ?></select></label>
            </div>
            <div class="lr-actions">
                <button class="lr-button" type="submit">Terapkan filter</button>
                <a class="lr-button lr-outline" href="staff_reservations.php">Reset</a>
                <a class="lr-button lr-outline" href="<?= e(lrResUrl($state, ['from'=>$todayStr,'to'=>$todayStr,'month'=>$today->format('Y-m')], '#daftar-reservasi')) ?>">Hari ini</a>
                <a class="lr-button lr-outline" href="<?= e(lrResUrl($state, ['from'=>$todayStr,'to'=>$today->modify('+13 days')->format('Y-m-d'),'month'=>$today->format('Y-m')], '#daftar-reservasi')) ?>">14 hari ke depan</a>
            </div>
        </form>
    </div>
    <div class="lr-panel" id="kalender-reservasi">
        <div class="lr-pad">
            <div class="lr-head">
                <div><h3><?= e($months[(int)$month->format('n')] . ' ' . $month->format('Y')) ?></h3><p class="lr-muted">Kalender bulanan · klik tanggal untuk melihat seluruh reservasi pada hari itu.</p></div>
                <div class="lr-nav">
                    <a class="lr-button lr-outline" aria-label="Bulan sebelumnya" href="<?= e(lrResUrl($state,['month'=>$month->modify('-1 month')->format('Y-m')],'#kalender-reservasi')) ?>">&lsaquo;</a>
                    <a class="lr-button lr-outline" href="<?= e(lrResUrl($state,['month'=>$today->format('Y-m')],'#kalender-reservasi')) ?>">Bulan ini</a>
                    <a class="lr-button lr-outline" aria-label="Bulan berikutnya" href="<?= e(lrResUrl($state,['month'=>$month->modify('+1 month')->format('Y-m')],'#kalender-reservasi')) ?>">&rsaquo;</a>
                </div>
            </div>
            <div class="lr-legend" style="margin-top:12px;">
                <?php foreach ($labels as $k=>$v): ?><span class="lr-pill lr-<?= e($k) ?>"><?= e($v) ?></span><?php endforeach; ?>
            </div>
            <p class="lr-muted" style="margin-top:10px;">Menampilkan maksimal dua nama per tanggal, beserta jumlah reservasi lainnya. Hari check-out ikut tampil sebagai jadwal keluar, bukan malam menginap. Geser kalender jika layar sempit.</p>
        </div>
        <div class="lr-scroll" tabindex="0" aria-label="Kalender reservasi bulanan">
            <div class="lr-calendar">
                <?php foreach (['Sen','Sel','Rab','Kam','Jum','Sab','Min'] as $dayName): ?><div class="lr-week"><?= $dayName ?></div><?php endforeach; ?>
                <?php $leading=(int)$month->format('N')-1; $numDays=(int)$monthEnd->format('j'); $trailing=(7-($leading+$numDays)%7)%7; ?>
                <?php for ($i=0;$i<$leading;$i++): ?><div class="lr-day lr-empty-day" aria-hidden="true"></div><?php endfor; ?>
                <?php for ($i=1;$i<=$numDays;$i++):
                    $day=$month->setDate((int)$month->format('Y'),(int)$month->format('m'),$i)->format('Y-m-d');
                    $events=$calendar[$day]??['count'=>0,'items'=>[]];
                    $classes='lr-day'.($day===$todayStr?' lr-today':'').($state['from']===$day&&$state['to']===$day?' lr-selected':'');
                ?>
                <a class="<?= e($classes) ?>" href="<?= e(lrResUrl($state,['from'=>$day,'to'=>$day],'#daftar-reservasi')) ?>" aria-label="<?= e(lrResDateLabel($day,$months) . ', ' . $events['count'] . ' reservasi') ?>" <?= $day===$todayStr?'aria-current="date"':'' ?>>
                    <span class="lr-dayhead"><span><?= $i ?></span><?php if($events['count']): ?><span class="lr-count"><?= $events['count'] ?> booking</span><?php endif; ?></span>
                    <?php foreach($events['items'] as $event): ?>
                        <span class="lr-event lr-<?= e(lrResClass($event['status'])) ?>" title="<?= e($event['guest_name'].' · '.$event['unit_name'].' · '.$event['booking_code'].' · '.$event['event']) ?>"><strong><?= e($event['guest_name']) ?></strong><small><?= e($event['event'].' · '.($event['unit_name']??'Unit tidak ditemukan').' × '.$event['qty_units']) ?></small></span>
                    <?php endforeach; ?>
                    <?php if ($events['count']>2): ?><span class="lr-count">+<?= $events['count']-2 ?> lainnya</span><?php endif; ?>
                </a>
                <?php endfor; ?>
                <?php for ($i=0;$i<$trailing;$i++): ?><div class="lr-day lr-empty-day" aria-hidden="true"></div><?php endfor; ?>
            </div>
        </div>
    </div>
    <div class="lr-panel" id="daftar-reservasi">
        <div class="lr-pad lr-head">
            <div><h3>Daftar Reservasi</h3><p class="lr-muted"><?= e(lrResDateLabel($state['from'],$months)) ?> – <?= e(lrResDateLabel($state['to'],$months)) ?> · diurutkan dari check-in paling awal.</p></div>
            <span class="lr-pill lr-confirmed"><?= $total ?> reservasi</span>
        </div>
        <div class="lr-scroll" tabindex="0" aria-label="Tabel daftar reservasi">
            <table class="lr-table">
                <thead><tr><th scope="col">Nama tamu / kode</th><th scope="col">Unit</th><th scope="col">Check-in</th><th scope="col">Check-out</th><th scope="col">Status booking</th><th scope="col">Detail</th></tr></thead>
                <tbody>
                <?php foreach ($rows as $r): ?>
                    <tr>
                        <td><strong><?= e($r['guest_name']) ?></strong><span class="lr-code"><?= e($r['booking_code']) ?></span></td>
                        <td><?= e($r['unit_name']??'Unit tidak ditemukan') ?><span class="lr-code"><?= (int)$r['qty_units'] ?> unit · <?= (int)$r['nights'] ?> malam</span></td>
                        <td class="lr-date"><?= e(lrResDateLabel($r['check_in'],$months)) ?><?php if($r['check_in']===$todayStr): ?><span class="lr-code">Hari ini</span><?php endif; ?></td>
                        <td class="lr-date"><?= e(lrResDateLabel($r['check_out'],$months)) ?><?php if($r['check_out']===$todayStr): ?><span class="lr-code">Hari ini</span><?php endif; ?></td>
                        <td><span class="lr-pill lr-<?= e(lrResClass($r['status'])) ?>"><?= e($labels[$r['status']]??$r['status']) ?></span></td>
                        <td><details><summary>Lihat detail</summary><dl class="lr-detail"><dt>Email</dt><dd><?= e($r['contact_email']?:'-') ?></dd><dt>Telepon</dt><dd><?= e($r['contact_phone']?:'-') ?></dd><dt>Total booking</dt><dd><?= e(rp($r['total_amount'])) ?></dd></dl></details></td>
                    </tr>
                <?php endforeach; ?>
                <?php if (!$rows): ?><tr><td colspan="6" class="lr-empty">Tidak ada reservasi yang sesuai filter. Coba ubah tanggal atau pilih semua status.</td></tr><?php endif; ?>
                </tbody>
            </table>
        </div>
        <div class="lr-paging">
            <span class="lr-muted"><?= $total ? ($offset+1).'–'.min($offset+$perPage,$total).' dari '.$total.' reservasi' : '0 reservasi' ?> · Halaman <?= $page ?>/<?= $pages ?></span>
            <div class="lr-nav">
                <?php if ($page>1): ?><a class="lr-button lr-outline" href="<?= e(lrResUrl($state,['page'=>$page-1],'#daftar-reservasi')) ?>">&larr; Sebelumnya</a><?php endif; ?>
                <?php if ($page<$pages): ?><a class="lr-button lr-outline" href="<?= e(lrResUrl($state,['page'=>$page+1],'#daftar-reservasi')) ?>">Berikutnya &rarr;</a><?php endif; ?>
            </div>
        </div>
    </div>
</div>
</section>
<?php include __DIR__ . '/footer.php'; ?>
