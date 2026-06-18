<?php
include 'C:/Users/user/inventory/inventory/config.php';

try {
    $pdo->exec("ALTER TABLE server DROP INDEX idx_used_for");
    echo "Successfully removed the index from the used_for column.\n";
} catch (Exception $e) {
    echo "Error: " . $e->getMessage() . "\n";
}
?>