<?php

require_once __DIR__ . '/asset_assignment_approval_helper.php';

function asset_draft_columns_installed(PDO $pdo): bool
{
    static $cache;
    $cache ??= new WeakMap();
    return $cache[$pdo] ??= (int)$pdo->query("SELECT COUNT(*) FROM information_schema.tables WHERE table_schema=DATABASE()
        AND table_name IN ('asset_entry_drafts','asset_draft_column_requests')")->fetchColumn() === 2;
}

function asset_draft_read(array $input, string $key): string
{
    return is_string($input[$key] ?? null) ? trim($input[$key]) : '';
}

function asset_draft_id(array $input, string $key): int
{
    $value = asset_draft_read($input, $key);
    if ($value === '' || $value === '0') return 0;
    if (!ctype_digit($value) || (int)$value < 1) throw new DomainException('The asset draft is invalid.');
    return (int)$value;
}

function asset_draft_entry_url(array $draft): string
{
    return $draft['entry_route'] . '?' . http_build_query(['action'=>'entry', 'company'=>$draft['company_code'],
        'category'=>$draft['category_slug'], 'draft'=>$draft['id']]);
}

function asset_draft_category(PDO $pdo, string $category, string $table): array
{
    $query = $pdo->prepare("SELECT id,slug,name FROM categories WHERE status='active'
        AND (REPLACE(slug,'-','_')=REPLACE(?,'-','_') OR REPLACE(slug,'-','_')=?)
        ORDER BY (REPLACE(slug,'-','_')=REPLACE(?,'-','_')) DESC LIMIT 1");
    $query->execute([$category, $table, $category]);
    $row = $query->fetch(PDO::FETCH_ASSOC);
    if (!$row) throw new DomainException('The product category is unavailable.');
    return $row;
}

function asset_draft_owned(PDO $pdo, int $id, string $company, int $categoryId, bool $lock = false): array
{
    $owner = (string)($_SESSION['emp_id'] ?? '');
    if (!$owner || !check_company_access($company) || !asset_draft_columns_installed($pdo)) throw new DomainException('This asset draft is unavailable.');
    $query = $pdo->prepare('SELECT * FROM asset_entry_drafts WHERE id=? AND company_code=? AND category_id=? AND requester_id=? AND requester_super=?' . ($lock ? ' FOR UPDATE' : ''));
    $query->execute([$id, $company, $categoryId, $owner, is_super_admin() ? 1 : 0]);
    $draft = $query->fetch(PDO::FETCH_ASSOC);
    if (!$draft || $draft['state'] !== 'draft') throw new DomainException('This asset draft is unavailable or already sent for assignment approval.');
    return $draft;
}

function asset_draft_position_options(string $category): array
{
    $ledger = asset_ledger_data_fields($category);
    return ['__last__' => 'End of asset form'] + $ledger + asset_entry_field_labels($category);
}

function asset_draft_form_payload(array $input, array $positions = []): string
{
    $form = [];
    $reserved = ['asset_approval_csrf','asset_draft_id','asset_draft_action','draft_label','draft_type','draft_required','draft_reason','draft_position','draft_positions'];
    foreach ($input as $key => $value) {
        if (!is_string($key) || in_array($key, $reserved, true) || !preg_match('/^[a-z0-9_]+$/iD', $key)) continue;
        if (is_string($value)) $form[$key] = $value;
        if (is_array($value) && in_array($key, ['system_info','asset_draft_values'], true)) {
            $form[$key] = array_filter($value, 'is_string');
        }
    }
    if ($positions) $form['draft_positions'] = $positions;
    $json = json_encode($form, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE);
    if (strlen($json) > 256 * 1024) throw new DomainException('The asset draft is too large.');
    return asset_approval_seal($json);
}

function asset_draft_check_identity(array $draft, array $input): void
{
    $stockId = (int)asset_draft_read($input, 'stock_in_id');
    $stockTag = asset_draft_read($input, 'stock_in_ref_serial');
    $hardware = asset_approval_value($input, 'prd_serial_number');
    if (($draft['stock_id'] && $stockId !== (int)$draft['stock_id'])
        || ($draft['stock_tag'] !== '' && strcasecmp($stockTag, $draft['stock_tag']) !== 0)
        || ($draft['hardware_serial'] !== '' && strcasecmp($hardware, $draft['hardware_serial']) !== 0)
        || (!$draft['stock_id'] && $draft['stock_tag'] === '' && $draft['hardware_serial'] === ''
            && strcasecmp(asset_draft_read($input, 'brand_model'), $draft['brand_model']) !== 0)) {
        throw new DomainException('Use the original device or Stock In unit for this draft. Start a new draft for a different device.');
    }
}

function asset_draft_request_column(PDO $pdo, string $company, array $category, string $route, array $input, bool $fromStock = false): array
{
    if (!asset_draft_columns_installed($pdo)) throw new DomainException('The draft column migration has not been installed.');
    if (!isset(get_factory_names()[$company]) || !check_company_access($company) || empty($_SESSION['emp_id'])
        || !in_array('assets', inventory_route_modules($route), true)) throw new DomainException('The selected company or Add Asset page is unavailable.');
    $draftId = asset_draft_id($input, 'asset_draft_id');
    $label = asset_draft_read($input, 'draft_label');
    $type = asset_draft_read($input, 'draft_type');
    $reason = asset_draft_read($input, 'draft_reason');
    $position = asset_draft_read($input, 'draft_position') ?: '__last__';
    $key = custom_column_key($label);
    if ($key === '' || mb_strlen($label) > 100 || !in_array($type, ['text','number','date'], true) || mb_strlen($reason) > 500) {
        throw new DomainException('Enter a field name and select a valid field type.');
    }
    if (asset_system_info_cell_is_secret($key, $label)) throw new DomainException('Use System Info for credentials or passwords.');
    if (!isset(asset_draft_position_options($category['slug'])[$position])) throw new DomainException('Select a valid column placement.');
    if ($fromStock && $reason === '') throw new DomainException('Enter a reason for this column request.');
    $brand = asset_draft_read($input, 'brand_model');
    $hardware = asset_approval_value($input, 'prd_serial_number');
    $stockId = asset_draft_id($input, 'stock_in_id');
    $tag = asset_draft_read($input, 'stock_in_ref_serial');
    if ($brand === '' && $hardware === '' && !$stockId && $tag === '') throw new DomainException('Enter the device model or serial, or select its Stock In unit first.');
    $pdo->beginTransaction();
    try {
        if ($fromStock) {
            $lock = $pdo->prepare('SELECT * FROM stock_in WHERE id=? AND company_code=? AND purbani_serial_number=? FOR UPDATE');
            $lock->execute([$stockId,$company,$tag]);
            $unit = $lock->fetch(PDO::FETCH_ASSOC);
            require_once __DIR__ . '/stock_availability_helper.php';
            if (!$unit || (string)$unit['prd_serial_number'] !== $hardware
                || stock_unit_availability(stock_rows_with_custody($pdo, [$unit])[0])['available'] < 1) {
                throw new DomainException('This Stock In unit is unavailable.');
            }
            $owned = $pdo->prepare("SELECT id,state FROM asset_entry_drafts WHERE stock_id=? AND company_code=? AND category_id=?
                AND requester_id=? AND requester_super=? AND state IN ('draft','assignment_pending') ORDER BY id DESC LIMIT 1");
            $owned->execute([$stockId,$company,$category['id'],$_SESSION['emp_id'],is_super_admin() ? 1 : 0]);
            $existing = $owned->fetch(PDO::FETCH_ASSOC);
            if ($existing && $existing['state'] !== 'draft') throw new DomainException('This unit already has a draft waiting for assignment approval.');
            $draftId = (int)($existing['id'] ?? 0);
        }
        $positions = [];
        if ($draftId) {
            $draft = asset_draft_owned($pdo, $draftId, $company, (int)$category['id'], true);
            asset_draft_check_identity($draft, $input);
            $previous = asset_approval_open($draft['form_payload']);
            $positions = $previous['draft_positions'] ?? [];
            if ($fromStock) $input = $previous + $input;
            $positions[$key] = $position;
            $pdo->prepare('UPDATE asset_entry_drafts SET form_payload=? WHERE id=?')->execute([asset_draft_form_payload($input,$positions),$draftId]);
        } else {
            $insert = $pdo->prepare('INSERT INTO asset_entry_drafts (company_code,category_id,category_slug,category_name,entry_route,
                requester_id,requester_super,requester_name,brand_model,hardware_serial,stock_id,stock_tag,form_payload) VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?)');
            $insert->execute([$company,$category['id'],$category['slug'],$category['name'],$route,$_SESSION['emp_id'],is_super_admin() ? 1 : 0,
                asset_draft_read($_SESSION,'name') ?: (string)$_SESSION['emp_id'],$brand,$hardware,$stockId,$tag,asset_draft_form_payload($input,[$key=>$position])]);
            $draftId = (int)$pdo->lastInsertId();
            $draft = asset_draft_owned($pdo, $draftId, $company, (int)$category['id']);
        }
        $column = $pdo->prepare("INSERT INTO asset_draft_column_requests (draft_id,field_key,label,field_type,is_required,reason)
            VALUES (?,?,?,?,?,?)");
        $column->execute([$draftId,$key,$label,$type,($input['draft_required'] ?? '') === '1' ? 1 : 0,$reason]);
        $pdo->commit();
        return $draft;
    } catch (Throwable $error) {
        $pdo->rollBack();
        if ($error instanceof PDOException && (int)($error->errorInfo[1] ?? 0) === 1062) {
            throw new DomainException('This field already has a request for this draft.');
        }
        throw $error;
    }
}

function asset_draft_decide_column(PDO $pdo, int $id, string $decision): void
{
    if (!is_super_admin() || empty($_SESSION['emp_id'])) throw new DomainException('Super Admin access is required.');
    if ($id < 1 || !in_array($decision, ['approved','rejected'], true)) throw new DomainException('Select a valid decision.');
    if (!asset_draft_columns_installed($pdo)) throw new DomainException('The draft column migration has not been installed.');
    $pdo->beginTransaction();
    try {
        // Lock the draft before changing a request, as assignment submission does.
        $lookup = $pdo->prepare('SELECT draft_id FROM asset_draft_column_requests WHERE id=?');
        $lookup->execute([$id]);
        $query = $pdo->prepare('SELECT * FROM asset_entry_drafts WHERE id=? FOR UPDATE');
        $query->execute([(int)$lookup->fetchColumn()]);
        $draft = $query->fetch(PDO::FETCH_ASSOC);
        if (!$draft || $draft['state'] !== 'draft') throw new DomainException('This asset draft is no longer open.');
        $save = $pdo->prepare("UPDATE asset_draft_column_requests SET status=?,decided_by=?,decided_at=NOW() WHERE id=? AND status='pending'");
        $save->execute([$decision,$_SESSION['emp_id'],$id]);
        if ($save->rowCount() !== 1) throw new DomainException('This column request has already been reviewed.');
        $title = $decision === 'approved' ? 'Extra field added to your asset draft' : 'Asset draft field request rejected';
        if (!create_notification($pdo,'Asset Draft Column',$title,$draft['company_code'] . ' · ' . $draft['category_name'] . ' · Draft #' . $draft['id'],
            'DC-' . $id,'Asset Draft Columns',$id,null,asset_draft_entry_url($draft))) {
            throw new RuntimeException('Could not notify the requester.');
        }
        $pdo->commit();
    } catch (Throwable $error) {
        $pdo->rollBack();
        throw $error;
    }
}

function asset_draft_columns(PDO $pdo, int $draftId): array
{
    $query = $pdo->prepare('SELECT id,field_key,label,field_type,is_required,status,field_value FROM asset_draft_column_requests WHERE draft_id=? ORDER BY id');
    $query->execute([$draftId]);
    return $query->fetchAll(PDO::FETCH_ASSOC);
}

function asset_draft_lock_for_assignment(PDO $pdo, int $draftId, string $company, int $categoryId, array $post): void
{
    $draft = asset_draft_owned($pdo, $draftId, $company, $categoryId, true);
    asset_draft_check_identity($draft, $post);
    $input = $post['asset_draft_values'] ?? [];
    if (!is_array($input)) throw new DomainException('The draft field values are invalid.');
    $save = $pdo->prepare("UPDATE asset_draft_column_requests SET field_value=? WHERE id=? AND draft_id=? AND status='approved'");
    foreach (asset_draft_columns($pdo, $draftId) as $field) {
        if ($field['status'] === 'pending') throw new DomainException('Wait for Super Admin to review the pending field request before sending the assignment.');
        if ($field['status'] !== 'approved') continue;
        $value = asset_draft_read($input, (string)$field['id']);
        if (!empty($field['is_required']) && $value === '') throw new DomainException('Complete the approved field: ' . $field['label']);
        if (mb_strlen($value) > 2000 || ($value !== '' && $field['field_type'] === 'number' && !is_numeric($value))) {
            throw new DomainException('Enter a valid value for ' . $field['label'] . '.');
        }
        if ($value !== '' && $field['field_type'] === 'date') {
            $date = DateTimeImmutable::createFromFormat('!Y-m-d', $value);
            if (!$date || $date->format('Y-m-d') !== $value) throw new DomainException('Enter a valid date for ' . $field['label'] . '.');
        }
        $save->execute([$value === '' ? null : $value,$field['id'],$draftId]);
    }
    $positions = asset_approval_open($draft['form_payload'])['draft_positions'] ?? [];
    $pdo->prepare('UPDATE asset_entry_drafts SET form_payload=? WHERE id=?')->execute([asset_draft_form_payload($post,$positions),$draftId]);
}

function asset_draft_complete_assignment(PDO $pdo, int $approvalId, ?int $assetId): void
{
    if (!asset_draft_columns_installed($pdo)) return;
    if ($assetId !== null) {
        $sql = "UPDATE asset_entry_drafts SET state='assigned',asset_id=?,form_payload=NULL WHERE assignment_request_id=? AND state='assignment_pending'";
        $pdo->prepare($sql)->execute([$assetId,$approvalId]);
    } else {
        $sql = "UPDATE asset_entry_drafts SET state='draft',assignment_request_id=NULL WHERE assignment_request_id=? AND state='assignment_pending'";
        $pdo->prepare($sql)->execute([$approvalId]);
    }
}

function asset_draft_field_values(PDO $pdo, int $assetId): array
{
    if (!asset_draft_columns_installed($pdo)) return [];
    $query = $pdo->prepare("SELECT c.label,c.field_value FROM asset_entry_drafts d JOIN asset_draft_column_requests c ON c.draft_id=d.id
        WHERE d.asset_id=? AND d.state='assigned' AND c.status='approved' AND c.field_value IS NOT NULL ORDER BY c.id");
    $query->execute([$assetId]);
    return $query->fetchAll(PDO::FETCH_ASSOC);
}
