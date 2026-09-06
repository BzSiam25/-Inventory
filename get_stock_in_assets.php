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

$norm_cat = strtolower(preg_replace('/[^a-z0-9]/i', '', $category));

if ($table_name) {
    try {
        $sql_in = "SELECT s.*, p.product_name, p.category AS prod_cat, p.tracking_type 
                   FROM stock_in s 
                   JOIN products p ON s.product_id = p.id 
                   WHERE (
                     LOWER(REPLACE(REPLACE(p.category, '-', ''), '_', '')) = :norm_cat
                     OR LOWER(REPLACE(REPLACE(p.product_name, '-', ''), '_', '')) = :norm_cat
                   )
                   AND (s.present_status = 'In Stock' OR s.present_status IS NULL OR s.present_status = '')
                   ORDER BY CASE WHEN s.company_code = :company THEN 0 ELSE 1 END, s.id DESC";
        $stmt_in = $pdo->prepare($sql_in);
        $stmt_in->execute([
            ':company' => $company,
            ':norm_cat' => $norm_cat
        ]);
        $stock_in_rows = $stmt_in->fetchAll(PDO::FETCH_ASSOC);
        foreach ($stock_in_rows as $row) {
            $items[] = [
                'stock_in_id' => $row['id'],
                'product_id' => $row['product_id'],
                'company_code' => $row['company_code'],
                'purbani_serial_number' => $row['purbani_serial_number'] ?: ($row['product_prd_serial_number'] ?: ($row['company_code'] . '-' . ($row['unique_id'] ?: 'ASSET') . '-' . $row['sl_no'])),
                'unique_code' => $row['unique_id'],
                'prd_serial_number' => $row['prd_serial_number'],
                'brand_model' => $row['brand_model'] ?: $row['product_name'],
                'product_name' => $row['product_name'],
                'specification' => $row['specification'],
                'purchase_date' => $row['sr_date'],
                'purchase_from_vendor' => $row['purchase_from'],
                'replacement_warranty' => $row['replacement_warranty'],
                'service_warranty' => $row['service_warranty'],
                'purchased_for_user' => isset($row['purchase_for_user']) ? $row['purchase_for_user'] : (isset($row['purchased_for_user']) ? $row['purchased_for_user'] : ''),
                'purchased_for_user_id' => isset($row['purchased_for_user_id']) ? $row['purchased_for_user_id'] : '',
                'purchased_user_designation' => isset($row['purchased_user_designation']) ? $row['purchased_user_designation'] : '',
                'purchased_user_dept' => isset($row['purchased_user_dept']) ? $row['purchased_user_dept'] : '',
                'purchased_user_section' => isset($row['purchased_user_section']) ? $row['purchased_user_section'] : '',
                'existing_user_company' => isset($row['existing_user_company']) ? $row['existing_user_company'] : '',
                'present_condition' => 'In Stock'
            ];
        }
    } catch (Exception $e) {}
}

if (empty($items) && $table_name) {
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

echo json_encode([
    'status' => 'success',
    'count' => count($items),
    'table' => $table_name,
    'items' => $items
]);
exit;
