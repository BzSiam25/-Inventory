<?php
// Email requisition aggregate: one parent row holds ordered accounts, people and progress events.
function ensure_email_requisition_storage(PDO $pdo): void {
    static $ready=[];$key=spl_object_id($pdo);if(isset($ready[$key]))return;
    $columns=$pdo->query('SHOW COLUMNS FROM email_requisition')->fetchAll(PDO::FETCH_COLUMN);
    $changes=[];foreach(['items_json'=>'LONGTEXT NULL','beneficiaries_json'=>'LONGTEXT NULL','progress_history_json'=>'LONGTEXT NULL','next_item_id'=>'INT UNSIGNED NOT NULL DEFAULT 1'] as $name=>$type)if(!in_array($name,$columns,true))$changes[]="ADD COLUMN $name $type";
    if($changes)$pdo->exec('ALTER TABLE email_requisition '.implode(', ',$changes));
    $ready[$key]=true;
}
function email_storage_parent(PDO $pdo,string $req,bool $lock=false): array {
    $q=$pdo->prepare('SELECT * FROM email_requisition WHERE requisition_id=?'.($lock?' FOR UPDATE':''));$q->execute([$req]);$row=$q->fetch(PDO::FETCH_ASSOC);
    if(!$row)throw new RuntimeException('Email requisition unavailable.');return $row;
}
function email_storage_items(PDO $pdo,string $req,bool $lock=false): array {
    $row=email_storage_parent($pdo,$req,$lock);
    if($row['items_json']!==null)return json_decode($row['items_json'],true,512,JSON_THROW_ON_ERROR);
    return empty($row['suggested_email'])?[]:[['id'=>1000000000000+(int)$row['id']*1000000,'requisition_id'=>$req,'suggested_email'=>$row['suggested_email'],'group_access'=>$row['group_access']??'','justification'=>$row['justification']??'','fulfillment_details'=>null]];
}
function email_storage_people(PDO $pdo,string $req): array {
    $row=email_storage_parent($pdo,$req);
    if($row['beneficiaries_json']!==null)return json_decode($row['beneficiaries_json'],true,512,JSON_THROW_ON_ERROR);
    return empty($row['beneficiary_emp_id'])?[]:[['requisition_id'=>$req,'beneficiary_emp_id'=>$row['beneficiary_emp_id'],'beneficiary_name'=>$row['beneficiary_name'],'beneficiary_designation'=>$row['beneficiary_designation'],'beneficiary_dept'=>$row['beneficiary_dept'],'beneficiary_section'=>$row['beneficiary_section'],'employee_status'=>$row['emp_status'],'employee_join_date'=>$row['emp_join_date']]];
}
function email_storage_save_people(PDO $pdo,string $req,array $people): void {
    if(!$pdo->inTransaction())throw new RuntimeException('Email changes require a transaction.');
    email_storage_parent($pdo,$req,true);$stored=[];$seen=[];
    foreach($people as $b){$id=(string)$b['emp_id'];if(isset($seen[$id]))throw new InvalidArgumentException('Duplicate beneficiary.');$seen[$id]=true;
        $stored[]=['requisition_id'=>$req,'employee_status'=>$b['status'],'employee_join_date'=>$b['join_date'],'beneficiary_emp_id'=>$id,'beneficiary_name'=>$b['name'],'beneficiary_designation'=>$b['designation'],'beneficiary_dept'=>$b['dept'],'beneficiary_section'=>$b['section']];}
    $pdo->prepare('UPDATE email_requisition SET beneficiaries_json=? WHERE requisition_id=?')->execute([json_encode($stored,JSON_UNESCAPED_UNICODE|JSON_THROW_ON_ERROR),$req]);
}
function email_storage_all_items(PDO $pdo): array {
    $rows=[];foreach($pdo->query('SELECT * FROM email_requisition ORDER BY id')->fetchAll(PDO::FETCH_ASSOC) as $parent){
        $items=$parent['items_json']!==null?json_decode($parent['items_json'],true,512,JSON_THROW_ON_ERROR):email_storage_items($pdo,$parent['requisition_id']);
        foreach($items as $item)$rows[]=$item;
    }return $rows;
}
function email_storage_find_item(PDO $pdo,int $id,?string $req=null,bool $lock=false): ?array {
    if($req!==null){foreach(email_storage_items($pdo,$req,$lock) as $item)if((int)$item['id']===$id)return $item;return null;}
    foreach(email_storage_all_items($pdo) as $item)if((int)$item['id']===$id)return $lock?email_storage_find_item($pdo,$id,$item['requisition_id'],true):$item;return null;
}
function email_storage_progress(PDO $pdo,string $req,int $id,array $details): void {
    if(!$pdo->inTransaction())throw new RuntimeException('Email progress changes require a transaction.');
    $items=email_storage_items($pdo,$req,true);$found=false;
    foreach($items as &$item)if((int)$item['id']===$id){$item['fulfillment_details']=json_encode($details,JSON_UNESCAPED_UNICODE|JSON_THROW_ON_ERROR);$found=true;}unset($item);
    if(!$found)throw new RuntimeException('Email request unavailable.');
    $pdo->prepare('UPDATE email_requisition SET items_json=? WHERE requisition_id=?')->execute([json_encode($items,JSON_UNESCAPED_UNICODE|JSON_THROW_ON_ERROR),$req]);
}
function email_storage_linked_account(PDO $pdo,int $account,?int $exclude=null): bool {
    $parents=$pdo->query('SELECT * FROM email_requisition ORDER BY id FOR UPDATE')->fetchAll(PDO::FETCH_ASSOC);
    foreach($parents as $parent){$items=$parent['items_json']!==null?json_decode($parent['items_json'],true,512,JSON_THROW_ON_ERROR):email_storage_items($pdo,$parent['requisition_id']);
        foreach($items as $item){if($exclude!==null&&(int)$item['id']===$exclude)continue;$d=json_decode($item['fulfillment_details']??'{}',true)?:[];if((int)($d['email_info_id']??0)===$account)return true;}
    }return false;
}
function email_storage_event(PDO $pdo,string $req,string $company,array $event): void {
    if(!$pdo->inTransaction())throw new RuntimeException('Email history changes require a transaction.');
    $parent=email_storage_parent($pdo,$req,true);$events=json_decode($parent['progress_history_json']??'[]',true,512,JSON_THROW_ON_ERROR)?:[];
    $actor=$_SESSION['name']??$_SESSION['emp_id']??'Administrator';$at=date('Y-m-d H:i:s');
    $events[]=['id'=>$events?max(array_column($events,'id'))+1:1,'emp_id'=>$_SESSION['emp_id']??'0','user_name'=>$actor,'created_at'=>$at,'description'=>json_encode($event,JSON_UNESCAPED_UNICODE|JSON_THROW_ON_ERROR)];
    $pdo->prepare('UPDATE email_requisition SET progress_history_json=? WHERE requisition_id=?')->execute([json_encode($events,JSON_UNESCAPED_UNICODE|JSON_THROW_ON_ERROR),$req]);
    // The shared site audit remains independent of email request storage.
    $pdo->prepare("INSERT INTO user_logs(emp_id,user_name,role,company_code,action_type,description,ip_address) VALUES (?,?,?,?,'Email Progress',?,?)")->execute([$_SESSION['emp_id']??'0',$actor,is_super_admin()?'Super Admin':'Company Admin',$company,json_encode($event,JSON_UNESCAPED_UNICODE|JSON_THROW_ON_ERROR),$_SERVER['REMOTE_ADDR']??null]);
}
