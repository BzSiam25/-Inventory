<?php
require __DIR__ . '/qa/database.php';
inventory_qa_connection();
session_set_save_handler(fn()=>true,fn()=>true,fn()=>'',fn()=>true,fn()=>true,fn()=>0);
session_start();
require __DIR__ . '/../config.php';
require __DIR__ . '/../asset_serial_columns_helper.php';

$employee = '89989561';
$actor = static function (string $role, string $company = 'KTL') use ($employee): void {
    $_SESSION = ['logged_in'=>true,'role'=>$role,'factory_name'=>$company,'emp_id'=>$employee,'auth_source'=>'company'];
    InventoryCompanyScope::$initialized = false;
    InventoryCompanyScope::$active = $role !== 'super_admin';
    InventoryCompanyScope::$aliases = employee_company_aliases($company);
};
$check = static function (bool $condition, string $message): void {
    if (!$condition) throw new RuntimeException($message);
};
$denied = static function (callable $call, string $message) use ($check): void {
    $blocked = false;
    try { $call(); } catch (DomainException $error) { $blocked = true; }
    $check($blocked, $message);
};
$actor('super_admin');
$assets = [];
$marker = 'QA-COLUMN-' . bin2hex(random_bytes(5));
$draftId = 0;
$stockIds = [];
$productId = 0;
try {
    $pdo->prepare("INSERT INTO admin(emp_id,name,password,role,factory_name,module_permissions) VALUES (?,'QA Serial Column','unused','moderator','KTL',?)")
        ->execute([$employee, inventory_encode_permissions(['assets'])]);
    $insert = $pdo->prepare("INSERT INTO assets (category_id,company_code,purbani_serial_number,prd_serial_number,item_name,brand_model)
        SELECT id,?,?,?,'DVR-NVR','QA Model' FROM categories WHERE slug='dvr_nvr'");
    foreach (['KTL','KTL','HO'] as $index => $office) {
        $insert->execute([$office,$office . '-' . $marker . '-' . $index,$marker]);
        $assets[] = (int)$pdo->lastInsertId();
    }
    [$selected, $sibling, $outside] = $assets;
    $productId = stock_catalog_product($pdo, 'QA DVR ' . $marker, 'DVR-NVR', 'Serialized Asset');
    $stockInsert = $pdo->prepare("INSERT INTO stock_in(product_id,company_code,purbani_serial_number,prd_serial_number,brand_model,present_status,quantity)
        VALUES (?,?,?,?,?,'In Stock',1)");
    foreach ([['KTL','KTL-' . $marker . '-STOCK'], ['KTL','KTL-' . $marker . '-0'], ['HO','HO-' . $marker . '-STOCK']] as [$office,$tag]) {
        $stockInsert->execute([$productId,$office,$tag,$marker,'QA Stock DVR']);
        $stockIds[] = (int)$pdo->lastInsertId();
    }
    $actor('moderator');
    $stockMatches = asset_serial_column_stock_matches($pdo, '%' . $marker . '%', 'KTL', 'dvr_nvr');
    $check(array_column($stockMatches, 'purbani_serial_number') === ['KTL-' . $marker . '-STOCK'], 'Search missed Stock In or exposed another office or a duplicated registered asset.');
    $check(asset_serial_column_stock_matches($pdo, $marker, 'KTL', 'laptop') === [], 'Search returned a different product category.');
    $add = ['label'=>'Rack Bay','field_type'=>'number','reason'=>'Identify this device in the rack'];
    $denied(fn()=>asset_serial_column_submit($pdo,$outside,'add',$add), 'Another office’s asset accepted a request.');
    $denied(fn()=>asset_serial_column_submit($pdo,$selected,'add',array_replace($add,['reason'=>''])), 'A request without a reason was accepted.');
    $request = asset_serial_column_submit($pdo,$selected,'add',$add);
    $check(asset_serial_columns($pdo,$selected) === [], 'Pending request created a field.');
    $denied(fn()=>asset_serial_column_submit($pdo,$selected,'add',$add), 'Duplicate pending request was accepted.');
    $denied(fn()=>asset_serial_column_decide($pdo,$request,'approved'), 'Moderator approved a request.');
    $actor('super_admin');
    $stored = $pdo->query("SELECT asset_id,asset_snapshot FROM asset_serial_column_requests WHERE id=$request")->fetch(PDO::FETCH_ASSOC);
    $snapshot = json_decode($stored['asset_snapshot'], true, 512, JSON_THROW_ON_ERROR);
    $check((int)$stored['asset_id'] === $selected && $snapshot['prd_serial_number'] === $marker && $snapshot['brand_model'] === 'QA Model'
        && $snapshot['purbani_serial_number'] === 'KTL-' . $marker . '-0', 'Review lost selected product details.');
    asset_serial_column_decide($pdo,$request,'approved');
    $field = 'asset:' . $request;
    $check(array_column(asset_serial_columns($pdo,$selected),'field_ref') === [$field] && asset_serial_columns($pdo,$sibling) === []
        && asset_serial_columns($pdo,$outside) === [], 'Approval applied to another asset with the same serial.');
    $actor('admin');
    $denied(fn()=>asset_serial_column_submit($pdo,$sibling,'delete',['field'=>$field,'reason'=>'Wrong asset']), 'Delete accepted a field from another asset.');
    asset_serial_column_submit($pdo,$selected,'value',['field'=>$field,'field_value'=>'0']);
    $delete = asset_serial_column_submit($pdo,$selected,'delete',['field'=>$field,'reason'=>'Rack was removed']);
    $check(asset_serial_columns($pdo,$selected)[0]['field_value'] === '0', 'Pending deletion removed the saved value.');
    $actor('super_admin');
    asset_serial_column_decide($pdo,$delete,'approved');
    $check(asset_serial_columns($pdo,$selected) === [], 'Approved deletion left the field visible.');
    $direct = asset_serial_column_submit($pdo,$sibling,'add',['label'=>'Rack Bay','field_type'=>'number']);
    $check(array_column(asset_serial_columns($pdo,$sibling),'field_ref') === ['asset:' . $direct], 'Super Admin add required approval.');
    asset_serial_column_submit($pdo,$sibling,'delete',['field'=>'asset:' . $direct]);
    $check(asset_serial_columns($pdo,$sibling) === [], 'Super Admin delete required approval.');

    $pdo->prepare("INSERT INTO asset_entry_drafts(company_code,category_id,category_slug,category_name,entry_route,requester_id,requester_name,state,asset_id)
        SELECT a.company_code,a.category_id,c.slug,c.name,'dvr_nvr.php',?,'QA Serial Column','assigned',a.id
        FROM assets a JOIN categories c ON c.id=a.category_id WHERE a.id=?")->execute([$employee,$selected]);
    $draftId = (int)$pdo->lastInsertId();
    $pdo->prepare("INSERT INTO asset_draft_column_requests(draft_id,field_key,label,field_type,status,field_value)
        VALUES (?,'legacy_bay','Legacy Bay','text','approved','Bay 7')")->execute([$draftId]);
    $legacy = 'draft:' . $pdo->lastInsertId();
    $check(asset_serial_columns($pdo,$selected)[0]['field_value'] === 'Bay 7', 'Existing draft value disappeared.');
    asset_serial_column_submit($pdo,$selected,'delete',['field'=>$legacy]);
    $check(asset_serial_columns($pdo,$selected) === [], 'Existing draft field could not be removed for its registered asset.');
    $actor('moderator');
    $stale = asset_serial_column_submit($pdo,$selected,'add',$add);
    $actor('super_admin');
    $pdo->prepare('UPDATE assets SET prd_serial_number=? WHERE id=?')->execute([$marker . '-new',$selected]);
    $denied(fn()=>asset_serial_column_decide($pdo,$stale,'approved'), 'An identity change did not block approval.');
    asset_serial_column_decide($pdo,$stale,'rejected');
    $check(asset_serial_columns($pdo,$selected) === [], 'Rejected request changed the asset.');
    echo "PASS: serial selection, duplicate serial isolation, add and delete approval, direct Super Admin edits, legacy fields and stale identity checks.\n";
} finally {
    $actor('super_admin');
    foreach ($stockIds as $id) $pdo->prepare('DELETE FROM stock_in WHERE id=?')->execute([$id]);
    if ($productId) $pdo->prepare("DELETE FROM branch_stocks WHERE product_id=? AND company_name=''")->execute([$productId]);
    if ($draftId) $pdo->prepare('DELETE FROM asset_entry_drafts WHERE id=?')->execute([$draftId]);
    foreach ($assets as $id) $pdo->prepare('DELETE FROM assets WHERE id=?')->execute([$id]);
    $pdo->prepare("DELETE FROM admin WHERE emp_id=? AND name='QA Serial Column'")->execute([$employee]);
}
