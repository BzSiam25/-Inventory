<?php

declare(strict_types=1);

require_once __DIR__ . '/qa/database.php';
inventory_qa_connection();
require_once __DIR__ . '/../config.php';
require_once __DIR__ . '/../asset_exchange_helper.php';
require_once __DIR__ . '/../product_journey_helper.php';
require_once __DIR__ . '/../return_stock_helper.php';
require_once __DIR__ . '/../stock_out_ledger_helper.php';

asset_upgrade_install_schema($pdo);
asset_exchange_install_schema($pdo);

function assert_true(bool $condition, string $message): void
{
    if (!$condition) {
        throw new RuntimeException('ASSERTION FAILED: ' . $message);
    }
}

$office = 'HO';
$secret = bin2hex(random_bytes(32));
$operator = 'TEST_OP';
$nowDhaka = (new DateTimeImmutable('now', new DateTimeZone('Asia/Dhaka')))->format('Y-m-d\TH:i');

$desktopCatId = (int)$pdo->query("SELECT id FROM categories WHERE slug = 'desktop_pc' LIMIT 1")->fetchColumn();
assert_true($desktopCatId > 0, 'Desktop-PC category must exist');

$createdAssetIds = [];
$createdBatchIds = [];
$createdComponentIds = [];
$createdScrapSerials = [];
$receiverId = null;

