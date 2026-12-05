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
    foreach (asset_system_info_fields() as $key => $label) {
        $fields['system_info_' . $key] = $label;
    }
    foreach (get_custom_columns($pdo, $table, $office, true) as $column) {
        $prefix = $column['entry_section'] === 'system_info' ? 'system_info_' : '';
        $fields[$prefix . $column['column_name']] = $column['label'];
    }
    return $fields;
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
    $key = $add ? custom_column_key($label) : $read('cc_column');
    if (!preg_match('/^[a-z][a-z0-9_]{0,109}$/D', $key)
        || ($add && (!preg_match('/^.{1,150}$/uD', $label) || strlen($key) > 100
            || !in_array($type, ['text', 'number', 'date'], true)))) {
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
                    if (!$existing) {
                        [$saved, $message] = add_custom_column($pdo, $table, $label, $type, $office, $position, $section, false);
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
