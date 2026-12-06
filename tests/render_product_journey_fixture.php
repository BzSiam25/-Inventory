<?php
if (PHP_SAPI !== 'cli') exit;

$sameDayCase = in_array('--ho-lp-140', $argv, true);
if ($sameDayCase) {
    require_once __DIR__ . '/qa/database.php';
    inventory_qa_connection();
}

$settings = require __DIR__ . '/../config/database.php';
$expectedDatabase = getenv('INVENTORY_JOURNEY_TEST_DB') ?: 'inventory_qa';
if (getenv('DB_DATABASE') !== $expectedDatabase || $settings['database'] !== $expectedDatabase) {
    throw new RuntimeException('Set DB_DATABASE to the disposable Journey test database before rendering.');
}

$_SERVER['PHP_SELF'] = $_SERVER['SCRIPT_NAME'] = '/product_journey.php';
$_SERVER['REQUEST_METHOD'] = 'GET';
session_set_save_handler(fn() => true, fn() => true, fn() => '', fn() => true, fn() => true, fn() => 0);
session_start();
$_SESSION = ['logged_in' => true, 'is_super_admin' => true, 'role' => 'super_admin', 'factory_name' => 'HO', 'emp_id' => '0'];

define('INVENTORY_DUE_LIVE_READ', true);
require __DIR__ . '/../config.php';
if ($pdo->query('SELECT DATABASE()')->fetchColumn() !== $expectedDatabase) {
    throw new RuntimeException('Journey fixture opened an unexpected database.');
}
$engine = $pdo->prepare('SELECT ENGINE FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME=?');
foreach (['assets', 'transfer_history', 'asset_repairs'] as $table) {
    $engine->execute([$table]);
    if ($engine->fetchColumn() !== 'InnoDB') throw new RuntimeException('Rollback requires InnoDB: ' . $table);
}
$categoryId = (int)$pdo->query("SELECT id FROM categories WHERE slug='laptop'")->fetchColumn();
if (!$categoryId) throw new RuntimeException('Laptop category is missing.');

$tag = 'JOURNEY-UI-' . bin2hex(random_bytes(6));
$oldTag = $sameDayCase ? 'HO-LP-140' : 'HO-' . $tag;
$recipient = [
    'emp_id' => '99000003', 'name' => 'QA Office Recipient', 'company' => 'KTL',
    'designation' => 'QA Office Officer', 'section' => 'QA Office Section', 'department' => 'QA Office Department',
];
$prior = [
    'emp_id' => '99000002', 'name' => 'QA Internal Recipient', 'company' => 'HO',
    'designation' => 'QA Officer', 'section' => 'QA Section', 'department' => 'QA Department',
];

