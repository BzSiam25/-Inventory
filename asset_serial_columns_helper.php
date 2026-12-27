<?php
require_once __DIR__ . '/custom_columns_helper.php';
require_once __DIR__ . '/notification_helper.php';
require_once __DIR__ . '/asset_entry_columns.php';
require_once __DIR__ . '/asset_view_fields_helper.php';
require_once __DIR__ . '/asset_system_info_helper.php';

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

function asset_serial_column_stock_delete_request(PDO $pdo, int $stockId, string $company, string $category, array $input): int
{
    if (empty($_SESSION['emp_id'])) throw new DomainException('Sign in before requesting a column deletion.');
    $fieldId = filter_var($input['field'] ?? null, FILTER_VALIDATE_INT, ['options'=>['min_range'=>1]]);
    $reason = asset_draft_read($input, 'draft_reason');
    if (!$fieldId || $reason === '' || mb_strlen($reason) > 500) {
        throw new DomainException('Select a column and enter a reason of up to 500 characters.');
    }
    $direct = false;
    $pdo->beginTransaction();
    try {
        $unit = asset_serial_column_stock_target($pdo, $stockId, $company, $category, true);
        $fields = asset_serial_stock_fields($pdo, [$stockId], $unit['company_code'])[$stockId] ?? [];
        $target = null;
        foreach ($fields as $field) {
            if ((int)$field['id'] === (int)$fieldId) { $target = $field; break; }
        }
        if (!$target) throw new DomainException('The selected column is no longer active for this stock unit.');
        $pending = $pdo->prepare("SELECT 1 FROM asset_serial_column_requests WHERE stock_in_id=? AND target_field_id=?
            AND operation='delete' AND status='pending' LIMIT 1");
        $pending->execute([$stockId, $fieldId]);
        if ($pending->fetchColumn()) throw new DomainException('A delete request for this column is already pending.');

        $snapshot = asset_serial_column_stock_snapshot($unit);
        $actor = (string)$_SESSION['emp_id'];
        $pendingKey = $direct ? null : 'delete:' . $target['field_key'];
        $insert = $pdo->prepare("INSERT INTO asset_serial_column_requests (asset_id,stock_in_id,company_code,asset_snapshot,operation,field_key,label,
            field_type,target_field_id,reason,requested_by,requester_name,status,pending_key,decided_at,decided_by)
            VALUES (NULL,?,?,?,?,? ,? ,? ,?,?,?,?,?,?,IF(? IS NULL,NULL,NOW()),?)");
        $insert->execute([$stockId,$unit['company_code'],json_encode($snapshot,JSON_THROW_ON_ERROR),'delete',$target['field_key'],$target['label'],
            $target['field_type'],$fieldId,$reason,$actor,$_SESSION['name'] ?? $actor,$direct ? 'approved' : 'pending',$pendingKey,
            $direct ? $actor : null,$direct ? $actor : null]);
        $requestId = (int)$pdo->lastInsertId();
        if ($direct) {
            asset_serial_stock_column_retire($pdo, $stockId, $unit['company_code'], (int)$fieldId);
        } elseif (!create_notification(
            $pdo, 'Asset Column Request', 'Delete Column request needs approval',
            $unit['company_code'] . ' · ' . $unit['purbani_serial_number'] . ' · ' . $target['label'],
            'AC-' . $requestId, 'Asset Column Requests', $requestId, $_SESSION['name'] ?? $actor,
            'asset_serial_columns.php?view=review&request=' . $requestId
        )) {
            throw new RuntimeException('The Super Admin notification could not be saved.');
        }
        $pdo->commit();
        return $requestId;
    } catch (Throwable $error) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        if ($error instanceof PDOException && (int)($error->errorInfo[1] ?? 0) === 1062) {
            throw new DomainException('A delete request for this column is already pending.');
        }
        throw $error;
    }
}

