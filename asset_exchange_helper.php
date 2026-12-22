<?php

require_once __DIR__ . '/asset_upgrade_helper.php';

function asset_exchange_install_schema(PDO $pdo): void
{
    foreach (explode(';', file_get_contents(__DIR__ . '/database/migrations/asset_component_exchange.sql')) as $sql) {
        if (trim($sql) !== '') {
            $pdo->exec($sql);
        }
    }
}

function asset_exchange_tables_exist(PDO $pdo): bool
{
    $tables = $pdo->query("SELECT TABLE_NAME FROM information_schema.TABLES
        WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME IN ('asset_components', 'asset_exchange_batches', 'asset_component_events')")
        ->fetchAll(PDO::FETCH_COLUMN);
    return count($tables) === 3;
}

function asset_exchange_require_innodb(PDO $pdo): void
{
    $engines = $pdo->query("SELECT TABLE_NAME, ENGINE FROM information_schema.TABLES
        WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME IN
        ('assets', 'scrap', 'asset_components', 'asset_exchange_batches', 'asset_component_events')")
        ->fetchAll(PDO::FETCH_KEY_PAIR);
    if (count($engines) !== 5 || count(array_filter($engines, static fn($engine) => strcasecmp($engine ?? '', 'InnoDB') === 0)) !== 5) {
        throw new RuntimeException('Component exchange requires the asset, scrap, and component exchange tables to use InnoDB.');
    }
}

function asset_exchange_event_types(): array
{
    return [
        'transfer_to_device' => 'Transfer to Device',
        'old_stock_in' => 'Old Stock In',
        'scrap' => 'Scrap',
    ];
}

function asset_exchange_has_custom_type_names(PDO $pdo): bool
{
    static $checked;
    $checked ??= new WeakMap();
    return $checked[$pdo] ??= (bool)$pdo->query("SELECT 1 FROM information_schema.COLUMNS
        WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='asset_components' AND COLUMN_NAME='component_type_name'")->fetchColumn();
}

function asset_exchange_component_type_label(array $row): string
{
    $type = (string)$row['component_type'];
    return ($type === 'other' ? ($row['component_type_name'] ?? '') : '') ?: (asset_upgrade_types()[$type][0] ?? strtoupper($type));
}

function asset_exchange_type_short_code(string $type): string
{
    return match ($type) {
        'ram' => 'RAM',
        'nv' => 'NVME',
        'ssd' => 'SSD',
        'hdd' => 'HDD',
        'processor' => 'CPU',
        'gpu' => 'GPU',
        'battery' => 'BAT',
        default => 'CMP',
    };
}

function asset_exchange_categories(PDO $pdo): array
{
    return asset_upgrade_query(
        $pdo,
        "SELECT id, name, slug FROM categories WHERE status = 'active' ORDER BY name ASC"
    )->fetchAll(PDO::FETCH_ASSOC);
}

function asset_exchange_accessories_category_id(PDO $pdo): int
{
    $id = asset_upgrade_query(
        $pdo,
        "SELECT id FROM categories WHERE slug IN ('accessories_and_others', 'accessories', 'components') ORDER BY id ASC LIMIT 1"
    )->fetchColumn();
    if ($id) {
        return (int)$id;
    }
    $fallback = asset_upgrade_query($pdo, "SELECT id FROM categories WHERE status = 'active' ORDER BY id ASC LIMIT 1")->fetchColumn();
    if (!$fallback) {
        throw new RuntimeException('No active category is configured for Old Stock In components.');
    }
    return (int)$fallback;
}

function asset_exchange_devices(PDO $pdo, string $office, int $categoryId, string $term = '', int $excludeAssetId = 0): array
{
    if ($categoryId <= 0) {
        return [];
    }
    require_once __DIR__ . '/asset_category_search.php';

    $where = 'a.company_code = ? AND a.category_id = ? AND a.delete_flag = 0 AND a.scrap_flag = 0 AND a.transfer_flag = 0';
    $params = [$office, $categoryId];
    if ($excludeAssetId > 0) {
        $where .= ' AND a.id <> ?';
        $params[] = $excludeAssetId;
    }
    $term = trim($term);
    if ($term !== '') {
        $pattern = asset_category_search_pattern($term);
        $looseName = asset_employee_name_pattern($term);
        $ids = preg_match('/^[0-9]{1,10}$/D', $term) && (int)$term > 0
            ? array_column(employee_device_report($pdo, ltrim($term, '0'), $office)['devices'], 'id')
            : [];
        $conditions = [
            "CONVERT(CAST(a.purbani_serial_number AS CHAR) USING utf8mb4) COLLATE utf8mb4_unicode_ci LIKE ? ESCAPE '!'",
            "CONVERT(CAST(a.prd_serial_number AS CHAR) USING utf8mb4) COLLATE utf8mb4_unicode_ci LIKE ? ESCAPE '!'",
            "CAST(a.serial_no AS CHAR) LIKE ? ESCAPE '!'",
            "CONVERT(CAST(a.brand_model AS CHAR) USING utf8mb4) COLLATE utf8mb4_unicode_ci LIKE ? ESCAPE '!'",
            "CONVERT(CAST(a.item_name AS CHAR) USING utf8mb4) COLLATE utf8mb4_unicode_ci LIKE ? ESCAPE '!'",
            "CONVERT(CAST(a.unique_code AS CHAR) USING utf8mb4) COLLATE utf8mb4_unicode_ci LIKE ? ESCAPE '!'",
        ];
        $params = [...$params, $pattern, $pattern, $pattern, $pattern, $pattern, $pattern];

        foreach (['existing_user', 'existing_user_name', 'purchased_for_user', 'purchase_for'] as $jsonNameKey) {
            $expr = "REPLACE(COALESCE(JSON_UNQUOTE(JSON_EXTRACT(a.custom_fields, '$.{$jsonNameKey}')), ''), '.', ' ')";
            $conditions[] = "CONVERT({$expr} USING utf8mb4) COLLATE utf8mb4_unicode_ci LIKE ? ESCAPE '!'";
            $params[] = $looseName;
        }
        foreach (['existing_user_id', 'purchased_for_user_id', 'user_id'] as $jsonIdKey) {
            $expr = "COALESCE(JSON_UNQUOTE(JSON_EXTRACT(a.custom_fields, '$.{$jsonIdKey}')), '')";
            $conditions[] = "{$expr} LIKE ? ESCAPE '!'";
            $params[] = $pattern;
        }
        $conditions[] = "CAST(COALESCE(a.emp_id, '') AS CHAR) LIKE ? ESCAPE '!'";
        $params[] = $pattern;

        // Also resolve matching employee IDs from employee_info directory for this office
        require_once __DIR__ . '/employee_lookup_helper.php';
        $aliases = employee_company_aliases($office);
        if ($aliases) {
            $aliasPlaceholders = implode(',', array_fill(0, count($aliases), '?'));
            if (ctype_digit($term)) {
                $empSql = "SELECT CAST(emp_id AS CHAR) FROM employee_info WHERE TRIM(company) IN ({$aliasPlaceholders}) AND CAST(emp_id AS CHAR) LIKE ? ESCAPE '!' LIMIT 50";
                $matchedEmpIds = asset_upgrade_query($pdo, $empSql, [...$aliases, $pattern])->fetchAll(PDO::FETCH_COLUMN);
            } else {
                $empSql = "SELECT CAST(emp_id AS CHAR) FROM employee_info WHERE TRIM(company) IN ({$aliasPlaceholders}) AND CONVERT(REPLACE(name, '.', ' ') USING utf8mb4) COLLATE utf8mb4_unicode_ci LIKE ? ESCAPE '!' LIMIT 50";
                $matchedEmpIds = asset_upgrade_query($pdo, $empSql, [...$aliases, $looseName])->fetchAll(PDO::FETCH_COLUMN);
            }
            if ($matchedEmpIds) {
                $empIn = implode(',', array_fill(0, count($matchedEmpIds), '?'));
                foreach (['existing_user_id', 'purchased_for_user_id', 'user_id'] as $jsonIdKey) {
                    $conditions[] = "TRIM(COALESCE(JSON_UNQUOTE(JSON_EXTRACT(a.custom_fields, '$.{$jsonIdKey}')), '')) IN ({$empIn})";
                    $params = [...$params, ...$matchedEmpIds];
                }
            }
        }

        if ($ids) {
            $conditions[] = 'a.id IN (' . implode(',', array_fill(0, count($ids), '?')) . ')';
            $params = [...$params, ...$ids];
        }

        $where .= ' AND (' . implode(' OR ', $conditions) . ')';
    }
    $rows = asset_upgrade_query(
        $pdo,
        "SELECT a.*, c.name AS category_name, c.slug AS category_slug
         FROM assets a JOIN categories c ON c.id = a.category_id
         WHERE {$where}
         ORDER BY a.purbani_serial_number ASC, a.id DESC LIMIT 100",
        $params
    )->fetchAll(PDO::FETCH_ASSOC);

    return array_values(array_map(static function (array $row): array {
        $fields = asset_upgrade_fields($row);
        $holder = trim((string)($fields['existing_user_name'] ?? $fields['existing_user'] ?? ''));
        $holderId = trim((string)($fields['existing_user_id'] ?? $fields['user_id'] ?? ''));
        return [
            'id' => (int)$row['id'],
            'tag' => (string)($row['purbani_serial_number'] ?? ''),
            'serial' => (string)($row['prd_serial_number'] ?? ''),
            'model' => (string)($row['brand_model'] ?: $row['item_name'] ?: ''),
            'category' => (string)$row['category_name'],
            'holder' => $holder,
            'holder_id' => $holderId,
        ];
    }, array_filter($rows, 'asset_upgrade_allowed_target')));
}

function asset_exchange_installed_components(PDO $pdo, string $office, int $assetId): array
{
    if (!asset_exchange_tables_exist($pdo)) {
        return [];
    }
    $rows = asset_upgrade_query(
        $pdo,
        "SELECT c.*,
                oa.purbani_serial_number AS origin_asset_tag,
                (SELECT COUNT(*) FROM asset_component_events e WHERE e.component_id = c.id) AS event_count,
                (SELECT e.from_asset_tag FROM asset_component_events e
                 WHERE e.component_id = c.id AND e.event_type = 'transfer_to_device' AND e.to_asset_id = c.current_asset_id
                 ORDER BY e.performed_at DESC, e.id DESC LIMIT 1) AS last_from_tag
         FROM asset_components c
         LEFT JOIN assets oa ON oa.id = c.origin_asset_id
         WHERE c.company_code = ? AND c.current_asset_id = ? AND c.current_status = 'installed'
         ORDER BY c.component_type ASC, c.id ASC",
        [$office, $assetId]
    )->fetchAll(PDO::FETCH_ASSOC);

    return array_map(static function (array $row): array {
        $type = (string)$row['component_type'];
        return [
            'id' => (int)$row['id'],
            'component_code' => (string)$row['component_code'],
            'id_source' => (string)$row['id_source'],
            'component_type' => $type,
            'component_type_name' => (string)($row['component_type_name'] ?? ''),
            'component_type_label' => asset_exchange_component_type_label($row),
            'brand_model' => (string)$row['brand_model'],
            'spec_label' => (string)$row['spec_label'],
            'serial_number' => (string)$row['serial_number'],
            'origin_type' => (string)$row['origin_type'],
            'origin_asset_tag' => (string)($row['origin_asset_tag'] ?? ''),
            'last_from_tag' => (string)($row['last_from_tag'] ?? ''),
            'event_count' => (int)$row['event_count'],
        ];
    }, $rows);
}

function asset_exchange_device_details(PDO $pdo, string $office, int $assetId): array
{
    $asset = asset_upgrade_target($pdo, $office, $assetId);
    $summary = asset_upgrade_target_summary($pdo, $asset);
    $summary['category_id'] = (int)$asset['category_id'];
    $summary['installed_components'] = asset_exchange_installed_components($pdo, $office, $assetId);
    return $summary;
}

function asset_exchange_generate_component_code(PDO $pdo, string $office, array $sourceAsset, string $type, bool $lock = false): string
{
    $rawTag = strtoupper(trim((string)($sourceAsset['purbani_serial_number'] ?? '')));
    $cleanTag = preg_replace('/[^A-Z0-9_-]+/', '-', $rawTag) ?? '';
    $cleanTag = trim($cleanTag, '-');
    if ($cleanTag === '') {
        $cleanTag = strtoupper($office) . '-AST' . (int)$sourceAsset['id'];
    }
    $shortType = asset_exchange_type_short_code($type);
    $prefix = $cleanTag . '-' . $shortType . '-';
    $sql = "SELECT component_code FROM asset_components WHERE component_code LIKE ? ESCAPE '!'" . ($lock ? ' FOR UPDATE' : '');
    $existing = asset_upgrade_query($pdo, $sql, [asset_upgrade_like($prefix)])->fetchAll(PDO::FETCH_COLUMN);
    $maxSeq = 0;
    foreach ($existing as $code) {
        if (str_starts_with((string)$code, $prefix)) {
            $suffix = substr((string)$code, strlen($prefix));
            if (ctype_digit($suffix)) {
                $maxSeq = max($maxSeq, (int)$suffix);
            }
        }
    }
    $seq = $maxSeq + 1;
    return $prefix . str_pad((string)$seq, 2, '0', STR_PAD_LEFT);
}

function asset_exchange_preview_data(array $plan): array
{
    $clean = [
        'office' => $plan['office'],
        'performed_at' => $plan['performed_at'],
        'note' => $plan['note'],
        'source' => $plan['source'],
        'events' => [],
    ];
    foreach ($plan['events'] as $event) {
        $clean['events'][] = [
            'event_type' => $event['event_type'],
            'event_label' => $event['event_label'],
            'component_id' => $event['component_id'],
            'component_code_preview' => $event['component_code_preview'],
            'id_source' => $event['id_source'],
            'component_type' => $event['component_type'],
            'component_type_label' => $event['component_type_label'],
            'spec_label' => $event['spec_label'],
            'brand_model' => $event['brand_model'],
            'serial_number' => $event['serial_number'],
            'from_before_spec' => $event['from_before_spec'],
            'from_after_spec' => $event['from_after_spec'],
            'to_target' => $event['to_target'],
            'to_before_spec' => $event['to_before_spec'],
            'to_after_spec' => $event['to_after_spec'],
            'condition_label' => $event['condition_label'],
            'location' => $event['location'],
            'reason' => $event['reason'],
        ];
    }
    return $clean;
}

function asset_exchange_preview_token(array $plan, string $secret): string
{
    return hash_hmac('sha256', asset_upgrade_json(asset_exchange_preview_data($plan)), $secret);
}

function asset_exchange_plan(PDO $pdo, string $office, array $input, bool $lock = false): array
{
    $sourceId = asset_upgrade_positive_id($input['source_asset_id'] ?? null);
    $timezone = new DateTimeZone('Asia/Dhaka');
    $performed = is_string($input['performed_at'] ?? null) ? $input['performed_at'] : '';
    $when = DateTimeImmutable::createFromFormat('!Y-m-d\TH:i', $performed, $timezone);
    $note = is_string($input['note'] ?? null) ? trim($input['note']) : '';
    $rawEvents = $input['events'] ?? null;

    if (
        !$sourceId || !$when || $when->format('Y-m-d\TH:i') !== $performed
        || $when > new DateTimeImmutable('now', $timezone)
        || mb_strlen($note) > 1000
        || !is_array($rawEvents) || !$rawEvents || count($rawEvents) > 20
    ) {
        throw new InvalidArgumentException('Select a source device, a valid Dhaka date/time, and 1 to 20 component events.');
    }

    $eventTypes = asset_exchange_event_types();
    $componentTypes = asset_upgrade_types();

    // Collect all asset IDs and component IDs to lock deterministically
    $assetIds = [$sourceId];
    $compIds = [];
    foreach ($rawEvents as $raw) {
        if (!is_array($raw)) {
            throw new InvalidArgumentException('Invalid event payload.');
        }
        $toId = asset_upgrade_positive_id($raw['to_asset_id'] ?? null);
        if ($toId > 0) {
            $assetIds[] = $toId;
        }
        $cid = asset_upgrade_positive_id($raw['component_id'] ?? null);
        if ($cid > 0) {
            $compIds[] = $cid;
        }
    }
    $assetIds = array_values(array_unique($assetIds));
    sort($assetIds);
    $compIds = array_values(array_unique($compIds));
    sort($compIds);

    $loadedAssets = [];
    $loadedSummaries = [];
    foreach ($assetIds as $aid) {
        $asset = asset_upgrade_target($pdo, $office, $aid, $lock);
        $loadedAssets[$aid] = $asset;
        $loadedSummaries[$aid] = asset_upgrade_target_summary($pdo, $asset);
    }

    $loadedComponents = [];
    foreach ($compIds as $cid) {
        $sql = 'SELECT * FROM asset_components WHERE id = ? AND company_code = ?' . ($lock ? ' FOR UPDATE' : '');
        $comp = asset_upgrade_query($pdo, $sql, [$cid, $office])->fetch(PDO::FETCH_ASSOC);
        if (!$comp || $comp['current_status'] !== 'installed' || (int)$comp['current_asset_id'] !== $sourceId) {
            throw new InvalidArgumentException('One of the selected tracked components is no longer installed on this source device.');
        }
        $loadedComponents[$cid] = $comp;
    }

    $sourceAsset = $loadedAssets[$sourceId];
    $sourceSummary = $loadedSummaries[$sourceId];
    $seenComponentIds = [];
    $specChangesByAsset = []; // [asset_id][component_type] => after_spec
    $plannedEvents = [];
    $previewCounters = [];

    foreach ($rawEvents as $raw) {
        $eventType = is_string($raw['event_type'] ?? null) ? trim($raw['event_type']) : '';
        if (!isset($eventTypes[$eventType])) {
            throw new InvalidArgumentException('Choose a valid event type (Transfer to Device, Old Stock In, or Scrap).');
        }

        $compId = asset_upgrade_positive_id($raw['component_id'] ?? null);
        $existingComp = null;
        if ($compId > 0) {
            if (isset($seenComponentIds[$compId])) {
                throw new InvalidArgumentException('The same tracked component cannot be selected twice in one exchange.');
            }
            $seenComponentIds[$compId] = true;
            $existingComp = $loadedComponents[$compId];
            $compType = (string)$existingComp['component_type'];
            $specLabel = trim((string)($raw['spec_label'] ?? '')) ?: (string)$existingComp['spec_label'];
            $brandModel = trim((string)($raw['brand_model'] ?? '')) ?: (string)$existingComp['brand_model'];
            $serialNumber = trim((string)($raw['serial_number'] ?? '')) ?: (string)$existingComp['serial_number'];
            $componentCodePreview = (string)$existingComp['component_code'];
            $idSource = (string)$existingComp['id_source'];
        } else {
            $compType = is_string($raw['component_type'] ?? null) ? trim($raw['component_type']) : '';
            if (!isset($componentTypes[$compType])) {
                throw new InvalidArgumentException('Choose a valid component type.');
            }
            $specLabel = trim((string)($raw['spec_label'] ?? ''));
            $brandModel = trim((string)($raw['brand_model'] ?? ''));
            $serialNumber = trim((string)($raw['serial_number'] ?? ''));
            if ($specLabel === '') {
                throw new InvalidArgumentException('Enter the component specification being removed or transferred.');
            }
            // Preview what parent-derived ID will be generated
            $basePreview = asset_exchange_generate_component_code($pdo, $office, $sourceAsset, $compType, false);
            $offset = $previewCounters[$compType] ?? 0;
            $previewCounters[$compType] = $offset + 1;
            if ($offset > 0 && preg_match('/^(.*-)(\d+)$/', $basePreview, $m)) {
                $componentCodePreview = $m[1] . str_pad((string)((int)$m[2] + $offset), 2, '0', STR_PAD_LEFT);
            } else {
                $componentCodePreview = $basePreview;
            }
            $idSource = 'parent_generated';
        }

        if (mb_strlen($specLabel) > 255 || mb_strlen($brandModel) > 255 || mb_strlen($serialNumber) > 191) {
            throw new InvalidArgumentException('Component specification, brand/model, or serial number exceeds maximum length.');
        }

        $typeName = '';
        if ($compType === 'other') {
            $name = $existingComp['component_type_name'] ?? '';
            if ($name === '') $name = $raw['component_type_name'] ?? '';
            $typeName = is_string($name) ? trim($name) : '';
            if ($typeName === '' || mb_strlen($typeName) > 100 || preg_match('/[[:cntrl:]]/u', $typeName)) {
                throw new InvalidArgumentException('Enter an Other component type name of up to 100 characters.');
            }
            if (!asset_exchange_has_custom_type_names($pdo)) {
                throw new RuntimeException('Apply the Component Exchange schema update before saving a custom component type.');
            }
        }
        $specKey = $typeName !== '' ? 'other_component:' . mb_strtolower($typeName) : $compType;
        $fromBefore = trim((string)($sourceSummary['specs'][$specKey] ?? ''));
        $fromAfter = trim((string)($raw['from_after_spec'] ?? ''));
        if ($fromAfter === '' || mb_strlen($fromAfter) > 255) {
            throw new InvalidArgumentException('Enter the updated final specification for the source device.');
        }
        if (isset($specChangesByAsset[$sourceId][$specKey]) && $specChangesByAsset[$sourceId][$specKey] !== $fromAfter) {
            throw new InvalidArgumentException('Use one consistent final specification per component type on the source device.');
        }
        $specChangesByAsset[$sourceId][$specKey] = $fromAfter;

        $toTarget = null;
        $toAsset = null;
        $toBefore = '';
        $toAfter = '';
        $conditionLabel = '';
        $location = '';
        $reason = trim((string)($raw['reason'] ?? ''));
        if (mb_strlen($reason) > 500) {
            throw new InvalidArgumentException('Event reason/note must be within 500 characters.');
        }

        if ($eventType === 'transfer_to_device') {
            $toId = asset_upgrade_positive_id($raw['to_asset_id'] ?? null);
            if (!$toId || $toId === $sourceId) {
                throw new InvalidArgumentException('Select a different target device in this office for component transfer.');
            }
            $toAsset = $loadedAssets[$toId];
            $toTarget = $loadedSummaries[$toId];
            $toBefore = trim((string)($toTarget['specs'][$specKey] ?? ''));
            $toAfter = trim((string)($raw['to_after_spec'] ?? ''));
            if ($toAfter === '' || mb_strlen($toAfter) > 255) {
                throw new InvalidArgumentException('Enter the updated final specification for the destination device.');
            }
            if (isset($specChangesByAsset[$toId][$specKey]) && $specChangesByAsset[$toId][$specKey] !== $toAfter) {
                throw new InvalidArgumentException('Use one consistent final specification per component type on the destination device.');
            }
            $specChangesByAsset[$toId][$specKey] = $toAfter;
            $conditionLabel = 'Working';
        } elseif ($eventType === 'old_stock_in') {
            $conditionLabel = trim((string)($raw['condition'] ?? 'Working'));
            if (!in_array($conditionLabel, ['Working', 'Needs Repair'], true)) {
                throw new InvalidArgumentException('Choose Working or Needs Repair for Old Stock In.');
            }
            $location = trim((string)($raw['location'] ?? '')) ?: 'IT Store';
            if (mb_strlen($location) > 150) {
                throw new InvalidArgumentException('Stock location must be within 150 characters.');
            }
        } else {
            // scrap
            $conditionLabel = trim((string)($raw['condition'] ?? '')) ?: 'Faulty / Scrap';
            if (mb_strlen($conditionLabel) > 64) {
                throw new InvalidArgumentException('Condition label must be within 64 characters.');
            }
        }

        $plannedEvents[] = [
            'event_type' => $eventType,
            'event_label' => $eventTypes[$eventType],
            'component_id' => $compId ?: null,
            'existing_component' => $existingComp,
            'component_code_preview' => $componentCodePreview,
            'id_source' => $idSource,
            'component_type' => $compType,
            'component_type_name' => $typeName,
            'component_type_label' => $typeName ?: $componentTypes[$compType][0],
            'spec_label' => $specLabel,
            'brand_model' => $brandModel,
            'serial_number' => $serialNumber,
            'from_before_spec' => $fromBefore,
            'from_after_spec' => $fromAfter,
            'to_asset' => $toAsset,
            'to_target' => $toTarget,
            'to_before_spec' => $toBefore,
            'to_after_spec' => $toAfter,
            'condition_label' => $conditionLabel,
            'location' => $location,
            'reason' => $reason,
        ];
    }

    return [
        'office' => $office,
        'performed_at' => $when->format('Y-m-d H:i:s'),
        'note' => $note,
        'source' => $sourceSummary,
        'source_asset' => $sourceAsset,
        'assets' => $loadedAssets,
        'events' => $plannedEvents,
        'spec_changes' => $specChangesByAsset,
    ];
}

function asset_exchange_upsert_old_stock_asset(
    PDO $pdo,
    string $office,
    array $component,
    array $event,
    array $sourceSummary,
    string $performedAt,
    string $operator
): int {
    require_once __DIR__ . '/old_stock_ledger_helper.php';
    $state = $event['condition_label'] === 'Working' ? 'available' : 'repair';
    $type = $event['component_type'];
    $typeLabel = $event['component_type_label'];
    $itemName = mb_substr($typeLabel . ' - ' . $event['spec_label'], 0, 255);
    $returnDate = substr($performedAt, 0, 10);
    $returnPayload = [
        'state' => $state,
        'condition' => $event['condition_label'],
        'location' => $event['location'] ?: 'IT Store',
        'returned_on' => $returnDate,
        'previous_holder' => [
            'emp_id' => (string)($sourceSummary['employee']['emp_id'] ?? ''),
            'name' => (string)($sourceSummary['employee']['emp_name'] ?? $sourceSummary['employee']['holder_label'] ?? 'Device Extraction'),
            'designation' => (string)($sourceSummary['employee']['emp_designation'] ?? ''),
            'department' => (string)($sourceSummary['employee']['emp_dept'] ?? ''),
            'section' => (string)($sourceSummary['employee']['emp_section'] ?? ''),
        ],
        'cycle' => 1,
        'note' => $event['reason'] !== '' ? $event['reason'] : ('Extracted from ' . ($sourceSummary['tag'] ?: ('Asset #' . $sourceSummary['id']))),
        'source_module' => 'component_exchange',
        'returned_from_company' => $office,
        'component_id' => (int)$component['id'],
        'component_code' => (string)$component['component_code'],
        'component_type' => $type,
        'component_type_name' => $event['component_type_name'],
        'spec_label' => $event['spec_label'],
        'extracted_from_asset_id' => (int)$sourceSummary['id'],
        'extracted_from_tag' => (string)$sourceSummary['tag'],
    ];

    $existingOldStockId = (int)($component['old_stock_asset_id'] ?? 0);
    if ($existingOldStockId > 0) {
        $existing = asset_upgrade_query(
            $pdo,
            'SELECT * FROM assets WHERE id = ? AND company_code = ? AND delete_flag = 0 FOR UPDATE',
            [$existingOldStockId, $office]
        )->fetch(PDO::FETCH_ASSOC);
        if ($existing) {
            $fields = asset_upgrade_fields($existing);
            $returnPayload['cycle'] = (int)($fields['return_stock']['cycle'] ?? 0) + 1;
            $fields['return_stock'] = $returnPayload;
            $fields['allocation_scope'] = 'stock';
            $fields['specification'] = $event['spec_label'];
            $fields[$type] = $event['spec_label'];
            asset_upgrade_query(
                $pdo,
                "UPDATE assets SET item_name = ?, brand_model = ?, prd_serial_number = ?, present_condition = 'In Stock',
                 scrap_flag = 0, custom_fields = ?, updated_at = NOW() WHERE id = ? AND company_code = ?",
                [
                    $itemName,
                    $event['brand_model'],
                    $event['serial_number'],
                    asset_upgrade_json($fields),
                    $existingOldStockId,
                    $office,
                ]
            );
            if (old_stock_ledger_installed($pdo)) {
                old_stock_ledger_save($pdo, $existingOldStockId, (int)$existing['category_id'], $office, $returnPayload, $operator);
            }
            return $existingOldStockId;
        }
    }

    $catId = asset_exchange_accessories_category_id($pdo);
    $fields = [
        'return_stock' => $returnPayload,
        'allocation_scope' => 'stock',
        'specification' => $event['spec_label'],
        $type => $event['spec_label'],
    ];
    asset_upgrade_query(
        $pdo,
        "INSERT INTO assets (category_id, company_code, unique_code, purbani_serial_number, prd_serial_number,
         item_name, brand_model, present_condition, comments, delete_flag, transfer_flag, scrap_flag, location,
         date_and_time, custom_fields, created_at, updated_at)
         VALUES (?, ?, ?, ?, ?, ?, ?, 'In Stock', ?, 0, 0, 0, ?, ?, ?, NOW(), NOW())",
        [
            $catId,
            $office,
            asset_exchange_type_short_code($type),
            $component['component_code'],
            $event['serial_number'],
            $itemName,
            $event['brand_model'],
            $returnPayload['note'],
            $event['location'] ?: 'IT Store',
            $performedAt,
            asset_upgrade_json($fields),
        ]
    );
    $assetId = (int)$pdo->lastInsertId();
    if (old_stock_ledger_installed($pdo)) {
        old_stock_ledger_save($pdo, $assetId, $catId, $office, $returnPayload, $operator);
    }
    return $assetId;
}

function asset_exchange_insert_scrap(
    PDO $pdo,
    string $office,
    array $component,
    array $event,
    array $sourceSummary,
    string $performedAt
): string {
    $baseCode = substr((string)$component['component_code'], 0, 50);
    $candidate = $baseCode;
    $suffix = 1;
    while (asset_upgrade_query($pdo, 'SELECT 1 FROM scrap WHERE purbani_serial_number = ? FOR UPDATE', [$candidate])->fetchColumn()) {
        $tagSuffix = '-' . $suffix++;
        $candidate = substr($baseCode, 0, 50 - strlen($tagSuffix)) . $tagSuffix;
    }

    $typeLabel = $event['component_type_label'];
    $itemName = mb_substr($typeLabel . ' - ' . $event['spec_label'], 0, 255);
    $comment = trim(
        'Component Exchange Scrap | Component: ' . $component['component_code']
        . ' | From: ' . ($sourceSummary['tag'] ?: ('Asset #' . $sourceSummary['id']))
        . ($event['reason'] !== '' ? ' | Reason: ' . $event['reason'] : '')
    );

    require_once __DIR__ . '/operation_audit_helper.php';
    $op = inventory_current_operator($pdo);
    $hasScrapActor = inventory_operation_column_exists($pdo, 'scrap', 'scrapped_by');
    $scrapCols = $hasScrapActor ? ', scrapped_by, scrapped_by_name' : '';
    $scrapPlaceholders = $hasScrapActor ? ', ?, ?' : '';
    $scrapParams = [
        $office,
        asset_exchange_type_short_code($event['component_type']),
        $candidate,
        $itemName,
        $event['brand_model'],
        $event['spec_label'],
        $comment,
        substr((string)$event['serial_number'], 0, 50),
        'Extracted from ' . ($sourceSummary['tag'] ?: ('Asset #' . $sourceSummary['id'])),
        (string)($sourceSummary['employee']['holder_label'] ?? ''),
        (string)($sourceSummary['employee']['emp_name'] ?? ''),
        (string)($sourceSummary['employee']['emp_dept'] ?? ''),
        $office,
        $performedAt,
    ];
    if ($hasScrapActor) {
        $scrapParams[] = $op['emp_id'];
        $scrapParams[] = $op['name'];
    }
    asset_upgrade_query(
        $pdo,
        "INSERT INTO scrap (company_code, unique_code, purbani_serial_number, item_name, brand_model,
         specification, present_condition, comments, prd_serial_number, h_w_replace_history,
         existing_user, existing_user_name, existing_dept, existing_company, date_and_time$scrapCols)
         VALUES (?, ?, ?, ?, ?, ?, 'Scrap', ?, ?, ?, ?, ?, ?, ?, ?$scrapPlaceholders)",
        $scrapParams
    );

    return $candidate;
}

function asset_exchange_confirm(PDO $pdo, string $office, array $input, string $operator, string $secret, ?string $approvedSnapshot = null): array
{
    $requestKey = $input['request_key'] ?? '';
    $token = $input['preview_token'] ?? '';
    if (!is_string($requestKey) || !preg_match('/^[a-f0-9]{40}$/D', $requestKey) || ($approvedSnapshot === null && (!is_string($token) || $token === ''))) {
        throw new InvalidArgumentException('Preview the exchange before confirming.');
    }
    asset_exchange_require_innodb($pdo);

    $existing = static fn() => asset_upgrade_query(
        $pdo,
        'SELECT id FROM asset_exchange_batches WHERE request_key = ? AND company_code = ? AND recorded_by = ?',
        [$requestKey, $office, $operator]
    )->fetchColumn();

    if ($batchId = $existing()) {
        return ['batch_id' => (int)$batchId];
    }

    $own = !$pdo->inTransaction();
    if ($own) $pdo->beginTransaction();
    try {
        $plan = asset_exchange_plan($pdo, $office, $input, true);
        $valid = $approvedSnapshot === null ? hash_equals(asset_exchange_preview_token($plan, $secret), $token)
            : hash_equals($approvedSnapshot, hash('sha256', asset_upgrade_json(asset_exchange_preview_data($plan))));
        if (!$valid) {
            throw new InvalidArgumentException('Device details or components changed. Review a fresh preview before confirming.');
        }

        $source = $plan['source'];
        $sourceAsset = $plan['source_asset'];
        $now = (new DateTimeImmutable('now', new DateTimeZone('Asia/Dhaka')))->format('Y-m-d H:i:s');

        asset_upgrade_query(
            $pdo,
            'INSERT INTO asset_exchange_batches (company_code, source_asset_id, source_category_id, source_category_name,
             source_tag, source_serial, source_model, source_employee_snapshot, performed_at, recorded_at, recorded_by, note, request_key)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)',
            [
                $office,
                $source['id'],
                (int)$sourceAsset['category_id'],
                $source['category'],
                $source['tag'],
                $source['serial'],
                $source['model'] ?? '',
                asset_upgrade_json($source['employee']),
                $plan['performed_at'],
                $now,
                $operator,
                $plan['note'],
                $requestKey,
            ]
        );
        $batchId = (int)$pdo->lastInsertId();
        $createdComponents = [];

        foreach ($plan['events'] as $event) {
            if ($event['existing_component']) {
                $comp = $event['existing_component'];
                $compId = (int)$comp['id'];
                // Update spec/brand/serial if newly provided
                asset_upgrade_query(
                    $pdo,
                    'UPDATE asset_components SET spec_label = ?, brand_model = ?, serial_number = ?, updated_at = ? WHERE id = ?',
                    [$event['spec_label'], $event['brand_model'], $event['serial_number'], $now, $compId]
                );
                $comp['spec_label'] = $event['spec_label'];
                $comp['brand_model'] = $event['brand_model'];
                $comp['serial_number'] = $event['serial_number'];
            } else {
                // Generate parent-derived Component ID ONLY for untracked built-in hardware components
                $componentCode = asset_exchange_generate_component_code($pdo, $office, $sourceAsset, $event['component_type'], true);
                asset_upgrade_query(
                    $pdo,
                    "INSERT INTO asset_components (company_code, component_code, id_source, component_type, brand_model,
                     spec_label, serial_number, origin_type, origin_asset_id, current_status, current_asset_id, created_at, updated_at)
                     VALUES (?, ?, 'parent_generated', ?, ?, ?, ?, 'device_factory', ?, 'installed', ?, ?, ?)",
                    [
                        $office,
                        $componentCode,
                        $event['component_type'],
                        $event['brand_model'],
                        $event['spec_label'],
                        $event['serial_number'],
                        $source['id'],
                        $source['id'],
                        $now,
                        $now,
                    ]
                );
                $compId = (int)$pdo->lastInsertId();
                $comp = [
                    'id' => $compId,
                    'component_code' => $componentCode,
                    'old_stock_asset_id' => null,
                ];
            }

            if ($event['component_type_name'] !== '' && empty($comp['component_type_name'])) {
                asset_upgrade_query($pdo, 'UPDATE asset_components SET component_type_name=? WHERE id=? AND company_code=?',
                    [$event['component_type_name'], $compId, $office]);
            }

            $oldStockAssetId = null;
            $scrapSerial = null;
            $toAssetId = null;
            $toTag = '';
            $toModel = '';
            $toEmpSnapshot = null;

            if ($event['event_type'] === 'transfer_to_device') {
                $toTarget = $event['to_target'];
                $toAssetId = (int)$toTarget['id'];
                $toTag = (string)$toTarget['tag'];
                $toModel = (string)($toTarget['model'] ?? '');
                $toEmpSnapshot = asset_upgrade_json($toTarget['employee']);
                asset_upgrade_query(
                    $pdo,
                    "UPDATE asset_components SET current_status = 'installed', current_asset_id = ?, updated_at = ? WHERE id = ?",
                    [$toAssetId, $now, $compId]
                );
            } elseif ($event['event_type'] === 'old_stock_in') {
                $oldStockAssetId = asset_exchange_upsert_old_stock_asset($pdo, $office, $comp, $event, $source, $plan['performed_at'], $operator);
                asset_upgrade_query(
                    $pdo,
                    "UPDATE asset_components SET current_status = 'old_stock', current_asset_id = NULL, old_stock_asset_id = ?, updated_at = ? WHERE id = ?",
                    [$oldStockAssetId, $now, $compId]
                );
            } else {
                $scrapSerial = asset_exchange_insert_scrap($pdo, $office, $comp, $event, $source, $plan['performed_at']);
                asset_upgrade_query(
                    $pdo,
                    "UPDATE asset_components SET current_status = 'scrapped', current_asset_id = NULL, scrap_serial_number = ?, updated_at = ? WHERE id = ?",
                    [$scrapSerial, $now, $compId]
                );
            }

            asset_upgrade_query(
                $pdo,
                'INSERT INTO asset_component_events (batch_id, component_id, company_code, event_type, component_type,
                 from_asset_id, from_asset_tag, from_asset_model, from_before_spec, from_after_spec, from_employee_snapshot,
                 to_asset_id, to_asset_tag, to_asset_model, to_before_spec, to_after_spec, to_employee_snapshot,
                 old_stock_asset_id, scrap_serial_number, condition_label, reason, performed_at, recorded_at, recorded_by)
                 VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)',
                [
                    $batchId,
                    $compId,
                    $office,
                    $event['event_type'],
                    $event['component_type'],
                    $source['id'],
                    $source['tag'],
                    $source['model'] ?? '',
                    $event['from_before_spec'],
                    $event['from_after_spec'],
                    asset_upgrade_json($source['employee']),
                    $toAssetId,
                    $toTag,
                    $toModel,
                    $event['to_before_spec'],
                    $event['to_after_spec'],
                    $toEmpSnapshot,
                    $oldStockAssetId,
                    $scrapSerial,
                    $event['condition_label'],
                    $event['reason'],
                    $plan['performed_at'],
                    $now,
                    $operator,
                ]
            );

            $createdComponents[] = [
                'id' => $compId,
                'component_code' => $comp['component_code'],
                'event_type' => $event['event_type'],
            ];
        }

        // Save updated specs on source and all target devices
        foreach ($plan['spec_changes'] as $assetId => $changes) {
            asset_upgrade_save_specs($pdo, $plan['assets'][$assetId], $changes, $office);
        }

        if ($own) $pdo->commit();
        return ['batch_id' => $batchId, 'components' => $createdComponents];
    } catch (Throwable $error) {
        if (!$own) throw $error;
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        if ($batchId = $existing()) {
            return ['batch_id' => (int)$batchId];
        }
        throw $error;
    }
}

