<?php

if (PHP_SAPI !== 'cli') {
    exit;
}

require __DIR__ . '/qa/database.php';
inventory_qa_connection();
require __DIR__ . '/../config.php';
require __DIR__ . '/../product_journey_helper.php';

function journey_scope_check(bool $passed, string $message): void
{
    if (!$passed) {
        throw new RuntimeException($message);
    }
}

$offices = get_factory_names();
$codes = array_keys($offices);
$categories = $pdo->query("SELECT slug FROM categories WHERE status = 'active'")->fetchAll(PDO::FETCH_COLUMN);
journey_scope_check(count($codes) >= 2 && count($categories) >= 2, 'The QA office/category baseline is incomplete.');
$token = bin2hex(random_bytes(4));
$pdo->beginTransaction();
try {
    $header = $pdo->prepare("INSERT INTO product_requisition (requisition_id, company_name, req_date, requested_by,
        designation, dept, required_type, receiving_status)
        VALUES (?, ?, '2026-09-30', 'QA requester', 'Officer', 'IT', 'IT Product', 'Completed')");
    $item = $pdo->prepare("INSERT INTO requisition_items (requisition_id, item_name, company_name, serial_no, requested_qty)
        VALUES (?, ?, ?, ?, 1)");
    $numbers = [];
    foreach ($codes as $index => $code) {
        $numbers[$code] = "QA-SCOPE-$token-$index";
        $header->execute([$numbers[$code], $code]);
    }
    foreach ($codes as $index => $code) {
        $other = $codes[($index + 1) % count($codes)];
        foreach ($categories as $category) {
            $serial = "$code-$category-$token";
            $item->execute([$numbers[$other], $category, $other, $serial]);
            journey_scope_check(journey_requisition_reference($pdo, null, [], [$serial], $code) === null,
                "$code/$category matched another office's serial.");

            $item->execute([$numbers[$code], $category, $offices[$code], $serial]);
            $correctId = (int)$pdo->lastInsertId();
            $serialLink = journey_requisition_reference($pdo, null, [], [$serial], $code);
            journey_scope_check(($serialLink['requisition_id'] ?? '') === $numbers[$code]
                && (int)($serialLink['item_id'] ?? 0) === $correctId, "$code/$category did not match its own item.");

            $linked = journey_requisition_reference($pdo, ['requisition_item_id' => $correctId], [], ['', 'N/A', '0', '-'], $other);
            journey_scope_check(($linked['requisition_id'] ?? '') === $numbers[$code],
                "$code/$category lost its explicit cross-office receipt link.");
        }
    }

    $office = $codes[0];
    $ambiguous = "$office-$token-ambiguous";
    $otherNumber = "QA-SCOPE-$token-duplicate";
    $header->execute([$otherNumber, $office]);
    $item->execute([$numbers[$office], $categories[0], null, $ambiguous]);
    $item->execute([$otherNumber, $categories[0], $office, $ambiguous]);
    journey_scope_check(journey_requisition_reference($pdo, null, [], [$ambiguous], $office) === null,
        'An ambiguous same-office serial was accepted.');
} finally {
    $pdo->rollBack();
}

printf("PASS: requisition link scope across %d categories and %d offices (%d combinations).\n",
    count($categories), count($offices), count($categories) * count($offices));
