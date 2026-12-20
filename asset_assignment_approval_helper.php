<?php

require_once __DIR__ . '/bulk_employee_verification.php';
require_once __DIR__ . '/notification_helper.php';

function asset_approval_installed(PDO $pdo): bool
{
    return (bool)$pdo->query("SELECT 1 FROM information_schema.tables WHERE table_schema = DATABASE()
        AND table_name = 'asset_assignment_approvals' LIMIT 1")->fetchColumn();
}

function asset_approval_pending_count(PDO $pdo): int
{
    return asset_approval_installed($pdo)
        ? (int)$pdo->query("SELECT COUNT(*) FROM asset_assignment_approvals WHERE status='pending'")->fetchColumn() : 0;
}

function asset_approval_payload_key(): string
{
    $secret = ASSET_APPROVAL_PAYLOAD_KEY ?: ADMIN_SECRET_KEY;
    if (strlen($secret) < 32) throw new DomainException('Ask your administrator to configure the asset approval encryption key.');
    return hash_hkdf('sha256', $secret, 32, 'Purbani inventory asset approval v1');
}

function asset_approval_seal(string $payload): string
{
    $nonce = random_bytes(12);
    $ciphertext = openssl_encrypt($payload, 'aes-256-gcm', asset_approval_payload_key(), OPENSSL_RAW_DATA, $nonce, $tag);
    if ($ciphertext === false) throw new RuntimeException('Could not protect the approval request.');
    return json_encode([base64_encode($nonce), base64_encode($tag), base64_encode($ciphertext)], JSON_THROW_ON_ERROR);
}

function asset_approval_open(string $payload): array
{
    [$nonce, $tag, $ciphertext] = array_map('base64_decode', json_decode($payload, true, 512, JSON_THROW_ON_ERROR));
    if (strlen($nonce) !== 12 || strlen($tag) !== 16) throw new RuntimeException('Invalid approval request payload.');
    $decoded = openssl_decrypt($ciphertext, 'aes-256-gcm', asset_approval_payload_key(), OPENSSL_RAW_DATA, $nonce, $tag);
    if ($decoded === false) throw new DomainException('The approval request could not be read. Check the configured encryption key.');
    return json_decode($decoded, true, 512, JSON_THROW_ON_ERROR);
}

function asset_approval_value(array $values, string ...$keys): string
{
    foreach ($keys as $key) {
        if (is_scalar($values[$key] ?? null) && !bulk_employee_is_blank($values[$key])) return trim((string)$values[$key]);
    }
    return '';
}

function asset_approval_assignee(array $post): array
{
    if (asset_condition_destination($post['present_condition'] ?? null) !== null) return [];
    $department = asset_approval_value($post, 'assigned_department', 'existing_dept', 'user_dept');
    $section = asset_approval_value($post, 'existing_section', 'assigned_section');
    if (($post['assignment_type'] ?? '') === 'department' || asset_approval_value($post, 'assigned_department') !== '') {
        return ['type' => 'department', 'name' => $department, 'id' => '', 'department' => $department, 'section' => $section];
    }
    $id = asset_approval_value($post, 'existing_user_id', 'user_id');
    $name = asset_approval_value($post, 'existing_user', 'existing_user_name');
    if ($id === '' && $name === '' && $department !== '') {
        return ['type' => 'department', 'name' => $department, 'id' => '', 'department' => $department, 'section' => $section];
    }
    if ($id === '' && $name === '') {
        $id = asset_approval_value($post, 'purchased_for_user_id');
        $name = asset_approval_value($post, 'purchased_for_user', 'purchase_for');
    }
    return $id === '' && $name === '' ? [] : ['type' => $id === '' ? 'name' : 'employee', 'name' => $name,
        'id' => $id, 'department' => $department, 'section' => $section];
}

function asset_approval_resolve_target(PDO $pdo, string $company, array $target): array
{
    $directory = new BulkEmployeeDirectory($pdo, $company);
    $localNameMatches = $target['type'] === 'name' ? $directory->named($target['name'], true) : [];
    if ($target['type'] === 'department' || ($target['type'] === 'name' && !$localNameMatches && $directory->department($target['name']) !== null)) {
        $department = $directory->department($target['name']);
        $section = $target['section'] === '' || $department === null ? '' : $directory->section($department, $target['section']);
        if ($department === null || $section === null) throw new DomainException('The department or section is unavailable for this company.');
        return ['allocation_scope' => 'department', 'assignment_type' => 'department', 'assigned_department' => $department,
            'allocation_department' => $department, 'allocation_section' => $section, 'existing_user' => $department,
            'existing_user_name' => $department, 'existing_user_id' => '', 'user_id' => '', 'existing_dept' => $department,
            'user_dept' => $department, 'existing_section' => $section, 'existing_user_designation' => '', 'user_designation' => '',
            'existing_user_email' => '', 'existing_user_joining_date' => '', 'existing_company' => $company];
    }
    $employee = $target['id'] !== '' ? $directory->find($target['id']) : (count($localNameMatches) === 1 ? $localNameMatches[0] : null);
    if (!$employee || !$directory->belongsToOffice($employee) || ($target['name'] !== ''
        && bulk_employee_normalize($employee['name']) !== bulk_employee_normalize($target['name']))) {
        throw new DomainException('The employee name or ID does not match one employee in this company.');
    }
    $name = $employee['name'];
    return ['allocation_scope' => 'employee', 'assignment_type' => 'employee', 'assigned_department' => '',
        'allocation_department' => '', 'allocation_section' => '', 'existing_user' => $name, 'existing_user_name' => $name,
        'existing_user_id' => $employee['emp_id'], 'user_id' => $employee['emp_id'], 'existing_dept' => $employee['department'],
        'user_dept' => $employee['department'], 'existing_section' => $employee['section'], 'existing_company' => $company,
        'existing_user_designation' => $employee['designation'], 'user_designation' => $employee['designation']];
}

function asset_approval_submit(PDO $pdo, CentralizedPDOStatementWrapper $statement, string $company, ?array $params, array $post): int
{
    require_once __DIR__ . '/asset_draft_columns_helper.php';
    if (!asset_approval_installed($pdo)) throw new DomainException('Asset approvals are unavailable. Ask your administrator to install the approval migration.');
    [$categoryId, $fields] = $statement->assetEntryFields($params);
    $target = asset_approval_assignee($post);
    if (!$target || !isset(get_factory_names()[$company]) || !check_company_access($company)
        || ($fields['company_code'] ?? '') !== $company || empty($_SESSION['emp_id'])) {
        throw new DomainException('Check the assignment and select an accessible company.');
    }
    // Catch mistyped or out-of-office recipients before asking for approval.
    $holder = asset_approval_resolve_target($pdo, $company, $target);
    $target['name'] = $holder['existing_user'];
    $target['id'] = (string)$holder['existing_user_id'];
    $target['type'] = $holder['allocation_scope'];
    $target['section'] = $holder['existing_section'] ?? '';
    $select = $pdo->prepare("SELECT name, slug FROM categories WHERE id=? AND status='active'");
    $select->execute([$categoryId]);
    $category = $select->fetch(PDO::FETCH_ASSOC);
    if (!$category) throw new DomainException('The product category is unavailable.');

    $hardware = asset_approval_value($fields, 'prd_serial_number');
    $postedStockId = asset_approval_value($post, 'stock_in_id');
    if ($postedStockId !== '' && !ctype_digit($postedStockId)) throw new DomainException('Select a valid Stock In unit.');
    $stockId = (int)$postedStockId;
    $reference = asset_approval_value($post, 'stock_in_ref_serial');
    $context = ['stock_in_id' => $stockId, 'stock_in_ref_serial' => $reference];
    if ($stockId && is_array($post['stock_asset_column_values'] ?? null)) {
        $context['stock_asset_column_values'] = array_filter($post['stock_asset_column_values'], 'is_string');
    }
    if (in_array($post['system_info_enabled'] ?? null, ['0', '1'], true)) $context['system_info_enabled'] = $post['system_info_enabled'];
    if (asset_system_info_enabled($post) && is_array($post['system_info'] ?? null)) {
        $info = collect_asset_system_info($pdo, $category['slug'], $company, $post['system_info']);
        $keys = array_keys($info + ($info['custom'] ?? []));
        $context['system_info'] = array_intersect_key($post['system_info'], array_flip($keys));
    }
    unset($fields['serial_no'], $fields['purbani_serial_number'], $fields['emp_id'], $fields['date_and_time']);
    $payload = json_encode(['fields' => $fields, 'target' => $target, 'context' => $context], JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE);
    if (strlen($payload) > 1024 * 1024) throw new DomainException('The assignment request is too large.');
    $identity = $stockId ? 'stock:' . $stockId : ($reference !== '' ? 'tag:' . $reference : ($hardware !== '' ? 'serial:' . $hardware : json_encode([$fields, $target], JSON_THROW_ON_ERROR)));
    $hash = hash('sha256', $company . ':' . $categoryId . ':' . mb_strtolower($identity));
    $employeeId = (string)$_SESSION['emp_id'];
    $requester = asset_approval_value($_SESSION, 'name') ?: $employeeId;
    $draftId = asset_draft_id($post, 'asset_draft_id');
    $pdo->beginTransaction();
    try {
        if ($draftId) asset_draft_lock_for_assignment($pdo, $draftId, $company, $categoryId, $post);
        $insert = $pdo->prepare('INSERT INTO asset_assignment_approvals
            (company_code, category_id, category_name, item_name, brand_model, hardware_serial, stock_reference,
            assignee, requested_by, requester_name, pending_key, payload) VALUES (?,?,?,?,?,?,?,?,?,?,?,?)');
        $insert->execute([$company, $categoryId, $category['name'], $fields['item_name'] ?? $category['name'],
            $fields['brand_model'] ?? '', $hardware, $reference,
            $target['name'] . ($target['id'] !== '' ? ' (' . $target['id'] . ')' : ($target['section'] !== '' ? ' / ' . $target['section'] : '')),
            $employeeId, $requester, $hash, asset_approval_seal($payload)]);
        $id = (int)$pdo->lastInsertId();
        if ($draftId) {
            $pdo->prepare("UPDATE asset_entry_drafts SET state='assignment_pending', assignment_request_id=? WHERE id=?")
                ->execute([$id,$draftId]);
        }
        if (!create_notification($pdo, 'Asset Approval', 'Asset assignment needs approval',
            $company . ' · ' . $category['name'], 'AA-' . $id, 'Asset Approvals', $id, $requester,
            'asset_assignment_approvals.php?request=' . $id)) {
            throw new RuntimeException('Could not notify Super Admin.');
        }
        $pdo->commit();
        return $id;
    } catch (Throwable $error) {
        $pdo->rollBack();
        if ($error instanceof PDOException && (int)($error->errorInfo[1] ?? 0) === 1062) {
            throw new DomainException('An approval request for this asset is already pending.');
        }
        throw $error;
    }
}

function asset_approval_decide(PDO $pdo, int $id, string $decision, string $note): void
{
    require_once __DIR__ . '/asset_draft_columns_helper.php';
    if (!is_super_admin() || empty($_SESSION['emp_id'])) throw new DomainException('Super Admin access is required.');
    if ($id < 1 || !in_array($decision, ['approved', 'rejected'], true) || mb_strlen($note) > 500) {
        throw new DomainException('Select a valid approval decision.');
    }
    $pdo->beginTransaction();
    try {
        $select = $pdo->prepare('SELECT * FROM asset_assignment_approvals WHERE id=? FOR UPDATE');
        $select->execute([$id]);
        $request = $select->fetch(PDO::FETCH_ASSOC);
        if (!$request || $request['status'] !== 'pending') throw new DomainException('This request is no longer pending.');
        $assetId = $decision === 'approved' ? asset_approval_register($pdo, $request) : null;
        asset_draft_complete_assignment($pdo, $id, $assetId);
        $save = $pdo->prepare('UPDATE asset_assignment_approvals SET status=?, decided_by=?, decided_at=NOW(),
            decision_note=?, asset_id=?, pending_key=NULL, payload=NULL WHERE id=?');
        $save->execute([$decision, $_SESSION['emp_id'], $note, $assetId, $id]);
        $pdo->prepare("UPDATE notifications SET is_read=1 WHERE module='Asset Approvals' AND related_id=?")->execute([$id]);
        $pdo->commit();
    } catch (Throwable $error) {
        $pdo->rollBack();
        throw $error;
    }
}

function asset_approval_register(PDO $pdo, array $request): int
{
    $company = $request['company_code'];
    $lock = $pdo->prepare('SELECT company_code FROM companies WHERE company_code=? FOR UPDATE');
    $lock->execute([$company]);
    if (!$lock->fetchColumn()) throw new DomainException('The company is no longer available.');
    $select = $pdo->prepare("SELECT slug FROM categories WHERE id=? AND status='active' FOR UPDATE");
    $select->execute([$request['category_id']]);
    $category = $select->fetchColumn();
    if (!$category) throw new DomainException('The product category is no longer available.');
    $table = get_table_for_category($pdo, $category);
    $draft = asset_approval_open($request['payload']);
    $holder = asset_approval_resolve_target($pdo, $company, $draft['target']);
    $context = $draft['context'];
    $fields = array_replace($draft['fields'], $holder);
    $hardware = $request['hardware_serial'];
    $reference = $request['stock_reference'];
    $stockId = (int)($context['stock_in_id'] ?? 0);
    if ($stockId) {
        $stock = $pdo->prepare("SELECT * FROM stock_in WHERE id=? AND (company_code=? OR consignee_company=?) AND quantity>0
            AND present_status IN ('In Stock','Available') FOR UPDATE");
        $stock->execute([$stockId, $company, $company]);
        $source = $stock->fetch(PDO::FETCH_ASSOC);
        if (!$source || ($reference !== '' && $reference !== $source['purbani_serial_number'])
            || ($hardware !== '' && !bulk_employee_is_blank($source['prd_serial_number']) && $hardware !== $source['prd_serial_number'])) {
            throw new DomainException('The selected Stock In unit is unavailable or its serial no longer matches.');
        }
        $context['stock_in_product_id'] = $source['product_id'];
        $reference = $context['stock_in_ref_serial'] = $source['purbani_serial_number'] ?? '';
    }

    $match = $pdo->prepare("SELECT id, category_id, present_condition, purbani_serial_number, prd_serial_number FROM assets
        WHERE company_code=? AND delete_flag=0 AND scrap_flag=0 AND transfer_flag=0
        AND ((?<>'' AND purbani_serial_number=?) OR (?<>'' AND category_id=? AND prd_serial_number=?)) LIMIT 2 FOR UPDATE");
    $match->execute([$company, $reference, $reference, $hardware, $request['category_id'], $hardware]);
    $existing = $match->fetchAll(PDO::FETCH_ASSOC);
    $asset = $existing[0] ?? null;
    if (count($existing) > 1 || ($asset && ((int)$asset['category_id'] !== (int)$request['category_id']
        || strcasecmp(trim($asset['present_condition'] ?? ''), 'In Stock') !== 0
        || ($reference !== '' && $reference !== $asset['purbani_serial_number'])))) {
        throw new DomainException('An asset with this tag or serial is already registered.');
    }
    if ($reference !== '' && !$stockId && !$asset) throw new DomainException('The stock reference could not be verified.');

    $serial = get_next_category_serial_no($pdo, $category, $company);
    $code = $fields['unique_code'] ?? '';
    if (!preg_match('/^[a-z0-9_]+$/iD', $table) || !preg_match('/^[a-z0-9_-]{1,25}$/iD', $code)) {
        throw new DomainException('The asset category or tag prefix is invalid.');
    }
    $tag = $asset['purbani_serial_number'] ?? ($reference ?: "$company-$code-$serial");
    if (!$asset && $reference !== '' && preg_match('/-(\d+)$/D', $reference, $suffix)) $serial = (int)$suffix[1];
    $fields['purbani_serial_number'] = $tag;
    $fields['serial_no'] = $serial;
    $fields['emp_id'] = $request['requested_by'];
    $fields['date_and_time'] = date('Y-m-d H:i:s');
    if (in_array(strtolower(trim($fields['present_condition'] ?? '')), ['', 'in stock', 'available'], true)) $fields['present_condition'] = 'Assigned';
    foreach (array_keys($fields) as $column) {
        if (!preg_match('/^[a-z0-9_]+$/iD', $column)) throw new DomainException('The request contains an invalid asset field.');
    }
    $statement = $pdo->prepare("INSERT INTO `$table` (`" . implode('`, `', array_keys($fields)) . '`) VALUES ('
        . implode(', ', array_fill(0, count($fields), '?')) . ')');
    if (!$statement instanceof CentralizedPDOStatementWrapper) throw new DomainException('The product category is unavailable.');
    $statement->restrictAssetEntryReuse($asset ? (int)$asset['id'] : null);

    $originalPost = $_POST;
    $_POST = $context + $holder + ['purbani_serial_number' => $tag, 'prd_serial_number' => $hardware,
        'brand_model' => $fields['brand_model'] ?? '', 'present_condition' => $fields['present_condition'] ?? ''];
    try {
        if (!save_asset_entry($pdo, $statement, $category, $company, array_values($fields), true)
            || !$statement->savedAssetId() || !handle_asset_assignment_stock_out($pdo, $category, $company, $_POST, true)) {
            throw new DomainException('The asset or its stock movement could not be saved. The request is still pending.');
        }
        $assetId = $statement->savedAssetId();
        if ($stockId) {
            require_once __DIR__ . '/asset_serial_columns_helper.php';
            asset_serial_stock_link($pdo, $stockId, $assetId, $context['stock_asset_column_values'] ?? []);
        }
        return $assetId;
    } finally {
        $_POST = $originalPost;
    }
}
