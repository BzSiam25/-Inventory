<?php

/**
 * Warranty Tracker Helper
 *
 * Calculates remaining warranty from purchase_date + warranty_period across all
 * non-deleted, non-scrapped products regardless of current location/status.
 */

function warranty_normalize_date(?string $raw): ?DateTimeImmutable
{
    $val = trim((string)$raw);
    if ($val === '' || $val === '0000-00-00' || strtoupper($val) === 'N/A' || $val === '—') {
        return null;
    }
    $tz = new DateTimeZone('Asia/Dhaka');
    if (preg_match('/^\d{4}-\d{2}-\d{2}/', $val, $m)) {
        $d = DateTimeImmutable::createFromFormat('!Y-m-d', $m[0], $tz);
        if ($d && $d->format('Y-m-d') === $m[0]) {
            return $d;
        }
    }
    $ts = strtotime($val);
    if ($ts !== false) {
        return (new DateTimeImmutable('@' . $ts))->setTimezone($tz)->setTime(0, 0, 0);
    }
    return null;
}

/**
 * Parse a warranty period string (e.g., "3 Years", "18 Months", "1 Year 6 Months",
 * "365 Days", "2Y", or an explicit expiry date "2027-05-01").
 *
 * @return array{kind: string, years: int, months: int, days: int, explicit_end: ?DateTimeImmutable}|null
 */
function warranty_parse_duration_spec(?string $raw): ?array
{
    $val = trim((string)$raw);
    if ($val === '' || in_array(strtolower($val), ['n/a', 'na', 'none', 'nil', 'no', 'no warranty', '-', '—', '0'], true)) {
        return null;
    }

    // Explicit date as warranty end date
    if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $val)) {
        $end = warranty_normalize_date($val);
        if ($end) {
            return ['kind' => 'date', 'years' => 0, 'months' => 0, 'days' => 0, 'explicit_end' => $end];
        }
    }

    $years = 0;
    $months = 0;
    $days = 0;
    $matched = false;

    if (preg_match_all('/(\d+)\s*(years?|yrs?|y)\b/i', $val, $ym)) {
        foreach ($ym[1] as $n) {
            $years += (int)$n;
            $matched = true;
        }
    }
    if (preg_match_all('/(\d+)\s*(months?|mos?|m)\b/i', $val, $mm)) {
        foreach ($mm[1] as $n) {
            $months += (int)$n;
            $matched = true;
        }
    }
    if (preg_match_all('/(\d+)\s*(weeks?|wks?|w)\b/i', $val, $wm)) {
        foreach ($wm[1] as $n) {
            $days += ((int)$n * 7);
            $matched = true;
        }
    }
    if (preg_match_all('/(\d+)\s*(days?|d)\b/i', $val, $dm)) {
        foreach ($dm[1] as $n) {
            $days += (int)$n;
            $matched = true;
        }
    }

    if (!$matched || ($years === 0 && $months === 0 && $days === 0)) {
        return null;
    }

    return [
        'kind' => 'interval',
        'years' => $years,
        'months' => $months,
        'days' => $days,
        'explicit_end' => null,
    ];
}

