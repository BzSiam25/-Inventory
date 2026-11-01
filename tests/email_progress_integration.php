<?php
if(PHP_SAPI!=='cli')exit;
session_set_save_handler(fn()=>true,fn()=>true,fn()=>'',fn()=>true,fn()=>true,fn()=>0);session_start();
require __DIR__.'/../config.php';require __DIR__.'/../email_progress_helper.php';require __DIR__.'/../email_requisition_items_helper.php';
$_SESSION=['logged_in'=>true,'role'=>'super_admin','is_super_admin'=>true,'emp_id'=>'0'];ensure_email_progress_schema($pdo);
function ep_check($ok,$message){if(!$ok)throw new RuntimeException($message);}
function ep_reject($call,$message){$rejected=false;try{$call();}catch(RuntimeException|InvalidArgumentException $e){$rejected=true;}ep_check($rejected,$message);}
$pdo->beginTransaction();try{
 $token='EP-'.bin2hex(random_bytes(5));$req=$token.'-REQ';$other=array_values(array_diff(array_keys(get_factory_names()),['HO']))[0];$ids=[];
 foreach(['HO','HO',$other] as $i=>$company){$id=(string)random_int(70000000,79999999);$pdo->prepare('INSERT INTO employee_info(emp_id,name,company,designation,department,section) VALUES (?,?,?, ?,?,?)')->execute([$id,$token.' Person '.$i,$company,'Officer','IT','Support']);$ids[]=$id;}
 $pdo->prepare("INSERT INTO email_requisition(requisition_id,company_name,requested_by,beneficiary_emp_id,beneficiary_name) VALUES (?,'HO',?,?,?)")->execute([$req,'Test requester',$ids[0],'Test beneficiary']);
 foreach([0,1] as $i)$pdo->prepare('INSERT INTO email_requisition_beneficiaries(requisition_id,beneficiary_emp_id,beneficiary_name) VALUES (?,?,?)')->execute([$req,$ids[$i],$token.' Beneficiary '.$i]);
 save_email_request_items($pdo,$req,normalize_email_request_items(['suggested_email'=>[$token.'.one',$token.'.two'],'justification'=>['Work','Work']]));
 $s=get_email_progress_snapshot($pdo,$req);ep_check($s['summary']['status']==='Waiting'&&count($s['items'])===2,'Legacy/new items not Pending');$item_id=(int)$s['items'][0]['id'];$second=(int)$s['items'][1]['id'];
 $accounts=[];foreach([['HO',$ids[0]],['HO',$ids[1]],[$other,$ids[0]]] as $i=>$account){$pdo->prepare('INSERT INTO email_info(company,email,emp_id,name,password) VALUES (?,?,?,?,?)')->execute([$account[0],$token.$i.'@example.invalid',$account[1],'Test account','PRIVATE-SENTINEL']);$accounts[]=(int)$pdo->lastInsertId();}
 $version=function($id)use($pdo){$q=$pdo->prepare('SELECT * FROM email_requisition_items WHERE id=?');$q->execute([$id]);return email_progress_version($q->fetch(PDO::FETCH_ASSOC));};
 $run=function($id,$status,$extra=[])use($pdo,$req,$version,$ids){update_email_progress($pdo,$req,$id,array_merge(['version'=>$version($id),'status'=>$status,'owner_emp_id'=>$ids[0],'beneficiary_emp_id'=>$ids[0],'note'=>'Work update'],$extra));};
 ep_reject(fn()=>$run($item_id,'created'),'Skipped transition accepted');
 $old=$version($item_id);$run($item_id,'in_progress');ep_reject(fn()=>$run($item_id,'in_progress',['version'=>$old]),'Stale version accepted');
 ep_reject(fn()=>$run($item_id,'created',['email_info_id'=>$accounts[2],'account_created_on'=>date('Y-m-d')]),'Wrong-company account accepted');
 ep_reject(fn()=>$run($item_id,'created',['email_info_id'=>$accounts[1],'account_created_on'=>date('Y-m-d')]),'Wrong-employee account accepted');
 $run($item_id,'created',['email_info_id'=>$accounts[0],'account_created_on'=>date('Y-m-d')]);
 $run($item_id,'handed_over',['email_info_id'=>$accounts[0],'account_created_on'=>date('Y-m-d'),'handed_over_on'=>date('Y-m-d')]);
 $s=get_email_progress_snapshot($pdo,$req);ep_check($s['summary']['status']==='Partially Completed'&&$s['summary']['completed']===1,'Partial progress incorrect');ep_check(count($s['history'])===3,'Audit events missing');ep_check(strpos(json_encode($s),'PRIVATE-SENTINEL')===false,'Account password leaked');
 ep_reject(fn()=>save_email_request_items($pdo,$req,[['id'=>$item_id,'suggested_email'=>'changed','group_access'=>'','justification'=>'Work']]),'Created request renamed');
 ep_reject(fn()=>save_email_request_items($pdo,$req,[['id'=>$second,'suggested_email'=>$token.'.two','group_access'=>'','justification'=>'Work']]),'Fulfilled row removed');
 $run($second,'in_progress');ep_reject(fn()=>$run($second,'created',['email_info_id'=>$accounts[0],'account_created_on'=>date('Y-m-d')]),'Duplicate account link accepted');
 ep_reject(fn()=>$run($second,'blocked',['note'=>'']),'Blocked without reason accepted');$run($second,'cancelled',['note'=>'No longer needed']);
 $s=get_email_progress_snapshot($pdo,$req);ep_check($s['summary']['status']==='Completed'&&$s['summary']['counts']['cancelled']===1,'Cancelled/complete aggregate incorrect');
 $_SESSION=['logged_in'=>true,'factory_name'=>'HO','emp_id'=>$ids[0]];ep_reject(fn()=>$run($second,'pending'),'Non-admin update accepted');
 $_SESSION=['logged_in'=>true,'factory_name'=>$other,'role'=>'admin','emp_id'=>$ids[2]];ep_reject(fn()=>$run($second,'pending'),'Cross-company update accepted');
 $pdo->rollBack();echo "PASS: progress states, partial completion, account links, audit, stale/role/company protection, fulfilled edit guards and password exclusion. Fixtures rolled back.\n";
}catch(Throwable $e){if($pdo->inTransaction())$pdo->rollBack();fwrite(STDERR,$e->getMessage()."\n".$e->getTraceAsString());exit(1);}
