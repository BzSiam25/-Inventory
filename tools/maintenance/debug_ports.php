<?php
function checkDB($port) {
    echo "--- Checking Port $port ---\n";
    try {
        $pdo = new PDO("mysql:host=127.0.0.1;port=$port;dbname=inventory_db", "root", "pgadmin");
        $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
        $stmt = $pdo->query("SHOW TABLES LIKE 'employee_info'");
        $table = $stmt->fetchColumn();
        if ($table) {
            echo "SUCCESS: Table 'employee_info' exists on port $port.\n";
        } else {
            echo "FAIL: Table 'employee_info' does NOT exist on port $port.\n";
        }
    } catch (Exception $e) {
        echo "CONNECTION ERROR: " . $e->getMessage() . "\n";
    }
    echo "\n";
}

checkDB(3307);
checkDB(3306);
?>
