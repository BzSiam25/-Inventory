<?php
try {
    $pdo = new PDO('mysql:host=127.0.0.1;port=3307;dbname=inventory_db', 'root', 'pgadmin');
    $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    
    $query = "SELECT CONSTRAINT_NAME 
              FROM INFORMATION_SCHEMA.KEY_COLUMN_USAGE 
              WHERE TABLE_NAME = 'laptop' 
              AND COLUMN_NAME = 'emp_id' 
              AND REFERENCED_TABLE_NAME IS NOT NULL";
              
    $stmt = $pdo->query($query);
    $constraints = $stmt->fetchAll(PDO::FETCH_ASSOC);
    
    foreach ($constraints as $row) {
        echo "Found constraint: " . $row['CONSTRAINT_NAME'] . "\n";
    }
    
    if (empty($constraints)) {
        echo "No foreign key constraint found on emp_id in laptop table.\n";
    }
} catch (Exception $e) {
    echo "Error: " . $e->getMessage() . "\n";
}
?>
