<?php

require_once __DIR__ . '/employee_lookup_helper.php';
require_once __DIR__ . '/product_journey_helper.php';
require_once __DIR__ . '/asset_ledger_fields.php';
require_once __DIR__ . '/asset_category_search.php';
require_once __DIR__ . '/operation_audit_helper.php';

function employee_device_component_type_label(string $type): string
{
    return match (strtolower(trim($type))) {
        'ram' => 'RAM',
        'nv', 'nvme' => 'NVMe',
        'ssd' => 'SSD',
        'hdd' => 'HDD',
        'processor', 'cpu' => 'Processor',
        'gpu', 'graphics_card' => 'Graphics card',
        'battery' => 'Battery',
        'other' => 'Other component',
        default => $type !== '' ? strtoupper($type) : 'Component',
    };
}

function employee_device_event_label(string $eventType): string
{
    return match ($eventType) {
        'transfer_to_device' => 'Transferred to Device',
        'old_stock_in' => 'Moved to Old Stock In',
        'scrap' => 'Moved to Scrap',
        'installed_from_upgrade' => 'Installed via Upgrade',
        default => ucwords(str_replace('_', ' ', $eventType)),
    };
}

function employee_device_full_details(array $asset, array $custody): array
{
    $custom = json_decode($asset['custom_fields'] ?? '{}', true);
    if (!is_array($custom)) {
        $custom = [];
    }
    $categorySlug = (string)($asset['category_slug'] ?? $asset['category_name'] ?? '');

    // Merge custom fields with dedicated asset columns (dedicated non-empty columns take precedence).
    $merged = $custom;
    foreach ($asset as $key => $value) {
        if ($key === 'custom_fields' || $key === 'system_info_details') {
            continue;
        }
        if ($value !== null && $value !== '') {
            $merged[$key] = $value;
        } elseif (!array_key_exists($key, $merged)) {
            $merged[$key] = $value;
        }
    }

    // Keep current custody holder values synchronized in merged view.
    if (!empty($custody['emp_name'])) {
        $merged['existing_user'] = $custody['emp_name'];
        $merged['existing_user_name'] = $custody['emp_name'];
    }
    if (!empty($custody['emp_id'])) {
        $merged['existing_user_id'] = $custody['emp_id'];
    }
    if (!empty($custody['emp_designation'])) {
        $merged['existing_user_designation'] = $custody['emp_designation'];
    }
    if (!empty($custody['emp_dept'])) {
        $merged['existing_dept'] = $custody['emp_dept'];
    }
    if (!empty($custody['emp_section'])) {
        $merged['existing_section'] = $custody['emp_section'];
    }
    if (!empty($custody['emp_company'])) {
        $merged['existing_company'] = $custody['emp_company'];
    }

    $publicItem = asset_ledger_public_item($categorySlug, $merged);
    $ledgerFields = asset_ledger_data_fields($categorySlug);
    $secureKeys = array_flip(asset_ledger_secure_keys($categorySlug));
    $internalIgnore = array_flip([
        'id', 'category_id', 'category_name', 'category_slug', 'delete_flag', 'scrap_flag',
        'transfer_flag', 'created_at', 'updated_at', 'date_and_time', 'return_stock',
        'old_stock_assignment', 'allocation_scope', 'system_info_details', 'custom_fields',
        'serial_no', 'unique_code', 'emp_id', 'company_code',
        'assigned_by', 'created_by', 'last_updated_by',
    ]);

    $details = [];
    $seenKeys = [];

    foreach ($ledgerFields as $key => $label) {
        if (isset($secureKeys[$key])) {
            continue;
        }
        $val = trim(asset_ledger_value($publicItem, $key, $label));
        $seenKeys[$key] = true;
        $seenKeys[asset_ledger_storage_key($label)] = true;
        if ($val === '' || $val === '0000-00-00') {
            continue;
        }
        if ($key === 'unit_price' && is_numeric($val) && (float)$val <= 0) {
            continue;
        }
        $details[] = [
            'key' => $key,
            'label' => $label,
            'value' => $val,
        ];
    }

    // Include any additional non-empty public custom/column fields not already covered by the ledger layout.
    foreach ($publicItem as $key => $value) {
        if (isset($seenKeys[$key]) || isset($secureKeys[$key]) || isset($internalIgnore[$key])) {
            continue;
        }
        if (!is_scalar($value)) {
            continue;
        }
        $val = trim((string)$value);
        if ($val === '' || $val === '0000-00-00' || ($key === 'unit_price' && is_numeric($val) && (float)$val <= 0)) {
            continue;
        }
        $details[] = [
            'key' => $key,
            'label' => ucwords(str_replace('_', ' ', $key)),
            'value' => $val,
        ];
    }

    foreach (['assigned_by' => 'Assigned By', 'created_by' => 'Registered By', 'last_updated_by' => 'Last Updated By'] as $auditKey => $auditLabel) {
        $formattedActor = inventory_format_operator($custom[$auditKey] ?? null);
        if ($formattedActor !== '') {
            $details[] = [
                'key' => $auditKey,
                'label' => $auditLabel,
                'value' => $formattedActor,
            ];
        }
    }

    // Build concise real-time spec summary for table row display across all device categories.
    $specParts = [];
    $specKeys = [
        'processor' => 'CPU',
        'ram' => 'RAM',
        'nv' => 'NVMe',
        'ssd' => 'SSD',
        'hdd' => 'HDD',
        'graphics_card' => 'GPU',
        'gpu' => 'GPU',
        'motherboard' => 'MB',
        'display_size' => 'Display',
        'type' => 'Type',
        'color_bw' => 'Color',
        'toner_cartiage' => 'Toner',
        'mode' => 'Mode',
        'port_count' => 'Ports',
        'used_for' => 'Used For',
        'quantity' => 'Qty',
        'specification' => 'Spec',
    ];
    $addedSpecLabels = [];
    foreach ($specKeys as $key => $short) {
        if (isset($addedSpecLabels[$short])) {
            continue;
        }
        $val = trim(asset_ledger_value($publicItem, $key, $short));
        if ($val !== '' && strtoupper($val) !== 'N/A' && strtolower($val) !== 'none') {
            $specParts[] = "$short: $val";
            $addedSpecLabels[$short] = true;
        }
    }

    return [
        'details' => $details,
        'spec_summary' => implode(' · ', $specParts),
    ];
}

