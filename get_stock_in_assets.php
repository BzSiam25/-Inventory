<?php
require_once __DIR__ . '/config.php';
require_once __DIR__ . '/stock_availability_helper.php';
require_once __DIR__ . '/stock_unit_employee_snapshot.php';
require_once __DIR__ . '/asset_serial_columns_helper.php';
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}
header('Content-Type: application/json');
header('Cache-Control: no-store');
if (empty($_SESSION['logged_in'])) { http_response_code(401); echo json_encode(['status'=>'error','message'=>'Please sign in again.']); exit; }

$category = trim($_GET['category'] ?? '');
$company = trim($_GET['company'] ?? '');
if ($company === '' || strcasecmp($company, 'ALL') === 0 || !check_company_access($company)) {
    http_response_code(403); echo json_encode(['status'=>'error','message'=>'Select an authorized company.']); exit;
}

if (empty($category)) {
    echo json_encode(['status' => 'error', 'message' => 'Category parameter is required.']);
    exit;
}

$table_name = get_table_for_category($pdo, $category);
$items = [];

$norm_cat = strtolower(preg_replace('/[^a-z0-9]/i', '', $category));
$norm_tbl = strtolower(preg_replace('/[^a-z0-9]/i', '', $table_name ?: ''));
$norm_slug = '';

try {
    $stmt_cat = $pdo->prepare("SELECT slug, name FROM categories WHERE LOWER(REPLACE(REPLACE(REPLACE(name, ' ', ''), '-', ''), '_', '')) = :nc1 OR LOWER(REPLACE(REPLACE(REPLACE(slug, ' ', ''), '-', ''), '_', '')) = :nc2 LIMIT 1");
    $stmt_cat->execute([':nc1' => $norm_cat, ':nc2' => $norm_cat]);
    if ($cat_row = $stmt_cat->fetch(PDO::FETCH_ASSOC)) {
        $norm_slug = strtolower(preg_replace('/[^a-z0-9]/i', '', $cat_row['slug']));
    }
} catch (Exception $e) {}

