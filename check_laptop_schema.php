<?php
include 'config.php';
$stmt = $pdo->query('DESCRIBE laptop');
$schema = $stmt->fetchAll(PDO::FETCH_ASSOC);
echo json_encode($schema, JSON_PRETTY_PRINT);


