<?php
// pending_details.php
// Standalone page: "From Requisition, Details Pending"
// Fill in serial numbers, Purbani serial numbers, and employee assignments for units
// received from approved requisitions.

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}
if (!isset($_SESSION['logged_in']) || !$_SESSION['logged_in']) {
    header('Location: login.php');
    exit;
}

require_once 'config.php';
require_once __DIR__ . '/requisition_receiving_helper.php';

$is_super_admin = is_super_admin();
$is_admin       = is_company_admin() || $is_super_admin;
$user_branch    = get_user_company();

ensure_requisition_receiving_schema($pdo);

// ── AJAX: Fetch employee dynamically by emp_id or search query ──────────────
if (isset($_GET['action']) && $_GET['action'] == 'get_employee') {
    header('Content-Type: application/json');
    $emp_id = trim($_GET['emp_id'] ?? '');
    if ($emp_id === '') {
        echo json_encode(['status' => 'error', 'message' => 'Employee ID is required']);
        exit;
    }
    try {
        $stmt = $pdo->prepare("SELECT emp_id, name, designation, department, section, company FROM employee_info WHERE emp_id = ? OR CAST(emp_id AS CHAR) = ? LIMIT 1");
        $stmt->execute([$emp_id, $emp_id]);
        $emp = $stmt->fetch(PDO::FETCH_ASSOC);
        if ($emp) {
            echo json_encode(['status' => 'success', 'employee' => $emp]);
        } else {
            $stmt2 = $pdo->prepare("SELECT emp_id, name, designation, department, section, company FROM employee_info WHERE LOWER(TRIM(name)) = LOWER(TRIM(?)) LIMIT 1");
            $stmt2->execute([$emp_id]);
            $emp2 = $stmt2->fetch(PDO::FETCH_ASSOC);
            if ($emp2) {
                echo json_encode(['status' => 'success', 'employee' => $emp2]);
            } else {
                echo json_encode(['status' => 'error', 'message' => 'Employee not found']);
            }
        }
    } catch (Exception $e) {
        echo json_encode(['status' => 'error', 'message' => $e->getMessage()]);
    }
    exit;
}

