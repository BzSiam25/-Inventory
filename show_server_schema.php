<?php
include 'C:/Users/user/inventory/inventory/config.php';
$stmt = $pdo->query("SHOW CREATE TABLE server");
print_r($stmt->fetch(PDO::FETCH_ASSOC));
?>