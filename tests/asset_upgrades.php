<?php
require_once __DIR__ . '/../stock_catalog_helper.php';

require __DIR__ . '/qa/database.php';
inventory_qa_connection();
session_set_save_handler(fn()=>true,fn()=>true,fn()=>'',fn()=>true,fn()=>true,fn()=>0);
session_start();
require __DIR__ . '/../config.php';
require __DIR__ . '/../asset_upgrade_helper.php';
require_once __DIR__ . '/../inventory_operation_approval_helper.php';
require __DIR__ . '/../requisition_vendor_helper.php';
require __DIR__ . '/../requisition_invoice_helper.php';

asset_upgrade_install_schema($pdo);
ensure_requisition_invoice_schema($pdo);

$token = strtoupper(bin2hex(random_bytes(5)));
$req = 'HO-QA-UPGRADE-' . $token;
$crossReq = 'KTL-QA-UPGRADE-' . $token;
$operator = '90984621';
$secret = bin2hex(random_bytes(32));
$targetId = $partId = $crossPartId = $productId = $itemId = 0;
$receiptIds = [];
$invoiceIds = [];
$stockIds = [];
$approvalId = 0;
$tag = 'QA-UPGRADE-' . $token;
$check = static function (bool $condition, string $message): void {
    if (!$condition) {
        throw new RuntimeException($message);
    }
};
$submit = static function (array $input) use ($pdo, $secret): array {
    return $input + ['request_key' => bin2hex(random_bytes(20)),
        'preview_token' => asset_upgrade_preview_token(asset_upgrade_plan($pdo, 'HO', $input), $secret)];
};
$quantity = static fn(int $id): int => (int)asset_upgrade_query($pdo, 'SELECT quantity FROM stock_in WHERE id = ?', [$id])->fetchColumn();
$configuration = asset_upgrade_current_configuration(
    ['category_slug' => 'desktop_pc', 'ram' => ' 16 GB DDR4 ', 'ssd' => ''],
    ['ram' => '8 GB', 'ssd' => 'Old SSD', 'motherboard' => 'QA board', 'graphics_card' => 'QA graphics',
        'storage_nvme' => '512 GB', 'vnc_password' => 'QA private value']
);
$check($configuration['specs']['ram'] === ' 16 GB DDR4 ' && $configuration['specs']['ssd'] === ''
    && $configuration['specs']['gpu'] === 'QA graphics' && $configuration['specs']['nv'] === '512 GB',
    'Current configuration did not preserve the exact dedicated and legacy field values.');
$check(in_array(['label' => 'Motherboard', 'value' => 'QA board'], $configuration['configuration'], true)
    && !in_array('QA private value', array_column($configuration['configuration'], 'value'), true),
    'Current configuration omitted a saved component or included a private field.');
