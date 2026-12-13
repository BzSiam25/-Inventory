<?php
require_once 'config.php';

$category = trim($_GET['category'] ?? '');
$category_id = intval($_GET['category_id'] ?? 0);
$product_id = intval($_GET['product_id'] ?? 0);
$unique_id = trim($_GET['unique_id'] ?? '');

if ($category_id > 0 && empty($category)) {
    $stmt = $pdo->prepare("SELECT name FROM categories WHERE id = ?");
    $stmt->execute([$category_id]);
    $cat_db = $stmt->fetchColumn();
    if ($cat_db) {
        $category = $cat_db;
    }
}

if ($product_id > 0 && empty($category)) {
    $stmt = $pdo->prepare("SELECT category FROM stock_catalog WHERE id = ?");
    $stmt->execute([$product_id]);
    $cat_db = $stmt->fetchColumn();
    if ($cat_db) {
        $category = $cat_db;
    }
}

if ($unique_id != '' && empty($category)) {
    $stmt = $pdo->prepare("SELECT name FROM categories WHERE short_name = ? LIMIT 1");
    $stmt->execute([$unique_id]);
    $cat_list = $stmt->fetchColumn();
    if ($cat_list) {
        $category = $cat_list;
    }
}

$file_map = [
    'rf laptop' => 'laptop.php',
    'rf_laptop' => 'laptop.php',
    'rf-laptop' => 'laptop.php',
    'rflaptop' => 'laptop.php',
    'laptop' => 'laptop.php',
    'desktop' => 'desktop_pc.php',
    'desktop pc' => 'desktop_pc.php',
    'desktop_pc' => 'desktop_pc.php',
    'printer' => 'printer.php',
    'scanner' => 'scanner.php',
    'server' => 'server.php',
    'cctv' => 'cctv.php',
    'cctv camera' => 'cctv.php',
    'dvr_nvr' => 'dvr_nvr.php',
    'dvr/nvr' => 'dvr_nvr.php',
    'dvr & nvr' => 'dvr_nvr.php',
    'pabx' => 'pabx.php',
    'photocopier' => 'photocopier.php',
    'projector' => 'projector.php',
    'router_and_ap' => 'router_and_ap.php',
    'router & ap' => 'router_and_ap.php',
    'router/ap' => 'router_and_ap.php',
    'router' => 'router_and_ap.php',
    'access point' => 'router_and_ap.php',
    'switch' => 'switch.php',
    'attendance device' => 'attendance_device.php',
    'attendance_device' => 'attendance_device.php',
    'accessories_and_others' => 'accessories_and_others.php',
    'accessories' => 'accessories_and_others.php',
    'others' => 'accessories_and_others.php'
];

$normalized_cat = strtolower(trim(str_replace(['-', '_'], ' ', $category)));
$file_name = '';

foreach ($file_map as $key => $file) {
    if (strpos($normalized_cat, $key) !== false || $key == $normalized_cat) {
        $file_name = $file;
        break;
    }
}

if (!$file_name) {
    $test_file = str_replace(' ', '_', $normalized_cat) . '.php';
    if (file_exists(__DIR__ . '/' . $test_file)) {
        $file_name = $test_file;
    }
}

$extracted_html = '';

if ($file_name && file_exists(__DIR__ . '/' . $file_name)) {
    $content = file_get_contents(__DIR__ . '/' . $file_name);
    
    if (preg_match('/<div class="entry-form-grid">(.*?)<\/form>/s', $content, $gridMatch)) {
        $gridHtml = $gridMatch[1];
        
        preg_match_all('/<div class="col-md-\d+[^"]*">(.*?)<\/div>\s*<\/div>/s', $gridHtml, $colMatches);
        
        $fields_html = [];
        foreach ($colMatches[0] as $col) {
            if (preg_match('/name="(unique_code|company_code|prd_serial_number|purbani_serial_number|existing_user|existing_user_id|existing_dept|existing_company|purchased_for_user|purchased_for_user_id|purchased_for_dept|emp_id)"/i', $col)) {
                continue;
            }
            if (preg_match('/name="(brand_model|processor|ram|display_size|nv|ssd|hdd|motherboard|casing|psu|graphics_card|keyboard_mouse|color_bw|toner_cartiage|specification|mode|channel|port_count|camera_type)"/i', $col)) {
                $cleanCol = preg_replace('/\s+required/i', '', $col);
                $fields_html[] = $cleanCol;
            }
        }
        if (!empty($fields_html)) {
            $extracted_html = implode("\n", $fields_html);
        }
    }
}

if (empty($extracted_html)) {
    $extracted_html = '
    <div class="col-md-4">
        <label class="form-label text-primary">Brand / Model *</label>
        <input type="text" name="brand_model" id="brand_model" class="form-control border-primary" placeholder="Enter Brand / Model" required>
    </div>
    <div class="col-md-8">
        <label class="form-label">Specification</label>
        <input type="text" name="specification" class="form-control" placeholder="General Specification">
    </div>';
}

header('Content-Type: application/json');
echo json_encode([
    'status' => 'success',
    'category' => $category,
    'file_name' => $file_name,
    'html' => $extracted_html
]);
exit;
