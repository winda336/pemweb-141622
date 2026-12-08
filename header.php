<?php require_once __DIR__ . '/config.php';
$u = $_SESSION['u'] ?? null;
$st = in_array($u['role'] ?? '', ['staff', 'admin']); ?><!DOCTYPE html>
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
        <div class="wrap nav"><a class="logo" href="index.php">🌲 Lembah Raras</a><input type="checkbox" id="tog"><label
                for="tog" class="burger">☰</label>
            <nav class="menu"><a href="index.php">Beranda</a><a href="unit.php">Unit</a><a
                    href="artikel.php">Artikel</a><a href="status.php">Cek Status</a>
                <?php if ($u): ?><a href="profil.php">Profil</a><?php endif; ?><?php if ($st): ?><a
                        href="admin_units.php">Kelola Unit</a><?php endif; ?>
                <?php if ($u): ?><a class="btn" href="logout.php">Keluar</a><?php else: ?><a class="btn"
                        href="login.php">Masuk</a><?php endif; ?>
            </nav>
        </div>
    </header>