<?php

function ensure_asset_entry_column_visibility($pdo): void
{
    $pdo->exec("CREATE TABLE IF NOT EXISTS asset_entry_hidden_columns (
        category_slug VARCHAR(150) NOT NULL,
        company_code VARCHAR(50) NOT NULL,
        field_key VARCHAR(110) NOT NULL,
        PRIMARY KEY (category_slug, company_code, field_key)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
}

function asset_entry_hidden_columns($pdo, string $category, string $company): array
{
    $category = str_replace('-', '_', strtolower($category));
    try {
        $query = $pdo->prepare('SELECT field_key FROM asset_entry_hidden_columns WHERE category_slug = ? AND company_code = ?');
        $query->execute([$category, $company]);
        return array_fill_keys($query->fetchAll(PDO::FETCH_COLUMN), true);
    } catch (PDOException $error) {
        if (($error->errorInfo[0] ?? '') !== '42S02') {
            throw $error;
        }
        return [];
    }
}

function asset_entry_column_categories($pdo): array
{
    $rows = $pdo->query("SELECT slug, name FROM categories WHERE status = 'active' ORDER BY name")->fetchAll(PDO::FETCH_ASSOC);
    $categories = [];
    foreach ($rows as $row) {
        $table = get_table_for_category($pdo, $row['slug']);
        if (preg_match('/^[a-z][a-z0-9_]*$/D', $table) && !in_array($table, ['scrap', 'system_info', 'list'], true)) {
            $categories[$table] ??= $row;
        }
    }
    return $categories;
}

function asset_entry_column_targets($pdo, string $categoryScope, string $officeScope): array
{
    $categories = asset_entry_column_categories($pdo);
    $offices = get_factory_names();
    if (($categoryScope !== '*' && !isset($categories[$categoryScope]))
        || ($officeScope !== '*' && !isset($offices[$officeScope]))) {
        throw new InvalidArgumentException('Select a valid product category and office.');
    }
    return [
        $categoryScope === '*' ? $categories : [$categoryScope => $categories[$categoryScope]],
        $officeScope === '*' ? array_keys($offices) : [$officeScope],
    ];
}

function asset_entry_optional_columns($pdo, string $table, string $slug, string $office): array
{
    $fields = asset_entry_field_labels($slug);
    $protected = ['company_code', 'unique_code', 'unique_code_input', 'prd_serial_number', 'brand_model', 'purchase_date'];
    preg_match_all('/<(?:input|select|textarea)\b[^>]*>/i', asset_entry_form_source($slug), $matches);
    foreach ($matches[0] as $control) {
        if (preg_match('/\srequired(?:\s|=|\/?>)/i', $control) && preg_match('/\bname="([a-zA-Z][a-zA-Z0-9_]*)"/i', $control, $key)) {
            $protected[] = $key[1];
        }
    }
    $fields = array_diff_key($fields, array_fill_keys($protected, true));
    foreach (asset_system_info_category_fields($table) as $key => $label) {
        $fields['system_info_' . $key] = $label;
    }
    foreach (array_merge(asset_editable_extra_columns($pdo, $table, $office), asset_system_info_custom_columns($pdo, $table, $office)) as $column) {
        $prefix = $column['entry_section'] === 'system_info' ? 'system_info_' : '';
        $fields[$prefix . $column['column_name']] = $column['label'];
    }
    return $fields;
}

function asset_entry_assignment_fields(string $table): array
{
    return ['assigned_department' => 'department', 'assigned_section' => 'department']
        + array_fill_keys(['existing_user', 'existing_user_name', 'existing_user_id', 'existing_user_designation',
            'user_id', 'user_designation', 'user_dept', 'existing_section', 'existing_dept', 'existing_company'], 'employee');
}

function asset_entry_condition_exempt_fields(): array
{
    return ['assignment_type', 'assigned_department', 'assigned_section', 'existing_user', 'existing_user_name', 'existing_user_id',
        'existing_user_designation', 'existing_section', 'existing_dept', 'existing_company', 'user_designation',
        'user_dept', 'user_id', 'purchase_for', 'purchased_for_user', 'purchased_for_user_id',
        'purchased_for_user_designation', 'purchased_for_user_section', 'purchased_for_dept',
        'purchased_for_user_company', 'assign_date'];
}

function asset_entry_missing_fields($pdo, string $table, string $slug, string $office, array $input): array
{
    $hidden = asset_entry_hidden_columns($pdo, $table, $office);
    $fields = array_diff_key(asset_entry_field_labels($slug), $hidden);
    unset($fields['servicing_date']);
    // The custom-code input submits under the same name as the normal selector.
    unset($fields['unique_code_input']);
    if (($input['unique_code'] ?? '') === 'Other') {
        $input['unique_code'] = '';
    }
    $assignmentFields = asset_entry_assignment_fields($table);
    if ($assignmentFields) {
        $assignmentType = $input['assignment_type'] ?? 'employee';
        if (!in_array($assignmentType, ['employee', 'department'], true)) {
            $input['assignment_type'] = '';
            $assignmentType = 'employee';
        }
        foreach ($assignmentFields as $key => $type) {
            if ($type !== $assignmentType) {
                unset($fields[$key]);
            }
        }
        if ($assignmentType === 'department' && asset_condition_destination($input['present_condition'] ?? null) === null) {
            $fields['assigned_department'] = 'Assigned Department';
            foreach (['purchase_for', 'purchased_for_user', 'purchased_for_user_id', 'purchased_for_user_designation',
                'purchased_for_user_section', 'purchased_for_dept', 'purchased_for_user_company'] as $key) {
                unset($fields[$key]);
            }
        }
    }

    $systemInfo = [];
    foreach (asset_system_info_fields() as $key => $label) {
        $systemInfo['system_info_' . $key] = ['key' => $key, 'label' => $label];
    }
    foreach (get_custom_columns($pdo, $table, $office, true) as $column) {
        if (!$column['is_required']) {
            continue;
        }
        $key = $column['column_name'];
        if ($column['entry_section'] === 'system_info') {
            $systemInfo['system_info_' . $key] = ['key' => $key, 'label' => $column['label']];
        } elseif (!isset($hidden[$key])) {
            $fields[$key] = $column['label'];
        }
    }
    if (asset_condition_destination($input['present_condition'] ?? null) !== null) {
        $fields = array_diff_key($fields, array_fill_keys(asset_entry_condition_exempt_fields(), true));
    }
    // Approved field removals apply after assignment/condition rules too.
    $fields = array_diff_key($fields, $hidden);
    $hasValue = static fn($value): bool => is_scalar($value) && trim((string) $value) !== '';
    $missing = [];
    foreach ($fields as $key => $label) {
        if (!$hasValue($input[$key] ?? null)) {
            $missing[$key] = $label;
        }
    }
    if (asset_system_info_enabled($input)) {
        $postedSystemInfo = is_array($input['system_info'] ?? null) ? $input['system_info'] : [];
        foreach (array_diff_key($systemInfo, $hidden) as $key => $field) {
            if (!$hasValue($postedSystemInfo[$field['key']] ?? null)) {
                $missing[$key] = $field['label'];
            }
        }
    }
    return $missing;
}

function validate_asset_entry_post($pdo, string $table, string $category, string $company): void
{
    $route = basename($_SERVER['SCRIPT_FILENAME']);
    $slug = pathinfo($route, PATHINFO_FILENAME);
    $actualTable = $slug === 'category_template' || ($slug === 'laptop' && $table === 'rf_laptop') ? $table : $slug;
    $office = is_super_admin() && is_string($_POST['company_code'] ?? null) ? trim($_POST['company_code']) : $company;
    $draftId = 0;
    try {
        $draftId = asset_draft_id($_POST, 'asset_draft_id');
        if (($draftId || ($_POST['asset_draft_action'] ?? '') === 'request_column') && !inventory_can_module($pdo, 'asset_drafts')) {
            throw new DomainException('Asset Drafts is unavailable for this account.');
        }
        if (($_POST['asset_draft_action'] ?? '') === 'request_column') {
            $token = $_SESSION['asset_approval_csrf'] ?? '';
            if ($token === '' || !hash_equals($token, asset_draft_read($_POST, 'asset_approval_csrf'))) {
                http_response_code(403);
                exit('Refresh Add Asset and try again.');
            }
            $draft = asset_draft_request_column($pdo, $office, asset_draft_category($pdo,$category,$actualTable), $route, $_POST);
            $_SESSION['message'] = 'Extra field requested for Draft #' . (int)$draft['id'] . '.';
            $_SESSION['alert_type'] = 'success';
            header('Location: ' . asset_draft_entry_url($draft), true, 303);
            exit;
        }
        if ($draftId && !asset_approval_assignee($_POST)) throw new DomainException('Send this draft through employee or department assignment approval.');
    } catch (Throwable $error) {
        if (!$error instanceof DomainException) error_log('Asset draft request failed: ' . get_class($error) . ' (' . $error->getCode() . ')');
        $_SESSION['message'] = htmlspecialchars($error instanceof DomainException ? $error->getMessage() : 'Could not save the draft request.', ENT_QUOTES, 'UTF-8');
        $_SESSION['alert_type'] = 'warning';
        $query = http_build_query(array_filter(['action'=>'entry','company'=>$office,'category'=>$category,'draft'=>$draftId]));
        header("Location: $route?$query", true, 303);
        exit;
    }
    $missing = asset_entry_missing_fields($pdo, $actualTable, $slug, $office, $_POST);
    if (asset_condition_destination($_POST['present_condition'] ?? null) === null
        && (isset($_POST['assignment_type']) || !empty($_POST['stock_in_id']) || !empty($_POST['stock_in_ref_serial']))
        && !asset_approval_assignee($_POST)) {
        $missing['assignment_target'] = 'Employee or Department';
    }
    if (!$missing) {
        if (($_POST['assignment_type'] ?? '') === 'department') {
            $_POST += array_fill_keys(asset_entry_condition_exempt_fields(), '');
        }
        return;
    }
    $_SESSION['alert_type'] = 'warning';
    $_SESSION['message'] = htmlspecialchars('Complete the required fields before saving: ' . implode(', ', $missing), ENT_QUOTES, 'UTF-8');
    $query = http_build_query(array_filter(['action' => 'entry', 'company' => $office, 'category' => $category, 'draft' => $draftId]));
    header("Location: $route?$query", true, 303);
    exit;
}

function asset_entry_scope_fields($pdo, array $categories, array $offices, bool $restoring): array
{
    $fields = [];
    foreach ($categories as $table => $category) {
        foreach ($offices as $office) {
            $available = asset_entry_optional_columns($pdo, $table, $category['slug'], $office);
            $hidden = asset_entry_hidden_columns($pdo, $table, $office);
            $available = $restoring ? array_intersect_key($available, $hidden) : array_diff_key($available, $hidden);
            $fields += $available;
        }
    }
    natcasesort($fields);
    return $fields;
}

function asset_entry_change_column_scope($pdo, array $categories, array $offices, string $operation, array $input): int
{
    $add = $operation === 'add_column';
    $restore = $operation === 'restore_column';
    $read = static fn(string $key): string => is_string($input[$key] ?? null) ? trim($input[$key]) : '';
    $label = $read('cc_label');
    $type = $read('cc_type');
    $section = $read('cc_section');
    $position = $read('cc_after');
    $requirement = array_key_exists('cc_required', $input) ? $read('cc_required') : '1';
    $key = $add ? custom_column_key($label) : $read('cc_column');
    if (!preg_match('/^[a-z][a-z0-9_]{0,109}$/D', $key)
        || ($add && (!preg_match('/^.{1,150}$/uD', $label) || strlen($key) > 100
            || !in_array($type, ['text', 'number', 'date'], true)
            || !in_array($requirement, ['0', '1'], true)))) {
        throw new InvalidArgumentException('Select a valid column or enter a valid column name and data type.');
    }

    ensure_custom_columns_table($pdo);
    ensure_asset_entry_column_visibility($pdo);
    $pdo->beginTransaction();
    try {
        $hide = $pdo->prepare('INSERT INTO asset_entry_hidden_columns (category_slug, company_code, field_key)
            VALUES (?, ?, ?) ON DUPLICATE KEY UPDATE field_key = VALUES(field_key)');
        $show = $pdo->prepare('DELETE FROM asset_entry_hidden_columns WHERE category_slug = ? AND company_code = ? AND field_key = ?');
        $changed = 0;
        foreach ($categories as $table => $category) {
            foreach ($offices as $office) {
                if ($add) {
                    $existing = array_column(get_custom_columns($pdo, $table, $office, true), null, 'column_name')[$key] ?? null;
                    if ($existing && ($existing['data_type'] !== $type
                        || ($existing['entry_section'] === 'system_info') !== ($section === 'system_info'))) {
                        throw new InvalidArgumentException("This name already uses another type or storage section in {$category['name']} / $office.");
                    }
                    if (!$existing || (isset($input['cc_required']) && $existing['is_required'] !== ($requirement === '1'))) {
                        [$saved, $message] = add_custom_column(
                            $pdo, $table, $label, $type, $office,
                            $existing['position_after'] ?? $position, $existing['entry_section'] ?? $section,
                            false, $requirement === '1'
                        );
                        if (!$saved) {
                            throw new InvalidArgumentException($message);
                        }
                    }
                    $show->execute([$table, $office, ($section === 'system_info' ? 'system_info_' : '') . $key]);
                    $changed++;
                } elseif (isset(asset_entry_optional_columns($pdo, $table, $category['slug'], $office)[$key])) {
                    ($restore ? $show : $hide)->execute([$table, $office, $key]);
                    $changed++;
                }
            }
        }
        if (!$changed) {
            throw new InvalidArgumentException('This column is unavailable or required in the selected scope.');
        }
        $pdo->commit();
        return $changed;
    } catch (Throwable $error) {
        $pdo->rollBack();
        throw $error;
    }
}

function handle_custom_column_post_action($pdo, string $category, string $company, string $action): void
{
    if ($_SERVER['REQUEST_METHOD'] !== 'POST' || !isset($_POST['cc_action'])) {
        return;
    }
    $operation = $_POST['cc_action'];
    $token = $_SESSION['asset_entry_columns_csrf'] ?? '';
    if ($action !== 'entry' || !is_super_admin() || $token === '' || !is_string($_POST['cc_csrf'] ?? null)
        || !hash_equals($token, $_POST['cc_csrf'])) {
        http_response_code(403);
        exit('Access denied or session expired. Refresh and try again.');
    }
    if (!in_array($operation, ['add_column', 'drop_column', 'restore_column', 'column_options'], true)) {
        http_response_code(400);
        exit('Invalid column operation.');
    }
    try {
        $product = is_string($_POST['cc_category_scope'] ?? null) ? $_POST['cc_category_scope'] : '';
        $office = is_string($_POST['cc_office_scope'] ?? null) ? $_POST['cc_office_scope'] : '';
        [$categories, $offices] = asset_entry_column_targets($pdo, $product, $office);
        if ($operation === 'column_options') {
            $fields = asset_entry_scope_fields($pdo, $categories, $offices, ($_POST['cc_mode'] ?? '') === 'restore_column');
            header('Content-Type: application/json');
            echo json_encode($fields, JSON_INVALID_UTF8_SUBSTITUTE);
            exit;
        }
        $count = asset_entry_change_column_scope($pdo, $categories, $offices, $operation, $_POST);
        $result = ['add_column' => 'added', 'drop_column' => 'removed from Add Asset', 'restore_column' => 'restored'][$operation];
        $_SESSION['message'] = "Column $result for $count product/office combination(s).";
        $_SESSION['alert_type'] = 'success';
    } catch (Throwable $error) {
        if (!($error instanceof InvalidArgumentException)) {
            error_log($error->getMessage());
        }
        $message = $error instanceof InvalidArgumentException ? $error->getMessage() : 'The column change could not be saved.';
        if ($operation === 'column_options') {
            http_response_code(422);
            header('Content-Type: application/json');
            echo json_encode(['error' => $message], JSON_INVALID_UTF8_SUBSTITUTE);
            exit;
        }
        $_SESSION['message'] = $message;
        $_SESSION['alert_type'] = 'danger';
    }
    $route = basename($_SERVER['SCRIPT_FILENAME']);
    $query = http_build_query(['action' => 'entry', 'company' => $company, 'category' => $category]);
    header("Location: $route?$query", true, 303);
    exit;
}
