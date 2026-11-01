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
foreach(['asset'=>'assets','stock_in'=>'stock_in'] as $source=>$table){
 $row=$pdo->query("SELECT * FROM $table WHERE company_code='HO' ORDER BY id LIMIT 1")->fetch(PDO::FETCH_ASSOC);if(!$row)throw new RuntimeException('Missing receipt fixture');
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
