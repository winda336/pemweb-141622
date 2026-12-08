<?php
session_set_cookie_params([
    'httponly' => true,
    'samesite' => 'Lax',
    'secure' => isset($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off'
]);

session_start();

$db = [
    'host' => 'localhost',
    'port' => null,
    'dbname' => 'glamping_db',
    'username' => 'root',
    'password' => ''
];

$localConfigFile = __DIR__ . '/config.local.php';

if (file_exists($localConfigFile)) {
    $localDb = require $localConfigFile;

    if (is_array($localDb)) {
        $db = array_merge($db, $localDb);
    }
}

$dsn = 'mysql:host=' . $db['host'] . ';';

if (!empty($db['port'])) {
    $dsn .= 'port=' . $db['port'] . ';';
}

$dsn .= 'dbname=' . $db['dbname'] . ';charset=utf8mb4';

$pdo = new PDO($dsn, $db['username'], $db['password'], [
    PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
    PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC
]);

function e($s) {
    return htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8');
}

function rp($n) {
    return 'Rp ' . number_format($n, 0, ',', '.');
}

function need($roles) {
    if (empty($_SESSION['u'])) {
        header('Location: login.php');
        exit;
    }

    if (!in_array($_SESSION['u']['role'], $roles, true)) {
        http_response_code(403);
        exit('403 - Anda tidak memiliki akses ke halaman ini.');
    }
}