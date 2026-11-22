<?php
require_once __DIR__.'/return_stock_helper.php';
function clearance_employee($pdo,string $employeeId): array {
    if(!preg_match('/^[0-9]{1,10}$/',trim($employeeId)))throw new InvalidArgumentException('Enter a valid employee ID.');
    $q=$pdo->prepare('SELECT * FROM employee_info WHERE emp_id=?');$q->execute([trim($employeeId)]);$employee=$q->fetch(PDO::FETCH_ASSOC);
    if(!$employee)throw new RuntimeException('Employee not found in Manage Employees.');
    $office=employee_company_code($employee['company']??'');
    if(!isset(get_factory_names()[$office])||!check_company_access($office))throw new RuntimeException('This employee belongs to another office.');
    $employee['office']=$office;return $employee;
}
function clearance_matches_holder(array $asset,array $employee): bool {
    $fields=json_decode($asset['custom_fields']??'{}',true)?:[];
    if(in_array($fields['return_stock']['state']??'',['available','repair'],true)||strcasecmp($asset['present_condition']??'','In Stock')===0)return false;
    $holder=internal_asset_holder($fields);
    if(!$holder)return false;
    if($holder['emp_id']!=='')return $holder['emp_id']===(string)$employee['emp_id'];
    return strcasecmp(trim($holder['name']),trim($employee['name']))===0;
}
function clearance_assets_for_employee($pdo,array $employee): array {
    $q=$pdo->prepare('SELECT a.*,c.name category_display FROM assets a LEFT JOIN categories c ON c.id=a.category_id WHERE a.company_code=? AND a.delete_flag=0 AND a.scrap_flag=0 AND a.transfer_flag=0 ORDER BY a.id');$q->execute([$employee['office']]);
    return array_values(array_filter($q->fetchAll(PDO::FETCH_ASSOC),fn($asset)=>clearance_matches_holder($asset,$employee)));
}
function clearance_valid_date(?string $value): ?string {
    if($value===null||$value==='')return null;$date=DateTimeImmutable::createFromFormat('!Y-m-d',$value,new DateTimeZone('Asia/Dhaka'));
    if(!$date||$date->format('Y-m-d')!==$value)throw new InvalidArgumentException('Enter valid clearance dates.');return $value;
}
function process_it_clearance($pdo,string $employeeId,array $entries,array $input): array {
    if(!$entries||count($entries)>100)throw new InvalidArgumentException('Select between 1 and 100 assigned devices.');
    $employee=clearance_employee($pdo,$employeeId);$today=(new DateTimeImmutable('now',new DateTimeZone('Asia/Dhaka')))->format('Y-m-d');
    $received=clearance_valid_date($input['received_date']??$today);if(!$received||$received>$today)throw new InvalidArgumentException('Receiving date must be today or earlier.');
    $resign=clearance_valid_date($input['resign_date']??null);$lastDay=clearance_valid_date($input['last_working_date']??null);$location=trim($input['stock_location']??'IT Store');
    if(!$location||strlen($location)>150)throw new InvalidArgumentException('Enter an Old Stock location within 150 characters.');
    $own=!$pdo->inTransaction();if($own)$pdo->beginTransaction();else $pdo->exec('SAVEPOINT it_clearance');$counts=['returned'=>0,'pending'=>0,'missing'=>0];$seen=[];
    try{
        foreach($entries as $entry){$id=(int)($entry['asset_id']??0);if($id<1||isset($seen[$id]))throw new InvalidArgumentException('Invalid or repeated clearance device.');$seen[$id]=true;
            $status=$entry['return_status']??'';$condition=$entry['item_condition']??'';
            if(!in_array($status,['Returned to IT','Pending','Missing'],true)||!in_array($condition,['Good','Minor Wear','Damaged','Scrap'],true))throw new InvalidArgumentException('Select a valid return status and device condition.');
            $q=$pdo->prepare('SELECT a.*,c.name category_display FROM assets a JOIN categories c ON c.id=a.category_id WHERE a.id=? AND a.company_code=? AND a.delete_flag=0 AND a.scrap_flag=0 AND a.transfer_flag=0 FOR UPDATE');$q->execute([$id,$employee['office']]);$asset=$q->fetch(PDO::FETCH_ASSOC);
            if(!$asset||!check_company_access($asset['company_code'])||!clearance_matches_holder($asset,$employee))throw new RuntimeException('A selected device is no longer assigned to this employee in this office. Refresh and search again.');
            if(!hash_equals(internal_asset_version($asset),(string)($entry['version']??'')))throw new RuntimeException('Device details changed. Search again before clearance.');
            $fields=json_decode($asset['custom_fields']??'{}',true)?:[];$holder=internal_asset_holder($fields);
            if($holder['emp_id']===''){$names=employee_company_aliases($employee['office']);$ph=implode(',',array_fill(0,count($names),'?'));$q=$pdo->prepare("SELECT COUNT(*) FROM employee_info WHERE name=? AND TRIM(company) IN ($ph)");$q->execute(array_merge([$employee['name']],$names));if((int)$q->fetchColumn()!==1)throw new RuntimeException('Legacy holder name is ambiguous. Set the employee ID on the asset before clearance.');$holder['emp_id']=(string)$employee['emp_id'];}
            foreach(['name','designation','department','section','email','date_of_joining'] as $key)if(empty($holder[$key]))$holder[$key]=$employee[$key]??'';
            $holder['company']=$employee['office'];$pending=$fields['clearance_pending']??[];$historyId=0;
            if(($pending['employee_id']??'')===(string)$employee['emp_id']&&!empty($pending['history_id'])){$q=$pdo->prepare("SELECT id FROM user_history WHERE id=? AND emp_id=? AND return_status IN ('Pending','Missing') FOR UPDATE");$q->execute([$pending['history_id'],$employee['emp_id']]);$historyId=(int)$q->fetchColumn();}
            $values=[$employee['emp_id'],$holder['name'],$holder['designation'],$holder['department'],$resign,$lastDay,$asset['category_display']?:$asset['item_name'],$asset['purbani_serial_number'],$asset['prd_serial_number'],$status,$condition];
            if($historyId){$pdo->prepare('UPDATE user_history SET emp_id=?,emp_name=?,designation=?,department=?,resign_date=?,last_working_date=?,device_category=?,purbani_serial_number=?,original_prd_serial_number=?,return_status=?,item_condition=?,clearance_date=NOW() WHERE id=?')->execute(array_merge($values,[$historyId]));}
            else{$pdo->prepare('INSERT INTO user_history(emp_id,emp_name,designation,department,resign_date,last_working_date,device_category,purbani_serial_number,original_prd_serial_number,return_status,item_condition) VALUES (?,?,?,?,?,?,?,?,?,?,?)')->execute($values);$historyId=(int)$pdo->lastInsertId();}
            if($status==='Returned to IT'){
                $clearance=['history_id'=>$historyId,'asset_id'=>$id,'employee_id'=>(string)$employee['emp_id'],'employee'=>$holder,'received_on'=>$received,'resign_date'=>$resign,'last_working_date'=>$lastDay,'item_condition'=>$condition,'company'=>$employee['office'],'recorded_by'=>(string)($_SESSION['emp_id']??'0')];
                process_return_stock_action($pdo,'return',$id,$employee['office'],['version'=>internal_asset_version($asset),'date'=>$received,'state'=>in_array($condition,['Damaged','Scrap'],true)?'repair':'available','condition'=>in_array($condition,['Damaged','Scrap'],true)?'Damaged':'Working','location'=>$location,'note'=>'Received by IT through IT Clearance. Clearance record #'.$historyId.'; condition: '.$condition],['source_module'=>'it_clearance','previous_holder'=>$holder,'clearance'=>$clearance]);$counts['returned']++;
            }else{
                $fields['clearance_pending']=['history_id'=>$historyId,'employee_id'=>(string)$employee['emp_id'],'return_status'=>$status,'item_condition'=>$condition,'resign_date'=>$resign,'last_working_date'=>$lastDay];
                $pdo->prepare('UPDATE assets SET custom_fields=?,updated_at=NOW() WHERE id=?')->execute([json_encode($fields,JSON_UNESCAPED_UNICODE|JSON_THROW_ON_ERROR),$id]);$counts[$status==='Pending'?'pending':'missing']++;
            }
        }
        if($own)$pdo->commit();else $pdo->exec('RELEASE SAVEPOINT it_clearance');return $counts;
    }catch(Throwable $e){if($pdo->inTransaction()){if($own)$pdo->rollBack();else{$pdo->exec('ROLLBACK TO SAVEPOINT it_clearance');$pdo->exec('RELEASE SAVEPOINT it_clearance');}}throw $e;}
}
