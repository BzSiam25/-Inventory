<?php

require_once __DIR__ . '/asset_upgrade_procurement.php';
require_once __DIR__ . '/employee_devices_helper.php';
require_once __DIR__ . '/stock_availability_helper.php';
require_once __DIR__ . '/asset_spec_schema.php';

function asset_upgrade_install_schema(PDO $pdo): void
{
    foreach (explode(';', file_get_contents(__DIR__ . '/database/migrations/asset_upgrades.sql')) as $sql) {
        if (trim($sql) !== '') {
            $pdo->exec($sql);
        }
    }
    require_once __DIR__ . '/asset_qr_helper.php';
    asset_qr_install_schema($pdo);
}

function asset_upgrade_types(): array
{
    return [
        'ram' => ['RAM', '\\b(?:ram|dimm|sodimm|memory|ddr[2-6])\\b'],
        'nv' => ['NVMe', '\\b(?:nvme|m\\.2)\\b'],
        'ssd' => ['SSD', '\\b(?:ssd|solid.state)\\b'],
        'hdd' => ['HDD', '\\b(?:hdd|hard (?:disk|drive))\\b'],
        'processor' => ['Processor', '\\b(?:cpu|processor|ryzen|core i[3579])\\b'],
        'gpu' => ['Graphics card', '\\b(?:gpu|graphics card|video card|geforce|radeon)\\b'],
        'battery' => ['Battery', '\\bbatter(?:y|ies)\\b'],
        'other' => ['Other component', ''],
    ];
}

function asset_upgrade_query(PDO $pdo, string $sql, array $params = []): PDOStatement|InventoryCompanyStatement
{
    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);
    return $stmt;
}

function asset_upgrade_json(array $value): string
{
    return json_encode($value, JSON_THROW_ON_ERROR | JSON_INVALID_UTF8_SUBSTITUTE | JSON_UNESCAPED_UNICODE);
}

function asset_upgrade_fields(array $asset): array
{
    $fields = json_decode($asset['custom_fields'] ?? '{}', true);
    return is_array($fields) ? $fields : [];
}

function asset_upgrade_like(string $term): string
{
    return '%' . strtr($term, ['!' => '!!', '%' => '!%', '_' => '!_']) . '%';
}

function asset_upgrade_allowed_target(array $asset): bool
{
    $fields = asset_upgrade_fields($asset);
    return !in_array($fields['return_stock']['state'] ?? '', ['available', 'repair', 'installed_component'], true)
        && ($fields['allocation_scope'] ?? '') !== 'stock'
        && !in_array(strtolower(trim($asset['present_condition'] ?? '')), ['available', 'in stock', 'installed component', 'stock in hand'], true);
}

