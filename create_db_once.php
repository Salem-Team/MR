<?php

/**
 * One-time script: create MySQL database if not exists.
 * Run: php create_db_once.php
 * Requires: MySQL running (127.0.0.1:3306), user root, empty password — then: php artisan migrate
 */
$host = '127.0.0.1';
$port = 3306;
$user = 'root';
$pass = '';
$db = 'dar_elkhebra_local';

try {
    $pdo = new PDO(
        "mysql:host=$host;port=$port;charset=utf8mb4",
        $user,
        $pass,
        [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]
    );
    $pdo->exec("CREATE DATABASE IF NOT EXISTS `$db` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci");
    echo "Database '$db' is ready.\n";
    exit(0);
} catch (PDOException $e) {
    fwrite(STDERR, 'Error: '.$e->getMessage()."\n");
    fwrite(STDERR, "Make sure MySQL is running (e.g. start MySQL service on Windows).\n");
    exit(1);
}
