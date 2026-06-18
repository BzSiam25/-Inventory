<?php
include 'C:/Users/user/inventory/inventory/config.php';
$stmt = $pdo->query('SELECT * FROM list LIMIT 10');
print_r($stmt->fetchAll(PDO::FETCH_ASSOC));
?>