function asset_upgrade_find_targets(PDO $pdo, string $office, string $term): array
{
    $term = trim($term);
    if ($term === '') {
        return [];
    }
    require_once __DIR__ . '/asset_category_search.php';
    require_once __DIR__ . '/employee_lookup_helper.php';

    $pattern = asset_category_search_pattern($term);
    $looseName = asset_employee_name_pattern($term);

    $conditions = [
        asset_search_ci("CAST(a.purbani_serial_number AS CHAR)") . " LIKE ? ESCAPE '!'",
        asset_search_ci("CAST(a.prd_serial_number AS CHAR)") . " LIKE ? ESCAPE '!'",
        "CAST(a.serial_no AS CHAR) LIKE ? ESCAPE '!'",
        asset_search_ci("CAST(a.brand_model AS CHAR)") . " LIKE ? ESCAPE '!'",
        asset_search_ci("CAST(a.item_name AS CHAR)") . " LIKE ? ESCAPE '!'",
        asset_search_ci("CAST(a.unique_code AS CHAR)") . " LIKE ? ESCAPE '!'",
    ];
    $params = [$office, $pattern, $pattern, $pattern, $pattern, $pattern, $pattern];

    $custom = "IF(JSON_VALID(a.custom_fields), a.custom_fields, '{}')";
    foreach (['existing_user', 'existing_user_name', 'purchased_for_user', 'purchase_for'] as $jsonNameKey) {
        $expr = "REPLACE(COALESCE(JSON_UNQUOTE(JSON_EXTRACT($custom, '$.{$jsonNameKey}')), ''), '.', ' ')";
        $conditions[] = asset_search_ci($expr) . " LIKE ? ESCAPE '!'";
        $params[] = $looseName;
    }
    foreach (['existing_user_id', 'purchased_for_user_id', 'user_id'] as $jsonIdKey) {
        $expr = "COALESCE(JSON_UNQUOTE(JSON_EXTRACT($custom, '$.{$jsonIdKey}')), '')";
        $conditions[] = "$expr LIKE ? ESCAPE '!'";
        $params[] = $pattern;
    }
    $conditions[] = "CAST(COALESCE(a.emp_id, '') AS CHAR) LIKE ? ESCAPE '!'";
    $params[] = $pattern;

    // Include devices currently held by matching employees (via handover history or directory lookup).
    $matchedEmpIds = [];
    if (preg_match('/^[0-9]{1,10}$/D', $term) && (int)$term > 0) {
        $matchedEmpIds[] = ltrim($term, '0');
    } else {
        $aliases = employee_company_aliases($office);
        $aliasMarks = implode(', ', array_fill(0, count($aliases), '?'));
        $empStmt = asset_upgrade_query(
            $pdo,
            "SELECT DISTINCT emp_id FROM employee_info
             WHERE TRIM(company) IN ($aliasMarks)
               AND (" . asset_search_ci("REPLACE(name, '.', ' ')") . " LIKE ? ESCAPE '!' OR CAST(emp_id AS CHAR) LIKE ? ESCAPE '!')
             LIMIT 10",
            [...$aliases, $looseName, $pattern]
        );
        foreach ($empStmt->fetchAll(PDO::FETCH_COLUMN) as $empId) {
            $norm = ltrim(trim((string)$empId), '0');
            if ($norm !== '') {
                $matchedEmpIds[] = $norm;
            }
        }
    }

    $deviceIds = [];
    foreach (array_unique($matchedEmpIds) as $empId) {
        foreach (employee_device_report($pdo, $empId, $office)['devices'] as $dev) {
            $deviceIds[(int)$dev['id']] = true;
        }
    }
    if ($deviceIds) {
        $idList = array_keys($deviceIds);
        $conditions[] = 'a.id IN (' . implode(',', array_fill(0, count($idList), '?')) . ')';
        $params = [...$params, ...$idList];
    }

    $sql = "SELECT a.*, c.name AS category_name
            FROM assets a
            JOIN categories c ON c.id = a.category_id
            WHERE a.company_code = ? AND a.delete_flag = 0 AND a.scrap_flag = 0 AND a.transfer_flag = 0
              AND (" . implode(' OR ', $conditions) . ")
            ORDER BY (LOWER(TRIM(COALESCE(a.purbani_serial_number, ''))) = LOWER(?)) DESC,
                     (LOWER(TRIM(COALESCE(a.prd_serial_number, ''))) = LOWER(?)) DESC,
                     a.id DESC
            LIMIT 50";
    $rows = asset_upgrade_query($pdo, $sql, [...$params, $term, $term])->fetchAll(PDO::FETCH_ASSOC);
    $eligible = array_values(array_filter($rows, 'asset_upgrade_allowed_target'));
    if (!$eligible) {
        return [];
    }

    $transfers = journey_custody_transfers($pdo, array_column($eligible, 'id'));
    $results = [];
    foreach ($eligible as $row) {
        $custody = journey_current_custody($pdo, $row, null, $transfers[(int)$row['id']] ?? []);
        $holderLabel = trim((string)($custody['holder_label'] ?? ''));
        $holderId = trim((string)($custody['emp_id'] ?? ''));
        $user = trim($holderLabel . ($holderId !== '' ? ' (' . $holderId . ')' : ''));
        $results[] = [
            'id' => (int)$row['id'],
            'tag' => (string)($row['purbani_serial_number'] ?? ''),
            'serial' => (string)($row['prd_serial_number'] ?? ''),
            'model' => (string)($row['brand_model'] ?: $row['item_name'] ?: ''),
            'category' => (string)($row['category_name'] ?? ''),
            'user' => $user,
        ];
    }
    return $results;
}

