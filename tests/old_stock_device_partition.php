<?php

if (PHP_SAPI !== 'cli') exit;
require __DIR__ . '/qa/database.php';
inventory_qa_connection();
session_set_save_handler(fn()=>true, fn()=>true, fn()=>'', fn()=>true, fn()=>true, fn()=>0);
session_start();
$_SESSION = ['emp_id'=>'0', 'role'=>'super_admin', 'is_super_admin'=>true];
require __DIR__ . '/../config.php';
require_once __DIR__ . '/../office_transfer_helper.php';
require_once __DIR__ . '/../asset_upgrade_helper.php';

function check_stock_partition(bool $valid, string $message): void {
    if (!$valid) throw new RuntimeException($message);
}

$prefix = 'QA-PART-' . bin2hex(random_bytes(4));
$categories = $pdo->query("SELECT slug,id FROM categories WHERE slug IN ('desktop_pc','accessories_and_others')")->fetchAll(PDO::FETCH_KEY_PAIR);
$pdo->beginTransaction();
try {
    $save = $pdo->prepare("INSERT INTO assets (category_id,company_code,purbani_serial_number,item_name,brand_model,present_condition,custom_fields)
        VALUES (?,'HO',?,?,?,'In Stock',?)");
    $return = ['state'=>'available','condition'=>'Working','returned_from_company'=>'HO'];
    $insert = static function (string $slug, string $tag, string $name, string $model, array $details) use ($pdo,$save,$categories): int {
        $category = (int)$categories[$slug];
        $save->execute([$category,$tag,$name,$model,json_encode(['return_stock'=>$details],JSON_THROW_ON_ERROR)]);
        $id = (int)$pdo->lastInsertId();
        old_stock_ledger_save($pdo,$id,$category,'HO',$details);
        return $id;
    };
    $complete = $insert('desktop_pc', "$prefix-COMPLETE", 'Desktop PC', '16 GB DDR4 RAM', $return);
    $donor = $insert('desktop_pc', "$prefix-DONOR", 'Desktop PC', 'ThinkCentre', $return);
    $part = $insert('desktop_pc', "$prefix-RAM", 'RAM - 8 GB', 'DDR4', $return + [
        'extracted_from_asset_id'=>$donor,'extracted_from_tag'=>"$prefix-DONOR",'component_type'=>'ram',
    ]);
    $accessoryDevice = $insert('accessories_and_others', "$prefix-MONITOR", 'Monitor', '24 inch', $return);
    $legacyDonor = $insert('desktop_pc', "$prefix-LEGACY", 'Desktop PC', 'OptiPlex', $return);
    $legacyPart = $insert('accessories_and_others', "$prefix-SSD", 'SSD - 128 GB', 'SATA', $return + [
        'extracted_from_tag'=>"$prefix-LEGACY",'component_type'=>'ssd',
    ]);

    $rows = array_column(old_stock_assets($pdo,'HO'),null,'id');
    check_stock_partition($rows[$complete]['item_kind'] === 'device', 'A complete PC mentioning RAM in the model was classified as a part.');
    check_stock_partition($rows[$accessoryDevice]['item_kind'] === 'device', 'A complete monitor was classified as a part.');
    check_stock_partition(!isset($rows[$donor]) && !isset($rows[$legacyDonor]),
        'A source device still appeared alongside its detached component.');
    check_stock_partition($rows[$part]['item_kind'] === 'part' && $rows[$part]['source_device_tag'] === "$prefix-DONOR"
        && $rows[$legacyPart]['item_kind'] === 'part', 'A detached component lost its type or source device.');
    $source = $pdo->prepare('SELECT a.*, c.slug AS product_category FROM assets a JOIN categories c ON c.id=a.category_id WHERE a.id=?');
    $source->execute([$part]);
    check_stock_partition(asset_upgrade_eligible_source($source->fetch(PDO::FETCH_ASSOC), 'old', 'ram'), 'A detached RAM part could not be used for an upgrade.');
    $source->execute([$accessoryDevice]);
    check_stock_partition(!asset_upgrade_eligible_source($source->fetch(PDO::FETCH_ASSOC), 'old', 'other'), 'A complete device could be selected as an upgrade part.');

    $closed = array_replace($return, ['state'=>'installed_component', 'extracted_from_asset_id'=>$donor, 'extracted_from_tag'=>"$prefix-DONOR"]);
    old_stock_ledger_save($pdo,$part,(int)$categories['desktop_pc'],'HO',$closed);
    $rows = array_column(old_stock_assets($pdo,'HO'),null,'id');
    check_stock_partition(isset($rows[$donor]) && !isset($rows[$part]), 'A closed part continued to suppress its source device.');
    echo "PASS: complete devices, exclusive part classification, source links, and exited parts.\n";
} finally {
    $pdo->rollBack();
}
