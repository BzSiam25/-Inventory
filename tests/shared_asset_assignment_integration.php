<?php
// Database integration using temporary fixtures, always rolled back.
if (PHP_SAPI !== 'cli') exit;
session_set_save_handler(function(){return true;},function(){return true;},function(){return '';},function(){return true;},function(){return true;},function(){return 0;});
session_start();
require __DIR__.'/../config.php';
require __DIR__.'/../shared_asset_assignment_helper.php';
require __DIR__.'/../shared_asset_transfer_helper.php';
$_SESSION=['logged_in'=>true,'is_admin'=>1,'is_super_admin'=>true,'role'=>'super_admin','factory_name'=>'HO'];
ensure_custom_columns_table($pdo);
ensure_shared_transfer_schema($pdo);
function allocation_check($condition,$message){if(!$condition)throw new RuntimeException($message);}
$pdo->beginTransaction();
try {
    $category=$pdo->query("SELECT id,name FROM categories WHERE status='active' ORDER BY id LIMIT 1")->fetch(PDO::FETCH_ASSOC);
    if(!$category)throw new RuntimeException('No category available for test.');
    $token='ALLOC-TEST-'.bin2hex(random_bytes(6));
    $custom_key='sa_test_'.strtolower(bin2hex(random_bytes(4)));
    $pdo->prepare('INSERT INTO custom_columns (category_slug,company_code,column_name,label,data_type,position_after) VALUES (?,?,?,?,?,?)')->execute(['shared_asset_assignment','HO',$custom_key,'Test allocation field','text','product']);
    allocation_check(apply_custom_column_positions(['select','product','details',$custom_key],[['column_name'=>$custom_key,'position_after'=>'product']])===['select','product',$custom_key,'details'],'Custom position failed');
    $pdo->prepare("INSERT INTO products (product_name,category,current_stock,tracking_type,unit_price) VALUES (?,?,2,'Quantity Only',10)")->execute([$token,$category['name']]);
    $product=(int)$pdo->lastInsertId();
    $pdo->prepare('INSERT INTO branch_stocks (product_id,company_name,current_stock) VALUES (?,\'HO\',2)')->execute([$product]);
    $ids=[];
    $pdo->prepare("INSERT INTO product_requisition (requisition_id,company_name) VALUES (?,'HO')")->execute([$token]);
    $pdo->prepare("INSERT INTO requisition_items (requisition_id,item_name,requested_qty,received_qty,required_for,company_name) VALUES (?,?,2,2,'Head Office All','HO')")->execute([$token,$token]);
    $req_item=(int)$pdo->lastInsertId();
    foreach([1,2] as $number){
        $pdo->prepare("INSERT INTO stock_in (product_id,quantity,company_code,brand_model,purbani_serial_number,prd_serial_number,details_status,present_status,unit_price,total_cost,sr_date) VALUES (?,1,'HO',?,?,?,'completed','In Stock',10,10,CURDATE())")->execute([$product,$token,$token.'-TAG-'.$number,$token.'-HW-'.$number]);
        $ids[]=(int)$pdo->lastInsertId();
        $pdo->prepare('UPDATE stock_in SET requisition_id=?,requisition_item_id=? WHERE id=?')->execute([$token,$req_item,$ids[count($ids)-1]]);
    }
    $pdo->prepare("UPDATE requisition_items SET required_for='IT / Infrastructure / Test room (Shared Asset)' WHERE id=?")->execute([$req_item]);
    allocation_check(assign_stock_to_shared_target($pdo,[$ids[0]],['scope'=>'department','company'=>'HO','department'=>'IT','section'=>'Infrastructure','room'=>'Test room','custom_values'=>[$ids[0]=>[$custom_key=>'Room record']]])===1,'Department assignment failed');
    $pdo->prepare("UPDATE requisition_items SET required_for='Head Office All' WHERE id=?")->execute([$req_item]);
    allocation_check(assign_stock_to_shared_target($pdo,[$ids[1]],['scope'=>'office','company'=>'HO'])===1,'Office assignment failed');
    $q=$pdo->prepare('SELECT custom_fields FROM assets WHERE brand_model=? ORDER BY id');$q->execute([$token]);$assets=$q->fetchAll(PDO::FETCH_COLUMN);
    allocation_check(count($assets)===2,'Asset count wrong');
    $dept=json_decode($assets[0],true);$office=json_decode($assets[1],true);
    allocation_check($dept['allocation_department']==='IT' && $dept['existing_user_id']==='' && $dept['allocation_section']==='Infrastructure','Department metadata wrong');
    allocation_check($dept['shared_assignment_fields'][$custom_key]==='Room record','Custom field value not saved');
    allocation_check($office['allocation_scope']==='office' && $office['existing_user']==='Head Office All','Office metadata wrong');
    $q=$pdo->prepare('SELECT id,custom_fields FROM assets WHERE brand_model=? ORDER BY id LIMIT 1');$q->execute([$token]);$transfer_asset=$q->fetch(PDO::FETCH_ASSOC);
    $version=hash('sha256',$transfer_asset['custom_fields']);
    transfer_shared_asset($pdo,(int)$transfer_asset['id'],'HO',['scope'=>'department','department'=>'HR & Administration','section'=>'Administration','room'=>'Room 7'],$version);
    $q=$pdo->prepare('SELECT custom_fields FROM assets WHERE id=?');$q->execute([$transfer_asset['id']]);$moved=json_decode($q->fetchColumn(),true);
    allocation_check($moved['allocation_department']==='HR & Administration' && $moved['allocation_room']==='Room 7','Department transfer destination failed');
    allocation_check($moved['shared_assignment_fields'][$custom_key]==='Room record','Transfer lost custom values');
    $stale_rejected=false;try{transfer_shared_asset($pdo,(int)$transfer_asset['id'],'HO',['scope'=>'office'],$version);}catch(RuntimeException $e){$stale_rejected=true;}
    allocation_check($stale_rejected,'Stale transfer was accepted');
    $q=$pdo->prepare('SELECT shared_transfer_details FROM transfer_history WHERE purbani_serial_number=? ORDER BY id DESC LIMIT 1');$q->execute([$token.'-TAG-1']);$audit=json_decode($q->fetchColumn(),true);
    allocation_check($audit['from']['department']==='IT' && $audit['to']['department']==='HR & Administration','Transfer audit failed');
    $other_companies=array_diff(array_keys(get_factory_names()),['HO']);
    if($other_companies){
        $destination_company=reset($other_companies);
        $q=$pdo->prepare('SELECT custom_fields FROM assets WHERE id=?');$q->execute([$transfer_asset['id']]);$current_fields=$q->fetchColumn();
        transfer_shared_asset($pdo,(int)$transfer_asset['id'],'HO',['scope'=>'office','target_company'=>$destination_company,'room'=>'Test office'],hash('sha256',$current_fields));
        $q=$pdo->prepare('SELECT company_code,custom_fields FROM assets WHERE id=?');$q->execute([$transfer_asset['id']]);$cross=$q->fetch(PDO::FETCH_ASSOC);
        allocation_check($cross['company_code']===$destination_company,'Cross-office company update failed');
        allocation_check(json_decode($cross['custom_fields'],true)['existing_company']===$destination_company,'Cross-office allocation metadata failed');
    }
    $q=$pdo->prepare('SELECT current_stock FROM products WHERE id=?');$q->execute([$product]);allocation_check((int)$q->fetchColumn()===0,'Product balance wrong');
    $q=$pdo->prepare('SELECT SUM(quantity) FROM stock_in WHERE product_id=?');$q->execute([$product]);allocation_check((int)$q->fetchColumn()===0,'Available stock balance wrong');
    $q=$pdo->prepare('SELECT COUNT(*) FROM stock_out WHERE product_id=?');$q->execute([$product]);allocation_check((int)$q->fetchColumn()===2,'Stock-out history wrong');
    $q=$pdo->prepare("SELECT current_stock FROM branch_stocks WHERE product_id=? AND company_name='HO'");$q->execute([$product]);allocation_check((int)$q->fetchColumn()===0,'Branch stock balance wrong');
    $rejected=false;try{assign_stock_to_shared_target($pdo,[$ids[0]],['scope'=>'office','company'=>'HO']);}catch(RuntimeException $e){$rejected=true;}
    allocation_check($rejected,'Already assigned unit accepted');
    $_SESSION=['logged_in'=>true,'factory_name'=>'OTHER'];
    $rejected=false;try{assign_stock_to_shared_target($pdo,[$ids[0]],['scope'=>'office','company'=>'HO']);}catch(RuntimeException $e){$rejected=true;}
    allocation_check($rejected,'Cross-company assignment accepted');
    echo "PASS: department/office assets, JSON allocation, no employee identity, stock balances, stock-out history and duplicate protection. Fixtures rolled back.\n";
} finally {if($pdo->inTransaction())$pdo->rollBack();}
