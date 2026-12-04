<?php
// 本機 XAMPP 預設設定。
// 若要連接團隊共用的雲端 MySQL 與設定管理員帳密，請複製 config.local.php.example 為 config.local.php 並修改（已列入 .gitignore）。
return [
    'host' => '127.0.0.1',
    'port' => '3306',
    'database' => 'foodpick',
    'username' => 'root',
    'password' => '',
    'ssl' => false,
    'admin_user' => 'admin',
    'admin_pass' => 'foodpick2026',
];
