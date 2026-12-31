<?php
require_once __DIR__.'/internal_transfer_helper.php';
require_once __DIR__.'/stock_purchase_provenance.php';
require_once __DIR__.'/old_stock_ledger_helper.php';
require_once __DIR__.'/asset_spec_schema.php';

require_once __DIR__.'/employee_lookup_helper.php';
function office_employee_companies(string $company): array {return employee_company_aliases($company);}
function office_receiving_employee($pdo,string $company,string $id,bool $lock=false): array {
    if(InventoryCompanyScope::$active && (!inventory_can_module($pdo,'transfers') || !preg_match('/^[0-9]{1,10}$/',$id)))throw new RuntimeException('Transfer employee lookup is not available.');
    $previous=InventoryCompanyScope::$transferEmployee;
    try{InventoryCompanyScope::$transferEmployee=[$company,$id];return find_company_employee($pdo,$company,$id,$lock);}
    finally{InventoryCompanyScope::$transferEmployee=$previous;}
}
function office_purchase_origin(array $fields,array $asset): array {
    if(!empty($fields['office_transfer']['purchase_origin']))return $fields['office_transfer']['purchase_origin'];
    $archived=$fields['return_stock']['procurement_assignment']??[];
    $fields=array_replace($fields,$archived);
    $holder=internal_asset_holder($fields);
    $origin=['name'=>trim((string)($fields['purchased_for_user']??$fields['purchase_for']??'')),
        'emp_id'=>(string)($fields['purchased_for_user_id']??''),
        'designation'=>$fields['purchased_for_user_designation']??'',
        'department'=>$fields['purchased_for_dept']??'',
        'section'=>$fields['purchased_for_user_section']??'',
        'company'=>$fields['purchased_for_user_company']??$asset['company_code']];
    if($origin['name']===''&&$origin['emp_id']==='')$origin=array_replace($origin,$holder);
    if(empty($origin['name'])&&empty($origin['emp_id']))throw new RuntimeException('Purchased For User is missing. Complete the original purchase beneficiary before transferring this device.');
    return $origin;
}
function process_office_asset_transfer($pdo,int $assetId,string $destination,string $employeeId,string $version,string $date,string $note='',bool $preview=false): array {
    $names=get_factory_names();
    if(!isset($names[$destination]))throw new InvalidArgumentException('Select a valid destination office.');
    $parsed=DateTimeImmutable::createFromFormat('!Y-m-d',$date,new DateTimeZone('Asia/Dhaka'));
    if(!$parsed||$parsed->format('Y-m-d')!==$date||$date>(new DateTimeImmutable('now',new DateTimeZone('Asia/Dhaka')))->format('Y-m-d'))throw new InvalidArgumentException('Select a valid transfer date, today or earlier.');
    $note=trim($note);if(strlen($note)>1000)throw new InvalidArgumentException('Keep transfer notes within 1000 characters.');
    $own=!$pdo->inTransaction();if($own)$pdo->beginTransaction();else $pdo->exec('SAVEPOINT office_transfer');
    try {
        $q=$pdo->prepare('SELECT a.*,c.slug,c.short_name FROM assets a JOIN categories c ON c.id=a.category_id WHERE a.id=? AND a.delete_flag=0 AND a.scrap_flag=0 FOR UPDATE');$q->execute([$assetId]);$asset=$q->fetch(PDO::FETCH_ASSOC);
        if(!$asset||!check_company_access($asset['company_code']))throw new RuntimeException('This asset is not available in an office you can manage.');
        $source=$asset['company_code'];if($source===$destination)throw new InvalidArgumentException('Use Internal Device Transfer for handovers within the same office.');
        if(!hash_equals(internal_asset_version($asset),$version))throw new RuntimeException('Asset details changed. Refresh the transfer list and try again.');
        $fields=json_decode($asset['custom_fields']??'{}',true)?:[];
        if(in_array($fields['return_stock']['state']??'',['available','repair','installed_component'],true))throw new RuntimeException('Only independent devices outside the return and upgrade stock workflows can be transferred.');
        $employee=office_receiving_employee($pdo,$destination,$employeeId,true);
        $before=internal_asset_holder($fields);
        if(!$before)$before=['kind'=>$fields['allocation_scope']??'unknown','name'=>$fields['allocation_department']??'Previous holder not recorded','emp_id'=>'','designation'=>'','department'=>'','section'=>''];
        $before['company']=$source;
        $after=['emp_id'=>(string)$employee['emp_id'],'name'=>$employee['name'],'designation'=>$employee['designation']??'','department'=>$employee['department']??'','section'=>$employee['section']??'','company'=>$destination,'email'=>$employee['email']??''];
        $origin=office_purchase_origin($fields,$asset);
        $last=$pdo->prepare("SELECT JSON_UNQUOTE(JSON_EXTRACT(internal_transfer_details,'$.handover_date')) FROM transfer_history WHERE JSON_VALID(internal_transfer_details) AND JSON_UNQUOTE(JSON_EXTRACT(internal_transfer_details,'$.asset_id'))=? ORDER BY id DESC LIMIT 1");$last->execute([(string)$assetId]);$lastDate=$last->fetchColumn();
        if($lastDate&&$date<$lastDate)throw new InvalidArgumentException('Transfer date cannot precede the last recorded handover.');
        if ($preview) {
            if ($own) $pdo->commit(); else $pdo->exec('RELEASE SAVEPOINT office_transfer');
            return ['tag'=>$asset['purbani_serial_number'],'source'=>$source,'destination'=>$destination,
                'recipient'=>$after['name'],'employee_id'=>$after['emp_id'],'date'=>$date,'note'=>$note];
        }
        // Serialize target-office tag allocation using the destination office's latest serial + 1.
        $q=$pdo->prepare('SELECT company_code FROM companies WHERE company_code=? FOR UPDATE');$q->execute([$destination]);$q->fetchColumn();
        $code=trim((string)($asset['unique_code']??''))?:(trim((string)($asset['short_name']??''))?:'ASSET');
        $serial=$pdo->officeTransferNextSerial($destination,(int)$asset['category_id'],$code,$assetId);
        do{$tag=$destination.'-'.$code.'-'.$serial;$collision=$pdo->officeTransferTagExists($tag,$assetId);if($collision)$serial++;}while($collision);
        foreach(['name'=>'purchased_for_user','emp_id'=>'purchased_for_user_id','designation'=>'purchased_for_user_designation','department'=>'purchased_for_dept','section'=>'purchased_for_user_section','company'=>'purchased_for_user_company'] as $key=>$column){if(!isset($fields[$column])||trim((string)$fields[$column])==='')$fields[$column]=$origin[$key]??'';}
        $fields=array_replace($fields,['existing_user'=>$after['name'],'existing_user_name'=>$after['name'],'existing_user_id'=>$after['emp_id'],'existing_user_designation'=>$after['designation'],'existing_dept'=>$after['department'],'existing_section'=>$after['section'],'existing_company'=>$destination,'existing_user_email'=>$after['email'],'allocation_scope'=>'employee','old_user'=>$before['name'],'assign_date'=>$date]);
        $originalTag = (string)(($fields['office_transfer']['original_asset_tag'] ?? '') ?: $asset['purbani_serial_number']);
        if (empty($fields['registration_stock_office'])) {
            $receipt = inventory_asset_registration_receipt($pdo, (int)($fields['stock_in_id'] ?? $fields['source_stock_in_id'] ?? 0), $originalTag, (string)($asset['prd_serial_number'] ?? ''));
            if (!empty($receipt['company_code'])) {
                $fields['registration_stock_office'] = $receipt['company_code'];
            }
        }
        $op = null;
        if (is_file(__DIR__ . '/operation_audit_helper.php')) {
            require_once __DIR__ . '/operation_audit_helper.php';
            $op = inventory_current_operator($pdo);
            $fields['assigned_by'] = $op;
            $fields['last_updated_by'] = $op;
        }
        $fields['office_transfer']=['from_company'=>$source,'to_company'=>$destination,'received_on'=>$date,'previous_holder'=>$before,'purchase_origin'=>$origin,'original_asset_tag'=>$originalTag];
        $details=['event'=>'office_transfer','asset_id'=>$assetId,'item_name'=>$asset['item_name'],'brand_model'=>$asset['brand_model'],'hardware_serial'=>$asset['prd_serial_number'],'old_asset_tag'=>$asset['purbani_serial_number'],'new_asset_tag'=>$tag,'from'=>$before,'to'=>$after,'purchase_origin'=>$origin,'handover_date'=>$date,'note'=>$note];
        if ($op !== null) {
            $details['performed_by'] = $op;
        }
        $pdo->prepare('INSERT INTO transfer_history(transfer_date,transfer_datetime,from_company_code,to_location,category,purbani_serial_number,serial_no,emp_id,internal_transfer_details) VALUES (?,NOW(),?,?,?,?,?,?,?)')->execute([$date,$source,$destination,$asset['slug'],$asset['purbani_serial_number'],$serial,$_SESSION['emp_id']??'0',json_encode($details,JSON_UNESCAPED_UNICODE|JSON_THROW_ON_ERROR)]);
        $historyId=(int)$pdo->lastInsertId();$fields['office_transfer']['history_id']=$historyId;
        try{InventoryCompanyScope::$movingAsset=$assetId;$pdo->prepare('UPDATE assets SET company_code=?,location=?,transfer_flag=0,purbani_serial_number=?,serial_no=?,custom_fields=?,updated_at=NOW() WHERE id=?')->execute([$destination,$destination,$tag,$serial,json_encode($fields,JSON_UNESCAPED_UNICODE|JSON_THROW_ON_ERROR),$assetId]);}finally{InventoryCompanyScope::$movingAsset=null;}
        if (function_exists('inventory_record_operation')) {
            inventory_record_operation($pdo, [
                'company_code' => $destination,
                'module' => 'office_transfer',
                'action' => 'transfer',
                'target_type' => 'asset',
                'target_id' => $assetId,
                'target_tag' => $tag,
                'recipient_emp_id' => $after['emp_id'],
                'recipient_name' => $after['name'],
                'summary' => "Office transfer {$asset['purbani_serial_number']} ({$source}) -> {$tag} ({$destination}) to {$after['name']}",
            ]);
        }
        if($own)$pdo->commit();else $pdo->exec('RELEASE SAVEPOINT office_transfer');
        return ['asset_id'=>$assetId,'history_id'=>$historyId,'from_company'=>$source,'company'=>$destination,'asset_tag'=>$tag];
    } catch(Throwable $e){if($pdo->inTransaction()){if($own)$pdo->rollBack();else{$pdo->exec('ROLLBACK TO SAVEPOINT office_transfer');$pdo->exec('RELEASE SAVEPOINT office_transfer');}}throw $e;}
}
function old_stock_classify_item(array $asset, array $fields, array $returned): array {
    $slug = strtolower(str_replace(['-', ' '], '_', trim((string)($asset['slug'] ?? ''))));
    $name = trim((string)($asset['item_name'] ?? ''));
    $label = trim($name . ' ' . (string)($asset['brand_model'] ?? '') . ' ' . $slug);
    $sourceAssetId = (int)($returned['extracted_from_asset_id'] ?? 0);
    $sourceAssetTag = trim((string)($returned['extracted_from_tag'] ?? ''));
    $isExchangePart = in_array('component_exchange', [$returned['source'] ?? '', $returned['source_module'] ?? ''], true)
        || !empty($returned['component_id']) || $sourceAssetId > 0 || $sourceAssetTag !== '';
    $partCategory = (bool)preg_match('/(?:accessor|component|spare|parts|^ram$|^ssd$|^hdd$|^nvme$|^processor$|^gpu$|^battery$)/', $slug);
    // Use the item name for these checks so a PC model or specification containing RAM stays a device.
    $namedPart = (bool)preg_match('/^(?:ram|dimm|sodimm|ssd|hdd|nvme|cpu|processor|motherboard|battery|graphics card|power supply)\b/i', $name);
    $namedDevice = (bool)preg_match('/^(?:desktop|laptop|notebook|server|printer|scanner|photocopier|projector|router|network switch|monitor|ups|cctv camera|attendance device)\b/i', $name);
    $isPart = $isExchangePart || $namedPart || ($partCategory && !$namedDevice);

    $componentType = '';
    if ($isPart) {
        $explicit = strtolower(trim((string)($returned['component_type'] ?? '')));
        $patterns = [
            'ram' => '/\b(?:ram|dimm|sodimm|memory|ddr[2-6])\b/i',
            'nv' => '/\b(?:nvme|m\.2)\b/i',
            'ssd' => '/\b(?:ssd|solid.state)\b/i',
            'hdd' => '/\b(?:hdd|hard (?:disk|drive))\b/i',
            'processor' => '/\b(?:cpu|processor|ryzen|core i[3579])\b/i',
            'gpu' => '/\b(?:gpu|graphics card|video card|geforce|radeon)\b/i',
            'battery' => '/\bbatter(?:y|ies)\b/i',
        ];
        if ($explicit !== '' && ($explicit === 'other' || isset($patterns[$explicit]))) {
            $componentType = $explicit;
        } else {
            $componentType = 'other';
            foreach ($patterns as $key => $regex) {
                if (preg_match($regex, $label)) {
                    $componentType = $key;
                    break;
                }
            }
        }
    }

    $spec = trim((string)($returned['spec_label'] ?? $fields['specification'] ?? $fields['raw_spec'] ?? $asset['brand_model'] ?? ''));
    return [
        'item_kind' => $isPart ? 'part' : 'device',
        'component_type' => $componentType,
        'component_spec' => $spec,
        'source_device_id' => $isPart && $sourceAssetId > 0 ? $sourceAssetId : null,
        'source_device_tag' => $isPart ? $sourceAssetTag : '',
    ];
}
function old_stock_assets($pdo,string $company): array {
    if(!check_company_access($company))throw new RuntimeException('Company access denied.');
    static $specFieldsBySlug = [];
    $returns = [];
    if (old_stock_ledger_installed($pdo)) {
        $ledger = $pdo->prepare('SELECT asset_id, return_details FROM old_stock_in WHERE company_code=? ORDER BY return_cycle DESC');
        $ledger->execute([$company]);
        foreach ($ledger->fetchAll(PDO::FETCH_ASSOC) as $entry) {
            $returns[(int)$entry['asset_id']] ??= json_decode($entry['return_details'], true, 512, JSON_THROW_ON_ERROR);
        }
    }
    $q=$pdo->prepare('SELECT a.*,c.name category_name,c.slug FROM assets a JOIN categories c ON c.id=a.category_id WHERE a.company_code=? AND a.delete_flag=0 AND a.scrap_flag=0 ORDER BY a.id DESC');$q->execute([$company]);$rows=[];
    foreach($q->fetchAll(PDO::FETCH_ASSOC) as $asset){$fields=json_decode($asset['custom_fields']??'{}',true)?:[];$office=$fields['office_transfer']??[];$returned=$returns[(int)$asset['id']]??$fields['return_stock']??[];if($returned&&($returned['returned_from_company']??$company)!==$company)$returned=[];if(in_array($returned['state']??'',['reassigned','installed_component'],true))continue;
        if($returned){$src=($returned['source']??'')==='component_exchange'?'component_exchange':(($returned['source_module']??'')==='it_clearance'?'it_clearance':'internal_return');$office=['from_company'=>$company,'to_company'=>$company,'received_on'=>$returned['returned_on']??'','source'=>$src];}
        if(($office['to_company']??'')!==$company){
            // Older office transfers have no user snapshot. Match only the exact destination tag/category.
            if((int)$asset['transfer_flag']!==1)continue;
            $h=$pdo->prepare('SELECT * FROM transfer_history WHERE to_location=? AND from_company_code<>to_location AND serial_no=? AND category IN (?,?) ORDER BY id DESC');$h->execute([$company,$asset['serial_no'],$asset['slug'],str_replace('-','_',$asset['slug'])]);$legacy=null;
            foreach($h->fetchAll(PDO::FETCH_ASSOC) as $event){if($company.'-'.$asset['unique_code'].'-'.$event['serial_no']===$asset['purbani_serial_number']){$legacy=$event;break;}}
            if(!$legacy)continue;$office=['from_company'=>$legacy['from_company_code'],'to_company'=>$company,'received_on'=>substr($legacy['transfer_date'],0,10),'legacy'=>true];
        }
        $purchased=$returned['procurement_assignment']??[];foreach(['purchased_for_user','purchased_for_user_id','purchased_for_user_designation','purchased_for_dept','purchased_for_user_section','purchased_for_user_company'] as $key)if(trim((string)($fields[$key]??''))==='')$fields[$key]=$purchased[$key]??'';
        $origin=$fields['office_transfer']['purchase_origin']??['name'=>$fields['purchased_for_user']??$purchased['purchased_for_user']??'Not recorded','emp_id'=>$fields['purchased_for_user_id']??$purchased['purchased_for_user_id']??'','designation'=>$fields['purchased_for_user_designation']??$purchased['purchased_for_user_designation']??'','department'=>$fields['purchased_for_dept']??$purchased['purchased_for_dept']??'','section'=>$fields['purchased_for_user_section']??$purchased['purchased_for_user_section']??'','company'=>$fields['purchased_for_user_company']??$purchased['purchased_for_user_company']??$company];
        $classified=old_stock_classify_item($asset,$fields,$returned);
        $slug=(string)$asset['slug'];
        if(!array_key_exists($slug,$specFieldsBySlug))$specFieldsBySlug[$slug]=asset_spec_fields($slug);
        $specifications=[];
        foreach($specFieldsBySlug[$slug] as $key=>$label){
            if($key==='brand_model')continue;
            $value=$fields[$key]??'';
            if(!is_scalar($value))continue;
            $value=trim((string)$value);
            if($value!=='')$specifications[]=['label'=>$label,'value'=>$value];
        }
        $rows[]=['id'=>(int)$asset['id'],'version'=>internal_asset_version($asset),'item'=>$asset['item_name'],'model'=>$asset['brand_model'],'category'=>$asset['category_name'],'slug'=>$slug,'tag'=>$asset['purbani_serial_number'],'hardware'=>$asset['prd_serial_number'],'office'=>$office,'return'=>$returned,'previous'=>$returned['previous_holder']??$fields['office_transfer']['previous_holder']??[],'current'=>internal_asset_holder($fields),'purchase_origin'=>$origin,'condition'=>$asset['present_condition'],'clearance'=>$fields['it_clearance']??$returned['clearance']??null,'specifications'=>$specifications]+$classified;
    }
    // A device with detached parts still in stock is not a complete device for this inventory.
    $dismantledIds = [];
    $dismantledTags = [];
    foreach ($rows as $row) {
        if ($row['item_kind'] !== 'part' || !in_array($row['return']['state'] ?? '', ['available', 'repair'], true)) continue;
        if ($row['source_device_id'] !== null) {
            $dismantledIds[$row['source_device_id']] = true;
        } elseif ($row['source_device_tag'] !== '') {
            $dismantledTags[strtolower($row['source_device_tag'])] = true;
        }
    }
    return array_values(array_filter($rows, static fn(array $row): bool => $row['item_kind'] === 'part'
        || (!isset($dismantledIds[$row['id']]) && !isset($dismantledTags[strtolower(trim((string)$row['tag']))]))));
}
