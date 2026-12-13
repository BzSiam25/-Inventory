<?php
require_once __DIR__ . '/../config.php';
require_once __DIR__ . '/../product_journey_helper.php';

echo "Testing Product Journey Helper...\n";

// 1. Create mock data for full lifecycle testing
$test_serial = 'TEST-JOURNEY-' . time();
$test_hw_serial = 'HW-' . time();
$test_req_id = 'REQ-JRN-' . time();

$pdo->beginTransaction();

// 1a. Requisition
$pdo->prepare("INSERT INTO product_requisition (requisition_id, company_name, req_date, requested_by, designation, dept, required_type, receiving_status) VALUES (?, 'HO', '2026-01-10', 'Requester Bob', 'Manager', 'IT', 'IT Product', 'Completed')")->execute([$test_req_id]);
save_product_beneficiaries($pdo, $test_req_id, [['emp_id'=>'99901','name'=>'Target Alice','status'=>'Existing','join_date'=>null,'designation'=>'','dept'=>'','section'=>'']]);

$pdo->prepare("INSERT INTO requisition_items (requisition_id, item_name, specification, unit, company_name, required_for, purpose_reason, requested_qty, received_qty, receiving_status) VALUES (?, 'Laptop', 'Core i7, 16GB RAM', 'P', 'HO', 'Target Alice', 'Development Work', 1, 1, 'Completed')")->execute([$test_req_id]);

