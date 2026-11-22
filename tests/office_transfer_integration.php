<?php
if(PHP_SAPI!=='cli')exit;
session_set_save_handler(fn()=>true,fn()=>true,fn()=>'',fn()=>true,fn()=>true,fn()=>0);session_start();
require __DIR__.'/../config.php';require __DIR__.'/../office_transfer_helper.php';
$_SESSION=['logged_in'=>true,'is_super_admin'=>true,'role'=>'super_admin','emp_id'=>'office-test'];
function office_test($ok,$message){if(!$ok)throw new RuntimeException($message);}
function office_reject($run,$message){$rejected=false;try{$run();}catch(RuntimeException|InvalidArgumentException $e){$rejected=true;}office_test($rejected,$message);}
foreach(['assets','employee_info','transfer_history','companies'] as $table){$q=$pdo->prepare('SELECT ENGINE FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME=?');$q->execute([$table]);office_test($q->fetchColumn()==='InnoDB','Rollback requires InnoDB: '.$table);}
$pdo->beginTransaction();try{
 $token='OFFICE-TEST-'.bin2hex(random_bytes(5));$ids=[];foreach(['HO','KTL','STML'] as $company){do{$id=random_int(80000000,89999999);$q=$pdo->prepare('SELECT emp_id FROM employee_info WHERE emp_id=?');$q->execute([$id]);}while($q->fetchColumn());$ids[$company]=$id;$pdo->prepare('INSERT INTO employee_info(emp_id,name,designation,department,section,company) VALUES (?,?,?,?,?,?)')->execute([$id,$token.' '.$company,'Officer','IT','Support',$company]);}
 $cat=$pdo->query("SELECT id FROM categories WHERE slug='laptop'")->fetchColumn();$origin=['purchased_for_user'=>'Original beneficiary','purchased_for_user_id'=>'original-17','purchased_for_user_designation'=>'Manager','purchased_for_dept'=>'Finance','purchased_for_user_company'=>'HO','purchased_for_user_section'=>'Accounts'];
 $fields=$origin+['existing_user'=>$token.' HO','existing_user_id'=>(string)$ids['HO'],'existing_user_designation'=>'Officer','existing_dept'=>'IT','existing_section'=>'Support','existing_company'=>'HO','processor'=>'Original CPU','allocation_scope'=>'employee'];
 $pdo->prepare("INSERT INTO assets(category_id,company_code,unique_code,serial_no,purbani_serial_number,prd_serial_number,item_name,brand_model,custom_fields,present_condition,unit_price) VALUES (?,'HO',?,1,?,?,'Laptop',?,?,'Running',12345)")->execute([$cat,$token,'HO-'.$token.'-1',$token.'-HW',$token,json_encode($fields)]);$assetId=(int)$pdo->lastInsertId();
 $read=function()use($pdo,$assetId){$q=$pdo->prepare('SELECT * FROM assets WHERE id=?');$q->execute([$assetId]);return $q->fetch(PDO::FETCH_ASSOC);};
 $today=(new DateTimeImmutable('now',new DateTimeZone('Asia/Dhaka')))->format('Y-m-d');$run=function($to,$employee,$version=null)use($pdo,$assetId,$read,$today){return process_office_asset_transfer($pdo,$assetId,$to,(string)$employee,$version??internal_asset_version($read()),$today,'Office test');};
 $stockHash=function()use($pdo){$rows=[];foreach(['stock_in','stock_out','products','branch_stocks'] as $table)$rows[$table]=$pdo->query('SELECT * FROM '.$table.' ORDER BY 1')->fetchAll(PDO::FETCH_ASSOC);return hash('sha256',json_encode($rows));};$before=$stockHash();
 office_test(!in_array($assetId,array_column(old_stock_assets($pdo,'HO'),'id')),'Untransferred device appears in Old Stock In');
 office_reject(fn()=>$run('HO',$ids['HO']),'Same-office transfer accepted');office_reject(fn()=>$run('KTL',$ids['STML']),'Wrong-office employee accepted');office_reject(fn()=>$run('KTL',''),'Missing employee accepted');office_reject(fn()=>$run('KTL',$ids['KTL'],'stale'),'Stale request accepted');
 $stale=internal_asset_version($read());$run('KTL',$ids['KTL']);$asset=$read();$f=json_decode($asset['custom_fields'],true);
 office_test($asset['company_code']==='KTL'&&$f['existing_user_id']===(string)$ids['KTL'],'Destination/current user incorrect');foreach($origin as $key=>$value)office_test($f[$key]===$value,'Purchase beneficiary changed: '.$key);office_test($f['processor']==='Original CPU'&&(float)$asset['unit_price']===12345.0,'Specifications/price lost');
 office_test(in_array($assetId,array_column(old_stock_assets($pdo,'KTL'),'id'))&&!in_array($assetId,array_column(old_stock_assets($pdo,'HO'),'id')),'Incoming office ledger incorrect');
 office_reject(fn()=>$run('STML',$ids['STML'],$stale),'Repeated stale transfer accepted');
 $run('STML',$ids['STML']);$usage=get_internal_asset_usage($pdo,$assetId,'STML');office_test(count($usage['timeline'])===3,'Earlier user history lost across offices');office_test($usage['timeline'][0]['employee']['emp_id']===(string)$ids['HO']&&$usage['timeline'][1]['employee']['emp_id']===(string)$ids['KTL']&&$usage['timeline'][2]['employee']['emp_id']===(string)$ids['STML'],'User sequence incorrect');
 office_test(!in_array($assetId,array_column(old_stock_assets($pdo,'KTL'),'id'))&&in_array($assetId,array_column(old_stock_assets($pdo,'STML'),'id')),'Moved device remained in previous incoming stock');
 office_reject(fn()=>process_internal_asset_transfer($pdo,$assetId,'STML',(string)$ids['STML'],internal_asset_version($read()),$today,'Duplicate user'),'Same-user internal handover accepted');
 $_SESSION=['logged_in'=>true,'role'=>'moderator','factory_name'=>'HO','emp_id'=>'office-test'];
 office_reject(fn()=>$run('KTL',$ids['KTL']),'Source-office permission bypassed');
 office_reject(fn()=>get_internal_asset_usage($pdo,$assetId,'STML'),'Other office history exposed');
 $_SESSION=['logged_in'=>true,'is_super_admin'=>true,'role'=>'super_admin','emp_id'=>'office-test'];
 office_test($before===$stockHash(),'Office transfer changed regular stock/purchase records');$pdo->rollBack();
 echo "PASS: HO → KTL → STML, employee validation, immutable purchase origin/specs/price, exact incoming ledger, all previous users, stale/same-office/source-access rejection, unchanged regular stock; all fixtures rolled back.\n";
}catch(Throwable $e){if($pdo->inTransaction())$pdo->rollBack();throw $e;}
