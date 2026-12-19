<?php
include('config.php');
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}
if (!isset($_SESSION['emp_id'])) { require_once __DIR__ . '/login_required.php'; inventory_login_required(); }

// Initialize filters
$search_query = $_GET['search'] ?? '';
$from_date = $_GET['from_date'] ?? '';
$to_date = $_GET['to_date'] ?? '';
$department_filter = $_GET['department'] ?? '';

// Fetch distinct departments for dropdown
$dept_stmt = $pdo->query("
    SELECT DISTINCT department FROM (
        SELECT department FROM employee_info WHERE department IS NOT NULL AND department != ''
        UNION
        SELECT department FROM user_history WHERE department IS NOT NULL AND department != ''
    ) as all_depts ORDER BY department ASC
");
$departments = $dept_stmt->fetchAll(PDO::FETCH_COLUMN);

// Build query
$where_clauses = ["1=1"];
$params = [];

if ($search_query !== '') {
    $where_clauses[] = "(emp_id LIKE :search OR emp_name LIKE :search OR purbani_serial_number LIKE :search)";
    $params[':search'] = "%$search_query%";
}
if ($from_date !== '') {
    $where_clauses[] = "DATE(clearance_date) >= :from_date";
    $params[':from_date'] = $from_date;
}
if ($to_date !== '') {
    $where_clauses[] = "DATE(clearance_date) <= :to_date";
    $params[':to_date'] = $to_date;
}
if ($department_filter !== '') {
    $where_clauses[] = "department = :dept";
    $params[':dept'] = $department_filter;
}

$where_sql = implode(" AND ", $where_clauses);

// Pagination logic
$limit = isset($_GET['limit']) ? (int)$_GET['limit'] : 10;
$page = isset($_GET['page']) ? (int)$_GET['page'] : 1;
$offset = ($page - 1) * $limit;

// Count total for pagination
$count_stmt = $pdo->prepare("SELECT COUNT(*) FROM user_history WHERE $where_sql");
$count_stmt->execute($params);
$total_records = $count_stmt->fetchColumn();
$total_pages = ceil($total_records / $limit);

// Fetch records
$stmt = $pdo->prepare("SELECT * FROM user_history WHERE $where_sql ORDER BY clearance_date DESC LIMIT $limit OFFSET $offset");
$stmt->execute($params);
$records = $stmt->fetchAll(PDO::FETCH_ASSOC);

// CSV Export (respects all active filters; exports every matching row)
if (isset($_GET['export']) && $_GET['export'] === 'csv') {
    $export_stmt = $pdo->prepare("SELECT * FROM user_history WHERE $where_sql ORDER BY clearance_date DESC");
    $export_stmt->execute($params);
    $export_records = $export_stmt->fetchAll(PDO::FETCH_ASSOC);

    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="resigned_user_history.csv"');
    header('Pragma: no-cache');
    header('Expires: 0');

    $output = fopen('php://output', 'w');
    fwrite($output, "\xEF\xBB\xBF"); // UTF-8 BOM so Excel opens Bangla correctly
    fputcsv($output, [
        'Sl No', 'Clearance Date', 'Employee ID', 'Employee Name', 'Designation',
        'Department', 'Resign Date', 'Last Working Date', 'Device Category',
        'Purbani Serial Number', 'Original PRD Serial Number', 'Return Status', 'Item Condition'
    ]);
    foreach ($export_records as $i => $r) {
        fputcsv($output, [
            $i + 1,
            !empty($r['clearance_date']) ? date('Y-M-d h:i A', strtotime($r['clearance_date'])) : '',
            $r['emp_id'],
            $r['emp_name'],
            $r['designation'],
            $r['department'],
            !empty($r['resign_date']) ? date('Y-M-d', strtotime($r['resign_date'])) : '',
            !empty($r['last_working_date']) ? date('Y-M-d', strtotime($r['last_working_date'])) : '',
            strtoupper($r['device_category']),
            $r['purbani_serial_number'],
            $r['original_prd_serial_number'] ?? '',
            $r['return_status'] ?? '',
            $r['item_condition'] ?? ''
        ]);
    }
    fclose($output);
    exit();
}

if ($total_records == 0 && $search_query !== '') {
    $active_records = [];
    $tables = [];
    try {
        $stmt_tbl = $pdo->query("
            SELECT TABLE_NAME 
            FROM information_schema.COLUMNS 
            WHERE TABLE_SCHEMA = DATABASE() 
            AND COLUMN_NAME = 'purbani_serial_number'
        ");
        while ($row_tbl = $stmt_tbl->fetch(PDO::FETCH_ASSOC)) {
            $tables[] = $row_tbl['TABLE_NAME'];
        }
    } catch (Exception $e) {}

    foreach ($tables as $table) {
        if ($table === 'user_history') continue;

        $cols = [];
        try {
            $stmt_cols = $pdo->query("DESCRIBE `$table`");
            while ($row_cols = $stmt_cols->fetch(PDO::FETCH_ASSOC)) {
                $cols[] = $row_cols['Field'];
            }
        } catch (Exception $e) { continue; }

        $filter_col = in_array('existing_user_id', $cols) ? 'existing_user_id' : (in_array('user_id', $cols) ? 'user_id' : (in_array('emp_id', $cols) ? 'emp_id' : null));
        $name_col = in_array('existing_user', $cols) ? 'existing_user' : (in_array('existing_user_name', $cols) ? 'existing_user_name' : (in_array('user_name', $cols) ? 'user_name' : (in_array('purchased_for_user', $cols) ? 'purchased_for_user' : null)));
        $dept_col = in_array('existing_dept', $cols) ? 'existing_dept' : (in_array('user_dept', $cols) ? 'user_dept' : null);
        $desig_col = in_array('existing_user_designation', $cols) ? 'existing_user_designation' : (in_array('user_designation', $cols) ? 'user_designation' : null);
        $serial_col = in_array('prd_serial_number', $cols) ? 'prd_serial_number' : null;

        if (!$filter_col) continue;

        $search_conds = [];
        $search_params = [];
        
        $search_conds[] = "`$filter_col` = :search";
        $search_params[':search'] = $search_query;

        if ($name_col && !is_numeric($search_query)) {
            $search_conds[] = "`$name_col` LIKE :search_name";
            $search_params[':search_name'] = "%$search_query%";
        }
        if (in_array('purbani_serial_number', $cols)) {
            $search_conds[] = "`purbani_serial_number` = :search_psn";
            $search_params[':search_psn'] = $search_query;
        }

        $where = "(" . implode(" OR ", $search_conds) . ")";
        if (in_array('delete_flag', $cols)) $where .= " AND delete_flag = 0";
        if (in_array('scrap_flag', $cols)) $where .= " AND scrap_flag = 0";

        $sel_psn = "purbani_serial_number";
        $sel_item = in_array('item_name', $cols) ? "item_name" : "'$table' AS item_name";
        $sel_orig_sn = $serial_col ? "`$serial_col` AS original_prd_serial_number" : "NULL AS original_prd_serial_number";
        $sel_name = $name_col ? "`$name_col` AS emp_name" : "NULL AS emp_name";
        $sel_dept = $dept_col ? "`$dept_col` AS department" : "NULL AS department";
        $sel_desig = $desig_col ? "`$desig_col` AS designation" : "NULL AS designation";

        $q = "SELECT `$filter_col` AS emp_id, $sel_name, $sel_desig, $sel_dept, $sel_psn, $sel_orig_sn, $sel_item FROM `$table` WHERE $where";
        try {
            $stmt_q = $pdo->prepare($q);
            $stmt_q->execute($search_params);
            $res = $stmt_q->fetchAll(PDO::FETCH_ASSOC);
            foreach ($res as $r) {
                $active_records[] = [
                    'id' => null,
                    'emp_id' => $r['emp_id'],
                    'emp_name' => $r['emp_name'],
                    'designation' => $r['designation'],
                    'department' => $r['department'],
                    'resign_date' => null,
                    'last_working_date' => null,
                    'device_category' => $r['item_name'],
                    'purbani_serial_number' => $r['purbani_serial_number'],
                    'original_prd_serial_number' => $r['original_prd_serial_number'],
                    'clearance_date' => date('Y-m-d H:i:s'),
                    'return_status' => 'Active (Assigned)',
                    'item_condition' => 'In Use'
                ];
            }
        } catch (Exception $e) {}
    }

    if (!empty($active_records)) {
        if ($department_filter !== '') {
            $active_records = array_filter($active_records, function($r) use ($department_filter) {
                return $r['department'] === $department_filter;
            });
        }
        
        $total_records = count($active_records);
        $total_pages = ceil($total_records / $limit);
        $records = array_slice($active_records, $offset, $limit);
    }
}

// Calculate Stats for Top Cards
$stats = [
    'users_this_month' => $pdo->query("SELECT COUNT(DISTINCT emp_id) FROM user_history WHERE MONTH(clearance_date) = MONTH(CURRENT_DATE()) AND YEAR(clearance_date) = YEAR(CURRENT_DATE())")->fetchColumn(),
    'devices_this_month' => $pdo->query("SELECT COUNT(*) FROM user_history WHERE MONTH(clearance_date) = MONTH(CURRENT_DATE()) AND YEAR(clearance_date) = YEAR(CURRENT_DATE())")->fetchColumn(),
    'total_devices' => $pdo->query("SELECT COUNT(*) FROM user_history")->fetchColumn(),
    'returned' => $pdo->query("SELECT COUNT(*) FROM user_history")->fetchColumn()
];

$stats['pending'] = $stats['total_devices'] - $stats['returned'];
$returned_pct = $stats['total_devices'] > 0 ? round(($stats['returned'] / $stats['total_devices']) * 100, 2) : 0;
$pending_pct = $stats['total_devices'] > 0 ? round(($stats['pending'] / $stats['total_devices']) * 100, 2) : 0;
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Resigned User Info - Purbani IT</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0-alpha3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.7.2/css/all.min.css">
    <style>
        @import url('https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&display=swap');

        html, body {
            height: 100vh;
            overflow: hidden;
            background: #f3f6fa;
            font-family: 'Inter', -apple-system, BlinkMacSystemFont, "Segoe UI", sans-serif;
            font-size: 12px;
            color: #263e5b;
            margin: 0;
            padding: 0;
            -webkit-font-smoothing: antialiased;
        }

        .main-content-history {
            height: 100vh;
            overflow-y: auto;
            padding: 16px 20px;
            scrollbar-width: thin;
            scrollbar-color: #b4c3d7 transparent;
        }

        .main-content-history::-webkit-scrollbar { width: 6px; }
        .main-content-history::-webkit-scrollbar-track { background: transparent; }
        .main-content-history::-webkit-scrollbar-thumb { background: #cbd5e1; border-radius: 4px; }

        .workspace-breadcrumb {
            font-size: 10px;
            color: #62758d;
            margin-bottom: 4px;
            font-weight: 500;
        }
        .workspace-breadcrumb a { color: #2459ba; text-decoration: none; }
        .workspace-breadcrumb a:hover { text-decoration: underline; }

        .dashboard-header {
            display: flex;
            justify-content: space-between;
            align-items: flex-end;
            gap: 12px;
            flex-wrap: wrap;
            margin-bottom: 12px;
            padding-bottom: 12px;
            border-bottom: 1px solid #dce4ef;
        }

        .header-title-group {
            display: flex;
            align-items: center;
            gap: 10px;
        }

        .header-icon-badge {
            width: 32px;
            height: 32px;
            border-radius: 7px;
            background: #e8f0fb;
            border: 1px solid #d2e0f3;
            color: #193454;
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 13px;
            flex-shrink: 0;
        }

        .dashboard-title {
            font-size: 19px;
            font-weight: 700;
            color: #193454;
            margin: 0 0 2px;
            letter-spacing: -0.035em;
            line-height: 1.3;
        }

        .dashboard-subtitle {
            font-size: 11px;
            color: #62758d;
            margin: 0;
            line-height: 1.45;
        }

        .header-actions {
            display: flex;
            align-items: center;
            gap: 7px;
            flex-wrap: wrap;
        }

        .btn-workspace-secondary {
            background: #ffffff;
            color: #263e5b !important;
            border: 1px solid #cfdbe9;
            border-radius: 6px;
            font-weight: 600;
            font-size: 11px;
            padding: 5px 11px;
            min-height: 30px;
            display: inline-flex;
            align-items: center;
            gap: 6px;
            text-decoration: none;
            transition: background 0.15s ease, border-color 0.15s ease;
        }
        .btn-workspace-secondary:hover {
            background: #f4f7fb;
            border-color: #aebfd4;
        }

        /* Unified Metric Strip */
        .stats-grid {
            display: grid;
            grid-template-columns: repeat(4, minmax(0, 1fr));
            background: #ffffff;
            border: 1px solid #dce4ef;
            border-radius: 8px;
            margin-bottom: 12px;
            overflow: hidden;
        }

        @media (max-width: 992px) {
            .stats-grid { grid-template-columns: repeat(2, minmax(0, 1fr)); }
        }

        .stat-card {
            padding: 10px 14px;
            border-right: 1px solid #e6edf5;
            display: flex;
            align-items: center;
            gap: 10px;
            background: #ffffff;
        }
        .stat-card:last-child { border-right: 0; }

        .stat-icon {
            width: 28px;
            height: 28px;
            border-radius: 6px;
            background: #eef3fa;
            border: 1px solid #dce6f2;
            color: #2c4f7c;
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 12px;
            flex-shrink: 0;
        }

        .stat-info h5 {
            margin: 0 0 2px;
            font-size: 10px;
            color: #62758d;
            font-weight: 500;
        }
        .stat-info .value {
            font-size: 16px;
            font-weight: 700;
            color: #193454;
            margin: 0;
            line-height: 1.2;
            font-variant-numeric: tabular-nums;
        }
        .stat-badge {
            font-size: 10px;
            font-weight: 600;
            margin-left: 4px;
            color: #4a627d;
        }

        /* Filter Section */
        .filter-card {
            background: #ffffff;
            border-radius: 8px;
            padding: 10px 12px;
            border: 1px solid #dce4ef;
            margin-bottom: 12px;
        }
        .form-label {
            font-size: 10px;
            font-weight: 600;
            color: #4a627d;
            margin-bottom: 3px;
        }
        .filter-input {
            height: 31px !important;
            font-size: 11.5px !important;
            border-radius: 6px !important;
            border: 1px solid #cfdbe8 !important;
            background: #fcfdff !important;
            color: #193454 !important;
            box-shadow: none !important;
        }
        .filter-input:focus {
            background: #ffffff !important;
            border-color: #2459ba !important;
            box-shadow: 0 0 0 3px rgba(36, 89, 186, 0.12) !important;
        }

        /* Table */
        .table-container {
            background: #ffffff;
            border-radius: 8px;
            border: 1px solid #dce4ef;
            overflow: hidden;
            margin-bottom: 12px;
        }
        .table-responsive {
            max-height: 62vh;
            overflow-y: auto;
        }
        .table {
            margin-bottom: 0;
            width: 100%;
            border-collapse: separate;
            border-spacing: 0;
            font-size: 11.5px;
        }
        .table thead th {
            position: sticky;
            top: 0;
            background: #193454;
            color: #f4f7fc;
            font-weight: 600;
            font-size: 9.5px;
            text-transform: uppercase;
            letter-spacing: 0.05em;
            padding: 9px 12px;
            border: 0;
            border-right: 1px solid rgba(255, 255, 255, 0.06);
            white-space: nowrap;
            z-index: 10;
        }
        .table tbody td {
            padding: 8px 12px;
            vertical-align: middle;
            border-bottom: 1px solid #e9eff6;
            color: #263e5b;
            white-space: nowrap;
            background: #ffffff;
        }
        .table tbody tr:nth-child(even) > td { background: #f8fafd; }
        .table tbody tr:hover > td { background-color: #edf3fc !important; }

        .date-muted { color: #5c718a; font-size: 11px; }
        .date-danger { color: #991b1b; font-size: 11px; font-weight: 500; }

        .sn-chip {
            font-family: ui-monospace, SFMono-Regular, Consolas, monospace;
            font-size: 10.5px;
            font-weight: 600;
            color: #2459ba;
            background: #edf3ff;
            border: 1px solid #d6e3fa;
            padding: 2px 6px;
            border-radius: 4px;
            display: inline-block;
        }

        .badge-device {
            background: #f1f5f9;
            color: #334e68;
            border: 1px solid #dce4ef;
            padding: 2px 7px;
            border-radius: 4px;
            font-weight: 600;
            font-size: 10px;
        }

        .badge-status {
            padding: 2px 7px;
            border-radius: 4px;
            font-weight: 600;
            font-size: 10px;
            display: inline-flex;
            align-items: center;
            gap: 4px;
        }
        .status-returned { background: #f0fdf4; color: #166534; border: 1px solid #bbf7d0; }
        .status-pending { background: #fffbeb; color: #92400e; border: 1px solid #fde68a; }
        .status-missing { background: #fef2f2; color: #991b1b; border: 1px solid #fecaca; }

        .btn-action-sm {
            width: 26px;
            height: 26px;
            border-radius: 5px;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            font-size: 11px;
            border: 1px solid #cfdbe8;
            background: #ffffff;
            color: #334e68;
        }
        .btn-action-sm:hover {
            background: #edf3ff;
            color: #2459ba;
            border-color: #9ec0f0;
        }

        /* Pagination */
        .pagination-container {
            padding: 8px 12px;
            border-top: 1px solid #e6edf5;
            display: flex;
            justify-content: space-between;
            align-items: center;
            background: #f8fafd;
        }
        .pagination-info { color: #62758d; font-size: 11px; }
        .pagination { margin: 0; gap: 2px; }
        .page-item .page-link {
            border: 1px solid #cfdbe8;
            color: #334e68;
            border-radius: 5px;
            padding: 3px 8px;
            font-size: 11px;
            font-weight: 500;
        }
        .page-item.active .page-link {
            background: #193454;
            border-color: #193454;
            color: #ffffff;
        }

        .detail-field-box {
            padding: 8px 10px;
            background: #f8fafd;
            border: 1px solid #e2eaf4;
            border-radius: 6px;
            height: 100%;
        }
        .detail-field-label {
            display: block;
            font-size: 10px;
            font-weight: 600;
            color: #62758d;
            margin-bottom: 2px;
        }
        .detail-field-val {
            font-size: 12px;
            font-weight: 600;
            color: #193454;
        }
    </style>
</head>
<body>
<div class="container-fluid p-0">
<div class="row g-0">
<?php include 'sidebar.php'; ?>

<div class="col-md-9 col-lg-10 main-content-history">
    <div>
        
        <!-- HEADER -->
        <div class="dashboard-header">
            <div class="header-title-group">
                <div class="header-icon-badge">
                    <i class="fa-solid fa-user-clock"></i>
                </div>
                <div>
                    <div class="workspace-breadcrumb"><a href="dashboard.php">Dashboard</a> / <a href="resign.php">IT Clearance</a> / Resigned User History</div>
                    <h1 class="dashboard-title">Resigned User &amp; Clearance History</h1>
                    <p class="dashboard-subtitle">Audit cleared employees, device return statuses, and IT handover records.</p>
                </div>
            </div>
            <div class="header-actions">
                <a class="btn-workspace-secondary" href="resign.php">
                    <i class="fa-solid fa-user-check"></i> IT Clearance
                </a>
                <a class="btn-workspace-secondary" href="?export=csv&search=<?= urlencode($search_query) ?>&from_date=<?= urlencode($from_date) ?>&to_date=<?= urlencode($to_date) ?>&department=<?= urlencode($department_filter) ?>">
                    <i class="fa-solid fa-file-excel" style="color: #00875a;"></i> Export CSV
                </a>
            </div>
        </div>

        <!-- STATS CARDS -->
        <div class="stats-grid">
            <div class="stat-card">
                <div class="stat-icon"><i class="fa-regular fa-user"></i></div>
                <div class="stat-info">
                    <h5>Cleared Users (This Month)</h5>
                    <p class="value"><?= number_format($stats['users_this_month']) ?></p>
                </div>
            </div>
            <div class="stat-card">
                <div class="stat-icon"><i class="fa-solid fa-laptop"></i></div>
                <div class="stat-info">
                    <h5>Devices Cleared (This Month)</h5>
                    <p class="value"><?= number_format($stats['devices_this_month']) ?></p>
                </div>
            </div>
            <div class="stat-card">
                <div class="stat-icon"><i class="fa-solid fa-check"></i></div>
                <div class="stat-info">
                    <h5>Devices Returned</h5>
                    <p class="value"><?= number_format($stats['returned']) ?> <span class="stat-badge">(<?= $returned_pct ?>%)</span></p>
                </div>
            </div>
            <div class="stat-card">
                <div class="stat-icon"><i class="fa-regular fa-clock"></i></div>
                <div class="stat-info">
                    <h5>Pending Returns</h5>
                    <p class="value"><?= number_format($stats['pending']) ?> <span class="stat-badge">(<?= $pending_pct ?>%)</span></p>
                </div>
            </div>
        </div>

        <!-- FILTER SECTION -->
        <div class="filter-card">
            <form action="user_history.php" method="GET" class="row g-2 align-items-end">
                <div class="col-12 col-md-4">
                    <label class="form-label">Search Employee or Serial</label>
                    <div class="input-group">
                        <span class="input-group-text py-0" style="font-size: 11px; background: #fcfdff; border-color: #cfdbe8; color: #64748b;"><i class="fa-solid fa-magnifying-glass"></i></span>
                        <input type="text" name="search" class="form-control filter-input" placeholder="Employee ID, name, or serial number..." value="<?= htmlspecialchars($search_query) ?>">
                    </div>
                </div>
                <div class="col-6 col-md-2">
                    <label class="form-label">From Date</label>
                    <input type="date" name="from_date" class="form-control filter-input" value="<?= htmlspecialchars($from_date) ?>">
                </div>
                <div class="col-6 col-md-2">
                    <label class="form-label">To Date</label>
                    <input type="date" name="to_date" class="form-control filter-input" value="<?= htmlspecialchars($to_date) ?>">
                </div>
                <div class="col-6 col-md-2">
                    <label class="form-label">Department</label>
                    <select name="department" class="form-select filter-input">
                        <option value="">All Departments</option>
                        <?php foreach ($departments as $dept): ?>
                            <option value="<?= htmlspecialchars($dept) ?>" <?= $department_filter === $dept ? 'selected' : '' ?>><?= htmlspecialchars($dept) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="col-6 col-md-2 d-flex gap-1">
                    <button type="submit" class="btn btn-sm flex-fill" style="height: 31px; background: #2459ba; border-color: #2459ba; color: #fff; font-weight: 600; font-size: 11px;">
                        <i class="fa-solid fa-magnifying-glass me-1"></i> Filter
                    </button>
                    <a href="user_history.php" class="btn btn-light border btn-sm d-flex align-items-center justify-content-center" style="height: 31px; width: 31px; color: #475569;" title="Reset Filters">
                        <i class="fa-solid fa-rotate-left"></i>
                    </a>
                </div>
            </form>
        </div>

        <!-- DATA TABLE -->
        <div class="table-container">
            <div class="table-responsive">
                <table class="table">
                    <thead>
                        <tr>
                            <th style="width: 40px;">#</th>
                            <th style="width: 125px;">Cleared Date</th>
                            <th style="width: 90px;">Emp ID</th>
                            <th>Name</th>
                            <th>Designation</th>
                            <th>Department</th>
                            <th style="width: 95px;">Resign Date</th>
                            <th style="width: 95px;">Last Day</th>
                            <th style="width: 85px;">Device</th>
                            <th style="width: 110px;">Purbani S/N</th>
                            <th style="width: 110px;">Status</th>
                            <th style="width: 50px;" class="text-end">Action</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if (empty($records)): ?>
                            <tr>
                                <td colspan="12" class="text-center py-4 text-muted">
                                    <i class="fa-solid fa-folder-open mb-1" style="font-size: 1.5rem; opacity: 0.4;"></i><br>
                                    No resigned user history records found.
                                </td>
                            </tr>
                        <?php else: ?>
                            <?php 
                            $i = $offset + 1;
                            foreach ($records as $row): 
                                $status = $row['return_status'] ?? 'Returned (Cleared)';
                                $status_class = 'status-pending';
                                $status_icon = 'fa-clock';
                                if (strpos($status, 'Returned') !== false) {
                                    $status_class = 'status-returned';
                                    $status_icon = 'fa-check';
                                } elseif ($status === 'Missing') {
                                    $status_class = 'status-missing';
                                    $status_icon = 'fa-triangle-exclamation';
                                }
                            ?>
                                <tr>
                                    <td class="text-muted" style="font-size: 0.74rem;"><?= $i++ ?></td>
                                    <td class="date-muted"><?= !empty($row['clearance_date']) ? date('Y-m-d h:i A', strtotime($row['clearance_date'])) : '—' ?></td>
                                    <td><span class="sn-chip"><?= htmlspecialchars($row['emp_id']) ?></span></td>
                                    <td class="fw-semibold text-dark"><?= htmlspecialchars($row['emp_name']) ?></td>
                                    <td><?= htmlspecialchars($row['designation'] ?: '—') ?></td>
                                    <td><?= htmlspecialchars($row['department'] ?: '—') ?></td>
                                    <td class="date-danger"><?= !empty($row['resign_date']) ? date('Y-m-d', strtotime($row['resign_date'])) : '—' ?></td>
                                    <td class="date-danger"><?= !empty($row['last_working_date']) ? date('Y-m-d', strtotime($row['last_working_date'])) : '—' ?></td>
                                    <td><span class="badge-device"><?= strtoupper(htmlspecialchars($row['device_category'])) ?></span></td>
                                    <td><span class="sn-chip"><?= htmlspecialchars($row['purbani_serial_number']) ?></span></td>
                                    <td>
                                        <span class="badge-status <?= $status_class ?>">
                                            <i class="fa-solid <?= $status_icon ?>"></i> <?= htmlspecialchars($status) ?>
                                        </span>
                                    </td>
                                    <td class="text-end">
                                        <button type="button" class="btn-action-sm view-details-btn" 
                                                title="View Details"
                                                data-emp-id="<?= htmlspecialchars($row['emp_id']) ?>"
                                                data-emp-name="<?= htmlspecialchars($row['emp_name']) ?>"
                                                data-designation="<?= htmlspecialchars($row['designation'] ?: '') ?>"
                                                data-department="<?= htmlspecialchars($row['department'] ?: '') ?>"
                                                data-resign-date="<?= !empty($row['resign_date']) ? date('Y-m-d', strtotime($row['resign_date'])) : '—' ?>"
                                                data-last-day="<?= !empty($row['last_working_date']) ? date('Y-m-d', strtotime($row['last_working_date'])) : '—' ?>"
                                                data-device-cat="<?= strtoupper(htmlspecialchars($row['device_category'])) ?>"
                                                data-purbani-sn="<?= htmlspecialchars($row['purbani_serial_number']) ?>"
                                                data-original-sn="<?= htmlspecialchars($row['original_prd_serial_number'] ?? '—') ?>"
                                                data-clearance-date="<?= !empty($row['clearance_date']) ? date('Y-m-d h:i A', strtotime($row['clearance_date'])) : '—' ?>"
                                                data-status="<?= htmlspecialchars($status) ?>"
                                                data-condition="<?= htmlspecialchars($row['item_condition'] ?? 'Good') ?>">
                                            <i class="fa-solid fa-eye"></i>
                                        </button>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
            
            <!-- PAGINATION -->
            <div class="pagination-container">
                <div class="pagination-info">
                    Showing <?= min($offset + 1, $total_records) ?> to <?= min($offset + $limit, $total_records) ?> of <?= number_format($total_records) ?> entries
                </div>
                
                <div class="d-flex align-items-center gap-2">
                    <form action="user_history.php" method="GET" class="m-0">
                        <input type="hidden" name="search" value="<?= htmlspecialchars($search_query) ?>">
                        <input type="hidden" name="from_date" value="<?= htmlspecialchars($from_date) ?>">
                        <input type="hidden" name="to_date" value="<?= htmlspecialchars($to_date) ?>">
                        <input type="hidden" name="department" value="<?= htmlspecialchars($department_filter) ?>">
                        <select name="limit" class="form-select filter-input py-0 px-2" style="width: 105px; height: 28px !important; font-size: 0.74rem !important;" onchange="this.form.submit()">
                            <option value="10" <?= $limit == 10 ? 'selected' : '' ?>>10 / page</option>
                            <option value="25" <?= $limit == 25 ? 'selected' : '' ?>>25 / page</option>
                            <option value="50" <?= $limit == 50 ? 'selected' : '' ?>>50 / page</option>
                        </select>
                    </form>
                    
                    <nav>
                        <ul class="pagination pagination-sm mb-0">
                            <li class="page-item <?= $page <= 1 ? 'disabled' : '' ?>">
                                <a class="page-link" href="?page=<?= max(1, $page - 1) ?>&limit=<?= $limit ?>&search=<?= urlencode($search_query) ?>&from_date=<?= urlencode($from_date) ?>&to_date=<?= urlencode($to_date) ?>&department=<?= urlencode($department_filter) ?>"><i class="fa-solid fa-chevron-left"></i></a>
                            </li>
                            
                            <?php
                            $start_page = max(1, $page - 2);
                            $end_page = min($total_pages, $start_page + 4);
                            if ($end_page - $start_page < 4 && $start_page > 1) {
                                $start_page = max(1, $end_page - 4);
                            }
                            
                            for ($p = $start_page; $p <= $end_page; $p++):
                            ?>
                                <li class="page-item <?= $p == $page ? 'active' : '' ?>">
                                    <a class="page-link" href="?page=<?= $p ?>&limit=<?= $limit ?>&search=<?= urlencode($search_query) ?>&from_date=<?= urlencode($from_date) ?>&to_date=<?= urlencode($to_date) ?>&department=<?= urlencode($department_filter) ?>"><?= $p ?></a>
                                </li>
                            <?php endfor; ?>
                            
                            <li class="page-item <?= $page >= $total_pages ? 'disabled' : '' ?>">
                                <a class="page-link" href="?page=<?= min($total_pages, $page + 1) ?>&limit=<?= $limit ?>&search=<?= urlencode($search_query) ?>&from_date=<?= urlencode($from_date) ?>&to_date=<?= urlencode($to_date) ?>&department=<?= urlencode($department_filter) ?>"><i class="fa-solid fa-chevron-right"></i></a>
                            </li>
                        </ul>
                    </nav>
                </div>
            </div>
        </div>

    </div>
</div>
</div>
</div>

<!-- COMPACT DETAILS MODAL -->
<div class="modal fade" id="clearanceDetailsModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content" style="border-radius: 10px; border: 1px solid #dce4ef; overflow: hidden; box-shadow: 0 20px 60px rgba(25,52,84,0.22);">
            <div class="modal-header py-2.5 px-3" style="background: #193454; color: #fff; border-bottom: 1px solid #24466e;">
                <h6 class="modal-title fw-bold mb-0" style="font-size: 13.5px;"><i class="fa-solid fa-clipboard-check me-1.5"></i> Clearance Record Details</h6>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body p-3">
                <div class="row g-2">
                    <div class="col-6">
                        <div class="detail-field-box">
                            <span class="detail-field-label">Employee ID</span>
                            <span class="detail-field-val" id="modalEmpId">—</span>
                        </div>
                    </div>
                    <div class="col-6">
                        <div class="detail-field-box">
                            <span class="detail-field-label">Employee Name</span>
                            <span class="detail-field-val" id="modalEmpName">—</span>
                        </div>
                    </div>
                    <div class="col-6">
                        <div class="detail-field-box">
                            <span class="detail-field-label">Designation</span>
                            <span class="detail-field-val" id="modalDesignation">—</span>
                        </div>
                    </div>
                    <div class="col-6">
                        <div class="detail-field-box">
                            <span class="detail-field-label">Department</span>
                            <span class="detail-field-val" id="modalDepartment">—</span>
                        </div>
                    </div>
                    <div class="col-6">
                        <div class="detail-field-box">
                            <span class="detail-field-label">Resign Date</span>
                            <span class="detail-field-val" style="color: #991b1b;" id="modalResignDate">—</span>
                        </div>
                    </div>
                    <div class="col-6">
                        <div class="detail-field-box">
                            <span class="detail-field-label">Last Working Day</span>
                            <span class="detail-field-val" style="color: #991b1b;" id="modalLastDay">—</span>
                        </div>
                    </div>
                    <div class="col-6">
                        <div class="detail-field-box">
                            <span class="detail-field-label">Device &amp; Tag</span>
                            <span class="detail-field-val" style="color: #2459ba;" id="modalSerial">—</span>
                        </div>
                    </div>
                    <div class="col-6">
                        <div class="detail-field-box">
                            <span class="detail-field-label">Return Status</span>
                            <span class="detail-field-val" style="color: #166534;" id="modalStatus">—</span>
                        </div>
                    </div>
                </div>
            </div>
            <div class="modal-footer py-2 px-3 bg-light border-top">
                <button type="button" class="btn btn-sm btn-secondary" style="font-size: 11px;" data-bs-dismiss="modal">Close</button>
            </div>
        </div>
    </div>
</div>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0-alpha3/dist/js/bootstrap.bundle.min.js"></script>
<script>
document.addEventListener('DOMContentLoaded', () => {
    const detailsModal = new bootstrap.Modal(document.getElementById('clearanceDetailsModal'));
    document.querySelectorAll('.view-details-btn').forEach(btn => {
        btn.addEventListener('click', () => {
            document.getElementById('modalEmpId').textContent = btn.dataset.empId || '—';
            document.getElementById('modalEmpName').textContent = btn.dataset.empName || '—';
            document.getElementById('modalDesignation').textContent = btn.dataset.designation || '—';
            document.getElementById('modalDepartment').textContent = btn.dataset.department || '—';
            document.getElementById('modalResignDate').textContent = btn.dataset.resignDate || '—';
            document.getElementById('modalLastDay').textContent = btn.dataset.lastDay || '—';
            document.getElementById('modalSerial').textContent = `${btn.dataset.deviceCat} (${btn.dataset.purbaniSn})`;
            document.getElementById('modalStatus').textContent = `${btn.dataset.status} - ${btn.dataset.condition}`;
            detailsModal.show();
        });
    });
});
</script>
</body>
</html>
