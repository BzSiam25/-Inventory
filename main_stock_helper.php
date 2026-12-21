<?php
/**
 * Main Stock In = New Stock In (stock_in rows received from requisitions/purchases)
 *               + Old Stock In (returned / IT clearance / office-transfer devices held in stock).
 * Counts are computed live from the source tables, so there is no copy that can drift.
 */
require_once __DIR__ . '/stock_availability_helper.php';

/** Device categories shown on New Stock In and Main Stock In (key => display/matching rules). */
function inventory_stock_categories(): array {
    return [
    'laptop' => [
        'title' => 'Laptop',
        'icon' => 'fa-laptop',
        'class' => 'kpi-laptop',
        'slug' => 'laptop',
        'short_name' => 'LP',
        'aliases' => ['laptop', 'rf_laptop', 'rf-laptop', 'rf laptop']
    ],
    'desktop' => [
        'title' => 'Desktop PC',
        'icon' => 'fa-desktop',
        'class' => 'kpi-desktop',
        'slug' => 'desktop_pc',
        'short_name' => 'DC',
        'aliases' => ['desktop_pc', 'desktop-pc', 'desktop pc', 'desktop']
    ],
    'server' => [
        'title' => 'Server',
        'icon' => 'fa-server',
        'class' => 'kpi-server',
        'slug' => 'server',
        'short_name' => 'SVR',
        'aliases' => ['server']
    ],
    'printer' => [
        'title' => 'Printer',
        'icon' => 'fa-print',
        'class' => 'kpi-printer',
        'slug' => 'printer',
        'short_name' => 'PNTR',
        'aliases' => ['printer']
    ],
    'scanner' => [
        'title' => 'Scanner',
        'icon' => 'fa-qrcode',
        'class' => 'kpi-scanner',
        'slug' => 'scanner',
        'short_name' => 'SCN',
        'aliases' => ['scanner']
    ],
    'router-ap' => [
        'title' => 'Router & AP',
        'icon' => 'fa-wifi',
        'class' => 'kpi-router',
        'slug' => 'router_and_ap',
        'short_name' => 'RT',
        'aliases' => ['router and ap', 'router_and_ap', 'router-ap', 'router ap', 'router']
    ],
    'switch' => [
        'title' => 'Switch',
        'icon' => 'fa-network-wired',
        'class' => 'kpi-switch',
        'slug' => 'switch',
        'short_name' => 'SW',
        'aliases' => ['switch']
    ],
    'cctv' => [
        'title' => 'CCTV Camera',
        'icon' => 'fa-video',
        'class' => 'kpi-cctv',
        'slug' => 'cctv',
        'short_name' => 'CCTV',
        'aliases' => ['cctv', 'cctv camera', 'cctv_camera']
    ],
    'dvr-nvr' => [
        'title' => 'DVR / NVR',
        'icon' => 'fa-hard-drive',
        'class' => 'kpi-dvr',
        'slug' => 'dvr_nvr',
        'short_name' => 'DVR',
        'aliases' => ['dvr_nvr', 'dvr-nvr', 'dvr nvr', 'dvr', 'nvr']
    ],
    'photocopier' => [
        'title' => 'Photocopier',
        'icon' => 'fa-copy',
        'class' => 'kpi-photocopier',
        'slug' => 'photocopier',
        'short_name' => 'PHTR',
        'aliases' => ['photocopier']
    ],
    'projector' => [
        'title' => 'Projector',
        'icon' => 'fa-film',
        'class' => 'kpi-projector',
        'slug' => 'projector',
        'short_name' => 'PRJ',
        'aliases' => ['projector']
    ],
    'pabx' => [
        'title' => 'PABX',
        'icon' => 'fa-phone-volume',
        'class' => 'kpi-pabx',
        'slug' => 'pabx',
        'short_name' => 'PBX',
        'aliases' => ['pabx']
    ],
    'attendance' => [
        'title' => 'Attendance',
        'icon' => 'fa-fingerprint',
        'class' => 'kpi-attendance',
        'slug' => 'attendance_device',
        'short_name' => 'ATT',
        'aliases' => ['attendance_device', 'attendance-device', 'attendance device', 'attendance']
    ],
    'accessories' => [
        'title' => 'Accessories',
        'icon' => 'fa-boxes-stacked',
        'class' => 'kpi-accessories',
        'slug' => 'accessories_and_others',
        'short_name' => 'OTH',
        'aliases' => ['accessories_and_others', 'accessories and others', 'accessories']
    ]
];
}

