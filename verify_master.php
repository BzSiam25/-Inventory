<?php
include 'C:/Users/user/inventory/inventory/config.php';

try {
    echo "=== Table Structure: employee_info ===\n";
    $columns = $pdo->query("DESCRIBE employee_info")->fetchAll(PDO::FETCH_ASSOC);
    echo sprintf("%-20s %-15s %-10s %-5s %-10s\n", "Field", "Type", "Null", "Key", "Default");
    echo str_repeat("-", 65) . "\n";
    foreach ($columns as $column) {
        echo sprintf("%-20s %-15s %-10s %-5s %-10s\n", $column['Field'], $column['Type'], $column['Null'], $column['Key'], $column['Default']);
    }

    echo "\n=== Sample Data: employee_info (Limit 5) ===\n";
    $rows = $pdo->query("SELECT * FROM employee_info LIMIT 5")->fetchAll(PDO::FETCH_ASSOC);
    if (empty($rows)) {
        echo "No data found in employee_info.\n";
    } else {
        foreach ($rows as $row) {
            echo "ID: " . $row['emp_id'] . " | Name: " . $row['name'] . " | Desig: " . $row['designation'] . " | Dept: " . $row['department'] . " | Comp: " . $row['company'] . "\n";
        }
    }
} catch (Exception $e) {
    echo "Error: " . $e->getMessage() . "\n";
}
?>
