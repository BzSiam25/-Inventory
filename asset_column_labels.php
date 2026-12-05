<?php

function asset_column_label_html(array $labels, string $key, string $default): string
{
    return htmlspecialchars($labels[$key] ?? $default, ENT_QUOTES, 'UTF-8');
}

function asset_column_labels($pdo, string $table, string $company): array
{
    if ($company === '' || $table === '') {
        return [];
    }
    try {
        $stmt = $pdo->prepare('SELECT field_key, display_label FROM asset_column_labels WHERE category_slug = ? AND company_code = ?');
        $stmt->execute([$table, $company]);
        return $stmt->fetchAll(PDO::FETCH_KEY_PAIR);
    } catch (PDOException $exception) {
        if (($exception->errorInfo[0] ?? '') !== '42S02') {
            throw $exception;
        }
        return [];
    }
}

function asset_edit_column_fields(string $route): array
{
    $route = $route === 'rf_laptop' ? 'laptop' : $route;
    $config = __DIR__ . '/partials/cfg_' . $route . '.php';
    return require (is_file($config) ? $config : __DIR__ . '/partials/cfg_category_template.php');
}

function asset_save_column_label($pdo, string $table, string $company, string $field, string $label): void
{
    if (!preg_match('/^.{1,150}$/usD', $label) || preg_match('/\p{Cc}/u', $label)) {
        throw new InvalidArgumentException('Enter a column name between 1 and 150 characters.');
    }
    $sql = 'INSERT INTO asset_column_labels (category_slug, company_code, field_key, display_label)
        VALUES (?, ?, ?, ?) ON DUPLICATE KEY UPDATE display_label = VALUES(display_label)';
    $values = [$table, $company, $field, $label];
    try {
        $pdo->prepare($sql)->execute($values);
    } catch (PDOException $exception) {
        if (($exception->errorInfo[0] ?? '') !== '42S02') {
            throw $exception;
        }
        $pdo->exec("CREATE TABLE IF NOT EXISTS asset_column_labels (
            category_slug VARCHAR(150) NOT NULL,
            company_code VARCHAR(50) NOT NULL,
            field_key VARCHAR(100) NOT NULL,
            display_label VARCHAR(150) NOT NULL,
            PRIMARY KEY (category_slug, company_code, field_key)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
        $pdo->prepare($sql)->execute($values);
    }
}

function asset_handle_column_label_post($pdo, string $table, string $company, string $category, string $action): void
{
    if ($_SERVER['REQUEST_METHOD'] !== 'POST' || ($_POST['rename_asset_column'] ?? '') !== '1') {
        return;
    }
    $route = pathinfo($_SERVER['SCRIPT_FILENAME'], PATHINFO_FILENAME);
    $token = $_SESSION['asset_column_label_csrf'] ?? '';
    if ($action !== 'edit' || empty($_SESSION['logged_in']) || $token === ''
        || !is_string($_POST['column_csrf'] ?? null) || !hash_equals($token, $_POST['column_csrf'])
        || !isset(get_factory_names()[$company]) || (!is_super_admin() && $company !== get_user_company())) {
        http_response_code(403);
        exit('Access denied or session expired. Refresh and try again.');
    }

    $custom = $table === 'scrap' ? [] : get_custom_columns($pdo, $table, $company);
    $keys = array_merge(array_column(asset_edit_column_fields($route), 'key'), array_column($custom, 'column_name'));
    $field = $_POST['column_key'] ?? '';
    try {
        if (!in_array($field, $keys, true)) {
            throw new InvalidArgumentException('Select a column from this category.');
        }
        $label = is_string($_POST['column_label'] ?? null) ? trim($_POST['column_label']) : '';
        asset_save_column_label($pdo, $table, $company, $field, $label);
        $_SESSION['asset_column_label_notice'] = ['success', 'Column name updated.'];
    } catch (InvalidArgumentException $exception) {
        $_SESSION['asset_column_label_notice'] = ['danger', $exception->getMessage()];
    } catch (PDOException $exception) {
        error_log($exception->getMessage());
        $_SESSION['asset_column_label_notice'] = ['danger', 'The column name could not be saved.'];
    }
    $query = http_build_query(['action' => 'edit', 'company' => $company, 'category' => $category]
        + array_intersect_key($_GET, array_flip(['search', 'page', 'selected_cat'])));
    header("Location: $route.php?$query", true, 303);
    exit;
}