// 1b. Stock In
$pdo->prepare("INSERT INTO products (product_name, category, current_stock, tracking_type, unit_price)
    VALUES (?, 'laptop', 0, 'Serialized Asset', 85000.00)")->execute([$test_serial]);
$product_id = (int)$pdo->lastInsertId();
$pdo->prepare("INSERT INTO stock_in (
    product_id, quantity, company_code, purbani_serial_number, prd_serial_number, brand_model,
    challan_no, purchase_from, unit_price, total_cost, sr_date, present_status, requisition_id
) VALUES (
    ?, 1, 'HO', ?, ?, 'Dell Latitude 5420',
    'CH-9876', 'Global Brand Ltd', 85000.00, 85000.00, '2026-01-15', 'Assigned', ?
)")->execute([$product_id, $test_serial, $test_hw_serial, $test_req_id]);
$stock_in_id = $pdo->lastInsertId();

// 1c. Asset
$cat_id = $pdo->query("SELECT id FROM categories WHERE LOWER(name) LIKE '%laptop%' LIMIT 1")->fetchColumn() ?: 1;

$custom_fields = json_encode([
    'existing_user' => 'Target Alice',
    'existing_user_id' => '99901',
    'brand_model' => 'Dell Latitude 5420',
    'processor' => 'Intel Core i7-1185G7',
    'ram' => '16 GB',
    'storage_ssd' => '512 GB',
    'display_size' => '14 inch'
]);

// Use a dummy employee id
$pdo->prepare("INSERT INTO employee_info (emp_id, name, email, designation, department, company, section) VALUES (99901, 'Target Alice', 'alice@purbani.com', 'Senior Software Engineer', 'IT', 'HO', 'Software') ON DUPLICATE KEY UPDATE name='Target Alice'")->execute();

$pdo->prepare("INSERT INTO assets (
    category_id, company_code, purbani_serial_number, prd_serial_number,
    item_name, brand_model, purchase_from, purchase_date, warranty_period,
    present_condition, emp_id, location, custom_fields, unit_price
) VALUES (
    ?, 'HO', ?, ?,
    'Laptop', 'Dell Latitude 5420', 'Global Brand Ltd', '2026-01-15', '3 Years',
    'Assigned', 99901, 'HO', ?, 85000.00
)")->execute([$cat_id, $test_serial, $test_hw_serial, $custom_fields]);
$asset_id = $pdo->lastInsertId();

// 1d. Transfer History
$pdo->prepare("INSERT INTO transfer_history (
    from_company_code, to_location, category, purbani_serial_number, serial_no, emp_id, transfer_date
) VALUES (
    'HO', 'KTL', 'Laptop', ?, 1, 99901, '2026-03-01 10:00:00'
)")->execute([$test_serial]);

// 1e. Repair
$pdo->prepare("INSERT INTO asset_repairs (
    asset_id, serial_number, repair_date, issue_description, cost, remarks
) VALUES (
    ?, ?, '2026-06-15', 'Battery replacement', 4500.00, 'Replaced under warranty care'
)")->execute([$asset_id, $test_serial]);

$pdo->commit();

// 2. Test find_matching_assets
$matches = find_matching_assets($pdo, $test_serial);
if (empty($matches)) {
    echo "FAIL: find_matching_assets returned empty for serial $test_serial\n";
    exit(1);
}
echo "PASS: find_matching_assets found " . count($matches) . " match(es)\n";

// Test matching by hardware serial
$hw_matches = find_matching_assets($pdo, $test_hw_serial);
if (empty($hw_matches)) {
    echo "FAIL: find_matching_assets returned empty for hardware serial $test_hw_serial\n";
    exit(1);
}
echo "PASS: find_matching_assets found match by hardware serial\n";

// 3. Test get_product_complete_journey
$journey = get_product_complete_journey($pdo, $test_serial);
if (!$journey) {
    echo "FAIL: get_product_complete_journey returned null\n";
    exit(1);
}

// Verify Stages
if (empty($journey['requisition']) || $journey['requisition']['requisition_id'] !== $test_req_id) {
    echo "FAIL: Requisition stage missing or incorrect\n";
    exit(1);
}
echo "PASS: Requisition stage verified ({$journey['requisition']['requisition_id']})\n";

if (empty($journey['stock_in']) || $journey['stock_in']['challan_no'] !== 'CH-9876') {
    echo "FAIL: Stock-in stage missing or incorrect\n";
    exit(1);
}
echo "PASS: Stock-in stage verified (Challan: {$journey['stock_in']['challan_no']})\n";

if (empty($journey['custody']) || $journey['custody']['emp_name'] !== 'Target Alice') {
    echo "FAIL: Custody stage missing or incorrect\n";
    exit(1);
}
echo "PASS: Custody stage verified (Assigned to: {$journey['custody']['emp_name']})\n";

if (empty($journey['transfers']) || count($journey['transfers']) < 1) {
    echo "FAIL: Transfer stage missing\n";
    exit(1);
}
echo "PASS: Transfer stage verified (" . count($journey['transfers']) . " transfer(s))\n";

if (empty($journey['repairs']) || count($journey['repairs']) < 1) {
    echo "FAIL: Repair stage missing\n";
    exit(1);
}
echo "PASS: Repair stage verified (" . count($journey['repairs']) . " repair(s))\n";

if (empty($journey['timeline_events']) || count($journey['timeline_events']) < 4) {
    echo "FAIL: Timeline events incomplete\n";
    exit(1);
}
echo "PASS: Timeline events verified (" . count($journey['timeline_events']) . " events in sequence)\n";

// Clean up mock records
$pdo->prepare("DELETE FROM asset_repairs WHERE asset_id = ?")->execute([$asset_id]);
$pdo->prepare("DELETE FROM transfer_history WHERE purbani_serial_number = ?")->execute([$test_serial]);
$pdo->prepare("DELETE FROM assets WHERE id = ?")->execute([$asset_id]);
$pdo->prepare("DELETE FROM stock_in WHERE id = ?")->execute([$stock_in_id]);
$pdo->prepare("DELETE FROM products WHERE id = ?")->execute([$product_id]);
$pdo->prepare("DELETE FROM requisition_items WHERE requisition_id = ?")->execute([$test_req_id]);
$pdo->prepare("DELETE FROM product_requisition WHERE requisition_id = ?")->execute([$test_req_id]);
$pdo->prepare("DELETE FROM employee_info WHERE emp_id = 99901")->execute();

echo "All Product Journey Helper tests passed successfully!\n";
