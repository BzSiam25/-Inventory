<?php

require_once __DIR__ . '/old_stock_ledger_helper.php';
/**
 * Unified Stock Out Ledger Helper
 * Combines dispatches from BOTH:
 *   1. New Stock In (`stock_out` table)
 *   2. Old Stock In (`transfer_history` where event = 'return_stock_reassign')
 * Live-computed from source tables with full device, recipient, origin, and audit details.
 */

function stock_out_format_category_label(?string $raw): string {
    $raw = trim((string)$raw);
    if ($raw === '') {
        return 'General';
    }
    $map = [
        'laptop' => 'Laptop',
        'desktop_pc' => 'Desktop-PC',
        'desktop-pc' => 'Desktop-PC',
        'server' => 'Server',
        'printer' => 'Printer',
        'scanner' => 'Scanner',
        'router_and_ap' => 'Router and AP',
        'router-and-ap' => 'Router and AP',
        'switch' => 'Switch',
        'photocopier' => 'Photocopier',
        'dvr_nvr' => 'DVR-NVR',
        'dvr-nvr' => 'DVR-NVR',
        'cctv' => 'CCTV Camera',
        'projector' => 'Projector',
        'pabx' => 'PABX',
        'attendance_device' => 'Attendance Device',
        'attendance-device' => 'Attendance Device',
        'accessories_and_others' => 'Accessories and Others',
        'accessories-and-others' => 'Accessories and Others',
    ];
    $key = strtolower($raw);
    if (isset($map[$key])) {
        return $map[$key];
    }
    return ucwords(str_replace(['_', '-'], ' ', $raw));
}

function stock_out_operator_map(PDO $pdo): array {
    $map = [];
    foreach (['admin', 'employee_info'] as $table) {
        try {
            $rows = $pdo->query("SELECT emp_id, name FROM `$table`")->fetchAll(PDO::FETCH_ASSOC);
            foreach ($rows as $r) {
                $id = trim((string)($r['emp_id'] ?? ''));
                $name = trim((string)($r['name'] ?? ''));
                if ($id !== '' && $name !== '' && !isset($map[$id])) {
                    $map[$id] = $name;
                }
            }
        } catch (Throwable $e) {}
    }
    return $map;
}

function stock_out_parse_remarks_meta(string $remarks): array {
    $meta = ['brand_model' => '', 'serial' => '', 'user' => '', 'dept' => ''];
    if ($remarks === '') {
        return $meta;
    }
    if (preg_match('/Brand:\s*([^|)]+)/i', $remarks, $m)) {
        $meta['brand_model'] = trim($m[1]);
    }
    if (preg_match('/(?:S\/N|Serial|Tag):\s*([^|)]+)/i', $remarks, $m)) {
        $meta['serial'] = trim($m[1]);
    }
    if (preg_match('/User:\s*([^|)]+)/i', $remarks, $m)) {
        $meta['user'] = trim($m[1]);
    }
    if (preg_match('/Dept:\s*([^|)]+)/i', $remarks, $m)) {
        $meta['dept'] = trim($m[1]);
    }
    return $meta;
}

