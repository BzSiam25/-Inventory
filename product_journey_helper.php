<?php
// product_journey_helper.php
// Centralized helper to retrieve and aggregate the end-to-end lifecycle / journey of an asset
require_once __DIR__ . '/requisition_summary_helper.php';
require_once __DIR__ . '/stock_purchase_provenance.php';
require_once __DIR__ . '/stock_unit_employee_snapshot.php';
require_once __DIR__ . '/requisition_number_helper.php';
require_once __DIR__ . '/asset_ledger_fields.php';
require_once __DIR__ . '/asset_qr_helper.php';

function journey_asset_tag_aliases(PDO $pdo, string $tag, ?string $office): array {
    $params = [':tag' => $tag];
    $scope = '';
    if ($office !== null && $office !== 'all') {
        $scope = ' AND a.company_code = :office';
        $params[':office'] = $office;
    }
    $metadata = "IF(JSON_VALID(th.internal_transfer_details), th.internal_transfer_details, '{}')";
    try {
        $stmt = $pdo->prepare("SELECT DISTINCT a.id FROM transfer_history th
            JOIN assets a ON JSON_UNQUOTE(JSON_EXTRACT($metadata, '$.asset_id')) = CAST(a.id AS CHAR)
            WHERE a.delete_flag = 0 AND a.scrap_flag = 0
              AND JSON_UNQUOTE(JSON_EXTRACT($metadata, '$.event')) = 'office_transfer'
              AND JSON_UNQUOTE(JSON_EXTRACT($metadata, '$.old_asset_tag')) = :tag
              $scope LIMIT 25");
        $stmt->execute($params);
        $ids = $stmt->fetchAll(PDO::FETCH_COLUMN);
        if ($ids) {
            return array_map('intval', $ids);
        }
        $stmt = $pdo->prepare("SELECT a.id FROM assets a WHERE a.delete_flag = 0 AND a.scrap_flag = 0
            AND JSON_UNQUOTE(JSON_EXTRACT(IF(JSON_VALID(a.custom_fields), a.custom_fields, '{}'), '$.office_transfer.original_asset_tag')) = :tag
            $scope LIMIT 25");
        $stmt->execute($params);
        $ids = $stmt->fetchAll(PDO::FETCH_COLUMN);
        return array_map('intval', $ids);
    } catch (PDOException $e) {
        return [];
    }
}

if (!function_exists('find_matching_assets')) {
    /**
     * Search for assets matching a query term (Purbani Serial, Hardware Serial, Challan, Model)
     */
    function find_matching_assets(PDO $pdo, string $term, ?string $enforced_company = null, array $assetIds = []): array {
        $term = trim($term);
        if ($term === '') {
            return [];
        }

        $results = [];
        $seen = [];
        $like = '%' . $term . '%';

        // 1. Search in `assets`
        $where_assets = "(a.purbani_serial_number LIKE :term OR a.prd_serial_number LIKE :term OR a.unique_code LIKE :term OR a.brand_model LIKE :term)";
        $params_assets = [':term' => $like];
        if ($assetIds) {
            $placeholders = [];
            $params_assets = [];
            foreach (array_values($assetIds) as $index => $assetId) {
                $name = ':asset' . $index;
                $placeholders[] = $name;
                $params_assets[$name] = (int)$assetId;
            }
            $where_assets = 'a.scrap_flag = 0 AND a.id IN (' . implode(', ', $placeholders) . ')';
        }
        if (!empty($enforced_company) && $enforced_company !== 'all') {
            $where_assets .= " AND (a.company_code = :company OR a.location = :company)";
            $params_assets[':company'] = $enforced_company;
        }

        try {
            $sql_assets = "
                SELECT 
                    a.*, a.id AS asset_id,
                    0 AS stock_in_id,
                    a.present_condition AS status,
                    c.name AS category_name,
                    c.icon_class AS category_icon
                FROM assets a
                LEFT JOIN categories c ON a.category_id = c.id
                WHERE $where_assets AND a.delete_flag = 0
                ORDER BY a.id DESC
                LIMIT 25
            ";
            $stmt = $pdo->prepare($sql_assets);
            $stmt->execute($params_assets);
            while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
                $key = $assetIds ? $row['asset_id'] : ($row['purbani_serial_number'] ?: $row['prd_serial_number']);
                if ($key && !isset($seen[$key])) {
                    $seen[$key] = true;
                    $results[] = $row;
                }
            }
        } catch (Exception $e) {}
        if ($results) {
            $transfers = journey_custody_transfers($pdo, array_column($results, 'asset_id'));
            foreach ($results as &$row) {
                $row['custody'] = journey_current_custody($pdo, $row, null, $transfers[(int)$row['asset_id']] ?? []);
            }
            unset($row);
        }
        if ($assetIds) {
            return $results;
        }

        // 2. Search in `stock_in` for items that might be in warehouse or not in assets yet
        $where_si = "(s.purbani_serial_number LIKE :term OR s.prd_serial_number LIKE :term OR s.challan_no LIKE :term OR s.brand_model LIKE :term OR s.unique_id LIKE :term)";
        $params_si = [':term' => $like];
        if (!empty($enforced_company) && $enforced_company !== 'all') {
            $where_si .= " AND (s.company_code = :company OR s.consignee_company = :company)";
            $params_si[':company'] = $enforced_company;
        }

        try {
            $sql_si = "
                SELECT 
                    0 AS asset_id,
                    s.id AS stock_in_id,
                    s.purbani_serial_number,
                    s.prd_serial_number,
                    s.brand_model,
                    p.product_name AS item_name,
                    s.company_code,
                    s.company_code AS location,
                    s.present_status AS status,
                    s.sr_date AS purchase_date,
                    p.category AS category_name,
                    'fas fa-box-open' AS category_icon
                FROM stock_in s
                LEFT JOIN stock_catalog p ON s.product_id = p.id
                WHERE $where_si
                ORDER BY s.id DESC
                LIMIT 25
            ";
            $stmt = $pdo->prepare($sql_si);
            $stmt->execute($params_si);
            while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
                $key = !empty($row['purbani_serial_number']) ? $row['purbani_serial_number'] : $row['prd_serial_number'];
                if ($key && !isset($seen[$key])) {
                    $seen[$key] = true;
                    $row['custody'] = journey_current_custody($pdo, null, ['company_code' => $row['company_code'], 'present_status' => $row['status']], []);
                    $results[] = $row;
                }
            }
        } catch (Exception $e) {}

        return array_slice($results, 0, 30);
    }
}

