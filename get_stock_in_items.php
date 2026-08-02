<?php
// get_stock_in_items.php - API endpoint to retrieve available stock_in items
include 'config.php';
header('Content-Type: application/json');

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

$company = isset($_GET['company']) ? trim($_GET['company']) : '';
$category = isset($_GET['category']) ? trim($_GET['category']) : '';

if (empty($company) || empty($category)) {
    echo json_encode([]);
    exit;
}

try {
    // Normalize category slug for flexible matching across all 15 categories (including DVR/NVR, Router and AP, etc.)
    $stmt = $pdo->prepare("
        SELECT s.*, p.category as prod_cat, p.product_name 
        FROM stock_in s 
        JOIN products p ON s.product_id = p.id 
        WHERE s.company_code = :company 
          AND (
            LOWER(REPLACE(REPLACE(REPLACE(p.category, ' ', '_'), '-', '_'), '&', 'and')) = LOWER(REPLACE(REPLACE(REPLACE(:cat1, ' ', '_'), '-', '_'), '&', 'and'))
            OR LOWER(REPLACE(REPLACE(REPLACE(p.product_name, ' ', '_'), '-', '_'), '&', 'and')) = LOWER(REPLACE(REPLACE(REPLACE(:cat2, ' ', '_'), '-', '_'), '&', 'and'))
            OR (LOWER(:cat3) LIKE '%dvr%' AND (LOWER(p.category) = 'dvr' OR LOWER(p.category) = 'nvr'))
            OR (LOWER(:cat4) LIKE '%nvr%' AND (LOWER(p.category) = 'dvr' OR LOWER(p.category) = 'nvr'))
          )
          AND (s.quantity IS NULL OR s.quantity > 0)
        ORDER BY s.id DESC
    ");
    $stmt->execute([
        ':company' => $company,
        ':cat1' => $category,
        ':cat2' => $category,
        ':cat3' => $category,
        ':cat4' => $category
    ]);
    $items = $stmt->fetchAll(PDO::FETCH_ASSOC);

    echo json_encode($items);
} catch (Exception $e) {
    echo json_encode(['error' => $e->getMessage()]);
}
