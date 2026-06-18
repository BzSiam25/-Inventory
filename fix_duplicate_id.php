<?php
include 'C:/Users/user/inventory/inventory/config.php';

try {
    // Sync to 3307 (Application Port) just in case
    $stmt = $pdo->prepare("REPLACE INTO employee_info (emp_id, name, designation, department, company) VALUES (?, ?, ?, ?, ?)");
    $stmt->execute(['18003835', 'Md. Bayezid Hasan Siam', 'Assistant Officer', 'IT', 'HO']);
    
    // Sync to 3306 (phpMyAdmin Port)
    $pdo3306 = new PDO("mysql:host=127.0.0.1;port=3306;dbname=inventory_db", "root", "pgadmin");
    $stmt3306 = $pdo3306->prepare("REPLACE INTO employee_info (emp_id, name, designation, department, company) VALUES (?, ?, ?, ?, ?)");
    $stmt3306->execute(['18003835', 'Md. Bayezid Hasan Siam', 'Assistant Officer', 'IT', 'HO']);

    echo "Record synchronized successfully on both ports.\n";
} catch (Exception $e) {
    echo "Error: " . $e->getMessage() . "\n";
}
?>
