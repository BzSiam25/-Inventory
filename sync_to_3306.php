<?php
try {
    // Connect to Port 3307 (Source)
    $pdo3307 = new PDO("mysql:host=127.0.0.1;port=3307;dbname=inventory_db", "root", "pgadmin");
    
    // Connect to Port 3306 (Destination - phpMyAdmin)
    $pdo3306 = new PDO("mysql:host=127.0.0.1;port=3306;dbname=inventory_db", "root", "pgadmin");
    $pdo3306->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);

    // 1. Create table on 3306
    $pdo3306->exec("CREATE TABLE IF NOT EXISTS employee_info (
        emp_id INT(11) PRIMARY KEY,
        name VARCHAR(100) NOT NULL,
        designation VARCHAR(100),
        department VARCHAR(100),
        company VARCHAR(50)
    )");

    // 2. Fetch data from 3307
    $stmt = $pdo3307->query("SELECT * FROM employee_info");
    $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);

    // 3. Insert into 3306
    $insertStmt = $pdo3306->prepare("INSERT IGNORE INTO employee_info (emp_id, name, designation, department, company) VALUES (?, ?, ?, ?, ?)");
    foreach ($rows as $row) {
        $insertStmt->execute([
            $row['emp_id'],
            $row['name'],
            $row['designation'],
            $row['department'],
            $row['company']
        ]);
    }

    echo "Sync Successful: employee_info table now exists on Port 3306 for phpMyAdmin.\n";

} catch (Exception $e) {
    echo "Error: " . $e->getMessage() . "\n";
}
?>
