<?php
try {
    $pdo3306 = new PDO("mysql:host=127.0.0.1;port=3306;dbname=inventory_db", "root", "pgadmin");
    $stmt = $pdo3306->prepare("SELECT * FROM employee_info WHERE emp_id = ?");
    $stmt->execute(["18003835"]);
    $row = $stmt->fetch(PDO::FETCH_ASSOC);
    if ($row) {
        echo "ID found on 3306: " . json_encode($row) . "\n";
    } else {
        echo "ID NOT found on 3306.\n";
    }
} catch (Exception $e) {
    echo "Connection error: " . $e->getMessage() . "\n";
}
?>