function warranty_compute_status(?string $purchaseDateRaw, ?string $warrantyRaw, ?DateTimeImmutable $today = null): array
{
    $tz = new DateTimeZone('Asia/Dhaka');
    $today = ($today ?? new DateTimeImmutable('today', $tz))->setTime(0, 0, 0);

    $pDate = warranty_normalize_date($purchaseDateRaw);
    $parsed = warranty_parse_duration_spec($warrantyRaw);
    $warrantyLabel = trim((string)$warrantyRaw);

    if ($parsed === null) {
        return [
            'purchase_date' => $pDate ? $pDate->format('Y-m-d') : '',
            'warranty_period' => $warrantyLabel,
            'expiry_date' => '',
            'days_remaining' => null,
            'status' => 'not_recorded',
            'status_label' => 'Not Recorded',
        ];
    }

    if ($parsed['kind'] === 'date' && $parsed['explicit_end'] instanceof DateTimeImmutable) {
        $expiry = $parsed['explicit_end'];
    } elseif ($pDate instanceof DateTimeImmutable) {
        $expiry = $pDate;
        if ($parsed['years'] > 0) {
            $expiry = $expiry->modify('+' . $parsed['years'] . ' years');
        }
        if ($parsed['months'] > 0) {
            $expiry = $expiry->modify('+' . $parsed['months'] . ' months');
        }
        if ($parsed['days'] > 0) {
            $expiry = $expiry->modify('+' . $parsed['days'] . ' days');
        }
    } else {
        return [
            'purchase_date' => '',
            'warranty_period' => $warrantyLabel,
            'expiry_date' => '',
            'days_remaining' => null,
            'status' => 'not_recorded',
            'status_label' => 'Missing Purchase Date',
        ];
    }

    $diff = (int)$today->diff($expiry)->format('%r%a');
    if ($diff <= 0) {
        $status = 'expired';
        $statusLabel = $diff === 0 ? 'Expires Today' : ('Expired ' . abs($diff) . 'd ago');
    } elseif ($diff <= 30) {
        $status = 'expiring_soon';
        $statusLabel = $diff . ' day' . ($diff === 1 ? '' : 's') . ' left';
    } else {
        $status = 'active';
        $statusLabel = $diff . ' days left';
    }

    return [
        'purchase_date' => $pDate ? $pDate->format('Y-m-d') : '',
        'warranty_period' => $warrantyLabel,
        'expiry_date' => $expiry->format('Y-m-d'),
        'days_remaining' => $diff,
        'status' => $status,
        'status_label' => $statusLabel,
    ];
}

