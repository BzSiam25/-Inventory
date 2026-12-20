<?php
require_once __DIR__ . '/custom_columns_helper.php';

function asset_serial_columns_installed(PDO $pdo): bool
{
    static $cache;
    $cache ??= new WeakMap();
    return $cache[$pdo] ??= (bool)$pdo->query("SELECT 1 FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='asset_serial_column_requests'")->fetchColumn();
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

function asset_serial_column_stock_matches(PDO $pdo, string $match, string $company, string $category): array
{
    if ((!is_super_admin() && $company === '') || ($company !== '' && !check_company_access($company))) return [];
    $categoryKey = strtolower(preg_replace('/[^a-z0-9]/i', '', $category));
    $query = $pdo->prepare("SELECT s.company_code,s.purbani_serial_number,s.prd_serial_number,s.brand_model,
        s.present_status,s.quantity,p.product_name,COALESCE(c.name,p.category) AS category_name
        FROM stock_in s LEFT JOIN stock_catalog p ON p.id=s.product_id LEFT JOIN categories c ON c.id=p.category_id
        WHERE (s.purbani_serial_number LIKE ? ESCAPE '!' OR s.prd_serial_number LIKE ? ESCAPE '!')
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
    $query->execute([$match,$match,$company,$company,$categoryKey,$categoryKey]);
    return $query->fetchAll(PDO::FETCH_ASSOC);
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

function asset_serial_column_decide(PDO $pdo, int $id, string $decision): void
{
    if (!is_super_admin() || empty($_SESSION['emp_id']) || !in_array($decision, ['approved','rejected'], true) || !asset_serial_columns_installed($pdo)) {
        throw new DomainException('Super Admin review is required.');
    }
    $target = $pdo->prepare('SELECT asset_id FROM asset_serial_column_requests WHERE id=?');
    $target->execute([$id]);
    $assetId = (int)$target->fetchColumn();
    if (!$assetId) throw new DomainException('This request is unavailable or already reviewed.');
    $pdo->beginTransaction();
    try {
        $asset = $decision === 'approved' ? asset_serial_column_device($pdo, $assetId, true) : null;
        $lookup = $pdo->prepare('SELECT * FROM asset_serial_column_requests WHERE id=? FOR UPDATE');
        $lookup->execute([$id]);
        $request = $lookup->fetch(PDO::FETCH_ASSOC);
        if (!$request || $request['status'] !== 'pending') throw new DomainException('This request is unavailable or already reviewed.');
        if ($decision === 'approved') {
            $snapshot = json_decode($request['asset_snapshot'], true, 512, JSON_THROW_ON_ERROR);
            foreach (['company_code','category_id','purbani_serial_number','prd_serial_number'] as $key) {
                if ((string)$asset[$key] !== (string)$snapshot[$key]) throw new DomainException('The device identity changed. Reject this request and ask for a new one.');
            }
            $fields = asset_serial_columns($pdo, $assetId);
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
        $pdo->commit();
    } catch (Throwable $error) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        throw $error;
    }
}