/**
 * Called inside asset_upgrade_confirm() transaction when a component is installed via New Upgrade.
 * Reuses existing asset_components row if coming from Old Stock In (component_id or Purbani serial),
 * or creates one if the stock item has a Purbani serial or is a single tracked unit.
 */
function asset_exchange_record_upgrade_install(
    PDO $pdo,
    string $office,
    int $upgradeId,
    int $upgradeComponentId,
    array $part,
    array $plan,
    string $operator,
    string $recordedAt
): void {
    if (!asset_exchange_tables_exist($pdo)) {
        return;
    }
    $target = $plan['target'];
    $row = $part['row'];
    $details = $part['details'];
    $compId = null;

    if ($part['source'] === 'old') {
        $fields = asset_upgrade_fields($row);
        $linkedId = (int)($fields['return_stock']['component_id'] ?? 0);
        if ($linkedId > 0) {
            $comp = asset_upgrade_query($pdo, 'SELECT id FROM asset_components WHERE id = ? AND company_code = ? FOR UPDATE', [$linkedId, $office])->fetch(PDO::FETCH_ASSOC);
            if ($comp) {
                $compId = (int)$comp['id'];
            }
        }
        if (!$compId) {
            $byOldAsset = asset_upgrade_query($pdo, 'SELECT id FROM asset_components WHERE old_stock_asset_id = ? AND company_code = ? FOR UPDATE', [(int)$row['id'], $office])->fetch(PDO::FETCH_ASSOC);
            if ($byOldAsset) {
                $compId = (int)$byOldAsset['id'];
            }
        }
        if (!$compId) {
            $code = trim((string)($row['purbani_serial_number'] ?? ''));
            $idSource = 'purbani_serial';
            if ($code === '') {
                $code = strtoupper($office) . '-OLD-' . (int)$row['id'];
                $idSource = 'parent_generated';
            } else {
                $byCode = asset_upgrade_query($pdo, 'SELECT id FROM asset_components WHERE component_code = ? FOR UPDATE', [$code])->fetch(PDO::FETCH_ASSOC);
                if ($byCode) {
                    $compId = (int)$byCode['id'];
                }
            }
            if (!$compId) {
                asset_upgrade_query(
                    $pdo,
                    "INSERT INTO asset_components (company_code, component_code, id_source, component_type, brand_model,
                     spec_label, serial_number, origin_type, origin_upgrade_component_id, current_status, current_asset_id,
                     old_stock_asset_id, created_at, updated_at)
                     VALUES (?, ?, ?, ?, ?, ?, ?, 'old_stock', ?, 'installed', ?, ?, ?, ?)",
                    [
                        $office,
                        $code,
                        $idSource,
                        $part['type'],
                        (string)($row['brand_model'] ?? ''),
                        (string)($details['stock_specification'] ?: $details['name'] ?: $part['after']),
                        (string)($details['serial'] ?? ''),
                        $upgradeComponentId,
                        $target['id'],
                        (int)$row['id'],
                        $recordedAt,
                        $recordedAt,
                    ]
                );
                $compId = (int)$pdo->lastInsertId();
            }
        }
        if ($compId) {
            asset_upgrade_query(
                $pdo,
                "UPDATE asset_components SET current_status = 'installed', current_asset_id = ?, updated_at = ? WHERE id = ?",
                [$target['id'], $recordedAt, $compId]
            );
        }
    } elseif ($part['source'] === 'new' && (int)$part['quantity'] === 1) {
        $purbaniTag = trim((string)($row['purbani_serial_number'] ?? ''));
        $hwSerial = trim((string)($details['serial'] ?? ''));
        if ($purbaniTag !== '' || $hwSerial !== '') {
            $code = $purbaniTag !== '' ? $purbaniTag : (strtoupper($office) . '-STK' . (int)$row['id'] . '-' . asset_exchange_type_short_code($part['type']) . '-' . $upgradeComponentId);
            $idSource = $purbaniTag !== '' ? 'purbani_serial' : 'parent_generated';
            $existing = asset_upgrade_query($pdo, 'SELECT id FROM asset_components WHERE component_code = ? FOR UPDATE', [$code])->fetch(PDO::FETCH_ASSOC);
            if ($existing) {
                $compId = (int)$existing['id'];
                asset_upgrade_query(
                    $pdo,
                    "UPDATE asset_components SET current_status = 'installed', current_asset_id = ?, updated_at = ? WHERE id = ?",
                    [$target['id'], $recordedAt, $compId]
                );
            } else {
                asset_upgrade_query(
                    $pdo,
                    "INSERT INTO asset_components (company_code, component_code, id_source, component_type, brand_model,
                     spec_label, serial_number, origin_type, origin_stock_in_id, origin_upgrade_component_id,
                     current_status, current_asset_id, created_at, updated_at)
                     VALUES (?, ?, ?, ?, ?, ?, ?, 'new_stock', ?, ?, 'installed', ?, ?, ?)",
                    [
                        $office,
                        $code,
                        $idSource,
                        $part['type'],
                        (string)($row['brand_model'] ?? ''),
                        (string)($details['stock_specification'] ?: $details['name'] ?: $part['after']),
                        $hwSerial,
                        (int)($details['original_stock_in_id'] ?: $row['id']),
                        $upgradeComponentId,
                        $target['id'],
                        $recordedAt,
                        $recordedAt,
                    ]
                );
                $compId = (int)$pdo->lastInsertId();
            }
        }
    }

    if ($compId) {
        asset_upgrade_query(
            $pdo,
            "INSERT INTO asset_component_events (upgrade_id, component_id, company_code, event_type, component_type,
             to_asset_id, to_asset_tag, to_asset_model, to_before_spec, to_after_spec, to_employee_snapshot,
             old_stock_asset_id, condition_label, reason, performed_at, recorded_at, recorded_by)
             VALUES (?, ?, ?, 'installed_from_upgrade', ?, ?, ?, ?, ?, ?, ?, ?, 'Working', ?, ?, ?, ?)",
            [
                $upgradeId,
                $compId,
                $office,
                $part['type'],
                $target['id'],
                $target['tag'],
                $target['model'] ?? '',
                $part['before'],
                $part['after'],
                asset_upgrade_json($target['employee']),
                $part['source'] === 'old' ? (int)$row['id'] : null,
                'Installed via Asset Upgrade #' . $upgradeId,
                $plan['performed_at'],
                $recordedAt,
                $operator,
            ]
        );
    }
}

