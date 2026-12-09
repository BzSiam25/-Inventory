<?php

function asset_employee_search_columns(): array
{
    return ['existing_user', 'existing_user_name', 'purchased_for_user', 'purchase_for',
        'existing_user_id', 'purchased_for_user_id', 'user_id'];
}

function asset_category_search_pattern(string $search): string
{
    return '%' . strtr($search, ['!' => '!!', '%' => '!%', '_' => '!_']) . '%';
}

function asset_employee_name_pattern(string $search): string
{
    // Names are matched loosely: "md abdul karim" also finds "Md. Abdul  Karim".
    $words = preg_split('/\s+/u', trim(str_replace('.', ' ', $search)), -1, PREG_SPLIT_NO_EMPTY);
    if (!$words) {
        return asset_category_search_pattern($search);
    }
    return '%' . implode('%', array_map(static fn(string $word): string =>
        strtr($word, ['!' => '!!', '%' => '!%', '_' => '!_']), $words)) . '%';
}

function asset_search_ci(string $expression): string
{
    // Custom-field values come from JSON and compare case-sensitively unless re-collated.
    return "CONVERT($expression USING utf8mb4) COLLATE utf8mb4_unicode_ci";
}

function asset_employee_name_match(string $column, string $param): string
{
    return asset_search_ci("REPLACE($column, '.', ' ')") . " LIKE $param ESCAPE '!'";
}

function asset_category_view_visibility(string $table): string
{
    return match ($table) {
        'laptop', 'rf_laptop' => " AND (present_condition != 'In Stock' OR (existing_user IS NOT NULL AND existing_user != ''))",
        'desktop_pc' => " AND (present_condition != 'In Stock' OR (existing_user_name IS NOT NULL AND existing_user_name != ''))",
        default => '',
    };
}

function asset_employee_search(string $search, array &$params, string $company): string
{
    [$existing, $existingName, $purchased, $purchaseFor, $existingId, $purchasedId, $userId]
        = asset_employee_search_columns();
    $params[':employee_name'] = asset_category_search_pattern($search);
    $params[':employee_name_loose'] = asset_employee_name_pattern($search);
    $names = [$existing, $existingName, $purchased, $purchaseFor];
    $ids = [$existingId, $purchasedId, $userId];
    $conditions = array_merge(
        array_map(static fn($key) => asset_employee_name_match($key, ':employee_name_loose'), $names),
        array_map(static fn($key) => "CAST($key AS CHAR) LIKE :employee_name ESCAPE '!'", $ids)
    );
    if (!isset(get_factory_names()[$company])) {
        return implode(' OR ', $conditions);
    }

    require_once __DIR__ . '/employee_lookup_helper.php';
    $officeParams = [];
    foreach (employee_company_aliases($company) as $index => $alias) {
        $key = ':employee_office_' . $index;
        $params[$key] = $alias;
        $officeParams[] = $key;
    }
    $officeFilter = 'TRIM(company) IN (' . implode(', ', $officeParams) . ')';
    if (ctype_digit($search)) {
        $params[':employee_id'] = $search;
        // Older categories stored only the assignee name in Purchase For.
        $directoryNames = "(SELECT TRIM(name) FROM employee_info WHERE $officeFilter AND TRIM(name) <> ''
            GROUP BY TRIM(name) HAVING COUNT(DISTINCT emp_id) = 1 AND MAX(CAST(emp_id AS CHAR)) LIKE :employee_name ESCAPE '!')";
        foreach ([$existing => $existingId, $existingName => $existingId, $purchased => $purchasedId, $purchaseFor => $userId] as $name => $id) {
            $conditions[] = "(COALESCE(TRIM(CAST($id AS CHAR)), '') IN ('', '0') AND TRIM($name) IN $directoryNames)";
        }
        $conditions[] = "TRIM($purchaseFor) = :employee_id";
    } else {
        $directoryIds = "(SELECT CAST(emp_id AS CHAR) FROM employee_info WHERE $officeFilter AND " . asset_employee_name_match('name', ':employee_name_loose') . ")";
        foreach ($ids as $id) {
            $conditions[] = "TRIM(CAST($id AS CHAR)) IN $directoryIds";
        }
        $conditions[] = "TRIM($purchaseFor) IN $directoryIds";
    }
    return implode(' OR ', $conditions);
}

