<?php require 'config.php';
$s = $pdo->prepare('SELECT * FROM units WHERE id=? AND is_active=1');
$s->execute([$_GET['id'] ?? 0]);
$x = $s->fetch();
if (!$x) {
    http_response_code(404);
    exit('Unit tidak ditemukan');
}
$title = $x['name'];
include 'header.php'; ?>
<section>
    <div class="wrap">
        <div class="card">
            <div class="img"
                style="height:260px;<?php if ($x['image_url']): ?>background:url('<?= e($x['image_url']) ?>') center/cover<?php endif; ?>">
            </div>
            <div class="body">
                <h2>
                    <?= e($x['name']) ?>
                </h2>
                <p class="meta">Kategori:
                    <?= e($x['category']) ?> •
                    <?= e($x['capacity']) ?> tamu • Stok
                    <?= e($x['total_units']) ?> unit
                </p>
                <p>
                    <?= nl2br(e($x['description'])) ?>
                </p>
                <p class="harga">
                    <?= rp($x['price_per_night']) ?> / malam
                </p>
                <a class="btn" href="booking.php?unit=<?= $x['id'] ?>">Pesan Sekarang</a> <a href="unit.php">← Kembali</a>
            </div>
        </div>
    </div>
</section>
<?php include 'footer.php';