function asset_exchange_component_list(PDO $pdo, string $office, array $filters): array
{
    $where = 'c.company_code = ?';
    $params = [$office];

    $q = is_string($filters['q'] ?? null) ? trim($filters['q']) : '';
    if ($q !== '') {
        $like = asset_upgrade_like($q);
        $where .= " AND (c.component_code LIKE ? ESCAPE '!' OR c.serial_number LIKE ? ESCAPE '!' OR c.spec_label LIKE ? ESCAPE '!'
            OR ca.purbani_serial_number LIKE ? ESCAPE '!' OR oa.purbani_serial_number LIKE ? ESCAPE '!'
            OR EXISTS (SELECT 1 FROM asset_component_events e WHERE e.component_id = c.id
                AND (e.from_asset_tag LIKE ? ESCAPE '!' OR e.to_asset_tag LIKE ? ESCAPE '!')))";
        $params = [...$params, $like, $like, $like, $like, $like, $like, $like];
    }
    $type = is_string($filters['type'] ?? null) ? trim($filters['type']) : '';
    if ($type !== '' && isset(asset_upgrade_types()[$type])) {
        $where .= ' AND c.component_type = ?';
        $params[] = $type;
    }
    $status = is_string($filters['status'] ?? null) ? trim($filters['status']) : '';
    if (in_array($status, ['installed', 'old_stock', 'scrapped', 'assigned_employee'], true)) {
        $where .= ' AND c.current_status = ?';
        $params[] = $status;
    }

    $page = max(1, min(10000, asset_upgrade_positive_id($filters['page'] ?? 1)));
    $offset = ($page - 1) * 30;

    return asset_upgrade_query(
        $pdo,
        "SELECT c.*,
                ca.purbani_serial_number AS current_asset_tag,
                ca.brand_model AS current_asset_model,
                oa.purbani_serial_number AS origin_asset_tag,
                (SELECT COUNT(*) FROM asset_component_events e WHERE e.component_id = c.id) AS event_count,
                (SELECT MAX(e.performed_at) FROM asset_component_events e WHERE e.component_id = c.id) AS last_event_at
         FROM asset_components c
         LEFT JOIN assets ca ON ca.id = c.current_asset_id
         LEFT JOIN assets oa ON oa.id = c.origin_asset_id
         WHERE {$where}
         ORDER BY COALESCE(last_event_at, c.updated_at) DESC, c.id DESC
         LIMIT 31 OFFSET {$offset}",
        $params
    )->fetchAll(PDO::FETCH_ASSOC);
}

