<?php
try {
    $pdo = new PDO('mysql:host=127.0.0.1;port=3307;dbname=inventory_db', 'root', 'pgadmin');
    $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    
    $stmt = $pdo->query("SHOW CREATE TABLE laptop");
    $row = $stmt->fetch(PDO::FETCH_ASSOC);
    echo $row['Create Table'];
} catch (Exception $e) {
    echo "Error: " . $e->getMessage() . "\n";
}
?>