function asset_upgrade_target(PDO $pdo, string $office, int $id, bool $lock = false): array
{
    $asset = asset_upgrade_query($pdo, 'SELECT a.*, c.slug AS category_slug, c.name AS category_name
        FROM assets a JOIN categories c ON c.id = a.category_id
        WHERE a.id = ? AND a.company_code = ? AND a.delete_flag = 0 AND a.scrap_flag = 0 AND a.transfer_flag = 0'
        . ($lock ? ' FOR UPDATE' : ''), [$id, $office])->fetch(PDO::FETCH_ASSOC);
    if (!$asset || !asset_upgrade_allowed_target($asset)) {
        throw new InvalidArgumentException('The target device is unavailable in this office.');
    }
    return $asset;
}

function asset_upgrade_part_matches(string $type, string $category, string $label): bool
{
    $category = strtolower(str_replace(['-', ' '], '_', trim($category)));
    $partCategory = preg_match('/(?:accessor|component|spare|parts|^ram$|^ssd$|^hdd$|^nvme$|^processor$)/', $category);
    $deviceCategory = preg_match('/^(?:rf_)?(?:laptops?|desktop(?:_pc)?|servers?|printers?|scanners?|cctv|switch|photocopier|projector)$/', $category);
    if ($deviceCategory) {
        return false;
    }
    $pattern = asset_upgrade_types()[$type][1];
    return $pattern === '' ? (bool)$partCategory : (bool)preg_match('/' . $pattern . '/i', $label . ' ' . $category);
}

function asset_upgrade_source_display(array $row, string $source): array
{
    $old = $source === 'old';
    return [
        'id' => (int)$row['id'],
        'name' => $old ? ($row['item_name'] ?: $row['brand_model']) : $row['product_name'],
        'model' => $row['brand_model'] ?? '',
        'tag' => $row['purbani_serial_number'] ?? '',
        'serial' => journey_linkable_serial((string)($row['prd_serial_number'] ?: ($row['product_serial_number'] ?? ''))),
        'available' => $old ? 1 : stock_unit_availability($row)['available'],
        'office' => $row['company_code'],
    ];
}

function asset_upgrade_eligible_source(array $row, string $source, string $type): bool
{
    $old = $source === 'old';
    $display = asset_upgrade_source_display($row, $source);
    if ($old) {
        require_once __DIR__ . '/office_transfer_helper.php';
        $fields = asset_upgrade_fields($row);
        $return = $fields['return_stock'] ?? [];
        if (($return['state'] ?? '') !== 'available' || ($return['condition'] ?? '') !== 'Working') {
            return false;
        }
        $classification = old_stock_classify_item($row + ['slug' => $row['product_category'] ?? ''], $fields, $return);
        return $classification['item_kind'] === 'part' && $classification['component_type'] === $type;
    }
    return $display['available'] > 0 && asset_upgrade_part_matches($type, $row['product_category'] ?? '',
        $display['name'] . ' ' . $display['model']);
}

