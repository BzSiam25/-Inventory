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
    $where = asset_category_office_filter();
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

function asset_category_office_filter(): string
{
    return ' WHERE delete_flag = 0 AND scrap_flag = 0
        AND ((company_code = :company_code AND transfer_flag = 0) OR location = :company_code)';
}

function asset_category_selected_id(array $query): ?string
{
    $id = $query['search_asset'] ?? null;
    return is_string($id) && preg_match('/^[1-9][0-9]{0,17}$/D', $id) ? $id : null;
}

function asset_category_page_records($pdo, string $table, string $company, string $search, int $page, int $limit, string $legacySearch = '', string $visibility = ''): array
{
    $suggest = ($_GET['asset_suggest'] ?? '') === '1';
    if (($_GET['action'] ?? '') === 'view') {
        return asset_category_assigned_records($pdo, $table, $company, $search, $suggest ? 1 : $page, $limit,
            $legacySearch, asset_category_selected_id($_GET), $suggest);
    }
    return asset_category_view_records($pdo, $table, $company, $search, $suggest ? 1 : $page, $limit,
        $legacySearch, $visibility, asset_category_selected_id($_GET), $suggest);
}

function asset_category_assigned_records(PDO $pdo, string $table, string $company, string $search, int $page = 1, ?int $limit = null, string $legacySearch = '', ?string $assetId = null, bool $suggest = false): array
{
    if (!preg_match('/^[a-z0-9_]+$/D', $table)) return [[], 0, 0, 1];

    [$where, $params] = asset_category_record_filter($table, $company, $search, $legacySearch, '', $assetId, $suggest);
    $candidates = $pdo->prepare("SELECT id FROM `$table`$where ORDER BY serial_no, id");
    $candidates->execute($params);
    $ids = asset_category_employee_assignments($pdo, $company, $candidates->fetchAll(PDO::FETCH_COLUMN));
    $total = count($ids);
    $pages = $limit === null ? (int)($total > 0) : (int)ceil($total / $limit);
    $page = max(1, min($page, $pages));
    $pageIds = $limit === null ? $ids : array_slice($ids, ($page - 1) * $limit, $limit);
    $items = [];
    foreach (array_chunk($pageIds, 400) as $batch) {
        $marks = implode(',', array_fill(0, count($batch), '?'));
        $query = $pdo->prepare("SELECT * FROM `$table` WHERE id IN ($marks) ORDER BY serial_no, id");
        $query->execute($batch);
        array_push($items, ...$query->fetchAll(PDO::FETCH_ASSOC));
    }
    return [$items, $total, $pages, $page];
}

/** Determine current employee custody before paginating the category view. */
function asset_category_employee_assignments(PDO $pdo, string $company, array $candidates): array
{
    if (!$candidates) return [];

    require_once __DIR__ . '/product_journey_helper.php';
    require_once __DIR__ . '/employee_lookup_helper.php';

    $aliases = employee_company_aliases($company);
    $marks = implode(',', array_fill(0, count($aliases), '?'));
    $directory = $pdo->prepare("SELECT LOWER(TRIM(name)) FROM employee_info WHERE TRIM(company) IN ($marks)
        GROUP BY LOWER(TRIM(name)) HAVING COUNT(DISTINCT emp_id) = 1");
    $directory->execute($aliases);
    $employeeNames = array_fill_keys($directory->fetchAll(PDO::FETCH_COLUMN), true);
    $columns = $pdo->query('SHOW COLUMNS FROM assets')->fetchAll(PDO::FETCH_COLUMN);
    $holderColumns = array_intersect(['existing_user', 'existing_user_id', 'purchased_for_user', 'purchased_for_user_id'], $columns);
    $fields = 'a.' . implode(', a.', ['id', 'company_code', 'location', 'present_condition', 'custom_fields', ...$holderColumns]);

    $assigned = [];
    foreach (array_chunk($candidates, 400) as $batch) {
        $marks = implode(',', array_fill(0, count($batch), '?'));
        $query = $pdo->prepare("SELECT $fields, c.slug AS category_slug FROM assets a
            LEFT JOIN categories c ON c.id = a.category_id WHERE a.id IN ($marks)");
        $query->execute($batch);
        $assets = array_column($query->fetchAll(PDO::FETCH_ASSOC), null, 'id');
        $transfers = journey_custody_transfers($pdo, $batch);
        foreach ($batch as $id) {
            if (!isset($assets[$id])) continue;
            $asset = $assets[$id];
            $custom = json_decode($asset['custom_fields'] ?? '{}', true) ?: [];
            $condition = strtolower(trim((string)$asset['present_condition']));
            if (in_array($condition, ['in stock', 'stock in', 'available', 'stock in hand', 'installed component', 'pending details'], true)
                || in_array($custom['return_stock']['state'] ?? '', ['available', 'repair', 'installed_component'], true)
                || in_array($custom['allocation_scope'] ?? '', ['stock', 'office', 'department'], true)
                || ($custom['assignment_type'] ?? '') === 'department') {
                continue;
            }

            $events = $transfers[$id] ?? [];
            $asset['company_code'] = $company;
            $custody = journey_current_custody($pdo, $asset, null, $events);
            $legacy = trim((string)($custom['purchase_for'] ?? ''));
            $isAccessory = str_replace('-', '_', (string)$asset['category_slug']) === 'accessories_and_others';
            if ($isAccessory && $legacy === '') {
                $legacy = trim((string)($custom['purchased_for_user'] ?? $asset['purchased_for_user'] ?? ''));
            }
            $legacyId = $isAccessory ? trim((string)($custom['user_id'] ?? '')) : '';
            // Some Add Asset forms use Purchase For as their only assignee field.
            $legacyEmployee = isset($employeeNames[mb_strtolower($legacy)])
                || ($legacy !== '' && preg_match('/^[0-9]{1,10}$/D', $legacyId) && (int)$legacyId > 0);
            if ($custody['type'] === 'assigned' || (!$events && $legacyEmployee)) {
                $assigned[] = $id;
            }
        }
    }
    return $assigned;
}

function asset_category_office_assignment_counts(PDO $pdo, string $company): array
{
    $query = $pdo->prepare('SELECT id, category_id FROM assets' . asset_category_office_filter());
    $query->execute(['company_code' => $company]);
    $categories = $query->fetchAll(PDO::FETCH_KEY_PAIR);
    $counts = [];
    foreach (asset_category_employee_assignments($pdo, $company, array_keys($categories)) as $id) {
        $category = $categories[$id];
        $counts[$category] = ($counts[$category] ?? 0) + 1;
    }
    return $counts;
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
