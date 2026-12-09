<?php
require_once __DIR__ . '/config.php';

$u = $_SESSION['u'] ?? null;
$role = $u['role'] ?? '';
$lrManagement = in_array($role, ['staff', 'admin'], true);
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width,initial-scale=1">
    <title><?= e($title ?? 'Lembah Raras Glamping') ?></title>
    <link href="https://fonts.googleapis.com/css2?family=Fraunces:wght@600;700&family=Poppins:wght@400;600&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="css/style.css">
    <?php if ($lrManagement): ?>
    <style>
        /* Hanya berlaku untuk navigasi Admin dan Staff. */
        .lr-management-header .nav {
            position: relative;
            height: auto;
            min-height: 68px;
            gap: 18px;
        }
        .lr-management-header .logo {
            flex: 0 0 auto;
            white-space: nowrap;
        }
        .lr-management-header .menu {
            align-items: center;
            gap: 15px;
            font-size: .88rem;
        }
        .lr-management-header .menu > a,
        .lr-management-header .lr-nav-group > summary {
            white-space: nowrap;
        }
        .lr-management-header .lr-nav-group {
            position: relative;
        }
        .lr-management-header .lr-nav-group > summary {
            display: flex;
            align-items: center;
            gap: 7px;
            cursor: pointer;
            list-style: none;
            padding: 9px 0;
        }
        .lr-management-header .lr-nav-group > summary::-webkit-details-marker { display: none; }
        .lr-management-header .lr-nav-group > summary::after {
            content: '';
            display: block;
            width: 7px;
            height: 7px;
            border-right: 1.5px solid currentColor;
            border-bottom: 1.5px solid currentColor;
            transform: rotate(45deg);
            margin-top: -4px;
        }
        .lr-management-header .lr-nav-group[open] > summary::after {
            transform: rotate(225deg);
            margin-top: 3px;
        }
        .lr-management-header .lr-nav-panel {
            position: absolute;
            right: 0;
            top: 100%;
            width: max-content;
            min-width: 205px;
            padding: 7px;
            background: #fff;
            color: #2F4A3A;
            border: 1px solid #e3ebe1;
            border-radius: 12px;
            box-shadow: 0 8px 24px rgba(0,0,0,.15);
        }
        .lr-management-header .lr-nav-panel a {
            display: block;
            padding: 10px 12px;
            border-radius: 7px;
        }
        .lr-management-header .lr-nav-panel a:hover,
        .lr-management-header .lr-nav-panel a:focus-visible {
            color: #2F4A3A;
            background: #E3EBE1;
        }
        .lr-management-header .lr-logout { padding: 9px 17px; }
        .lr-management-header a:focus-visible,
        .lr-management-header summary:focus-visible,
        .lr-management-header #tog:focus-visible + .burger {
            outline: 2px solid #F2C9A8;
            outline-offset: 3px;
        }
        @media (max-width: 1050px) {
            .lr-management-header #tog {
                display: block;
                position: absolute;
                width: 1px;
                height: 1px;
                opacity: 0;
            }
            .lr-management-header .burger {
                display: block;
                cursor: pointer;
                font-size: 1.6rem;
                margin: 0;
                padding: 5px 10px;
            }
            .lr-management-header .menu {
                display: none;
                position: absolute;
                top: 100%;
                left: 0;
                right: 0;
                flex-direction: column;
                align-items: stretch;
                gap: 4px;
                padding: 12px 20px 20px;
                background: #2F4A3A;
                max-height: calc(100vh - 68px);
                overflow-y: auto;
                box-shadow: 0 8px 16px rgba(0,0,0,.12);
            }
            .lr-management-header #tog:checked ~ .menu { display: flex; }
            .lr-management-header .menu > a,
            .lr-management-header .lr-nav-group > summary { padding: 10px 12px; }
            .lr-management-header .lr-nav-panel {
                position: static;
                min-width: 0;
                width: 100%;
                box-shadow: none;
                margin: 0 0 6px;
            }
            .lr-management-header .lr-logout { text-align: center; margin-top: 8px; }
        }
    </style>
    <?php endif; ?>
