<?php
// get_stock_in_items.php - API endpoint to retrieve available stock_in items
include 'config.php';
header('Content-Type: application/json');

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

$company = isset($_GET['company']) ? trim($_GET['company']) : '';
$category = isset($_GET['category']) ? trim($_GET['category']) : '';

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
        JOIN products p ON s.product_id = p.id 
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
            OR (:norm_cat LIKE '%router%' AND (LOWER(p.category) LIKE '%router%' OR LOWER(p.category) LIKE '%ap%'))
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
    $items = $stmt->fetchAll(PDO::FETCH_ASSOC);

    // Ensure fallback brand_model and field aliases
    foreach ($items as &$item) {
        if (empty($item['brand_model']) && !empty($item['product_name'])) {
            $item['brand_model'] = $item['product_name'];
        }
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
