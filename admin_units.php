<?php
require 'config.php';
need(['staff', 'admin']);

$msg = $_SESSION['unit_flash'] ?? '';
unset($_SESSION['unit_flash']);
$err = '';

function logUnitAction($pdo, $action, $id, $description) {
    $log = $pdo->prepare("INSERT INTO audit_logs (user_id, action, entity_type, entity_id, description, ip_address) VALUES (?, ?, 'unit', ?, ?, ?)");
    $log->execute([$_SESSION['u']['id'], $action, $id, $description, $_SERVER['REMOTE_ADDR'] ?? null]);
}

if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    try {
        if (!hash_equals($_SESSION['csrf_token'], $_POST['csrf_token'] ?? '')) {
            throw new Exception('Permintaan tidak valid. Muat ulang halaman.');
        }

        $pdo->beginTransaction();

        if (isset($_POST['hapus'])) {
            $id = filter_var($_POST['hapus'], FILTER_VALIDATE_INT);

            if (!$id || $id < 1) {
                throw new Exception('ID unit tidak valid.');
            }

            $cek = $pdo->prepare('SELECT name FROM units WHERE id = ? FOR UPDATE');
            $cek->execute([$id]);
            $unit = $cek->fetch();
            if (!$unit) {
                throw new Exception('Unit tidak ditemukan.');
            }
            $cek = $pdo->prepare('SELECT COUNT(*) FROM bookings WHERE unit_id = ?');
            $cek->execute([$id]);
            if ((int) $cek->fetchColumn() > 0) {
                throw new Exception('Unit memiliki riwayat booking. Nonaktifkan melalui Ubah, bukan hapus.');
            }

            $stmt = $pdo->prepare('DELETE FROM units WHERE id = ?');
            $stmt->execute([$id]);

            if ($stmt->rowCount()) {
                logUnitAction($pdo, 'delete_unit', $id, 'Menghapus unit: ' . $unit['name']);
            }
            $msg = $stmt->rowCount() ? 'Unit berhasil dihapus.' : 'Unit tidak ditemukan.';

        } else {
            $id = trim($_POST['id'] ?? '');
            $nama = trim($_POST['name'] ?? '');
            $kategori = trim($_POST['category'] ?? '');
            $deskripsi = trim($_POST['description'] ?? '');
            $kapasitas = filter_var($_POST['capacity'] ?? null, FILTER_VALIDATE_INT);
            $stok = filter_var($_POST['total_units'] ?? null, FILTER_VALIDATE_INT);
            $harga = $_POST['price'] ?? '';
            $aktif = isset($_POST['aktif']) ? 1 : 0;

            if ($nama === '' || mb_strlen($nama) > 100) {
                throw new Exception('Nama unit wajib diisi, maksimal 100 karakter.');
            }

            $kategoriPilihan = ['dome', 'cabin', 'treehouse'];

            if (!in_array($kategori, $kategoriPilihan, true)) {
                throw new Exception('Silakan pilih kategori unit yang tersedia.');
            }

            if ($kapasitas === false || $kapasitas < 1) {
                throw new Exception('Kapasitas minimal 1 orang.');
            }

            if ($stok === false || $stok < 0) {
                throw new Exception('Stok tidak boleh negatif.');
            }

            if ($harga === '' || !is_numeric($harga) || (float)$harga < 0) {
                throw new Exception('Harga harus berupa angka dan tidak boleh negatif.');
            }

            if (mb_strlen($deskripsi) > 10000) {
                throw new Exception('Deskripsi terlalu panjang.');
            }

            $harga = (float)$harga;

            if ($id !== '') {
                $id = filter_var($id, FILTER_VALIDATE_INT);

                if (!$id || $id < 1) {
                    throw new Exception('ID unit tidak valid.');
                }

                $cek = $pdo->prepare('SELECT id FROM units WHERE id = ? FOR UPDATE');
                $cek->execute([$id]);

                if (!$cek->fetch()) {
                    throw new Exception('Unit tidak ditemukan.');
                }

                $stmt = $pdo->prepare("
                    UPDATE units
                    SET name = ?, category = ?, description = ?,
                        capacity = ?, total_units = ?,
                        price_per_night = ?, is_active = ?
                    WHERE id = ?
                ");

                $stmt->execute([
                    $nama, $kategori, $deskripsi,
                    $kapasitas, $stok, $harga, $aktif, $id
                ]);

                logUnitAction($pdo, 'update_unit', $id, 'Memperbarui unit: ' . $nama);
                $msg = 'Unit berhasil diperbarui.';

            } else {
                $stmt = $pdo->prepare("
                    INSERT INTO units
                    (name, category, description, capacity,
                     total_units, price_per_night, is_active)
                    VALUES (?, ?, ?, ?, ?, ?, ?)
                ");

                $stmt->execute([
                    $nama, $kategori, $deskripsi,
                    $kapasitas, $stok, $harga, $aktif
                ]);

                $newId = (int) $pdo->lastInsertId();
                logUnitAction($pdo, 'create_unit', $newId, 'Menambahkan unit: ' . $nama);
                $msg = 'Unit berhasil ditambahkan.';
            }
        }

        $pdo->commit();
        $_SESSION['unit_flash'] = $msg;
        header('Location: admin_units.php');
        exit;
    } catch (PDOException $e) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        error_log($e->getMessage());
        $err = 'Data gagal disimpan. Periksa kembali data unit.';
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        $err = $e instanceof Exception ? $e->getMessage() : 'Terjadi kesalahan saat memproses unit.';
    }
}


