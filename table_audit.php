<?php
include 'C:/Users/user/inventory/inventory/config.php';

function auditTable($pdo, $table) {
    echo "=== TABLE: $table ===\n";
    
    // 1. Schema
    echo "[SCHEMA]\n";
    $columns = $pdo->query("DESCRIBE $table")->fetchAll(PDO::FETCH_ASSOC);
    echo sprintf("%-20s %-15s %-10s %-5s %-10s\n", "Field", "Type", "Null", "Key", "Default");
    echo str_repeat("-", 65) . "\n";
    foreach ($columns as $column) {
        echo sprintf("%-20s %-15s %-10s %-5s %-10s\n", $column['Field'], $column['Type'], $column['Null'], $column['Key'], $column['Default']);
    }
    
    // 2. Indexes
    echo "\n[INDEXES]\n";
    $indexes = $pdo->query("SHOW INDEX FROM $table")->fetchAll(PDO::FETCH_ASSOC);
    echo sprintf("%-20s %-20s %-20s\n", "Key_name", "Column_name", "Non_unique");
    echo str_repeat("-", 65) . "\n";
    foreach ($indexes as $index) {
        echo sprintf("%-20s %-20s %-20s\n", $index['Key_name'], $index['Column_name'], $index['Non_unique']);
    }
    
    // 3. Sample Data
    echo "\n[SAMPLE DATA]\n";
    $rows = $pdo->query("SELECT * FROM $table LIMIT 3")->fetchAll(PDO::FETCH_ASSOC);
    if (empty($rows)) {
        echo "No data found.\n";
    } else {
        foreach ($rows as $row) {
            foreach ($row as $key => $value) {
                // Mask passwords for safety
                if ($key === 'password') $value = '********';
                echo "$key: $value | ";
            }
            echo "\n";
        }
    }
    echo "\n" . str_repeat("=", 70) . "\n\n";
}

auditTable($pdo, 'users');
auditTable($pdo, 'admin');
?>
