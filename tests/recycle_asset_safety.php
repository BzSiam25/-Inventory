<?php
if(PHP_SAPI!=='cli')exit;
require __DIR__.'/../config.php';require __DIR__.'/../recycle_asset_safety.php';
$pdo->beginTransaction();
try{
 $cat=$pdo->query("SELECT id FROM categories WHERE slug='laptop' LIMIT 1")->fetchColumn();$tag='RECYCLE-TEST-'.bin2hex(random_bytes(6));
 $sql="INSERT INTO assets(category_id,company_code,unique_code,serial_no,purbani_serial_number,item_name,delete_flag) VALUES (?,'HO','LP',?,?,?,?)";
 $q=$pdo->prepare($sql);$q->execute([$cat,9000001,$tag,'Test',1]);$old=(int)$pdo->lastInsertId();$q->execute([$cat,9000002,$tag,'Test',0]);$active=(int)$pdo->lastInsertId();
 $blocked=false;try{assert_recycle_restore_has_no_active_conflict($pdo,[$tag]);}catch(RuntimeException $e){$blocked=true;}if(!$blocked)throw new RuntimeException('Conflicting restore not blocked');
 $q=$pdo->prepare('DELETE FROM assets WHERE delete_flag=1 AND purbani_serial_number=?');$q->execute([$tag]);$q=$pdo->prepare('SELECT COUNT(*) FROM assets WHERE id=? AND delete_flag=0');$q->execute([$active]);if((int)$q->fetchColumn()!==1)throw new RuntimeException('Active device deleted');
 $pdo->prepare('UPDATE assets SET delete_flag=1 WHERE id=?')->execute([$active]);assert_recycle_restore_has_no_active_conflict($pdo,[$tag]);
 if(get_next_category_serial_no($pdo,'laptop','HO')<=9000002)throw new RuntimeException('Archived serial reused');
 $pdo->rollBack();echo "PASS: active serial conflict blocked, permanent deletion preserves current device, nonconflicting restore allowed, archived tags reserved. Fixtures rolled back.\n";
}catch(Throwable $e){if($pdo->inTransaction())$pdo->rollBack();fwrite(STDERR,$e->getMessage());exit(1);}
