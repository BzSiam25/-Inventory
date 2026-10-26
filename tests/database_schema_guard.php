<?php
// Integration check: uses existing databases without changing records or schema.
// Optional --legacy-host=127.0.0.1 verifies rejection of a known legacy server.
if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}
require __DIR__ . '/../config.php';

if (!$pdo instanceof CentralizedPDOWrapper) {
    throw new RuntimeException('Configured database connection was not initialized.');
}
echo "PASS: configured database passes the schema guard.\n";

$options = getopt('', ['legacy-host:']);
if (isset($options['legacy-host'])) {
    $config = require __DIR__ . '/../config/database.php';
    try {
        new CentralizedPDOWrapper(
            'mysql:host=' . $options['legacy-host'] . ';port=' . $config['port'] . ';dbname=' . $config['database'],
            $config['username'], $config['password']
        );
    } catch (InventorySchemaException $e) {
        echo "PASS: legacy database rejected before application queries.\n";
        exit(0);
    }
    fwrite(STDERR, "FAIL: expected the legacy database to be rejected.\n");
    exit(1);
}