function asset_upgrade_sources(PDO $pdo, string $office, string $source, string $type, string $term): array
{
    $pattern = asset_upgrade_like($term);
    $old = $source === 'old';
    $sql = $old
        ? "SELECT a.*, c.slug AS product_category FROM assets a JOIN categories c ON c.id = a.category_id
            WHERE a.company_code = ? AND a.delete_flag = 0 AND a.scrap_flag = 0 AND a.transfer_flag = 0
            AND (a.item_name LIKE ? ESCAPE '!' OR a.brand_model LIKE ? ESCAPE '!' OR a.purbani_serial_number LIKE ? ESCAPE '!') ORDER BY a.id DESC"
        : "SELECT s.*, p.product_name, p.category AS product_category, p.tracking_type FROM stock_in s JOIN stock_catalog p ON p.id = s.product_id
            WHERE s.company_code = ? AND s.quantity > 0
            AND (p.product_name LIKE ? ESCAPE '!' OR s.brand_model LIKE ? ESCAPE '!' OR s.prd_serial_number LIKE ? ESCAPE '!') ORDER BY s.id DESC";
    $rows = asset_upgrade_query($pdo, $sql, [$office, $pattern, $pattern, $pattern])->fetchAll(PDO::FETCH_ASSOC);
    if (!$old) {
        $rows = stock_rows_with_custody($pdo, $rows);
    }
    $available = [];
    $pending = [];
    foreach ($rows as $row) {
        if (count($available) < 50 && asset_upgrade_eligible_source($row, $source, $type)) {
            $available[] = asset_upgrade_source_display($row, $source);
        } elseif (!$old && count($pending) < 5
            && stock_unit_availability($row)['label'] === 'Pending Details'
            && empty($row['_has_assigned_asset'])
            && !empty($row['requisition_id'])
            && asset_upgrade_part_matches($type, $row['product_category'] ?? '', $row['product_name'] . ' ' . ($row['brand_model'] ?? ''))) {
            $pending[] = asset_upgrade_source_display($row, $source) + [
                'status' => 'pending_details',
                'requisition' => $row['requisition_id'],
            ];
        }
    }
    return [...$available, ...$pending];
}

function asset_upgrade_source(PDO $pdo, string $office, string $source, int $id, string $type, bool $lock): array
{
    if ($source === 'old') {
        $sql = 'SELECT a.*, c.slug AS product_category FROM assets a JOIN categories c ON c.id = a.category_id
            WHERE a.id = ? AND a.company_code = ? AND a.delete_flag = 0 AND a.scrap_flag = 0 AND a.transfer_flag = 0';
    } else {
        $sql = 'SELECT s.*, p.product_name, p.category AS product_category, p.tracking_type
            FROM stock_in s JOIN stock_catalog p ON p.id = s.product_id WHERE s.id = ? AND s.company_code = ?';
    }
    $row = asset_upgrade_query($pdo, $sql . ($lock ? ' FOR UPDATE' : ''), [$id, $office])->fetch(PDO::FETCH_ASSOC);
    if ($row && $source === 'new') {
        $row = stock_rows_with_custody($pdo, [$row])[0];
    }
    if (!$row || !asset_upgrade_eligible_source($row, $source, $type)) {
        throw new InvalidArgumentException('A selected component is no longer available or does not match the component type.');
    }
    return $row;
}

function asset_upgrade_current_configuration(array $asset, array $fields): array
{
    // A saved dedicated column takes precedence. Older assets still carry values only in JSON.
    $saved = array_replace($fields, array_filter($asset, static fn($value) => $value !== null));
    $aliases = [
        'nv' => ['nv', 'nvme', 'storage_nvme'],
        'ssd' => ['ssd', 'storage_ssd'],
        'hdd' => ['hdd', 'storage_hdd'],
        'gpu' => ['graphics_card', 'gpu'],
        'specification' => ['specification', 'raw_spec'],
    ];
    $read = static function (string $key) use ($saved, $aliases): string {
        foreach ($aliases[$key] ?? [$key] as $candidate) {
            if (isset($saved[$candidate]) && is_scalar($saved[$candidate])) {
                return (string)$saved[$candidate];
            }
        }
        return '';
    };
    $specs = [];
    foreach (asset_upgrade_types() as $key => [$label]) {
        $specs[$key] = $read($key);
    }
    foreach ($fields as $key => $value) {
        if (str_starts_with((string)$key, 'other_component:') && is_string($value)) {
            $specs[$key] = $value;
        }
    }
    $labels = [
        'processor' => 'Processor', 'ram' => 'RAM', 'nv' => 'NVMe', 'ssd' => 'SSD', 'hdd' => 'HDD',
        'motherboard' => 'Motherboard', 'gpu' => 'Graphics card', 'display_size' => 'Display size',
        'battery' => 'Battery', 'other' => 'Other component', 'specification' => 'Specification',
    ];
    $labels += asset_spec_fields($asset['category_slug'] ?? $asset['category_name'] ?? '');
    $configuration = [];
    foreach ($labels as $key => $label) {
        if (in_array($key, ['brand_model', 'nvme', 'graphics_card'], true)) {
            continue;
        }
        $value = $specs[$key] ?? $read($key);
        if (trim($value) !== '') {
            $configuration[] = ['label' => $label, 'value' => $value];
        }
    }
    return ['specs' => $specs, 'configuration' => $configuration];
}

