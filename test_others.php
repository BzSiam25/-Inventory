<?php
include 'C:/Users/user/inventory/inventory/config.php';
$ids = ['12000130', '17009464', '1200130', '18003538'];
$tables = [
    'accessories_and_others' => 'user_id',
    'desktop_pc' => 'existing_user_id',
    'laptop' => 'existing_user_id'
];

foreach ($ids as $id) {
    echo "--- ID: $id ---\n";
    foreach ($tables as $table => $col) {
        try {
            $stmt = $pdo->prepare("SELECT * FROM `$table` WHERE `$col` = :id LIMIT 1");
            $stmt->execute(['id' => $id]);
            $row = $stmt->fetch(PDO::FETCH_ASSOC);
            if ($row) {
                echo "Found in $table: Name=" . ($row['existing_user'] ?? $row['purchased_for_user'] ?? 'N/A') . 
                     ", Des=" . ($row['existing_user_designation'] ?? $row['user_designation'] ?? 'N/A') . "\n";
            }
        } catch (Exception $e) {}
    }
}
?>