/** Category key for a stock_in row (same matching the New Stock In cards always used), or null. */
function inventory_stock_entry_category(array $entry, array $categories): ?string {
    $p_cat  = strtolower(trim((string)($entry['category'] ?? '')));
    $p_norm = strtolower(preg_replace('/[^a-z0-9]/i', '', $p_cat));
    $u_id   = strtoupper(trim((string)($entry['unique_id'] ?? '')));
    $psn    = strtoupper(trim((string)($entry['purbani_serial_number'] ?? '')));
    $p_name = strtolower(trim((string)($entry['product_name'] ?? '')));
    $b_name = strtolower(trim((string)($entry['brand_model'] ?? '')));
    foreach ($categories as $key => $cfg) {
        if (!empty($cfg['short_name']) && ($u_id === $cfg['short_name'] || strpos($psn, '-' . $cfg['short_name'] . '-') !== false)) return $key;
        foreach ($cfg['aliases'] as $alias) {
            if ($p_cat === strtolower($alias) || $p_norm === strtolower(preg_replace('/[^a-z0-9]/i', '', $alias))) return $key;
        }
        if ($p_name !== '' || $b_name !== '') {
            $target = str_replace('_', '', $cfg['slug']);
            if (strpos(str_replace([' ', '_', '-'], '', $p_name), $target) !== false || strpos(str_replace([' ', '_', '-'], '', $b_name), $target) !== false) return $key;
        }
    }
    return null;
}

/** Category key for an asset category slug/name (Old Stock In rows). */
function inventory_stock_slug_category(string $slugOrName, array $categories): ?string {
    $norm = strtolower(preg_replace('/[^a-z0-9]/i', '', $slugOrName));
    foreach ($categories as $key => $cfg) {
        if ($norm === strtolower(preg_replace('/[^a-z0-9]/i', '', $cfg['slug']))) return $key;
        foreach ($cfg['aliases'] as $alias) if ($norm === strtolower(preg_replace('/[^a-z0-9]/i', '', $alias))) return $key;
    }
    return null;
}

/** Indexes the Main Stock In reads rely on (idempotent; no data is changed). */
function ensure_main_stock_schema(PDO $pdo): void {
    static $done = false;
    if ($done) return;
    $done = true;
    $want = [
        'stock_in' => [
            'idx_stock_in_company' => '(`company_code`)',
            'idx_stock_in_prod_company' => '(`product_id`,`company_code`(50))',
        ],
        'assets' => [
            'idx_assets_company_stock' => '(`company_code`(100),`delete_flag`,`scrap_flag`)',
            'idx_assets_cat_company_stock' => '(`category_id`,`company_code`(50),`delete_flag`,`scrap_flag`)',
        ],
    ];
    foreach ($want as $table => $indexes) {
        try {
            $have = array_column($pdo->query("SHOW INDEX FROM `$table`")->fetchAll(PDO::FETCH_ASSOC), 'Key_name');
            foreach ($indexes as $name => $cols) if (!in_array($name, $have, true)) $pdo->exec("ALTER TABLE `$table` ADD INDEX `$name` $cols");
        } catch (Throwable $e) {
            error_log('Main stock index skipped: ' . $e->getMessage());
        }
    }
}

/** Companies the signed-in account may see in Main Stock In. Super Admin: all (or one chosen); others: own company only. */
function main_stock_scope(?string $requested): array {
    $all = get_factory_names();
    if (is_super_admin()) {
        if ($requested !== null && $requested !== '' && $requested !== 'ALL') {
            if (!isset($all[$requested])) throw new InvalidArgumentException('Unknown company.');
            return [$requested => $all[$requested]];
        }
        return $all;
    }
    $own = get_user_company();
    if ($own === '' || !isset($all[$own])) throw new RuntimeException('Your account has no company.');
    return [$own => $all[$own]];
}

/**
 * Live Main Stock In snapshot for the given companies.
 * New stock: available units from stock_in (same rules as New Stock In).
 * Old stock: devices held in Old Stock In (available or under repair).
 */
