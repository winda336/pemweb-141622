<?php
require 'config.php';
need(['user', 'staff', 'admin']);

$id = $_SESSION['u']['id'];

$m = $pdo->prepare('SELECT name,email,phone,password_hash FROM users WHERE id=? AND is_active=1');
$m->execute([$id]);
$me = $m->fetch();

if (!$me) {
    unset($_SESSION['u']);
    header('Location: login.php');
    exit;
}
if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}
$err = '';
$ok = $_SESSION['profile_flash'] ?? '';
unset($_SESSION['profile_flash']);
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $token = $_POST['csrf_token'] ?? '';
    if (!is_string($token) || !hash_equals($_SESSION['csrf_token'], $token)) {
        $err = 'Permintaan tidak valid. Muat ulang halaman.';
    } elseif (($_POST['action'] ?? '') === 'name') {
        $name = is_string($_POST['name'] ?? null) ? trim($_POST['name']) : '';
        if ($name === '' || mb_strlen($name) > 100) {
            $err = 'Nama wajib diisi, maksimal 100 karakter.';
        } else {
            $stmt = $pdo->prepare('UPDATE users SET name=? WHERE id=?');
            $stmt->execute([$name, $id]);
            $_SESSION['u']['name'] = $name;
            $_SESSION['profile_flash'] = 'Nama berhasil diperbarui.';
        }
    } elseif (($_POST['action'] ?? '') === 'password') {
        $old = $_POST['old_password'] ?? '';
        $new = $_POST['new_password'] ?? '';
        $confirm = $_POST['confirm_password'] ?? '';
        if (!is_string($old) || !is_string($new) || !is_string($confirm)) {
            $err = 'Input password tidak valid.';
        } elseif (!password_verify($old, $me['password_hash'])) {
            $err = 'Password saat ini tidak sesuai.';
        } elseif (strlen($new) < 6 || strlen($new) > 72 || strpos($new, "\0") !== false) {
            $err = 'Password baru harus 6–72 byte.';
        } elseif ($new !== $confirm) {
            $err = 'Konfirmasi password baru tidak cocok.';
        } elseif (password_verify($new, $me['password_hash'])) {
            $err = 'Gunakan password yang berbeda dari password saat ini.';
        } else {
            $stmt = $pdo->prepare('UPDATE users SET password_hash=? WHERE id=? AND password_hash=?');
            $stmt->execute([password_hash($new, PASSWORD_DEFAULT), $id, $me['password_hash']]);
            if ($stmt->rowCount() === 1) {
                session_regenerate_id(true);
                $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
                $_SESSION['profile_flash'] = 'Password berhasil diperbarui.';
            } else {
                $err = 'Password telah berubah. Silakan coba lagi.';
            }
        }
    } else {
        $err = 'Aksi tidak valid.';
    }
    if ($err === '') {
        header('Location: profil.php');
        exit;
    }
}

$q = $pdo->prepare('SELECT b.*,u.name un,c.status cs,c.refund_percent,c.refund_amount,c.staff_note FROM bookings b JOIN units u ON u.id=b.unit_id LEFT JOIN cancellations c ON c.booking_id=b.id WHERE b.user_id=? ORDER BY b.id DESC');
$q->execute([$id]);
$bk = $q->fetchAll();

$title = 'Profil Saya';
include 'header.php';
?>

