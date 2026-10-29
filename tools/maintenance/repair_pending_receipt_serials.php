<?php
if(PHP_SAPI!=='cli'){http_response_code(404);exit;}
require __DIR__.'/../../config.php';require __DIR__.'/../../requisition_vendor_helper.php';
$req=$argv[1]??'';$item=(int)($argv[2]??0);$raw=$argv[3]??'';
if(!$req||!$item||!$raw)exit("Usage: php repair_pending_receipt_serials.php REQUISITION ITEM_ID comma-separated-serials\n");
$pdo->beginTransaction();try{
 $q=$pdo->prepare("SELECT * FROM stock_in WHERE requisition_id=? AND requisition_item_id=? AND details_status='pending' ORDER BY id FOR UPDATE");$q->execute([$req,$item]);$rows=$q->fetchAll(PDO::FETCH_ASSOC);
 if(!$rows)throw new RuntimeException('No pending units found.');$serials=requisition_unit_serials($raw,count($rows));$ids=array_column($rows,'id');$ph=implode(',',array_fill(0,count($ids),'?'));
 $q=$pdo->prepare("SELECT serial_no FROM requisition_items WHERE requisition_id=? AND id=? FOR UPDATE");$q->execute([$req,$item]);$old_list=$q->fetchColumn();if($old_list===false)throw new RuntimeException('Item does not belong to this requisition.');
 foreach($serials as $serial){$q=$pdo->prepare("SELECT COUNT(*) FROM stock_in WHERE LOWER(TRIM(prd_serial_number))=? AND id NOT IN ($ph)");$q->execute(array_merge([strtolower($serial)],$ids));if($q->fetchColumn())throw new RuntimeException('A serial already exists in another stock unit.');$q=$pdo->prepare('SELECT COUNT(*) FROM assets WHERE delete_flag=0 AND LOWER(TRIM(prd_serial_number))=?');$q->execute([strtolower($serial)]);if($q->fetchColumn())throw new RuntimeException('A serial already belongs to an active asset.');}
 $backup=__DIR__.'/../../database/backups/pending-serial-repair-'.gmdate('Ymd-His').'-'.bin2hex(random_bytes(3)).'.json';
 if(file_put_contents($backup,json_encode(['requisition'=>$req,'item'=>$item,'original_item_serials'=>$old_list,'original_units'=>$rows,'replacement_serials'=>$serials],JSON_PRETTY_PRINT|JSON_UNESCAPED_UNICODE|JSON_THROW_ON_ERROR))===false)throw new RuntimeException('Could not archive original rows.');
 foreach($rows as $index=>$row){$old=trim($row['prd_serial_number']??'');$copied_tag=trim($row['unique_id']??'')===''&&trim($row['purbani_serial_number']??'')===$old;
  $q=$pdo->prepare("UPDATE stock_in SET prd_serial_number=?,product_prd_serial_number=?,purbani_serial_number=?,sl_no=? WHERE id=? AND details_status='pending'");$q->execute([$serials[$index],$serials[$index],$copied_tag?'':$row['purbani_serial_number'],$copied_tag?null:$row['sl_no'],$row['id']]);
 }
 $pdo->prepare('UPDATE requisition_items SET serial_no=? WHERE id=? AND requisition_id=?')->execute([implode(', ',$serials),$item,$req]);
 $pdo->commit();echo 'Corrected '.count($rows).' pending unit serials in receipt order. Original rows archived locally; no employee, quantity or invoice changes.'.PHP_EOL;
}catch(Throwable $e){if($pdo->inTransaction())$pdo->rollBack();fwrite(STDERR,$e->getMessage().PHP_EOL);exit(1);}
