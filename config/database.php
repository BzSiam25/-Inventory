<?php
/**
 * Production Database Configuration
 */

// Machine-specific settings stay outside Git; environment variables take precedence.
$local_file = __DIR__ . '/database.local.php';
$local = file_exists($local_file) ? require $local_file : [];

return [
    'host'     => getenv('DB_HOST') ?: ($local['host'] ?? '127.0.0.1'),
    'port'     => (int)(getenv('DB_PORT') ?: ($local['port'] ?? 3306)),
    'database' => getenv('DB_DATABASE') ?: (getenv('DB_NAME') ?: ($local['database'] ?? 'inventory_db')),
    'username' => getenv('DB_USERNAME') ?: (getenv('DB_USER') ?: ($local['username'] ?? 'root')),
    'password' => getenv('DB_PASSWORD') !== false ? getenv('DB_PASSWORD') : ($local['password'] ?? ''),
];
