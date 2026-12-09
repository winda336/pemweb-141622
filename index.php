
<?php
require "config.php";
$title = "Lembah Raras Glamping";
include "header.php";
?>

<style>
    /* Layout Cara Reservasi */
    .grid.langkah {
        display: grid;
        grid-template-columns: repeat(4, minmax(0, 1fr));
        gap: 20px;
        align-items: stretch;
    }

    .grid.langkah .card {
        height: 100%;
        box-sizing: border-box;
    }

    /* Tampilan tablet */
    @media (max-width: 900px) {
        .grid.langkah {
            grid-template-columns: repeat(2, minmax(0, 1fr));
        }
    }

    /* Tampilan HP */
    @media (max-width: 480px) {
        .grid.langkah {
            grid-template-columns: 1fr;
        }
    }
</style>

<div class="hero">
    <div class="wrap">
        <h1>Tentrem ing Lembah, Raras ing Ati</h1>
        <p>Pilih dome, cabin, atau treehouse. Cek ketersediaan, booking online, dan bayar dalam beberapa menit.</p>

        <a class="btn" href="unit.php">Lihat Unit</a>
        <a class="btn alt" href="status.php">Cek Status Booking</a>
    </div>
</div>

<?php
$kat = $pdo->query("
    SELECT category,
           COUNT(*) n,
           MIN(price_per_night) p,
           MAX(image_url) img
    FROM units
    WHERE is_active = 1
    GROUP BY category
    ORDER BY p
")->fetchAll();
?>

<!-- Pilihan Unit -->
<section>
    <div class="wrap">
        <h2>Pilihan Unit</h2>
        <p class="sub">Pilih tipe unit favoritmu, lalu lihat detailnya.</p>

        <div class="grid">
            <?php foreach ($kat as $k): ?>
                <div class="card">
                    <div class="img"
                        <?php if ($k['img']): ?>
                            style="background:url('<?= e($k['img']) ?>') center/cover"
                        <?php endif; ?>>
                    </div>

                    <div class="body">
                        <h3><?= e(ucfirst($k['category'])) ?></h3>

                        <p class="meta">
                            <?= $k['n'] ?> pilihan unit
                        </p>

                        <p class="harga">
                            Harga mulai dari <?= rp($k['p']) ?> / malam
                        </p>

                        <a class="btn"
                            href="unit.php?kategori=<?= e($k['category']) ?>">
                            Detail
                        </a>
                    </div>
                </div>
            <?php endforeach; ?>
        </div>
    </div>
</section>

<!-- Paket dan Perlindungan -->
<section class="alt-bg">
    <div class="wrap">
        <h2>Paket &amp; Perlindungan</h2>
        <p class="sub">Tambahkan asuransi untuk jaminan refund jika rencana berubah.</p>

        <div class="grid">
            <div class="card">
                <div class="body">
                    <h3>Tanpa Asuransi</h3>
                    <p>refund tidak berlaku untuk pembatalan yang dilakukan tanpa menggunakan asuransi</p>
                </div>
            </div>

            <div class="card">
                <div class="body">
                    <h3>Dengan Asuransi</h3>
                    <p>Batal lebih dari 3 hari sebelum check-in: refund 100%. Batal 3 hari atau kurang: refund 50%.</p>
                </div>
            </div>
        </div>
    </div>
</section>

<!-- Cara Reservasi -->
<section>
    <div class="wrap">
        <h2>Cara Reservasi</h2>
        <p class="sub">Empat langkah saja.</p>

        <div class="grid langkah">
            <div class="card">
                <h3>Pilih Unit</h3>
                <p>Tentukan tipe unit dan tanggal menginap.</p>
            </div>

            <div class="card">
                <h3>Isi Data</h3>
                <p>Masukkan data kontak dan pilih asuransi.</p>
            </div>

            <div class="card">
                <h3>Bayar</h3>
                <p>Lakukan pembayaran untuk mengonfirmasi reservasi.</p>
            </div>

            <div class="card">
                <h3>Simpan Kode</h3>
                <p>Pakai kode booking untuk cek status.</p>
            </div>
        </div>
    </div>
</section>

<?php include "footer.php"; ?>
