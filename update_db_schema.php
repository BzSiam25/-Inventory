<?php
include 'C:/Users/user/inventory/inventory/config.php';
try {
    $pdo->exec("ALTER TABLE users ADD COLUMN designation VARCHAR(100) AFTER name, ADD COLUMN department VARCHAR(100) AFTER designation");
    echo "Successfully updated users table schema.";
} catch (Exception $e) {
    echo "Error: " . $e->getMessage();
}
?>