if (!function_exists('get_product_complete_journey')) {
    /**
     * Retrieve the complete end-to-end lifecycle and chronological event timeline for a product
     */
    function get_product_complete_journey(PDO $pdo, string $serial, ?string $enforced_company = null, ?int $custodyAssetId = null, ?int $selectedAssetId = null): ?array {
        $serial = trim($serial);
        if ($serial === '' && $custodyAssetId === null) {
            return null;
        }

        // 1. Fetch from `assets` table
        $asset = null;
        $old_tag = '';
        try {
            $requestedId = $custodyAssetId ?? $selectedAssetId;
            $assetFilter = $requestedId === null
                ? '(a.purbani_serial_number = :s OR a.prd_serial_number = :s OR a.unique_code = :s)'
                : 'a.id = :id AND a.delete_flag = 0 AND a.scrap_flag = 0';
            $assetQuery = "
                SELECT a.*, c.name AS category_name, c.slug AS category_slug, c.icon_class AS category_icon
                FROM assets a
                LEFT JOIN categories c ON a.category_id = c.id
            ";
            $stmt = $pdo->prepare($assetQuery . " WHERE $assetFilter ORDER BY a.id DESC LIMIT 1");
            $stmt->execute($requestedId === null ? [':s' => $serial] : [':id' => $requestedId]);
            $asset = $stmt->fetch(PDO::FETCH_ASSOC) ?: null;
            if ($requestedId === null && !$asset) {
                $aliases = journey_asset_tag_aliases($pdo, $serial, $enforced_company);
                if (count($aliases) === 1) {
                    $stmt = $pdo->prepare($assetQuery . ' WHERE a.id = :id AND a.delete_flag = 0 AND a.scrap_flag = 0');
                    $stmt->execute([':id' => $aliases[0]]);
                    $asset = $stmt->fetch(PDO::FETCH_ASSOC) ?: null;
                    if ($asset && strcasecmp($serial, (string)$asset['purbani_serial_number']) !== 0) {
                        $old_tag = $serial;
                    }
                }
            } elseif ($selectedAssetId !== null && $asset && strcasecmp($serial, (string)$asset['purbani_serial_number']) !== 0
                && in_array($selectedAssetId, journey_asset_tag_aliases($pdo, $serial, $enforced_company), true)) {
                $old_tag = $serial;
            }
        } catch (Exception $e) {}

        if (($custodyAssetId !== null || $selectedAssetId !== null) && (!$asset || ($enforced_company !== null
            && strcasecmp((string)$asset['company_code'], $enforced_company) !== 0))) {
            return null;
        }

        // Resolve purbani_serial, hardware_serial, and preserved stock_in_id / original_asset_tag
        $purbani_sn = $asset['purbani_serial_number'] ?? '';
        $prd_sn     = $asset['prd_serial_number'] ?? '';
        if ($custodyAssetId !== null) {
            $serial = $purbani_sn ?: $prd_sn;
        }
        if (empty($purbani_sn) && empty($prd_sn)) {
            $purbani_sn = $serial;
        }
        $asset_custom = [];
        if (!empty($asset['custom_fields'])) {
            $decoded_cf = json_decode((string)$asset['custom_fields'], true);
            if (is_array($decoded_cf)) {
                $asset_custom = $decoded_cf;
            }
        }
        $linked_stock_in_id = (int)($asset_custom['stock_in_id'] ?? ($asset_custom['source_stock_in_id'] ?? 0));
        $original_asset_tag = trim((string)($asset_custom['office_transfer']['original_asset_tag'] ?? ''));

        // 2. Fetch from `stock_in` table (prefer exact linked stock_in_id so transfers keep invoice lineage)
        $stock_in = null;
        try {
            if ($linked_stock_in_id > 0) {
                $st_by_id = $pdo->prepare("SELECT s.*, p.product_name, p.category AS prod_category FROM stock_in s LEFT JOIN stock_catalog p ON s.product_id = p.id WHERE s.id = ? LIMIT 1");
                $st_by_id->execute([$linked_stock_in_id]);
                $stock_in = $st_by_id->fetch(PDO::FETCH_ASSOC) ?: null;
            }
            if (!$stock_in && $serial !== '') {
                $conditions = [];
                $parameters = [];
                foreach ([
                    'purbani_serial_number' => [$purbani_sn, $serial, $original_asset_tag],
                    'prd_serial_number' => [$prd_sn, $serial],
                    'product_serial_number' => [$prd_sn ?: $serial],
                ] as $column => $candidates) {
                    $valid = array_values(array_unique(array_filter(array_map('journey_linkable_serial', $candidates))));
                    if ($valid) {
                        $marks = implode(', ', array_fill(0, count($valid), '?'));
                        $conditions[] = "s.$column IN ($marks)";
                        array_push($parameters, ...$valid);
                    }
                }
                if ($conditions) {
                    $st_stmt = $pdo->prepare("SELECT s.*, p.product_name, p.category AS prod_category
                        FROM stock_in s LEFT JOIN stock_catalog p ON s.product_id = p.id
                        WHERE " . implode(' OR ', $conditions) . " ORDER BY s.id DESC LIMIT 1");
                    $st_stmt->execute($parameters);
                    $stock_in = $st_stmt->fetch(PDO::FETCH_ASSOC) ?: null;
                }
            }
        } catch (Exception $e) {}

        // If neither asset nor stock_in is found, return null
        if (!$asset && !$stock_in) {
            return null;
        }

        // Company enforcement check for RBAC
        if (!empty($enforced_company) && $enforced_company !== 'all') {
            $asset_comp = $asset['company_code'] ?? ($stock_in['company_code'] ?? '');
            if (strcasecmp($asset_comp, $enforced_company) !== 0) {
                return null;
            }
        }

        // Harmonize core identity
        $purbani_serial = $asset['purbani_serial_number'] ?? ($stock_in['purbani_serial_number'] ?? $serial);
        $hw_serial      = $asset['prd_serial_number'] ?? ($stock_in['prd_serial_number'] ?? '');
        $brand_model    = $asset['brand_model'] ?? ($stock_in['brand_model'] ?? 'Standard Device');
        $item_name      = $asset['item_name'] ?? ($stock_in['product_name'] ?? 'Asset');
        $company_code   = (string)($asset ? ($asset['company_code'] ?? '') : ($stock_in['company_code'] ?? ''));
        $location       = $asset['location'] ?? ($stock_in['company_code'] ?? $company_code);
        $status         = $asset['present_condition'] ?? ($stock_in['present_status'] ?? 'In Stock');
        $category_name  = $asset['category_name'] ?? ($stock_in['prod_category'] ?? 'General Asset');
        $category_icon  = $asset['category_icon'] ?? 'fas fa-laptop';

        // Transfer history and current custody
        $transfers = [];
        try {
            $stmt_trans = $pdo->prepare("
                SELECT th.*
                FROM transfer_history th
                WHERE (:has_asset > 0 AND JSON_UNQUOTE(JSON_EXTRACT(IF(JSON_VALID(th.internal_transfer_details),th.internal_transfer_details,'{}'),'$.asset_id')) = :transfer_asset_id)
                   OR (th.internal_transfer_details IS NULL AND th.purbani_serial_number IN (:psn, :original_tag))
            ");
            $stmt_trans->execute([
                ':psn' => $purbani_serial,
                ':original_tag' => $original_asset_tag ?: $purbani_serial,
                ':has_asset' => (int)($asset['id'] ?? 0),
                ':transfer_asset_id' => (string)($asset['id']??0)
            ]);
            $transfers = $stmt_trans->fetchAll(PDO::FETCH_ASSOC);
        } catch (Exception $e) {}

        $custody = journey_current_custody($pdo, $asset, $stock_in, $transfers);
        if ($custodyAssetId !== null) {
            return ['custody' => $custody, 'current_asset' => ['company' => $company_code, 'tag' => (string)($asset['purbani_serial_number'] ?? '')]];
        }

        // Parse custom specs
        $specs = [];
        if (!empty($asset['custom_fields'])) {
            $parsed = json_decode($asset['custom_fields'], true);
            if (is_array($parsed)) {
                $specs = $parsed;
            }
        }
        if (empty($specs) && !empty($stock_in['specification'])) {
            $specs['raw_spec'] = $stock_in['specification'];
        }

        // Also check category specific table if custom specs are sparse
        if (!empty($asset['category_slug'])) {
            try {
                $cat_table = str_replace('-', '_', strtolower($asset['category_slug']));
                $stmt_spec = $pdo->prepare("SELECT * FROM `$cat_table` WHERE purbani_serial_number = ? OR prd_serial_number = ? LIMIT 1");
                $stmt_spec->execute([$purbani_serial, $hw_serial]);
                $cat_row = $stmt_spec->fetch(PDO::FETCH_ASSOC);
                if ($cat_row) {
                    foreach (['processor', 'ram', 'storage_ssd', 'storage_nvme', 'storage_hdd', 'display_size', 'resolution', 'port_type', 'os'] as $field) {
                        if (!empty($cat_row[$field]) && empty($specs[$field])) {
                            $specs[$field] = $cat_row[$field];
                        }
                    }
                }
            } catch (Exception $ex) {}
        }

        $first_transfer = journey_first_office_transfer($transfers, (int)($asset['id'] ?? 0));
        $registered_tag = $original_asset_tag ?: ($first_transfer['tag'] ?? $purbani_serial);
        $registration_company = trim((string)($asset_custom['registration_stock_office'] ?? ''));
        $registrationOffice = $registration_company ?: ($first_transfer['company'] ?? '');

        // 3. Requisition Stage Lookup
        $requisition = null;
        try {
            $requisitionHardware = journey_linkable_serial($asset ? $prd_sn : $hw_serial);
            $receiptLink = inventory_asset_registration_receipt(
                $pdo, $linked_stock_in_id, journey_linkable_serial($registered_tag),
                $requisitionHardware,
                $registrationOffice ?: ($linked_stock_in_id > 0 ? '' : $company_code),
                true
            );
            $link = journey_requisition_reference(
                $pdo, $receiptLink, $asset_custom, [$registered_tag, $purbani_serial, $requisitionHardware],
                $registrationOffice ?: ($receiptLink['company_code'] ?? $company_code)
            );
            if ($link) {
                ensure_requisition_allocations_schema($pdo);
                $stmt_req = $pdo->prepare("
                    SELECT pr.*" . product_requisition_summary_sql('pr') . ", ri.item_name AS ri_item_name, ri.specification AS ri_spec,
                           ri.quantity AS ri_quantity, ri.unit AS ri_unit, ri.purpose_reason AS ri_purpose,
                           ri.product_status AS ri_status, ri.receiving_status AS ri_rec_status
                    FROM product_requisition pr
                    LEFT JOIN requisition_items ri ON pr.requisition_id = ri.requisition_id AND ri.id = ?
                    WHERE pr.requisition_id = ?
                    LIMIT 1
                ");
                $stmt_req->execute([$link['item_id'], $link['requisition_id']]);
                $requisition = $stmt_req->fetch(PDO::FETCH_ASSOC) ?: null;
            }
        } catch (PDOException $e) {}

        // 4. Unified Procurement Documents (Same-Shop Shared Invoices, Different-Shop Per-Item Invoices, Stock-In Challans & Asset Attachments)
        $stock_in_documents = resolve_product_procurement_documents($pdo, $asset, $stock_in, $specs, $requisition);

        // 7. Repair & Maintenance History
        $repairs = [];
        try {
            $aid = (int)($asset['id'] ?? 0);
            $stmt_rep = $pdo->prepare("
                SELECT * FROM asset_repairs
                WHERE (asset_id > 0 AND asset_id = :aid)
                   OR serial_number = :psn
                   OR serial_number = :hsn
                ORDER BY repair_date DESC, id DESC
            ");
            $stmt_rep->execute([
                ':aid' => $aid,
                ':psn' => $purbani_serial,
                ':hsn' => $hw_serial
            ]);
            $repairs = $stmt_rep->fetchAll(PDO::FETCH_ASSOC);
        } catch (Exception $e) {}

        // 8. Build Sequential Chronological Timeline Events
        $timeline_events = [];

        // Event: Requisition
        if ($requisition) {
            $r_date = $requisition['req_date'] ?: ($requisition['created_at'] ?? '');
            $timeline_events[] = [
                'type' => 'requisition',
                'title' => 'Requisition Initiated',
                'date' => $r_date,
                'timestamp' => strtotime((string)$r_date) ?: 0,
                'icon' => 'fas fa-file-invoice',
                'badge' => 'Requisition',
                'badge_class' => 'bg-purple-subtle text-purple border border-purple-subtle',
                'summary' => "Requisition #{$requisition['requisition_id']} requested by {$requisition['requested_by']} ({$requisition['dept']})",
                'details' => [
                    'Requisition ID' => $requisition['requisition_id'],
                    'Requested By' => $requisition['requested_by'] . (!empty($requisition['designation']) ? " ({$requisition['designation']})" : ''),
                    'Department' => $requisition['dept'] . (!empty($requisition['section']) ? " / {$requisition['section']}" : ''),
                    'Intended For' => !empty($requisition['beneficiary_name']) ? "{$requisition['beneficiary_name']} (ID: {$requisition['beneficiary_emp_id']})" : 'Department',
                    'Purpose' => $requisition['ri_purpose'] ?? ($requisition['purpose_reason'] ?? ''),
                    'Quantity & Unit' => isset($requisition['ri_quantity'])
                        ? trim($requisition['ri_quantity'] . ' ' . ($requisition['ri_unit'] ?? ''))
                        : '',
                    'Receiving Status' => $requisition['receiving_status'] ?? 'Completed'
                ],
                'action_url' => 'print_product_req.php?req_id=' . urlencode($requisition['requisition_id']),
                'action_label' => 'View Requisition Form'
            ];
        }

        // Event: Stock-In / Procurement
        if ($stock_in) {
            $s_date = $stock_in['sr_date'] ?: ($stock_in['created_at'] ?? '');
            $timeline_events[] = [
                'type' => 'stock_in',
                'title' => 'Stock-In & Purchase Received',
                'date' => $s_date,
                'timestamp' => strtotime((string)$s_date) ?: 0,
                'icon' => 'fas fa-box-open',
                'badge' => 'Stock-In',
                'badge_class' => 'bg-primary-subtle text-primary border border-primary-subtle',
                'summary' => "Received under Challan #{$stock_in['challan_no']} from {$stock_in['purchase_from']}",
                'details' => [
                    'Challan No' => $stock_in['challan_no'] ?: 'N/A',
                    'Purchase From / Vendor' => $stock_in['purchase_from'] ?: 'Direct Purchase',
                    'Unit Price' => !empty($stock_in['unit_price']) ? '৳ ' . number_format((float)$stock_in['unit_price'], 2) : 'N/A',
                    'Company' => $stock_in['company_code'] ?: 'HO',
                    'Warranty' => $stock_in['replacement_warranty'] ?: ($stock_in['service_warranty'] ?: 'N/A'),
                    'Comments' => $stock_in['comments'] ?: ''
                ],
                'documents' => $stock_in_documents,
                'action_url' => 'stock_in_details.php?id=' . (int)$stock_in['id'],
                'action_label' => 'View Stock-In Details'
            ];
        }

        $receipt = $asset
            ? inventory_asset_registration_receipt(
                $pdo, $linked_stock_in_id, $registered_tag, $hw_serial, $registrationOffice
            )
            : $stock_in;
        if ($registration_company === '') {
            $registration_company = trim((string)($receipt['company_code'] ?? ''));
        }
        if ($registration_company === '') {
            $registration_company = $first_transfer['company'] ?? ($asset['company_code'] ?? ($stock_in['company_code'] ?? ''));
        }

        // Event: Asset Registration & Hardware Specs
        // Event(s): Registration
        $reg_date = $asset['purchase_date'] ?? ($asset['created_at'] ?? ($stock_in['created_at'] ?? ''));
        require_once __DIR__ . '/operation_audit_helper.php';
        $regBy = inventory_format_operator($asset_custom['created_by'] ?? ($asset['emp_id'] ?? ''),
            inventory_resolve_operator_names($pdo, [$asset_custom['created_by']['emp_id'] ?? ($asset['emp_id'] ?? '')]));
        $timeline_events[] = [
            'type' => 'registration',
            'title' => 'Asset Registration',
            'date' => $reg_date,
            'timestamp' => strtotime((string)$reg_date) ?: 0,
            'icon' => 'fas fa-tag',
            'badge' => 'Registered',
            'badge_class' => 'bg-info-subtle text-info border border-info-subtle',
            'summary' => "Registered as {$category_name} with Asset Tag: {$registered_tag}",
            'details' => [
                'Asset Tag (Purbani S/N)' => $registered_tag,
                'Hardware S/N' => $hw_serial ?: 'N/A',
                'Brand / Model' => $brand_model,
                'Category' => $category_name,
                'Company' => $registration_company ?: 'Not recorded',
            ] + ($regBy !== '' ? ['Registered By' => $regBy] : []) + journey_registration_user($pdo, $receipt),
            'specs' => $specs
        ];

        // Event(s): Transfers
        $timeline_events = array_merge($timeline_events, journey_transfer_events(
            $transfers,
            (int)($asset['id'] ?? 0),
            array_keys(get_factory_names()),
            $pdo
        ));

        // Event(s): Repairs & Maintenance
        foreach ($repairs as $r) {
            $r_date = $r['repair_date'] ?: ($r['created_at'] ?? '');
            $recorded = journey_recorded_datetime($r['created_at'] ?? '');
            $repBy = inventory_format_operator(
                ['emp_id' => $r['performed_by'] ?? '', 'name' => $r['performed_by_name'] ?? ''],
                !empty($r['performed_by']) ? inventory_resolve_operator_names($pdo, [$r['performed_by']]) : []
            );
            $timeline_events[] = [
                'type' => 'repair',
                'title' => 'Repair & Maintenance',
                'date' => $r_date,
                'timestamp' => strtotime((string)$r_date) ?: 0,
                'recorded_timestamp' => $recorded?->getTimestamp(),
                'recorded_at' => $recorded?->format('d M Y, H:i:s') ?? '',
                'recorded_time' => journey_same_day_time($r_date, $recorded),
                'source_id' => (int)$r['id'],
                'icon' => 'fas fa-wrench',
                'badge' => 'Repaired',
                'badge_class' => 'bg-danger-subtle text-danger border border-danger-subtle',
                'summary' => "Servicing: " . ($r['issue_description'] ?: 'General maintenance'),
                'details' => [
                    'Issue Description' => $r['issue_description'] ?: 'Maintenance',
                    'Repair Cost' => !empty($r['cost']) ? '৳ ' . number_format((float)$r['cost'], 2) : 'N/A',
                    'Recorded By' => $repBy ?: 'Not recorded',
                    'Remarks' => $r['remarks'] ?: '',
                    'Receipt File' => $r['receipt_file'] ?: ''
                ],
                'action_url' => 'repair_management.php?serial=' . urlencode($purbani_serial),
                'action_label' => 'Open Repair Record'
            ];
        }

        if ($asset) {
            $timeline_events = array_merge(
                $timeline_events,
                journey_asset_upgrades($pdo, (int)$asset['id']),
                journey_component_exchanges($pdo, (int)$asset['id'])
            );
        }
        // Sort timeline chronologically (earliest to latest)
        usort($timeline_events, static fn(array $a, array $b): int => journey_timeline_order($a) <=> journey_timeline_order($b));

        $ledgerCategory = (string)($asset['category_slug'] ?? $category_name);
        $ledgerRow = ($asset ?? []) + $asset_custom + $specs + ($stock_in ?? []);
        $ledgerRow['purbani_serial_number'] = $purbani_serial;
        $ledgerRow['prd_serial_number'] = $hw_serial;
        $ledgerRow['brand_model'] = $brand_model;
        $ledgerRow['company_code'] = $company_code;
        $ledgerRow['item_name'] = $item_name;
        $ledgerRow['present_condition'] = $status;
        $restricted = asset_ledger_system_fields($ledgerCategory);
        $ledgerDetails = [];
        foreach (asset_ledger_fields($ledgerCategory) as $key => $label) {
            $ledgerDetails[] = [$label, isset($restricted[$key]) ? 'Restricted' : asset_ledger_value($ledgerRow, $key, $label)];
        }

        return [
            'identity' => [
                'asset_id' => (int)($asset['id'] ?? 0),
                'stock_in_id' => (int)($stock_in['id'] ?? 0),
                'purbani_serial_number' => $purbani_serial,
                'prd_serial_number' => $hw_serial,
                'brand_model' => $brand_model,
                'item_name' => $item_name,
                'category_name' => $category_name,
                'category_icon' => $category_icon,
                'company_code' => $company_code,
                'location' => $location,
                'status' => $status,
                'purchase_date' => $asset['purchase_date'] ?? ($stock_in['sr_date'] ?? null),
                'warranty_period' => $asset['warranty_period'] ?? ($stock_in['replacement_warranty'] ?? 'N/A'),
                'unit_price' => $asset['unit_price'] ?? ($stock_in['unit_price'] ?? 0.00),
                'purchase_from' => $asset['purchase_from'] ?? ($stock_in['purchase_from'] ?? '')
            ],
            'asset_comments' => (string)($asset['comments'] ?? ''),
            'ledger_details' => $ledgerDetails,
            'searched_old_asset_tag' => $old_tag,
            'current_asset_tag' => (string)($asset['purbani_serial_number'] ?? ''),
            'specs' => $specs,
            'custody' => $custody,
            'requisition' => $requisition,
            'stock_in' => $stock_in,
            'stock_in_documents' => $stock_in_documents,
            'qr_versions' => asset_qr_history($pdo, (int)($asset['id'] ?? 0)),
            'transfers' => $transfers,
            'repairs' => $repairs,
            'timeline_events' => $timeline_events
        ];
    }
}

function journey_linkable_serial(string $value): string {
    $value = trim($value);
    return in_array(strtolower($value), ['', 'n/a', 'na', '0', '-', 'unknown', 'none', 'null', 'nil'], true) ? '' : $value;
}

function journey_requisition_reference(PDO $pdo, ?array $receipt, array $assetFields, array $serials, string $office): ?array {
    $direct = [];
    foreach ([$receipt ?? [], $assetFields] as $source) {
        $itemId = filter_var($source['requisition_item_id'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        if ($itemId !== false) {
            $query = $pdo->prepare('SELECT ri.requisition_id FROM requisition_items ri
                JOIN product_requisition pr ON pr.requisition_id = ri.requisition_id WHERE ri.id = ?');
            $query->execute([$itemId]);
            if ($id = $query->fetchColumn()) {
                $direct[$id] ??= $itemId;
            }
        }
        $number = trim((string)($source['requisition_id'] ?? ''));
        if ($number !== '') {
            $query = $pdo->prepare('SELECT requisition_id FROM product_requisition WHERE requisition_id = ?');
            $query->execute([resolve_requisition_number($pdo, $number)]);
            if ($id = $query->fetchColumn()) {
                $direct[$id] ??= null;
            }
        }
    }
    if ($direct) {
        if (count($direct) !== 1) {
            return null;
        }
        return ['requisition_id' => array_key_first($direct), 'item_id' => reset($direct)];
    }

    $serials = array_values(array_unique(array_filter(array_map('journey_linkable_serial', $serials))));
    if (!$serials) {
        return null;
    }
    // A serial-only match must belong to the original office. Explicit receipt links above
    // also cover central purchasing where the requesting and receiving offices differ.
    try {
        $offices = employee_company_aliases($office);
    } catch (InvalidArgumentException $e) {
        return null;
    }
    $placeholders = implode(', ', array_fill(0, count($serials), '?'));
    $officePlaceholders = implode(', ', array_fill(0, count($offices), '?'));
    $query = $pdo->prepare("SELECT pr.requisition_id, CASE WHEN COUNT(*) = 1 THEN MIN(ri.id) END AS item_id
        FROM requisition_items ri JOIN product_requisition pr ON pr.requisition_id = ri.requisition_id
        WHERE ri.serial_no IN ($placeholders)
          AND COALESCE(NULLIF(TRIM(ri.company_name), ''), TRIM(pr.company_name)) IN ($officePlaceholders)
        GROUP BY pr.requisition_id LIMIT 2");
    $query->execute([...$serials, ...$offices]);
    $matches = $query->fetchAll(PDO::FETCH_ASSOC);
    return count($matches) === 1 ? $matches[0] : null;
}

function journey_registration_user(PDO $pdo, ?array $receipt): array {
    if (!$receipt) {
        return ['Stock In User' => 'Not recorded'];
    }
    $specification = json_decode((string)($receipt['specification'] ?? ''), true);
    $user = stock_unit_employee_snapshot($pdo, $receipt, is_array($specification) ? $specification : null, false);
    $user = array_filter($user, static fn(string $value): bool =>
        !in_array(strtolower($value), ['', '0', '-', 'n/a', 'na', 'none', 'null', 'not recorded'], true));
    return [
        'Stock In User' => $user['name'] ?? 'Not recorded',
        'Stock In Employee ID' => $user['emp_id'] ?? '',
        'Stock In Designation' => $user['designation'] ?? '',
        'Stock In Section' => $user['section'] ?? '',
        'Stock In Department' => $user['department'] ?? '',
        'Stock In User Company' => $user['company'] ?? '',
    ];
}

function journey_first_office_transfer(array $transfers, int $assetId): ?array {
    $first = null;
    foreach ($transfers as $row) {
        $details = json_decode($row['internal_transfer_details'] ?? '', true);
        if (($details['event'] ?? '') !== 'office_transfer' || (int)($details['asset_id'] ?? 0) !== $assetId) {
            continue;
        }
        $id = (int)$row['id'];
        if ($first === null || $id < $first['id']) {
            $first = ['id' => $id, 'company' => (string)$row['from_company_code'], 'tag' => (string)($details['old_asset_tag'] ?? $row['purbani_serial_number'])];
        }
    }
    return $first;
}

function journey_custody_transfers(PDO $pdo, array $assetIds): array {
    $metadata = "IF(JSON_VALID(internal_transfer_details), internal_transfer_details, '{}')";
    $placeholders = implode(',', array_fill(0, count($assetIds), '?'));
    try {
        $stmt = $pdo->prepare("SELECT id, to_location, transfer_date, transfer_datetime, internal_transfer_details,
                JSON_UNQUOTE(JSON_EXTRACT($metadata, '$.asset_id')) AS linked_asset_id
            FROM transfer_history WHERE JSON_UNQUOTE(JSON_EXTRACT($metadata, '$.asset_id')) IN ($placeholders)");
        $stmt->execute(array_map('strval', $assetIds));
        $results = [];
        while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
            $results[(int)$row['linked_asset_id']][] = $row;
        }
        return $results;
    } catch (PDOException $error) {
        return [];
    }
}

function journey_latest_custody_transfer(array $transfers, int $assetId): ?array {
    $latest = null;
    $order = [];
    foreach ($transfers as $row) {
        $snapshot = json_decode($row['internal_transfer_details'] ?? '', true);
        if (!is_array($snapshot) || (int)($snapshot['asset_id'] ?? 0) !== $assetId) {
            continue;
        }
        $recorded = (string)(($row['transfer_datetime'] ?? '') ?: ($row['transfer_date'] ?? ''));
        $day = (string)($snapshot['handover_date'] ?? '');
        $date = preg_match('/^\d{4}-\d{2}-\d{2}$/D', $day) ? DateTimeImmutable::createFromFormat('!Y-m-d', $day) : false;
        $validDay = $date && $date->format('Y-m-d') === $day ? $day : null;
        $key = [$validDay ?? substr($recorded, 0, 10), $recorded, (int)$row['id']];
        if ($latest === null || $key > $order) {
            $latest = [$snapshot, $row['to_location'], $validDay];
            $order = $key;
        }
    }
    return $latest;
}

function journey_current_custody(PDO $pdo, ?array $asset, ?array $receipt, array $transfers): array {
    $office = (string)($asset['company_code'] ?? $receipt['company_code'] ?? '');
    $status = (string)($asset['present_condition'] ?? $receipt['present_status'] ?? '');
    $fields = json_decode((string)($asset['custom_fields'] ?? ''), true);
    $fields = is_array($fields) ? $fields : [];
    $scope = $fields['allocation_scope'] ?? '';
    $inStock = $scope === 'stock' || in_array($fields['return_stock']['state'] ?? '', ['available', 'repair'], true)
        || in_array(strtolower(trim($status)), ['in stock', 'available', 'stock in hand'], true);

    $holder = [];
    $receivedOn = null;
    if ($asset && !$inStock && !in_array($scope, ['office', 'department'], true)) {
        $name = journey_linkable_serial((string)($fields['existing_user'] ?? $asset['existing_user'] ?? ''))
            ?: journey_linkable_serial((string)($fields['existing_user_name'] ?? ''));
        $employeeId = journey_linkable_serial((string)($fields['existing_user_id'] ?? $asset['existing_user_id'] ?? ''));
        if (strcasecmp($employeeId, 'DEPT') === 0) {
            $employeeId = '';
        }
        if ($name !== '' || $employeeId !== '') {
            $holder = ['name' => $name, 'emp_id' => $employeeId, 'email' => $fields['existing_user_email'] ?? ''];
            foreach (['designation' => 'existing_user_designation', 'department' => 'existing_dept', 'section' => 'existing_section', 'company' => 'existing_company'] as $key => $column) {
                $holder[$key] = $fields[$column] ?? $asset[$column] ?? '';
            }
        }

        [$snapshot, $destinationOffice, $day] = journey_latest_custody_transfer($transfers, (int)$asset['id']) ?? [[], '', null];
        $recipient = $snapshot['to'] ?? null;
        if ($day && is_array($recipient) && $office !== ''
            && strcasecmp((string)$destinationOffice, $office) === 0
            && strcasecmp((string)($recipient['company'] ?? $destinationOffice), $office) === 0
            && in_array($snapshot['event'] ?? 'internal_transfer', ['internal_transfer', 'office_transfer', 'return_stock_reassign'], true)
            && !in_array($recipient['kind'] ?? 'employee', ['stock', 'office', 'department'], true)
            && preg_match('/^[0-9]{1,10}$/D', trim((string)($recipient['emp_id'] ?? '')))
            && (int)$recipient['emp_id'] > 0) {
            $recipient['emp_id'] = trim((string)$recipient['emp_id']);
            if (!$holder || $holder['emp_id'] === $recipient['emp_id']) {
                $holder = array_replace($recipient, array_filter($holder, static fn($value) => trim((string)$value) !== ''));
                $receivedOn = $day;
            }
        }

        if ($holder && empty($holder['name']) && !empty($holder['emp_id'])) {
            try {
                $employee = find_company_employee($pdo, $office, $holder['emp_id']);
                $holder = array_replace($employee, array_filter($holder, static fn($value) => trim((string)$value) !== ''));
            } catch (InvalidArgumentException | RuntimeException $error) {
                // A recorded ID can be displayed even when its employee directory entry is unavailable.
            }
        }
    }

    $name = journey_linkable_serial((string)($holder['name'] ?? ''));
    return [
        'type' => $holder ? 'assigned' : ($inStock ? 'in_stock' : 'not_recorded'),
        'status' => $status,
        'company_code' => $office,
        'location' => $asset['location'] ?? $office,
        'emp_name' => $name,
        'emp_id' => (string)($holder['emp_id'] ?? ''),
        'emp_designation' => (string)($holder['designation'] ?? ''),
        'emp_dept' => (string)($holder['department'] ?? ''),
        'emp_section' => (string)($holder['section'] ?? ''),
        'emp_email' => (string)($holder['email'] ?? ''),
        'emp_company' => (string)(($holder['company'] ?? '') ?: $office),
        'received_on' => $receivedOn,
        'holder_label' => $name ?: 'Not recorded',
    ];
}

function journey_recorded_datetime(string $value): ?DateTimeImmutable {
    $recorded = DateTimeImmutable::createFromFormat('!Y-m-d H:i:s', $value);
    return $recorded && $recorded->format('Y-m-d H:i:s') === $value ? $recorded : null;
}

function journey_same_day_time(string $eventDate, ?DateTimeImmutable $recorded): string {
    return $recorded && substr($eventDate, 0, 10) === $recorded->format('Y-m-d')
        ? $recorded->format('H:i:s')
        : '';
}

function journey_asset_upgrades(PDO $pdo, int $assetId): array
{
    try {
        $query = $pdo->prepare('SELECT u.id, u.company_code, u.performed_at, u.recorded_at, u.recorded_by, p.component_type,
            p.before_spec, p.after_spec FROM asset_upgrades u JOIN asset_upgrade_components p ON p.upgrade_id = u.id
            WHERE u.target_asset_id = ? ORDER BY u.performed_at, u.id, p.id');
        $query->execute([$assetId]);
    } catch (PDOException $error) {
        if ((int)($error->errorInfo[1] ?? 0) === 1146) {
            return [];
        }
        throw $error;
    }
    require_once __DIR__ . '/operation_audit_helper.php';
    $rows = $query->fetchAll(PDO::FETCH_ASSOC);
    $opNames = inventory_resolve_operator_names($pdo, array_column($rows, 'recorded_by'));
    $events = [];
    foreach ($rows as $row) {
        $id = (int)$row['id'];
        $performed = journey_recorded_datetime($row['performed_at']);
        $events[$id] ??= [
            'type' => 'upgrade', 'title' => 'Asset Upgrade', 'date' => $row['performed_at'],
            'timestamp' => $performed?->getTimestamp() ?? 0, 'source_id' => $id,
            'recorded_timestamp' => $performed?->getTimestamp(), 'recorded_time' => $performed?->format('H:i:s') ?? '',
            'icon' => 'fas fa-microchip', 'badge' => 'Upgraded',
            'badge_class' => 'bg-primary-subtle text-primary border border-primary-subtle',
            'summary' => 'Component upgrade recorded in ' . $row['company_code'],
            'details' => [
                'Upgraded By' => inventory_format_operator($row['recorded_by'] ?? '', $opNames) ?: 'Not recorded',
            ],
            'action_label' => 'Open Upgrade Record',
            'action_url' => inventory_can_module($pdo, 'asset_upgrades') && check_company_access($row['company_code'])
                ? 'asset_upgrades.php?' . http_build_query(['record' => $id, 'company' => $row['company_code']]) : '',
        ];
        $events[$id]['details'][strtoupper($row['component_type'])] =
            ($row['before_spec'] ?: 'Not recorded') . ' → ' . $row['after_spec'];
    }
    return array_values($events);
}

function journey_component_exchanges(PDO $pdo, int $assetId): array
{
    require_once __DIR__ . '/asset_exchange_helper.php';
    $typeNameField = asset_exchange_has_custom_type_names($pdo) ? ', c.component_type_name' : '';
    try {
        $query = $pdo->prepare("SELECT e.*, c.component_code, c.spec_label$typeNameField
            FROM asset_component_events e
            JOIN asset_components c ON c.id = e.component_id
            WHERE e.event_type IN ('transfer_to_device', 'old_stock_in', 'scrap')
              AND (e.from_asset_id = ? OR e.to_asset_id = ?)
            ORDER BY e.performed_at ASC, e.id ASC");
        $query->execute([$assetId, $assetId]);
    } catch (PDOException $error) {
        if ((int)($error->errorInfo[1] ?? 0) === 1146) {
            return [];
        }
        throw $error;
    }

    $rows = $query->fetchAll(PDO::FETCH_ASSOC);
    $opNames = inventory_resolve_operator_names($pdo, array_column($rows, 'recorded_by'));
    $events = [];
    foreach ($rows as $row) {
        $id = (int)$row['id'];
        $performed = journey_recorded_datetime($row['performed_at']);
        $isOutgoing = (int)$row['from_asset_id'] === $assetId;
        $typeLabel = ($row['component_type_name'] ?? '') ?: strtoupper((string)$row['component_type']);
        $code = (string)$row['component_code'];
        $canOpen = inventory_can_module($pdo, 'asset_upgrades') && check_company_access($row['company_code']);

        if ($row['event_type'] === 'transfer_to_device') {
            $title = $isOutgoing ? 'Component Transferred Out' : 'Component Transferred In';
            $badge = $isOutgoing ? 'Component Out' : 'Component In';
            $badgeClass = $isOutgoing
                ? 'bg-warning-subtle text-warning-emphasis border border-warning-subtle'
                : 'bg-info-subtle text-info-emphasis border border-info-subtle';
            $summary = $isOutgoing
                ? "{$typeLabel} ({$code}) transferred to {$row['to_asset_tag']} in {$row['company_code']}"
                : "{$typeLabel} ({$code}) transferred from {$row['from_asset_tag']} in {$row['company_code']}";
            $specChange = $isOutgoing
                ? (($row['from_before_spec'] ?: 'Not recorded') . ' → ' . $row['from_after_spec'])
                : (($row['to_before_spec'] ?: 'Not recorded') . ' → ' . $row['to_after_spec']);
            $details = [
                'Component ID' => $code,
                'Component Spec' => $row['spec_label'],
                $isOutgoing ? 'Destination Device' : 'Source Device' => $isOutgoing ? $row['to_asset_tag'] : $row['from_asset_tag'],
                $typeLabel => $specChange,
            ];
        } elseif ($row['event_type'] === 'old_stock_in') {
            $title = 'Component Sent to Old Stock In';
            $badge = 'Old Stock In';
            $badgeClass = 'bg-warning-subtle text-warning-emphasis border border-warning-subtle';
            $summary = "{$typeLabel} ({$code}) extracted to Old Stock In ({$row['condition_label']}) in {$row['company_code']}";
            $details = [
                'Component ID' => $code,
                'Component Spec' => $row['spec_label'],
                $typeLabel => ($row['from_before_spec'] ?: 'Not recorded') . ' → ' . $row['from_after_spec'],
            ];
        } else {
            $title = 'Component Scrapped';
            $badge = 'Component Scrap';
            $badgeClass = 'bg-danger-subtle text-danger border border-danger-subtle';
            $summary = "{$typeLabel} ({$code}) extracted to Scrap (Ref: {$row['scrap_serial_number']}) in {$row['company_code']}";
            $details = [
                'Component ID' => $code,
                'Component Spec' => $row['spec_label'],
                'Scrap Ref' => $row['scrap_serial_number'],
                $typeLabel => ($row['from_before_spec'] ?: 'Not recorded') . ' → ' . $row['from_after_spec'],
            ];
        }
        if ($row['reason'] !== '') {
            $details['Reason'] = $row['reason'];
        }
        $actorLabel = inventory_format_operator($row['recorded_by'] ?? '', $opNames);
        if ($actorLabel !== '') {
            $details['Performed By'] = $actorLabel;
        }

        $events[] = [
            'type' => 'component_exchange',
            'title' => $title,
            'date' => $row['performed_at'],
            'timestamp' => $performed?->getTimestamp() ?? 0,
            'source_id' => $id,
            'recorded_timestamp' => $performed?->getTimestamp(),
            'recorded_time' => $performed?->format('H:i:s') ?? '',
            'icon' => 'fas fa-right-left',
            'badge' => $badge,
            'badge_class' => $badgeClass,
            'summary' => $summary,
            'details' => $details,
            'action_label' => 'Component History',
            'action_url' => $canOpen
                ? 'asset_upgrades.php?' . http_build_query(['component' => (int)$row['component_id'], 'company' => $row['company_code']])
                : '',
        ];
    }
    return $events;
}

function journey_timeline_order(array $event): array {
    // A repair or transfer with only a date has no known position within that day.
    $type = $event['type'];
    $time = $event['recorded_timestamp'] ?? (in_array($type, ['repair', 'transfer'], true) ? PHP_INT_MAX : $event['timestamp']);
    $displayOrder = ['requisition' => 0, 'stock_in' => 1, 'registration' => 2, 'transfer' => 3, 'repair' => 4, 'upgrade' => 5, 'component_exchange' => 6];
    return [substr((string)$event['date'], 0, 10), $time, $displayOrder[$type] ?? 7, $event['source_id'] ?? 0];
}

function journey_transfer_events(array $transfers, int $assetId, array $officeCodes, ?PDO $pdo = null): array {
    $knownOffices = array_map('strtoupper', $officeCodes);
    $movements = [];
    $ledgerDate = static function ($value): string {
        $day = substr((string)$value, 0, 10);
        $parsed = DateTimeImmutable::createFromFormat('!Y-m-d', $day);
        return $parsed && $parsed->format('Y-m-d') === $day && $day !== '0000-00-00' ? $day : '';
    };

    foreach ($transfers as $row) {
        $details = json_decode($row['internal_transfer_details'] ?? '', true) ?: [];
        $shared = json_decode($row['shared_transfer_details'] ?? '', true) ?: [];
        if ($shared && (int)($shared['asset_id'] ?? 0) !== $assetId) {
            continue;
        }
        $details = $details ?: $shared;
        $recorded = journey_recorded_datetime($row['transfer_datetime'] ?? '');
        $transferDate = $row['transfer_date'] ?? '';
        // Legacy date-only office transfers may store midnight in transfer_date.
        if (!$recorded && substr($transferDate, 11) !== '00:00:00') {
            $recorded = journey_recorded_datetime($transferDate);
        }
        $date = $ledgerDate($details['handover_date'] ?? '')
            ?: $ledgerDate($transferDate)
            ?: ($recorded?->format('Y-m-d') ?? '');
        $movements[] = [
            'id' => (int)$row['id'],
            'from_office' => trim((string)$row['from_company_code']),
            'destination' => trim((string)$row['to_location']),
            'from' => is_array($details['from'] ?? null) ? $details['from'] : [],
            'to' => is_array($details['to'] ?? null) ? $details['to'] : [],
            'event' => $details['event'] ?? '',
            'performed_by' => $details['performed_by'] ?? ($row['emp_id'] ?? ''),
            'date' => $date,
            'recorded' => $recorded,
            'recorded_timestamp' => $recorded?->getTimestamp(),
        ];
    }
    usort($movements, static fn(array $a, array $b): int =>
        [$a['date'], $a['recorded_timestamp'] ?? PHP_INT_MAX, $a['id']]
        <=> [$b['date'], $b['recorded_timestamp'] ?? PHP_INT_MAX, $b['id']]);

    $previous = null;
    $events = [];
    foreach ($movements as $movement) {
        $fromOffice = $movement['from_office'];
        $destination = $movement['destination'];
        $from = $movement['from'];
        $to = $movement['to'];
        $date = $movement['date'];
        $fromId = trim((string)($from['emp_id'] ?? ''));
        $start = '';
        $duration = 'Not recorded';
        if ($previous && $date !== '' && $previous['date'] !== ''
            && $fromOffice !== '' && strcasecmp($previous['destination'], $fromOffice) === 0
            && strcasecmp($from['company'] ?? $fromOffice, $fromOffice) === 0
            && strcasecmp($previous['to']['company'] ?? $fromOffice, $fromOffice) === 0) {
            $previousRecipient = $previous['to'];
            $sameEmployee = $fromId !== '' && !in_array(strtoupper($fromId), ['0', 'DEPT', 'N/A'], true)
                && $fromId === trim((string)($previousRecipient['emp_id'] ?? ''));
            $sameStockLocation = ($from['kind'] ?? '') === 'stock' && ($previousRecipient['kind'] ?? '') === 'stock'
                && !empty($from['name']) && $from['name'] === ($previousRecipient['name'] ?? '')
                && ($from['department'] ?? '') === ($previousRecipient['department'] ?? '');
            if ($sameEmployee || $sameStockLocation) {
                $start = $previous['date'];
                $days = (new DateTimeImmutable($start))->diff(new DateTimeImmutable($date))->days;
                $duration = $days === 0 ? 'Same day' : $days . ($days === 1 ? ' day' : ' days');
            }
        }

        $isInternal = $fromOffice !== '' && strcasecmp($fromOffice, $destination) === 0;
        $isOffice = $fromOffice !== '' && $destination !== '' && in_array(strtoupper($destination), $knownOffices, true);
        $title = match ($movement['event']) {
            'office_transfer' => 'Office Transfer',
            'it_clearance_return' => 'Return to IT',
            'return_stock_return' => 'Return to Stock',
            'return_stock_release' => 'Stock Released from Repair',
            'return_stock_reassign' => 'Stock Reassignment',
            default => $isInternal
                ? 'Internal Transfer'
                : ($isOffice || !empty($to['company']) ? 'Office Transfer' : 'Location Transfer'),
        };
        $cards = [
            'From' => ['Office / Location' => $fromOffice] + journey_transfer_party($from) + [
                'Held From' => $start !== '' ? date('d M Y', strtotime($start)) : '',
                'Held Until' => $date !== '' ? date('d M Y', strtotime($date)) : '',
                'Duration' => $duration,
            ],
            'To' => ['Office / Location' => $destination] + journey_transfer_party($to, 'Recipient') + [
                'Received On' => $date !== '' ? date('d M Y', strtotime($date)) : '',
            ],
        ];
        require_once __DIR__ . '/operation_audit_helper.php';
        $actorRaw = $movement['performed_by'] ?? '';
        $actorNames = ($pdo instanceof PDO && is_scalar($actorRaw) && $actorRaw !== '')
            ? inventory_resolve_operator_names($pdo, [(string)$actorRaw])
            : [];
        $performedByLabel = inventory_format_operator($actorRaw, $actorNames);
        $events[] = [
            'type' => 'transfer',
            'title' => $title,
            'date' => $date,
            'timestamp' => strtotime($date) ?: 0,
            'recorded_timestamp' => $movement['recorded_timestamp'],
            'recorded_time' => journey_same_day_time($date, $movement['recorded']),
            'source_id' => $movement['id'],
            'icon' => 'fas fa-exchange-alt',
            'badge' => 'Transferred',
            'badge_class' => 'bg-warning-subtle text-warning border border-warning-subtle',
            'summary' => $fromOffice !== '' && $destination !== '' ? "$fromOffice → $destination" : 'Transfer recorded',
            'details' => $performedByLabel !== '' ? ['Performed By' => $performedByLabel] : [],
            'transfer_cards' => $cards,
            'recorded_at' => $movement['recorded']?->format('d M Y, H:i:s') ?? '',
        ];
        $previous = $movement;
    }
    return $events;
}

function journey_transfer_party(array $party, string $nameLabel = 'Holder'): array {
    $name = trim((string)($party['name'] ?? ''));
    if (($party['kind'] ?? '') === 'stock') {
        return [$nameLabel => $name, 'Stock Location' => trim((string)($party['department'] ?? ''))];
    }

    $fields = [$nameLabel => $name];
    foreach (['emp_id' => 'Employee ID', 'designation' => 'Designation', 'section' => 'Section', 'department' => 'Department'] as $key => $label) {
        $fields[$label] = trim((string)($party[$key] ?? ''));
    }
    if (in_array(strtoupper($fields['Employee ID']), ['0', 'DEPT', 'N/A'], true)) {
        $fields['Employee ID'] = '';
    }
    return $fields;
}

if (!function_exists('resolve_product_procurement_documents')) {
    /**
     * Resolve all payment invoices / challans linked to THIS specific product across:
     * 1. stock_in_documents (linked via stock_in.id)
     * 2. requisition_vendor_receipts -> requisition_invoices (supports BOTH Same-Shop shared invoices
     *    covering multiple products AND Different-Shop individual product invoices)
     * 3. requisition_invoice_items -> requisition_invoices (fallback by requisition_item_id)
     * 4. assets.custom_fields.purchase_documents (recovered or manually attached invoices/challans)
     * 5. product_requisition.payment_slip_path (legacy single-slip requisitions without split invoices)
     */
    function resolve_product_procurement_documents(PDO $pdo, ?array $asset, ?array $stock_in, array $specs, ?array $requisition): array {
        $docs = [];
        $seenPaths = [];

        $normalizeDoc = static function (array $raw) use (&$docs, &$seenPaths): void {
            $path = ltrim(str_replace('\\', '/', trim((string)($raw['file_path'] ?? ''))), '/');
            if ($path === '') return;
            $key = strtolower($path);
            if (isset($seenPaths[$key])) {
                // Enrich existing entry with vendor/invoice metadata if previously blank
                $idx = $seenPaths[$key];
                foreach (['vendor_name', 'invoice_no', 'invoice_date', 'requisition_id', 'source_badge', 'shared_count'] as $metaKey) {
                    if (empty($docs[$idx][$metaKey]) && !empty($raw[$metaKey])) {
                        $docs[$idx][$metaKey] = $raw[$metaKey];
                    }
                }
                return;
            }
            $ext = strtolower(trim((string)($raw['file_extension'] ?? pathinfo($path, PATHINFO_EXTENSION))));
            $origName = trim((string)($raw['original_file_name'] ?? ''));
            if ($origName === '') {
                $origName = basename($path);
            }
            if ($ext !== '' && pathinfo($origName, PATHINFO_EXTENSION) === '') {
                $origName .= '.' . $ext;
            }
            $isPdf = ($ext === 'pdf' || strtolower((string)($raw['mime_type'] ?? '')) === 'application/pdf');
            $isImage = !$isPdf && in_array($ext, ['jpg', 'jpeg', 'png', 'webp', 'gif'], true);
            $viewUrl = (string)($raw['view_url'] ?? ('download.php?path=' . rawurlencode($path)));
            $downloadUrl = $viewUrl . (strpos($viewUrl, '?') !== false ? '&download=1' : '?download=1');

            $seenPaths[$key] = count($docs);
            $docs[] = [
                'id' => (int)($raw['id'] ?? 0),
                'document_type' => trim((string)($raw['document_type'] ?? 'Payment Invoice / Challan')) ?: 'Payment Invoice / Challan',
                'original_file_name' => $origName,
                'file_path' => $path,
                'file_extension' => $ext,
                'mime_type' => (string)($raw['mime_type'] ?? ''),
                'is_pdf' => $isPdf,
                'is_image' => $isImage,
                'view_url' => $viewUrl,
                'download_url' => $downloadUrl,
                'vendor_name' => trim((string)($raw['vendor_name'] ?? '')),
                'invoice_no' => trim((string)($raw['invoice_no'] ?? '')),
                'invoice_date' => trim((string)($raw['invoice_date'] ?? '')),
                'requisition_id' => trim((string)($raw['requisition_id'] ?? '')),
                'source_badge' => trim((string)($raw['source_badge'] ?? 'Procurement Document')),
                'shared_count' => (int)($raw['shared_count'] ?? 0),
                'uploaded_at' => (string)($raw['uploaded_at'] ?? ''),
                'manual_index' => isset($raw['manual_index']) ? (int)$raw['manual_index'] : null,
                'deletable' => !empty($raw['deletable']),
            ];
        };

        $invoiceCoverageCount = static function (PDO $pdo, int $invoiceId): int {
            if ($invoiceId <= 0) return 0;
            try {
                $q = $pdo->prepare('SELECT COUNT(DISTINCT requisition_item_id) FROM requisition_invoice_items WHERE invoice_id = ?');
                $q->execute([$invoiceId]);
                return (int)$q->fetchColumn();
            } catch (Throwable $e) {
                return 0;
            }
        };

        $sid = (int)($stock_in['id'] ?? 0);
        $vendorReceiptId = (int)($stock_in['vendor_receipt_id'] ?? ($specs['purchase_receipt_id'] ?? ($specs['vendor_receipt_id'] ?? 0)));
        $reqItemId = (int)($stock_in['requisition_item_id'] ?? ($specs['requisition_item_id'] ?? 0));
        $reqId = trim((string)($stock_in['requisition_id'] ?? ($specs['requisition_id'] ?? ($requisition['requisition_id'] ?? ''))));

        // 1. Direct vendor receipt -> shop invoice (most authoritative for Same Shop & Different Shop)
        $matchedInvoiceIds = [];
        if ($vendorReceiptId > 0) {
            try {
                $vrQ = $pdo->prepare("
                    SELECT vr.*, ri.id AS ri_id, ri.vendor_name AS ri_vendor, ri.invoice_no AS ri_invoice_no,
                           ri.invoice_date AS ri_invoice_date, ri.documents AS ri_documents, ri.created_at AS ri_created_at
                    FROM requisition_vendor_receipts vr
                    LEFT JOIN requisition_invoices ri ON ri.id = vr.invoice_id
                    WHERE vr.id = ?
                    LIMIT 1
                ");
                $vrQ->execute([$vendorReceiptId]);
                if ($vr = $vrQ->fetch(PDO::FETCH_ASSOC)) {
                    $invId = (int)($vr['ri_id'] ?? ($vr['invoice_id'] ?? 0));
                    $sharedCount = $invId > 0 ? $invoiceCoverageCount($pdo, $invId) : 0;
                    $badge = $sharedCount > 1 ? ('Same-Shop Invoice (' . $sharedCount . ' products)') : 'Shop Invoice / Challan';
                    $vendor = trim((string)($vr['ri_vendor'] ?: ($vr['vendor_name'] ?? '')));
                    $invNo = trim((string)($vr['ri_invoice_no'] ?: ($vr['invoice_no'] ?? '')));
                    $invDate = trim((string)($vr['ri_invoice_date'] ?: ($vr['received_date'] ?? '')));
                    $rId = trim((string)($vr['requisition_id'] ?? $reqId));

                    if ($invId > 0 && !empty($vr['ri_documents'])) {
                        $matchedInvoiceIds[$invId] = true;
                        $riDocs = json_decode((string)$vr['ri_documents'], true) ?: [];
                        foreach ($riDocs as $d) {
                            if (empty($d['payment_slip_path'])) continue;
                            $normalizeDoc([
                                'document_type' => 'Payment Invoice / Challan',
                                'original_file_name' => $d['payment_slip_original_name'] ?? basename((string)$d['payment_slip_path']),
                                'file_path' => $d['payment_slip_path'],
                                'file_extension' => $d['payment_slip_ext'] ?? '',
                                'mime_type' => $d['payment_slip_mime'] ?? '',
                                'vendor_name' => $vendor,
                                'invoice_no' => $invNo,
                                'invoice_date' => $invDate,
                                'requisition_id' => $rId,
                                'source_badge' => $badge,
                                'shared_count' => $sharedCount,
                                'uploaded_at' => (string)($vr['ri_created_at'] ?? ($vr['received_date'] ?? '')),
                            ]);
                        }
                    }
                    if (!empty($vr['document_path'])) {
                        $normalizeDoc([
                            'document_type' => 'Vendor Receipt / Challan',
                            'original_file_name' => basename((string)$vr['document_path']),
                            'file_path' => $vr['document_path'],
                            'vendor_name' => $vendor,
                            'invoice_no' => $invNo,
                            'invoice_date' => $invDate,
                            'requisition_id' => $rId,
                            'source_badge' => $badge,
                            'shared_count' => $sharedCount,
                            'uploaded_at' => (string)($vr['received_date'] ?? ''),
                        ]);
                    }
                }
            } catch (Throwable $e) {}
        }

        // 2. stock_in_documents linked directly to this unit's stock_in row
        if ($sid > 0) {
            try {
                $doc_stmt = $pdo->prepare("
                    SELECT d.id, d.document_type, d.original_file_name, d.stored_file_name,
                           d.file_extension, d.mime_type, d.file_path, d.uploaded_at,
                           s.purchase_from, s.challan_no, s.sr_date, s.requisition_id,
                           vr.vendor_name AS vr_vendor, vr.invoice_no AS vr_invoice_no, vr.received_date AS vr_date, vr.invoice_id AS vr_invoice_id
                    FROM stock_in_documents d
                    LEFT JOIN stock_in s ON s.id = d.stock_in_id
                    LEFT JOIN requisition_vendor_receipts vr ON vr.id = s.vendor_receipt_id
                    WHERE d.stock_in_id = ? AND d.status = 'active'
                    ORDER BY d.id ASC
                ");
                $doc_stmt->execute([$sid]);
                foreach ($doc_stmt->fetchAll(PDO::FETCH_ASSOC) as $row) {
                    $invId = (int)($row['vr_invoice_id'] ?? 0);
                    $sharedCount = $invId > 0 ? $invoiceCoverageCount($pdo, $invId) : 0;
                    $normalizeDoc([
                        'id' => (int)$row['id'],
                        'document_type' => $row['document_type'] ?: 'Payment Invoice / Challan',
                        'original_file_name' => $row['original_file_name'] ?: ($row['stored_file_name'] ?? ''),
                        'file_path' => $row['file_path'],
                        'file_extension' => $row['file_extension'] ?? '',
                        'mime_type' => $row['mime_type'] ?? '',
                        'view_url' => 'download.php?id=' . (int)$row['id'],
                        'vendor_name' => $row['vr_vendor'] ?: ($row['purchase_from'] ?? ''),
                        'invoice_no' => $row['vr_invoice_no'] ?: ($row['challan_no'] ?? ''),
                        'invoice_date' => $row['vr_date'] ?: ($row['sr_date'] ?? ''),
                        'requisition_id' => $row['requisition_id'] ?: $reqId,
                        'source_badge' => $sharedCount > 1 ? ('Same-Shop Invoice (' . $sharedCount . ' products)') : 'Stock-In Document',
                        'shared_count' => $sharedCount,
                        'uploaded_at' => (string)($row['uploaded_at'] ?? ''),
                    ]);
                }
            } catch (Throwable $e) {}
        }

        // 3. Fallback by requisition_item_id -> requisition_invoice_items -> requisition_invoices
        //    (Strictly scoped to THIS product's requisition_item_id; never leaks another product's shop invoice)
        if ($reqItemId > 0 && empty($matchedInvoiceIds)) {
            try {
                $iiQ = $pdo->prepare("
                    SELECT ri.id, ri.requisition_id, ri.vendor_name, ri.invoice_no, ri.invoice_date, ri.documents, ri.created_at
                    FROM requisition_invoice_items ii
                    JOIN requisition_invoices ri ON ri.id = ii.invoice_id
                    WHERE ii.requisition_item_id = ?
                    ORDER BY ri.id ASC
                ");
                $iiQ->execute([$reqItemId]);
                foreach ($iiQ->fetchAll(PDO::FETCH_ASSOC) as $ri) {
                    $invId = (int)$ri['id'];
                    $sharedCount = $invoiceCoverageCount($pdo, $invId);
                    $badge = $sharedCount > 1 ? ('Same-Shop Invoice (' . $sharedCount . ' products)') : 'Shop Invoice / Challan';
                    foreach (json_decode((string)$ri['documents'], true) ?: [] as $d) {
                        if (empty($d['payment_slip_path'])) continue;
                        $normalizeDoc([
                            'document_type' => 'Payment Invoice / Challan',
                            'original_file_name' => $d['payment_slip_original_name'] ?? basename((string)$d['payment_slip_path']),
                            'file_path' => $d['payment_slip_path'],
                            'file_extension' => $d['payment_slip_ext'] ?? '',
                            'mime_type' => $d['payment_slip_mime'] ?? '',
                            'vendor_name' => $ri['vendor_name'] ?? '',
                            'invoice_no' => $ri['invoice_no'] ?? '',
                            'invoice_date' => $ri['invoice_date'] ?? '',
                            'requisition_id' => $ri['requisition_id'] ?? $reqId,
                            'source_badge' => $badge,
                            'shared_count' => $sharedCount,
                            'uploaded_at' => (string)($ri['created_at'] ?? ''),
                        ]);
                    }
                }
            } catch (Throwable $e) {}
        }

        // 4. Asset custom_fields.purchase_documents (preserved procurement docs + manually attached invoices/challans)
        $assetId = (int)($asset['id'] ?? 0);
        if ($assetId > 0 && !empty($specs['purchase_documents']) && is_array($specs['purchase_documents'])) {
            foreach ($specs['purchase_documents'] as $idx => $pdoc) {
                if (!is_array($pdoc) || empty($pdoc['payment_slip_path'])) continue;
                $isManual = !empty($pdoc['attached_manually']);
                $normalizeDoc([
                    'document_type' => $pdoc['document_type'] ?? 'Payment Invoice / Challan',
                    'original_file_name' => $pdoc['payment_slip_original_name'] ?? basename((string)$pdoc['payment_slip_path']),
                    'file_path' => $pdoc['payment_slip_path'],
                    'file_extension' => $pdoc['payment_slip_ext'] ?? '',
                    'mime_type' => $pdoc['payment_slip_mime'] ?? '',
                    'view_url' => 'download.php?id=asset-' . $assetId . '-' . (int)$idx,
                    'vendor_name' => $pdoc['vendor_name'] ?? ($asset['purchase_from'] ?? ''),
                    'invoice_no' => $pdoc['invoice_no'] ?? '',
                    'invoice_date' => $pdoc['invoice_date'] ?? ($asset['purchase_date'] ?? ''),
                    'requisition_id' => $pdoc['requisition_id'] ?? $reqId,
                    'source_badge' => $isManual ? 'Attached Invoice / Challan' : 'Procurement Document',
                    'uploaded_at' => (string)($pdoc['uploaded_at'] ?? ($asset['purchase_date'] ?? '')),
                    'manual_index' => $isManual ? (int)$idx : null,
                    'deletable' => $isManual,
                ]);
            }
        }

        // 5. Legacy fallback: product_requisition.payment_slip_path (only if no document was found yet)
        if (empty($docs) && !empty($requisition['payment_slip_path'])) {
            $normalizeDoc([
                'document_type' => 'Requisition Payment Slip',
                'original_file_name' => basename((string)$requisition['payment_slip_path']),
                'file_path' => $requisition['payment_slip_path'],
                'vendor_name' => $stock_in['purchase_from'] ?? ($asset['purchase_from'] ?? ''),
                'invoice_no' => $stock_in['challan_no'] ?? '',
                'invoice_date' => $requisition['req_date'] ?? '',
                'requisition_id' => $requisition['requisition_id'] ?? $reqId,
                'source_badge' => 'Requisition Slip',
                'uploaded_at' => (string)($requisition['req_date'] ?? ($requisition['created_at'] ?? '')),
            ]);
        }

        return $docs;
    }
}

if (!function_exists('journey_attach_asset_documents')) {
    /**
     * Attach Payment Invoice / Challan (PDF/Image) directly to an asset record.
     * Stored in uploads/requisition_docs/ and indexed in assets.custom_fields.purchase_documents
     * so both Product Journey and Purchase History display & serve them securely.
     */
    function journey_attach_asset_documents(PDO $pdo, int $assetId, array $uploadField, array $meta = []): array {
        if ($assetId <= 0) {
            throw new InvalidArgumentException('Invalid asset selected.');
        }
        require_once __DIR__ . '/requisition_documents_helper.php';
        $files = requisition_document_files($uploadField);
        if (!$files) {
            throw new InvalidArgumentException('Please select at least one PDF or image file.');
        }
        $validated = [];
        foreach ($files as $f) {
            $validated[] = requisition_document_validate($f);
        }

        $ownTx = !$pdo->inTransaction();
        if ($ownTx) $pdo->beginTransaction();
        $savedDisk = [];
        try {
            $q = $pdo->prepare('SELECT id, company_code, purbani_serial_number, custom_fields FROM assets WHERE id = ? AND delete_flag = 0 FOR UPDATE');
            $q->execute([$assetId]);
            $asset = $q->fetch(PDO::FETCH_ASSOC);
            if (!$asset || !check_company_access((string)$asset['company_code'])) {
                throw new RuntimeException('Asset not found or company access denied.');
            }
            $custom = json_decode((string)($asset['custom_fields'] ?? '{}'), true);
            if (!is_array($custom)) $custom = [];
            $existing = is_array($custom['purchase_documents'] ?? null) ? array_values($custom['purchase_documents']) : [];

            $dir = __DIR__ . '/uploads/requisition_docs/';
            if (!is_dir($dir) && !mkdir($dir, 0755, true)) {
                throw new RuntimeException('Cannot create uploads/requisition_docs directory.');
            }
            if (!file_exists($dir . 'index.html')) @file_put_contents($dir . 'index.html', '');
            if (!file_exists($dir . '.htaccess')) {
                @file_put_contents($dir . '.htaccess', "Options -Indexes\n<FilesMatch \"\\.(php|phtml|php3|php4|php5|phps|exe|sh|pl|cgi)$\">\nRequire all denied\n</FilesMatch>\n");
            }

            $docType = trim((string)($meta['document_type'] ?? 'Payment Invoice / Challan')) ?: 'Payment Invoice / Challan';
            $vendor = trim((string)($meta['vendor_name'] ?? ''));
            $invNo = trim((string)($meta['invoice_no'] ?? ''));
            $invDate = trim((string)($meta['invoice_date'] ?? ''));
            if ($invDate !== '' && !preg_match('/^\d{4}-\d{2}-\d{2}$/', $invDate)) {
                $invDate = '';
            }
            $now = (new DateTimeImmutable('now', new DateTimeZone('Asia/Dhaka')))->format('Y-m-d H:i:s');
            $addedCount = 0;

            foreach ($validated as $v) {
                $stored = 'assetdoc_' . $assetId . '_' . bin2hex(random_bytes(12)) . '.' . $v['ext'];
                $dest = $dir . $stored;
                $ok = is_uploaded_file($v['tmp_name']) ? move_uploaded_file($v['tmp_name'], $dest) : @copy($v['tmp_name'], $dest);
                if (!$ok) {
                    throw new RuntimeException('Failed to save uploaded document.');
                }
                $savedDisk[] = $dest;
                $existing[] = [
                    'payment_slip_path' => 'uploads/requisition_docs/' . $stored,
                    'payment_slip_original_name' => $v['original_name'] . '.' . $v['ext'],
                    'payment_slip_mime' => $v['mime'],
                    'payment_slip_size' => $v['size'],
                    'payment_slip_ext' => $v['ext'],
                    'document_type' => $docType,
                    'vendor_name' => $vendor,
                    'invoice_no' => $invNo,
                    'invoice_date' => $invDate,
                    'uploaded_at' => $now,
                    'uploaded_by' => (string)($_SESSION['emp_id'] ?? '0'),
                    'attached_manually' => true,
                ];
                $addedCount++;
            }

            $custom['purchase_documents'] = $existing;
            $pdo->prepare('UPDATE assets SET custom_fields = ?, updated_at = NOW() WHERE id = ?')
                ->execute([json_encode($custom, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR), $assetId]);
            if ($ownTx) $pdo->commit();
            return ['added' => $addedCount, 'serial' => (string)$asset['purbani_serial_number']];
        } catch (Throwable $e) {
            if ($ownTx && $pdo->inTransaction()) $pdo->rollBack();
            foreach ($savedDisk as $p) @unlink($p);
            throw $e;
        }
    }
}

if (!function_exists('journey_delete_asset_document')) {
    /** Delete a manually attached document from an asset's purchase_documents list. */
    function journey_delete_asset_document(PDO $pdo, int $assetId, int $docIndex): array {
        if ($assetId <= 0 || $docIndex < 0) {
            throw new InvalidArgumentException('Invalid document reference.');
        }
        $ownTx = !$pdo->inTransaction();
        if ($ownTx) $pdo->beginTransaction();
        try {
            $q = $pdo->prepare('SELECT id, company_code, purbani_serial_number, custom_fields FROM assets WHERE id = ? AND delete_flag = 0 FOR UPDATE');
            $q->execute([$assetId]);
            $asset = $q->fetch(PDO::FETCH_ASSOC);
            if (!$asset || !check_company_access((string)$asset['company_code'])) {
                throw new RuntimeException('Asset not found or access denied.');
            }
            $custom = json_decode((string)($asset['custom_fields'] ?? '{}'), true);
            $list = is_array($custom['purchase_documents'] ?? null) ? array_values($custom['purchase_documents']) : [];
            if (!isset($list[$docIndex]) || empty($list[$docIndex]['attached_manually'])) {
                throw new RuntimeException('Only manually attached invoices can be removed here.');
            }
            $removed = $list[$docIndex];
            array_splice($list, $docIndex, 1);
            $custom['purchase_documents'] = array_values($list);
            $pdo->prepare('UPDATE assets SET custom_fields = ?, updated_at = NOW() WHERE id = ?')
                ->execute([json_encode($custom, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR), $assetId]);
            if ($ownTx) $pdo->commit();

            $rel = ltrim(str_replace('\\', '/', (string)($removed['payment_slip_path'] ?? '')), '/');
            if (preg_match('~^uploads/requisition_docs/assetdoc_' . $assetId . '_[^/]+$~D', $rel)) {
                @unlink(__DIR__ . '/' . $rel);
            }
            return ['removed_name' => (string)($removed['payment_slip_original_name'] ?? 'Document'), 'serial' => (string)$asset['purbani_serial_number']];
        } catch (Throwable $e) {
            if ($ownTx && $pdo->inTransaction()) $pdo->rollBack();
            throw $e;
        }
    }
}
