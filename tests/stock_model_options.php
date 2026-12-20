<?php
require_once __DIR__ . '/../stock_catalog_helper.php';
if (PHP_SAPI !== 'cli') exit;
chdir(dirname(__DIR__));
session_set_save_handler(fn()=>true,fn()=>true,fn()=>'',fn()=>true,fn()=>true,fn()=>0);
session_start();
$_SESSION=['logged_in'=>true,'is_super_admin'=>true,'role'=>'super_admin','emp_id'=>'stock-model-test'];
require 'config.php';
$mode=$argv[1]??'assets';
foreach(['categories','branch_stocks','stock_in','assets'] as $table){
    $query=$pdo->prepare('SELECT ENGINE FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME=?');$query->execute([$table]);
    if($query->fetchColumn()!=='InnoDB')throw new RuntimeException('Rollback test requires InnoDB: '.$table);
}
$pdo->beginTransaction();
$prefix='MODELTEST-'.bin2hex(random_bytes(4));
$category=strtolower($prefix);
$pdo->prepare("INSERT INTO categories(name,slug,icon_class) VALUES (?,?,'fas fa-box')")->execute([$prefix,$category]);
$categoryId=(int)$pdo->lastInsertId();
$product = stock_catalog_product($pdo, $prefix, $category, 'Quantity Only');
$ids=[];
foreach(['ready','assigned','pending','custody','returned','zero','other-company'] as $case){
    $company=$case==='other-company'?'OTHER':'HO';
    $pdo->prepare('INSERT INTO stock_in(product_id,quantity,company_code,consignee_company,brand_model,purbani_serial_number,prd_serial_number,present_status,details_status) VALUES (?,?,?,?,?,?,?,?,?)')
        ->execute([$product,$case==='zero'?0:1,$company,'HO',$prefix.'-'.$case,$prefix.'-'.$case,$prefix.'-'.$case.'-HW',$case==='assigned'?'Assigned':'In Stock',$case==='pending'?'Pending':'completed']);
    $ids[$case]=(int)$pdo->lastInsertId();
}
$pdo->prepare("INSERT INTO assets(category_id,company_code,item_name,purbani_serial_number,prd_serial_number,present_condition,custom_fields) VALUES (?,'HO',?,?,?,'Running',?)")
    ->execute([$categoryId,$prefix,$prefix.'-custody',$prefix.'-custody-HW',json_encode(['existing_user'=>'Assigned User','source_stock_in_id'=>$ids['custody']])]);
$assetId=(int)$pdo->lastInsertId();
$pdo->prepare('UPDATE stock_in SET returned_asset_id=? WHERE id=?')->execute([$assetId,$ids['returned']]);
$_GET=['company'=>'HO','category'=>$category];
ob_start();
register_shutdown_function(static function()use($pdo,$mode,$ids,$prefix){
    $body=ob_get_clean();
    if($pdo->inTransaction())$pdo->rollBack();
    $data=json_decode($body,true);
    $rows=$mode==='assets'?($data['items']??[]):$data;
    $actual=array_map(static fn($row)=>(int)($row['stock_in_id']??$row['id']),is_array($rows)?$rows:[]);
    if($actual!==[$ids['ready']]){fwrite(STDERR,'FAIL: available model options '.$body);exit(1);}
    if ($mode === 'assets' && ($rows[0]['stock_asset_tag'] ?? null) !== $prefix . '-ready') {
        fwrite(STDERR, 'FAIL: available stock did not expose its recorded Purbani tag.');
        exit(1);
    }
    echo 'PASS: '.$mode.' API includes only ready stock for the correct company and dynamic category. Assigned, custody, pending, returned and zero units excluded. Fixtures rolled back.'.PHP_EOL;
});
include $mode==='assets'?'get_stock_in_assets.php':'get_stock_in_items.php';
