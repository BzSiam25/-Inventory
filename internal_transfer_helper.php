<?php
// Employee handovers reuse assets and the existing transfer ledger.
function ensure_internal_transfer_schema($pdo): void {
    $columns=$pdo->query('SHOW COLUMNS FROM transfer_history')->fetchAll(PDO::FETCH_COLUMN);
    if(!in_array('internal_transfer_details',$columns,true))$pdo->exec('ALTER TABLE transfer_history ADD COLUMN internal_transfer_details LONGTEXT NULL');
}
function internal_asset_holder(array $fields): array {
    if(in_array($fields['allocation_scope']??'',['department','office','stock'],true))return [];
    $name=trim((string)($fields['existing_user']??''));
    if($name==='')$name=trim((string)($fields['existing_user_name']??''));
    $id=trim((string)($fields['existing_user_id']??''));
    if($name===''&&$id==='') {
        $name=trim((string)($fields['purchase_for']??''));
        if($name==='')$name=trim((string)($fields['purchased_for_user']??''));
        $id=trim((string)($fields['purchased_for_user_id']??''));
    }
    if(($name===''&&$id==='')||in_array(strtoupper($id),['DEPT','N/A'],true))return [];
    return ['emp_id'=>$id,'name'=>$name,'designation'=>$fields['existing_user_designation']??$fields['purchased_for_user_designation']??'','department'=>$fields['existing_dept']??$fields['purchased_for_dept']??'','section'=>$fields['existing_section']??$fields['purchased_for_user_section']??''];
}
function internal_asset_version(array $asset): string {
    return hash('sha256',json_encode([$asset['id'],$asset['company_code'],$asset['custom_fields'],$asset['updated_at']??'',$asset['purbani_serial_number']??'']));
}
function build_internal_usage_timeline(array $events,array $current): array {
    $timeline=[];
    $same=function($a,$b){return !empty($a['emp_id'])&&!empty($b['emp_id'])?(string)$a['emp_id']===(string)$b['emp_id']:strcasecmp(trim($a['name']??''),trim($b['name']??''))===0;};
    foreach($events as $event){
        $d=json_decode($event['internal_transfer_details']??'',true);
        if(!is_array($d)||!isset($d['from'],$d['to']))continue;
        $date=$d['handover_date']??null;
        $last=count($timeline)-1;
        if($last<0||!$same($timeline[$last]['employee'],$d['from'])){
            $timeline[]=['employee'=>$d['from'],'from'=>null,'until'=>$date,'note'=>'','current'=>false];
        }else{$timeline[$last]['until']=$date;}
        $timeline[]=['employee'=>$d['to'],'from'=>$date,'until'=>null,'note'=>$d['note']??'','recorded_at'=>$event['transfer_datetime']??'','recorded_by'=>$event['emp_id']??'','current'=>false];
    }
    if($current){
        $last=count($timeline)-1;
        if($last>=0&&$same($timeline[$last]['employee'],$current)){$timeline[$last]['current']=true;$timeline[$last]['employee']=$current;}
        else{$timeline[]=['employee'=>$current,'from'=>null,'until'=>null,'note'=>'Current holder; start date not recorded in internal transfer history.','current'=>true];}
    }
    return $timeline;
}
function get_internal_asset_usage($pdo,int $asset_id,string $company): array {
    if(!check_company_access($company))throw new RuntimeException('Company access denied.');
    $q=$pdo->prepare('SELECT id,item_name,brand_model,purbani_serial_number,prd_serial_number,custom_fields FROM assets WHERE id=? AND company_code=? AND delete_flag=0 AND scrap_flag=0');$q->execute([$asset_id,$company]);$asset=$q->fetch(PDO::FETCH_ASSOC);
    if(!$asset)throw new RuntimeException('Asset is unavailable or belongs to another office.');
    $q=$pdo->prepare("SELECT id,transfer_datetime,emp_id,internal_transfer_details FROM transfer_history WHERE internal_transfer_details IS NOT NULL AND JSON_UNQUOTE(JSON_EXTRACT(IF(JSON_VALID(internal_transfer_details),internal_transfer_details,'{}'),'$.asset_id'))=? ORDER BY id ASC");$q->execute([(string)$asset_id]);
    $events=$q->fetchAll(PDO::FETCH_ASSOC);
    $fields=json_decode($asset['custom_fields']??'{}',true)?:[];
    $current=internal_asset_holder($fields);
    if(in_array($fields['return_stock']['state']??'',['available','repair'],true))$current=['kind'=>'stock','name'=>$fields['return_stock']['state']==='repair'?'Return Transfer Stock In — Under Repair':'Return Transfer Stock In — Available','emp_id'=>'','department'=>$fields['return_stock']['location']??'','section'=>''];
    unset($asset['custom_fields']);
    return ['success'=>true,'asset'=>$asset,'timeline'=>build_internal_usage_timeline($events,$current),'transfer_count'=>count($events)];
}
function process_internal_asset_transfer($pdo,int $asset_id,string $company,string $employee_id,string $expected,string $date,string $note): int {
    $companies=get_factory_names();
    if(!isset($companies[$company])||!check_company_access($company))throw new RuntimeException('Company access denied.');
    $employee_id=trim($employee_id);$note=trim($note);
    $parsed=DateTimeImmutable::createFromFormat('!Y-m-d',$date,new DateTimeZone('Asia/Dhaka'));
    if(!$parsed||$parsed->format('Y-m-d')!==$date||$date>(new DateTimeImmutable('now',new DateTimeZone('Asia/Dhaka')))->format('Y-m-d'))throw new InvalidArgumentException('Select a valid handover date, today or earlier.');
    if($employee_id===''||strlen($note)>1000)throw new InvalidArgumentException('Select an employee and keep notes within 1000 characters.');
    $own=!$pdo->inTransaction();if($own)$pdo->beginTransaction();
    try {
        $q=$pdo->prepare("SELECT a.*,c.slug FROM assets a JOIN categories c ON c.id=a.category_id WHERE a.id=? AND a.company_code=? AND a.delete_flag=0 AND a.scrap_flag=0 AND a.transfer_flag=0 FOR UPDATE");$q->execute([$asset_id,$company]);$asset=$q->fetch(PDO::FETCH_ASSOC);
        if(!$asset)throw new RuntimeException('Asset is unavailable or belongs to another office.');
        if(!hash_equals(internal_asset_version($asset),$expected))throw new RuntimeException('Asset details changed. Refresh and try again.');
        $fields=json_decode($asset['custom_fields']??'{}',true)?:[];$before=internal_asset_holder($fields);
        if(!$before||strcasecmp(trim($asset['present_condition']??''),'In Stock')===0)throw new RuntimeException('Select a device currently assigned to an employee.');
        $e=$pdo->prepare('SELECT emp_id,name,designation,department,section,company FROM employee_info WHERE emp_id=? AND (company=? OR company=?) LIMIT 1 FOR UPDATE');$e->execute([$employee_id,$company,$companies[$company]]);$employee=$e->fetch(PDO::FETCH_ASSOC);
        if(!$employee)throw new RuntimeException('The receiving employee must belong to this office.');
        if(($before['emp_id']!==''&&$before['emp_id']===(string)$employee['emp_id'])||($before['emp_id']===''&&strcasecmp($before['name'],$employee['name'])===0))throw new RuntimeException('This device is already assigned to the selected employee.');
        $after=['emp_id'=>(string)$employee['emp_id'],'name'=>$employee['name'],'designation'=>$employee['designation']??'','department'=>$employee['department']??'','section'=>$employee['section']??''];
        $fields=array_merge($fields,['existing_user'=>$after['name'],'existing_user_name'=>$after['name'],'existing_user_id'=>$after['emp_id'],'existing_user_designation'=>$after['designation'],'existing_dept'=>$after['department'],'existing_section'=>$after['section'],'existing_company'=>$company,'purchase_for'=>$after['name'],'allocation_scope'=>'employee','old_user'=>$before['name'],'assign_date'=>$date]);
        // Procurement beneficiary and specifications stay intact; only current custody changes.
        $pdo->prepare('UPDATE assets SET custom_fields=?,updated_at=NOW() WHERE id=?')->execute([json_encode($fields,JSON_UNESCAPED_UNICODE|JSON_THROW_ON_ERROR),$asset_id]);
        $details=['asset_id'=>$asset_id,'item_name'=>$asset['item_name'],'brand_model'=>$asset['brand_model'],'hardware_serial'=>$asset['prd_serial_number'],'from'=>$before,'to'=>$after,'handover_date'=>$date,'note'=>$note];
        $pdo->prepare('INSERT INTO transfer_history (transfer_date,transfer_datetime,from_company_code,to_location,category,purbani_serial_number,serial_no,emp_id,internal_transfer_details) VALUES (NOW(),NOW(),?,?,?,?,?,?,?)')->execute([$company,$company,$asset['slug'],$asset['purbani_serial_number'],(int)($asset['serial_no']??0),$_SESSION['emp_id']??'0',json_encode($details,JSON_UNESCAPED_UNICODE|JSON_THROW_ON_ERROR)]);
        $history_id=(int)$pdo->lastInsertId();if($own)$pdo->commit();return $history_id;
    }catch(Throwable $e){if($own&&$pdo->inTransaction())$pdo->rollBack();throw $e;}
}
