<?php
// get_category_models.php
// Backend API endpoint for Category -> Model dependent dropdown hierarchy
require_once 'config.php';

header('Content-Type: application/json; charset=utf-8');

// Ensure session is available if needed
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

// Support both category_id and category slug/name
$cat_id = isset($_GET['category_id']) ? (int)$_GET['category_id'] : 0;
$cat_raw = isset($_GET['category']) ? trim($_GET['category']) : '';

try {
    $category_info = null;

    if ($cat_id > 0) {
        $stmt = $pdo->prepare("SELECT id, name, slug, short_name, icon_class FROM categories WHERE id = ? LIMIT 1");
        $stmt->execute([$cat_id]);
        $category_info = $stmt->fetch(PDO::FETCH_ASSOC);
    }

    if (!$category_info && !empty($cat_raw)) {
        $clean_raw = strtolower(trim($cat_raw));
        $norm_dash = str_replace('_', '-', $clean_raw);
        $norm_under = str_replace('-', '_', $clean_raw);
        $norm_space = str_replace(['-', '_'], ' ', $clean_raw);

        $stmt = $pdo->prepare("
            SELECT id, name, slug, short_name, icon_class 
            FROM categories 
            WHERE slug = ? 
               OR slug = ? 
               OR slug = ? 
               OR LOWER(name) = ? 
               OR LOWER(name) = ?
               OR LOWER(short_name) = ?
            LIMIT 1
        ");
        $stmt->execute([$clean_raw, $norm_dash, $norm_under, $clean_raw, $norm_space, $clean_raw]);
        $category_info = $stmt->fetch(PDO::FETCH_ASSOC);
    }

    if (!$category_info) {
        // If still not matched, check if category string exists in products
        if (!empty($cat_raw)) {
            $category_info = [
                'id' => 0,
                'name' => ucfirst($cat_raw),
                'slug' => strtolower(str_replace(' ', '_', $cat_raw)),
                'short_name' => '',
                'icon_class' => 'fas fa-box'
            ];
        } else {
            echo json_encode([
                'status' => 'error',
                'message' => 'Valid Category ID or Category name is required.',
                'models' => []
            ]);
            exit;
        }
    }

    $c_id = (int)$category_info['id'];
    $c_name = $category_info['name'];
    $c_slug = $category_info['slug'];
    $c_short = $category_info['short_name'] ?? '';

    // Collect models from products and assets
    $models_map = [];

    // 1. Fetch registered models from `products` table
    $p_stmt = $pdo->prepare("
        SELECT id, product_name, current_stock, tracking_type, category 
        FROM products 
        WHERE LOWER(TRIM(category)) = LOWER(?) 
           OR LOWER(TRIM(category)) = LOWER(?)
           OR LOWER(REPLACE(REPLACE(category, '_', ' '), '-', ' ')) = LOWER(REPLACE(REPLACE(?, '_', ' '), '-', ' '))
           OR (category IS NOT NULL AND LOWER(category) = LOWER(?))
        ORDER BY product_name ASC
    ");
    $p_stmt->execute([$c_name, $c_slug, $c_name, $c_short]);
    $products = $p_stmt->fetchAll(PDO::FETCH_ASSOC);

    foreach ($products as $p) {
        $name = trim($p['product_name']);
        if ($name === '') continue;
        $norm = strtolower($name);
        if (!isset($models_map[$norm])) {
            $models_map[$norm] = [
                'model_name' => $name,
                'product_id' => (int)$p['id'],
                'current_stock' => (int)($p['current_stock'] ?? 0),
                'tracking_type' => $p['tracking_type'] ?? 'Serialized Asset',
                'source' => 'products'
            ];
        }
    }

    // 2. Fetch distinct models registered in `assets` for this category
    if ($c_id > 0) {
        $a_stmt = $pdo->prepare("
            SELECT DISTINCT brand_model, COUNT(*) as asset_count
            FROM assets 
            WHERE category_id = ? 
              AND brand_model IS NOT NULL 
              AND TRIM(brand_model) != '' 
              AND delete_flag = 0 
            GROUP BY brand_model
            ORDER BY asset_count DESC
        ");
        $a_stmt->execute([$c_id]);
        $asset_models = $a_stmt->fetchAll(PDO::FETCH_ASSOC);

        foreach ($asset_models as $am) {
            $name = trim($am['brand_model']);
            if ($name === '') continue;
            $norm = strtolower($name);
            if (!isset($models_map[$norm])) {
                $models_map[$norm] = [
                    'model_name' => $name,
                    'product_id' => 0,
                    'current_stock' => 0,
                    'tracking_type' => 'Serialized Asset',
                    'source' => 'assets'
                ];
            }
        }
    }

    // 3. Sort models alphabetically
    $models_list = array_values($models_map);
    usort($models_list, function($a, $b) {
        return strcasecmp($a['model_name'], $b['model_name']);
    });

    echo json_encode([
        'status' => 'success',
        'category' => [
            'id' => $c_id,
            'name' => $c_name,
            'slug' => $c_slug,
            'short_name' => $c_short,
            'icon_class' => $category_info['icon_class'] ?? 'fas fa-box'
        ],
        'total_models' => count($models_list),
        'models' => $models_list
    ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;

} catch (Exception $e) {
    echo json_encode([
        'status' => 'error',
        'message' => 'Database error: ' . $e->getMessage(),
        'models' => []
    ]);
    exit;
}