function asset_upgrade_target_summary(PDO $pdo, array $asset): array
{
    $fields = asset_upgrade_fields($asset);
    $transfers = journey_custody_transfers($pdo, [(int)$asset['id']]);
    $custody = journey_current_custody($pdo, $asset, null, $transfers[(int)$asset['id']] ?? []);
    $current = asset_upgrade_current_configuration($asset, $fields);
    return [
        'id' => (int)$asset['id'], 'tag' => $asset['purbani_serial_number'] ?? '',
        'serial' => $asset['prd_serial_number'] ?? '', 'model' => $asset['brand_model'] ?: $asset['item_name'],
        'category' => $asset['category_name'], 'employee' => array_intersect_key($custody, array_flip([
            'emp_id', 'emp_name', 'emp_designation', 'emp_dept', 'emp_section', 'emp_company', 'holder_label',
        ])),
        'version' => hash('sha256', asset_upgrade_json([$asset['id'], $asset['updated_at'], $fields, $current, $custody['emp_id']])),
    ] + $current;
}

function asset_upgrade_source_details(PDO $pdo, array $row, string $source, string $type): array
{
    $fields = $source === 'old' ? asset_upgrade_fields($row) : [];
    $stockFields = $source === 'old' ? $fields : asset_upgrade_fields(['custom_fields' => $row['specification_data'] ?? '{}']);
    $specs = asset_upgrade_current_configuration($row, $stockFields)['specs'];
    // Display the received part's specification, independently of the device's configuration.
    $stockSpecification = trim($specs[$type] ?? '');
    foreach ([$stockFields['specification'] ?? null, $row['specification'] ?? null, $stockFields['raw_spec'] ?? null] as $candidate) {
        if ($stockSpecification !== '') {
            break;
        }
        if (is_scalar($candidate)) {
            $stockSpecification = trim((string)$candidate);
        }
    }
    $receipt = $source === 'old' ? asset_upgrade_old_receipt($pdo, $row, $fields) : $row;
    $details = asset_upgrade_procurement($pdo, $receipt, $fields);
    if (!$details['requisition_id'] && $pdo instanceof CentralizedPDOWrapper) {
        $details = array_replace($details, $pdo->assetUpgradeOriginIdentifiers($row['company_code'], $source, (int)$row['id']));
    }
    return asset_upgrade_source_display($row, $source) + ['stock_specification' => $stockSpecification] + $details;
}

function asset_upgrade_positive_id($value): int
{
    return is_scalar($value) ? (int)filter_var($value, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1, 'max_range' => 2147483647]]) : 0;
}

