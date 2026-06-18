<?php
include 'C:/Users/user/inventory/inventory/config.php';

try {
    $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);

    echo "=== FINAL INTEGRITY CLEANUP: laptop and users ===\n";

    $check_targets = [
        'laptop' => ['existing_user_id', 'purchased_for_user_id'],
        'users' => ['emp_id']
    ];

    foreach ($check_targets as $table => $cols) {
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
                echo "Found " . count($orphans) . " remaining orphans in $table.$col. Resolving...\n";
                $insertStmt = $pdo->prepare("INSERT IGNORE INTO employee_info (emp_id, name, designation, department, company) VALUES (?, ?, ?, ?, ?)");
                foreach ($orphans as $id) {
                    $insertStmt->execute([$id, 'Migrated User', 'Pending', 'Pending', 'Unknown']);
                }
            }

            // Final attempt to link
            try {
                $fk_name = "fk_{$table}_{$col}";
                $sql = "ALTER TABLE `$table` 
                        ADD CONSTRAINT `$fk_name` 
                        FOREIGN KEY (`$col`) REFERENCES employee_info(`emp_id`) 
                        ON UPDATE CASCADE ON DELETE RESTRICT";
                $pdo->exec($sql);
                echo "SUCCESS: $table.$col is now officially linked.\n";
            } catch (Exception $e) {
                echo "STILL FAILED: $table.$col - " . $e->getMessage() . "\n";
            }
        }
    }

    // Sync to 3306 one last time
    $pdo3306 = new PDO("mysql:host=127.0.0.1;port=3306;dbname=inventory_db", "root", "pgadmin");
    $rows = $pdo->query("SELECT * FROM employee_info")->fetchAll(PDO::FETCH_ASSOC);
    $pdo3306->exec("REPLACE INTO employee_info VALUES " . implode(',', array_fill(0, count($rows), '(?,?,?,?,?)')));
    $stmt = $pdo3306->prepare("REPLACE INTO employee_info VALUES (?,?,?,?,?)");
    foreach($rows as $r) $stmt->execute(array_values($r));
    
    echo "\nAll systems synchronized.\n";

} catch (Exception $e) {
    echo "ERROR: " . $e->getMessage() . "\n";
}
?>
