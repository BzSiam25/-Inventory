<?php
include 'config.php';
$stmt = $pdo->query("SHOW CREATE TABLE server");
print_r($stmt->fetch(PDO::FETCH_ASSOC));
?>

