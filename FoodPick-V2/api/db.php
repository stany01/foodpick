<?php
declare(strict_types=1);

function db(): PDO {
    static $pdo = null;
    if ($pdo !== null) return $pdo;
    $local = __DIR__ . '/config.local.php';
    $cfg = require (is_file($local) ? $local : __DIR__ . '/config.php');
    $dsn = sprintf(
        'mysql:host=%s;port=%s;dbname=%s;charset=utf8mb4',
        $cfg['host'],
        $cfg['port'],
        $cfg['database']
    );
    $options = [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_EMULATE_PREPARES => false,
    ];
    if (!empty($cfg['ssl'])) {
        $options[PDO::MYSQL_ATTR_SSL_VERIFY_SERVER_CERT] = false;
        if (defined('PDO::MYSQL_ATTR_SSL_CA') && is_file('C:/xampp/apache/bin/curl-ca-bundle.crt')) {
            $options[PDO::MYSQL_ATTR_SSL_CA] = 'C:/xampp/apache/bin/curl-ca-bundle.crt';
        }
    }
    $pdo = new PDO($dsn, $cfg['username'], $cfg['password'], $options);
    return $pdo;
}