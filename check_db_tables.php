<?php
$host = "127.0.0.1";
$port = "3307";
$db_name = "inventory_db";
$username = "root";
$password = "pgadmin";

try {
    $pdo = new PDO("mysql:host=$host;port=$port;dbname=$db_name", $username, $password);
    echo "Connected successfully\n";
    $stmt = $pdo->query("SHOW TABLES");
    $tables = $stmt->fetchAll(PDO::FETCH_COLUMN);
    if (empty($tables)) {
        echo "No tables found in $db_name\n";
    } else {
        echo "Tables in $db_name:\n";
        foreach ($tables as $table) {
            echo "- $table\n";
        }
    }
} catch (PDOException $e) {
    echo "Connection failed: " . $e->getMessage() . "\n";
}
