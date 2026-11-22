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
    $want = ['stock_in' => ['idx_stock_in_company' => '(`company_code`)'], 'assets' => ['idx_assets_company_stock' => '(`company_code`(100),`delete_flag`,`scrap_flag`)']];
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
function main_stock_snapshot(PDO $pdo, array $companies): array {
    require_once __DIR__ . '/office_transfer_helper.php';
    ensure_main_stock_schema($pdo);
    $categories = inventory_stock_categories();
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
            $items[] = ['source' => 'old', 'status' => $state === 'repair' ? 'Under repair' : 'Available', 'device' => $key, 'company' => $code,
                'name' => (string)$row['item'], 'model' => (string)$row['model'], 'tag' => (string)$row['tag'], 'serial' => (string)$row['hardware'], 'qty' => 1,
                'received' => (string)($row['office']['received_on'] ?? ''), 'origin' => ($row['office']['source'] ?? '') === 'it_clearance' ? 'IT clearance' : (($row['office']['source'] ?? '') === 'internal_return' ? 'Returned' : 'Office transfer')];
        }
    }

    // New Stock In (stock_in), using the same company rule as the New Stock In page.
    $ph = implode(',', array_fill(0, count($upper), '?'));
    $q = $pdo->prepare("SELECT s.*, p.category, p.product_name FROM stock_in s LEFT JOIN products p ON s.product_id = p.id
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
        $items[] = ['source' => 'new', 'status' => 'Available', 'device' => $key, 'company' => $company,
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
