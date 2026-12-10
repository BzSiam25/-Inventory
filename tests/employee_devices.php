<?php

require __DIR__ . '/qa/database.php';
inventory_qa_connection();
require __DIR__ . '/../config.php';
require __DIR__ . '/../employee_devices_helper.php';
require __DIR__ . '/../internal_transfer_helper.php';
ensure_internal_transfer_schema($pdo);

$id = '90984721';
$other = '90984722';
$pdo->beginTransaction();
try {
    $pdo->prepare("INSERT INTO employee_info (emp_id, name, company) VALUES (?, 'QA Device Holder', 'HO')")->execute([$id]);
    $insert = $pdo->prepare("INSERT INTO assets (category_id, company_code, purbani_serial_number, present_condition,
        emp_id, custom_fields, scrap_flag, delete_flag) SELECT id, ?, ?, ?, ?, ?, ?, ? FROM categories WHERE slug = ?");
    $asset = static function (string $tag, array $fields = [], string $category = 'laptop', string $office = 'HO',
        string $status = 'Running', int $scrap = 0, int $deleted = 0) use ($pdo, $insert, $id): int {
        $insert->execute([$office, $tag, $status, $id, json_encode($fields, JSON_THROW_ON_ERROR), $scrap, $deleted, $category]);
        return (int)$pdo->lastInsertId();
    };
    $report = static fn(?string $office) => employee_device_report($pdo, $id, $office);
    $expect = static function (array $snapshot, array $tags): void {
        $actual = array_column($snapshot['devices'], 'tag');
        sort($actual);
        sort($tags);
        if ($actual !== $tags || array_sum($snapshot['counts']) !== count($tags)) {
            throw new RuntimeException('Unexpected employee devices: ' . implode(', ', $actual));
        }
    };
    $holder = ['existing_user' => 'QA Device Holder', 'existing_user_id' => $id];
    $laptop = $asset('QA-ED-LAPTOP', $holder);
    $asset('QA-ED-PRINTER', $holder, 'printer');
    $asset('QA-ED-SAME-NAME', ['existing_user'=>'QA Device Holder', 'existing_user_id'=>$other]);
    $asset('QA-ED-PURCHASE', ['purchased_for_user_id' => $id]);
    $asset('QA-ED-STOCK', $holder, 'laptop', 'HO', 'In Stock');
    $asset('QA-ED-SCRAP', $holder, 'laptop', 'HO', 'Running', 1);
    $asset('QA-ED-DELETED', $holder, 'laptop', 'HO', 'Running', 0, 1);
    $asset('QA-ED-RETURN', $holder + ['return_stock' => ['state'=>'repair']]);
    $asset('QA-ED-OFFICE', $holder + ['allocation_scope' => 'office']);
    $asset('QA-ED-OTHER-OFFICE', $holder, 'printer', 'KTL');
    $expect($report('HO'), ['QA-ED-LAPTOP', 'QA-ED-PRINTER']);
    $expect($report(null), ['QA-ED-LAPTOP', 'QA-ED-PRINTER', 'QA-ED-OTHER-OFFICE']);
    if ($report('KTL')['employee'] !== null || count($report('HO')['counts']) !== 2) {
        throw new RuntimeException('Unexpected directory scope or category counts.');
    }

    $handover = $asset('QA-ED-HANDOVER');
    $event = $pdo->prepare("INSERT INTO transfer_history (from_company_code, to_location, category,
        purbani_serial_number, serial_no, emp_id, transfer_datetime, internal_transfer_details)
        VALUES ('HO', 'HO', 'laptop', 'QA-ED-HANDOVER', 1, ?, ?, ?)");
    foreach ([$id, $other] as $i => $recipient) {
        $date = '2026-01-0' . ($i + 2);
        $event->execute([$id, "$date 09:00:00", json_encode([
            'asset_id'=>$handover, 'handover_date'=>$date, 'event'=>'internal_transfer',
            'to'=>['name'=>'QA Handover', 'emp_id'=>$recipient, 'company'=>'HO'],
        ], JSON_THROW_ON_ERROR)]);
        $expect($report('HO'), $i === 0 ? ['QA-ED-LAPTOP', 'QA-ED-PRINTER', 'QA-ED-HANDOVER'] : ['QA-ED-LAPTOP', 'QA-ED-PRINTER']);
    }

    $pdo->prepare('UPDATE assets SET custom_fields = ? WHERE id = ?')
        ->execute([json_encode(['return_stock'=>['state'=>'available']], JSON_THROW_ON_ERROR), $laptop]);
    $expect($report('HO'), ['QA-ED-PRINTER']);
} finally {
    $pdo->rollBack();
}

echo "PASS: employee ID, category totals, office scope, current handover and returned stock.\n";
