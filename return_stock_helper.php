<?php
require_once __DIR__.'/internal_transfer_helper.php';
require_once __DIR__.'/old_stock_ledger_helper.php';
function ensure_return_stock_schema($pdo): void {
    ensure_internal_transfer_schema($pdo);

}
function return_stock_identity(array $state):array{
    return ['kind'=>'stock','emp_id'=>'','name'=>($state['state']??'')==='repair'?'Old Stock In — Under Repair':'Old Stock In — Available','designation'=>'','department'=>$state['location']??'','section'=>''];
}
function process_return_stock_action($pdo,string $action,int $id,string $company,array $input,array $context=[],bool $preview=false): ?array {
    if(!isset(get_factory_names()[$company])||!check_company_access($company))throw new RuntimeException('Company access denied.');
    if(!in_array($action,['return','release','reassign'],true))throw new InvalidArgumentException('Invalid return-stock action.');
    $date=$input['date']??'';$d=DateTimeImmutable::createFromFormat('!Y-m-d',$date,new DateTimeZone('Asia/Dhaka'));
    $today=(new DateTimeImmutable('now',new DateTimeZone('Asia/Dhaka')))->format('Y-m-d');
    if(!$d||$d->format('Y-m-d')!==$date||$date>$today)throw new InvalidArgumentException('Enter a valid date, today or earlier.');
    $note=trim($input['note']??'');if(strlen($note)>1000)throw new InvalidArgumentException('Keep notes within 1000 characters.');
    $own=!$pdo->inTransaction();if($own)$pdo->beginTransaction();else $pdo->exec('SAVEPOINT old_stock_action');
    try{
        $q=$pdo->prepare('SELECT a.*,c.name category_name,c.slug FROM assets a JOIN categories c ON c.id=a.category_id WHERE a.id=? AND a.company_code=? AND a.delete_flag=0 AND a.scrap_flag=0 AND a.transfer_flag=0 FOR UPDATE');$q->execute([$id,$company]);$asset=$q->fetch(PDO::FETCH_ASSOC);
        if(!$asset||!hash_equals(internal_asset_version($asset),$input['version']??''))throw new RuntimeException('Asset changed or is unavailable. Refresh and try again.');
        $fields=json_decode($asset['custom_fields']??'{}',true)?:[];$return=$fields['return_stock']??[];
        $ledgerInstalled = old_stock_ledger_installed($pdo);
        if ($ledgerInstalled && $action !== 'return' && $return) {
            $savedReturn = old_stock_ledger_cycle($pdo, $id, $company, max(1, (int)($return['cycle'] ?? 1)));
            if ($savedReturn) $return = json_decode($savedReturn['return_details'], true, 512, JSON_THROW_ON_ERROR);
        }
        if(empty($fields['old_stock_assignment'])&&($return['reassigned_from']??'')==='old_stock_in')$fields['old_stock_assignment']=['source'=>'old_stock_in','assigned_on'=>$return['reassigned_on']??'','company'=>$return['returned_from_company']??$company,'employee'=>$return['assigned_to']??[]];
        $source=match($context['source_module']??''){'it_clearance'=>'it_clearance','asset_condition'=>'asset_condition',default=>'internal_transfer'};
        $active=in_array($return['state']??'',['available','repair'],true);
        $employee=null;
        $latest=$pdo->prepare("SELECT JSON_UNQUOTE(JSON_EXTRACT(internal_transfer_details,'$.handover_date')) FROM transfer_history WHERE JSON_VALID(internal_transfer_details) AND JSON_UNQUOTE(JSON_EXTRACT(internal_transfer_details,'$.asset_id'))=? ORDER BY id DESC LIMIT 1");$latest->execute([(string)$id]);$last_date=$latest->fetchColumn();
        if($last_date && $date<$last_date)throw new InvalidArgumentException('Date cannot precede the last recorded device movement.');
        if($action==='return'){
            $before=$source==='it_clearance'&&!empty($context['previous_holder'])?$context['previous_holder']:internal_asset_holder($fields);
            if(!$before&&in_array($fields['allocation_scope']??'',['department','office'],true))$before=['kind'=>$fields['allocation_scope'],'emp_id'=>'','name'=>$fields['allocation_scope']==='office'?get_factory_names()[$company].' — All':($fields['allocation_department']??'Department'),'designation'=>'','department'=>$fields['allocation_department']??'','section'=>$fields['allocation_section']??''];
            $stockInHand=$source==='asset_condition'&&strcasecmp(trim((string)$asset['present_condition']),'Stock in Hand')===0;
            if($active||(!$stockInHand&&(!$before||strcasecmp($asset['present_condition']??'','In Stock')===0)))throw new RuntimeException('Only a currently assigned employee, department or office device can be returned.');
            $state=$input['state']??'';$condition=$input['condition']??'';$location=trim($input['location']??'');
            if(!in_array($state,['available','repair'],true)||!in_array($condition,['Working','Needs Repair','Damaged'],true)||!$location||strlen($location)>150)throw new InvalidArgumentException('Select status, condition and a stock location.');
            if($state==='available'&&$condition!=='Working')throw new InvalidArgumentException('A damaged or faulty device must stay Under Repair.');
            $purchase_keys=['purchased_for_user','purchased_for_user_id','purchased_for_user_designation','purchased_for_dept','purchased_for_user_section','purchased_for_user_company'];
            $procurement=$return['procurement_assignment']??array_intersect_key($fields,array_flip($purchase_keys));
            $legacy_archive=$return['legacy_regular_stock_archive']??null;
            $componentDetails = array_intersect_key($return, array_flip([
                'component_id','component_code','component_type','component_type_name','extracted_from_asset_id','extracted_from_tag','spec_label',
            ]));
            $return=['state'=>$state,'condition'=>$condition,'location'=>$location,'returned_on'=>$date,'previous_holder'=>$before,'cycle'=>(int)($return['cycle']??0)+1,'note'=>$note,'procurement_assignment'=>$procurement,'asset_emp_id'=>$asset['emp_id'],'previous_condition'=>$asset['present_condition'],'source_module'=>$source,'returned_from_company'=>$company];
            $return += $componentDetails;
            if($source==='it_clearance'){$return['clearance']=$context['clearance'];$fields['it_clearance']=$context['clearance'];unset($fields['clearance_pending']);}
            if($legacy_archive!==null)$return['legacy_regular_stock_archive']=$legacy_archive;
            $after=return_stock_identity($return);
            // Keep the original purchaser in the live asset as well as the immutable return snapshot.
            foreach($procurement as $key=>$value)if(!isset($fields[$key])||$fields[$key]==='')$fields[$key]=$value;
            foreach(['existing_user','existing_user_name','existing_user_id','existing_user_designation','existing_dept','existing_section','existing_user_email','existing_user_joining_date'] as $key)$fields[$key]='';
            $fields['allocation_scope']='stock';
            $condition_value='In Stock';$asset_emp_id=null;
        }else{
            if(!$active)throw new RuntimeException('This device is no longer available in Old Stock In.');
            if($date<($return['returned_on']??''))throw new InvalidArgumentException('Action date cannot be before the return date.');
            $before=return_stock_identity($return);
            if($action==='release'){
                if($return['state']!=='repair')throw new RuntimeException('Only Under Repair devices can be marked available.');
                $return['state']='available';$return['condition']='Working';$return['available_on']=$date;$after=return_stock_identity($return);$condition_value='In Stock';$asset_emp_id=null;
            }else{
                if($return['state']!=='available')throw new RuntimeException('Repair must be completed before reassigning this device.');
                $employee=find_company_employee($pdo,$company,trim($input['employee_id']??''),true);
                $after=['emp_id'=>(string)$employee['emp_id'],'name'=>$employee['name'],'designation'=>$employee['designation']??'','department'=>$employee['department']??'','section'=>$employee['section']??'','email'=>$employee['email']??'','date_of_joining'=>$employee['date_of_joining']??null];
                $fields=array_merge($fields,$return['procurement_assignment']??[],['existing_user'=>$after['name'],'existing_user_name'=>$after['name'],'existing_user_id'=>$after['emp_id'],'existing_user_designation'=>$after['designation'],'existing_dept'=>$after['department'],'existing_section'=>$after['section'],'existing_company'=>$company,'existing_user_email'=>$after['email'],'existing_user_joining_date'=>$after['date_of_joining'],'purchase_for'=>$after['name'],'allocation_scope'=>'employee','old_user'=>$return['previous_holder']['name']??($fields['old_user']??''),'assign_date'=>$date]);
                $return['state']='reassigned';$return['reassigned_on']=$date;$return['assigned_to']=$after;$return['reassigned_from']='old_stock_in';$fields['old_stock_assignment']=['source'=>'old_stock_in','assigned_on'=>$date,'company'=>$company,'employee'=>$after];$condition_value='Running';$asset_emp_id=$return['asset_emp_id']??null;

            }
        }
        if ($preview) {
            if ($own) $pdo->commit(); else $pdo->exec('RELEASE SAVEPOINT old_stock_action');
            return ['tag'=>$asset['purbani_serial_number'],'recipient'=>$after['name'],'employee_id'=>$after['emp_id'],'date'=>$date,'note'=>$note];
        }
        $componentId = (int)($return['component_id'] ?? 0);
        if ($componentId && $action !== 'release') {
            [$expected, $next] = $action === 'reassign'
                ? ['old_stock', 'assigned_employee'] : ['assigned_employee', 'old_stock'];
            $component = $pdo->prepare('UPDATE asset_components SET current_status=?, updated_at=NOW()
                WHERE id=? AND old_stock_asset_id=? AND company_code=? AND current_status=?');
            $component->execute([$next, $componentId, $id, $company, $expected]);
            if ($component->rowCount() !== 1) {
                throw new RuntimeException('The tracked component status changed. Refresh and try again.');
            }
        }
        $op = null;
        if (is_file(__DIR__ . '/operation_audit_helper.php')) {
            require_once __DIR__ . '/operation_audit_helper.php';
            $op = inventory_current_operator($pdo);
            $fields['last_updated_by'] = $op;
            if ($action === 'reassign') {
                $fields['assigned_by'] = $op;
            }
        }
        $fields['return_stock']=$return;
        $pdo->prepare('UPDATE assets SET custom_fields=?,present_condition=?,emp_id=?,updated_at=NOW() WHERE id=?')->execute([json_encode($fields,JSON_UNESCAPED_UNICODE|JSON_THROW_ON_ERROR),$condition_value,$asset_emp_id,$id]);

        $event=['event'=>$action==='return'&&$source==='it_clearance'?'it_clearance_return':'return_stock_'.$action,'asset_id'=>$id,'item_name'=>$asset['item_name'],'brand_model'=>$asset['brand_model'],'hardware_serial'=>$asset['prd_serial_number'],'from'=>$before,'to'=>$after,'previous_holder'=>$return['previous_holder']??null,'handover_date'=>$date,'note'=>$note,'condition'=>$return['condition'],'location'=>$return['location'],'source_module'=>$action==='return'?$source:'old_stock_in','destination_module'=>$action==='reassign'?'employee':'old_stock_in','cycle'=>$return['cycle']??1];
        if ($op !== null) {
            $event['performed_by'] = $op;
        }
        if($action==='return'&&$source==='it_clearance')$event['clearance']=$context['clearance'];
        $event['category_id'] = (int)$asset['category_id'];
        $pdo->prepare('INSERT INTO transfer_history (transfer_date,transfer_datetime,from_company_code,to_location,category,purbani_serial_number,serial_no,emp_id,internal_transfer_details) VALUES (NOW(),NOW(),?,?,?,?,?,?,?)')->execute([$company,$company,$asset['slug'],$asset['purbani_serial_number'],(int)($asset['serial_no']??0),$_SESSION['emp_id']??'0',json_encode($event,JSON_UNESCAPED_UNICODE|JSON_THROW_ON_ERROR)]);
        $historyId = (int)$pdo->lastInsertId();
        if (function_exists('inventory_record_operation')) {
            inventory_record_operation($pdo, [
                'company_code' => $company,
                'module' => 'old_stock',
                'action' => $action,
                'target_type' => 'asset',
                'target_id' => $id,
                'target_tag' => (string)$asset['purbani_serial_number'],
                'recipient_emp_id' => (string)($after['emp_id'] ?? ''),
                'recipient_name' => (string)($after['name'] ?? ''),
                'summary' => "Old Stock {$action} on {$asset['purbani_serial_number']}" . (!empty($after['name']) ? " ({$after['name']})" : ''),
            ]);
        }
        if ($ledgerInstalled) {
            $returnId = old_stock_ledger_save($pdo, $id, (int)$asset['category_id'], $company, $return,
                $action === 'return' ? (string)($_SESSION['emp_id'] ?? '') : null);
            if ($action === 'reassign') {
                old_stock_ledger_issue($pdo, $returnId, $id, (int)$asset['category_id'], $company, $event, $historyId);
            }
        }
        if($own)$pdo->commit();else $pdo->exec('RELEASE SAVEPOINT old_stock_action');
        return null;
    }catch(Throwable $e){if($pdo->inTransaction()){if($own)$pdo->rollBack();else{$pdo->exec('ROLLBACK TO SAVEPOINT old_stock_action');$pdo->exec('RELEASE SAVEPOINT old_stock_action');}}throw $e;}
}
