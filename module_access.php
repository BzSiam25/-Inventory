<?php
require_once __DIR__ . '/login_required.php';

function inventory_modules(): array { return [
    'assets'=>['label'=>'Asset management','routes'=>['item.php','view_details.php','view_details_category_rows.php','server.php','laptop.php','rf_laptop.php','desktop_pc.php','printer.php','scanner.php','router_and_ap.php','switch.php','photocopier.php','dvr_nvr.php','cctv.php','projector.php','pabx.php','attendance_device.php','accessories_and_others.php','category_template.php','list.php','shared_assets.php','shared_assignment_table.php','shared_asset_assignment.php','all_data.php','asset_profiles_view.php','asset_serial_columns.php']],
    'asset_drafts'=>['label'=>'My Asset Drafts & field requests','routes'=>['asset_draft_columns.php']],
    'upload'=>['label'=>'Upload & import','routes'=>['upload.php','process_upload.php','bulk_import.php','import_batch.php','validate_batch.php']],
    'recycle'=>['label'=>'Recycle bin','routes'=>['recyclebin.php','scrap.php']],
    'all_data'=>['label'=>'All table data','routes'=>['all_table_data.php']],
    'transfers'=>['label'=>'Transfer center','routes'=>['transfer_center.php','transfer_history.php','internal_transfers.php','employee_returns.php']],
    'main_stock'=>['label'=>'View Main Stock In','routes'=>['main_stock_in.php','main_stock_product.php']],
    'returns'=>['label'=>'Old Stock In','routes'=>['return_stock_in.php','old_stock_in.php']],
    'journey'=>['label'=>'Product History','routes'=>['product_journey.php','warranty_tracker.php']],
    'employee_devices'=>['label'=>'Employee Devices','routes'=>['employee_devices.php']],
    'company_stock_report'=>['label'=>'Inventory Analytics & Report Center','routes'=>['inventory_analytics.php','universal_report.php']],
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

function inventory_module_groups(): array {
    return [
        'Inventory Data'=>['assets','asset_drafts','upload','recycle','all_data'],
        'Transfer Center'=>['transfers'],
        'Product Tracking'=>['journey','employee_devices','asset_upgrades','main_stock','stock_in','returns','stock_out','company_stock_report','purchases'],
        'Requisition'=>['product_req','email_req','service_req','req_history','receiving'],
        'IT Operations'=>['email','system','clearance','repairs','resigned'],
        'Administration'=>['employees'],
    ];
}

function inventory_validate_permissions($value): array {
    $catalog=inventory_modules();
    if(!is_array($value)||count($value)>count($catalog))throw new InvalidArgumentException('Select valid module access.');
    foreach($value as $key)if(!is_string($key)||!isset($catalog[$key]))throw new InvalidArgumentException('Unknown module access.');
    return array_values(array_unique($value));
}

function inventory_decode_permissions(?string $raw): ?array {
    if ($raw === null) return null;
    $decoded = json_decode($raw, true);
    if (!is_array($decoded)) return [];
    $legacy = array_is_list($decoded) && str_starts_with(ltrim($raw), '[');
    $keys = $legacy ? $decoded : (($decoded['version'] ?? null) === 2 ? ($decoded['modules'] ?? null) : null);
    if (!is_array($keys) || !array_is_list($keys)) return [];
    $catalog = inventory_modules();
    $permissions = array_values(array_unique(array_filter($keys, static fn($key) => is_string($key) && isset($catalog[$key]))));
    if ($legacy) {
        // Preserve the previous route access until an administrator saves a new selection.
        if (in_array('journey', $permissions, true)) $permissions[] = 'employee_devices';
        if (in_array('assets', $permissions, true)) $permissions[] = 'asset_drafts';
        if (array_intersect(['main_stock','stock_in','stock_out'], $permissions)) $permissions[] = 'company_stock_report';
        if (array_intersect(['stock_in','returns'], $permissions)) $permissions[] = 'main_stock';
    }
    return array_values(array_unique($permissions));
}

function inventory_encode_permissions(array $permissions): string {
    return json_encode(['version'=>2,'modules'=>array_values(array_unique($permissions))], JSON_THROW_ON_ERROR);
}

function inventory_role_modules(?string $raw, string $role): array {
    $modules = inventory_decode_permissions($raw);
    if ($modules === null) {
        $modules = array_keys(inventory_modules());
        if ($role !== 'admin') $modules = array_diff($modules, ['email','system']);
    }
    if ($role === 'admin') $modules[] = 'employees';
    return array_values(array_unique($modules));
}

function inventory_user_permissions($pdo): ?array {
    if(empty($_SESSION['logged_in'])||empty($_SESSION['emp_id']))return [];
    $q=$pdo->prepare('SELECT module_permissions FROM admin WHERE super_identity=0 AND emp_id=?');$q->execute([$_SESSION['emp_id']]);$raw=$q->fetchColumn();
    return $raw===false ? [] : inventory_decode_permissions($raw);
}
function inventory_can_module($pdo,string $key): bool {
    if(is_super_admin())return true;
    if(!isset(inventory_modules()[$key]))return false;
    if($key==='employees' && is_company_admin())return true;
    $permissions=inventory_user_permissions($pdo);
    if($permissions===null)return !in_array($key,['email','system'])||is_company_admin();
    return in_array($key,$permissions,true);
}
function inventory_can_manage_module($pdo,string $key): bool {
    if(is_super_admin())return true;
    if(!isset(inventory_modules()[$key]))return false;
    if($key==='employees' && is_company_admin())return true;
    $permissions=inventory_user_permissions($pdo);
    return $permissions===null?is_company_admin():in_array($key,$permissions,true);
}
function inventory_route_modules(string $route): array {
    foreach(inventory_modules() as $key=>$module)if(in_array($route,$module['routes'],true))return [$key];
    $shared=[
        'fetch_employee.php'=>['assets','employees','employee_devices','product_req','email_req','service_req','receiving','stock_in','transfers','returns'],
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
    if (empty($_SESSION['logged_in'])) inventory_login_required();
    if(is_super_admin())return;
    if($route==='company_admins_logs.php' && is_company_admin())return;
    if ($route === 'inventory_operation_approvals.php' && (is_company_admin() || inventory_can_module($pdo, 'transfers')
        || inventory_can_module($pdo, 'asset_upgrades') || inventory_can_module($pdo, 'returns'))) return;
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
