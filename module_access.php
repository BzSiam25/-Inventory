<?php
function inventory_modules(): array { return [
    'assets'=>['label'=>'Asset management','routes'=>['item.php','view_details.php','view_details_category_rows.php','server.php','laptop.php','rf_laptop.php','desktop_pc.php','printer.php','scanner.php','router_and_ap.php','switch.php','photocopier.php','dvr_nvr.php','cctv.php','projector.php','pabx.php','attendance_device.php','accessories_and_others.php','category_template.php','list.php','shared_assets.php','shared_assignment_table.php','shared_asset_assignment.php','all_data.php','asset_profiles_view.php']],
    'upload'=>['label'=>'Upload & import','routes'=>['upload.php','process_upload.php','bulk_import.php','import_batch.php','validate_batch.php']],
    'recycle'=>['label'=>'Recycle bin','routes'=>['recyclebin.php','scrap.php']],
    'all_data'=>['label'=>'All table data','routes'=>['all_table_data.php']],
    'transfers'=>['label'=>'Transfer center','routes'=>['transfer_center.php','transfer_history.php','internal_transfers.php','employee_returns.php']],
    'main_stock'=>['label'=>'Main Stock In (old + new, device-wise)','routes'=>[]],
    'returns'=>['label'=>'Old Stock In','routes'=>['return_stock_in.php','old_stock_in.php']],
    'journey'=>['label'=>'Product history','routes'=>['product_journey.php','employee_devices.php']],
    'asset_upgrades'=>['label'=>'Asset upgrades','routes'=>['asset_upgrades.php']],
    'stock_in'=>['label'=>'New Stock In & pending details','routes'=>['stock_in.php','pending_details.php','stock_in_details.php','print_stock_in.php','stock_in_qr.php']],
    'stock_out'=>['label'=>'Stock out','routes'=>['stock_out.php']],
    'purchases'=>['label'=>'Purchase history','routes'=>['purchase_history.php']],
    'product_req'=>['label'=>'Product requisition','routes'=>['product_requisition.php','edit_product_req.php','print_product_req.php','print_requisition.php']],
    'email_req'=>['label'=>'Email requisition','routes'=>['email_requisition.php','edit_email_req.php','print_email_req.php','email_requisition_progress.php']],
    'service_req'=>['label'=>'Service requisition','routes'=>['service_requisition.php','print_service_req.php']],
    'req_history'=>['label'=>'Requisition history','routes'=>['requisition_history.php']],
    'receiving'=>['label'=>'Due items & receiving','routes'=>['due_products.php','requisition_invoice_save.php']],
    'email'=>['label'=>'Email directory','routes'=>['email_info.php','email_handover.php']],
    'system'=>['label'=>'System information','routes'=>['system_info.php']],
    'clearance'=>['label'=>'IT clearance','routes'=>['resign.php']],
    'repairs'=>['label'=>'Repair & maintenance','routes'=>['repair_management.php']],
    'resigned'=>['label'=>'Resigned user history','routes'=>['user_history.php']],
    'employees'=>['label'=>'Manage employees','routes'=>['manage_employees.php']],
]; }

