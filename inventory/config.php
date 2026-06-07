<?php
// config.php

$host = "127.0.0.1;port=3307";
$db_name = "inventory_db";
$username = "root"; 
$password = "pgadmin"; 

try {
    $pdo = new PDO("mysql:host=$host;dbname=$db_name", $username, $password);
    $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
} catch (PDOException $e) {
    echo "Connection failed: " . $e->getMessage();
}
?>
