<?php
require_once __DIR__ . '/../config.php';
require_once __DIR__ . '/../requisition_receiving_helper.php';
require_once __DIR__ . '/../product_requisition_edit_helper.php';

echo "Running Requisition Unit Test...\n";

// 1. Ensure schema
ensure_requisition_receiving_schema($pdo);
$chk = $pdo->query("SHOW COLUMNS FROM requisition_items LIKE 'unit'")->fetch(PDO::FETCH_ASSOC);
if (!$chk) {
    echo "FAIL: unit column missing in requisition_items\n";
    exit(1);
}
echo "PASS: unit column exists in requisition_items\n";

// 2. Simulate inserting a requisition with multiple units (P and B)
$test_req_id = 'TEST-REQ-' . time();
$_SESSION['role'] = 'super_admin';
$_SESSION['company'] = 'HO';
$_SESSION['logged_in'] = true;
$pdo->beginTransaction();

$pdo->prepare("INSERT INTO product_requisition (requisition_id, company_name, req_date, requested_by, required_type, receiving_status) VALUES (?, 'HO', CURDATE(), 'Tester', 'IT Product', 'Pending')")->execute([$test_req_id]);

$stmt_item = $pdo->prepare("INSERT INTO requisition_items (
    requisition_id, item_name, specification, quantity, unit,
    company_name, required_for, product_status, requested_qty, received_qty, due_qty, receiving_status
) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, 0, ?, 'Pending')");

// Item 1: 5 Boxes (B)
$stmt_item->execute([$test_req_id, 'Paper Box', 'A4 80gsm', 5, 'B', 'HO', 'Tester', 'New', 5, 5]);

// Item 2: 2 Pieces (P)
$stmt_item->execute([$test_req_id, 'Wireless Mouse', 'Logitech', 2, 'P', 'HO', 'Tester', 'New', 2, 2]);

$pdo->commit();

// 3. Query back and verify units
$rows = $pdo->prepare("SELECT item_name, quantity, unit FROM requisition_items WHERE requisition_id = ? ORDER BY id ASC");
$rows->execute([$test_req_id]);
$items = $rows->fetchAll(PDO::FETCH_ASSOC);

if (count($items) !== 2) {
    echo "FAIL: Expected 2 items, got " . count($items) . "\n";
    exit(1);
}

if ($items[0]['quantity'] != 5 || $items[0]['unit'] !== 'B') {
    echo "FAIL: Item 1 unit mismatch. Expected 5 B, got {$items[0]['quantity']} {$items[0]['unit']}\n";
    exit(1);
}

if ($items[1]['quantity'] != 2 || $items[1]['unit'] !== 'P') {
    echo "FAIL: Item 2 unit mismatch. Expected 2 P, got {$items[1]['quantity']} {$items[1]['unit']}\n";
    exit(1);
}

echo "PASS: Successfully stored and retrieved Box (B) and Piece (P) units\n";

// 4. Test product_requisition_edit_helper with units
$item1_id = $pdo->query("SELECT id FROM requisition_items WHERE requisition_id = '{$test_req_id}' AND item_name = 'Paper Box'")->fetchColumn();
$item2_id = $pdo->query("SELECT id FROM requisition_items WHERE requisition_id = '{$test_req_id}' AND item_name = 'Wireless Mouse'")->fetchColumn();

$fake_post = [
    'item_id' => [$item1_id, $item2_id],
    'item_name' => ['Paper Box', 'Wireless Mouse'],
    'specification' => ['A4 80gsm', 'Logitech Optical'],
    'quantity' => ['8', '3'],
    'quantity_unit' => ['B', 'P'],
    'company_name' => ['HO', 'HO'],
    'required_for' => ['Tester', 'Tester'],
    'purpose_reason' => ['Printing', 'Office'],
    'product_status' => ['New', 'New']
];

$_SESSION['role'] = 'super_admin';
$_SESSION['company'] = 'HO';
$_SESSION['logged_in'] = true;
$pdo->beginTransaction();
update_product_requisition_items($pdo, $test_req_id, $fake_post, true, 'HO');
$pdo->commit();

$chk_updated = $pdo->prepare("SELECT item_name, quantity, unit FROM requisition_items WHERE requisition_id = ? ORDER BY id ASC");
$chk_updated->execute([$test_req_id]);
$updated_items = $chk_updated->fetchAll(PDO::FETCH_ASSOC);

if ($updated_items[0]['quantity'] != 8 || $updated_items[0]['unit'] !== 'B') {
    echo "FAIL: Update Item 1 unit mismatch. Expected 8 B, got {$updated_items[0]['quantity']} {$updated_items[0]['unit']}\n";
    exit(1);
}

if ($updated_items[1]['quantity'] != 3 || $updated_items[1]['unit'] !== 'P') {
    echo "FAIL: Update Item 2 unit mismatch. Expected 3 P, got {$updated_items[1]['quantity']} {$updated_items[1]['unit']}\n";
    exit(1);
}

echo "PASS: Edit helper updated quantity and unit accurately\n";

// 5. Clean up test data
$pdo->prepare("DELETE FROM requisition_items WHERE requisition_id = ?")->execute([$test_req_id]);
$pdo->prepare("DELETE FROM product_requisition WHERE requisition_id = ?")->execute([$test_req_id]);

echo "All backend unit tests passed successfully!\n";
