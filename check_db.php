<?php
try {
    $pdo = new PDO("mysql:host=127.0.0.1;port=3306", "root", "pgadmin");
    $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    $stmt = $pdo->query("SHOW DATABASES LIKE 'inventory_db'");
    if ($stmt->rowCount() == 0) {
        echo "Creating database...\n";
        $pdo->exec("CREATE DATABASE inventory_db");
    }
    
    // Check if tables exist
    $pdo->exec("USE inventory_db");
    $stmt = $pdo->query("SHOW TABLES");
    if ($stmt->rowCount() == 0) {
        echo "Importing SQL...\n";
        $sql = file_get_contents('inventory_db.sql');
        $pdo->exec($sql);
        echo "Import complete!\n";
    } else {
        echo "Database and tables already exist.\n";
    }
} catch (PDOException $e) {
    echo "Error: " . $e->getMessage();
}
