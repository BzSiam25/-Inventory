<?php
// Main Stock In: old + new stock per device, company scope per role, no double counting. Fixtures rolled back.
if(PHP_SAPI!=='cli')exit;
session_set_save_handler(fn()=>true,fn()=>true,fn()=>'',fn()=>true,fn()=>true,fn()=>0);session_start();
require __DIR__.'/../config.php';require __DIR__.'/../main_stock_helper.php';
function ms_check($ok,$m){if(!$ok)throw new RuntimeException($m);}
function ms_device(array $snap,string $key):array{foreach($snap['devices'] as $d)if($d['key']===$key)return $d;return ['new'=>0,'old_available'=>0,'old_repair'=>0,'total'=>0,'companies'=>[]];}
$asSuper=function(){InventoryCompanyScope::$active=false;InventoryCompanyScope::$initialized=false;$_SESSION=['logged_in'=>1,'emp_id'=>'ms-super','is_super_admin'=>1,'is_admin'=>1,'role'=>'super_admin','factory_name'=>'HO','auth_source'=>'admin'];};
$asCompany=function(string $company,string $role){InventoryCompanyScope::$initialized=false;InventoryCompanyScope::$active=true;InventoryCompanyScope::$aliases=employee_company_aliases($company);$_SESSION=['logged_in'=>1,'emp_id'=>'ms-user','is_super_admin'=>0,'is_admin'=>$role==='admin'?1:0,'role'=>$role,'factory_name'=>$company,'auth_source'=>'users'];};
$asSuper();
$base=main_stock_snapshot($pdo,main_stock_scope('ALL'));$baseHo=main_stock_snapshot($pdo,main_stock_scope('HO'));
$pdo->beginTransaction();
try{
    $t='MS'.bin2hex(random_bytes(4));
    $pdo->prepare("INSERT INTO products(product_name,category) VALUES (?,'Laptop')")->execute(['Fixture Laptop '.$t]);$product=(int)$pdo->lastInsertId();
    $stock=$pdo->prepare("INSERT INTO stock_in(product_id,quantity,company_code,purbani_serial_number,prd_serial_number,brand_model,present_status,details_status) VALUES (?,?,?,?,?,?,'In Stock','completed')");
    $stock->execute([$product,2,'HO','HO-LP-'.$t.'-A','SN-'.$t.'-A','Fixture Book']);
    $stock->execute([$product,1,'KTL','KTL-LP-'.$t.'-B','SN-'.$t.'-B','Fixture Book']);
    $stock->execute([$product,1,'HO','HO-LP-'.$t.'-OLD','SN-'.$t.'-OLD','Fixture Book']); // same unit also sits in Old Stock In
    $cat=(int)$pdo->query("SELECT id FROM categories WHERE slug='laptop'")->fetchColumn();ms_check($cat>0,'Laptop category missing');
    $asset=$pdo->prepare("INSERT INTO assets(category_id,company_code,unique_code,serial_no,purbani_serial_number,prd_serial_number,item_name,brand_model,custom_fields,present_condition) VALUES (?,?,?,?,?,?,'Laptop','Fixture Book',?,'In Stock')");
    $asset->execute([$cat,'HO',$t,1,'HO-LP-'.$t.'-OLD','SN-'.$t.'-OLD',json_encode(['return_stock'=>['state'=>'available','returned_from_company'=>'HO','returned_on'=>date('Y-m-d')]])]);
    $asset->execute([$cat,'KTL',$t,2,'KTL-LP-'.$t.'-R','SN-'.$t.'-R',json_encode(['return_stock'=>['state'=>'repair','returned_from_company'=>'KTL','returned_on'=>date('Y-m-d')]])]);

    $asSuper();$all=main_stock_snapshot($pdo,main_stock_scope('ALL'));
    $d=ms_device($all,'laptop');$b=ms_device($base,'laptop');
    ms_check($d['new']-$b['new']===3,'New stock should add 2 (HO) + 1 (KTL); the unit also in Old Stock must not be counted twice. Got '.($d['new']-$b['new']));
    ms_check($d['old_available']-$b['old_available']===1&&$d['old_repair']-$b['old_repair']===1,'Old stock available/repair not counted');
    ms_check($d['total']-$b['total']===5,'Device total wrong');
    ms_check($all['totals']['total']-$base['totals']['total']===5,'Overall total wrong');
    ms_check(count($all['companies'])===count(get_factory_names()),'Super Admin should see every company');
    $ho=main_stock_snapshot($pdo,main_stock_scope('HO'));ms_check(ms_device($ho,'laptop')['total']-ms_device($baseHo,'laptop')['total']===3,'Super Admin single-company filter wrong');
    ms_check(!array_filter($ho['items'],fn($i)=>$i['company']!=='HO'),'Single-company view leaked another company');

    foreach(['admin','moderator'] as $role){
        $asCompany('KTL',$role);$scope=main_stock_scope('HO');
        ms_check(array_keys($scope)===['KTL'],ucfirst($role).' could choose another company');
        $k=main_stock_snapshot($pdo,$scope);
        ms_check(!array_filter($k['items'],fn($i)=>$i['company']!=='KTL'),ucfirst($role).' saw another company\'s units');
        ms_check(count($k['companies'])===1&&$k['companies'][0]['code']==='KTL','Company list not limited');
        $kl=ms_device($k,'laptop');ms_check($kl['new']>=1&&$kl['old_repair']>=1,'KTL fixtures missing for '.$role);
        ms_check(!array_filter($k['items'],fn($i)=>str_contains($i['tag'],'HO-LP-'.$t)),'HO fixture visible to KTL '.$role);
    }
    $asSuper();$again=main_stock_snapshot($pdo,main_stock_scope('ALL'));ms_check($again['version']===$all['version'],'Version changes without data change');
    $pdo->prepare("UPDATE stock_in SET quantity=3 WHERE purbani_serial_number=?")->execute(['HO-LP-'.$t.'-A']);
    $changed=main_stock_snapshot($pdo,main_stock_scope('ALL'));ms_check($changed['version']!==$all['version']&&$changed['totals']['total']===$all['totals']['total']+1,'Live version did not follow a stock change');
    echo "PASS: device-wise old+new counts, no double count, Super Admin all/one company, Company Admin & Moderator own company only, live version. Fixtures rolled back.\n";
}finally{if($pdo->inTransaction())$pdo->rollBack();}