function employee_device_format_snapshot(?string $json): array
{
    $data = $json ? json_decode($json, true) : null;
    if (!is_array($data)) {
        return ['emp_id' => '', 'holder_label' => ''];
    }
    $empId = trim((string)($data['emp_id'] ?? ''));
    $label = trim((string)($data['holder_label'] ?? $data['emp_name'] ?? ''));
    return [
        'emp_id' => $empId,
        'holder_label' => $label,
        'emp_dept' => trim((string)($data['emp_dept'] ?? '')),
        'emp_company' => trim((string)($data['emp_company'] ?? '')),
    ];
}

function employee_device_component_transfers(PDO $pdo, string $employeeId, array $deviceIds, ?string $office): array
{
    $normalizedEmpId = ltrim(trim($employeeId), '0');
    $deviceIds = array_values(array_unique(array_filter(array_map('intval', $deviceIds), static fn(int $id): bool => $id > 0)));
    if ($normalizedEmpId === '' && !$deviceIds) {
        return [];
    }

    try {
        $conditions = [];
        $params = [];

        if ($deviceIds) {
            $marks = implode(', ', array_fill(0, count($deviceIds), '?'));
            $conditions[] = "e.from_asset_id IN ($marks)";
            $params = array_merge($params, $deviceIds);
            $conditions[] = "e.to_asset_id IN ($marks)";
            $params = array_merge($params, $deviceIds);
        }

        if ($normalizedEmpId !== '') {
            $fromSnap = "IF(JSON_VALID(e.from_employee_snapshot), e.from_employee_snapshot, '{}')";
            $toSnap = "IF(JSON_VALID(e.to_employee_snapshot), e.to_employee_snapshot, '{}')";
            $conditions[] = "TRIM(LEADING '0' FROM TRIM(COALESCE(JSON_UNQUOTE(JSON_EXTRACT($fromSnap, '$.emp_id')), ''))) = ?";
            $params[] = $normalizedEmpId;
            $conditions[] = "TRIM(LEADING '0' FROM TRIM(COALESCE(JSON_UNQUOTE(JSON_EXTRACT($toSnap, '$.emp_id')), ''))) = ?";
            $params[] = $normalizedEmpId;
        }

        $officeWhere = '';
        if ($office !== null) {
            $aliases = employee_company_aliases($office);
            if ($aliases) {
                $officeMarks = implode(', ', array_fill(0, count($aliases), '?'));
                $officeWhere = " AND TRIM(e.company_code) IN ($officeMarks)";
                $params = array_merge($params, $aliases);
            }
        }

        $sql = "SELECT e.*, c.component_code, c.spec_label, c.brand_model AS component_brand_model,
                       c.serial_number AS component_serial, c.current_status AS component_current_status
                FROM asset_component_events e
                JOIN asset_components c ON c.id = e.component_id
                WHERE (" . implode(' OR ', $conditions) . ")$officeWhere
                ORDER BY e.performed_at DESC, e.id DESC
                LIMIT 100";
        $stmt = $pdo->prepare($sql);
        $stmt->execute($params);
        $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);
    } catch (PDOException $error) {
        if ((int)($error->errorInfo[1] ?? 0) === 1146) {
            return [];
        }
        throw $error;
    }

    $deviceIdMap = array_fill_keys($deviceIds, true);
    $canViewUpgrades = function_exists('inventory_can_module') && inventory_can_module($pdo, 'asset_upgrades');

    $events = [];
    foreach ($rows as $row) {
        $fromSnap = employee_device_format_snapshot($row['from_employee_snapshot'] ?? null);
        $toSnap = employee_device_format_snapshot($row['to_employee_snapshot'] ?? null);

        $fromAssetId = (int)($row['from_asset_id'] ?? 0);
        $toAssetId = (int)($row['to_asset_id'] ?? 0);

        $isFromMatch = ($fromAssetId > 0 && isset($deviceIdMap[$fromAssetId]))
            || ($normalizedEmpId !== '' && ltrim($fromSnap['emp_id'], '0') === $normalizedEmpId);
        $isToMatch = ($toAssetId > 0 && isset($deviceIdMap[$toAssetId]))
            || ($normalizedEmpId !== '' && ltrim($toSnap['emp_id'], '0') === $normalizedEmpId);

        $direction = 'related';
        if ($isFromMatch && $isToMatch) {
            $direction = 'internal';
        } elseif ($isFromMatch) {
            $direction = 'removed';
        } elseif ($isToMatch) {
            $direction = 'received';
        }

        $eventType = (string)($row['event_type'] ?? '');
        $fromHolderText = trim($fromSnap['holder_label'] . ($fromSnap['emp_id'] !== '' ? ' (' . $fromSnap['emp_id'] . ')' : ''));
        $toHolderText = trim($toSnap['holder_label'] . ($toSnap['emp_id'] !== '' ? ' (' . $toSnap['emp_id'] . ')' : ''));

        $destinationSummary = match ($eventType) {
            'transfer_to_device' => trim(($row['to_asset_tag'] ?: ('Asset #' . $toAssetId))
                . ($toHolderText !== '' ? ' — ' . $toHolderText : '')),
            'old_stock_in' => 'Old Stock In' . ($row['condition_label'] !== '' ? ' (' . $row['condition_label'] . ')' : ''),
            'scrap' => 'Scrap' . (!empty($row['scrap_serial_number']) ? ' (' . $row['scrap_serial_number'] . ')' : ''),
            'installed_from_upgrade' => trim(($row['to_asset_tag'] ?: ('Asset #' . $toAssetId)) . ' (Upgrade)'),
            default => $row['to_asset_tag'] ?: '—',
        };

        $sourceSummary = $fromAssetId > 0
            ? trim(($row['from_asset_tag'] ?: ('Asset #' . $fromAssetId)) . ($fromHolderText !== '' ? ' — ' . $fromHolderText : ''))
            : ($eventType === 'installed_from_upgrade' ? 'Stock / Upgrade' : '—');

        $companyCode = (string)($row['company_code'] ?? '');
        $historyUrl = ($canViewUpgrades && (!function_exists('check_company_access') || check_company_access($companyCode)))
            ? 'asset_upgrades.php?' . http_build_query([
                'company' => $companyCode,
                'view' => 'component_history',
                'component_id' => (int)$row['component_id'],
            ])
            : '';

        $events[] = [
            'id' => (int)$row['id'],
            'component_id' => (int)$row['component_id'],
            'component_code' => (string)$row['component_code'],
            'component_type' => (string)$row['component_type'],
            'component_type_label' => employee_device_component_type_label((string)$row['component_type']),
            'spec_label' => (string)$row['spec_label'],
            'brand_model' => (string)($row['component_brand_model'] ?? ''),
            'serial_number' => (string)($row['component_serial'] ?? ''),
            'event_type' => $eventType,
            'event_label' => employee_device_event_label($eventType),
            'direction' => $direction,
            'from_asset_id' => $fromAssetId,
            'from_asset_tag' => (string)($row['from_asset_tag'] ?? ''),
            'from_asset_model' => (string)($row['from_asset_model'] ?? ''),
            'from_before_spec' => (string)($row['from_before_spec'] ?? ''),
            'from_after_spec' => (string)($row['from_after_spec'] ?? ''),
            'from_holder' => $fromHolderText,
            'from_emp_id' => $fromSnap['emp_id'],
            'source_summary' => $sourceSummary,
            'to_asset_id' => $toAssetId,
            'to_asset_tag' => (string)($row['to_asset_tag'] ?? ''),
            'to_asset_model' => (string)($row['to_asset_model'] ?? ''),
            'to_before_spec' => (string)($row['to_before_spec'] ?? ''),
            'to_after_spec' => (string)($row['to_after_spec'] ?? ''),
            'to_holder' => $toHolderText,
            'to_emp_id' => $toSnap['emp_id'],
            'destination_summary' => $destinationSummary,
            'condition_label' => (string)($row['condition_label'] ?? ''),
            'reason' => (string)($row['reason'] ?? ''),
            'performed_at' => (string)($row['performed_at'] ?? ''),
            'recorded_by' => (string)($row['recorded_by'] ?? ''),
            'company_code' => $companyCode,
            'history_url' => $historyUrl,
        ];
    }

    return $events;
}

