<?php
if(PHP_SAPI!=='cli')exit;
session_set_save_handler(fn()=>true,fn()=>true,fn()=>'',fn()=>true,fn()=>true,fn()=>0);session_start();
require __DIR__.'/../requisition_receiving_helper.php';require __DIR__.'/../requisition_invoice_helper.php';
require __DIR__.'/../due_receipt_entries_helper.php';
$_SESSION=['logged_in'=>true,'role'=>'super_admin','is_super_admin'=>true,'emp_id'=>'invoice-test'];
ensure_requisition_receiving_schema($pdo);ensure_requisition_invoice_schema($pdo);
function invoice_check($ok,$text){if(!$ok)throw new RuntimeException($text);}
function invoice_reject($run,$text){$bad=false;try{$run();}catch(Exception $e){$bad=true;}invoice_check($bad,$text);}
$tables=['products','branch_stocks','stock_in','stock_in_documents','requisition_items','product_requisition','notifications','requisition_vendor_receipts','requisition_invoices','requisition_invoice_items'];
foreach($tables as $table){$q=$pdo->prepare('SELECT ENGINE FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME=?');$q->execute([$table]);if($q->fetchColumn()!=='InnoDB')throw new RuntimeException('Rollback test requires InnoDB: '.$table);}
$pdo->beginTransaction();
try{
    $token='INVTEST-'.bin2hex(random_bytes(5));$req=$token.'-REQ';
    $pdo->prepare("INSERT INTO product_requisition(requisition_id,company_name,req_date,requested_by) VALUES (?,'HO',?,'Invoice test')")->execute([$req,date('Y-m-d')]);
    $items=[];
    foreach([5,2,1] as $index=>$qty){$pdo->prepare("INSERT INTO requisition_items(requisition_id,item_name,quantity,requested_qty,received_qty,due_qty,company_name) VALUES (?,?,?,?,0,?,'HO')")->execute([$req,$token.' Product '.$index,$qty,$qty,$qty]);$items[]=(int)$pdo->lastInsertId();}
    $doc=['payment_slip_path'=>'uploads/requisition_docs/'.$token.'.pdf','payment_slip_original_name'=>'Invoice test','payment_slip_ext'=>'pdf','payment_slip_mime'=>'application/pdf','payment_slip_size'=>100];
    $disposable=create_requisition_invoice($pdo,$req,'Delete Shop',$token.'-DELETE',date('Y-m-d'),[$items[0]=>5],[$doc]);
    invoice_reject(fn()=>delete_requisition_invoice($pdo,$req.'-OTHER',$disposable),'Wrong requisition deleted invoice');
    delete_requisition_invoice($pdo,$req,$disposable);
    $q=$pdo->prepare('SELECT COUNT(*) FROM requisition_invoice_items WHERE invoice_id=?');$q->execute([$disposable]);invoice_check((int)$q->fetchColumn()===0,'Deleted invoice coverage remains');
    invoice_check(count(get_requisition_invoices($pdo,$req))===0,'Deleted invoice remains visible');
    $invoice=create_requisition_invoice($pdo,$req,'Shop A',$token.'-A',date('Y-m-d'),[$items[0]=>5,$items[1]=>1],[$doc]);
    $other=create_requisition_invoice($pdo,$req,'Shop B',$token.'-B',date('Y-m-d'),[$items[1]=>1],[$doc]);
    $third=create_requisition_invoice($pdo,$req,'Shop C',$token.'-C',date('Y-m-d'),[$items[2]=>1],[$doc]);
    invoice_reject(fn()=>create_requisition_invoice($pdo,$req,'Shop X',$token.'-X',date('Y-m-d'),[$items[0]=>1],[$doc]),'Overlapping invoice coverage accepted');
    $base=['company_code'=>'HO','sr_date'=>date('Y-m-d'),'purchase_from'=>'Ignored default','challan_no'=>'Ignored default','comments'=>'Invoice test','unit_price'=>[$items[0]=>10,$items[1]=>20,$items[2]=>30]];
    process_requisition_partial_receiving($pdo,$req,[$items[0]=>4],array_merge($base,['invoice_ids'=>[$items[0]=>$invoice],'serial_no'=>[$items[0]=>$token.'-1,'.$token.'-2,'.$token.'-3,'.$token.'-4']]));
    invoice_reject(fn()=>delete_requisition_invoice($pdo,$req,$invoice),'Received invoice was deleted');
    $list=get_requisition_invoices($pdo,$req);invoice_check($list[0]['items'][$items[0]]['remaining']===1,'Invoice balance after four units incorrect');
    invoice_reject(fn()=>process_requisition_partial_receiving($pdo,$req,[$items[1]=>2],array_merge($base,['invoice_ids'=>[$items[1]=>$invoice]])),'Invoice quantity exceeded');
    invoice_reject(fn()=>process_requisition_partial_receiving($pdo,$req,[$items[2]=>1],array_merge($base,['invoice_ids'=>[$items[2]=>$invoice]])),'Wrong invoice product accepted');
    process_requisition_partial_receiving($pdo,$req,[$items[0]=>1,$items[1]=>2,$items[2]=>1],array_merge($base,['invoice_ids'=>[$items[0]=>$invoice,$items[2]=>$third],'serial_no'=>[$items[0]=>$token.'-5'],'vendor_lines'=>[$items[1]=>[['vendor'=>'Shop A','quantity'=>1,'invoice_id'=>$invoice],['vendor'=>'Shop B','quantity'=>1,'invoice_id'=>$other]]]]));
    $list=get_requisition_invoices($pdo,$req);invoice_check($list[0]['items'][$items[0]]['received']===5&&$list[0]['items'][$items[0]]['remaining']===0,'Second delivery not tracked');
    $q=$pdo->prepare('SELECT COUNT(*),COUNT(DISTINCT file_path) FROM stock_in_documents WHERE stock_in_id IN (SELECT id FROM stock_in WHERE requisition_id=?)');$q->execute([$req]);$counts=$q->fetch(PDO::FETCH_NUM);invoice_check((int)$counts[0]===8&&(int)$counts[1]===1,'Document references missing or file paths duplicated');
    $q=$pdo->prepare('SELECT COUNT(*) FROM requisition_vendor_receipts WHERE requisition_id=? AND invoice_id IS NOT NULL');$q->execute([$req]);invoice_check((int)$q->fetchColumn()===5,'Vendor receipt invoice links missing');
    $pdo->prepare("INSERT INTO requisition_items(requisition_id,item_name,quantity,requested_qty,received_qty,due_qty,company_name) VALUES (?,?,5,5,4,1,'HO')")->execute([$req,$token.' Legacy']);$legacyItem=(int)$pdo->lastInsertId();
    $pdo->prepare("INSERT INTO requisition_vendor_receipts(requisition_id,requisition_item_id,vendor_name,invoice_no,quantity,unit_price,received_date,company_code,document_path) VALUES (?,?,'Old Shop','OLD-1',4,10,?,'HO',?)")->execute([$req,$legacyItem,date('Y-m-d'),$doc['payment_slip_path']]);
    $legacy=create_requisition_invoice($pdo,$req,'Old Shop','OLD-1',date('Y-m-d'),[$legacyItem=>5],[$doc]);
    $list=get_requisition_invoices($pdo,$req);$old=array_values(array_filter($list,fn($i)=>(int)$i['id']===$legacy))[0];invoice_check($old['items'][$legacyItem]['remaining']===1,'Old slip did not retain its four received units');
    $pdo->prepare("INSERT INTO requisition_items(requisition_id,item_name,quantity,requested_qty,received_qty,due_qty,company_name) VALUES (?,?,5,5,0,5,'HO')")->execute([$req,$token.' Remaining']);$remainingItem=(int)$pdo->lastInsertId();
    $short=create_requisition_invoice($pdo,$req,'Same Shop','SHORT-4',date('Y-m-d'),[$remainingItem=>4],[$doc]);
    process_requisition_partial_receiving($pdo,$req,[$remainingItem=>4],array_merge($base,['invoice_ids'=>[$remainingItem=>$short],'unit_price'=>[$remainingItem=>15]]));
    extend_requisition_invoice_coverage($pdo,$req,$short,$remainingItem,1,4);
    invoice_reject(fn()=>extend_requisition_invoice_coverage($pdo,$req,$short,$remainingItem,1,4),'Retry extended invoice twice');
    invoice_reject(fn()=>extend_requisition_invoice_coverage($pdo,$req,$short,$remainingItem,1,5),'Coverage exceeded requested quantity');
    process_requisition_partial_receiving($pdo,$req,[$remainingItem=>1],array_merge($base,['invoice_ids'=>[$remainingItem=>$short],'unit_price'=>[$remainingItem=>15]]));
    $list=get_requisition_invoices($pdo,$req);$fixed=array_values(array_filter($list,fn($i)=>(int)$i['id']===$short))[0];invoice_check($fixed['items'][$remainingItem]['received']===5&&$fixed['items'][$remainingItem]['last_receipt']['unit_price']==15&&$fixed['documents'][0]['payment_slip_path']===$doc['payment_slip_path'],'Exhausted invoice reuse lost previous details or document');
    $pdo->prepare("INSERT INTO requisition_items(requisition_id,item_name,quantity,requested_qty,received_qty,due_qty,company_name) VALUES (?,?,5,5,0,5,'HO')")->execute([$req,$token.' Due']);$dueItem=(int)$pdo->lastInsertId();
    $dueEntry=['date'=>date('Y-m-d'),'vendor'=>'Due Shop','invoice'=>'DUE-1','company'=>'HO','quantity'=>4,'invoice_coverage'=>5,'serial'=>$token.'-D1,'.$token.'-D2,'.$token.'-D3,'.$token.'-D4','unit_price'=>45];
    $upload=['name'=>[0=>['test.pdf']],'tmp_name'=>[0=>['fixture']],'error'=>[0=>[0]],'size'=>[0=>[100]]];
    $built=build_due_receipt_entries([0=>$dueEntry],$dueItem,5,$upload,['HO'=>'Head Office'],fn($c)=>true);$metadata=$built['metadata'];$metadata['payment_documents']=[array_merge($doc,['vendor_key'=>$dueItem.':0'])];
    prepare_due_requisition_invoices($pdo,$req,$dueItem,$metadata);$dueInvoice=$metadata['vendor_lines'][$dueItem][0]['invoice_id'];
    process_requisition_partial_receiving($pdo,$req,$built['receiving_now'],$metadata);
    $saved=get_requisition_invoices($pdo,$req);$next=['date'=>date('Y-m-d'),'invoice_id'=>$dueInvoice,'company'=>'HO','quantity'=>1,'serial'=>$token.'-D5','unit_price'=>''];
    $built=build_due_receipt_entries([0=>$next],$dueItem,1,[],['HO'=>'Head Office'],fn($c)=>true,$saved);$metadata=$built['metadata'];prepare_due_requisition_invoices($pdo,$req,$dueItem,$metadata);process_requisition_partial_receiving($pdo,$req,$built['receiving_now'],$metadata);
    $saved=get_requisition_invoices($pdo,$req);$last=array_values(array_filter($saved,fn($i)=>(int)$i['id']===$dueInvoice))[0];invoice_check($last['items'][$dueItem]['received']===5&&$last['items'][$dueItem]['remaining']===0,'Due Items invoice was not reused for the last delivery');
    $pdo->prepare("INSERT INTO requisition_items(requisition_id,item_name,quantity,requested_qty,received_qty,due_qty,company_name) VALUES (?,?,2,2,0,2,'HO')")->execute([$req,$token.' Different product']);$differentItem=(int)$pdo->lastInsertId();
    $metadata=['vendor_lines'=>[$differentItem=>[['vendor'=>'Due Shop','invoice'=>'DUE-1','quantity'=>2,'invoice_coverage'=>2,'receiving_date'=>date('Y-m-d')]]],'payment_documents'=>[array_merge($doc,['vendor_key'=>$differentItem.':0'])]];
    prepare_due_requisition_invoices($pdo,$req,$differentItem,$metadata);
    $q=$pdo->prepare('SELECT quantity FROM requisition_invoice_items WHERE invoice_id=? AND requisition_item_id=?');$q->execute([$dueInvoice,$differentItem]);invoice_check((int)$q->fetchColumn()===2,'Explicit shared invoice product coverage missing');
    $q->execute([$dueInvoice,$dueItem]);invoice_check((int)$q->fetchColumn()===5,'Existing invoice product coverage changed');
    $_SESSION=['logged_in'=>true,'role'=>'admin','factory_name'=>'NO_ACCESS'];invoice_reject(fn()=>get_requisition_invoices($pdo,$req),'Cross-company invoice visible');
    $_SESSION=['logged_in'=>true,'role'=>'moderator','factory_name'=>'HO'];invoice_reject(fn()=>create_requisition_invoice($pdo,$req,'No',$token.'-NO',date('Y-m-d'),[$items[2]=>1],[$doc]),'Non-admin created invoice');
    $pdo->rollBack();echo "PASS: shared multi-product invoice, 4+1 deliveries, mixed shops, invoice/product quantity limits, document reuse, stock links and role checks. All fixtures rolled back.\n";
}catch(Throwable $e){if($pdo->inTransaction())$pdo->rollBack();fwrite(STDERR,$e->getMessage()."\n".$e->getTraceAsString());exit(1);}
