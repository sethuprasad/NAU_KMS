<?php
require 'vendor/autoload.php';
require 'app/Config/config.php';

try {
    $pdo = new PDO(
        'pgsql:host=' . $_ENV['DB_HOST'] . ';port=' . ($_ENV['DB_PORT'] ?? '5432') . ';dbname=' . $_ENV['DB_NAME'] . ';sslmode=require',
        $_ENV['DB_USER'],
        $_ENV['DB_PASS']
    );
    echo "Connected OK\n";
} catch (Throwable $e) {
    echo "FAILED: " . $e->getMessage() . "\n";
}