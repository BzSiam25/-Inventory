<?php
include 'config.php';

try {
    $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    $pdo->exec("SET sql_mode = ''");

    echo "=== MASTER TABLE RE-SYNC (SIGNED INT) ===\n";
    
    // We must ensure the master table is NOT unsigned to match the child tables
    // Step A: Create temporary table
    $pdo->exec("DROP TABLE IF EXISTS employee_info_new");
    $pdo->exec("CREATE TABLE employee_info_new (
        emp_id INT(11) NOT NULL,
        name VARCHAR(255) NOT NULL,
        email VARCHAR(255) DEFAULT NULL,
        designation VARCHAR(255) DEFAULT NULL,
        department VARCHAR(255) DEFAULT NULL,
        company VARCHAR(255) DEFAULT NULL,
        date_of_joining DATE DEFAULT NULL,
        PRIMARY KEY (emp_id)
    ) ENGINE=InnoDB");

    // Step B: Copy data
    $pdo->exec("INSERT INTO employee_info_new (emp_id, name, email, designation, department, company) SELECT emp_id, name, email, designation, department, company FROM employee_info");

    // Step C: Switch tables
    $pdo->exec("DROP TABLE employee_info");
    $pdo->exec("RENAME TABLE employee_info_new TO employee_info");

    echo "Master table 'employee_info' is now SIGNED INT(11).\n";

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

    echo "\n=== APPLYING FOREIGN KEY CONSTRAINTS ===\n";
    foreach ($targets as $table => $cols) {
        foreach ($cols as $col) {
            try {
                $fk_name = "fk_{$table}_{$col}";
                
                // Clear any partial or existing constraint
                try {
                    $pdo->exec("ALTER TABLE `$table` DROP FOREIGN KEY `$fk_name` surface");
                } catch (Exception $e) {}

                // Enforce constraint
                $sql = "ALTER TABLE `$table` 
                        ADD CONSTRAINT `$fk_name` 
                        FOREIGN KEY (`$col`) REFERENCES employee_info(`emp_id`) 
                        ON UPDATE CASCADE ON DELETE RESTRICT";
                
                $pdo->exec($sql);
                echo "SUCCESS: $table.$col linked to employee_info.\n";
            } catch (Exception $e) {
                echo "FAILED: $table.$col - " . $e->getMessage() . "\n";
            }
        }
    }

    echo "\n=== PORT 3306 (phpMyAdmin) FINAL SYNC ===\n";
    try {
        $pdo3306 = new PDO("mysql:host=127.0.0.1;port=3306;dbname=inventory_db", "root", "pgadmin");
        $pdo3306->exec("DROP TABLE IF EXISTS employee_info");
        $pdo3306->exec("CREATE TABLE employee_info (emp_id INT(11) PRIMARY KEY, name VARCHAR(255) NOT NULL, email VARCHAR(255) DEFAULT NULL, designation VARCHAR(255) DEFAULT NULL, department VARCHAR(255) DEFAULT NULL, company VARCHAR(255) DEFAULT NULL, date_of_joining DATE DEFAULT NULL) ENGINE=InnoDB");
        $rows = $pdo->query("SELECT * FROM employee_info")->fetchAll(PDO::FETCH_ASSOC);
        $ins = $pdo3306->prepare("INSERT INTO employee_info (emp_id, name, email, designation, department, company, date_of_joining) VALUES (?,?,?,?,?,?,?)");
        foreach($rows as $r) $ins->execute(array_values($r));
        echo "phpMyAdmin (3306) sync complete.\n";
    } catch (Exception $e) {
        echo "phpMyAdmin sync failed: " . $e->getMessage() . "\n";
    }

} catch (Exception $e) {
    echo "CRITICAL ERROR: " . $e->getMessage() . "\n";
}
?>