<style>
    .profile-intro { color: #56645a; margin: 0 0 24px; }
    .profile-grid { display: grid; grid-template-columns: minmax(0, 1fr) minmax(0, 1.5fr); gap: 22px; align-items: start; margin-bottom: 32px; }
    .profile-card { background: #fff; border: 1px solid #e4e5dd; border-radius: 16px; padding: 24px; min-width: 0; box-shadow: 0 4px 16px #2e4a3a0a; }
    .profile-card h3 { margin: 0 0 14px; color: #2e4a3a; }
    .profile-avatar { display: grid; place-items: center; width: 76px; height: 76px; border-radius: 50%; background: #e3ebe1; color: #2e4a3a; margin: 0 auto 14px; }
    .profile-identity { text-align: center; overflow-wrap: anywhere; }
    .profile-role { display: inline-block; background: #e3ebe1; color: #2e4a3a; border-radius: 20px; padding: 4px 12px; font-size: .85rem; }
    .profile-data { margin: 20px 0 0; }
    .profile-data dt { font-size: .85rem; color: #56645a; margin-top: 14px; }
    .profile-data dd { margin: 4px 0 0; overflow-wrap: anywhere; }
    .profile-settings { display: grid; gap: 18px; min-width: 0; }
    .profile-card input { box-sizing: border-box; width: 100%; }
    .profile-card .btn { margin-top: 14px; }
    .profile-hint { font-size: .85rem; color: #56645a; margin: 8px 0; }
    @media (max-width: 720px) { .profile-grid { grid-template-columns: 1fr; } .profile-card { padding: 18px; } }


    .password-panel > summary { display: flex; align-items: center; gap: 14px; cursor: pointer; list-style: none; }
    .password-panel > summary::-webkit-details-marker { display: none; }
    .password-panel > summary:focus-visible { outline: 2px solid #2e4a3a; outline-offset: 5px; border-radius: 6px; }
    .password-panel .password-icon { display: grid; place-items: center; width: 44px; height: 44px; flex: 0 0 44px; border-radius: 12px; background: #e3ebe1; color: #2e4a3a; }
    .password-panel .password-heading { flex: 1; min-width: 0; }
    .password-panel .password-title { display: block; font-family: Georgia, serif; font-size: 1.2rem; font-weight: 700; color: #2e4a3a; }
    .password-panel .profile-hint { display: block; margin: 4px 0 0; }
    .password-panel .password-arrow { flex-shrink: 0; color: #2e4a3a; transition: transform .2s ease; }
    .password-panel[open] .password-arrow { transform: rotate(180deg); }
    .password-panel > form { margin-top: 20px; padding-top: 18px; border-top: 1px solid #e4e5dd; }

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

        <p class="profile-intro">Kelola informasi akun dan keamanan password Anda.</p>
        <?php if ($err): ?><div class="err" role="alert"><?= e($err) ?></div><?php endif; ?>
        <?php if ($ok): ?><div class="ok" role="status"><?= e($ok) ?></div><?php endif; ?>

        <div class="profile-grid">
            <aside class="profile-card">
                <div class="profile-identity">
                    <div class="profile-avatar" aria-hidden="true">
                        <svg width="38" height="38" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5"><circle cx="12" cy="8" r="4"/><path d="M4 21v-2a8 8 0 0 1 16 0v2"/></svg>
                    </div>
                    <h3><?= e($me['name']) ?></h3>
                    <span class="profile-role"><?= e(ucfirst($_SESSION['u']['role'])) ?></span>
                </div>
                <dl class="profile-data">
                    <dt>Nama lengkap</dt><dd><?= e($me['name']) ?></dd>
                    <dt>Email terdaftar</dt><dd><?= e($me['email']) ?></dd>
                    <dt>Nomor HP terdaftar</dt><dd><?= e($me['phone'] ?: 'Belum dicantumkan') ?></dd>
                </dl>
            </aside>
            <div class="profile-settings">
                <div class="profile-card">
                    <h3>Edit Profil</h3>
                    <form method="post">
                        <input type="hidden" name="csrf_token" value="<?= e($_SESSION['csrf_token']) ?>">
                        <input type="hidden" name="action" value="name">
                        <label>Nama lengkap<input name="name" maxlength="100" autocomplete="name" value="<?= e($me['name']) ?>" required></label>
                        <p class="profile-hint">Email dan nomor HP ditampilkan sesuai data pendaftaran.</p>
                        <button class="btn" type="submit">Simpan Perubahan</button>
                    </form>
                </div>
                <details class="profile-card password-panel"<?= $err !== '' && ($_POST['action'] ?? '') === 'password' ? ' open' : '' ?>>
                    <summary>
                        <span class="password-icon" aria-hidden="true"><svg width="23" height="23" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round"><rect x="4" y="11" width="16" height="10" rx="2"/><path d="M8 11V7a4 4 0 0 1 8 0v4M12 15v2"/></svg></span>
                        <span class="password-heading"><span class="password-title">Ubah Password</span><span class="profile-hint">Perbarui password untuk keamanan akun Anda.</span></span>
                        <svg class="password-arrow" aria-hidden="true" width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="m6 9 6 6 6-6"/></svg>
                    </summary>
                    <form method="post">
                        <input type="hidden" name="csrf_token" value="<?= e($_SESSION['csrf_token']) ?>">
                        <input type="hidden" name="action" value="password">
                        <label>Password saat ini<input type="password" name="old_password" autocomplete="current-password" required></label>
                        <label>Password baru<input type="password" name="new_password" autocomplete="new-password" minlength="6" maxlength="72" required></label>
                        <label>Konfirmasi password baru<input type="password" name="confirm_password" autocomplete="new-password" minlength="6" maxlength="72" required></label>
                        <label><input type="checkbox" style="width:auto" onchange="this.form.querySelectorAll('input[name$=_password]').forEach(el => el.type = this.checked ? 'text' : 'password')"> Tampilkan password</label>
                        <p class="profile-hint">Gunakan minimal 6 karakter; disarankan password yang panjang dan unik.</p>
                        <button class="btn" type="submit">Perbarui Password</button>
                    </form>
                </details>
            </div>
        </div>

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
