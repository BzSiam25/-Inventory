<?php
include 'config.php';
try {
    $pdo->exec("ALTER TABLE admin ADD COLUMN designation VARCHAR(100) AFTER name, ADD COLUMN department VARCHAR(100) AFTER designation");
    echo "Successfully updated admin table schema.";
} catch (Exception $e) {
    echo "Error: " . $e->getMessage();
}
?>