function asset_upgrade_plan(PDO $pdo, string $office, array $input, bool $lock = false): array
{
    $targetId = asset_upgrade_positive_id($input['asset_id'] ?? null);
    $timezone = new DateTimeZone('Asia/Dhaka');
    $performed = is_string($input['performed_at'] ?? null) ? $input['performed_at'] : '';
    $when = DateTimeImmutable::createFromFormat('!Y-m-d\TH:i', $performed, $timezone);
    $note = is_string($input['note'] ?? null) ? trim($input['note']) : '';
    $lines = $input['lines'] ?? null;
    if (!$targetId || !$when || $when->format('Y-m-d\TH:i') !== $performed || $when > new DateTimeImmutable('now', $timezone)
        || mb_strlen($note) > 1000 || !is_array($lines) || !$lines || count($lines) > 20) {
        throw new InvalidArgumentException('Select a device, a valid date/time and one to twenty components.');
    }
    $asset = asset_upgrade_target($pdo, $office, $targetId, $lock);
    $previous = asset_upgrade_query($pdo, 'SELECT MAX(performed_at) FROM asset_upgrades WHERE target_asset_id = ?', [$targetId])->fetchColumn();
    if ($previous && $when->format('Y-m-d H:i:s') < $previous) {
        throw new InvalidArgumentException('The work time cannot precede the latest recorded upgrade for this device.');
    }
    $target = asset_upgrade_target_summary($pdo, $asset);
    $changes = [];
    $requests = [];
    foreach ($lines as $line) {
        $type = $line['type'] ?? '';
        $source = $line['source'] ?? '';
        $id = asset_upgrade_positive_id($line['id'] ?? null);
        $quantity = asset_upgrade_positive_id($line['quantity'] ?? null);
        $after = is_string($line['after'] ?? null) ? trim($line['after']) : '';
        if (!is_string($type) || !isset(asset_upgrade_types()[$type]) || !in_array($source, ['new', 'old'], true)
            || !$id || !$quantity || $after === '' || mb_strlen($after) > 255 || ($source === 'old' && $id === $targetId)) {
            throw new InvalidArgumentException('Each component needs a valid stock record, quantity and final specification.');
        }
        $before = trim($target['specs'][$type]);
        if ($before === $after || (isset($changes[$type]) && $changes[$type] !== $after)) {
            throw new InvalidArgumentException('Use one consistent final specification per component type, different from the current value.');
        }
        $changes[$type] = $after;
        $key = "$source:$id";
        if (isset($requests[$key])) {
            throw new InvalidArgumentException('Use one line per stock record. Set the total quantity on that line.');
        }
        $requests[$key] = compact('source', 'id', 'type', 'quantity', 'before', 'after');
    }
    ksort($requests);
    $parts = [];
    foreach ($requests as $request) {
        $row = asset_upgrade_source($pdo, $office, $request['source'], $request['id'], $request['type'], $lock);
        $display = asset_upgrade_source_display($row, $request['source']);
        $limit = $display['serial'] !== '' || $request['source'] === 'old' ? 1 : $display['available'];
        if ($request['quantity'] > min($limit, $display['available'])) {
            throw new InvalidArgumentException('The selected component quantity is no longer available.');
        }
        $parts[] = $request + ['details' => asset_upgrade_source_details($pdo, $row, $request['source'], $request['type']), 'row' => $row];
    }
    return ['target' => $target, 'asset' => $asset, 'parts' => $parts, 'changes' => $changes, 'note' => $note,
        'performed_at' => $when->format('Y-m-d H:i:s'), 'office' => $office];
}

function asset_upgrade_preview_data(array $plan): array
{
    unset($plan['asset']);
    foreach ($plan['parts'] as &$part) {
        unset($part['row']);
    }
    return $plan;
}

function asset_upgrade_preview_token(array $plan, string $secret): string
{
    return hash_hmac('sha256', asset_upgrade_json(asset_upgrade_preview_data($plan)), $secret);
}

