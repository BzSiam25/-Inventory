<?php
if (PHP_SAPI !== 'cli') exit;
session_set_save_handler(fn()=>true,fn()=>true,fn()=>'',fn()=>true,fn()=>true,fn()=>0);session_start();
require __DIR__.'/../config.php';
require __DIR__.'/../email_directory_sync.php';
$_SESSION=['logged_in'=>true,'role'=>'super_admin','is_super_admin'=>true,'emp_id'=>'0'];
ensure_email_progress_schema($pdo);
function sync_check($ok,$message){if(!$ok)throw new RuntimeException($message);}
$pdo->beginTransaction();
try {
    $prefix='SYNC-'.bin2hex(random_bytes(6));
    foreach (['98765432','98765431'] as $employeeId) {
        $pdo->prepare("INSERT INTO employee_info(emp_id,name,company) VALUES (?,?,'HO')")->execute([$employeeId,$prefix]);
    }
    $req=$prefix.'-REQ';
    $pdo->prepare("INSERT INTO email_requisition(requisition_id,company_name,requested_by,beneficiary_emp_id,beneficiary_name) VALUES (?,'HO','Test','98765432','Test Person')")->execute([$req]);
    $add=function($suffix,$state='pending')use($pdo,$req,$prefix){
        $parent=email_storage_parent($pdo,$req);$items=email_storage_items($pdo,$req);$id=1000000000000+(int)$parent['id']*1000000+(int)$parent['next_item_id'];
        $items[]=['id'=>$id,'requisition_id'=>$req,'suggested_email'=>$prefix.$suffix,'group_access'=>'','justification'=>'Work','fulfillment_details'=>json_encode(['status'=>$state])];
        $pdo->prepare('UPDATE email_requisition SET items_json=?,next_item_id=next_item_id+1 WHERE requisition_id=?')->execute([json_encode($items),$req]);return $id;
    };
    $account=function($suffix,$emp='98765432',$company='HO')use($pdo,$prefix){$pdo->prepare('INSERT INTO email_info(company,email,emp_id,name,password) VALUES (?,?,?,\'Test\',\'PRIVATE-SENTINEL\')')->execute([$company,strtolower($prefix.$suffix).'@purbanigroup.com',$emp]);return (int)$pdo->lastInsertId();};
    $read=function($id)use($pdo,$req){return json_decode(email_storage_find_item($pdo,$id,$req)['fulfillment_details'],true);};
    $one=$add('.one');$aid=$account('.one');
    $wrong=$add('.wrong');$account('.wrong','98765431');
    $amb=$add('.amb');$otherAmb=$add('.amb');$ambAccount=$account('.amb');
    $dup=$add('.dup');$account('.dup');$account('.dup');
    $cancel=$add('.cancel','cancelled');$account('.cancel');
    $blocked=$add('.blocked','blocked');$account('.blocked');
    $cross=$add('.cross');$other=array_values(array_diff(array_keys(get_factory_names()),['HO']))[0];$account('.cross','98765432',$other);
    sync_email_directory_progress($pdo,'HO');
    $d=$read($one);sync_check($d['status']==='created'&&$d['email_info_id']===$aid,'Unique match not created');
    sync_check(!isset($d['handed_over_on'])&&!isset($d['account_created_on']),'Invented dates/handover');
    foreach([$wrong,$amb,$dup,$cross] as $id)sync_check($read($id)['status']==='pending','Unsafe match changed');
    sync_check($read($cancel)['status']==='cancelled'&&$read($blocked)['status']==='blocked','Terminal/blocked status changed');
    $q=$pdo->prepare("SELECT COUNT(*) FROM user_logs WHERE action_type='Email Progress' AND JSON_UNQUOTE(JSON_EXTRACT(description,'$.requisition_id'))=?");$q->execute([$req]);$before=(int)$q->fetchColumn();
    sync_email_directory_progress($pdo,'HO');$q->execute([$req]);sync_check((int)$q->fetchColumn()===$before,'Repeated audit event');
    $snap=get_email_progress_snapshot($pdo,$req);sync_check(strpos(json_encode($snap),'PRIVATE-SENTINEL')===false,'Password leaked');
    $pending=pending_email_directory_requests($pdo);
    sync_check(count(array_filter($pending,fn($r)=>$r['item_id']===$amb&&$r['emp_id']==='98765432'))===1,'Pending request autofill missing');
    $rejected=false;try{link_email_directory_request($pdo,$amb,$ambAccount,'98765431');}catch(RuntimeException $e){$rejected=true;}
    sync_check($rejected,'Wrong selected beneficiary accepted');
    link_email_directory_request($pdo,$amb,$ambAccount,'98765432');
    sync_check($read($amb)['status']==='created'&&$read($otherAmb)['status']==='pending','Explicit request selection did not isolate requested row');
    $rejected=false;try{link_email_directory_request($pdo,$otherAmb,$ambAccount,'98765432');}catch(RuntimeException $e){$rejected=true;}
    sync_check($rejected,'Duplicate explicit account link accepted');
    $links=email_directory_handover_links($pdo);sync_check(isset($links[$aid]),'Created account has no handover action');
    $rejected=false;try{record_email_directory_handover($pdo,$aid,$one,date('Y-m-d',strtotime('+1 day')),'');}catch(InvalidArgumentException $e){$rejected=true;}
    sync_check($rejected,'Future handover accepted');
    $rejected=false;try{record_email_directory_handover($pdo,$ambAccount,$one,date('Y-m-d'),'');}catch(RuntimeException $e){$rejected=true;}
    sync_check($rejected,'Wrong account handover accepted');
    record_email_directory_handover($pdo,$aid,$one,date('Y-m-d'),'Access given to beneficiary');
    $handed=$read($one);sync_check($handed['status']==='handed_over'&&$handed['handed_over_on']===date('Y-m-d')&&!isset($handed['account_created_on']),'Handover date/status incorrect');
    $rejected=false;try{record_email_directory_handover($pdo,$aid,$one,date('Y-m-d'),'Repeat');}catch(RuntimeException $e){$rejected=true;}
    sync_check($rejected,'Repeated handover accepted');
    $_SESSION=['logged_in'=>true,'role'=>'moderator','factory_name'=>'HO'];sync_check(sync_email_directory_progress($pdo,'HO')===0,'Moderator sync allowed');
    $_SESSION=['logged_in'=>true,'role'=>'admin','factory_name'=>$other];sync_check(sync_email_directory_progress($pdo,'HO')===0,'Cross-company sync allowed');
    $pdo->rollBack();echo "PASS: unique match, employee/company scope, ambiguity, cancellation, blocked status, idempotence, audit and password exclusion. Fixtures rolled back.\n";
}catch(Throwable $e){if($pdo->inTransaction())$pdo->rollBack();fwrite(STDERR,$e->getMessage()."\n");exit(1);}
