<?php
require_once 'config.php';
need(['admin']);
$title = 'Audit Log';

function auditParam($key) {
    return isset($_GET[$key]) && is_string($_GET[$key]) ? trim($_GET[$key]) : '';
}
function auditDate($value) {
    $d = DateTimeImmutable::createFromFormat('!Y-m-d', $value);
    return $d && $d->format('Y-m-d') === $value;
}
$q = substr(auditParam('q'), 0, 150);
$role = auditParam('role');
$action = auditParam('action');
$from = auditParam('from');
$to = auditParam('to');
$actions = $pdo->query('SELECT DISTINCT action FROM audit_logs ORDER BY action')->fetchAll(PDO::FETCH_COLUMN);
if (!in_array($role, ['admin', 'staff', 'user'], true)) $role = '';
if (!in_array($action, $actions, true)) $action = '';
if (!auditDate($from)) $from = '';
if (!auditDate($to)) $to = '';
$error = '';
if ($from && $to && $from > $to) {
    $error = 'Tanggal awal tidak boleh setelah tanggal akhir.';
}
$where = ['1=1'];
$params = [];
if ($q !== '') {
    $where[] = '(u.name LIKE ? OR a.action LIKE ? OR a.entity_type LIKE ? OR a.description LIKE ?)';
    $params = array_merge($params, array_fill(0, 4, '%' . $q . '%'));
}
if ($role !== '') { $where[] = 'u.role = ?'; $params[] = $role; }
if ($action !== '') { $where[] = 'a.action = ?'; $params[] = $action; }
if ($from !== '') { $where[] = 'a.created_at >= ?'; $params[] = $from . ' 00:00:00'; }
if ($to !== '') { $where[] = 'a.created_at < DATE_ADD(?, INTERVAL 1 DAY)'; $params[] = $to; }
$base = ' FROM audit_logs a LEFT JOIN users u ON u.id = a.user_id WHERE ' . implode(' AND ', $where);
$stmt = $pdo->prepare('SELECT COUNT(*)' . $base);
$stmt->execute($params);
$total = (int) $stmt->fetchColumn();
$limit = 20;
$pages = max(1, (int) ceil($total / $limit));
$page = min($pages, max(1, (int) auditParam('page')));
$offset = ($page - 1) * $limit;
$stmt = $pdo->prepare('SELECT a.id, a.action, a.entity_type, a.entity_id, a.description, a.created_at, u.name AS user_name, u.role AS user_role' . $base . ' ORDER BY a.created_at DESC, a.id DESC LIMIT ' . $limit . ' OFFSET ' . $offset);
$stmt->execute($params);
$logs = $stmt->fetchAll();
function auditLink($page, $q, $role, $action, $from, $to) {
    return '?' . http_build_query(compact('page','q','role','action','from','to'));
}
include 'header.php';
?>
<style>
.audit-page { padding: 38px 0 56px; }
.audit-page .al-wrap { box-sizing: border-box; width: 100%; max-width: 1280px; padding: 0 24px; margin: 0 auto; }
.audit-page .al-intro { margin-bottom: 24px; }
.audit-page .al-intro h2 { margin: 0 0 6px; font-size: clamp(1.65rem,3vw,2.25rem); }
.audit-page .al-muted { color: #657068; font-size: .88rem; }
.audit-page .al-panel { background: #fff; border: 1px solid #e6e5dc; border-radius: 14px; overflow: hidden; box-shadow: 0 4px 14px rgba(47,74,58,.045); }
.audit-page .al-filters { display: grid; grid-template-columns: repeat(5,minmax(0,1fr)); gap: 12px; padding: 20px; align-items: end; }
.audit-page .al-filters label { display: block; min-width: 0; font-size: .85rem; font-weight: 600; }
.audit-page .al-filters input, .audit-page .al-filters select { display: block; width: 100%; min-width: 0; box-sizing: border-box; margin-top: 6px; padding: 9px; border: 1px solid #d7ddd6; border-radius: 8px; background: #fff; font: inherit; color: #253a2c; }
.audit-page .al-buttons, .audit-page .al-pagination { display: flex; flex-wrap: wrap; align-items: center; gap: 10px; }
.audit-page .al-buttons { grid-column: 1 / -1; }
.audit-page .al-button { display: inline-flex; justify-content: center; align-items: center; font: inherit; font-size: .88rem; font-weight: 600; text-decoration: none; padding: 10px 15px; border-radius: 9px; cursor: pointer; border: 1px solid #2f4a3a; background: #2f4a3a; color: #fff; }
.audit-page .al-button-alt { color: #2f4a3a; background: #fff; }
.audit-page .al-scroll { overflow-x: auto; }
.audit-page .al-table { width: 100%; min-width: 780px; border-collapse: collapse; font-size: .88rem; }
.audit-page .al-table th, .audit-page .al-table td { padding: 14px 16px; text-align: left; vertical-align: top; border-bottom: 1px solid #eceeea; }
.audit-page .al-table th { background: #e8eee7; color: #2f4a3a; font-weight: 600; }
.audit-page .al-table tbody tr:hover { background: #f8faf7; }
.audit-page .al-date { white-space: nowrap; }
.audit-page .al-role { display: inline-block; margin-top: 4px; padding: 3px 8px; border-radius: 6px; background: #e8eee7; color: #2f4a3a; font-size: .75rem; text-transform: capitalize; }
.audit-page .al-desc { min-width: 200px; max-width: 380px; overflow-wrap: anywhere; }
.audit-page .al-summary { display: flex; flex-wrap: wrap; align-items: center; justify-content: space-between; gap: 12px; padding: 16px 20px; }
.audit-page .al-bottom { margin-top: 20px; }
.audit-page .al-empty { padding: 24px; text-align: center; color: #657068; }
@media (max-width: 900px) { .audit-page .al-filters { grid-template-columns: repeat(2,minmax(0,1fr)); } }
@media (max-width: 520px) { .audit-page .al-wrap { padding: 0 14px; } .audit-page .al-filters { grid-template-columns: 1fr; padding: 14px; } .audit-page .al-summary { padding: 14px; } }
</style>
<section class="audit-page">
    <div class="al-wrap">
        <div class="al-intro">
            <h2>Audit Log</h2>
            <p class="al-muted">Riwayat tindakan yang dicatat oleh sistem Lembah Raras Glamping.</p>
        </div>
        <div class="al-panel">
            <form method="get" class="al-filters">
                <label>Cari aktivitas<input type="search" name="q" value="<?= e($q) ?>" placeholder="Nama atau tindakan" maxlength="150"></label>
                <label>Role
                    <select name="role">
                        <option value="">Semua role</option>
                        <?php foreach (['admin','staff','user'] as $r): ?>
                            <option value="<?= e($r) ?>" <?= $role === $r ? 'selected' : '' ?>><?= e(ucfirst($r)) ?></option>
                        <?php endforeach; ?>
                    </select>
                </label>
                <label>Tindakan
                    <select name="action">
                        <option value="">Semua tindakan</option>
                        <?php foreach ($actions as $a): ?>
                            <option value="<?= e($a) ?>" <?= $action === $a ? 'selected' : '' ?>><?= e(ucfirst(str_replace('_',' ',$a))) ?></option>
                        <?php endforeach; ?>
                    </select>
                </label>
                <label>Dari tanggal<input type="date" name="from" value="<?= e($from) ?>"></label>
                <label>Sampai tanggal<input type="date" name="to" value="<?= e($to) ?>"></label>
                <div class="al-buttons">
                    <button type="submit" class="al-button">Terapkan filter</button>
                    <a class="al-button al-button-alt" href="admin_audit_logs.php">Reset</a>
                </div>
            </form>
            <?php if ($error): ?><p class="al-empty" role="alert"><?= e($error) ?></p><?php endif; ?>
            <div class="al-summary"><strong><?= $total ?> aktivitas ditemukan</strong><span class="al-muted">Role ditampilkan sesuai data akun saat ini.</span></div>
            <?php if (!$logs): ?>
                <p class="al-empty">Tidak ada aktivitas yang sesuai.</p>
            <?php else: ?>
                <div class="al-scroll" tabindex="0" aria-label="Tabel Audit Log, dapat digulir">
                    <table class="al-table">
                        <thead><tr><th>Waktu</th><th>Pengguna</th><th>Tindakan</th><th>Objek</th><th>Keterangan</th></tr></thead>
                        <tbody>
                        <?php foreach ($logs as $log): ?>
                            <tr>
                                <td class="al-date"><?= e($log['created_at']) ?></td>
                                <td><?= e($log['user_name'] ?? 'Akun tidak tersedia') ?><br><span class="al-role"><?= e($log['user_role'] ?? '-') ?></span></td>
                                <td><?= e(ucfirst(str_replace('_',' ',$log['action']))) ?></td>
                                <td><?= e($log['entity_type']) ?><?= $log['entity_id'] ? ' #' . (int) $log['entity_id'] : '' ?></td>
                                <td class="al-desc"><?= e($log['description'] ?: '-') ?></td>
                            </tr>
                        <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            <?php endif; ?>
            <div class="al-summary">
                <span class="al-muted">Halaman <?= $page ?> dari <?= $pages ?> · Maksimal 20 aktivitas per halaman</span>
                <div class="al-pagination">
                    <?php if ($page > 1): ?><a class="al-button al-button-alt" href="<?= e(auditLink($page-1,$q,$role,$action,$from,$to)) ?>">Sebelumnya</a><?php endif; ?>
                    <?php if ($page < $pages): ?><a class="al-button al-button-alt" href="<?= e(auditLink($page+1,$q,$role,$action,$from,$to)) ?>">Berikutnya</a><?php endif; ?>
                </div>
            </div>
        </div>
        <div class="al-bottom"><a href="admin_accounts.php" class="al-button">Manajemen Akun</a></div>
    </div>
</section>
<?php include 'footer.php'; ?>
