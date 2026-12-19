<?php

require_once __DIR__ . '/employee_lookup_helper.php';
require_once __DIR__ . '/product_journey_helper.php';
require_once __DIR__ . '/dashboard_metrics_helper.php';

function company_stock_report(PDO $pdo, array $companies, string $view): array
{
    $report = [];
    foreach ($companies as $code => $name) {
        $report[$code] = ['name' => $name, 'units' => 0, 'assigned' => 0, 'old' => 0, 'new' => 0, 'products' => []];
    }
    if (!$report) {
        return $report;
    }

    if ($view === 'assigned') {
        return company_assigned_product_report($pdo, $report);
    }

    // Use the same available balances and receipt deduplication as Main Stock In.
    $snapshot = main_stock_snapshot($pdo, $companies, ensureIndexes: false);
    if ($view === 'total') {
        // Resolve location against every office, even when the report displays only one.
        $directory = dashboard_office_metrics($pdo, get_factory_names(), includeEmployees: false);
        foreach ($snapshot['companies'] as $stock) {
            $company = &$report[$stock['code']];
            $company['assigned'] = $directory[$stock['code']]['assets'] ?? 0;
            $company['old'] = $stock['old_available'] + $stock['old_repair'];
            $company['new'] = $stock['new'];
            $company['units'] = $company['assigned'] + $stock['total'];
            unset($company);
        }
        return $report;
    }

    $categories = array_column($snapshot['devices'], 'title', 'key');
    foreach ($snapshot['items'] as $item) {
        $company = &$report[$item['company']];
        $category = $categories[$item['device']];
        $name = trim($item['name']) ?: $category;
        $key = json_encode([$category, $name], JSON_THROW_ON_ERROR);
        $company['products'][$key] ??= ['category' => $category, 'name' => $name, 'quantity' => 0, 'old' => 0, 'new' => 0];
        $company['products'][$key][$item['source']] += $item['qty'];
        $company['products'][$key]['quantity'] += $item['qty'];
        $company[$item['source']] += $item['qty'];
        $company['units'] += $item['qty'];
        unset($company);
    }

    foreach ($report as &$company) {
        uasort($company['products'], static fn(array $a, array $b): int =>
            strnatcasecmp($a['category'], $b['category']) ?: strnatcasecmp($a['name'], $b['name']));
    }
    unset($company);
    return $report;
}

function company_assigned_product_report(PDO $pdo, array $report): array
{
    $aliases = [];
    foreach (array_keys($report) as $code) {
        foreach (employee_company_aliases($code) as $alias) {
            $aliases[mb_strtolower(trim($alias))] = $code;
        }
    }
    if (!$aliases) {
        return $report;
    }

    $marks = implode(',', array_fill(0, count($aliases), '?'));
    $assetColumns = $pdo->query('SHOW COLUMNS FROM assets')->fetchAll(PDO::FETCH_COLUMN);
    $holderColumns = array_intersect(['existing_user', 'existing_user_id'], $assetColumns);
    $holderFields = $holderColumns ? ', a.' . implode(', a.', $holderColumns) : '';
    $query = $pdo->prepare("SELECT a.id, a.company_code, a.item_name, a.present_condition, a.custom_fields,
            c.name AS category $holderFields
        FROM assets a JOIN categories c ON c.id = a.category_id
        WHERE COALESCE(a.delete_flag, 0) = 0 AND COALESCE(a.scrap_flag, 0) = 0
          AND (COALESCE(a.transfer_flag, 0) = 0 OR TRIM(a.location) = TRIM(a.company_code))
          AND LOWER(TRIM(a.company_code)) IN ($marks)
        ORDER BY c.name, a.item_name, a.id");
    $query->execute(array_keys($aliases));
    $assets = $query->fetchAll(PDO::FETCH_ASSOC);
    $transfers = [];
    foreach (array_chunk(array_column($assets, 'id'), 400) as $ids) {
        $transfers += journey_custody_transfers($pdo, $ids);
    }

    foreach ($assets as $asset) {
        $assetId = (int)$asset['id'];
        $custody = journey_current_custody($pdo, $asset, null, $transfers[$assetId] ?? []);
        if ($custody['type'] !== 'assigned') {
            continue;
        }
        $code = $aliases[mb_strtolower(trim($asset['company_code']))];
        ++$report[$code]['assigned'];
        ++$report[$code]['units'];
        $category = $asset['category'];
        $name = trim((string)$asset['item_name']) ?: $category;
        $employeeId = trim($custody['emp_id']);
        $employee = $custody['emp_name'];
        $holder = $employeeId !== '' ? [$employeeId, ''] : ['', mb_strtolower($employee)];
        $key = json_encode([$category, $name, $holder], JSON_THROW_ON_ERROR);
        $report[$code]['products'][$key] ??= [
            'category' => $category, 'name' => $name, 'employee_id' => $employeeId, 'employee' => $employee, 'quantity' => 0,
        ];
        if ($report[$code]['products'][$key]['employee'] === '' && $employee !== '') {
            $report[$code]['products'][$key]['employee'] = $employee;
        }
        ++$report[$code]['products'][$key]['quantity'];
    }

    return $report;
}
