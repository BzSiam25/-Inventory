<?php
require_once __DIR__ . '/custom_columns_helper.php';
require_once __DIR__ . '/notification_helper.php';

function asset_serial_columns_installed(PDO $pdo): bool
{
    static $cache;
    $cache ??= new WeakMap();
    return $cache[$pdo] ??= (bool)$pdo->query("SELECT 1 FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='asset_serial_column_requests'")->fetchColumn();
}

function asset_serial_stock_columns_installed(PDO $pdo): bool
{
    static $cache;
    $cache ??= new WeakMap();
    return $cache[$pdo] ??= (int)$pdo->query("SELECT COUNT(*) FROM information_schema.COLUMNS
        WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='asset_serial_column_requests' AND COLUMN_NAME IN ('stock_in_id','position_after')")->fetchColumn() === 2;
}

function asset_serial_column_device(PDO $pdo, int $assetId, bool $lock = false): array
{
    $query = $pdo->prepare('SELECT a.id,a.company_code,a.category_id,c.name AS category_name,c.slug,a.item_name,a.brand_model,
        a.purbani_serial_number,a.prd_serial_number FROM assets a JOIN categories c ON c.id=a.category_id
        WHERE a.id=? AND a.delete_flag=0 AND a.scrap_flag=0' . ($lock ? ' FOR UPDATE' : ''));
    $query->execute([$assetId]);
    $asset = $query->fetch(PDO::FETCH_ASSOC);
    if (!$asset || !check_company_access($asset['company_code'])) throw new DomainException('The selected asset is unavailable.');
    return $asset;
}

function asset_serial_column_stock_matches(PDO $pdo, string $match, string $company, string $category, int $stockId = 0): array
{
    if ((!is_super_admin() && $company === '') || ($company !== '' && !check_company_access($company))) return [];
    $categoryKey = strtolower(preg_replace('/[^a-z0-9]/i', '', $category));
    $identity = $stockId ? 's.id=?' : "(s.purbani_serial_number LIKE ? ESCAPE '!' OR s.prd_serial_number LIKE ? ESCAPE '!')";
    $params = $stockId ? [$stockId] : [$match,$match];
    $query = $pdo->prepare("SELECT s.*,p.product_name,c.id AS category_id,c.slug AS category_slug,COALESCE(c.name,p.category) AS category_name
        FROM stock_in s LEFT JOIN stock_catalog p ON p.id=s.product_id LEFT JOIN categories c ON c.id=p.category_id
        WHERE $identity
        AND (?='' OR s.company_code=?)
        AND (?='' OR ? IN (
            LOWER(REPLACE(REPLACE(REPLACE(c.slug,'-',''),'_',''),' ','')),
            LOWER(REPLACE(REPLACE(REPLACE(p.category,'-',''),'_',''),' ','')),
            LOWER(REPLACE(REPLACE(REPLACE(p.product_name,'-',''),'_',''),' ',''))
        ))
        AND NOT EXISTS (
            SELECT 1 FROM assets a WHERE a.company_code=s.company_code AND a.delete_flag=0 AND a.scrap_flag=0
            AND s.purbani_serial_number<>'' AND a.purbani_serial_number=s.purbani_serial_number
        )
        ORDER BY s.purbani_serial_number,s.id DESC LIMIT 30");
    $query->execute([...$params,$company,$company,$categoryKey,$categoryKey]);
    return $query->fetchAll(PDO::FETCH_ASSOC);
}

function asset_serial_column_stock_target(PDO $pdo, int $stockId, string $company, string $category, bool $lock = false): array
{
    if ($stockId < 1 || !inventory_can_module($pdo, 'assets') || !asset_serial_stock_columns_installed($pdo)) throw new DomainException('Stock In column requests are unavailable.');
    if ($lock) {
        $query = $pdo->prepare('SELECT id FROM stock_in WHERE id=? FOR UPDATE');
        $query->execute([$stockId]);
        if (!$query->fetchColumn()) throw new DomainException('The selected Stock In unit is unavailable.');
    }
    $unit = asset_serial_column_stock_matches($pdo, '', $company, $category, $stockId)[0] ?? null;
    if (!$unit || !$unit['category_slug'] || trim((string)$unit['purbani_serial_number']) === '') throw new DomainException('The selected Stock In unit is unavailable.');
    require_once __DIR__ . '/stock_availability_helper.php';
    if (stock_unit_availability(stock_rows_with_custody($pdo, [$unit])[0])['available'] < 1) throw new DomainException('This Stock In unit is unavailable for column requests.');
    return $unit;
}

function asset_serial_column_stock_request(PDO $pdo, int $stockId, string $company, array $input): int
{
    if (empty($_SESSION['emp_id'])) throw new DomainException('Sign in before requesting a column.');
    $label = asset_draft_read($input, 'draft_label');
    $key = custom_column_key($label);
    $type = asset_draft_read($input, 'draft_type');
    $reason = asset_draft_read($input, 'draft_reason');
    $position = asset_draft_read($input, 'draft_position');
    $direct = is_super_admin();
    if ($label === '' || mb_strlen($label) > 100 || !in_array($type, ['text','number','date'], true)) throw new DomainException('Enter a column name and a valid data type.');
    if ($reason === '' || mb_strlen($reason) > 500) throw new DomainException('Enter a reason of up to 500 characters.');
    if ($position === '') throw new DomainException('Select a column placement.');
    if (asset_system_info_cell_is_secret($key, $label)) throw new DomainException('Use System Info for credentials or passwords.');
    $pdo->beginTransaction();
    try {
        $unit = asset_serial_column_stock_target($pdo, $stockId, $company, '', true);
        $snapshot = asset_serial_column_stock_snapshot($unit);
        if (!isset(asset_draft_position_options($snapshot['slug'])[$position])) throw new DomainException('Select a valid column placement.');
        $active = asset_serial_stock_fields($pdo, [$stockId], $unit['company_code'])[$stockId] ?? [];
        asset_serial_column_check_add($pdo, $snapshot, $key, $active);
        $query = $pdo->prepare('INSERT INTO asset_serial_column_requests (stock_in_id,company_code,asset_snapshot,operation,field_key,label,field_type,
            position_after,reason,requested_by,requester_name,status,pending_key,decided_at,decided_by)
            VALUES (?,?,?,\'add\',?,?,?,?,?,?,?,?,?,IF(? IS NULL,NULL,NOW()),?)');
        $actor = (string)$_SESSION['emp_id'];
        $query->execute([$stockId,$unit['company_code'],json_encode($snapshot,JSON_THROW_ON_ERROR),$key,$label,$type,$position,$reason,
            $actor,$_SESSION['name'] ?? $actor,$direct ? 'approved' : 'pending',$direct ? null : $key,$direct ? $actor : null,$direct ? $actor : null]);
        $id = (int)$pdo->lastInsertId();
        if (!$direct && !create_notification(
            $pdo, 'Asset Column Request', 'Add Column request needs approval',
            $snapshot['company_code'] . ' · ' . $snapshot['purbani_serial_number'] . ' · ' . $label,
            'AC-' . $id, 'Asset Column Requests', $id, $_SESSION['name'] ?? $actor,
            'asset_serial_columns.php?view=review&request=' . $id
        )) {
            throw new RuntimeException('The Super Admin notification could not be saved.');
        }
        $pdo->commit();
        return $id;
    } catch (Throwable $error) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        if ($error instanceof PDOException && (int)($error->errorInfo[1] ?? 0) === 1062) throw new DomainException('This stock unit already has a pending request for this field.');
        throw $error;
    }
}

function asset_serial_column_stock_snapshot(array $unit): array
{
    return array_intersect_key($unit, array_flip(['company_code','category_id','category_name','brand_model','purbani_serial_number','prd_serial_number']))
        + ['slug'=>$unit['category_slug'], 'item_name'=>$unit['product_name']];
}

function asset_serial_stock_fields(PDO $pdo, array $stockIds, string $company): array
{
    if (!$stockIds || !asset_serial_stock_columns_installed($pdo)) return [];
    $marks = implode(',', array_fill(0, count($stockIds), '?'));
    $query = $pdo->prepare("SELECT id,stock_in_id,field_key,label,field_type,position_after FROM asset_serial_column_requests
        WHERE company_code=? AND stock_in_id IN ($marks) AND asset_id IS NULL AND operation='add' AND status='approved' ORDER BY id");
    $query->execute([$company, ...$stockIds]);
    $byStock = [];
    foreach ($query->fetchAll(PDO::FETCH_ASSOC) as $row) $byStock[(int)$row['stock_in_id']][] = $row;
    return $byStock;
}

function asset_serial_stock_link(PDO $pdo, int $stockId, int $assetId, array $values): void
{
    if (!$stockId || !asset_serial_stock_columns_installed($pdo)) return;
    $asset = asset_serial_column_device($pdo, $assetId, true);
    $query = $pdo->prepare('SELECT * FROM asset_serial_column_requests WHERE stock_in_id=? AND company_code=? AND asset_id IS NULL ORDER BY id FOR UPDATE');
    $query->execute([$stockId,$asset['company_code']]);
    $update = $pdo->prepare('UPDATE asset_serial_column_requests SET asset_id=?,field_value=? WHERE id=? AND asset_id IS NULL');
    foreach ($query->fetchAll(PDO::FETCH_ASSOC) as $request) {
        $snapshot = json_decode($request['asset_snapshot'], true, 512, JSON_THROW_ON_ERROR);
        if ((int)$snapshot['category_id'] !== (int)$asset['category_id'] || $snapshot['purbani_serial_number'] !== $asset['purbani_serial_number']
            || (!empty($snapshot['prd_serial_number']) && $snapshot['prd_serial_number'] !== $asset['prd_serial_number'])) continue;
        $value = $request['status'] === 'approved' ? asset_serial_column_value($request['field_type'], asset_draft_read($values,(string)$request['id'])) : null;
        $update->execute([$assetId,$value,$request['id']]);
    }
}

function asset_serial_columns(PDO $pdo, int $assetId, bool $includeLegacy = true): array
{
    if (!asset_serial_columns_installed($pdo)) return [];
    $query = $pdo->prepare("SELECT CONCAT('asset:',id) AS field_ref, field_key,label,field_type,field_value
        FROM asset_serial_column_requests WHERE asset_id=? AND operation='add' AND status='approved' AND retired_at IS NULL ORDER BY id");
    $query->execute([$assetId]);
    $fields = $query->fetchAll(PDO::FETCH_ASSOC);
    if (!$includeLegacy || !asset_draft_columns_installed($pdo)) return $fields;
    $query = $pdo->prepare("SELECT CONCAT('draft:',c.id) AS field_ref,c.field_key,c.label,c.field_type,c.field_value
        FROM asset_entry_drafts d JOIN asset_draft_column_requests c ON c.draft_id=d.id
        WHERE d.asset_id=? AND d.state='assigned' AND c.status='approved' AND NOT EXISTS (
            SELECT 1 FROM asset_serial_column_requests r WHERE r.asset_id=d.asset_id AND r.target_draft_id=c.id
            AND r.operation='delete' AND r.status='approved') ORDER BY c.id");
    $query->execute([$assetId]);
    return array_merge($fields, $query->fetchAll(PDO::FETCH_ASSOC));
}

function asset_serial_column_value(string $type, string $value): ?string
{
    if ($value === '') return null;
    if (mb_strlen($value) > 2000 || ($type === 'number' && !is_numeric($value))) throw new DomainException('Enter a valid field value.');
    if ($type === 'date') {
        $date = DateTimeImmutable::createFromFormat('!Y-m-d', $value);
        if (!$date || $date->format('Y-m-d') !== $value) throw new DomainException('Enter a valid date.');
    }
    return $value;
}

function asset_serial_column_check_add(PDO $pdo, array $asset, string $key, array $fields): void
{
    $standard = get_category_built_in_fields($asset['slug']) + asset_entry_field_labels($asset['slug'])
        + asset_ledger_generated_fields() + asset_ledger_data_fields($asset['slug']);
    $registry = $pdo->prepare("SELECT 1 FROM custom_columns WHERE REPLACE(category_slug,'-','_')=REPLACE(?,'-','_')
        AND column_name=? AND (company_code=? OR company_code IS NULL OR company_code='') LIMIT 1");
    $registry->execute([$asset['slug'],$key,$asset['company_code']]);
    if (isset($standard[$key]) || $registry->fetchColumn() || in_array($key, array_column($fields, 'field_key'), true)) {
        throw new DomainException('This field already exists for the selected asset.');
    }
}

function asset_serial_column_retire(PDO $pdo, int $assetId, int $fieldId): void
{
    $pdo->prepare("UPDATE asset_serial_column_requests SET retired_at=NOW() WHERE id=? AND asset_id=? AND operation='add' AND status='approved' AND retired_at IS NULL")
        ->execute([$fieldId, $assetId]);
}

function asset_serial_column_submit(PDO $pdo, int $assetId, string $operation, array $input): int
{
    if (!asset_serial_columns_installed($pdo) || empty($_SESSION['emp_id']) || !inventory_can_module($pdo, 'assets')) throw new DomainException('Asset field access is unavailable.');
    if (!in_array($operation, ['add','delete','value'], true)) throw new DomainException('Select a valid field action.');
    $direct = is_super_admin();
    $reason = asset_draft_read($input, 'reason');
    if ($operation !== 'value' && ((!$direct && $reason === '') || mb_strlen($reason) > 500)) throw new DomainException('Enter a reason of up to 500 characters.');
    $pdo->beginTransaction();
    try {
        $asset = asset_serial_column_device($pdo, $assetId, true);
        $fields = asset_serial_columns($pdo, $assetId);
        $targetField = $targetDraft = $value = null;
        if ($operation === 'add') {
            $label = asset_draft_read($input, 'label');
            $type = asset_draft_read($input, 'field_type');
            $key = custom_column_key($label);
            if ($key === '' || mb_strlen($label) > 100 || !in_array($type, ['text','number','date'], true)) throw new DomainException('Enter a field name and select a valid field type.');
            if (asset_system_info_cell_is_secret($key, $label)) throw new DomainException('Use System Info for credentials or passwords.');
            asset_serial_column_check_add($pdo, $asset, $key, $fields);
        } else {
            $target = array_column($fields, null, 'field_ref')[asset_draft_read($input, 'field')] ?? null;
            if (!$target) throw new DomainException('The selected field does not belong to this asset.');
            [$origin, $fieldId] = explode(':', $target['field_ref'], 2);
            $key = $target['field_key'];
            $label = $target['label'];
            $type = $target['field_type'];
            if ($operation === 'value') {
                $value = asset_serial_column_value($type, asset_draft_read($input, 'field_value'));
                $table = $origin === 'asset' ? 'asset_serial_column_requests' : 'asset_draft_column_requests';
                $pdo->prepare("UPDATE $table SET field_value=? WHERE id=?")->execute([$value, $fieldId]);
                $pdo->commit();
                return 0;
            }
            if ($origin === 'asset') $targetField = (int)$fieldId;
            else $targetDraft = (int)$fieldId;
        }
        $query = $pdo->prepare('INSERT INTO asset_serial_column_requests (asset_id,company_code,asset_snapshot,operation,field_key,label,field_type,
            target_field_id,target_draft_id,reason,requested_by,requester_name,status,pending_key,decided_at,decided_by)
            VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?,IF(? IS NULL,NULL,NOW()),?)');
        $actor = (string)$_SESSION['emp_id'];
        $query->execute([$assetId,$asset['company_code'],json_encode($asset, JSON_THROW_ON_ERROR),$operation,$key,$label,$type,$targetField,$targetDraft,
            $reason,$actor,$_SESSION['name'] ?? $actor,$direct ? 'approved' : 'pending',$direct ? null : $key,$direct ? $actor : null,$direct ? $actor : null]);
        $id = (int)$pdo->lastInsertId();
        if ($direct && $targetField) asset_serial_column_retire($pdo, $assetId, $targetField);
        $pdo->commit();
        return $id;
    } catch (Throwable $error) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        if ($error instanceof PDOException && (int)($error->errorInfo[1] ?? 0) === 1062) throw new DomainException('This asset already has a pending request for this field.');
        throw $error;
    }
}

function asset_serial_column_decide(PDO $pdo, int $id, string $decision, string $reason = ''): void
{
    if (!is_super_admin() || empty($_SESSION['emp_id']) || !in_array($decision, ['approved','rejected'], true) || !asset_serial_columns_installed($pdo)) {
        throw new DomainException('Super Admin review is required.');
    }
    $reason = trim($reason);
    if ($decision === 'rejected' && ($reason === '' || mb_strlen($reason) > 500)) {
        throw new DomainException('Enter a rejection reason of up to 500 characters.');
    }
    $target = $pdo->prepare('SELECT * FROM asset_serial_column_requests WHERE id=?');
    $target->execute([$id]);
    $initial = $target->fetch(PDO::FETCH_ASSOC);
    if (!$initial) throw new DomainException('This request is unavailable or already reviewed.');
    $assetId = (int)$initial['asset_id'];
    $stockId = (int)($initial['stock_in_id'] ?? 0);
    $pdo->beginTransaction();
    try {
        $asset = null;
        if ($decision === 'approved') {
            $asset = $assetId ? asset_serial_column_device($pdo, $assetId, true)
                : asset_serial_column_stock_snapshot(asset_serial_column_stock_target($pdo, $stockId, $initial['company_code'], '', true));
        }
        $lookup = $pdo->prepare('SELECT * FROM asset_serial_column_requests WHERE id=? FOR UPDATE');
        $lookup->execute([$id]);
        $request = $lookup->fetch(PDO::FETCH_ASSOC);
        if (!$request || $request['status'] !== 'pending' || (int)$request['asset_id'] !== $assetId) throw new DomainException('This request changed or was already reviewed. Refresh the page.');
        if ($decision === 'approved') {
            $snapshot = json_decode($request['asset_snapshot'], true, 512, JSON_THROW_ON_ERROR);
            foreach (['company_code','category_id','purbani_serial_number','prd_serial_number'] as $key) {
                if ((string)$asset[$key] !== (string)$snapshot[$key]) throw new DomainException('The device identity changed. Reject this request and ask for a new one.');
            }
            $fields = $assetId ? asset_serial_columns($pdo, $assetId)
                : (asset_serial_stock_fields($pdo, [$stockId], $request['company_code'])[$stockId] ?? []);
            if ($request['operation'] === 'add') {
                asset_serial_column_check_add($pdo, $asset, $request['field_key'], $fields);
            } else {
                $ref = $request['target_field_id'] ? 'asset:' . $request['target_field_id'] : 'draft:' . $request['target_draft_id'];
                if (!in_array($ref, array_column($fields, 'field_ref'), true)) throw new DomainException('The requested field has already been removed.');
                if ($request['target_field_id']) asset_serial_column_retire($pdo, $assetId, (int)$request['target_field_id']);
            }
        }
        $pdo->prepare('UPDATE asset_serial_column_requests SET status=?,pending_key=NULL,decided_at=NOW(),decided_by=? WHERE id=?')
            ->execute([$decision,$_SESSION['emp_id'],$id]);
        if ($decision === 'rejected') {
            $pdo->prepare("UPDATE asset_serial_column_requests SET asset_snapshot=JSON_SET(asset_snapshot,'$.rejection_reason',?) WHERE id=?")
                ->execute([$reason,$id]);
        }
        $identity = json_decode($request['asset_snapshot'], true, 512, JSON_THROW_ON_ERROR);
        $message = $request['label'] . ' · ' . ($identity['purbani_serial_number'] ?: $identity['prd_serial_number']);
        if ($decision === 'rejected') $message .= ' · ' . $reason;
        if (!create_notification($pdo, 'Column decision', 'Column request ' . $decision, $message,
            'ACD-' . $id, 'Column Decisions', $id, $request['requester_name'],
            'asset_serial_columns.php?view=mine&request=' . $id)) {
            throw new RuntimeException('Could not notify the column requester.');
        }
        if ($stockId) {
            $pdo->prepare("UPDATE notifications SET is_read=1 WHERE module='Asset Column Requests' AND related_id=?")->execute([$id]);
        }
        $pdo->commit();
    } catch (Throwable $error) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        throw $error;
    }
}
