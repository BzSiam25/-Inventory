<?php
require_once __DIR__.'/internal_transfer_helper.php';
function ensure_return_stock_schema($pdo): void {
    ensure_internal_transfer_schema($pdo);

}
function return_stock_identity(array $state):array{
    return ['kind'=>'stock','emp_id'=>'','name'=>($state['state']??'')==='repair'?'Return Transfer Stock In — Under Repair':'Return Transfer Stock In — Available','designation'=>'','department'=>$state['location']??'','section'=>''];
}
function process_return_stock_action($pdo,string $action,int $id,string $company,array $input):void{
    if(!isset(get_factory_names()[$company])||!check_company_access($company))throw new RuntimeException('Company access denied.');
    if(!in_array($action,['return','release','reassign'],true))throw new InvalidArgumentException('Invalid return-stock action.');
    $date=$input['date']??'';$d=DateTimeImmutable::createFromFormat('!Y-m-d',$date,new DateTimeZone('Asia/Dhaka'));
    $today=(new DateTimeImmutable('now',new DateTimeZone('Asia/Dhaka')))->format('Y-m-d');
    if(!$d||$d->format('Y-m-d')!==$date||$date>$today)throw new InvalidArgumentException('Enter a valid date, today or earlier.');
    $note=trim($input['note']??'');if(strlen($note)>1000)throw new InvalidArgumentException('Keep notes within 1000 characters.');
    $own=!$pdo->inTransaction();if($own)$pdo->beginTransaction();
    try{
        $q=$pdo->prepare('SELECT a.*,c.name category_name,c.slug FROM assets a JOIN categories c ON c.id=a.category_id WHERE a.id=? AND a.company_code=? AND a.delete_flag=0 AND a.scrap_flag=0 AND a.transfer_flag=0 FOR UPDATE');$q->execute([$id,$company]);$asset=$q->fetch(PDO::FETCH_ASSOC);
        if(!$asset||!hash_equals(internal_asset_version($asset),$input['version']??''))throw new RuntimeException('Asset changed or is unavailable. Refresh and try again.');
        $fields=json_decode($asset['custom_fields']??'{}',true)?:[];$return=$fields['return_stock']??[];
        $active=in_array($return['state']??'',['available','repair'],true);
        $employee=null;
        $latest=$pdo->prepare("SELECT JSON_UNQUOTE(JSON_EXTRACT(internal_transfer_details,'$.handover_date')) FROM transfer_history WHERE JSON_VALID(internal_transfer_details) AND JSON_UNQUOTE(JSON_EXTRACT(internal_transfer_details,'$.asset_id'))=? ORDER BY id DESC LIMIT 1");$latest->execute([(string)$id]);$last_date=$latest->fetchColumn();
        if($last_date && $date<$last_date)throw new InvalidArgumentException('Date cannot precede the last recorded device movement.');
        if($action==='return'){
            $before=internal_asset_holder($fields);
            if(!$before&&in_array($fields['allocation_scope']??'',['department','office'],true))$before=['kind'=>$fields['allocation_scope'],'emp_id'=>'','name'=>$fields['allocation_scope']==='office'?get_factory_names()[$company].' — All':($fields['allocation_department']??'Department'),'designation'=>'','department'=>$fields['allocation_department']??'','section'=>$fields['allocation_section']??''];
            if($active||!$before||strcasecmp($asset['present_condition']??'','In Stock')===0)throw new RuntimeException('Only a currently assigned employee, department or office device can be returned.');
            $state=$input['state']??'';$condition=$input['condition']??'';$location=trim($input['location']??'');
            if(!in_array($state,['available','repair'],true)||!in_array($condition,['Working','Needs Repair','Damaged'],true)||!$location||strlen($location)>150)throw new InvalidArgumentException('Select status, condition and a stock location.');
            if($state==='available'&&$condition!=='Working')throw new InvalidArgumentException('A damaged or faulty device must stay Under Repair.');
            $purchase_keys=['purchased_for_user','purchased_for_user_id','purchased_for_user_designation','purchased_for_dept','purchased_for_user_section','purchased_for_user_company'];
            $procurement=$return['procurement_assignment']??array_intersect_key($fields,array_flip($purchase_keys));
            $legacy_archive=$return['legacy_regular_stock_archive']??null;
            $return=['state'=>$state,'condition'=>$condition,'location'=>$location,'returned_on'=>$date,'previous_holder'=>$before,'cycle'=>(int)($return['cycle']??0)+1,'note'=>$note,'procurement_assignment'=>$procurement,'asset_emp_id'=>$asset['emp_id'],'previous_condition'=>$asset['present_condition']];
            if($legacy_archive!==null)$return['legacy_regular_stock_archive']=$legacy_archive;
            $after=return_stock_identity($return);
            foreach(array_merge(['existing_user','existing_user_name','existing_user_id','existing_user_designation','existing_dept','existing_section','purchase_for'],$purchase_keys) as $key)$fields[$key]='';
            $fields['allocation_scope']='stock';
            $condition_value='In Stock';$asset_emp_id=null;
        }else{
            if(!$active)throw new RuntimeException('This device is no longer in Return Transfer Stock In.');
            if($date<($return['returned_on']??''))throw new InvalidArgumentException('Action date cannot be before the return date.');
            $before=return_stock_identity($return);
            if($action==='release'){
                if($return['state']!=='repair')throw new RuntimeException('Only Under Repair devices can be marked available.');
                $return['state']='available';$return['condition']='Working';$return['available_on']=$date;$after=return_stock_identity($return);$condition_value='In Stock';$asset_emp_id=null;
            }else{
                if($return['state']!=='available')throw new RuntimeException('Repair must be completed before reassigning this device.');
                $q=$pdo->prepare('SELECT emp_id,name,designation,department,section FROM employee_info WHERE emp_id=? AND (company=? OR company=?) LIMIT 1 FOR UPDATE');$q->execute([trim($input['employee_id']??''),$company,get_factory_names()[$company]]);$employee=$q->fetch(PDO::FETCH_ASSOC);
                if(!$employee)throw new RuntimeException('Select a receiving employee from this office.');
                $after=['emp_id'=>(string)$employee['emp_id'],'name'=>$employee['name'],'designation'=>$employee['designation']??'','department'=>$employee['department']??'','section'=>$employee['section']??''];
                $fields=array_merge($fields,$return['procurement_assignment']??[],['existing_user'=>$after['name'],'existing_user_name'=>$after['name'],'existing_user_id'=>$after['emp_id'],'existing_user_designation'=>$after['designation'],'existing_dept'=>$after['department'],'existing_section'=>$after['section'],'existing_company'=>$company,'purchase_for'=>$after['name'],'allocation_scope'=>'employee','assign_date'=>$date]);
                $return['state']='reassigned';$return['reassigned_on']=$date;$return['assigned_to']=$after;$condition_value='Running';$asset_emp_id=$return['asset_emp_id']??null;

            }
        }
        $fields['return_stock']=$return;
        $pdo->prepare('UPDATE assets SET custom_fields=?,present_condition=?,emp_id=?,updated_at=NOW() WHERE id=?')->execute([json_encode($fields,JSON_UNESCAPED_UNICODE|JSON_THROW_ON_ERROR),$condition_value,$asset_emp_id,$id]);

        $event=['event'=>'return_stock_'.$action,'asset_id'=>$id,'item_name'=>$asset['item_name'],'brand_model'=>$asset['brand_model'],'hardware_serial'=>$asset['prd_serial_number'],'from'=>$before,'to'=>$after,'handover_date'=>$date,'note'=>$note,'condition'=>$return['condition'],'location'=>$return['location']];
        $pdo->prepare('INSERT INTO transfer_history (transfer_date,transfer_datetime,from_company_code,to_location,category,purbani_serial_number,serial_no,emp_id,internal_transfer_details) VALUES (NOW(),NOW(),?,?,?,?,?,?,?)')->execute([$company,$company,$asset['slug'],$asset['purbani_serial_number'],(int)($asset['serial_no']??0),$_SESSION['emp_id']??'0',json_encode($event,JSON_UNESCAPED_UNICODE|JSON_THROW_ON_ERROR)]);
        if($own)$pdo->commit();
    }catch(Throwable $e){if($own&&$pdo->inTransaction())$pdo->rollBack();throw $e;}
}
