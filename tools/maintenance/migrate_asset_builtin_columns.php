<?php

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

require __DIR__ . '/../../database/migrations/asset_builtin_columns.php';
$settings = require __DIR__ . '/../../config/database.php';
$pdo = new PDO(
    "mysql:host={$settings['host']};port={$settings['port']};dbname={$settings['database']};charset=utf8mb4",
    $settings['username'],
    $settings['password'],
    [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]
);

if (!in_array('--apply', $argv, true)) {
    $missing = array_diff(INVENTORY_ASSET_BUILTIN_COLUMNS, array_keys(inventory_asset_builtin_schema($pdo)));
    printf("Database: %s. Missing built-in asset columns: %s.\n", $pdo->query('SELECT DATABASE()')->fetchColumn(),
        $missing ? implode(', ', $missing) : 'none');
    echo "Preview only. Run with --apply to install synchronization and backfill existing values.\n";
    exit;
}

$result = inventory_migrate_asset_builtin_columns($pdo);
printf("Added %d asset columns and backfilled %d asset rows.\n", $result['columns_added'], $result['assets_backfilled']);
