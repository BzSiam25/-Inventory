<?php
try {
    $pdo = new PDO('mysql:host=127.0.0.1;port=3307;dbname=inventory_db', 'root', 'pgadmin');
    $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    
    $query = "SELECT TABLE_NAME, COLUMN_NAME, CONSTRAINT_NAME 
              FROM INFORMATION_SCHEMA.KEY_COLUMN_USAGE 
              WHERE COLUMN_NAME = 'emp_id' 
              AND REFERENCED_TABLE_NAME IS NOT NULL";
              
    $stmt = $pdo->query($query);
    $results = $stmt->fetchAll(PDO::FETCH_ASSOC);
    
    foreach ($results as $row) {
        echo "Table: " . $row['TABLE_NAME'] . " | Column: " . $row['COLUMN_NAME'] . " | Constraint: " . $row['CONSTRAINT_NAME'] . "\n";
    }
    
} catch (Exception $e) {
    echo "Error: " . $e->getMessage() . "\n";
}
?>