</head>
<body>
<header<?= $lrManagement ? ' class="lr-management-header"' : '' ?>>
    <div class="wrap nav">
        <a class="logo" href="index.php">&#127794; Lembah Raras</a>
        <input type="checkbox" id="tog" aria-label="Buka menu navigasi">
        <label for="tog" class="burger">&#9776;</label>
        <nav class="menu" aria-label="Navigasi utama">
            <a href="index.php">Beranda</a>
            <a href="unit.php">Unit</a>
            <a href="artikel.php">Artikel</a>
            <a href="status.php">Cek Status</a>
            <?php if ($u && file_exists(__DIR__ . '/profil.php')): ?>
                <a href="profil.php">Profil</a>
            <?php endif; ?>

            <?php if ($lrManagement): ?>
                <details class="lr-nav-group">
                    <summary>Operasional</summary>
                    <div class="lr-nav-panel">
                        <a href="staff_dashboard.php">Dashboard Staff</a>
                        <a href="staff_reservations.php">Jadwal Reservasi</a>
                        <a href="staff_cancellations.php">Kelola Pembatalan</a>
                        <a href="admin_units.php">Kelola Unit</a>
                    </div>
                </details>
            <?php endif; ?>

            <?php if ($role === 'admin'): ?>
                <details class="lr-nav-group">
                    <summary>Administrasi</summary>
                    <div class="lr-nav-panel">
                        <a href="admin_accounts.php">Manajemen Akun</a>
                        <a href="admin_audit_logs.php">Audit Log</a>
                    </div>
                </details>
            <?php endif; ?>

            <?php if ($u): ?>
                <?php if ($lrManagement): ?>
                    <a class="btn lr-logout" href="logout.php" title="Keluar (<?= e($u['name'] ?? '') ?>)">Keluar</a>
                <?php else: ?>
                    <a class="btn" href="logout.php">Keluar (<?= e($u['name'] ?? '') ?>)</a>
                <?php endif; ?>
            <?php else: ?>
                <a class="btn" href="login.php">Masuk</a>
            <?php endif; ?>
        </nav>
    </div>
</header>
<script>
(function () {
    const toggle = document.getElementById('tog');
    const burger = document.querySelector('label.burger[for="tog"]');
    const menu = toggle && toggle.parentElement.querySelector('nav.menu');
    if (!toggle || !burger || !menu) return;

    const groups = Array.from(menu.querySelectorAll('.lr-nav-group'));
    const mobile = () => getComputedStyle(burger).display !== 'none';
    const closeGroups = () => groups.forEach(group => { group.open = false; });
    const closeMenu = () => {
        toggle.checked = false;
        closeGroups();
    };

    groups.forEach(group => {
        group.addEventListener('toggle', () => {
            if (group.open) groups.forEach(other => {
                if (other !== group) other.open = false;
            });
        });
    });

    toggle.addEventListener('change', () => {
        if (!toggle.checked) closeGroups();
    });

    // Klik di luar menu menutup hamburger dan dropdown.
    document.addEventListener('click', event => {
        const target = event.target;
        if (!menu.contains(target) && !burger.contains(target) && target !== toggle) {
            closeMenu();
        } else {
            groups.forEach(group => {
                if (!group.contains(target)) group.open = false;
            });
        }
    });

    // Setelah memilih tautan, menu kembali tertutup.
    menu.addEventListener('click', event => {
        if (event.target.closest('a[href]')) closeMenu();
    });

    document.addEventListener('keydown', event => {
        if (event.key !== 'Escape') return;
        if (mobile() && toggle.checked) {
            closeMenu();
            toggle.focus();
        } else {
            const openGroup = groups.find(group => group.open);
            closeGroups();
            if (openGroup) openGroup.querySelector('summary').focus();
        }
    });

    // Reset ketika layar kembali ke mode desktop.
    let wasMobile = mobile();
    window.addEventListener('resize', () => {
        const isMobile = mobile();
        if (wasMobile !== isMobile) closeMenu();
        wasMobile = isMobile;
    });
})();
</script>