$ed = [
    'id' => '',
    'name' => '',
    'category' => '',
    'description' => '',
    'capacity' => 2,
    'total_units' => 1,
    'price_per_night' => 0,
    'is_active' => 1
];

if (isset($_GET['edit'])) {
    $s = $pdo->prepare('SELECT * FROM units WHERE id=?');
    $s->execute([$_GET['edit']]);
    $ed = $s->fetch() ?: $ed;
}

$us = $pdo->query('SELECT * FROM units ORDER BY id')->fetchAll();
$title = 'Kelola Unit';
include 'header.php';
?>

<style>
.units-admin .au-table-scroll { overflow-x: auto; background: #fff; border: 1px solid #e6e5dc; border-radius: 14px; }
.units-admin .tbl { width: 100%; min-width: 660px; border-collapse: collapse; }
.units-admin .tbl th, .units-admin .tbl td { padding: 12px; text-align: left; }
.units-admin .tbl th { background: #e8eee7; color: #2f4a3a; }
.units-admin .au-actions { display: flex; align-items: center; gap: 8px; white-space: nowrap; }
.units-admin .au-edit, .units-admin .au-delete { display: inline-block; font: inherit; font-size: .85rem; font-weight: 600; padding: 7px 12px; border-radius: 8px; text-decoration: none; cursor: pointer; }
.units-admin .au-edit { color: #2f4a3a; background: #e8eee7; }
.units-admin .au-delete { color: #922f2f; border: 1px solid #e3c7c7; background: #fff; }
.units-admin .au-form { width: 100%; max-width: 760px; margin: 0 auto; }
.units-admin .au-form input:not([type=checkbox]), .units-admin .au-form select, .units-admin .au-form textarea { width: 100%; box-sizing: border-box; }
.units-admin .au-form .au-buttons { display: flex; flex-wrap: wrap; align-items: center; gap: 12px; }
</style>
<section class="units-admin">
    <div class="wrap">
        <h2>Kelola Unit</h2>

        <?php if ($msg): ?>
            <div class="ok"><?= e($msg) ?></div>
        <?php endif; ?>

        <?php if ($err): ?>
            <div class="err" role="alert"><?= e($err) ?></div>
        <?php endif; ?>

        <div class="au-table-scroll" tabindex="0" aria-label="Daftar unit, dapat digulir">
            <table class="tbl">
                <tr>
                    <th>Nama</th>
                    <th>Kategori</th>
                    <th>Stok</th>
                    <th>Tarif</th>
                    <th>Aktif</th>
                    <th></th>
                </tr>

                <?php foreach ($us as $x): ?>
                    <tr>
                        <td><?= e($x['name']) ?></td>
                        <td><?= e($x['category']) ?></td>
                        <td><?= $x['total_units'] ?></td>
                        <td><?= rp($x['price_per_night']) ?></td>
                        <td><?= $x['is_active'] ? 'Ya' : 'Tidak' ?></td>
                        <td>
                            <div class="au-actions">
                            <a class="au-edit" href="?edit=<?= (int) $x['id'] ?>#form-unit">Ubah</a>
                            <form method="post" style="display:inline" onsubmit="return confirm('Hapus?')">
                                <input type="hidden" name="csrf_token" value="<?= e($_SESSION['csrf_token']) ?>">
                                <button class="au-delete" name="hapus" value="<?= (int) $x['id'] ?>">Hapus</button>
                            </form>
                            </div>
                        </td>
                    </tr>
                <?php endforeach; ?>
            </table>
        </div>

        <br>

        <div class="box au-form" id="form-unit">
            <h3><?= $ed['id'] ? 'Ubah' : 'Tambah' ?> Unit</h3>

            <form method="post">
                <input type="hidden" name="csrf_token" 
                value="<?= e($_SESSION['csrf_token']) ?>">

                <input type="hidden" name="id" value="<?= e($ed['id']) ?>">
                
                <label>Nama
                    <input name="name" value="<?= e($ed['name']) ?>" required>
                </label>

                <label>Kategori
                    <select name="category" required>
                        <option value="" disabled <?= $ed['category'] === '' ? 'selected' : '' ?>>Pilih Kategori</option>

                        <option value="dome" <?= $ed['category'] === 'dome' ? 'selected' : '' ?>>
                            Dome
                        </option>

                        <option value="cabin" <?= $ed['category'] === 'cabin' ? 'selected' : '' ?>>
                            Cabin
                        </option>

                        <option value="treehouse" <?= $ed['category'] === 'treehouse' ? 'selected' : '' ?>>
                            Treehouse
                        </option>
                    </select>
                </label>

                <label>Deskripsi
                    <textarea name="description"><?= e($ed['description']) ?></textarea>
                </label>

                <label>Kapasitas
                    <input type="number" name="capacity" min="1" required value="<?= e($ed['capacity']) ?>">
                </label>

                <label>Stok unit
                    <input type="number" name="total_units" min="0" required value="<?= e($ed['total_units']) ?>">
                </label>

                <label>Tarif / malam
                    <input type="number" name="price" min="0" step="0.01" required value="<?= e($ed['price_per_night']) ?>">
                </label>

                <label>
                    <input type="checkbox" name="aktif" <?= $ed['is_active'] ? 'checked' : '' ?>>
                    Tampil di katalog
                </label>

                <br>
                <div class="au-buttons">
                    <button class="btn" type="submit">Simpan</button>
                    <?php if ($ed['id']): ?><a href="admin_units.php#form-unit">Batal ubah</a><?php endif; ?>
                </div>
            </form>
        </div>
    </div>
</section>

<?php include 'footer.php'; ?>
