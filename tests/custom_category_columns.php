<?php
if(PHP_SAPI!=='cli')exit;
session_set_save_handler(fn()=>true,fn()=>true,fn()=>'',fn()=>true,fn()=>true,fn()=>0);session_start();
require __DIR__.'/../config.php';require_once __DIR__.'/../custom_columns_helper.php';
function column_check($ok,$message){if(!$ok)throw new RuntimeException($message);}
$_SESSION=['logged_in'=>true,'role'=>'super_admin','is_super_admin'=>true,'factory_name'=>'HO','emp_id'=>'column-fixture'];
ensure_custom_columns_table($pdo);
foreach(['assets','categories','custom_columns'] as $table){$q=$pdo->prepare('SELECT ENGINE FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME=?');$q->execute([$table]);column_check($q->fetchColumn()==='InnoDB','Rollback required: '.$table);}
$pdo->beginTransaction();try{
    $token='column-check-'.bin2hex(random_bytes(5));$table=str_replace('-','_',$token);
    $pdo->prepare('INSERT INTO categories(name,slug,short_name,status,icon_class) VALUES (?,?,?,\'active\',\'fas fa-tags\')')->execute([$token,$token,'CCHECK']);$category=(int)$pdo->lastInsertId();$ids=[];
    foreach(['HO','KTL'] as $company){$pdo->prepare('INSERT INTO assets(category_id,company_code,item_name,purbani_serial_number,custom_fields) VALUES (?,?,?,?,?)')->execute([$category,$company,$token,$company.'-'.$token,json_encode(['purchased_for_user_id'=>'000123','laser_type'=>'Saved laser value'])]);$ids[$company]=(int)$pdo->lastInsertId();}
    InventoryCompanyScope::$active=true;InventoryCompanyScope::$aliases=['HO','Head Office'];InventoryCompanyScope::$employee='column-fixture';
    $_SESSION=['logged_in'=>true,'role'=>'admin','is_admin'=>true,'factory_name'=>'HO','emp_id'=>'column-fixture'];
    [$ok,$message]=add_custom_column($pdo,$table,'Purchase for User ID','text','HO','purchase_for');column_check($ok,$message);
    $columns=array_column(get_custom_columns($pdo,$table,'HO'),null,'column_name');column_check(isset($columns['purchased_for_user_id']),'Canonical user ID field missing from registry.');
    column_check($columns['purchased_for_user_id']['position_after']==='purchase_for','Field placement lost.');
    $html=render_custom_entry_fields($pdo,$table,'HO');column_check(str_contains($html,'name="purchased_for_user_id"')&&str_contains($html,'Purchase for User ID'),'Field not shown on Add Asset.');
    [$ok,$message]=add_custom_column($pdo,$table,'Purchased for User ID','text','HO');column_check($ok,$message);
    $columns=get_custom_columns($pdo,$table,'HO');column_check(count($columns)===1,'Alias created duplicate ID fields.');
    $read=function(int $id)use($pdo){$q=$pdo->prepare('SELECT custom_fields FROM assets WHERE id=?');$q->execute([$id]);return json_decode($q->fetchColumn(),true);};
    column_check($read($ids['HO'])['purchased_for_user_id']==='000123','Adding field erased existing user ID.');
    [$ok,$message]=add_custom_column($pdo,$table,'Laser Type','text','HO');column_check($ok,$message);column_check($read($ids['HO'])['laser_type']==='Saved laser value','Re-adding field erased existing custom data.');
    $_POST=['purchased_for_user_id'=>'000456','laser_type'=>'Laser'];$saved=collect_custom_post($pdo,$table,'HO');column_check($saved['purchased_for_user_id']==='000456'&&$saved['laser_type']==='Laser','Posted values or leading zeros lost.');
    foreach(['Brand Model','Company Code','Old Stock Assignment','Stock In ID'] as $label){[$ok]=add_custom_column($pdo,$table,$label,'text','HO');column_check(!$ok,'Protected/rendered field accepted: '.$label);}
    [$ok]=add_custom_column($pdo,'laptop','Purchase for User ID','text','HO');column_check(!$ok,'Existing Laptop standard field duplicated.');
    [$ok,$message]=add_custom_column($pdo,$table,'Processor','text','HO');column_check($ok,$message);column_check(str_contains(render_custom_entry_fields($pdo,$table,'HO'),'name="processor"'),'Missing generic specification field cannot be added.');
    $physical = $pdo->query("SHOW COLUMNS FROM assets LIKE 'processor'")->fetchColumn();
    if ($physical) {
        $fresh = $pdo->prepare('INSERT INTO assets (category_id, company_code, purbani_serial_number, custom_fields) VALUES (?, ?, ?, ?)');
        $fresh->execute([$category, 'HO', 'HO-new-' . $token, json_encode(['processor' => 'Custom processor'])]);
        $freshId = (int)$pdo->lastInsertId();
        $pdo->prepare("UPDATE assets SET custom_fields = JSON_SET(custom_fields, '$.processor', ?) WHERE id = ?")
            ->execute(['Updated custom processor', $freshId]);
        $check = $pdo->prepare('SELECT processor, custom_fields FROM assets WHERE id = ?');
        $check->execute([$freshId]);
        $row = $check->fetch(PDO::FETCH_ASSOC);
        column_check($row['processor'] === null && json_decode($row['custom_fields'], true)['processor'] === 'Updated custom processor',
            'A scoped custom field with a built-in name was written to a physical column.');
    }
    InventoryCompanyScope::$active=false;column_check($read($ids['KTL'])['purchased_for_user_id']==='000123'&&$read($ids['KTL'])['laser_type']==='Saved laser value','Another company changed.');
    $pdo->rollBack();echo "PASS: missing generic fields added/rendered/collected, ID alias deduplicated, existing values retained, standard/provenance keys protected, Laptop unchanged and company isolation. Fixtures rolled back.\n";
}catch(Throwable $e){InventoryCompanyScope::$active=false;if($pdo->inTransaction())$pdo->rollBack();throw $e;}
