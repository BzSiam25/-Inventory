<?php
/**
 * Production Database Configuration
 */

return [
    'host'     => getenv('DB_HOST') ?: '127.0.0.1',
    'port'     => (int)(getenv('DB_PORT') ?: 3306),
    'database' => getenv('DB_DATABASE') ?: (getenv('DB_NAME') ?: 'inventory_db'),
    'username' => getenv('DB_USERNAME') ?: (getenv('DB_USER') ?: 'root'),
    'password' => getenv('DB_PASSWORD') !== false ? getenv('DB_PASSWORD') : 'pgadmin',
];