try {
    $sql_in = "SELECT s.*, p.product_name, p.category AS prod_cat, p.tracking_type 
               FROM stock_in s 
               JOIN stock_catalog p ON s.product_id = p.id
               WHERE (
                 LOWER(REPLACE(REPLACE(REPLACE(p.category, ' ', ''), '-', ''), '_', '')) IN (:norm_cat, :norm_slug, :norm_tbl)
                 OR LOWER(REPLACE(REPLACE(REPLACE(p.product_name, ' ', ''), '-', ''), '_', '')) IN (:norm_cat, :norm_slug, :norm_tbl)
                 OR (:norm_cat LIKE '%dvr%' AND (LOWER(p.category) LIKE '%dvr%' OR LOWER(p.category) LIKE '%nvr%'))
                 OR (:norm_cat LIKE '%nvr%' AND (LOWER(p.category) LIKE '%dvr%' OR LOWER(p.category) LIKE '%nvr%'))
                 OR (:norm_cat LIKE '%router%' AND (LOWER(p.category) LIKE '%router%' OR LOWER(REPLACE(REPLACE(REPLACE(p.category, ' ', ''), '-', ''), '_', '')) IN ('ap','wap','accesspoint','accesspoints')))
                 OR (:norm_cat LIKE '%access%' AND (LOWER(p.category) LIKE '%access%' OR LOWER(p.category) LIKE '%other%'))
                 OR (:norm_cat LIKE '%laptop%' AND LOWER(p.category) LIKE '%laptop%')
               )
               AND (
                 s.company_code = :company 
                 OR s.consignee_company = :company 
                 OR :company = '' 
                 OR :company = 'ALL'
               )
               AND (s.present_status = 'In Stock' OR s.present_status IS NULL OR s.present_status = '' OR s.present_status = 'Available')
               ORDER BY CASE WHEN s.company_code = :company THEN 0 ELSE 1 END, s.id DESC";

    $stmt_in = $pdo->prepare($sql_in);
    $stmt_in->execute([
        ':company' => $company,
        ':norm_cat' => $norm_cat,
        ':norm_slug' => $norm_slug ?: $norm_cat,
        ':norm_tbl' => $norm_tbl ?: $norm_cat
    ]);
    $stock_in_rows = stock_rows_with_custody($pdo, $stmt_in->fetchAll(PDO::FETCH_ASSOC));
    $approvedStockFields = asset_serial_stock_fields($pdo, array_column($stock_in_rows, 'id'), $company);

    foreach ($stock_in_rows as $row) {
        if (stock_unit_availability($row)['available'] < 1) continue;
        $effectiveCompany = trim($row['company_code'] ?: ($row['consignee_company'] ?? ''));
        if (strcasecmp($effectiveCompany, $company) !== 0) continue;
        $brand_val = !empty($row['brand_model']) ? $row['brand_model'] : (!empty($row['product_name']) ? $row['product_name'] : '');
        $psn = !empty($row['purbani_serial_number']) ? $row['purbani_serial_number'] : (!empty($row['product_prd_serial_number']) ? $row['product_prd_serial_number'] : ($row['company_code'] . '-' . ($row['unique_id'] ?: 'ASSET') . '-' . ($row['sl_no'] ?? $row['id'])));
        $specData = isset($row['specification_data']) ? (is_array($row['specification_data']) ? $row['specification_data'] : json_decode($row['specification_data'], true)) : null;
        $person = stock_unit_employee_snapshot($pdo,$row,is_array($specData)?$specData:null);
        $rep_w = trim((string)($row['replacement_warranty'] ?? ''));
        $svc_w = trim((string)($row['service_warranty'] ?? ''));
        if ($rep_w === '' && !empty($specData['replacement_warranty'])) $rep_w = trim((string)$specData['replacement_warranty']);
        if ($svc_w === '' && !empty($specData['service_warranty'])) $svc_w = trim((string)$specData['service_warranty']);

        $w_period = '';
        if ($rep_w !== '' && $svc_w !== '') {
            $w_period = ($rep_w === $svc_w) ? $rep_w : ($rep_w . ' (Replacement) | ' . $svc_w . ' (Service)');
        } elseif ($rep_w !== '') {
            $w_period = $rep_w;
        } elseif ($svc_w !== '') {
            $w_period = $svc_w;
        } elseif (!empty($specData['warranty_period'])) {
            $w_period = trim((string)$specData['warranty_period']);
            $rep_w = $w_period;
        } elseif (!empty($row['specification']) && preg_match('/(?:warranty|warrenty)\s*[:=-]?\s*([^|\n;,]+)/i', $row['specification'], $m_war)) {
            $w_period = trim($m_war[1]);
            $rep_w = $w_period;
        }

        $items[] = [
            'stock_in_id' => $row['id'],
            'product_id' => $row['product_id'],
            'company_code' => $row['company_code'],
            'consignee_company' => $row['consignee_company'] ?? '',
            'purbani_serial_number' => $psn,
            'stock_asset_tag' => trim((string)($row['purbani_serial_number'] ?? '')),
            'asset_columns' => $approvedStockFields[(int)$row['id']] ?? [],
            'unique_code' => $row['unique_id'] ?? '',
            'unique_id' => $row['unique_id'] ?? '',
            'prd_serial_number' => $row['prd_serial_number'] ?? '',
            'serial_no' => $row['sl_no'] ?? '',
            'brand_model' => $brand_val,
            'product_name' => $row['product_name'],
            'specification' => $row['specification'] ?? '',
            'specification_data' => $specData,
            'purchase_date' => $row['sr_date'] ?? '',
            'purchase_from' => $row['purchase_from'] ?? '',
            'purchase_from_vendor' => $row['purchase_from'] ?? '',
            'replacement_warranty' => $rep_w,
            'service_warranty' => $svc_w,
            'warranty_period' => $w_period,
            'purchase_for' => $person['name'],
            'purchased_for_user' => $person['name'],
            'purchased_for_user_id' => $person['emp_id'],
            'purchased_user_designation' => $person['designation'],
            'purchased_for_user_designation' => $person['designation'],
            'purchased_user_dept' => $person['department'],
            'purchased_for_dept' => $person['department'],
            'purchased_user_section' => $person['section'],
            'purchased_for_user_section' => $person['section'],
            'existing_user_company' => $person['company'],
            'purchased_for_user_company' => $person['company'],
            'unit_price' => $row['unit_price'] ?? null,
            'present_condition' => 'Running',
            'comments' => $row['comments'] ?? ''
        ];
    }
} catch (Exception $e) {
    echo json_encode(['status' => 'error', 'message' => $e->getMessage()]);
    exit;
}

echo json_encode([
    'status' => 'success',
    'count' => count($items),
    'table' => $table_name,
    'items' => $items
]);
exit;
