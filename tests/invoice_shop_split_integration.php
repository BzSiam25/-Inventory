<?php
if(PHP_SAPI!=='cli')exit;
session_set_save_handler(fn()=>true,fn()=>true,fn()=>'',fn()=>true,fn()=>true,fn()=>0);session_start();
chdir(dirname(__DIR__));require 'requisition_receiving_helper.php';require 'requisition_invoice_helper.php';
$_SESSION=['logged_in'=>true,'role'=>'super_admin','is_super_admin'=>true,'emp_id'=>'test','factory_name'=>'HO'];
ensure_requisition_receiving_schema($pdo);ensure_requisition_invoice_schema($pdo);
$pdo->beginTransaction();
try{
 $req='SPLIT-'.bin2hex(random_bytes(5));$pdo->prepare("INSERT INTO product_requisition(requisition_id,company_name) VALUES (?,'HO')")->execute([$req]);
 $pdo->prepare("INSERT INTO requisition_items(requisition_id,item_name,quantity,requested_qty,received_qty,due_qty,company_name) VALUES (?,'Laptop',2,2,1,1,'HO')")->execute([$req]);$item=(int)$pdo->lastInsertId();
 $docs=[['payment_slip_path'=>'test-results/fixture.pdf']];$old=create_requisition_invoice($pdo,$req,'Old shop','OLD',date('Y-m-d'),[$item=>2],$docs);
 $pdo->prepare("INSERT INTO requisition_vendor_receipts(requisition_id,requisition_item_id,invoice_id,vendor_name,invoice_no,quantity,unit_price,received_date,company_code,document_path,created_by) VALUES (?,?,?,'Old shop','OLD',1,100,CURDATE(),'HO','test-results/fixture.pdf','test')")->execute([$req,$item,$old]);
 $blocked=false;try{create_requisition_invoice($pdo,$req,'New shop','NEW',date('Y-m-d'),[$item=>1],$docs);}catch(InvalidArgumentException $e){$blocked=true;}if(!$blocked)throw new Exception('Missing explicit confirmation');
 $new=create_requisition_invoice($pdo,$req,'New shop','NEW',date('Y-m-d'),[$item=>1],$docs,true);
 $invoices=get_requisition_invoices($pdo,$req);foreach($invoices as $i){if((int)$i['items'][$item]['quantity']!==1)throw new Exception('Wrong split quantity');if((int)$i['id']===$old&&(int)$i['items'][$item]['received']!==1)throw new Exception('Old receipt changed');if((int)$i['id']===$new&&(int)$i['items'][$item]['remaining']!==1)throw new Exception('New invoice not receivable');}
 $pdo->rollBack();echo "PASS: explicit shop split preserves received unit and invoice; remaining unit moves to new invoice and is receivable. Rolled back.\n";
}catch(Throwable $e){if($pdo->inTransaction())$pdo->rollBack();fwrite(STDERR,'FAIL: '.$e->getMessage()."\n");exit(1);}
