<?php
include 'C:/Users/user/inventory/inventory/config.php';

try {
    // Add an index to the used_for column
    $pdo->exec("ALTER TABLE server ADD INDEX idx_used_for (used_for)");
    echo "Successfully added an Index to the used_for column in the server table.\n";
} catch (Exception $e) {
    echo "Error: " . $e->getMessage() . "\n";
}
?>