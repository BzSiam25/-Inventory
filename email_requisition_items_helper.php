<?php
require_once __DIR__.'/email_requisition_storage.php';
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
    $parent=email_storage_parent($pdo,$req_id,true);$stored=email_storage_items($pdo,$req_id);$existing=[];foreach($stored as $row)$existing[(int)$row['id']]=$row;
    $next=(int)$parent['next_item_id'];$result=[];$keep=[];
    foreach($items as $item){
        $id=(int)($item['id']??0);$details=null;
        if($id){if(!isset($existing[$id])||isset($keep[$id]))throw new RuntimeException('Email item unavailable or belongs to another requisition.');
            $details=$existing[$id]['fulfillment_details']??null;$progress=json_decode($details??'{}',true)?:[];
            if(in_array($progress['status']??'pending',['created','handed_over'],true)&&strcasecmp(trim($existing[$id]['suggested_email']),$item['suggested_email'])!==0)throw new RuntimeException('A created email request cannot be renamed.');
        }else{if($next>=1000000)throw new RuntimeException('Email item revision limit reached.');$id=1000000000000+(int)$parent['id']*1000000+$next++;}
        $keep[$id]=true;$result[]=['id'=>$id,'requisition_id'=>$req_id,'suggested_email'=>$item['suggested_email'],'group_access'=>$item['group_access'],'justification'=>$item['justification'],'fulfillment_details'=>$details];
    }
    foreach($existing as $id=>$row)if(!isset($keep[$id])&&((json_decode($row['fulfillment_details']??'{}',true)?:[])['status']??'pending')!=='pending')throw new RuntimeException('Email requests with progress cannot be removed.');
    $pdo->prepare('UPDATE email_requisition SET items_json=?,next_item_id=? WHERE requisition_id=?')->execute([json_encode($result,JSON_UNESCAPED_UNICODE|JSON_THROW_ON_ERROR),$next,$req_id]);
}
