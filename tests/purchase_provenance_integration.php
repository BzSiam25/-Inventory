<?php
require_once __DIR__ . '/../stock_catalog_helper.php';
if (PHP_SAPI !== 'cli') exit;
require __DIR__ . '/../config.php';
require_once __DIR__ . '/../requisition_number_helper.php';
require_once __DIR__ . '/../purchase_history_ledger_helper.php';

function purchase_assert(bool $ok, string $message): void
{
    if (!$ok) throw new RuntimeException($message);
}

$tables = ['assets', 'stock_in', 'stock_in_documents', 'stock_out', 'branch_stocks', 'product_requisition'];
$engine = $pdo->prepare('SELECT ENGINE FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME=?');
foreach ($tables as $table) {
    $engine->execute([$table]);
    purchase_assert($engine->fetchColumn() === 'InnoDB', 'Rollback requires InnoDB: ' . $table);
}
ensure_requisition_number_schema($pdo);
$ledgerSql = purchase_history_ledger_sql($pdo);
$stockLedger = $pdo->prepare("SELECT * FROM ($ledgerSql) u WHERE src_type='stock_in' AND raw_id=?");
$assetLedger = $pdo->prepare("SELECT * FROM ($ledgerSql) u WHERE src_type='asset' AND raw_id=?");
$category = (int)$pdo->query("SELECT id FROM categories WHERE slug='laptop'")->fetchColumn();
purchase_assert($category > 0, 'Laptop category missing');

$pdo->beginTransaction();
try {
    $token = 'PURCHASE-TEST-' . bin2hex(random_bytes(5));
    $requisition = $token . '-REQ';
    $pdo->prepare("INSERT INTO product_requisition (requisition_id, company_name) VALUES (?, 'HO')")->execute([$requisition]);
    $productId = stock_catalog_product($pdo, $token, 'Laptop', 'Quantity Only');
    $pdo->prepare("INSERT INTO branch_stocks (product_id, company_name, current_stock) VALUES (?, 'HO', 2)")->execute([$productId]);
    $pdo->prepare("INSERT INTO stock_in (product_id, company_code, consignee_company, quantity, unit_price, total_cost, requisition_id, present_status)
                   VALUES (?, 'HO', 'HO', 2, 125, 250, ?, 'In Stock')")->execute([$productId, $requisition]);
    $stockId = (int)$pdo->lastInsertId();
    $pdo->prepare("INSERT INTO stock_in_documents (stock_in_id, original_file_name, stored_file_name)
                   VALUES (?, 'Fixture invoice.pdf', 'fixture-invoice.pdf')")->execute([$stockId]);
    $documentId = (int)$pdo->lastInsertId();

    $insertAsset = $pdo->prepare("INSERT INTO assets (category_id, company_code, location, unique_code, purbani_serial_number, prd_serial_number, item_name, unit_price, custom_fields)
                                  VALUES (?, 'HO', 'HO', 'LP', ?, ?, 'Laptop', 0, '{}')");
    $readStock = $pdo->prepare('SELECT quantity, present_status FROM stock_in WHERE id=?');
    $readDocument = $pdo->prepare('SELECT COUNT(*) FROM stock_in_documents WHERE id=?');
    $readAsset = $pdo->prepare('SELECT unit_price, custom_fields FROM assets WHERE id=?');
    $assetIds = [];

    foreach ([1, 0] as $remaining) {
        $tag = $token . '-' . $remaining;
        $insertAsset->execute([$category, $tag, $tag]);
        $assetId = (int)$pdo->lastInsertId();
        $assetIds[] = $assetId;
        $_POST = ['stock_in_id' => $stockId, 'purbani_serial_number' => $tag, 'prd_serial_number' => $tag];
        purchase_assert(record_stock_out_assignment($pdo, $productId, 'HO', '0', 'Rollback test', $stockId), 'Assignment failed');

        $readStock->execute([$stockId]);
        $stock = $readStock->fetch(PDO::FETCH_ASSOC);
        purchase_assert((int)$stock['quantity'] === $remaining, 'Availability deduction incorrect');
        purchase_assert($stock['present_status'] === ($remaining ? 'In Stock' : 'Assigned'), 'Stock status incorrect');

        $readDocument->execute([$documentId]);
        purchase_assert((int)$readDocument->fetchColumn() === 1, 'Invoice deleted on assignment');
        $readAsset->execute([$assetId]);
        $saved = $readAsset->fetch(PDO::FETCH_ASSOC);
        purchase_assert((float)$saved['unit_price'] === 125.0 && (int)(json_decode($saved['custom_fields'], true)['stock_in_id'] ?? 0) === $stockId, 'Price or source link missing');

        $stockLedger->execute([$stockId]);
        $entry = $stockLedger->fetch(PDO::FETCH_ASSOC);
        if ($remaining) {
            purchase_assert($entry && (float)$entry['total_cost'] === 125.0 * $remaining && $entry['requisition_id'] === $requisition, 'Remaining-stock ledger value or requisition incorrect');
        } else {
            purchase_assert($entry === false, 'Depleted stock still appears in purchase history');
        }
        foreach ($assetIds as $id) {
            $assetLedger->execute([$id]);
            $entry = $assetLedger->fetch(PDO::FETCH_ASSOC);
            purchase_assert($entry && (float)$entry['total_cost'] === 125.0 && (int)$entry['doc_count'] === 1 && $entry['requisition_id'] === $requisition,
                'Assigned asset ledger entry, invoice or requisition missing');
        }
    }

    $before = $pdo->query('SELECT COUNT(*) FROM stock_out')->fetchColumn();
    purchase_assert(!record_stock_out_assignment($pdo, $productId, 'HO', '0', 'Duplicate test', $stockId), 'Same stock consumed twice');
    purchase_assert($before === $pdo->query('SELECT COUNT(*) FROM stock_out')->fetchColumn(), 'Rejected assignment left a stock-out record');
} finally {
    if ($pdo->inTransaction()) $pdo->rollBack();
}

echo "PASS: partial/final assignment, invoices, requisition links, exact ledger values and duplicate rejection; fixtures rolled back.\n";
