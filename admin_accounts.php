
<?php
require_once 'config.php';
need(['admin']);

$title = 'Manajemen Akun';

if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

$msg = '';
$err = '';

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

            if (strlen($password) < 6) {
                throw new Exception('Password minimal 6 karakter.');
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
                'Menambahkan akun ' . $email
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
                'Mengubah role menjadi ' . $role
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

// Ambil daftar akun.
$stmt = $pdo->prepare("
    SELECT id, name, email, phone, role, is_active, created_at
    FROM users
    ORDER BY created_at DESC
");

$stmt->execute();
$users = $stmt->fetchAll();

include 'header.php';
?>

<style>
.account-grid {
    display: grid;
    grid-template-columns: repeat(2, minmax(0, 1fr));
    gap: 20px;
    margin-top: 20px;
}

.account-card {
    margin: 0;
    padding: 22px;
    min-width: 0;
}

.account-card p {
    margin-bottom: 9px;
    overflow-wrap: anywhere;
}

@media (max-width: 700px) {
    .account-grid {
        grid-template-columns: 1fr;
    }
}
</style>

<section>
    <div class="wrap">
        <h2>Manajemen Akun</h2>
        <p>Kelola akun pengguna, staff, dan admin.</p>

        <?php if ($msg): ?>
            <div class="ok"><?= e($msg) ?></div>
        <?php endif; ?>

        <?php if ($err): ?>
            <div class="err"><?= e($err) ?></div>
        <?php endif; ?>

        <div class="box" style="margin-bottom:20px">
            <h3>Tambah Akun</h3>

            <form method="post">
                <input type="hidden" name="csrf_token"
                    value="<?= e($_SESSION['csrf_token']) ?>">
                <input type="hidden" name="aksi" value="tambah">

                <label>Nama
                    <input type="text" name="name" maxlength="100" required>
                </label>

                <label>Email
                    <input type="email" name="email" maxlength="150" required>
                </label>

                <label>Nomor Telepon
                    <input type="text" name="phone" maxlength="20">
                </label>

                <label>Password
                    <input type="password" name="password" minlength="6" required>
                </label>

                <label>Role
                    <select name="role" required>
                        <option value="user">User</option>
                        <option value="staff">Staff</option>
                        <option value="admin">Admin</option>
                    </select>
                </label>

                <button class="btn" type="submit">Tambah Akun</button>
            </form>
        </div>

        <h3>Daftar Akun</h3>

        <?php if (!$users): ?>
            <div class="box">Belum ada akun.</div>
        <?php else: ?>

            <div class="account-grid">
                <?php foreach ($users as $u): ?>
                    <div class="box account-card">

                        <h3><?= e($u['name']) ?></h3>

                        <p>Email: <?= e($u['email']) ?></p>
                        <p>Telepon: <?= e($u['phone'] ?: '-') ?></p>

                        <p>
                            Status:
                            <?= (int) $u['is_active'] === 1
                                ? 'Aktif'
                                : 'Nonaktif' ?>
                        </p>

                        <p>Dibuat: <?= e($u['created_at']) ?></p>

                        <form method="post" style="margin-bottom:10px">
                            <input type="hidden" name="csrf_token"
                                value="<?= e($_SESSION['csrf_token']) ?>">
                            <input type="hidden" name="id"
                                value="<?= (int) $u['id'] ?>">
                            <input type="hidden" name="aksi"
                                value="ubah_role">

                            <label>Role Akun
                                <select name="role">
                                    <option value="user"
                                        <?= $u['role'] === 'user' ? 'selected' : '' ?>>
                                        User
                                    </option>

                                    <option value="staff"
                                        <?= $u['role'] === 'staff' ? 'selected' : '' ?>>
                                        Staff
                                    </option>

                                    <option value="admin"
                                        <?= $u['role'] === 'admin' ? 'selected' : '' ?>>
                                        Admin
                                    </option>
                                </select>
                            </label>

                            <button class="btn" type="submit">
                                Simpan Role
                            </button>
                        </form>

                        <form method="post">
                            <input type="hidden" name="csrf_token"
                                value="<?= e($_SESSION['csrf_token']) ?>">
                            <input type="hidden" name="id"
                                value="<?= (int) $u['id'] ?>">
                            <input type="hidden" name="aksi"
                                value="ubah_status">

                            <button class="btn" type="submit"
                                onclick="return confirm('Ubah status akun ini?')">
                                <?= (int) $u['is_active'] === 1
                                    ? 'Nonaktifkan Akun'
                                    : 'Aktifkan Akun' ?>
                            </button>
                        </form>

                    </div>
                <?php endforeach; ?>
            </div>

        <?php endif; ?>

        <br>
        <a class="btn" href="admin_units.php">Kembali</a>
    </div>
</section>

<?php include 'footer.php'; ?>