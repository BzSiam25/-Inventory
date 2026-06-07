<?php
include 'C:/Users/user/inventory/inventory/config.php';

try {
    $stmt = $pdo->query("SELECT purbani_serial_number, brand_model, existing_user, purchase_date, serial_no FROM laptop ORDER BY serial_no DESC LIMIT 10");
    echo "Recent Laptop Entries (Ordered by Serial No):\n";
    echo str_repeat("-", 100) . "\n";
    printf("%-20s | %-20s | %-20s | %-12s | %-10s\n", "Purbani Serial", "Brand/Model", "User", "Purchase", "Serial No");
    echo str_repeat("-", 100) . "\n";
    while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
        printf("%-20s | %-20s | %-20s | %-12s | %-10s\n", 
            $row['purbani_serial_number'], 
            substr($row['brand_model'], 0, 20), 
            substr($row['existing_user'], 0, 20), 
            $row['purchase_date'],
            $row['serial_no']);
    }
} catch (Exception $e) {
    echo "Error: " . $e->getMessage();
}
?>
