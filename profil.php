<?php require 'config.php';
need(['user', 'staff', 'admin']);
$id = $_SESSION['u']['id'];
$m = $pdo->prepare('SELECT name,email,phone FROM users WHERE id=?');
$m->execute([$id]);
$me = $m->fetch();
$q = $pdo->prepare('SELECT b.*,u.name un,c.status cs,c.refund_percent,c.refund_amount,c.staff_note FROM bookings b JOIN units u ON u.id=b.unit_id LEFT JOIN cancellations c ON c.booking_id=b.id WHERE b.user_id=? ORDER BY b.id DESC');
$q->execute([$id]);
$bk = $q->fetchAll();
$title = 'Profil Saya';
include 'header.php'; ?>
<section>
    <div class="wrap">
        <h2>Profil Saya</h2>
        <?php if (isset($_GET['batal'])): ?>
            <div class="ok">Pengajuan pembatalan terkirim, menunggu keputusan staff.</div>
        <?php endif; ?>
        <p><b>
                <?= e($me['name']) ?>
            </b><br>
            <?= e($me['email']) ?> •
            <?= e($me['phone']) ?>
        </p><br>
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
                        <td><b>
                                <?= e($b['booking_code']) ?>
                            </b><br><button type="button" onclick="salin('<?= e($b['booking_code']) ?>',this)">Salin</button>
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
                                <?php if ($b['cs'] === 'approved'): ?> (refund
                                    <?= $b['refund_percent'] ?>% =
                                    <?= rp($b['refund_amount']) ?>)
                                <?php endif; ?>
                                <?php if ($b['staff_note']): ?><br><small>
                                        <?= e($b['staff_note']) ?>
                                    </small>
                                <?php endif; ?>
                            <?php elseif (file_exists('batal.php') && $b['status'] === 'confirmed' && strtotime($b['check_in']) > strtotime('today')): ?><a
                                    href="batal.php?kode=<?= e($b['booking_code']) ?>">Ajukan batal</a>
                            <?php else: ?>-
                            <?php endif; ?>
                        </td>
                    </tr>
                <?php endforeach; ?>
                <?php if (!$bk): ?>
                    <tr>
                        <td colspan="6">Belum ada booking.</td>
                    </tr>
                <?php endif; ?>
            </table>
        </div>
    </div>
</section>
<?php include 'footer.php';