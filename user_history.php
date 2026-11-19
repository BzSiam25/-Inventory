<?php
include('config.php');
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}
if (!isset($_SESSION['emp_id'])) { header("Location: login.php"); exit(); }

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
            background: #F8FAFC;
            font-family: 'Inter', -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, sans-serif;
            font-size: 13px;
            color: #334155;
            margin: 0;
            padding: 0;
        }

        .main-content-history {
            height: 100vh;
            overflow-y: auto;
            padding: 1.25rem 1.5rem;
        }

        .main-content-history::-webkit-scrollbar {
            width: 6px;
        }
        .main-content-history::-webkit-scrollbar-track {
            background: #F1F5F9;
        }
        .main-content-history::-webkit-scrollbar-thumb {
            background: #CBD5E1;
            border-radius: 4px;
        }

        .dashboard-header {
            display: flex;
            justify-content: space-between;
            align-items: center;
            margin-bottom: 1rem;
            padding-bottom: 0.75rem;
            border-bottom: 1px solid #E2E8F0;
        }

        .header-title-group {
            display: flex;
            align-items: center;
            gap: 10px;
        }

        .header-icon-badge {
            width: 36px;
            height: 36px;
            border-radius: 9px;
            background: linear-gradient(135deg, #3B82F6, #2563EB);
            color: #ffffff;
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 1rem;
            box-shadow: 0 3px 8px rgba(37,99,235,0.22);
        }

        .dashboard-title {
            font-size: 1.15rem;
            font-weight: 700;
            color: #0F172A;
            margin: 0;
            letter-spacing: -0.01em;
        }

        .dashboard-subtitle {
            font-size: 0.78rem;
            color: #64748B;
            margin: 0;
        }

        .btn-header-action {
            font-weight: 600;
            font-size: 0.8rem;
            padding: 6px 14px;
            border-radius: 6px;
            display: inline-flex;
            align-items: center;
            gap: 6px;
            transition: all 0.2s;
            text-decoration: none;
        }
        .btn-export-csv {
            background: #FFFFFF;
            color: #16A34A !important;
            border: 1px solid #BBF7D0;
        }
        .btn-export-csv:hover {
            background: #F0FDF4;
            border-color: #86EFAC;
            transform: translateY(-1px);
        }

        /* Stats Cards */
        .stats-grid {
            display: grid;
            grid-template-columns: repeat(4, 1fr);
            gap: 0.75rem;
            margin-bottom: 1rem;
        }

        @media (max-width: 992px) {
            .stats-grid {
                grid-template-columns: repeat(2, 1fr);
            }
        }

        .stat-card {
            background: #FFFFFF;
            border-radius: 10px;
            padding: 0.75rem 1rem;
            border: 1px solid #E2E8F0;
            box-shadow: 0 1px 3px rgba(0, 0, 0, 0.03);
            display: flex;
            align-items: center;
            gap: 12px;
            transition: all 0.2s ease;
        }
        .stat-card:hover {
            transform: translateY(-2px);
            box-shadow: 0 4px 8px rgba(0, 0, 0, 0.05);
            border-color: #CBD5E1;
        }
        .stat-icon {
            width: 36px;
            height: 36px;
            border-radius: 8px;
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 0.95rem;
            flex-shrink: 0;
        }
        .icon-users { background: #FAF5FF; color: #9333EA; }
        .icon-devices { background: #EFF6FF; color: #2563EB; }
        .icon-returned { background: #F0FDF4; color: #16A34A; }
        .icon-pending { background: #FFF7ED; color: #EA580C; }
        .stat-info h5 { margin: 0; font-size: 0.72rem; color: #64748B; font-weight: 600; text-transform: uppercase; letter-spacing: 0.4px; }
        .stat-info .value { font-size: 1.25rem; font-weight: 700; color: #0F172A; margin: 0; line-height: 1.2; }
        .stat-badge { font-size: 0.72rem; font-weight: 600; margin-left: 4px; }

        /* Filter Section */
        .filter-card {
            background: #FFFFFF;
            border-radius: 10px;
            padding: 0.75rem 1rem;
            border: 1px solid #E2E8F0;
            box-shadow: 0 1px 3px rgba(0, 0, 0, 0.03);
            margin-bottom: 1rem;
        }
        .form-label {
            font-size: 0.70rem;
            font-weight: 600;
            text-transform: uppercase;
            letter-spacing: 0.4px;
            color: #475569;
            margin-bottom: 4px;
        }
        .filter-input {
            height: 34px !important;
            font-size: 0.82rem !important;
            border-radius: 6px !important;
            border: 1px solid #CBD5E1 !important;
        }
        .filter-input:focus {
            border-color: #3B82F6 !important;
            box-shadow: 0 0 0 2px rgba(59, 130, 246, 0.15) !important;
        }

        /* Table */
        .table-container {
            background: #FFFFFF;
            border-radius: 10px;
            border: 1px solid #E2E8F0;
            box-shadow: 0 1px 4px rgba(0, 0, 0, 0.03);
            overflow: hidden;
            margin-bottom: 1rem;
        }
        .table-responsive {
            max-height: 60vh;
            overflow-y: auto;
        }
        .table {
            margin-bottom: 0;
            width: 100%;
            border-collapse: separate;
            border-spacing: 0;
            font-size: 0.82rem;
        }
        .table thead th {
            position: sticky;
            top: 0;
            background: #0F172A;
            color: #FFFFFF;
            font-weight: 600;
            font-size: 0.72rem;
            text-transform: uppercase;
            letter-spacing: 0.5px;
            padding: 7px 10px;
            border-bottom: none;
            white-space: nowrap;
            z-index: 10;
        }
        .table tbody td {
            padding: 6px 10px;
            vertical-align: middle;
            border-bottom: 1px solid #F1F5F9;
            color: #334155;
            white-space: nowrap;
        }
        .table tbody tr:hover {
            background-color: #F8FAFC !important;
        }
        
        .date-muted { color: #64748B; font-size: 0.76rem; }
        .date-danger { color: #DC2626; font-size: 0.76rem; font-weight: 500; }
        
        .sn-chip {
            font-family: 'Consolas', monospace;
            font-size: 0.76rem;
            font-weight: 600;
            color: #2563EB;
            background: #EFF6FF;
            border: 1px solid #DBEAFE;
            padding: 1px 5px;
            border-radius: 4px;
            display: inline-block;
        }

        .badge-device {
            background: #F1F5F9;
            color: #475569;
            border: 1px solid #E2E8F0;
            padding: 2px 6px;
            border-radius: 4px;
            font-weight: 600;
            font-size: 0.70rem;
        }
        
        .badge-status {
            padding: 2px 6px;
            border-radius: 4px;
            font-weight: 600;
            font-size: 0.72rem;
            display: inline-flex;
            align-items: center;
            gap: 4px;
        }
        .status-returned { background: #F0FDF4; color: #16A34A; border: 1px solid #DCFCE7; }
        .status-pending { background: #FFFBEB; color: #D97706; border: 1px solid #FEF3C7; }
        .status-missing { background: #FEF2F2; color: #DC2626; border: 1px solid #FEE2E2; }

        .btn-action-sm {
            width: 28px;
            height: 28px;
            border-radius: 5px;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            font-size: 0.76rem;
            transition: all 0.2s;
            border: 1px solid #CBD5E1;
            background: #FFFFFF;
            color: #475569;
        }
        .btn-action-sm:hover {
            background: #EFF6FF;
            color: #2563EB;
            border-color: #BFDBFE;
        }

        /* Pagination */
        .pagination-container {
            padding: 0.5rem 1rem;
            border-top: 1px solid #E2E8F0;
            display: flex;
            justify-content: space-between;
            align-items: center;
            background: #FFFFFF;
        }
        .pagination-info {
            color: #64748B;
            font-size: 0.76rem;
        }
        .pagination {
            margin: 0;
            gap: 2px;
        }
        .page-item .page-link {
            border: 1px solid #CBD5E1;
            color: #475569;
            border-radius: 5px;
            padding: 3px 8px;
            font-size: 0.76rem;
            font-weight: 500;
        }
        .page-item.active .page-link {
            background: #2563EB;
            border-color: #2563EB;
            color: #FFFFFF;
        }
    </style>
    <link rel="stylesheet" href="css/admin_workspace_premium.css?v=20261028-3">
</head>
<body class="premium-admin-page">
<div class="container-fluid p-0">
<div class="row g-0">
<?php include 'sidebar.php'; ?>

<div class="col-md-9 col-lg-10 main-content-history">
    <div style="max-width: 1250px; margin: 0 auto;">
        
        <!-- HEADER -->
        <div class="dashboard-header">
            <div class="header-title-group">
                <div class="header-icon-badge">
                    <i class="fa-solid fa-clock-rotate-left"></i>
                </div>
                <div>
                    <h1 class="dashboard-title">Resigned User & Clearance Directory</h1>
                    <p class="dashboard-subtitle">Track devices assigned to resigned users, return statuses, and IT clearance handover logs</p>
                </div>
            </div>
            <a class="btn-header-action btn-export-csv" href="?export=csv&search=<?= urlencode($search_query) ?>&from_date=<?= urlencode($from_date) ?>&to_date=<?= urlencode($to_date) ?>&department=<?= urlencode($department_filter) ?>">
                <i class="fa-solid fa-file-csv"></i> Export CSV
            </a>
        </div>

        <!-- STATS CARDS -->
        <div class="stats-grid">
            <div class="stat-card">
                <div class="stat-icon icon-users"><i class="fa-solid fa-user-xmark"></i></div>
                <div class="stat-info">
                    <h5>Resigned (This Month)</h5>
                    <p class="value"><?= number_format($stats['users_this_month']) ?></p>
                </div>
            </div>
            <div class="stat-card">
                <div class="stat-icon icon-devices"><i class="fa-solid fa-laptop"></i></div>
                <div class="stat-info">
                    <h5>Assigned Devices</h5>
                    <p class="value"><?= number_format($stats['devices_this_month']) ?></p>
                </div>
            </div>
            <div class="stat-card">
                <div class="stat-icon icon-returned"><i class="fa-solid fa-circle-check"></i></div>
                <div class="stat-info">
                    <h5>Devices Returned</h5>
                    <p class="value"><?= number_format($stats['returned']) ?> <span class="stat-badge text-success">(<?= $returned_pct ?>%)</span></p>
                </div>
            </div>
            <div class="stat-card">
                <div class="stat-icon icon-pending"><i class="fa-solid fa-hourglass-half"></i></div>
                <div class="stat-info">
                    <h5>Pending Returns</h5>
                    <p class="value"><?= number_format($stats['pending']) ?> <span class="stat-badge text-warning">(<?= $pending_pct ?>%)</span></p>
                </div>
            </div>
        </div>

        <!-- FILTER SECTION -->
        <div class="filter-card">
            <form action="user_history.php" method="GET" class="row g-2 align-items-end">
                <div class="col-12 col-md-4">
                    <label class="form-label">Search Resigned User / S/N</label>
                    <div class="input-group">
                        <span class="input-group-text py-0" style="font-size: 0.8rem; background: #FFFFFF;"><i class="fa-solid fa-magnifying-glass text-muted"></i></span>
                        <input type="text" name="search" class="form-control filter-input" placeholder="Search by Employee ID, Name, Serial..." value="<?= htmlspecialchars($search_query) ?>">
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
                <div class="col-6 col-md-2 d-flex gap-1.5">
                    <button type="submit" class="btn btn-primary btn-sm flex-fill" style="height: 34px; font-weight: 600; font-size: 0.78rem;">
                        <i class="fa-solid fa-filter me-1"></i> Filter
                    </button>
                    <a href="user_history.php" class="btn btn-outline-secondary btn-sm d-flex align-items-center justify-content-center" style="height: 34px; width: 34px;" title="Reset Filters">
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
        <div class="modal-content" style="border-radius: 12px; border: 1px solid #E2E8F0; box-shadow: 0 10px 25px rgba(0,0,0,0.1);">
            <div class="modal-header py-2.5 px-3 bg-light border-bottom">
                <h6 class="modal-title fw-bold text-dark mb-0" style="font-size: 0.9rem;"><i class="fa-solid fa-clipboard-check text-primary me-1.5"></i> Resigned Clearance Details</h6>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body p-3" style="font-size: 0.82rem;">
                <div class="row g-2">
                    <div class="col-6">
                        <div class="p-2 bg-light rounded border">
                            <span class="text-muted d-block text-uppercase" style="font-size: 0.68rem; font-weight: 600;">Employee ID</span>
                            <span class="fw-bold text-dark" id="modalEmpId">—</span>
                        </div>
                    </div>
                    <div class="col-6">
                        <div class="p-2 bg-light rounded border">
                            <span class="text-muted d-block text-uppercase" style="font-size: 0.68rem; font-weight: 600;">Employee Name</span>
                            <span class="fw-bold text-dark" id="modalEmpName">—</span>
                        </div>
                    </div>
                    <div class="col-6">
                        <div class="p-2 bg-light rounded border">
                            <span class="text-muted d-block text-uppercase" style="font-size: 0.68rem; font-weight: 600;">Designation</span>
                            <span class="fw-semibold text-dark" id="modalDesignation">—</span>
                        </div>
                    </div>
                    <div class="col-6">
                        <div class="p-2 bg-light rounded border">
                            <span class="text-muted d-block text-uppercase" style="font-size: 0.68rem; font-weight: 600;">Department</span>
                            <span class="fw-semibold text-dark" id="modalDepartment">—</span>
                        </div>
                    </div>
                    <div class="col-6">
                        <div class="p-2 bg-light rounded border">
                            <span class="text-muted d-block text-uppercase" style="font-size: 0.68rem; font-weight: 600;">Resign Date</span>
                            <span class="fw-semibold text-danger" id="modalResignDate">—</span>
                        </div>
                    </div>
                    <div class="col-6">
                        <div class="p-2 bg-light rounded border">
                            <span class="text-muted d-block text-uppercase" style="font-size: 0.68rem; font-weight: 600;">Last Working Day</span>
                            <span class="fw-semibold text-danger" id="modalLastDay">—</span>
                        </div>
                    </div>
                    <div class="col-6">
                        <div class="p-2 bg-light rounded border">
                            <span class="text-muted d-block text-uppercase" style="font-size: 0.68rem; font-weight: 600;">Device / Serial</span>
                            <span class="fw-bold text-primary" id="modalSerial">—</span>
                        </div>
                    </div>
                    <div class="col-6">
                        <div class="p-2 bg-light rounded border">
                            <span class="text-muted d-block text-uppercase" style="font-size: 0.68rem; font-weight: 600;">Return Status</span>
                            <span class="fw-bold text-success" id="modalStatus">—</span>
                        </div>
                    </div>
                </div>
            </div>
            <div class="modal-footer py-2 px-3 bg-light border-top">
                <button type="button" class="btn btn-sm btn-secondary" data-bs-dismiss="modal">Close</button>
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
