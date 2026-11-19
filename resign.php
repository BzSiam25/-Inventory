<?php
include('config.php');
if (session_status() === PHP_SESSION_NONE) {
    session_set_cookie_params([
        'lifetime' => 0,
        'path' => '/',
        'domain' => '',
        'secure' => (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off'),
        'httponly' => true,
        'samesite' => 'Lax'
    ]);
    session_start();
}
if (!isset($_SESSION['emp_id'])) {
    header("Location: login.php");
    exit();
}

$message = "";
$alert_type = "";
$assigned_assets = [];
$searched_emp_id = "";
$emp_details = null;

if ($_SERVER['REQUEST_METHOD'] == 'POST') {
    if (isset($_POST['action']) && $_POST['action'] == 'search') {
        $searched_emp_id = trim($_POST['emp_id']);

        // 1. Fetch employee details from employee_info
        try {
            $stmt_emp = $pdo->prepare("SELECT name, department, designation FROM employee_info WHERE emp_id = ? LIMIT 1");
            $stmt_emp->execute([$searched_emp_id]);
            $emp_row = $stmt_emp->fetch(PDO::FETCH_ASSOC);
            if ($emp_row) {
                $emp_details = [
                    'name' => $emp_row['name'],
                    'dept' => $emp_row['department'] ?? 'N/A',
                    'desig' => $emp_row['designation'] ?? 'N/A'
                ];
            }
        } catch (Exception $e) {}

        // 2. Direct Query on Master assets table
        try {
            $query = "SELECT 
                        a.id,
                        a.category_id,
                        COALESCE(c.name, c.slug, a.item_name, 'Device') AS category_display,
                        a.purbani_serial_number,
                        a.prd_serial_number,
                        a.item_name,
                        a.brand_model,
                        JSON_UNQUOTE(JSON_EXTRACT(a.custom_fields, '$.existing_user')) AS existing_user,
                        JSON_UNQUOTE(JSON_EXTRACT(a.custom_fields, '$.existing_dept')) AS existing_dept,
                        JSON_UNQUOTE(JSON_EXTRACT(a.custom_fields, '$.existing_user_designation')) AS existing_user_designation
                      FROM assets a
                      LEFT JOIN categories c ON a.category_id = c.id
                      WHERE (
                          JSON_UNQUOTE(JSON_EXTRACT(a.custom_fields, '$.existing_user_id')) = :emp_id
                          OR JSON_UNQUOTE(JSON_EXTRACT(a.custom_fields, '$.purchased_for_user_id')) = :emp_id
                          OR JSON_UNQUOTE(JSON_EXTRACT(a.custom_fields, '$.user_id')) = :emp_id
                          OR a.emp_id = :emp_id" . ($emp_details && !empty($emp_details['name']) ? " OR JSON_UNQUOTE(JSON_EXTRACT(a.custom_fields, '$.existing_user')) = :emp_name OR JSON_UNQUOTE(JSON_EXTRACT(a.custom_fields, '$.existing_user_name')) = :emp_name" : "") . "
                      )
                      AND a.delete_flag = 0 
                      AND a.scrap_flag = 0 
                      AND a.transfer_flag = 0";

            $stmt = $pdo->prepare($query);
            $params = [':emp_id' => $searched_emp_id];
            if ($emp_details && !empty($emp_details['name'])) {
                $params[':emp_name'] = $emp_details['name'];
            }
            $stmt->execute($params);
            $results = $stmt->fetchAll(PDO::FETCH_ASSOC);

            if ($results) {
                foreach ($results as $row) {
                    $assigned_assets[] = [
                        'table' => $row['category_display'],
                        'purbani_serial_number' => $row['purbani_serial_number'],
                        'item_name' => $row['item_name'],
                        'brand_model' => $row['brand_model']
                    ];
                    if (!$emp_details && !empty($row['existing_user'])) {
                        $emp_details = [
                            'name' => $row['existing_user'],
                            'dept' => $row['existing_dept'] ?? 'N/A',
                            'desig' => $row['existing_user_designation'] ?? 'N/A'
                        ];
                    }
                }
            }
        } catch (Exception $e) {
            error_log("Search assets error: " . $e->getMessage());
        }

        if (empty($assigned_assets)) {
            $message = "No active assets found for Employee ID: " . htmlspecialchars($searched_emp_id);
            $alert_type = "warning";
        }
    } elseif (isset($_POST['action']) && $_POST['action'] == 'release') {
        $searched_emp_id = trim($_POST['emp_id']);
        $resign_date = !empty($_POST['resign_date']) ? $_POST['resign_date'] : null;
        $last_working_date = !empty($_POST['last_working_date']) ? $_POST['last_working_date'] : null;
        $release_date_str = date('Y-M-d h:i A');
        $comment_append = "[Cleared to IT Stock on $release_date_str]";
        $released_count = 0;

        $return_status_arr = $_POST['return_status'] ?? [];
        $item_condition_arr = $_POST['item_condition'] ?? [];
        $asset_tables = $_POST['asset_tables'] ?? [];

        foreach ($asset_tables as $psn => $cat_name) {
            $r_status = $return_status_arr[$psn] ?? 'Returned to IT';
            $i_condition = $item_condition_arr[$psn] ?? 'Good';

            try {
                // Fetch asset record from master table
                $stmt_fetch = $pdo->prepare("
                    SELECT 
                        a.id,
                        a.purbani_serial_number,
                        a.prd_serial_number,
                        a.item_name,
                        a.comments,
                        JSON_UNQUOTE(JSON_EXTRACT(a.custom_fields, '$.existing_user')) AS existing_user,
                        JSON_UNQUOTE(JSON_EXTRACT(a.custom_fields, '$.existing_dept')) AS existing_dept,
                        JSON_UNQUOTE(JSON_EXTRACT(a.custom_fields, '$.existing_user_designation')) AS existing_user_designation
                    FROM assets a
                    WHERE a.purbani_serial_number = :psn
                    LIMIT 1
                ");
                $stmt_fetch->execute([':psn' => $psn]);
                $item = $stmt_fetch->fetch(PDO::FETCH_ASSOC);

                if ($item) {
                    // Record into user_history
                    $stmt_hist = $pdo->prepare("
                        INSERT INTO user_history (
                            emp_id, emp_name, designation, department, 
                            resign_date, last_working_date, device_category, 
                            purbani_serial_number, original_prd_serial_number, 
                            return_status, item_condition
                        ) VALUES (
                            :emp_id, :emp_name, :designation, :department, 
                            :resign_date, :last_working_date, :device_category, 
                            :purbani_serial_number, :original_prd_serial_number, 
                            :return_status, :item_condition
                        )
                    ");
                    $stmt_hist->execute([
                        ':emp_id' => $searched_emp_id,
                        ':emp_name' => $item['existing_user'] ?? 'N/A',
                        ':designation' => $item['existing_user_designation'] ?? 'N/A',
                        ':department' => $item['existing_dept'] ?? 'N/A',
                        ':resign_date' => $resign_date,
                        ':last_working_date' => $last_working_date,
                        ':device_category' => !empty($item['item_name']) ? $item['item_name'] : $cat_name,
                        ':purbani_serial_number' => $psn,
                        ':original_prd_serial_number' => $item['prd_serial_number'] ?? 'N/A',
                        ':return_status' => $r_status,
                        ':item_condition' => $i_condition
                    ]);

                    // Update master assets record (set user fields to IT Stock / NULL and append clearance note)
                    $new_comments = trim(($item['comments'] ?? '') . ' | ' . $comment_append, ' |');
                    $stmt_upd = $pdo->prepare("
                        UPDATE assets 
                        SET 
                            present_condition = :i_condition,
                            comments = :comments,
                            custom_fields = JSON_SET(
                                COALESCE(custom_fields, '{}'),
                                '$.existing_user_id', NULL,
                                '$.existing_user', 'IT Stock',
                                '$.existing_user_designation', 'N/A',
                                '$.existing_dept', 'IT',
                                '$.purchased_for_user_id', NULL,
                                '$.purchased_for_user', 'IT Stock',
                                '$.user_id', NULL,
                                '$.return_status', :r_status,
                                '$.item_condition', :i_condition_json
                            )
                        WHERE purbani_serial_number = :psn
                    ");
                    $stmt_upd->execute([
                        ':i_condition' => $i_condition,
                        ':comments' => $new_comments,
                        ':r_status' => $r_status,
                        ':i_condition_json' => $i_condition,
                        ':psn' => $psn
                    ]);

                    $released_count += $stmt_upd->rowCount();
                }
            } catch (Exception $e) {
                error_log("Clearance error for asset $psn: " . $e->getMessage());
                $message .= " Error clearing asset $psn: " . $e->getMessage() . ".";
            }
        }

        if ($released_count > 0) {
            $message = "Successfully released $released_count asset(s) and saved to User History!";
            $alert_type = "success";
        } elseif (!$message) {
            $message = "Error: No assets found to release.";
            $alert_type = "danger";
        }
        $searched_emp_id = "";
    }
}
// Calculate Stats
$total_processed = 0;
$pending_return = 0;
$completed = 0;
$active_clearance = count($assigned_assets);

try {
    $stmt_stats = $pdo->query("SELECT return_status FROM user_history");
    while ($row = $stmt_stats->fetch(PDO::FETCH_ASSOC)) {
        $total_processed++;
        if ($row['return_status'] === 'Returned to IT') {
            $completed++;
        } else {
            $pending_return++;
        }
    }
} catch (Exception $e) {}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>IT Asset Clearance - Purbani IT</title>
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

        .main-content-resign {
            height: 100vh;
            overflow-y: auto;
            padding: 1.25rem 1.5rem;
        }

        .main-content-resign::-webkit-scrollbar {
            width: 6px;
        }
        .main-content-resign::-webkit-scrollbar-track {
            background: #F1F5F9;
        }
        .main-content-resign::-webkit-scrollbar-thumb {
            background: #CBD5E1;
            border-radius: 4px;
        }
        .main-content-resign::-webkit-scrollbar-thumb:hover {
            background: #94A3B8;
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
        .stat-icon.blue { background: #EFF6FF; color: #2563EB; }
        .stat-icon.orange { background: #FFF7ED; color: #EA580C; }
        .stat-icon.green { background: #F0FDF4; color: #16A34A; }
        .stat-icon.purple { background: #FAF5FF; color: #9333EA; }
        .stat-details h4 { margin: 0; font-size: 1.25rem; font-weight: 700; color: #0F172A; line-height: 1.2; }
        .stat-details p { margin: 0; font-size: 0.72rem; color: #64748B; font-weight: 600; text-transform: uppercase; letter-spacing: 0.4px; }

        /* Card Base */
        .base-card-compact {
            background: #FFFFFF;
            border-radius: 10px;
            padding: 1rem 1.25rem;
            border: 1px solid #E2E8F0;
            box-shadow: 0 1px 4px rgba(0, 0, 0, 0.03);
            margin-bottom: 1rem;
        }

        .section-label {
            background: #F8FAFC;
            padding: 5px 10px;
            border-left: 3px solid #3B82F6;
            font-weight: 700;
            margin-bottom: 10px;
            font-size: 0.78rem;
            color: #0F172A;
            border-radius: 4px;
            display: flex;
            align-items: center;
            gap: 6px;
        }

        .form-label {
            font-weight: 600 !important;
            color: #475569 !important;
            font-size: 0.74rem !important;
            margin-bottom: 3px !important;
            text-transform: uppercase !important;
            letter-spacing: 0.3px !important;
        }

        .form-control, .form-select {
            height: 35px !important;
            border-radius: 6px !important;
            padding: 0.35rem 0.65rem !important;
            border: 1px solid #CBD5E1 !important;
            background-color: #FFFFFF !important;
            font-size: 0.82rem !important;
            color: #0F172A !important;
        }
        .form-control:focus, .form-select:focus {
            border-color: #3B82F6 !important;
            box-shadow: 0 0 0 2px rgba(59, 130, 246, 0.15) !important;
        }

        /* Search Section */
        .search-container {
            display: flex;
            gap: 8px;
            align-items: center;
        }
        .search-input {
            flex: 1;
            height: 36px !important;
            border: 1px solid #CBD5E1 !important;
            border-radius: 6px !important;
            font-size: 0.82rem !important;
            padding: 0.35rem 0.75rem !important;
        }
        .btn-search {
            height: 36px;
            padding: 0 16px;
            background: linear-gradient(135deg, #3B82F6, #2563EB);
            color: #FFFFFF;
            border: none;
            border-radius: 6px;
            font-weight: 600;
            font-size: 0.82rem;
            display: inline-flex;
            align-items: center;
            gap: 6px;
            transition: all 0.2s;
            box-shadow: 0 2px 6px rgba(37, 99, 235, 0.2);
        }
        .btn-search:hover {
            background: linear-gradient(135deg, #2563EB, #1D4ED8);
            color: #FFFFFF;
            transform: translateY(-1px);
            box-shadow: 0 4px 10px rgba(37, 99, 235, 0.3);
        }

        /* Profile Section */
        .profile-header {
            display: flex;
            align-items: center;
            gap: 14px;
            padding-bottom: 0.75rem;
            margin-bottom: 0.75rem;
            border-bottom: 1px solid #F1F5F9;
        }
        .profile-avatar {
            width: 38px;
            height: 38px;
            background: #EEF2FF;
            color: #4F46E5;
            border-radius: 9px;
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 1rem;
            font-weight: 700;
            flex-shrink: 0;
        }
        .profile-info h3 {
            margin: 0 0 2px;
            font-size: 0.95rem;
            font-weight: 700;
            color: #0F172A;
        }
        .profile-info .profile-meta {
            display: flex;
            flex-wrap: wrap;
            gap: 8px;
            font-size: 0.78rem;
            color: #64748B;
        }
        .profile-chip {
            background: #F1F5F9;
            padding: 2px 8px;
            border-radius: 4px;
            border: 1px solid #E2E8F0;
            font-size: 0.74rem;
            font-weight: 500;
            color: #334155;
            display: inline-flex;
            align-items: center;
            gap: 4px;
        }
        
        /* Table Styles */
        .table-responsive {
            border-radius: 8px;
            border: 1px solid #E2E8F0;
            max-height: 280px;
            overflow-y: auto;
        }
        .table {
            margin-bottom: 0;
            font-size: 0.82rem;
        }
        .table thead th {
            background: #0F172A;
            color: #FFFFFF;
            position: sticky;
            top: 0;
            z-index: 10;
            font-weight: 600;
            text-transform: uppercase;
            font-size: 0.72rem;
            letter-spacing: 0.5px;
            padding: 7px 10px;
            border-bottom: none;
        }
        .table tbody td {
            padding: 6px 10px;
            vertical-align: middle;
            color: #334155;
            border-bottom: 1px solid #F1F5F9;
            font-size: 0.82rem;
        }
        .table tbody tr:hover {
            background-color: #F8FAFC;
        }
        
        .badge-cat {
            background: #F1F5F9;
            color: #475569;
            padding: 2px 6px;
            border-radius: 4px;
            font-weight: 600;
            font-size: 0.72rem;
            border: 1px solid #E2E8F0;
        }

        .sn-chip {
            font-family: 'Consolas', monospace;
            font-size: 0.78rem;
            font-weight: 600;
            color: #2563EB;
            background: #EFF6FF;
            border: 1px solid #DBEAFE;
            padding: 2px 6px;
            border-radius: 4px;
            display: inline-block;
        }
        
        .form-select-sm-compact {
            height: 30px !important;
            padding: 0.15rem 0.5rem !important;
            font-size: 0.78rem !important;
            border-radius: 5px !important;
        }

        .btn-release {
            background: linear-gradient(135deg, #3B82F6, #1D4ED8);
            color: #FFFFFF;
            padding: 7px 18px;
            border-radius: 6px;
            font-weight: 600;
            font-size: 0.84rem;
            border: none;
            transition: all 0.2s;
            box-shadow: 0 3px 8px rgba(37, 99, 235, 0.22);
            display: inline-flex;
            align-items: center;
            gap: 6px;
        }
        .btn-release:hover {
            background: linear-gradient(135deg, #2563EB, #1E40AF);
            transform: translateY(-1px);
            box-shadow: 0 5px 12px rgba(37, 99, 235, 0.32);
            color: #FFFFFF;
        }
    </style>
</head>
<body>
<div class="container-fluid p-0">
<div class="row g-0">
<!-- SIDEBAR -->
<?php include 'sidebar.php'; ?>

<!-- MAIN CONTENT -->
<div class="col-md-9 col-lg-10 main-content-resign">
    <div style="max-width: 1050px; margin: 0 auto;">
        
        <!-- Header -->
        <div class="dashboard-header">
            <div class="header-title-group">
                <div class="header-icon-badge">
                    <i class="fa-solid fa-clipboard-user"></i>
                </div>
                <div>
                    <h1 class="dashboard-title">IT Asset Clearance & Release</h1>
                    <p class="dashboard-subtitle">Search resigning employee, inspect assigned IT assets, and process clearance handover</p>
                </div>
            </div>
        </div>

        <!-- STATS CARDS -->
        <div class="stats-grid">
            <div class="stat-card">
                <div class="stat-icon blue"><i class="fa-solid fa-spinner"></i></div>
                <div class="stat-details">
                    <h4><?= $active_clearance ?></h4>
                    <p>Active Clearance</p>
                </div>
            </div>
            <div class="stat-card">
                <div class="stat-icon orange"><i class="fa-solid fa-boxes-packing"></i></div>
                <div class="stat-details">
                    <h4><?= $pending_return ?></h4>
                    <p>Pending Return</p>
                </div>
            </div>
            <div class="stat-card">
                <div class="stat-icon green"><i class="fa-solid fa-check-double"></i></div>
                <div class="stat-details">
                    <h4><?= $completed ?></h4>
                    <p>Completed</p>
                </div>
            </div>
            <div class="stat-card">
                <div class="stat-icon purple"><i class="fa-solid fa-chart-line"></i></div>
                <div class="stat-details">
                    <h4><?= $total_processed ?></h4>
                    <p>Total Processed</p>
                </div>
            </div>
        </div>

        <?php if ($message): ?>
            <div class="alert alert-<?= $alert_type ?> mb-3 py-2 px-3 shadow-xs rounded-2" style="font-size: 0.82rem;">
                <i class="fa-solid fa-circle-info me-1.5"></i> <?= $message ?>
            </div>
        <?php endif; ?>

        <!-- SEARCH SECTION -->
        <div class="base-card-compact">
            <div class="section-label mb-2"><i class="fa-solid fa-magnifying-glass text-primary"></i> SEARCH RESIGNING EMPLOYEE</div>
            <form action="resign.php" method="POST">
                <input type="hidden" name="action" value="search">
                <div class="search-container">
                    <input type="text" class="form-control search-input" name="emp_id" placeholder="Enter Employee ID (e.g., 18003835 or 2026)" required value="<?= htmlspecialchars($searched_emp_id) ?>">
                    <button type="submit" class="btn-search"><i class="fa-solid fa-magnifying-glass"></i> Find Assets</button>
                </div>
            </form>
        </div>

        <?php if (!empty($assigned_assets)): ?>
            <!-- EMPLOYEE PROFILE & ASSETS -->
            <div class="base-card-compact">
                <div class="profile-header">
                    <div class="profile-avatar"><i class="fa-regular fa-user"></i></div>
                    <div class="profile-info">
                        <h3><?= htmlspecialchars($emp_details['name'] ?? 'Unknown Employee') ?></h3>
                        <div class="profile-meta">
                            <span class="profile-chip"><i class="fa-regular fa-id-badge text-primary"></i> ID: <strong><?= htmlspecialchars($searched_emp_id) ?></strong></span>
                            <span class="profile-chip"><i class="fa-solid fa-building text-info"></i> Dept: <?= htmlspecialchars($emp_details['dept'] ?? 'N/A') ?></span>
                            <span class="profile-chip"><i class="fa-solid fa-briefcase text-secondary"></i> Desig: <?= htmlspecialchars($emp_details['desig'] ?? 'N/A') ?></span>
                        </div>
                    </div>
                </div>

                <form action="resign.php" method="POST" id="releaseForm">
                    <input type="hidden" name="action" value="release">
                    <input type="hidden" name="emp_id" value="<?= htmlspecialchars($searched_emp_id) ?>">
                    
                    <div class="section-label d-flex justify-content-between align-items-center mb-2">
                        <span><i class="fa-solid fa-boxes-stacked text-primary"></i> Assigned Assets</span>
                        <span class="badge bg-primary px-2 py-0.5 rounded-pill" style="font-size: 0.72rem; font-weight: 600;"><?= count($assigned_assets) ?> Items</span>
                    </div>
                    
                    <div class="table-responsive mb-3">
                        <table class="table table-hover">
                            <thead>
                                <tr>
                                    <th style="width: 12%;">Category</th>
                                    <th style="width: 20%;">Purbani Serial No</th>
                                    <th style="width: 38%;">Item Details</th>
                                    <th style="width: 15%;">Return Status</th>
                                    <th style="width: 15%;">Condition</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($assigned_assets as $asset): ?>
                                    <tr>
                                        <td><span class="badge-cat"><?= strtoupper(htmlspecialchars($asset['table'])) ?></span></td>
                                        <td><span class="sn-chip"><?= htmlspecialchars($asset['purbani_serial_number']) ?></span></td>
                                        <td>
                                            <div class="fw-bold text-dark" style="font-size: 0.82rem;"><?= htmlspecialchars($asset['item_name']) ?></div>
                                            <small class="text-muted" style="font-size: 0.74rem;"><?= htmlspecialchars($asset['brand_model']) ?></small>
                                        </td>
                                        <td>
                                            <select name="return_status[<?= htmlspecialchars($asset['purbani_serial_number']) ?>]" class="form-select form-select-sm-compact">
                                                <option value="Returned to IT">Returned to IT</option>
                                                <option value="Missing">Missing</option>
                                                <option value="Pending">Pending</option>
                                            </select>
                                        </td>
                                        <td>
                                            <select name="item_condition[<?= htmlspecialchars($asset['purbani_serial_number']) ?>]" class="form-select form-select-sm-compact">
                                                <option value="Good">Good</option>
                                                <option value="Minor Wear">Minor Wear</option>
                                                <option value="Damaged">Damaged</option>
                                                <option value="Scrap">Scrap</option>
                                            </select>
                                        </td>
                                        <input type="hidden" name="asset_tables[<?= htmlspecialchars($asset['purbani_serial_number']) ?>]" value="<?= htmlspecialchars($asset['table']) ?>">
                                    </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>

                    <div class="row g-2 mb-3">
                        <div class="col-md-6">
                            <label class="form-label">Resign Date</label>
                            <input type="date" name="resign_date" class="form-control" required>
                        </div>
                        <div class="col-md-6">
                            <label class="form-label">Last Working Date</label>
                            <input type="date" name="last_working_date" class="form-control" required>
                        </div>
                    </div>

                    <div class="text-end border-top pt-2">
                        <button type="submit" class="btn-release" onclick="return confirm('Are you sure you want to release these assets and process clearance?');">
                            <i class="fa-solid fa-clipboard-check"></i> Finalize Clearance
                        </button>
                    </div>
                </form>
            </div>
        <?php endif; ?>
    </div>
</div>
</div>
</div>
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0-alpha3/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>