<?php
include 'config.php';
$stmt = $pdo->query('SELECT company_code, COUNT(*) FROM scrap GROUP BY company_code');
print_r($stmt->fetchAll(PDO::FETCH_ASSOC));
