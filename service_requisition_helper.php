<?php

function ensure_service_requisition_schema(PDO $pdo): void
{
    static $ready = [];
    $key = spl_object_id($pdo);
    if (isset($ready[$key])) return;
    ensure_requisition_number_schema($pdo);
    $sql = file_get_contents(__DIR__ . '/database/migrations/migration_service_requisitions.sql');
    foreach (preg_split('/;\s*(?:\r?\n|$)/', $sql) as $statement) {
        if (trim($statement) !== '') $pdo->exec($statement);
    }
    $columns = $pdo->query('SHOW COLUMNS FROM service_requisitions')->fetchAll(PDO::FETCH_COLUMN);
    $additions = [];
    foreach (['items_json'=>'LONGTEXT NULL','receipts_json'=>'LONGTEXT NULL','next_item_id'=>'INT UNSIGNED NOT NULL DEFAULT 1','next_receipt_id'=>'INT UNSIGNED NOT NULL DEFAULT 1'] as $column=>$definition) {
        if (!in_array($column,$columns,true)) $additions[]='ADD COLUMN '.$column.' '.$definition;
    }
    if ($additions) $pdo->exec('ALTER TABLE service_requisitions '.implode(', ',$additions));
    // Explicit migration must run before serving requests from an older three-table installation.
    if ((int)$pdo->query('SELECT COUNT(*) FROM service_requisitions WHERE items_json IS NULL')->fetchColumn()) {
        throw new RuntimeException('Service storage upgrade required. Run database/migrate_service_single_table.php first.');
    }
    $ready[$key] = true;
}

function service_requisition_text(array $input, string $key, int $limit, bool $required = false): string
{
    if (isset($input[$key]) && !is_scalar($input[$key])) throw new InvalidArgumentException('Invalid ' . str_replace('_', ' ', $key) . '.');
    $value = trim((string) ($input[$key] ?? ''));
    if (($required && $value === '') || mb_strlen($value) > $limit) {
        throw new InvalidArgumentException('Complete ' . str_replace('_', ' ', $key) . ' within ' . $limit . ' characters.');
    }
    return $value;
}

function service_requisition_company(string $company): void
{
    if (!array_key_exists($company, get_factory_names()) || !check_company_access($company)) {
        throw new RuntimeException('Select a company you can access.');
    }
}

