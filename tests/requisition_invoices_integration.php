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
    // One saved shop invoice can acquire other categories without uploading again.
    $sharedItems=[];
    foreach(['Laptop','Printer','Scanner','Mouse','Switch'] as $category){
        $pdo->prepare("INSERT INTO requisition_items(requisition_id,item_name,quantity,requested_qty,received_qty,due_qty,company_name) VALUES (?,?,2,2,0,2,'HO')")->execute([$req,$token.' Shared '.$category]);$sharedItems[]=(int)$pdo->lastInsertId();
    }
    $sharedDoc=array_merge($doc,['payment_slip_path'=>'uploads/requisition_docs/shared-five-categories.pdf']);
    $shared=create_requisition_invoice($pdo,$req,'Five Category Shop','ONE-SHOP-ALL',date('Y-m-d'),[$sharedItems[0]=>2],[$sharedDoc]);
    add_requisition_invoice_products($pdo,$req,$shared,array_fill_keys(array_slice($sharedItems,1),2),array_fill_keys(array_slice($sharedItems,1),0));
    invoice_reject(fn()=>add_requisition_invoice_products($pdo,$req,$shared,[$sharedItems[1]=>1],[$sharedItems[1]=>0]),'Stale product allocation accepted');
    // Five units now and five later; each stock unit must refer to exactly the same document.
    foreach([1,2] as $delivery){
        $saved=get_requisition_invoices($pdo,$req);
        foreach($sharedItems as $index=>$sharedItem){
            $entry=['date'=>date('Y-m-d'),'invoice_id'=>$shared,'company'=>'HO','quantity'=>1,'serial'=>$token.'-SHARED-'.$index.'-'.$delivery,'unit_price'=>50];
            $built=build_due_receipt_entries([0=>$entry],$sharedItem,3-$delivery,[],['HO'=>'Head Office'],fn($company)=>true,$saved);
            $metadata=$built['metadata'];prepare_due_requisition_invoices($pdo,$req,$sharedItem,$metadata);process_requisition_partial_receiving($pdo,$req,$built['receiving_now'],$metadata);
        }
    }
    $q=$pdo->prepare('SELECT COUNT(*),COUNT(DISTINCT d.file_path) FROM stock_in_documents d JOIN stock_in s ON s.id=d.stock_in_id WHERE s.requisition_id=? AND d.file_path=?');$q->execute([$req,$sharedDoc['payment_slip_path']]);$sharedCounts=$q->fetch(PDO::FETCH_NUM);
    invoice_check((int)$sharedCounts[0]===10&&(int)$sharedCounts[1]===1,'Five-category later deliveries lost their shared document');
    $q=$pdo->prepare('SELECT documents FROM requisition_invoices WHERE id=?');$q->execute([$shared]);invoice_check(count(json_decode($q->fetchColumn(),true))===1,'Invoice document was duplicated on repeat deliveries');
    $separatePaths=[];
    foreach(['Laptop','Printer','Scanner','Mouse','Switch'] as $index=>$category){
        $pdo->prepare("INSERT INTO requisition_items(requisition_id,item_name,quantity,requested_qty,received_qty,due_qty,company_name) VALUES (?,?,1,1,0,1,'HO')")->execute([$req,$token.' Separate '.$category]);$shopItem=(int)$pdo->lastInsertId();
        $shopDocument=array_merge($doc,['payment_slip_path'=>'uploads/requisition_docs/separate-shop-'.$index.'.pdf']);$separatePaths[]=$shopDocument['payment_slip_path'];
        $shopInvoice=create_requisition_invoice($pdo,$req,'Separate Shop '.$index,'SEPARATE-'.$index,date('Y-m-d'),[$shopItem=>1],[$shopDocument]);
        $built=build_due_receipt_entries([['date'=>date('Y-m-d'),'invoice_id'=>$shopInvoice,'company'=>'HO','quantity'=>1,'serial'=>$token.'-SEPARATE-'.$index,'unit_price'=>60]],$shopItem,1,[],['HO'=>'Head Office'],fn($company)=>true,get_requisition_invoices($pdo,$req));
        $metadata=$built['metadata'];prepare_due_requisition_invoices($pdo,$req,$shopItem,$metadata);process_requisition_partial_receiving($pdo,$req,$built['receiving_now'],$metadata);
        $q=$pdo->prepare('SELECT d.file_path FROM stock_in_documents d JOIN stock_in s ON s.id=d.stock_in_id WHERE s.requisition_id=? AND s.requisition_item_id=?');$q->execute([$req,$shopItem]);invoice_check($q->fetchAll(PDO::FETCH_COLUMN)===[$shopDocument['payment_slip_path']],'A shop document was assigned to another product');
    }
    $batchItems=[];
    foreach(['Laptop'=>2,'Printer'=>3] as $name=>$count){$pdo->prepare("INSERT INTO requisition_items(requisition_id,item_name,quantity,requested_qty,received_qty,due_qty,company_name) VALUES (?,?,?,?,0,?,'HO')")->execute([$req,$token.' Batch '.$name,$count,$count,$count]);$batchItems[]=(int)$pdo->lastInsertId();}
    $protectedPath='test-results/shared-invoice-keep-'.$token.'.pdf';file_put_contents(__DIR__.'/../'.$protectedPath,'%PDF-1.4 fixture');$protectedDoc=array_merge($doc,['payment_slip_path'=>$protectedPath]);
    $batchInvoice=create_requisition_invoice($pdo,$req,'Batch Shop','BATCH-ONE',date('Y-m-d'),[$batchItems[0]=>2,$batchItems[1]=>3],[$protectedDoc]);

    cleanup_unlinked_receipt_documents($pdo,[$protectedDoc]);$kept=is_file(__DIR__.'/../'.$protectedPath);@unlink(__DIR__.'/../'.$protectedPath);invoice_check($kept,'Failed receipt cleanup removed a saved shared invoice document');
    foreach($batchItems as $bi)$pdo->prepare('UPDATE requisition_items SET specification=? WHERE id=?')->execute(['Brand Model '.$bi,$bi]);
    $batchRows=$pdo->prepare('SELECT * FROM requisition_items WHERE requisition_id=?');$batchRows->execute([$req]);$batchRows=$batchRows->fetchAll(PDO::FETCH_ASSOC);
    $batchEntries=[['item_id'=>$batchItems[0],'date'=>date('Y-m-d'),'invoice_id'=>$batchInvoice,'company'=>'HO','quantity'=>2,'unit_serials'=>[$token.'-LAP-A',$token.'-LAP-B'],'unit_price'=>100],['item_id'=>$batchItems[1],'date'=>date('Y-m-d'),'invoice_id'=>$batchInvoice,'company'=>'HO','quantity'=>1,'unit_serials'=>[$token.'-PRINT-A'],'unit_price'=>50]];
    $batchEntries[0]['replacement_warranty']='1 Year Replacement';$batchEntries[0]['service_warranty']='3 Years Service';
    $batchEntries[0]['specification']="Processor: Core i5\nRAM: 16GB | SSD: 512GB";$batchEntries[1]['specification']='Laser, duplex printing';
    $built=build_due_product_receipts($batchEntries,$batchRows,$batchItems[0],[],['HO'=>'Head Office'],fn($company)=>true,get_requisition_invoices($pdo,$req));
    $bad=$batchEntries;$bad[1]['unit_serials']=[$token.'-LAP-A'];invoice_reject(fn()=>build_due_product_receipts($bad,$batchRows,$batchItems[0],[],['HO'=>'Head Office'],fn($company)=>true,get_requisition_invoices($pdo,$req)),'Duplicate serial across products accepted');
    $bad=$batchEntries;$bad[0]['unit_serials']=[$token.'-ONE-ONLY'];invoice_reject(fn()=>build_due_product_receipts($bad,$batchRows,$batchItems[0],[],['HO'=>'Head Office'],fn($company)=>true,get_requisition_invoices($pdo,$req)),'Missing unit serial accepted');
    $bad=$batchEntries;$bad[1]['item_id']=999999999;invoice_reject(fn()=>build_due_product_receipts($bad,$batchRows,$batchItems[0],[],['HO'=>'Head Office'],fn($company)=>true,get_requisition_invoices($pdo,$req)),'Product from outside requisition accepted');
    $metadata=$built['metadata'];foreach(array_keys($built['receiving_now']) as $receivingItem)prepare_due_requisition_invoices($pdo,$req,$receivingItem,$metadata);process_requisition_partial_receiving($pdo,$req,$built['receiving_now'],$metadata);
    foreach([$batchItems[0]=>[$token.'-LAP-A',$token.'-LAP-B'],$batchItems[1]=>[$token.'-PRINT-A']] as $id=>$expectedSerials){$q=$pdo->prepare('SELECT product_prd_serial_number FROM stock_in WHERE requisition_id=? AND requisition_item_id=? ORDER BY id');$q->execute([$req,$id]);invoice_check($q->fetchAll(PDO::FETCH_COLUMN)===$expectedSerials,'Serial numbers were attached to the wrong product');}
    foreach($batchItems as $bi){$q=$pdo->prepare('SELECT brand_model,specification,replacement_warranty,service_warranty FROM stock_in WHERE requisition_id=? AND requisition_item_id=? ORDER BY id');$q->execute([$req,$bi]);foreach($q->fetchAll(PDO::FETCH_ASSOC) as $stock){$expectedSpec=$bi===$batchItems[0]?$batchEntries[0]['specification']:$batchEntries[1]['specification'];if($bi===$batchItems[0])invoice_check($stock['replacement_warranty']==='1 Year Replacement'&&$stock['service_warranty']==='3 Years Service','Both warranties must survive receiving');invoice_check($stock['brand_model']==='Brand Model '.$bi,'Brand/model lost during receiving');invoice_check($stock['specification']===$expectedSpec,'Delivery specification lost or mixed with another product');}}
    $pdo->prepare("INSERT INTO requisition_items(requisition_id,item_name,quantity,requested_qty,received_qty,due_qty,company_name) VALUES (?, ?,2,2,0,2,'HO')")->execute([$req,$token.' Structured Laptop']);
    $specItem=(int)$pdo->lastInsertId();$specInvoice=create_requisition_invoice($pdo,$req,'Spec Shop','SPEC-ONE',date('Y-m-d'),[$specItem=>2],[$doc]);
    $unitValues=[['brand_model'=>'Dell','processor'=>'Core i5','ram'=>'8','ssd'=>'256 GB'],['brand_model'=>'HP','processor'=>'Core i7','ram'=>'16','ssd'=>'512 GB']];
    $specEntry=['item_id'=>$specItem,'date'=>date('Y-m-d'),'invoice_id'=>$specInvoice,'company'=>'HO','quantity'=>2,'unit_serials'=>[$token.'-SPEC-A',$token.'-SPEC-B'],'unit_price'=>100,'unit_specs'=>$unitValues];
    $specItems=[['id'=>$specItem,'item_name'=>'Laptop','requested_qty'=>2,'quantity'=>2,'received_qty'=>0]];
    $bad=$specEntry;$bad['unit_specs']=[$unitValues[0]];invoice_reject(fn()=>build_due_product_receipts([$bad],$specItems,$specItem,[],['HO'=>'Head Office'],fn($c)=>true,get_requisition_invoices($pdo,$req)),'Missing unit specification accepted');
    $bad=$specEntry;$bad['unit_specs'][0]['company_code']='KTL';invoice_reject(fn()=>build_due_product_receipts([$bad],$specItems,$specItem,[],['HO'=>'Head Office'],fn($c)=>true,get_requisition_invoices($pdo,$req)),'Unexpected specification field accepted');
    $specBuilt=build_due_product_receipts([$specEntry],$specItems,$specItem,[],['HO'=>'Head Office'],fn($c)=>true,get_requisition_invoices($pdo,$req));
    $specMeta=$specBuilt['metadata'];prepare_due_requisition_invoices($pdo,$req,$specItem,$specMeta);process_requisition_partial_receiving($pdo,$req,$specBuilt['receiving_now'],$specMeta);
    $q=$pdo->prepare('SELECT brand_model,specification_data,prd_serial_number FROM stock_in WHERE requisition_item_id=? ORDER BY id');$q->execute([$specItem]);$specRows=$q->fetchAll(PDO::FETCH_ASSOC);
    invoice_check(count($specRows)===2,'Structured units missing');
    foreach($specRows as $u=>$row){invoice_check($row['brand_model']===$unitValues[$u]['brand_model'],'Per-unit brand mismatch');$stored=json_decode($row['specification_data'],true);foreach($unitValues[$u] as $key=>$value)invoice_check($stored[$key]===$value,'Per-unit specification mismatch');invoice_check($row['prd_serial_number']===$specEntry['unit_serials'][$u],'Specification associated with wrong serial');}
    $_SESSION=['logged_in'=>true,'role'=>'admin','factory_name'=>'NO_ACCESS'];invoice_reject(fn()=>get_requisition_invoices($pdo,$req),'Cross-company invoice visible');
    $_SESSION=['logged_in'=>true,'role'=>'moderator','factory_name'=>'HO'];invoice_reject(fn()=>create_requisition_invoice($pdo,$req,'No',$token.'-NO',date('Y-m-d'),[$items[2]=>1],[$doc]),'Non-admin created invoice');
    $pdo->rollBack();echo "PASS: five-category shared invoice, 5+5 later deliveries without re-upload, five shops with isolated documents, per-product unit serial mapping, invoice file retention, quantity limits, stock links and role checks. All fixtures rolled back.\n";
}catch(Throwable $e){if($pdo->inTransaction())$pdo->rollBack();fwrite(STDERR,$e->getMessage()."\n".$e->getTraceAsString());exit(1);}
