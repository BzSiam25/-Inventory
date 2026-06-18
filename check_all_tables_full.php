<?php
include 'C:/Users/user/inventory/inventory/config.php';

$tables = ['laptop', 'desktop_pc', 'printer', 'router_and_ap', 'scanner', 'server', 'switch', 'pabx', 'photocopier', 'dvr_nvr'];

foreach ($tables as $table) {
    echo "--- Table: $table ---\n";
    try {
        $stmt = $pdo->query("DESCRIBE `$table` ");
        while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
            echo $row['Field'] . " (" . $row['Type'] . ")\n";
        }
    } catch (Exception $e) {
        echo "Error: " . $e->getMessage() . "\n";
    }
}
?>