function warranty_collect_products(PDO $pdo, array $filters = [], ?DateTimeImmutable $today = null): array
{
    $isSuper = function_exists('is_super_admin') ? is_super_admin() : false;
    $userOffice = function_exists('get_user_company') ? trim((string)get_user_company()) : '';
    $officeFilter = strtoupper(trim((string)($filters['office'] ?? '')));
    if (!$isSuper && $userOffice !== '') {
        $officeFilter = $userOffice;
    }
    $categoryFilter = trim((string)($filters['category'] ?? ''));
    $statusFilter = trim((string)($filters['status'] ?? ''));
    $search = strtolower(trim((string)($filters['search'] ?? '')));
    $sort = trim((string)($filters['sort'] ?? 'soonest'));

    $params = [];
    $where = ['a.delete_flag = 0'];
    if ($officeFilter !== '' && $officeFilter !== 'ALL') {
        $where[] = 'UPPER(TRIM(a.company_code)) = ?';
        $params[] = $officeFilter;
    }
    if ($categoryFilter !== '') {
        $where[] = 'LOWER(TRIM(COALESCE(c.name, \'\'))) = LOWER(?)';
        $params[] = $categoryFilter;
    }

    $sql = "SELECT a.id, a.company_code, a.purbani_serial_number, a.prd_serial_number,
                   a.item_name, a.brand_model, a.purchase_date, a.warranty_period,
                   a.present_condition, a.custom_fields, c.name AS category_name
            FROM assets a
            LEFT JOIN categories c ON c.id = a.category_id
            WHERE " . implode(' AND ', $where) . "
            ORDER BY a.id DESC";

    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);
    $assetRows = $stmt->fetchAll(PDO::FETCH_ASSOC);

    $items = [];
    $seenTags = [];
    $categories = [];
    $offices = [];

    foreach ($assetRows as $row) {
        $custom = json_decode((string)($row['custom_fields'] ?? '{}'), true);
        if (!is_array($custom)) {
            $custom = [];
        }
        $pDate = trim((string)($row['purchase_date'] ?: ($custom['purchase_date'] ?? '')));
        $candidates = array_values(array_unique(array_filter([
            trim((string)($custom['purchased_for_service_warranty'] ?? '')),
            trim((string)($custom['service_warranty'] ?? '')),
            trim((string)($row['warranty_period'] ?? '')),
            trim((string)($custom['replacement_warranty'] ?? '')),
            trim((string)($custom['warranty'] ?? '')),
        ], static fn(string $v): bool => $v !== '')));

        $calc = warranty_compute_status($pDate, $candidates[0] ?? '', $today);
        foreach ($candidates as $cand) {
            $try = warranty_compute_status($pDate, $cand, $today);
            if ($try['days_remaining'] !== null && (
                $calc['days_remaining'] === null || $try['days_remaining'] > $calc['days_remaining']
            )) {
                $calc = $try;
            }
        }
        $tag = trim((string)($row['purbani_serial_number'] ?? ''));
        $serial = trim((string)($row['prd_serial_number'] ?? ''));
        $office = strtoupper(trim((string)($row['company_code'] ?? 'HO')));
        $cat = trim((string)($row['category_name'] ?? 'General')) ?: 'General';
        $product = trim((string)($row['item_name'] ?? ''));
        $brand = trim((string)($row['brand_model'] ?? ''));
        $holder = trim((string)($custom['existing_user'] ?? $custom['existing_user_name'] ?? $custom['purchased_for_user'] ?? ''));

        if ($tag !== '') {
            $seenTags[$office . '|' . strtoupper($tag)] = true;
        }
        $categories[$cat] = true;
        $offices[$office] = true;

        $items[] = [
            'source' => 'Asset',
            'asset_id' => (int)$row['id'],
            'office' => $office,
            'category' => $cat,
            'tag' => $tag,
            'serial' => $serial,
            'product' => $product !== '' ? $product : ($brand !== '' ? $brand : 'Device #' . (int)$row['id']),
            'brand_model' => $brand,
            'holder' => $holder,
            'purchase_date' => $calc['purchase_date'],
            'warranty_period' => $calc['warranty_period'],
            'expiry_date' => $calc['expiry_date'],
            'days_remaining' => $calc['days_remaining'],
            'status' => $calc['status'],
            'status_label' => $calc['status_label'],
        ];
    }

    // Include all stock_in product records (even if quantity = 0 / already issued) if not already matched in assets
    try {
        $siParams = [];
        $siWhere = ['1=1'];
        if ($officeFilter !== '' && $officeFilter !== 'ALL') {
            $siWhere[] = "UPPER(TRIM(COALESCE(NULLIF(s.company_code, ''), s.consignee_company, 'HO'))) = ?";
            $siParams[] = $officeFilter;
        }
        if ($categoryFilter !== '') {
            $siWhere[] = 'LOWER(TRIM(COALESCE(sc.category, \'\'))) = LOWER(?)';
            $siParams[] = $categoryFilter;
        }
        $siSql = "SELECT s.id, COALESCE(NULLIF(TRIM(s.company_code), ''), TRIM(s.consignee_company), 'HO') AS office,
                         s.purbani_serial_number, s.prd_serial_number, s.brand_model,
                         s.sr_date, s.service_warranty, s.replacement_warranty,
                         sc.product_name, sc.category AS category_name
                  FROM stock_in s
                  LEFT JOIN stock_catalog sc ON sc.id = s.product_id
                  WHERE " . implode(' AND ', $siWhere) . "
                  ORDER BY s.id DESC";
        $siStmt = $pdo->prepare($siSql);
        $siStmt->execute($siParams);
        foreach ($siStmt->fetchAll(PDO::FETCH_ASSOC) as $sRow) {
            $office = strtoupper(trim((string)($sRow['office'] ?? 'HO')));
            $tag = trim((string)($sRow['purbani_serial_number'] ?? ''));
            if ($tag !== '' && isset($seenTags[$office . '|' . strtoupper($tag)])) {
                continue;
            }
            $pDate = trim((string)($sRow['sr_date'] ?? ''));
            $calc = warranty_compute_status($pDate, $sRow['service_warranty'], $today);
            $replacement = warranty_compute_status($pDate, $sRow['replacement_warranty'], $today);
            if ($replacement['days_remaining'] !== null && (
                $calc['days_remaining'] === null || $replacement['days_remaining'] > $calc['days_remaining']
            )) {
                $calc = $replacement;
            }
            $cat = trim((string)($sRow['category_name'] ?? 'Stock Item')) ?: 'Stock Item';
            $categories[$cat] = true;
            $offices[$office] = true;

            $items[] = [
                'source' => 'Stock In',
                'asset_id' => 0,
                'office' => $office,
                'category' => $cat,
                'tag' => $tag,
                'serial' => trim((string)($sRow['prd_serial_number'] ?? '')),
                'product' => trim((string)($sRow['product_name'] ?: ($sRow['brand_model'] ?? 'Stock Item'))),
                'brand_model' => trim((string)($sRow['brand_model'] ?? '')),
                'holder' => 'In Stock',
                'purchase_date' => $calc['purchase_date'],
                'warranty_period' => $calc['warranty_period'],
                'expiry_date' => $calc['expiry_date'],
                'days_remaining' => $calc['days_remaining'],
                'status' => $calc['status'],
                'status_label' => $calc['status_label'],
            ];
        }
    } catch (PDOException $e) {
        // Older installations may lack the stock tables.
        if ((int)($e->errorInfo[1] ?? 0) !== 1146) throw $e;
    }

    $summary = [
        'total' => 0,
        'active' => 0,
        'expiring_soon' => 0,
        'expired' => 0,
        'not_recorded' => 0,
    ];

    $filtered = [];
    foreach ($items as $item) {
        $summary['total']++;
        $summary[$item['status']] = ($summary[$item['status']] ?? 0) + 1;

        if ($statusFilter !== '') {
            if ($statusFilter === 'expiring_90') {
                if ($item['days_remaining'] === null || $item['days_remaining'] <= 0 || $item['days_remaining'] > 90) {
                    continue;
                }
            } elseif ($item['status'] !== $statusFilter) {
                continue;
            }
        }

        if ($search !== '') {
            $haystack = strtolower(implode(' ', [
                $item['tag'],
                $item['serial'],
                $item['product'],
                $item['brand_model'],
                $item['category'],
                $item['office'],
                $item['holder'],
                $item['warranty_period'],
            ]));
            if (!str_contains($haystack, $search)) {
                continue;
            }
        }

        $filtered[] = $item;
    }

    usort($filtered, static function (array $a, array $b) use ($sort): int {
        if ($sort === 'purchase_desc') {
            $pa = $a['purchase_date'] ?: '0000-00-00';
            $pb = $b['purchase_date'] ?: '0000-00-00';
            return strcmp($pb, $pa) ?: strcmp($b['expiry_date'], $a['expiry_date']);
        }
        if ($sort === 'longest') {
            $da = $a['days_remaining'] ?? -999999;
            $db = $b['days_remaining'] ?? -999999;
            return $db <=> $da;
        }
        // Soonest expiring: active/expiring_soon (> 0) ascending, then most recently expired (<= 0) descending, then not recorded
        $rank = static function (?int $d): int {
            if ($d === null) {
                return 2;
            }
            return $d > 0 ? 0 : 1;
        };
        $ra = $rank($a['days_remaining']);
        $rb = $rank($b['days_remaining']);
        if ($ra !== $rb) {
            return $ra <=> $rb;
        }
        if ($ra === 0) {
            return $a['days_remaining'] <=> $b['days_remaining'];
        }
        if ($ra === 1) {
            return $b['days_remaining'] <=> $a['days_remaining'];
        }
        return strcmp($a['product'], $b['product']);
    });

    $catList = array_keys($categories);
    sort($catList, SORT_NATURAL | SORT_FLAG_CASE);
    $offList = array_keys($offices);
    sort($offList);

    return [
        'items' => $filtered,
        'summary' => $summary,
        'categories' => $catList,
        'offices' => $offList,
    ];
}
