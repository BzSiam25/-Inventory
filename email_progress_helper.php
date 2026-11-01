<?php
function ensure_email_progress_schema($pdo):void {
 $columns=$pdo->query('SHOW COLUMNS FROM email_requisition_items')->fetchAll(PDO::FETCH_COLUMN);
 if(!in_array('fulfillment_details',$columns,true))$pdo->exec('ALTER TABLE email_requisition_items ADD COLUMN fulfillment_details LONGTEXT NULL');
}
function email_progress_states():array{return ['pending'=>'Waiting','in_progress'=>'Waiting','created'=>'Created','handed_over'=>'Handed Over','blocked'=>'Blocked','cancelled'=>'Cancelled'];}
function email_progress_version(array $item):string{return hash('sha256',json_encode([$item['id'],$item['requisition_id'],$item['suggested_email'],$item['group_access']??'',$item['justification']??'',$item['fulfillment_details']??null]));}
function email_progress_summary(array $items):array {
 $counts=array_fill_keys(array_keys(email_progress_states()),0);foreach($items as $item){$d=$item['progress']??json_decode($item['fulfillment_details']??'{}',true)?:[];$state=$d['status']??'pending';$counts[isset($counts[$state])?$state:'pending']++;}
 $active=count($items)-$counts['cancelled'];$done=$counts['handed_over'];
 $label=$active===0&&$items?'Cancelled':($active>0&&$done===$active?'Completed':($done>0?'Partially Completed':($counts['created']>0?'In Progress':($counts['blocked']>0?'Blocked':'Waiting'))));
 return ['status'=>$label,'total'=>count($items),'active'=>$active,'counts'=>$counts,'completed'=>$done];
}
function email_progress_beneficiaries($pdo,array $parent):array {
 $q=$pdo->prepare('SELECT beneficiary_emp_id emp_id,beneficiary_name name,beneficiary_designation designation,beneficiary_dept department,beneficiary_section section FROM email_requisition_beneficiaries WHERE requisition_id=? ORDER BY id');$q->execute([$parent['requisition_id']]);$rows=$q->fetchAll(PDO::FETCH_ASSOC);
 if(!$rows&&!empty($parent['beneficiary_emp_id']))$rows=[['emp_id'=>$parent['beneficiary_emp_id'],'name'=>$parent['beneficiary_name']??'','designation'=>$parent['beneficiary_designation']??'','department'=>$parent['beneficiary_dept']??'','section'=>$parent['beneficiary_section']??'']];return $rows;
}
// Resolve a display beneficiary only from an explicit link, a single request beneficiary,
// or an exact existing directory-email match. Never guess by row order or name.
function email_progress_display_beneficiary(array $item,array $beneficiaries,array $accounts):?array {
    if(!empty($item['progress']['beneficiary']['emp_id']))return $item['progress']['beneficiary'];
    if(count($beneficiaries)===1)return $beneficiaries[0];
    $email=strtolower(trim($item['suggested_email']??''));if($email!==''&&strpos($email,'@')===false)$email.='@purbanigroup.com';
    $matches=[];foreach($accounts as $account){if(strtolower(trim($account['email']??''))!==$email)continue;foreach($beneficiaries as $person)if(!empty($account['emp_id'])&&(string)$account['emp_id']===(string)$person['emp_id'])$matches[(string)$person['emp_id']]=$person;}
    return count($matches)===1?array_values($matches)[0]:null;
}
function email_progress_request_people(array $item,array $people,int $index,int $item_count):array {
    // Same saved requisition ordering/cardinality used by the email print view.
    if(count($people)===1||$item_count===1)return $people;
    return isset($people[$index])?[$people[$index]]:$people;
}
function get_email_progress_snapshot($pdo,string $req):array {
 $q=$pdo->prepare('SELECT requisition_id,company_name,req_date,requested_by,beneficiary_emp_id,beneficiary_name,beneficiary_designation,beneficiary_dept,beneficiary_section FROM email_requisition WHERE requisition_id=? LIMIT 1');$q->execute([$req]);$parent=$q->fetch(PDO::FETCH_ASSOC);
 if(!$parent||!check_company_access($parent['company_name']?:'HO'))throw new RuntimeException('Requisition unavailable or company access denied.');
 $company=$parent['company_name']?:'HO';$can_edit=is_super_admin()||is_company_admin();
 if($can_edit){require_once __DIR__.'/email_directory_sync.php';sync_email_directory_progress($pdo,$company);}
 $q=$pdo->prepare('SELECT id,requisition_id,suggested_email,group_access,justification,fulfillment_details FROM email_requisition_items WHERE requisition_id=? ORDER BY id');$q->execute([$req]);$items=$q->fetchAll(PDO::FETCH_ASSOC);
 foreach($items as &$item){$item['version']=email_progress_version($item);$item['progress']=json_decode($item['fulfillment_details']??'{}',true)?:['status'=>'pending'];unset($item['fulfillment_details']);}unset($item);
 $beneficiaries=email_progress_beneficiaries($pdo,$parent);
 $names=get_factory_names();$owners=[];
 $q=$pdo->prepare('SELECT id,email,emp_id,name FROM email_info WHERE company=? OR company=? ORDER BY email');$q->execute([$company,$names[$company]??$company]);$directory_accounts=$q->fetchAll(PDO::FETCH_ASSOC);
 foreach($items as $index=>&$item){$item['display_beneficiaries']=email_progress_request_people($item,$beneficiaries,$index,count($items));$item['display_beneficiary']=count($item['display_beneficiaries'])===1?$item['display_beneficiaries'][0]:null;}unset($item);
 if($can_edit){$q=$pdo->prepare('SELECT emp_id,name,designation,department,section FROM employee_info WHERE company=? OR company=? ORDER BY name');$q->execute([$company,$names[$company]??$company]);$owners=$q->fetchAll(PDO::FETCH_ASSOC);}
 $accounts=$can_edit?$directory_accounts:[];
 $q=$pdo->prepare("SELECT id,emp_id,user_name,created_at,description FROM user_logs WHERE action_type='Email Progress' AND company_code=? AND JSON_UNQUOTE(JSON_EXTRACT(IF(JSON_VALID(description),description,'{}'),'$.requisition_id'))=? ORDER BY id DESC LIMIT 100");$q->execute([$company,$req]);$history=[];
 foreach($q->fetchAll(PDO::FETCH_ASSOC) as $event){$d=json_decode($event['description'],true)?:[];$history[]=['id'=>$event['id'],'actor'=>$event['user_name']?:$event['emp_id'],'at'=>$event['created_at'],'item_id'=>$d['item_id']??'','email'=>$d['requested_email']??'','from'=>$d['before']['status']??'pending','to'=>$d['after']['status']??'pending','note'=>$d['after']['note']??''];}
 return ['success'=>true,'requisition'=>$parent,'company'=>$company,'can_edit'=>$can_edit,'items'=>$items,'summary'=>email_progress_summary($items),'beneficiaries'=>$beneficiaries,'owners'=>$owners,'accounts'=>$accounts,'history'=>$history,'states'=>email_progress_states()];
}
function update_email_progress($pdo,string $req,int $item_id,array $input):void {
 if(!is_super_admin()&&!is_company_admin())throw new RuntimeException('Only an administrator can update email progress.');
 $own=!$pdo->inTransaction();if($own)$pdo->beginTransaction();
 try{
 $q=$pdo->prepare('SELECT * FROM email_requisition WHERE requisition_id=? LIMIT 1 FOR UPDATE');$q->execute([$req]);$parent=$q->fetch(PDO::FETCH_ASSOC);$company=($parent['company_name']??'')?:'HO';
 if(!$parent||!check_company_access($company))throw new RuntimeException('Company access denied.');
 $q=$pdo->prepare('SELECT * FROM email_requisition_items WHERE id=? AND requisition_id=? FOR UPDATE');$q->execute([$item_id,$req]);$item=$q->fetch(PDO::FETCH_ASSOC);
 if(!$item||!hash_equals(email_progress_version($item),$input['version']??''))throw new RuntimeException('This request changed. Refresh and try again.');
 $before=json_decode($item['fulfillment_details']??'{}',true)?:['status'=>'pending'];$from=$before['status']??'pending';$state=$input['status']??'';
 $transitions=['pending'=>['pending','in_progress','blocked','cancelled'],'in_progress'=>['in_progress','created','blocked','cancelled'],'blocked'=>['blocked','in_progress','cancelled'],'created'=>['created','handed_over'],'handed_over'=>['handed_over'],'cancelled'=>['cancelled','pending']];
 if(!in_array($state,$transitions[$from]??[],true))throw new InvalidArgumentException('Invalid status transition. Start work before marking the account created.');
 $note=trim($input['note']??'');if(strlen($note)>1000||in_array($state,['blocked','cancelled'],true)&&$note==='')throw new InvalidArgumentException('Enter a reason for blocked/cancelled requests. Keep notes within 1000 characters.');
 $names=get_factory_names();$owner_id=trim($input['owner_emp_id']??'');$owner_name=trim($input['owner_name']??'');$owner=[];
 if(strlen($owner_id)>50||strlen($owner_name)>150)throw new InvalidArgumentException('Responsible person name or ID is too long.');
 if($owner_id!==''&&$owner_name===''){$q=$pdo->prepare('SELECT name FROM employee_info WHERE emp_id=? AND (company=? OR company=?) LIMIT 1');$q->execute([$owner_id,$company,$names[$company]??$company]);$owner_name=(string)($q->fetchColumn()?:'');}
 if($owner_id!==''||$owner_name!==''){if($owner_id===''||$owner_name==='')throw new InvalidArgumentException('Enter both responsible person name and employee ID.');$owner=['emp_id'=>$owner_id,'name'=>$owner_name];}
 if(!in_array($state,['pending','cancelled'],true)&&!$owner)throw new InvalidArgumentException('Enter the responsible IT person name and employee ID.');
 $beneficiary_id=trim($input['beneficiary_emp_id']??'');$beneficiary=[];foreach(email_progress_beneficiaries($pdo,$parent) as $person){if((string)$person['emp_id']===$beneficiary_id)$beneficiary=$person;}
 if($beneficiary_id!==''&&!$beneficiary)throw new InvalidArgumentException('Choose a beneficiary from this requisition.');
 $after=array_merge($before,['status'=>$state,'owner'=>$owner?:null,'beneficiary'=>$beneficiary?:null,'note'=>$note]);
 if(in_array($state,['created','handed_over'],true)){
  if(!$beneficiary)throw new InvalidArgumentException('Choose the person receiving this email account.');
  $account_id=(int)($input['email_info_id']??0);$q=$pdo->prepare('SELECT id,email,company,emp_id FROM email_info WHERE id=? FOR UPDATE');$q->execute([$account_id]);$account=$q->fetch(PDO::FETCH_ASSOC);
  if(!$account||!in_array(strtolower(trim($account['company'])),[strtolower($company),strtolower($names[$company]??$company)],true))throw new InvalidArgumentException('Select an existing Email Info account in this company.');
  if(!empty($account['emp_id'])&&(string)$account['emp_id']!==(string)$beneficiary['emp_id'])throw new InvalidArgumentException('This email account belongs to a different employee.');
  if(!empty($before['email_info_id'])&&(int)$before['email_info_id']!==$account_id)throw new InvalidArgumentException('A created account link cannot be replaced.');
  $q=$pdo->prepare("SELECT id FROM email_requisition_items WHERE id<>? AND JSON_UNQUOTE(JSON_EXTRACT(IF(JSON_VALID(fulfillment_details),fulfillment_details,'{}'),'$.email_info_id'))=? LIMIT 1 FOR UPDATE");$q->execute([$item_id,(string)$account_id]);if($q->fetchColumn())throw new RuntimeException('This account is already linked to another email request.');
  $date=$input['account_created_on']??'';$parsed=DateTimeImmutable::createFromFormat('!Y-m-d',$date);if(!$parsed||$parsed->format('Y-m-d')!==$date||$date>date('Y-m-d'))throw new InvalidArgumentException('Enter a valid account creation date, today or earlier.');
  $after['email_info_id']=$account_id;$after['actual_email']=$account['email'];$after['account_created_on']=$date;
  if($state==='handed_over'){$handover=$input['handed_over_on']??'';$parsed=DateTimeImmutable::createFromFormat('!Y-m-d',$handover);if(!$parsed||$parsed->format('Y-m-d')!==$handover||$handover<$date||$handover>date('Y-m-d'))throw new InvalidArgumentException('Enter a handover date on/after creation and no later than today.');$after['handed_over_on']=$handover;}
 }
 $after['updated_at']=date('Y-m-d H:i:s');$after['updated_by']=(string)($_SESSION['emp_id']??'');
 $pdo->prepare('UPDATE email_requisition_items SET fulfillment_details=? WHERE id=? AND requisition_id=?')->execute([json_encode($after,JSON_UNESCAPED_UNICODE|JSON_THROW_ON_ERROR),$item_id,$req]);
 $event=['requisition_id'=>$req,'item_id'=>$item_id,'requested_email'=>$item['suggested_email'],'before'=>$before,'after'=>$after];
 $pdo->prepare("INSERT INTO user_logs(emp_id,user_name,role,company_code,action_type,description,ip_address) VALUES (?,?,?,?,'Email Progress',?,?)")->execute([$_SESSION['emp_id']??'0',$_SESSION['name']??$_SESSION['emp_id']??'Admin',is_super_admin()?'Super Admin':'Company Admin',$company,json_encode($event,JSON_UNESCAPED_UNICODE|JSON_THROW_ON_ERROR),$_SERVER['REMOTE_ADDR']??null]);
 if($own)$pdo->commit();
 }catch(Throwable $e){if($own&&$pdo->inTransaction())$pdo->rollBack();throw $e;}
}
