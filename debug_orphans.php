<?php
include 'C:/Users/user/inventory/inventory/config.php';

try {
    $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);

    echo "=== DEBUGGING REMAINING ORPHANS ===\n";

    $targets = [
        'laptop' => ['existing_user_id', 'purchased_for_user_id'],
        'users' => ['emp_id']
    ];

    foreach ($targets as $table => $cols) {
        foreach ($cols as $col) {
            echo "\nTable: $table, Column: $col\n";
            $sql = "
                SELECT t.`$col`, COUNT(*) as count 
                FROM `$table` t 
                LEFT JOIN employee_info m ON t.`$col` = m.emp_id 
                WHERE m.emp_id IS NULL 
                AND t.`$col` IS NOT NULL 
                AND t.`$col` != 0 
                AND t.`$col` != ''
                GROUP BY t.`$col`
            ";
            $orphans = $pdo->query($sql)->fetchAll(PDO::FETCH_ASSOC);
            if (empty($orphans)) {
                echo "No orphans found via LEFT JOIN.\n";
            } else {
                echo "Orphans detected:\n";
                foreach ($orphans as $o) {
                    echo " - ID: '{$o[$col]}' (Count: {$o['count']})\n";
                }
            }
        }
    }

} catch (Exception $e) {
    echo "ERROR: " . $e->getMessage() . "\n";
}
?>
