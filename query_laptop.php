<?php
include 'C:/Users/user/inventory/inventory/config.php';

try {
    $stmt = $pdo->query("SELECT purbani_serial_number, brand_model, existing_user, created_at FROM laptop ORDER BY created_at DESC LIMIT 5");
    echo "Recent Laptop Entries:\n";
    echo str_repeat("-", 80) . "\n";
    printf("%-20s | %-20s | %-20s | %-20s\n", "Serial No", "Brand/Model", "User", "Created At");
    echo str_repeat("-", 80) . "\n";
    while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
        printf("%-20s | %-20s | %-20s | %-20s\n", 
            $row['purbani_serial_number'], 
            substr($row['brand_model'], 0, 20), 
            substr($row['existing_user'], 0, 20), 
            $row['created_at']);
    }
} catch (Exception $e) {
    echo "Error: " . $e->getMessage();
}
?>
