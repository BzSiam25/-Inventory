<?php
function asset_old_stock_assignment(array $asset): ?array {
    $fields=is_array($asset['custom_fields']??null)?$asset['custom_fields']:(json_decode($asset['custom_fields']??'{}',true)?:[]);
    if(($fields['old_stock_assignment']['source']??'')==='old_stock_in')return $fields['old_stock_assignment'];
    $return=$fields['return_stock']??[];
    if(($return['reassigned_from']??'')==='old_stock_in')return ['source'=>'old_stock_in','assigned_on'=>$return['reassigned_on']??'','company'=>$asset['company_code']??'','employee'=>$return['assigned_to']??[]];
    return null;
}
function asset_view_old_stock_sources($pdo,array $records): array {
    $ids=array_values(array_unique(array_filter(array_map(fn($r)=>(int)($r['id']??0),$records))));$sources=[];
    if($ids){$q=$pdo->prepare('SELECT id,company_code,custom_fields FROM assets WHERE id IN ('.implode(',',array_fill(0,count($ids),'?')).')');$q->execute($ids);foreach($q->fetchAll(PDO::FETCH_ASSOC) as $asset)if($source=asset_old_stock_assignment($asset))$sources[(int)$asset['id']]=$source;}
    return array_map(fn($row)=>isset($sources[(int)($row['id']??0)])?['asset_id'=>(int)$row['id']]+$sources[(int)$row['id']]:null,$records);
}
