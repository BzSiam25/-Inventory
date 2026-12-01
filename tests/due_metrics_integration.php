<?php
if(PHP_SAPI!=='cli')exit;
chdir(dirname(__DIR__));session_set_save_handler(fn()=>true,fn()=>true,fn()=>'',fn()=>true,fn()=>true,fn()=>0);session_start();
require 'requisition_receiving_helper.php';require 'requisition_invoice_helper.php';
$_SESSION=['logged_in'=>true,'role'=>'super_admin','is_super_admin'=>true,'emp_id'=>'due-metrics-test','factory_name'=>'HO'];
ensure_requisition_receiving_schema($pdo);ensure_requisition_invoice_schema($pdo);ensure_service_requisition_schema($pdo);
function due_assert($value,$message){if(!$value)throw new RuntimeException($message);}
$base=get_system_due_metrics($pdo,'HO');$pdo->beginTransaction();
try{
 $req='DUE-METRICS-'.bin2hex(random_bytes(5));$pdo->prepare("INSERT INTO product_requisition(requisition_id,company_name,requested_by) VALUES (?,'HO','Metric fixture')")->execute([$req]);
 $insert=$pdo->prepare("INSERT INTO requisition_items(requisition_id,item_name,requested_qty,received_qty,receiving_status,company_name) VALUES (?,?,?,?,?,'HO')");
 $insert->execute([$req,$req.' Partial',5,3,'Completed']);$partial=(int)$pdo->lastInsertId();$insert->execute([$req,$req.' Complete',2,2,'Pending']);
 $metrics=get_system_due_metrics($pdo,'HO');due_assert($metrics['total_requested_qty']===$base['total_requested_qty']+7,'Requested sum is wrong');due_assert($metrics['total_received_qty']===$base['total_received_qty']+5,'Received sum is wrong');due_assert($metrics['total_due_qty']===$base['total_due_qty']+2,'Summary trusts stale stored due');due_assert($metrics['total_due_items']===$base['total_due_items']+1,'Summary counts stale completed line');
 $due=get_all_due_requisition_items($pdo,['q'=>$req],'HO');due_assert(count($due)===1&&$due[0]['due_qty']===2&&$due[0]['received_qty']===3,'Ledger differs from derived totals');
 $pdo->prepare('UPDATE requisition_items SET received_qty=4 WHERE id=?')->execute([$partial]);$metrics=get_system_due_metrics($pdo,'HO');due_assert($metrics['total_due_qty']===$base['total_due_qty']+1,'New receipt is not reflected on next read');
 $other=array_values(array_diff(array_keys(get_factory_names()),['HO']))[0]??null;
 if($other){$otherBase=get_system_due_metrics($pdo,$other);$otherReq=$req.'-OTHER';$pdo->prepare('INSERT INTO product_requisition(requisition_id,company_name) VALUES (?,?)')->execute([$otherReq,$other]);$pdo->prepare('INSERT INTO requisition_items(requisition_id,item_name,requested_qty,received_qty,company_name) VALUES (?,?,3,0,?)')->execute([$otherReq,'Other company fixture',$other]);due_assert(get_system_due_metrics($pdo,'HO')['total_due_qty']===$base['total_due_qty']+1,'Other company leaked into HO metrics');due_assert(get_system_due_metrics($pdo,$other)['total_due_qty']===$otherBase['total_due_qty']+3,'Selected company metrics are wrong');}
 $_SERVER['REQUEST_METHOD']='GET';$_SERVER['PHP_SELF']='due_products.php';$_SERVER['HTTP_HOST']='localhost';$_GET=['action'=>'live','q'=>$req,'company'=>'HO'];
 ob_start();include 'due_products.php';$html=ob_get_clean();due_assert($pdo->inTransaction(),'Live snapshot committed fixture data');due_assert(strpos($html,$req.' Partial')!==false&&strpos($html,$req.' Complete')===false,'Live page shows wrong due rows');
 $q=$pdo->prepare('SELECT received_qty,receiving_status FROM requisition_items WHERE id=?');$q->execute([$partial]);$row=$q->fetch(PDO::FETCH_ASSOC);due_assert((int)$row['received_qty']===4&&$row['receiving_status']==='Completed','Read-only refresh mutated stored data');
 due_assert(strpos($html,'dueLiveStatus')!==false,'Live status missing');$pdo->rollBack();echo "PASS: derived totals ignore stale caches, completed rows excluded, fresh receipt counts, read-only snapshot, company filter and ledger consistency. Fixtures rolled back.\n";
}catch(Throwable $e){if(ob_get_level())ob_end_clean();if($pdo->inTransaction())$pdo->rollBack();fwrite(STDERR,$e->getMessage()."\n");exit(1);}
