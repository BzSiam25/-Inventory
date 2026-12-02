<?php
if(PHP_SAPI!=='cli')exit;
require __DIR__.'/../purchase_history_search_helper.php';
$c=require __DIR__.'/../config/database.php';
$pdo=new PDO('mysql:host='.$c['host'].';port='.$c['port'].';dbname='.$c['database'].';charset=utf8mb4',$c['username'],$c['password'],[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,PDO::ATTR_EMULATE_PREPARES=>false]);
$fixture=['product_name'=>'Laptop','brand_model'=>'ThinkPad','category_name'=>'Laptop','company_code'=>'HO','asset_tag'=>'HO-LP-09','serial_no'=>'SN-901_ABC','requisition_id'=>'HO-Requisition-2026-07','purchase_from'=>'Star Tech','challan_no'=>'INV-50%','custom_data'=>'Employee Test User 12345','search_metadata'=>'UNIQUE-42 ExtraSerial-888','comments'=>'Office equipment','raw_id'=>'19','purchase_date'=>'2026-11-03','warranty_period'=>'12 months','present_condition'=>'Running','quantity'=>'1','unit_price'=>'100.00','total_cost'=>'100.00'];
$select=[];$base=[];
foreach($fixture as $key=>$value){$select[]=':fixture_'.$key.' AS '.$key;$base[':fixture_'.$key]=$value;}
$sql='SELECT COUNT(*) FROM (SELECT '.implode(',',$select).') u';
foreach(['ExtraSerial-888'=>1,'9'=>1,'0'=>1,'sn-901'=>1,'HO-LP-09'=>1,'HO-Requisition-2026-07'=>1,'requisition-2026-08'=>0,'thinkpad STAR'=>1,'test user'=>1,'2026-11'=>1,'50%'=>1,'901_ABC'=>1,'missing'=>0,'Laptop missing'=>0,'XYZ%'=>0,'901XABC'=>0,''=>1] as $term=>$expected){
    $filter=purchase_history_search_filter((string)$term);
    $stmt=$pdo->prepare($sql.($filter['sql']!==''?' WHERE '.$filter['sql']:''));$stmt->execute(array_merge($base,$filter['params']));
    if((int)$stmt->fetchColumn()!==$expected)throw new RuntimeException('Search case failed: '.$term);
}
echo "PASS: native prepares, serials, requisition numbers, zero, partial/case-insensitive multiword search, dates and literal wildcard characters. No database records changed.\n";
