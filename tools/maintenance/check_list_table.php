<?php
include 'config.php';
$stmt = $pdo->query('SELECT id, name, slug, short_name, status FROM categories WHERE short_name IS NOT NULL ORDER BY name LIMIT 20');
print_r($stmt->fetchAll(PDO::FETCH_ASSOC));
?>

