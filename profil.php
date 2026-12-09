<?php
require 'config.php';
need(['user', 'staff', 'admin']);

$id = $_SESSION['u']['id'];

$m = $pdo->prepare('SELECT name,email,phone FROM users WHERE id=?');
$m->execute([$id]);
$me = $m->fetch();

$q = $pdo->prepare('SELECT b.*,u.name un,c.status cs,c.refund_percent,c.refund_amount,c.staff_note FROM bookings b JOIN units u ON u.id=b.unit_id LEFT JOIN cancellations c ON c.booking_id=b.id WHERE b.user_id=? ORDER BY b.id DESC');
$q->execute([$id]);
$bk = $q->fetchAll();

$title = 'Profil Saya';
include 'header.php';
?>

<style>
    /* Tampilan kode booking dan ikon salin */
    .booking-code-copy {
        display: flex;
        align-items: center;
        gap: 8px;
        white-space: nowrap;
    }

    .booking-code-copy .copy-icon {
        display: inline-flex;
        align-items: center;
        justify-content: center;
        width: 32px;
        height: 32px;
        flex-shrink: 0;
        padding: 5px;
        margin: 0;
        background: transparent;
        color: #2F4A3A;
        border: none;
        border-radius: 6px;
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

    .copy-icon svg {
        width: 19px;
        height: 19px;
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

<section>
    <div class="wrap">
        <h2>Profil Saya</h2>

        <?php if (isset($_GET['batal'])): ?>
            <div class="ok">
                Pengajuan pembatalan terkirim, menunggu keputusan staff.
            </div>
        <?php endif; ?>

        <p>
            <b><?= e($me['name']) ?></b><br>
            <?= e($me['email']) ?> •
            <?= e($me['phone']) ?>
        </p>

        <br>

        <h3>Riwayat Booking</h3>

        <div style="overflow-x:auto">
            <table class="tbl">
                <tr>
                    <th>Kode Booking</th>
                    <th>Unit</th>
                    <th>Tanggal</th>
                    <th>Total</th>
                    <th>Status</th>
                    <th>Pembatalan</th>
                </tr>

                <?php foreach ($bk as $b): ?>
                    <tr>
                        <td>
                            <div class="booking-code-copy">
                                <b><?= e($b['booking_code']) ?></b>

                                <button
                                    type="button"
                                    class="copy-icon"
                                    data-code="<?= e($b['booking_code']) ?>"
                                    onclick="copyBooking(this)"
                                    title="Salin kode booking"
                                    aria-label="Salin kode booking"
                                >
                                    <svg viewBox="0 0 24 24"
                                         aria-hidden="true">
                                        <rect x="8" y="8"
                                              width="13" height="13"
                                              rx="2"/>
                                        <path d="M16 8V5a2 2 0 0 0-2-2H5a2 2 0 0 0-2 2v9a2 2 0 0 0 2 2h3"/>
                                    </svg>
                                </button>
                            </div>
                        </td>

                        <td>
                            <?= e($b['un']) ?>
                        </td>

                        <td>
                            <?= e($b['check_in']) ?> -
                            <?= e($b['check_out']) ?>
                        </td>

                        <td>
                            <?= rp($b['total_amount']) ?>
                        </td>

                        <td>
                            <?= e($b['status']) ?>
                        </td>

                        <td>
                            <?php if ($b['cs']): ?>

                                <?= e($b['cs']) ?>

                                <?php if ($b['cs'] === 'approved'): ?>
                                    (refund
                                    <?= $b['refund_percent'] ?>% =
                                    <?= rp($b['refund_amount']) ?>)
                                <?php endif; ?>

                                <?php if ($b['staff_note']): ?>
                                    <br>
                                    <small>
                                        <?= e($b['staff_note']) ?>
                                    </small>
                                <?php endif; ?>

                            <?php elseif (
                                file_exists('batal.php')
                                && $b['status'] === 'confirmed'
                                && strtotime($b['check_in']) > strtotime('today')
                            ): ?>

                                <a href="batal.php?kode=<?= urlencode($b['booking_code']) ?>">
                                    Ajukan batal
                                </a>

                            <?php else: ?>
                                -
                            <?php endif; ?>
                        </td>
                    </tr>
                <?php endforeach; ?>

                <?php if (!$bk): ?>
                    <tr>
                        <td colspan="6">
                            Belum ada booking.
                        </td>
                    </tr>
                <?php endif; ?>

            </table>
        </div>
    </div>
</section>

<script>
    async function copyBooking(button) {
        if (
            button.classList.contains('copied') ||
            button.dataset.copying === 'true'
        ) {
            return;
        }

        const originalIcon = button.innerHTML;
        const bookingCode = button.dataset.code;

        button.dataset.copying = 'true';

        try {
            await navigator.clipboard.writeText(bookingCode);

            // Ubah ikon salin menjadi centang
            button.innerHTML = `
                <svg viewBox="0 0 24 24" aria-hidden="true">
                    <path d="M5 12l4 4L19 6"/>
                </svg>
            `;

            button.classList.add('copied');
            button.title = 'Berhasil disalin';
            button.setAttribute(
                'aria-label',
                'Kode booking berhasil disalin'
            );

            // Kembali menjadi ikon salin setelah 2 detik
            setTimeout(() => {
                button.innerHTML = originalIcon;
                button.classList.remove('copied');
                button.title = 'Salin kode booking';
                button.setAttribute(
                    'aria-label',
                    'Salin kode booking'
                );
            }, 2000);

        } catch (error) {
            alert('Gagal menyalin kode booking. Silakan coba lagi.');
        } finally {
            delete button.dataset.copying;
        }
    }
</script>

<?php include 'footer.php'; ?>