function service_requisition_asset(PDO $pdo, int $id, string $company): array
{
    $query = $pdo->prepare('SELECT id,company_code,item_name,brand_model,purbani_serial_number,prd_serial_number,emp_id
        FROM assets WHERE id=? AND company_code=? AND COALESCE(delete_flag,0)=0 AND COALESCE(scrap_flag,0)=0');
    $query->execute([$id, $company]);
    $asset = $query->fetch(PDO::FETCH_ASSOC);
    if (!$asset) throw new InvalidArgumentException('The selected asset is unavailable in this company. Select it again.');
    return $asset;
}

function service_requisition_employee_assets(PDO $pdo, string $employeeId, string $company): array
{
    $query = $pdo->prepare("SELECT a.id,a.item_name,a.brand_model,a.purbani_serial_number,a.prd_serial_number,a.present_condition,
            COALESCE(c.name,c.slug,a.item_name,'Hardware') AS category_display
        FROM assets a
        LEFT JOIN categories c ON c.id=a.category_id
        WHERE a.company_code=?
          AND (
            JSON_UNQUOTE(JSON_EXTRACT(IF(JSON_VALID(a.custom_fields),a.custom_fields,'{}'),'$.existing_user_id'))=?
            OR JSON_UNQUOTE(JSON_EXTRACT(IF(JSON_VALID(a.custom_fields),a.custom_fields,'{}'),'$.purchased_for_user_id'))=?
            OR JSON_UNQUOTE(JSON_EXTRACT(IF(JSON_VALID(a.custom_fields),a.custom_fields,'{}'),'$.user_id'))=?
            OR a.emp_id=?
          )
          AND COALESCE(a.delete_flag,0)=0
          AND COALESCE(a.scrap_flag,0)=0
          AND COALESCE(a.transfer_flag,0)=0
          AND COALESCE(JSON_UNQUOTE(JSON_EXTRACT(IF(JSON_VALID(a.custom_fields),a.custom_fields,'{}'),'$.allocation_scope')),'')<>'stock'
          AND COALESCE(JSON_UNQUOTE(JSON_EXTRACT(IF(JSON_VALID(a.custom_fields),a.custom_fields,'{}'),'$.return_stock.state')),'') NOT IN ('available','repair')
        ORDER BY a.id DESC");
    $query->execute([$company,$employeeId,$employeeId,$employeeId,$employeeId]);
    return $query->fetchAll(PDO::FETCH_ASSOC);
}

function get_service_requisition(PDO $pdo, string $number, bool $lock = false): array
{
    $query = $pdo->prepare('SELECT * FROM service_requisitions WHERE requisition_id=? AND archived_at IS NULL' . ($lock ? ' FOR UPDATE' : ''));
    $query->execute([$number]);
    $request = $query->fetch(PDO::FETCH_ASSOC);
    if (!$request || !check_company_access($request['company_code'])) throw new RuntimeException('Service requisition unavailable or access denied.');
    return service_requisition_decode($request);
}

function service_requisition_decode(array $request): array
{
    $request['items'] = json_decode($request['items_json'] ?? '[]',true,512,JSON_THROW_ON_ERROR) ?: [];
    $request['receipts'] = json_decode($request['receipts_json'] ?? '[]',true,512,JSON_THROW_ON_ERROR) ?: [];
    foreach ($request['items'] as &$item) {
        $item['received_qty']=0;
        foreach ($request['receipts'] as $receipt) if ((int)$receipt['service_item_id']===(int)$item['id']) $item['received_qty']+=(int)$receipt['quantity'];
    }
    unset($item);
    foreach ($request['receipts'] as &$receipt) {
        $receipt['documents']=json_decode($receipt['gate_pass_documents'],true,512,JSON_THROW_ON_ERROR);
        foreach ($request['items'] as $item) if ((int)$item['id']===(int)$receipt['service_item_id']) $receipt['item_name']=$item['item_name'];
    }
    unset($receipt);
    return $request;
}

function can_edit_service_requisition(array $request): bool
{
    return is_super_admin() || is_company_admin() ||
        (!empty($_SESSION['emp_id']) && $request['created_by'] === (string) $_SESSION['emp_id']);
}

function service_requisition_for_token(PDO $pdo, string $token, string $company, bool $lock = false): ?string
{
    $existing = read_reserved_requisition_numbers(static function () use ($pdo, $token, $lock) {
        $query = $pdo->prepare('SELECT requisition_id,company_code,created_by,archived_at FROM service_requisitions WHERE submission_token=?' . ($lock ? ' FOR UPDATE' : ''));
        $query->execute([$token]);
        return $query->fetch(PDO::FETCH_ASSOC);
    });
    if (!$existing) return null;
    if ($existing['company_code'] !== $company || $existing['created_by'] !== (string) ($_SESSION['emp_id'] ?? '')) {
        throw new RuntimeException('This form token belongs to another request.');
    }
    if ($existing['archived_at'] !== null) throw new RuntimeException('This request was archived. Start a new form to create another request.');
    return $existing['requisition_id'];
}

function save_service_requisition(PDO $pdo, array $input): string
{
    if (empty($_SESSION['logged_in'])) throw new RuntimeException('Please sign in again.');
    $company = service_requisition_text($input, 'company_code', 100, true);
    service_requisition_company($company);
    $date = service_requisition_text($input, 'req_date', 10, true);
    requisition_number_year($date);
    if ($date > date('Y-m-d')) throw new InvalidArgumentException('Requisition date cannot be in the future.');
    $joinDate = service_requisition_text($input, 'emp_join_date', 10);
    if ($joinDate !== '') {
        requisition_number_year($joinDate);
        if ($joinDate > $date) throw new InvalidArgumentException('Join date cannot be after requisition date.');
    }
    $status = service_requisition_text($input, 'emp_status', 10, true);
    if (!in_array($status, ['New', 'Old'], true)) throw new InvalidArgumentException('Select New or Old employee status.');
    $type = service_requisition_text($input, 'required_type', 30, true);
    if (!in_array($type, ['Hardware', 'Computer', 'Laptop', 'CCTV', 'Email', 'Internet', 'Software', 'Others'], true)) {
        throw new InvalidArgumentException('Select a valid required type.');
    }
    $header = [
        $date, $joinDate === '' ? null : $joinDate, $status,
        service_requisition_text($input, 'requested_by', 150, true),
        service_requisition_text($input, 'emp_id', 50),
        service_requisition_text($input, 'designation', 150),
        service_requisition_text($input, 'department', 150, true),
        service_requisition_text($input, 'section', 150), $type,
        service_requisition_text($input, 'other_type', 150, $type === 'Others')
    ];
    $rawItems = $input['items'] ?? [];
    if (!is_array($rawItems) || count($rawItems) < 1 || count($rawItems) > 50) throw new InvalidArgumentException('Add between 1 and 50 service items.');
    $token = service_requisition_text($input, 'submission_token', 64, true);
    if (!preg_match('/^[a-f0-9]{64}$/D', $token)) throw new InvalidArgumentException('Invalid form token. Reload the form.');
    $number = service_requisition_text($input, 'requisition_id', 100);
    $own = !$pdo->inTransaction();
    if ($own) $pdo->beginTransaction();
    try {
        if ($number !== '') {
            $old = get_service_requisition($pdo, $number, true);
            if (!can_edit_service_requisition($old)) throw new RuntimeException('You do not have permission to edit this request.');
            if ($old['company_code'] !== $company) throw new InvalidArgumentException('An existing requisition must keep its original company.');
            if ((int) ($input['version'] ?? 0) !== (int) $old['version']) throw new RuntimeException('This request was updated elsewhere. Reload before saving.');
            if (substr($date, 0, 4) !== substr($old['req_date'], 0, 4)) throw new InvalidArgumentException('An existing requisition must keep its numbering year.');
        } else {
            // A repeated submission returns the original saved request.
            $existing = service_requisition_for_token($pdo, $token, $company);
            if ($existing !== null) {
                if ($own) $pdo->commit();
                return $existing;
            }
        }
        $items = [];
        $itemIds = [];
        $assetIds = [];
        foreach ($rawItems as $item) {
            if (!is_array($item)) throw new InvalidArgumentException('Invalid service item.');
            $existingItemId = filter_var($item['id'] ?? 0, FILTER_VALIDATE_INT);
            if ($existingItemId === false || $existingItemId < 0 || ($existingItemId && isset($itemIds[$existingItemId]))) throw new InvalidArgumentException('Invalid service item reference.');
            $oldItem = null;
            if ($existingItemId) {
                foreach ($old['items'] ?? [] as $savedItem) if ((int)$savedItem['id'] === $existingItemId) $oldItem = $savedItem;
                if (!$oldItem) throw new InvalidArgumentException('Service item belongs to another request.');
                $itemIds[$existingItemId] = true;
            }
            $quantity = filter_var($item['quantity'] ?? null, FILTER_VALIDATE_INT);
            if ($quantity === false || $quantity < 1 || $quantity > 100000) throw new InvalidArgumentException('Enter a positive whole quantity for every item.');
            $assetId = filter_var($item['asset_id'] ?? 0, FILTER_VALIDATE_INT);
            if ($assetId === false || $assetId < 0) throw new InvalidArgumentException('Invalid asset selection.');
            if ($oldItem && (int)$oldItem['received_qty'] > 0 && ($quantity !== (int)$oldItem['quantity'] || $assetId !== (int)$oldItem['asset_id'])) throw new InvalidArgumentException('Received service items must keep their device and quantity.');
            $asset = [];
            if ($assetId) {
                if ($quantity !== 1 || isset($assetIds[$assetId])) throw new InvalidArgumentException('Each selected device must appear once with quantity 1.');
                $assetIds[$assetId] = true;
                // Preserve the original device identifiers when editing a saved request.
                foreach ($old['items'] ?? [] as $savedItem) {
                    if ((int) $savedItem['asset_id'] === $assetId) {
                        $asset = ['item_name'=>$savedItem['asset_name'], 'brand_model'=>'',
                            'prd_serial_number'=>$savedItem['hardware_serial'], 'purbani_serial_number'=>$savedItem['purbani_serial']];
                    }
                }
                if (!$asset) $asset = service_requisition_asset($pdo, $assetId, $company);
            }
            $itemStatus = service_requisition_text($item, 'request_status', 15, true);
            if (!in_array($itemStatus, ['New', 'Replacement'], true)) throw new InvalidArgumentException('Select New or Replacement for each item.');
            $items[] = ['id'=>$existingItemId,'values'=>[
                $assetId ?: null, service_requisition_text($item, 'item_name', 255, true), $quantity,
                service_requisition_text($item, 'user_required_for', 500, true),
                service_requisition_text($item, 'beneficiary_emp_id', 50),
                service_requisition_text($item, 'purpose_reason', 5000, true), $itemStatus,
                trim(($asset['item_name'] ?? '') . ' ' . ($asset['brand_model'] ?? '')),
                $asset['prd_serial_number'] ?? '', $asset['purbani_serial_number'] ?? '',
                service_requisition_text($item, 'beneficiary_designation', 150),
                service_requisition_text($item, 'beneficiary_department', 150),
                service_requisition_text($item, 'beneficiary_section', 150)
            ]];
        }
        foreach ($old['items'] ?? [] as $savedItem) {
            if ((int)$savedItem['received_qty'] > 0 && !isset($itemIds[(int)$savedItem['id']])) throw new InvalidArgumentException('A received service item cannot be removed.');
        }
        if ($number !== '') {
            $id = (int) $old['id'];
            $query = $pdo->prepare('UPDATE service_requisitions SET req_date=?,emp_join_date=?,emp_status=?,requested_by=?,emp_id=?,designation=?,department=?,section=?,required_type=?,other_type=?,version=version+1 WHERE id=?');
            $query->execute(array_merge($header, [$id]));
        } else {
            $query = $pdo->prepare('INSERT INTO service_requisitions(requisition_id,company_code,req_date,emp_join_date,emp_status,requested_by,emp_id,designation,department,section,required_type,other_type,created_by,submission_token,items_json,receipts_json) VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?)');
            try {
                $number = insert_numbered_requisition($pdo, $company, 'Service', $date, $query,
                    array_merge([$company], $header, [(string) ($_SESSION['emp_id'] ?? ''), $token, '[]', '[]']));
            } catch (PDOException $error) {
                if (($error->errorInfo[1] ?? 0) !== 1062 || !str_contains($error->errorInfo[2] ?? '', 'service_submission_token')) throw $error;
                $existing = service_requisition_for_token($pdo, $token, $company, true);
                if ($existing === null) throw $error;
                if ($own) $pdo->commit();
                return $existing;
            }
            $id = (int) $pdo->lastInsertId();
        }
        $nextId=(int)($old['next_item_id'] ?? 1);
        $stored=[];
        $keys=['asset_id','item_name','quantity','user_required_for','beneficiary_emp_id','purpose_reason','request_status','asset_name','hardware_serial','purbani_serial','beneficiary_designation','beneficiary_department','beneficiary_section'];
        foreach ($items as $index=>$item) {
            $stored[]=array_merge(['id'=>$item['id'] ?: $nextId++,'service_requisition_id'=>$id,'line_no'=>$index+1],array_combine($keys,$item['values']));
        }
        $pdo->prepare('UPDATE service_requisitions SET items_json=?,next_item_id=? WHERE id=?')->execute([json_encode($stored,JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE),$nextId,$id]);
        if ($own) $pdo->commit();
        return $number;
    } catch (Throwable $error) {
        if ($own && $pdo->inTransaction()) $pdo->rollBack();
        throw $error;
    }
}

function service_requisition_history(PDO $pdo, ?string $company, string $employee = ''): array
{
    $rows=[];
    foreach (service_requisition_rows($pdo,$company) as $request) {
        if ($employee !== '' && $request['emp_id'] !== $employee && !array_filter($request['items'],static fn($i)=>$i['beneficiary_emp_id']===$employee)) continue;
        foreach ($request['items'] as $item) $rows[]=array_merge($request,$item,['id'=>$request['id']]);
    }
    $records = [];
    foreach ($rows as $row) {
        if (!check_company_access($row['company_code'])) continue;
        $number = $row['requisition_id'];
        if (!isset($records[$number])) {
            $category = ['key'=>'service','name'=>'Service Requisition','icon'=>'fas fa-screwdriver-wrench','badge_class'=>'badge-cat-accessories'];
            $records[$number] = [
                'type'=>'Service Requisition','is_service'=>true,'is_email'=>false,
                'category_meta'=>$category,'category_badges'=>[$category],'category_keys'=>['service'],
                'requisition_id'=>$number,'req_date'=>$row['req_date'],'created_at'=>$row['created_at'],
                'beneficiary_name'=>$row['user_required_for'],'beneficiary_emp_id'=>$row['beneficiary_emp_id'],
                'beneficiary_designation'=>$row['beneficiary_designation'],'beneficiary_dept'=>$row['beneficiary_department'],'beneficiary_section'=>$row['beneficiary_section'],
                'beneficiaries_list'=>[],'items_list'=>[],'details'=>'',
                'print_url'=>'print_service_req.php?req_id='.urlencode($number),
                'edit_url'=>'service_requisition.php?req_id='.urlencode($number),
                'receiving_status'=>'N/A','sum_requested'=>0,'sum_received'=>0,'sum_due'=>0
            ];
        }
        $beneficiaryKey = $row['beneficiary_emp_id'] !== '' ? $row['beneficiary_emp_id'] : $row['user_required_for'];
        $records[$number]['beneficiaries_list'][$beneficiaryKey] = ['name'=>$row['user_required_for'],'emp_id'=>$row['beneficiary_emp_id'],'designation'=>$row['beneficiary_designation']];
        $records[$number]['items_list'][] = $row;
        $records[$number]['sum_requested'] += (int)$row['quantity'];
        $records[$number]['sum_received'] += (int)$row['received_qty'];
        $records[$number]['sum_due'] += max(0,(int)$row['quantity']-(int)$row['received_qty']);
        $records[$number]['details'] .= $row['item_name'].' '.$row['user_required_for'].' '.$row['beneficiary_designation'].' '.$row['beneficiary_department'].' '.$row['beneficiary_section'].' '.$row['purpose_reason'].' '.$row['asset_name'].' '.$row['hardware_serial'].' '.$row['purbani_serial']."\n";
    }
    foreach ($records as &$record) {
        $record['beneficiaries_list'] = array_values($record['beneficiaries_list']);
        $record['receiving_status'] = $record['sum_due']===0 ? 'Service received' : ($record['sum_received']>0 ? 'Partially received' : 'Awaiting service return');
    }
    unset($record);
    return array_values($records);
}

function service_requisition_rows(PDO $pdo, ?string $company=null): array
{
    $sql='SELECT * FROM service_requisitions WHERE archived_at IS NULL'; $params=[];
    if ($company !== null && $company !== '' && $company !== 'all') { $sql.=' AND company_code=?'; $params[]=$company; }
    try { $query=$pdo->prepare($sql.' ORDER BY id DESC'); $query->execute($params); }
    catch (PDOException $e) { if (($e->errorInfo[1]??0)===1146) return []; throw $e; }
    $rows=[];
    foreach ($query->fetchAll(PDO::FETCH_ASSOC) as $row) if(check_company_access($row['company_code'])) $rows[]=service_requisition_decode($row);
    return $rows;
}

function service_gate_pass_is_referenced(PDO $pdo,string $path): bool
{
    $query=$pdo->query('SELECT receipts_json FROM service_requisitions');
    foreach ($query as $row) foreach (json_decode($row['receipts_json']??'[]',true,512,JSON_THROW_ON_ERROR) ?: [] as $receipt) {
        foreach(json_decode($receipt['gate_pass_documents'],true,512,JSON_THROW_ON_ERROR) as $doc) if(($doc['payment_slip_path']??'')===$path) return true;
    }
    return false;
}
