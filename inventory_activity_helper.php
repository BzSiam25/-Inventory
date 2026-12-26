<?php
require_once __DIR__.'/employee_lookup_helper.php';
require_once __DIR__.'/email_progress_helper.php';
require_once __DIR__.'/service_requisition_helper.php';
require_once __DIR__.'/purchase_history_ledger_helper.php';

function analytics_receiving_status(array $items): string
{
    $ordered = $received = $due = 0;
    foreach ($items as $item) {
        $qty = (int)($item['requested_qty'] ?? 0) ?: (int)$item['quantity'];
        $done = (int)($item['received_qty'] ?? 0);
        $ordered += $qty;
        $received += $done;
        $due += max(0, $qty - $done);
    }
    return $ordered && !$due ? 'Completed' : ($received ? 'Partial' : 'Pending');
}

// Only aggregate counts and amounts leave the server. Never return request payloads or account records.
function inventory_activity(PDO $pdo, array $offices, bool $details = false): array
{
    $tables = array_flip($pdo->query('SHOW TABLES')->fetchAll(PDO::FETCH_COLUMN));
    $groups = $people = $missing = [];
    $add = static function ($office, $date, string $status, $quantity = 1, $cost = 0, $reference = null) use ($details, &$groups, &$topic, $offices) {
        $code = employee_company_code((string)$office);
        if (!isset($offices[$code])) return;
        $day = substr((string)$date, 0, 10);
        if ($day === '0000-00-00') $day = '';
        $ref = $details ? (string)$reference : '';
        $key = json_encode([$code,$day,$status,$ref], JSON_THROW_ON_ERROR);
        $groups[$topic][$key] ??= ['office'=>$code,'day'=>$day,'status'=>$status,'qty'=>0,'amount'=>0];
        if ($details) $groups[$topic][$key]['reference'] = $ref;
        $groups[$topic][$key]['qty'] += (int)$quantity;
        $groups[$topic][$key]['amount'] += (int)round((float)$cost * 100);
    };
    $run = static function (string $name, string $permission, array $requires, callable $read) use (
        $pdo, $tables, &$topic, &$groups, &$missing, $add
    ) {
        if ($permission && !inventory_can_module($pdo, $permission)) return;
        if (array_diff($requires, array_keys($tables))) {
            $missing[] = $name;
            return;
        }
        $topic = $name;
        $groups[$name] = [];
        try {
            $read($pdo, $add);
        } catch (Throwable $error) {
            error_log('Analytics '.$name.': '.$error->getMessage());
            unset($groups[$name]);
            $missing[] = $name;
        }
    };
    if (inventory_can_module($pdo,'employees')) {
        foreach ($pdo->query("SELECT company, TRIM(department) AS dept, COUNT(DISTINCT emp_id) AS n
            FROM employee_info GROUP BY company, TRIM(department)") as $row) {
            $office = employee_company_code((string)$row['company']);
            if (isset($offices[$office])) $people[] = ['office'=>$office,'department'=>$row['dept'] ?: 'Unspecified','qty'=>(int)$row['n']];
        }
    }
    $run('Stock Out','stock_out',['stock_out'], static function ($db,$add) {
        foreach ($db->query("SELECT id, company_code, COALESCE(out_date,DATE(created_at)) AS day_out, source_type, old_stock_in_id, quantity FROM stock_out") as $r) {
            $add($r['company_code'],$r['day_out'],$r['old_stock_in_id'] || $r['source_type']==='old_stock' ? 'From old stock' : 'Other issues',$r['quantity'],0,$r['id']);
        }
    });
    $run('Repairs','repairs',['asset_repairs'], static function ($db,$add) {
        foreach ($db->query("SELECT r.id,r.serial_number,a.company_code,r.repair_date,r.cost FROM asset_repairs r JOIN assets a ON a.id=r.asset_id") as $r) {
            $add($r['company_code'],$r['repair_date'],'Repairs',1,$r['cost'],$r['id'].' · '.$r['serial_number']);
        }
    });
    $run('Upgrades','asset_upgrades',['asset_upgrades','asset_upgrade_components'], static function ($db,$add) {
        foreach ($db->query("SELECT u.id,u.company_code,u.performed_at,
            SUM(c.quantity * CAST(JSON_UNQUOTE(JSON_EXTRACT(c.source_snapshot,'$.unit_price')) AS DECIMAL(18,2))) AS cost
            FROM asset_upgrades u LEFT JOIN asset_upgrade_components c ON c.upgrade_id=u.id
            GROUP BY u.id,u.company_code,u.performed_at") as $r) {
            $add($r['company_code'],$r['performed_at'],'Upgrades',1,$r['cost'],$r['id']);
        }
    });
    $run('Transfers','transfers',['transfer_history'], static function ($db,$add) use ($offices) {
        foreach ($db->query("SELECT id,from_company_code,to_location,transfer_date,transfer_datetime,internal_transfer_details FROM transfer_history") as $r) {
            $event = json_decode($r['internal_transfer_details'] ?? '{}',true)['event'] ?? '';
            if ($event !== '' && !in_array($event,['office_transfer','internal_transfer'],true)) continue;
            $source = employee_company_code((string)$r['from_company_code']);
            $target = employee_company_code((string)$r['to_location']);
            $add(isset($offices[$source]) ? $source : $target,$r['transfer_date'] ?: $r['transfer_datetime'],
                $source === $target ? 'Internal' : 'Office',1,0,$r['id'].' · '.$source.' → '.$target);
        }
    });
    $run('Product requisitions','product_req',['product_requisition','requisition_items'], static function ($db,$add) {
        $lines = [];
        foreach ($db->query('SELECT requisition_id, quantity, requested_qty, received_qty FROM requisition_items') as $item) {
            $lines[$item['requisition_id']][] = $item;
        }
        foreach ($db->query('SELECT company_name, req_date, requisition_id FROM product_requisition') as $r) {
            $add($r['company_name'],$r['req_date'],analytics_receiving_status($lines[$r['requisition_id']] ?? []),1,0,$r['requisition_id']);
        }
    });
    $run('Email requisitions','email_req',['email_requisition'], static function ($db,$add) {
        foreach ($db->query('SELECT requisition_id,company_name,req_date,items_json FROM email_requisition') as $r) {
            $items = json_decode($r['items_json'] ?? '[]',true,512,JSON_THROW_ON_ERROR);
            $add($r['company_name'],$r['req_date'],email_progress_summary($items)['status'],1,0,$r['requisition_id']);
        }
    });
    $run('Service requisitions','service_req',['service_requisitions'], static function ($db,$add) {
        foreach ($db->query('SELECT requisition_id,company_code,req_date,items_json,receipts_json FROM service_requisitions') as $r) {
            $add($r['company_code'],$r['req_date'],analytics_receiving_status(service_requisition_decode($r)['items']),1,0,$r['requisition_id']);
        }
    });
    $run('Purchases','purchases',['stock_in'], static function ($db,$add) use ($tables) {
        $ledger = purchase_history_ledger_sql($db);
        // The ledger also exposes every registered asset as a purchase-history row.
        // Do not count legacy asset-register rows with no recorded cost as purchases;
        // they inflate the operations summary even when no purchase/receipt exists.
        $purchaseFilters = ["(u.src_type='stock_in' OR COALESCE(u.total_cost,0)>0)"];
        if (isset($tables['purchase_history_delete'])) {
            $purchaseFilters[] = 'NOT EXISTS (SELECT 1 FROM purchase_history_delete h WHERE h.source_type=u.src_type AND h.source_id=u.raw_id)';
        }
        $visible = ' WHERE ' . implode(' AND ', $purchaseFilters);
        $rows = $db->query("SELECT u.src_type,u.raw_id,u.company_code,u.purchase_date,u.asset_tag,u.serial_no,u.quantity,u.total_cost,
            IF(u.src_type='asset',JSON_UNQUOTE(COALESCE(JSON_EXTRACT(u.custom_data,'$.source_stock_in_id'),
                JSON_EXTRACT(u.custom_data,'$.stock_in_id'))),NULL) AS receipt
            FROM ($ledger) u $visible ORDER BY u.src_type DESC,u.raw_id DESC");
        // Receipts take priority over asset copies. Quantity lots keep their original unit count.
        $seen = [];
        foreach ($rows as $r) {
            $code = employee_company_code((string)$r['company_code']);
            $ids = [];
            if ($r['src_type'] === 'stock_in') $ids[] = 'receipt:'.$r['raw_id'];
            elseif ((int)$r['receipt']) $ids[] = 'receipt:'.$r['receipt'];
            foreach (['asset_tag','serial_no'] as $field) {
                $value = journey_linkable_serial((string)$r[$field]);
                if ($value !== '') $ids[] = $code.':'.$field.':'.strtoupper($value);
            }
            foreach ($ids as $id) if (isset($seen[$id])) continue 2;
            foreach ($ids as $id) $seen[$id] = true;
            $reference = (string)$r['src_type'] === 'stock_in'
                ? 'Stock In #' . (int)$r['raw_id']
                : ((int)$r['receipt'] > 0
                    ? 'Stock In #' . (int)$r['receipt']
                    : (trim((string)$r['asset_tag']) ?: (trim((string)$r['serial_no']) ?: 'Asset #' . (int)$r['raw_id'])));
            $add($code,$r['purchase_date'],'Units',$r['quantity'],$r['total_cost'],$reference);
        }
    });

    // Each query emits a date, office, label and count. Do not merge event totals into physical stock.
    $sources = [
        'Old stock receipts'=>['returns','old_stock_in',"SELECT company_code,received_on,'Returns',COUNT(*) FROM old_stock_in GROUP BY company_code,received_on"],
        'Vendor receipts'=>['receiving','requisition_vendor_receipts',"SELECT company_code,received_date,'Units',SUM(quantity) FROM requisition_vendor_receipts GROUP BY company_code,received_date"],
        'Component movements'=>['asset_upgrades','asset_component_events',"SELECT company_code,DATE(performed_at),REPLACE(event_type,'_',' '),COUNT(*) FROM asset_component_events GROUP BY company_code,DATE(performed_at),event_type"],
        'IT clearance'=>['clearance','it_clearance_documents',"SELECT company_code,DATE(uploaded_at),'Active documents',COUNT(*) FROM it_clearance_documents WHERE status='active' GROUP BY company_code,DATE(uploaded_at)"],
        'Email directory'=>['email','email_info',"SELECT company,DATE(created_at),'Accounts created',COUNT(*) FROM email_info GROUP BY company,DATE(created_at)"],
        'System information'=>['system','assets',"SELECT company_code,DATE(created_at),'Assets with system info',COUNT(*) FROM assets
            WHERE delete_flag=0 AND scrap_flag=0 AND system_info_details IS NOT NULL AND JSON_LENGTH(system_info_details)>0 GROUP BY company_code,DATE(created_at)"],
        'Recycled products'=>['recycle','recycle_bin',"SELECT company_code,DATE(updated_at),'Records',COUNT(*) FROM recycle_bin GROUP BY company_code,DATE(updated_at)"],
        'Asset edits'=>['assets','edit_history',"SELECT company_code,DATE(edited_at),'Edits',COUNT(*) FROM edit_history GROUP BY company_code,DATE(edited_at)"],
        'User history'=>['resigned','user_history',"SELECT e.company,DATE(h.clearance_date),'Clearance records',COUNT(*) FROM user_history h
            JOIN employee_info e ON e.emp_id=h.emp_id GROUP BY e.company,DATE(h.clearance_date)"],
        'Bulk uploads'=>['upload','upload_history',"SELECT a.factory_name,DATE(h.upload_time),'Files',COUNT(DISTINCT h.id) FROM upload_history h
            JOIN admin a ON a.emp_id=TRIM(TRAILING ')' FROM SUBSTRING_INDEX(h.uploaded_by,'(',-1)) GROUP BY a.factory_name,DATE(h.upload_time)"],
    ];
    if (is_super_admin() || is_company_admin()) {
        $sources['Account activity'] = ['', 'user_logs', "SELECT company_code,DATE(created_at),'Actions',COUNT(*) FROM user_logs GROUP BY company_code,DATE(created_at)"];
    }
    foreach ($sources as $name=>[$permission,$table,$sql]) {
        $run($name,$permission,[$table],static function ($db,$add) use ($sql) {
            foreach ($db->query($sql)->fetchAll(PDO::FETCH_NUM) as $row) $add(...$row);
        });
    }
    if (is_super_admin() || is_company_admin()) {
        $run('Operation approvals','',['inventory_operation_approvals'], static function ($db,$add) {
            $sql = 'SELECT id, company_code, requested_at, status FROM inventory_operation_approvals';
            if (!is_super_admin()) {
                $sql .= " WHERE kind <> 'office' OR requested_by=".$db->quote((string)$_SESSION['emp_id']);
            }
            foreach ($db->query($sql) as $r) $add($r['company_code'],$r['requested_at'],ucfirst($r['status']),1,0,$r['id']);
        });
    }
    if (is_super_admin()) {
        if (isset($tables['asset_entry_drafts'], $tables['asset_draft_column_requests'])) {
            $run('Draft column requests','',[],static function ($db,$add) {
                foreach ($db->query("SELECT r.id,d.company_code,r.requested_at,r.status FROM asset_draft_column_requests r
                        JOIN asset_entry_drafts d ON d.id=r.draft_id") as $r) {
                    $add($r['company_code'],$r['requested_at'],ucfirst($r['status']),1,0,$r['id']);
                }
            });
        }
        foreach (['Asset approvals'=>'asset_assignment_approvals','Column requests'=>'asset_serial_column_requests'] as $name=>$table) {
            $run($name,'',[$table], static function ($db,$add) use ($table) {
                foreach ($db->query("SELECT id, company_code, requested_at, status FROM $table") as $r) {
                    $add($r['company_code'],$r['requested_at'],ucfirst($r['status']),1,0,$r['id']);
                }
            });
        }
    }
    foreach ($groups as &$records) $records = array_values($records);
    return ['groups'=>$groups,'people'=>$people,'employees'=>inventory_can_module($pdo,'employees'),'missing'=>$missing];
}
