<?php
function normalize_email_request_items(array $input):array {
    $emails=$input['suggested_email']??[];$groups=$input['group_access']??[];$reasons=$input['justification']??[];$ids=$input['email_item_id']??[];
    if(!is_array($emails)){$emails=[$emails];$groups=[$groups];$reasons=[$reasons];$ids=[0];}
    if(!is_array($groups)||!is_array($reasons)||!is_array($ids))throw new InvalidArgumentException('Invalid email request rows.');
    if(!$emails||count($emails)>100)throw new InvalidArgumentException('Add between 1 and 100 email requests.');
    $result=[];$seen=[];$seen_ids=[];
    foreach(array_values($emails) as $i=>$email){if(!is_scalar($email)||!is_scalar($reasons[$i]??'')||!is_scalar($groups[$i]??''))throw new InvalidArgumentException('Invalid email request fields.');$email=trim((string)$email);$reason=trim((string)($reasons[$i]??''));$group=trim((string)($groups[$i]??''));$id=(int)($ids[$i]??0);
        if($id<0||$email===''||strlen($email)>150||$reason===''||strlen($reason)>60000||strlen($group)>60000)throw new InvalidArgumentException('Each email request needs an address and a reason; check field lengths.');
        $key=strtolower(strpos($email,'@')===false?$email.'@purbanigroup.com':$email);
        if(isset($seen[$key])||($id>0&&isset($seen_ids[$id])))throw new InvalidArgumentException('Duplicate email request.');$seen[$key]=true;$seen_ids[$id]=true;
        $result[]=['id'=>$id,'suggested_email'=>$email,'group_access'=>$group,'justification'=>$reason];
    }return $result;
}
function save_email_request_items($pdo,string $req_id,array $items):void {
    if(!$pdo->inTransaction())throw new RuntimeException('Email item changes require a transaction.');
    $q=$pdo->prepare('SELECT id,fulfillment_details FROM email_requisition_items WHERE requisition_id=? FOR UPDATE');$q->execute([$req_id]);$stored=$q->fetchAll(PDO::FETCH_ASSOC);$existing=array_map('intval',array_column($stored,'id'));$progress=[];foreach($stored as $row)$progress[(int)$row['id']]=json_decode($row['fulfillment_details']??'{}',true)?:[];$keep=[];
    foreach($items as $item){if($item['id']>0){if(!in_array($item['id'],$existing,true))throw new RuntimeException('An email item is unavailable or belongs to another requisition.');if(in_array($progress[$item['id']]['status']??'pending',['created','handed_over'],true)){ $check=$pdo->prepare('SELECT suggested_email FROM email_requisition_items WHERE id=?');$check->execute([$item['id']]);if(strcasecmp(trim($check->fetchColumn()),$item['suggested_email'])!==0)throw new RuntimeException('A created email request cannot be renamed.');}
        $pdo->prepare('UPDATE email_requisition_items SET suggested_email=?,group_access=?,justification=? WHERE id=? AND requisition_id=?')->execute([$item['suggested_email'],$item['group_access'],$item['justification'],$item['id'],$req_id]);$keep[]=$item['id'];}else{$pdo->prepare('INSERT INTO email_requisition_items(requisition_id,suggested_email,group_access,justification) VALUES (?,?,?,?)')->execute([$req_id,$item['suggested_email'],$item['group_access'],$item['justification']]);$keep[]=(int)$pdo->lastInsertId();}}
    foreach(array_diff($existing,$keep) as $id){if(($progress[$id]['status']??'pending')!=='pending')throw new RuntimeException('Email requests with progress cannot be removed.');$pdo->prepare('DELETE FROM email_requisition_items WHERE id=? AND requisition_id=?')->execute([$id,$req_id]);}
}
