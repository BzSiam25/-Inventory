<?php

require_once __DIR__ . '/employee_lookup_helper.php';
require_once __DIR__ . '/asset_view_fields_helper.php';
require_once __DIR__ . '/asset_assignment_approval_helper.php';
require_once __DIR__ . '/asset_draft_columns_helper.php';

function asset_system_info_fields(): array {
    return [
        'ip_address' => 'IP Address',
        'mac_address' => 'MAC Address (LAN & Wi-Fi)',
        'pc_name' => 'PC Name',
        'login_credentials' => 'Login User/Pass',
        'vnc_password' => 'VNC Pass',
        'root_admin_password' => 'Root/Administrator',
        'os_version' => 'OS Version',
    ];
}

function asset_system_info_category_fields(string $category): array {
    return array_replace(asset_system_info_fields(), asset_ledger_system_fields($category));
}

function asset_system_info_custom_columns(PDO $pdo, string $category, string $company): array {
    return array_filter(
        get_custom_columns($pdo, $category, $company, true),
        fn(array $column): bool => ($column['entry_section'] ?? '') === 'system_info'
    );
}

function asset_system_info_entry_defaults(PDO $pdo, string $category, string $company): array {
    $local = __DIR__ . '/config/asset_system_info.local.php';
    $config = is_file($local) ? require $local : [];
    $table = get_table_for_category($pdo, $category);
    $device = strtolower($table === 'desktop_pc' ? 'pc' : (string) get_shortname_for_category($pdo, $category));
    $office = strtolower($company);
    $device = ctype_alnum($device) ? $device : '';
    $login = getenv('INVENTORY_SYSTEM_LOGIN_DEFAULT');
    $vnc = getenv('INVENTORY_SYSTEM_VNC_DEFAULT');
    return [
        'login_credentials' => $login !== false ? $login : ($config['login_credentials'] ?? ''),
        'vnc_password' => $vnc !== false ? $vnc : ($config['vnc_password'] ?? ''),
        'root_admin_password' => $device !== '' && ctype_alnum($office) ? "pg{$office}{$device}admin" : '',
        'device_code' => $device,
    ];
}

function render_asset_system_info_fields(PDO $pdo, string $category, string $company): void {
    $defaults = asset_system_info_entry_defaults($pdo, $category, $company);
    $fields = [];
    foreach (asset_system_info_category_fields($category) as $key => $label) {
        $fields[$key] = [
            'label' => $label,
            'type' => asset_system_info_cell_is_secret($key, $label) ? 'password' : 'text',
            'after' => '',
            'required' => isset(asset_system_info_fields()[$key]),
        ];
    }
    foreach (asset_system_info_custom_columns($pdo, $category, $company) as $column) {
        $fields[$column['column_name']] = [
            'label' => $column['label'],
            'type' => $column['data_type'],
            'after' => $column['position_after'],
            'required' => $column['is_required'],
        ];
    }
    foreach ($fields as $key => $field) {
        $id = 'system_info_' . $key;
        $type = $field['type'];
        ?>
        <div class="form-floating">
          <input class="form-control" type="<?= htmlspecialchars($type) ?>" id="<?= htmlspecialchars($id) ?>"
                 name="system_info[<?= htmlspecialchars($key) ?>]" data-entry-section="system_info"
                 data-cc-after="<?= htmlspecialchars($field['after']) ?>"
                 data-entry-required="<?= (int) $field['required'] ?>"
                 <?php if (isset($defaults[$key])): ?>value="<?= htmlspecialchars($defaults[$key]) ?>"<?php endif; ?>
                 <?php if ($key === 'root_admin_password'): ?>data-device-code="<?= htmlspecialchars($defaults['device_code']) ?>"<?php endif; ?>
                 <?= $type === 'password' ? 'autocomplete="new-password"' : 'autocomplete="off"' ?>
                 <?= $type === 'number' ? 'step="any"' : ($type === 'date' ? '' : 'maxlength="1000"') ?>>
          <label for="<?= htmlspecialchars($id) ?>"><?= htmlspecialchars($field['label']) ?></label>
        </div>
        <?php
    }
}

