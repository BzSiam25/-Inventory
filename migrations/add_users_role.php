<?php
// Run with PHP CLI after upgrading an existing database.
if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}
$config = require __DIR__ . '/../config/database.php';
$pdo = new PDO(
    'mysql:host=' . $config['host'] . ';port=' . $config['port'] . ';dbname=' . $config['database'],
    $config['username'],
    $config['password'],
    [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]
);
if ($pdo->query("SHOW COLUMNS FROM users LIKE 'role'")->fetch()) {
    echo "users.role already exists. No changes needed.\n";
    exit;
}
$backupDir = dirname(__DIR__, 3) . '/inventory-backups';
if (!is_dir($backupDir) && !mkdir($backupDir, 0700, true)) {
    throw new RuntimeException('Could not create backup directory.');
}
$backup = $backupDir . '/users-before-role-' . date('Ymd-His') . '.json';
$data = json_encode([
    'schema' => $pdo->query('SHOW CREATE TABLE users')->fetch(PDO::FETCH_ASSOC),
    'rows' => $pdo->query('SELECT * FROM users')->fetchAll(PDO::FETCH_ASSOC),
], JSON_PRETTY_PRINT | JSON_THROW_ON_ERROR);
if (file_put_contents($backup, $data, LOCK_EX) === false) {
    throw new RuntimeException('Backup failed; database unchanged.');
}
$pdo->exec("ALTER TABLE users ADD COLUMN role ENUM('admin','moderator') NOT NULL DEFAULT 'moderator' AFTER password");
echo "Added users.role; existing users default to moderator. Backup: " . $backup . "\n";
