<?php
if(PHP_SAPI!=='cli')exit;
session_set_save_handler(function(){return true;},function(){return true;},function(){return '';},function(){return true;},function(){return true;},function(){return 0;});session_start();
require __DIR__.'/../config.php';require __DIR__.'/../return_stock_helper.php';require __DIR__.'/../office_transfer_helper.php';
$_SESSION=['logged_in'=>true,'is_super_admin'=>true,'role'=>'super_admin','factory_name'=>'HO','emp_id'=>'0'];
ensure_return_stock_schema($pdo);
require __DIR__.'/../all_data_visibility_helper.php';
require __DIR__.'/../asset_old_stock_helper.php';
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
    $today=date('Y-m-d');
    $run=function($action,$extra=[])use($pdo,$asset_id,$read,$today){process_return_stock_action($pdo,$action,$asset_id,'HO',array_merge(['version'=>internal_asset_version($read()),'date'=>$today,'state'=>'available','condition'=>'Working','location'=>'Test Store'], $extra));};
    $balance=function()use($pdo){return (int)$pdo->query('SELECT COALESCE(SUM(current_stock),0) FROM products')->fetchColumn();};$start=$balance();
    $regular_snapshot=function()use($pdo){$state=[];foreach(['stock_in','stock_out','products','branch_stocks'] as $table)$state[$table]=$pdo->query('SELECT * FROM '.$table.' ORDER BY 1')->fetchAll(PDO::FETCH_ASSOC);return hash('sha256',json_encode($state));};$regular_before=$regular_snapshot();
    $visible=function()use($pdo,$asset_id){$q=$pdo->prepare('SELECT COUNT(*) FROM assets WHERE id=? AND '.all_data_return_stock_exclusion());$q->execute([$asset_id]);return (int)$q->fetchColumn();};
    it_check($visible()===1,'Assigned asset hidden from All Table Data');
    $pdo->prepare('UPDATE employee_info SET date_of_joining=? WHERE emp_id=?')->execute(['2020-05-16',$ids[1]]);
    $run('return');it_check($visible()===0,'Returned asset still visible in All Table Data');it_check($balance()===$start,'Return changed regular stock');
    it_check(internal_asset_holder(json_decode($read()['custom_fields'],true))===[],'Returned device still assigned');
    $returnedFields=json_decode($read()['custom_fields'],true);it_check($returnedFields['purchased_for_user']===$token.' Original purchase','Purchase beneficiary cleared on return');
    $oldRows=old_stock_assets($pdo,'HO');$oldRow=array_column($oldRows,null,'id')[$asset_id]??null;it_check($oldRow&&$oldRow['return']['state']==='available','Returned device missing from Old Stock In');
    $usage=get_internal_asset_usage($pdo,$asset_id,'HO');it_check(count($usage['timeline'])===2&&$usage['timeline'][1]['employee']['kind']==='stock'&&$usage['timeline'][1]['current'],'Stock period missing');
    it_reject(fn()=>$run('return'),'Duplicate return accepted');
    it_reject(fn()=>$run('reassign',['employee_id'=>$ids[2]]),'Cross-office assignment accepted');
    $run('reassign',['employee_id'=>$ids[1]]);it_check($balance()===$start,'Reassignment count incorrect');
    it_check($visible()===1,'Reassigned asset not restored to All Table Data');
    $oldRows=old_stock_assets($pdo,'HO');it_check(!in_array($asset_id,array_column($oldRows,'id')),'Assigned device remains in Old Stock In');$viewSources=asset_view_old_stock_sources($pdo,[$read()]);it_check(($viewSources[0]['asset_id']??0)===$asset_id,'Category View did not receive the Old Stock assignment tag');$saved=asset_old_stock_assignment($read());it_check($saved&&$saved['source']==='old_stock_in'&&$saved['employee']['emp_id']===$ids[1],'Product View assignment source or current user missing');
    $assignedFields=json_decode($read()['custom_fields'],true);it_check($assignedFields['existing_user_joining_date']==='2020-05-16','Joining date not saved on Old Stock reassignment');
    $a=$read();$f=json_decode($a['custom_fields'],true);it_check($f['existing_user_id']===$ids[1]&&$f['processor']==='Test processor'&&$f['purchased_for_user']===$token.' Original purchase','Identity or metadata lost');
    $run('return',['state'=>'repair','condition'=>'Needs Repair']);it_check(asset_old_stock_assignment($read())!==null,'Old Stock assignment source lost on later return');it_check($visible()===0,'Repair asset visible in All Table Data');it_check($balance()===$start,'Repair counted available');
    it_reject(fn()=>$run('reassign',['employee_id'=>$ids[0]]),'Repair device assigned');
    $run('release');it_check($balance()===$start,'Repair completion changed regular stock');
    it_reject(fn()=>$run('release'),'Repeated repair completion accepted');
    $run('reassign',['employee_id'=>$ids[0]]);it_check($balance()===$start,'Second reassignment count incorrect');
    $q=$pdo->prepare('SELECT COUNT(*) FROM stock_in WHERE returned_asset_id=?');$q->execute([$asset_id]);it_check((int)$q->fetchColumn()===0,'Return created regular stock row');
    $usage=get_internal_asset_usage($pdo,$asset_id,'HO');it_check($usage['transfer_count']===5&&count($usage['timeline'])===6,'Full return/repair/reassign history missing');
    $f=json_decode($read()['custom_fields'],true);$f['allocation_scope']='department';$f['allocation_department']='IT';$f['allocation_section']='Support';
    $pdo->prepare('UPDATE assets SET custom_fields=? WHERE id=?')->execute([json_encode($f),$asset_id]);
    $run('return');$usage=get_internal_asset_usage($pdo,$asset_id,'HO');it_check($usage['timeline'][count($usage['timeline'])-2]['employee']['kind']==='department','Shared asset return source missing');
    $run('reassign',['employee_id'=>$ids[1]]);it_check($balance()===$start,'Shared return/reassign count incorrect');
    it_check($regular_before===$regular_snapshot(),'Return/repair/reassignment mutated regular stock or purchase records');
    $pdo->rollBack();echo "PASS: independent return/repair/reassign, unchanged regular stock tables, provenance, history and invalid actions; all fixtures rolled back.\n";
}catch(Throwable $e){if($pdo->inTransaction())$pdo->rollBack();fwrite(STDERR,$e->getMessage()."\n".$e->getTraceAsString());exit(1);}