function inventory_permission_schema($pdo): void {
    $cols=$pdo->query('SHOW COLUMNS FROM users')->fetchAll(PDO::FETCH_COLUMN);
    if(!in_array('module_permissions',$cols,true))$pdo->exec('ALTER TABLE users ADD COLUMN module_permissions LONGTEXT NULL');
}
function inventory_validate_permissions($value): array {
    if(!is_array($value)||count($value)>count(inventory_modules()))throw new InvalidArgumentException('Select valid module access.');
    foreach($value as $key)if(!is_string($key)||!isset(inventory_modules()[$key]))throw new InvalidArgumentException('Unknown module access.');
    return array_values(array_unique($value));
}
function inventory_user_permissions($pdo): ?array {
    $value=null;
    if(empty($_SESSION['logged_in'])||empty($_SESSION['emp_id']))return null;
    try{$q=$pdo->prepare('SELECT module_permissions FROM users WHERE emp_id=?');$q->execute([$_SESSION['emp_id']]);$raw=$q->fetchColumn();}
    catch(PDOException $e){if(($e->errorInfo[1]??0)===1054)return null;throw $e;}
    if($raw===false)return $value=[];
    if($raw===null)return null;
    $value=json_decode($raw,true);
    return $value=is_array($value)?array_values(array_intersect($value,array_keys(inventory_modules()))):[];
}
function inventory_can_module($pdo,string $key): bool {
    if(is_super_admin())return true;
    $permissions=inventory_user_permissions($pdo);
    if($permissions===null)return !in_array($key,['email','system'])||is_company_admin();
    return in_array($key,$permissions,true);
}
function inventory_can_manage_module($pdo,string $key): bool {
    if(is_super_admin())return true;
    $permissions=inventory_user_permissions($pdo);
    return $permissions===null?is_company_admin():in_array($key,$permissions,true);
}
function inventory_route_modules(string $route): array {
    foreach(inventory_modules() as $key=>$module)if(in_array($route,$module['routes'],true))return [$key];
    $shared=[
        // Main Stock In combines New and Old Stock In, so either of those also opens it.
        'main_stock_in.php'=>['main_stock','stock_in','returns'],
        'main_stock_product.php'=>['main_stock','stock_in','returns'],
        'fetch_employee.php'=>['assets','employees','product_req','email_req','service_req','receiving','stock_in','transfers','returns'],
        'get_user_info.php'=>['assets','employees','email','system','product_req','email_req','service_req'],
        'get_stock_in_assets.php'=>['assets','stock_in'], 'get_stock_in_items.php'=>['assets','stock_in'],
        'get_category_spec_fields.php'=>['assets','stock_in','receiving'], 'get_category_models.php'=>['assets','stock_in','receiving'],
        'fetch_model_specs.php'=>['assets','stock_in','receiving'],'fetch_serial_numbers.php'=>['assets','stock_in','service_req'],
        'protected_document.php'=>['assets','stock_in','receiving','purchases','req_history','service_req','repairs','journey','returns','transfers'],
        'download_doc.php'=>['assets','stock_in','receiving','purchases','req_history'],
        'download.php'=>['assets','stock_in','purchases','email','system','journey','clearance','returns','transfers'],
        'download_csv.php'=>['assets','all_data','purchases','stock_in','stock_out'],
        'asset_history.php'=>['assets','returns','transfers','journey'],
        'all_activity.php'=>['all_data'], 'new_frontend.php'=>['assets'],
    ];return $shared[$route]??[];
}
function inventory_enforce_route($pdo): void {
    if(PHP_SAPI==='cli')return;
    if(session_status()===PHP_SESSION_NONE)session_start();
    $route=basename($_SERVER['SCRIPT_FILENAME']??'');
    $public=['index.php','login.php','super_admin_login.php','process_login.php','register.php','forget_password.php','contact.php'];
    if(in_array($route,$public,true))return;
    if(empty($_SESSION['logged_in'])){http_response_code(401);exit('Please sign in to access the inventory.');}
    if(is_super_admin())return;
    if($route==='company_admins_logs.php' && is_company_admin())return;
    $route=basename($_SERVER['SCRIPT_FILENAME']??'');
    if(in_array($route,['index.php','dashboard.php','login.php','super_admin_login.php','process_login.php','logout.php','register.php','forget_password.php','ajax_notifications.php','notification_history.php','contact.php','profile.php','password_reset.php'],true))return;
    $keys=inventory_route_modules($route);
    if($route==='fetch_employee.php' && is_company_admin())return;
    // Unregistered routes are never a permission bypass for legacy accounts.
    foreach($keys as $key)if(inventory_can_module($pdo,$key))return;
    http_response_code(403);
    if(($_SERVER['REQUEST_METHOD']??'GET')!=='GET'||str_contains($_SERVER['HTTP_ACCEPT']??'','application/json')){header('Content-Type: application/json');echo json_encode(['success'=>false,'status'=>'error','message'=>'You do not have access to this module. Contact your administrator.']);}
    else{echo '<!doctype html><html lang="en"><meta charset="utf-8"><title>Access restricted</title><body style="font:15px system-ui;background:#f4f6fa;color:#193b60;padding:10vh 8vw"><h1>Access restricted</h1><p>Your account does not have access to this module. Contact your administrator.</p><a href="dashboard.php">Return to Dashboard</a></body></html>';}
    exit;
}
