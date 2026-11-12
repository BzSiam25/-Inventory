<?php
if (PHP_SAPI !== 'cli') exit;
chdir(dirname(__DIR__));
session_set_save_handler(fn()=>true, fn()=>true, fn()=>'', fn()=>true, fn()=>true, fn()=>0);
session_start();
require 'config.php';
require 'service_requisition_helper.php';
$_SESSION = ['logged_in'=>true,'is_super_admin'=>true,'role'=>'super_admin','emp_id'=>'service-test','factory_name'=>'HO'];
ensure_service_requisition_schema($pdo);
require_once 'requisition_receiving_helper.php';
require_once 'requisition_invoice_helper.php';
require_once 'email_progress_helper.php';
ensure_requisition_receiving_schema($pdo);
ensure_requisition_invoice_schema($pdo);
ensure_email_progress_schema($pdo);
function service_check($condition, $message) { if (!$condition) throw new RuntimeException($message); }
function service_reject(callable $run, $message) {
    try { $run(); } catch (RuntimeException | InvalidArgumentException $error) { return; }
    throw new RuntimeException($message);
}
$stockCount = (int) $pdo->query('SELECT COUNT(*) FROM stock_in')->fetchColumn();
$pdo->beginTransaction();
try {
    $input = [
        'company_code'=>'HO','req_date'=>date('Y-m-d'),'emp_join_date'=>'','emp_status'=>'Old',
        'requested_by'=>'Service Test','emp_id'=>'service-test','designation'=>'Officer','department'=>'IT','section'=>'IT',
        'required_type'=>'Hardware','other_type'=>'','submission_token'=>bin2hex(random_bytes(32)),
        'items'=>[['asset_id'=>0,'item_name'=>'Canon Lide 120 Motherboard Replacement','quantity'=>1,
            'user_required_for'=>'Test User — Sr. DGM','beneficiary_emp_id'=>'service-beneficiary',
            'purpose_reason'=>'Old motherboard damaged','request_status'=>'Replacement','beneficiary_designation'=>'Sr. DGM','beneficiary_department'=>'PRO','beneficiary_section'=>'Administration']]
    ];
    $number = save_service_requisition($pdo, $input);
    service_check((bool) preg_match('/^HO-Service-'.date('Y').'-[0-9]{2,}$/', $number), 'Number format incorrect');
    service_check(save_service_requisition($pdo, $input) === $number, 'Repeated submission created another request');
    $saved = get_service_requisition($pdo, $number);
    service_check(count($saved['items']) === 1 && $saved['items'][0]['purpose_reason'] === 'Old motherboard damaged', 'Document fields missing');
    service_check($saved['items'][0]['beneficiary_designation']==='Sr. DGM' && $saved['items'][0]['beneficiary_department']==='PRO' && $saved['items'][0]['beneficiary_section']==='Administration','Device user information was not saved');
    $history = service_requisition_history($pdo, 'HO', 'service-beneficiary');
    service_check(in_array($number, array_column($history, 'requisition_id'), true), 'History beneficiary filter omitted service request');
    $edit = array_merge($input, ['requisition_id'=>$number,'version'=>$saved['version']]);
    $edit['items'][0]['purpose_reason'] = 'Repair motherboard';
    save_service_requisition($pdo, $edit);
    service_reject(fn()=>save_service_requisition($pdo, $edit), 'Stale edit overwrote new version');
    $bad = $input; $bad['submission_token'] = bin2hex(random_bytes(32)); $bad['items'][0]['quantity'] = -1;
    service_reject(fn()=>save_service_requisition($pdo, $bad), 'Invalid quantity accepted');
    $bad['items'][0]['quantity'] = 1; $bad['items'][0]['purpose_reason'] = '';
    service_reject(fn()=>save_service_requisition($pdo, $bad), 'Missing reason accepted');
    $asset = $pdo->query("SELECT id,company_code FROM assets WHERE company_code='HO' AND COALESCE(delete_flag,0)=0 AND COALESCE(scrap_flag,0)=0 LIMIT 1")->fetch(PDO::FETCH_ASSOC);
    if ($asset) {
        $linked = $input; $linked['submission_token'] = bin2hex(random_bytes(32)); $linked['items'][0]['asset_id'] = $asset['id'];
        $linkedNumber = save_service_requisition($pdo, $linked);
        $linkedRow = get_service_requisition($pdo, $linkedNumber);
        service_check((int) $linkedRow['items'][0]['asset_id'] === (int) $asset['id'], 'Asset link missing');
        $linked['submission_token'] = bin2hex(random_bytes(32)); $linked['items'][] = $linked['items'][0];
        service_reject(fn()=>save_service_requisition($pdo, $linked), 'Duplicate asset accepted');
    }
    $_SERVER['REQUEST_METHOD']='GET'; $_SERVER['PHP_SELF']='requisition_history.php'; $_SERVER['HTTP_HOST']='localhost';
    $_GET=['category'=>getenv('SERVICE_HISTORY_CATEGORY')?:'all'];
    $historyHtml = (static function ($pdo) { ob_start(); include 'requisition_history.php'; return ob_get_clean(); })($pdo);
    service_check($pdo->inTransaction(), 'History rendering committed the test transaction');
    service_check(strpos($historyHtml,$number)!==false && strpos($historyHtml,'Repair motherboard')!==false, 'Service request missing from rendered history');
    service_check(strpos($historyHtml,'All Requisitions')!==false, 'Combined history tab missing');
    if(getenv('SERVICE_HISTORY_FIXTURE'))file_put_contents(getenv('SERVICE_HISTORY_FIXTURE'),$historyHtml);
    if (getenv('SERVICE_PRINT_FIXTURE')) {
        $_GET = ['req_id'=>$number];
        ob_start(); include 'print_service_req.php'; $printHtml = ob_get_clean();
        service_check(stripos($printHtml, 'Service Requisition Form') !== false && strpos($printHtml, 'Repair motherboard') !== false && strpos($printHtml,'Department — PRO') !== false, 'Print data missing');
        file_put_contents(getenv('SERVICE_PRINT_FIXTURE'), $printHtml);
    }
    $_SESSION = ['logged_in'=>true,'role'=>'moderator','emp_id'=>'someone-else','factory_name'=>'HO'];
    service_reject(fn()=>save_service_requisition($pdo, array_merge($edit,['version'=>2])), 'Unauthorized edit accepted');
    $_SESSION = ['logged_in'=>true,'role'=>'moderator','emp_id'=>'service-test','factory_name'=>'NO_ACCESS'];
    service_reject(fn()=>get_service_requisition($pdo, $number), 'Cross-company request accessible');
    service_check((int)$pdo->query('SELECT COUNT(*) FROM stock_in')->fetchColumn() === $stockCount, 'Service request changed procurement stock');
    $pdo->rollBack();
    echo "PASS: service fields, yearly numbering, duplicate submission, edit version, asset linking, history, validation and access control. All test records rolled back.\n";
} catch (Throwable $error) {
    if ($pdo->inTransaction()) $pdo->rollBack();
    fwrite(STDERR, $error->getMessage()."\n".$error->getTraceAsString()); exit(1);
}
