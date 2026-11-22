<?php
require_once __DIR__.'/config.php';require_once __DIR__.'/office_transfer_helper.php';require_once __DIR__.'/asset_old_stock_helper.php';
header('Content-Type: application/json; charset=utf-8');header('Cache-Control: no-store, private');
try{
    $id=(int)($_GET['asset_id']??0);
    $q=$pdo->prepare('SELECT id,company_code,custom_fields FROM assets WHERE id=? AND delete_flag=0 AND scrap_flag=0');$q->execute([$id]);$asset=$q->fetch(PDO::FETCH_ASSOC);
    if(!$asset||!check_company_access($asset['company_code']))throw new RuntimeException('Device not found in your company.');
    $fields=json_decode($asset['custom_fields']??'{}',true)?:[];
    $result=get_internal_asset_usage($pdo,$id,$asset['company_code']);
    try{$result['purchase_origin']=office_purchase_origin($fields,$asset);}catch(RuntimeException $e){$result['purchase_origin']=[];}
    $result['old_stock_assignment']=asset_old_stock_assignment($asset);
    $result['clearance']=$fields['it_clearance']??null;
    echo json_encode($result,JSON_HEX_TAG|JSON_HEX_AMP|JSON_HEX_APOS|JSON_HEX_QUOT);
}catch(Throwable $e){http_response_code(404);echo json_encode(['success'=>false,'message'=>$e->getMessage()]);}
