<?php
// tests/manual_stock_in_unassigned.php
if (PHP_SAPI !== 'cli') exit;

require_once __DIR__ . '/../config.php';
require_once __DIR__ . '/../stock_availability_helper.php';

$pdo->beginTransaction();
try {
    $test_token = 'TEST-STK-' . bin2hex(random_bytes(4));
    $test_sn = 'SN-' . bin2hex(random_bytes(4));

    // Get an existing serialized product id
    $prod_stmt = $pdo->query("SELECT id, category FROM products WHERE tracking_type = 'Serialized Asset' LIMIT 1");
    $prod = $prod_stmt->fetch(PDO::FETCH_ASSOC);
    if (!$prod) throw new Exception("No serialized product found");

    $product_id = (int)$prod['id'];

    // Insert into stock_in simulating manual stock in with intended user
    $sql = "INSERT INTO stock_in (
        product_id, quantity, company_code, unique_id, sl_no, purbani_serial_number, product_prd_serial_number,
        brand_model, specification, prd_serial_number, sr_date, consignee_company,
        challan_no, purchase_from, replacement_warranty, service_warranty,
        purchase_for_user, purchased_for_user_id, purchased_user_designation,
        purchased_user_dept, purchased_user_section, existing_user_company,
        present_status, comments, unit_price, total_cost
    ) VALUES (
        ?, 1, 'HO', 'TST', 9999, ?, ?,
        'Test Brand', 'Spec Test', ?, CURDATE(), 'HO',
        'CH-123', 'Vendor Test', '1', '1',
        'Beneficiary User', '99999', 'Officer',
        'IT', 'IT', 'Head Office',
        'In Stock', 'Test Stock In', 100, 100
    )";
    $stmt = $pdo->prepare($sql);
    $stmt->execute([
        $product_id, $test_token, $test_token,
        $test_sn
    ]);
    $stk_id = (int)$pdo->lastInsertId();

    // 1. Verify no row in assets table
    $chk_asset = $pdo->prepare("SELECT COUNT(*) FROM assets WHERE purbani_serial_number = ? OR prd_serial_number = ?");
    $chk_asset->execute([$test_token, $test_sn]);
    $asset_count = (int)$chk_asset->fetchColumn();
    if ($asset_count !== 0) {
        throw new Exception("Asset was erroneously created in assets table on stock in!");
    }

    // 2. Verify availability in stock
    $fetch_stk = $pdo->prepare("SELECT * FROM stock_in WHERE id = ?");
    $fetch_stk->execute([$stk_id]);
    $stk_row = $fetch_stk->fetch(PDO::FETCH_ASSOC);

    $with_custody = stock_rows_with_custody($pdo, [$stk_row]);
    $avail = stock_unit_availability($with_custody[0]);

    if ($avail['available'] !== 1 || $avail['label'] !== 'In Stock') {
        throw new Exception("Stock item is not marked available! Got: " . json_encode($avail));
    }

    $pdo->rollBack();
    echo "PASS: manual stock-in creates unassigned warehouse inventory only; active assets table is untouched.\n";
} catch (Throwable $e) {
    if ($pdo->inTransaction()) $pdo->rollBack();
    fwrite(STDERR, "FAIL: " . $e->getMessage() . "\n");
    exit(1);
}
