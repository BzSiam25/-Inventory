<?php
include 'C:/Users/user/inventory/inventory/config.php';

$stmt = $pdo->prepare("SELECT serial_no, purbani_serial_number FROM laptop WHERE existing_user_id = 18003835");
$stmt->execute();
print_r($stmt->fetchAll(PDO::FETCH_ASSOC));
?>