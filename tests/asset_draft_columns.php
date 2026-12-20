<?php

if (PHP_SAPI !== 'cli') exit;
require __DIR__ . '/qa/database.php';
inventory_qa_connection();
putenv('ASSET_APPROVAL_PAYLOAD_KEY=' . bin2hex(random_bytes(32)));
session_set_save_handler(fn()=>true,fn()=>true,fn()=>'',fn()=>true,fn()=>true,fn()=>0);
session_start();
require __DIR__ . '/../config.php';
require_once __DIR__ . '/../custom_columns_helper.php';
require_once __DIR__ . '/../asset_serial_columns_helper.php';

function draft_check(bool $condition, string $message): void
{
    if (!$condition) throw new RuntimeException($message);
}

function draft_refuse(callable $action, string $message): void
{
    try { $action(); }
    catch (DomainException $error) {
        draft_check(str_contains($error->getMessage(), $message), $error->getMessage());
        return;
    }
    throw new RuntimeException('Expected the draft operation to be denied.');
}

$fixture = 'QA-DF-' . strtoupper(bin2hex(random_bytes(4)));
$requester = (string)random_int(97500000, 97599999);
$reviewer = (string)random_int(97600000, 97699999);
$companyUser = ['logged_in'=>true,'emp_id'=>$requester,'name'=>$fixture,'role'=>'admin','is_admin'=>1,'factory_name'=>'KTL','auth_source'=>'company'];
$superUser = ['logged_in'=>true,'emp_id'=>$reviewer,'role'=>'super_admin','is_super_admin'=>1,'is_admin'=>1];
$draftIds = $requestIds = $approvalIds = [];
$stockId = $productId = 0;
$query = static function (string $sql,array $values=[]) use ($pdo) {
    $stmt=$pdo->prepare($sql);$stmt->execute($values);return $stmt->fetchColumn();
};

