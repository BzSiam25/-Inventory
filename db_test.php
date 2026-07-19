<?php
error_reporting(E_ALL);
ini_set('display_errors', 1);
echo "PHP version: " . phpversion() . "\n";
echo "PDO drivers: " . implode(', ', PDO::getAvailableDrivers()) . "\n";

$host = "127.0.0.1";
$port = 3306;
try {
    $pdo = new PDO("mysql:host=$host;port=$port;dbname=inventory_db", "root", "pgadmin");
    echo "Connection OK\n";
    $pdo->query("SELECT 1");
    echo "Query OK\n";
} catch (Exception $e) {
    echo "Error: " . $e->getMessage() . "\n";
    echo "Code: " . $e->getCode() . "\n";
}
