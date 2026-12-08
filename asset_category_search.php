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
    $names = [$existing, $existingName, $purchased, $purchaseFor];
    $ids = [$existingId, $purchasedId, $userId];
    $conditions = array_merge(
        array_map(static fn($key) => "$key LIKE :employee_name ESCAPE '!'", $names),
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
        $directoryName = "(SELECT TRIM(name) FROM employee_info WHERE $officeFilter AND TRIM(name) <> ''
            GROUP BY TRIM(name) HAVING COUNT(DISTINCT emp_id) = 1 AND MAX(CAST(emp_id AS CHAR)) = :employee_id)";
        foreach ([$existing => $existingId, $existingName => $existingId, $purchased => $purchasedId, $purchaseFor => $userId] as $name => $id) {
            $conditions[] = "(COALESCE(TRIM(CAST($id AS CHAR)), '') IN ('', '0') AND TRIM($name) = $directoryName)";
        }
        $conditions[] = "TRIM($purchaseFor) = :employee_id";
    } else {
        $directoryIds = "(SELECT CAST(emp_id AS CHAR) FROM employee_info WHERE $officeFilter AND name LIKE :employee_name ESCAPE '!')";
        foreach ($ids as $id) {
            $conditions[] = "TRIM(CAST($id AS CHAR)) IN $directoryIds";
        }
        $conditions[] = "TRIM($purchaseFor) IN $directoryIds";
    }
    return implode(' OR ', $conditions);
}

function asset_category_record_filter(string $table, string $company, string $search, string $legacySearch = '', string $visibility = ''): array
{
    $where = " WHERE delete_flag = 0 AND scrap_flag = 0
        AND ((company_code = :company_code AND transfer_flag = 0) OR location = :company_code)";
    $params = [':company_code' => $company];
    $where .= $visibility;
    if ($search !== '') {
        $fields = ['serial_no', 'purbani_serial_number', 'prd_serial_number', 'brand_model', 'item_name', 'unique_code'];
        $fields = array_merge($fields, match ($table) {
            'server' => ['used_for'],
            'printer' => ['assigned_department', 'existing_dept'],
            'scanner' => ['existing_dept'],
            default => [],
        });
        $params[':asset_query'] = asset_category_search_pattern($search);
        $conditions = array_map(static fn(string $field): string => "CAST(`$field` AS CHAR) LIKE :asset_query ESCAPE '!'", $fields);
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

function asset_category_view_records($pdo, string $table, string $company, string $search, int $page, int $limit, string $legacySearch = '', string $visibility = ''): array
{
    if (!preg_match('/^[a-z0-9_]+$/D', $table)) {
        return [[], 0, 0, 1];
    }
    [$where, $params] = asset_category_record_filter($table, $company, $search, $legacySearch, $visibility);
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
