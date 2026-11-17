<?php
require_once __DIR__ . '/../config.php';

$_SESSION['role'] = 'super_admin';
$_SESSION['company'] = 'HO';
$_SESSION['logged_in'] = true;

echo "Testing Task 4: Stock-In Autofill Data for Asset Assignment...\n";

$test_sn = 'TEST-AUTOFILL-SN-' . time();
$test_spec = 'Processor: Intel Core i7-1165G7 | RAM: 32GB DDR4 | Storage: 1TB NVMe SSD | Display: 14 inch FHD';
$test_brand = 'HP EliteBook 840 G8';

$pdo->beginTransaction();

try {
    // 1. Resolve or insert product catalog row
    $st_p = $pdo->prepare("SELECT id FROM products WHERE LOWER(product_name) = 'laptop' LIMIT 1");
    $st_p->execute();
    $pid = $st_p->fetchColumn();
    if (!$pid) {
        $st_ins = $pdo->prepare("INSERT INTO products (product_name, category, current_stock, tracking_type) VALUES ('Laptop', 'Laptop', 1, 'Serialized')");
        $st_ins->execute();
        $pid = (int)$pdo->lastInsertId();
    }

    // 2. Insert stock_in record
    $st_in = $pdo->prepare("
        INSERT INTO stock_in (
            product_id, quantity, company_code, brand_model, specification,
            prd_serial_number, purbani_serial_number, present_status, details_status,
            sr_date, consignee_company, purchase_from, unit_price, total_cost
        ) VALUES (
            ?, 1, 'HO', ?, ?,
            ?, 'HO-LAP-TEST', 'In Stock', 'pending',
            CURDATE(), 'HO', 'HP Authorized', 95000, 95000
        )
    ");
    $st_in->execute([$pid, $test_brand, $test_spec, $test_sn]);
    $stock_id = (int)$pdo->lastInsertId();

    // 3. Test get_stock_in_assets query logic
    $query = "
        SELECT s.*, p.product_name, p.category 
        FROM stock_in s
        LEFT JOIN products p ON s.product_id = p.id
        WHERE (s.company_code = 'HO' OR s.consignee_company = 'HO')
          AND s.present_status = 'In Stock'
          AND s.id = ?
        ORDER BY s.id DESC
    ";
    $stmt = $pdo->prepare($query);
    $stmt->execute([$stock_id]);
    $row = $stmt->fetch(PDO::FETCH_ASSOC);

    if (!$row) {
        throw new Exception("get_stock_in_assets did not find stock_in row ID {$stock_id}");
    }

    $brand_val = !empty($row['brand_model']) ? $row['brand_model'] : (!empty($row['product_name']) ? $row['product_name'] : '');
    $returned_spec = $row['specification'] ?? '';

    echo "Fetched asset from get_stock_in_assets:\n";
    echo "  brand_model:   '{$brand_val}'\n";
    echo "  specification: '{$returned_spec}'\n";

    if ($brand_val !== $test_brand) {
        throw new Exception("Expected brand_model '{$test_brand}', got '{$brand_val}'");
    }

    if ($returned_spec !== $test_spec) {
        throw new Exception("Expected specification '{$test_spec}', got '{$returned_spec}'");
    }

    // 4. Verify client-side parsing contract from stock_in_autofill_card.php
    $cardJs = file_get_contents(__DIR__ . '/../stock_in_autofill_card.php');
    if (strpos($cardJs, "setVal('specification', item.specification)") === false) {
        throw new Exception("stock_in_autofill_card.php does not set specification");
    }
    if (strpos($cardJs, "setVal('brand_model', brand)") === false && strpos($cardJs, "brandSelect.id = 'brand_model'") === false) {
        throw new Exception("stock_in_autofill_card.php does not populate brand_model");
    }

    echo "PASS: Stock-in asset autofill accurately returns and maps Brand/Model and Specification!\n";

} finally {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    echo "Cleaned up test data.\n";
}
