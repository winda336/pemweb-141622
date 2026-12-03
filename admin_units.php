<?php
require 'config.php';
need(['staff', 'admin']);

$msg = '';
$err = '';

if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    try {
        if (!hash_equals($_SESSION['csrf_token'], $_POST['csrf_token'] ?? '')) {
            throw new Exception('Permintaan tidak valid. Muat ulang halaman.');
        }

        if (isset($_POST['hapus'])) {
            $id = filter_var($_POST['hapus'], FILTER_VALIDATE_INT);

            if (!$id || $id < 1) {
                throw new Exception('ID unit tidak valid.');
            }

            $stmt = $pdo->prepare('DELETE FROM units WHERE id = ?');
            $stmt->execute([$id]);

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

                $cek = $pdo->prepare('SELECT id FROM units WHERE id = ?');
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

                $msg = 'Unit berhasil ditambahkan.';
            }
        }

    } catch (PDOException $e) {
        $err = 'Data gagal disimpan. Periksa kembali data unit.';
    } catch (Throwable $e) {
        $err = $e->getMessage();
    }
}


$ed = [
    'id' => '',
    'name' => '',
    'category' => 'dome',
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

<section>
    <div class="wrap">
        <h2>Kelola Unit</h2>

        <?php if ($msg): ?>
            <div class="ok"><?= e($msg) ?></div>
        <?php endif; ?>

        <div style="overflow-x:auto">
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
                            <a href="?edit=<?= $x['id'] ?>">Ubah</a>
                            <form method="post" style="display:inline" onsubmit="return confirm('Hapus?')">
                                <input type="hidden" name="csrf_token" value="<?= e($_SESSION['csrf_token']) ?>">
                                <button name="hapus" value="<?= $x['id'] ?>">Hapus</button>
                            </form>
                        </td>
                    </tr>
                <?php endforeach; ?>
            </table>
        </div>

        <br>

        <div class="box">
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
                        <option value="">-- Pilih Kategori --</option>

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
                    <input type="number" name="capacity" value="<?= e($ed['capacity']) ?>">
                </label>

                <label>Stok unit
                    <input type="number" name="total_units" value="<?= e($ed['total_units']) ?>">
                </label>

                <label>Tarif / malam
                    <input type="number" name="price" value="<?= e($ed['price_per_night']) ?>">
                </label>

                <label>
                    <input type="checkbox" name="aktif" <?= $ed['is_active'] ? 'checked' : '' ?>>
                    Tampil di katalog
                </label>

                <br>
                <button class="btn">Simpan</button>
            </form>
        </div>
    </div>
</section>

<?php include 'footer.php'; ?>
