<?php

require_once __DIR__ . '/main_stock_helper.php';
require_once __DIR__ . '/product_journey_helper.php';
require_once __DIR__ . '/inventory_activity_helper.php';
require_once __DIR__ . '/asset_ledger_fields.php';

function universal_report_sections(): array
{
    return [
        'events'=>['label'=>'Activity details','default'=>false],
        'kpi' => ['label' => 'Asset Overview', 'default' => true],
        'office_summary' => ['label' => 'Office-wise Inventory Summary', 'default' => true],
        'category_breakdown' => ['label' => 'Category-wise Breakdown', 'default' => true],
        'activity_summary' => ['label' => 'Office Activity & Operations', 'default' => true],
        'purchase_trend' => ['label' => 'Monthly Purchase Spend', 'default' => true],
        'purchase_history' => ['label' => 'Purchase History', 'default' => false],
        'department_summary' => ['label' => 'Department Breakdown', 'default' => false],
        'asset_list' => ['label' => 'Detailed Asset Register', 'default' => false],
    ];
}

function report_topics(): array
{
    return [
        'stock'=>['Stock Out','Old stock receipts'],
        'transfers'=>['Transfers'],
        'requisitions'=>['Product requisitions','Email requisitions','Service requisitions'],
        'maintenance'=>['Repairs','Upgrades','Component movements'],
        'approvals'=>['Operation approvals','Asset approvals','Column requests','Draft column requests'],
    ];
}

function report_columns(): array
{
    return ['office'=>'Office','category'=>'Category','product'=>'Product / model','tag'=>'Purbani serial',
        'serial'=>'Product serial','status'=>'Status','qty'=>'Units','assignment'=>'Assignment',
        'holder'=>'Holder','department'=>'Department','section'=>'Section','designation'=>'Designation',
        'spec'=>'Specification','condition'=>'Condition'];
}

function universal_report_modules(): array
{
    $modules = [
        'overview' => [
            'label' => 'Asset Overview',
            'icon' => 'fa-chart-pie',
            'title' => 'Asset Overview Report',
            'sections' => ['kpi', 'office_summary', 'category_breakdown'],
        ],
        'purchases' => [
            'label' => 'Purchase History',
            'icon' => 'fa-receipt',
            'title' => 'Purchase History Report',
            'sections' => ['purchase_trend', 'purchase_history'],
        ],
        'register' => [
            'label' => 'Asset Register',
            'icon' => 'fa-laptop',
            'title' => 'Asset Register Report',
            'sections' => ['asset_list'],
        ],
        'departments' => [
            'label' => 'Departments',
            'icon' => 'fa-sitemap',
            'title' => 'Department Breakdown Report',
            'sections' => ['department_summary'],
        ],
        'activity' => [
            'label' => 'Office Activity',
            'icon' => 'fa-exchange-alt',
            'title' => 'Office Activity Report',
            'sections' => ['activity_summary'],
        ],
        'stock' => ['label'=>'Stock','icon'=>'fa-boxes','title'=>'Stock on hand and issues','sections'=>['category_breakdown','asset_list','activity_summary','events']],
        'employees' => ['label'=>'Employees','icon'=>'fa-users','title'=>'Employee assignments','sections'=>['department_summary','asset_list']],
        'scrap' => ['label'=>'Scrap','icon'=>'fa-recycle','title'=>'Scrap register','sections'=>['category_breakdown','asset_list']],
        'custom' => [
            'label' => 'Custom',
            'icon' => 'fa-sliders-h',
            'title' => 'IT Asset Report',
            'sections' => null,
        ],
    ];
    foreach (['transfers'=>'right-left','requisitions'=>'clipboard-list','maintenance'=>'wrench','approvals'=>'check-double'] as $key=>$icon) {
        $modules[$key] = ['label'=>ucfirst($key),'icon'=>'fa-'.$icon,'title'=>ucfirst($key).' report','sections'=>['activity_summary','events']];
    }
    $modules['activity']['sections'][] = 'events';
    return $modules;
}

