<?php
include 'C:/Users/user/inventory/inventory/config.php';
$stmt = $pdo->query("DESCRIBE server");
foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $row) {
    echo $row['Field'] . " - Key: " . $row['Key'] . "\n";
}
