<?php

$localConfig = __DIR__ . '/database.local.php';

if (!is_file($localConfig)) {
    exit('Database configuration missing. Copy database.example.php to database.local.php and update your settings.');
}

$db = require $localConfig;

$host = $db['host'] ?? '127.0.0.1';
$dbname = $db['dbname'] ?? 'solarflow_native_db';
$username = $db['username'] ?? 'root';
$password = $db['password'] ?? '';

try {
    $pdo = new PDO(
        "mysql:host={$host};dbname={$dbname};charset=utf8mb4",
        $username,
        $password
    );

    $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    $pdo->setAttribute(PDO::ATTR_DEFAULT_FETCH_MODE, PDO::FETCH_ASSOC);
} catch (PDOException $e) {
    error_log($e->getMessage());
    exit('Database connection failed. Please check config/database.local.php.');
}