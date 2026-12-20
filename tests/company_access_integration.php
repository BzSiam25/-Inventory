<?php
require_once __DIR__ . '/../stock_catalog_helper.php';
if(PHP_SAPI!=='cli')exit;
session_set_save_handler(fn()=>true,fn()=>true,fn()=>'',fn()=>true,fn()=>true,fn()=>0);session_start();
require __DIR__.'/../config.php';require __DIR__.'/../account_access_helper.php';require __DIR__.'/../office_transfer_helper.php';require __DIR__.'/../company_document_access.php';
require_once __DIR__.'/../requisition_vendor_helper.php';
require_once __DIR__.'/../requisition_invoice_helper.php';
require_once __DIR__.'/../service_requisition_helper.php';
require_once __DIR__.'/../product_requisition_beneficiaries.php';
require_once __DIR__.'/../requisition_allocations_helper.php';
ensure_requisition_invoice_schema($pdo);
ensure_service_requisition_schema($pdo);
ensure_requisition_allocations_schema($pdo);
function tenant_check($ok,$message){if(!$ok)throw new RuntimeException($message);}
function tenant_reject($run,$message){try{$run();}catch(RuntimeException|InvalidArgumentException $e){return;}throw new RuntimeException($message);}
$pdo->beginTransaction();
try{
    $token='SCOPE-'.bin2hex(random_bytes(6));$employees=[];$assets=[];$stocks=[];$users=[];$invoices=[];$items=[];$requests=[];$docs=[];$paths=[];
    tenant_check(get_table_for_category($pdo,'users')===''&&get_table_for_category($pdo,'admin')==='','Non-asset database table accepted as a category.');
    $category=$pdo->query("SELECT id FROM categories WHERE slug='laptop'")->fetchColumn();
    $product = stock_catalog_product($pdo, $token, 'laptop', 'Serialized Asset');
    foreach(['HO','KTL'] as $company){
        $employee=random_int(80000000,89999999);$employees[$company]=$employee;
        $pdo->prepare('INSERT INTO employee_info(emp_id,name,company,designation,department,section) VALUES (?,?,?,\'Officer\',\'IT\',\'Support\')')->execute([$employee,$token.' '.$company,$company]);
        $pdo->prepare('INSERT INTO admin(emp_id,name,password,role,factory_name,module_permissions) VALUES (?,?,?,\'moderator\',?,?)')->execute([$employee,$token,'fixture-not-used',$company,'["assets","employees","transfers","stock_in"]']);$users[$company]=(int)$pdo->lastInsertId();
        $fields=['existing_user'=>$token.' '.$company,'existing_user_id'=>(string)$employee,'existing_company'=>$company,'purchased_for_user'=>'Original beneficiary','purchased_for_user_id'=>(string)$employee,'purchased_for_user_company'=>$company,'allocation_scope'=>'employee'];
        $pdo->prepare('INSERT INTO assets(category_id,company_code,unique_code,serial_no,purbani_serial_number,prd_serial_number,item_name,brand_model,custom_fields,present_condition) VALUES (?,?,?,1,?,?,\'Laptop\',?,?,\'Running\')')->execute([$category,$company,$token,$company.'-'.$token,$company.'-'.$token.'-HW',$token,json_encode($fields)]);$assets[$company]=(int)$pdo->lastInsertId();
        $pdo->prepare('INSERT INTO stock_in(product_id,quantity,company_code,brand_model) VALUES (?,1,?,?)')->execute([$product,$company,$token]);$stocks[$company]=(int)$pdo->lastInsertId();
        $req=$company.'-'.$token;$requests[$company]=$req;$paths[$company]='uploads/requisition_docs/'.$req.'.pdf';
        $pdo->prepare('INSERT INTO product_requisition(requisition_id,company_name) VALUES (?,?)')->execute([$req,$company]);
        $pdo->prepare('INSERT INTO requisition_items(requisition_id,item_name) VALUES (?,?)')->execute([$req,$token]);$items[$company]=(int)$pdo->lastInsertId();
        $pdo->prepare('INSERT INTO requisition_invoices(requisition_id,vendor_name,invoice_no,invoice_date,documents) VALUES (?,?,?,CURRENT_DATE,?)')->execute([$req,$token,$req,json_encode([['payment_slip_path'=>$paths[$company]]])]);$invoices[$company]=(int)$pdo->lastInsertId();
        $pdo->prepare('INSERT INTO requisition_invoice_items(invoice_id,requisition_item_id,quantity) VALUES (?,?,1)')->execute([$invoices[$company],$items[$company]]);
        save_product_beneficiaries($pdo, $req, [['emp_id'=>$employee,'name'=>$token,'status'=>'Existing','join_date'=>null,'designation'=>'Officer','dept'=>'IT','section'=>'Support']]);
        $pdo->prepare('INSERT INTO stock_in_documents(stock_in_id,original_file_name,stored_file_name,file_path,status) VALUES (?,?,?,?,\'active\')')->execute([$stocks[$company],$req.'.pdf',$req.'.pdf',$paths[$company]]);$docs[$company]=(int)$pdo->lastInsertId();
    }
    InventoryCompanyScope::$active=true;InventoryCompanyScope::$aliases=['HO','Head Office'];InventoryCompanyScope::$employee=(string)$employees['HO'];
    $_SESSION=['logged_in'=>true,'role'=>'admin','is_admin'=>1,'emp_id'=>(string)$employees['HO'],'factory_name'=>'HO'];
    save_requisition_allocations($pdo, $requests['HO'], [
        ['company_code'=>'HO', 'department'=>'IT', 'custodian_emp_id'=>(string)$employees['HO']],
        ['company_code'=>'HO', 'department'=>'Finance', 'custodian_emp_id'=>(string)$employees['KTL']],
    ]);
    $links = $pdo->prepare('SELECT custodian_ref FROM requisition_allocations WHERE requisition_id=? ORDER BY position');
    $links->execute([$requests['HO']]);
    $refs = $links->fetchAll(PDO::FETCH_COLUMN);
    tenant_check(count($refs) === 2 && (int)$refs[0] === $employees['HO'] && $refs[1] === null, 'Scoped requisition save linked the wrong custodian.');
    foreach([
        'SELECT a.id,a.company_code FROM assets a WHERE a.id IN (?,?)',
        'SELECT a.id,a.company_code FROM assets AS a JOIN categories c ON c.id=a.category_id WHERE a.id IN (?,?)',
        'SELECT id,company_code FROM assets WHERE id IN (?,?) UNION ALL SELECT id,company_code FROM assets WHERE id IN (0,0)',
        'SELECT id,company_code FROM assets WHERE id IN (SELECT id FROM assets WHERE id IN (?,?))',
        'SELECT a.id,a.company_code FROM assets a, categories c WHERE a.category_id=c.id AND a.id IN (?,?)',
        "SELECT id,company_code FROM assets WHERE id IN (?,?) AND 'FROM assets WHERE 1=1'<>'' /* JOIN admin */",
    ] as $sql){$q=$pdo->prepare($sql);$q->execute(array_values($assets));$rows=$q->fetchAll(PDO::FETCH_ASSOC);tenant_check(count($rows)===1&&$rows[0]['company_code']==='HO','Cross-company SELECT exposed: '.$sql);}
    $q=$pdo->prepare('SELECT company FROM employee_info WHERE emp_id IN (?,?)');$q->execute(array_values($employees));tenant_check($q->fetchAll(PDO::FETCH_COLUMN)===['HO'],'Employee lookup exposed another office.');
    foreach(['requisition_invoices','requisition_items','product_requisition'] as $table){$q=$pdo->prepare("SELECT requisition_id FROM $table WHERE requisition_id IN (?,?)");$q->execute(array_values($requests));tenant_check($q->fetchAll(PDO::FETCH_COLUMN)===[$requests['HO']],'Requisition child exposed: '.$table);}
    tenant_check(count(product_beneficiaries_for($pdo, $requests['HO'])) === 1 && product_beneficiaries_for($pdo, $requests['KTL']) === [], 'Beneficiary JSON exposed another company.');
    $q=$pdo->prepare('SELECT invoice_id FROM requisition_invoice_items WHERE invoice_id IN (?,?)');$q->execute(array_values($invoices));tenant_check(array_map('intval',$q->fetchAll(PDO::FETCH_COLUMN))===[$invoices['HO']],'Invoice coverage leaked.');
    tenant_check(inventory_find_company_document($pdo,$paths['HO'])!==null,'Own invoice denied.');tenant_check(inventory_find_company_document($pdo,$paths['KTL'])===null,'Foreign invoice exposed.');
    tenant_reject(fn()=>$pdo->prepare('INSERT INTO requisition_invoice_items(invoice_id,requisition_item_id,quantity) VALUES (?,?,1)')->execute([$invoices['HO'],$items['KTL']]),'Foreign invoice product link accepted.');
    $q=$pdo->prepare('UPDATE assets SET comments=? WHERE id=? OR id=?');$q->execute([$token,$assets['HO'],$assets['KTL']]);tenant_check($q->rowCount()===1,'OR condition bypassed UPDATE ownership.');
    $q=$pdo->prepare('DELETE FROM stock_in WHERE id=?');$q->execute([$stocks['KTL']]);tenant_check($q->rowCount()===0,'Foreign stock deleted.');
    tenant_reject(fn()=>$pdo->prepare('INSERT INTO stock_in(product_id,quantity,company_code) VALUES (?,1,?)')->execute([$product,'KTL']),'Foreign stock insert accepted.');
    tenant_reject(fn()=>$pdo->prepare('UPDATE assets SET company_code=? WHERE id=?')->execute(['KTL',$assets['HO']]),'Unvalidated company move accepted.');
    tenant_reject(fn()=>$pdo->prepare('INSERT INTO employee_info(emp_id,name,company) VALUES (?,?,?) ON DUPLICATE KEY UPDATE name=VALUES(name)')->execute([$employees['KTL'],'attacker','HO']),'Upsert overwrote another company employee.');
    tenant_reject(fn()=>inventory_assert_moderator_target($pdo,(string)$employees['KTL'],'KTL','moderator','',[]),'Foreign moderator creation accepted.');
    tenant_reject(fn()=>inventory_assert_moderator_target($pdo,(string)$employees['HO'],'HO','admin','',[]),'Company Admin granted administrator role.');
    tenant_reject(fn()=>inventory_assert_moderator_target($pdo,(string)$employees['KTL'],'HO','moderator','',['receiving']),'Unavailable module delegated.');
    $target=random_int(80000000,89999999);$pdo->prepare('INSERT INTO employee_info(emp_id,name,company) VALUES (?,?,?)')->execute([$target,$token.' New','HO']);
    tenant_check(inventory_assert_moderator_target($pdo,(string)$target,'HO','moderator','',['assets'])['name']===$token.' New','Valid own-company moderator rejected.');
    $pdo->prepare('INSERT INTO admin(emp_id,name,password,role,factory_name,module_permissions) VALUES (?,?,?,\'moderator\',\'HO\',?)')->execute([$target,$token.' New','unused','["assets"]']);
    $oldEmployee=$_SESSION['emp_id'];$_SESSION['emp_id']=(string)$target;
    tenant_check(inventory_can_module($pdo,'assets')&&!inventory_can_module($pdo,'stock_in'),'Selected modules were not applied.');
    $pdo->prepare('UPDATE admin SET module_permissions=? WHERE emp_id=?')->execute(['[]',$target]);tenant_check(!inventory_can_module($pdo,'assets'),'Revoked module remained available.');$_SESSION['emp_id']=$oldEmployee;
    $_SESSION['role']='moderator';$_SESSION['is_admin']=0;
    tenant_reject(fn()=>inventory_assert_moderator_target($pdo,(string)$target,'HO','moderator','',[]),'Moderator can manage accounts.');
    $_SESSION['role']='admin';$_SESSION['is_admin']=1;
    $employee=office_receiving_employee($pdo,'KTL',(string)$employees['KTL']);tenant_check($employee['company']==='KTL','Targeted transfer lookup broke.');
    $q=$pdo->prepare('SELECT company FROM employee_info WHERE emp_id=?');$q->execute([$employees['KTL']]);tenant_check(!$q->fetch(),'Transfer lookup scope leaked into employee directory.');
    $q=$pdo->prepare('SELECT * FROM assets WHERE id=?');$q->execute([$assets['HO']]);$asset=$q->fetch(PDO::FETCH_ASSOC);
    process_office_asset_transfer($pdo,$assets['HO'],'KTL',(string)$employees['KTL'],internal_asset_version($asset),date('Y-m-d'),'Scoped transfer test');
    $q=$pdo->prepare('SELECT id FROM assets WHERE id=?');$q->execute([$assets['HO']]);tenant_check(!$q->fetch(),'Transferred device still visible in source office.');
    InventoryCompanyScope::$aliases=['KTL','Karim Textil LTD.'];$_SESSION['factory_name']='KTL';
    $q=$pdo->prepare('SELECT company_code FROM assets WHERE id=?');$q->execute([$assets['HO']]);tenant_check($q->fetchColumn()==='KTL','Incoming transferred device missing.');
    $q=$pdo->prepare('SELECT id FROM transfer_history WHERE JSON_UNQUOTE(JSON_EXTRACT(internal_transfer_details,\'$.asset_id\'))=?');$q->execute([(string)$assets['HO']]);tenant_check((bool)$q->fetchColumn(),'Transferred device history lost.');
    InventoryCompanyScope::$active=false;
    $q=$pdo->prepare('SELECT comments FROM assets WHERE id=?');$q->execute([$assets['KTL']]);tenant_check($q->fetchColumn()!==$token,'Foreign asset modified.');
    $pdo->rollBack();echo "PASS: scoped joins/nested selects/unions/comma joins, forged IDs, writes/deletes/upserts, moderator role/module boundaries, targeted transfer lookup and transfer history. All fixtures rolled back.\n";
}catch(Throwable $e){InventoryCompanyScope::$active=false;if($pdo->inTransaction())$pdo->rollBack();throw $e;}
