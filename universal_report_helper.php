<?php

require_once __DIR__ . '/main_stock_helper.php';
require_once __DIR__ . '/product_journey_helper.php';
require_once __DIR__ . '/inventory_activity_helper.php';
require_once __DIR__ . '/asset_ledger_fields.php';

function universal_report_sections(): array
{
    return [
        'kpi' => ['label' => 'Executive KPI Summary', 'default' => true],
        'office_summary' => ['label' => 'Office-wise Inventory Summary', 'default' => true],
        'category_breakdown' => ['label' => 'Category-wise Breakdown', 'default' => true],
        'activity_summary' => ['label' => 'Office Activity & Operations', 'default' => true],
        'purchase_trend' => ['label' => 'Monthly Purchase Spend', 'default' => true],
        'department_summary' => ['label' => 'Department Breakdown', 'default' => false],
        'asset_list' => ['label' => 'Detailed Asset Register', 'default' => false],
    ];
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
            'sections' => ['kpi', 'office_summary', 'activity_summary', 'purchase_trend'],
        ],
    ];
}

function universal_report_collect_units(PDO $pdo, array $offices): array
{
    if (!$offices) {
        return [];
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
        string $condition = ''
    ) use (&$rows, &$seen, $offices): void {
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
        $rows[] = compact('office', 'category', 'status', 'product', 'tag', 'serial', 'qty', 'department', 'holder', 'spec', 'condition');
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
            (string)$item['status']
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
            'In Stock'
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
    $allAccessibleOffices = main_stock_scope('ALL');
    $requestedOffice = trim((string)($input['office'] ?? ''));
    if ($requestedOffice !== '' && !isset($allAccessibleOffices[$requestedOffice])) {
        $requestedOffice = '';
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

    $allUnits = universal_report_collect_units($pdo, $allAccessibleOffices);
    $availableCategories = [];
    $availableDepartments = [];
    foreach ($allUnits as $u) {
        $availableCategories[$u['category']] = true;
        if ($u['department'] !== '') {
            $availableDepartments[$u['department']] = true;
        }
    }
    ksort($availableCategories, SORT_NATURAL | SORT_FLAG_CASE);
    ksort($availableDepartments, SORT_NATURAL | SORT_FLAG_CASE);

    $filteredUnits = array_values(array_filter($allUnits, static function (array $u) use ($scopedOffices, $categoryFilter, $departmentFilter): bool {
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
    $activityData = inventory_activity($pdo, $scopedOffices);
    $financialModules = ['Purchases', 'Repairs', 'Upgrades'];
    $activityRows = [];
    $totalPurchaseSpendCents = 0;
    $monthlySpend = [];

    foreach ($activityData['groups'] as $moduleName => $records) {
        $matched = array_filter($records, static function (array $r) use ($since, $until): bool {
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

    // Employee counts by department (if permitted)
    $staffByDept = [];
    foreach ($activityData['people'] as $p) {
        $d = $p['department'] ?: 'Unspecified';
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
    $assetListCap = 500;
    $assetList = array_slice($filteredUnits, 0, $assetListCap);

    $tz = new DateTimeZone('Asia/Dhaka');
    $nowFormatted = (new DateTimeImmutable('now', $tz))->format('d M Y, h:i A') . ' (Dhaka)';
    $actorName = trim((string)($_SESSION['name'] ?? $_SESSION['user_name'] ?? 'User'));
    $actorId = trim((string)($_SESSION['emp_id'] ?? ''));

    return [
        'meta' => [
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
            'asset_list_capped' => $assetListTotal > $assetListCap,
        ],
        'kpi' => $kpi + ['purchase_spend_bdt' => round($totalPurchaseSpendCents / 100, 2)],
        'office_summary' => array_values($officeMatrix),
        'category_breakdown' => array_values($categoryMatrix),
        'activity_summary' => $activityRows,
        'purchase_trend' => $monthlySpendList,
        'department_summary' => $departmentRows,
        'asset_list' => $assetList,
    ];
}
