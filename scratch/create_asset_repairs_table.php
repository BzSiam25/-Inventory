<?php
require_once __DIR__ . '/../config.php';
try {
    $sql = "CREATE TABLE IF NOT EXISTS asset_repairs (
        id INT AUTO_INCREMENT PRIMARY KEY,
        asset_id INT NOT NULL,
        serial_number VARCHAR(255) NOT NULL,
        repair_date DATE NOT NULL,
        issue_description TEXT NOT NULL,
        cost DECIMAL(10, 2) NOT NULL,
        receipt_file VARCHAR(255) DEFAULT NULL,
        remarks TEXT DEFAULT NULL,
        created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
        FOREIGN KEY (asset_id) REFERENCES assets(id) ON DELETE CASCADE
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;";
    $pdo->exec($sql);
    echo "SUCCESS\n";
} catch (PDOException $e) {
    echo "ERROR: " . $e->getMessage() . "\n";
}
?>