function collect_asset_system_info(PDO $pdo, string $category, string $company, array $posted): array {
    $details = [];
    $hidden = asset_entry_hidden_columns($pdo, $category, $company);
    foreach (asset_system_info_category_fields($category) as $key => $label) {
        $value = $posted[$key] ?? '';
        if (!isset($hidden['system_info_' . $key]) && is_string($value) && trim($value) !== '') {
            $details[$key] = asset_system_info_cell_is_secret($key, $label) ? $value : trim($value);
        }
    }
    foreach (asset_system_info_custom_columns($pdo, $category, $company) as $column) {
        $key = $column['column_name'];
        $value = $posted[$key] ?? '';
        if (!isset($hidden['system_info_' . $key]) && is_string($value) && trim($value) !== '') {
            $details['custom'][$key] = ['label' => $column['label'], 'value' => trim($value)];
        }
    }
    return $details;
}

function asset_system_info_enabled(array $input): bool {
    return ($input['system_info_enabled'] ?? '1') !== '0';
}

function save_asset_entry(PDO $pdo, $statement, string $category, string $company, ?array $params = null, bool $approved = false): bool {
    if (!$approved && ($_SERVER['REQUEST_METHOD'] ?? '') === 'POST' && asset_approval_assignee($_POST)) {
        try {
            $token = $_POST['asset_approval_csrf'] ?? null;
            if (!is_string($token) || empty($_SESSION['asset_approval_csrf']) || !hash_equals($_SESSION['asset_approval_csrf'], $token)) {
                throw new DomainException('Refresh the Add Asset form and submit it again.');
            }
            $id = asset_approval_submit($pdo, $statement, $company, $params, $_POST);
            $_SESSION['message'] = "Request AA-$id was sent to Super Admin for approval.";
            $_SESSION['alert_type'] = 'success';
        } catch (Throwable $error) {
            if (!$error instanceof DomainException) error_log('Asset approval request failed: ' . get_class($error) . ' (' . $error->getCode() . ')');
            $_SESSION['message'] = htmlspecialchars($error instanceof DomainException ? $error->getMessage() : 'Could not send the approval request. Please try again.', ENT_QUOTES, 'UTF-8');
            $_SESSION['alert_type'] = 'danger';
        }
        $route = basename($_SERVER['SCRIPT_FILENAME']);
        $draftId = $_SESSION['alert_type'] === 'danger' ? asset_draft_read($_POST, 'asset_draft_id') : '';
        $query = http_build_query(array_filter(['action' => 'entry', 'company' => $company, 'category' => $category, 'draft' => $draftId]));
        header("Location: $route?$query", true, 303);
        exit;
    }
    $enabled = asset_system_info_enabled($_POST);
    $posted = $_POST['system_info'] ?? null;
    $details = $enabled && is_array($posted) && $posted ? collect_asset_system_info($pdo, $category, $company, $posted) : [];
    if (in_array($_POST['system_info_enabled'] ?? null, ['0', '1'], true)) $details['applicable'] = $enabled;
    if (!$details) {
        return $statement->execute($params);
    }

    $startedTransaction = false;
    $savepoint = false;
    try {
        if ($pdo->inTransaction()) {
            $pdo->exec('SAVEPOINT add_asset_system_info');
            $savepoint = true;
        } else {
            $pdo->beginTransaction();
            $startedTransaction = true;
        }
        if (!$statement->execute($params)) {
            throw new RuntimeException('Asset insert failed.');
        }
        $assetId = $statement->savedAssetId();
        $owner = $pdo->prepare('SELECT company_code FROM assets WHERE id = ?');
        $owner->execute([$assetId]);
        $assetCompany = $owner->fetchColumn();
        if ($assetCompany === false || employee_company_code($assetCompany) !== employee_company_code($company)) {
            throw new RuntimeException('The saved asset belongs to another company.');
        }

        if ($enabled && is_string($_POST['stock_in_ref_serial'] ?? null) && trim($_POST['stock_in_ref_serial']) !== '') {
            $read = $pdo->prepare('SELECT system_info_details FROM assets WHERE id = ? FOR UPDATE');
            $read->execute([$assetId]);
            $stored = json_decode((string) $read->fetchColumn(), true) ?: [];
            $defaults = asset_system_info_entry_defaults($pdo, $category, $company);
            foreach (['login_credentials', 'vnc_password', 'root_admin_password'] as $key) {
                if (isset($stored[$key], $details[$key]) && $details[$key] === $defaults[$key]) {
                    unset($details[$key]);
                }
            }
        }

        $json = json_encode((object) $details, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE);
        $save = $pdo->prepare("UPDATE assets SET system_info_details = JSON_MERGE_PATCH(COALESCE(system_info_details, '{}'), ?),
            updated_at = updated_at WHERE id = ?");
        $save->execute([$json, $assetId]);
        if ($startedTransaction) {
            $pdo->commit();
        } else {
            $pdo->exec('RELEASE SAVEPOINT add_asset_system_info');
        }
        return true;
    } catch (Throwable $error) {
        if ($startedTransaction && $pdo->inTransaction()) {
            $pdo->rollBack();
        } elseif ($savepoint && $pdo->inTransaction()) {
            $pdo->exec('ROLLBACK TO SAVEPOINT add_asset_system_info');
            $pdo->exec('RELEASE SAVEPOINT add_asset_system_info');
        }
        error_log('Asset System Info save failed: ' . get_class($error) . ' (' . $error->getCode() . ')');
        $statement->setAssetEntryError('Could not save the asset with its System Info. Please try again.');
        return false;
    }
}

function asset_system_info_directory(PDO $pdo, array $filters, int $page, ?int $pageSize = 50, bool $includeSystemInfo = true): array {
    $directory = "SELECT a.id AS asset_id, TRIM(a.company_code) AS company,
            CASE WHEN a.unique_code = 'RFLP' THEN 'RF Laptop'
                ELSE COALESCE(NULLIF(c.name, ''), a.item_name) END AS category,
            a.purbani_serial_number AS asset_tag, a.brand_model AS model
        FROM assets a LEFT JOIN categories c ON c.id = a.category_id
        WHERE COALESCE(a.delete_flag, 0) = 0 AND COALESCE(a.scrap_flag, 0) = 0";

    $conditions = [];
    $params = [];
    if (!empty($filters['companies'])) {
        $conditions[] = 'company IN (' . implode(',', array_fill(0, count($filters['companies']), '?')) . ')';
        array_push($params, ...$filters['companies']);
    }
    if (($filters['category'] ?? '') !== '') {
        $conditions[] = 'category = ?';
        $params[] = $filters['category'];
    }
    if (($filters['search'] ?? '') !== '') {
        $pattern = '%' . strtr($filters['search'], ['!' => '!!', '_' => '!_', '%' => '!%']) . '%';
        $conditions[] = "(asset_tag LIKE ? ESCAPE '!' OR model LIKE ? ESCAPE '!' OR category LIKE ? ESCAPE '!')";
        array_push($params, $pattern, $pattern, $pattern);
    }
    $from = "FROM ($directory) directory";
    if ($conditions) {
        $from .= ' WHERE ' . implode(' AND ', $conditions);
    }

    $limit = '';
    $pages = 1;
    $total = null;
    if ($pageSize !== null) {
        $count = $pdo->prepare("SELECT COUNT(*) $from");
        $count->execute($params);
        $total = (int)$count->fetchColumn();
        $pageSize = max(1, min(100, $pageSize));
        $pages = max(1, (int)ceil($total / $pageSize));
        $page = max(1, min($pages, $page));
        $offset = ($page - 1) * $pageSize;
        $limit = "LIMIT $pageSize OFFSET $offset";
    }
    $query = $pdo->prepare("SELECT * $from ORDER BY asset_id DESC $limit");
    $query->execute($params);
    $rows = $query->fetchAll(PDO::FETCH_ASSOC);
    $total ??= count($rows);

    $details = [];
    $assetFields = [];
    $assetIds = array_filter(array_column($rows, 'asset_id'));
    foreach (array_chunk($assetIds, 500) as $assetIds) {
        $marks = implode(',', array_fill(0, count($assetIds), '?'));
        $systemField = $includeSystemInfo ? 'a.system_info_details,' : '';
        $assets = $pdo->prepare("SELECT a.*, $systemField CASE WHEN a.unique_code = 'RFLP' THEN 'rf_laptop' ELSE c.slug END AS entry_slug
            FROM assets a LEFT JOIN categories c ON c.id = a.category_id
            WHERE a.id IN ($marks) AND COALESCE(a.delete_flag, 0) = 0 AND COALESCE(a.scrap_flag, 0) = 0");
        $assets->execute($assetIds);
        while ($asset = $assets->fetch(PDO::FETCH_ASSOC)) {
            if ($includeSystemInfo && $asset['system_info_details'] !== null) {
                $details[$asset['id']] = json_decode($asset['system_info_details'], true) ?: [];
            }
            unset($asset['system_info_details']);
            $assetFields[$asset['id']] = $asset;
        }
    }
    return compact('rows', 'assetFields', 'details', 'total', 'page', 'pages');
}

function asset_system_info_legacy_values(array $legacy): array {
    $values = [];
    foreach ($legacy as $key => $value) {
        $value = (string)$value;
        if (!in_array(strtolower(trim($value)), ['', 'n/a', 'na', 'none', 'null', '-', '0', '0000-00-00'], true)) {
            $values[strtolower($key)] = $value;
        }
    }
    return $values;
}

function asset_system_info_display_values(array $stored, array $legacy): array {
    $old = $legacy;
    $old['pc_name'] = $legacy['host_name'] ?? $legacy['pc_name'] ?? '';
    $old['login_credentials'] = implode(' / ', array_filter([
        $legacy['login_user'] ?? '', $legacy['login_password'] ?? '',
    ], static fn(string $value): bool => $value !== ''));
    return array_replace($old, $stored);
}

function asset_system_info_entry_columns(string $slug): array {
    $category = str_replace('-', '_', strtolower($slug));
    $aliases = [
        'existing_user_name' => 'existing_user',
        'purchase_from_vendor' => 'purchase_from',
    ];
    if ($category === 'printer' || $category === 'scanner') {
        $aliases['user_designation'] = 'existing_user_designation';
    }
    $columns = [];
    foreach (asset_ledger_data_fields($slug) + asset_entry_field_labels($slug) as $key => $label) {
        if (in_array($key, ['company_code', 'brand_model', 'unique_code_input'], true)) {
            continue;
        }
        $columns[$aliases[$key] ?? $key] = $label;
    }
    return $columns;
}

function asset_system_info_columns(PDO $pdo, array $filters, bool $includeSystemInfo): array {
    $columns = [
        'asset_tag' => 'Asset Tag',
        'company' => 'Company',
        'category' => 'Category',
        'model' => 'Brand / Model',
    ];
    $category = $filters['category'] ?? '';
    $slugs = $pdo->prepare('SELECT slug FROM categories' . ($category !== '' ? ' WHERE name = ?' : '') . ' ORDER BY id');
    $slugs->execute($category !== '' ? [$category] : []);
    $formSlugs = $slugs->fetchAll(PDO::FETCH_COLUMN);
    if ($category === 'RF Laptop') {
        $formSlugs[] = 'rf_laptop';
    }
    foreach ($formSlugs ?: ['category_template'] as $slug) {
        $columns += asset_system_info_entry_columns((string)$slug);
    }

    ensure_custom_columns_table($pdo);
    $where = ["cc.category_slug NOT IN ('system_info', 'system-info')"];
    if (!$includeSystemInfo) {
        $where[] = "(cc.entry_section IS NULL OR cc.entry_section <> 'system_info')";
    }
    $params = [];
    if (!empty($filters['companies'])) {
        $where[] = 'cc.company_code IN (' . implode(',', array_fill(0, count($filters['companies']), '?')) . ')';
        array_push($params, ...$filters['companies']);
    }
    if (!empty($filters['category'])) {
        $categoryMatch = "EXISTS (SELECT 1 FROM categories c WHERE c.name = ?
            AND LOWER(REPLACE(c.slug, '-', '_')) COLLATE utf8mb4_unicode_ci =
                LOWER(REPLACE(cc.category_slug, '-', '_')) COLLATE utf8mb4_unicode_ci)";
        $where[] = $category === 'RF Laptop'
            ? "($categoryMatch OR LOWER(REPLACE(cc.category_slug, '-', '_')) = 'rf_laptop')"
            : $categoryMatch;
        $params[] = $filters['category'];
    }
    $query = $pdo->prepare('SELECT cc.column_name, cc.label, cc.entry_section FROM custom_columns cc WHERE '
        . implode(' AND ', $where) . ' ORDER BY cc.id');
    $query->execute($params);
    $systemColumns = [];
    foreach ($query->fetchAll(PDO::FETCH_ASSOC) as $field) {
        if ($field['entry_section'] === 'system_info') {
            $systemColumns['custom:' . $field['column_name']] ??= $field['label'];
        } else {
            $columns['asset_custom:' . $field['column_name']] ??= $field['label'];
        }
    }
    if ($includeSystemInfo) {
        $columns += asset_system_info_fields();
        foreach ($formSlugs ?: ['category_template'] as $slug) {
            $columns += asset_system_info_category_fields((string)$slug);
        }
        $columns += $systemColumns + ['additional_info' => 'Additional Info'];
    }
    if ($category !== '' && count($formSlugs) === 1 && ($ledger = asset_ledger_fields((string)$formSlugs[0]))) {
        $ordered = [];
        foreach ($ledger as $key => $label) {
            $key = match ($key) {
                'purbani_serial_number' => 'asset_tag', 'company_code' => 'company', 'brand_model' => 'model',
                'existing_user_name' => 'existing_user', 'purchase_from_vendor' => 'purchase_from',
                'user_designation' => in_array($formSlugs[0], ['printer', 'scanner'], true) ? 'existing_user_designation' : $key,
                default => $key,
            };
            if (isset($columns[$key])) $ordered[$key] = $label;
        }
        return $ordered + $columns;
    }
    return $columns;
}

function asset_system_info_is_system_column(string $key): bool {
    return isset(asset_system_info_fields()[$key]) || isset(asset_ledger_all_system_fields()[$key])
        || str_starts_with($key, 'custom:') || $key === 'additional_info';
}

function asset_system_info_entry_values(array $asset, array $columns): array {
    $formFields = asset_system_info_entry_columns((string)($asset['entry_slug'] ?? ''));
    $custom = json_decode($asset['custom_fields'] ?? '{}', true);
    $custom = is_array($custom) ? $custom : [];
    $aliases = [
        'existing_user' => ['existing_user_name'],
        'existing_user_designation' => ['user_designation'],
        'purchase_from' => ['purchase_from_vendor'],
        'replacement_warranty' => ['warranty_period'],
    ];
    $values = [];
    foreach ($columns as $key => $label) {
        if (str_starts_with($key, 'asset_custom:')) {
            $value = $custom[substr($key, strlen('asset_custom:'))] ?? null;
            if (is_scalar($value)) $values[$key] = (string)$value;
            continue;
        }
        if (!isset($formFields[$key])) {
            continue;
        }
        $ledgerValue = asset_ledger_value($asset + $custom, $key, $label);
        if ($ledgerValue !== '' && $ledgerValue !== '0000-00-00') {
            $values[$key] = $ledgerValue;
            continue;
        }
        foreach ([$key, ...($aliases[$key] ?? [])] as $source) {
            foreach ([$asset[$source] ?? null, $custom[$source] ?? null] as $value) {
                if (is_scalar($value) && trim((string)$value) !== '' && $value !== '0000-00-00') {
                    $values[$key] = (string)$value;
                    break 2;
                }
            }
        }
    }
    return $values;
}

function asset_system_info_cell_is_secret(string $key, string $label): bool {
    return (bool)preg_match('/password|passwd|passphrase|credential|secret|(?:^|[\W_])(?:pass|token|api[ _-]*key)(?:[\W_]|$)/i', $key . ' ' . $label);
}

function asset_system_info_row_values(array $row, array $directory, array $columns): array {
    $values = array_intersect_key($row, $columns);
    $asset = $directory['assetFields'][$row['asset_id']] ?? null;
    if ($asset !== null) {
        $values += asset_system_info_entry_values($asset, $columns);
    }
    if (!isset($columns['additional_info'])) {
        return $values;
    }

    $stored = $directory['details'][$row['asset_id']] ?? [];
    if (($stored['applicable'] ?? true) === false) {
        return array_filter($values, static fn(string $key): bool => !asset_system_info_is_system_column($key), ARRAY_FILTER_USE_KEY);
    }
    $legacy = asset_system_info_legacy_values($stored['legacy'] ?? []);
    $knownSystemFields = asset_system_info_fields() + asset_ledger_all_system_fields();
    $values += array_intersect_key(asset_system_info_display_values($stored, $legacy), $knownSystemFields);
    if ($asset !== null) {
        $historical = json_decode($asset['custom_fields'] ?? '{}', true) ?: [];
        foreach (asset_ledger_system_fields((string)$asset['entry_slug']) as $key => $label) {
            if (!isset($columns[$key]) || !empty($values[$key])) continue;
            $values[$key] = asset_ledger_value($historical, $key, $label);
        }
    }
    $extra = [];
    foreach ($stored['custom'] ?? [] as $key => $field) {
        if (isset($columns['custom:' . $key])) {
            $values['custom:' . $key] = $field['value'];
        } else {
            $extra[$key] = $field;
        }
    }
    $handled = array_merge(array_keys($knownSystemFields), ['host_name']);
    $identity = ['id', 'company', 'unique_code', 'device_type', 'brand_model', 'purbani_serial_number',
        'sn', 'source', 'system_info_id', 'created_at', 'updated_at'];
    foreach ($legacy as $key => $value) {
        if (in_array($key, $handled, true) || in_array($key, $identity, true)) {
            continue;
        }
        if (isset($columns['custom:' . $key])) {
            $values['custom:' . $key] ??= $value;
        } else {
            $extra[$key] ??= ['label' => $stored['legacy_labels'][$key] ?? ucwords(str_replace('_', ' ', $key)), 'value' => $value];
        }
    }
    $values['additional_info'] = $extra;
    return $values;
}

function asset_system_info_export_rows(array $directory, array $columns): array {
    $export = [];
    foreach ($directory['rows'] as $row) {
        $values = asset_system_info_row_values($row, $directory, $columns);
        $cells = [];
        foreach ($columns as $key => $label) {
            $value = $values[$key] ?? '';
            if (is_array($value)) {
                $lines = [];
                foreach ($value as $extraKey => $field) {
                    $lines[] = $field['label'] . ': ' . (asset_system_info_cell_is_secret($extraKey, $field['label']) ? 'Masked' : $field['value']);
                }
                $value = implode("\n", $lines);
            }
            $cells[] = $value !== '' && asset_system_info_cell_is_secret($key, $label) ? 'Masked' : (string)$value;
        }
        $export[] = $cells;
    }
    return $export;
}