function stock_out_collect_ledger(PDO $pdo, array $options, array $companyNamesMap = []): array {
    $selectedCompany = strtoupper(trim((string)($options['company'] ?? 'ALL')));
    $sourceFilter = strtolower(trim((string)($options['source'] ?? 'all')));
    if (!in_array($sourceFilter, ['all', 'new_stock', 'old_stock'], true)) {
        $sourceFilter = 'all';
    }
    $search = trim((string)($options['search'] ?? ''));
    $categoryFilter = trim((string)($options['category'] ?? ''));
    $startDate = trim((string)($options['start_date'] ?? ''));
    $endDate = trim((string)($options['end_date'] ?? ''));

    $operators = stock_out_operator_map($pdo);
    $empInfoMap = [];
    try {
        foreach ($pdo->query("SELECT emp_id, name, designation, department, section, company FROM employee_info")->fetchAll(PDO::FETCH_ASSOC) as $e) {
            $eid = trim((string)($e['emp_id'] ?? ''));
            if ($eid !== '') {
                $empInfoMap[$eid] = $e;
            }
        }
    } catch (Throwable $e) {}

    $allRecords = [];
    $hasOldStockLedger = old_stock_ledger_installed($pdo);

    // ------------------------------------------------------------------
    // 1. NEW STOCK IN -> STOCK OUT (`stock_out` table)
    // ------------------------------------------------------------------
    $soParams = [];
    $soWhere = $hasOldStockLedger ? "s.source_type <> 'old_stock_in'" : '1=1';
    if ($selectedCompany !== 'ALL') {
        $soWhere .= ' AND UPPER(TRIM(COALESCE(NULLIF(s.company_code, ""), "HO"))) = :comp';
        $soParams[':comp'] = $selectedCompany;
    }
    $soSql = "
        SELECT
            s.*,
            COALESCE(NULLIF(JSON_UNQUOTE(JSON_EXTRACT(s.catalog_snapshot, '$.name')), 'null'),p.product_name) AS product_name,
            COALESCE(NULLIF(JSON_UNQUOTE(JSON_EXTRACT(s.catalog_snapshot, '$.category')), 'null'),p.category) AS product_category,
            e.name AS receiver_name,
            e.designation AS receiver_designation,
            e.department AS receiver_department,
            e.section AS receiver_section,
            e.company AS receiver_company
        FROM stock_out s
        LEFT JOIN stock_catalog p ON s.product_id = p.id
        LEFT JOIN employee_info e ON s.emp_id = e.emp_id
        WHERE {$soWhere}
        ORDER BY s.out_date DESC, s.id DESC
    ";
    $soRows = [];
    try {
        $st = $pdo->prepare($soSql);
        $st->execute($soParams);
        $soRows = $st->fetchAll(PDO::FETCH_ASSOC);
    } catch (Throwable $e) {
        error_log('stock_out query failed: ' . $e->getMessage());
    }

    foreach ($soRows as $row) {
        $co = strtoupper(trim((string)($row['company_code'] ?: 'HO')));
        $remarks = trim((string)($row['remarks'] ?? ''));
        $parsed = stock_out_parse_remarks_meta($remarks);
        $empId = trim((string)($row['emp_id'] ?? ''));
        $empInfo = ($empId !== '' && isset($empInfoMap[$empId])) ? $empInfoMap[$empId] : [];
        $receiverName = trim((string)($row['receiver_name'] ?? ''));
        if ($receiverName === '' && !empty($empInfo['name'])) {
            $receiverName = trim((string)$empInfo['name']);
        }
        if ($receiverName === '' && $parsed['user'] !== '') {
            $receiverName = $parsed['user'];
        }
        if ($receiverName === '') {
            $receiverName = ($empId !== '' && strtoupper($empId) !== 'N/A') ? ('Employee #' . $empId) : 'Unknown';
        }
        $receiverDesig = trim((string)($row['receiver_designation'] ?? ($empInfo['designation'] ?? '')));
        $receiverDept = trim((string)($row['receiver_department'] ?? ($empInfo['department'] ?? $parsed['dept'])));
        $receiverSection = trim((string)($row['receiver_section'] ?? ($empInfo['section'] ?? '')));

        $psn = '';
        $hwSn = '';
        $brandModel = $parsed['brand_model'];
        $vendor = '';
        $challan = '';
        $reqId = '';
        $warranty = '';
        $condition = 'New / Issued';
        $unitPrice = 0.0;

        if ($parsed['serial'] !== '') {
            if (preg_match('/^[A-Z0-9]+-[A-Z0-9]+-\d+$/i', $parsed['serial'])) {
                $psn = $parsed['serial'];
            } else {
                $hwSn = $parsed['serial'];
            }
            // Try enriching with linked asset / stock_in details
            try {
                $aq = $pdo->prepare("SELECT purbani_serial_number, prd_serial_number, brand_model, purchase_from, warranty_period, present_condition, unit_price FROM assets WHERE company_code = ? AND (purbani_serial_number = ? OR prd_serial_number = ?) LIMIT 1");
                $aq->execute([$co, $parsed['serial'], $parsed['serial']]);
                if ($ar = $aq->fetch(PDO::FETCH_ASSOC)) {
                    $psn = $psn ?: trim((string)($ar['purbani_serial_number'] ?? ''));
                    $hwSn = $hwSn ?: trim((string)($ar['prd_serial_number'] ?? ''));
                    $brandModel = $brandModel ?: trim((string)($ar['brand_model'] ?? ''));
                    $vendor = trim((string)($ar['purchase_from'] ?? ''));
                    $warranty = trim((string)($ar['warranty_period'] ?? ''));
                    $condition = trim((string)($ar['present_condition'] ?? '')) ?: $condition;
                    $unitPrice = (float)($ar['unit_price'] ?? 0);
                }
            } catch (Throwable $e) {}
            try {
                $sq = $pdo->prepare("SELECT brand_model, purbani_serial_number, prd_serial_number, purchase_from, challan_no, requisition_id, replacement_warranty, service_warranty, unit_price FROM stock_in WHERE (company_code = ? OR consignee_company = ?) AND (purbani_serial_number = ? OR prd_serial_number = ?) ORDER BY id DESC LIMIT 1");
                $sq->execute([$co, $co, $parsed['serial'], $parsed['serial']]);
                if ($sr = $sq->fetch(PDO::FETCH_ASSOC)) {
                    $psn = $psn ?: trim((string)($sr['purbani_serial_number'] ?? ''));
                    $hwSn = $hwSn ?: trim((string)($sr['prd_serial_number'] ?? ''));
                    $brandModel = $brandModel ?: trim((string)($sr['brand_model'] ?? ''));
                    $vendor = $vendor ?: trim((string)($sr['purchase_from'] ?? ''));
                    $challan = trim((string)($sr['challan_no'] ?? ''));
                    $reqId = trim((string)($sr['requisition_id'] ?? ''));
                    $wParts = array_filter([trim((string)($sr['replacement_warranty'] ?? '')), trim((string)($sr['service_warranty'] ?? ''))]);
                    if ($warranty === '' && $wParts) {
                        $warranty = implode(' / ', $wParts);
                    }
                    if ($unitPrice <= 0) {
                        $unitPrice = (float)($sr['unit_price'] ?? 0);
                    }
                }
            } catch (Throwable $e) {}
        }

        $productName = trim((string)($row['product_name'] ?? ''));
        if ($productName === '') {
            $productName = 'Product #' . (int)($row['product_id'] ?? 0);
        }
        $catLabel = stock_out_format_category_label($row['product_category'] ?? '');
        $outDate = substr((string)($row['out_date'] ?? ''), 0, 10);
        $createdAt = (string)($row['created_at'] ?? '');

        $allRecords[] = [
            'record_key' => 'NEW-' . (int)$row['id'],
            'raw_id' => (int)$row['id'],
            'source_type' => 'new_stock',
            'source_label' => 'New Stock In',
            'source_origin' => $reqId !== '' ? ('New Stock In · Req ' . $reqId) : 'New Stock In',
            'out_date' => $outDate,
            'created_at' => $createdAt,
            'company_code' => $co,
            'company_name' => $companyNamesMap[$co] ?? $co,
            'product_id' => (int)($row['product_id'] ?? 0),
            'product_name' => $productName,
            'brand_model' => $brandModel,
            'category' => $catLabel,
            'quantity' => max(1, (int)($row['quantity'] ?? 1)),
            'purbani_serial_number' => $psn,
            'current_asset_tag' => $psn,
            'hardware_serial' => $hwSn,
            'emp_id' => $empId,
            'receiver_name' => $receiverName,
            'receiver_designation' => $receiverDesig,
            'receiver_department' => $receiverDept,
            'receiver_section' => $receiverSection,
            'stock_location' => 'Main Stock / IT Store',
            'condition' => $condition,
            'cycle' => 0,
            'returned_on' => '',
            'return_source_label' => '',
            'previous_holder' => '',
            'purchase_origin' => '',
            'vendor' => $vendor,
            'challan_no' => $challan,
            'requisition_id' => $reqId,
            'warranty_period' => $warranty,
            'unit_price' => $unitPrice,
            'recorded_by' => '',
            'remarks' => $remarks !== '' ? $remarks : 'Issued from New Stock In',
        ];
    }

    // ------------------------------------------------------------------
    // 2. OLD STOCK IN -> STOCK OUT (`transfer_history` return_stock_reassign)
    // ------------------------------------------------------------------
    $thParams = [];
    $thWhere = "th.internal_transfer_details IS NOT NULL AND JSON_VALID(th.internal_transfer_details) AND JSON_UNQUOTE(JSON_EXTRACT(th.internal_transfer_details, '$.event')) = 'return_stock_reassign'";
    if ($selectedCompany !== 'ALL') {
        $thWhere .= " AND UPPER(TRIM(th.from_company_code)) = :comp";
        $thParams[':comp'] = $selectedCompany;
    }
    $ledgerFields = $hasOldStockLedger ? 's.id AS stock_out_id, os.return_details AS ledger_return_details,' : '';
    $ledgerJoins = $hasOldStockLedger ? "LEFT JOIN stock_out s ON s.transfer_history_id = th.id AND s.source_type = 'old_stock_in'
        LEFT JOIN old_stock_in os ON os.id = s.old_stock_in_id" : '';
    $categoryId = $hasOldStockLedger ? 'COALESCE(s.category_id, a.category_id)' : 'a.category_id';
    $thSql = "
        SELECT
            th.id,
            th.transfer_date,
            th.transfer_datetime,
            th.from_company_code,
            th.to_location,
            th.category AS th_category,
            th.purbani_serial_number AS th_psn,
            th.emp_id AS recorded_by_emp_id,
            th.internal_transfer_details,
            {$ledgerFields}
            a.id AS asset_id,
            a.item_name AS asset_item_name,
            a.brand_model AS asset_brand_model,
            a.purbani_serial_number AS asset_current_psn,
            a.prd_serial_number AS asset_prd_sn,
            a.purchase_from AS asset_vendor,
            a.warranty_period AS asset_warranty,
            a.unit_price AS asset_unit_price,
            a.custom_fields AS asset_custom_fields,
            c.name AS category_display
        FROM transfer_history th
        {$ledgerJoins}
        LEFT JOIN assets a
            ON a.id = CAST(JSON_UNQUOTE(JSON_EXTRACT(IF(JSON_VALID(th.internal_transfer_details), th.internal_transfer_details, '{}'), '$.asset_id')) AS UNSIGNED)
        LEFT JOIN categories c ON c.id = {$categoryId}
        WHERE {$thWhere}
        ORDER BY th.transfer_datetime DESC, th.id DESC
    ";
    $thRows = [];
    try {
        $st2 = $pdo->prepare($thSql);
        $st2->execute($thParams);
        $thRows = $st2->fetchAll(PDO::FETCH_ASSOC);
    } catch (Throwable $e) {
        error_log('old_stock_out transfer_history query failed: ' . $e->getMessage());
    }

    foreach ($thRows as $tr) {
        $details = json_decode((string)($tr['internal_transfer_details'] ?? '{}'), true) ?: [];
        $assetFields = json_decode((string)($tr['asset_custom_fields'] ?? '{}'), true) ?: [];
        $ledgerMeta = json_decode((string)($tr['ledger_return_details'] ?? ''), true);
        $returnMeta = is_array($ledgerMeta) ? $ledgerMeta : ($assetFields['return_stock'] ?? []);

        $co = strtoupper(trim((string)($tr['from_company_code'] ?: ($tr['to_location'] ?: 'HO'))));
        $to = is_array($details['to'] ?? null) ? $details['to'] : [];
        $from = is_array($details['from'] ?? null) ? $details['from'] : [];

        $empId = trim((string)($to['emp_id'] ?? ''));
        $empInfo = ($empId !== '' && isset($empInfoMap[$empId])) ? $empInfoMap[$empId] : [];
        $receiverName = trim((string)($to['name'] ?? ($empInfo['name'] ?? '')));
        if ($receiverName === '') {
            $receiverName = $empId !== '' ? ('Employee #' . $empId) : 'Unknown';
        }
        $receiverDesig = trim((string)($to['designation'] ?? ($empInfo['designation'] ?? '')));
        $receiverDept = trim((string)($to['department'] ?? ($empInfo['department'] ?? '')));
        $receiverSection = trim((string)($to['section'] ?? ($empInfo['section'] ?? '')));

        $stockLocation = trim((string)($details['location'] ?? ($from['department'] ?? ($returnMeta['location'] ?? 'IT Store'))));
        $condition = trim((string)($details['condition'] ?? ($returnMeta['condition'] ?? 'Working')));
        $cycle = (int)($details['cycle'] ?? ($returnMeta['cycle'] ?? 1));

        $returnSourceRaw = (string)($returnMeta['source_module'] ?? '');
        $returnSourceLabel = $returnSourceRaw === 'it_clearance'
            ? 'IT Clearance'
            : ($returnSourceRaw === 'internal_transfer' ? 'Internal Return' : 'Old Stock In');
        $returnedOn = trim((string)($returnMeta['returned_on'] ?? ''));

        $prevHolderStr = '';
        $prev = is_array($returnMeta['previous_holder'] ?? null) ? $returnMeta['previous_holder'] : [];
        if (!empty($prev['name']) || !empty($prev['emp_id'])) {
            $prevParts = array_filter([
                trim((string)($prev['name'] ?? '')),
                !empty($prev['emp_id']) ? ('ID: ' . $prev['emp_id']) : '',
                trim((string)($prev['department'] ?? '')),
            ]);
            $prevHolderStr = implode(' · ', $prevParts);
        }

        $originStr = '';
        $proc = is_array($returnMeta['procurement_assignment'] ?? null) ? $returnMeta['procurement_assignment'] : [];
        $origName = trim((string)($proc['purchased_for_user'] ?? ($assetFields['purchased_for_user'] ?? ($assetFields['office_transfer']['purchase_origin']['name'] ?? ''))));
        $origId = trim((string)($proc['purchased_for_user_id'] ?? ($assetFields['purchased_for_user_id'] ?? ($assetFields['office_transfer']['purchase_origin']['emp_id'] ?? ''))));
        $origDept = trim((string)($proc['purchased_for_dept'] ?? ($assetFields['purchased_for_dept'] ?? ($assetFields['office_transfer']['purchase_origin']['department'] ?? ''))));
        if ($origName !== '' || $origId !== '') {
            $originStr = implode(' · ', array_filter([$origName, $origId !== '' ? ('ID: ' . $origId) : '', $origDept]));
        }

        $recordedById = trim((string)($tr['recorded_by_emp_id'] ?? ''));
        $recordedByName = ($recordedById !== '' && isset($operators[$recordedById]))
            ? ($operators[$recordedById] . ' (' . $recordedById . ')')
            : $recordedById;

        $productName = trim((string)($details['item_name'] ?? ($tr['asset_item_name'] ?? 'Device')));
        $brandModel = trim((string)($details['brand_model'] ?? ($tr['asset_brand_model'] ?? '')));
        $catLabel = trim((string)($tr['category_display'] ?? '')) !== ''
            ? trim((string)$tr['category_display'])
            : stock_out_format_category_label($tr['th_category'] ?? '');

        $psn = trim((string)($tr['th_psn'] ?? ''));
        $currentTag = trim((string)($tr['asset_current_psn'] ?? '')) ?: $psn;
        $hwSn = trim((string)($details['hardware_serial'] ?? ($tr['asset_prd_sn'] ?? '')));

        $outDate = trim((string)($details['handover_date'] ?? ''));
        if ($outDate === '') {
            $outDate = substr((string)($tr['transfer_datetime'] ?: $tr['transfer_date']), 0, 10);
        }
        $createdAt = (string)($tr['transfer_datetime'] ?: $tr['transfer_date']);
        $note = trim((string)($details['note'] ?? ''));
        $remarks = $note !== ''
            ? $note
            : ('Reassigned from Old Stock In (' . $stockLocation . ')');

        $allRecords[] = [
            'record_key' => 'OLD-' . (int)$tr['id'],
            'raw_id' => (int)($tr['stock_out_id'] ?? $tr['id']),
            'source_type' => 'old_stock',
            'source_label' => 'From Old Stock In',
            'source_origin' => 'Old Stock In · ' . $returnSourceLabel . ($returnedOn !== '' ? (' (Returned ' . $returnedOn . ')') : ''),
            'out_date' => $outDate,
            'created_at' => $createdAt,
            'company_code' => $co,
            'company_name' => $companyNamesMap[$co] ?? $co,
            'product_id' => 0,
            'product_name' => $productName,
            'brand_model' => $brandModel,
            'category' => $catLabel,
            'quantity' => 1,
            'purbani_serial_number' => $psn,
            'current_asset_tag' => $currentTag,
            'hardware_serial' => $hwSn,
            'emp_id' => $empId,
            'receiver_name' => $receiverName,
            'receiver_designation' => $receiverDesig,
            'receiver_department' => $receiverDept,
            'receiver_section' => $receiverSection,
            'stock_location' => $stockLocation,
            'condition' => $condition,
            'cycle' => $cycle,
            'returned_on' => $returnedOn,
            'return_source_label' => $returnSourceLabel,
            'previous_holder' => $prevHolderStr,
            'purchase_origin' => $originStr,
            'vendor' => trim((string)($tr['asset_vendor'] ?? '')),
            'challan_no' => '',
            'requisition_id' => '',
            'warranty_period' => trim((string)($tr['asset_warranty'] ?? '')),
            'unit_price' => (float)($tr['asset_unit_price'] ?? 0),
            'recorded_by' => $recordedByName,
            'remarks' => $remarks,
        ];
    }

    // Sort newest first across both sources
    usort($allRecords, static function (array $a, array $b): int {
        $dCmp = strcmp($b['out_date'], $a['out_date']);
        if ($dCmp !== 0) {
            return $dCmp;
        }
        $cCmp = strcmp($b['created_at'], $a['created_at']);
        if ($cCmp !== 0) {
            return $cCmp;
        }
        return $b['raw_id'] <=> $a['raw_id'];
    });

    // Compute company-scoped summary metrics across all records (New + Old)
    $monthStart = date('Y-m-01');
    $metrics = [
        'total_units' => 0,
        'total_records' => 0,
        'new_stock_units' => 0,
        'new_stock_records' => 0,
        'old_stock_units' => 0,
        'old_stock_records' => 0,
        'month_units' => 0,
        'distinct_products' => 0,
    ];
    $distinctProductSet = [];
    $categorySet = [];
    try {
        foreach ($pdo->query("SELECT DISTINCT category FROM stock_catalog WHERE category IS NOT NULL AND category != ''")->fetchAll(PDO::FETCH_COLUMN) as $pc) {
            $lbl = stock_out_format_category_label($pc);
            $categorySet[strtolower($lbl)] = $lbl;
        }
    } catch (Throwable $e) {}

    foreach ($allRecords as $rec) {
        $qty = (int)$rec['quantity'];
        $metrics['total_records']++;
        $metrics['total_units'] += $qty;
        if ($rec['source_type'] === 'old_stock') {
            $metrics['old_stock_records']++;
            $metrics['old_stock_units'] += $qty;
        } else {
            $metrics['new_stock_records']++;
            $metrics['new_stock_units'] += $qty;
        }
        if ($rec['out_date'] >= $monthStart) {
            $metrics['month_units'] += $qty;
        }
        $pKey = strtolower(trim($rec['product_name'] . '|' . $rec['brand_model']));
        $distinctProductSet[$pKey] = true;
        if ($rec['category'] !== '') {
            $categorySet[strtolower($rec['category'])] = $rec['category'];
        }
    }
    $metrics['distinct_products'] = count($distinctProductSet);
    $distinctCategories = array_values($categorySet);
    sort($distinctCategories, SORT_NATURAL | SORT_FLAG_CASE);

    // Apply user filters (source, category, date range, search)
    $filtered = array_values(array_filter($allRecords, static function (array $rec) use ($sourceFilter, $categoryFilter, $startDate, $endDate, $search): bool {
        if ($sourceFilter !== 'all' && $rec['source_type'] !== $sourceFilter) {
            return false;
        }
        if ($categoryFilter !== '' && strtoupper($categoryFilter) !== 'ALL') {
            if (strcasecmp($rec['category'], $categoryFilter) !== 0) {
                return false;
            }
        }
        if ($startDate !== '' && $rec['out_date'] < $startDate) {
            return false;
        }
        if ($endDate !== '' && $rec['out_date'] > $endDate) {
            return false;
        }
        if ($search !== '') {
            $haystack = implode(' ', [
                $rec['record_key'],
                $rec['source_label'],
                $rec['product_name'],
                $rec['brand_model'],
                $rec['category'],
                $rec['purbani_serial_number'],
                $rec['current_asset_tag'],
                $rec['hardware_serial'],
                $rec['emp_id'],
                $rec['receiver_name'],
                $rec['receiver_designation'],
                $rec['receiver_department'],
                $rec['receiver_section'],
                $rec['previous_holder'],
                $rec['purchase_origin'],
                $rec['stock_location'],
                $rec['company_code'],
                $rec['remarks'],
                $rec['recorded_by'],
            ]);
            if (stripos($haystack, $search) === false) {
                return false;
            }
        }
        return true;
    }));

    return [
        'records' => $filtered,
        'metrics' => $metrics,
        'categories' => $distinctCategories,
    ];
}
