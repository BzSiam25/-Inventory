<?php
if(PHP_SAPI!=='cli')exit;
session_set_save_handler(function(){return true;},function(){return true;},function(){return '';},function(){return true;},function(){return true;},function(){return 0;});session_start();
require __DIR__.'/../config.php';require __DIR__.'/../internal_transfer_helper.php';
$_SESSION=['logged_in'=>true,'is_super_admin'=>true,'role'=>'super_admin','factory_name'=>'HO','emp_id'=>'0'];
ensure_internal_transfer_schema($pdo);
function it_check($ok,$message){if(!$ok)throw new RuntimeException($message);}
function it_reject($call,$message){$rejected=false;try{$call();}catch(RuntimeException|InvalidArgumentException $e){$rejected=true;}it_check($rejected,$message);}
$pdo->beginTransaction();
try{
    $category=$pdo->query("SELECT id FROM categories WHERE status='active' ORDER BY id LIMIT 1")->fetchColumn();
    if(!$category)throw new RuntimeException('No active category available.');
    $token='INTERNAL-TEST-'.bin2hex(random_bytes(6));$ids=[];
    foreach(['HO','HO','OTHER','HO','HO'] as $n=>$branch){
        do{$id=(string)random_int(80000000,89999999);$check=$pdo->prepare('SELECT emp_id FROM employee_info WHERE emp_id=?');$check->execute([$id]);}while($check->fetchColumn());
        $pdo->prepare('INSERT INTO employee_info (emp_id,name,designation,department,section,company) VALUES (?,?,?,?,?,?)')->execute([$id,$token.' Employee '.$n,'Officer',$n===1?'Finance':'IT',$n===1?'Accounts':'Infrastructure',$branch]);$ids[]=$id;
    }
    $fields=['existing_user'=>$token.' Employee 0','existing_user_id'=>$ids[0],'existing_user_designation'=>'Officer','existing_dept'=>'IT','existing_section'=>'Infrastructure','existing_company'=>'HO','purchased_for_user'=>$token.' Original purchase','processor'=>'Test processor','shared_assignment_fields'=>['sa_test'=>'preserved']];
    $pdo->prepare("INSERT INTO assets (category_id,company_code,purbani_serial_number,prd_serial_number,item_name,brand_model,present_condition,custom_fields) VALUES (?,'HO',?,?,?,?,'Running',?)")->execute([$category,$token.'-TAG',$token.'-HW',$token,$token,json_encode($fields)]);$asset_id=(int)$pdo->lastInsertId();
    $read=function()use($pdo,$asset_id){$q=$pdo->prepare('SELECT * FROM assets WHERE id=?');$q->execute([$asset_id]);return $q->fetch(PDO::FETCH_ASSOC);};
    $pdo->prepare('UPDATE employee_info SET date_of_joining=? WHERE emp_id=?')->execute(['2020-05-16',$ids[1]]);
    $lookup=find_company_employee($pdo,'HO',$ids[1]);
    it_check($lookup['name']===$token.' Employee 1'&&$lookup['department']==='Finance'&&$lookup['section']==='Accounts','Manage Employees lookup did not return exact fields');
    it_check($lookup['date_of_joining']==='2020-05-16','Joining date missing from lookup');
    it_reject(fn()=>find_company_employee($pdo,'HO',$ids[2]),'Lookup exposed another office employee');
    it_reject(fn()=>find_company_employee($pdo,'HO',$ids[1].'x'),'Malformed ID was coerced into an employee');
    $version=internal_asset_version($read());$today=(new DateTimeImmutable('now',new DateTimeZone('Asia/Dhaka')))->format('Y-m-d');
    it_reject(fn()=>process_internal_asset_transfer($pdo,$asset_id,'HO',$ids[0],$version,$today,''),'Same employee accepted');
    it_reject(fn()=>process_internal_asset_transfer($pdo,$asset_id,'HO',$ids[2],$version,$today,''),'Cross-office recipient accepted');
    it_reject(fn()=>process_internal_asset_transfer($pdo,$asset_id,'HO',$ids[1],$version,'2035-01-01',''),'Future date accepted');
    $stock_before=$pdo->query('SELECT COALESCE(SUM(current_stock),0) FROM stock_catalog')->fetchColumn();
    $out_before=$pdo->query('SELECT COUNT(*) FROM stock_out')->fetchColumn();
    $history_id=process_internal_asset_transfer($pdo,$asset_id,'HO',$ids[1],$version,$today,'Replacement handover');
    $after=$read();$new=json_decode($after['custom_fields'],true);
    it_check($new['existing_user_id']===$ids[1]&&$new['existing_dept']==='Finance'&&$new['existing_section']==='Accounts','Holder details not updated');
    it_check($new['existing_user_joining_date']==='2020-05-16','Joining date missing from saved assignment');
    it_check($after['company_code']==='HO'&&$after['purbani_serial_number']===$token.'-TAG'&&$after['prd_serial_number']===$token.'-HW','Office/serial changed');
    it_check($new['processor']==='Test processor'&&$new['purchased_for_user']===$token.' Original purchase'&&$new['shared_assignment_fields']['sa_test']==='preserved','Unrelated metadata lost');
    it_check($stock_before===$pdo->query('SELECT COALESCE(SUM(current_stock),0) FROM stock_catalog')->fetchColumn(),'Stock quantity changed');
    it_check($out_before===$pdo->query('SELECT COUNT(*) FROM stock_out')->fetchColumn(),'Extra stock-out created');
    it_reject(fn()=>process_internal_asset_transfer($pdo,$asset_id,'HO',$ids[0],$version,$today,''),'Stale handover accepted');
    $q=$pdo->prepare('SELECT internal_transfer_details FROM transfer_history WHERE id=?');$q->execute([$history_id]);$audit=json_decode($q->fetchColumn(),true);
    it_check($audit['from']['emp_id']===$ids[0]&&$audit['to']['emp_id']===$ids[1]&&$audit['note']==='Replacement handover','Audit snapshot incorrect');
    foreach([$ids[3],$ids[4]] as $next_holder){
        process_internal_asset_transfer($pdo,$asset_id,'HO',$next_holder,internal_asset_version($read()),$today,'Next employee handover');
    }
    $usage=get_internal_asset_usage($pdo,$asset_id,'HO');
    it_check(count($usage['timeline'])===4 && $usage['transfer_count']===3,'Full A to B to C to D history missing');
    it_check(array_column(array_column($usage['timeline'],'employee'),'emp_id')===[$ids[0],$ids[1],$ids[3],$ids[4]],'Usage sequence incorrect');
    it_check($usage['timeline'][0]['from']===null,'Initial usage date was fabricated');
    it_check($usage['timeline'][3]['current']===true && $usage['timeline'][0]['current']===false,'Current-holder marker incorrect');
    $single=build_internal_usage_timeline([],['name'=>'Legacy holder','emp_id'=>'9']);
    it_check(count($single)===1&&$single[0]['from']===null&&$single[0]['current'],'Legacy holder handling incorrect');
    $_SESSION=['logged_in'=>true,'factory_name'=>'OTHER'];
    it_reject(fn()=>process_internal_asset_transfer($pdo,$asset_id,'HO',$ids[0],internal_asset_version($after),$today,''),'Company access protection failed');
    echo "PASS: employee handover, metadata/serial preservation, audit history, unchanged stock, same-user/cross-office/stale/future-date rejection and company isolation. Fixtures rolled back.\n";
}finally{if($pdo->inTransaction())$pdo->rollBack();}
