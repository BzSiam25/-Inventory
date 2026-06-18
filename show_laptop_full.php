<?php
include 'C:/Users/user/inventory/inventory/config.php';

$stmt = $pdo->prepare("SELECT * FROM laptop WHERE purbani_serial_number = 'HO-LP-104'");
$stmt->execute();
$result = $stmt->fetch(PDO::FETCH_ASSOC);

if ($result) {
    echo json_encode($result, JSON_PRETTY_PRINT);
} else {
    echo "Record not found.";
}
?>