// ── AJAX: Save Unit Drafts or Approve Units ──────────────────────────────────
if (isset($_GET['action']) && in_array($_GET['action'], ['save_draft_units', 'approve_units']) && $_SERVER['REQUEST_METHOD'] === 'POST') {
    header('Content-Type: application/json');
    if (empty($_SESSION['user_id']) && empty($_SESSION['username'])) {
        echo json_encode(['status' => 'error', 'message' => 'Unauthorized: Please log in to perform this action.']);
        exit;
    }

    $raw_input = file_get_contents('php://input');
    $input = json_decode($raw_input, true);
    if (!$input || empty($input['units']) || !is_array($input['units'])) {
        echo json_encode(['status' => 'error', 'message' => 'Invalid or missing unit data.']);
        exit;
    }

    $units = $input['units'];
    if (empty($units)) {
        echo json_encode(['status' => 'error', 'message' => 'No units submitted for update.']);
        exit;
    }

    $is_draft = ($_GET['action'] === 'save_draft_units');
    $unit_ids = [];
    $submitted_serials = [];
    $submitted_tags = [];

    foreach ($units as $idx => $u) {
        $uid = (int)($u['id'] ?? 0);
        $sn = trim((string)($u['prd_serial_number'] ?? ''));
        $tag = trim((string)($u['purbani_serial_number'] ?? ''));
        if ($uid <= 0) {
            echo json_encode(['status' => 'error', 'message' => 'Invalid record ID at unit #' . ($idx + 1)]);
            exit;
        }
        if (!$is_draft) {
            if (empty($sn)) {
                echo json_encode(['status' => 'error', 'message' => 'Hardware serial number is required on unit #' . ($idx + 1)]);
                exit;
            }
            try {
                requisition_unit_serials($sn, 1);
            } catch (InvalidArgumentException $e) {
                echo json_encode(['status' => 'error', 'message' => 'Unit #' . ($idx + 1) . ': enter one hardware serial per device.']);
                exit;
            }
        }
        $unit_ids[] = $uid;
        if (!empty($sn)) {
            $submitted_serials[$idx] = $sn;
        }
        if (!empty($tag)) {
            $submitted_tags[] = $tag;
        }
    }

    // Check existing rows & enforce company isolation & pending status
    $placeholders = implode(',', array_fill(0, count($unit_ids), '?'));
    $chk_stmt = $pdo->prepare("SELECT id, company_code, consignee_company, brand_model, product_id, details_status FROM stock_in WHERE id IN ($placeholders)");
    $chk_stmt->execute($unit_ids);
    $existing_rows = $chk_stmt->fetchAll(PDO::FETCH_ASSOC);

    if (count($existing_rows) !== count($unit_ids)) {
        echo json_encode(['status' => 'error', 'message' => 'Some submitted units do not exist in stock.']);
        exit;
    }

    foreach ($existing_rows as $er) {
        if (strtolower(trim($er['details_status'] ?? '')) !== 'pending') {
            echo json_encode(['status' => 'error', 'message' => "Unit #{$er['id']} is no longer pending details or has already been saved."]);
            exit;
        }
    }

    if (!$is_super_admin) {
        $user_comp = function_exists('get_user_company') ? get_user_company() : ($_SESSION['company'] ?? '');
        foreach ($existing_rows as $er) {
            $row_c = !empty($er['company_code']) ? $er['company_code'] : $er['consignee_company'];
            $has_access = function_exists('check_company_access') ? check_company_access($row_c) : false;
            if (!$has_access && !empty($user_comp) && strtoupper(trim($row_c)) === strtoupper(trim($user_comp))) {
                $has_access = true;
            }
            if (!$has_access) {
                echo json_encode(['status' => 'error', 'message' => 'Access Denied: You cannot update assets belonging to ' . htmlspecialchars($row_c)]);
                exit;
            }
        }
    }

    // If approving, check internal duplicates and database uniqueness
    if (!$is_draft && !empty($submitted_serials)) {
        $seen_serials = [];
        foreach ($submitted_serials as $idx => $s) {
            $s_lower = strtolower($s);
            if (isset($seen_serials[$s_lower])) {
                echo json_encode(['status' => 'error', 'message' => "Duplicate serial number '" . htmlspecialchars($s) . "' on Row #" . ($idx + 1) . " (matches Row #" . ($seen_serials[$s_lower] + 1) . ")."]);
                exit;
            }
            $seen_serials[$s_lower] = $idx;
        }
        $lower_serials = array_keys($seen_serials);

        $sn_placeholders = implode(',', array_fill(0, count($lower_serials), '?'));
        $dup_stmt = $pdo->prepare("
            SELECT prd_serial_number 
            FROM stock_in 
            WHERE LOWER(TRIM(prd_serial_number)) IN ($sn_placeholders) 
              AND id NOT IN ($placeholders)
            LIMIT 1
        ");
        $dup_stmt->execute(array_merge($lower_serials, $unit_ids));
        $dup_row = $dup_stmt->fetch(PDO::FETCH_ASSOC);
        if ($dup_row) {
            echo json_encode(['status' => 'error', 'message' => 'Hardware serial number already exists in stock: ' . htmlspecialchars($dup_row['prd_serial_number'])]);
            exit;
        }

        try {
            $dup_asset = $pdo->prepare("
                SELECT prd_serial_number 
                FROM assets 
                WHERE LOWER(TRIM(prd_serial_number)) IN ($sn_placeholders) 
                  AND delete_flag = 0 
                LIMIT 1
            ");
            $dup_asset->execute($lower_serials);
            $dup_a_row = $dup_asset->fetch(PDO::FETCH_ASSOC);
            if ($dup_a_row) {
                echo json_encode(['status' => 'error', 'message' => 'Hardware serial number already exists in active assets: ' . htmlspecialchars($dup_a_row['prd_serial_number'])]);
                exit;
            }
        } catch (Exception $e) {}
    }

    $pdo->beginTransaction();
    try {
        $status_to_set = $is_draft ? 'pending' : 'completed';
        $up_stmt = $pdo->prepare("
            UPDATE stock_in SET
                prd_serial_number = ?,
                purbani_serial_number = ?,
                unique_id = ?,
                sl_no = ?,
                purchase_for_user = ?,
                purchased_for_user_id = ?,
                assigned_employee_id = ?,
                purchased_user_designation = ?,
                purchased_user_dept = ?,
                purchased_user_section = ?,
                details_status = ?
            WHERE id = ?
        ");

        foreach ($units as $u) {
            $uid = (int)$u['id'];
            $mfg_sn = trim((string)($u['prd_serial_number'] ?? ''));
            $comp_tag = trim((string)($u['purbani_serial_number'] ?? ''));
            $uniq_code = trim((string)($u['unique_id'] ?? ''));
            foreach ($existing_rows as $source_unit) {
                if ((int)$source_unit['id'] === $uid && preg_match('/\brf[ _-]*laptop\b/i', $source_unit['brand_model'] ?? '')) {
                    $uniq_code = 'RFLP';
                    $number = (int)($u['sl_no'] ?? 0);
                    if ($number > 0) $comp_tag = ($source_unit['company_code'] ?: $source_unit['consignee_company']) . '-RFLP-' . $number;
                    break;
                }
            }
            $sl_num = !empty($u['sl_no']) ? (int)$u['sl_no'] : null;
            if (!$is_draft && $comp_tag !== '') {
                $tagCheck = $pdo->prepare('SELECT id FROM stock_in WHERE purbani_serial_number=? AND id<>? LIMIT 1 FOR UPDATE');
                $tagCheck->execute([$comp_tag, $uid]);
                if ($tagCheck->fetchColumn()) throw new RuntimeException('Asset tag ' . $comp_tag . ' already belongs to another stock unit. Refresh and select a unique tag.');
            }

            $emp_name = trim((string)($u['purchase_for_user'] ?? ''));
            $emp_id = trim((string)($u['purchased_for_user_id'] ?? ($u['assigned_employee_id'] ?? '')));
            $emp_desig = trim((string)($u['purchased_user_designation'] ?? ''));
            $emp_dept = trim((string)($u['purchased_user_dept'] ?? ''));
            $emp_sec = trim((string)($u['purchased_user_section'] ?? ''));

            if (!empty($emp_id) && (empty($emp_desig) || empty($emp_dept))) {
                try {
                    $st_emp_lookup = $pdo->prepare("SELECT name, designation, department, section FROM employee_info WHERE emp_id = ? LIMIT 1");
                    $st_emp_lookup->execute([$emp_id]);
                    $emp_info_row = $st_emp_lookup->fetch(PDO::FETCH_ASSOC);
                    if ($emp_info_row) {
                        if (empty($emp_name)) $emp_name = $emp_info_row['name'];
                        if (empty($emp_desig)) $emp_desig = $emp_info_row['designation'];
                        if (empty($emp_dept)) $emp_dept = $emp_info_row['department'];
                        if (empty($emp_sec)) $emp_sec = $emp_info_row['section'];
                    }
                } catch (Exception $e) {}
            }

            $up_stmt->execute([
                $mfg_sn,
                $comp_tag,
                $uniq_code,
                $sl_num,
                $emp_name,
                $emp_id ?: null,
                null,
                $emp_desig,
                $emp_dept,
                $emp_sec,
                $status_to_set,
                $uid
            ]);
        }
        $pdo->commit();
        $msg = $is_draft 
            ? (count($units) === 1 ? 'Unit draft saved successfully.' : count($units) . ' unit drafts saved successfully.')
            : (count($units) === 1 ? 'Unit approved and moved to Stock In.' : count($units) . ' units approved and moved to Stock In.');
        echo json_encode(['status' => 'success', 'message' => $msg, 'mode' => $status_to_set]);
    } catch (Exception $e) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        echo json_encode(['status' => 'error', 'message' => 'Failed to save: ' . $e->getMessage()]);
    }
    exit;
}

// ── Employee cache (company-isolated) ────────────────────────────────────────
$employees_cache = [];
$employees_by_id = [];
try {
    if (!$is_super_admin && !empty($user_branch)) {
        $st_emp = $pdo->prepare("SELECT emp_id, name, designation, department, section, company FROM employee_info WHERE company = ? OR company = 'HO' OR company IS NULL OR TRIM(company) = '' ORDER BY name ASC");
        $st_emp->execute([$user_branch]);
        $employees_cache = $st_emp->fetchAll(PDO::FETCH_ASSOC);
    } else {
        $st_emp = $pdo->query("SELECT emp_id, name, designation, department, section, company FROM employee_info ORDER BY name ASC");
        $employees_cache = $st_emp->fetchAll(PDO::FETCH_ASSOC);
    }
    foreach ($employees_cache as $ec) {
        $employees_by_id[(string)$ec['emp_id']] = $ec;
    }
} catch (Exception $e) {}

// ── Fetch pending groups (same query as stock_in.php) ────────────────────────
$pending_groups    = [];
$pending_units_total = 0;
try {
    $p_comp_filter = '';
    $p_params      = [];
    if (!$is_super_admin && !empty($user_branch)) {
        $p_comp_filter = ' AND (s.company_code = :u_comp OR ((s.company_code IS NULL OR TRIM(s.company_code) = \'\') AND s.consignee_company = :u_comp))';
        $p_params[':u_comp'] = $user_branch;
    }

    $p_sql = "
        SELECT
            s.requisition_id,
            s.requisition_item_id,
            s.brand_model,
            s.specification,
            s.product_id,
            s.company_code,
            p.category,
            MAX(p.product_name) as product_name,
            COUNT(*) as total_units,
            SUM(CASE WHEN s.details_status = 'pending' THEN 1 ELSE 0 END) as pending_units,
            MIN(s.sr_date) as min_date,
            MIN(s.challan_no) as challan_no,
            MIN(s.purchase_from) as purchase_from
            , MAX(ri.required_for) as allocation_target
        FROM stock_in s
        LEFT JOIN products p ON s.product_id = p.id
        LEFT JOIN requisition_items ri ON ri.id = s.requisition_item_id
        WHERE (s.requisition_id IS NOT NULL AND s.requisition_id != '')
          {$p_comp_filter}
        GROUP BY s.requisition_id, s.requisition_item_id, s.brand_model, s.specification, s.product_id, s.company_code, p.category
        HAVING pending_units > 0
        ORDER BY MAX(s.id) DESC
    ";
    $p_stmt = $pdo->prepare($p_sql);
    $p_stmt->execute($p_params);
    $pending_groups = $p_stmt->fetchAll(PDO::FETCH_ASSOC);

    $assigned_serials_cursor = [];
    foreach ($pending_groups as &$pg) {
        $pending_units_total += (int)$pg['pending_units'];

        $u_sql = "
            SELECT
                id, product_id, company_code, unique_id, sl_no,
                purbani_serial_number, prd_serial_number,
                replacement_warranty, service_warranty,
                purchase_for_user,
                COALESCE(NULLIF(TRIM(purchased_for_user_id), ''), assigned_employee_id) as purchased_for_user_id,
                assigned_employee_id,
                purchased_user_designation, purchased_user_dept, purchased_user_section,
                details_status
            FROM stock_in
            WHERE requisition_id = :req_id
              AND details_status = 'pending'
              AND company_code = :unit_company
              " . ($pg['requisition_item_id'] ? 'AND requisition_item_id = :item_id' : 'AND brand_model = :brand') . '
            ORDER BY id ASC
        ';
        $u_p = [':req_id' => $pg['requisition_id'], ':unit_company' => $pg['company_code']];
        if ($pg['requisition_item_id']) {
            $u_p[':item_id'] = $pg['requisition_item_id'];
        } else {
            $u_p[':brand'] = $pg['brand_model'];
        }
        $u_st = $pdo->prepare($u_sql);
        $u_st->execute($u_p);
        $raw_units = $u_st->fetchAll(PDO::FETCH_ASSOC);

        // Auto-enrich unit employee information dynamically
        foreach ($raw_units as &$u_item) {
            $eid = trim((string)($u_item['purchased_for_user_id'] ?? ($u_item['assigned_employee_id'] ?? '')));
            $ename = trim((string)($u_item['purchase_for_user'] ?? ''));

            if (!empty($eid) && isset($employees_by_id[$eid])) {
                $e_info = $employees_by_id[$eid];
                if (empty($ename)) $u_item['purchase_for_user'] = $e_info['name'];
                if (empty($u_item['purchased_user_designation'])) $u_item['purchased_user_designation'] = $e_info['designation'];
                if (empty($u_item['purchased_user_dept'])) $u_item['purchased_user_dept'] = $e_info['department'];
                if (empty($u_item['purchased_user_section'])) $u_item['purchased_user_section'] = $e_info['section'];
            } elseif (!empty($ename) && empty($eid)) {
                foreach ($employees_cache as $ec) {
                    if (strcasecmp($ec['name'], $ename) === 0) {
                        $u_item['purchased_for_user_id'] = $ec['emp_id'];
                        $u_item['assigned_employee_id'] = $ec['emp_id'];
                        if (empty($u_item['purchased_user_designation'])) $u_item['purchased_user_designation'] = $ec['designation'];
                        if (empty($u_item['purchased_user_dept'])) $u_item['purchased_user_dept'] = $ec['department'];
                        if (empty($u_item['purchased_user_section'])) $u_item['purchased_user_section'] = $ec['section'];
                        break;
                    }
                }
            }
        }
        unset($u_item);
        $pg['units'] = $raw_units;
        $pg['is_shared_target'] = requisition_is_shared_target($pg['allocation_target'] ?? '');
        if ($pg['is_shared_target']) {
            foreach ($pg['units'] as &$shared_unit) {
                $shared_unit['purchase_for_user'] = '';
                $shared_unit['purchased_for_user_id'] = '';
                $shared_unit['assigned_employee_id'] = null;
                $shared_unit['purchased_user_designation'] = '';
                $shared_unit['purchased_user_dept'] = requisition_shared_target_label($pg['allocation_target']);
                $shared_unit['purchased_user_section'] = '';
            }
            unset($shared_unit);
        }

        // Detect Category and Unique Short Code matching Stock In logic
        $raw_cat = trim((string)($pg['category'] ?? ''));
        if (empty($raw_cat) || in_array(strtolower($raw_cat), ['general hardware', 'general', 'quantity only'])) {
            if (function_exists('resolve_category_for_requisition_item')) {
                $search_text = ($pg['product_name'] ?? '') . ' ' . ($pg['brand_model'] ?? '');
                $resolved = resolve_category_for_requisition_item($pdo, $search_text, $pg['specification'] ?? '', $raw_cat ?: 'General Hardware');
                if (!empty($resolved)) {
                    $raw_cat = $resolved;
                }
            }
        }
        $cat_name = !empty($raw_cat) ? $raw_cat : 'General Hardware';
        if(preg_match('/\brf[ _-]*laptop\b/i',($pg['product_name']??'').' '.($pg['brand_model']??'')))$cat_name='RF Laptop';
        $cat_short = function_exists('get_shortname_for_category') ? get_shortname_for_category($pdo, $cat_name) : '';
        if (empty($cat_short)) {
            $cat_short = 'GEN';
        }
        $pg['category_name']  = $cat_name;
        $pg['category_short'] = $cat_short;

        // Detect next serial number matching Stock In logic
        $company_code = !empty($pg['company_code']) ? $pg['company_code'] : 'HO';
        $cursor_key = $company_code . '_' . $cat_short;

        if (!isset($assigned_serials_cursor[$cursor_key])) {
            $next_serial = function_exists('get_next_category_serial_no')
                ? get_next_category_serial_no($pdo, $cat_name, $company_code)
                : 1;

            // Also check stock_in table to guarantee no collision with existing stock_in records
            $max_stock_in = 0;
            try {
                $ns_st = $pdo->prepare("
                    SELECT COALESCE(MAX(sl_no), 0)
                    FROM stock_in
                    WHERE (company_code = :comp OR ((company_code IS NULL OR company_code = '') AND consignee_company = :comp))
                      AND (unique_id = :uid OR purbani_serial_number LIKE :prefix)
                      AND sl_no IS NOT NULL
                ");
                $ns_st->execute([
                    ':comp' => $company_code,
                    ':uid' => $cat_short,
                    ':prefix' => $company_code . '-' . $cat_short . '-%'
                ]);
                $max_stock_in = (int)$ns_st->fetchColumn();
            } catch (Exception $e) {}

            $assigned_serials_cursor[$cursor_key] = max((int)$next_serial, $max_stock_in + 1);
        }

        $pg['next_serial'] = $assigned_serials_cursor[$cursor_key];
        // Advance cursor by the number of units in this group to avoid same-page duplicate serials
        $assigned_serials_cursor[$cursor_key] += count($pg['units']);
    }
    unset($pg);
} catch (Exception $e) {}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Pending Requisition Details — IT Asset Management</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css" rel="stylesheet">
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@300;400;500;600;700;800&display=swap" rel="stylesheet">
    <style>
        :root {
            --primary: #2563eb;
            --primary-hover: #1d4ed8;
            --primary-soft: #eff6ff;
            --dark-slate: #0f172a;
            --slate-700: #334155;
            --slate-600: #475569;
            --slate-400: #94a3b8;
            --slate-200: #e2e8f0;
            --slate-100: #f1f5f9;
            --slate-50: #f8fafc;
            --card-shadow: 0 4px 12px -2px rgba(15,23,42,.04), 0 2px 6px -1px rgba(15,23,42,.02);
        }
        body {
            background: var(--slate-50);
            font-family: 'Inter', system-ui, -apple-system, sans-serif;
            font-size: 0.9rem;
        }
        .page-header-banner {
            background: #ffffff;
            border: 1px solid var(--slate-200);
            border-radius: 10px;
            padding: 14px 18px;
            margin-bottom: 18px;
            box-shadow: var(--card-shadow);
        }
        .breadcrumb-nav { font-size: 0.76rem; color: var(--slate-400); margin-bottom: 4px; }
        .breadcrumb-nav a { color: var(--primary); text-decoration: none; }
        .breadcrumb-nav a:hover { text-decoration: underline; }
        .page-title { font-size: 1.25rem; font-weight: 800; color: var(--dark-slate); margin: 0; }
        .page-subtitle { font-size: 0.78rem; color: var(--slate-600); margin: 2px 0 0; }

        /* Pending group card */
        .pending-group-card {
            border: 1px solid var(--slate-200);
            border-radius: 10px;
            background: #ffffff;
            box-shadow: var(--card-shadow);
            transition: box-shadow .2s;
        }
        .pending-group-card:hover { box-shadow: 0 8px 20px -4px rgba(15,23,42,.08); }

        /* Tables */
        .table th { font-size: 0.73rem; font-weight: 700; text-transform: uppercase; letter-spacing: 0.3px; }
        .table td { vertical-align: middle; }

        /* Custom Scrollbar */
        ::-webkit-scrollbar { width: 6px; height: 6px; }
        ::-webkit-scrollbar-track { background: transparent; }
        ::-webkit-scrollbar-thumb { background: #cbd5e1; border-radius: 10px; }

        .empty-state {
            background: #ffffff;
            border: 1px solid var(--slate-200);
            border-radius: 10px;
            padding: 50px 30px;
            text-align: center;
            color: var(--slate-600);
        }
        .btn-xs {
            padding: 0.22rem 0.55rem;
            font-size: 0.72rem;
            border-radius: 0.25rem;
            line-height: 1.2;
        }
        .row-saved-highlight > td {
            background-color: #dcfce7 !important;
            transition: background-color 1s ease;
        }
        .badge-draft-saved {
            background-color: #eff6ff !important;
            color: #1d4ed8 !important;
            border: 1px solid #bfdbfe !important;
            font-size: 0.65rem !important;
            font-weight: 600;
        }
        .badge-draft-new {
            background-color: #f8fafc !important;
            color: #64748b !important;
            border: 1px solid #e2e8f0 !important;
            font-size: 0.65rem !important;
        }
        .btn-global-filter {
            font-size: 0.76rem !important;
            padding: 0.35rem 0.75rem !important;
        }
    </style>
<link rel="stylesheet" href="css/pending_details_premium.css?v=20261028-1">
</head>
<body class="pending-details-page">
<div class="container-fluid p-0">
<div class="row g-0">

<?php include 'sidebar.php'; ?>

<div class="col-md-9 col-lg-10 p-3 pending-details-main" style="height: 100vh; overflow-y: auto;">

    <!-- Page Header -->
    <div class="page-header-banner d-flex flex-wrap justify-content-between align-items-center gap-2">
        <div>
            <div class="breadcrumb-nav">
                <a href="dashboard.php"><i class="fas fa-home me-1"></i>Dashboard</a>
                <span class="mx-1">/</span>
                <a href="stock_in.php">Stock In</a>
                <span class="mx-1">/</span>
                <span class="text-slate-600">Pending Requisition Details</span>
            </div>
            <h4 class="page-title">
                <span style="background:rgba(245,158,11,.15);color:#b45309;width:34px;height:34px;border-radius:8px;display:inline-flex;align-items:center;justify-content:center;font-size:1rem;margin-right:8px;vertical-align:middle;">
                    <i class="fas fa-boxes-packing"></i>
                </span>
                Pending Asset Details
            </h4>
            <p class="page-subtitle">Complete received units before issuing them to an employee, department or office.</p>
        </div>
        <div class="d-flex align-items-center gap-2">
            <span class="badge bg-warning text-dark fw-bold px-3 py-2" id="pending-header-badge" style="font-size:0.82rem;border-radius:14px;">
                <?= count($pending_groups) ?> line<?= count($pending_groups) === 1 ? '' : 's' ?> &middot; <?= $pending_units_total ?> unit<?= $pending_units_total === 1 ? '' : 's' ?> pending
            </span>
            <button type="button" class="btn btn-sm btn-outline-secondary" id="btn-refresh-pending" title="Refresh">
                <i class="fas fa-rotate"></i> Refresh
            </button>
            <a href="stock_in.php" class="btn btn-sm btn-outline-primary">
                <i class="fas fa-arrow-left me-1"></i> Back to Stock In
            </a>
        </div>
    </div>

    <!-- Quick Filter Bar -->
    <div class="card border mb-3 shadow-sm bg-white" style="border-radius:10px;">
        <div class="card-body py-2 px-3 d-flex flex-wrap align-items-center justify-content-between gap-2">
            <div class="d-flex align-items-center gap-2 flex-wrap">
                <span class="fw-bold text-dark small me-1"><i class="fas fa-filter text-primary me-1"></i>Filter Units:</span>
                <div class="btn-group btn-group-sm" role="group" id="global-filter-buttons">
                    <button type="button" class="btn btn-outline-secondary active btn-global-filter" data-filter="all">
                        <i class="fas fa-list me-1"></i>All Units <span class="badge bg-secondary ms-1" id="global-count-all"><?= $pending_units_total ?></span>
                    </button>
                    <button type="button" class="btn btn-outline-primary btn-global-filter" data-filter="draft">
                        <i class="fas fa-bookmark me-1 text-primary"></i>Drafts Saved <span class="badge bg-primary ms-1" id="global-count-draft">0</span>
                    </button>
                    <button type="button" class="btn btn-outline-warning text-dark btn-global-filter" data-filter="pending">
                        <i class="fas fa-clock me-1 text-warning"></i>Awaiting Details <span class="badge bg-warning text-dark ms-1" id="global-count-pending"><?= $pending_units_total ?></span>
                    </button>
                </div>
            </div>
            <div class="text-muted small" id="filter-status-hint">
                Showing all <strong><?= $pending_units_total ?></strong> pending units
            </div>
        </div>
    </div>

    <!-- Employee Name Datalist -->
    <datalist id="employees-datalist">
        <?php foreach ($employees_cache as $ec): ?>
            <option value="<?= htmlspecialchars($ec['name']) ?>"
                    data-id="<?= htmlspecialchars($ec['emp_id']) ?>"
                    data-desig="<?= htmlspecialchars($ec['designation'] ?? '') ?>"
                    data-dept="<?= htmlspecialchars($ec['department'] ?? '') ?>"
                    data-sec="<?= htmlspecialchars($ec['section'] ?? '') ?>">
                ID: <?= htmlspecialchars($ec['emp_id']) ?> · <?= htmlspecialchars($ec['department'] ?? '') ?>
            </option>
        <?php endforeach; ?>
    </datalist>

    <!-- Employee ID Datalist -->
    <datalist id="employees-id-datalist">
        <?php foreach ($employees_cache as $ec): ?>
            <option value="<?= htmlspecialchars($ec['emp_id']) ?>"
                    data-name="<?= htmlspecialchars($ec['name']) ?>"
                    data-desig="<?= htmlspecialchars($ec['designation'] ?? '') ?>"
                    data-dept="<?= htmlspecialchars($ec['department'] ?? '') ?>"
                    data-sec="<?= htmlspecialchars($ec['section'] ?? '') ?>">
                <?= htmlspecialchars($ec['name']) ?> · <?= htmlspecialchars($ec['department'] ?? '') ?>
            </option>
        <?php endforeach; ?>
    </datalist>

    <!-- Pending Groups -->
    <div id="pending-groups-container">
        <?php if (empty($pending_groups)): ?>
            <div class="empty-state" id="pending-empty-state">
                <i class="fas fa-circle-check text-success fa-3x mb-3 d-block"></i>
                <h5 class="fw-bold text-success mb-1">All caught up!</h5>
                <p class="mb-3 text-muted">All requisition shipments are fully serialized and assigned. No units are currently pending details.</p>
                <a href="stock_in.php" class="btn btn-primary btn-sm">
                    <i class="fas fa-arrow-left me-1"></i> Back to Stock In
                </a>
            </div>
        <?php else: ?>
            <?php foreach ($pending_groups as $g_idx => $g): ?>
                <div class="pending-group-card p-3 mb-3 <?= !empty($g['is_shared_target']) ? 'pending-shared-group' : 'pending-employee-group' ?>"
                     id="pending-group-<?= htmlspecialchars(preg_replace('/[^a-zA-Z0-9_\-]/', '_', $g['requisition_id'])) ?>-<?= (int)$g['requisition_item_id'] ?>"
                     data-req-id="<?= htmlspecialchars($g['requisition_id']) ?>"
                     data-req-item-id="<?= (int)$g['requisition_item_id'] ?>"
                     data-category="<?= htmlspecialchars($g['category_name']) ?>"
                     data-short-name="<?= htmlspecialchars($g['category_short']) ?>"
                     data-next-serial="<?= (int)$g['next_serial'] ?>"
                     data-company="<?= htmlspecialchars($g['company_code']) ?>">

                    <?php if (!empty($g['is_shared_target'])): ?>
                    <div class="alert alert-primary py-2 px-3 small mb-2">
                        <strong>Shared allocation: <?= htmlspecialchars(requisition_shared_target_label($g['allocation_target'])) ?></strong><br>
                        Complete serial numbers and warranty details, then save. Ready units will appear under their Stock In category.
                    </div>
                    <?php endif; ?>
                    <!-- Group Header -->
                    <div class="d-flex flex-wrap align-items-center justify-content-between gap-2 border-bottom pb-2 mb-3">
                        <div class="d-flex align-items-center gap-2 flex-wrap">
                            <span class="badge bg-primary px-2 py-1 text-uppercase fw-bold" style="font-size:0.72rem;letter-spacing:.5px;">
                                <?= htmlspecialchars($g['category_name']) ?>
                            </span>
                            <h6 class="mb-0 fw-bold text-dark" style="font-size:0.95rem;">
                                <?= htmlspecialchars($g['brand_model']) ?>
                            </h6>
                            <?php if (!empty($g['specification'])): ?>
                                <small class="text-muted border-start ps-2" style="font-size:0.78rem;">
                                    <?= htmlspecialchars(mb_strimwidth(strip_tags($g['specification']), 0, 80, '...')) ?>
                                </small>
                            <?php endif; ?>
                        </div>
                        <div class="d-flex align-items-center gap-2 flex-wrap">
                            <?php if (!empty($g['challan_no'])): ?>
                                <span class="badge bg-light text-dark border" style="font-size:0.74rem;">
                                    <i class="fas fa-truck text-secondary me-1"></i><?= htmlspecialchars($g['challan_no']) ?>
                                </span>
                            <?php endif; ?>
                            <span class="badge bg-light text-dark border" style="font-size:0.74rem;">
                                <i class="fas fa-file-invoice text-primary me-1"></i><?= htmlspecialchars($g['requisition_id']) ?>
                            </span>
                            <span class="badge bg-warning text-dark fw-bold group-status-badge" style="font-size:0.78rem;">
                                <?= (int)$g['total_units'] ?> unit<?= (int)$g['total_units'] === 1 ? '' : 's' ?>, <?= (int)$g['pending_units'] ?> pending
                            </span>
                        </div>
                    </div>



                    <!-- Editable Units Table -->
                    <div class="table-responsive mb-3">
                        <table class="table table-sm table-bordered align-middle text-start mb-0">
                            <thead class="table-light text-center" style="font-size:0.76rem;">
                                <tr>
                                    <th style="width:36px;" class="text-center">
                                        <input type="checkbox" class="form-check-input check-all-units m-0" title="Select / Deselect All Units">
                                    </th>
                                    <th style="width:32px;">#</th>
                                    <?php if (!empty($g['is_shared_target'])): ?>
                                    <th style="width:32%;">Department / Office Target</th>
                                    <th style="width:16%;">Section / Location</th>
                                    <?php else: ?>
                                    <th style="width:13%;">Employee ID</th>
                                    <th style="width:19%;">Assigned Employee Name</th>
                                    <th style="width:16%;">Designation &amp; Department</th>
                                    <?php endif; ?>
                                    <th style="width:19%;">Hardware Serial Number (S/N) *</th>
                                    <th style="width:16%;">Purbani Serial Number</th>
                                    <th style="width:16%;" class="text-center">Action</th>
                                </tr>
                            </thead>
                            <tbody class="pending-units-tbody">
                                <?php foreach ($g['units'] as $u_idx => $u):
                                    $calc_sl = (int)$g['next_serial'] + $u_idx;
                                    if (!empty($u['purbani_serial_number']) && ($g['category_short']!=='RFLP'||strpos($u['purbani_serial_number'],$g['company_code'].'-RFLP-')===0)) {
                                        $calc_purbani_sn = $u['purbani_serial_number'];
                                        $calc_sl = !empty($u['sl_no']) ? (int)$u['sl_no'] : $calc_sl;
                                        $calc_uid = !empty($u['unique_id']) ? $u['unique_id'] : $g['category_short'];
                                    } else {
                                        $calc_uid = $g['category_short'] ?: 'GEN';
                                        $calc_purbani_sn = $g['company_code'] . '-' . $calc_uid . '-' . $calc_sl;
                                    }
                                    $emp_id_val = htmlspecialchars($u['purchased_for_user_id'] ?? ($u['assigned_employee_id'] ?? ''));
                                    $emp_name_val = htmlspecialchars($u['purchase_for_user'] ?? '');
                                    $emp_desig_val = htmlspecialchars($u['purchased_user_designation'] ?? '');
                                    $emp_dept_val = htmlspecialchars($u['purchased_user_dept'] ?? '');
                                    $emp_sec_val = htmlspecialchars($u['purchased_user_section'] ?? '');
                                    $is_draft_saved = (!empty($u['purbani_serial_number']) || !empty($u['sl_no']));
                                ?>
                                    <tr data-unit-id="<?= (int)$u['id'] ?>" data-is-draft="<?= $is_draft_saved ? '1' : '0' ?>">
                                        <td class="text-center">
                                            <input type="checkbox" class="form-check-input unit-select-check m-0" value="<?= (int)$u['id'] ?>" title="Select this unit">
                                        </td>
                                        <td class="text-center fw-bold text-muted unit-row-num" style="font-size:0.8rem;">
                                            <div><?= $u_idx + 1 ?></div>
                                            <div class="unit-draft-status-badge mt-1">
                                                <?php if ($is_draft_saved): ?>
                                                    <span class="badge badge-draft-saved" title="Draft saved in database">
                                                        <i class="fas fa-bookmark me-0.5"></i> Draft
                                                    </span>
                                                <?php else: ?>
                                                    <span class="badge badge-draft-new" title="Awaiting draft save or approval">
                                                        <i class="fas fa-clock me-0.5"></i> New
                                                    </span>
                                                <?php endif; ?>
                                            </div>
                                        </td>
                                        <?php if (!empty($g['is_shared_target'])):
                                            $shared_label = requisition_shared_target_label($g['allocation_target']);
                                            $shared_parts = preg_split('/\s+\/\s+|\s+-\s+/', $shared_label, 2);
                                        ?>
                                        <td style="background:#f0f5fc;">
                                            <div class="fw-bold text-primary" style="font-size:0.8rem;"><i class="fas fa-building me-1"></i><?= htmlspecialchars($shared_parts[0]) ?></div>
                                            <small class="text-secondary"><?= htmlspecialchars($g['company_code']) ?> · Shared asset</small>
                                            <input type="hidden" class="unit-emp-id" value="">
                                            <input type="hidden" class="unit-emp-name" value="">
                                            <input type="hidden" class="unit-emp-desig" value="">
                                            <input type="hidden" class="unit-emp-dept" value="<?= $emp_dept_val ?>">
                                            <input type="hidden" class="unit-emp-sec" value="<?= $emp_sec_val ?>">
                                        </td>
                                        <td style="background:#f8fafd;font-size:0.78rem;"><?= htmlspecialchars($shared_parts[1] ?? ($u['purchased_user_section'] ?: 'Not specified')) ?></td>
                                        <?php else: ?>
                                        
                                        <!-- Col: Employee ID -->
                                        <td>
                                            <div class="input-group input-group-sm">
                                                <span class="input-group-text bg-light text-secondary px-1.5" style="font-size:0.72rem;" title="Employee ID"><i class="fas fa-id-badge"></i></span>
                                                <input type="text" class="form-control form-control-sm unit-emp-id font-monospace fw-semibold"
                                                       list="employees-id-datalist"
                                                       value="<?= $emp_id_val ?>"
                                                       placeholder="Emp ID..."
                                                       autocomplete="off"
                                                       style="font-size:0.79rem;"
                                                       title="Enter / select Employee ID">
                                            </div>
                                        </td>

                                        <!-- Col: Assigned Employee Name -->
                                        <td>
                                            <input type="text" class="form-control form-control-sm unit-emp-name fw-medium"
                                                   value="<?= $emp_name_val ?>" placeholder="Employee name auto-filled from ID"
                                                   aria-label="Assigned Employee Name" autocomplete="off" style="font-size:0.79rem;">
                                        </td>

                                        <!-- Col: Designation & Department -->
                                        <td>
                                            <input type="text" class="form-control form-control-sm unit-emp-desig mb-1"
                                                   value="<?= $emp_desig_val ?>"
                                                   placeholder="Designation" style="font-size:0.76rem;">
                                            <input type="text" class="form-control form-control-sm unit-emp-dept"
                                                   value="<?= $emp_dept_val ?>"
                                                   placeholder="Department" style="font-size:0.76rem;">
                                            <input type="hidden" class="unit-emp-sec" value="<?= $emp_sec_val ?>">
                                        </td>
                                        <?php endif; ?>

                                        <!-- Col: Hardware Serial Number -->
                                        <td>
                                            <input type="text" class="form-control form-control-sm unit-hardware-serial font-monospace fw-semibold"
                                                   value="<?= htmlspecialchars($u['prd_serial_number'] ?? '') ?>"
                                                   placeholder="Enter Manufacturer S/N *" required style="font-size:0.82rem;">
                                        </td>

                                        <!-- Col: Purbani Serial Number -->
                                        <td>
                                            <input type="text" class="form-control form-control-sm unit-purbani-serial unit-company-tag text-center fw-bold font-monospace"
                                                   value="<?= htmlspecialchars($calc_purbani_sn) ?>"
                                                   placeholder="Purbani Serial Number" style="background:#f8fafc;font-size:0.8rem;">
                                            <input type="hidden" class="unit-unique-code" value="<?= htmlspecialchars($calc_uid) ?>">
                                            <input type="hidden" class="unit-sl-no" value="<?= (int)$calc_sl ?>">
                                        </td>

                                        <!-- Col: Action (Edit/Save Draft & Approve to Stock) -->
                                        <td class="text-center align-middle">
                                            <div class="d-flex justify-content-center align-items-center gap-1">
                                                <button type="button" class="btn btn-xs btn-outline-primary btn-save-row" title="Save draft changes for this row" style="white-space:nowrap;">
                                                    <i class="fas fa-save me-1"></i>Save
                                                </button>
                                                <button type="button" class="btn btn-xs btn-success btn-approve-row" title="Approve unit and move to Stock In" style="white-space:nowrap;">
                                                    <i class="fas fa-check-circle me-1"></i>Approve
                                                </button>
                                            </div>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>

                    <!-- Action Bar -->
                    <div class="d-flex justify-content-between align-items-center bg-light p-2 rounded-2 border">
                        <div class="group-msg-box" style="font-size:0.8rem;"></div>
                        <div class="d-flex align-items-center gap-2">
                            <button type="button" class="btn btn-sm btn-outline-primary px-3 fw-semibold btn-save-drafts-group" title="Save draft values for selected units">
                                <i class="fas fa-save me-1"></i> Save Selected Drafts
                            </button>
                            <button type="button" class="btn btn-sm btn-success px-3 fw-bold btn-save-group" title="Approve selected units and push to active Stock In">
                                <i class="fas fa-check-circle me-1"></i> <span class="btn-save-label">Approve Selected to Stock</span>
                            </button>
                        </div>
                    </div>
                </div>
            <?php endforeach; ?>
        <?php endif; ?>
    </div>

</div><!-- /col -->
</div><!-- /row -->
</div><!-- /container-fluid -->

<script src="https://code.jquery.com/jquery-3.6.0.min.js"></script>
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
<script>
$(document).ready(function () {

    function escapeHtml(text) {
        if (!text) return '';
        return String(text)
            .replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;')
            .replace(/"/g, '&quot;').replace(/'/g, '&#039;');
    }

    function showToast(message, type) {
        type = type || 'success';
        var bgClass = type === 'success' ? 'bg-success text-white'
            : (type === 'danger' || type === 'error' ? 'bg-danger text-white' : 'bg-primary text-white');
        var iconClass = type === 'success' ? 'fa-check-circle' : 'fa-exclamation-triangle';
        var $c = $('.toast-container');
        if (!$c.length) {
            $('body').append('<div class="toast-container position-fixed top-0 end-0 p-3" style="z-index:9999;margin-top:15px;margin-right:15px;"></div>');
            $c = $('.toast-container');
        }
        var id  = 'toast-' + Date.now();
        var html = '<div id="' + id + '" class="toast align-items-center ' + bgClass + ' border-0 shadow-lg fade show" role="alert" data-bs-delay="4000">' +
            '<div class="d-flex align-items-center py-2 px-3">' +
                '<i class="fas ' + iconClass + ' me-2 fs-5"></i>' +
                '<div class="flex-grow-1" style="font-size:.88rem;font-weight:500;">' + escapeHtml(message) + '</div>' +
                '<button type="button" class="btn-close btn-close-white ms-2" data-bs-dismiss="toast"></button>' +
            '</div></div>';
        $c.append(html);
        var el = document.getElementById(id);
        if (typeof bootstrap !== 'undefined' && bootstrap.Toast) {
            new bootstrap.Toast(el, { delay: 4000, autohide: true }).show();
        } else {
            setTimeout(function () { $('#' + id).fadeOut(400, function () { $(this).remove(); }); }, 4000);
        }
    }

    // ── Paste serials into rows ──────────────────────────────────────────────
    $(document).on('click', '.btn-apply-paste', function () {
        var $card = $(this).closest('.pending-group-card');
        var raw   = $card.find('.paste-serials-input').val();
        if (!raw || !raw.trim()) { alert('Please paste hardware serial numbers into the textarea first.'); return; }
        var lines  = raw.split(/\r?\n/).map(function (s) { return s.trim(); }).filter(Boolean);
        var $rows  = $card.find('.unit-hardware-serial');
        if (!lines.length) { alert('No serial numbers detected.'); return; }
        lines.forEach(function (sn, i) { if (i < $rows.length) $($rows[i]).val(sn).removeClass('is-invalid'); });
        var msg = lines.length < $rows.length
            ? '<span class="text-warning fw-semibold"><i class="fas fa-info-circle me-1"></i>Pasted ' + lines.length + ' serials for ' + $rows.length + ' units (' + ($rows.length - lines.length) + ' remaining).</span>'
            : '<span class="text-success fw-semibold"><i class="fas fa-check-circle me-1"></i>Applied ' + $rows.length + ' serial numbers.</span>';
        $card.find('.group-msg-box').html(msg);
    });

    // In-memory employee dictionaries for instantaneous dynamic auto-fill
    var employeesCache = <?= json_encode($employees_cache) ?>;
    var empMapById = {};
    var empMapByName = {};
    employeesCache.forEach(function (e) {
        if (e.emp_id) empMapById[String(e.emp_id).toLowerCase()] = e;
        if (e.name) empMapByName[String(e.name).toLowerCase()] = e;
    });

    function populateEmployeeFields($container, empData) {
        if (!empData) return;
        $container.find('.unit-emp-id').val(empData.emp_id || '').removeClass('is-invalid');
        var $names = $container.find('.unit-emp-name');
        $names.each(function () {
            var select = this;
            if (select.tagName !== 'SELECT') {
                select.value = empData.name || '';
                return;
            }
            var option = Array.from(select.options).find(function(o) { return String(o.dataset.employeeId || '') === String(empData.emp_id || '') && o.value === (empData.name || ''); });
            if (!option && empData.name) {
                option = new Option(empData.name + ' (' + (empData.emp_id || '') + ')', empData.name);
                option.dataset.employeeId = empData.emp_id || '';
                select.add(option);
            }
            if (option) option.selected = true; else select.value = '';
        }).removeClass('is-invalid');
        $container.find('.unit-emp-desig').val(empData.designation || '');
        $container.find('.unit-emp-dept').val(empData.department || '');
        $container.find('.unit-emp-sec').val(empData.section || '');
    }

    // ── Employee ID dynamic change / input ──────────────────────────────────
    $(document).on('input change', '.unit-emp-id', function (e) {
        var $input = $(this);
        var val = $input.val().trim();
        var $tr = $input.closest('tr');

        if (!val) {
            return;
        }

        var key = val.toLowerCase();
        // 1. Direct in-memory lookup
        if (empMapById[key]) {
            populateEmployeeFields($tr, empMapById[key]);
            return;
        }

        // 2. Lookup in ID datalist
        var $opt = $('#employees-id-datalist option').filter(function () {
            return $(this).val().toLowerCase() === key;
        });
        if ($opt.length) {
            $tr.find('.unit-emp-name').val($opt.data('name') || '');
            $tr.find('.unit-emp-desig').val($opt.data('desig') || '');
            $tr.find('.unit-emp-dept').val($opt.data('dept') || '');
            $tr.find('.unit-emp-sec').val($opt.data('sec') || '');
            return;
        }

        // 3. Fallback AJAX lookup for newly registered employees
        if (e.type === 'change' || val.length >= 4) {
            $.ajax({
                url: 'pending_details.php?action=get_employee',
                type: 'GET',
                data: { emp_id: val },
                dataType: 'json',
                success: function (res) {
                    if (res.status === 'success' && res.employee) {
                        populateEmployeeFields($tr, res.employee);
                        empMapById[String(res.employee.emp_id).toLowerCase()] = res.employee;
                        if (res.employee.name) {
                            empMapByName[String(res.employee.name).toLowerCase()] = res.employee;
                        }
                    }
                }
            });
        }
    });

    // ── Quick employee dropdown click ────────────────────────────────────────
    $(document).on('click', '.employee-quick-dropdown a', function (e) {
        e.preventDefault();
        var $a = $(this), $tr = $a.closest('tr');
        populateEmployeeFields($tr, {
            emp_id: $a.data('id'),
            name: $a.data('name'),
            designation: $a.data('desig'),
            department: $a.data('dept'),
            section: $a.data('sec')
        });
    });

    // ── Employee Name datalist change / input ────────────────────────────────
    $(document).on('input change', '.unit-emp-name', function () {
        var val = $(this).val().trim(), $tr = $(this).closest('tr');
        if (!val) {
            $tr.find('.unit-emp-id, .unit-emp-desig, .unit-emp-dept, .unit-emp-sec').val('');
            return;
        }
        var selectedId = $(this).find('option:selected').attr('data-employee-id');
        if (selectedId && empMapById[String(selectedId).toLowerCase()]) {
            populateEmployeeFields($tr, empMapById[String(selectedId).toLowerCase()]);
            return;
        }
        var key = val.toLowerCase();

        // 1. Direct in-memory lookup by name
        if (empMapByName[key]) {
            populateEmployeeFields($tr, empMapByName[key]);
            return;
        }

        // 2. Lookup in name datalist
        var $opt = $('#employees-datalist option').filter(function () {
            return $(this).val().toLowerCase() === key;
        });
        if ($opt.length) {
            $tr.find('.unit-emp-id').val($opt.data('id') || '');
            $tr.find('.unit-emp-desig').val($opt.data('desig') || '');
            $tr.find('.unit-emp-dept').val($opt.data('dept') || '');
            $tr.find('.unit-emp-sec').val($opt.data('sec') || '');
        }
    });

    // ── Quick Assign Employee to All Units in this Line ─────────────────────
    $(document).on('click', '.btn-apply-group-emp', function () {
        var $card = $(this).closest('.pending-group-card');
        var inputVal = $card.find('.group-emp-assign-input').val().trim();
        if (!inputVal) {
            alert('Please enter or select an Employee ID or Name to assign to all units.');
            $card.find('.group-emp-assign-input').focus();
            return;
        }

        function applyToGroup(emp) {
            var $rows = $card.find('.pending-units-tbody tr');
            $rows.each(function () {
                populateEmployeeFields($(this), emp);
            });
            var count = $rows.length;
            $card.find('.group-msg-box').html(
                '<span class="text-success fw-semibold"><i class="fas fa-check-circle me-1"></i>Assigned <strong>' + escapeHtml(emp.name) + '</strong> (ID: ' + escapeHtml(emp.emp_id) + ') to all ' + count + ' units.</span>'
            );
            showToast('Assigned ' + emp.name + ' (ID: ' + emp.emp_id + ') to all ' + count + ' units', 'success');
        }

        var key = inputVal.toLowerCase();
        if (empMapById[key]) {
            applyToGroup(empMapById[key]);
        } else if (empMapByName[key]) {
            applyToGroup(empMapByName[key]);
        } else {
            var $optId = $('#employees-id-datalist option').filter(function () {
                return $(this).val().toLowerCase() === key;
            });
            if ($optId.length) {
                applyToGroup({
                    emp_id: $optId.val(),
                    name: $optId.data('name'),
                    designation: $optId.data('desig'),
                    department: $optId.data('dept'),
                    section: $optId.data('sec')
                });
                return;
            }

            var $optName = $('#employees-datalist option').filter(function () {
                return $(this).val().toLowerCase() === key;
            });
            if ($optName.length) {
                applyToGroup({
                    emp_id: $optName.data('id'),
                    name: $optName.val(),
                    designation: $optName.data('desig'),
                    department: $optName.data('dept'),
                    section: $optName.data('sec')
                });
                return;
            }

            // Fallback AJAX lookup
            $.ajax({
                url: 'pending_details.php?action=get_employee',
                type: 'GET',
                data: { emp_id: inputVal },
                dataType: 'json',
                success: function (res) {
                    if (res.status === 'success' && res.employee) {
                        applyToGroup(res.employee);
                        empMapById[String(res.employee.emp_id).toLowerCase()] = res.employee;
                    } else {
                        alert('Employee not found for: ' + inputVal);
                    }
                },
                error: function () {
                    alert('Could not lookup employee.');
                }
            });
        }
    });

    // ── Live sync unique code and sl_no if Purbani Serial Number is edited ──
    $(document).on('input change', '.unit-purbani-serial', function () {
        var val = $(this).val().trim();
        var $tr = $(this).closest('tr');
        var parts = val.split('-');
        if (parts.length >= 3) {
            var sl = parts[parts.length - 1];
            var code = parts[parts.length - 2];
            if (!isNaN(parseInt(sl, 10))) {
                $tr.find('.unit-sl-no').val(parseInt(sl, 10));
            }
            if (code) {
                $tr.find('.unit-unique-code').val(code);
            }
        }
    });

    // ── Checkbox Selection State & Card Helpers ─────────────────────────────
    function updateCardSelectionState($card) {
        var $allChecks = $card.find('.pending-units-tbody .unit-select-check');
        var total = $allChecks.length;
        var checkedCount = $allChecks.filter(':checked').length;
        var $checkAll = $card.find('.check-all-units');
        var $saveBtn = $card.find('.btn-save-group');
        var $saveLabel = $saveBtn.find('.btn-save-label');

        if (checkedCount === total && total > 0) {
            $checkAll.prop('checked', true).prop('indeterminate', false);
            $saveLabel.text('Save All Units for this Line');
        } else if (checkedCount === 0) {
            $checkAll.prop('checked', false).prop('indeterminate', false);
            $saveLabel.text('Save Selected Units');
        } else {
            $checkAll.prop('checked', false).prop('indeterminate', true);
            if (checkedCount === 1) {
                $saveLabel.text('Save Selected Unit (1)');
            } else {
                $saveLabel.text('Save Selected Units (' + checkedCount + ')');
            }
        }

        $allChecks.each(function () {
            var $tr = $(this).closest('tr');
            if ($(this).is(':checked')) {
                $tr.addClass('table-active');
            } else {
                $tr.removeClass('table-active');
            }
        });
    }

    function updateGlobalPendingCounts() {
        var remainingUnits = $('#pending-groups-container .pending-units-tbody tr').length;
        var remainingLines = $('#pending-groups-container .pending-group-card').length;
        $('#pending-header-badge').text(
            remainingLines + ' line' + (remainingLines === 1 ? '' : 's') + ' · ' +
            remainingUnits + ' unit' + (remainingUnits === 1 ? '' : 's') + ' pending'
        );
        if (remainingLines === 0 || remainingUnits === 0) {
            $('#pending-groups-container').html(
                '<div class="empty-state" id="pending-empty-state">' +
                '<i class="fas fa-circle-check text-success fa-3x mb-3 d-block"></i>' +
                '<h5 class="fw-bold text-success mb-1">All caught up!</h5>' +
                '<p class="mb-3 text-muted">All requisition shipments are fully serialized and assigned.</p>' +
                '<a href="stock_in.php" class="btn btn-primary btn-sm"><i class="fas fa-arrow-left me-1"></i>Back to Stock In</a>' +
                '</div>'
            );
            $('#pending-header-badge').text('0 lines · 0 units pending');
        }
        updateFilterCounts();
    }

    function updateFilterCounts() {
        var totalUnits = 0;
        var draftUnits = 0;
        var pendingUnits = 0;

        $('.pending-group-card').each(function () {
            var $card = $(this);
            var $rows = $card.find('.pending-units-tbody tr');
            var cardDrafts = 0;
            var cardPending = 0;

            $rows.each(function () {
                var isDraft = $(this).attr('data-is-draft') === '1';
                if (isDraft) {
                    draftUnits++;
                    cardDrafts++;
                } else {
                    pendingUnits++;
                    cardPending++;
                }
                totalUnits++;
            });

            var $cardDraftBadge = $card.find('.group-draft-badge');
            if (cardDrafts > 0) {
                if ($cardDraftBadge.length === 0) {
                    $card.find('.group-status-badge').before(
                        '<span class="badge badge-draft-saved group-draft-badge me-1" style="font-size:0.74rem;">' +
                        '<i class="fas fa-bookmark me-1"></i>' + cardDrafts + ' draft' + (cardDrafts === 1 ? '' : 's') + '</span>'
                    );
                } else {
                    $cardDraftBadge.html('<i class="fas fa-bookmark me-1"></i>' + cardDrafts + ' draft' + (cardDrafts === 1 ? '' : 's')).show();
                }
            } else if ($cardDraftBadge.length > 0) {
                $cardDraftBadge.hide();
            }
        });

        $('#global-count-all').text(totalUnits);
        $('#global-count-draft').text(draftUnits);
        $('#global-count-pending').text(pendingUnits);
    }

    // Filter switching
    $(document).on('click', '.btn-global-filter', function () {
        $('.btn-global-filter').removeClass('active');
        $(this).addClass('active');
        applyFilter($(this).data('filter'));
    });

    function applyFilter(filter) {
        if (!filter) filter = $('.btn-global-filter.active').data('filter') || 'all';

        var visibleCards = 0;

        $('.pending-group-card').each(function () {
            var $card = $(this);
            var $rows = $card.find('.pending-units-tbody tr');
            var visibleInCard = 0;

            $rows.each(function () {
                var $row = $(this);
                var isDraft = $row.attr('data-is-draft') === '1';

                if (filter === 'all') {
                    $row.show();
                    visibleInCard++;
                } else if (filter === 'draft') {
                    if (isDraft) {
                        $row.show();
                        visibleInCard++;
                    } else {
                        $row.hide();
                    }
                } else if (filter === 'pending') {
                    if (!isDraft) {
                        $row.show();
                        visibleInCard++;
                    } else {
                        $row.hide();
                    }
                }
            });

            if (visibleInCard > 0) {
                $card.show();
                visibleCards++;
            } else {
                $card.hide();
            }
        });

        var label = filter === 'all' ? 'all' : (filter === 'draft' ? 'draft saved' : 'awaiting details');
        var count = filter === 'all' ? $('#global-count-all').text() : (filter === 'draft' ? $('#global-count-draft').text() : $('#global-count-pending').text());
        $('#filter-status-hint').html('Showing <strong>' + count + '</strong> ' + label + ' units across ' + visibleCards + ' lines');
    }

    // Toggle select all in a card
    $(document).on('change', '.check-all-units', function () {
        var isChecked = $(this).is(':checked');
        var $card = $(this).closest('.pending-group-card');
        $card.find('.pending-units-tbody .unit-select-check').prop('checked', isChecked);
        updateCardSelectionState($card);
    });

    // Individual checkbox toggle
    $(document).on('change', '.unit-select-check', function () {
        var $card = $(this).closest('.pending-group-card');
        updateCardSelectionState($card);
    });

    // ── Helper: Extract unit data from row ───────────────────────────────────
    function getUnitDataFromRow($tr) {
        var unitId = $tr.data('unit-id');
        var sn     = $tr.find('.unit-hardware-serial').val().trim();
        var purbaniSn = ($tr.find('.unit-purbani-serial').length ? $tr.find('.unit-purbani-serial').val() : $tr.find('.unit-company-tag').val()).trim();
        var uniqCode = $tr.find('.unit-unique-code').val().trim();
        var slNo = $tr.find('.unit-sl-no').val().trim();

        if ((!slNo || !uniqCode) && purbaniSn) {
            var pParts = purbaniSn.split('-');
            if (pParts.length >= 3) {
                if (!slNo && !isNaN(parseInt(pParts[pParts.length - 1], 10))) {
                    slNo = parseInt(pParts[pParts.length - 1], 10);
                }
                if (!uniqCode && pParts[pParts.length - 2]) {
                    uniqCode = pParts[pParts.length - 2];
                }
            }
        }

        var empId = $tr.find('.unit-emp-id').val().trim();
        var empName = $tr.find('.unit-emp-name').val().trim();

        return {
            id: unitId,
            prd_serial_number:          sn,
            purbani_serial_number:      purbaniSn,
            unique_id:                  uniqCode,
            sl_no:                      slNo,
            purchase_for_user:          empName,
            purchased_for_user_id:      empId,
            assigned_employee_id:       null,
            purchased_user_designation: $tr.find('.unit-emp-desig').val().trim(),
            purchased_user_dept:        $tr.find('.unit-emp-dept').val().trim(),
            purchased_user_section:     $tr.find('.unit-emp-sec').val().trim()
        };
    }

    // ── Row-Level: Save Draft ────────────────────────────────────────────────
    $(document).on('click', '.btn-save-row', function () {
        var $btn = $(this);
        var $tr = $btn.closest('tr');
        var unitData = getUnitDataFromRow($tr);
        var originalHtml = $btn.html();

        $btn.prop('disabled', true).html('<i class="fas fa-spinner fa-spin"></i>');

        $.ajax({
            url: 'pending_details.php?action=save_draft_units',
            type: 'POST',
            contentType: 'application/json',
            data: JSON.stringify({ units: [unitData] }),
            dataType: 'json',
            success: function (resp) {
                $btn.prop('disabled', false);
                if (resp.status === 'success') {
                    showToast(resp.message, 'success');
                    $btn.html('<i class="fas fa-check text-success me-1"></i>Saved');
                    $tr.addClass('row-saved-highlight');
                    $tr.attr('data-is-draft', '1');
                    $tr.find('.unit-draft-status-badge').html(
                        '<span class="badge badge-draft-saved" title="Draft saved in database">' +
                        '<i class="fas fa-bookmark me-0.5"></i> Draft</span>'
                    );
                    updateFilterCounts();
                    applyFilter();
                    setTimeout(function () {
                        $tr.removeClass('row-saved-highlight');
                        $btn.html(originalHtml);
                    }, 2000);
                } else {
                    $btn.html(originalHtml);
                    showToast(resp.message || 'Error saving draft', 'error');
                }
            },
            error: function () {
                $btn.prop('disabled', false).html(originalHtml);
                showToast('Network error while saving draft', 'error');
            }
        });
    });

    // ── Row-Level: Approve & Move to Stock ────────────────────────────────────
    $(document).on('click', '.btn-approve-row', function () {
        var $btn = $(this);
        var $tr = $btn.closest('tr');
        var $card = $tr.closest('.pending-group-card');
        var rowNum = $tr.find('.unit-row-num').text().trim() || '1';
        var sn = $tr.find('.unit-hardware-serial').val().trim();

        if (!sn) {
            $tr.find('.unit-hardware-serial').addClass('is-invalid').focus();
            showToast('Hardware S/N is required to approve unit #' + rowNum, 'error');
            return;
        }
        $tr.find('.unit-hardware-serial').removeClass('is-invalid');

        var unitData = getUnitDataFromRow($tr);
        var originalHtml = $btn.html();

        $btn.prop('disabled', true).html('<i class="fas fa-spinner fa-spin"></i>');

        $.ajax({
            url: 'pending_details.php?action=approve_units',
            type: 'POST',
            contentType: 'application/json',
            data: JSON.stringify({ units: [unitData] }),
            dataType: 'json',
            success: function (resp) {
                if (resp.status === 'success') {
                    showToast(resp.message, 'success');
                    var totalRowsBefore = $card.find('.pending-units-tbody tr').length;
                    var remainingCount = totalRowsBefore - 1;

                    if (remainingCount <= 0) {
                        $card.find('.group-status-badge')
                            .removeClass('bg-warning text-dark').addClass('bg-success text-white')
                            .html('<i class="fas fa-check me-1"></i>All units completed');
                        $card.addClass('border-success').css('background', '#f0fdf4');
                        setTimeout(function () {
                            $card.slideUp(500, function () {
                                $(this).remove();
                                updateGlobalPendingCounts();
                            });
                        }, 1200);
                    } else {
                        $tr.addClass('table-success').fadeOut(400, function () {
                            $(this).remove();
                            $card.find('.pending-units-tbody tr').each(function (i) {
                                $(this).find('.unit-row-num').text(i + 1);
                            });
                            $card.find('.group-status-badge').html(remainingCount + ' pending');
                            updateCardSelectionState($card);
                            updateGlobalPendingCounts();
                        });
                    }
                } else {
                    $btn.prop('disabled', false).html(originalHtml);
                    showToast(resp.message || 'Error approving unit', 'error');
                    $tr.find('.unit-hardware-serial').addClass('is-invalid').focus();
                }
            },
            error: function () {
                $btn.prop('disabled', false).html(originalHtml);
                showToast('Network error while approving unit', 'error');
            }
        });
    });

    // ── Group Action: Save Selected Drafts ───────────────────────────────────
    $(document).on('click', '.btn-save-drafts-group', function () {
        var $btn = $(this);
        var $card = $btn.closest('.pending-group-card');
        var $checkedRows = $card.find('.pending-units-tbody tr').filter(function () {
            var $cb = $(this).find('.unit-select-check');
            return $cb.length === 0 || $cb.is(':checked');
        });
        var $msgBox = $card.find('.group-msg-box');

        if ($checkedRows.length === 0) {
            $msgBox.html('<span class="text-danger fw-semibold"><i class="fas fa-exclamation-circle me-1"></i>Please select at least one unit checkbox to save drafts.</span>');
            return;
        }

        var units = [];
        $checkedRows.each(function () {
            units.push(getUnitDataFromRow($(this)));
        });

        var originalHtml = $btn.html();
        $btn.prop('disabled', true).html('<i class="fas fa-spinner fa-spin me-1"></i>Saving Drafts...');
        $msgBox.html('<span class="text-muted"><i class="fas fa-spinner fa-spin me-1"></i>Saving drafts...</span>');

        $.ajax({
            url: 'pending_details.php?action=save_draft_units',
            type: 'POST',
            contentType: 'application/json',
            data: JSON.stringify({ units: units }),
            dataType: 'json',
            success: function (resp) {
                $btn.prop('disabled', false).html(originalHtml);
                if (resp.status === 'success') {
                    showToast(resp.message, 'success');
                    $msgBox.html('<span class="text-success fw-bold"><i class="fas fa-check-circle me-1"></i>' + escapeHtml(resp.message) + '</span>');
                    $checkedRows.addClass('row-saved-highlight');
                    $checkedRows.attr('data-is-draft', '1');
                    $checkedRows.find('.unit-draft-status-badge').html(
                        '<span class="badge badge-draft-saved" title="Draft saved in database">' +
                        '<i class="fas fa-bookmark me-0.5"></i> Draft</span>'
                    );
                    updateFilterCounts();
                    applyFilter();
                    setTimeout(function () {
                        $checkedRows.removeClass('row-saved-highlight');
                    }, 2000);
                } else {
                    $msgBox.html('<span class="text-danger fw-bold"><i class="fas fa-exclamation-triangle me-1"></i>' + escapeHtml(resp.message) + '</span>');
                }
            },
            error: function () {
                $btn.prop('disabled', false).html(originalHtml);
                $msgBox.html('<span class="text-danger fw-bold"><i class="fas fa-exclamation-triangle me-1"></i>Network error while saving drafts.</span>');
            }
        });
    });

    // ── Group Action: Approve Selected to Stock ──────────────────────────────
    $(document).on('click', '.btn-save-group', function () {
        var $btn    = $(this);
        var $card   = $btn.closest('.pending-group-card');
        var $msgBox = $card.find('.group-msg-box');

        var $checkedRows = $card.find('.pending-units-tbody tr').filter(function () {
            var $cb = $(this).find('.unit-select-check');
            return $cb.length === 0 || $cb.is(':checked');
        });

        if ($checkedRows.length === 0) {
            $msgBox.html('<span class="text-danger fw-semibold"><i class="fas fa-exclamation-circle me-1"></i>Please select at least one unit checkbox to stock in.</span>');
            return;
        }

        var units       = [];
        var hasError    = false;
        var serialsList = [];

        $checkedRows.each(function (idx) {
            var $tr    = $(this);
            var rowNum = $tr.find('.unit-row-num').text().trim() || (idx + 1);
            var sn     = $tr.find('.unit-hardware-serial').val().trim();

            if (!sn) {
                $tr.find('.unit-hardware-serial').addClass('is-invalid').focus();
                $msgBox.html('<span class="text-danger fw-semibold"><i class="fas fa-exclamation-triangle me-1"></i>Hardware S/N is required on unit #' + rowNum + '</span>');
                hasError = true;
                return false;
            }
            $tr.find('.unit-hardware-serial').removeClass('is-invalid');

            if (serialsList.indexOf(sn.toLowerCase()) !== -1) {
                $tr.find('.unit-hardware-serial').addClass('is-invalid').focus();
                $msgBox.html('<span class="text-danger fw-semibold"><i class="fas fa-exclamation-triangle me-1"></i>Duplicate serial "' + escapeHtml(sn) + '" on unit #' + rowNum + '</span>');
                hasError = true;
                return false;
            }
            serialsList.push(sn.toLowerCase());

            units.push(getUnitDataFromRow($tr));
        });

        if (hasError || !units.length) return;

        var originalHtml = $btn.html();
        $btn.prop('disabled', true).html('<i class="fas fa-spinner fa-spin me-1"></i>Approving...');
        $msgBox.html('<span class="text-muted"><i class="fas fa-spinner fa-spin me-1"></i>Validating and approving...</span>');

        $.ajax({
            url:         'pending_details.php?action=approve_units',
            type:        'POST',
            contentType: 'application/json',
            data:        JSON.stringify({ units: units }),
            dataType:    'json',
            success: function (resp) {
                $btn.prop('disabled', false).html(originalHtml);
                if (resp.status === 'success') {
                    showToast(resp.message, 'success');
                    $msgBox.html('<span class="text-success fw-bold"><i class="fas fa-check-circle me-1"></i>' + escapeHtml(resp.message) + '</span>');

                    var totalRowsBefore = $card.find('.pending-units-tbody tr').length;
                    var savedCount = units.length;
                    var remainingCount = totalRowsBefore - savedCount;

                    if (remainingCount <= 0) {
                        $card.find('.group-status-badge')
                            .removeClass('bg-warning text-dark').addClass('bg-success text-white')
                            .html('<i class="fas fa-check me-1"></i>' + totalRowsBefore + ' units completed');
                        $card.addClass('border-success').css('background', '#f0fdf4');
                        setTimeout(function () {
                            $card.slideUp(500, function () {
                                $(this).remove();
                                updateGlobalPendingCounts();
                            });
                        }, 1200);
                    } else {
                        $checkedRows.addClass('table-success').fadeOut(400, function () {
                            $(this).remove();
                            $card.find('.pending-units-tbody tr').each(function (i) {
                                $(this).find('.unit-row-num').text(i + 1);
                            });
                            $card.find('.group-status-badge').html(remainingCount + ' pending');
                            updateCardSelectionState($card);
                            updateGlobalPendingCounts();
                        });
                    }
                } else {
                    updateCardSelectionState($card);
                    $msgBox.html('<span class="text-danger fw-bold"><i class="fas fa-exclamation-triangle me-1"></i>' + escapeHtml(resp.message) + '</span>');
                    var m = (resp.message || '').match(/Row #(\d+)/i);
                    if (m && m[1]) {
                        var errIdx = parseInt(m[1], 10) - 1;
                        if (errIdx >= 0 && errIdx < $checkedRows.length) {
                            $checkedRows.eq(errIdx).find('.unit-hardware-serial').addClass('is-invalid').focus();
                        }
                    }
                }
            },
            error: function () {
                $btn.prop('disabled', false).html(originalHtml);
                updateCardSelectionState($card);
                $msgBox.html('<span class="text-danger fw-bold"><i class="fas fa-exclamation-triangle me-1"></i>Network error. Please try again.</span>');
            }
        });
    });

    // Initial selection state on page load (unchecked by default)
    $('.pending-group-card').each(function () {
        updateCardSelectionState($(this));
    });
    updateFilterCounts();

    // ── Refresh button ───────────────────────────────────────────────────────
    $('#btn-refresh-pending').on('click', function () {
        $(this).find('i').addClass('fa-spin');
        window.location.reload();
    });

});
</script>
</body>
</html>