function asset_upgrade_require_innodb(PDO $pdo): void
{
    $engines = $pdo->query("SELECT TABLE_NAME, ENGINE FROM information_schema.TABLES
        WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME IN
        ('assets', 'stock_in', 'stock_out', 'branch_stocks', 'asset_upgrades', 'asset_upgrade_components')")
        ->fetchAll(PDO::FETCH_KEY_PAIR);
    if (count($engines) !== 6 || count(array_filter($engines, static fn($engine) => strcasecmp($engine ?? '', 'InnoDB') === 0)) !== 6) {
        throw new RuntimeException('Asset upgrades require the upgrade and stock tables to use InnoDB. Contact your administrator.');
    }
}

function asset_upgrade_consume(PDO $pdo, string $office, array $part, int $upgradeId, array $plan): ?int
{
    $row = $part['row'];
    $id = $part['id'];
    $quantity = $part['quantity'];
    if ($part['source'] === 'old') {
        require_once __DIR__ . '/old_stock_ledger_helper.php';
        $fields = asset_upgrade_fields($row);
        $fields['return_stock']['state'] = 'installed_component';
        $fields['return_stock']['upgrade_id'] = $upgradeId;
        $fields['return_stock']['installed_in_asset_id'] = $plan['target']['id'];
        $fields['allocation_scope'] = 'stock';
        asset_upgrade_query($pdo, "UPDATE assets SET custom_fields = ?, present_condition = 'Installed Component', updated_at = NOW()
            WHERE id = ? AND company_code = ?", [asset_upgrade_json($fields), $id, $office]);
        if (old_stock_ledger_installed($pdo)) {
            old_stock_ledger_save($pdo, $id, (int)$row['category_id'], $office, $fields['return_stock']);
        }
        return null;
    }

    $product = (int)$row['product_id'];
    $remaining = (int)$row['quantity'] - $quantity;
    $price = $part['details']['unit_price'] ?? $row['unit_price'];
    $checks = [
        ["UPDATE stock_in SET quantity = ?, present_status = ?, unit_price = ? WHERE id = ? AND company_code = ? AND quantity = ?",
            [$remaining, $remaining ? 'In Stock' : 'Assigned', $price, $id, $office, (int)$row['quantity']]],
        ['UPDATE branch_stocks SET current_stock = current_stock - ? WHERE product_id = ? AND company_name = ? AND current_stock >= ?',
            [$quantity, $product, $office, $quantity]],
    ];
    foreach ($checks as [$sql, $params]) {
        if (asset_upgrade_query($pdo, $sql, $params)->rowCount() !== 1) {
            throw new RuntimeException('The selected stock balances do not agree. No upgrade was recorded.');
        }
    }
    asset_upgrade_query($pdo, 'INSERT INTO stock_out (product_id, quantity, out_date, emp_id, remarks, company_code) VALUES (?, ?, ?, ?, ?, ?)',
        [$product, $quantity, substr($plan['performed_at'], 0, 10), $plan['target']['employee']['emp_id'] ?: 'N/A',
            "Asset Upgrade #$upgradeId | Tag: " . $plan['target']['tag'] . " | Stock In #$id", $office]);
    return (int)$pdo->lastInsertId();
}

function asset_upgrade_save_specs(PDO $pdo, array $asset, array $changes, string $office): void
{
    if (isset($changes['gpu'])) {
        $changes['graphics_card'] = $changes['gpu'];
    }
    $assignments = ['custom_fields = ?', 'updated_at = NOW()'];
    $params = [asset_upgrade_json(array_replace(asset_upgrade_fields($asset), $changes))];
    $columns = $pdo->query('SHOW COLUMNS FROM assets')->fetchAll(PDO::FETCH_ASSOC);
    foreach ($columns as $column) {
        $key = $column['Field'];
        if (isset($changes[$key]) && stripos($column['Extra'], 'GENERATED') === false) {
            $assignments[] = "`$key` = ?";
            $params[] = $changes[$key];
        }
    }
    $params[] = $asset['id'];
    $params[] = $office;
    asset_upgrade_query($pdo, 'UPDATE assets SET ' . implode(', ', $assignments) . ' WHERE id = ? AND company_code = ?', $params);
}

function asset_upgrade_confirm(PDO $pdo, string $office, array $input, string $employee, string $secret, ?string $approvedSnapshot = null): int
{
    $requestKey = $input['request_key'] ?? '';
    $token = $input['preview_token'] ?? '';
    if (!is_string($requestKey) || !preg_match('/^[a-f0-9]{40}$/D', $requestKey) || ($approvedSnapshot === null && (!is_string($token) || $token === ''))) {
        throw new InvalidArgumentException('Preview the upgrade before confirming.');
    }
    asset_upgrade_require_innodb($pdo);
    $existing = static fn() => asset_upgrade_query($pdo, 'SELECT id FROM asset_upgrades WHERE request_key = ? AND company_code = ? AND recorded_by = ?',
        [$requestKey, $office, $employee])->fetchColumn();
    if ($id = $existing()) {
        return (int)$id;
    }
    $own = !$pdo->inTransaction();
    if ($own) $pdo->beginTransaction();
    try {
        $plan = asset_upgrade_plan($pdo, $office, $input, true);
        $valid = $approvedSnapshot === null ? hash_equals(asset_upgrade_preview_token($plan, $secret), $token)
            : hash_equals($approvedSnapshot, hash('sha256', asset_upgrade_json(asset_upgrade_preview_data($plan))));
        if (!$valid) {
            throw new InvalidArgumentException('Asset details or stock changed. Review a fresh preview before confirming.');
        }
        $target = $plan['target'];
        $now = (new DateTimeImmutable('now', new DateTimeZone('Asia/Dhaka')))->format('Y-m-d H:i:s');
        asset_upgrade_query($pdo, 'INSERT INTO asset_upgrades (company_code, target_asset_id, target_tag, target_serial, target_model,
            employee_id, employee_snapshot, performed_at, recorded_at, recorded_by, note, request_key)
            VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)', [$office, $target['id'], $target['tag'], $target['serial'], $target['model'] ?? '',
            $target['employee']['emp_id'], asset_upgrade_json($target['employee']), $plan['performed_at'], $now, $employee, $plan['note'], $requestKey]);
        $id = (int)$pdo->lastInsertId();
        foreach ($plan['parts'] as $part) {
            $out = asset_upgrade_consume($pdo, $office, $part, $id, $plan);
            $data = $part['details'];
            asset_upgrade_query($pdo, 'INSERT INTO asset_upgrade_components (upgrade_id, component_type, before_spec, after_spec,
                source_type, source_id, quantity, stock_out_id, original_stock_in_id, requisition_id, requisition_item_id,
                vendor_receipt_id, invoice_id, source_snapshot) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)',
                [$id, $part['type'], $part['before'], $part['after'], $part['source'], $part['id'], $part['quantity'], $out,
                    $data['original_stock_in_id'], $data['requisition_id'], $data['requisition_item_id'], $data['vendor_receipt_id'],
                    $data['invoice_id'], asset_upgrade_json($data)]);
            $upgradeComponentId = (int)$pdo->lastInsertId();
            if (!function_exists('asset_exchange_record_upgrade_install') && is_file(__DIR__ . '/asset_exchange_helper.php')) {
                require_once __DIR__ . '/asset_exchange_helper.php';
            }
            if (function_exists('asset_exchange_record_upgrade_install')) {
                asset_exchange_record_upgrade_install($pdo, $office, $id, $upgradeComponentId, $part, $plan, $employee, $now);
            }
        }
        asset_upgrade_save_specs($pdo, $plan['asset'], $plan['changes'], $office);
        require_once __DIR__ . '/asset_qr_helper.php';
        asset_qr_record_upgrade($pdo, $plan['asset'], $id, $employee, $now);
        if ($own) $pdo->commit();
        return $id;
    } catch (Throwable $error) {
        if (!$own) throw $error;
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        if ($id = $existing()) {
            return (int)$id;
        }
        throw $error;
    }
}

