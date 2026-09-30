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
        FROM stock_in s
        LEFT JOIN products p ON s.product_id = p.id
        WHERE (s.requisition_id IS NOT NULL AND s.requisition_id != '')
          {$p_comp_filter}
        GROUP BY s.requisition_id, s.requisition_item_id, s.brand_model, s.specification, s.product_id, s.company_code, p.category
        HAVING pending_units > 0
        ORDER BY s.id DESC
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
              " . ($pg['requisition_item_id'] ? 'AND requisition_item_id = :item_id' : 'AND brand_model = :brand') . '
            ORDER BY id ASC
        ';
        $u_p = [':req_id' => $pg['requisition_id']];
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
    </style>
</head>
<body>
<div class="container-fluid p-0">
<div class="row g-0">

<?php include 'sidebar.php'; ?>

<div class="col-md-9 col-lg-10 p-3" style="height: 100vh; overflow-y: auto;">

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
                From Requisition, Details Pending
            </h4>
            <p class="page-subtitle">Units received from approved requisitions — fill in hardware serial numbers, Purbani serial numbers, and employee assignments.</p>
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
                <div class="pending-group-card p-3 mb-3"
                     id="pending-group-<?= htmlspecialchars(preg_replace('/[^a-zA-Z0-9_\-]/', '_', $g['requisition_id'])) ?>-<?= (int)$g['requisition_item_id'] ?>"
                     data-req-id="<?= htmlspecialchars($g['requisition_id']) ?>"
                     data-req-item-id="<?= (int)$g['requisition_item_id'] ?>"
                     data-category="<?= htmlspecialchars($g['category_name']) ?>"
                     data-short-name="<?= htmlspecialchars($g['category_short']) ?>"
                     data-next-serial="<?= (int)$g['next_serial'] ?>"
                     data-company="<?= htmlspecialchars($g['company_code']) ?>">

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

                    <!-- Line-Level Tools: Bulk Paste Serials & Quick Employee Assignment -->
                    <div class="row g-2 mb-3">
                        <div class="col-md-7">
                            <div class="bulk-paste-bar p-2.5 bg-light rounded-2 border h-100">
                                <div class="d-flex justify-content-between align-items-center mb-1">
                                    <span class="fw-semibold text-secondary" style="font-size:0.78rem;">
                                        <i class="fas fa-barcode text-primary me-1"></i> Paste Hardware Serials (one per line):
                                    </span>
                                    <button type="button" class="btn btn-sm btn-primary py-0 px-2 btn-apply-paste" style="font-size:0.75rem;font-weight:600;">
                                        <i class="fas fa-arrow-down me-1"></i> Distribute into Rows
                                    </button>
                                </div>
                                <textarea class="form-control form-control-sm paste-serials-input font-monospace" rows="2" style="font-size:0.8rem;" placeholder="Paste serial numbers here:
SN100234
SN100235"></textarea>
                            </div>
                        </div>
                        <div class="col-md-5">
                            <div class="p-2.5 bg-light rounded-2 border h-100 d-flex flex-column justify-content-between">
                                <div>
                                    <div class="d-flex justify-content-between align-items-center mb-1">
                                        <span class="fw-semibold text-secondary" style="font-size:0.78rem;">
                                            <i class="fas fa-user-plus text-success me-1"></i> Quick Assign Employee (All Units in Line):
                                        </span>
                                    </div>
                                    <div class="input-group input-group-sm mb-1">
                                        <span class="input-group-text bg-white text-muted px-2" style="font-size:0.75rem;"><i class="fas fa-id-badge"></i></span>
                                        <input type="text" class="form-control form-control-sm group-emp-assign-input font-monospace"
                                               list="employees-id-datalist"
                                               placeholder="Type Emp ID or Name..." style="font-size:0.8rem;">
                                        <button type="button" class="btn btn-sm btn-success px-2.5 btn-apply-group-emp fw-semibold" style="font-size:0.75rem;">
                                            <i class="fas fa-users me-1"></i> Apply to All
                                        </button>
                                    </div>
                                </div>
                                <div class="text-muted small" style="font-size:0.72rem;">
                                    <i class="fas fa-info-circle me-1 text-primary"></i> Applies Emp ID, Name, Designation &amp; Dept across all units of this line dynamically.
                                </div>
                            </div>
                        </div>
                    </div>

                    <!-- Editable Units Table -->
                    <div class="table-responsive mb-3">
                        <table class="table table-sm table-bordered align-middle text-start mb-0">
                            <thead class="table-light text-center" style="font-size:0.76rem;">
                                <tr>
                                    <th style="width:3%;">#</th>
                                    <th style="width:13%;">Employee ID</th>
                                    <th style="width:20%;">Assigned Employee Name</th>
                                    <th style="width:17%;">Designation &amp; Department</th>
                                    <th style="width:20%;">Hardware Serial Number (S/N) *</th>
                                    <th style="width:15%;">Purbani Serial Number</th>
                                    <th style="width:12%;">Warranty</th>
                                </tr>
                            </thead>
                            <tbody class="pending-units-tbody">
                                <?php foreach ($g['units'] as $u_idx => $u):
                                    $calc_sl = (int)$g['next_serial'] + $u_idx;
                                    if (!empty($u['purbani_serial_number'])) {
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
                                ?>
                                    <tr data-unit-id="<?= (int)$u['id'] ?>">
                                        <td class="text-center fw-bold text-muted" style="font-size:0.8rem;"><?= $u_idx + 1 ?></td>
                                        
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
                                            <div class="input-group input-group-sm">
                                                <input type="text" class="form-control form-control-sm unit-emp-name fw-medium"
                                                       list="employees-datalist"
                                                       value="<?= $emp_name_val ?>"
                                                       placeholder="Select / Type Employee..."
                                                       autocomplete="off"
                                                       data-prev="<?= $emp_name_val ?>"
                                                       style="font-size:0.79rem;">
                                                <button class="btn btn-outline-secondary dropdown-toggle px-1.5" type="button"
                                                        data-bs-toggle="dropdown" aria-expanded="false" title="Quick pick employee"></button>
                                                <ul class="dropdown-menu dropdown-menu-end shadow-sm employee-quick-dropdown" style="max-height:260px;overflow-y:auto;min-width:280px;">
                                                    <?php foreach ($employees_cache as $ec): ?>
                                                        <li><a class="dropdown-item py-1.5 px-3" href="#"
                                                               data-name="<?= htmlspecialchars($ec['name']) ?>"
                                                               data-id="<?= htmlspecialchars($ec['emp_id']) ?>"
                                                               data-desig="<?= htmlspecialchars($ec['designation'] ?? '') ?>"
                                                               data-dept="<?= htmlspecialchars($ec['department'] ?? '') ?>"
                                                               data-sec="<?= htmlspecialchars($ec['section'] ?? '') ?>">
                                                            <div class="d-flex align-items-center justify-content-between">
                                                                <strong style="font-size:0.82rem;"><?= htmlspecialchars($ec['name']) ?></strong>
                                                                <span class="badge bg-primary-subtle text-primary border border-primary-subtle font-monospace px-1.5 py-0.5" style="font-size:0.72rem;"><?= htmlspecialchars($ec['emp_id']) ?></span>
                                                            </div>
                                                            <div class="text-muted" style="font-size:0.7rem;"><?= htmlspecialchars($ec['designation'] ?? '') ?> · <?= htmlspecialchars($ec['department'] ?? '') ?></div>
                                                        </a></li>
                                                    <?php endforeach; ?>
                                                </ul>
                                            </div>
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

                                        <!-- Col: Warranty -->
                                        <td>
                                            <input type="text" class="form-control form-control-sm unit-rep-warranty mb-1"
                                                   value="<?= htmlspecialchars($u['replacement_warranty'] ?? '') ?>"
                                                   placeholder="Rep. Warranty" style="font-size:0.74rem;">
                                            <input type="text" class="form-control form-control-sm unit-ser-warranty"
                                                   value="<?= htmlspecialchars($u['service_warranty'] ?? '') ?>"
                                                   placeholder="Serv. Warranty" style="font-size:0.74rem;">
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>

                    <!-- Action Bar -->
                    <div class="d-flex justify-content-between align-items-center bg-light p-2 rounded-2 border">
                        <div class="group-msg-box" style="font-size:0.8rem;"></div>
                        <button type="button" class="btn btn-sm btn-success px-3 fw-bold btn-save-group">
                            <i class="fas fa-check-circle me-1"></i> Save All Units for this Line
                        </button>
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
        $container.find('.unit-emp-name').val(empData.name || '').removeClass('is-invalid');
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
        if (!val) return;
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

    // ── Save All Units ───────────────────────────────────────────────────────
    $(document).on('click', '.btn-save-group', function () {
        var $btn    = $(this);
        var $card   = $btn.closest('.pending-group-card');
        var $msgBox = $card.find('.group-msg-box');

        var units       = [];
        var hasError    = false;
        var serialsList = [];

        $card.find('.pending-units-tbody tr').each(function (idx) {
            var $tr    = $(this);
            var unitId = $tr.data('unit-id');
            var sn     = $tr.find('.unit-hardware-serial').val().trim();

            if (!sn) {
                $tr.find('.unit-hardware-serial').addClass('is-invalid').focus();
                $msgBox.html('<span class="text-danger fw-semibold"><i class="fas fa-exclamation-triangle me-1"></i>Hardware S/N is required on unit #' + (idx + 1) + '</span>');
                hasError = true;
                return false;
            }
            $tr.find('.unit-hardware-serial').removeClass('is-invalid');

            if (serialsList.indexOf(sn.toLowerCase()) !== -1) {
                $tr.find('.unit-hardware-serial').addClass('is-invalid').focus();
                $msgBox.html('<span class="text-danger fw-semibold"><i class="fas fa-exclamation-triangle me-1"></i>Duplicate serial "' + escapeHtml(sn) + '" on unit #' + (idx + 1) + '</span>');
                hasError = true;
                return false;
            }
            serialsList.push(sn.toLowerCase());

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

            units.push({
                id: unitId,
                prd_serial_number:         sn,
                purbani_serial_number:     purbaniSn,
                unique_id:                 uniqCode,
                sl_no:                     slNo,
                replacement_warranty:      $tr.find('.unit-rep-warranty').val().trim(),
                service_warranty:          $tr.find('.unit-ser-warranty').val().trim(),
                purchase_for_user:         empName,
                purchased_for_user_id:     empId,
                assigned_employee_id:      empId,
                purchased_user_designation: $tr.find('.unit-emp-desig').val().trim(),
                purchased_user_dept:       $tr.find('.unit-emp-dept').val().trim(),
                purchased_user_section:    $tr.find('.unit-emp-sec').val().trim()
            });
        });

        if (hasError || !units.length) return;

        $btn.prop('disabled', true).html('<i class="fas fa-spinner fa-spin me-1"></i>Saving...');
        $msgBox.html('<span class="text-muted"><i class="fas fa-spinner fa-spin me-1"></i>Validating and saving...</span>');

        $.ajax({
            url:         'stock_in.php?action=save_pending_units',
            type:        'POST',
            contentType: 'application/json',
            data:        JSON.stringify({ units: units }),
            dataType:    'json',
            success: function (resp) {
                $btn.prop('disabled', false).html('<i class="fas fa-check-circle me-1"></i>Save All Units for this Line');
                if (resp.status === 'success') {
                    showToast(resp.message, 'success');
                    $msgBox.html('<span class="text-success fw-bold"><i class="fas fa-check-circle me-1"></i>' + escapeHtml(resp.message) + '</span>');
                    $card.find('.group-status-badge')
                        .removeClass('bg-warning text-dark').addClass('bg-success text-white')
                        .html('<i class="fas fa-check me-1"></i>' + units.length + ' units completed');
                    $card.addClass('border-success').css('background', '#f0fdf4');
                    setTimeout(function () {
                        $card.slideUp(500, function () {
                            $(this).remove();
                            var remaining = $('#pending-groups-container .pending-group-card').length;
                            if (!remaining) {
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
                        });
                    }, 1500);
                } else {
                    $msgBox.html('<span class="text-danger fw-bold"><i class="fas fa-exclamation-triangle me-1"></i>' + escapeHtml(resp.message) + '</span>');
                    var m = (resp.message || '').match(/Row #(\d+)/i);
                    if (m && m[1]) {
                        $card.find('.pending-units-tbody tr').eq(parseInt(m[1], 10) - 1)
                             .find('.unit-hardware-serial').addClass('is-invalid').focus();
                    }
                }
            },
            error: function () {
                $btn.prop('disabled', false).html('<i class="fas fa-check-circle me-1"></i>Save All Units for this Line');
                $msgBox.html('<span class="text-danger fw-bold"><i class="fas fa-exclamation-triangle me-1"></i>Network error. Please try again.</span>');
            }
        });
    });

    // ── Refresh button ───────────────────────────────────────────────────────
    $('#btn-refresh-pending').on('click', function () {
        $(this).find('i').addClass('fa-spin');
        window.location.reload();
    });

});
</script>
</body>
</html>