function universal_report_presets(): array
{
    return [
        'management' => [
            'label' => 'Monthly Management Report',
            'sections' => ['kpi', 'office_summary', 'category_breakdown', 'activity_summary', 'purchase_trend'],
        ],
        'audit' => [
            'label' => 'Full Inventory Audit',
            'sections' => ['kpi', 'office_summary', 'category_breakdown', 'department_summary', 'asset_list'],
        ],
        'procurement' => [
            'label' => 'Procurement & Spend',
            'sections' => ['kpi', 'office_summary', 'activity_summary', 'purchase_trend', 'purchase_history'],
        ],
    ];
}

function universal_report_collect_units(PDO $pdo, array $offices, bool $withPrices = false): array
{
    if (!$offices) {
        return [];
    }
    $prices = [];
    if ($withPrices) {
        require_once __DIR__ . '/purchase_history_ledger_helper.php';
        $ledger = purchase_history_ledger_sql($pdo);
        $slots = implode(',', array_fill(0, count($offices), '?'));
        $exclude = $pdo->query("SHOW TABLES LIKE 'purchase_history_delete'")->fetchColumn()
            ? 'AND NOT EXISTS (SELECT 1 FROM purchase_history_delete h WHERE h.source_type=u.src_type AND h.source_id=u.raw_id)' : '';
        $query = $pdo->prepare("SELECT u.src_type, u.raw_id, u.unit_price FROM ($ledger) u
            WHERE UPPER(TRIM(u.company_code)) IN ($slots) AND u.unit_price > 0 $exclude");
        $query->execute(array_map('strtoupper', array_keys($offices)));
        while ($priceRow = $query->fetch(PDO::FETCH_ASSOC)) {
            $prices[$priceRow['src_type']][$priceRow['raw_id']] = number_format((float)$priceRow['unit_price'], 2, '.', '');
        }
    }
    $stock = main_stock_snapshot($pdo, $offices, ensureIndexes: false);
    $categories = inventory_stock_all_categories($pdo);
    $titles = array_column($stock['devices'], 'title', 'key');
    $rows = [];
    $seen = [];
    $returned = [];

    $add = static function (
        string $office,
        string $category,
        string $status,
        string $product,
        string $tag,
        string $serial,
        int $qty = 1,
        string $department = '',
        string $holder = '',
        string $spec = '',
        string $condition = '', string $assignment = '', string $section = '', string $designation = '',
        string $price = ''
    ) use (&$rows, &$seen, $offices, $withPrices): void {
        if (!isset($offices[$office])) {
            return;
        }
        if ($qty === 1) {
            $keys = [];
            foreach (['tag' => $tag, 'hardware' => $serial] as $kind => $value) {
                $id = journey_linkable_serial($value);
                if ($id !== '') {
                    $keys[] = $office . '|' . $kind . '|' . strtoupper($id);
                }
            }
            foreach ($keys as $key) {
                if (isset($seen[$key])) {
                    return;
                }
            }
            foreach ($keys as $key) {
                $seen[$key] = true;
            }
        }
        $row = compact('office', 'category', 'status', 'product', 'tag', 'serial', 'qty', 'department', 'holder', 'spec', 'condition','assignment','section','designation');
        if ($withPrices) $row['price'] = $price;
        $rows[] = $row;
    };

    $marks = implode(',', array_fill(0, count($offices), '?'));
    $officeKeys = array_keys($offices);

    try {
        $scrap = $pdo->prepare("SELECT company_code, item_name, brand_model, purbani_serial_number, prd_serial_number, present_condition FROM scrap WHERE company_code IN ($marks)");
        $scrap->execute($officeKeys);
        foreach ($scrap->fetchAll(PDO::FETCH_ASSOC) as $row) {
            $name = (string)($row['item_name'] ?: $row['brand_model'] ?: 'Scrap');
            $key = inventory_stock_slug_category($name, $categories);
            $add(
                (string)$row['company_code'],
                (string)($titles[$key] ?? $name),
                'Scrap',
                (string)($row['brand_model'] ?: $name),
                (string)($row['purbani_serial_number'] ?? ''),
                (string)($row['prd_serial_number'] ?? ''),
                1,
                '',
                '',
                '',
                (string)($row['present_condition'] ?: 'Scrap')
            );
        }
    } catch (PDOException $e) {
        if ((int)($e->errorInfo[1] ?? 0) !== 1146) {
            throw $e;
        }
    }

    foreach ($stock['items'] as $item) {
        if ($item['source'] !== 'old') {
            continue;
        }
        if (!empty($item['asset_id']) && isset($returned[$item['asset_id']])) continue;
        $returned[$item['asset_id']] = true;
        $add(
            (string)$item['company'],
            (string)($titles[$item['device']] ?? $item['device']),
            $item['status'] === 'Under repair' ? 'Under repair' : 'Old stock',
            (string)$item['name'],
            (string)$item['tag'],
            (string)$item['serial'],
            1,
            '',
            'Old Stock In',
            '',
            (string)$item['status'],
            price: $prices['asset'][$item['asset_id']] ?? ''
        );
    }

    $assets = $pdo->prepare(
        "SELECT a.id, a.company_code, a.location, a.transfer_flag, a.item_name, a.brand_model,
                a.purbani_serial_number, a.prd_serial_number, a.present_condition, a.custom_fields,
                c.name AS category, c.slug
         FROM assets a
         LEFT JOIN categories c ON c.id = a.category_id
         WHERE a.delete_flag = 0 AND a.scrap_flag = 0
           AND (a.company_code IN ($marks) OR a.location IN ($marks))
         ORDER BY a.id DESC"
    );
    $assets->execute([...$officeKeys, ...$officeKeys]);
    $allFactories = get_factory_names();
    $stockAssets = [];
    $receipts = [];

    foreach ($assets->fetchAll(PDO::FETCH_ASSOC) as $a) {
        if (isset($returned[$a['id']])) {
            continue;
        }
        $location = trim((string)$a['location']);
        if ($a['transfer_flag'] && !isset($allFactories[$location])) {
            continue;
        }
        $office = isset($allFactories[$location]) ? $location : (string)$a['company_code'];
        if (!isset($offices[$office])) {
            continue;
        }
        $fields = json_decode($a['custom_fields'] ?: '{}', true);
        if (!is_array($fields)) {
            $fields = [];
        }
        $public = asset_ledger_public_item((string)($a['slug'] ?? ''), $fields);
        $scope = (string)($fields['allocation_scope'] ?? $fields['assignment_type'] ?? '');
        $department = trim((string)(($fields['allocation_department'] ?? '') ?: ($fields['existing_dept'] ?? $fields['assigned_department'] ?? $fields['user_dept'] ?? '')));
        $state = (string)($fields['return_stock']['state'] ?? '');
        $condition = strtolower(trim((string)$a['present_condition']));

        $holderName = '';
        $holderType = '';
        foreach (['existing_user', 'existing_user_name'] as $nf) {
            if (trim((string)($fields[$nf] ?? '')) !== '') {
                $holderName = trim((string)$fields[$nf]);
                break;
            }
        }
        $holderId = trim((string)($fields['existing_user_id'] ?? $fields['user_id'] ?? ''));
        foreach (['existing_user_id', 'existing_user', 'existing_user_name', 'user_id'] as $field) {
            if (journey_linkable_serial((string)($fields[$field] ?? '')) !== '') {
                $holderType = 'Employee';
                break;
            }
        }
        if (in_array($scope, ['department', 'office'], true)) {
            $holderType = 'Department';
        }
        $holderLabel = $holderName !== ''
            ? trim($holderName . ($holderId !== '' ? " ($holderId)" : ''))
            : ($holderId !== '' ? "ID: $holderId" : ($department !== '' ? $department : ''));

        $status = match (true) {
            $condition === 'out of order' => 'Scrap',
            $state === 'repair' || $condition === 'under repair' => 'Under repair',
            $state === 'available' || $condition === 'stock in hand' => 'Old stock',
            $scope === 'stock' || ($condition === 'in stock' && $holderType === '') => 'New stock',
            $holderType !== '' => 'Assigned',
            default => 'Unassigned',
        };

        $specParts = [];
        foreach (['processor' => 'CPU', 'ram' => 'RAM', 'ssd' => 'SSD', 'hdd' => 'HDD', 'nv' => 'NVMe', 'specification' => 'Spec'] as $sk => $sl) {
            $sv = trim(asset_ledger_value($public, $sk, $sl));
            if ($sv !== '' && strtoupper($sv) !== 'N/A' && strtolower($sv) !== 'none') {
                $specParts[] = "$sl: $sv";
                if (count($specParts) >= 3) {
                    break;
                }
            }
        }

        $key = inventory_stock_slug_category((string)$a['slug'], $categories);
        $args = [
            $office,
            (string)($titles[$key] ?? $a['category'] ?? 'Other devices'),
            $status,
            (string)($a['brand_model'] ?: $a['item_name'] ?: ''),
            (string)($a['purbani_serial_number'] ?? ''),
            (string)($a['prd_serial_number'] ?? ''),
            1,
            $status === 'Assigned' ? $department : '',
            $status === 'Assigned' ? $holderLabel : '',
            implode(' · ', $specParts),
            (string)($a['present_condition'] ?: $status),
            $status === 'Assigned' ? $holderType : '',
            $status === 'Assigned' ? (string)($fields['allocation_section'] ?? $fields['existing_section'] ?? $fields['section'] ?? '') : '',
            $status === 'Assigned' ? (string)($fields['existing_designation'] ?? $fields['designation'] ?? '') : '',
            $prices['asset'][$a['id']] ?? '',
        ];
        if ($status === 'New stock') {
            $stockAssets[] = [$args, (int)($fields['source_stock_in_id'] ?? 0)];
        } else {
            $add(...$args);
        }
    }

    foreach ($stock['items'] as $item) {
        if ($item['source'] !== 'new') {
            continue;
        }
        $receipts[$item['stock_in_id']] = true;
        $add(
            (string)$item['company'],
            (string)($titles[$item['device']] ?? $item['device']),
            'New stock',
            (string)$item['name'],
            (string)$item['tag'],
            (string)$item['serial'],
            (int)$item['qty'],
            '',
            'New Stock In',
            '',
            'In Stock',
            price: $prices['stock_in'][$item['stock_in_id']] ?? ''
        );
    }

    foreach ($stockAssets as [$args, $receipt]) {
        if (!isset($receipts[$receipt])) {
            $add(...$args);
        }
    }

    return $rows;
}

function universal_report_build(PDO $pdo, array $input): array
{
    $mode = (string)($input['module'] ?? 'overview');
    $search = trim((string)($input['q'] ?? ''));
    $statusFilter = trim((string)($input['status'] ?? ''));
    $canBuy = inventory_can_module($pdo, 'purchases');
    $topics = report_topics()[$mode] ?? null;
    $allAccessibleOffices = main_stock_scope('ALL');
    $requestedOffice = trim((string)($input['office'] ?? ''));
    if ($requestedOffice !== '' && !isset($allAccessibleOffices[$requestedOffice])) {
        throw new InvalidArgumentException('Office unavailable');
    }
    $scopedOffices = $requestedOffice !== ''
        ? [$requestedOffice => $allAccessibleOffices[$requestedOffice]]
        : $allAccessibleOffices;

    $categoryFilter = trim((string)($input['category'] ?? ''));
    $departmentFilter = trim((string)($input['department'] ?? ''));
    $since = trim((string)($input['since'] ?? ''));
    $until = trim((string)($input['until'] ?? ''));
    if ($since !== '' && !preg_match('/^\d{4}-\d{2}-\d{2}$/D', $since)) {
        $since = '';
    }
    if ($until !== '' && !preg_match('/^\d{4}-\d{2}-\d{2}$/D', $until)) {
        $until = '';
    }
    if ($since !== '' && $until !== '' && $since > $until) {
        [$since, $until] = [$until, $since];
    }

    $validSectionKeys = array_keys(universal_report_sections());
    $selectedSections = $input['sections'] ?? null;
    if (!is_array($selectedSections) || !$selectedSections) {
        $selectedSections = array_keys(array_filter(universal_report_sections(), static fn($s) => !empty($s['default'])));
    } else {
        $selectedSections = array_values(array_intersect($validSectionKeys, array_map('strval', $selectedSections)));
        if (!$selectedSections) {
            $selectedSections = ['kpi', 'office_summary'];
        }
    }

    if (!$canBuy) $selectedSections = array_values(array_diff($selectedSections,['purchase_trend','purchase_history']));
    $allUnits = universal_report_collect_units($pdo, $scopedOffices, $mode === 'stock' && $canBuy);
    if (!inventory_can_module($pdo,'employees') && !inventory_can_module($pdo,'employee_devices') && !inventory_can_module($pdo,'assets')) {
        foreach ($allUnits as &$unit) {
            $unit['holder'] = $unit['section'] = $unit['designation'] = '';
        }
        unset($unit);
    }
    $availableStatuses = [];
    $allUnits = array_filter($allUnits, static fn($u)=>match($mode) {
        'stock'=>in_array($u['status'],['Old stock','New stock','Under repair'],true),
        'employees'=>$u['assignment']==='Employee',
        'scrap'=>$u['status']==='Scrap',
        default=>true,
    });
    $availableCategories = [];
    $availableDepartments = [];
    foreach ($allUnits as $u) {
        $availableStatuses[$u['status']] = true;
        $availableCategories[$u['category']] = true;
        if ($u['department'] !== '') {
            $availableDepartments[$u['department']] = true;
        }
    }
    ksort($availableCategories, SORT_NATURAL | SORT_FLAG_CASE);
    ksort($availableDepartments, SORT_NATURAL | SORT_FLAG_CASE);

    $filteredUnits = array_values(array_filter($allUnits, static function (array $u) use ($scopedOffices, $categoryFilter, $departmentFilter, $search, $mode, $statusFilter): bool {
        if ($statusFilter !== '' && $u['status'] !== $statusFilter) return false;
        if ($search !== '' && stripos(implode(' ', $u), $search) === false) return false;
        if (!isset($scopedOffices[$u['office']])) {
            return false;
        }
        if ($categoryFilter !== '' && $u['category'] !== $categoryFilter) {
            return false;
        }
        if ($departmentFilter !== '' && $u['department'] !== $departmentFilter) {
            return false;
        }
        return true;
    }));

    $statuses = ['Assigned', 'New stock', 'Old stock', 'Under repair', 'Scrap', 'Unassigned'];
    $kpi = ['total' => 0] + array_fill_keys($statuses, 0);
    $officeMatrix = [];
    foreach ($scopedOffices as $code => $name) {
        $officeMatrix[$code] = ['code' => $code, 'name' => $name, 'total' => 0] + array_fill_keys($statuses, 0);
    }
    $categoryMatrix = [];
    $deptCounts = [];

    foreach ($filteredUnits as $u) {
        $qty = (int)$u['qty'];
        $st = $u['status'];
        $kpi['total'] += $qty;
        if (isset($kpi[$st])) {
            $kpi[$st] += $qty;
        }
        if (isset($officeMatrix[$u['office']])) {
            $officeMatrix[$u['office']]['total'] += $qty;
            if (isset($officeMatrix[$u['office']][$st])) {
                $officeMatrix[$u['office']][$st] += $qty;
            }
        }
        if (!isset($categoryMatrix[$u['category']])) {
            $categoryMatrix[$u['category']] = ['category' => $u['category'], 'total' => 0] + array_fill_keys($statuses, 0);
        }
        $categoryMatrix[$u['category']]['total'] += $qty;
        if (isset($categoryMatrix[$u['category']][$st])) {
            $categoryMatrix[$u['category']][$st] += $qty;
        }
        if ($st === 'Assigned') {
            $deptKey = $u['department'] !== '' ? $u['department'] : 'Unspecified';
            $deptCounts[$deptKey] = ($deptCounts[$deptKey] ?? 0) + $qty;
        }
    }

    uasort($categoryMatrix, static fn($a, $b) => $b['total'] <=> $a['total']);
    arsort($deptCounts);

    // Activity & Procurement Summary (respects module permissions & date range)
    $activityData = inventory_activity($pdo, $scopedOffices, true);
    $events = [];
    $financialModules = ['Purchases', 'Repairs', 'Upgrades'];
    $activityRows = [];
    $totalPurchaseSpendCents = 0;
    $monthlySpend = [];

    foreach ($activityData['groups'] as $moduleName => $records) {
        if ($topics !== null && !in_array($moduleName,$topics,true)) continue;
        $matched = array_filter($records, static function (array $r) use ($since, $until, $mode, $moduleName, $search): bool {
            if (($mode === 'activity' || (isset(report_topics()[$mode]) && $mode !== 'stock')) && $search !== ''
                && stripos($moduleName.' '.$r['reference'].' '.$r['status'],$search) === false) return false;
            if ($since === '' && $until === '') {
                return true;
            }
            if ($r['day'] === '') {
                return false;
            }
            if ($since !== '' && $r['day'] < $since) {
                return false;
            }
            if ($until !== '' && $r['day'] > $until) {
                return false;
            }
            return true;
        });

        $qtySum = 0;
        $amountCents = 0;
        $statusBreakdown = [];
        foreach ($matched as $r) {
            $events[] = ['module'=>$moduleName] + $r;
            $qtySum += (int)$r['qty'];
            $amountCents += (int)$r['amount'];
            $statusBreakdown[$r['status']] = ($statusBreakdown[$r['status']] ?? 0) + (int)$r['qty'];
            if ($moduleName === 'Purchases' && $r['day'] !== '') {
                $month = substr($r['day'], 0, 7);
                if (!isset($monthlySpend[$month])) {
                    $monthlySpend[$month] = ['month' => $month, 'qty' => 0, 'amount_cents' => 0];
                }
                $monthlySpend[$month]['qty'] += (int)$r['qty'];
                $monthlySpend[$month]['amount_cents'] += (int)$r['amount'];
            }
        }
        if ($moduleName === 'Purchases') {
            $totalPurchaseSpendCents = $amountCents;
            $purchaseTotalUnits = $qtySum;
            $purchaseUnitPrices = [];
            foreach ($matched as $pr) {
                if ((int)$pr['amount'] > 0 && (int)$pr['qty'] > 0) {
                    $purchaseUnitPrices[] = ((int)$pr['amount']) / ((int)$pr['qty']);
                }
            }
            $purchaseMinCents = $purchaseUnitPrices ? min($purchaseUnitPrices) : null;
            $purchaseMaxCents = $purchaseUnitPrices ? max($purchaseUnitPrices) : null;
            $purchaseAvgCents = ($qtySum > 0 && $amountCents > 0) ? ($amountCents / $qtySum) : null;
        }

        $isFinancial = in_array($moduleName, $financialModules, true);
        $breakdownParts = [];
        foreach ($statusBreakdown as $stLabel => $stVal) {
            $breakdownParts[] = $stLabel . ': ' . number_format($stVal);
        }
        $activityRows[] = [
            'module' => $moduleName,
            'total_qty' => $qtySum,
            'is_financial' => $isFinancial,
            'amount_bdt' => $isFinancial ? round($amountCents / 100, 2) : null,
            'breakdown' => implode(' · ', $breakdownParts) ?: 'No records in period',
        ];
    }

    krsort($monthlySpend);
    $monthlySpendList = array_values(array_map(static fn($m) => [
        'month' => $m['month'],
        'qty' => $m['qty'],
        'amount_bdt' => round($m['amount_cents'] / 100, 2),
    ], array_slice($monthlySpend, 0, 12)));

    // Purchase History rows from purchase_history_ledger_sql
    // Uses the exact same visibility & deduplication rules as purchase_history.php and Dashboard.
    $purchaseHistoryAll = [];
    if ($canBuy && $scopedOffices && in_array($mode,['custom','purchases','overview'],true)) try {
        require_once __DIR__ . '/purchase_history_ledger_helper.php';
        $ledgerSql = purchase_history_ledger_sql($pdo);
        $hasDeleteTable = false;
        try {
            $tables = array_flip($pdo->query('SHOW TABLES')->fetchAll(PDO::FETCH_COLUMN));
            $hasDeleteTable = isset($tables['purchase_history_delete']);
        } catch (Throwable $e) {}
        $pWhere = ['1=1'];
        if ($hasDeleteTable) {
            $pWhere[] = 'NOT EXISTS (SELECT 1 FROM purchase_history_delete h WHERE h.source_type=u.src_type AND h.source_id=u.raw_id)';
        }
        $pParams = [];
        $scopeCodes = array_keys($scopedOffices);
        if ($scopeCodes) {
            $marks = implode(',', array_fill(0, count($scopeCodes), '?'));
            $pWhere[] = "UPPER(TRIM(u.company_code)) IN ($marks)";
            $pParams = array_merge($pParams, array_map('strtoupper', $scopeCodes));
        }

        if ($since !== '') {
            $pWhere[] = 'DATE(u.purchase_date) >= ?';
            $pParams[] = $since;
        }
        if ($until !== '') {
            $pWhere[] = 'DATE(u.purchase_date) <= ?';
            $pParams[] = $until;
        }
        $pStmt = $pdo->prepare(
            "SELECT u.src_type, u.raw_id, u.purchase_date, u.company_code, u.category_name,
                    u.product_name, u.brand_model, u.asset_tag, u.serial_no, u.purchase_from,
                    u.quantity, u.unit_price, u.total_cost, u.requisition_id, u.challan_no,
                    IF(u.src_type='asset', JSON_UNQUOTE(COALESCE(JSON_EXTRACT(u.custom_data,'$.source_stock_in_id'),
                        JSON_EXTRACT(u.custom_data,'$.stock_in_id'))), NULL) AS receipt
             FROM ($ledgerSql) u
             WHERE " . implode(' AND ', $pWhere) . "
             ORDER BY u.src_type DESC, u.raw_id DESC"
        );
        $pStmt->execute($pParams);
        $seenPurchases = [];
        foreach ($pStmt->fetchAll(PDO::FETCH_ASSOC) as $pr) {
            $offKey = employee_company_code((string)($pr['company_code'] ?? 'HO')) ?: 'HO';
            $ids = [];
            if (($pr['src_type'] ?? '') === 'stock_in') {
                $ids[] = 'receipt:' . $pr['raw_id'];
            } elseif ((int)($pr['receipt'] ?? 0) > 0) {
                $ids[] = 'receipt:' . (int)$pr['receipt'];
            }
            foreach (['asset_tag', 'serial_no'] as $field) {
                $val = journey_linkable_serial((string)($pr[$field] ?? ''));
                if ($val !== '') {
                    $ids[] = $offKey . ':' . $field . ':' . strtoupper($val);
                }
            }
            foreach ($ids as $id) {
                if (isset($seenPurchases[$id])) {
                    continue 2;
                }
            }
            foreach ($ids as $id) {
                $seenPurchases[$id] = true;
            }
            $dateStr = trim((string)($pr['purchase_date'] ?? ''));
            if ($dateStr === '0000-00-00' || $dateStr === '') {
                $dateStr = '';
            } else {
                $dateStr = substr($dateStr, 0, 10);
            }
            $qty = max(0, (int)($pr['quantity'] ?? 0));
            $cost = round((float)($pr['total_cost'] ?? 0), 2);
            $unit = round((float)($pr['unit_price'] ?? 0), 2);
            if ($unit <= 0 && $qty > 0 && $cost > 0) {
                $unit = round($cost / $qty, 2);
            }
            $prodName = trim((string)($pr['product_name'] ?? ''));
            $brandModel = trim((string)($pr['brand_model'] ?? ''));
            $productDisplay = $brandModel !== '' && stripos($brandModel, $prodName) === false
                ? trim($prodName . ($prodName !== '' ? ' · ' : '') . $brandModel)
                : ($prodName !== '' ? $prodName : $brandModel);
            $purchaseHistoryAll[] = [
                'date' => $dateStr,
                'office' => $offKey,
                'category' => trim((string)($pr['category_name'] ?? 'General')) ?: 'General',
                'product' => $productDisplay,
                'asset_tag' => trim((string)($pr['asset_tag'] ?? '')),
                'serial_no' => trim((string)($pr['serial_no'] ?? '')),
                'invoice' => trim((string)($pr['challan_no'] ?? '')),
                'vendor' => trim((string)($pr['purchase_from'] ?? '')),
                'requisition_id' => trim((string)($pr['requisition_id'] ?? '')),
                'qty' => $qty,
                'unit_price_bdt' => $unit,
                'total_cost_bdt' => $cost,
            ];
        }
        usort($purchaseHistoryAll, static fn($a, $b) => strcmp($b['date'], $a['date']));
    } catch (Throwable $e) {
        throw new RuntimeException('Purchase data unavailable', 0, $e);
    }
    if ($mode === 'purchases' || ($mode === 'custom' && $canBuy)) {
        if ($mode === 'purchases' && $search !== '') $purchaseHistoryAll = array_values(array_filter($purchaseHistoryAll, static fn($p)=>stripos(implode(' ', $p),$search)!==false));
        if ($mode === 'purchases') {
            foreach ($purchaseHistoryAll as $purchase) $availableCategories[$purchase['category']] = true;
            if ($categoryFilter !== '') $purchaseHistoryAll = array_values(array_filter($purchaseHistoryAll, static fn($p)=>$p['category']===$categoryFilter));
        }
        $monthlySpend = [];
        $totalPurchaseSpendCents = 0;
        foreach ($purchaseHistoryAll as $row) {
            $month = substr($row['date'],0,7) ?: 'Undated';
            $monthlySpend[$month] ??= ['month'=>$month,'qty'=>0,'amount_bdt'=>0];
            $monthlySpend[$month]['qty'] += $row['qty'];
            $monthlySpend[$month]['amount_bdt'] += $row['total_cost_bdt'];
            $totalPurchaseSpendCents += (int)round($row['total_cost_bdt']*100);
        }
        $monthlySpendList = array_values($monthlySpend);
    }
    usort($events,static fn($a,$b)=>strcmp($b['day'],$a['day']));
    $purchaseHistoryTotal = count($purchaseHistoryAll);
    $purchaseHistory = $purchaseHistoryAll;

    // Employee counts by department (if permitted)
    $staffByDept = [];
    foreach ($activityData['people'] as $p) {
        $d = $p['department'] ?: 'Unspecified';
        if ($departmentFilter !== '' && $d !== $departmentFilter) continue;
        $staffByDept[$d] = ($staffByDept[$d] ?? 0) + (int)$p['qty'];
    }
    $departmentRows = [];
    $allDepts = array_unique(array_merge(array_keys($deptCounts), array_keys($staffByDept)));
    foreach ($allDepts as $d) {
        $departmentRows[] = [
            'department' => $d,
            'assigned_assets' => $deptCounts[$d] ?? 0,
            'employees' => $staffByDept[$d] ?? 0,
        ];
    }
    usort($departmentRows, static fn($a, $b) => $b['assigned_assets'] <=> $a['assigned_assets'] ?: $b['employees'] <=> $a['employees']);

    $assetListTotal = count($filteredUnits);
    $assetList = $filteredUnits;

    $tz = new DateTimeZone('Asia/Dhaka');
    $nowFormatted = (new DateTimeImmutable('now', $tz))->format('d M Y, h:i A') . ' (Dhaka)';
    $actorName = trim((string)($_SESSION['name'] ?? $_SESSION['user_name'] ?? 'User'));
    $actorId = trim((string)($_SESSION['emp_id'] ?? ''));

    return [
        'events'=>$events,
        'meta' => [
            'statuses'=>array_keys($availableStatuses),
            'missing'=>array_values(array_intersect($activityData['missing'], $topics ?? $activityData['missing'])),
            'generated_at' => $nowFormatted,
            'generated_by' => trim($actorName . ($actorId !== '' ? " ($actorId)" : '')),
            'office_code' => $requestedOffice,
            'office_label' => $requestedOffice !== '' ? $allAccessibleOffices[$requestedOffice] . " ($requestedOffice)" : 'All Accessible Offices (' . count($allAccessibleOffices) . ')',
            'category' => $categoryFilter,
            'department' => $departmentFilter,
            'since' => $since,
            'until' => $until,
            'date_range_label' => ($since !== '' || $until !== '')
                ? (($since ?: 'Start') . ' to ' . ($until ?: 'Today'))
                : 'All Dates',
            'sections' => $selectedSections,
            'available_offices' => $allAccessibleOffices,
            'available_categories' => array_keys($availableCategories),
            'available_departments' => array_keys($availableDepartments),
            'asset_list_total' => $assetListTotal,
            'asset_list_capped' => false,
            'purchase_history_total' => $purchaseHistoryTotal,
            'purchase_history_capped' => false,
        ],
        'kpi' => $kpi + ['purchase_spend_bdt' => round($totalPurchaseSpendCents / 100, 2)],
        'office_summary' => array_values($officeMatrix),
        'category_breakdown' => array_values($categoryMatrix),
        'activity_summary' => $activityRows,
        'purchase_trend' => $monthlySpendList,
        'purchase_history' => $purchaseHistory,
        'department_summary' => $departmentRows,
        'asset_list' => $assetList,
    ];
}