function main_stock_snapshot(PDO $pdo, array $companies, bool $ensureIndexes = true): array {
    require_once __DIR__ . '/office_transfer_helper.php';
    if ($ensureIndexes) ensure_main_stock_schema($pdo);
    $categories = inventory_stock_all_categories($pdo);
    $codes = array_keys($companies);
    $upper = array_map('strtoupper', $codes);
    $devices = [];
    foreach ($categories as $key => $cfg) $devices[$key] = ['key' => $key, 'title' => $cfg['title'], 'icon' => $cfg['icon'], 'new' => 0, 'old_available' => 0, 'old_repair' => 0, 'total' => 0, 'companies' => []];
    $devices['other'] = ['key' => 'other', 'title' => 'Other devices', 'icon' => 'fa-cube', 'new' => 0, 'old_available' => 0, 'old_repair' => 0, 'total' => 0, 'companies' => []];
    $companyTotals = [];
    foreach ($companies as $code => $name) $companyTotals[$code] = ['code' => $code, 'name' => $name, 'new' => 0, 'old_available' => 0, 'old_repair' => 0, 'total' => 0];
    $items = [];
    $add = function (string $key, string $company, string $bucket, int $qty) use (&$devices, &$companyTotals) {
        $devices[$key][$bucket] += $qty;
        $devices[$key]['total'] += $qty;
        $devices[$key]['companies'][$company] = ($devices[$key]['companies'][$company] ?? 0) + $qty;
        if (isset($companyTotals[$company])) { $companyTotals[$company][$bucket] += $qty; $companyTotals[$company]['total'] += $qty; }
    };

    // Old Stock In first, so a unit that is in both places is counted once (as old stock).
    $oldTags = [];
    foreach ($codes as $code) {
        foreach (old_stock_assets($pdo, $code) as $row) {
            $state = $row['return']['state'] ?? '';
            if (!in_array($state, ['available', 'repair'], true)) continue;
            $key = inventory_stock_slug_category((string)($row['slug'] ?? $row['category']), $categories) ?? inventory_stock_slug_category((string)$row['category'], $categories) ?? 'other';
            $bucket = $state === 'repair' ? 'old_repair' : 'old_available';
            $add($key, $code, $bucket, 1);
            foreach ([$row['tag'] ?? '', $row['hardware'] ?? ''] as $id) if (trim((string)$id) !== '') $oldTags[$code . '|' . strtolower(trim((string)$id))] = true;
            $items[] = ['source' => 'old', 'asset_id' => (int)$row['id'], 'status' => $state === 'repair' ? 'Under repair' : 'Available', 'device' => $key, 'company' => $code,
                'name' => (string)$row['item'], 'model' => (string)$row['model'], 'tag' => (string)$row['tag'], 'serial' => (string)$row['hardware'], 'qty' => 1,
                'received' => (string)($row['office']['received_on'] ?? ''), 'origin' => ($row['office']['source'] ?? '') === 'it_clearance' ? 'IT clearance' : (($row['office']['source'] ?? '') === 'internal_return' ? 'Returned' : 'Office transfer')];
        }
    }

    // New Stock In (stock_in), using the same company rule as the New Stock In page.
    $ph = implode(',', array_fill(0, count($upper), '?'));
    $q = $pdo->prepare("SELECT s.*, p.category, p.product_name FROM stock_in s LEFT JOIN stock_catalog p ON s.product_id = p.id
        WHERE UPPER(TRIM(s.company_code)) IN ($ph) OR ((s.company_code IS NULL OR TRIM(s.company_code) = '') AND UPPER(TRIM(s.consignee_company)) IN ($ph))");
    $q->execute(array_merge($upper, $upper));
    $byUpper = array_combine($upper, $codes);
    foreach (stock_rows_with_custody($pdo, $q->fetchAll(PDO::FETCH_ASSOC)) as $entry) {
        $qty = stock_unit_availability($entry)['available'];
        if ($qty <= 0) continue;
        $company = $byUpper[strtoupper(trim((string)($entry['company_code'] ?: $entry['consignee_company'])))] ?? null;
        if ($company === null) continue;
        if ($qty === 1) {
            foreach ([$entry['purbani_serial_number'] ?? '', $entry['prd_serial_number'] ?? ''] as $id) {
                if (trim((string)$id) !== '' && isset($oldTags[$company . '|' . strtolower(trim((string)$id))])) continue 2;
            }
        }
        $key = inventory_stock_entry_category($entry, $categories) ?? 'other';
        $add($key, $company, 'new', $qty);
        $items[] = ['source' => 'new', 'stock_in_id' => (int)$entry['id'], 'status' => 'Available', 'device' => $key, 'company' => $company,
            'name' => (string)($entry['product_name'] ?? ''), 'model' => (string)($entry['brand_model'] ?? ''), 'tag' => (string)($entry['purbani_serial_number'] ?? ''), 'serial' => (string)($entry['prd_serial_number'] ?? ''), 'qty' => $qty,
            'received' => (string)($entry['sr_date'] ?: substr((string)($entry['created_at'] ?? ''), 0, 10)), 'origin' => trim((string)($entry['requisition_id'] ?? '')) !== '' ? 'Requisition ' . $entry['requisition_id'] : 'Direct stock in'];
    }

    if ($devices['other']['total'] === 0) unset($devices['other']);
    $totals = ['new' => 0, 'old_available' => 0, 'old_repair' => 0, 'total' => 0];
    foreach ($devices as $d) foreach ($totals as $k => $_) $totals[$k] += $d[$k];
    usort($items, fn($a, $b) => strcmp($b['received'], $a['received']) ?: strcmp($a['name'], $b['name']));
    $payload = ['companies' => array_values($companyTotals), 'devices' => array_values($devices), 'totals' => $totals, 'items' => $items];
    $payload['version'] = substr(hash('sha256', json_encode($payload)), 0, 16);
    $payload['generated_at'] = date('c');
    return $payload;
}

/** Built-in categories plus any active custom categories defined in the `categories` table. */
function inventory_stock_all_categories(PDO $pdo): array {
    $categories = inventory_stock_categories();
    try {
        $rows = $pdo->query("SELECT id, name, slug, icon_class, short_name FROM categories WHERE status = 'active' OR status IS NULL ORDER BY id ASC")->fetchAll(PDO::FETCH_ASSOC);
        foreach ($rows as $row) {
            $slug = trim((string)($row['slug'] ?? ''));
            $name = trim((string)($row['name'] ?? ''));
            if ($slug === '' || $name === '') continue;
            if (inventory_stock_slug_category($slug, $categories) !== null || inventory_stock_slug_category($name, $categories) !== null) {
                continue;
            }
            $key = strtolower(preg_replace('/[^a-z0-9]+/', '-', $slug));
            $key = trim($key, '-');
            if ($key === '' || isset($categories[$key])) continue;
            $icon = trim((string)($row['icon_class'] ?? ''));
            if (preg_match('/fa-[a-z0-9-]+/i', $icon, $m)) {
                $icon = $m[0];
            } else {
                $icon = 'fa-cube';
            }
            $categories[$key] = [
                'title' => $name,
                'icon' => $icon,
                'class' => 'kpi-custom',
                'slug' => str_replace('-', '_', $slug),
                'short_name' => strtoupper(trim((string)($row['short_name'] ?? ''))),
                'aliases' => array_values(array_unique([$slug, str_replace('-', '_', $slug), str_replace('_', '-', $slug), strtolower($name)])),
            ];
        }
    } catch (Throwable $e) {}
    return $categories;
}

/** Build a clean human-readable specifications summary from custom_fields or stock_in fields. */
function main_stock_extract_specs(array $fields, string $rawSpec = ''): string {
    $parts = [];
    $rawSpec = trim($rawSpec);
    if ($rawSpec !== '' && !in_array(strtolower($rawSpec), ['n/a', 'na', 'null', '-'], true)) {
        $parts[] = $rawSpec;
    }
    $specLabels = [
        'processor' => 'CPU',
        'motherboard' => 'MB',
        'ram' => 'RAM',
        'ssd' => 'SSD',
        'nv' => 'NVMe',
        'hdd' => 'HDD',
        'display_size' => 'Display',
        'specification' => 'Spec',
        'type' => 'Type',
        'color_bw' => 'Color',
        'mode' => 'Mode',
        'used_for' => 'Purpose',
    ];
    foreach ($specLabels as $k => $label) {
        $v = trim((string)($fields[$k] ?? ''));
        if ($v === '' || in_array(strtolower($v), ['n/a', 'na', 'null', '-'], true)) continue;
        if ($k === 'specification' && $rawSpec !== '' && strcasecmp($v, $rawSpec) === 0) continue;
        $parts[] = $label . ': ' . $v;
    }
    return implode(' · ', array_unique($parts));
}

/**
 * Real-time per-product Main Stock In snapshot (New Stock In + Old Stock In with full unit data).
 */
function main_stock_product_snapshot(PDO $pdo, string $deviceKey, array $companies): array {
    require_once __DIR__ . '/office_transfer_helper.php';
    ensure_main_stock_schema($pdo);

    $categories = inventory_stock_all_categories($pdo);
    $deviceKey = strtolower(trim($deviceKey));
    $resolvedKey = null;
    if ($deviceKey === 'other') {
        $resolvedKey = 'other';
    } elseif (isset($categories[$deviceKey])) {
        $resolvedKey = $deviceKey;
    } else {
        $resolvedKey = inventory_stock_slug_category($deviceKey, $categories);
    }
    if ($resolvedKey === null) {
        throw new InvalidArgumentException('Unknown product category.');
    }

    $deviceMeta = $resolvedKey === 'other'
        ? ['key' => 'other', 'title' => 'Other devices', 'icon' => 'fa-cube', 'slug' => 'other', 'short_name' => '']
        : [
            'key' => $resolvedKey,
            'title' => $categories[$resolvedKey]['title'],
            'icon' => $categories[$resolvedKey]['icon'],
            'slug' => $categories[$resolvedKey]['slug'],
            'short_name' => $categories[$resolvedKey]['short_name'] ?? '',
        ];

    $codes = array_keys($companies);
    $upper = array_map('strtoupper', $codes);
    $companyTotals = [];
    foreach ($companies as $code => $name) {
        $companyTotals[$code] = ['code' => $code, 'name' => $name, 'new' => 0, 'old_available' => 0, 'old_repair' => 0, 'total' => 0];
    }

    $totals = [
        'new' => 0,
        'old_available' => 0,
        'old_repair' => 0,
        'total' => 0,
        'total_value' => 0.0,
        'active_deployed' => 0,
    ];
    $items = [];
    $oldTags = [];

    // 1. Fetch Old Stock In items for this product (with full asset details)
    $assetDetailsMap = [];
    $ph = implode(',', array_fill(0, count($upper), '?'));
    try {
        $aq = $pdo->prepare("SELECT a.*, c.name AS cat_name, c.slug AS cat_slug FROM assets a LEFT JOIN categories c ON c.id = a.category_id WHERE UPPER(TRIM(a.company_code)) IN ($ph) AND a.delete_flag = 0 AND a.scrap_flag = 0");
        $aq->execute($upper);
        foreach ($aq->fetchAll(PDO::FETCH_ASSOC) as $ar) {
            $aKey = inventory_stock_slug_category((string)($ar['cat_slug'] ?? $ar['cat_name'] ?? ''), $categories)
                ?? inventory_stock_slug_category((string)($ar['cat_name'] ?? ''), $categories)
                ?? 'other';
            if ($aKey !== $resolvedKey) continue;
            $assetDetailsMap[(int)$ar['id']] = $ar;
            $cf = json_decode((string)($ar['custom_fields'] ?? '{}'), true) ?: [];
            $retState = $cf['return_stock']['state'] ?? '';
            if (!in_array($retState, ['available', 'repair'], true) && strcasecmp(trim((string)($ar['present_condition'] ?? '')), 'In Stock') !== 0) {
                $totals['active_deployed']++;
            }
        }
    } catch (Throwable $e) {}

    foreach ($codes as $code) {
        foreach (old_stock_assets($pdo, $code) as $row) {
            $state = $row['return']['state'] ?? '';
            if (!in_array($state, ['available', 'repair'], true)) continue;
            $key = inventory_stock_slug_category((string)($row['slug'] ?? $row['category']), $categories)
                ?? inventory_stock_slug_category((string)$row['category'], $categories)
                ?? 'other';
            if ($key !== $resolvedKey) continue;

            $bucket = $state === 'repair' ? 'old_repair' : 'old_available';
            $totals[$bucket]++;
            $totals['total']++;
            if (isset($companyTotals[$code])) {
                $companyTotals[$code][$bucket]++;
                $companyTotals[$code]['total']++;
            }
            foreach ([$row['tag'] ?? '', $row['hardware'] ?? ''] as $idVal) {
                if (trim((string)$idVal) !== '') {
                    $oldTags[$code . '|' . strtolower(trim((string)$idVal))] = true;
                }
            }

            $assetRow = $assetDetailsMap[(int)$row['id']] ?? [];
            $cf = json_decode((string)($assetRow['custom_fields'] ?? '{}'), true) ?: [];
            $ret = $row['return'] ?? [];
            $prev = $row['previous'] ?? [];
            $orig = $row['purchase_origin'] ?? [];
            $unitPrice = (float)($assetRow['unit_price'] ?? 0);
            if ($unitPrice > 0) $totals['total_value'] += $unitPrice;

            $prevLabel = implode(' · ', array_filter([
                trim((string)($prev['name'] ?? '')),
                !empty($prev['emp_id']) ? ('ID: ' . $prev['emp_id']) : '',
                trim((string)($prev['department'] ?? '')),
            ]));
            $origLabel = implode(' · ', array_filter([
                trim((string)($orig['name'] ?? '')),
                !empty($orig['emp_id']) ? ('ID: ' . $orig['emp_id']) : '',
                trim((string)($orig['department'] ?? '')),
            ]));
            if (strcasecmp($origLabel, 'Not recorded') === 0) $origLabel = '';

            $items[] = [
                'record_id' => 'OLD-' . (int)$row['id'],
                'asset_id' => (int)$row['id'],
                'source' => 'old',
                'source_label' => 'Old Stock In',
                'status' => $state === 'repair' ? 'Under repair' : 'Available',
                'condition' => (string)($ret['condition'] ?? $row['condition'] ?? 'Working'),
                'company' => $code,
                'company_name' => $companies[$code] ?? $code,
                'name' => (string)($row['item'] ?? ''),
                'model' => (string)($row['model'] ?? ''),
                'tag' => (string)($row['tag'] ?? ''),
                'serial' => (string)($row['hardware'] ?? ''),
                'qty' => 1,
                'received' => (string)($row['office']['received_on'] ?? ($ret['returned_on'] ?? '')),
                'origin' => ($row['office']['source'] ?? '') === 'it_clearance'
                    ? 'IT clearance'
                    : (($row['office']['source'] ?? '') === 'internal_return' ? 'Returned' : 'Office transfer'),
                'location' => (string)($ret['location'] ?? ($assetRow['location'] ?? 'IT Store')),
                'specification' => main_stock_extract_specs($cf),
                'vendor' => trim((string)($assetRow['purchase_from'] ?? '')),
                'purchase_date' => trim((string)($assetRow['purchase_date'] ?? '')),
                'challan_no' => '',
                'requisition_id' => '',
                'warranty' => trim((string)($assetRow['warranty_period'] ?? '')),
                'unit_price' => $unitPrice,
                'total_cost' => $unitPrice,
                'purchased_for' => $origLabel,
                'previous_holder' => $prevLabel,
                'cycle' => (int)($ret['cycle'] ?? 1),
                'comments' => trim((string)($ret['note'] ?? ($assetRow['comments'] ?? ''))),
            ];
        }
    }

    // 2. Fetch New Stock In items for this product (with full stock_in + product details)
    $q = $pdo->prepare("SELECT s.*, p.category, p.product_name FROM stock_in s LEFT JOIN stock_catalog p ON s.product_id = p.id
        WHERE UPPER(TRIM(s.company_code)) IN ($ph) OR ((s.company_code IS NULL OR TRIM(s.company_code) = '') AND UPPER(TRIM(s.consignee_company)) IN ($ph))");
    $q->execute(array_merge($upper, $upper));
    $byUpper = array_combine($upper, $codes);

    foreach (stock_rows_with_custody($pdo, $q->fetchAll(PDO::FETCH_ASSOC)) as $entry) {
        $qty = stock_unit_availability($entry)['available'];
        if ($qty <= 0) continue;
        $company = $byUpper[strtoupper(trim((string)($entry['company_code'] ?: $entry['consignee_company'])))] ?? null;
        if ($company === null) continue;
        if ($qty === 1) {
            foreach ([$entry['purbani_serial_number'] ?? '', $entry['prd_serial_number'] ?? ''] as $idVal) {
                if (trim((string)$idVal) !== '' && isset($oldTags[$company . '|' . strtolower(trim((string)$idVal))])) continue 2;
            }
        }
        $key = inventory_stock_entry_category($entry, $categories) ?? 'other';
        if ($key !== $resolvedKey) continue;

        $totals['new'] += $qty;
        $totals['total'] += $qty;
        if (isset($companyTotals[$company])) {
            $companyTotals[$company]['new'] += $qty;
            $companyTotals[$company]['total'] += $qty;
        }

        $unitPrice = (float)($entry['unit_price'] ?? 0);
        $totalCost = (float)($entry['total_cost'] ?? 0);
        if ($unitPrice <= 0 && $totalCost > 0 && $qty > 0) {
            $unitPrice = $totalCost / $qty;
        }
        $lineVal = $unitPrice > 0 ? ($unitPrice * $qty) : $totalCost;
        if ($lineVal > 0) $totals['total_value'] += $lineVal;

        $specData = json_decode((string)($entry['specification_data'] ?? '{}'), true);
        if (!is_array($specData)) $specData = [];
        $wParts = array_filter([
            trim((string)($entry['replacement_warranty'] ?? '')) !== '' ? ('Repl: ' . trim((string)$entry['replacement_warranty'])) : '',
            trim((string)($entry['service_warranty'] ?? '')) !== '' ? ('Svc: ' . trim((string)$entry['service_warranty'])) : '',
        ]);
        $pfLabel = implode(' · ', array_filter([
            trim((string)($entry['purchase_for_user'] ?? '')),
            trim((string)($entry['purchased_for_user_id'] ?? '')) !== '' ? ('ID: ' . trim((string)$entry['purchased_for_user_id'])) : '',
            trim((string)($entry['purchased_user_dept'] ?? '')),
        ]));
        $reqId = trim((string)($entry['requisition_id'] ?? ''));

        $items[] = [
            'record_id' => 'NEW-' . (int)$entry['id'],
            'stock_in_id' => (int)$entry['id'],
            'source' => 'new',
            'source_label' => 'New Stock In',
            'status' => 'Available',
            'condition' => trim((string)($entry['present_status'] ?? 'In Stock')) ?: 'In Stock',
            'company' => $company,
            'company_name' => $companies[$company] ?? $company,
            'name' => (string)($entry['product_name'] ?? ''),
            'model' => (string)($entry['brand_model'] ?? ''),
            'tag' => (string)($entry['purbani_serial_number'] ?? ''),
            'serial' => (string)($entry['prd_serial_number'] ?? ''),
            'qty' => $qty,
            'received' => (string)($entry['sr_date'] ?: substr((string)($entry['created_at'] ?? ''), 0, 10)),
            'origin' => $reqId !== '' ? ('Requisition ' . $reqId) : 'Direct stock in',
            'location' => 'Main Stock / IT Store',
            'specification' => main_stock_extract_specs($specData, (string)($entry['specification'] ?? '')),
            'vendor' => trim((string)($entry['purchase_from'] ?? '')),
            'purchase_date' => trim((string)($entry['sr_date'] ?? '')),
            'challan_no' => trim((string)($entry['challan_no'] ?? '')),
            'requisition_id' => $reqId,
            'warranty' => implode(' · ', $wParts),
            'unit_price' => $unitPrice,
            'total_cost' => $lineVal,
            'purchased_for' => $pfLabel,
            'previous_holder' => '',
            'cycle' => 0,
            'comments' => trim((string)($entry['comments'] ?? '')),
        ];
    }

    usort($items, fn($a, $b) => strcmp($b['received'], $a['received']) ?: strcmp($a['tag'], $b['tag']) ?: strcmp($a['name'], $b['name']));

    $allDeviceLinks = [];
    foreach ($categories as $k => $c) {
        $allDeviceLinks[] = ['key' => $k, 'title' => $c['title'], 'icon' => $c['icon']];
    }

    $payload = [
        'device' => $deviceMeta,
        'companies' => array_values($companyTotals),
        'totals' => $totals,
        'items' => $items,
        'all_devices' => $allDeviceLinks,
    ];
    $payload['version'] = substr(hash('sha256', json_encode($payload)), 0, 16);
    $payload['generated_at'] = date('c');
    return $payload;
}
