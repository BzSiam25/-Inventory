<?php
require __DIR__ . '/qa/database.php';
inventory_qa_connection();
putenv('ASSET_APPROVAL_PAYLOAD_KEY=' . bin2hex(random_bytes(32)));
session_set_save_handler(fn()=>true,fn()=>true,fn()=>'',fn()=>true,fn()=>true,fn()=>0);
session_start();
require __DIR__ . '/../config.php';
require __DIR__ . '/../asset_serial_columns_helper.php';
require_once __DIR__ . '/../service_requisition_helper.php';
ensure_service_requisition_schema($pdo);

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
$stockColumnId = $pendingStockColumnId = 0;
$stockColumnId = $pendingStockColumnId = $assignmentId = 0;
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
    $superDelete = asset_serial_column_submit($pdo,$sibling,'delete',['field'=>'asset:' . $direct,'reason'=>'Remove the test field']);
    $check(array_column(asset_serial_columns($pdo,$sibling),'field_ref') === ['asset:' . $direct], 'Super Admin field removal bypassed approval.');
    asset_serial_column_decide($pdo,$superDelete,'approved');
    $check(asset_serial_columns($pdo,$sibling) === [], 'Approved Super Admin field removal did not apply.');

    $pdo->prepare("INSERT INTO asset_entry_drafts(company_code,category_id,category_slug,category_name,entry_route,requester_id,requester_name,state,asset_id)
        SELECT a.company_code,a.category_id,c.slug,c.name,'dvr_nvr.php',?,'QA Serial Column','assigned',a.id
        FROM assets a JOIN categories c ON c.id=a.category_id WHERE a.id=?")->execute([$employee,$selected]);
    $draftId = (int)$pdo->lastInsertId();
    $pdo->prepare("INSERT INTO asset_draft_column_requests(draft_id,field_key,label,field_type,status,field_value)
        VALUES (?,'legacy_bay','Legacy Bay','text','approved','Bay 7')")->execute([$draftId]);
    $legacy = 'draft:' . $pdo->lastInsertId();
    $check(asset_serial_columns($pdo,$selected)[0]['field_value'] === 'Bay 7', 'Existing draft value disappeared.');
    $legacyDelete = asset_serial_column_submit($pdo,$selected,'delete',['field'=>$legacy,'reason'=>'Remove the legacy test field']);
    $check(asset_serial_columns($pdo,$selected)[0]['field_value'] === 'Bay 7', 'Pending legacy field removal changed its saved value.');
    asset_serial_column_decide($pdo,$legacyDelete,'approved');
    $check(asset_serial_columns($pdo,$selected) === [], 'Existing draft field could not be removed for its registered asset.');
    $actor('moderator');
    $stale = asset_serial_column_submit($pdo,$selected,'add',$add);
    $actor('super_admin');
    $pdo->prepare('UPDATE assets SET prd_serial_number=? WHERE id=?')->execute([$marker . '-new',$selected]);
    $denied(fn()=>asset_serial_column_decide($pdo,$stale,'approved'), 'An identity change did not block approval.');
    $denied(fn()=>asset_serial_column_decide($pdo,$stale,'rejected'), 'Rejection without a reason succeeded.');
    asset_serial_column_decide($pdo,$stale,'rejected','Device identity changed');
    $actor('moderator');
    $decisionVisible = static function () use ($pdo,$stale): bool {
        return (bool)$pdo->query("SELECT 1 FROM notifications WHERE module='Column Decisions' AND related_id=$stale AND " . notification_visibility_sql($pdo))->fetchColumn();
    };
    $check($decisionVisible(), 'Requester did not receive a rejection.');
    $_SESSION['emp_id'] = '89989562';
    $check(!$decisionVisible(), 'Another requester saw the decision.');
    $actor('super_admin');
    $check(asset_serial_columns($pdo,$selected) === [], 'Rejected request changed the asset.');

    $tag = 'KTL-DVR-' . $marker . '-99';
    $hardware = $marker . '-REGISTER';
    $pdo->prepare("INSERT INTO stock_in(product_id,company_code,unique_id,purbani_serial_number,prd_serial_number,brand_model,present_status,details_status,quantity)
        VALUES (?,'KTL','DVR',?,?,'QA New DVR','In Stock','Completed',1)")->execute([$productId,$tag,$hardware]);
    $stockIds[] = $registrationStockId = (int)$pdo->lastInsertId();
    $pdo->prepare("INSERT INTO branch_stocks(product_id,company_name,current_stock) VALUES (?,'KTL',1)")->execute([$productId]);
    $pdo->prepare("INSERT INTO employee_info(emp_id,name,company,department) VALUES (?,'QA Serial Column','KTL','IT')")->execute([$employee]);
    $actor('admin');
    $requestInput = ['draft_label'=>'Install Bay','draft_type'=>'number','draft_position'=>'brand_model','draft_reason'=>'Track the selected stock device'];
    $actor('super_admin');
    foreach (array_keys($requestInput) as $requiredField) {
        $denied(fn()=>asset_serial_column_stock_request($pdo,$registrationStockId,'KTL',array_replace($requestInput,[$requiredField=>'  '])),
            "Stock In request accepted a blank $requiredField.");
    }
    $actor('admin');
    $stockColumnId = asset_serial_column_stock_request($pdo,$registrationStockId,'KTL',$requestInput);
    $pendingStockColumnId = asset_serial_column_stock_request($pdo,$registrationStockId,'KTL',array_replace($requestInput,['draft_label'=>'Shelf Code']));
    $denied(fn()=>asset_serial_column_stock_request($pdo,$registrationStockId,'KTL',$requestInput), 'The same Stock In field was requested twice.');
    $denied(fn()=>asset_serial_column_stock_request($pdo,$stockIds[2],'KTL',$requestInput), 'A foreign stock unit accepted a request.');
    $check(asset_serial_stock_fields($pdo,[$registrationStockId],'KTL') === [], 'An unapproved stock column was made editable.');
    $isVisible = static function () use ($pdo, $stockColumnId): bool {
        return (bool)$pdo->query("SELECT 1 FROM notifications WHERE module='Asset Column Requests' AND related_id=$stockColumnId AND "
            . notification_visibility_sql($pdo))->fetchColumn();
    };
    $check(!$isVisible(), 'Company Admin could see the Super Admin notification.');
    $actor('moderator');
    $check(!$isVisible(), 'Moderator could see the Super Admin notification.');
    $actor('super_admin');
    $check($isVisible(), 'Super Admin did not receive the Stock In column notification.');
    $notice = $pdo->query("SELECT id, target_url, is_read FROM notifications WHERE module='Asset Column Requests' AND related_id=$stockColumnId")->fetch(PDO::FETCH_ASSOC);
    $check($notice['target_url'] === 'asset_serial_columns.php?view=review&request=' . $stockColumnId
        && !(int)$notice['is_read'], 'The request link or initial unread state was incorrect.');
    $actor('admin');
    mark_notification_read($pdo, (int)$notice['id']);
    $actor('super_admin');
    $check(!(int)$pdo->query('SELECT is_read FROM notifications WHERE id=' . (int)$notice['id'])->fetchColumn(),
        'Company Admin marked the Super Admin notification as read.');
    asset_serial_column_decide($pdo,$stockColumnId,'approved');
    $check((int)$pdo->query('SELECT is_read FROM notifications WHERE id=' . (int)$notice['id'])->fetchColumn() === 1,
        'The reviewed request notification stayed unread.');
    $stockFields = asset_serial_stock_fields($pdo,[$registrationStockId],'KTL')[$registrationStockId];
    $check((int)$stockFields[0]['id'] === $stockColumnId && $stockFields[0]['position_after'] === 'brand_model', 'Stock field approval or placement was lost.');
    $actor('admin');
    $statement = $pdo->prepare("INSERT INTO dvr_nvr(company_code,unique_code,item_name,brand_model,prd_serial_number,present_condition,emp_id)
        VALUES (?,?,?,?,?,'Running',?)");
    $assignmentId = asset_approval_submit($pdo,$statement,'KTL',['KTL','DVR','DVR-NVR','QA New DVR',$hardware,$employee], [
        'stock_in_id'=>(string)$registrationStockId,'stock_in_ref_serial'=>$tag,'existing_user_id'=>$employee,'existing_user'=>'QA Serial Column',
        'stock_asset_column_values'=>[$stockColumnId=>'17'],
    ]);
    $actor('super_admin');
    asset_approval_decide($pdo,$assignmentId,'approved','');
    $findAsset = $pdo->prepare('SELECT id FROM assets WHERE company_code=? AND purbani_serial_number=? AND prd_serial_number=?');
    $findAsset->execute(['KTL',$tag,$hardware]);
    $assets[] = $newAsset = (int)$findAsset->fetchColumn();
    $linked = asset_serial_columns($pdo,$newAsset);
    $check($newAsset && ($linked[0]['field_ref'] ?? null) === 'asset:' . $stockColumnId && $linked[0]['field_value'] === '17'
        && asset_serial_stock_fields($pdo,[$registrationStockId],'KTL') === [], 'Registration did not link the approved Stock In field to the new asset.');
    asset_serial_column_decide($pdo,$pendingStockColumnId,'approved');
    $check(in_array('asset:' . $pendingStockColumnId,array_column(asset_serial_columns($pdo,$newAsset),'field_ref'),true),
        'A request pending at registration could not be approved for the linked asset.');
    $check(asset_serial_columns($pdo,$sibling) === [], 'Registration copied the Stock In field to a different asset.');
    echo "PASS: scoped asset and Stock In requests, direct edits, stale identity checks, and approved field linkage during registration.\n";
} finally {
    $actor('super_admin');
    $pdo->prepare("DELETE FROM notifications WHERE module='Asset Column Requests' AND related_id IN (?,?)")
        ->execute([$stockColumnId,$pendingStockColumnId]);
    foreach ([$request ?? 0,$delete ?? 0,$legacyDelete ?? 0,$stale ?? 0,$superDelete ?? 0,$stockColumnId,$pendingStockColumnId] as $decisionId) {
        if ($decisionId) $pdo->prepare("DELETE FROM notifications WHERE module='Column Decisions' AND related_id=?")->execute([$decisionId]);
    }
    if ($productId) $pdo->prepare('DELETE FROM stock_out WHERE product_id=?')->execute([$productId]);
    foreach ($stockIds as $id) $pdo->prepare('DELETE FROM stock_in WHERE id=?')->execute([$id]);
    if ($assignmentId) {
        $pdo->prepare("DELETE FROM notifications WHERE module='Asset Approvals' AND related_id=?")->execute([$assignmentId]);
        $pdo->prepare('DELETE FROM asset_assignment_approvals WHERE id=?')->execute([$assignmentId]);
    }
    if ($stockColumnId) $pdo->prepare('DELETE FROM asset_serial_column_requests WHERE id=?')->execute([$stockColumnId]);
    if ($pendingStockColumnId) $pdo->prepare('DELETE FROM asset_serial_column_requests WHERE id=?')->execute([$pendingStockColumnId]);
    if ($productId) {
        $pdo->prepare('DELETE FROM branch_stocks WHERE product_id=?')->execute([$productId]);
    }
    if ($draftId) $pdo->prepare('DELETE FROM asset_entry_drafts WHERE id=?')->execute([$draftId]);
    foreach ($assets as $id) $pdo->prepare('DELETE FROM assets WHERE id=?')->execute([$id]);
    $pdo->prepare("DELETE FROM admin WHERE emp_id=? AND name='QA Serial Column'")->execute([$employee]);
    $pdo->prepare("DELETE FROM employee_info WHERE emp_id=? AND name='QA Serial Column'")->execute([$employee]);
}
