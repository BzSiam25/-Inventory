<?php
include 'C:/Users/user/inventory/inventory/config.php';

function getTableDetails($pdo, $table) {
    echo "--- Table: $table ---\n";
    $columns = $pdo->query("DESCRIBE $table")->fetchAll(PDO::FETCH_ASSOC);
    foreach ($columns as $column) {
        echo sprintf("%-25s %-15s %-10s %-5s %-10s\n", $column['Field'], $column['Type'], $column['Null'], $column['Key'], $column['Default']);
    }
    echo "\n--- Indexes: $table ---\n";
    $indexes = $pdo->query("SHOW INDEX FROM $table")->fetchAll(PDO::FETCH_ASSOC);
    foreach ($indexes as $index) {
        echo sprintf("%-15s %-15s %-15s %-5s\n", $index['Table'], $index['Key_name'], $index['Column_name'], $index['Non_unique'] ? 'YES' : 'NO');
    }
    echo "\n";
}

echo "=== DATABASES ===\n";
$databases = $pdo->query("SHOW DATABASES")->fetchAll(PDO::FETCH_COLUMN);
foreach ($databases as $db) {
    echo "DB: $db\n";
}
echo "\n";

echo "=== INVENTORY CORE TABLES ===\n";
getTableDetails($pdo, 'laptop');
getTableDetails($pdo, 'users');
getTableDetails($pdo, 'email_info');

// Check for registration database/table
echo "=== SEARCHING FOR REGISTRATION ===\n";
$tables = $pdo->query("SHOW TABLES")->fetchAll(PDO::FETCH_COLUMN);
if (in_array('registration', $tables)) {
    getTableDetails($pdo, 'registration');
} else {
    echo "Table 'registration' not found in current DB. Checking other DBs...\n";
    foreach ($databases as $db) {
        if (strpos($db, 'registration') !== false) {
            echo "Found database candidate: $db\n";
            // Note: Current connection is to inventory_db. We'd need a new connection or use DB.Table
        }
    }
}
?>
