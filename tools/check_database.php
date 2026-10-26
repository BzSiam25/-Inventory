<?php
// Read-only connection diagnostic. Run: php tools/check_database.php
if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

try {
    $config = require __DIR__ . '/../config/database.php';
    $pdo = new PDO(
        'mysql:host=' . $config['host'] . ';port=' . $config['port'] . ';dbname=' . $config['database'],
        $config['username'], $config['password'],
        [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]
    );
    $server = $pdo->query('SELECT DATABASE() AS database_name, @@version AS version, @@datadir AS data_directory')->fetch(PDO::FETCH_ASSOC);
    $server['host'] = $config['host'];
    $server['port'] = $config['port'];
    $server['row_counts'] = [];
    foreach (['admin', 'users', 'assets', 'categories', 'companies', 'employee_info', 'products', 'stock_in', 'stock_out', 'product_requisition', 'email_info'] as $table) {
        $server['row_counts'][$table] = (int)$pdo->query('SELECT COUNT(*) FROM `' . $table . '`')->fetchColumn();
    }
    $pdo->query('SELECT role FROM users LIMIT 0');
    echo json_encode($server, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR), PHP_EOL;
} catch (Throwable $e) {
    fwrite(STDERR, 'Database check failed: ' . $e->getMessage() . PHP_EOL);
    exit(1);
}