function asset_exchange_component_detail(PDO $pdo, string $office, int $componentId): ?array
{
    $comp = asset_upgrade_query(
        $pdo,
        "SELECT c.*,
                ca.purbani_serial_number AS current_asset_tag,
                ca.brand_model AS current_asset_model,
                oa.purbani_serial_number AS origin_asset_tag,
                oa.brand_model AS origin_asset_model
         FROM asset_components c
         LEFT JOIN assets ca ON ca.id = c.current_asset_id
         LEFT JOIN assets oa ON oa.id = c.origin_asset_id
         WHERE c.id = ? AND c.company_code = ?",
        [$componentId, $office]
    )->fetch(PDO::FETCH_ASSOC);

    if (!$comp) {
        return null;
    }

    $events = asset_upgrade_query(
        $pdo,
        'SELECT * FROM asset_component_events WHERE component_id = ? ORDER BY performed_at ASC, id ASC',
        [$componentId]
    )->fetchAll(PDO::FETCH_ASSOC);

    return ['component' => $comp, 'events' => $events];
}

function asset_exchange_batch_detail(PDO $pdo, string $office, int $batchId): ?array
{
    $batch = asset_upgrade_query(
        $pdo,
        'SELECT * FROM asset_exchange_batches WHERE id = ? AND company_code = ?',
        [$batchId, $office]
    )->fetch(PDO::FETCH_ASSOC);

    if (!$batch) {
        return null;
    }

    $typeNameField = asset_exchange_has_custom_type_names($pdo) ? ', c.component_type_name' : '';
    $events = asset_upgrade_query(
        $pdo,
        "SELECT e.*, c.component_code, c.id_source, c.spec_label, c.brand_model, c.serial_number$typeNameField
         FROM asset_component_events e
         JOIN asset_components c ON c.id = e.component_id
         WHERE e.batch_id = ?
         ORDER BY e.id ASC",
        [$batchId]
    )->fetchAll(PDO::FETCH_ASSOC);

    return ['batch' => $batch, 'events' => $events];
}
