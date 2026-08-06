<?php
include('config.php');
session_start();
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
            !empty($r['clearance_date']) ? date('d M Y, h:i A', strtotime($r['clearance_date'])) : '',
            $r['emp_id'],
            $r['emp_name'],
            $r['designation'],
            $r['department'],
            !empty($r['resign_date']) ? date('d M Y', strtotime($r['resign_date'])) : '',
            !empty($r['last_working_date']) ? date('d M Y', strtotime($r['last_working_date'])) : '',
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
    <title>Resigned User Device History</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0-alpha3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.7.2/css/all.min.css">
    <style>
        @import url('https://fonts.googleapis.com/css2?family=Inter:wght@300;400;500;600;700&display=swap');
        
        body { font-family: 'Inter', sans-serif; background-color: #f8f9fa; color: #111827; }
        
        /* Header */
        .page-header { display: flex; justify-content: space-between; align-items: flex-start; margin-bottom: 2rem; }
        .page-title { font-weight: 700; font-size: 1.5rem; color: #111827; margin: 0; display: flex; align-items: center; gap: 10px; }
        .page-subtitle { color: #6b7280; font-size: 0.95rem; margin-top: 0.25rem; }
        .btn-export { background: #fff; border: 1px solid #e5e7eb; color: #374151; font-weight: 500; padding: 0.5rem 1rem; border-radius: 8px; box-shadow: 0 1px 2px rgba(0,0,0,0.05); transition: all 0.2s; }
        .btn-export:hover { background: #f3f4f6; color: #111827; }

        /* Stats Cards */
        .stats-grid { display: grid; grid-template-columns: repeat(auto-fit, minmax(220px, 1fr)); gap: 1.5rem; margin-bottom: 2rem; }
        .stat-card { background: #fff; border-radius: 12px; padding: 1.25rem; border: 1px solid #f3f4f6; box-shadow: 0 4px 6px -1px rgba(0,0,0,0.02); display: flex; align-items: center; gap: 1rem; }
        .stat-icon { width: 50px; height: 50px; border-radius: 12px; display: flex; align-items: center; justify-content: center; font-size: 1.5rem; }
        .icon-users { background: #f3e8ff; color: #9333ea; }
        .icon-devices { background: #e0f2fe; color: #0284c7; }
        .icon-returned { background: #dcfce7; color: #16a34a; }
        .icon-pending { background: #ffedd5; color: #ea580c; }
        .stat-info h5 { font-size: 0.85rem; color: #4b5563; font-weight: 600; margin: 0 0 0.25rem 0; }
        .stat-info .value { font-size: 1.5rem; font-weight: 700; color: #111827; margin: 0; line-height: 1.2; }
        .stat-info .sub { font-size: 0.75rem; color: #6b7280; margin-top: 0.25rem; }

        /* Advanced Filter */
        .filter-section { background: #fff; border-radius: 12px; padding: 1.25rem; border: 1px solid #f3f4f6; box-shadow: 0 4px 6px -1px rgba(0,0,0,0.02); margin-bottom: 1.5rem; }
        .filter-label { font-size: 0.8rem; font-weight: 600; color: #374151; margin-bottom: 0.5rem; display: block; }
        .filter-input { border: 1px solid #e5e7eb; border-radius: 8px; padding: 0.6rem 1rem; font-size: 0.9rem; color: #111827; width: 100%; transition: all 0.2s; }
        .filter-input:focus { outline: none; border-color: #4f46e5; box-shadow: 0 0 0 3px rgba(79, 70, 229, 0.1); }
        .btn-search-blue { background: #4f46e5; color: white; border: none; border-radius: 8px; padding: 0.6rem 1rem; width: 100%; font-weight: 500; transition: background 0.2s; }
        .btn-search-blue:hover { background: #4338ca; }
        .btn-reset { background: #fff; border: 1px solid #e5e7eb; color: #374151; border-radius: 8px; padding: 0.6rem 1rem; width: 100%; font-weight: 500; transition: background 0.2s; }
        .btn-reset:hover { background: #f3f4f6; }

        /* Table */
        .table-container { background: #fff; border-radius: 12px; border: 1px solid #f3f4f6; box-shadow: 0 4px 6px -1px rgba(0,0,0,0.02); overflow-x: auto; max-width: 100%; margin-bottom: 2rem; }
        .table { margin-bottom: 0; width: 100%; border-collapse: collapse; table-layout: fixed; min-width: 1400px; }
        .table thead th { background: #f9fafb; color: #374151; font-weight: 600; font-size: 0.75rem; text-transform: uppercase; letter-spacing: 0.05em; padding: 10px 15px; border-bottom: 1px solid #e5e7eb; white-space: nowrap; }
        .table tbody td { padding: 10px 15px; vertical-align: middle; border-bottom: 1px solid #f3f4f6; font-size: 0.85rem; color: #4b5563; white-space: nowrap; overflow: hidden; text-overflow: ellipsis; }
        .table tbody tr:hover { background-color: #f9fafb; }
        
        .date-red { color: #dc2626; font-weight: 500; }
        .serial-blue { color: #4f46e5; font-weight: 600; }
        .emp-id-dark { color: #111827; font-weight: 700; }
        
        .badge-device { background: #e0e7ff; color: #4338ca; padding: 0.35rem 0.75rem; border-radius: 6px; font-weight: 600; font-size: 0.75rem; }
        
        .badge-status { padding: 0.35rem 0.75rem; border-radius: 6px; font-weight: 600; font-size: 0.75rem; display: inline-flex; align-items: center; gap: 0.4rem; }
        .status-returned { background: #dcfce7; color: #166534; }
        .status-pending { background: #fef3c7; color: #92400e; }
        .status-missing { background: #fee2e2; color: #991b1b; }

        .btn-action { background: none; border: 1px solid #e5e7eb; border-radius: 6px; color: #6b7280; width: 32px; height: 32px; display: inline-flex; align-items: center; justify-content: center; transition: all 0.2s; }
        .btn-action:hover { background: #f3f4f6; color: #111827; }

        /* Pagination */
        .pagination-container { padding: 1rem 1.25rem; border-top: 1px solid #e5e7eb; display: flex; justify-content: space-between; align-items: center; background: #fff; }
        .pagination-info { color: #6b7280; font-size: 0.85rem; }
        .pagination { margin: 0; gap: 0.25rem; }
        .page-item .page-link { border: 1px solid #e5e7eb; color: #374151; border-radius: 6px; padding: 0.4rem 0.75rem; font-size: 0.85rem; font-weight: 500; margin: 0 2px; }
        .page-item.active .page-link { background: #4f46e5; border-color: #4f46e5; color: #fff; }

        /* Responsive Overrides */
        @media (max-width: 767.98px) {
            .sidebar-column {
                height: auto !important;
                position: relative !important;
                padding: 15px 10px !important;
                box-shadow: 0 2px 10px rgba(0,0,0,0.05) !important;
                z-index: 100 !important;
            }
            .sidebar-logo-container {
                margin-bottom: 12px !important;
            }
            .sidebar-logo-container img {
                max-width: 100px !important;
            }
            .sidebar-column .nav {
                flex-direction: row !important;
                flex-wrap: wrap !important;
                justify-content: center !important;
                gap: 6px !important;
            }
            .sidebar-column .nav-item {
                width: auto !important;
            }
            .sidebar-column .nav-link {
                margin: 0 !important;
                padding: 6px 12px !important;
                font-size: 13px !important;
                border-radius: 6px !important;
            }
            .sidebar-column .btn-danger {
                width: auto !important;
                margin: 0 !important;
                padding: 6px 12px !important;
                font-size: 13px !important;
                border-radius: 6px !important;
            }
            .col-md-9.col-lg-10 {
                height: auto !important;
                overflow-y: visible !important;
                padding: 1.5rem 1rem !important;
            }
            .page-header {
                flex-direction: column !important;
                align-items: stretch !important;
                gap: 1rem !important;
            }
            .btn-export {
                width: 100% !important;
                text-align: center !important;
            }
            .filter-section {
                padding: 1rem !important;
            }
            .filter-section form {
                row-gap: 1rem !important;
            }
            .filter-section .col-md-4,
            .filter-section .col-md-2 {
                width: 100% !important;
            }
            .pagination-container {
                flex-direction: column !important;
                gap: 1.25rem !important;
                align-items: center !important;
                text-align: center !important;
            }
            .pagination-container .d-flex {
                flex-direction: column !important;
                gap: 1rem !important;
                width: 100% !important;
            }
            .pagination-container form {
                width: 100% !important;
            }
            .pagination-container form select {
                width: 100% !important;
            }
            .pagination {
                justify-content: center !important;
            }
        }
    </style>
</head>
<body>
<div class="container-fluid p-0">
<div class="row g-0">
<?php include 'sidebar.php'; ?>

<div class="col-md-9 col-lg-10 p-4" style="height: 100vh; overflow-y: auto;">
    
    <!-- HEADER -->
    <div class="page-header">
        <div>
            <h1 class="page-title"><i class="fa-solid fa-history text-primary"></i> Resigned User Device History</h1>
            <p class="page-subtitle">Track devices assigned to resigned users and their return status.</p>
        </div>
        <a class="btn-export" style="background: #16a34a; border-color: #16a34a; color: #fff; text-decoration: none;" href="?export=csv&search=<?= urlencode($search_query) ?>&from_date=<?= urlencode($from_date) ?>&to_date=<?= urlencode($to_date) ?>&department=<?= urlencode($department_filter) ?>"><i class="fa-solid fa-file-csv me-2"></i> Export CSV</a>
    </div>

    <!-- STATS CARDS -->
    <div class="stats-grid">
        <div class="stat-card">
            <div class="stat-icon icon-users"><i class="fa-solid fa-user-group"></i></div>
            <div class="stat-info">
                <h5>Total Resigned Users</h5>
                <p class="value"><?= $stats['users_this_month'] ?></p>
                <p class="sub">This Month</p>
            </div>
        </div>
        <div class="stat-card">
            <div class="stat-icon icon-devices"><i class="fa-solid fa-laptop"></i></div>
            <div class="stat-info">
                <h5>Total Devices Assigned</h5>
                <p class="value"><?= $stats['devices_this_month'] ?></p>
                <p class="sub">This Month</p>
            </div>
        </div>
        <div class="stat-card">
            <div class="stat-icon icon-returned"><i class="fa-solid fa-circle-check"></i></div>
            <div class="stat-info">
                <h5>Devices Returned</h5>
                <p class="value"><?= $stats['returned'] ?></p>
                <p class="sub"><?= $returned_pct ?>% Returned</p>
            </div>
        </div>
        <div class="stat-card">
            <div class="stat-icon icon-pending"><i class="fa-solid fa-hourglass-half"></i></div>
            <div class="stat-info">
                <h5>Pending Returns</h5>
                <p class="value"><?= $stats['pending'] ?></p>
                <p class="sub"><?= $pending_pct ?>% Pending</p>
            </div>
        </div>
    </div>

    <!-- FILTER SECTION -->
    <div class="filter-section">
        <form action="user_history.php" method="GET" class="row g-3 align-items-end">
            <div class="col-md-4">
                <label class="filter-label">Search Resigned User</label>
                <div class="d-flex gap-2">
                    <input type="text" name="search" class="filter-input" placeholder="Search by Employee ID, Name..." value="<?= htmlspecialchars($search_query) ?>">
                    <button type="submit" class="btn-search-blue" style="width: auto;"><i class="fa-solid fa-magnifying-glass"></i></button>
                </div>
            </div>
            <div class="col-md-2">
                <label class="filter-label">From Date</label>
                <input type="date" name="from_date" class="filter-input" value="<?= htmlspecialchars($from_date) ?>">
            </div>
            <div class="col-md-2">
                <label class="filter-label">To Date</label>
                <input type="date" name="to_date" class="filter-input" value="<?= htmlspecialchars($to_date) ?>">
            </div>
            <div class="col-md-2">
                <label class="filter-label">Department</label>
                <select name="department" class="filter-input">
                    <option value="">All Departments</option>
                    <?php foreach ($departments as $dept): ?>
                        <option value="<?= htmlspecialchars($dept) ?>" <?= $department_filter === $dept ? 'selected' : '' ?>><?= htmlspecialchars($dept) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="col-md-2">
                <a href="user_history.php" class="btn-reset text-decoration-none text-center d-block"><i class="fa-solid fa-rotate-left me-2"></i> Reset</a>
            </div>
        </form>
    </div>

    <!-- DATA TABLE -->
    <div class="table-container">
        <div>
            <table class="table">
                <thead>
                    <tr>
                        <th style="width: 50px;">#</th>
                        <th style="width: 140px;">Cleared Date</th>
                        <th style="width: 100px;">Emp ID</th>
                        <th style="width: 150px;">Name</th>
                        <th style="width: 150px;">Designation</th>
                        <th style="width: 120px;">Dept</th>
                        <th style="width: 120px;">Resign Date</th>
                        <th style="width: 120px;">Last Day</th>
                        <th style="width: 100px;">Device</th>
                        <th style="width: 150px;">Purbani S/N</th>
                        <th style="width: 120px;">Status</th>
                        <th style="width: 80px;">Action</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (empty($records)): ?>
                        <tr><td colspan="12" class="text-center py-5 text-muted"><i class="fa-solid fa-folder-open mb-2" style="font-size:2rem; opacity:0.5;"></i><br>No records found.</td></tr>
                    <?php else: ?>
                        <?php 
                        $i = $offset + 1;
                        foreach ($records as $row): 
                            // Status formatting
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
                                <td><?= $i++ ?></td>
                                <td><?= date('d M Y, h:i A', strtotime($row['clearance_date'])) ?></td>
                                <td class="emp-id-dark"><?= htmlspecialchars($row['emp_id']) ?></td>
                                <td><?= htmlspecialchars($row['emp_name']) ?></td>
                                <td><?= htmlspecialchars($row['designation']) ?></td>
                                <td><?= htmlspecialchars($row['department']) ?></td>
                                <td class="date-red"><?= !empty($row['resign_date']) ? date('d M Y', strtotime($row['resign_date'])) : 'N/A' ?></td>
                                <td class="date-red"><?= !empty($row['last_working_date']) ? date('d M Y', strtotime($row['last_working_date'])) : 'N/A' ?></td>
                                <td><span class="badge-device"><?= strtoupper(htmlspecialchars($row['device_category'])) ?></span></td>
                                <td class="serial-blue"><?= htmlspecialchars($row['purbani_serial_number']) ?></td>
                                <td>
                                    <span class="badge-status <?= $status_class ?>">
                                        <i class="fa-solid <?= $status_icon ?>"></i> <?= htmlspecialchars($status) ?>
                                    </span>
                                </td>
                                <td>
                                    <button class="btn-action view-details-btn" 
                                            title="View Details"
                                            data-emp-id="<?= htmlspecialchars($row['emp_id']) ?>"
                                            data-emp-name="<?= htmlspecialchars($row['emp_name']) ?>"
                                            data-designation="<?= htmlspecialchars($row['designation']) ?>"
                                            data-department="<?= htmlspecialchars($row['department']) ?>"
                                            data-resign-date="<?= !empty($row['resign_date']) ? date('d M Y', strtotime($row['resign_date'])) : 'N/A' ?>"
                                            data-last-day="<?= !empty($row['last_working_date']) ? date('d M Y', strtotime($row['last_working_date'])) : 'N/A' ?>"
                                            data-device-cat="<?= strtoupper(htmlspecialchars($row['device_category'])) ?>"
                                            data-purbani-sn="<?= htmlspecialchars($row['purbani_serial_number']) ?>"
                                            data-original-sn="<?= htmlspecialchars($row['original_prd_serial_number'] ?? 'N/A') ?>"
                                            data-clearance-date="<?= date('d M Y, h:i A', strtotime($row['clearance_date'])) ?>"
                                            data-status="<?= htmlspecialchars($status) ?>"
                                            data-condition="<?= htmlspecialchars($row['item_condition'] ?? 'Good') ?>">
                                        <i class="fa-regular fa-eye"></i>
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
                Showing <?= min($offset + 1, $total_records) ?> to <?= min($offset + $limit, $total_records) ?> of <?= $total_records ?> entries
            </div>
            
            <div class="d-flex align-items-center gap-3">
                <form action="user_history.php" method="GET" class="m-0">
                    <input type="hidden" name="search" value="<?= htmlspecialchars($search_query) ?>">
                    <input type="hidden" name="from_date" value="<?= htmlspecialchars($from_date) ?>">
                    <input type="hidden" name="to_date" value="<?= htmlspecialchars($to_date) ?>">
                    <input type="hidden" name="department" value="<?= htmlspecialchars($department_filter) ?>">
                    <select name="limit" class="filter-input" style="padding: 0.4rem 1.5rem 0.4rem 0.75rem;" onchange="this.form.submit()">
                        <option value="10" <?= $limit == 10 ? 'selected' : '' ?>>10 / page</option>
                        <option value="25" <?= $limit == 25 ? 'selected' : '' ?>>25 / page</option>
                        <option value="50" <?= $limit == 50 ? 'selected' : '' ?>>50 / page</option>
                    </select>
                </form>
                
                <nav>
                    <ul class="pagination">
                        <li class="page-item <?= $page <= 1 ? 'disabled' : '' ?>">
                            <a class="page-link" href="?page=<?= max(1, $page - 1) ?>&limit=<?= $limit ?>&search=<?= urlencode($search_query) ?>&from_date=<?= urlencode($from_date) ?>&to_date=<?= urlencode($to_date) ?>&department=<?= urlencode($department_filter) ?>"><i class="fa-solid fa-chevron-left"></i></a>
                        </li>
                        
                        <?php
                        // Show few pages logic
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

<!-- Details Modal -->
<div class="modal fade" id="detailsModal" tabindex="-1" aria-labelledby="detailsModalLabel" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered modal-lg">
        <div class="modal-content border-0 shadow-lg">
            <div class="modal-header bg-primary text-white">
                <h5 class="modal-title fw-bold" id="detailsModalLabel"><i class="fa-solid fa-circle-info me-2"></i> Clearance Details</h5>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body p-4">
                <div class="row g-4">
                    <div class="col-md-6 border-end">
                        <h6 class="text-uppercase text-secondary fw-bold mb-3" style="font-size: 0.8rem; letter-spacing: 0.05em;">Employee Information</h6>
                        <table class="table table-borderless table-sm">
                            <tr><td class="text-muted" style="width: 120px;">Name:</td><td id="modal-emp-name" class="fw-semibold text-dark"></td></tr>
                            <tr><td class="text-muted">Employee ID:</td><td id="modal-emp-id" class="fw-bold text-dark"></td></tr>
                            <tr><td class="text-muted">Designation:</td><td id="modal-designation" class="text-dark"></td></tr>
                            <tr><td class="text-muted">Department:</td><td id="modal-department" class="text-dark"></td></tr>
                            <tr><td class="text-muted">Resigned Date:</td><td id="modal-resign-date" class="text-danger fw-semibold"></td></tr>
                            <tr><td class="text-muted">Last Working:</td><td id="modal-last-day" class="text-danger fw-semibold"></td></tr>
                        </table>
                    </div>
                    <div class="col-md-6">
                        <h6 class="text-uppercase text-secondary fw-bold mb-3" style="font-size: 0.8rem; letter-spacing: 0.05em;">Asset & Status</h6>
                        <table class="table table-borderless table-sm">
                            <tr><td class="text-muted" style="width: 130px;">Device Category:</td><td><span id="modal-device-cat" class="badge bg-primary-subtle text-primary border border-primary-subtle"></span></td></tr>
                            <tr><td class="text-muted">Purbani S/N:</td><td id="modal-purbani-sn" class="fw-semibold text-primary"></td></tr>
                            <tr><td class="text-muted">Original S/N:</td><td id="modal-original-sn" class="text-dark"></td></tr>
                            <tr><td class="text-muted">Cleared Date:</td><td id="modal-clearance-date" class="text-dark"></td></tr>
                            <tr><td class="text-muted">Return Status:</td><td><span id="modal-status" class="badge"></span></td></tr>
                            <tr><td class="text-muted">Item Condition:</td><td><span id="modal-condition" class="badge"></span></td></tr>
                        </table>
                    </div>
                </div>
            </div>
            <div class="modal-footer border-0 bg-light">
                <button type="button" class="btn btn-secondary rounded-3" data-bs-dismiss="modal">Close</button>
            </div>
        </div>
    </div>
</div>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0-alpha3/dist/js/bootstrap.bundle.min.js"></script>
<script>
document.addEventListener('DOMContentLoaded', function() {
    const detailButtons = document.querySelectorAll('.view-details-btn');
    const modal = new bootstrap.Modal(document.getElementById('detailsModal'));

    detailButtons.forEach(button => {
        button.addEventListener('click', function() {
            // Get data attributes
            const empId = this.getAttribute('data-emp-id');
            const empName = this.getAttribute('data-emp-name');
            const designation = this.getAttribute('data-designation');
            const department = this.getAttribute('data-department');
            const resignDate = this.getAttribute('data-resign-date');
            const lastDay = this.getAttribute('data-last-day');
            const deviceCat = this.getAttribute('data-device-cat');
            const purbaniSn = this.getAttribute('data-purbani-sn');
            const originalSn = this.getAttribute('data-original-sn');
            const clearanceDate = this.getAttribute('data-clearance-date');
            const status = this.getAttribute('data-status');
            const condition = this.getAttribute('data-condition');

            // Populate modal fields
            document.getElementById('modal-emp-id').innerText = empId;
            document.getElementById('modal-emp-name').innerText = empName;
            document.getElementById('modal-designation').innerText = designation;
            document.getElementById('modal-department').innerText = department;
            document.getElementById('modal-resign-date').innerText = resignDate;
            document.getElementById('modal-last-day').innerText = lastDay;
            
            const deviceCatSpan = document.getElementById('modal-device-cat');
            deviceCatSpan.innerText = deviceCat;
            
            document.getElementById('modal-purbani-sn').innerText = purbaniSn;
            document.getElementById('modal-original-sn').innerText = originalSn;
            document.getElementById('modal-clearance-date').innerText = clearanceDate;

            // Status Badge formatting
            const statusSpan = document.getElementById('modal-status');
            statusSpan.innerText = status;
            statusSpan.className = 'badge'; // reset
            if (status.includes('Returned')) {
                statusSpan.classList.add('bg-success-subtle', 'text-success', 'border', 'border-success-subtle');
            } else if (status === 'Missing') {
                statusSpan.classList.add('bg-danger-subtle', 'text-danger', 'border', 'border-danger-subtle');
            } else {
                statusSpan.classList.add('bg-warning-subtle', 'text-warning-emphasis', 'border', 'border-warning-subtle');
            }

            // Condition Badge formatting
            const conditionSpan = document.getElementById('modal-condition');
            conditionSpan.innerText = condition;
            conditionSpan.className = 'badge'; // reset
            if (condition === 'Good') {
                conditionSpan.classList.add('bg-success-subtle', 'text-success', 'border', 'border-success-subtle');
            } else if (condition === 'Minor Wear') {
                conditionSpan.classList.add('bg-info-subtle', 'text-info-emphasis', 'border', 'border-info-subtle');
            } else if (condition === 'Damaged') {
                conditionSpan.classList.add('bg-warning-subtle', 'text-warning-emphasis', 'border', 'border-warning-subtle');
            } else {
                conditionSpan.classList.add('bg-danger-subtle', 'text-danger', 'border', 'border-danger-subtle');
            }

            // Show modal
            modal.show();
        });
    });
});
</script>
</body>
</html>