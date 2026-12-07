<?php

require __DIR__ . '/qa/database.php';
inventory_qa_connection();
require __DIR__ . '/../config.php';
require __DIR__ . '/../product_journey_helper.php';

$db = $pdo;
$check = static function (bool $condition, string $message): void {
    if (!$condition) {
        throw new RuntimeException($message);
    }
};

$db->beginTransaction();
try {
    $uploader = 90957601;
    $db->prepare("INSERT INTO employee_info (emp_id, name, company) VALUES (?, 'QA Ledger Uploader', 'HO')")->execute([$uploader]);
    $insert = $db->prepare("INSERT INTO assets (category_id, company_code, purbani_serial_number, present_condition, emp_id, custom_fields)
        SELECT id, ?, ?, 'Out of Order', ?, ? FROM categories WHERE slug = ?");
    $insert->execute(['HO', 'HO-LP-1', $uploader, '{"purchased_for_user":"QA Purchase Beneficiary"}', 'laptop']);
    $assetId = (int)$db->lastInsertId();
    $check($assetId > 0, 'Laptop fixture was not created.');

    $verify = static function (string $holder, ?string $received = null) use ($db, $assetId, $check): array {
        $journey = get_product_complete_journey($db, 'HO-LP-1', 'HO');
        $check(($journey['identity']['asset_id'] ?? 0) === $assetId, 'Wrong asset selected for HO-LP-1.');
        $custody = $journey['custody'];
        $matches = find_matching_assets($db, 'HO-LP-1', 'HO', [$assetId]);
        $live = get_product_complete_journey($db, '', 'HO', $assetId);
        $check($custody['holder_label'] === $holder && $custody['received_on'] === $received, 'Unexpected holder or received date.');
        $check(($matches[0]['custody'] ?? null) === $custody && ($live['custody'] ?? null) === $custody,
            'Search results, detail and live refresh disagree.');
        return $custody;
    };

    $custody = $verify('Not recorded');
    $check($custody['type'] === 'not_recorded' && $custody['emp_id'] === '', 'An unconfirmed holder or warehouse state was inferred.');
    ob_start();
    require __DIR__ . '/../partials/product_journey_custody.php';
    $card = ob_get_clean();
    $check(str_contains($card, 'Not recorded') && !str_contains($card, 'QA Ledger Uploader') && !str_contains($card, 'In Stock'),
        'Custody card displays incorrect information.');

    $save = $db->prepare('UPDATE assets SET custom_fields = ? WHERE id = ?');
    $save->execute(['{"existing_user":"QA Existing Holder","existing_user_id":"90957602"}', $assetId]);
    $verify('QA Existing Holder');
    $save->execute(['{"existing_user":"N/A","existing_user_id":"0","purchased_for_user":"QA Purchase Beneficiary"}', $assetId]);
    $verify('Not recorded');

    $transfer = $db->prepare("INSERT INTO transfer_history (from_company_code, to_location, category, purbani_serial_number,
        serial_no, emp_id, transfer_datetime, internal_transfer_details)
        VALUES ('HO', ?, 'laptop', 'HO-LP-1', 1, ?, ?, ?)");
    $event = static function (int $id, string $office, string $date, array $recipient) use ($transfer, $uploader): void {
        $transfer->execute([$office, $uploader, "$date 10:00:00", json_encode([
            'asset_id' => $id, 'handover_date' => $date, 'to' => $recipient,
        ], JSON_THROW_ON_ERROR)]);
    };
    $recipient = ['name' => 'QA Handover Recipient', 'emp_id' => '90957603', 'company' => 'HO'];
    $event($assetId + 1, 'HO', '2026-03-04', $recipient);
    $event($assetId, 'KTL', '2026-03-05', $recipient);
    $verify('Not recorded');
    $event($assetId, 'HO', '2026-03-06', $recipient);
    $verify('QA Handover Recipient', '2026-03-06');
    $event($assetId, 'HO', '2026-03-07', ['kind' => 'stock', 'name' => 'IT Stock', 'company' => 'HO']);
    $verify('Not recorded');

    $save->execute(['{"allocation_scope":"stock"}', $assetId]);
    $check($verify('Not recorded')['type'] === 'in_stock', 'Explicit stock allocation was lost.');

    $insert->execute(['KTL', 'KTL-PNTR-QA-CUSTODY', $uploader, '{"existing_user_name":"QA Printer Holder"}', 'printer']);
    $printer = get_product_complete_journey($db, 'KTL-PNTR-QA-CUSTODY', 'KTL');
    $check(($printer['custody']['holder_label'] ?? '') === 'QA Printer Holder', 'Another office and category failed to resolve the saved holder.');
} finally {
    $db->rollBack();
}

echo "PASS: HO-LP-1 uploader and purchase beneficiary excluded, shared custody views, existing user, handover, stock, and KTL Printer.\n";
