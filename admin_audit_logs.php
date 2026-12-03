<?php
require_once 'config.php';
need(['admin']);

$title = 'Audit Log';

$stmt = $pdo->prepare("
    SELECT
        a.id,
        a.action,
        a.entity_type,
        a.entity_id,
        a.description,
        a.ip_address,
        a.created_at,
        u.name AS user_name,
        u.email AS user_email,
        u.role AS user_role
    FROM audit_logs a
    JOIN users u ON u.id = a.user_id
    ORDER BY a.created_at DESC
    LIMIT 100
");
$stmt->execute();
$logs = $stmt->fetchAll();

include 'header.php';
?>

<section>
    <div class="wrap">
        <h2>Audit Log</h2>
        <p>Riwayat aktivitas pengguna dalam sistem Glamping.</p>

        <?php if (!$logs): ?>
            <div class="box">
                Belum ada aktivitas yang tercatat.
            </div>
        <?php else: ?>
            <?php foreach ($logs as $log): ?>
                <div class="box" style="margin-bottom:15px">
                    <h3><?= e($log['action']) ?></h3>

                    <p><b>Pengguna:</b>
                        <?= e($log['user_name']) ?>
                        (<?= e($log['user_role']) ?>)
                    </p>

                    <p><b>Email:</b> <?= e($log['user_email']) ?></p>

                    <p><b>Jenis data:</b>
                        <?= e($log['entity_type']) ?>
                        <?= $log['entity_id'] ? '#' . (int) $log['entity_id'] : '' ?>
                    </p>

                    <p><b>Deskripsi:</b>
                        <?= e($log['description'] ?: '-') ?>
                    </p>

                    <p><b>IP Address:</b>
                        <?= e($log['ip_address'] ?: '-') ?>
                    </p>

                    <p><b>Waktu:</b>
                        <?= e($log['created_at']) ?>
                    </p>
                </div>
            <?php endforeach; ?>
        <?php endif; ?>

        <a class="btn" href="admin_accounts.php">Manajemen Akun</a>
    </div>
</section>

<?php include 'footer.php'; ?>