$pdo->beginTransaction();
try {
    $sql = "INSERT INTO assets (category_id, company_code, location, purbani_serial_number, prd_serial_number, item_name, brand_model,
                                comments, purchase_date, present_condition, custom_fields)
            VALUES (?, 'KTL', 'KTL', ?, ?, 'Laptop', 'QA Journey Laptop', ?, '2026-10-01', 'Running', ?)";
    $fields = ['existing_user_id' => $recipient['emp_id'], 'existing_user' => $recipient['name'], 'processor' => 'QA CPU'];
    $pdo->prepare($sql)->execute([$categoryId, $tag, $tag . '-HW', "QA first usage note\nQA second usage note", json_encode($fields)]);
    $assetId = (int)$pdo->lastInsertId();
    $insert = $pdo->prepare("INSERT INTO transfer_history (transfer_date, transfer_datetime, from_company_code, to_location, category, purbani_serial_number, serial_no, emp_id, internal_transfer_details)
                             VALUES (?, ?, 'HO', ?, 'laptop', ?, 0, 0, ?)");
    $office = ['event' => 'office_transfer', 'asset_id' => $assetId, 'handover_date' => '2026-10-05', 'from' => $prior, 'to' => $recipient,
        'old_asset_tag' => $oldTag, 'new_asset_tag' => $tag];
    $internalDay = $sameDayCase ? '2026-10-05' : '2026-10-02';
    $internal = ['asset_id' => $assetId, 'handover_date' => $internalDay, 'from' => ['emp_id' => '99000001', 'name' => 'QA Original Holder'], 'to' => $prior];
    $stock = ['kind' => 'stock', 'name' => 'Old Stock In — Available', 'department' => 'IT Store'];
    $return = [
        'event' => 'it_clearance_return', 'asset_id' => $assetId, 'handover_date' => '2026-10-01',
        'from' => ['emp_id' => '99000001', 'name' => 'QA Original Holder'], 'to' => $stock,
    ];
    $reassignment = [
        'event' => 'return_stock_reassign', 'asset_id' => $assetId, 'handover_date' => '2026-10-01',
        'from' => $stock,
        'to' => ['name' => 'QA Stock Recipient', 'emp_id' => '99000004', 'designation' => 'QA Stock Officer', 'section' => 'QA Stock Section', 'department' => 'QA Stock Department'],
    ];
    $insert->execute(['2026-10-01 09:00:00', '2026-10-01 09:00:00', 'HO', $tag, json_encode($return)]);
    $insert->execute(['2026-10-01 10:00:00', '2026-10-01 10:00:00', 'HO', $tag, json_encode($reassignment)]);
    $insert->execute(['2026-10-05 00:00:00', '2026-10-05 11:00:00', 'KTL', $tag, json_encode($office)]);
    $insert->execute(["$internalDay 09:00:00", "$internalDay 09:00:00", 'HO', $tag, json_encode($internal)]);

    if ($sameDayCase) {
        $repair = $pdo->prepare("INSERT INTO asset_repairs (asset_id, serial_number, repair_date, issue_description, cost, created_at)
            VALUES (?, ?, ?, ?, 0, ?)");
        $repairTime = in_array('--repair-first', $argv, true) ? '08:00:00' : '10:00:00';
        $repair->execute([$assetId, $tag, '2026-10-05', 'QA same-day repair', "2026-10-05 $repairTime"]);
        $repair->execute([$assetId, $tag, '2026-10-04', 'QA backdated repair', '2026-10-06 15:00:00']);
    }

    $reused = in_array('--reused-tag', $argv, true);
    if ($reused) {
        $pdo->prepare("INSERT INTO assets (category_id, company_code, purbani_serial_number, prd_serial_number, item_name, brand_model)
            VALUES (?, 'HO', ?, ?, 'Laptop', 'QA New Asset')")->execute([$categoryId, $oldTag, $oldTag . '-REUSED']);
    }
    $_GET = ['search' => ($sameDayCase || $reused || in_array('--old-tag', $argv, true)) ? $oldTag : $tag];
    ob_start();
    try {
        require __DIR__ . '/../product_journey.php';
        $html = ob_get_contents();
    } finally {
        ob_end_clean();
    }
    if (!$pdo->inTransaction()) throw new RuntimeException('Rendering unexpectedly closed the fixture transaction.');
} finally {
    if ($pdo->inTransaction()) $pdo->rollBack();
}

$check = $pdo->prepare('SELECT COUNT(*) FROM assets WHERE purbani_serial_number=?');
$check->execute([$tag]);
if ((int)$check->fetchColumn() !== 0) throw new RuntimeException('Journey fixture did not roll back.');
$check = $pdo->prepare('SELECT COUNT(*) FROM transfer_history WHERE purbani_serial_number=?');
$check->execute([$tag]);
if ((int)$check->fetchColumn() !== 0) throw new RuntimeException('Journey transfer fixtures did not roll back.');
$check = $pdo->prepare('SELECT COUNT(*) FROM asset_repairs WHERE asset_id=?');
$check->execute([$assetId]);
if ((int)$check->fetchColumn() !== 0) throw new RuntimeException('Journey repair fixtures did not roll back.');
echo json_encode(['html' => $html, 'tag' => $tag, 'oldTag' => $oldTag], JSON_THROW_ON_ERROR);