function employee_device_attach_component_events(array $devices, array $componentTransfers): array
{
    $byAsset = [];
    foreach ($componentTransfers as $event) {
        if ($event['from_asset_id'] > 0) {
            $byAsset[$event['from_asset_id']][] = $event;
        }
        if ($event['to_asset_id'] > 0 && $event['to_asset_id'] !== $event['from_asset_id']) {
            $byAsset[$event['to_asset_id']][] = $event;
        }
    }
    foreach ($devices as &$device) {
        $device['component_events'] = $byAsset[$device['id']] ?? [];
    }
    unset($device);
    return $devices;
}

function employee_device_build_device_row(array $asset, array $custody): array
{
    $full = employee_device_full_details($asset, $custody);
    return [
        'id' => (int)$asset['id'],
        'category' => $asset['category_name'],
        'category_slug' => (string)($asset['category_slug'] ?? ''),
        'office' => employee_company_code($custody['company_code'] ?: ($asset['company_code'] ?? '')),
        'tag' => $asset['purbani_serial_number'],
        'serial' => $asset['prd_serial_number'],
        'model' => $asset['brand_model'] ?: $asset['item_name'],
        'condition' => $custody['status'] ?: ($asset['present_condition'] ?? ''),
        'received_on' => $custody['received_on'] ?? '',
        'spec_summary' => $full['spec_summary'],
        'full_details' => $full['details'],
        'component_events' => [],
    ];
}

