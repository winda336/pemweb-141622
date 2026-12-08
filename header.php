
<?php
require_once __DIR__ . '/config.php';

$u = $_SESSION['u'] ?? null;
$role = $u['role'] ?? '';
?>
<!DOCTYPE html>
<html lang="id">

<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width,initial-scale=1">
    <title><?= e($title ?? 'Lembah Raras Glamping') ?></title>

    <link href="https://fonts.googleapis.com/css2?family=Fraunces:wght@600;700&family=Poppins:wght@400;600&display=swap"
        rel="stylesheet">
    <link rel="stylesheet" href="css/style.css">
</head>

<body>

    <header>
        <div class="wrap nav">
            <a class="logo" href="index.php">&#127794; Lembah Raras</a>

            <input type="checkbox" id="tog">
            <label for="tog" class="burger">&#9776;</label>

            <nav class="menu">
                <a href="index.php">Beranda</a>
                <a href="unit.php">Unit</a>
                <a href="artikel.php">Artikel</a>
                <a href="status.php">Cek Status</a>

                <?php if ($u && file_exists(__DIR__ . '/profil.php')): ?>
                    <a href="profil.php">Profil</a>
                <?php endif; ?>

                <?php if ($role === 'staff'): ?>
                    <a href="staff_dashboard.php">Dashboard Staff</a>
                    <a href="staff_cancellations.php">Pembatalan</a>
                    <a href="admin_units.php">Kelola Unit</a>
                <?php endif; ?>

                <?php if ($role === 'admin'): ?>
                    <a href="admin_accounts.php">Manajemen Akun</a>
                    <a href="admin_audit_logs.php">Audit Log</a>
                    <a href="admin_units.php">Kelola Unit</a>
                <?php endif; ?>

                <?php if ($u): ?>
                    <a class="btn" href="logout.php">
                        Keluar (<?= e($u['name']) ?>)
                    </a>
                <?php else: ?>
                    <a class="btn" href="login.php">Masuk</a>
                <?php endif; ?>
            </nav>
        </div>
    </header>
