<?php
include 'C:/Users/user/inventory/inventory/config.php';

$id = 18003835;

$stmt = $pdo->prepare("SELECT purbani_serial_number, company_code, serial_number, existing_user, existing_user_id, purchased_for_user_id, emp_id, delete_flag, transfer_flag, scrap_flag, location FROM laptop WHERE existing_user_id = ? OR purchased_for_user_id = ? OR emp_id = ?");
$stmt->execute([$id, $id, $id]);
$results = $stmt->fetchAll(PDO::FETCH_ASSOC);

if (empty($results)) {
    echo "No records found for ID $id in laptop table.\n";
} else {
    echo json_encode($results, JSON_PRETTY_PRINT);
}
?>