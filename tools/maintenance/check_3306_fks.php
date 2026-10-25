<?php
try {
    // Check 3306
    $pdo = new PDO('mysql:host=127.0.0.1;port=3306;dbname=inventory_db', 'root', 'pgadmin');
    $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    
    echo "=== Checking Port 3306 ===\n";
    $query = "SELECT TABLE_NAME, COLUMN_NAME, CONSTRAINT_NAME 
              FROM INFORMATION_SCHEMA.KEY_COLUMN_USAGE 
              WHERE COLUMN_NAME = 'emp_id' 
              AND TABLE_SCHEMA = 'inventory_db'
              AND REFERENCED_TABLE_NAME IS NOT NULL";
              
    $stmt = $pdo->query($query);
    $results = $stmt->fetchAll(PDO::FETCH_ASSOC);
    
    foreach ($results as $row) {
        echo "Table: " . $row['TABLE_NAME'] . " | Column: " . $row['COLUMN_NAME'] . " | Constraint: " . $row['CONSTRAINT_NAME'] . "\n";
    }
    
    // Check Laptop table specifically on 3306
    $stmt = $pdo->query("SHOW CREATE TABLE laptop");
    $row = $stmt->fetch(PDO::FETCH_ASSOC);
    echo "\nLaptop table on 3306:\n" . $row['Create Table'] . "\n";

} catch (Exception $e) {
    echo "Error on 3306: " . $e->getMessage() . "\n";
}
?>
