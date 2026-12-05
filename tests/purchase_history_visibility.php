<?php
if(PHP_SAPI!=='cli')exit;
require __DIR__.'/../purchase_history_visibility_helper.php';
$c=require __DIR__.'/../config/database.php';$pdo=new PDO('mysql:host='.$c['host'].';port='.$c['port'].';dbname='.$c['database'].';charset=utf8mb4',$c['username'],$c['password'],[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION]);
$role='admin';$allowed='HO';
function is_super_admin(){return $GLOBALS['role']==='super';}
function is_company_admin(){return $GLOBALS['role']==='admin';}
function check_company_access($company){return is_super_admin()||$company===$GLOBALS['allowed'];}
$_SESSION=['emp_id'=>'history-rollback-test'];ensure_purchase_history_visibility_schema($pdo);
$pdo->beginTransaction();try{
 $tag='QA-HISTORY-'.bin2hex(random_bytes(8));
 $pdo->prepare("INSERT INTO assets (category_id, company_code, item_name, purbani_serial_number)
     SELECT id, 'HO', 'QA Laptop', ? FROM categories WHERE slug='laptop'")->execute([$tag]);
 $assetId=(int)$pdo->lastInsertId();
 $pdo->prepare("INSERT INTO products (product_name, category, current_stock, tracking_type, unit_price)
     VALUES (?, 'laptop', 1, 'Serialized Asset', 100)")->execute([$tag]);
 $productId=(int)$pdo->lastInsertId();
 $pdo->prepare("INSERT INTO stock_in (product_id, quantity, company_code, present_status) VALUES (?, 1, 'HO', 'In Stock')")->execute([$productId]);
 $rows=['asset'=>$assetId, 'stock_in'=>(int)$pdo->lastInsertId()];
foreach(['asset'=>'assets','stock_in'=>'stock_in'] as $source=>$table){
 $fixture=$pdo->prepare("SELECT * FROM $table WHERE id=?");
 $fixture->execute([$rows[$source]]);$row=$fixture->fetch(PDO::FETCH_ASSOC);if(!$row)throw new RuntimeException('Missing receipt fixture');
 $id=(int)$row['id'];$before=hash('sha256',json_encode($row));
 change_purchase_history_visibility($pdo,$source,$id,false);
 $q=$pdo->prepare('SELECT COUNT(*) FROM purchase_history_hidden WHERE source_type=? AND source_id=?');$q->execute([$source,$id]);if((int)$q->fetchColumn()!==1)throw new RuntimeException('History not hidden');
 change_purchase_history_visibility($pdo,$source,$id,false);$q->execute([$source,$id]);if((int)$q->fetchColumn()!==1)throw new RuntimeException('Duplicate delete marker');
 $allowed='OTHER';try{change_purchase_history_visibility($pdo,$source,$id,true);throw new LogicException('Cross-company restore accepted');}catch(RuntimeException $e){}$allowed='HO';
 $role='viewer';try{change_purchase_history_visibility($pdo,$source,$id,true);throw new LogicException('Viewer restore accepted');}catch(RuntimeException $e){}$role='admin';
 change_purchase_history_visibility($pdo,$source,$id,true);$q->execute([$source,$id]);if((int)$q->fetchColumn()!==0)throw new RuntimeException('Restore failed');
 $after=$pdo->query("SELECT * FROM $table WHERE id=$id")->fetch(PDO::FETCH_ASSOC);if(hash('sha256',json_encode($after))!==$before)throw new RuntimeException('Inventory source changed');
}
$pdo->rollBack();echo "PASS: delete/restore, repeat delete, role/company guards; asset and stock rows unchanged. Marker changes rolled back.\n";
}catch(Throwable $e){if($pdo->inTransaction())$pdo->rollBack();fwrite(STDERR,$e->getMessage());exit(1);}
