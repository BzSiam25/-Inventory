<?php
/**
 * Application Health Check Endpoint
 *
 * Used by container orchestrators (Render, Docker, Kubernetes)
 * and uptime monitors to check application and database availability.
 */

header('Content-Type: application/json; charset=UTF-8');
header('Cache-Control: no-cache, no-store, must-revalidate');

$startTime = microtime(true);
$checks = [
    'php' => [
        'status'  => 'ok',
        'version' => PHP_VERSION,
    ],
    'database' => [
        'status' => 'unknown',
    ]
];

$isHealthy = true;

try {
    // Suppress die() or HTML output from main config during health check
    $dbConfigFile = __DIR__ . '/config/database.php';
    if (file_exists($dbConfigFile)) {
        $dbConfig = require $dbConfigFile;
        $host = getenv('DB_HOST') ?: ($dbConfig['host'] ?? '127.0.0.1');
        $port = (int)(getenv('DB_PORT') ?: ($dbConfig['port'] ?? 3306));
        $dbName = getenv('DB_DATABASE') ?: (getenv('DB_NAME') ?: ($dbConfig['database'] ?? ($dbConfig['db_name'] ?? 'inventory_db')));
        $username = getenv('DB_USERNAME') ?: (getenv('DB_USER') ?: ($dbConfig['username'] ?? 'root'));
        $password = getenv('DB_PASSWORD') !== false ? getenv('DB_PASSWORD') : ($dbConfig['password'] ?? 'pgadmin');
    } else {
        $host = getenv('DB_HOST') ?: '127.0.0.1';
        $port = (int)(getenv('DB_PORT') ?: 3306);
        $dbName = getenv('DB_DATABASE') ?: (getenv('DB_NAME') ?: 'inventory_db');
        $username = getenv('DB_USERNAME') ?: (getenv('DB_USER') ?: 'root');
        $password = getenv('DB_PASSWORD') !== false ? getenv('DB_PASSWORD') : 'pgadmin';
    }

    $dbStart = microtime(true);
    $pdoOptions = [
        PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_TIMEOUT            => 3,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
    ];

    if (getenv('DB_SSL') === 'true' || (int)$port === 4000) {
        $pdoOptions[PDO::MYSQL_ATTR_SSL_VERIFY_SERVER_CERT] = false;
        if (file_exists('/etc/ssl/certs/ca-certificates.crt')) {
            $pdoOptions[PDO::MYSQL_ATTR_SSL_CA] = '/etc/ssl/certs/ca-certificates.crt';
        }
    }

    $checkPdo = new PDO("mysql:host={$host};port={$port};dbname={$dbName}", $username, $password, $pdoOptions);
    $checkPdo->query("SELECT 1");
    $dbDuration = round((microtime(true) - $dbStart) * 1000, 2);

    $checks['database'] = [
        'status'     => 'ok',
        'latency_ms' => $dbDuration,
    ];
} catch (Throwable $e) {
    $isHealthy = false;
    $checks['database'] = [
        'status' => 'error',
        'error'  => $e->getMessage(),
    ];
}

$httpStatus = $isHealthy ? 200 : 503;
http_response_code($httpStatus);

echo json_encode([
    'status'      => $isHealthy ? 'healthy' : 'unhealthy',
    'app'         => getenv('APP_NAME') ?: 'Inventory Management System',
    'environment' => getenv('APP_ENV') ?: 'production',
    'timestamp'   => date('c'),
    'uptime_ms'   => round((microtime(true) - $startTime) * 1000, 2),
    'checks'      => $checks,
], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES);
