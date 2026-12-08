<?php require 'config.php';
$title = 'Daftar Unit';
$q = trim($_GET['q'] ?? '');
$kt = $_GET['kategori'] ?? '';
$ur = $_GET['urut'] ?? '';
$w = ['is_active=1'];
$p = [];
if ($q !== '') {
    $w[] = '(name LIKE ? OR description LIKE ?)';
    $p[] = "%$q%";
    $p[] = "%$q%";
}
if ($kt !== '') {
    $w[] = 'category=?';
    $p[] = $kt;
}
$o = ['murah' => 'price_per_night ASC', 'mahal' => 'price_per_night DESC'][$ur] ?? 'category,price_per_night';
$s = $pdo->prepare('SELECT * FROM units WHERE ' . implode(' AND ', $w) . " ORDER BY $o");
$s->execute($p);
$us = $s->fetchAll();
$cats = $pdo->query('SELECT DISTINCT category FROM units WHERE is_active=1 ORDER BY category')->fetchAll(PDO::FETCH_COLUMN);
include 'header.php'; ?>
<section>
    <div class="wrap">
        <h2>Daftar Unit</h2>
        <p class="sub">Cari dan filter unit sesuai kebutuhanmu.</p>
        <form method="get" class="grid" style="margin-bottom:24px;align-items:end"><label>Cari<input name="q"
                    value="<?= e($q) ?>" placeholder="Nama atau deskripsi"></label>
            <label>Kategori<select name="kategori">
                    <option value="">Semua</option><?php foreach ($cats as $c): ?>
                        <option value="<?= e($c) ?>" <?= $kt === $c ? 'selected' : '' ?>><?= e(ucfirst($c)) ?></option>
                    <?php endforeach; ?>
                </select></label>
            <label>Urutkan<select name="urut">
                    <option value="">Default</option>
                    <option value="murah" <?= $ur === 'murah' ? 'selected' : '' ?>>Harga termurah</option>
                    <option value="mahal" <?= $ur === 'mahal' ? 'selected' : '' ?>>Harga termahal</option>
                </select></label>
            <div><button class="btn">Terapkan</button> <a href="unit.php">Reset</a></div>
        </form>
        <div class="grid"><?php foreach ($us as $x): ?>
                <div class="card">
                    <div class="img" <?php if ($x['image_url']): ?>style="background:url('<?= e($x['image_url']) ?>') center/cover" <?php endif; ?>>
                    </div>
                    <div class="body">
                        <h3><?= e($x['name']) ?></h3>
                        <p class="meta">Kategori: <?= e($x['category']) ?> • <?= e($x['capacity']) ?> tamu</p>
                        <p class="harga"><?= rp($x['price_per_night']) ?> / malam</p>
                        <a class="btn" href="booking.php?unit=<?= $x['id'] ?>">Pesan</a> <a class="btn"
                            style="background:var(--hijau)" href="unit_detail.php?id=<?= $x['id'] ?>">Detail</a>
                    </div>
                </div><?php endforeach; ?>
        </div>
        <?php if (!$us): ?>
            <p>Tidak ada unit yang cocok dengan pencarianmu.</p><?php endif; ?>
    </div>
</section><?php include 'footer.php';