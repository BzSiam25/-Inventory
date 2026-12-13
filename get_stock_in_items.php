<?php
// get_stock_in_items.php - API endpoint to retrieve available stock_in items
require_once __DIR__ . '/config.php';
require_once __DIR__ . '/stock_availability_helper.php';
header('Content-Type: application/json');
header('Cache-Control: no-store');

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}
if (empty($_SESSION['logged_in'])) { http_response_code(401); echo json_encode(['error'=>'Please sign in again.']); exit; }

$company = isset($_GET['company']) ? trim($_GET['company']) : '';
$category = isset($_GET['category']) ? trim($_GET['category']) : '';
if ($company === '' || strcasecmp($company, 'ALL') === 0 || !check_company_access($company)) {
    http_response_code(403); echo json_encode(['error'=>'Select an authorized company.']); exit;
}

if (empty($category)) {
    echo json_encode([]);
    exit;
}

try {
    $norm_cat = strtolower(preg_replace('/[^a-z0-9]/i', '', $category));
    $table_name = get_table_for_category($pdo, $category);
    $norm_tbl = strtolower(preg_replace('/[^a-z0-9]/i', '', $table_name ?: ''));
    $norm_slug = '';

    try {
        $stmt_cat = $pdo->prepare("SELECT slug, name FROM categories WHERE LOWER(REPLACE(REPLACE(REPLACE(name, ' ', ''), '-', ''), '_', '')) = :nc1 OR LOWER(REPLACE(REPLACE(REPLACE(slug, ' ', ''), '-', ''), '_', '')) = :nc2 LIMIT 1");
        $stmt_cat->execute([':nc1' => $norm_cat, ':nc2' => $norm_cat]);
        if ($cat_row = $stmt_cat->fetch(PDO::FETCH_ASSOC)) {
            $norm_slug = strtolower(preg_replace('/[^a-z0-9]/i', '', $cat_row['slug']));
        }
    } catch (Exception $e) {}

    $return_filter=in_array('returned_asset_id',$pdo->query('SHOW COLUMNS FROM stock_in')->fetchAll(PDO::FETCH_COLUMN),true)?' AND s.returned_asset_id IS NULL ':'';
    $stmt = $pdo->prepare("
        SELECT s.*, p.category as prod_cat, p.product_name 
        FROM stock_in s 
        JOIN stock_catalog p ON s.product_id = p.id
        WHERE (
            s.company_code = :company 
            OR s.consignee_company = :company 
            OR :company = '' 
            OR :company = 'ALL'
          )
          AND (
            LOWER(REPLACE(REPLACE(REPLACE(p.category, ' ', ''), '-', ''), '_', '')) IN (:norm_cat, :norm_slug, :norm_tbl)
            OR LOWER(REPLACE(REPLACE(REPLACE(p.product_name, ' ', ''), '-', ''), '_', '')) IN (:norm_cat, :norm_slug, :norm_tbl)
            OR (:norm_cat LIKE '%dvr%' AND (LOWER(p.category) LIKE '%dvr%' OR LOWER(p.category) LIKE '%nvr%'))
            OR (:norm_cat LIKE '%nvr%' AND (LOWER(p.category) LIKE '%dvr%' OR LOWER(p.category) LIKE '%nvr%'))
            OR (:norm_cat LIKE '%router%' AND (LOWER(p.category) LIKE '%router%' OR LOWER(REPLACE(REPLACE(REPLACE(p.category, ' ', ''), '-', ''), '_', '')) IN ('ap','wap','accesspoint','accesspoints')))
            OR (:norm_cat LIKE '%access%' AND (LOWER(p.category) LIKE '%access%' OR LOWER(p.category) LIKE '%other%'))
            OR (:norm_cat LIKE '%laptop%' AND LOWER(p.category) LIKE '%laptop%')
          )
          AND (s.present_status = 'In Stock' OR s.present_status IS NULL OR s.present_status = '' OR s.present_status = 'Available')
        $return_filter
        ORDER BY CASE WHEN s.company_code = :company THEN 0 ELSE 1 END, s.id DESC
    ");
    $stmt->execute([
        ':company' => $company,
        ':norm_cat' => $norm_cat,
        ':norm_slug' => $norm_slug ?: $norm_cat,
        ':norm_tbl' => $norm_tbl ?: $norm_cat
    ]);
    $items = stock_rows_with_custody($pdo, $stmt->fetchAll(PDO::FETCH_ASSOC));
    $items = array_values(array_filter($items, static function ($row) use ($company) {
        $effectiveCompany = trim($row['company_code'] ?: ($row['consignee_company'] ?? ''));
        return strcasecmp($effectiveCompany, $company) === 0 && stock_unit_availability($row)['available'] > 0;
    }));

    // Ensure fallback brand_model and field aliases
    foreach ($items as &$item) {
        if (empty($item['brand_model']) && !empty($item['product_name'])) {
            $item['brand_model'] = $item['product_name'];
        }
        $specData = isset($item['specification_data']) ? (is_array($item['specification_data']) ? $item['specification_data'] : json_decode($item['specification_data'], true)) : null;
        $rep_w = trim((string)($item['replacement_warranty'] ?? ''));
        $svc_w = trim((string)($item['service_warranty'] ?? ''));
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
        } elseif (!empty($item['specification']) && preg_match('/(?:warranty|warrenty)\s*[:=-]?\s*([^|\n;,]+)/i', $item['specification'], $m_war)) {
            $w_period = trim($m_war[1]);
            $rep_w = $w_period;
        }
        $item['replacement_warranty'] = $rep_w;
        $item['service_warranty'] = $svc_w;
        $item['warranty_period'] = $w_period;
        if (empty($item['purchase_date']) && !empty($item['sr_date'])) {
            $item['purchase_date'] = $item['sr_date'];
        }
        if (empty($item['purchase_from_vendor']) && !empty($item['purchase_from'])) {
            $item['purchase_from_vendor'] = $item['purchase_from'];
        }
    }

    echo json_encode($items);
} catch (Exception $e) {
    echo json_encode(['error' => $e->getMessage()]);
}
