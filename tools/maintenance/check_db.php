<?php
require 'config.php';
$stmt = $pdo->query("SELECT * FROM desktop_pc ORDER BY date_and_time DESC LIMIT 5");
print_r($stmt->fetchAll(PDO::FETCH_ASSOC));
?>
