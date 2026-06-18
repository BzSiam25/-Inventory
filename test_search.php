<?php
include 'C:/Users/user/inventory/inventory/config.php';

$search = "18003835";
$company_code = "HO";
$table_name = "laptop";

$stmt = $pdo->prepare("SELECT purbani_serial_number, company_code FROM $table_name 
    WHERE (purbani_serial_number = :exact_search 
        OR CAST(existing_user_id AS CHAR) = :exact_search 
        OR CAST(purchased_for_user_id AS CHAR) = :exact_search) 
    AND delete_flag = 0 AND (transfer_flag = 0 OR location = :company_code)");
    
$stmt->bindValue(':exact_search', $search, PDO::PARAM_STR);
$stmt->bindValue(':company_code', $company_code, PDO::PARAM_STR);
$stmt->execute();

$items = $stmt->fetchAll(PDO::FETCH_ASSOC);
echo json_encode($items, JSON_PRETTY_PRINT);
?>