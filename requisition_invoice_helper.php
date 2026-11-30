<?php
function ensure_requisition_invoice_schema(PDO $pdo): void {
    static $ready=[];$key=spl_object_id($pdo);if(isset($ready[$key]))return;
    ensure_requisition_vendor_schema($pdo);
    $pdo->exec("CREATE TABLE IF NOT EXISTS requisition_invoices (
        id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
        requisition_id VARCHAR(100) NOT NULL,
        vendor_name VARCHAR(255) NOT NULL,
        invoice_no VARCHAR(255) NOT NULL,
        invoice_date DATE NOT NULL,
        documents LONGTEXT NOT NULL,
        created_by VARCHAR(100) NULL,
        created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
        UNIQUE KEY invoice_identity(requisition_id,vendor_name,invoice_no)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
    $pdo->exec("CREATE TABLE IF NOT EXISTS requisition_invoice_items (
        invoice_id BIGINT UNSIGNED NOT NULL,
        requisition_item_id INT NOT NULL,
        quantity INT UNSIGNED NOT NULL,
        PRIMARY KEY(invoice_id,requisition_item_id),
        INDEX invoice_item_lookup(requisition_item_id)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
    $columns=$pdo->query('SHOW COLUMNS FROM requisition_vendor_receipts')->fetchAll(PDO::FETCH_COLUMN);
    if(!in_array('invoice_id',$columns,true))$pdo->exec('ALTER TABLE requisition_vendor_receipts ADD COLUMN invoice_id BIGINT UNSIGNED NULL, ADD INDEX receipt_invoice_item(invoice_id,requisition_item_id)');
    $ready[$key]=true;
}
function requisition_invoice_access(PDO $pdo,string $req,bool $write=false): array {
    if($write&&!inventory_can_manage_module($pdo,'receiving'))throw new RuntimeException('Administrator access required.');
    $q=$pdo->prepare('SELECT * FROM product_requisition WHERE requisition_id=?'.($write?' FOR UPDATE':''));$q->execute([$req]);$parent=$q->fetch(PDO::FETCH_ASSOC);
    if(!$parent||!check_company_access($parent['company_name']?:'HO'))throw new RuntimeException('Requisition unavailable or company access denied.');
    return $parent;
}
function delete_requisition_invoice(PDO $pdo, string $req, int $invoiceId): void {
    if ($invoiceId < 1) throw new InvalidArgumentException('Select an invoice to delete.');
    $own = !$pdo->inTransaction();
    if ($own) $pdo->beginTransaction();
    try {
        requisition_invoice_access($pdo, $req, true);
        $query = $pdo->prepare('SELECT id FROM requisition_invoices WHERE id=? AND requisition_id=? FOR UPDATE');
        $query->execute([$invoiceId, $req]);
        if (!$query->fetchColumn()) throw new InvalidArgumentException('Invoice is unavailable. Refresh the invoice list.');
        $query = $pdo->prepare('SELECT COUNT(*) FROM requisition_vendor_receipts WHERE invoice_id=?');
        $query->execute([$invoiceId]);
        if ((int) $query->fetchColumn() > 0) {
            throw new RuntimeException('This invoice has received products and must be kept with their receiving history.');
        }
        $pdo->prepare('DELETE FROM requisition_invoice_items WHERE invoice_id=?')->execute([$invoiceId]);
        $pdo->prepare('DELETE FROM requisition_invoices WHERE id=? AND requisition_id=?')->execute([$invoiceId, $req]);
        // Documents can be shared with another invoice or a historical receipt.
        if ($own) $pdo->commit();
    } catch (Throwable $error) {
        if ($own && $pdo->inTransaction()) $pdo->rollBack();
        throw $error;
    }
}

function get_requisition_invoices(PDO $pdo,string $req): array {
    requisition_invoice_access($pdo,$req);
    $q=$pdo->prepare('SELECT id,vendor_name,invoice_no,invoice_date,documents FROM requisition_invoices WHERE requisition_id=? ORDER BY id');$q->execute([$req]);$rows=$q->fetchAll(PDO::FETCH_ASSOC);
    foreach($rows as &$row){
        $row['documents']=json_decode($row['documents'],true)?:[];
        $items=$pdo->prepare('SELECT requisition_item_id,quantity FROM requisition_invoice_items WHERE invoice_id=?');$items->execute([$row['id']]);$row['items']=[];
        foreach($items->fetchAll(PDO::FETCH_ASSOC) as $item){$used=$pdo->prepare('SELECT COALESCE(SUM(quantity),0) FROM requisition_vendor_receipts WHERE invoice_id=? AND requisition_item_id=?');$used->execute([$row['id'],$item['requisition_item_id']]);$item['received']=(int)$used->fetchColumn();$item['remaining']=max(0,(int)$item['quantity']-$item['received']);
            $last=$pdo->prepare('SELECT unit_price,company_code FROM requisition_vendor_receipts WHERE invoice_id=? AND requisition_item_id=? ORDER BY id DESC LIMIT 1');$last->execute([$row['id'],$item['requisition_item_id']]);$item['last_receipt']=$last->fetch(PDO::FETCH_ASSOC)?:null;
            $reserved=$pdo->prepare('SELECT COALESCE(SUM(quantity),0) FROM requisition_invoice_items WHERE requisition_item_id=?');$reserved->execute([$item['requisition_item_id']]);$item['total_covered']=(int)$reserved->fetchColumn();
            $row['items'][(int)$item['requisition_item_id']]=$item;}
    }unset($row);return $rows;
}

// Explicitly reuse a saved invoice for an uninvoiced balance; never infer a shop automatically.
function extend_requisition_invoice_coverage(PDO $pdo,string $req,int $invoiceId,int $itemId,int $additional,int $expected): void {
    if($additional<1)throw new InvalidArgumentException('Enter a positive remaining quantity.');
    $own=!$pdo->inTransaction();if($own)$pdo->beginTransaction();
    try{
        requisition_invoice_access($pdo,$req,true);
        $q=$pdo->prepare('SELECT requested_qty,quantity,received_qty FROM requisition_items WHERE id=? AND requisition_id=? FOR UPDATE');$q->execute([$itemId,$req]);$item=$q->fetch(PDO::FETCH_ASSOC);
        if(!$item)throw new InvalidArgumentException('Product does not belong to this requisition.');
        $q=$pdo->prepare('SELECT id FROM requisition_invoices WHERE id=? AND requisition_id=? FOR UPDATE');$q->execute([$invoiceId,$req]);if(!$q->fetchColumn())throw new InvalidArgumentException('Invoice does not belong to this requisition.');
        $q=$pdo->prepare('SELECT quantity FROM requisition_invoice_items WHERE invoice_id=? AND requisition_item_id=? FOR UPDATE');$q->execute([$invoiceId,$itemId]);$current=$q->fetchColumn();
        if(($current===false&&$expected!==0)||($current!==false&&(int)$current!==$expected))throw new RuntimeException('Invoice quantity changed. Reopen Receive before trying again.');
        $q=$pdo->prepare('SELECT COALESCE(SUM(quantity),0) FROM requisition_invoice_items WHERE requisition_item_id=?');$q->execute([$itemId]);$total=(int)$q->fetchColumn();$requested=(int)($item['requested_qty']?:$item['quantity']);
        if($additional>$requested-(int)$item['received_qty']||$total+$additional>$requested)throw new InvalidArgumentException('Remaining quantity is already covered or exceeds the requisition balance.');
        if($current===false)$pdo->prepare('INSERT INTO requisition_invoice_items(invoice_id,requisition_item_id,quantity) VALUES (?,?,?)')->execute([$invoiceId,$itemId,$additional]);
        else $pdo->prepare('UPDATE requisition_invoice_items SET quantity=quantity+? WHERE invoice_id=? AND requisition_item_id=?')->execute([$additional,$invoiceId,$itemId]);
        if($own)$pdo->commit();
    }catch(Throwable $e){if($own&&$pdo->inTransaction())$pdo->rollBack();throw $e;}
}
// Add several explicitly selected products to one saved shop invoice atomically.
function add_requisition_invoice_products(PDO $pdo,string $req,int $invoiceId,array $coverage,array $expected): void {
    if(!$coverage || count($coverage)>100)throw new InvalidArgumentException('Select between 1 and 100 invoice products.');
    $own=!$pdo->inTransaction();if($own)$pdo->beginTransaction();
    try{
        requisition_invoice_access($pdo,$req,true);
        foreach($coverage as $item=>$quantity){
            if(!ctype_digit((string)$item)||filter_var($quantity,FILTER_VALIDATE_INT)===false||filter_var($expected[$item]??null,FILTER_VALIDATE_INT)===false)throw new InvalidArgumentException('Invalid invoice product quantity.');
            extend_requisition_invoice_coverage($pdo,$req,$invoiceId,(int)$item,(int)$quantity,(int)$expected[$item]);
        }
        if($own)$pdo->commit();
    }catch(Throwable $error){if($own&&$pdo->inTransaction())$pdo->rollBack();throw $error;}
}

function create_requisition_invoice(PDO $pdo,string $req,string $vendor,string $number,string $date,array $coverage,array $documents,bool $reallocateUnreceived=false): int {
    $vendor=trim($vendor);$number=trim($number);$parsed=DateTimeImmutable::createFromFormat('!Y-m-d',$date);
    if($vendor===''||$number===''||strlen($vendor)>255||strlen($number)>255||!$parsed||$parsed->format('Y-m-d')!==$date||$date>date('Y-m-d'))throw new InvalidArgumentException('Enter vendor, invoice number and a valid invoice date.');
    if(!$documents||!$coverage)throw new InvalidArgumentException('Attach an invoice and select its products and quantities.');
    $own=!$pdo->inTransaction();if($own)$pdo->beginTransaction();
    try{
        requisition_invoice_access($pdo,$req,true);
        foreach($coverage as $item=>$qty){
            if(!ctype_digit((string)$item)||filter_var($qty,FILTER_VALIDATE_INT)===false||(int)$qty<1)throw new InvalidArgumentException('Invoice quantities must be positive whole numbers.');
            $q=$pdo->prepare('SELECT requested_qty,quantity FROM requisition_items WHERE id=? AND requisition_id=? FOR UPDATE');$q->execute([$item,$req]);$row=$q->fetch(PDO::FETCH_ASSOC);
            if(!$row)throw new InvalidArgumentException('Invoice product does not belong to this requisition.');
            $q=$pdo->prepare('SELECT COALESCE(SUM(quantity),0) FROM requisition_invoice_items WHERE requisition_item_id=?');$q->execute([$item]);
            $allocated=(int)$q->fetchColumn();
            $excess=max(0,$allocated+(int)$qty-(int)($row['requested_qty']?:$row['quantity']));
            if($excess && !$reallocateUnreceived)throw new InvalidArgumentException('Invoice coverage exceeds requested quantity. Check existing invoices.');
            if($excess){
                // Only the explicitly confirmed, not-yet-received allocation can move shops.
                $links=$pdo->prepare('SELECT ii.invoice_id,ii.quantity FROM requisition_invoice_items ii JOIN requisition_invoices i ON i.id=ii.invoice_id WHERE ii.requisition_item_id=? AND i.requisition_id=? ORDER BY ii.invoice_id FOR UPDATE');
                $links->execute([$item,$req]);
                foreach($links->fetchAll(PDO::FETCH_ASSOC) as $link){
                    $used=$pdo->prepare('SELECT COALESCE(SUM(quantity),0) FROM requisition_vendor_receipts WHERE invoice_id=? AND requisition_item_id=?');$used->execute([$link['invoice_id'],$item]);
                    $move=min($excess,max(0,(int)$link['quantity']-(int)$used->fetchColumn()));
                    if(!$move)continue;
                    $left=(int)$link['quantity']-$move;
                    if($left)$pdo->prepare('UPDATE requisition_invoice_items SET quantity=? WHERE invoice_id=? AND requisition_item_id=?')->execute([$left,$link['invoice_id'],$item]);
                    else $pdo->prepare('DELETE FROM requisition_invoice_items WHERE invoice_id=? AND requisition_item_id=?')->execute([$link['invoice_id'],$item]);
                    $excess-=$move;if(!$excess)break;
                }
                if($excess)throw new InvalidArgumentException('Some units have already been received. Reload and select only the remaining units.');
            }
        }
        $pdo->prepare('INSERT INTO requisition_invoices(requisition_id,vendor_name,invoice_no,invoice_date,documents,created_by) VALUES (?,?,?,?,?,?)')->execute([$req,$vendor,$number,$date,json_encode($documents,JSON_THROW_ON_ERROR),$_SESSION['emp_id']??null]);$id=(int)$pdo->lastInsertId();
        $q=$pdo->prepare('INSERT INTO requisition_invoice_items(invoice_id,requisition_item_id,quantity) VALUES (?,?,?)');
        foreach($coverage as $item=>$qty){
            $q->execute([$id,$item,$qty]);
            // Explicitly adopting an old slip also retains its already received quantities.
            $paths=array_column($documents,'payment_slip_path');$marks=implode(',',array_fill(0,count($paths),'?'));
            $old=$pdo->prepare("SELECT id,quantity FROM requisition_vendor_receipts WHERE invoice_id IS NULL AND requisition_id=? AND requisition_item_id=? AND vendor_name=? AND invoice_no=? AND document_path IN ($marks) FOR UPDATE");
            $old->execute(array_merge([$req,$item,$vendor,$number],$paths));$receipts=$old->fetchAll(PDO::FETCH_ASSOC);
            if(array_sum(array_column($receipts,'quantity'))>(int)$qty)throw new InvalidArgumentException('Invoice quantity is below the quantity already received against this slip.');
            $adopt=$pdo->prepare('UPDATE requisition_vendor_receipts SET invoice_id=? WHERE id=?');foreach($receipts as $receipt)$adopt->execute([$id,$receipt['id']]);
        }
        if($own)$pdo->commit();return $id;
    }catch(Throwable $e){if($own&&$pdo->inTransaction())$pdo->rollBack();throw $e;}
}
// Runs under the receipt transaction, after item locks. Never trusts a client file path.
function apply_requisition_invoice(PDO $pdo,string $req,int $id,int $item,int $qty,array &$metadata,string $vendorKey): array {
    if(!$pdo->inTransaction())throw new RuntimeException('Invoice receiving requires a transaction.');
    $q=$pdo->prepare('SELECT * FROM requisition_invoices WHERE id=? AND requisition_id=? FOR UPDATE');$q->execute([$id,$req]);$invoice=$q->fetch(PDO::FETCH_ASSOC);
    if(!$invoice)throw new InvalidArgumentException('Selected invoice does not belong to this requisition.');
    $q=$pdo->prepare('SELECT quantity FROM requisition_invoice_items WHERE invoice_id=? AND requisition_item_id=?');$q->execute([$id,$item]);$covered=(int)$q->fetchColumn();
    $q=$pdo->prepare('SELECT COALESCE(SUM(quantity),0) FROM requisition_vendor_receipts WHERE invoice_id=? AND requisition_item_id=?');$q->execute([$id,$item]);$used=(int)$q->fetchColumn();
    if($qty<1||$qty>$covered-$used)throw new InvalidArgumentException('Selected invoice has insufficient quantity for this product.');
    foreach(json_decode($invoice['documents'],true)?:[] as $doc){$doc['vendor_key']=$vendorKey;$metadata['payment_documents'][]=$doc;}
    return $invoice;
}

// Due Items saves new invoices and the delivery atomically, with the same shared ledger.
function prepare_due_requisition_invoices(PDO $pdo,string $req,int $item,array &$metadata): void {
    if(!$pdo->inTransaction())throw new RuntimeException('Invoice preparation requires a transaction.');
    requisition_invoice_access($pdo,$req,true);$groups=[];
    foreach($metadata['vendor_lines'][$item] as $index=>$line){
        if(!empty($line['invoice_id']))continue;
        $key=strtolower(trim($line['vendor'])).'\0'.strtolower(trim($line['invoice']));
        $coverage=filter_var($line['invoice_coverage']??$line['quantity'],FILTER_VALIDATE_INT);
        if($coverage===false||$coverage<(int)$line['quantity'])throw new InvalidArgumentException('Total invoice quantity must include the units received now.');
        if(!isset($groups[$key]))$groups[$key]=['vendor'=>$line['vendor'],'number'=>$line['invoice'],'date'=>$line['receiving_date'],'coverage'=>0,'receiving'=>0,'indices'=>[],'documents'=>[]];
        $groups[$key]['coverage']=max($groups[$key]['coverage'],$coverage);$groups[$key]['receiving']+=(int)$line['quantity'];$groups[$key]['indices'][]=$index;
        foreach($metadata['payment_documents']??[] as $document)if(($document['vendor_key']??'')===$item.':'.$index){unset($document['vendor_key']);$groups[$key]['documents'][]=$document;}
    }
    foreach($groups as $group){
        $q=$pdo->prepare('SELECT id FROM requisition_invoices WHERE requisition_id=? AND vendor_name=? AND invoice_no=? FOR UPDATE');$q->execute([$req,$group['vendor'],$group['number']]);$id=(int)$q->fetchColumn();
        if(!$id)$id=create_requisition_invoice($pdo,$req,$group['vendor'],$group['number'],$group['date'],[$item=>max($group['coverage'],$group['receiving'])],$group['documents']);
        else {
            // The user explicitly entered this shop and invoice for this product.
            $coverageQuery=$pdo->prepare('SELECT quantity FROM requisition_invoice_items WHERE invoice_id=? AND requisition_item_id=?');
            $coverageQuery->execute([$id,$item]);
            if($coverageQuery->fetchColumn()===false) {
                extend_requisition_invoice_coverage($pdo,$req,$id,$item,max($group['coverage'],$group['receiving']),0);
            }
        }
        foreach($group['indices'] as $index)$metadata['vendor_lines'][$item][$index]['invoice_id']=$id;
    }
}
