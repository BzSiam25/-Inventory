<?php
if(session_status()===PHP_SESSION_NONE)session_start();
if(empty($_SESSION['logged_in'])){require_once __DIR__ . '/login_required.php'; inventory_login_required();}
require __DIR__.'/config.php';require __DIR__.'/return_stock_helper.php';
require_once __DIR__.'/inventory_operation_approval_helper.php';
$companies=get_factory_names();$company=is_super_admin()?trim($_GET['company']??$_POST['company']??'HO'):get_user_company();
if(!isset($companies[$company])||!check_company_access($company)){http_response_code(403);exit('Company access denied.');}
header('Cache-Control: no-store');ensure_return_stock_schema($pdo);
$_SESSION['return_stock_csrf']??=bin2hex(random_bytes(32));$error='';
if($_SERVER['REQUEST_METHOD']==='POST')try{
 if(!hash_equals($_SESSION['return_stock_csrf'],$_POST['csrf']??''))throw new RuntimeException('Session expired. Refresh and try again.');
 $action = $_POST['action'] ?? '';
 if (operation_approval_is_moderator() && in_array($action, ['return','reassign'], true)) {
     $input = ['mode'=>$action] + array_intersect_key($_POST, array_flip(['employee_id','version','date','note','state','condition','location']));
     $input['note'] ??= '';
     $id = operation_approval_request_transfer($pdo, 'internal', $company, (int)($_POST['asset_id']??0), $input);
     header('Location: inventory_operation_approvals.php?id=' . $id, true, 303);
     exit;
 }
 process_return_stock_action($pdo,$action,(int)($_POST['asset_id']??0),$company,$_POST);
 $_SESSION['return_stock_message']='Device updated. Return stock and user history are updated. Regular Stock In is unchanged.';
 header('Location: employee_returns.php?company='.urlencode($company));exit;
}catch(Throwable $e){$error=$e->getMessage();}
function rs_h($v){return htmlspecialchars((string)$v,ENT_QUOTES,'UTF-8');}
function rs_snapshot($pdo,$company,$name){
 $q=$pdo->prepare('SELECT a.*,c.name category_name FROM assets a JOIN categories c ON c.id=a.category_id WHERE a.company_code=? AND a.delete_flag=0 AND a.scrap_flag=0 AND a.transfer_flag=0 ORDER BY a.id DESC');$q->execute([$company]);$eligible=[];$returned=[];
 foreach($q->fetchAll(PDO::FETCH_ASSOC) as $a){$f=json_decode($a['custom_fields']??'{}',true)?:[];$r=$f['return_stock']??[];$holder=internal_asset_holder($f);$base=['id'=>(int)$a['id'],'label'=>implode(' · ',array_filter([$a['item_name'],$a['purbani_serial_number'],$a['prd_serial_number']])),'version'=>internal_asset_version($a)];
 if($holder&&strcasecmp($a['present_condition']??'','In Stock')!==0)$eligible[]=$base+['holder'=>$holder];
 if($r)$returned[]=$base+['return'=>$r,'category'=>$a['category_name']];
 }
 $q=$pdo->prepare('SELECT emp_id,name,designation,department,section FROM employee_info WHERE company=? OR company=? ORDER BY name');$q->execute([$company,$name]);
 return ['success'=>true,'company'=>$company,'eligible'=>$eligible,'returned'=>$returned,'employees'=>$q->fetchAll(PDO::FETCH_ASSOC)];
}
$data=rs_snapshot($pdo,$company,$companies[$company]);
if(($_GET['action']??'')==='live'){header('Content-Type: application/json');echo json_encode($data,JSON_HEX_TAG|JSON_HEX_AMP);exit;}
$today=(new DateTimeImmutable('now',new DateTimeZone('Asia/Dhaka')))->format('Y-m-d');
?>
<!doctype html><html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>Employee Returns</title><link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css"><link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.7.2/css/all.min.css"><link rel="stylesheet" href="css/return_stock_in.css?v=2"></head><body><div class="container-fluid p-0"><div class="row g-0"><?php include 'sidebar.php';?><main class="col-md-9 col-lg-10 return-page">
<header class="return-header"><div class="return-header-title"><span class="return-header-icon" aria-hidden="true"><i class="fas fa-boxes-packing"></i></span><div><a class="return-breadcrumb" href="view_details.php?company=<?=urlencode($company)?>"><?=rs_h($companies[$company])?></a><h1>Employee Returns</h1><p>Same-office returns · Repairs · Employee reassignment</p></div></div><a class="btn btn-outline-secondary btn-sm return-internal-link" href="internal_transfers.php?company=<?=urlencode($company)?>"><i class="fas fa-arrow-right-arrow-left" aria-hidden="true"></i> Internal transfers <span aria-hidden="true">→</span></a></header>
<?php if($error):?><div class="alert alert-danger" role="alert"><?=rs_h($error)?></div><?php endif;?><?php if(!empty($_SESSION['return_stock_message'])):?><div class="alert alert-success" role="status"><?=rs_h($_SESSION['return_stock_message'])?></div><?php unset($_SESSION['return_stock_message']);endif;?>
<section class="return-receive"><h2>Receive a returned device</h2><form method="post" id="returnForm"><input type="hidden" name="csrf" value="<?=rs_h($_SESSION['return_stock_csrf'])?>"><input type="hidden" name="company" value="<?=rs_h($company)?>"><input type="hidden" name="action" value="return"><input type="hidden" name="version" id="returnVersion"><div class="return-grid">
<label class="device-field">Assigned device<select name="asset_id" id="returnDevice" required><option value="">Select a device</option></select></label><label>Return date<input type="date" name="date" value="<?=$today?>" max="<?=$today?>" required></label><label>Condition<select name="condition" id="returnCondition"><option>Working</option><option>Needs Repair</option><option>Damaged</option></select></label><label>Stock status<select name="state" id="returnState"><option value="available">Available</option><option value="repair">Under Repair</option></select></label><label>Stock location / room<input name="location" maxlength="150" placeholder="e.g. IT Store" required></label><label>Return note<input name="note" maxlength="1000" placeholder="Reason or handover note"></label></div><div class="return-form-footer"><span id="returnHolder">Select a device to see its current employee.</span><button class="btn btn-primary btn-sm">Confirm return</button></div></form></section>
<section class="return-ledger"><div class="return-toolbar"><h2>Returned devices <span id="returnCount"></span></h2><input type="search" id="returnSearch" placeholder="Search device, serial or employee" aria-label="Search returned devices"><select id="returnFilter" aria-label="Stock status filter"><option value="">All statuses</option><option value="available">Available</option><option value="repair">Under Repair</option><option value="reassigned">Reassigned</option></select><button type="button" class="btn btn-outline-secondary btn-sm" id="returnRefresh">Refresh</button><small id="returnLive" role="status">Live · every 10 seconds</small></div><div class="return-table-scroll"><table><thead><tr><th>Device / Serial</th><th>Previous employee</th><th>Returned on</th><th>Location</th><th>Condition / Status</th><th>Actions</th></tr></thead><tbody id="returnRows"></tbody></table></div><p class="return-note">This is a separate returned-device store. Regular Stock In, purchase totals and stock-out records are not affected. Complete repairs before assigning a device again.</p></section>
</main></div></div>
<dialog id="returnActionDialog"><form method="post" id="returnActionForm"><header><h2 id="returnActionTitle"></h2><p id="returnActionAsset"></p></header><div class="return-dialog-body"><input type="hidden" name="csrf" value="<?=rs_h($_SESSION['return_stock_csrf'])?>"><input type="hidden" name="company" value="<?=rs_h($company)?>"><input type="hidden" name="asset_id" id="actionAssetId"><input type="hidden" name="version" id="actionVersion"><input type="hidden" name="action" id="actionType"><label id="employeeField">Receiving employee<select name="employee_id" id="actionEmployee"></select></label><p id="actionEmployeeInfo"></p><label>Action date<input type="date" name="date" id="actionDate" value="<?=$today?>" max="<?=$today?>" required></label><label>Note<input name="note" maxlength="1000" placeholder="Optional handover or repair note"></label></div><footer><button type="button" class="btn btn-outline-secondary btn-sm" id="returnCancel">Cancel</button><button class="btn btn-primary btn-sm">Confirm</button></footer></form></dialog>
<script>window.returnStockConfig=<?=json_encode($data,JSON_HEX_TAG|JSON_HEX_AMP|JSON_HEX_APOS|JSON_HEX_QUOT)?>;</script><script src="js/return_stock_in.js?v=1"></script></body></html>
