<?php
include 'C:/Users/user/inventory/inventory/config.php';

try {
    $stmt = $pdo->query("SHOW TABLES LIKE 'e%'");
    $tables = $stmt->fetchAll(PDO::FETCH_COLUMN);
    
    if (empty($tables)) {
        echo "No tables found starting with 'e'.\n";
    } else {
        foreach ($tables as $table) {
            echo $table . "\n";
        }
    }
} catch (Exception $e) {
    echo "Error: " . $e->getMessage() . "\n";
}
?>
