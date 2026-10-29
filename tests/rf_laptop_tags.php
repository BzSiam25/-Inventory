<?php
if(PHP_SAPI!=='cli')exit;
require __DIR__.'/../config.php';
if(get_shortname_for_category($pdo,'RF Laptop')!=='RFLP'||get_shortname_for_category($pdo,'rf_laptop')!=='RFLP'||get_shortname_for_category($pdo,'Laptop')!=='LP')throw new RuntimeException('Incorrect prefix');
$pdo->beginTransaction();try{
 $category=$pdo->query("SELECT id FROM categories WHERE slug='laptop' LIMIT 1")->fetchColumn();$company='RFTEST'.bin2hex(random_bytes(3));
 $pdo->prepare("INSERT INTO assets(category_id,company_code,unique_code,serial_no,purbani_serial_number,item_name) VALUES (?,?,'LP',900,?,'Laptop')")->execute([$category,$company,$company.'-LP-900']);
 if(get_next_category_serial_no($pdo,'RF Laptop',$company)!==1)throw new RuntimeException('RF sequence incorrectly shares LP numbers');
 $pdo->prepare("INSERT INTO assets(category_id,company_code,unique_code,serial_no,purbani_serial_number,item_name,delete_flag) VALUES (?,?,'RFLP',3,?,'RF Laptop',1)")->execute([$category,$company,$company.'-RFLP-3']);
 if(get_next_category_serial_no($pdo,'RF Laptop',$company)!==4)throw new RuntimeException('Archived RF sequence not reserved');
 $pdo->rollBack();echo "PASS: RF tag uses RFLP with an independent sequence and reserves archived numbers. Fixtures rolled back.\n";
}catch(Throwable $e){if($pdo->inTransaction())$pdo->rollBack();fwrite(STDERR,$e->getMessage());exit(1);}