try {
    $pdo->prepare("INSERT INTO employee_info(emp_id,name,company,department,section) VALUES (?,?,'KTL','IT','Operations')")->execute([$requester,$fixture]);
    $_SESSION = $companyUser;
    $category = asset_draft_category($pdo,'laptop','laptop');
    $pdo->prepare("INSERT INTO admin(emp_id,name,password,role,factory_name,module_permissions) VALUES (?,?,'unused','admin','KTL',?)")
        ->execute([$requester,$fixture,inventory_encode_permissions(['assets','asset_drafts'])]);
    $productId = stock_catalog_product($pdo, 'QA Laptop ' . $fixture, 'Laptop', 'Serialized Asset');
    $pdo->prepare("INSERT INTO stock_in(product_id,company_code,unique_id,purbani_serial_number,prd_serial_number,brand_model,present_status,details_status,quantity)
        VALUES (?,'KTL','LP',?,?,'QA Laptop','In Stock','Completed',1)")->execute([$productId,"KTL-LP-$fixture","$fixture-STOCK"]);
    $stockId = (int)$pdo->lastInsertId();
    $unit = asset_serial_column_stock_target($pdo,$stockId,'KTL','laptop');
    $stockInput = ['draft_label'=>'Inventory Note','draft_type'=>'text','draft_position'=>'brand_model','draft_reason'=>'Track this individual stock unit',
        'brand_model'=>$unit['brand_model'],'stock_in_id'=>(string)$stockId,'stock_in_ref_serial'=>$unit['purbani_serial_number'],'prd_serial_number'=>$unit['prd_serial_number']];
    $legacyStockRequest = fn(array $input) => asset_draft_request_column($pdo,'KTL',$category,'laptop.php',$input,true);
    draft_refuse(fn()=>$legacyStockRequest(array_replace($stockInput,['draft_reason'=>''])),'reason');
    draft_refuse(fn()=>$legacyStockRequest(array_replace($stockInput,['draft_position'=>'does_not_exist'])),'placement');
    $stockDraft = $legacyStockRequest($stockInput);
    $draftIds[] = (int)$stockDraft['id'];
    $stockRequest = asset_draft_columns($pdo,(int)$stockDraft['id'])[0];
    $requestIds[] = (int)$stockRequest['id'];
    draft_check((int)$stockDraft['stock_id'] === $stockId && $stockDraft['hardware_serial'] === "$fixture-STOCK"
        && asset_approval_open($stockDraft['form_payload'])['draft_positions'][$stockRequest['field_key']] === 'brand_model', 'Stock identity or placement was not preserved.');
    draft_refuse(fn()=>$legacyStockRequest($stockInput),'already has a request');
    $sameStockDraft = $legacyStockRequest(array_replace($stockInput,['draft_label'=>'Shelf Code','draft_position'=>'prd_serial_number']));
    draft_check($sameStockDraft['id'] === $stockDraft['id'] && count(asset_draft_columns($pdo,(int)$stockDraft['id'])) === 2, 'Requests for one stock unit did not reuse the owner draft.');
    $_SESSION = $superUser;
    asset_draft_decide_column($pdo,(int)$stockRequest['id'],'approved');
    draft_check($query('SELECT COUNT(*) FROM assets WHERE prd_serial_number=?',["$fixture-STOCK"]) == 0, 'Approving a stock field registered the asset.');
    $_SESSION = $companyUser;
    $columnsBefore = get_custom_columns($pdo,'laptop','KTL');
    $input = ['brand_model'=>$fixture,'prd_serial_number'=>"$fixture-A",'draft_label'=>'Rack Number','draft_type'=>'number',
        'draft_required'=>'1','draft_reason'=>'To locate this particular laptop','system_info'=>['vnc_password'=>"secret-$fixture"]];
    $draft = asset_draft_request_column($pdo,'KTL',$category,'laptop.php',$input);
    $draftIds[] = $draftId = (int)$draft['id'];
    $other = asset_draft_request_column($pdo,'KTL',$category,'laptop.php',array_replace($input,['prd_serial_number'=>"$fixture-B",'draft_label'=>'Other field']));
    $draftIds[] = $otherId = (int)$other['id'];
    $requestIds[] = $requestId = (int)asset_draft_columns($pdo,$draftId)[0]['id'];
    $requestIds[] = (int)asset_draft_columns($pdo,$otherId)[0]['id'];
    draft_check(!str_contains($draft['form_payload'],"secret-$fixture") && asset_approval_open($draft['form_payload'])['system_info']['vnc_password'] === "secret-$fixture", 'The resumable draft is not encrypted.');
    draft_refuse(fn()=>asset_draft_decide_column($pdo,$requestId,'approved'),'Super Admin');
    $_SESSION = array_replace($companyUser,['factory_name'=>'HO']);
    draft_refuse(fn()=>asset_draft_owned($pdo,$draftId,'KTL',(int)$category['id']),'unavailable');
    $_SESSION = $superUser;
    asset_draft_decide_column($pdo,$requestId,'approved');
    draft_refuse(fn()=>asset_draft_decide_column($pdo,$requestId,'approved'),'already been reviewed');
    draft_check($query('SELECT COUNT(*) FROM assets WHERE prd_serial_number=?',["$fixture-A"]) == 0, 'Column approval registered the asset.');
    draft_check(get_custom_columns($pdo,'laptop','KTL') === $columnsBefore
        && asset_draft_columns($pdo,$otherId)[0]['status'] === 'pending', 'Approval changed another draft or made a shared column.');

    $_SESSION = $companyUser;
    draft_check(in_array('DC-'.$requestId,array_column(get_recent_notifications($pdo,100),'reference_no'),true), 'The requester did not get the column notification.');
    $_SESSION['factory_name'] = 'HO';
    draft_check(!in_array('DC-'.$requestId,array_column(get_recent_notifications($pdo,100),'reference_no'),true), 'The notification leaked to another company.');
    $_SESSION = array_replace($companyUser,['emp_id'=>(string)($requester+5)]);
    draft_check(!in_array('DC-'.$requestId,array_column(get_recent_notifications($pdo,100),'reference_no'),true), 'The notification leaked to another requester.');
    draft_refuse(fn()=>asset_draft_owned($pdo,$draftId,'KTL',(int)$category['id']),'unavailable');
    $_SESSION = $companyUser;
    $statement = $pdo->prepare("INSERT INTO laptop (company_code,unique_code,item_name,brand_model,prd_serial_number,present_condition,emp_id)
        VALUES (?,?,?,?,?,'Running',?)");
    $params = ['KTL','LP','Laptop',$fixture,"$fixture-A",$requester];
    $post = ['asset_draft_id'=>(string)$draftId,'brand_model'=>$fixture,'prd_serial_number'=>"$fixture-A",'existing_user_id'=>$requester,'existing_user'=>$fixture];
    draft_refuse(fn()=>asset_approval_submit($pdo,$statement,'KTL',$params,$post),'Complete the approved field');
    $post['asset_draft_values'] = [$requestId=>'42'];
    draft_refuse(fn()=>asset_approval_submit($pdo,$statement,'KTL',$params,array_replace($post,['prd_serial_number'=>"$fixture-B"])),'original device');
    $approvalIds[] = $assignment = asset_approval_submit($pdo,$statement,'KTL',$params,$post);
    draft_check($query('SELECT COUNT(*) FROM assets WHERE prd_serial_number=?',["$fixture-A"]) == 0, 'Draft submission bypassed assignment approval.');
    $_SESSION = $superUser;
    asset_approval_decide($pdo,$assignment,'rejected','QA: adjust and resubmit');
    $_SESSION = $companyUser;
    draft_check(asset_draft_owned($pdo,$draftId,'KTL',(int)$category['id'])['state'] === 'draft', 'Rejected assignment did not reopen the draft.');
    $post['asset_draft_values'][$requestId] = '43';
    $approvalIds[] = $assignment = asset_approval_submit($pdo,$statement,'KTL',$params,$post);
    $_SESSION = $superUser;
    asset_approval_decide($pdo,$assignment,'approved','');
    $assetId = (int)$query('SELECT id FROM assets WHERE prd_serial_number=?',["$fixture-A"]);
    draft_check($assetId > 0 && asset_draft_field_values($pdo,$assetId) === [['label'=>'Rack Number','field_value'=>'43']], 'The approved device did not receive its draft field value.');
    draft_check(asset_draft_field_values($pdo,$assetId+1) === []
        && $query('SELECT form_payload FROM asset_entry_drafts WHERE id=?',[$draftId]) === null, 'The field leaked to another asset or a closed draft retained its form.');
} finally {
    foreach ($approvalIds as $id) {
        $query("DELETE FROM notifications WHERE module='Asset Approvals' AND related_id=?",[$id]);
        $query('DELETE FROM asset_assignment_approvals WHERE id=?',[$id]);
    }
    foreach ($requestIds as $id) $query("DELETE FROM notifications WHERE module='Asset Draft Columns' AND related_id=?",[$id]);
    foreach ($draftIds as $id) $query('DELETE FROM asset_entry_drafts WHERE id=?',[$id]);
    if ($stockId) $query('DELETE FROM stock_in WHERE id=?',[$stockId]);
    if ($productId) $query("DELETE FROM branch_stocks WHERE product_id=? AND company_name=''",[$productId]);
    $query('DELETE FROM assets WHERE brand_model=?',[$fixture]);
    $query('DELETE FROM stock_out WHERE remarks LIKE ?',['%'.$fixture.'%']);
    $query('DELETE FROM employee_info WHERE emp_id=?',[$requester]);
    $query('DELETE FROM admin WHERE emp_id=?',[$requester]);
}

echo "PASS: draft-only fields, Super Admin review, company-scoped notifications, and independent assignment approval.\n";
