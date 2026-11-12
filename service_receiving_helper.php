<?php
require_once __DIR__ . '/service_requisition_helper.php';

function service_receiving_rows(PDO $pdo, ?string $company = null): array
{
    $rows=[];
    foreach (service_requisition_rows($pdo,$company) as $request) foreach ($request['items'] as $item) {
        $rows[]=array_merge($item,['requisition_id'=>$request['requisition_id'],'company_code'=>$request['company_code'],'req_date'=>$request['req_date'],'req_created_at'=>$request['created_at']]);
    }
    return $rows;
}

function get_service_due_items(PDO $pdo, array $filters = [], ?string $company = null): array
{
    if (!empty($filters['category']) && !in_array($filters['category'], ['all','service'], true)) return [];
    $company = $company ?: ($filters['company'] ?? null);
    $items = [];
    foreach (service_receiving_rows($pdo, $company) as $row) {
        $due = max(0, (int)$row['quantity'] - (int)$row['received_qty']);
        if (!$due) continue;
        $specification = implode(' · ', array_filter([$row['asset_name'],$row['purbani_serial'],$row['hardware_serial'],$row['purpose_reason']]));
        $search = mb_strtolower(implode(' ', [$row['requisition_id'],$row['item_name'],$row['user_required_for'],$row['beneficiary_emp_id'],$row['beneficiary_department'],$specification,$row['company_code']]));
        if (trim($filters['q'] ?? '') !== '' && mb_strpos($search, mb_strtolower(trim($filters['q']))) === false) continue;
        $items[] = [
            'is_service'=>true,'item_id'=>(int)$row['id'],'requisition_id'=>$row['requisition_id'],
            'item_name'=>$row['item_name'],'specification'=>$specification,
            'requested_qty'=>(int)$row['quantity'],'received_qty'=>(int)$row['received_qty'],'due_qty'=>$due,
            'req_date'=>$row['req_date'],'company_code'=>$row['company_code'],
            'beneficiary_name'=>$row['user_required_for'],'beneficiary_emp_id'=>$row['beneficiary_emp_id'],
            'beneficiary_designation'=>$row['beneficiary_designation'],'beneficiary_dept'=>$row['beneficiary_department'],'beneficiary_section'=>$row['beneficiary_section'],
            'category_name'=>'Service return','category_meta'=>['key'=>'service','name'=>'Service return','icon'=>'fas fa-screwdriver-wrench'],
            'created_at'=>$row['req_created_at'],
            'print_url'=>'print_service_req.php?req_id='.urlencode($row['requisition_id']),
            'edit_url'=>'service_requisition.php?req_id='.urlencode($row['requisition_id'])
        ];
    }
    return $items;
}

function get_service_receiving_metrics(PDO $pdo, ?string $company = null): array
{
    $metrics = ['total_due_qty'=>0,'total_due_items'=>0,'total_due_requisitions'=>0,'total_requested_qty'=>0,'total_received_qty'=>0,'total_completed_items'=>0];
    $requests = [];
    foreach (service_receiving_rows($pdo, $company) as $row) {
        $quantity = (int)$row['quantity']; $received = (int)$row['received_qty']; $due = max(0,$quantity-$received);
        $metrics['total_requested_qty'] += $quantity;
        $metrics['total_received_qty'] += $received;
        $metrics['total_due_qty'] += $due;
        if ($due) { ++$metrics['total_due_items']; $requests[$row['requisition_id']] = true; }
        else ++$metrics['total_completed_items'];
    }
    $metrics['total_due_requisitions'] = count($requests);
    return $metrics;
}

function receive_service_product(PDO $pdo, string $number, int $itemId, ?int $quantity, string $token, callable $storeGatePass): array
{
    if (empty($_SESSION['logged_in']) || !(is_super_admin() || is_company_admin())) throw new RuntimeException('Administrator access required.');
    if (!preg_match('/^[a-f0-9]{64}$/D', $token)) throw new InvalidArgumentException('Reopen Receive before submitting.');
    $own = !$pdo->inTransaction();
    if ($own) $pdo->beginTransaction();
    try {
        $request = get_service_requisition($pdo,$number,true);
        $item=null;
        foreach($request['items'] as $candidate) if((int)$candidate['id']===$itemId) $item=$candidate;
        if(!$item) throw new InvalidArgumentException('This product does not belong to the service requisition.');
        foreach($request['receipts'] as $existing) if(hash_equals($existing['submission_token'],$token)) {
            if((int)$existing['service_item_id']!==$itemId) throw new InvalidArgumentException('This submission belongs to another product.');
            if($own) $pdo->commit();
            return ['id'=>(int)$existing['id'],'quantity'=>(int)$existing['quantity'],'duplicate'=>true];
        }
        $due=max(0,(int)$item['quantity']-(int)$item['received_qty']);
        $quantity ??= $due;
        if ($quantity < 1 || $quantity > $due) throw new InvalidArgumentException('Receiving quantity exceeds the remaining service units. Reopen Receive.');
        $documents = $storeGatePass();
        if (count($documents) !== 1 || empty($documents[0]['payment_slip_path'])) throw new InvalidArgumentException('Upload one signed gate pass.');
        $id=(int)$request['next_receipt_id'];
        $receipts=json_decode($request['receipts_json']??'[]',true,512,JSON_THROW_ON_ERROR) ?: [];
        $receipts[]=['id'=>$id,'service_item_id'=>$itemId,'quantity'=>$quantity,'received_date'=>date('Y-m-d'),'gate_pass_documents'=>json_encode($documents,JSON_THROW_ON_ERROR),'received_by'=>(string)($_SESSION['emp_id']??''),'submission_token'=>$token,'created_at'=>date('Y-m-d H:i:s')];
        $pdo->prepare('UPDATE service_requisitions SET receipts_json=?,next_receipt_id=?,version=version+1 WHERE id=?')->execute([json_encode($receipts,JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE),$id+1,$request['id']]);
        if ($own) $pdo->commit();
        return ['id'=>$id,'quantity'=>$quantity,'duplicate'=>false];
    } catch (Throwable $error) {
        if ($own && $pdo->inTransaction()) $pdo->rollBack();
        throw $error;
    }
}
