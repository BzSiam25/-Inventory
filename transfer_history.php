<?php
// Include the config.php file to get the database connection
include('config.php');

// Start the session to retrieve session data
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}
if (!isset($_SESSION['emp_id'])) {
  require_once __DIR__ . '/login_required.php';
  inventory_login_required();
}

$emp_id = $_SESSION['emp_id'];

// Helper function to fetch asset details dynamically from the centralized assets repository
function get_asset_details($pdo, $category_or_history, $serial_no = null, $purbani_serial_number = null, $from_company_code = null, $to_location = null) {
    if (is_array($category_or_history)) {
        $history = $category_or_history;
        $category = $history['category'] ?? '';
        $serial_no = $history['serial_no'] ?? null;
        $purbani_serial_number = $history['purbani_serial_number'] ?? null;
        $from_company_code = $history['from_company_code'] ?? null;
        $to_location = $history['to_location'] ?? null;
        $row_id = $history['id'] ?? 0;
        $movement=json_decode($history['internal_transfer_details']??'{}',true)?:[];
        $exact_asset_id=(int)($movement['asset_id']??0);
    } else {
        $category = (string)$category_or_history;
        $row_id = 0;
    }

    $category_norm = strtolower(trim(str_replace([' ', '-'], '_', $category)));
    
    // Map category aliases to standard category table/slug names
    $table_map = [
        'desktop' => 'desktop_pc',
        'cctv_camera' => 'cctv',
        'accessories' => 'accessories_and_others',
        'attendance' => 'attendance_device'
    ];
    if (isset($table_map[$category_norm])) {
        $category_norm = $table_map[$category_norm];
    }
    $category_slug = str_replace('_', '-', $category_norm);

    static $asset_cache = [];
    $cache_key = "{$row_id}_{$category_norm}_{$serial_no}_{$purbani_serial_number}_{$to_location}";
    if (isset($asset_cache[$cache_key])) {
        return $asset_cache[$cache_key];
    }

    try {
        // Resolve category_id if available
        static $cat_ids = [];
        if (!array_key_exists($category_norm, $cat_ids)) {
            $cat_stmt = $pdo->prepare("
                SELECT id FROM categories 
                WHERE LOWER(slug) = :slug 
                   OR REPLACE(LOWER(slug), '-', '_') = :norm
                   OR LOWER(name) = :name 
                   OR REPLACE(LOWER(name), ' ', '_') = :norm
                LIMIT 1
            ");
            $cat_stmt->execute([
                ':slug' => $category_slug,
                ':norm' => $category_norm,
                ':name' => str_replace('_', ' ', $category_norm)
            ]);
            $cat_ids[$category_norm] = $cat_stmt->fetchColumn() ?: null;
        }
        $cat_id = $cat_ids[$category_norm];

        // Query assets table directly for the transferred item
        $sql = "SELECT id, category_id, company_code, unique_code, serial_no, 
                       purbani_serial_number, prd_serial_number, item_name, 
                       brand_model, custom_fields, comments, location, transfer_flag
                FROM assets
                WHERE 1=1";
        $params = [];

        if ($cat_id !== null) {
            $sql .= " AND category_id = :cat_id";
            $params[':cat_id'] = $cat_id;
        }

        $conditions = [];
        if (!empty($purbani_serial_number)) {
            $conditions[] = "purbani_serial_number = :old_psn";
            $params[':old_psn'] = $purbani_serial_number;
        }
        if (!empty($to_location) && $serial_no !== null && $serial_no !== '') {
            $conditions[] = "(company_code = :to_loc AND serial_no = :sn)";
            $params[':to_loc'] = $to_location;
            $params[':sn'] = $serial_no;

            $conditions[] = "purbani_serial_number LIKE :target_psn_pattern";
            $params[':target_psn_pattern'] = "{$to_location}-%-{$serial_no}";
        }
        if (!empty($from_company_code) && $serial_no !== null && $serial_no !== '') {
            $conditions[] = "(company_code = :from_code AND serial_no = :sn_from)";
            $params[':from_code'] = $from_company_code;
            $params[':sn_from'] = $serial_no;
        }
        if (empty($conditions) && $serial_no !== null && $serial_no !== '') {
            $conditions[] = "serial_no = :sn_only";
            $params[':sn_only'] = $serial_no;
        }

        if (!empty($conditions)) {
            $sql .= " AND (" . implode(' OR ', $conditions) . ")";
        }

        if (!empty($to_location)) {
            $sql .= " ORDER BY (company_code = :ord_to_loc) DESC, (transfer_flag = 1) DESC, id DESC LIMIT 1";
            $params[':ord_to_loc'] = $to_location;
        } else {
            $sql .= " ORDER BY (transfer_flag = 1) DESC, id DESC LIMIT 1";
        }

        if(!empty($exact_asset_id)){
            $stmt=$pdo->prepare('SELECT * FROM assets WHERE id=?');$stmt->execute([$exact_asset_id]);
        }else{$stmt=$pdo->prepare($sql);$stmt->execute($params);}
        $asset=$stmt->fetch(PDO::FETCH_ASSOC);

        if ($asset) {
            $custom = [];
            if (!empty($asset['custom_fields'])) {
                $decoded = json_decode($asset['custom_fields'], true);
                if (is_array($decoded)) {
                    $custom = $decoded;
                }
            }

            // Extract user
            $user = 'N/A';
            if (!empty($custom['existing_user'])) {
                $user = $custom['existing_user'];
            } elseif (!empty($custom['existing_user_name'])) {
                $user = $custom['existing_user_name'];
            } elseif (!empty($custom['purchased_for_user'])) {
                $user = $custom['purchased_for_user'];
            } elseif (!empty($custom['user'])) {
                $user = $custom['user'];
            }

            if(!empty($movement['to']))$user=$movement['to']['name']??$user;
            // Extract product serial number
            $prd_sn = $asset['prd_serial_number'];
            if (empty($prd_sn) || strtolower($prd_sn) === 'null' || strtolower($prd_sn) === 'n/a') {
                if (!empty($movement['hardware_serial']) && strtolower((string)$movement['hardware_serial']) !== 'null') {
                    $prd_sn = $movement['hardware_serial'];
                } elseif (!empty($custom['prd_serial_number'])) {
                    $prd_sn = $custom['prd_serial_number'];
                } elseif (!empty($custom['serial_number'])) {
                    $prd_sn = $custom['serial_number'];
                } elseif (!empty($custom['machine_serial'])) {
                    $prd_sn = $custom['machine_serial'];
                } else {
                    $prd_sn = 'N/A';
                }
            }

            // Extract item name
            $fallback_item = ucwords(str_replace('_', ' ', $category));
            $item_name = !empty($asset['item_name']) ? $asset['item_name'] : (!empty($movement['item_name']) ? $movement['item_name'] : $fallback_item);

            // Extract brand_model
            $brand_model = !empty($asset['brand_model']) ? $asset['brand_model'] : (!empty($movement['brand_model']) ? $movement['brand_model'] : 'N/A');

            // New purbani serial
            $new_psn = $movement['new_asset_tag']??$asset['purbani_serial_number'];
            if (!empty($to_location) && empty($movement['new_asset_tag']) && $from_company_code !== $to_location && (empty($new_psn) || strpos($new_psn, $to_location) !== 0)) {
                $code_part = !empty($asset['unique_code']) ? $asset['unique_code'] . '-' : '';
                $sn_part = $serial_no ?? $asset['serial_no'];
                $new_psn = "{$to_location}-{$code_part}{$sn_part}";
            } elseif (!empty($from_company_code) && $from_company_code === $to_location && !empty($purbani_serial_number)) {
                $new_psn = $purbani_serial_number;
            }

            $res = [
                'asset_id' => (int)$asset['id'],
                'current_tag' => $asset['purbani_serial_number'] ?? $new_psn,
                'current_company' => $asset['company_code'] ?? $to_location,
                'present_condition' => $asset['present_condition'] ?? '',
                'custom_fields' => $custom,
                'item_name' => $item_name,
                'brand_model' => $brand_model,
                'prd_serial_number' => $prd_sn,
                'existing_user' => $user,
                'comments' => $asset['comments'] ?? '',
                'new_purbani_serial' => $new_psn,
                'unique_code' => $asset['unique_code'] ?? ''
            ];

            $asset_cache[$cache_key] = $res;
            return $res;
        }

        // Fallback to snapshot stored inside internal_transfer_details (e.g. cross-company scoped view)
        if (!empty($movement)) {
            $fallback_item = ucwords(str_replace(['_', '-'], ' ', $category));
            $prd_sn = (!empty($movement['hardware_serial']) && strtolower((string)$movement['hardware_serial']) !== 'null')
                ? (string)$movement['hardware_serial']
                : 'N/A';
            $new_psn = !empty($movement['new_asset_tag'])
                ? $movement['new_asset_tag']
                : (!empty($purbani_serial_number) && $from_company_code === $to_location
                    ? $purbani_serial_number
                    : ($to_location ? "{$to_location}-{$serial_no}" : (string)$purbani_serial_number));
            $res = [
                'asset_id' => $exact_asset_id,
                'current_tag' => $new_psn,
                'current_company' => $to_location ?: $from_company_code,
                'present_condition' => '',
                'custom_fields' => [],
                'item_name' => !empty($movement['item_name']) ? $movement['item_name'] : $fallback_item,
                'brand_model' => !empty($movement['brand_model']) ? $movement['brand_model'] : 'N/A',
                'prd_serial_number' => $prd_sn,
                'existing_user' => $movement['to']['name'] ?? 'N/A',
                'comments' => $movement['note'] ?? '',
                'new_purbani_serial' => $new_psn,
                'unique_code' => ''
            ];
            $asset_cache[$cache_key] = $res;
            return $res;
        }
    } catch (Exception $e) {
        // Safe fallback
    }

    return null;
}

// -----------------------------
// Calculate Summary Dashboard Cards Metrics
// -----------------------------
$is_super_admin = is_super_admin();
$user_company = get_user_company();

try {
    if (!$is_super_admin) {
        $t_stmt = $pdo->prepare("SELECT COUNT(*) FROM transfer_history WHERE from_company_code = ? OR to_location = ?");
        $t_stmt->execute([$user_company, $user_company]);
        $total_transfers = (int)$t_stmt->fetchColumn();

        $today_stmt = $pdo->prepare("SELECT COUNT(*) FROM transfer_history WHERE (from_company_code = ? OR to_location = ?) AND DATE(COALESCE(transfer_datetime, transfer_date)) = CURDATE()");
        $today_stmt->execute([$user_company, $user_company]);
        $today_transfers = (int)$today_stmt->fetchColumn();

        $month_stmt = $pdo->prepare("SELECT COUNT(*) FROM transfer_history WHERE (from_company_code = ? OR to_location = ?) AND MONTH(COALESCE(transfer_datetime, transfer_date)) = MONTH(CURDATE()) AND YEAR(COALESCE(transfer_datetime, transfer_date)) = YEAR(CURDATE())");
        $month_stmt->execute([$user_company, $user_company]);
        $month_transfers = (int)$month_stmt->fetchColumn();

        $active_companies_cnt = 1;
    } else {
        // Total Transfers
        $total_transfers = $pdo->query("SELECT COUNT(*) FROM transfer_history")->fetchColumn();
        
        // Today's Transfers
        $today_transfers = $pdo->query("SELECT COUNT(*) FROM transfer_history WHERE DATE(COALESCE(transfer_datetime, transfer_date)) = CURDATE()")->fetchColumn();
        
        // Transfers This Month
        $month_transfers = $pdo->query("SELECT COUNT(*) FROM transfer_history WHERE MONTH(COALESCE(transfer_datetime, transfer_date)) = MONTH(CURDATE()) AND YEAR(COALESCE(transfer_datetime, transfer_date)) = YEAR(CURDATE())")->fetchColumn();
        
        // Active Companies
        $active_companies_cnt = $pdo->query("SELECT COUNT(DISTINCT company) FROM (SELECT from_company_code AS company FROM transfer_history UNION SELECT to_location AS company FROM transfer_history) AS active_cos")->fetchColumn();
    }
} catch (Exception $e) {
    $total_transfers = $today_transfers = $month_transfers = $active_companies_cnt = 0;
}

// -----------------------------
// Parse Filter Parameters
// -----------------------------
$search_param = !empty($_GET['search']) ? trim($_GET['search']) : '';
$filter_company = $is_super_admin ? (!empty($_GET['company']) ? trim($_GET['company']) : '') : $user_company;
$filter_from = !empty($_GET['from_company']) ? trim($_GET['from_company']) : '';
$filter_to = !empty($_GET['to_company']) ? trim($_GET['to_company']) : '';
$filter_category = !empty($_GET['category']) ? trim($_GET['category']) : '';
$filter_date_range = !empty($_GET['date_range']) ? trim($_GET['date_range']) : '';
$filter_start_date = !empty($_GET['start_date']) ? trim($_GET['start_date']) : '';
$filter_end_date = !empty($_GET['end_date']) ? trim($_GET['end_date']) : '';
$filter_transferred_by = !empty($_GET['transferred_by']) ? trim($_GET['transferred_by']) : '';

// -----------------------------
// Custody & Previous-Holder Helpers
// -----------------------------
function th_is_stock_holder(?array $person): bool {
    if (!is_array($person)) return false;
    if (($person['kind'] ?? '') === 'stock') return true;
    $name = trim((string)($person['name'] ?? ''));
    return $name !== '' && preg_match('/^(?:IT Stock|(?:Old Stock In|Return Transfer Stock In)\b)/i', $name) === 1;
}

function th_is_real_holder(?array $person): bool {
    if (!is_array($person) || th_is_stock_holder($person)) return false;
    $name = trim((string)($person['name'] ?? ''));
    $id = trim((string)($person['emp_id'] ?? ''));
    if ($name === '' && $id === '') return false;
    $bad = ['n/a', 'null', 'none', 'unknown', 'previous holder not recorded', 'not assigned', 'not recorded', '-'];
    if ($id === '' && in_array(strtolower($name), $bad, true)) return false;
    return true;
}

function th_normalize_holder($person, string $fallback_company = ''): array {
    if (!is_array($person)) {
        $label = trim((string)$person);
        return [
            'kind' => 'employee',
            'name' => $label !== '' ? $label : 'Not recorded',
            'emp_id' => '',
            'designation' => '',
            'department' => '',
            'section' => '',
            'company' => $fallback_company
        ];
    }
    $kind = $person['kind'] ?? (th_is_stock_holder($person) ? 'stock' : 'employee');
    $name = trim((string)($person['name'] ?? ''));
    $emp_id = trim((string)($person['emp_id'] ?? ''));
    if (in_array(strtoupper($emp_id), ['N/A', 'NULL', 'NONE', 'DEPT'], true)) {
        $emp_id = '';
    }
    return [
        'kind' => $kind,
        'name' => $name !== '' ? $name : ($emp_id !== '' ? 'ID: ' . $emp_id : 'Not recorded'),
        'emp_id' => $emp_id,
        'designation' => trim((string)($person['designation'] ?? '')),
        'department' => trim((string)($person['department'] ?? '')),
        'section' => trim((string)($person['section'] ?? '')),
        'company' => trim((string)($person['company'] ?? '')) ?: $fallback_company,
        'via_stock' => trim((string)($person['via_stock'] ?? ''))
    ];
}

function th_same_holder(array $a, array $b): bool {
    if (($a['kind'] ?? '') === 'stock' || ($b['kind'] ?? '') === 'stock') {
        return ($a['kind'] ?? '') === ($b['kind'] ?? '')
            && strcasecmp(trim($a['name'] ?? ''), trim($b['name'] ?? '')) === 0
            && strcasecmp(trim($a['company'] ?? ''), trim($b['company'] ?? '')) === 0;
    }
    $same_co = empty($a['company']) || empty($b['company']) || strcasecmp($a['company'], $b['company']) === 0;
    if (!$same_co) return false;
    if (!empty($a['emp_id']) && !empty($b['emp_id'])) {
        return (string)$a['emp_id'] === (string)$b['emp_id'];
    }
    return strcasecmp(trim($a['name'] ?? ''), trim($b['name'] ?? '')) === 0;
}

function th_event_label(string $event, string $from_co, string $to_co): string {
    return match ($event) {
        'office_transfer' => "External Office Transfer ({$from_co} → {$to_co})",
        'it_clearance_return' => 'Returned via IT Clearance',
        'return_stock_return' => 'Returned to Old Stock In',
        'return_stock_release' => 'Repair Completed (Old Stock)',
        'return_stock_reassign' => 'Assigned from Old Stock In',
        'shared_transfer' => 'Department / Office Transfer',
        default => (strcasecmp($from_co, $to_co) !== 0
            ? "External Transfer ({$from_co} → {$to_co})"
            : 'Internal Employee Handover')
    };
}

function th_format_holder_csv(array $h): string {
    $parts = [$h['name'] ?? 'N/A'];
    if (!empty($h['emp_id'])) $parts[] = '(ID: ' . $h['emp_id'] . ')';
    if (!empty($h['company'])) $parts[] = '[' . $h['company'] . ']';
    if (!empty($h['via_stock'])) $parts[] = 'via ' . $h['via_stock'];
    return implode(' ', $parts);
}

// -----------------------------
// Load Chronological Transfer Ledger (for accurate Previous Holder & Full Custody History)
// -----------------------------
$scope_where = '';
$scope_bindings = [];
if (!$is_super_admin) {
    $scope_where = " WHERE (th.from_company_code = :user_scope_comp OR th.to_location = :user_scope_comp)";
    $scope_bindings[':user_scope_comp'] = $user_company;
}

$chron_query = "SELECT th.*, e.name AS emp_name
                FROM transfer_history th
                LEFT JOIN employee_info e ON th.emp_id = e.emp_id
                $scope_where
                ORDER BY COALESCE(th.transfer_datetime, th.transfer_date) ASC, th.id ASC";
$chron_stmt = $pdo->prepare($chron_query);
foreach ($scope_bindings as $k => $v) {
    $chron_stmt->bindValue($k, $v);
}
$chron_stmt->execute();
$chron_records = $chron_stmt->fetchAll(PDO::FETCH_ASSOC);

// Load legacy resigned-user history records for pre-ledger custody enrichment
$legacy_user_history = [];
try {
    $uh_stmt = $pdo->query("SELECT * FROM user_history ORDER BY clearance_date ASC, id ASC");
    $legacy_user_history = $uh_stmt ? $uh_stmt->fetchAll(PDO::FETCH_ASSOC) : [];
} catch (Throwable $e) {
    $legacy_user_history = [];
}

// Group chronological records per physical product
$product_groups = [];
$row_details_map = [];

foreach ($chron_records as $rec) {
    $details = get_asset_details($pdo, $rec);
    $row_details_map[(int)$rec['id']] = $details;
    $movement = json_decode($rec['internal_transfer_details'] ?? '{}', true) ?: [];
    $resolved_asset_id = (int)($movement['asset_id'] ?? ($details['asset_id'] ?? 0));
    $prd_sn = trim((string)($details['prd_serial_number'] ?? ''));
    $cat_key = strtolower(str_replace([' ', '-'], '_', trim((string)$rec['category'])));

    if ($resolved_asset_id > 0) {
        $pkey = 'asset_' . $resolved_asset_id;
    } elseif ($prd_sn !== '' && !in_array(strtolower($prd_sn), ['n/a', 'null', 'none', '-'], true)) {
        $pkey = 'hw_' . strtolower($prd_sn);
    } else {
        $pkey = 'tag_' . $cat_key . '_' . strtolower(trim((string)$rec['purbani_serial_number']));
    }
    $product_groups[$pkey][] = $rec;
}

$enriched_by_id = [];
$product_custody_map = [];

foreach ($product_groups as $pkey => $group_rows) {
    $last_real_holder = null;
    $timeline = [];
    $offices_seen = [];
    $tags_seen = [];
    $covered_clearance_ids = [];
    $latest_details = null;
    $purchase_origin = null;
    $original_tag = '';

    foreach ($group_rows as $gr) {
        $mv = json_decode($gr['internal_transfer_details'] ?? '{}', true) ?: [];
        if (!empty($mv['clearance']['history_id'])) {
            $covered_clearance_ids[(int)$mv['clearance']['history_id']] = true;
        }
        if ($original_tag === '' && !empty($gr['purbani_serial_number'])) {
            $original_tag = (string)$gr['purbani_serial_number'];
        }
        if (!empty($gr['purbani_serial_number'])) {
            $tags_seen[strtoupper(trim($gr['purbani_serial_number']))] = true;
        }
        if (!$purchase_origin && !empty($mv['purchase_origin']) && th_is_real_holder($mv['purchase_origin'])) {
            $purchase_origin = th_normalize_holder($mv['purchase_origin'], $gr['from_company_code'] ?? '');
        }
        $det = $row_details_map[(int)$gr['id']] ?? null;
        if ($det) {
            $latest_details = $det;
            if (!empty($det['new_purbani_serial'])) {
                $tags_seen[strtoupper(trim($det['new_purbani_serial']))] = true;
            }
            $cf = $det['custom_fields'] ?? [];
            if (!$purchase_origin && !empty($cf['office_transfer']['purchase_origin']) && th_is_real_holder($cf['office_transfer']['purchase_origin'])) {
                $purchase_origin = th_normalize_holder($cf['office_transfer']['purchase_origin'], $cf['purchased_for_user_company'] ?? '');
            }
            if (!$purchase_origin && !empty($cf['purchased_for_user'])) {
                $cand = [
                    'name' => $cf['purchased_for_user'],
                    'emp_id' => $cf['purchased_for_user_id'] ?? '',
                    'designation' => $cf['purchased_for_user_designation'] ?? '',
                    'department' => $cf['purchased_for_dept'] ?? '',
                    'section' => $cf['purchased_for_user_section'] ?? '',
                    'company' => $cf['purchased_for_user_company'] ?? ''
                ];
                if (th_is_real_holder($cand)) {
                    $purchase_origin = th_normalize_holder($cand);
                }
            }
        }
    }

    // Prepend any pre-ledger resigned user_history entries not already in transfer_history
    $hw_match = strtolower(trim((string)($latest_details['prd_serial_number'] ?? '')));
    foreach ($legacy_user_history as $uh) {
        $uh_id = (int)($uh['id'] ?? 0);
        if (isset($covered_clearance_ids[$uh_id])) continue;
        $uh_psn = strtoupper(trim((string)($uh['purbani_serial_number'] ?? '')));
        $uh_hw = strtolower(trim((string)($uh['original_prd_serial_number'] ?? '')));
        $matched_tag = ($uh_psn !== '' && isset($tags_seen[$uh_psn]));
        $matched_hw = ($hw_match !== '' && !in_array($hw_match, ['n/a', 'null', 'none', '-'], true) && $uh_hw === $hw_match);
        if (!$matched_tag && !$matched_hw) continue;

        $uh_holder = th_normalize_holder([
            'name' => $uh['emp_name'] ?? '',
            'emp_id' => $uh['emp_id'] ?? '',
            'designation' => $uh['designation'] ?? '',
            'department' => $uh['department'] ?? '',
            'company' => explode('-', $uh_psn)[0] ?? ''
        ]);
        if (th_is_real_holder($uh_holder)) {
            $clr_date = !empty($uh['clearance_date']) ? date('Y-m-d', strtotime($uh['clearance_date'])) : null;
            $timeline[] = [
                'holder' => $uh_holder,
                'asset_tag' => $uh['purbani_serial_number'] ?: $original_tag,
                'from_date' => null,
                'until_date' => $clr_date,
                'how_received' => 'Prior Employee Assignment',
                'exit_reason' => 'Resigned / IT Clearance',
                'recorded_by' => 'IT Clearance',
                'note' => !empty($uh['item_condition']) ? ('Condition: ' . $uh['item_condition']) : '',
                'current' => false
            ];
            $last_real_holder = $uh_holder;
            if (!empty($uh_holder['company'])) $offices_seen[$uh_holder['company']] = true;
        }
    }

    foreach ($group_rows as $history) {
        $details = $row_details_map[(int)$history['id']] ?? null;
        $from_co = trim((string)($history['from_company_code'] ?? ''));
        $to_co = trim((string)($history['to_location'] ?? ''));
        if ($from_co !== '') $offices_seen[$from_co] = true;
        if ($to_co !== '') $offices_seen[$to_co] = true;

        if ($details) {
            $history['item_name'] = !empty($details['item_name']) ? $details['item_name'] : 'Unknown ' . ucfirst($history['category']);
            $history['brand_model'] = !empty($details['brand_model']) ? $details['brand_model'] : 'N/A';
            $history['prd_serial_number'] = !empty($details['prd_serial_number']) ? $details['prd_serial_number'] : 'N/A';
            $history['existing_user'] = !empty($details['existing_user']) ? $details['existing_user'] : 'N/A';
            $history['comments'] = !empty($details['comments']) ? $details['comments'] : '';
            $history['new_purbani_serial'] = !empty($details['new_purbani_serial']) ? $details['new_purbani_serial'] : ($to_co . '-' . ($details['unique_code'] ? $details['unique_code'] . '-' : '') . $history['serial_no']);
        } else {
            $history['item_name'] = 'Unknown ' . ucfirst($history['category']);
            $history['brand_model'] = 'N/A';
            $history['prd_serial_number'] = 'N/A';
            $history['existing_user'] = 'N/A';
            $history['comments'] = '';
            $history['new_purbani_serial'] = ($from_co === $to_co && !empty($history['purbani_serial_number']))
                ? $history['purbani_serial_number']
                : ($to_co . '-' . $history['serial_no']);
        }

        $movement = json_decode($history['internal_transfer_details'] ?? '{}', true) ?: [];
        $shared_move = !empty($history['shared_transfer_details']) ? (json_decode($history['shared_transfer_details'], true) ?: []) : [];
        $cf = $details['custom_fields'] ?? [];

        $event_type = (string)($movement['event'] ?? (!empty($shared_move) ? 'shared_transfer' : (strcasecmp($from_co, $to_co) !== 0 ? 'office_transfer' : 'internal_transfer')));
        $event_label = th_event_label($event_type, $from_co, $to_co);
        $row_dt = !empty($history['transfer_datetime']) ? $history['transfer_datetime'] : (!empty($history['transfer_date']) ? $history['transfer_date'] : '');
        $handover_date = !empty($movement['handover_date']) ? $movement['handover_date'] : ($row_dt !== '' ? date('Y-m-d', strtotime($row_dt)) : null);
        $operator_label = ($history['emp_name'] ?: 'System') . (!empty($history['emp_id']) ? ' (ID: ' . $history['emp_id'] . ')' : '');

        $raw_from = $movement['from'] ?? null;
        $raw_to = $movement['to'] ?? null;

        // 1. Resolve Previous Holder (who last held the product before this transfer/assignment)
        if (th_is_real_holder($raw_from)) {
            $prev_holder = th_normalize_holder($raw_from, $from_co);
        } elseif (th_is_stock_holder($raw_from)) {
            $stock_label = trim((string)($raw_from['name'] ?? 'Old Stock In'));
            $prior_person = null;
            if (!empty($movement['previous_holder']) && th_is_real_holder($movement['previous_holder'])) {
                $prior_person = th_normalize_holder($movement['previous_holder'], $from_co);
            } elseif ($last_real_holder !== null) {
                $prior_person = $last_real_holder;
            } elseif (!empty($cf['return_stock']['previous_holder']) && th_is_real_holder($cf['return_stock']['previous_holder'])) {
                $prior_person = th_normalize_holder($cf['return_stock']['previous_holder'], $from_co);
            } elseif ($purchase_origin !== null) {
                $prior_person = $purchase_origin;
            }

            if ($prior_person !== null) {
                $prev_holder = $prior_person;
                $prev_holder['via_stock'] = preg_replace('/\s*—.*$/u', '', $stock_label) ?: 'Old Stock In';
            } else {
                $prev_holder = th_normalize_holder($raw_from, $from_co);
            }
        } elseif (!empty($shared_move['from']) && is_array($shared_move['from'])) {
            $prev_holder = th_normalize_holder([
                'kind' => 'department',
                'name' => implode(' / ', array_filter($shared_move['from'])),
                'company' => $from_co
            ], $from_co);
        } elseif ($last_real_holder !== null) {
            $prev_holder = $last_real_holder;
        } elseif (!empty($cf['office_transfer']['previous_holder']) && th_is_real_holder($cf['office_transfer']['previous_holder'])) {
            $prev_holder = th_normalize_holder($cf['office_transfer']['previous_holder'], $from_co);
        } elseif (!empty($cf['old_user']) && th_is_real_holder(['name' => $cf['old_user']])) {
            $prev_holder = th_normalize_holder(['name' => $cf['old_user']], $from_co);
        } else {
            $prev_holder = th_normalize_holder(['name' => 'Not recorded', 'kind' => 'unknown'], $from_co);
        }

        // 2. Resolve Assigned To / New Holder
        if (is_array($raw_to) && (!empty($raw_to['name']) || !empty($raw_to['emp_id']))) {
            $assigned_holder = th_normalize_holder($raw_to, $to_co);
        } elseif (!empty($shared_move['to']) && is_array($shared_move['to'])) {
            $assigned_holder = th_normalize_holder([
                'kind' => 'department',
                'name' => implode(' / ', array_filter($shared_move['to'])),
                'company' => $to_co
            ], $to_co);
        } else {
            $assigned_holder = th_normalize_holder(['name' => $history['existing_user']], $to_co);
        }

        // Clean Remarks text
        $note_text = trim((string)($movement['note'] ?? ''));
        if (!empty($shared_move) && isset($shared_move['from'], $shared_move['to'])) {
            $history['comments'] = 'Shared transfer: ' . implode(' / ', array_filter($shared_move['from'])) . ' → ' . implode(' / ', array_filter($shared_move['to']));
        } elseif ($note_text !== '') {
            $history['comments'] = $note_text;
        } elseif (!empty($movement)) {
            $history['comments'] = $event_label;
        }

        // 3. Append to Product Chronological Custody Timeline
        $old_tag_ev = !empty($movement['old_asset_tag']) ? $movement['old_asset_tag'] : ($history['purbani_serial_number'] ?: $original_tag);
        $new_tag_ev = !empty($movement['new_asset_tag']) ? $movement['new_asset_tag'] : $history['new_purbani_serial'];

        if (is_array($raw_from) && (th_is_real_holder($raw_from) || th_is_stock_holder($raw_from))) {
            $norm_from = th_normalize_holder($raw_from, $from_co);
            $t_last = count($timeline) - 1;
            if ($t_last < 0) {
                $timeline[] = [
                    'holder' => $norm_from,
                    'asset_tag' => $old_tag_ev,
                    'from_date' => null,
                    'until_date' => $handover_date,
                    'how_received' => th_is_stock_holder($norm_from) ? 'In IT Stock' : 'Initial / Prior Custody',
                    'exit_reason' => $event_label,
                    'recorded_by' => $operator_label,
                    'note' => '',
                    'current' => false
                ];
            } elseif (th_same_holder($timeline[$t_last]['holder'], $norm_from)) {
                $timeline[$t_last]['until_date'] = $handover_date;
                $timeline[$t_last]['exit_reason'] = $event_label;
            } elseif (!th_is_stock_holder($norm_from)) {
                $timeline[] = [
                    'holder' => $norm_from,
                    'asset_tag' => $old_tag_ev,
                    'from_date' => null,
                    'until_date' => $handover_date,
                    'how_received' => 'Prior Custody',
                    'exit_reason' => $event_label,
                    'recorded_by' => $operator_label,
                    'note' => '',
                    'current' => false
                ];
            }
        }

        $t_last = count($timeline) - 1;
        if ($t_last >= 0 && th_same_holder($timeline[$t_last]['holder'], $assigned_holder)) {
            $timeline[$t_last]['asset_tag'] = $new_tag_ev ?: $timeline[$t_last]['asset_tag'];
            if ($note_text !== '') $timeline[$t_last]['note'] = $note_text;
        } else {
            $timeline[] = [
                'holder' => $assigned_holder,
                'asset_tag' => $new_tag_ev,
                'from_date' => $handover_date,
                'until_date' => null,
                'how_received' => $event_label,
                'exit_reason' => '',
                'recorded_at' => $row_dt,
                'recorded_by' => $operator_label,
                'note' => $note_text,
                'current' => false
            ];
        }

        if (th_is_real_holder($raw_from)) {
            $last_real_holder = th_normalize_holder($raw_from, $from_co);
        }
        if (th_is_real_holder($assigned_holder)) {
            $last_real_holder = $assigned_holder;
        }

        // Parse Brand and Model
        $parts = explode(' ', trim($history['brand_model']), 2);
        $history['brand'] = $parts[0];
        $history['model'] = isset($parts[1]) ? $parts[1] : 'N/A';
        $history['previous_holder'] = $prev_holder;
        $history['assigned_holder'] = $assigned_holder;
        $history['transfer_scope'] = strcasecmp($from_co, $to_co) !== 0 ? 'External' : 'Internal';
        $history['event_label'] = $event_label;
        $history['product_key'] = $pkey;

        $enriched_by_id[(int)$history['id']] = $history;
    }

    // Mark current custodian and assign sequential custodian numbers (#1, #2, ...)
    if (!empty($timeline)) {
        $timeline[count($timeline) - 1]['current'] = true;
    }
    $custodian_seq = 0;
    foreach ($timeline as &$step) {
        if (($step['holder']['kind'] ?? '') !== 'stock') {
            $custodian_seq++;
            $step['custodian_no'] = $custodian_seq;
        } else {
            $step['custodian_no'] = null;
        }
    }
    unset($step);

    $sample_row = end($group_rows);
    $sample_enriched = $enriched_by_id[(int)$sample_row['id']];
    $current_holder_entry = !empty($timeline) ? $timeline[count($timeline) - 1]['holder'] : $sample_enriched['assigned_holder'];

    $product_custody_map[$pkey] = [
        'product_key' => $pkey,
        'item_name' => $sample_enriched['item_name'],
        'brand_model' => $sample_enriched['brand_model'],
        'category' => ucwords(str_replace(['_', '-'], ' ', $sample_enriched['category'])),
        'current_tag' => $latest_details['current_tag'] ?? $sample_enriched['new_purbani_serial'],
        'original_tag' => $original_tag ?: $sample_enriched['purbani_serial_number'],
        'prd_serial_number' => $sample_enriched['prd_serial_number'],
        'current_company' => $latest_details['current_company'] ?? $sample_enriched['to_location'],
        'current_holder' => $current_holder_entry,
        'purchase_origin' => $purchase_origin,
        'holder_count' => max(1, $custodian_seq),
        'transfer_count' => count($group_rows),
        'offices' => array_keys($offices_seen),
        'timeline' => $timeline
    ];
}

// Attach holder_count to each row and order globally newest-first (DESC)
$transfer_history = array_values($enriched_by_id);
usort($transfer_history, function (array $a, array $b): int {
    $da = !empty($a['transfer_datetime']) ? $a['transfer_datetime'] : ($a['transfer_date'] ?? '');
    $db = !empty($b['transfer_datetime']) ? $b['transfer_datetime'] : ($b['transfer_date'] ?? '');
    $cmp = strcmp((string)$db, (string)$da);
    return $cmp !== 0 ? $cmp : ((int)($b['id'] ?? 0) <=> (int)($a['id'] ?? 0));
});
foreach ($transfer_history as &$th_row) {
    $pk = $th_row['product_key'];
    $th_row['holder_count'] = $product_custody_map[$pk]['holder_count'] ?? 1;
}
unset($th_row);

// Optional JSON endpoint for product full custody history
if (($_GET['action'] ?? '') === 'custody_history') {
    header('Content-Type: application/json; charset=utf-8');
    $req_key = trim((string)($_GET['key'] ?? ''));
    if ($req_key !== '' && isset($product_custody_map[$req_key])) {
        echo json_encode(['success' => true, 'data' => $product_custody_map[$req_key]], JSON_UNESCAPED_UNICODE);
    } else {
        http_response_code(404);
        echo json_encode(['success' => false, 'message' => 'Product custody history not found.']);
    }
    exit;
}

// -----------------------------
// Apply Active Query & Search Filters (preserving full prior custody context)
// -----------------------------
$tz_dhaka = new DateTimeZone('Asia/Dhaka');
$today_ymd = (new DateTimeImmutable('now', $tz_dhaka))->format('Y-m-d');
$yesterday_ymd = (new DateTimeImmutable('-1 day', $tz_dhaka))->format('Y-m-d');
$last7_ts = (new DateTimeImmutable('-7 days', $tz_dhaka))->setTime(0, 0, 0)->getTimestamp();
$last30_ts = (new DateTimeImmutable('-30 days', $tz_dhaka))->setTime(0, 0, 0)->getTimestamp();
$norm_filter_cat = strtolower(str_replace('-', '_', $filter_category));
$search_term = strtolower($search_param);

$filtered_results = [];
foreach ($transfer_history as $row) {
    if ($is_super_admin && $filter_company !== '') {
        if ($row['from_company_code'] !== $filter_company && $row['to_location'] !== $filter_company) continue;
    }
    if ($filter_from !== '' && $row['from_company_code'] !== $filter_from) continue;
    if ($filter_to !== '' && $row['to_location'] !== $filter_to) continue;
    if ($norm_filter_cat !== '' && strtolower(str_replace('-', '_', (string)$row['category'])) !== $norm_filter_cat) continue;

    if ($filter_date_range !== '') {
        $raw_dt = !empty($row['transfer_datetime']) ? $row['transfer_datetime'] : ($row['transfer_date'] ?? '');
        $row_ts = $raw_dt !== '' ? strtotime($raw_dt) : false;
        $row_ymd = $row_ts !== false ? date('Y-m-d', $row_ts) : '';
        if ($filter_date_range === 'today' && $row_ymd !== $today_ymd) continue;
        if ($filter_date_range === 'yesterday' && $row_ymd !== $yesterday_ymd) continue;
        if ($filter_date_range === 'last_7' && ($row_ts === false || $row_ts < $last7_ts)) continue;
        if ($filter_date_range === 'last_30' && ($row_ts === false || $row_ts < $last30_ts)) continue;
        if ($filter_date_range === 'custom' && $filter_start_date !== '' && $filter_end_date !== '') {
            if ($row_ymd < $filter_start_date || $row_ymd > $filter_end_date) continue;
        }
    }

    if ($filter_transferred_by !== '') {
        $by_match = stripos((string)($row['emp_name'] ?? ''), $filter_transferred_by) !== false
            || (string)($row['emp_id'] ?? '') === $filter_transferred_by;
        if (!$by_match) continue;
    }

    if ($search_term !== '') {
        $prev_blob = strtolower(($row['previous_holder']['name'] ?? '') . ' ' . ($row['previous_holder']['emp_id'] ?? '') . ' ' . ($row['previous_holder']['department'] ?? ''));
        $next_blob = strtolower(($row['assigned_holder']['name'] ?? '') . ' ' . ($row['assigned_holder']['emp_id'] ?? '') . ' ' . ($row['assigned_holder']['department'] ?? ''));
        if (
            strpos(strtolower((string)$row['purbani_serial_number']), $search_term) === false &&
            strpos(strtolower((string)$row['new_purbani_serial']), $search_term) === false &&
            strpos(strtolower((string)$row['prd_serial_number']), $search_term) === false &&
            strpos(strtolower((string)$row['brand']), $search_term) === false &&
            strpos(strtolower((string)$row['model']), $search_term) === false &&
            strpos(strtolower((string)$row['existing_user']), $search_term) === false &&
            strpos($prev_blob, $search_term) === false &&
            strpos($next_blob, $search_term) === false &&
            strpos(strtolower((string)$row['item_name']), $search_term) === false &&
            strpos(strtolower((string)$row['comments']), $search_term) === false &&
            strpos(strtolower((string)$row['from_company_code']), $search_term) === false &&
            strpos(strtolower((string)$row['to_location']), $search_term) === false &&
            strpos(strtolower((string)($row['emp_name'] ?? '')), $search_term) === false &&
            strpos(strtolower((string)($row['emp_id'] ?? '')), $search_term) === false
        ) {
            continue;
        }
    }

    $filtered_results[] = $row;
}
$transfer_history = $filtered_results;

// -----------------------------
// Pagination handling (after filter)
// -----------------------------
$records_per_page = 15;
$current_page = isset($_GET['page']) && is_numeric($_GET['page']) ? max(1, (int)$_GET['page']) : 1;
$total_records = count($transfer_history);
$total_pages = max(1, (int)ceil($total_records / $records_per_page));
$current_page = min($current_page, $total_pages);
$offset = ($current_page - 1) * $records_per_page;
$paginated_history = array_slice($transfer_history, $offset, $records_per_page);

$page_custody_payload = [];
foreach ($paginated_history as $prow) {
    $pk = $prow['product_key'];
    if (isset($product_custody_map[$pk])) {
        $page_custody_payload[$pk] = $product_custody_map[$pk];
    }
}

// -----------------------------
// AJAX CSV Export Handler
// -----------------------------
if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST' && isset($_SERVER['HTTP_X_REQUESTED_WITH'])) {
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment;filename="transfer_history.csv"');
    
    $out = fopen('php://output', 'w');
    fwrite($out, "\xEF\xBB\xBF");
    fputcsv($out, [
        'Date', 'Time', 'Transfer Type', 'Category', 'Purbani Serial', 'Product Serial', 
        'Item Name', 'Brand', 'Model', 'From Company', 'To Company', 
        'Previous Holder', 'Assigned To', 'Total Holders', 'Transfer By', 'Remarks'
    ]);
    
    foreach ($transfer_history as $row) {
        $row_dt = !empty($row['transfer_datetime']) ? $row['transfer_datetime'] : (!empty($row['transfer_date']) ? $row['transfer_date'] : 'now');
        $tag_csv = ($row['new_purbani_serial'] !== $row['purbani_serial_number'])
            ? ($row['new_purbani_serial'] . ' (Old: ' . $row['purbani_serial_number'] . ')')
            : $row['new_purbani_serial'];
        fputcsv($out, [
            date('Y-M-d', strtotime($row_dt)),
            date('h:i A', strtotime($row_dt)),
            $row['transfer_scope'],
            ucfirst($row['category']),
            $tag_csv,
            $row['prd_serial_number'],
            $row['item_name'],
            $row['brand'],
            $row['model'],
            $row['from_company_code'],
            $row['to_location'],
            th_format_holder_csv($row['previous_holder']),
            th_format_holder_csv($row['assigned_holder']),
            $row['holder_count'],
            ($row['emp_name'] ?: 'System') . ' (ID: ' . $row['emp_id'] . ')',
            $row['comments']
        ]);
    }
    fclose($out);
    exit;
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>Transfer History — IT Asset Management</title>
  <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0-alpha1/dist/css/bootstrap.min.css" rel="stylesheet">
  <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.7.2/css/all.min.css" />
  <link rel="stylesheet" href="css/transfer.css">
  <link rel="stylesheet" href="css/transfer_workspace.css?v=20261028-3">
  <style>
    .holder-cell { min-width: 155px; line-height: 1.35; }
    .holder-name { font-weight: 600; color: #0f172a; font-size: 0.78rem; display: block; }
    .holder-meta { font-size: 0.68rem; color: #64748b; display: block; margin-top: 2px; }
    .holder-via-badge {
      display: inline-block; margin-top: 3px; font-size: 0.63rem; font-weight: 600;
      padding: 1px 6px; border-radius: 999px; background: #fef3c7; color: #92400e; border: 1px solid #fde68a;
    }
    .holder-stock-badge {
      display: inline-flex; align-items: center; gap: 4px; font-size: 0.72rem; font-weight: 600;
      padding: 2px 8px; border-radius: 6px; background: #f1f5f9; color: #475569; border: 1px solid #cbd5e1;
    }
    .scope-pill {
      display: inline-block; margin-top: 3px; font-size: 0.62rem; font-weight: 600;
      padding: 1px 6px; border-radius: 999px; letter-spacing: 0.2px;
    }
    .scope-pill.is-external { background: #dbeafe; color: #1d4ed8; border: 1px solid #bfdbfe; }
    .scope-pill.is-internal { background: #e0f2fe; color: #0369a1; border: 1px solid #bae6fd; }
    .btn-custody-history {
      display: inline-flex; align-items: center; gap: 5px; white-space: nowrap;
      padding: 4px 10px; border-radius: 6px; font-size: 0.73rem; font-weight: 600;
      color: #1d4ed8; background: #eff6ff; border: 1px solid #bfdbfe; transition: all .15s ease;
    }
    .btn-custody-history:hover { background: #2563eb; color: #fff; border-color: #2563eb; }
    .btn-custody-history:hover .custody-count-pill { background: rgba(255,255,255,0.22); color: #fff; }
    .custody-count-pill {
      display: inline-flex; align-items: center; justify-content: center;
      min-width: 18px; height: 17px; padding: 0 5px; border-radius: 999px;
      background: #dbeafe; color: #1e40af; font-size: 0.66rem; font-weight: 700;
    }
    .custody-asset-banner {
      background: linear-gradient(135deg, #f8fafc 0%, #eff6ff 100%);
      border: 1px solid #dbeafe; border-radius: 10px; padding: 12px 15px; margin-bottom: 14px;
    }
    .custody-timeline-list { display: flex; flex-direction: column; gap: 10px; }
    .custody-step-card {
      position: relative; border: 1px solid #e2e8f0; border-radius: 9px;
      padding: 11px 14px; background: #fff; transition: border-color .15s;
    }
    .custody-step-card.is-current { border-color: #86efac; background: #f0fdf4; }
    .custody-step-card.is-stock { border-style: dashed; background: #f8fafc; padding: 8px 14px; }
    .custody-step-num {
      width: 24px; height: 24px; border-radius: 50%; display: inline-flex; align-items: center; justify-content: center;
      font-size: 0.72rem; font-weight: 700; background: #dbeafe; color: #1e40af; flex-shrink: 0;
    }
    .custody-step-card.is-current .custody-step-num { background: #16a34a; color: #fff; }
    @media print { .no-print { display: none !important; } }
  </style>
</head>
<body class="transfer-workspace transfer-workspace-history">
<div class="container-fluid p-0">
  <div class="row g-0">
    <!-- Sidebar Menu -->
    <?php include 'sidebar.php'; ?>

    <!-- Main Content Area -->
    <div class="col-md-9 col-lg-10 main-content">
      
      <!-- Compact Page Header -->
      <div class="dashboard-header">
        <div class="header-title-group">
          <div class="header-icon-badge">
            <i class="fas fa-history"></i>
          </div>
          <div>
            <span class="transfer-eyebrow">ASSET MOVEMENT / AUDIT TRAIL</span>
            <h1 class="dashboard-title">Transfer History</h1>
            <p class="dashboard-subtitle">Track and audit asset location transfers across all companies</p>
          </div>
        </div>
        <div class="d-flex align-items-center gap-2">
          <span class="badge bg-primary bg-opacity-10 text-primary border border-primary-subtle px-2.5 py-1.5 rounded-pill shadow-xs" style="font-size: 0.78rem;">
            <i class="fas fa-database me-1"></i><?= number_format($total_records) ?> Logs
          </span>
          <span class="badge bg-success bg-opacity-10 text-success border border-success-subtle px-2.5 py-1.5 rounded-pill shadow-xs" style="font-size: 0.78rem;">
            <i class="fas fa-check-circle me-1"></i>Live Sync
          </span>
        </div>
      </div>

      <!-- Compact 4 KPI Cards -->
      <div class="row g-2 mb-2">
        <div class="col-6 col-md-3">
          <div class="card border-0 shadow-sm rounded-3 p-2 bg-white" style="border-left: 3px solid #3B82F6 !important;">
            <div class="d-flex align-items-center">
              <div class="rounded-2 p-2 me-2" style="background: rgba(59,130,246,0.1); color: #3B82F6;">
                <i class="fas fa-exchange-alt fa-sm"></i>
              </div>
              <div>
                <div class="text-muted text-uppercase" style="font-size: 0.68rem; font-weight: 600; letter-spacing: 0.5px;">Total Transfers</div>
                <div class="fw-bold text-dark" style="font-size: 1.1rem; line-height: 1.1;"><?= number_format($total_transfers) ?></div>
              </div>
            </div>
          </div>
        </div>
        <div class="col-6 col-md-3">
          <div class="card border-0 shadow-sm rounded-3 p-2 bg-white" style="border-left: 3px solid #10B981 !important;">
            <div class="d-flex align-items-center">
              <div class="rounded-2 p-2 me-2" style="background: rgba(16,185,129,0.1); color: #10B981;">
                <i class="fas fa-calendar-day fa-sm"></i>
              </div>
              <div>
                <div class="text-muted text-uppercase" style="font-size: 0.68rem; font-weight: 600; letter-spacing: 0.5px;">Today's Transfers</div>
                <div class="fw-bold text-dark" style="font-size: 1.1rem; line-height: 1.1;"><?= number_format($today_transfers) ?></div>
              </div>
            </div>
          </div>
        </div>
        <div class="col-6 col-md-3">
          <div class="card border-0 shadow-sm rounded-3 p-2 bg-white" style="border-left: 3px solid #8B5CF6 !important;">
            <div class="d-flex align-items-center">
              <div class="rounded-2 p-2 me-2" style="background: rgba(139,92,246,0.1); color: #8B5CF6;">
                <i class="fas fa-calendar-alt fa-sm"></i>
              </div>
              <div>
                <div class="text-muted text-uppercase" style="font-size: 0.68rem; font-weight: 600; letter-spacing: 0.5px;">This Month</div>
                <div class="fw-bold text-dark" style="font-size: 1.1rem; line-height: 1.1;"><?= number_format($month_transfers) ?></div>
              </div>
            </div>
          </div>
        </div>
        <div class="col-6 col-md-3">
          <div class="card border-0 shadow-sm rounded-3 p-2 bg-white" style="border-left: 3px solid #F59E0B !important;">
            <div class="d-flex align-items-center">
              <div class="rounded-2 p-2 me-2" style="background: rgba(245,158,11,0.1); color: #F59E0B;">
                <i class="fas fa-building fa-sm"></i>
              </div>
              <div>
                <div class="text-muted text-uppercase" style="font-size: 0.68rem; font-weight: 600; letter-spacing: 0.5px;">Active Companies</div>
                <div class="fw-bold text-dark" style="font-size: 1.1rem; line-height: 1.1;"><?= number_format($active_companies_cnt) ?></div>
              </div>
            </div>
          </div>
        </div>
      </div>

      <!-- Compact Advanced Search & Filter Panel -->
      <div class="filter-card">
        <form method="GET" action="" id="searchForm">
          <div class="d-flex flex-wrap gap-2 align-items-center">
            <div class="search-box-compact flex-grow-1" style="min-width: 180px;">
              <i class="fas fa-search"></i>
              <input type="text" name="search" class="form-control form-control-sm" placeholder="Search serial, user, operator..." value="<?= htmlspecialchars($search_param) ?>">
            </div>

            <?php if ($is_super_admin): ?>
            <select name="company" id="company" class="form-select form-select-sm filter-select-compact" style="width: auto; min-width: 130px;" onchange="this.form.submit()">
              <option value="">All Companies</option>
              <?php
              $factory_names = get_factory_names();
              foreach ($factory_names as $code => $name) {
                $selected = ($filter_company === $code) ? 'selected' : '';
                echo "<option value='{$code}' {$selected}>{$name} ({$code})</option>";
              }
              ?>
            </select>
            <?php else: ?>
            <span class="badge bg-light text-dark border p-2" style="font-size: 0.78rem;">
              <i class="fas fa-building text-primary me-1"></i> <?= htmlspecialchars($user_company) ?>
            </span>
            <?php endif; ?>

            <select name="from_company" id="from_company" class="form-select form-select-sm filter-select-compact" style="width: auto; min-width: 110px;" onchange="this.form.submit()">
              <option value="">From: Any</option>
              <?php
              foreach ($factory_names as $code => $name) {
                $selected = ($filter_from === $code) ? 'selected' : '';
                echo "<option value='{$code}' {$selected}>From {$code}</option>";
              }
              ?>
            </select>

            <select name="to_company" id="to_company" class="form-select form-select-sm filter-select-compact" style="width: auto; min-width: 110px;" onchange="this.form.submit()">
              <option value="">To: Any</option>
              <?php
              foreach ($factory_names as $code => $name) {
                $selected = ($filter_to === $code) ? 'selected' : '';
                echo "<option value='{$code}' {$selected}>To {$code}</option>";
              }
              ?>
            </select>

            <select name="category" id="category" class="form-select form-select-sm filter-select-compact" style="width: auto; min-width: 130px;" onchange="this.form.submit()">
              <option value="">All Categories</option>
              <?php
              try {
                  $cat_hist_stmt = $pdo->query("SELECT name, slug FROM categories WHERE status = 'active' OR status IS NULL ORDER BY name ASC");
                  $hist_cats = $cat_hist_stmt->fetchAll(PDO::FETCH_ASSOC);
                  foreach ($hist_cats as $hcat) {
                      $hslug = str_replace('-', '_', $hcat['slug']);
                      $sel = ($filter_category === $hslug || $filter_category === $hcat['slug']) ? 'selected' : '';
                      echo "<option value='" . htmlspecialchars($hslug) . "' $sel>" . htmlspecialchars($hcat['name']) . "</option>";
                  }
              } catch (Exception $e) {
                  // Fallback
              }
              ?>
            </select>

            <select name="date_range" id="date_range" class="form-select form-select-sm filter-select-compact" style="width: auto; min-width: 110px;" onchange="toggleCustomDates(this.value); this.form.submit();">
              <option value="">Any Date</option>
              <option value="today" <?= $filter_date_range === 'today' ? 'selected' : '' ?>>Today</option>
              <option value="yesterday" <?= $filter_date_range === 'yesterday' ? 'selected' : '' ?>>Yesterday</option>
              <option value="last_7" <?= $filter_date_range === 'last_7' ? 'selected' : '' ?>>Last 7 Days</option>
              <option value="last_30" <?= $filter_date_range === 'last_30' ? 'selected' : '' ?>>Last 30 Days</option>
              <option value="custom" <?= $filter_date_range === 'custom' ? 'selected' : '' ?>>Custom...</option>
            </select>

            <button type="submit" class="btn btn-primary btn-filter-action"><i class="fas fa-search"></i> Filter</button>
            <a href="transfer_history.php" class="btn btn-light border btn-filter-action text-secondary"><i class="fas fa-sync-alt"></i> Reset</a>
          </div>

          <div class="gap-2 mt-2" id="customDateRow" style="display: <?= $filter_date_range === 'custom' ? 'flex' : 'none' ?> !important;">
            <div id="customStartDateItem">
              <input type="date" name="start_date" id="start_date" class="form-control form-control-sm" value="<?= htmlspecialchars($filter_start_date) ?>" onchange="this.form.submit()">
            </div>
            <div id="customEndDateItem">
              <input type="date" name="end_date" id="end_date" class="form-control form-control-sm" value="<?= htmlspecialchars($filter_end_date) ?>" onchange="this.form.submit()">
            </div>
          </div>
        </form>
      </div>

      <!-- Compact Table Section -->
      <div class="table-card-compact mb-4">
        <div class="table-card-header">
          <h5><i class="fas fa-list-check text-primary"></i> Transferred Asset Records</h5>
          <div class="d-flex align-items-center gap-2">
            <button type="button" class="btn btn-sm btn-outline-success py-1 px-2.5 rounded-2" style="font-size: 0.78rem;" onclick="downloadCSV()"><i class="fas fa-file-csv me-1"></i> Export CSV</button>
            <button type="button" class="btn btn-sm btn-outline-secondary py-1 px-2.5 rounded-2" style="font-size: 0.78rem;" onclick="window.print()"><i class="fas fa-print me-1"></i> Print</button>
          </div>
        </div>

        <div class="table-container-compact">
          <table class="table table-hover asset-table-compact align-middle" id="historyTable" style="min-width: 1580px;">
            <thead>
              <tr>
                <th onclick="sortTable(0)" style="cursor:pointer;">Date <i class="fas fa-sort text-muted ms-1"></i></th>
                <th onclick="sortTable(1)" style="cursor:pointer;">Time <i class="fas fa-sort text-muted ms-1"></i></th>
                <th onclick="sortTable(2)" style="cursor:pointer;">Category <i class="fas fa-sort text-muted ms-1"></i></th>
                <th onclick="sortTable(3)" style="cursor:pointer;">Purbani Serial <i class="fas fa-sort text-muted ms-1"></i></th>
                <th onclick="sortTable(4)" style="cursor:pointer;">Product Serial <i class="fas fa-sort text-muted ms-1"></i></th>
                <th onclick="sortTable(5)" style="cursor:pointer;">Item Name <i class="fas fa-sort text-muted ms-1"></i></th>
                <th onclick="sortTable(6)" style="cursor:pointer;">Brand / Model <i class="fas fa-sort text-muted ms-1"></i></th>
                <th onclick="sortTable(7)" style="cursor:pointer;">From ➔ To <i class="fas fa-sort text-muted ms-1"></i></th>
                <th onclick="sortTable(8)" style="cursor:pointer;">Previous Holder <i class="fas fa-sort text-muted ms-1"></i></th>
                <th onclick="sortTable(9)" style="cursor:pointer;">Assigned To <i class="fas fa-sort text-muted ms-1"></i></th>
                <th onclick="sortTable(10)" style="cursor:pointer;">Transfer By <i class="fas fa-sort text-muted ms-1"></i></th>
                <th>Remarks</th>
                <th class="text-center no-print">User History</th>
              </tr>
            </thead>
            <tbody>
              <?php if (!empty($paginated_history)): ?>
                <?php foreach ($paginated_history as $row): 
                  $row_dt = !empty($row['transfer_datetime']) ? $row['transfer_datetime'] : (!empty($row['transfer_date']) ? $row['transfer_date'] : 'now');
                  $prev_h = $row['previous_holder'] ?? ['name' => 'Not recorded', 'emp_id' => '', 'kind' => 'unknown'];
                  $next_h = $row['assigned_holder'] ?? ['name' => $row['existing_user'] ?? 'N/A', 'emp_id' => '', 'kind' => 'employee'];
                  $prev_meta_parts = array_filter([
                      !empty($prev_h['emp_id']) ? 'ID: ' . $prev_h['emp_id'] : '',
                      !empty($prev_h['department']) ? $prev_h['department'] : (!empty($prev_h['designation']) ? $prev_h['designation'] : ''),
                      !empty($prev_h['company']) ? $prev_h['company'] : ''
                  ]);
                  $next_meta_parts = array_filter([
                      !empty($next_h['emp_id']) ? 'ID: ' . $next_h['emp_id'] : '',
                      !empty($next_h['department']) ? $next_h['department'] : (!empty($next_h['designation']) ? $next_h['designation'] : ''),
                      !empty($next_h['company']) ? $next_h['company'] : ''
                  ]);
                ?>
                  <tr>
                    <td><span class="text-dark fw-semibold"><?= date('d M, Y', strtotime($row_dt)) ?></span></td>
                    <td><span class="text-muted small"><?= date('h:i A', strtotime($row_dt)) ?></span></td>
                    <td><span class="badge bg-primary bg-opacity-10 text-primary border border-primary-subtle text-capitalize"><?= htmlspecialchars(str_replace('_', ' ', $row['category'])) ?></span></td>
                    <td>
                      <span class="code-badge-primary"><?= htmlspecialchars($row['new_purbani_serial']) ?></span>
                      <?php if ($row['new_purbani_serial'] !== $row['purbani_serial_number']): ?>
                        <br><small class="text-muted" style="font-size: 0.7rem;">Old: <?= htmlspecialchars($row['purbani_serial_number']) ?></small>
                      <?php endif; ?>
                    </td>
                    <td><span class="code-badge-subtle"><?= htmlspecialchars($row['prd_serial_number']) ?></span></td>
                    <td><strong class="text-dark"><?= htmlspecialchars($row['item_name']) ?></strong></td>
                    <td><span class="text-secondary small"><?= htmlspecialchars($row['brand']) ?> <?= htmlspecialchars($row['model'] !== 'N/A' ? $row['model'] : '') ?></span></td>
                    <td>
                      <div class="d-flex align-items-center">
                        <span class="badge bg-light text-dark border font-monospace"><?= htmlspecialchars($row['from_company_code']) ?></span>
                        <i class="fas fa-arrow-right text-primary mx-1" style="font-size: 0.7rem;"></i>
                        <span class="badge bg-primary bg-opacity-10 text-primary border border-primary-subtle font-monospace"><?= htmlspecialchars($row['to_location']) ?></span>
                      </div>
                      <span class="scope-pill <?= $row['transfer_scope'] === 'External' ? 'is-external' : 'is-internal' ?>"><?= htmlspecialchars($row['transfer_scope']) ?></span>
                    </td>
                    <td class="holder-cell">
                      <?php if (($prev_h['kind'] ?? '') === 'stock'): ?>
                        <span class="holder-stock-badge"><i class="fas fa-warehouse"></i><?= htmlspecialchars($prev_h['name']) ?></span>
                      <?php elseif (($prev_h['kind'] ?? '') === 'unknown' || strtolower($prev_h['name'] ?? '') === 'not recorded'): ?>
                        <span class="text-muted small">Not recorded</span>
                      <?php else: ?>
                        <span class="holder-name"><i class="fas fa-user-clock text-secondary me-1" style="font-size:0.7rem;"></i><?= htmlspecialchars($prev_h['name']) ?></span>
                        <?php if (!empty($prev_meta_parts)): ?>
                          <span class="holder-meta"><?= htmlspecialchars(implode(' · ', $prev_meta_parts)) ?></span>
                        <?php endif; ?>
                        <?php if (!empty($prev_h['via_stock'])): ?>
                          <span class="holder-via-badge" title="Returned to stock before this assignment">via <?= htmlspecialchars($prev_h['via_stock']) ?></span>
                        <?php endif; ?>
                      <?php endif; ?>
                    </td>
                    <td class="holder-cell">
                      <?php if (($next_h['kind'] ?? '') === 'stock'): ?>
                        <span class="holder-stock-badge"><i class="fas fa-box-archive"></i><?= htmlspecialchars($next_h['name']) ?></span>
                        <?php if (!empty($next_meta_parts)): ?>
                          <span class="holder-meta"><?= htmlspecialchars(implode(' · ', $next_meta_parts)) ?></span>
                        <?php endif; ?>
                      <?php else: ?>
                        <span class="holder-name"><i class="fas fa-user-check text-success me-1" style="font-size:0.7rem;"></i><?= htmlspecialchars($next_h['name']) ?></span>
                        <?php if (!empty($next_meta_parts)): ?>
                          <span class="holder-meta"><?= htmlspecialchars(implode(' · ', $next_meta_parts)) ?></span>
                        <?php endif; ?>
                      <?php endif; ?>
                    </td>
                    <td>
                      <span class="fw-semibold text-dark small"><?= htmlspecialchars($row['emp_name'] ?: 'System') ?></span>
                      <br><small class="text-muted" style="font-size: 0.7rem;">ID: <?= htmlspecialchars((string)$row['emp_id']) ?></small>
                    </td>
                    <td style="font-size: 0.78rem; max-width: 200px; white-space: normal; color: #64748B;"><?= htmlspecialchars($row['comments'] ?: '—') ?></td>
                    <td class="text-center no-print">
                      <button type="button"
                              class="btn-custody-history"
                              onclick="openCustodyHistory('<?= htmlspecialchars($row['product_key'], ENT_QUOTES) ?>')"
                              title="View full holder / custody history of this product">
                        <i class="fas fa-users-viewfinder"></i>
                        <span>Full History</span>
                        <span class="custody-count-pill"><?= (int)$row['holder_count'] ?></span>
                      </button>
                    </td>
                  </tr>
                <?php endforeach; ?>
              <?php else: ?>
                <tr>
                  <td colspan="13" class="text-center py-5 text-muted">
                    <div class="mx-auto mb-2" style="width: 52px; height: 52px; border-radius: 50%; background: #F1F5F9; color: #94A3B8; display: flex; align-items: center; justify-content: center; font-size: 1.5rem;">
                      <i class="fas fa-inbox"></i>
                    </div>
                    <h6 class="fw-bold text-dark mb-1">There is no data in this table.</h6>
                    <p class="small text-muted mb-0">No transferred asset records found matching your filters.</p>
                  </td>
                </tr>
              <?php endif; ?>
            </tbody>
          </table>
        </div>

        <!-- Compact Pagination -->
        <?php if ($total_pages > 1): ?>
          <div class="p-2.5 border-top bg-white d-flex justify-content-center">
            <nav aria-label="Page navigation">
              <ul class="pagination pagination-sm mb-0">
                <?php
                $visible_pages = 5;
                $start_page = max(1, $current_page - 2);
                $end_page = min($total_pages, $start_page + $visible_pages - 1);
                if ($end_page - $start_page < $visible_pages - 1) {
                    $start_page = max(1, $end_page - $visible_pages + 1);
                }
                
                $query_params = $_GET;
                ?>
                
                <!-- Previous Page -->
                <li class="page-item <?= ($current_page <= 1) ? 'disabled' : '' ?>">
                  <?php $query_params['page'] = max(1, $current_page - 1); ?>
                  <a class="page-link rounded-start-pill" href="?<?= http_build_query($query_params) ?>"><i class="fas fa-chevron-left" style="font-size: 0.7rem;"></i></a>
                </li>

                <!-- Pages Numbers -->
                <?php for ($i = $start_page; $i <= $end_page; $i++): ?>
                  <li class="page-item <?= ($i == $current_page) ? 'active' : '' ?>">
                    <?php $query_params['page'] = $i; ?>
                    <a class="page-link" href="?<?= http_build_query($query_params) ?>"><?= $i ?></a>
                  </li>
                <?php endfor; ?>

                <!-- Next Page -->
                <li class="page-item <?= ($current_page >= $total_pages) ? 'disabled' : '' ?>">
                  <?php $query_params['page'] = min($total_pages, $current_page + 1); ?>
                  <a class="page-link rounded-end-pill" href="?<?= http_build_query($query_params) ?>"><i class="fas fa-chevron-right" style="font-size: 0.7rem;"></i></a>
                </li>
              </ul>
            </nav>
          </div>
        <?php endif; ?>
      </div>

    </div>
  </div>
</div>

<!-- Product Full Custody / Holder History Modal -->
<div class="modal fade" id="custodyHistoryModal" tabindex="-1" aria-labelledby="custodyHistoryModalLabel" aria-hidden="true">
  <div class="modal-dialog modal-lg modal-dialog-centered modal-dialog-scrollable">
    <div class="modal-content modal-content-modern">
      <div class="modal-header modal-header-modern py-2.5 px-3">
        <div>
          <span class="text-uppercase fw-bold text-primary" style="font-size: 0.65rem; letter-spacing: 0.6px;">COMPLETE PRODUCT CUSTODY TIMELINE</span>
          <h5 class="modal-title fw-bold text-dark mb-0" id="custodyHistoryModalLabel" style="font-size: 1rem;">
            <i class="fas fa-users-viewfinder text-primary me-1"></i> Product User History
          </h5>
        </div>
        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
      </div>
      <div class="modal-body p-3" id="custodyHistoryModalBody">
      </div>
      <div class="modal-footer bg-light py-2 px-3">
        <button type="button" class="btn btn-sm btn-secondary px-3" data-bs-dismiss="modal">Close</button>
      </div>
    </div>
  </div>
</div>

<script src="https://cdn.jsdelivr.net/npm/@popperjs/core@2.11.6/dist/umd/popper.min.js"></script>
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0-alpha1/dist/js/bootstrap.min.js"></script>

<script>
window.transferCustodyData = <?= json_encode($page_custody_payload, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?>;

function escHtml(val) {
    if (val === null || val === undefined) return '';
    return String(val)
        .replace(/&/g, '&amp;')
        .replace(/</g, '&lt;')
        .replace(/>/g, '&gt;')
        .replace(/"/g, '&quot;')
        .replace(/'/g, '&#39;');
}

function fmtCustodyDate(d) {
    if (!d) return '';
    const parsed = new Date(d.length === 10 ? d + 'T00:00:00' : d);
    if (isNaN(parsed.getTime())) return escHtml(d);
    return parsed.toLocaleDateString('en-GB', { day: '2-digit', month: 'short', year: 'numeric' });
}

let custodyModalInstance = null;
function renderCustodyModal(data) {
    const body = document.getElementById('custodyHistoryModalBody');
    const titleEl = document.getElementById('custodyHistoryModalLabel');
    if (!body || !data) return;

    titleEl.innerHTML = '<i class="fas fa-users-viewfinder text-primary me-2"></i>' + escHtml(data.item_name || 'Asset') + ' — Full User History';

    const sameTag = !data.original_tag || data.original_tag === data.current_tag;
    const tagBadges = '<span class="code-badge-primary">' + escHtml(data.current_tag || 'N/A') + '</span>'
        + (!sameTag ? ' <span class="badge bg-light text-secondary border font-monospace" style="font-size:0.7rem;">Original: ' + escHtml(data.original_tag) + '</span>' : '');

    let purchaseLine = '';
    if (data.purchase_origin && data.purchase_origin.name) {
        const po = data.purchase_origin;
        const poMeta = [po.emp_id ? 'ID: ' + po.emp_id : '', po.department || po.designation || '', po.company || ''].filter(Boolean).join(' · ');
        purchaseLine = '<div class="mt-2 pt-2 border-top small text-secondary">'
            + '<i class="fas fa-receipt text-primary me-1"></i><strong>Originally Purchased For:</strong> '
            + '<span class="text-dark fw-semibold">' + escHtml(po.name) + '</span>'
            + (poMeta ? ' <span class="text-muted">(' + escHtml(poMeta) + ')</span>' : '')
            + '</div>';
    }

    const officesText = Array.isArray(data.offices) && data.offices.length ? data.offices.join(' → ') : (data.current_company || '—');
    let html = '<div class="custody-asset-banner">'
        + '<div class="d-flex flex-wrap justify-content-between align-items-start gap-2">'
        +   '<div>'
        +     '<div class="fw-bold text-dark" style="font-size:0.95rem;">' + escHtml(data.item_name) + ' <span class="text-secondary fw-normal">(' + escHtml(data.brand_model || 'N/A') + ')</span></div>'
        +     '<div class="mt-1 d-flex flex-wrap align-items-center gap-2">'
        +       tagBadges
        +       '<span class="code-badge-subtle">S/N: ' + escHtml(data.prd_serial_number || 'N/A') + '</span>'
        +       '<span class="badge bg-primary bg-opacity-10 text-primary border border-primary-subtle">' + escHtml(data.category || '') + '</span>'
        +     '</div>'
        +   '</div>'
        +   '<div class="d-flex flex-wrap gap-1">'
        +     '<span class="badge bg-white text-dark border px-2 py-1"><i class="fas fa-users text-primary me-1"></i>' + Number(data.holder_count || 1) + ' Holder(s)</span>'
        +     '<span class="badge bg-white text-dark border px-2 py-1"><i class="fas fa-exchange-alt text-success me-1"></i>' + Number(data.transfer_count || 0) + ' Transfer(s)</span>'
        +     '<span class="badge bg-white text-dark border px-2 py-1"><i class="fas fa-building text-warning me-1"></i>' + escHtml(officesText) + '</span>'
        +   '</div>'
        + '</div>'
        + purchaseLine
        + '</div>';

    const steps = Array.isArray(data.timeline) ? data.timeline : [];
    if (!steps.length) {
        html += '<div class="text-center text-muted py-4">No custody records available for this product.</div>';
    } else {
        html += '<div class="custody-timeline-list">';
        steps.forEach(function(step) {
            const h = step.holder || {};
            const isStock = h.kind === 'stock';
            const isCurrent = !!step.current;
            const cardCls = 'custody-step-card' + (isCurrent ? ' is-current' : '') + (isStock ? ' is-stock' : '');
            const metaParts = [
                h.emp_id ? 'ID: ' + h.emp_id : '',
                h.designation || '',
                h.department ? (h.section ? h.department + ' / ' + h.section : h.department) : '',
                h.company ? 'Office: ' + h.company : ''
            ].filter(Boolean);

            const fromStr = step.from_date ? fmtCustodyDate(step.from_date) : 'Initial / Prior';
            const untilStr = isCurrent ? 'Present' : (step.until_date ? fmtCustodyDate(step.until_date) : '—');

            html += '<div class="' + cardCls + '">'
                + '<div class="d-flex justify-content-between align-items-start gap-2 flex-wrap">'
                +   '<div class="d-flex align-items-start gap-2">'
                +     (isStock
                        ? '<span class="custody-step-num" style="background:#e2e8f0;color:#475569;" title="Stock Hold"><i class="fas fa-warehouse" style="font-size:0.65rem;"></i></span>'
                        : '<span class="custody-step-num">' + Number(step.custodian_no || 1) + '</span>')
                +     '<div>'
                +       '<div class="d-flex align-items-center gap-2 flex-wrap">'
                +         '<strong class="text-dark" style="font-size:0.86rem;">' + escHtml(h.name || 'Not recorded') + '</strong>'
                +         (isCurrent
                            ? '<span class="badge bg-success text-white" style="font-size:0.65rem;">Current Holder</span>'
                            : (isStock
                                ? '<span class="badge bg-secondary bg-opacity-10 text-secondary border" style="font-size:0.65rem;">IT Stock Hold</span>'
                                : '<span class="badge bg-light text-secondary border" style="font-size:0.65rem;">Previous Holder</span>'))
                +         (step.asset_tag ? '<span class="font-monospace text-primary small" style="font-size:0.72rem;">[' + escHtml(step.asset_tag) + ']</span>' : '')
                +       '</div>'
                +       (metaParts.length ? '<div class="text-muted" style="font-size:0.74rem;margin-top:2px;">' + escHtml(metaParts.join(' · ')) + '</div>' : '')
                +       '<div class="text-secondary" style="font-size:0.72rem;margin-top:3px;">'
                +         '<span class="fw-semibold">' + escHtml(step.how_received || 'Assigned') + '</span>'
                +         (step.exit_reason && !isCurrent ? ' <span class="text-muted">→ ' + escHtml(step.exit_reason) + '</span>' : '')
                +       '</div>'
                +       (step.note ? '<div class="text-muted fst-italic" style="font-size:0.71rem;margin-top:2px;"><i class="far fa-comment-dots me-1"></i>' + escHtml(step.note) + '</div>' : '')
                +     '</div>'
                +   '</div>'
                +   '<div class="text-end" style="font-size:0.73rem;min-width:130px;">'
                +     '<div class="fw-semibold text-dark"><i class="far fa-calendar-alt text-muted me-1"></i>' + fromStr + ' → ' + (isCurrent ? '<span class="text-success fw-bold">Present</span>' : untilStr) + '</div>'
                +     (step.recorded_by ? '<div class="text-muted" style="font-size:0.68rem;margin-top:2px;">By: ' + escHtml(step.recorded_by) + '</div>' : '')
                +   '</div>'
                + '</div>'
                + '</div>';
        });
        html += '</div>';
    }

    body.innerHTML = html;
    const modalEl = document.getElementById('custodyHistoryModal');
    if (modalEl && window.bootstrap) {
        if (!custodyModalInstance) {
            custodyModalInstance = new bootstrap.Modal(modalEl);
        }
        custodyModalInstance.show();
    }
}

function openCustodyHistory(productKey) {
    if (!productKey) return;
    if (window.transferCustodyData && window.transferCustodyData[productKey]) {
        renderCustodyModal(window.transferCustodyData[productKey]);
        return;
    }
    fetch('transfer_history.php?action=custody_history&key=' + encodeURIComponent(productKey))
        .then(function(r) { return r.json(); })
        .then(function(res) {
            if (res && res.success && res.data) {
                renderCustodyModal(res.data);
            }
        })
        .catch(function(err) { console.error('Failed to load custody history:', err); });
}

// Toggle Custom Date range pickers visibility
function toggleCustomDates(value) {
    const startItem = document.getElementById('customStartDateItem');
    const endItem = document.getElementById('customEndDateItem');
    if (value === 'custom') {
        startItem.style.display = 'block';
        endItem.style.display = 'block';
    } else {
        startItem.style.display = 'none';
        endItem.style.display = 'none';
        document.getElementById('start_date').value = '';
        document.getElementById('end_date').value = '';
    }
}

// Client-side Column Filtering
function filterTable() {
    const inputs = document.querySelectorAll(".column-filter");
    const table = document.getElementById("historyTable");
    const tr = table.getElementsByTagName("tr");

    // Start iteration from index 2 to bypass both the header row and filter input row
    for (let i = 2; i < tr.length; i++) {
        let showRow = true;
        for (let j = 0; j < inputs.length; j++) {
            const filterValue = inputs[j].value.toLowerCase();
            if (filterValue) {
                const td = tr[i].getElementsByTagName("td")[j];
                if (td) {
                    const text = td.innerText.toLowerCase();
                    if (text.indexOf(filterValue) === -1) {
                        showRow = false;
                        break;
                    }
                }
            }
        }
        if (tr[i].cells.length > 1) {
            tr[i].style.display = showRow ? "" : "none";
        }
    }
}

// Client-side Table Column Sorting
let sortDirections = {};
function sortTable(n) {
    const table = document.getElementById("historyTable");
    let rows, switching, i, x, y, shouldSwitch, dir;
    switching = true;
    
    // Toggle sort direction
    dir = sortDirections[n] === 'asc' ? 'desc' : 'asc';
    sortDirections[n] = dir;

    // Reset indicator icons on headers
    const headers = table.getElementsByTagName("th");
    for(let h=0; h<headers.length; h++) {
        const icon = headers[h].querySelector("i");
        if(icon) {
            icon.className = "fas fa-sort text-muted ms-1";
        }
    }
    
    // Update active header indicator icon
    const activeIcon = headers[n].querySelector("i");
    if(activeIcon) {
        activeIcon.className = dir === 'asc' ? "fas fa-sort-up text-primary ms-1" : "fas fa-sort-down text-primary ms-1";
    }

    while (switching) {
        switching = false;
        rows = table.rows;
        // Start loop at index 1 (after single thead row)
        for (i = 1; i < (rows.length - 1); i++) {
            shouldSwitch = false;
            x = rows[i].getElementsByTagName("td")[n];
            y = rows[i + 1].getElementsByTagName("td")[n];
            
            if (x && y) {
                const xVal = x.innerText.toLowerCase();
                const yVal = y.innerText.toLowerCase();
                if (dir === "asc") {
                    if (xVal > yVal) {
                        shouldSwitch = true;
                        break;
                    }
                } else if (dir === "desc") {
                    if (xVal < yVal) {
                        shouldSwitch = true;
                        break;
                    }
                }
            }
        }
        if (shouldSwitch) {
            rows[i].parentNode.insertBefore(rows[i + 1], rows[i]);
            switching = true;
        }
    }
}

// Download Filtered CSV via AJAX
function downloadCSV() {
    const urlParams = new URLSearchParams(window.location.search);
    
    fetch(window.location.pathname + '?' + urlParams.toString(), {
        method: 'POST',
        headers: {
            'X-Requested-With': 'XMLHttpRequest'
        }
    })
    .then(response => response.blob())
    .then(blob => {
        const link = document.createElement('a');
        link.href = URL.createObjectURL(blob);
        link.download = 'transfer_history_report_' + new Date().toISOString().slice(0, 10) + '.csv';
        document.body.appendChild(link);
        link.click();
        document.body.removeChild(link);
    })
    .catch(error => console.error('Error exporting CSV: ', error));
}
</script>
</body>
</html>
