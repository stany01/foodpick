<?php
declare(strict_types=1);

function loadConfig(): array {
    static $cfg = null;
    if ($cfg !== null) return $cfg;
    $local = __DIR__ . '/config.local.php';
    $cfg = require (is_file($local) ? $local : __DIR__ . '/config.php');
    return $cfg;
}

function db(): PDO {
    static $pdo = null;
    if ($pdo !== null) return $pdo;
    $cfg = loadConfig();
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
        if (!empty($cfg['ssl_ca']) && is_file($cfg['ssl_ca'])) {
            $options[PDO::MYSQL_ATTR_SSL_CA] = $cfg['ssl_ca'];
        } elseif (defined('PDO::MYSQL_ATTR_SSL_CA') && is_file('C:/xampp/apache/bin/curl-ca-bundle.crt')) {
            $options[PDO::MYSQL_ATTR_SSL_CA] = 'C:/xampp/apache/bin/curl-ca-bundle.crt';
        }
    }
    $pdo = new PDO($dsn, $cfg['username'], $cfg['password'], $options);
    return $pdo;
}
