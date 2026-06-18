<?php
include 'C:/Users/user/inventory/inventory/config.php';
$stmt = $pdo->query('SELECT DISTINCT used_for FROM server LIMIT 10');
print_r($stmt->fetchAll(PDO::FETCH_COLUMN));
?>