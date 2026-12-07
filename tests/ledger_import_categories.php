<?php

require __DIR__ . '/qa/database.php';
require __DIR__ . '/../ledger_import_categories.php';

$db = inventory_qa_connection();
$db->beginTransaction();
try {
    $name = 'QA Ledger ' . bin2hex(random_bytes(4));
    $slug = ledger_category_slug($name);
    $prefix = 'Q' . bin2hex(random_bytes(4));
    ledger_register_category($db, $slug, $name, $prefix);
    ledger_register_category($db, $slug, $name, $prefix);

    $lookup = $db->prepare('SELECT name, short_name, status FROM categories WHERE slug = ?');
    $lookup->execute([$slug]);
    if ($lookup->fetchAll(PDO::FETCH_ASSOC) !== [['name' => $name, 'short_name' => $prefix, 'status' => 'active']]) {
        throw new RuntimeException('Creating or retrying a Ledger category produced unexpected metadata.');
    }

    foreach ([
        [$slug, $name, $prefix . 'X'],
        ['assets', 'Assets', $prefix],
        ['qa-other-ledger', 'QA Other Ledger', $prefix],
        ['ip-server', 'IP Server', $prefix],
    ] as $invalid) {
        try {
            ledger_register_category($db, ...$invalid);
            throw new RuntimeException('A conflicting Ledger category was accepted.');
        } catch (InvalidArgumentException $expected) {
            // Existing metadata, reserved names and conflicting prefixes are protected.
        }
    }
} finally {
    $db->rollBack();
}

echo "PASS: Ledger category creation and retry, conflicting metadata, reserved names and prefix reuse.\n";
