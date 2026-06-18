<?php
include 'C:/Users/user/inventory/inventory/config.php';
$stmt = $pdo->query("DESCRIBE laptop");
while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
    if ($row['Field'] == 'existing_user_id') {
        print_r($row);
    }
}
?>
