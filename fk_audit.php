<?php
include 'C:/Users/user/inventory/inventory/config.php';

function fkAudit($pdo) {
    echo "=== FOREIGN KEY READINESS AUDIT: inventory_db ===\n";
    echo str_repeat("=", 80) . "\n";
    echo sprintf("%-25s | %-20s | %-10s | %-10s | %-15s\n", "Table Name", "ID Column", "Type", "Orphans", "Status");
    echo str_repeat("-", 80) . "\n";

    // Master definition
    $master_table = 'employee_info';
    $master_col = 'emp_id';

    // Get all tables
    $tables = $pdo->query("SHOW TABLES")->fetchAll(PDO::FETCH_COLUMN);

    foreach ($tables as $table) {
        if ($table === $master_table) continue;

        // Get columns for this table
        $columns = $pdo->query("DESCRIBE `$table`")->fetchAll(PDO::FETCH_ASSOC);
        
        // Potential ID columns to check
        $id_patterns = ['emp_id', 'user_id', 'existing_user_id', 'purchased_for_user_id'];
        
        foreach ($columns as $col) {
            $col_name = $col['Field'];
            $is_match = false;
            foreach ($id_patterns as $pattern) {
                if (strcasecmp($col_name, $pattern) == 0) {
                    $is_match = true;
                    break;
                }
            }

            if ($is_match) {
                $type = $col['Type'];
                
                // Check Orphans
                // We ignore 0 and NULL as they are often used for "unassigned" in non-strict schemas
                $orphan_sql = "
                    SELECT COUNT(*) 
                    FROM `$table` t 
                    LEFT JOIN `$master_table` m ON t.`$col_name` = m.`$master_col` 
                    WHERE m.`$master_col` IS NULL 
                    AND t.`$col_name` IS NOT NULL 
                    AND t.`$col_name` != 0 
                    AND t.`$col_name` != ''
                ";
                
                $orphans = $pdo->query($orphan_sql)->fetchColumn();

                // Determine Status
                $status = "READY";
                if (stripos($type, 'int') === false) {
                    $status = "MISMATCH";
                } elseif ($orphans > 0) {
                    $status = "CLEANUP";
                }

                echo sprintf("%-25s | %-20s | %-10s | %-10s | %-15s\n", 
                    $table, 
                    $col_name, 
                    strtoupper(explode('(', $type)[0]), 
                    $orphans, 
                    $status
                );
            }
        }
    }
}

try {
    fkAudit($pdo);
} catch (Exception $e) {
    echo "Error: " . $e->getMessage() . "\n";
}
?>