function asset_upgrade_history(PDO $pdo, string $office, array $filters): array
{
    $where = 'u.company_code = ?';
    $params = [$office];
    foreach (['asset' => '(u.target_tag LIKE ? ESCAPE \'!\' OR u.target_serial LIKE ? ESCAPE \'!\')', 'employee' => 'u.employee_id = ?',
        'date' => 'DATE(u.performed_at) = ?', 'requisition' => "EXISTS (SELECT 1 FROM asset_upgrade_components p
            WHERE p.upgrade_id = u.id AND p.requisition_id LIKE ? ESCAPE '!')"] as $key => $condition) {
        $value = is_string($filters[$key] ?? null) ? trim($filters[$key]) : '';
        if ($value === '') {
            continue;
        }
        $where .= " AND $condition";
        $params[] = in_array($key, ['asset', 'requisition'], true) ? asset_upgrade_like($value) : $value;
        if ($key === 'asset') {
            $params[] = asset_upgrade_like($value);
        }
    }
    $page = max(1, min(10000, asset_upgrade_positive_id($filters['page'] ?? 1)));
    $offset = ($page - 1) * 30;
    return asset_upgrade_query($pdo, "SELECT u.id, u.target_tag, u.target_model, u.employee_id, u.employee_snapshot,
        u.company_code, u.performed_at FROM asset_upgrades u WHERE $where
        ORDER BY u.performed_at DESC, u.id DESC LIMIT 31 OFFSET $offset", $params)->fetchAll(PDO::FETCH_ASSOC);
}
