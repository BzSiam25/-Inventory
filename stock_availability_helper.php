<?php
// Procurement beneficiary is not custody until pending unit details are completed.
function stock_unit_availability(array $row): array {
    if(!empty($row['returned_asset_id']))return ['label'=>'Return Stock (separate)','available'=>0];
    $status=strtolower(trim((string)($row['present_status']??'')));
    $quantity=max(0,(int)($row['quantity']??0));
    if(strpos($status,'assigned')!==false)return ['label'=>'Assigned','available'=>0];
    if(!in_array($status,['','in stock','available'],true))return ['label'=>$row['present_status']??'Unavailable','available'=>0];
    if(strtolower(trim((string)($row['details_status']??'')))==='pending')return ['label'=>'Pending Details','available'=>0];
    // Purchase beneficiary is intent; only a real issue/current asset is custody.
    $assigned=array_key_exists('_has_assigned_asset',$row)?(bool)$row['_has_assigned_asset']:trim((string)($row['assigned_employee_id']??''))!=='';
    if($assigned)return ['label'=>'Assigned','available'=>0];
    return ['label'=>'In Stock','available'=>$quantity];
}

function stock_rows_with_custody($pdo,array $rows):array {
    if(!$rows)return [];
    $companies=array_values(array_unique(array_map(fn($r)=>strtoupper(trim($r['company_code']?:($r['consignee_company']??''))),$rows)));
    $ph=implode(',',array_fill(0,count($companies),'?'));
    $q=$pdo->prepare("SELECT company_code,purbani_serial_number,prd_serial_number,present_condition,custom_fields FROM assets WHERE UPPER(TRIM(company_code)) IN ($ph) AND delete_flag=0 AND scrap_flag=0 AND transfer_flag=0");$q->execute($companies);
    $tags=[];$hardware=[];$sources=[];
    $valid=fn($v)=>$v!==''&&!in_array(strtoupper($v),['N/A','NA','NONE','NULL','0','-'],true);
    foreach($q->fetchAll(PDO::FETCH_ASSOC) as $asset){$f=json_decode($asset['custom_fields']??'{}',true)?:[];
        if(($f['allocation_scope']??'')==='stock'||in_array($f['return_stock']['state']??'',['available','repair'],true))continue;
        if(strcasecmp(trim($asset['present_condition']??''),'In Stock')===0&&trim($f['existing_user']??$f['existing_user_name']??'')==='')continue;
        $company=strtoupper(trim($asset['company_code']));$tag=strtolower(trim($asset['purbani_serial_number']??''));$sn=strtolower(trim($asset['prd_serial_number']??''));
        if($valid($tag))$tags[$company.'|'.$tag]=true;if($valid($sn))$hardware[$company.'|'.$sn]=true;
        if(!empty($f['source_stock_in_id']))$sources[(int)$f['source_stock_in_id']]=true;
    }
    foreach($rows as &$row){$company=strtoupper(trim($row['company_code']?:($row['consignee_company']??'')));$tag=strtolower(trim($row['purbani_serial_number']??''));$sn=strtolower(trim($row['prd_serial_number']??''));$row['_has_assigned_asset']=isset($sources[(int)($row['id']??0)])||($valid($tag)&&isset($tags[$company.'|'.$tag]))||($valid($sn)&&isset($hardware[$company.'|'.$sn]));}unset($row);
    return $rows;
}
