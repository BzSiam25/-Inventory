<?php
require __DIR__.'/../module_access.php';
$mode=$argv[1]??'limited';
$_SESSION=['logged_in'=>true,'emp_id'=>'fixture','role'=>$mode==='legacy-admin'?'admin':'moderator'];
function is_super_admin(){return ($GLOBALS['mode']??'')==='super';}
function is_company_admin(){return ($_SESSION['role']??'')==='admin';}
class AccessFixtureStatement {function execute($a){} function fetchColumn(){global $mode;return match($mode){'limited'=>'["assets","stock_in"]','empty'=>'[]','invalid'=>'bad json','removed'=>false,default=>null};}}
class AccessFixtureDB {function prepare($sql){return new AccessFixtureStatement;}}
$pdo=new AccessFixtureDB;
function checkAccess($ok,$message){if(!$ok)throw new Exception($message);}
if($mode==='limited'){checkAccess(inventory_can_manage_module($pdo,'stock_in'),'Explicit moderator permission not effective');checkAccess(!inventory_can_manage_module($pdo,'receiving'),'Moderator receiving permission widened');checkAccess(inventory_can_module($pdo,'assets'),'Allowed module denied');checkAccess(!inventory_can_module($pdo,'email'),'Unselected email allowed');checkAccess(!inventory_can_module($pdo,'receiving'),'Unselected receive allowed');}
if(in_array($mode,['empty','invalid','removed']))checkAccess(!inventory_can_module($pdo,'assets'),'Empty or corrupt permission policy allowed module');
if($mode==='legacy-admin')checkAccess(inventory_can_module($pdo,'email'),'Existing administrator changed');
if($mode==='super')checkAccess(inventory_can_module($pdo,'email'),'Super Admin restricted');
foreach(inventory_modules() as $key=>$module)foreach($module['routes'] as $route)checkAccess(in_array($key,inventory_route_modules($route)),'Route is not protected: '.$route);
checkAccess(inventory_validate_permissions(['assets','assets'])===['assets'],'Duplicate permission handling failed');
checkAccess(inventory_decode_permissions('["assets","journey","stock_in"]') === ['assets','journey','stock_in','employee_devices','asset_drafts','company_stock_report','main_stock'], 'Legacy access changed');
checkAccess(inventory_decode_permissions(inventory_encode_permissions(['stock_in','employee_devices'])) === ['stock_in','employee_devices'], 'New selections inherited unrelated permissions');
checkAccess(inventory_route_modules('employee_devices.php') === ['employee_devices'], 'Employee Devices is not independently protected');
checkAccess(inventory_route_modules('company_stock_report.php') === ['company_stock_report'], 'Company Stock Report is not independently protected');
checkAccess(inventory_route_modules('main_stock_in.php') === ['main_stock'], 'Main Stock In is not independently protected');
checkAccess(inventory_role_modules('[]', 'admin') === ['employees'], 'Company Admin lost Manage Employees');
checkAccess(inventory_role_modules('[]', 'moderator') === [], 'Moderator inherited administration access');
try{inventory_validate_permissions(['super_admin']);throw new Exception('Invalid permission accepted');}catch(InvalidArgumentException $e){}
echo 'PASS '.$mode.PHP_EOL;
