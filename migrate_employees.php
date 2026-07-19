<?php
include 'config.php';

try {
    // 1. Create employee_info table
    $pdo->exec("CREATE TABLE IF NOT EXISTS employee_info (
        emp_id INT(11) PRIMARY KEY,
        name VARCHAR(100) NOT NULL,
        designation VARCHAR(100),
        department VARCHAR(100),
        company VARCHAR(50)
    )");
    echo "Table 'employee_info' created or already exists.\n";

    // 2. Migration Logic - Extract from various sources
    $sources = [
        'users' => [
            'id' => 'emp_id',
            'name' => 'name',
            'designation' => "''",
            'department' => "''",
            'company' => 'factory_name'
        ],
        'laptop' => [
            'id' => 'existing_user_id',
            'name' => 'existing_user',
            'designation' => 'existing_user_designation',
            'department' => 'existing_dept',
            'company' => 'existing_company'
        ],
        'desktop_pc' => [
            'id' => 'existing_user_id',
            'name' => 'existing_user_name',
            'designation' => 'existing_user_designation',
            'department' => 'existing_dept',
            'company' => 'location' // desktop_pc uses location for company in some cases
        ]
    ];

    foreach ($sources as $table => $mapping) {
        echo "Processing $table...\n";
        $sql = "SELECT {$mapping['id']} as emp_id, {$mapping['name']} as name, 
                       {$mapping['designation']} as designation, {$mapping['department']} as department, 
                       {$mapping['company']} as company 
                FROM $table WHERE {$mapping['id']} > 0";
        
        $stmt = $pdo->query($sql);
        while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
            if (empty($row['emp_id']) || empty($row['name'])) continue;

            $insert_sql = "INSERT INTO employee_info (emp_id, name, designation, department, company) 
                           VALUES (:emp_id, :name, :designation, :department, :company)
                           ON DUPLICATE KEY UPDATE 
                           name = IF(name = 'Migrated User' OR name = '' OR name IS NULL, VALUES(name), name),
                           designation = IF(designation = 'Pending' OR designation = '' OR designation IS NULL, VALUES(designation), designation),
                           department = IF(department = 'Pending' OR department = '' OR department IS NULL, VALUES(department), department),
                           company = IF(company = 'Unknown' OR company = '' OR company IS NULL, VALUES(company), company)";
            
            $insert_stmt = $pdo->prepare($insert_sql);
            $insert_stmt->execute([
                ':emp_id' => $row['emp_id'],
                ':name' => $row['name'],
                ':designation' => $row['designation'] ?: '',
                ':department' => $row['department'] ?: '',
                ':company' => $row['company'] ?: ''
            ]);
        }
    }
    echo "Migration completed successfully.\n";

} catch (Exception $e) {
    echo "Error: " . $e->getMessage() . "\n";
}
?>


