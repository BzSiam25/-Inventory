<?php
require_once __DIR__ . '/../stock_catalog_helper.php';
if(PHP_SAPI!=='cli')exit;
require __DIR__.'/../config.php';require __DIR__.'/../return_stock_legacy_migration.php';
$pdo->beginTransaction();
try{
 $token='RETURN-DETACH-'.bin2hex(random_bytes(5));$cat=$pdo->query('SELECT id FROM categories LIMIT 1')->fetchColumn();
 $product = stock_catalog_product($pdo, $token, 'Test', 'Quantity Only');
 $pdo->prepare("INSERT INTO branch_stocks(product_id,company_name,current_stock) VALUES (?,'HO',2)")->execute([$product]);
 $pdo->prepare("INSERT INTO assets(category_id,company_code,item_name,custom_fields) VALUES (?,'HO',?,?)")->execute([$cat,$token,json_encode(['return_stock'=>['state'=>'available','product_id'=>$product]])]);$asset=(int)$pdo->lastInsertId();
 $pdo->prepare("INSERT INTO stock_in(product_id,quantity,company_code,present_status,returned_asset_id) VALUES (?,1,'HO','In Stock',?)")->execute([$product,$asset]);
 $pdo->prepare("INSERT INTO stock_in(product_id,quantity,company_code,present_status) VALUES (?,1,'HO','In Stock')")->execute([$product]);$normal=(int)$pdo->lastInsertId();
 $pdo->prepare("INSERT INTO stock_out(product_id,quantity,out_date,emp_id,remarks,company_code) VALUES (?,1,CURRENT_DATE,'0',?,'HO')")->execute([$product,'Reassigned from Return Transfer Stock In | Asset #'.$asset.' | test']);
 detach_legacy_return_stock($pdo);
 $q=$pdo->prepare('SELECT COUNT(*) FROM stock_in WHERE id=?');$q->execute([$normal]);if((int)$q->fetchColumn()!==1)throw new RuntimeException('Regular purchase removed');
 $q=$pdo->prepare('SELECT current_stock FROM stock_catalog WHERE id=?');$q->execute([$product]);if((int)$q->fetchColumn()!==1)throw new RuntimeException('Balance not corrected');
 $q=$pdo->prepare('SELECT custom_fields FROM assets WHERE id=?');$q->execute([$asset]);$f=json_decode($q->fetchColumn(),true);if(count($f['return_stock']['legacy_regular_stock_archive']['stock_in'])!==1||count($f['return_stock']['legacy_regular_stock_archive']['stock_out'])!==1)throw new RuntimeException('Archive missing');
 if(detach_legacy_return_stock($pdo)['devices']!==0)throw new RuntimeException('Migration not idempotent');
 $pdo->rollBack();echo "PASS: legacy detachment archives old links, corrects only return balances, preserves regular purchases and is idempotent. All changes rolled back.\n";
}catch(Throwable $e){if($pdo->inTransaction())$pdo->rollBack();fwrite(STDERR,$e->getMessage());exit(1);}