function employee_device_installed_components(PDO $pdo, array $devices, ?string $office): array
{
    $deviceMap = [];
    foreach ($devices as $device) {
        $id = (int)($device['id'] ?? 0);
        if ($id > 0) {
            $deviceMap[$id] = $device;
        }
    }
    if (!$deviceMap) {
        return [];
    }

    $deviceIds = array_keys($deviceMap);
    $marks = implode(', ', array_fill(0, count($deviceIds), '?'));
    $params = $deviceIds;
    $officeWhere = '';
    if ($office !== null) {
        $aliases = employee_company_aliases($office);
        if ($aliases) {
            $officeMarks = implode(', ', array_fill(0, count($aliases), '?'));
            $officeWhere = " AND TRIM(c.company_code) IN ($officeMarks)";
            $params = array_merge($params, $aliases);
        }
    }

    try {
        $sql = "SELECT c.*,
                       oa.purbani_serial_number AS origin_asset_tag,
                       uc.source_type AS upgrade_source_type,
                       uc.requisition_id AS upgrade_requisition_id,
                       uc.source_snapshot AS upgrade_source_snapshot,
                       (SELECT e.performed_at FROM asset_component_events e
                        WHERE e.component_id = c.id AND e.to_asset_id = c.current_asset_id
                        ORDER BY e.performed_at DESC, e.id DESC LIMIT 1) AS installed_at,
                       (SELECT e.recorded_by FROM asset_component_events e
                        WHERE e.component_id = c.id AND e.to_asset_id = c.current_asset_id
                        ORDER BY e.performed_at DESC, e.id DESC LIMIT 1) AS installed_by,
                       (SELECT e.from_asset_tag FROM asset_component_events e
                        WHERE e.component_id = c.id AND e.event_type = 'transfer_to_device' AND e.to_asset_id = c.current_asset_id
                        ORDER BY e.performed_at DESC, e.id DESC LIMIT 1) AS transferred_from_tag
                FROM asset_components c
                LEFT JOIN assets oa ON oa.id = c.origin_asset_id
                LEFT JOIN asset_upgrade_components uc ON uc.id = c.origin_upgrade_component_id
                WHERE c.current_status = 'installed'
                  AND c.current_asset_id IN ($marks)$officeWhere
                ORDER BY c.current_asset_id ASC, c.component_type ASC, c.id ASC";
        $stmt = $pdo->prepare($sql);
        $stmt->execute($params);
        $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);
    } catch (PDOException $error) {
        if ((int)($error->errorInfo[1] ?? 0) === 1146) {
            return [];
        }
        throw $error;
    }

    $opNames = inventory_resolve_operator_names($pdo, array_column($rows, 'installed_by'));
    $items = [];
    foreach ($rows as $row) {
        $parentId = (int)$row['current_asset_id'];
        $parent = $deviceMap[$parentId] ?? null;
        if (!$parent) {
            continue;
        }
        $typeLabel = employee_device_component_type_label((string)$row['component_type']);
        $code = trim((string)$row['component_code']);
        $spec = trim((string)$row['spec_label']);
        $brandModel = trim((string)$row['brand_model']);
        $serial = trim((string)$row['serial_number']);
        $officeCode = employee_company_code((string)($row['company_code'] ?? $parent['office'] ?? ''));
        $installedAt = trim((string)($row['installed_at'] ?: $row['updated_at'] ?: $row['created_at'] ?: ''));
        $installedDate = $installedAt !== '' ? substr($installedAt, 0, 10) : '';

        $originLabel = match ((string)$row['origin_type']) {
            'new_stock' => 'New Stock In',
            'old_stock' => 'Old Stock In',
            'device_factory' => 'Device Component' . (!empty($row['origin_asset_tag']) ? ' (' . $row['origin_asset_tag'] . ')' : ''),
            default => ucwords(str_replace('_', ' ', (string)$row['origin_type'])),
        };

        $fullDetails = [
            ['key' => 'component_code', 'label' => 'Component Code', 'value' => $code],
            ['key' => 'component_type', 'label' => 'Component Type', 'value' => $typeLabel],
            ['key' => 'installed_in', 'label' => 'Installed In Device', 'value' => trim(($parent['tag'] ?: ('Asset #' . $parentId)) . ($parent['model'] ? ' (' . $parent['model'] . ')' : ''))],
        ];
        if ($spec !== '') {
            $fullDetails[] = ['key' => 'spec_label', 'label' => 'Specification', 'value' => $spec];
        }
        if ($brandModel !== '') {
            $fullDetails[] = ['key' => 'brand_model', 'label' => 'Brand / Model', 'value' => $brandModel];
        }
        if ($serial !== '') {
            $fullDetails[] = ['key' => 'serial_number', 'label' => 'Hardware Serial', 'value' => $serial];
        }
        $fullDetails[] = ['key' => 'origin', 'label' => 'Origin', 'value' => $originLabel];
        if (!empty($row['transferred_from_tag'])) {
            $fullDetails[] = ['key' => 'transferred_from', 'label' => 'Transferred From', 'value' => (string)$row['transferred_from_tag']];
        }
        if ($installedAt !== '') {
            $fullDetails[] = ['key' => 'installed_at', 'label' => 'Installed / Assigned On', 'value' => $installedAt];
        }
        $installedBy = inventory_format_operator($row['installed_by'] ?? '', $opNames);
        if ($installedBy !== '') {
            $fullDetails[] = ['key' => 'installed_by', 'label' => 'Installed By', 'value' => $installedBy];
        }
        if (!empty($row['upgrade_requisition_id'])) {
            $fullDetails[] = ['key' => 'requisition_id', 'label' => 'Requisition ID', 'value' => (string)$row['upgrade_requisition_id']];
        }

        $snap = !empty($row['upgrade_source_snapshot']) ? json_decode((string)$row['upgrade_source_snapshot'], true) : null;
        if (is_array($snap)) {
            $snapFields = [
                'vendor_name' => 'Vendor',
                'purchase_date' => 'Purchase Date',
                'invoice_number' => 'Invoice No.',
                'warranty' => 'Warranty',
                'stock_specification' => 'Stock Specification',
            ];
            foreach ($snapFields as $sKey => $sLabel) {
                $sVal = is_scalar($snap[$sKey] ?? null) ? trim((string)$snap[$sKey]) : '';
                if ($sVal !== '' && $sVal !== $spec) {
                    $fullDetails[] = ['key' => $sKey, 'label' => $sLabel, 'value' => $sVal];
                }
            }
        }

        $specParts = array_filter([
            $spec !== '' ? $spec : '',
            'Installed in ' . ($parent['tag'] ?: ('Asset #' . $parentId)),
        ]);

        $items[] = [
            'id' => (int)$row['id'],
            'row_key' => 'comp-' . (int)$row['id'],
            'parent_asset_id' => $parentId,
            'parent_asset_tag' => (string)($parent['tag'] ?? ''),
            'category' => $typeLabel,
            'component_type' => (string)$row['component_type'],
            'office' => $officeCode,
            'tag' => $code,
            'serial' => $serial,
            'model' => $brandModel ?: $spec,
            'condition' => 'Installed',
            'received_on' => $installedDate,
            'spec_summary' => implode(' · ', $specParts),
            'full_details' => $fullDetails,
        ];
    }

    return $items;
}