function asset_serial_stock_column_retire(PDO $pdo, int $stockId, string $company, int $fieldId): void
{
    $retire = $pdo->prepare("UPDATE asset_serial_column_requests SET retired_at=NOW()
        WHERE id=? AND stock_in_id=? AND company_code=? AND asset_id IS NULL AND operation='add'
          AND status='approved' AND retired_at IS NULL");
    $retire->execute([$fieldId,$stockId,$company]);
    if ($retire->rowCount() !== 1) throw new DomainException('The stock column was changed or already removed. Refresh and review it again.');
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
    $query = $pdo->prepare("SELECT id,CONCAT('stock:',id) AS field_ref,stock_in_id,field_key,label,field_type,position_after FROM asset_serial_column_requests
        WHERE company_code=? AND stock_in_id IN ($marks) AND asset_id IS NULL AND operation='add' AND status='approved'
          AND retired_at IS NULL ORDER BY id");
    $query->execute([$company, ...$stockIds]);
    $byStock = [];
    foreach ($query->fetchAll(PDO::FETCH_ASSOC) as $row) $byStock[(int)$row['stock_in_id']][] = $row;
    return $byStock;
}

function asset_serial_category_field_catalog(PDO $pdo, string $company, string $category): array
{
    if ($company === '' || !check_company_access($company)) return [];
    $table = get_table_for_category($pdo, $category);
    if (!preg_match('/^[a-z][a-z0-9_]*$/D', $table)) return [];
    $fields = asset_entry_field_labels($category);
    $generatedLabels = ['serial_no'=>'Serial No.','purbani_serial_number'=>'Purbani Serial Number','item_name'=>'Item Name'];
    foreach (asset_ledger_generated_fields() as $key => $_value) {
        $fields[$key] ??= $generatedLabels[$key] ?? ucwords(str_replace('_',' ',$key));
    }
    foreach (asset_system_info_category_fields($table) as $key => $label) $fields['system_info_' . $key] = $label;
    foreach (get_custom_columns($pdo, $table, $company, true) as $column) {
        $prefix = ($column['entry_section'] ?? '') === 'system_info' ? 'system_info_' : '';
        $fields[$prefix . $column['column_name']] = $column['label'];
    }
    $hidden = asset_entry_hidden_columns($pdo, $table, $company);
    natcasesort($fields);
    $result = [];
    foreach ($fields as $key => $label) {
        if (!preg_match('/^[a-z][a-z0-9_]{0,109}$/D', (string)$key)) continue;
        $result[] = ['key'=>(string)$key,'label'=>(string)$label,'hidden'=>isset($hidden[$key])];
    }
    return $result;
}

function asset_serial_category_field_delete_request(PDO $pdo, string $company, string $category, array $input): int
{
    if (empty($_SESSION['emp_id']) || !inventory_can_module($pdo,'assets')) throw new DomainException('Asset field access is unavailable.');
    $fieldKey = asset_draft_read($input,'field');
    $reason = asset_draft_read($input,'draft_reason');
    if ($fieldKey === '' || $reason === '' || mb_strlen($reason) > 500) throw new DomainException('Select a field and enter a reason of up to 500 characters.');
    $categoryKey = get_table_for_category($pdo,$category);
    $catalog = array_column(asset_serial_category_field_catalog($pdo,$company,$category),null,'key');
    $field = $catalog[$fieldKey] ?? null;
    if (!$field) throw new DomainException('The selected field is not part of this product category.');
    if ($field['hidden']) throw new DomainException('This field is already removed from Add Asset.');
    // Field removals must be explicitly reviewed, including requests submitted by a Super Admin.
    $direct = false;
    ensure_asset_entry_column_visibility($pdo);
    $pdo->beginTransaction();
    try {
        $pending = $pdo->prepare("SELECT id FROM asset_serial_column_requests WHERE company_code=? AND operation='delete'
            AND status='pending' AND JSON_UNQUOTE(JSON_EXTRACT(asset_snapshot,'$.scope'))='category_field'
            AND JSON_UNQUOTE(JSON_EXTRACT(asset_snapshot,'$.category_slug'))=? AND field_key=? LIMIT 1 FOR UPDATE");
        $pending->execute([$company,$categoryKey,$fieldKey]);
        if ($pending->fetchColumn()) throw new DomainException('A delete request for this field is already pending.');
        $actor = (string)$_SESSION['emp_id'];
        $snapshot = ['scope'=>'category_field','company_code'=>$company,'category_slug'=>$categoryKey,'requested_category'=>$category,
            'category_name'=>$category,'field_key'=>$fieldKey,'field_label'=>$field['label'],
            'purbani_serial_number'=>'','prd_serial_number'=>''];
        $insert = $pdo->prepare("INSERT INTO asset_serial_column_requests (asset_id,stock_in_id,company_code,asset_snapshot,operation,field_key,label,
            field_type,target_field_id,target_draft_id,reason,requested_by,requester_name,status,pending_key,decided_at,decided_by)
            VALUES (NULL,NULL,?,?, 'delete',?,?, 'text',NULL,NULL,?,?,?,?,?,IF(? IS NULL,NULL,NOW()),?)");
        $pendingKey = $direct ? null : 'category:' . substr(hash('sha256',$categoryKey . '|' . $fieldKey),0,32);
        $insert->execute([$company,json_encode($snapshot,JSON_THROW_ON_ERROR),$fieldKey,$field['label'],$reason,$actor,$_SESSION['name'] ?? $actor,
            $direct ? 'approved' : 'pending',$pendingKey,$direct ? $actor : null,$direct ? $actor : null]);
        $requestId = (int)$pdo->lastInsertId();
        if ($direct) {
            $hide = $pdo->prepare('INSERT INTO asset_entry_hidden_columns (category_slug,company_code,field_key) VALUES (?,?,?) ON DUPLICATE KEY UPDATE field_key=VALUES(field_key)');
            $hide->execute([$categoryKey,$company,$fieldKey]);
        } elseif (!create_notification($pdo,'Asset Column Request','Field removal needs approval',
            $company . ' · ' . $category . ' · ' . $field['label'],'AC-' . $requestId,'Asset Column Requests',$requestId,
            $_SESSION['name'] ?? $actor,'asset_serial_columns.php?view=review&request=' . $requestId)) {
            throw new RuntimeException('The Super Admin notification could not be saved.');
        }
        $pdo->commit();
        return $requestId;
    } catch (Throwable $error) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        throw $error;
    }
}

function asset_serial_stock_column_delete_options(PDO $pdo, string $company, string $category): array
{
    if ($company === '' || !check_company_access($company) || !asset_serial_stock_columns_installed($pdo)) return [];
    $categoryKey = strtolower(preg_replace('/[^a-z0-9]/i', '', $category));
    $query = $pdo->prepare("SELECT r.id AS field_id,r.stock_in_id AS source_stock_id,r.label,r.field_type,s.*,p.product_name,
            c.id AS category_id,c.slug AS category_slug,COALESCE(c.name,p.category) AS category_name
        FROM asset_serial_column_requests r
        JOIN stock_in s ON s.id=r.stock_in_id
        JOIN stock_catalog p ON p.id=s.product_id
        JOIN categories c ON c.id=p.category_id
        WHERE r.company_code=? AND s.company_code=? AND r.asset_id IS NULL
          AND r.operation='add' AND r.status='approved' AND r.retired_at IS NULL
          AND (?='' OR ? IN (
              LOWER(REPLACE(REPLACE(REPLACE(c.slug,'-',''),'_',''),' ','')),
              LOWER(REPLACE(REPLACE(REPLACE(p.category,'-',''),'_',''),' ','')),
              LOWER(REPLACE(REPLACE(REPLACE(p.product_name,'-',''),'_',''),' ',''))
          ))
          AND NOT EXISTS (
              SELECT 1 FROM asset_serial_column_requests d
              WHERE d.stock_in_id=r.stock_in_id AND d.target_field_id=r.id
                AND d.operation='delete' AND d.status='pending'
          )
        ORDER BY p.product_name,s.purbani_serial_number,s.id,r.label");
    $query->execute([$company,$company,$categoryKey,$categoryKey]);
    $rows = $query->fetchAll(PDO::FETCH_ASSOC);
    if (!$rows) return [];
    require_once __DIR__ . '/stock_availability_helper.php';
    $rows = stock_rows_with_custody($pdo, $rows);
    $options = array_map(static fn(array $row): array => [
        'id'=>(int)$row['field_id'],
        'stock_id'=>(int)$row['source_stock_id'],
        'target_type'=>'stock',
        'target_id'=>(int)$row['source_stock_id'],
        'label'=>$row['label'],
        'field_type'=>$row['field_type'],
        'product'=>$row['product_name'] ?: $row['category_name'],
        'serial'=>$row['purbani_serial_number'] ?: $row['prd_serial_number'],
        'brand_model'=>$row['brand_model'] ?? '',
    ], array_filter($rows, static fn(array $row): bool => stock_unit_availability($row)['available'] > 0));

    $assets = $pdo->prepare("SELECT r.id AS field_id,r.asset_id AS target_asset_id,r.label,r.field_type,
            a.item_name AS product,a.brand_model,a.purbani_serial_number,a.prd_serial_number
        FROM asset_serial_column_requests r
        JOIN assets a ON a.id=r.asset_id
        JOIN categories c ON c.id=a.category_id
        WHERE r.company_code=? AND a.company_code=? AND a.delete_flag=0 AND a.scrap_flag=0
          AND r.operation='add' AND r.status='approved' AND r.retired_at IS NULL
          AND (?='' OR ? IN (
              LOWER(REPLACE(REPLACE(REPLACE(c.slug,'-',''),'_',''),' ','')),
              LOWER(REPLACE(REPLACE(REPLACE(c.name,'-',''),'_',''),' ','')),
              LOWER(REPLACE(REPLACE(REPLACE(a.item_name,'-',''),'_',''),' ',''))
          ))
          AND NOT EXISTS (
              SELECT 1 FROM asset_serial_column_requests d
              WHERE d.asset_id=r.asset_id AND d.target_field_id=r.id
                AND d.operation='delete' AND d.status='pending'
          )
        ORDER BY a.item_name,a.purbani_serial_number,r.label");
    $assets->execute([$company,$company,$categoryKey,$categoryKey]);
    foreach ($assets->fetchAll(PDO::FETCH_ASSOC) as $row) {
        $options[] = [
            'id'=>(int)$row['field_id'],
            'stock_id'=>0,
            'target_type'=>'asset',
            'target_id'=>(int)$row['target_asset_id'],
            'label'=>$row['label'],
            'field_type'=>$row['field_type'],
            'product'=>$row['product'],
            'serial'=>$row['purbani_serial_number'] ?: $row['prd_serial_number'],
            'brand_model'=>$row['brand_model'] ?? '',
        ];
    }
    usort($options, static fn(array $left,array $right): int => strnatcasecmp(
        implode(' ',[$left['product'],$left['brand_model'],$left['serial'],$left['label']]),
        implode(' ',[$right['product'],$right['brand_model'],$right['serial'],$right['label']])
    ));
    return array_values($options);
}

function asset_serial_column_asset_delete_request(PDO $pdo, int $assetId, string $company, string $category, array $input): int
{
    if (empty($_SESSION['emp_id'])) throw new DomainException('Sign in before requesting a column deletion.');
    $fieldRef = asset_draft_read($input, 'field');
    $reason = asset_draft_read($input, 'draft_reason');
    if (!preg_match('/^(asset|draft):[1-9][0-9]*$/', $fieldRef) || $reason === '' || mb_strlen($reason) > 500) {
        throw new DomainException('Select a column and enter a reason of up to 500 characters.');
    }
    $direct = false;
    $pdo->beginTransaction();
    try {
        $asset = asset_serial_column_device($pdo, $assetId, true);
        $categoryKey = strtolower(preg_replace('/[^a-z0-9]/i', '', $category));
        $assetCategoryKey = strtolower(preg_replace('/[^a-z0-9]/i', '', (string)$asset['slug']));
        if ($asset['company_code'] !== $company || ($categoryKey !== '' && $categoryKey !== $assetCategoryKey)) {
            throw new DomainException('The selected product is outside this company or category.');
        }
        $fields = asset_serial_columns($pdo, $assetId);
        $target = array_column($fields, null, 'field_ref')[$fieldRef] ?? null;
        if (!$target) throw new DomainException('The selected column is no longer active for this product.');
        [$origin,$rawId] = explode(':',$fieldRef,2);
        $targetField = $origin === 'asset' ? (int)$rawId : null;
        $targetDraft = $origin === 'draft' ? (int)$rawId : null;
        $pending = $pdo->prepare("SELECT 1 FROM asset_serial_column_requests WHERE asset_id=? AND operation='delete'
            AND status='pending' AND ((target_field_id IS NOT NULL AND target_field_id=?) OR (target_draft_id IS NOT NULL AND target_draft_id=?)) LIMIT 1");
        $pending->execute([$assetId,$targetField,$targetDraft]);
        if ($pending->fetchColumn()) throw new DomainException('A delete request for this column is already pending.');

        $actor = (string)$_SESSION['emp_id'];
        $pendingKey = $direct ? null : 'delete:' . $target['field_key'];
        $insert = $pdo->prepare("INSERT INTO asset_serial_column_requests (asset_id,company_code,asset_snapshot,operation,field_key,label,field_type,
            target_field_id,target_draft_id,reason,requested_by,requester_name,status,pending_key,decided_at,decided_by)
            VALUES (?,?,?, 'delete',?,?,?,?,?,?,?,?,?,?,IF(? IS NULL,NULL,NOW()),?)");
        $insert->execute([$assetId,$asset['company_code'],json_encode($asset,JSON_THROW_ON_ERROR),$target['field_key'],$target['label'],$target['field_type'],
            $targetField,$targetDraft,$reason,$actor,$_SESSION['name'] ?? $actor,$direct ? 'approved' : 'pending',$pendingKey,
            $direct ? $actor : null,$direct ? $actor : null]);
        $requestId = (int)$pdo->lastInsertId();
        if ($direct && $targetField) {
            asset_serial_column_retire($pdo,$assetId,$targetField);
        } elseif (!$direct && !create_notification(
            $pdo,'Asset Column Request','Delete Column request needs approval',
            $asset['company_code'] . ' · ' . ($asset['purbani_serial_number'] ?: $asset['prd_serial_number']) . ' · ' . $target['label'],
            'AC-' . $requestId,'Asset Column Requests',$requestId,$_SESSION['name'] ?? $actor,
            'asset_serial_columns.php?view=review&request=' . $requestId
        )) {
            throw new RuntimeException('The Super Admin notification could not be saved.');
        }
        $pdo->commit();
        return $requestId;
    } catch (Throwable $error) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        if ($error instanceof PDOException && (int)($error->errorInfo[1] ?? 0) === 1062) {
            throw new DomainException('A delete request for this column is already pending.');
        }
        throw $error;
    }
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
    $direct = is_super_admin() && $operation === 'add';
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
        if (!$direct && $operation !== 'value' && !create_notification(
            $pdo,'Asset Column Request',($operation === 'delete' ? 'Delete' : 'Add') . ' Column request needs approval',
            $asset['company_code'] . ' · ' . ($asset['purbani_serial_number'] ?: $asset['prd_serial_number']) . ' · ' . $label,
            'AC-' . $id,'Asset Column Requests',$id,$_SESSION['name'] ?? $actor,
            'asset_serial_columns.php?view=review&request=' . $id
        )) throw new RuntimeException('The Super Admin notification could not be saved.');
        $pdo->commit();
        return $id;
    } catch (Throwable $error) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        if ($error instanceof PDOException && (int)($error->errorInfo[1] ?? 0) === 1062) throw new DomainException('This asset already has a pending request for this field.');
        throw $error;
    }
}

function asset_category_change_request(PDO $pdo, string $operation, array $input): int
{
    if (empty($_SESSION['emp_id']) || !in_array($operation, ['add','delete'], true) || !asset_serial_columns_installed($pdo)) {
        throw new DomainException('Category approval setup is unavailable.');
    }
    $reason = trim((string)($input['reason'] ?? ''));
    if ($reason === '' || mb_strlen($reason) > 500) throw new DomainException('Enter a reason of up to 500 characters.');
    $pdo->beginTransaction();
    try {
        if ($operation === 'add') {
            $name = trim((string)($input['name'] ?? ''));
            $slug = trim((string)($input['slug'] ?? ''));
            $shortName = strtoupper(trim((string)($input['unique_code'] ?? '')));
            $iconClass = trim((string)($input['icon_class'] ?? 'fas fa-tags')) ?: 'fas fa-tags';
            $iconPath = category_icon_path($input['icon_path'] ?? '') ?: null;
            $status = ($input['status'] ?? 'active') === 'inactive' ? 'inactive' : 'active';
            if ($name === '' || mb_strlen($name) > 100) throw new DomainException('Enter a category name up to 100 characters.');
            if ($slug === '') $slug = strtolower(trim(preg_replace('/[^a-z0-9]+/i', '-', $name), '-'));
            if (!preg_match('/^[a-z0-9][a-z0-9_-]{0,99}$/D', $slug)) throw new DomainException('Enter a valid category slug.');
            $duplicate = $pdo->prepare('SELECT 1 FROM categories WHERE LOWER(slug)=LOWER(?) OR LOWER(name)=LOWER(?) LIMIT 1');
            $duplicate->execute([$slug,$name]);
            if ($duplicate->fetchColumn()) throw new DomainException('A category with this name or slug already exists.');
            $snapshot = ['scope'=>'category_config','operation'=>'add','name'=>$name,'slug'=>$slug,'short_name'=>$shortName,
                'icon_class'=>$iconClass,'icon_path'=>$iconPath,'status'=>$status,
                'requested_company'=>(string)($input['company'] ?? '')];
            $fieldKey = 'category:' . substr(hash('sha256',strtolower($slug)),0,32);
            $label = $name;
            $pendingKey = 'category-add:' . substr(hash('sha256',strtolower($slug)),0,32);
        } else {
            $categoryId = filter_var($input['category_id'] ?? null, FILTER_VALIDATE_INT, ['options'=>['min_range'=>1]]);
            if (!$categoryId) throw new DomainException('Select a valid category.');
            $query = $pdo->prepare('SELECT id,name,slug,short_name,icon_class,icon_path,status FROM categories WHERE id=? FOR UPDATE');
            $query->execute([$categoryId]);
            $category = $query->fetch(PDO::FETCH_ASSOC);
            if (!$category) throw new DomainException('This category is no longer available.');
            $snapshot = ['scope'=>'category_config','operation'=>'delete','category_id'=>(int)$category['id'],
                'name'=>$category['name'],'slug'=>$category['slug'],'short_name'=>$category['short_name'],
                'icon_class'=>$category['icon_class'],'icon_path'=>$category['icon_path'],'status'=>$category['status'],
                'requested_company'=>(string)($input['company'] ?? '')];
            $fieldKey = 'category-delete:' . (int)$category['id'];
            $label = $category['name'];
            $pendingKey = 'category-delete:' . (int)$category['id'];
        }
        $pending = $pdo->prepare("SELECT 1 FROM asset_serial_column_requests WHERE company_code='GLOBAL' AND operation=? AND field_key=? AND status='pending' LIMIT 1 FOR UPDATE");
        $pending->execute([$operation,$fieldKey]);
        if ($pending->fetchColumn()) throw new DomainException('A request for this category is already pending.');
        $actor = (string)$_SESSION['emp_id'];
        $insert = $pdo->prepare("INSERT INTO asset_serial_column_requests (asset_id,company_code,asset_snapshot,operation,field_key,label,field_type,
            reason,requested_by,requester_name,status,pending_key,decided_at,decided_by)
            VALUES (NULL,'GLOBAL',?,?,?,?,'text',?,?,?,?,?,IF(? IS NULL,NULL,NOW()),?)");
        $insert->execute([json_encode($snapshot,JSON_THROW_ON_ERROR),$operation,$fieldKey,$label,$reason,$actor,$_SESSION['name'] ?? $actor,
            'pending',$pendingKey,null,null]);
        $id = (int)$pdo->lastInsertId();
        if (!create_notification($pdo,'Category Request',($operation === 'add' ? 'Add' : 'Delete') . ' category request needs approval',
            $label . ' · ' . $reason,'CR-' . $id,'Category Requests',$id,$_SESSION['name'] ?? $actor,
            'asset_serial_columns.php?view=review&request=' . $id)) {
            throw new RuntimeException('The Super Admin notification could not be saved.');
        }
        $pdo->commit();
        return $id;
    } catch (Throwable $error) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        if ($error instanceof PDOException && (int)($error->errorInfo[1] ?? 0) === 1062) throw new DomainException('A request for this category is already pending.');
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
    $initialSnapshot = json_decode($initial['asset_snapshot'],true,512,JSON_THROW_ON_ERROR);
    $categoryConfigScope = ($initialSnapshot['scope'] ?? '') === 'category_config';
    $categoryFieldScope = ($initialSnapshot['scope'] ?? '') === 'category_field';
    if ($decision === 'approved' && $categoryFieldScope) ensure_asset_entry_column_visibility($pdo);
    $assetId = (int)$initial['asset_id'];
    $stockId = (int)($initial['stock_in_id'] ?? 0);
    $categoryIconToCleanup = null;
    $pdo->beginTransaction();
    try {
        $asset = null;
        if ($decision === 'approved' && !$categoryFieldScope && !$categoryConfigScope) {
            $asset = $assetId ? asset_serial_column_device($pdo, $assetId, true)
                : asset_serial_column_stock_snapshot(asset_serial_column_stock_target($pdo, $stockId, $initial['company_code'], '', true));
        }
        $lookup = $pdo->prepare('SELECT * FROM asset_serial_column_requests WHERE id=? FOR UPDATE');
        $lookup->execute([$id]);
        $request = $lookup->fetch(PDO::FETCH_ASSOC);
        if (!$request || $request['status'] !== 'pending' || (int)$request['asset_id'] !== $assetId) throw new DomainException('This request changed or was already reviewed. Refresh the page.');
        if ($decision === 'approved' && $categoryConfigScope) {
            if (($request['asset_snapshot'] ?? '') !== ($initial['asset_snapshot'] ?? '') || $request['company_code'] !== 'GLOBAL'
                || !in_array($request['operation'], ['add','delete'], true) || $request['operation'] !== ($initialSnapshot['operation'] ?? '')) {
                throw new DomainException('This category request changed. Refresh the queue and review it again.');
            }
            if ($request['operation'] === 'add') {
                $duplicate = $pdo->prepare('SELECT 1 FROM categories WHERE LOWER(slug)=LOWER(?) OR LOWER(name)=LOWER(?) LIMIT 1');
                $duplicate->execute([(string)$initialSnapshot['slug'],(string)$initialSnapshot['name']]);
                if ($duplicate->fetchColumn()) throw new DomainException('A category with this name or slug already exists. Reject this request and ask for a new one.');
                $create = $pdo->prepare('INSERT INTO categories (name,slug,icon_class,status,short_name,icon_path) VALUES (?,?,?,?,?,?)');
                $create->execute([$initialSnapshot['name'],$initialSnapshot['slug'],$initialSnapshot['icon_class'],$initialSnapshot['status'],
                    $initialSnapshot['short_name'] ?: null,category_icon_path($initialSnapshot['icon_path'] ?? '') ?: null]);
                $createdSlug = (string)$initialSnapshot['slug'];
            } else {
                $categoryId = (int)($initialSnapshot['category_id'] ?? 0);
                $category = $pdo->prepare('SELECT id,name,slug,icon_path FROM categories WHERE id=? FOR UPDATE');
                $category->execute([$categoryId]);
                $current = $category->fetch(PDO::FETCH_ASSOC);
                if (!$current || $current['name'] !== $initialSnapshot['name'] || $current['slug'] !== $initialSnapshot['slug']) {
                    throw new DomainException('This category changed. Refresh the queue and review it again.');
                }
                $usage = 0;
                $references = $pdo->prepare("SELECT TABLE_NAME,COLUMN_NAME FROM information_schema.KEY_COLUMN_USAGE
                    WHERE CONSTRAINT_SCHEMA=DATABASE() AND REFERENCED_TABLE_NAME='categories' AND REFERENCED_COLUMN_NAME='id'");
                $references->execute();
                foreach ($references->fetchAll(PDO::FETCH_ASSOC) as $reference) {
                    $tableName=(string)$reference['TABLE_NAME']; $columnName=(string)$reference['COLUMN_NAME'];
                    if (!preg_match('/^[a-zA-Z0-9_]+$/D',$tableName) || !preg_match('/^[a-zA-Z0-9_]+$/D',$columnName)) continue;
                    $count=$pdo->prepare("SELECT COUNT(*) FROM `$tableName` WHERE `$columnName`=?");
                    $count->execute([$categoryId]); $usage+=(int)$count->fetchColumn();
                }
                $categoryTable=get_table_for_category($pdo,(string)$current['slug']);
                if (preg_match('/^[a-z][a-z0-9_]*$/D',$categoryTable)) {
                    $exists=$pdo->prepare("SELECT 1 FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME=?");
                    $exists->execute([$categoryTable]);
                    if ($exists->fetchColumn()) {
                        $rows=(int)$pdo->query("SELECT COUNT(*) FROM `$categoryTable`")->fetchColumn();
                        $usage+=$rows;
                    }
                }
                foreach ([['asset_entry_drafts','category_id',$categoryId],['custom_columns','category_slug',(string)$current['slug']],
                    ['asset_entry_hidden_columns','category_slug',(string)$current['slug']]] as [$tableName,$columnName,$value]) {
                    $hasColumn=$pdo->prepare('SELECT 1 FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME=? AND COLUMN_NAME=?');
                    $hasColumn->execute([$tableName,$columnName]);
                    if (!$hasColumn->fetchColumn()) continue;
                    if ($tableName === 'asset_entry_drafts') {
                        $count=$pdo->prepare('SELECT COUNT(*) FROM asset_entry_drafts WHERE category_id=?');
                        $count->execute([$value]);
                    } else {
                        $count=$pdo->prepare("SELECT COUNT(*) FROM `$tableName` WHERE REPLACE(LOWER(`$columnName`),'-','_')=REPLACE(LOWER(?),'-','_')");
                        $count->execute([$value]);
                    }
                    $usage+=(int)$count->fetchColumn();
                }
                $catalogTable=$pdo->prepare("SELECT 1 FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='stock_catalog'");
                $catalogTable->execute();
                if ($catalogTable->fetchColumn()) {
                    $catalogColumns=$pdo->query("SELECT COLUMN_NAME FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='stock_catalog'")->fetchAll(PDO::FETCH_COLUMN);
                    $categoryColumns=array_values(array_intersect(['category','category_name','product_category'], $catalogColumns));
                    foreach ($categoryColumns as $categoryColumn) {
                        $count=$pdo->prepare("SELECT COUNT(*) FROM stock_catalog WHERE REPLACE(REPLACE(LOWER(`$categoryColumn`),'-','_'),' ','_')
                            IN (REPLACE(REPLACE(LOWER(?),'-','_'),' ','_'),REPLACE(REPLACE(LOWER(?),'-','_'),' ','_'),REPLACE(REPLACE(LOWER(?),'-','_'),' ','_'))");
                        $count->execute([(string)$current['slug'],(string)$current['name'],(string)($initialSnapshot['short_name'] ?? '')]);
                        $usage+=(int)$count->fetchColumn();
                    }
                }
                if ($usage > 0) throw new DomainException('This category still has inventory or history records. Keep it and mark it inactive instead.');
                $categoryIconToCleanup=category_icon_path($current['icon_path'] ?? '');
                $pdo->prepare('DELETE FROM categories WHERE id=?')->execute([$categoryId]);
            }
        } elseif ($decision === 'approved' && $categoryFieldScope) {
            if (($request['asset_snapshot'] ?? '') !== ($initial['asset_snapshot'] ?? '') || $request['company_code'] !== $initial['company_code']
                || $request['field_key'] !== ($initialSnapshot['field_key'] ?? '')
                || get_table_for_category($pdo,(string)($initialSnapshot['requested_category'] ?? '')) !== ($initialSnapshot['category_slug'] ?? '')) {
                throw new DomainException('This field removal request changed. Refresh the queue and review it again.');
            }
            $category = (string)($initialSnapshot['requested_category'] ?? '');
            $fieldKey = (string)$request['field_key'];
            $catalog = array_column(asset_serial_category_field_catalog($pdo,(string)$request['company_code'],$category),null,'key');
            if (!isset($catalog[$fieldKey]) || !empty($catalog[$fieldKey]['hidden'])) {
                throw new DomainException('This field is already removed or no longer belongs to the category.');
            }
            $hide = $pdo->prepare('INSERT INTO asset_entry_hidden_columns (category_slug,company_code,field_key) VALUES (?,?,?) ON DUPLICATE KEY UPDATE field_key=VALUES(field_key)');
            $hide->execute([(string)$initialSnapshot['category_slug'],(string)$request['company_code'],$fieldKey]);
        } elseif ($decision === 'approved') {
            $snapshot = json_decode($request['asset_snapshot'], true, 512, JSON_THROW_ON_ERROR);
            foreach (['company_code','category_id','purbani_serial_number','prd_serial_number'] as $key) {
                if ((string)$asset[$key] !== (string)$snapshot[$key]) throw new DomainException('The device identity changed. Reject this request and ask for a new one.');
            }
            $fields = $assetId ? asset_serial_columns($pdo, $assetId)
                : (asset_serial_stock_fields($pdo, [$stockId], $request['company_code'])[$stockId] ?? []);
            if ($request['operation'] === 'add') {
                asset_serial_column_check_add($pdo, $asset, $request['field_key'], $fields);
            } else {
                $ref = $request['target_field_id']
                    ? (($assetId ? 'asset:' : 'stock:') . $request['target_field_id'])
                    : 'draft:' . $request['target_draft_id'];
                if (!in_array($ref, array_column($fields, 'field_ref'), true)) throw new DomainException('The requested field has already been removed.');
                if ($request['target_field_id']) {
                    if ($assetId) asset_serial_column_retire($pdo, $assetId, (int)$request['target_field_id']);
                    elseif ($stockId) asset_serial_stock_column_retire($pdo, $stockId, (string)$request['company_code'], (int)$request['target_field_id']);
                }
            }
        }
        $pdo->prepare('UPDATE asset_serial_column_requests SET status=?,pending_key=NULL,decided_at=NOW(),decided_by=? WHERE id=?')
            ->execute([$decision,$_SESSION['emp_id'],$id]);
        if ($decision === 'rejected') {
            $pdo->prepare("UPDATE asset_serial_column_requests SET asset_snapshot=JSON_SET(asset_snapshot,'$.rejection_reason',?) WHERE id=?")
                ->execute([$reason,$id]);
        }
        $identity = json_decode($request['asset_snapshot'], true, 512, JSON_THROW_ON_ERROR);
        $categoryConfigScope = ($identity['scope'] ?? '') === 'category_config';
        $message = $request['label'] . ' · ' . (($identity['scope'] ?? '') === 'category_field'
            ? ($identity['category_name'] ?? $identity['requested_category'] ?? 'Product category')
            : ($categoryConfigScope ? 'Product category' : ($identity['purbani_serial_number'] ?: $identity['prd_serial_number'])));
        if ($decision === 'rejected') $message .= ' · ' . $reason;
        $decisionTitle=$categoryConfigScope?'Category request ':'Column request ';
        if (!create_notification($pdo, $categoryConfigScope?'Category decision':'Column decision', $decisionTitle . $decision, $message,
            ($categoryConfigScope?'CRD-':'ACD-') . $id, $categoryConfigScope?'Category Decisions':'Column Decisions', $id, $request['requester_name'],
            'asset_serial_columns.php?view=mine&request=' . $id)) {
            throw new RuntimeException('Could not notify the column requester.');
        }
        if ($categoryConfigScope) {
            $pdo->prepare("UPDATE notifications SET is_read=1 WHERE module='Category Requests' AND related_id=?")->execute([$id]);
        }
        if ($stockId) {
            $pdo->prepare("UPDATE notifications SET is_read=1 WHERE module='Asset Column Requests' AND related_id=?")->execute([$id]);
        }
        $pdo->commit();
        if ($categoryConfigScope && $decision === 'approved' && $request['operation'] === 'add') ensure_category_table_exists($pdo,$createdSlug);
        elseif ($categoryConfigScope && (($decision === 'approved' && $request['operation'] === 'delete') || ($decision === 'rejected' && $request['operation'] === 'add'))) {
            cleanup_unsaved_category_icon($pdo,$categoryIconToCleanup ?: ($initialSnapshot['icon_path'] ?? null));
        }
    } catch (Throwable $error) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        throw $error;
    }
}
