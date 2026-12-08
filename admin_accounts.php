<?php
require_once 'config.php';
need(['admin']);

$title = 'Manajemen Akun';

if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

$msg = $_SESSION['account_flash'] ?? '';
unset($_SESSION['account_flash']);
$err = '';

function accountParam($key) {
    return isset($_GET[$key]) && is_string($_GET[$key]) ? trim($_GET[$key]) : '';
}
$q = mb_substr(accountParam('q'), 0, 150);
$roleFilter = accountParam('role');
$statusFilter = accountParam('status');
if (!in_array($roleFilter, ['admin', 'staff', 'user'], true)) $roleFilter = '';
if (!in_array($statusFilter, ['active', 'inactive'], true)) $statusFilter = '';
function accountLink($page, $q, $roleFilter, $statusFilter) {
    return 'admin_accounts.php?' . http_build_query(['page' => $page, 'q' => $q, 'role' => $roleFilter, 'status' => $statusFilter]);
}

function catatAktivitas($pdo, $action, $userId, $description) {
    $log = $pdo->prepare("
        INSERT INTO audit_logs
        (user_id, action, entity_type, entity_id, description, ip_address)
        VALUES (?, ?, 'user', ?, ?, ?)
    ");

    $log->execute([
        $_SESSION['u']['id'],
        $action,
        $userId,
        $description,
        $_SERVER['REMOTE_ADDR'] ?? null
    ]);
}

function jumlahAdminAktif($pdo) {
    $stmt = $pdo->prepare("
        SELECT COUNT(*) FROM users
        WHERE role = 'admin' AND is_active = 1
    ");

    $stmt->execute();

    return (int) $stmt->fetchColumn();
}

// Proses form.
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    try {
        if (!hash_equals(
            $_SESSION['csrf_token'],
            $_POST['csrf_token'] ?? ''
        )) {
            throw new Exception('Permintaan tidak valid. Muat ulang halaman.');
        }

        $pdo->beginTransaction();

        $aksi = $_POST['aksi'] ?? '';

        // Tambah akun.
        if ($aksi === 'tambah') {
            $nama = trim($_POST['name'] ?? '');
            $email = trim($_POST['email'] ?? '');
            $telepon = trim($_POST['phone'] ?? '');
            $password = $_POST['password'] ?? '';
            $role = $_POST['role'] ?? 'user';

            if ($nama === '' || mb_strlen($nama) > 100) {
                throw new Exception('Nama wajib diisi dan maksimal 100 karakter.');
            }

            if (
                !filter_var($email, FILTER_VALIDATE_EMAIL) ||
                mb_strlen($email) > 150
            ) {
                throw new Exception('Format email tidak valid.');
            }

            if (strlen($password) < 6 || strlen($password) > 72) {
                throw new Exception('Password harus 6–72 byte.');
            }

            if (!in_array($role, ['user', 'staff', 'admin'], true)) {
                throw new Exception('Role tidak valid.');
            }

            if (mb_strlen($telepon) > 20) {
                throw new Exception('Nomor telepon maksimal 20 karakter.');
            }

            $cek = $pdo->prepare("
                SELECT id FROM users WHERE email = ?
            ");
            $cek->execute([$email]);

            if ($cek->fetch()) {
                throw new Exception('Email sudah digunakan.');
            }

            $stmt = $pdo->prepare("
                INSERT INTO users
                (name, email, phone, password_hash, role, is_active)
                VALUES (?, ?, ?, ?, ?, 1)
            ");

            $stmt->execute([
                $nama,
                $email,
                $telepon ?: null,
                password_hash($password, PASSWORD_DEFAULT),
                $role
            ]);

            $idBaru = (int) $pdo->lastInsertId();

            catatAktivitas(
                $pdo,
                'create_account',
                $idBaru,
                'Menambahkan akun dengan role ' . $role
            );

            $msg = 'Akun berhasil ditambahkan.';

        // Ubah role akun.
        } elseif ($aksi === 'ubah_role') {
            $id = filter_var(
                $_POST['id'] ?? null,
                FILTER_VALIDATE_INT
            );

            $role = $_POST['role'] ?? '';

            if (!$id || !in_array($role, ['user', 'staff', 'admin'], true)) {
                throw new Exception('Data akun atau role tidak valid.');
            }

            if ($id === (int) $_SESSION['u']['id']) {
                throw new Exception(
                    'Role akun yang sedang digunakan tidak dapat diubah.'
                );
            }

            $cek = $pdo->prepare("
                SELECT id, role, is_active
                FROM users
                WHERE id = ?
                FOR UPDATE
            ");

            $cek->execute([$id]);
            $akun = $cek->fetch();

            if (!$akun) {
                throw new Exception('Akun tidak ditemukan.');
            }

            if (
                $akun['role'] === 'admin' &&
                (int) $akun['is_active'] === 1 &&
                $role !== 'admin' &&
                jumlahAdminAktif($pdo) <= 1
            ) {
                throw new Exception(
                    'Tidak bisa mengubah role admin aktif terakhir.'
                );
            }

            $stmt = $pdo->prepare("
                UPDATE users SET role = ? WHERE id = ?
            ");

            $stmt->execute([$role, $id]);

            catatAktivitas(
                $pdo,
                'change_role',
                $id,
                'Mengubah role dari ' . $akun['role'] . ' menjadi ' . $role
            );

            $msg = 'Role akun berhasil diubah.';

        // Aktifkan atau nonaktifkan akun.
        } elseif ($aksi === 'ubah_status') {
            $id = filter_var(
                $_POST['id'] ?? null,
                FILTER_VALIDATE_INT
            );

            if (!$id) {
                throw new Exception('ID akun tidak valid.');
            }

            if ($id === (int) $_SESSION['u']['id']) {
                throw new Exception(
                    'Akun yang sedang digunakan tidak dapat dinonaktifkan.'
                );
            }

            $cek = $pdo->prepare("
                SELECT id, role, is_active
                FROM users
                WHERE id = ?
                FOR UPDATE
            ");

            $cek->execute([$id]);
            $akun = $cek->fetch();

            if (!$akun) {
                throw new Exception('Akun tidak ditemukan.');
            }

            $statusBaru = (int) $akun['is_active'] === 1 ? 0 : 1;

            if (
                $statusBaru === 0 &&
                $akun['role'] === 'admin' &&
                jumlahAdminAktif($pdo) <= 1
            ) {
                throw new Exception(
                    'Admin aktif terakhir tidak dapat dinonaktifkan.'
                );
            }

            $stmt = $pdo->prepare("
                UPDATE users SET is_active = ? WHERE id = ?
            ");

            $stmt->execute([$statusBaru, $id]);

            catatAktivitas(
                $pdo,
                $statusBaru ? 'activate_account' : 'deactivate_account',
                $id,
                $statusBaru
                    ? 'Mengaktifkan akun'
                    : 'Menonaktifkan akun'
            );

            $msg = $statusBaru
                ? 'Akun berhasil diaktifkan.'
                : 'Akun berhasil dinonaktifkan.';

        } else {
            throw new Exception('Aksi tidak dikenali.');
        }

        $pdo->commit();

        // Perbarui token setelah proses berhasil.
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
        $_SESSION['account_flash'] = $msg;
        header('Location: ' . accountLink(max(1, (int) accountParam('page')), $q, $roleFilter, $statusFilter));
        exit;

    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }

        error_log($e->getMessage());

        if ($e instanceof PDOException) {
            $err = 'Terjadi kesalahan database. Silakan coba lagi.';
        } else {
            $err = $e->getMessage();
        }
    }
}

// Statistik seluruh akun, bukan hanya hasil filter.
$stats = $pdo->query("SELECT COUNT(*) AS total,
    COALESCE(SUM(CASE WHEN is_active = 1 THEN 1 ELSE 0 END), 0) AS active_count,
    COALESCE(SUM(CASE WHEN is_active = 0 THEN 1 ELSE 0 END), 0) AS inactive_count
    FROM users")->fetch();
$where = ['1=1'];
$params = [];
if ($q !== '') {
    $where[] = '(name LIKE ? OR email LIKE ?)';
    $params[] = '%' . $q . '%';
    $params[] = '%' . $q . '%';
}
if ($roleFilter !== '') { $where[] = 'role = ?'; $params[] = $roleFilter; }
if ($statusFilter !== '') { $where[] = 'is_active = ?'; $params[] = $statusFilter === 'active' ? 1 : 0; }
$base = ' FROM users WHERE ' . implode(' AND ', $where);
$stmt = $pdo->prepare('SELECT COUNT(*)' . $base);
$stmt->execute($params);
$total = (int) $stmt->fetchColumn();
$limit = 20;
$pages = max(1, (int) ceil($total / $limit));
$page = min($pages, max(1, (int) accountParam('page')));
$offset = ($page - 1) * $limit;
$stmt = $pdo->prepare('SELECT id, name, email, phone, role, is_active, created_at' . $base . ' ORDER BY created_at DESC, id DESC LIMIT ' . $limit . ' OFFSET ' . $offset);
$stmt->execute($params);
$users = $stmt->fetchAll();
$selfId = (int) $_SESSION['u']['id'];
$openAdd = $err !== '' && ($_POST['aksi'] ?? '') === 'tambah';
include 'header.php';
?>
<style>
.accounts-page { padding: 38px 0 56px; }
.accounts-page *, .accounts-page *::before, .accounts-page *::after { box-sizing: border-box; }
.accounts-page .ac-wrap { width: 100%; max-width: 1280px; padding: 0 24px; margin: 0 auto; }
.accounts-page .ac-intro { display:flex; justify-content:space-between; align-items:center; flex-wrap:wrap; gap:16px; margin-bottom:24px; }
.accounts-page .ac-intro h2 { margin:0 0 6px; font-size:clamp(1.65rem,3vw,2.25rem); }
.accounts-page .ac-muted { color:#657068; font-size:.88rem; margin:0; }
.accounts-page .ac-stats { display:grid; grid-template-columns:repeat(3,minmax(0,1fr)); gap:14px; margin-bottom:20px; }
.accounts-page .ac-stat, .accounts-page .ac-panel { min-width:0; background:#fff; border:1px solid #e6e5dc; border-radius:14px; box-shadow:0 4px 14px rgba(47,74,58,.045); }
.accounts-page .ac-stat { padding:18px 20px; border-top:3px solid #52745d; }
.accounts-page .ac-stat:last-child { border-top-color:#bc7350; }
.accounts-page .ac-stat strong { display:block; color:#2f4a3a; font-size:1.8rem; line-height:1.3; margin-top:5px; }
.accounts-page .ac-button { display:inline-flex; align-items:center; justify-content:center; gap:6px; padding:10px 15px; border:1px solid #2f4a3a; border-radius:9px; background:#2f4a3a; color:#fff; font:inherit; font-size:.85rem; font-weight:600; text-decoration:none; cursor:pointer; white-space:nowrap; line-height:1.4; }
.accounts-page .ac-button-alt { background:#fff; color:#2f4a3a; }
.accounts-page .ac-button-danger { background:#fff; color:#963d32; border-color:#d8a69d; }
.accounts-page .ac-button:hover { filter:brightness(.95); }
.accounts-page .ac-button:focus-visible, .accounts-page input:focus-visible, .accounts-page select:focus-visible, .accounts-page summary:focus-visible { outline:2px solid #52745d; outline-offset:2px; }
.accounts-page .ac-add { margin-bottom:20px; }
.accounts-page .ac-add summary { list-style:none; padding:17px 20px; display:flex; align-items:center; justify-content:space-between; gap:12px; cursor:pointer; color:#2f4a3a; font-weight:600; }
.accounts-page .ac-add summary::-webkit-details-marker { display:none; }
.accounts-page .ac-add summary::after { content:'+'; font-size:1.5rem; font-weight:400; }
.accounts-page .ac-add[open] summary::after { content:'−'; }
.accounts-page .ac-add[open] summary { border-bottom:1px solid #eceeea; }
.accounts-page .ac-form, .accounts-page .ac-filters { display:grid; gap:14px; padding:20px; align-items:end; }
.accounts-page .ac-form { grid-template-columns:repeat(2,minmax(0,1fr)); }
.accounts-page .ac-filters { grid-template-columns:minmax(0,2fr) minmax(0,1fr) minmax(0,1fr); }
.accounts-page label { display:block; min-width:0; font-size:.85rem; font-weight:600; margin:0; }
.accounts-page input:not([type=hidden]), .accounts-page select { display:block; width:100%; min-width:0; max-width:none; margin:6px 0 0; padding:10px; border:1px solid #d7ddd6; border-radius:8px; background:#fff; color:#253a2c; font:inherit; }
.accounts-page .ac-form .lr-password-wrap > input { padding-right:45px; }
.accounts-page .ac-form .lr-password-toggle { min-width:0; }
.accounts-page .ac-form-actions { grid-column:1/-1; display:flex; flex-wrap:wrap; align-items:center; gap:10px; }
.accounts-page .ac-panel-heading, .accounts-page .ac-summary { padding:16px 20px; display:flex; justify-content:space-between; align-items:center; flex-wrap:wrap; gap:10px; }
.accounts-page .ac-panel-heading h3 { margin:0; }
.accounts-page .ac-scroll { overflow-x:auto; }
.accounts-page .ac-table { width:100%; min-width:850px; border-collapse:collapse; font-size:.88rem; }
.accounts-page .ac-table th, .accounts-page .ac-table td { padding:14px 16px; text-align:left; vertical-align:middle; border-bottom:1px solid #eceeea; }
.accounts-page .ac-table th { background:#e8eee7; color:#2f4a3a; font-weight:600; white-space:nowrap; }
.accounts-page .ac-table tbody tr:hover { background:#f8faf7; }
.accounts-page .ac-identity { min-width:170px; max-width:260px; overflow-wrap:anywhere; }
.accounts-page .ac-identity strong { display:block; color:#2f4a3a; }
.accounts-page .ac-tag { display:inline-block; border-radius:6px; padding:4px 8px; font-size:.76rem; line-height:1.35; font-weight:600; white-space:nowrap; }
.accounts-page .ac-role { background:#e8eee7; color:#2f4a3a; }
.accounts-page .ac-active { background:#e3f0e5; color:#285f39; }
.accounts-page .ac-inactive { background:#f5e8e3; color:#963d32; }
.accounts-page .ac-actions { display:flex; align-items:center; gap:8px; flex-wrap:wrap; }
.accounts-page .ac-role-form { display:flex; align-items:center; gap:6px; margin:0; }
.accounts-page .ac-role-form select { width:auto; margin:0; padding:8px; }
.accounts-page .ac-actions form { margin:0; }
.accounts-page .ac-actions .ac-button { padding:8px 10px; font-size:.78rem; }
.accounts-page .ac-pagination, .accounts-page .ac-links { display:flex; flex-wrap:wrap; align-items:center; gap:10px; }
.accounts-page .ac-links { margin-top:20px; }
.accounts-page .ac-empty { text-align:center; padding:30px 16px; color:#657068; }
.accounts-page .ac-alert { margin:0 0 16px; padding:12px 16px; border-radius:8px; }
.accounts-page .ac-ok { background:#e3f0e5; color:#285f39; }
.accounts-page .ac-error { background:#f9e7e4; color:#963d32; }
@media(max-width:760px) {
    .accounts-page .ac-wrap { padding:0 14px; }
    .accounts-page .ac-filters { grid-template-columns:repeat(2,minmax(0,1fr)); }
    .accounts-page .ac-filters label:first-child { grid-column:1/-1; }
    .accounts-page .ac-stat { padding:13px 10px; }
    .accounts-page .ac-stat strong { font-size:1.5rem; }
}
@media(max-width:480px) {
    .accounts-page .ac-form, .accounts-page .ac-filters { grid-template-columns:1fr; padding:14px; }
    .accounts-page .ac-stats { gap:6px; }
    .accounts-page .ac-stat .ac-muted { font-size:.72rem; }
    .accounts-page .ac-summary, .accounts-page .ac-panel-heading { padding:14px; }
}
</style>
<section class="accounts-page">
    <div class="ac-wrap">
        <div class="ac-intro">
            <div><h2>Manajemen Akun</h2><p class="ac-muted">Kelola akun pengguna, staff, dan admin serta hak aksesnya.</p></div>
            <a class="ac-button ac-button-alt" href="admin_audit_logs.php">Audit Log</a>
        </div>
        <?php if ($msg): ?><div class="ac-alert ac-ok" role="status"><?= e($msg) ?></div><?php endif; ?>
        <?php if ($err): ?><div class="ac-alert ac-error" role="alert"><?= e($err) ?></div><?php endif; ?>
        <div class="ac-stats">
            <div class="ac-stat"><p class="ac-muted">Total akun</p><strong><?= (int) $stats['total'] ?></strong></div>
            <div class="ac-stat"><p class="ac-muted">Akun aktif</p><strong><?= (int) $stats['active_count'] ?></strong></div>
            <div class="ac-stat"><p class="ac-muted">Akun nonaktif</p><strong><?= (int) $stats['inactive_count'] ?></strong></div>
        </div>
        <details class="ac-panel ac-add" <?= $openAdd ? 'open' : '' ?>>
            <summary>Tambah Akun Baru</summary>
            <form method="post" class="ac-form">
                <input type="hidden" name="csrf_token" value="<?= e($_SESSION['csrf_token']) ?>">
                <input type="hidden" name="aksi" value="tambah">
                <label>Nama<input type="text" name="name" maxlength="100" required autocomplete="off"></label>
                <label>Email<input type="email" name="email" maxlength="150" required autocomplete="off"></label>
                <label>Nomor Telepon<input type="tel" name="phone" maxlength="20" autocomplete="off"></label>
                <label>Role
                    <select name="role" required>
                        <option value="user">User</option><option value="staff">Staff</option><option value="admin">Admin</option>
                    </select>
                </label>
                <label>Password<input type="password" name="password" minlength="6" maxlength="72" required autocomplete="new-password"></label>
                <div class="ac-form-actions"><button class="ac-button" type="submit">Tambah Akun</button><span class="ac-muted">Password minimal 6 karakter, maksimal 72 byte.</span></div>
            </form>
        </details>
        <div class="ac-panel">
            <div class="ac-panel-heading"><h3>Daftar Akun</h3><span class="ac-muted"><?= $total ?> akun ditemukan</span></div>
            <form method="get" class="ac-filters">
                <label>Cari akun<input type="search" name="q" value="<?= e($q) ?>" maxlength="150" placeholder="Nama atau email"></label>
                <label>Role<select name="role"><option value="">Semua role</option>
                    <?php foreach (['admin','staff','user'] as $r): ?>
                        <option value="<?= e($r) ?>" <?= $roleFilter === $r ? 'selected' : '' ?>><?= e(ucfirst($r)) ?></option>
                    <?php endforeach; ?>
                </select></label>
                <label>Status<select name="status"><option value="">Semua status</option><option value="active" <?= $statusFilter === 'active' ? 'selected' : '' ?>>Aktif</option><option value="inactive" <?= $statusFilter === 'inactive' ? 'selected' : '' ?>>Nonaktif</option></select></label>
                <div class="ac-form-actions"><button class="ac-button" type="submit">Terapkan filter</button><a href="admin_accounts.php" class="ac-button ac-button-alt">Reset</a></div>
            </form>
            <?php if (!$users): ?>
                <p class="ac-empty">Tidak ada akun yang sesuai.</p>
            <?php else: ?>
                <div class="ac-scroll" tabindex="0" aria-label="Tabel daftar akun, dapat digulir ke samping">
                    <table class="ac-table">
                        <thead><tr><th scope="col">Pengguna</th><th scope="col">Role</th><th scope="col">Status</th><th scope="col">Dibuat</th><th scope="col">Aksi</th></tr></thead>
                        <tbody>
                        <?php foreach ($users as $account): ?>
                            <?php $id = (int) $account['id']; $active = (int) $account['is_active'] === 1; ?>
                            <tr>
                                <td class="ac-identity"><strong><?= e($account['name']) ?></strong><span class="ac-muted"><?= e($account['email']) ?></span><br><span class="ac-muted"><?= e($account['phone'] ?: '-') ?></span></td>
                                <td><span class="ac-tag ac-role"><?= e(ucfirst($account['role'])) ?></span></td>
                                <td><span class="ac-tag <?= $active ? 'ac-active' : 'ac-inactive' ?>"><?= $active ? 'Aktif' : 'Nonaktif' ?></span></td>
                                <td><?= e(substr($account['created_at'], 0, 10)) ?></td>
                                <td>
                                    <?php if ($id === $selfId): ?>
                                        <span class="ac-muted">Akun yang sedang digunakan</span>
                                    <?php else: ?>
                                        <div class="ac-actions">
                                            <form method="post" class="ac-role-form">
                                                <input type="hidden" name="csrf_token" value="<?= e($_SESSION['csrf_token']) ?>">
                                                <input type="hidden" name="id" value="<?= $id ?>">
                                                <input type="hidden" name="aksi" value="ubah_role">
                                                <select name="role" aria-label="Role <?= e($account['name']) ?>">
                                                    <?php foreach (['user','staff','admin'] as $r): ?>
                                                        <option value="<?= e($r) ?>" <?= $account['role'] === $r ? 'selected' : '' ?>><?= e(ucfirst($r)) ?></option>
                                                    <?php endforeach; ?>
                                                </select>
                                                <button type="submit" class="ac-button ac-button-alt">Simpan role</button>
                                            </form>
                                            <form method="post" onsubmit="return confirm('Ubah status akun ini?')">
                                                <input type="hidden" name="csrf_token" value="<?= e($_SESSION['csrf_token']) ?>">
                                                <input type="hidden" name="id" value="<?= $id ?>">
                                                <input type="hidden" name="aksi" value="ubah_status">
                                                <button type="submit" class="ac-button <?= $active ? 'ac-button-danger' : 'ac-button-alt' ?>"><?= $active ? 'Nonaktifkan' : 'Aktifkan' ?></button>
                                            </form>
                                        </div>
                                    <?php endif; ?>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            <?php endif; ?>
            <div class="ac-summary">
                <span class="ac-muted">Halaman <?= $page ?> dari <?= $pages ?> · Maksimal 20 akun per halaman</span>
                <div class="ac-pagination">
                    <?php if ($page > 1): ?><a class="ac-button ac-button-alt" href="<?= e(accountLink($page-1,$q,$roleFilter,$statusFilter)) ?>">Sebelumnya</a><?php endif; ?>
                    <?php if ($page < $pages): ?><a class="ac-button ac-button-alt" href="<?= e(accountLink($page+1,$q,$roleFilter,$statusFilter)) ?>">Berikutnya</a><?php endif; ?>
                </div>
            </div>
        </div>
        <div class="ac-links"><a class="ac-button ac-button-alt" href="admin_units.php">Kelola Unit</a></div>
    </div>
</section>
<?php include 'footer.php'; ?>
