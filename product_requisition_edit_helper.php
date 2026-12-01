<?php
// Called inside the edit transaction. Item IDs are also referenced by invoices and stock.
function update_product_requisition_items(PDO $pdo, string $req, array $post, bool $super, string $company): array
{
    if (!$pdo->inTransaction()) throw new LogicException('Editing requires a transaction.');
    $q=$pdo->prepare('SELECT * FROM requisition_items WHERE requisition_id=? ORDER BY id FOR UPDATE');
    $q->execute([$req]);$old=[];
    foreach($q->fetchAll(PDO::FETCH_ASSOC) as $row)$old[(int)$row['id']]=$row;
    $protected=[];
    foreach($old as $id=>$row){
        $q=$pdo->prepare('SELECT COUNT(*) FROM requisition_invoice_items WHERE requisition_item_id=?');$q->execute([$id]);
        $linked=(int)$q->fetchColumn();
        $q=$pdo->prepare('SELECT COUNT(*) FROM requisition_vendor_receipts WHERE requisition_item_id=?');$q->execute([$id]);
        $qStock=$pdo->prepare('SELECT COUNT(*) FROM stock_in WHERE requisition_item_id=?');$qStock->execute([$id]);
        $protected[$id]=(int)$qStock->fetchColumn()>0 || (int)$row['received_qty']>0 || $linked>0 || (int)$q->fetchColumn()>0;
    }
    if(in_array(true,$protected,true)){
        $q=$pdo->prepare('SELECT beneficiary_emp_id FROM requisition_beneficiaries WHERE requisition_id=?');$q->execute([$req]);
        $before=$q->fetchAll(PDO::FETCH_COLUMN);
        $q=$pdo->prepare('SELECT beneficiary_name,beneficiary_emp_id FROM requisition_beneficiaries WHERE requisition_id=? ORDER BY id');$q->execute([$req]);
        $originalTargets=array_map(fn($b)=>$b['beneficiary_name'].' ('.$b['beneficiary_emp_id'].')',$q->fetchAll(PDO::FETCH_ASSOC));
        if(array_diff($before,array_map('trim',$post['beneficiary_emp_id']??[])))
            throw new InvalidArgumentException('Keep existing beneficiaries for purchased products. You can add another beneficiary.');
    }
    $rows=[];$seen=[];
    foreach($post['item_name']??[] as $i=>$name){
        $id=(int)($post['item_id'][$i]??0);
        if($id && (!isset($old[$id]) || isset($seen[$id])))throw new InvalidArgumentException('Invalid or repeated product reference. Reload this requisition.');
        if($id)$seen[$id]=true;
        $qty=trim((string)($post['quantity'][$i]??''));
        if(!preg_match('/^[1-9][0-9]*$/D',$qty) || (float)$qty>2147483647)throw new InvalidArgumentException('Quantity must be a positive whole number.');
        $rawUnit = strtoupper(trim((string)($post['quantity_unit'][$i] ?? ($post['unit'][$i] ?? ($id ? ($old[$id]['unit'] ?? 'P') : 'P')))));
        $unit = in_array($rawUnit, ['B', 'BOX']) ? 'B' : 'P';
        $row=['item_name'=>trim($name),'specification'=>trim($post['specification'][$i]??''),'quantity'=>(int)$qty,'unit'=>$unit,
            'company_name'=>$super?trim($post['company_name'][$i]??$company):$company,
            'required_for'=>trim($post['required_for'][$i]??''),'purpose_reason'=>trim($post['purpose_reason'][$i]??''),'product_status'=>trim($post['product_status'][$i]??'New')];
        if($row['item_name']==='')throw new InvalidArgumentException('Product name is required.');
        if(!check_company_access($row['company_name']))throw new InvalidArgumentException('Company access denied.');
        if($id && $protected[$id]){
            foreach(['item_name','specification','quantity','unit','company_name','required_for','product_status'] as $key){
                $before=$key==='quantity'?$old[$id]['requested_qty']:$old[$id][$key];
                if((string)$row[$key] !== (string)$before)throw new InvalidArgumentException('Purchased product details must stay unchanged. Add a new item for the new requirement.');
            }
        }
        if($id && $protected[$id] && stripos($row['required_for'],'All Beneficiaries')!==false && !empty($originalTargets))$row['required_for']=implode(', ',$originalTargets);
        $received=$id?(int)$old[$id]['received_qty']:0;
        $due=max(0,$row['quantity']-$received);
        $rows[]=[$id,$row,$received,$due,$due===0?'Completed':($received>0?'Partial':'Pending')];
    }
    if(!$rows)throw new InvalidArgumentException('At least one product is required.');
    foreach($old as $id=>$row)if(!isset($seen[$id]) && $protected[$id])throw new InvalidArgumentException('A purchased or invoiced product cannot be removed. Add a new product instead.');
    $receivedTotal=0;$dueTotal=0;
    foreach($rows as [$id,$row,$received,$due,$status]){
        // quantity and due_qty are generated from requested_qty / received_qty
        $values=[$row['item_name'],$row['specification'],$row['unit'],$row['company_name'],$row['required_for'],$row['purpose_reason'],$row['product_status'],$row['quantity'],$received,$status];
        if($id){
            $sql='UPDATE requisition_items SET item_name=?,specification=?,unit=?,company_name=?,required_for=?,purpose_reason=?,product_status=?,requested_qty=?,received_qty=?,receiving_status=? WHERE id=? AND requisition_id=?';
            array_push($values,$id,$req);
        }else{
            $sql='INSERT INTO requisition_items(item_name,specification,unit,company_name,required_for,purpose_reason,product_status,requested_qty,received_qty,receiving_status,requisition_id) VALUES (?,?,?,?,?,?,?,?,?,?,?)';$values[]=$req;
        }
        $pdo->prepare($sql)->execute($values);$receivedTotal+=$received;$dueTotal+=$due;
    }
    foreach($old as $id=>$row)if(!isset($seen[$id]))$pdo->prepare('DELETE FROM requisition_items WHERE id=? AND requisition_id=?')->execute([$id,$req]);
    return ['received'=>$receivedTotal,'due'=>$dueTotal];
}
