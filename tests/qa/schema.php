<?php

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

require __DIR__ . '/database.php';
$connection = inventory_qa_connection();
$mode = $argv[1] ?? 'check';
if ($mode === 'initialize') {
    chdir(dirname(__DIR__, 2));
    foreach (['admin', 'employee_info', 'assets', 'stock_in'] as $table) {
        if ((int) $connection->query("SELECT COUNT(*) FROM `$table`")->fetchColumn() !== 0) {
            throw new RuntimeException('Initialize QA from a clean baseline containing only reference data.');
        }
    }
    // Keep CLI test processes isolated and run only documented additive migrations.
    foreach (['setup_vendor_receipts', 'setup_internal_transfers', 'setup_return_stock', 'setup_email_progress'] as $migration) {
        passthru(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg("tools/maintenance/$migration.php"), $status);
        if ($status !== 0) {
            exit($status);
        }
    }
    passthru(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg('database/migrations/stock_catalog_in_branch_stocks.php')
        . ' ' . escapeshellarg(getenv('DB_DATABASE')) . ' --retire', $status);
    if ($status !== 0) exit($status);
    $connection->exec(file_get_contents('database/migrations/asset_assignment_approvals.sql'));
    $connection->exec(file_get_contents('database/migrations/asset_draft_columns.sql'));
    $connection->exec(file_get_contents('database/migrations/asset_serial_columns.sql'));
    $connection->exec(file_get_contents('database/migrations/asset_serial_columns_stock_in.sql'));
    $connection->exec(file_get_contents('database/migrations/inventory_operation_approvals.sql'));
    $connection->exec("INSERT IGNORE INTO companies (company_code, company_name) VALUES ('PLSL', 'Life Style')");
    $connection->exec("INSERT IGNORE INTO categories (name, slug, icon_class, short_name, status) VALUES ('Barcode Scanner', 'bar-code-scanner', 'fas fa-barcode', 'BCS', 'active')");
} elseif ($mode === 'legacy-add') {
    $connection->exec('ALTER TABLE stock_in ADD COLUMN returned_asset_id INT NULL');
} elseif ($mode === 'legacy-remove') {
    if ((int) $connection->query('SELECT COUNT(*) FROM stock_in WHERE returned_asset_id IS NOT NULL')->fetchColumn() !== 0) {
        throw new RuntimeException('Legacy test left return-stock records behind.');
    }
    $connection->exec('ALTER TABLE stock_in DROP COLUMN returned_asset_id');
} elseif ($mode !== 'check') {
    throw new InvalidArgumentException('Unknown QA schema operation.');
}
