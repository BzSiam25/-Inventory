<?php
function preserve_assigned_stock_purchase($pdo,array $stock,string $company,string $assetTag,string $hardware): void {
    $where=[];$params=[$company];
    if($assetTag!==''){$where[]='purbani_serial_number=?';$params[]=$assetTag;}
    if($hardware!==''&&!in_array(strtolower($hardware),['n/a','na','0','-'])){$where[]='prd_serial_number=?';$params[]=$hardware;}
    if(!$where)return;
    $q=$pdo->prepare('SELECT id,custom_fields,unit_price FROM assets WHERE company_code=? AND delete_flag=0 AND ('.implode(' OR ',$where).') ORDER BY id DESC LIMIT 2');$q->execute($params);$assets=$q->fetchAll(PDO::FETCH_ASSOC);
    if(count($assets)!==1)throw new RuntimeException('Cannot uniquely link the assigned asset to its purchase record.');
    $asset=$assets[0];$custom=json_decode($asset['custom_fields']??'{}',true)?:[];$custom['stock_in_id']=(int)$stock['id'];
    $price=(float)($stock['unit_price']??0);if($price<=0&&(float)($stock['total_cost']??0)>0&&$stock['quantity']>0)$price=(float)$stock['total_cost']/(int)$stock['quantity'];
    $pdo->prepare('UPDATE assets SET custom_fields=?,unit_price=CASE WHEN unit_price IS NULL OR unit_price=0 THEN ? ELSE unit_price END WHERE id=?')->execute([json_encode($custom,JSON_UNESCAPED_UNICODE|JSON_THROW_ON_ERROR),$price,$asset['id']]);
}
