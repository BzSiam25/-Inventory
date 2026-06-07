<?php
include 'C:/Users/user/inventory/inventory/config.php';
$id = '18003835';
$tables = [
    'accessories_and_others' => 'user_id',
    'attendance_device' => 'emp_id',
    'cctv' => 'emp_id',
    'desktop_pc' => 'existing_user_id',
    'dvr_nvr' => 'emp_id',
    'laptop' => 'existing_user_id',
    'pabx' => 'emp_id',
    'photocopier' => 'emp_id',
    'printer' => 'emp_id',
    'projector' => 'emp_id',
    'scanner' => 'emp_id',
    'server' => 'emp_id',
    'switch' => 'emp_id'
];

echo "Searching for User ID: $id\n";
foreach ($tables as $table => $col) {
    try {
        $stmt = $pdo->prepare("SELECT * FROM `$table` WHERE `$col` = :id LIMIT 1");
        $stmt->execute(['id' => $id]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        if ($row) {
            echo "Found in Table: $table\n";
            print_r($row);
        }
    } catch (Exception $e) {}
}
?>
