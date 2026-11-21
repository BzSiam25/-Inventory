<?php
if(PHP_SAPI!=='cli')exit;
require __DIR__.'/../config.php';
function purchase_assert($ok,$message){if(!$ok)throw new RuntimeException($message);}
function purchase_clone($pdo,$table,$row,$changes){unset($row['id']);$row=array_replace($row,$changes);$cols=array_keys($row);$sql='INSERT INTO `'.$table.'` (`'.implode('`,`',$cols).'`) VALUES ('.implode(',',array_fill(0,count($cols),'?')).')';$pdo->prepare($sql)->execute(array_values($row));return (int)$pdo->lastInsertId();}
foreach(['assets','stock_in','stock_in_documents','stock_out','branch_stocks','products'] as $table){
 $engine=$pdo->prepare('SELECT ENGINE FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME=?');$engine->execute([$table]);
 purchase_assert($engine->fetchColumn()==='InnoDB','Run the transactional stock-out migration before testing: '.$table);
}
$pdo->beginTransaction();try{
 $token='PURCHASE-TEST-'.bin2hex(random_bytes(5));
 $asset=$pdo->query('SELECT * FROM assets WHERE delete_flag=0 LIMIT 1')->fetch(PDO::FETCH_ASSOC);
 $stock=$pdo->query("SELECT * FROM stock_in WHERE quantity>0 LIMIT 1")->fetch(PDO::FETCH_ASSOC);
 $doc=$pdo->query("SELECT * FROM stock_in_documents WHERE status='active' LIMIT 1")->fetch(PDO::FETCH_ASSOC);
 purchase_assert($asset&&$stock&&$doc,'Missing stock/document fixtures');
 $stockId=purchase_clone($pdo,'stock_in',$stock,['company_code'=>'HO','consignee_company'=>'HO','quantity'=>2,'unit_price'=>125,'total_cost'=>250,'purbani_serial_number'=>$token,'prd_serial_number'=>$token,'present_status'=>'In Stock']);
 $docId=purchase_clone($pdo,'stock_in_documents',$doc,['stock_in_id'=>$stockId]);
 $ids=[];
 for($unit=0;$unit<2;$unit++){
  $tag=$token.'-'.$unit;$ids[]=purchase_clone($pdo,'assets',$asset,['company_code'=>'HO','purbani_serial_number'=>$tag,'prd_serial_number'=>$tag,'unique_code'=>$tag,'unit_price'=>0,'custom_fields'=>'{}']);
  $_POST=['stock_in_id'=>$stockId,'purbani_serial_number'=>$tag,'prd_serial_number'=>$tag];
  purchase_assert(record_stock_out_assignment($pdo,$stock['product_id'],'HO','purchase-test','Rollback test',$stockId),'Assignment failed');
  $row=$pdo->query('SELECT * FROM stock_in WHERE id='.$stockId)->fetch(PDO::FETCH_ASSOC);
  purchase_assert((int)$row['quantity']===1-$unit,'Availability deduction incorrect');
  purchase_assert($pdo->query('SELECT COUNT(*) FROM stock_in_documents WHERE id='.$docId)->fetchColumn()==1,'Invoice deleted on assignment');
  $saved=$pdo->query('SELECT unit_price,custom_fields FROM assets WHERE id='.end($ids))->fetch(PDO::FETCH_ASSOC);
  purchase_assert((float)$saved['unit_price']===125.0&&json_decode($saved['custom_fields'],true)['stock_in_id']===$stockId,'Price/source link missing');
  $source=file_get_contents(__DIR__.'/../purchase_history.php');preg_match('/\$base_union_sql = "([\s\S]*?)\n";/',$source,$m);$ledger=$pdo->query('SELECT * FROM ('.$m[1].') u WHERE raw_id IN ('.implode(',',$ids).') AND src_type=\'asset\'')->fetchAll(PDO::FETCH_ASSOC);
  $remainingLedger=$pdo->query('SELECT COALESCE(SUM(total_cost),0) FROM ('.$m[1].') u WHERE src_type=\'stock_in\' AND raw_id='.$stockId)->fetchColumn();
  purchase_assert((float)$remainingLedger===125.0*(1-$unit),'Remaining stock duplicated or overstated');
  purchase_assert(count($ledger)===count($ids),'Assigned purchase disappeared');foreach($ledger as $entry)purchase_assert((float)$entry['total_cost']===125.0&&(int)$entry['doc_count']===1,'Ledger price/invoice missing');
 }
 purchase_assert($row['present_status']==='Assigned','Depleted purchase remains available');
 $before=$pdo->query('SELECT COUNT(*) FROM stock_out')->fetchColumn();
 purchase_assert(!record_stock_out_assignment($pdo,$stock['product_id'],'HO','purchase-test','Duplicate test',$stockId),'Same stock consumed twice');
 purchase_assert($before===$pdo->query('SELECT COUNT(*) FROM stock_out')->fetchColumn(),'Rejected assignment left stock-out record');
 $pdo->rollBack();echo "PASS: partial/final assignment, retained invoices, exact purchase links and prices, ledger totals, duplicate rejection. All fixtures rolled back.\n";
}catch(Throwable $e){if($pdo->inTransaction())$pdo->rollBack();throw $e;}
