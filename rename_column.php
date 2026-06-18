<?php
include 'C:/Users/user/inventory/inventory/config.php';

try {
    // Drop the existing unique keys for serial_number to avoid conflict
    $pdo->exec("ALTER TABLE server DROP INDEX serial_number");
    $pdo->exec("ALTER TABLE server DROP INDEX serial_number_2");
    
    // Rename the column to prd_serial_number
    $pdo->exec("ALTER TABLE server CHANGE serial_number prd_serial_number VARCHAR(50) NOT NULL");
    
    // Add UNIQUE constraint back since it is a PRD Serial Number
    $pdo->exec("ALTER TABLE server ADD UNIQUE(prd_serial_number)");
    
    echo "Successfully renamed serial_number to prd_serial_number in server table.\n";
} catch (Exception $e) {
    echo "Error: " . $e->getMessage() . "\n";
}
?>