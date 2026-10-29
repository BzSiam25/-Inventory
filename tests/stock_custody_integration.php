<?php
if(PHP_SAPI!=='cli')exit;
require __DIR__.'/../config.php';require __DIR__.'/../stock_availability_helper.php';
$pdo->beginTransaction();try{
 $token='STOCK-CUSTODY-'.bin2hex(random_bytes(6));$category=$pdo->query('SELECT id FROM categories LIMIT 1')->fetchColumn();
 $row=['id'=>987654321,'company_code'=>'HO','quantity'=>1,'present_status'=>'In Stock','details_status'=>'completed','purchase_for_user'=>'Intended recipient','purchased_for_user_id'=>'123','assigned_employee_id'=>'123','purbani_serial_number'=>$token,'prd_serial_number'=>$token.'-HW'];
 $result=stock_rows_with_custody($pdo,[$row]);if(stock_unit_availability($result[0])['available']!==1)throw new RuntimeException('Beneficiary or stale pending-save ID mistaken for actual assignment');
 $pdo->prepare("INSERT INTO assets(category_id,company_code,item_name,purbani_serial_number,prd_serial_number,present_condition,custom_fields) VALUES (?,'HO',?,?,?,'Running',?)")->execute([$category,$token,$token,$token.'-HW',json_encode(['existing_user'=>'Actual recipient','existing_user_id'=>'456'])]);
 $result=stock_rows_with_custody($pdo,[$row]);if(stock_unit_availability($result[0])['available']!==0)throw new RuntimeException('Actually issued device still available');
 $row['details_status']='pending';$result=stock_rows_with_custody($pdo,[$row]);if(stock_unit_availability($result[0])['available']!==0)throw new RuntimeException('Pending unit visible');
 $pdo->rollBack();echo "PASS: completed receipt with intended user is available; actual issued asset and pending units are excluded. Fixtures rolled back.\n";
}catch(Throwable $e){if($pdo->inTransaction())$pdo->rollBack();fwrite(STDERR,$e->getMessage());exit(1);}
