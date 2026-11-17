<?php
require_once __DIR__ . '/../config.php';
require_once __DIR__ . '/../requisition_receiving_helper.php';
require_once __DIR__ . '/../due_receipt_entries_helper.php';
require_once __DIR__ . '/../requisition_invoice_helper.php';

$_SESSION['role'] = 'super_admin';
$_SESSION['company'] = 'HO';
$_SESSION['logged_in'] = true;
$_SESSION['emp_id'] = 'TEST_ADMIN';

echo "Testing Task 3: Backend Delivery Specification & Brand/Model Persistence...\n";

$test_req_id = 'REQ-TEST-SPEC-' . time();
$pdo->beginTransaction();

try {
    // 1. Insert test requisition
    $st1 = $pdo->prepare("
        INSERT INTO product_requisition (
            requisition_id, req_date, company_name, emp_id, requested_by, designation, dept,
            required_type, receiving_status, item_name, specification, quantity, serial_no
        ) VALUES (
            ?, CURDATE(), 'HO', 'E123', 'Test Requester', 'Officer', 'IT',
            'General Hardware', 'Pending', 'Laptop', 'Dell Latitude 3420', 1, 'TEST-REQ-SN'
        )
    ");
    $st1->execute([$test_req_id]);

    // 2. Insert test requisition item
    $st2 = $pdo->prepare("
        INSERT INTO requisition_items (
            requisition_id, item_name, specification, quantity, unit,
            company_name, required_for, purpose_reason, product_status,
            requested_qty, received_qty, due_qty, receiving_status
        ) VALUES (
            ?, 'Laptop', 'Dell Latitude 3420', '2', 'P',
            'HO', 'Test Beneficiary (E123)', 'Development', 'New',
            2, 0, 2, 'Pending'
        )
    ");
    $st2->execute([$test_req_id]);
    $test_item_id = (int)$pdo->lastInsertId();

    // 3. Create valid requisition invoice
    $token = bin2hex(random_bytes(4));
    $doc = [
        'payment_slip_path' => 'uploads/requisition_docs/' . $token . '.pdf',
        'payment_slip_original_name' => 'Invoice test',
        'payment_slip_ext' => 'pdf',
        'payment_slip_mime' => 'application/pdf',
        'payment_slip_size' => 100
    ];
    $invoice_id = create_requisition_invoice($pdo, $test_req_id, 'Test Vendor Ltd', 'INV-' . $token, date('Y-m-d'), [$test_item_id => 2], [$doc]);

    // 4. Simulate receiving delivery with hardware specification
    $test_hardware_spec = 'Intel Core i5-1135G7, 16GB DDR4 RAM, 512GB NVMe SSD';
    $entry = [
        'item_id' => $test_item_id,
        'quantity' => 1,
        'invoice_id' => $invoice_id,
        'vendor' => 'Test Vendor Ltd',
        'invoice' => 'INV-' . $token,
        'unit_price' => 75000.00,
        'date' => date('Y-m-d'),
        'company' => 'HO',
        'serial' => 'SN-HW-TEST-' . time(),
        'specification' => $test_hardware_spec,
        'unit_serials' => ['SN-HW-TEST-' . time()]
    ];

    $companies = ['HO' => 'Head Office'];
    $allowed = fn($c) => true;

    // Build delivery entry
    $saved_invoices = get_requisition_invoices($pdo, $test_req_id);
    $built = build_due_receipt_entries([0 => $entry], $test_item_id, 1, [], $companies, $allowed, $saved_invoices);
    
    // Process receipt
    $recv_qtys = $built['receiving_now'];
    $metadata = $built['metadata'];
    $metadata['entry_fields_validated'] = true;

    foreach (array_keys($recv_qtys) as $receivingItem) {
        prepare_due_requisition_invoices($pdo, $test_req_id, (int)$receivingItem, $metadata);
    }

    $res = process_requisition_partial_receiving($pdo, $test_req_id, $recv_qtys, $metadata);

    // 5. Fetch the stock_in record
    $st_stock = $pdo->prepare("
        SELECT id, brand_model, specification, purbani_serial_number, prd_serial_number
        FROM stock_in
        WHERE requisition_id = ?
        ORDER BY id DESC LIMIT 1
    ");
    $st_stock->execute([$test_req_id]);
    $stock_row = $st_stock->fetch(PDO::FETCH_ASSOC);

    if (!$stock_row) {
        throw new Exception("Stock in record was not created for requisition {$test_req_id}");
    }

    echo "Found stock_in record ID {$stock_row['id']}:\n";
    echo "  brand_model:   '{$stock_row['brand_model']}'\n";
    echo "  specification: '{$stock_row['specification']}'\n";

    if ($stock_row['brand_model'] !== 'Dell Latitude 3420') {
        throw new Exception("Expected brand_model 'Dell Latitude 3420', got '{$stock_row['brand_model']}'");
    }

    if ($stock_row['specification'] !== $test_hardware_spec) {
        throw new Exception("Expected specification '{$test_hardware_spec}', got '{$stock_row['specification']}'");
    }

    echo "PASS: brand_model and specification persisted accurately in stock_in!\n";

    // 6. Test Fallback Case: when specification is not provided in delivery
    $entry2 = [
        'item_id' => $test_item_id,
        'quantity' => 1,
        'invoice_id' => $invoice_id,
        'vendor' => 'Test Vendor Ltd',
        'invoice' => 'INV-' . $token,
        'unit_price' => 75000.00,
        'date' => date('Y-m-d'),
        'company' => 'HO',
        'serial' => 'SN-HW-FALLBACK-' . time(),
        'specification' => '', // Empty specification in delivery
        'unit_serials' => ['SN-HW-FALLBACK-' . time()]
    ];

    $pdo->beginTransaction();

    $built2 = build_due_receipt_entries([0 => $entry2], $test_item_id, 1, [], $companies, $allowed, $saved_invoices);
    $recv_qtys2 = $built2['receiving_now'];
    $metadata2 = $built2['metadata'];
    $metadata2['entry_fields_validated'] = true;

    foreach (array_keys($recv_qtys2) as $receivingItem) {
        prepare_due_requisition_invoices($pdo, $test_req_id, (int)$receivingItem, $metadata2);
    }

    $res2 = process_requisition_partial_receiving($pdo, $test_req_id, $recv_qtys2, $metadata2);

    $st_stock2 = $pdo->prepare("
        SELECT id, brand_model, specification
        FROM stock_in
        WHERE requisition_id = ?
        ORDER BY id DESC LIMIT 1
    ");
    $st_stock2->execute([$test_req_id]);
    $stock_row2 = $st_stock2->fetch(PDO::FETCH_ASSOC);

    echo "Found fallback stock_in record ID {$stock_row2['id']}:\n";
    echo "  brand_model:   '{$stock_row2['brand_model']}'\n";
    echo "  specification: '{$stock_row2['specification']}'\n";

    if ($stock_row2['brand_model'] !== 'Dell Latitude 3420') {
        throw new Exception("Expected fallback brand_model 'Dell Latitude 3420', got '{$stock_row2['brand_model']}'");
    }
    if ($stock_row2['specification'] !== 'Dell Latitude 3420') {
        throw new Exception("Expected fallback specification 'Dell Latitude 3420', got '{$stock_row2['specification']}'");
    }

    echo "PASS: fallback to requisition Brand/Model when delivery specification is empty works correctly!\n";

} finally {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    $pdo->prepare("DELETE FROM stock_in WHERE requisition_id = ?")->execute([$test_req_id]);
    $pdo->prepare("DELETE FROM requisition_items WHERE requisition_id = ?")->execute([$test_req_id]);
    $pdo->prepare("DELETE FROM product_requisition WHERE requisition_id = ?")->execute([$test_req_id]);
    $pdo->prepare("DELETE FROM requisition_invoices WHERE requisition_id = ?")->execute([$test_req_id]);
    echo "Cleaned up test data.\n";
}
