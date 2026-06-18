<?php
include 'C:/Users/user/inventory/inventory/config.php';

$tables = $pdo->query("SHOW TABLES")->fetchAll(PDO::FETCH_COLUMN);

foreach ($tables as $table) {
    echo "--- Table: $table ---\n";
    $columns = $pdo->query("DESCRIBE $table")->fetchAll(PDO::FETCH_ASSOC);
    foreach ($columns as $column) {
        echo sprintf("%-20s %-15s %-10s %-5s\n", $column['Field'], $column['Type'], $column['Null'], $column['Key']);
    }
    echo "\n";
}
?>
