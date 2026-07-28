<?php
require 'config.php';
session_start();
header('Content-Type: application/json');

$category = trim($_GET['category'] ?? '');
$company = trim($_GET['company'] ?? '');

if (empty($category)) {
    echo json_encode(['status' => 'error', 'message' => 'Category parameter is required.']);
    exit;
}

$table_name = get_table_for_category($pdo, $category);
$items = [];

if ($table_name) {
    try {
        $sql = "SELECT * FROM `$table_name` 
                WHERE (present_condition = 'In Stock' OR present_condition IS NULL OR present_condition = '') 
                  AND delete_flag = 0 
                  AND scrap_flag = 0 
                ORDER BY CASE WHEN company_code = :company OR location = :company THEN 0 ELSE 1 END";
        $stmt = $pdo->prepare($sql);
        $stmt->execute([':company' => $company]);
        $items = $stmt->fetchAll(PDO::FETCH_ASSOC);
    } catch (Exception $e) {
        $items = [];
    }
}

if (empty($items)) {
    try {
        $sql_in = "SELECT s.*, p.category, p.tracking_type 
                   FROM stock_in s 
                   JOIN products p ON s.product_id = p.id 
                   WHERE (LOWER(p.category) = LOWER(:cat) OR REPLACE(LOWER(p.category), '-', '_') = LOWER(:table_cat))
                     AND (s.present_status = 'In Stock' OR s.present_status IS NULL OR s.present_status = '')
                   ORDER BY CASE WHEN s.company_code = :company THEN 0 ELSE 1 END, s.id DESC";
        $stmt_in = $pdo->prepare($sql_in);
        $stmt_in->execute([
            ':company' => $company,
            ':cat' => $category,
            ':table_cat' => $category
        ]);
        $stock_in_rows = $stmt_in->fetchAll(PDO::FETCH_ASSOC);
        foreach ($stock_in_rows as $row) {
            $items[] = [
                'stock_in_id' => $row['id'],
                'product_id' => $row['product_id'],
                'company_code' => $row['company_code'],
                'purbani_serial_number' => $row['product_serial_number'] ?: ($row['company_code'] . '-' . ($row['unique_id'] ?: 'ASSET') . '-' . $row['sl_no']),
                'unique_code' => $row['unique_id'],
                'serial_number' => $row['serial_number'],
                'brand_model' => $row['brand_model'],
                'specification' => $row['specification'],
                'purchase_date' => $row['sr_date'],
                'purchase_from_vendor' => $row['purchase_from'],
                'replacement_warranty' => $row['replacement_warranty'],
                'service_warranty' => $row['service_warranty'],
                'present_condition' => 'In Stock'
            ];
        }
    } catch (Exception $e) {}
}

echo json_encode([
    'status' => 'success',
    'count' => count($items),
    'table' => $table_name,
    'items' => $items
]);
exit;
