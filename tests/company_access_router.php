<?php
if(PHP_SAPI!=='cli-server'||getenv('INVENTORY_ACCESS_TESTING')!=='1') {http_response_code(404);exit;}
define('INVENTORY_DUE_LIVE_READ',true);
session_set_save_handler(fn()=>true,fn()=>true,fn()=>'',fn()=>true,fn()=>true,fn()=>0);session_start();
$_SERVER['SCRIPT_FILENAME']=dirname(__DIR__).'/index.php';
if (($_GET['_draft_fixture'] ?? '') === '1') putenv('ASSET_APPROVAL_PAYLOAD_KEY=' . str_repeat('draft-ui-fixture-', 3));
require dirname(__DIR__).'/config.php';
InventoryCompanyScope::$active=false;InventoryCompanyScope::$initialized=false;
$cleanup=function()use($pdo){
    InventoryCompanyScope::$active=false;
    $pdo->exec("DELETE FROM asset_entry_drafts WHERE id=89998101 AND requester_id='89998002' AND brand_model='QA Draft Laptop'");
    foreach([89998001,89998002,89998003] as $id){
        $q=$pdo->prepare("DELETE FROM user_logs WHERE emp_id=? AND (user_name LIKE 'Access fixture %' OR description LIKE '%Access fixture %')");$q->execute([$id]);
        $q=$pdo->prepare("DELETE FROM admin WHERE emp_id=? AND name LIKE 'Access fixture %'");$q->execute([$id]);
        $q=$pdo->prepare("DELETE FROM employee_info WHERE emp_id=? AND name LIKE 'Access fixture %'");$q->execute([$id]);
    }
};
$cleanup();$pdo->beginTransaction();
register_shutdown_function(function()use($pdo,$cleanup){
    InventoryCompanyScope::$active=false;
    if(($_SERVER['REQUEST_METHOD']??'')==='POST'){
        $q=$pdo->query('SELECT emp_id,role,factory_name,module_permissions FROM admin WHERE emp_id IN (89998001,89998002,89998003)');
        file_put_contents(__DIR__.'/../test-results/company-access-post.json',json_encode(['users'=>$q->fetchAll(PDO::FETCH_ASSOC),'error'=>$_SESSION['error']??null,'success'=>$_SESSION['success']??null]));
    }
    if($pdo->inTransaction())$pdo->rollBack();$cleanup();
});
$fixtures=['HO'=>89998001,'KTL'=>89998002];
foreach($fixtures as $company=>$id){
    $pdo->prepare('INSERT INTO employee_info(emp_id,name,company,designation,department) VALUES (?,?,?,\'Officer\',\'IT\')')->execute([$id,'Access fixture '.$company,$company]);
    $pdo->prepare('INSERT INTO admin(emp_id,name,password,role,factory_name,module_permissions) VALUES (?,?,?,\'admin\',?,?)')->execute([$id,'Access fixture '.$company,'unused',$company,'["assets","employees","transfers","stock_in","all_data","purchases","receiving","req_history","returns"]']);
}
$pdo->prepare("INSERT INTO employee_info(emp_id,name,company) VALUES (89998003,'Access fixture New','HO')")->execute();
$role=$_GET['_role']??'admin';$office=$_GET['_office']??'HO';
if($role==='moderator')$pdo->prepare("UPDATE admin SET role='moderator',module_permissions='[\"assets\"]' WHERE emp_id=?")->execute([$fixtures[$office]]);
$policy = match ($_GET['_policy'] ?? '') {
    'empty' => [],
    'warranty' => ['journey'],
    'report' => ['company_stock_report'],
    'devices' => ['employee_devices'],
    default => null,
};
if ($policy !== null) $pdo->prepare('UPDATE admin SET module_permissions=? WHERE emp_id=?')->execute([inventory_encode_permissions($policy), $fixtures[$office]]);
$_SESSION=['logged_in'=>true,'emp_id'=>(string)$fixtures[$office],'role'=>'super_admin','is_super_admin'=>1,'is_admin'=>1,'factory_name'=>'STML','auth_source'=>'company','unified_admin_access_csrf'=>'fixture-csrf','asset_entry_columns_csrf'=>'fixture-column-csrf'];
$_SERVER['SCRIPT_FILENAME']=dirname(__DIR__).parse_url($_SERVER['REQUEST_URI'],PHP_URL_PATH);
$route = basename($_SERVER['SCRIPT_FILENAME']);
if ($route === 'warranty_tracker.php') {
    require_once __DIR__ . '/../stock_catalog_helper.php';
    $product = stock_catalog_product($pdo, 'QA Warranty Laptop', 'Laptop', 'serial');
    $insert = $pdo->prepare("INSERT INTO stock_in (product_id,company_code,purbani_serial_number,quantity,sr_date,service_warranty,replacement_warranty)
        VALUES (?,?,?,1,'2025-01-10','3 Years','1 Year')");
    foreach (['HO','KTL'] as $code) $insert->execute([$product,$code,"QA-WT-$code"]);
    $insert->execute([$product,'HO','QA-WT-LINKED']);
    $pdo->exec("INSERT INTO assets (category_id,company_code,purbani_serial_number,item_name,purchase_date,warranty_period,delete_flag,scrap_flag)
        SELECT id,'HO','QA-WT-LINKED','QA Registered Laptop','2025-01-10','3 Years',0,0 FROM categories WHERE slug='laptop' LIMIT 1");
}
if ($route === 'laptop.php' && ($_GET['_draft_fixture'] ?? '') === '1') {
    require_once __DIR__ . '/../asset_draft_columns_helper.php';
    $category = (int)$pdo->query("SELECT id FROM categories WHERE slug='laptop'")->fetchColumn();
    $pdo->prepare("INSERT INTO asset_entry_drafts (id,company_code,category_id,category_slug,category_name,entry_route,
        requester_id,requester_name,brand_model,hardware_serial,form_payload)
        VALUES (89998101,'KTL',?,'laptop','Laptop','laptop.php','89998002','Access fixture KTL','QA Draft Laptop','QA-DRAFT-HW',?)")
        ->execute([$category, asset_approval_seal(json_encode(['brand_model'=>'QA Draft Laptop','prd_serial_number'=>'QA-DRAFT-HW']))]);
    $pdo->exec("INSERT INTO asset_draft_column_requests (draft_id,field_key,label,field_type,is_required,status)
        VALUES (89998101,'qa_draft_rack','QA Draft Rack','number',1,'approved')");
}
if (in_array($route, ['inventory_analytics.php','universal_report.php'], true) || (in_array($route, ['dashboard.php', 'view_details.php'], true) && ($_GET['_balance'] ?? '') === 'screenshot')) {
    require_once __DIR__ . '/../stock_catalog_helper.php';
    $screenshot = ($_GET['_balance'] ?? '') === 'screenshot';
    $product = stock_catalog_product($pdo, 'QA Report Product', 'Laptop', 'quantity');
    $foreign = stock_catalog_product($pdo, 'QA Foreign Product', 'Printer', 'quantity');
    $receipt = $pdo->prepare("INSERT INTO stock_in (product_id, company_code, quantity, present_status) VALUES (?,?,?,'In Stock')");
    $receipt->execute([$product, 'HO', $screenshot ? 0 : (($_GET['_balance'] ?? '') === 'updated' ? 14 : 9)]);
    $receipt->execute([$foreign, 'KTL', 31]);
    $pdo->prepare("INSERT INTO branch_stocks (product_id,company_name,current_stock) VALUES (?,'HO',99)")->execute([$product]);
    $category = (int)$pdo->query("SELECT id FROM categories WHERE slug='laptop'")->fetchColumn();
    $asset = $pdo->prepare("INSERT INTO assets (category_id,company_code,purbani_serial_number,item_name,present_condition,custom_fields)
        VALUES (?,'HO',?,?,?,?)");
    $return = ['state'=>'available', 'condition'=>'Working', 'returned_on'=>'2026-12-01'];
    $asset->execute([$category, 'QA-REPORT-OLD', 'QA Report Product', 'In Stock', json_encode(['return_stock'=>$return])]);
    require_once __DIR__ . '/../old_stock_ledger_helper.php';
    old_stock_ledger_save($pdo, (int)$pdo->lastInsertId(), $category, 'HO', $return);
    $holder = json_encode(['existing_user'=>'Access fixture HO','existing_user_id'=>'89998001']);
    $asset->execute([$category, 'QA-REPORT-ASSIGNED', 'QA Assigned Product', 'Running', $holder]);
    if ($screenshot) {
        for ($index = 1; $index < 58; ++$index) {
            $asset->execute([$category, 'QA-REPORT-DEVICE-' . $index, 'QA Assigned Product', 'Running', $index < 37 ? $holder : '{}']);
        }
        $asset->execute([$category, 'QA-REPORT-OLD-2', 'QA Report Product', 'In Stock', json_encode(['return_stock'=>$return])]);
        old_stock_ledger_save($pdo, (int)$pdo->lastInsertId(), $category, 'HO', $return);
    }
    $duplicateReceipt = $pdo->prepare("INSERT INTO stock_in
        (product_id, company_code, quantity, present_status, purbani_serial_number) VALUES (?,'HO',1,'In Stock',?)");
    $duplicateReceipt->execute([$product, 'QA-REPORT-OLD']);
    $duplicateReceipt->execute([$product, 'QA-REPORT-ASSIGNED']);
    if (in_array($route, ['inventory_analytics.php','universal_report.php'], true)) {
        $asset->execute([$category, 'QA-DEPT', 'QA Laptop', 'Running', json_encode(['allocation_scope'=>'department','allocation_department'=>'Accounts'])]);
        $asset->execute([$category, 'QA-REPAIR', 'QA Laptop', 'Under repair', json_encode(['return_stock'=>['state'=>'repair']])]);
        $repairId = (int)$pdo->lastInsertId();
        $pdo->exec("INSERT INTO asset_repairs(asset_id,serial_number,repair_date,issue_description,cost)
            VALUES ($repairId,'QA-REPAIR','2026-02-10','QA repair',125.50)");
        $pdo->exec("INSERT INTO stock_out(company_code,quantity,out_date,emp_id)
            VALUES ('HO',3,'2026-01-10','89998001'),('KTL',7,'2026-02-11','89998002')");
        $pdo->exec("INSERT INTO product_requisition(requisition_id,company_name,req_date) VALUES ('QA-ANALYTICS-P','HO','2026-01-10')");
        $pdo->exec("INSERT INTO requisition_items(requisition_id,requested_qty,received_qty)
            VALUES ('QA-ANALYTICS-P',3,1),('QA-ANALYTICS-P',2,2)");
        $pdo->prepare("INSERT INTO email_requisition(requisition_id,company_name,req_date,items_json)
            VALUES ('QA-ANALYTICS-E','HO','2026-01-10',?)")->execute([json_encode([['progress'=>['status'=>'handed_over']]])]);
        $pdo->exec("INSERT INTO inventory_operation_approvals(kind,company_code,asset_id,asset_tag,requested_by,requester_name,status,payload)
            VALUES ('office','HO',$repairId,'QA-REPAIR','89998001','QA','pending','{}')");
        $pdo->exec("INSERT INTO transfer_history(from_company_code,to_location,category,purbani_serial_number,serial_no,emp_id)
            VALUES ('HO','KTL','Laptop','QA-REPORT-OLD',1,89998001),('HO','HO','Laptop','QA-REPORT-OLD',1,89998001)");
        $pdo->exec("UPDATE stock_in SET sr_date='2026-01-10',unit_price=500 WHERE purbani_serial_number='QA-REPORT-ASSIGNED'");
        $pdo->exec("INSERT INTO scrap (company_code,purbani_serial_number,item_name) VALUES ('HO','QA-SCRAP','Laptop')");
        $duplicateReceipt->execute([$product, 'QA-SCRAP']);
    }
    if (($_GET['_balance'] ?? '') === 'updated') {
        $asset->execute([$category, 'QA-REPORT-ASSIGNED-2', 'QA Assigned Product', 'Running', $holder]);
    }
    if ($role === 'super') {
        $pdo->prepare("INSERT INTO admin (emp_id,name,password,role) VALUES (89998003,'Access fixture Super','unused','super_admin')")->execute();
        $_SESSION['emp_id'] = '89998003';
        $_SESSION['auth_source'] = 'admin';
    }
}
if ($route === 'asset_assignment_approvals.php' && $role === 'super') {
    $pdo->exec("INSERT INTO admin (emp_id,name,password,role) VALUES (89998003,'Access fixture Super','unused','super_admin')");
    $_SESSION['emp_id'] = '89998003';
    $_SESSION['auth_source'] = 'admin';
    $pdo->exec("INSERT INTO asset_assignment_approvals (company_code,category_id,category_name,item_name,brand_model,
        hardware_serial,stock_reference,assignee,requested_by,requester_name) VALUES
        ('HO',1,'Server','QA Approval Server','QA Fixture','QA-HO-APP','','IT','89998001','Access fixture HO'),
        ('KTL',2,'Laptop','QA Approval Laptop','QA Fixture','QA-KTL-APP','','Accounts','89998002','Access fixture KTL')");
}
if ($role === 'super' && $route === 'company_admins_logs.php') {
    $pdo->exec("INSERT INTO admin (emp_id,name,password,role) VALUES (89998003,'Access fixture Super','unused','super_admin')");
    $_SESSION['emp_id'] = '89998003';
    $_SESSION['auth_source'] = 'admin';
}
if($role==='anonymous')$_SESSION=[];
InventoryCompanyScope::bootstrap($pdo);
inventory_enforce_route($pdo);
// The route guard must use the database identity, despite deliberately stale elevated session flags.
if(($_GET['_probe']??'')==='principal'){header('Content-Type: application/json');echo json_encode(['super'=>is_super_admin(),'company'=>get_user_company(),'role'=>$_SESSION['role']]);exit;}
if(($_SERVER['REQUEST_METHOD']??'')==='POST' && $pdo->inTransaction())$pdo->commit();
$file=$_SERVER['SCRIPT_FILENAME'];
if(!is_file($file)){http_response_code(404);exit;}
chdir(dirname(__DIR__));require $file;
