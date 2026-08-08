<?php

declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    die('Migrations may only be run from the CLI.');
}

require_once __DIR__ . '/../../app/Config/config.php';

use App\Database\DB;

$migrationPath = __DIR__ . '/migrations/';
$files = glob($migrationPath . '*.sql');
sort($files);

if (empty($files)) {
    echo "No migration files found in {$migrationPath}\n";
    exit(1);
}

foreach ($files as $file) {
    echo 'Running: ' . basename($file) . "\n";
    $sql = file_get_contents($file);
    try {
        DB::pdo()->exec($sql);
        echo "  \xE2\x9C\x93 Done\n";
    } catch (\PDOException $e) {
        echo "  \xE2\x9C\x97 Failed: " . $e->getMessage() . "\n";
        exit(1);
    }
}

echo "All migrations complete.\n";