try {
    // Seed 3 test Desktop PCs
    $insertAsset = $pdo->prepare(
        "INSERT INTO assets (category_id, company_code, unique_code, purbani_serial_number, prd_serial_number,
         item_name, brand_model, present_condition, delete_flag, transfer_flag, scrap_flag, custom_fields, created_at, updated_at)
         VALUES (?, ?, 'DC', ?, ?, 'Desktop PC', 'Dell OptiPlex 7090', 'Running', 0, 0, 0, ?, NOW(), NOW())"
    );

    $seedSpecs = [
        ['TEST-EXCH-PC1', 'SN-PC1-TEST', ['ram' => '16GB DDR4', 'ssd' => '512GB SATA SSD', 'hdd' => '1TB HDD', 'existing_user_name' => 'User One', 'existing_user_id' => '1001']],
        ['TEST-EXCH-PC2', 'SN-PC2-TEST', ['ram' => '8GB DDR4', 'ssd' => '256GB SSD', 'existing_user_name' => 'User Two', 'existing_user_id' => '1002']],
        ['TEST-EXCH-PC3', 'SN-PC3-TEST', ['ram' => '4GB DDR4', 'existing_user_name' => 'User Three', 'existing_user_id' => '1003']],
    ];
    foreach ($seedSpecs as [$tag, $serial, $fields]) {
        $insertAsset->execute([$desktopCatId, $office, $tag, $serial, json_encode($fields, JSON_THROW_ON_ERROR)]);
        $createdAssetIds[] = (int)$pdo->lastInsertId();
    }
    [$pc1Id, $pc2Id, $pc3Id] = $createdAssetIds;

    // 1. Hop 1: Untracked Desktop RAM from PC 1 -> PC 2
    $hop1Input = [
        'source_asset_id' => $pc1Id,
        'performed_at' => $nowDhaka,
        'note' => 'Move 8GB stick from PC1 to PC2',
        'events' => [[
            'event_type' => 'transfer_to_device',
            'component_id' => null,
            'component_type' => 'ram',
            'spec_label' => '8GB DDR4 3200MHz',
            'brand_model' => 'Samsung',
            'serial_number' => '',
            'from_after_spec' => '8GB DDR4',
            'to_asset_id' => $pc2Id,
            'to_after_spec' => '16GB DDR4',
            'reason' => 'Upgrade PC2 memory',
        ]],
    ];
    $hop1Plan = asset_exchange_plan($pdo, $office, $hop1Input);
    $hop1Token = asset_exchange_preview_token($hop1Plan, $secret);
    $hop1Result = asset_exchange_confirm($pdo, $office, $hop1Input + [
        'preview_token' => $hop1Token,
        'request_key' => bin2hex(random_bytes(20)),
    ], $operator, $secret);
    $createdBatchIds[] = (int)$hop1Result['batch_id'];
    $ramCompId = (int)$hop1Result['components'][0]['id'];
    $ramCompCode = (string)$hop1Result['components'][0]['component_code'];
    $createdComponentIds[] = $ramCompId;

    assert_true($ramCompCode === 'TEST-EXCH-PC1-RAM-01', "Expected parent-derived ID TEST-EXCH-PC1-RAM-01, got {$ramCompCode}");

    // Verify PC2 now lists TEST-EXCH-PC1-RAM-01 in installed_components and specs updated
    $pc1Detail = asset_exchange_device_details($pdo, $office, $pc1Id);
    $pc2Detail = asset_exchange_device_details($pdo, $office, $pc2Id);
    assert_true($pc1Detail['specs']['ram'] === '8GB DDR4', 'PC1 RAM spec should be updated to 8GB DDR4');
    assert_true($pc2Detail['specs']['ram'] === '16GB DDR4', 'PC2 RAM spec should be updated to 16GB DDR4');
    assert_true(count($pc2Detail['installed_components']) === 1, 'PC2 should have 1 installed tracked component');
    assert_true($pc2Detail['installed_components'][0]['component_code'] === 'TEST-EXCH-PC1-RAM-01', 'PC2 tracked component should be TEST-EXCH-PC1-RAM-01');

    // 2. Hop 2: Transfer the SAME RAM from PC 2 -> PC 3
    $hop2Input = [
        'source_asset_id' => $pc2Id,
        'performed_at' => $nowDhaka,
        'note' => 'Move same RAM stick from PC2 to PC3',
        'events' => [[
            'event_type' => 'transfer_to_device',
            'component_id' => $ramCompId,
            'component_type' => 'ram',
            'spec_label' => '8GB DDR4 3200MHz',
            'brand_model' => 'Samsung',
            'serial_number' => '',
            'from_after_spec' => '8GB DDR4',
            'to_asset_id' => $pc3Id,
            'to_after_spec' => '12GB DDR4',
            'reason' => 'Reallocate to PC3',
        ]],
    ];
    $hop2Plan = asset_exchange_plan($pdo, $office, $hop2Input);
    $hop2Token = asset_exchange_preview_token($hop2Plan, $secret);
    $hop2Result = asset_exchange_confirm($pdo, $office, $hop2Input + [
        'preview_token' => $hop2Token,
        'request_key' => bin2hex(random_bytes(20)),
    ], $operator, $secret);
    $createdBatchIds[] = (int)$hop2Result['batch_id'];

    assert_true((int)$hop2Result['components'][0]['id'] === $ramCompId, 'Hop 2 must reuse the exact same component ID');
    assert_true($hop2Result['components'][0]['component_code'] === 'TEST-EXCH-PC1-RAM-01', 'Hop 2 must preserve TEST-EXCH-PC1-RAM-01');

    $compHistory = asset_exchange_component_detail($pdo, $office, $ramCompId);
    assert_true($compHistory !== null, 'Component history must exist');
    assert_true((int)$compHistory['component']['current_asset_id'] === $pc3Id, 'RAM should now be installed in PC3');
    assert_true(count($compHistory['events']) === 2, 'RAM must have 2 sequential transfer events');
    assert_true($compHistory['events'][0]['from_asset_tag'] === 'TEST-EXCH-PC1' && $compHistory['events'][0]['to_asset_tag'] === 'TEST-EXCH-PC2', 'Event 1 must be PC1 -> PC2');
    assert_true($compHistory['events'][1]['from_asset_tag'] === 'TEST-EXCH-PC2' && $compHistory['events'][1]['to_asset_tag'] === 'TEST-EXCH-PC3', 'Event 2 must be PC2 -> PC3');

    // 3. Mixed multi-event batch on PC 1: SSD -> Old Stock In, HDD -> Scrap
    $mixedInput = [
        'source_asset_id' => $pc1Id,
        'performed_at' => $nowDhaka,
        'note' => 'Decommission PC1 storage',
        'events' => [
            [
                'event_type' => 'old_stock_in',
                'component_id' => null,
                'component_type' => 'ssd',
                'spec_label' => '512GB SATA SSD',
                'brand_model' => 'Crucial MX500',
                'serial_number' => '',
                'from_after_spec' => 'None',
                'condition' => 'Working',
                'location' => 'HO IT Store',
                'reason' => 'Healthy spare SSD',
            ],
            [
                'event_type' => 'scrap',
                'component_id' => null,
                'component_type' => 'hdd',
                'spec_label' => '1TB HDD',
                'brand_model' => 'Seagate',
                'serial_number' => '',
                'from_after_spec' => 'None',
                'condition' => 'Faulty / Bad Sectors',
                'reason' => 'Dead drive',
            ],
        ],
    ];
    $mixedPlan = asset_exchange_plan($pdo, $office, $mixedInput);
    $mixedToken = asset_exchange_preview_token($mixedPlan, $secret);
    $mixedResult = asset_exchange_confirm($pdo, $office, $mixedInput + [
        'preview_token' => $mixedToken,
        'request_key' => bin2hex(random_bytes(20)),
    ], $operator, $secret);
    $createdBatchIds[] = (int)$mixedResult['batch_id'];

    $ssdCompId = (int)$mixedResult['components'][0]['id'];
    $hddCompId = (int)$mixedResult['components'][1]['id'];
    $createdComponentIds[] = $ssdCompId;
    $createdComponentIds[] = $hddCompId;

    $ssdDetail = asset_exchange_component_detail($pdo, $office, $ssdCompId);
    $hddDetail = asset_exchange_component_detail($pdo, $office, $hddCompId);
    assert_true($ssdDetail['component']['component_code'] === 'TEST-EXCH-PC1-SSD-01', 'SSD code must be TEST-EXCH-PC1-SSD-01');
    assert_true($ssdDetail['component']['current_status'] === 'old_stock', 'SSD status must be old_stock');
    assert_true((int)$ssdDetail['component']['old_stock_asset_id'] > 0, 'SSD must have an Old Stock In asset row');
    $createdAssetIds[] = (int)$ssdDetail['component']['old_stock_asset_id'];

    assert_true($hddDetail['component']['component_code'] === 'TEST-EXCH-PC1-HDD-01', 'HDD code must be TEST-EXCH-PC1-HDD-01');
    assert_true($hddDetail['component']['current_status'] === 'scrapped', 'HDD status must be scrapped');
    assert_true((string)$hddDetail['component']['scrap_serial_number'] !== '', 'HDD must have a scrap serial ref');
    $createdScrapSerials[] = (string)$hddDetail['component']['scrap_serial_number'];

    $scrapExists = (bool)$pdo->prepare('SELECT 1 FROM scrap WHERE purbani_serial_number = ?')->execute([$hddDetail['component']['scrap_serial_number']]);
    assert_true($scrapExists, 'Scrap row must exist in scrap table');

    // 4. Verify Product Journey integration
    $j1 = journey_component_exchanges($pdo, $pc1Id);
    $j2 = journey_component_exchanges($pdo, $pc2Id);
    $j3 = journey_component_exchanges($pdo, $pc3Id);
    assert_true(count($j1) === 3, 'PC1 Product Journey should have 3 component exchange events (RAM out, SSD old stock, HDD scrap)');
    assert_true(count($j2) === 2, 'PC2 Product Journey should have 2 component exchange events (RAM in from PC1, RAM out to PC3)');
    assert_true(count($j3) === 1, 'PC3 Product Journey should have 1 component exchange event (RAM in from PC2)');

    $other = $mixedInput;
    $other['events'] = [array_replace($mixedInput['events'][0], [
        'component_type' => 'other', 'spec_label' => 'Intel AX200', 'brand_model' => 'Intel',
    ])];
    try {
        asset_exchange_plan($pdo, $office, $other);
        throw new RuntimeException('Other component accepted a blank type name');
    } catch (InvalidArgumentException $error) {
        assert_true(str_contains($error->getMessage(), 'type name'), 'Other component failed for the wrong reason');
    }
    $other['events'][0]['component_type_name'] = 'Wi-Fi card';
    $plan = asset_exchange_plan($pdo, $office, $other);
    assert_true($plan['events'][0]['component_type_label'] === 'Wi-Fi card', 'Preview omitted the custom type name');
    $result = asset_exchange_confirm($pdo, $office, $other + [
        'preview_token' => asset_exchange_preview_token($plan, $secret), 'request_key' => bin2hex(random_bytes(20)),
    ], $operator, $secret);
    $createdBatchIds[] = (int)$result['batch_id'];
    $componentId = (int)$result['components'][0]['id'];
    $createdComponentIds[] = $componentId;
    $component = asset_exchange_component_detail($pdo, $office, $componentId)['component'];
    $partId = (int)$component['old_stock_asset_id'];
    $createdAssetIds[] = $partId;
    assert_true($component['component_type_name'] === 'Wi-Fi card', 'Custom type name was not saved');

    $receiver = random_int(80000000, 89999999);
    $pdo->prepare("INSERT INTO employee_info (emp_id, name, company) VALUES (?, 'QA Component Receiver', 'HO')")->execute([$receiver]);
    $receiverId = $receiver;
    if (session_status() === PHP_SESSION_NONE) session_start();
    $_SESSION = ['logged_in'=>true, 'role'=>'super_admin', 'is_super_admin'=>true, 'factory_name'=>$office, 'emp_id'=>'0'];
    $query = $pdo->prepare('SELECT * FROM assets WHERE id=?');
    $query->execute([$partId]);
    $asset = $query->fetch(PDO::FETCH_ASSOC);
    assert_true($asset['item_name'] === 'Wi-Fi card - Intel AX200', 'Old Stock In asset lost its custom type');
    $date = substr($nowDhaka, 0, 10);
    process_return_stock_action($pdo, 'reassign', $partId, $office, [
        'date'=>$date, 'version'=>internal_asset_version($asset), 'employee_id'=>(string)$receiver,
    ]);
    $query->execute([$partId]);
    $asset = $query->fetch(PDO::FETCH_ASSOC);
    assert_true(asset_upgrade_fields($asset)['existing_user_id'] === (string)$receiver, 'Employee assignment did not update the asset');
    $issue = $pdo->prepare('SELECT s.emp_id, s.source_type, o.status FROM stock_out s JOIN old_stock_in o ON o.id=s.old_stock_in_id WHERE s.asset_id=?');
    $issue->execute([$partId]);
    $issued = $issue->fetch(PDO::FETCH_ASSOC);
    assert_true($issued === ['emp_id'=>(string)$receiver,'source_type'=>'old_stock_in','status'=>'assigned'], 'Missing linked stock issue');
    $stockOut = stock_out_collect_ledger($pdo, ['company'=>$office,'source'=>'old_stock','search'=>$asset['purbani_serial_number']])['records'];
    assert_true(count($stockOut) === 1 && $stockOut[0]['source_label'] === 'From Old Stock In', 'Missing Stock Out tag');
    assert_true(asset_exchange_component_detail($pdo, $office, $componentId)['component']['current_status'] === 'assigned_employee',
        'Tracked part still appears in stock after employee assignment');
    process_return_stock_action($pdo, 'return', $partId, $office, [
        'date'=>$date, 'version'=>internal_asset_version($asset), 'state'=>'available', 'condition'=>'Working', 'location'=>'IT Store',
    ]);
    assert_true(asset_exchange_component_detail($pdo, $office, $componentId)['component']['current_status'] === 'old_stock',
        'A subsequent employee return did not restore tracked stock');
    echo "- Named Other component, employee issue, Stock Out tag and subsequent return: OK\n";

    echo "ALL COMPONENT EXCHANGE INTEGRATION TESTS PASSED!\n";
    echo "- Multi-hop PC1 -> PC2 -> PC3 RAM transfer: OK ({$ramCompCode})\n";
    echo "- Mixed batch (Old Stock In + Scrap) on PC1: OK (TEST-EXCH-PC1-SSD-01, TEST-EXCH-PC1-HDD-01)\n";
    echo "- Product Journey timelines (PC1=3, PC2=2, PC3=1): OK\n";
} finally {
    if ($createdComponentIds) {
        $in = implode(',', array_fill(0, count($createdComponentIds), '?'));
        $pdo->prepare("DELETE FROM asset_component_events WHERE component_id IN ($in)")->execute($createdComponentIds);
        $pdo->prepare("DELETE FROM asset_components WHERE id IN ($in)")->execute($createdComponentIds);
    }
    if ($createdBatchIds) {
        $in = implode(',', array_fill(0, count($createdBatchIds), '?'));
        $pdo->prepare("DELETE FROM asset_exchange_batches WHERE id IN ($in)")->execute($createdBatchIds);
    }
    if ($createdScrapSerials) {
        $in = implode(',', array_fill(0, count($createdScrapSerials), '?'));
        $pdo->prepare("DELETE FROM scrap WHERE purbani_serial_number IN ($in)")->execute($createdScrapSerials);
    }
    if ($createdAssetIds) {
        $in = implode(',', array_fill(0, count($createdAssetIds), '?'));
        $pdo->prepare("DELETE FROM transfer_history WHERE JSON_VALID(internal_transfer_details)
            AND CAST(JSON_UNQUOTE(JSON_EXTRACT(internal_transfer_details,'$.asset_id')) AS UNSIGNED) IN ($in)")->execute($createdAssetIds);
        $pdo->prepare("DELETE FROM stock_out WHERE asset_id IN ($in) AND source_type='old_stock_in'")->execute($createdAssetIds);
        $pdo->prepare("DELETE FROM old_stock_in WHERE asset_id IN ($in)")->execute($createdAssetIds);
        $pdo->prepare("DELETE FROM assets WHERE id IN ($in)")->execute($createdAssetIds);
    }
    if ($receiverId !== null) {
        $pdo->prepare('DELETE FROM employee_info WHERE emp_id=?')->execute([$receiverId]);
    }
}
