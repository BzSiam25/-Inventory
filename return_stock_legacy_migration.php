<?php
// One-time detachment of rows created by the previous return-stock implementation.
// Original rows are archived on the asset before removal. Existing purchases are untouched.
function detach_legacy_return_stock($pdo):array{
 $columns=$pdo->query('SHOW COLUMNS FROM stock_in')->fetchAll(PDO::FETCH_COLUMN);
 if(!in_array('returned_asset_id',$columns,true))return ['devices'=>0,'stock_rows'=>0,'stock_out_rows'=>0];
 $own=!$pdo->inTransaction();if($own)$pdo->beginTransaction();$result=['devices'=>0,'stock_rows'=>0,'stock_out_rows'=>0];
 try{
  $ids=$pdo->query('SELECT DISTINCT returned_asset_id FROM stock_in WHERE returned_asset_id IS NOT NULL ORDER BY returned_asset_id')->fetchAll(PDO::FETCH_COLUMN);
  foreach($ids as $id){
   $q=$pdo->prepare('SELECT id,custom_fields FROM assets WHERE id=? FOR UPDATE');$q->execute([$id]);$asset=$q->fetch(PDO::FETCH_ASSOC);
   if(!$asset)throw new RuntimeException('Legacy returned-stock record has no matching asset; migration stopped.');
   $fields=json_decode($asset['custom_fields']??'{}',true,512,JSON_THROW_ON_ERROR);if(empty($fields['return_stock']))throw new RuntimeException('Legacy stock link has no return history; migration stopped.');
   $q=$pdo->prepare('SELECT * FROM stock_in WHERE returned_asset_id=? FOR UPDATE');$q->execute([$id]);$rows=$q->fetchAll(PDO::FETCH_ASSOC);if(!$rows)continue;
   $q=$pdo->prepare("SELECT * FROM stock_out WHERE remarks LIKE ? OR remarks LIKE ? FOR UPDATE");$q->execute(['Reassigned from Return Stock In | Asset #'.(int)$id.' | %','Reassigned from Return Transfer Stock In | Asset #'.(int)$id.' | %']);$outs=$q->fetchAll(PDO::FETCH_ASSOC);
   $fields['return_stock']['legacy_regular_stock_archive']=['stock_in'=>$rows,'stock_out'=>$outs,'detached_at'=>gmdate('c')];
   unset($fields['return_stock']['stock_in_id'],$fields['return_stock']['product_id']);
   $pdo->prepare('UPDATE assets SET custom_fields=?,updated_at=NOW() WHERE id=?')->execute([json_encode($fields,JSON_UNESCAPED_UNICODE|JSON_THROW_ON_ERROR),$id]);
   foreach($rows as $row){
    $available=in_array(strtolower(trim($row['present_status']??'')),['in stock','available',''],true)?max(0,(int)$row['quantity']):0;
    if($available){$pdo->prepare('UPDATE products SET current_stock=GREATEST(0,current_stock-?) WHERE id=?')->execute([$available,$row['product_id']]);$pdo->prepare('UPDATE branch_stocks SET current_stock=GREATEST(0,current_stock-?) WHERE product_id=? AND company_name=?')->execute([$available,$row['product_id'],$row['company_code']]);}
    $pdo->prepare('DELETE FROM stock_in WHERE id=? AND returned_asset_id=?')->execute([$row['id'],$id]);$result['stock_rows']++;
   }
   foreach($outs as $row){$pdo->prepare('DELETE FROM stock_out WHERE id=?')->execute([$row['id']]);$result['stock_out_rows']++;}
   $result['devices']++;
  }
  if($own)$pdo->commit();return $result;
 }catch(Throwable $e){if($own&&$pdo->inTransaction())$pdo->rollBack();throw $e;}
}
