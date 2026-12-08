<?php
require 'config.php';

$err = '';

if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!hash_equals($_SESSION['csrf_token'], $_POST['csrf_token'] ?? '')) {
        $err = 'Permintaan tidak valid. Muat ulang halaman.';
    } else {
        $n = trim($_POST['name'] ?? '');
        $m = trim($_POST['email'] ?? '');
        $phone = trim($_POST['phone'] ?? '');
        $p = $_POST['password'] ?? '';

        if (
            $n === '' ||
            mb_strlen($n) > 100 ||
            !filter_var($m, FILTER_VALIDATE_EMAIL) ||
            mb_strlen($m) > 150 ||
            mb_strlen($phone) > 20 ||
            strlen($p) <6 || strlen($p) >72
        ) {
            $err = 'Periksa nama, email, telepon, dan password minimal 6 karakter.';
        } else {
            $c = $pdo->prepare('SELECT id FROM users WHERE email = ?');
            $c->execute([$m]);

            if ($c->fetch()) {
                $err = 'Email sudah terdaftar.';
            } else {
                $stmt = $pdo->prepare("
                    INSERT INTO users
                    (name, email, phone, password_hash, role, is_active)
                    VALUES (?, ?, ?, ?, 'user', 1)
                ");

                $stmt->execute([
                    $n,
                    $m,
                    $phone ?: null,
                    password_hash($p, PASSWORD_DEFAULT)
                ]);

                $_SESSION['csrf_token'] = bin2hex(random_bytes(32));

                header('Location: login.php?baru=1');
                exit;
            }
        }
    }
}

$title = 'Daftar';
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
            <h2>Daftar Akun</h2>

            <?php if ($err): ?>
                <div class="err"><?= e($err) ?></div>
            <?php endif; ?>

            <form method="post">
                <input type="hidden" name="csrf_token"
                value="<?= e($_SESSION['csrf_token']) ?>">
                
                <label>Nama
                    <input name="name" maxlength="100" required>
                </label>

                <label>Email
                    <input type="email" name="email" maxlength="150" required>
                </label>

                <label>Telepon
                    <input name="phone" maxlength="20">
                </label>

                <label>Password
                    <div class="password-wrapper">
                        <input type="password" name="password"
                            id="registerPassword" required minlength="6">

                        <button type="button" class="password-toggle"
                                onclick="togglePassword('registerPassword', this)"
                                aria-label="Lihat password">
                            <svg class="eye-icon" viewBox="0 0 24 24">
                                <path d="M2 12s3.6-7 10-7 10 7 10 7-3.6 7-10 7S2 12 2 12Z"/>
                                <circle cx="12" cy="12" r="3"/>
                            </svg>
                        </button>
                    </div>
                </label>

                <br>

                <button class="btn">Daftar</button>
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
