<?php
// migrate_assets.php
require 'config.php';

echo "=== STARTING DATABASE NORMALIZATION MIGRATION ===\n\n";

$standard_columns = [
    'company_code', 'unique_code', 'serial_no', 'purbani_serial_number', 'prd_serial_number', 
    'item_name', 'brand_model', 'purchase_from', 'purchase_date', 'warranty_period', 
    'present_condition', 'comments', 'emp_id', 'delete_flag', 'transfer_flag', 
    'scrap_flag', 'location', 'date_and_time'
];

$fields_map = [
    'purchase_from_vendor' => 'purchase_from',
    'item_condition' => 'present_condition',
    'replacement_warranty' => 'warranty_period',
];

// Fetch all categories
try {
    $categories = $pdo->query("SELECT id, name, slug FROM categories")->fetchAll(PDO::FETCH_ASSOC);
} catch (Exception $e) {
    echo "Fatal Error: Failed to fetch categories: " . $e->getMessage() . "\n";
    exit(1);
}

$summary = [];

foreach ($categories as $cat) {
    $cat_id = $cat['id'];
    $cat_name = $cat['name'];
    $table_name = $cat['slug'];

    // Check if the old table exists
    try {
        $check_table = $pdo->query("SHOW TABLES LIKE '{$table_name}'")->fetch();
        if (!$check_table) {
            echo "Skipping Category '{$cat_name}': Old table '{$table_name}' does not exist.\n";
            continue;
        }
    } catch (Exception $e) {
        echo "Error checking table '{$table_name}': " . $e->getMessage() . "\n";
        continue;
    }

    // Fetch all rows from the old table
    try {
        $rows = $pdo->query("SELECT * FROM `{$table_name}`")->fetchAll(PDO::FETCH_ASSOC);
        $total_rows = count($rows);
        echo "Migrating Category '{$cat_name}' (Table '{$table_name}', Rows: {$total_rows})...\n";
    } catch (Exception $e) {
        echo "Error fetching rows from '{$table_name}': " . $e->getMessage() . "\n";
        continue;
    }

    $migrated_count = 0;
    $error_count = 0;

    // Prepare insert statement
    $insert_sql = "
        INSERT INTO `assets` (
            category_id, company_code, unique_code, serial_no, purbani_serial_number, prd_serial_number, 
            item_name, brand_model, purchase_from, purchase_date, warranty_period, present_condition, 
            comments, emp_id, delete_flag, transfer_flag, scrap_flag, location, date_and_time, custom_fields
        ) VALUES (
            :category_id, :company_code, :unique_code, :serial_no, :purbani_serial_number, :prd_serial_number, 
            :item_name, :brand_model, :purchase_from, :purchase_date, :warranty_period, :present_condition, 
            :comments, :emp_id, :delete_flag, :transfer_flag, :scrap_flag, :location, :date_and_time, :custom_fields
        )
    ";
    $stmt = $pdo->prepare($insert_sql);

    foreach ($rows as $row) {
        $insert_data = [
            ':category_id' => $cat_id,
            ':company_code' => null,
            ':unique_code' => null,
            ':serial_no' => null,
            ':purbani_serial_number' => null,
            ':prd_serial_number' => null,
            ':item_name' => null,
            ':brand_model' => null,
            ':purchase_from' => null,
            ':purchase_date' => null,
            ':warranty_period' => null,
            ':present_condition' => null,
            ':comments' => null,
            ':emp_id' => null,
            ':delete_flag' => 0,
            ':transfer_flag' => 0,
            ':scrap_flag' => 0,
            ':location' => null,
            ':date_and_time' => null,
            ':custom_fields' => null
        ];

        $custom_fields = [];

        foreach ($row as $col_name => $val) {
            if (in_array($col_name, $standard_columns)) {
                $insert_data[":{$col_name}"] = $val;
            } elseif (isset($fields_map[$col_name])) {
                $mapped_field = $fields_map[$col_name];
                $insert_data[":{$mapped_field}"] = $val;
            } else {
                $custom_fields[$col_name] = $val;
            }
        }

        $insert_data[':custom_fields'] = !empty($custom_fields) ? json_encode($custom_fields) : null;

        try {
            $stmt->execute($insert_data);
            $migrated_count++;
        } catch (Exception $e) {
            // Log insert failures (e.g. duplicate key for serial numbers if any duplicates existed)
            $error_count++;
        }
    }

    $summary[$cat_name] = [
        'total' => $total_rows,
        'migrated' => $migrated_count,
        'errors' => $error_count
    ];
    echo "Finished Category '{$cat_name}': {$migrated_count} migrated, {$error_count} failed.\n\n";
}

echo "=== MIGRATION SUMMARY ===\n";
echo sprintf("%-25s %-10s %-10s %-10s\n", "Category", "Total Rows", "Migrated", "Errors");
echo str_repeat("-", 60) . "\n";
$total_migrated = 0;
$total_errors = 0;
foreach ($summary as $cat_name => $data) {
    echo sprintf("%-25s %-10d %-10d %-10d\n", $cat_name, $data['total'], $data['migrated'], $data['errors']);
    $total_migrated += $data['migrated'];
    $total_errors += $data['errors'];
}
echo str_repeat("-", 60) . "\n";
echo sprintf("%-25s %-10s %-10d %-10d\n", "TOTAL", "", $total_migrated, $total_errors);
echo "\n=== MIGRATION COMPLETE ===\n";
?>
