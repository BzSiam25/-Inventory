<?php

require_once __DIR__ . '/operation_audit_helper.php';

function asset_condition_destination(mixed $condition): ?string
{
    if (!is_string($condition)) return null;
    return match (strtolower(trim($condition))) {
        'stock in hand' => 'old_stock_in',
        'out of order' => 'scrap',
        default => null,
    };
}

function asset_condition_transaction(PDO $pdo, callable $operation): mixed
{
    $ownsTransaction = !$pdo->inTransaction();
    if ($ownsTransaction) $pdo->beginTransaction();
    else $pdo->exec('SAVEPOINT asset_condition_route');

    try {
        $result = $operation();
        if ($result === false) throw new RuntimeException('Could not save the asset condition.');
        if ($ownsTransaction) $pdo->commit();
        else $pdo->exec('RELEASE SAVEPOINT asset_condition_route');
        return $result;
    } catch (Throwable $error) {
        if ($pdo->inTransaction()) {
            if ($ownsTransaction) $pdo->rollBack();
            else {
                $pdo->exec('ROLLBACK TO SAVEPOINT asset_condition_route');
                $pdo->exec('RELEASE SAVEPOINT asset_condition_route');
            }
        }
        throw $error;
    }
}

/** Route an asset inside the same transaction as its condition change. */
function route_asset_condition(PDO $pdo, int $id, int $selectedStockId = 0): ?string
{
    if (!$pdo->inTransaction()) throw new LogicException('Asset routing requires a transaction.');
    $query = $pdo->prepare('SELECT a.*, c.slug, c.short_name FROM assets a JOIN categories c ON c.id=a.category_id
        WHERE a.id=? AND COALESCE(a.delete_flag,0)=0 AND COALESCE(a.scrap_flag,0)=0 FOR UPDATE');
    $query->execute([$id]);
    $asset = $query->fetch(PDO::FETCH_ASSOC);
    $destination = $asset ? asset_condition_destination($asset['present_condition']) : null;
    if ($destination === null) return null;

    require_once __DIR__ . '/return_stock_helper.php';
    require_once __DIR__ . '/stock_availability_helper.php';

    $company = employee_company_code($asset['company_code']);
    if (PHP_SAPI !== 'cli' && !check_company_access($company)) throw new RuntimeException('Company access denied.');
    $fields = json_decode($asset['custom_fields'] ?? '{}', true, 512, JSON_THROW_ON_ERROR) ?: [];
    $return = $fields['return_stock'] ?? [];
    if (($return['state'] ?? '') === 'installed_component') {
        throw new RuntimeException('Use Component Exchange to remove an installed component first.');
    }
    if ($destination === 'old_stock_in') {
        if (!old_stock_ledger_installed($pdo)) throw new RuntimeException('Install the Old Stock In migration first.');
        if (in_array($return['state'] ?? '', ['available', 'repair'], true)) {
            old_stock_ledger_save($pdo, $id, (int)$asset['category_id'], $company, $return);
            $pdo->prepare("UPDATE assets SET present_condition='In Stock' WHERE id=?")->execute([$id]);
            return $destination;
        }
    }

    asset_condition_release_new_stock($pdo, $asset, $company, $selectedStockId, $destination);
    // A linked receipt may add purchase references to custom_fields.
    $query->execute([$id]);
    $asset = $query->fetch(PDO::FETCH_ASSOC);
    $fields = json_decode($asset['custom_fields'] ?? '{}', true, 512, JSON_THROW_ON_ERROR) ?: [];
    $date = (new DateTimeImmutable('now', new DateTimeZone('Asia/Dhaka')))->format('Y-m-d');

    if ($destination === 'old_stock_in') {
        $location = trim((string)($fields['installed_location'] ?? '')) ?: 'IT Store';
        process_return_stock_action($pdo, 'return', $id, $company, [
            'date'=>$date, 'version'=>internal_asset_version($asset), 'state'=>'available',
            'condition'=>'Working', 'location'=>$location,
        ], ['source_module'=>'asset_condition']);
        return $destination;
    }

    $tag = trim((string)$asset['purbani_serial_number']);
    if ($tag === '') throw new RuntimeException('An asset tag is required to move the device to Scrap.');
    $check = $pdo->prepare('SELECT company_code FROM scrap WHERE purbani_serial_number=? FOR UPDATE');
    $check->execute([$tag]);
    $existingCompany = $check->fetchColumn();
    if ($existingCompany !== false && employee_company_code((string)$existingCompany) !== $company) {
        throw new RuntimeException('The asset tag already has a Scrap record in another office.');
    }
    $op = inventory_current_operator($pdo);
    if ($existingCompany === false) {
        $snapshot = array_replace($fields, array_filter($asset, static fn($value) => $value !== null && $value !== ''));
        unset($snapshot['id']);
        $snapshot['company_code'] = $company;
        $snapshot['unique_code'] = $snapshot['unique_code'] ?? $asset['short_name'] ?? 'OTH';
        $snapshot['location'] = $company;
        if (inventory_operation_column_exists($pdo, 'scrap', 'scrapped_by')) {
            $snapshot['scrapped_by'] = $op['emp_id'];
            $snapshot['scrapped_by_name'] = $op['name'];
        }
        if (!insert_binned_or_scrapped_record($pdo, 'scrap', $snapshot, false)) {
            throw new RuntimeException('Could not create the Scrap record.');
        }
    }
    if ($componentId = (int)($return['component_id'] ?? 0)) {
        $pdo->prepare("UPDATE asset_components SET current_status='scrapped',current_asset_id=NULL,scrap_serial_number=?,updated_at=NOW()
            WHERE id=? AND old_stock_asset_id=? AND company_code=?")->execute([$tag,$componentId,$id,$company]);
    }
    $event = ['event'=>'asset_condition_scrap', 'asset_id'=>$id, 'category_id'=>(int)$asset['category_id'],
        'handover_date'=>$date, 'source_module'=>'asset_condition', 'destination_module'=>'scrap',
        'condition'=>$asset['present_condition'], 'from'=>internal_asset_holder($fields),
        'performed_by'=>$op];
    $pdo->prepare('INSERT INTO transfer_history (transfer_date,transfer_datetime,from_company_code,to_location,category,purbani_serial_number,serial_no,emp_id,internal_transfer_details)
        VALUES (NOW(),NOW(),?,?,?,?,?,?,?)')->execute([$company,$company,$asset['slug'],$tag,(int)$asset['serial_no'],$op['emp_id'] ?: ($_SESSION['emp_id'] ?? '0'),json_encode($event,JSON_THROW_ON_ERROR)]);
    $pdo->prepare('UPDATE assets SET scrap_flag=1,updated_at=NOW() WHERE id=?')->execute([$id]);
    inventory_asset_audit_stamp($pdo, $id, ['last_updated_by'], $op);
    inventory_record_operation($pdo, [
        'company_code' => $company,
        'module' => 'scrap',
        'action' => 'scrap',
        'target_type' => 'asset',
        'target_id' => $id,
        'target_tag' => $tag,
        'summary' => "Moved $tag to Scrap",
        'metadata' => ['condition' => $asset['present_condition'] ?? 'Out of Order'],
    ]);
    return $destination;
}

/** Remove one linked unit from sellable stock while retaining the original receipt. */
function asset_condition_release_new_stock(PDO $pdo, array $asset, string $company, int $selectedStockId, string $destination): void
{
    $tag = trim((string)$asset['purbani_serial_number']);
    if ($tag === '' && !$selectedStockId) return;
    $match = $selectedStockId ? 'id=?' : 'purbani_serial_number=?';
    $query = $pdo->prepare("SELECT * FROM stock_in WHERE $match
        AND COALESCE(NULLIF(TRIM(company_code),''),consignee_company)=? AND quantity>0
        AND present_status IN ('In Stock','Available') FOR UPDATE");
    $query->execute([$selectedStockId ?: $tag,$company]);
    $receipts = $query->fetchAll(PDO::FETCH_ASSOC);
    if (!$receipts && !$selectedStockId) return;
    if (count($receipts) !== 1 || stock_unit_availability($receipts[0])['available'] < 1) {
        throw new RuntimeException('A unique, available New Stock In receipt is required.');
    }
    $receipt = $receipts[0];
    $receiptTag = trim((string)($receipt['purbani_serial_number'] ?? ''));
    if ($receiptTag !== '' && strcasecmp($receiptTag, $tag) !== 0) {
        throw new RuntimeException('The selected stock unit belongs to a different asset tag.');
    }
    preserve_assigned_stock_purchase($pdo,$receipt,$company,$tag,'');
    $balance = $pdo->prepare('UPDATE branch_stocks SET current_stock=current_stock-1
        WHERE company_name=? AND product_id=? AND current_stock>0');
    $balance->execute([$company,$receipt['product_id']]);
    if ($balance->rowCount() !== 1) throw new RuntimeException('The branch stock balance could not be adjusted.');
    $remaining = (int)$receipt['quantity']-1;
    $status = $remaining ? 'In Stock' : ($destination === 'scrap' ? 'Scrap' : 'Old Stock In');
    if ((float)$receipt['unit_price'] <= 0 && (float)$receipt['total_cost'] > 0) {
        $pdo->prepare('UPDATE stock_in SET unit_price=? WHERE id=?')
            ->execute([(float)$receipt['total_cost'] / (int)$receipt['quantity'], $receipt['id']]);
    }
    $pdo->prepare('UPDATE stock_in SET quantity=?,present_status=? WHERE id=?')->execute([$remaining,$status,$receipt['id']]);
}
