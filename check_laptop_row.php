<?php
include 'C:/Users/user/inventory/inventory/config.php';
try {
    $stmt = $pdo->prepare("SELECT * FROM laptop WHERE purbani_serial_number = 'HO-LP-104'");
    $stmt->execute();
    $row = $stmt->fetch(PDO::FETCH_ASSOC);
    print_r($row);
} catch (Exception $e) {
    echo "Error: " . $e->getMessage();
}
?>
