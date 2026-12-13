<?php
if(PHP_SAPI!=='cli')exit;
chdir(dirname(__DIR__));
session_set_save_handler(fn()=>true,fn()=>true,fn()=>'',fn()=>true,fn()=>true,fn()=>0);session_start();
require 'requisition_receiving_helper.php';require 'requisition_invoice_helper.php';
$_SESSION=['logged_in'=>true,'role'=>'super_admin','is_super_admin'=>true,'emp_id'=>'service-return-test','factory_name'=>'HO'];
ensure_requisition_receiving_schema($pdo);ensure_requisition_invoice_schema($pdo);ensure_service_requisition_schema($pdo);
function return_check($condition,$message){if(!$condition)throw new RuntimeException($message);}
function return_reject(callable $run,$message){try{$run();}catch(RuntimeException|InvalidArgumentException $error){return;}throw new RuntimeException($message);}
function return_inventory_snapshot(PDO $pdo):array{
    return [(int)$pdo->query('SELECT COUNT(*) FROM assets')->fetchColumn(),
        $pdo->query('SELECT COUNT(*),SUM(quantity) FROM stock_in')->fetch(PDO::FETCH_NUM),
        $pdo->query('SELECT SUM(current_stock) FROM stock_catalog')->fetchColumn(),
        $pdo->query('SELECT SUM(current_stock) FROM branch_stocks')->fetchColumn()];
}
$tables=$pdo->query("SELECT table_name FROM information_schema.tables WHERE table_schema=DATABASE() AND table_name IN ('service_requisitions','service_requisition_items','service_requisition_receipts')")->fetchAll(PDO::FETCH_COLUMN);
return_check($tables===['service_requisitions'],'Service storage still uses child tables');
$inventory=return_inventory_snapshot($pdo);
$pdo->beginTransaction();
try{
    $input=['company_code'=>'HO','req_date'=>date('Y-m-d'),'emp_status'=>'Old','requested_by'=>'Service tester','department'=>'IT','required_type'=>'Hardware','submission_token'=>bin2hex(random_bytes(32)),
        'items'=>[['item_name'=>'Scanner repair','quantity'=>2,'user_required_for'=>'Device user','purpose_reason'=>'Motherboard repair','request_status'=>'Replacement']]];
    $number=save_service_requisition($pdo,$input);$saved=get_service_requisition($pdo,$number);$itemId=(int)$saved['items'][0]['id'];
    $due=array_filter(get_all_due_requisition_items($pdo,['category'=>'service'],'HO'),fn($item)=>$item['requisition_id']===$number);
    return_check(count($due)===1&&array_values($due)[0]['due_qty']===2,'Service request missing from due ledger');
    $documents=[['payment_slip_path'=>'uploads/requisition_docs/test-gate-pass.pdf','payment_slip_original_name'=>'Signed gate pass','payment_slip_mime'=>'application/pdf','payment_slip_size'=>100,'payment_slip_ext'=>'pdf']];
    $token=bin2hex(random_bytes(32));
    $first=receive_service_product($pdo,$number,$itemId,1,$token,fn()=>$documents);
    $retry=receive_service_product($pdo,$number,$itemId,1,$token,fn()=>throw new RuntimeException('Retry uploaded another gate pass'));
    return_check($first['id']===$retry['id']&&$retry['duplicate'],'Retry created duplicate receiving');
    return_reject(fn()=>receive_service_product($pdo,$number,$itemId,2,bin2hex(random_bytes(32)),fn()=>$documents),'Over-receiving accepted');
    return_reject(fn()=>receive_service_product($pdo,$number,$itemId,1,bin2hex(random_bytes(32)),fn()=>[]),'Missing gate pass accepted');
    $partial=get_service_requisition($pdo,$number);
    $stored=$pdo->prepare('SELECT items_json,receipts_json FROM service_requisitions WHERE requisition_id=?');$stored->execute([$number]);$payload=$stored->fetch(PDO::FETCH_ASSOC);
    return_check(count(json_decode($payload['items_json'],true))===1&&count(json_decode($payload['receipts_json'],true))===1,'Product or gate pass is not stored in the single requisition row');
    return_check((int)$partial['items'][0]['received_qty']===1&&count($partial['receipts'])===1,'Partial receipt balance incorrect');
    receive_service_product($pdo,$number,$itemId,null,bin2hex(random_bytes(32)),fn()=>$documents);
    $due=array_filter(get_all_due_requisition_items($pdo,['category'=>'service'],'HO'),fn($item)=>$item['requisition_id']===$number);
    return_check(!$due,'Fully received service item still due');
    $history=array_values(array_filter(service_requisition_history($pdo,'HO'),fn($row)=>$row['requisition_id']===$number))[0];
    return_check($history['receiving_status']==='Service received'&&$history['sum_received']===2,'History status did not update');
    $saved=get_service_requisition($pdo,$number);$edit=$input;$edit['requisition_id']=$number;$edit['version']=$saved['version'];$edit['items']=$saved['items'];$edit['items'][0]['purpose_reason']='Repair completed';
    save_service_requisition($pdo,$edit);
    return_check(count(get_service_requisition($pdo,$number)['receipts'])===2,'Editing removed gate pass history');
    $edit['version']++;$edit['items'][0]['quantity']=1;
    return_reject(fn()=>save_service_requisition($pdo,$edit),'Received quantity could be edited away');
    $_GET=['req_id'=>$number]; ob_start();include 'print_service_req.php';$html=ob_get_clean();
    return_check(strpos($html,'View Gate Pass')!==false&&strpos($html,'test-gate-pass.pdf')!==false,'Gate pass cannot be opened from requisition view');
    $_SESSION=['logged_in'=>true,'role'=>'admin','factory_name'=>'NO_ACCESS','emp_id'=>'service-other-company'];
    return_reject(fn()=>receive_service_product($pdo,$number,$itemId,1,bin2hex(random_bytes(32)),fn()=>$documents),'Cross-company receiving accepted');
    return_check(return_inventory_snapshot($pdo)===$inventory,'Service return changed asset or procurement stock balances');
    $pdo->rollBack();echo "PASS: service due ledger, gate pass required, partial and complete receiving, retry protection, edit retention, history and company access. Stock balances unchanged. Fixtures rolled back.\n";
}catch(Throwable $error){if($pdo->inTransaction())$pdo->rollBack();fwrite(STDERR,$error->getMessage()."\n".$error->getTraceAsString());exit(1);}
