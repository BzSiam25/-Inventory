<?php

if (PHP_SAPI !== 'cli') exit;
require __DIR__ . '/qa/database.php';
inventory_qa_connection();
session_set_save_handler(fn()=>true, fn()=>true, fn()=>'', fn()=>true, fn()=>true, fn()=>0);
session_start();
$_SESSION = ['emp_id'=>'0', 'role'=>'super_admin', 'is_super_admin'=>true];
require __DIR__ . '/../config.php';
$pdo->exec("SET SESSION sql_mode = CONCAT_WS(',', NULLIF(@@SESSION.sql_mode, ''), 'STRICT_TRANS_TABLES')");

function assert_asset_disposition(bool $condition, string $message): void {
    if (!$condition) throw new RuntimeException($message);
}

$token = 'QA-ROUTE-' . bin2hex(random_bytes(4));
$pdo->beginTransaction();
try {
    $categories = $pdo->query("SELECT slug,short_name FROM categories WHERE status='active' AND slug<>'scrap'")->fetchAll(PDO::FETCH_ASSOC);
    $status = $pdo->prepare('SELECT id,present_condition,scrap_flag FROM assets WHERE purbani_serial_number=?');
    $old = $pdo->prepare('SELECT status FROM old_stock_in WHERE asset_id=? AND company_code=\'HO\'');
    $scrap = $pdo->prepare('SELECT present_condition FROM scrap WHERE purbani_serial_number=? AND company_code=\'HO\'');
    $scrapHolder = $pdo->prepare('SELECT existing_user_id FROM scrap WHERE purbani_serial_number=? AND company_code=\'HO\'');

    foreach ($categories as $i => $category) {
        $table = get_table_for_category($pdo, $category['slug']);
        $tag = "$token-$i";
        $save = $pdo->prepare("INSERT INTO `$table` (company_code,unique_code,purbani_serial_number,item_name,present_condition)
            VALUES (?,?,?,?,?)");
        $save->execute(['HO', $category['short_name'] ?: 'OTH', $tag, 'QA asset condition', ' Stock in Hand ']);
        $status->execute([$tag]);
        $asset = $status->fetch(PDO::FETCH_ASSOC);
        assert_asset_disposition($asset && $asset['present_condition'] === 'In Stock', "Stock condition was not routed in $table.");
        $old->execute([$asset['id']]);
        assert_asset_disposition($old->fetchAll(PDO::FETCH_COLUMN) === ['available'], "Missing Old Stock In record in $table.");

        $save->execute(['HO', $category['short_name'] ?: 'OTH', $tag . '-scrap', 'QA asset scrap', 'Out of Order']);
        $status->execute([$tag . '-scrap']);
        assert_asset_disposition((int)$status->fetch(PDO::FETCH_ASSOC)['scrap_flag'] === 1, "New Scrap asset was not flagged in $table.");
        $scrap->execute([$tag . '-scrap']);
        assert_asset_disposition($scrap->fetchColumn() === 'Out of Order', "New Scrap asset snapshot was missing in $table.");

        $edit = $pdo->prepare("UPDATE `$table` SET present_condition=? WHERE purbani_serial_number=?");
        $edit->execute(['Out of Order', $tag]);
        $status->execute([$tag]);
        assert_asset_disposition((int)$status->fetch(PDO::FETCH_ASSOC)['scrap_flag'] === 1, "Edited asset was not flagged in $table.");
        $scrap->execute([$tag]);
        assert_asset_disposition($scrap->fetchColumn() === 'Out of Order', "Scrap snapshot was missing after edit in $table.");
        $scrapHolder->execute([$tag]);
        assert_asset_disposition($scrapHolder->fetchColumn() === null, "An unassigned asset in $table acquired an employee ID in Scrap.");
        $edit->execute(['Out of Order', $tag]);
        $scrap->execute([$tag]);
        assert_asset_disposition(count($scrap->fetchAll()) === 1, "Scrap retry created a duplicate in $table.");
    }

    $tag = "$token-CONFLICT";
    $save = $pdo->prepare("INSERT INTO desktop_pc (company_code,purbani_serial_number,item_name,present_condition) VALUES ('HO',?,'QA rollback','Running')");
    $save->execute([$tag]);
    $pdo->prepare("INSERT INTO scrap (company_code,purbani_serial_number) VALUES ('KTL',?)")->execute([$tag]);
    $edit = $pdo->prepare('UPDATE desktop_pc SET present_condition=:condition WHERE purbani_serial_number=:tag');
    try {
        $edit->execute(['condition'=>'Out of Order','tag'=>$tag]);
        throw new LogicException('The conflicting Scrap record was accepted.');
    } catch (RuntimeException $error) {
        assert_asset_disposition(str_contains($error->getMessage(), 'another office'), 'The Scrap move failed for the wrong reason.');
    }
    $status->execute([$tag]);
    assert_asset_disposition($status->fetch(PDO::FETCH_ASSOC)['present_condition'] === 'Running', 'A failed Scrap move left a partial edit.');

    $tag = "$token-RECEIPT";
    $product = stock_catalog_product($pdo, 'QA Routing Desktop', 'Desktop-PC', 'serial');
    $pdo->prepare("INSERT INTO stock_in (product_id,company_code,purbani_serial_number,quantity,present_status,total_cost)
        VALUES (?,'HO',?,1,'In Stock',1200)")->execute([$product,$tag]);
    $receiptId = (int)$pdo->lastInsertId();
    $pdo->prepare("INSERT INTO branch_stocks (product_id,company_name,current_stock) VALUES (?,'HO',1)")->execute([$product]);
    $save->execute([$tag]);
    $edit->execute(['condition'=>'Stock in Hand','tag'=>$tag]);
    $status->execute([$tag]);
    $old->execute([$status->fetch(PDO::FETCH_ASSOC)['id']]);
    assert_asset_disposition($old->fetchAll(PDO::FETCH_COLUMN) === ['available'], 'A New Stock In unit did not move into Old Stock In.');
    $receipt = $pdo->prepare('SELECT quantity,present_status,unit_price FROM stock_in WHERE id=?');
    $receipt->execute([$receiptId]);
    $receiptValues = $receipt->fetch(PDO::FETCH_ASSOC);
    assert_asset_disposition((int)$receiptValues['quantity'] === 0 && $receiptValues['present_status'] === 'Old Stock In'
        && (float)$receiptValues['unit_price'] === 1200.0, 'The original New Stock In receipt or its balance was incorrect.');
    $balance = $pdo->prepare("SELECT current_stock FROM branch_stocks WHERE product_id=? AND company_name='HO'");
    $balance->execute([$product]);
    assert_asset_disposition((int)$balance->fetchColumn() === 0, 'Branch stock was not deducted.');

    echo 'PASS: Old Stock In and Scrap routing across ' . count($categories) . " categories, retries and rollback.\n";
} finally {
    $pdo->rollBack();
}
