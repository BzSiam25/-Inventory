<?php
try {
    $pdo = new PDO('mysql:host=127.0.0.1;port=3307;dbname=inventory_db', 'root', 'pgadmin');
    $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    
    $query = "SELECT TABLE_NAME, CONSTRAINT_NAME 
              FROM INFORMATION_SCHEMA.KEY_COLUMN_USAGE 
              WHERE COLUMN_NAME = 'emp_id' 
              AND REFERENCED_TABLE_NAME IS NOT NULL";
              
    $stmt = $pdo->query($query);
    $results = $stmt->fetchAll(PDO::FETCH_ASSOC);
    
    foreach ($results as $row) {
        $table = $row['TABLE_NAME'];
        $constraint = $row['CONSTRAINT_NAME'];
        echo "Dropping FK $constraint from table $table...\n";
        try {
            $pdo->exec("ALTER TABLE `$table` DROP FOREIGN KEY `$constraint` ");
            echo "Successfully dropped $constraint.\n";
        } catch (Exception $e) {
            echo "Failed to drop $constraint: " . $e->getMessage() . "\n";
        }
    }
    
    if (empty($results)) {
        echo "No foreign key constraints found on any 'emp_id' columns.\n";
    }
    
} catch (Exception $e) {
    echo "Error: " . $e->getMessage() . "\n";
}
?>
