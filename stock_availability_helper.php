<?php
// Procurement beneficiary is not custody until pending unit details are completed.
function stock_unit_availability(array $row): array {
    if(!empty($row['returned_asset_id']))return ['label'=>'Return Stock (separate)','available'=>0];
    $status=strtolower(trim((string)($row['present_status']??'')));
    $quantity=max(0,(int)($row['quantity']??0));
    if(strpos($status,'assigned')!==false)return ['label'=>'Assigned','available'=>0];
    if(!in_array($status,['','in stock','available'],true))return ['label'=>$row['present_status']??'Unavailable','available'=>0];
    if(($row['details_status']??'')==='pending')return ['label'=>'Pending Details','available'=>0];
    foreach(['purchase_for_user','purchased_for_user_id','assigned_employee_id'] as $key){
        $value=trim((string)($row[$key]??''));
        if($value!==''&&!in_array(strtoupper($value),['0','N/A','NA','NONE','NULL','-'],true))return ['label'=>'Assigned','available'=>0];
    }
    return ['label'=>'In Stock','available'=>$quantity];
}