try {
    asset_upgrade_query($pdo, "INSERT INTO product_requisition (requisition_id, company_name, requested_by) VALUES (?, 'HO', 'QA Requester')", [$req]);
    asset_upgrade_query($pdo, "INSERT INTO requisition_items (requisition_id, item_name, requested_qty, purpose_reason)
        VALUES (?, 'DDR4 RAM', 8, 'Workstation upgrade')", [$req]);
    $itemId = (int)$pdo->lastInsertId();
    $productId = stock_catalog_product($pdo, 'DDR4 RAM ' . $token, 'Components', 'Quantity Only');
    asset_upgrade_query($pdo, "INSERT INTO branch_stocks (product_id, company_name, current_stock) VALUES (?, 'HO', 4)", [$productId]);

    foreach (['Vendor A', 'Vendor B'] as $index => $vendor) {
        $invoice = $token . '-' . $index;
        asset_upgrade_query($pdo, "INSERT INTO requisition_invoices (requisition_id, vendor_name, invoice_no, invoice_date, documents)
            VALUES (?, ?, ?, '2026-01-01', '[]')", [$req, $vendor, $invoice]);
        $invoiceIds[] = (int)$pdo->lastInsertId();
        asset_upgrade_query($pdo, 'INSERT INTO requisition_invoice_items (invoice_id, requisition_item_id, quantity) VALUES (?, ?, 4)',
            [$invoiceIds[$index], $itemId]);
        asset_upgrade_query($pdo, "INSERT INTO requisition_vendor_receipts (requisition_id, requisition_item_id, invoice_id, vendor_name,
            invoice_no, quantity, unit_price, received_date, company_code) VALUES (?, ?, ?, ?, ?, 4, 3000, '2026-01-01', 'HO')",
            [$req, $itemId, $invoiceIds[$index], $vendor, $invoice]);
        $receiptIds[] = (int)$pdo->lastInsertId();
        asset_upgrade_query($pdo, "INSERT INTO stock_in (product_id, quantity, company_code, present_status, requisition_id,
            requisition_item_id, vendor_receipt_id, unit_price) VALUES (?, ?, 'HO', ?, ?, ?, ?, 3000)",
            [$productId, $index ? 0 : 4, $index ? 'Assigned' : 'In Stock', $req, $itemId, $receiptIds[$index]]);
        $stockIds[] = (int)$pdo->lastInsertId();
    }
    $insert = "INSERT INTO assets (category_id, company_code, purbani_serial_number, prd_serial_number, brand_model, present_condition, custom_fields)
        SELECT id, 'HO', ?, ?, ?, ?, ? FROM categories WHERE slug = ?";
    asset_upgrade_query($pdo, $insert, [$tag, $tag, 'QA Laptop', 'Running',
        asset_upgrade_json(['ram' => '8 GB', 'existing_user' => 'QA Custodian', 'existing_user_id' => '90984622']), 'laptop']);
    $targetId = (int)$pdo->lastInsertId();
    asset_upgrade_query($pdo, $insert, [$tag . '-PART', $tag . '-PART', 'DDR4 RAM', 'In Stock',
        asset_upgrade_json(['return_stock' => ['state' => 'available', 'condition' => 'Working'],
            'stock_in_id' => $stockIds[1], 'registration_stock_office' => 'HO']), 'accessories_and_others']);
    $partId = (int)$pdo->lastInsertId();
    $check($targetId > 0 && $partId > 0, 'Missing QA asset fixtures.');
    $check(count(asset_upgrade_find_targets($pdo, 'HO', '90984622')) === 1, 'Employee search did not find the target.');
    $check(asset_upgrade_find_targets($pdo, 'KTL', $tag) === [], 'Asset search escaped the office.');

    $setStatus = $pdo->prepare('UPDATE stock_in SET details_status = ? WHERE id = ?');
    $setStatus->execute(['pending', $stockIds[0]]);
    $pending = asset_upgrade_sources($pdo, 'HO', 'new', 'ram', $token);
    $check(count($pending) === 1 && $pending[0]['id'] === $stockIds[0]
        && $pending[0]['status'] === 'pending_details' && $pending[0]['available'] === 0 && $pending[0]['requisition'] === $req,
        'A received RAM unit awaiting details did not appear as pending.');
    $check(asset_upgrade_sources($pdo, 'KTL', 'new', 'ram', $token) === [], 'Pending stock escaped the office.');
    try {
        asset_upgrade_source($pdo, 'HO', 'new', $stockIds[0], 'ram', false);
        throw new LogicException('Pending stock became selectable.');
    } catch (InvalidArgumentException $expected) {
        $check($quantity($stockIds[0]) === 4, 'Pending-stock check changed quantity.');
    }
    $setStatus->execute(['completed', $stockIds[0]]);
    $available = asset_upgrade_sources($pdo, 'HO', 'new', 'ram', $token);
    $check(count($available) === 1 && $available[0]['id'] === $stockIds[0] && $available[0]['available'] === 4,
        'The approved RAM unit did not become selectable.');
    asset_upgrade_query($pdo, 'UPDATE stock_in SET specification = ? WHERE id = ?', ['Specification: 8GB', $stockIds[0]]);
    $stockUnit = asset_upgrade_source($pdo, 'HO', 'new', $stockIds[0], 'ram', false);
    $check(asset_upgrade_source_details($pdo, $stockUnit, 'new', 'ram')['stock_specification'] === 'Specification: 8GB',
        'The selected RAM unit lost its saved stock specification.');
    $stockUnit['specification_data'] = asset_upgrade_json(['brand_model' => 'Adata', 'specification' => '8GB']);
    $check(asset_upgrade_source_details($pdo, $stockUnit, 'new', 'ram')['stock_specification'] === '8GB',
        'The structured RAM specification did not take precedence.');

    $input = ['asset_id' => $targetId, 'performed_at' => '2026-01-02T12:00', 'lines' => [
        ['type' => 'ram', 'source' => 'new', 'id' => $stockIds[0], 'quantity' => 2, 'after' => '16 GB'],
    ]];
    $first = $submit($input);
    $competing = $submit($input);
    $upgrade = asset_upgrade_confirm($pdo, 'HO', $first, $operator, $secret);
    $check(asset_upgrade_confirm($pdo, 'HO', $first, $operator, $secret) === $upgrade && $quantity($stockIds[0]) === 2,
        'Confirmation was not idempotent.');
    try {
        asset_upgrade_confirm($pdo, 'HO', $competing, $operator, $secret);
        throw new RuntimeException('A stale confirmation succeeded.');
    } catch (InvalidArgumentException $expected) {
        $check($quantity($stockIds[0]) === 2, 'Stale confirmation changed stock.');
    }
    $newLine = asset_upgrade_query($pdo, 'SELECT * FROM asset_upgrade_components WHERE upgrade_id = ?', [$upgrade])->fetch(PDO::FETCH_ASSOC);
    $check((int)$newLine['invoice_id'] === $invoiceIds[0] && (int)$newLine['stock_out_id'] > 0 && $newLine['before_spec'] === '8 GB',
        'Upgrade linked the wrong invoice, movement or starting specification.');
    $snapshot = asset_upgrade_target_summary($pdo, asset_upgrade_target($pdo, 'HO', $targetId));
    $check(in_array(['label' => 'RAM', 'value' => '16 GB'], $snapshot['configuration'], true),
        'Current configuration did not reflect the saved upgrade.');
    if ($pdo->query("SHOW COLUMNS FROM assets LIKE 'ram'")->fetchColumn()) {
        $check(asset_upgrade_query($pdo, 'SELECT ram FROM assets WHERE id = ?', [$targetId])->fetchColumn() === '16 GB',
            'The dedicated RAM column disagrees with the saved upgrade.');
    }

    $input['performed_at'] = '2026-01-02T14:00';
    $input['lines'] = [['type' => 'ram', 'source' => 'old', 'id' => $partId, 'quantity' => 1, 'after' => '24 GB']];
    $_SESSION = ['logged_in'=>true, 'role'=>'moderator', 'factory_name'=>'HO', 'auth_source'=>'company', 'emp_id'=>$operator];
    $approvalId = operation_approval_request_upgrade($pdo, 'upgrade', 'HO', $submit($input), $secret);
    $check(in_array($partId, array_column(asset_upgrade_sources($pdo, 'HO', 'old', 'ram', ''), 'id'), true), 'Pending approval consumed the component.');
    $check(asset_upgrade_target_summary($pdo, asset_upgrade_target($pdo, 'HO', $targetId))['specs']['ram'] === '16 GB', 'Pending approval changed RAM.');
    $_SESSION['role'] = 'admin';
    $_SESSION['factory_name'] = 'KTL';
    try {
        operation_approval_decide($pdo, $approvalId, 'approved', '');
        throw new LogicException('Different office approved the upgrade.');
    } catch (DomainException $expected) {}
    $_SESSION['factory_name'] = 'HO';
    $_SESSION['emp_id'] = '90984623';
    operation_approval_decide($pdo, $approvalId, 'approved', 'QA approved');
    $oldUpgrade = (int)asset_upgrade_query($pdo, 'SELECT id FROM asset_upgrades WHERE target_asset_id=? AND recorded_by=? ORDER BY id DESC LIMIT 1', [$targetId,$operator])->fetchColumn();
    $_SESSION = [];
    $oldLine = asset_upgrade_query($pdo, 'SELECT * FROM asset_upgrade_components WHERE upgrade_id = ?', [$oldUpgrade])->fetch(PDO::FETCH_ASSOC);
    $check((int)$oldLine['invoice_id'] === $invoiceIds[1] && $oldLine['requisition_id'] === $req && $oldLine['stock_out_id'] === null,
        'Old Stock lost original procurement or changed regular stock.');
    $check(!in_array($partId, array_column(asset_upgrade_sources($pdo, 'HO', 'old', 'ram', ''), 'id'), true),
        'An installed component is still available.');
    $check(count(asset_upgrade_history($pdo, 'HO', ['asset'=>$tag,'employee'=>'90984622','date'=>'2026-01-02','requisition'=>$req])) === 2
        && asset_upgrade_history($pdo, 'KTL', ['asset' => $tag]) === [], 'History filters or office boundaries are incorrect.');
    $events = journey_asset_upgrades($pdo, $targetId);
    $check(count($events) === 2 && $events[1]['recorded_time'] === '14:00:00', 'Product Journey upgrade timestamp is wrong.');

    $input['performed_at'] = '2026-01-02T16:00';
    $input['lines'] = [['type'=>'ram','source'=>'new','id'=>$stockIds[0],'quantity'=>1,'after'=>'32 GB']];
    $failed = $submit($input);
    asset_upgrade_query($pdo, 'UPDATE branch_stocks SET current_stock = 0 WHERE product_id = ?', [$productId]);
    try {
        asset_upgrade_confirm($pdo, 'HO', $failed, $operator, $secret);
        throw new LogicException('Upgrade should fail when its branch balance is inconsistent.');
    } catch (RuntimeException $expected) {
        $check(str_contains($expected->getMessage(), 'balances'), 'Unexpected upgrade failure.');
    }
    $check($quantity($stockIds[0]) === 2 && count(journey_asset_upgrades($pdo, $targetId)) === 2
        && asset_upgrade_target_summary($pdo, asset_upgrade_target($pdo, 'HO', $targetId))['specs']['ram'] === '24 GB',
        'Insufficient branch balance did not roll back the upgrade.');

    asset_upgrade_query($pdo, "INSERT INTO product_requisition (requisition_id, company_name) VALUES (?, 'KTL')", [$crossReq]);
    asset_upgrade_query($pdo, "INSERT INTO requisition_items (requisition_id, item_name, requested_qty)
        VALUES (?, 'DDR4 RAM', 1)", [$crossReq]);
    $crossItem = (int)$pdo->lastInsertId();
    asset_upgrade_query($pdo, "INSERT INTO stock_in (product_id, quantity, company_code, present_status, requisition_id, requisition_item_id)
        VALUES (?, 0, 'KTL', 'Assigned', ?, ?)", [$productId, $crossReq, $crossItem]);
    $crossStock = (int)$pdo->lastInsertId();
    $stockIds[] = $crossStock;
    asset_upgrade_query($pdo, $insert, [$tag . '-CROSS', $tag . '-CROSS', 'DDR4 RAM', 'In Stock',
        asset_upgrade_json(['return_stock'=>['state'=>'available','condition'=>'Working'], 'stock_in_id'=>$crossStock,
            'registration_stock_office'=>'KTL', 'office_transfer'=>['original_asset_tag'=>'KTL-' . $tag]]), 'accessories_and_others']);
    $crossPartId = (int)$pdo->lastInsertId();
    $input['lines'] = [['type'=>'ram','source'=>'old','id'=>$crossPartId,'quantity'=>1,'after'=>'32 GB']];
    if (session_status() === PHP_SESSION_NONE) {
        session_set_save_handler(fn() => true, fn() => true, fn() => '', fn() => true, fn() => true, fn() => 0);
        session_start();
    }
    $oldSession = $_SESSION ?? [];
    $_SESSION = ['factory_name'=>'HO'];
    InventoryCompanyScope::$active = true;
    InventoryCompanyScope::$aliases = employee_company_aliases('HO');
    try {
        $preview = asset_upgrade_plan($pdo, 'HO', $input);
        $details = $preview['parts'][0]['details'];
        $check($details['requisition_id'] === $crossReq && $details['requisition'] === null && $details['documents'] === [],
            'A cross-office component lost its reference or exposed restricted procurement details: ' . asset_upgrade_json([
                'reference' => $details['requisition_id'], 'header_visible' => $details['requisition'] !== null,
                'document_count' => count($details['documents']), 'office' => get_user_company(),
            ]));
        $id = asset_upgrade_confirm($pdo, 'HO', $submit($input), $operator, $secret);
        $check(asset_upgrade_query($pdo, 'SELECT requisition_id FROM asset_upgrade_components WHERE upgrade_id = ?', [$id])->fetchColumn() === $crossReq,
            'A cross-office original requisition was not retained.');
    } finally {
        InventoryCompanyScope::$active = false;
        InventoryCompanyScope::$aliases = [];
        $_SESSION = $oldSession;
    }
} finally {
    if ($approvalId) asset_upgrade_query($pdo, 'DELETE FROM inventory_operation_approvals WHERE id=?', [$approvalId]);
    if ($targetId) {
        try {
            asset_upgrade_query($pdo, 'DELETE FROM asset_component_events WHERE to_asset_id = ? OR from_asset_id = ?', [$targetId, $targetId]);
            asset_upgrade_query($pdo, 'DELETE FROM asset_components WHERE current_asset_id = ? OR origin_asset_id = ?', [$targetId, $targetId]);
        } catch (PDOException $ignored) {
            if ((int)($ignored->errorInfo[1] ?? 0) !== 1146) {
                throw $ignored;
            }
        }
        asset_upgrade_query($pdo, 'DELETE FROM asset_upgrade_components WHERE upgrade_id IN (SELECT id FROM asset_upgrades WHERE target_asset_id = ?)', [$targetId]);
        asset_upgrade_query($pdo, 'DELETE FROM asset_upgrades WHERE target_asset_id = ?', [$targetId]);
    }
    foreach ([$targetId, $partId, $crossPartId] as $assetId) {
        asset_upgrade_query($pdo, 'DELETE FROM old_stock_in WHERE asset_id = ?', [$assetId]);
        asset_upgrade_query($pdo, 'DELETE FROM assets WHERE id = ?', [$assetId]);
    }
    foreach ($stockIds as $stockId) {
        asset_upgrade_query($pdo, 'DELETE FROM stock_in WHERE id = ?', [$stockId]);
    }
    foreach ($invoiceIds as $invoiceId) {
        asset_upgrade_query($pdo, 'DELETE FROM requisition_invoice_items WHERE invoice_id = ?', [$invoiceId]);
    }
    asset_upgrade_query($pdo, 'DELETE FROM requisition_vendor_receipts WHERE requisition_id = ?', [$req]);
    asset_upgrade_query($pdo, 'DELETE FROM requisition_invoices WHERE requisition_id = ?', [$req]);
    asset_upgrade_query($pdo, 'DELETE FROM product_requisition WHERE requisition_id = ?', [$req]);
    asset_upgrade_query($pdo, 'DELETE FROM product_requisition WHERE requisition_id = ?', [$crossReq]);
    if ($productId) {
        foreach (['stock_out', 'branch_stocks'] as $table) {
            asset_upgrade_query($pdo, "DELETE FROM $table WHERE product_id = ?", [$productId]);
        }
    }
}

echo "PASS: new and old components, original split invoices, cross-office provenance, idempotency, timeline and transaction rollback.\n";
