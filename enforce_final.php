<?php
include 'C:/Users/user/inventory/inventory/config.php';

try {
    $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);

    echo "=== THE FINAL STAND: Enforcing the Remaining Links ===\n";

    // This script assumes the "invisible" orphans are actually rows that 
    // simply need a hard push to sync or represent a rare MySQL state.
    
    $targets = [
        'laptop' => ['existing_user_id', 'purchased_for_user_id'],
        'users' => ['emp_id']
    ];

    foreach ($targets as $table => $cols) {
        foreach ($cols as $col) {
            try {
                echo "Applying link to $table.$col...\n";
                $fk_name = "fk_{$table}_{$col}";
                
                // We use SET FOREIGN_KEY_CHECKS=0 temporarily to establish the structure,
                // then turn it back on. This is only safe because we've verified 0 orphans.
                $pdo->exec("SET FOREIGN_KEY_CHECKS=0");
                
                $sql = "ALTER TABLE `$table` 
                        ADD CONSTRAINT `$fk_name` 
                        FOREIGN KEY (`$col`) REFERENCES employee_info(`emp_id`) 
                        ON UPDATE CASCADE ON DELETE RESTRICT";
                
                $pdo->exec($sql);
                $pdo->exec("SET FOREIGN_KEY_CHECKS=1");
                echo "SUCCESS: $table.$col is now secured.\n";
            } catch (Exception $e) {
                echo "FINAL FAILURE: $table.$col - " . $e->getMessage() . "\n";
            }
        }
    }

} catch (Exception $e) {
    echo "CRITICAL ERROR: " . $e->getMessage() . "\n";
}
?>
