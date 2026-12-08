
<?php
require 'config.php';

$err = '';

if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (
        !isset($_POST['csrf_token']) ||
        !hash_equals($_SESSION['csrf_token'], $_POST['csrf_token'])
    ) {
        $err = 'Permintaan tidak valid. Muat ulang halaman.';
    } else {
        $email = trim($_POST['email'] ?? '');
        $password = $_POST['password'] ?? '';

        if (!filter_var($email, FILTER_VALIDATE_EMAIL) || $password === '') {
            $err = 'Email atau password salah.';
        } else {
            $s = $pdo->prepare(
                'SELECT * FROM users WHERE email = ? AND is_active = 1'
            );
            $s->execute([$email]);
            $r = $s->fetch();

            if ($r && password_verify($password, $r['password_hash'])) {
                session_regenerate_id(true);
                $_SESSION['csrf_token'] = bin2hex(random_bytes(32));

                $_SESSION['u'] = [
                    'id' => $r['id'],
                    'name' => $r['name'],
                    'role' => $r['role']
                ];

                if ($r['role'] === 'staff') {
                    header('Location: staff_dashboard.php');
                } elseif ($r['role'] === 'admin') {
                    header('Location: admin_accounts.php');
                } else {
                    header('Location: index.php');
                }
                exit;
            }

            $err = 'Email atau password salah.';
        }
    }
}

$title = 'Masuk';
include 'header.php';
?>

<style>
input[type="password"]::-ms-reveal,
input[type="password"]::-ms-clear {
    display: none;
}
</style>

<section>
    <div class="wrap">
        <div class="box">
            <h2>Masuk</h2>

            <?php if (isset($_GET['baru'])): ?>
                <div class="ok">Akun dibuat, silakan masuk.</div>
            <?php endif; ?>

            <?php if ($err): ?>
                <div class="err"><?= e($err) ?></div>
            <?php endif; ?>

            <form method="post">
                <!-- CSRF token harus berada di dalam form -->
                <input type="hidden" name="csrf_token"
                    value="<?= e($_SESSION['csrf_token']) ?>">

                <label>Email
                    <input type="email" name="email" required>
                </label>

                <label>Password
                    <div class="password-wrapper">
                        <input type="password" name="password"
                            id="loginPassword" required>

                        <button type="button" class="password-toggle"
                                onclick="togglePassword('loginPassword', this)"
                                aria-label="Lihat password">
                            <svg class="eye-icon" viewBox="0 0 24 24">
                                <path d="M2 12s3.6-7 10-7 10 7 10 7-3.6 7-10 7S2 12 2 12Z"/>
                                <circle cx="12" cy="12" r="3"/>
                            </svg>
                        </button>
                    </div>
                </label>

                <br>

                <button class="btn" type="submit">Masuk</button>
                <a href="register.php">Belum punya akun?</a>
            </form>
        </div>
    </div>
</section>

<script>
function togglePassword(id, button) {
    const password = document.getElementById(id);
    const visible = password.type === 'password';

    password.type = visible ? 'text' : 'password';

    button.innerHTML = visible
        ? '<svg class="eye-icon" viewBox="0 0 24 24"><path d="M3 3l18 18M10.6 10.6a2 2 0 002.8 2.8M9.9 5.2A10.8 10.8 0 0112 5c6.4 0 10 7 10 7a14 14 0 01-3.1 3.8M6.2 6.2C3.5 8 2 12 2 12s3.6 7 10 7c1.4 0 2.7-.3 3.8-.8"/></svg>'
        : '<svg class="eye-icon" viewBox="0 0 24 24"><path d="M2 12s3.6-7 10-7 10 7 10 7-3.6 7-10 7S2 12 2 12Z"/><circle cx="12" cy="12" r="3"/></svg>';

    button.setAttribute(
        'aria-label',
        visible ? 'Sembunyikan password' : 'Lihat password'
    );
}
</script>

<?php include 'footer.php'; ?>
