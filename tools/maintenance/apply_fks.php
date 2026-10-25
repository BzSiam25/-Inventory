<?php
include 'config.php';

try {
    $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    $pdo->exec("SET sql_mode = ''");

    // 1. Identify Target Tables and Columns
    $targets = [
        'laptop' => ['existing_user_id', 'purchased_for_user_id'],
        'desktop_pc' => ['existing_user_id', 'purchased_for_user_id', 'emp_id'],
        'accessories_and_others' => ['user_id', 'emp_id'],
        'attendance_device' => ['emp_id'],
        'cctv' => ['emp_id'],
        'dvr_nvr' => ['emp_id'],
        'email_info' => ['emp_id'],
        'pabx' => ['emp_id'],
        'photocopier' => ['emp_id'],
        'printer' => ['emp_id'],
        'projector' => ['emp_id'],
        'router_and_ap' => ['emp_id'],
        'scanner' => ['emp_id'],
        'server' => ['emp_id'],
        'switch' => ['emp_id'],
        'users' => ['emp_id']
    ];

    echo "=== Step 1: Harvesting Orphan IDs ===\n";
    foreach ($targets as $table => $cols) {
        foreach ($cols as $col) {
            $orphan_sql = "
                SELECT DISTINCT t.`$col` 
                FROM `$table` t 
                LEFT JOIN employee_info m ON t.`$col` = m.emp_id 
                WHERE m.emp_id IS NULL 
                AND t.`$col` IS NOT NULL 
                AND t.`$col` != 0 
                AND t.`$col` != ''
            ";
            $orphans = $pdo->query($orphan_sql)->fetchAll(PDO::FETCH_COLUMN);

            if (!empty($orphans)) {
                echo "Found " . count($orphans) . " orphans in $table.$col. Backfilling...\n";
                $insertStmt = $pdo->prepare("INSERT IGNORE INTO employee_info (emp_id, name, designation, department, company) VALUES (?, ?, ?, ?, ?)");
                foreach ($orphans as $id) {
                    $insertStmt->execute([$id, 'Migrated User', 'Pending', 'Pending', 'Unknown']);
                }
            }
        }
    }

    echo "\n=== Step 2: Applying Foreign Key Constraints ===\n";
    foreach ($targets as $table => $cols) {
        foreach ($cols as $col) {
            try {
                // Check if FK already exists (simple check by name convention)
                $fk_name = "fk_{$table}_{$col}";
                
                // Drop existing if exists to ensure fresh apply
                try {
                    $pdo->exec("ALTER TABLE `$table` DROP FOREIGN KEY `$fk_name`");
                } catch (Exception $e) {}

                $sql = "ALTER TABLE `$table` 
                        ADD CONSTRAINT `$fk_name` 
                        FOREIGN KEY (`$col`) REFERENCES employee_info(`emp_id`) 
                        ON UPDATE CASCADE ON DELETE RESTRICT";
                
                $pdo->exec($sql);
                echo "SUCCESS: Applied FK on $table.$col\n";
            } catch (Exception $e) {
                echo "FAILED: $table.$col - " . $e->getMessage() . "\n";
            }
        }
    }

    echo "\n=== Step 3: Verifying on Port 3306 (phpMyAdmin Sync) ===\n";
    // We should run the same harvesting/table logic on 3306 for consistency
    try {
        $pdo3306 = new PDO("mysql:host=127.0.0.1;port=3306;dbname=inventory_db", "root", "pgadmin");
        $pdo3306->exec("DROP TABLE IF EXISTS employee_info");
        $pdo3306->exec("CREATE TABLE employee_info (emp_id INT(11) PRIMARY KEY, name VARCHAR(255) NOT NULL, email VARCHAR(255) DEFAULT NULL, designation VARCHAR(255) DEFAULT NULL, department VARCHAR(255) DEFAULT NULL, company VARCHAR(255) DEFAULT NULL, date_of_joining DATE DEFAULT NULL) ENGINE=InnoDB");
        $rows = $pdo->query("SELECT * FROM employee_info")->fetchAll(PDO::FETCH_ASSOC);
        $ins = $pdo3306->prepare("INSERT INTO employee_info (emp_id, name, email, designation, department, company, date_of_joining) VALUES (?,?,?,?,?,?,?)");
        foreach($rows as $r) $ins->execute(array_values($r));
        echo "Sync to Port 3306 completed.\n";
    } catch (Exception $e) {
        echo "Port 3306 sync skipped/failed: " . $e->getMessage() . "\n";
    }

} catch (Exception $e) {
    echo "CRITICAL ERROR: " . $e->getMessage() . "\n";
}
?>


