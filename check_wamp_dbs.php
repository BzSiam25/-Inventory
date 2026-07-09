<?php
try {
    $pdo = new PDO("mysql:host=127.0.0.1;port=3307", "root", "pgadmin");
    $stmt = $pdo->query("SHOW DATABASES LIKE 'inventory_db'");
    if ($stmt->rowCount() > 0) {
        echo "Database exists on 3307.\n";
    } else {
        echo "Database missing on 3307. Creating...\n";
        $pdo->exec("CREATE DATABASE inventory_db");
        $pdo->exec("USE inventory_db");
        $sql = file_get_contents('H:\wamp64\www\inventory\inventory_db.sql');
        $pdo->exec($sql);
        echo "Created and imported on 3307!\n";
    }
} catch (Exception $e) {
    echo "Error 3307: " . $e->getMessage() . "\n";
}

try {
    $pdo = new PDO("mysql:host=127.0.0.1;port=3306", "root", "pgadmin");
    $stmt = $pdo->query("SHOW DATABASES LIKE 'inventory_db'");
    if ($stmt->rowCount() > 0) {
        echo "Database exists on 3306.\n";
    } else {
        echo "Database missing on 3306. Creating...\n";
        $pdo->exec("CREATE DATABASE inventory_db");
        $pdo->exec("USE inventory_db");
        $sql = file_get_contents('H:\wamp64\www\inventory\inventory_db.sql');
        $pdo->exec($sql);
        echo "Created and imported on 3306!\n";
    }
} catch (Exception $e) {
    echo "Error 3306: " . $e->getMessage() . "\n";
}