function employee_device_report(PDO $pdo, string $employeeId, ?string $office): array
{
    $directoryScope = '';
    $assetScope = '';
    $aliases = $office === null ? [] : employee_company_aliases($office);
    if ($aliases) {
        $marks = implode(', ', array_fill(0, count($aliases), '?'));
        $directoryScope = " AND TRIM(company) IN ($marks)";
        $assetScope = " AND TRIM(a.company_code) IN ($marks)";
    }
    $directory = $pdo->prepare("SELECT emp_id, name, designation, section, department, company
        FROM employee_info WHERE emp_id = ?$directoryScope");
    $directory->execute(array_merge([$employeeId], $aliases));
    $employee = $directory->fetch(PDO::FETCH_ASSOC) ?: null;

    $custom = "IF(JSON_VALID(a.custom_fields), a.custom_fields, '{}')";
    $storedId = "NULLIF(JSON_UNQUOTE(JSON_EXTRACT($custom, '$.existing_user_id')), 'null')";
    // Older installations keep this field exclusively in JSON.
    if ($pdo->query("SHOW COLUMNS FROM assets LIKE 'existing_user_id'")->fetchColumn()) {
        $storedId = "COALESCE($storedId, a.existing_user_id)";
    }
    $holderFilter = "TRIM(LEADING '0' FROM TRIM($storedId)) = ?";
    $params = array_merge($aliases, [$employeeId]);
    $hasTransfers = (bool)$pdo->query("SHOW COLUMNS FROM transfer_history LIKE 'internal_transfer_details'")->fetchColumn();
    if ($hasTransfers) {
        $transfer = "IF(JSON_VALID(t.internal_transfer_details), t.internal_transfer_details, '{}')";
        $holderFilter .= " OR a.id IN (SELECT CAST(JSON_UNQUOTE(JSON_EXTRACT($transfer, '$.asset_id')) AS UNSIGNED)
            FROM transfer_history t
            WHERE TRIM(LEADING '0' FROM TRIM(JSON_UNQUOTE(JSON_EXTRACT($transfer, '$.to.emp_id')))) = ?)";
        $params[] = $employeeId;
    }
    $stmt = $pdo->prepare("SELECT a.*, c.name AS category_name, c.slug AS category_slug
        FROM assets a JOIN categories c ON c.id = a.category_id
        WHERE COALESCE(a.delete_flag, 0) = 0 AND COALESCE(a.scrap_flag, 0) = 0
          AND (COALESCE(a.transfer_flag, 0) = 0 OR TRIM(a.location) = TRIM(a.company_code))
          $assetScope
          AND ($holderFilter)
        ORDER BY c.name, a.company_code, a.serial_no, a.id");
    $stmt->execute($params);
    $candidates = $stmt->fetchAll(PDO::FETCH_ASSOC);
    $transfers = [];
    if ($hasTransfers) {
        foreach (array_chunk(array_column($candidates, 'id'), 400) as $ids) {
            $transfers += journey_custody_transfers($pdo, $ids);
        }
    }

    $devices = [];
    $counts = [];
    foreach ($candidates as $asset) {
        $custody = journey_current_custody($pdo, $asset, null, $transfers[(int)$asset['id']] ?? []);
        if ($custody['type'] !== 'assigned' || ltrim(trim($custody['emp_id']), '0') !== $employeeId) {
            continue;
        }
        $category = $asset['category_name'];
        $counts[$category] = ($counts[$category] ?? 0) + 1;
        $devices[] = employee_device_build_device_row($asset, $custody);
    }

    $installedComponents = employee_device_installed_components($pdo, $devices, $office);

    return [
        'mode' => 'employee',
        'id' => $employeeId,
        'employee' => $employee,
        'devices' => $devices,
        'installed_components' => $installedComponents,
        'counts' => $counts,
        'component_transfers' => [],
        'as_of' => (new DateTimeImmutable('now', new DateTimeZone('Asia/Dhaka')))->format('d M Y, h:i:s A') . ' (Dhaka)',
    ];
}

function employee_device_single_asset_report(PDO $pdo, int $assetId, ?string $office): ?array
{
    if ($assetId <= 0) {
        return null;
    }
    $aliases = $office === null ? [] : employee_company_aliases($office);
    $assetScope = '';
    $params = [$assetId];
    if ($aliases) {
        $marks = implode(', ', array_fill(0, count($aliases), '?'));
        $assetScope = " AND TRIM(a.company_code) IN ($marks)";
        $params = array_merge($params, $aliases);
    }

    $stmt = $pdo->prepare("SELECT a.*, c.name AS category_name, c.slug AS category_slug
        FROM assets a JOIN categories c ON c.id = a.category_id
        WHERE a.id = ? AND COALESCE(a.delete_flag, 0) = 0 AND COALESCE(a.scrap_flag, 0) = 0$assetScope
        LIMIT 1");
    $stmt->execute($params);
    $asset = $stmt->fetch(PDO::FETCH_ASSOC);
    if (!$asset) {
        return null;
    }

    $hasTransfers = (bool)$pdo->query("SHOW COLUMNS FROM transfer_history LIKE 'internal_transfer_details'")->fetchColumn();
    $transfers = $hasTransfers ? journey_custody_transfers($pdo, [$assetId]) : [];
    $custody = journey_current_custody($pdo, $asset, null, $transfers[$assetId] ?? []);
    $holderEmpId = ltrim(trim((string)($custody['emp_id'] ?? '')), '0');

    // Only return a report if the device is currently assigned to an employee.
    if ($custody['type'] === 'assigned' && $holderEmpId !== '' && preg_match('/^[0-9]{1,10}$/D', $holderEmpId)) {
        $report = employee_device_report($pdo, $holderEmpId, $office);
        $report['highlight_asset_id'] = $assetId;
        return $report;
    }

    return null;
}

function employee_device_search_suggestions(PDO $pdo, string $term, ?string $office, int $limit = 12): array
{
    $term = trim($term);
    if ($term === '') {
        return ['matches' => [], 'total' => 0];
    }

    $aliases = $office === null ? [] : employee_company_aliases($office);
    $pattern = asset_category_search_pattern($term);
    $looseName = asset_employee_name_pattern($term);

    $matches = [];
    $seenEmpIds = [];

    // 1. Search employees in employee_info (by ID or loose name match).
    $empWhere = "(CAST(emp_id AS CHAR) LIKE ? ESCAPE '!' OR " . asset_search_ci("REPLACE(name, '.', ' ')") . " LIKE ? ESCAPE '!')";
    $empParams = [$pattern, $looseName];
    if ($aliases) {
        $marks = implode(', ', array_fill(0, count($aliases), '?'));
        $empWhere .= " AND TRIM(company) IN ($marks)";
        $empParams = array_merge($empParams, $aliases);
    }
    $empLimit = max(4, (int)ceil($limit / 2));
    $empStmt = $pdo->prepare("SELECT emp_id, name, designation, department, company
        FROM employee_info
        WHERE $empWhere
        ORDER BY (TRIM(LEADING '0' FROM CAST(emp_id AS CHAR)) = ?) DESC, name ASC
        LIMIT $empLimit");
    $empStmt->execute(array_merge($empParams, [ltrim($term, '0')]));
    foreach ($empStmt->fetchAll(PDO::FETCH_ASSOC) as $emp) {
        $empId = ltrim(trim((string)$emp['emp_id']), '0');
        if ($empId === '' || isset($seenEmpIds[$empId])) {
            continue;
        }
        $seenEmpIds[$empId] = true;
        $detail = implode(' · ', array_filter([
            'ID: ' . $empId,
            trim((string)($emp['designation'] ?? '')),
            trim((string)($emp['department'] ?? '')),
            employee_company_code((string)($emp['company'] ?? '')),
        ]));
        $matches[] = [
            'kind' => 'employee',
            'employee_id' => $empId,
            'asset_id' => '',
            'label' => trim((string)$emp['name']) ?: $empId,
            'user' => 'Employee',
            'detail' => $detail,
        ];
    }

    // 2. Search active assets (matching View section search module fields).
    $custom = "IF(JSON_VALID(a.custom_fields), a.custom_fields, '{}')";
    $assetConditions = [
        asset_search_ci("CAST(a.purbani_serial_number AS CHAR)") . " LIKE ? ESCAPE '!'",
        asset_search_ci("CAST(a.prd_serial_number AS CHAR)") . " LIKE ? ESCAPE '!'",
        "CAST(a.serial_no AS CHAR) LIKE ? ESCAPE '!'",
        asset_search_ci("CAST(a.brand_model AS CHAR)") . " LIKE ? ESCAPE '!'",
        asset_search_ci("CAST(a.item_name AS CHAR)") . " LIKE ? ESCAPE '!'",
        asset_search_ci("CAST(a.unique_code AS CHAR)") . " LIKE ? ESCAPE '!'",
    ];
    $assetParams = [$pattern, $pattern, $pattern, $pattern, $pattern, $pattern];

    foreach (['existing_user', 'existing_user_name', 'purchased_for_user'] as $jsonNameKey) {
        $expr = "REPLACE(COALESCE(JSON_UNQUOTE(JSON_EXTRACT($custom, '$.{$jsonNameKey}')), ''), '.', ' ')";
        $assetConditions[] = asset_search_ci($expr) . " LIKE ? ESCAPE '!'";
        $assetParams[] = $looseName;
    }
    foreach (['existing_user_id', 'purchased_for_user_id', 'user_id'] as $jsonIdKey) {
        $expr = "COALESCE(JSON_UNQUOTE(JSON_EXTRACT($custom, '$.{$jsonIdKey}')), '')";
        $assetConditions[] = "$expr LIKE ? ESCAPE '!'";
        $assetParams[] = $pattern;
    }

    $assetWhere = "COALESCE(a.delete_flag, 0) = 0 AND COALESCE(a.scrap_flag, 0) = 0
        AND (COALESCE(a.transfer_flag, 0) = 0 OR TRIM(a.location) = TRIM(a.company_code))
        AND (" . implode(' OR ', $assetConditions) . ")";
    if ($aliases) {
        $marks = implode(', ', array_fill(0, count($aliases), '?'));
        $assetWhere .= " AND TRIM(a.company_code) IN ($marks)";
        $assetParams = array_merge($assetParams, $aliases);
    }

    $remaining = max(6, $limit - count($matches) + 4);
    $assetStmt = $pdo->prepare("SELECT a.*, c.name AS category_name, c.slug AS category_slug
        FROM assets a JOIN categories c ON c.id = a.category_id
        WHERE $assetWhere
        ORDER BY (LOWER(TRIM(COALESCE(a.purbani_serial_number, ''))) = LOWER(?)) DESC,
                 (LOWER(TRIM(COALESCE(a.prd_serial_number, ''))) = LOWER(?)) DESC,
                 a.id DESC
        LIMIT $remaining");
    $assetStmt->execute(array_merge($assetParams, [$term, $term]));
    $assetRows = $assetStmt->fetchAll(PDO::FETCH_ASSOC);

    $hasTransfers = (bool)$pdo->query("SHOW COLUMNS FROM transfer_history LIKE 'internal_transfer_details'")->fetchColumn();
    $transfers = ($hasTransfers && $assetRows) ? journey_custody_transfers($pdo, array_column($assetRows, 'id')) : [];

    foreach ($assetRows as $row) {
        if (count($matches) >= $limit) {
            break;
        }
        $custody = journey_current_custody($pdo, $row, null, $transfers[(int)$row['id']] ?? []);
        $holderEmpId = ($custody['type'] === 'assigned') ? ltrim(trim((string)($custody['emp_id'] ?? '')), '0') : '';
        // Exclude unassigned, in-stock, returned, or office-only devices from employee device search.
        if ($custody['type'] !== 'assigned' || $holderEmpId === '' || !preg_match('/^[0-9]{1,10}$/D', $holderEmpId)) {
            continue;
        }
        $holderLabel = trim((string)($custody['holder_label'] ?? ''));
        $userBadge = trim($holderLabel . ' (' . $holderEmpId . ')');
        $tag = trim((string)($row['purbani_serial_number'] ?? ''));
        $serial = trim((string)($row['prd_serial_number'] ?? ''));
        $model = trim((string)($row['brand_model'] ?: $row['item_name'] ?: ''));
        $detail = implode(' · ', array_filter([
            $row['category_name'],
            $serial !== '' && $serial !== $tag ? $serial : '',
            $model !== '' && $model !== $tag ? $model : '',
            employee_company_code((string)($row['company_code'] ?? '')),
        ]));

        $matches[] = [
            'kind' => 'asset',
            'employee_id' => $holderEmpId,
            'asset_id' => (string)(int)$row['id'],
            'label' => $tag ?: ($serial ?: ($model ?: ('Asset #' . $row['id']))),
            'user' => $userBadge,
            'detail' => $detail,
        ];
    }

    return [
        'matches' => array_slice($matches, 0, $limit),
        'total' => count($matches),
    ];
}

function employee_device_resolve_search(PDO $pdo, string $query, ?string $office): array
{
    $query = trim($query);
    if ($query === '') {
        return ['type' => 'empty'];
    }

    // 1. Pure numeric Employee ID (1-10 digits) -> direct employee report (preserves exact legacy behavior).
    if (preg_match('/^[0-9]{1,10}$/D', $query)) {
        $id = ltrim($query, '0');
        if ($id !== '') {
            return ['type' => 'employee', 'employee_id' => $id];
        }
    }

    // 2. Exact Asset Tag or Product Serial match first.
    $aliases = $office === null ? [] : employee_company_aliases($office);
    $scopeSql = '';
    $scopeParams = [];
    if ($aliases) {
        $marks = implode(', ', array_fill(0, count($aliases), '?'));
        $scopeSql = " AND TRIM(a.company_code) IN ($marks)";
        $scopeParams = $aliases;
    }
    $exactStmt = $pdo->prepare("SELECT a.id FROM assets a
        WHERE COALESCE(a.delete_flag, 0) = 0 AND COALESCE(a.scrap_flag, 0) = 0
          AND (COALESCE(a.transfer_flag, 0) = 0 OR TRIM(a.location) = TRIM(a.company_code))
          AND (LOWER(TRIM(COALESCE(a.purbani_serial_number, ''))) = LOWER(?)
               OR LOWER(TRIM(COALESCE(a.prd_serial_number, ''))) = LOWER(?))
          $scopeSql
        ORDER BY a.id DESC LIMIT 1");
    $exactStmt->execute(array_merge([$query, $query], $scopeParams));
    $exactAssetId = (int)$exactStmt->fetchColumn();
    if ($exactAssetId > 0) {
        return ['type' => 'asset', 'asset_id' => $exactAssetId];
    }

    // 3. Fallback to broad suggestions (employee name / partial tag / model).
    $suggestions = employee_device_search_suggestions($pdo, $query, $office, 12);
    $matches = $suggestions['matches'];
    if (!$matches) {
        return ['type' => 'not_found', 'query' => $query];
    }
    if (count($matches) === 1) {
        $only = $matches[0];
        if ($only['kind'] === 'employee' && $only['employee_id'] !== '') {
            return ['type' => 'employee', 'employee_id' => $only['employee_id']];
        }
        return ['type' => 'asset', 'asset_id' => (int)$only['asset_id']];
    }

    return ['type' => 'multiple', 'query' => $query, 'matches' => $matches];
}
