<?php
include 'C:/Users/user/inventory/inventory/config.php';

function analyzeTable($pdo) {
    echo "=== MASTER ANALYSIS: employee_info ===\n\n";

    // 1. Schema & Indexes
    echo "[1. STRUCTURAL INTEGRITY]\n";
    $columns = $pdo->query("DESCRIBE employee_info")->fetchAll(PDO::FETCH_ASSOC);
    foreach ($columns as $column) {
        $key = $column['Key'] ? "({$column['Key']})" : "";
        echo " - {$column['Field']}: {$column['Type']} $key\n";
    }
    echo "\n";

    // 2. Data Volume
    $count = $pdo->query("SELECT COUNT(*) FROM employee_info")->fetchColumn();
    echo "[2. DATA VOLUME]\n";
    echo " - Total Unique Profiles: $count\n\n";

    // 3. Data Quality Audit
    echo "[3. DATA QUALITY AUDIT]\n";
    
    // Check for null/empty values in critical fields
    $null_designation = $pdo->query("SELECT COUNT(*) FROM employee_info WHERE designation IS NULL OR designation = ''")->fetchColumn();
    $null_dept = $pdo->query("SELECT COUNT(*) FROM employee_info WHERE department IS NULL OR department = ''")->fetchColumn();
    $null_company = $pdo->query("SELECT COUNT(*) FROM employee_info WHERE company IS NULL OR company = ''")->fetchColumn();

    echo " - Profiles with Missing Designation: $null_designation\n";
    echo " - Profiles with Missing Department: $null_dept\n";
    echo " - Profiles with Missing Company: $null_company\n\n";

    // 4. Company Distribution (Source of Truth Check)
    echo "[4. COMPANY DISTRIBUTION (Top 5)]\n";
    $companies = $pdo->query("SELECT company, COUNT(*) as count FROM employee_info GROUP BY company ORDER BY count DESC LIMIT 5")->fetchAll(PDO::FETCH_ASSOC);
    foreach ($companies as $c) {
        $name = $c['company'] ?: "[Empty]";
        echo " - $name: {$c['count']} employees\n";
    }
    echo "\n";

    // 5. Duplicate Name Detection (Same name, different IDs)
    echo "[5. DUPLICATE NAME DETECTION]\n";
    $dupes = $pdo->query("SELECT name, COUNT(DISTINCT emp_id) as id_count FROM employee_info GROUP BY name HAVING id_count > 1 LIMIT 5")->fetchAll(PDO::FETCH_ASSOC);
    if (empty($dupes)) {
        echo " - No duplicate names found with different IDs. (Good for integrity)\n";
    } else {
        foreach ($dupes as $d) {
            echo " - '{$d['name']}' is used by {$d['id_count']} different IDs.\n";
        }
    }
}

analyzeTable($pdo);
?>