function asset_category_record_filter(string $table, string $company, string $search, string $legacySearch = '', string $visibility = '', ?string $assetId = null, bool $suggest = false): array
{
    $where = " WHERE delete_flag = 0 AND scrap_flag = 0
        AND ((company_code = :company_code AND transfer_flag = 0) OR location = :company_code)";
    $params = [':company_code' => $company];
    $where .= $visibility;
    if ($assetId !== null) {
        $params[':selected_asset'] = $assetId;
        return [$where . ' AND id = :selected_asset', $params];
    }
    if ($search !== '') {
        $fields = ['purbani_serial_number', 'prd_serial_number'];
        if (!$suggest) {
            $fields = array_merge($fields, ['serial_no', 'brand_model', 'item_name', 'unique_code'], match ($table) {
                'server' => ['used_for'],
                'printer' => ['assigned_department', 'existing_dept'],
                'scanner' => ['existing_dept'],
                default => [],
            });
        }
        $params[':asset_query'] = asset_category_search_pattern($search);
        $conditions = array_map(static fn(string $field): string => asset_search_ci("CAST(`$field` AS CHAR)") . " LIKE :asset_query ESCAPE '!'", $fields);
        if ($legacySearch !== '') {
            if (str_contains($legacySearch, ':search_like')) {
                $params[':search_like'] = "%$search%";
            }
            if (preg_match('/(?<!\w):search\b/', $legacySearch)) {
                $params[':search'] = $search;
            }
            $conditions[] = "($legacySearch)";
        }
        $conditions[] = asset_employee_search($search, $params, $company);
        $where .= ' AND (' . implode(' OR ', $conditions) . ')';
    }
    return [$where, $params];
}

function asset_category_selected_id(array $query): ?string
{
    $id = $query['search_asset'] ?? null;
    return is_string($id) && preg_match('/^[1-9][0-9]{0,17}$/D', $id) ? $id : null;
}

function asset_category_page_records($pdo, string $table, string $company, string $search, int $page, int $limit, string $legacySearch = '', string $visibility = ''): array
{
    $suggest = ($_GET['asset_suggest'] ?? '') === '1';
    return asset_category_view_records($pdo, $table, $company, $search, $suggest ? 1 : $page, $limit,
        $legacySearch, $visibility, asset_category_selected_id($_GET), $suggest);
}

function asset_category_view_records($pdo, string $table, string $company, string $search, int $page, int $limit, string $legacySearch = '', string $visibility = '', ?string $assetId = null, bool $suggest = false): array
{
    if (!preg_match('/^[a-z0-9_]+$/D', $table)) {
        return [[], 0, 0, 1];
    }
    [$where, $params] = asset_category_record_filter($table, $company, $search, $legacySearch, $visibility, $assetId, $suggest);
    $count = $pdo->prepare("SELECT COUNT(*) FROM `$table`$where");
    $count->execute($params);
    $total = (int) $count->fetchColumn();
    $pages = (int) ceil($total / $limit);
    $page = max(1, min($page, $pages));

    $stmt = $pdo->prepare("SELECT * FROM `$table`$where ORDER BY serial_no, id LIMIT :offset, :limit");
    foreach ($params as $key => $value) {
        $stmt->bindValue($key, $value, PDO::PARAM_STR);
    }
    $stmt->bindValue(':offset', ($page - 1) * $limit, PDO::PARAM_INT);
    $stmt->bindValue(':limit', $limit, PDO::PARAM_INT);
    $stmt->execute();
    return [$stmt->fetchAll(PDO::FETCH_ASSOC), $total, $pages, $page];
}

function asset_category_suggestion_users(PDO $pdo, string $company, array $rows): array
{
    $users = [];
    $missing = [];
    foreach ($rows as $index => $row) {
        $name = '';
        foreach (['existing_user_name', 'existing_user', 'purchased_for_user', 'purchase_for'] as $key) {
            $value = trim((string) ($row[$key] ?? ''));
            if ($value !== '' && !ctype_digit($value)) {
                $name = $value;
                break;
            }
        }
        $id = '';
        foreach (['existing_user_id', 'purchased_for_user_id', 'user_id', 'purchase_for'] as $key) {
            $value = trim((string) ($row[$key] ?? ''));
            if (ctype_digit($value) && $value !== '0') {
                $id = $value;
                break;
            }
        }
        $users[$index] = [$name, $id];
        if ($name === '' && $id !== '') {
            $missing[$id] = true;
        }
    }
    if ($missing) {
        try {
            require_once __DIR__ . '/employee_lookup_helper.php';
            $offices = employee_company_aliases($company);
            $ids = array_keys($missing);
            $stmt = $pdo->prepare('SELECT CAST(emp_id AS CHAR) AS emp_id, TRIM(name) AS name FROM employee_info WHERE CAST(emp_id AS CHAR) IN ('
                . implode(',', array_fill(0, count($ids), '?')) . ') AND TRIM(company) IN ('
                . implode(',', array_fill(0, count($offices), '?')) . ')');
            $stmt->execute(array_merge(array_map('strval', $ids), $offices));
            $directory = array_column($stmt->fetchAll(PDO::FETCH_ASSOC), 'name', 'emp_id');
            foreach ($users as $index => [$name, $id]) {
                if ($name === '' && isset($directory[$id])) {
                    $users[$index][0] = $directory[$id];
                }
            }
        } catch (Throwable $e) {
            // The employee ID alone is still shown.
        }
    }
    return array_map(static fn(array $user): string => $user[0] !== '' && $user[1] !== ''
        ? "{$user[0]} ({$user[1]})" : ($user[0] !== '' ? $user[0] : $user[1]), $users);
}
