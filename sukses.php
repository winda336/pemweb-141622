
<?php
require __DIR__ . '/config.php';
require __DIR__ . '/availability.php';
cekKoneksi();

$kode = strtoupper(trim($_GET['kode'] ?? ''));
$b = $kode !== '' ? ambilBooking($pdo, $kode) : null;

$bayar = null;
if ($b) {
    $s = $pdo->prepare("SELECT method, status, reference, paid_at FROM payments WHERE booking_id = ? ORDER BY id DESC LIMIT 1");
    $s->execute([$b['id']]);
    $bayar = $s->fetch(PDO::FETCH_ASSOC) ?: null;
}

include __DIR__ . '/header.php';
gayaBooking();
?>

<style>
    .booking-code-copy {
        display: flex;
        align-items: center;
        flex-wrap: wrap;
        gap: 10px;
        margin: 8px 0 16px;
    }

    .booking-code-copy .bk-kode {
        margin: 0;
    }

    .booking-code-copy .copy-icon {
        display: inline-flex;
        align-items: center;
        justify-content: center;
        width: 36px;
        height: 36px;
        flex-shrink: 0;
        padding: 6px;
        margin: 0;
        background: transparent;
        color: #2F4A3A;
        border: none;
        border-radius: 8px;
        box-shadow: none;
        cursor: pointer;
        transition: background .2s, color .2s;
    }

    .booking-code-copy .copy-icon:hover {
        background: #E3EBE1;
    }

    .booking-code-copy .copy-icon:focus-visible {
        outline: 2px solid #2F4A3A;
        outline-offset: 2px;
    }

    .booking-code-copy .copy-icon svg {
        width: 22px;
        height: 22px;
        fill: none;
        stroke: currentColor;
        stroke-width: 1.8;
        stroke-linecap: round;
        stroke-linejoin: round;
    }

    .booking-code-copy .copy-icon.copied {
        color: #239447;
        background: #E3EBE1;
    }
</style>

<div class="bk-wrap">

    <?php if (!$b): ?>

        <h2>Booking tidak ditemukan</h2>
        <p><a href="booking.php">Buat booking baru</a></p>

    <?php elseif ($b['status'] === 'pending'): ?>

        <h2>Pembayaran belum selesai</h2>

        <div class="bk-err">
            Booking <?= e($b['booking_code']) ?> masih menunggu pembayaran.
        </div>

        <p>
            <a class="tombol"
               href="bayar.php?kode=<?= urlencode($b['booking_code']) ?>">
                Lanjut bayar
            </a>
        </p>

    <?php else: ?>

        <h2>Booking berhasil</h2>

        <div class="bk-ok">
            Terima kasih, <?= e($b['guest_name']) ?>.
            Pembayaran sudah kami terima.
        </div>

        <div>Kode booking kamu:</div>

        <div class="booking-code-copy">

            <div class="bk-kode" id="kode-booking">
                <?= e($b['booking_code']) ?>
            </div>

            <button type="button"
                    class="copy-icon"
                    id="btn-salin"
                    title="Salin kode booking"
                    aria-label="Salin kode booking">

                <svg viewBox="0 0 24 24" aria-hidden="true">
                    <rect x="8" y="8"
                          width="13" height="13"
                          rx="2"/>
                    <path d="M16 8V5a2 2 0 0 0-2-2H5a2 2 0 0 0-2 2v9a2 2 0 0 0 2 2h3"/>
                </svg>

            </button>

        </div>

        <p>
            <strong>Simpan kode ini</strong> untuk cek status booking
            (bersama email atau nomor telepon yang kamu isi).
            Kode juga tersimpan di
            <a href="profil.php">halaman Profil</a>.
        </p>

        <table class="bk-tabel">
            <tr>
                <td>Unit</td>
                <td>
                    <?= e($b['unit_name']) ?> x
                    <?= (int) $b['qty_units'] ?>
                </td>
            </tr>

            <tr>
                <td>Check-in</td>
                <td><?= e($b['check_in']) ?></td>
            </tr>

            <tr>
                <td>Check-out</td>
                <td>
                    <?= e($b['check_out']) ?>
                    (<?= (int) $b['nights'] ?> malam)
                </td>
            </tr>

            <tr>
                <td>Asuransi</td>
                <td><?= $b['has_insurance'] ? 'Ya' : 'Tidak' ?></td>
            </tr>

            <tr>
                <td>Total</td>
                <td><?= e(rp($b['total_amount'])) ?></td>
            </tr>

            <tr>
                <td>Status</td>
                <td><?= e(labelStatus($b['status'])) ?></td>
            </tr>

            <?php if ($bayar): ?>
                <tr>
                    <td>Referensi bayar</td>
                    <td><?= e($bayar['reference']) ?></td>
                </tr>
            <?php endif; ?>

        </table>

        <p>
            <a class="tombol" href="status.php">
                Cek status booking
            </a>

            <a class="tombol" href="profil.php">
                Lihat di profil
            </a>

            <a class="tombol" href="index.php">
                Kembali ke beranda
            </a>
        </p>

        <script>
            document.getElementById('btn-salin')
                .addEventListener('click', async function () {

                    const btn = this;

                    if (
                        btn.classList.contains('copied') ||
                        btn.dataset.copying === 'true'
                    ) {
                        return;
                    }

                    const teks = document
                        .getElementById('kode-booking')
                        .textContent.trim();

                    const originalIcon = btn.innerHTML;

                    btn.dataset.copying = 'true';

                    try {
                        if (navigator.clipboard && window.isSecureContext) {
                            await navigator.clipboard.writeText(teks);
                        } else {
                            const x = document.createElement('textarea');

                            x.value = teks;
                            x.style.position = 'fixed';
                            x.style.opacity = '0';

                            document.body.appendChild(x);
                            x.select();

                            let berhasil;

                            try {
                                berhasil = document.execCommand('copy');
                            } finally {
                                x.remove();
                            }

                            if (!berhasil) {
                                throw new Error('Gagal menyalin');
                            }
                        }

                        // Ubah ikon salin menjadi centang
                        btn.innerHTML = `
                            <svg viewBox="0 0 24 24" aria-hidden="true">
                                <path d="M5 12l4 4L19 6"/>
                            </svg>
                        `;

                        btn.classList.add('copied');
                        btn.title = 'Berhasil disalin';
                        btn.setAttribute(
                            'aria-label',
                            'Kode booking berhasil disalin'
                        );

                        // Kembali menjadi ikon salin setelah 2 detik
                        setTimeout(() => {
                            btn.innerHTML = originalIcon;
                            btn.classList.remove('copied');
                            btn.title = 'Salin kode booking';
                            btn.setAttribute(
                                'aria-label',
                                'Salin kode booking'
                            );
                        }, 2000);

                    } catch (error) {
                        alert('Gagal menyalin kode booking. Silakan coba lagi.');
                    } finally {
                        delete btn.dataset.copying;
                    }
                });
        </script>

    <?php endif; ?>

</div>

<?php include __DIR__ . '/footer.php'; ?>
