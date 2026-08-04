<?php
include('config.php');
session_set_cookie_params(['lifetime' => 0, 'path' => '/', 'domain' => '', 'secure' => false, 'httponly' => true, 'samesite' => 'Lax']);
session_start();
if (!isset($_SESSION['emp_id'])) {
    header("Location: login.php");
    exit();
}

$message = "";
$alert_type = "";
$assigned_assets = [];
$searched_emp_id = "";
$emp_details = null;

// 1. DYNAMIC TABLE DISCOVERY — clearance only applies to laptop + desktop_pc
$tables = [];
try {
    $stmt = $pdo->query("
        SELECT TABLE_NAME 
        FROM information_schema.COLUMNS 
        WHERE TABLE_SCHEMA = DATABASE() 
        AND COLUMN_NAME = 'purbani_serial_number'
        AND TABLE_NAME IN ('laptop', 'desktop_pc')
    ");
    while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
        $tables[] = $row['TABLE_NAME'];
    }
} catch (Exception $e) {}

// 2. DYNAMIC COLUMN MAPPING
function getTableMapping($pdo, $table) {
    $cols = [];
    try {
        $stmt = $pdo->query("DESCRIBE `$table`");
        while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
            $cols[] = $row['Field'];
        }
    } catch (Exception $e) {}
    
    $filter_col = in_array('existing_user_id', $cols) ? 'existing_user_id' : (in_array('user_id', $cols) ? 'user_id' : (in_array('emp_id', $cols) ? 'emp_id' : null));
    $name_col = in_array('existing_user', $cols) ? 'existing_user' : (in_array('existing_user_name', $cols) ? 'existing_user_name' : (in_array('user_name', $cols) ? 'user_name' : (in_array('purchased_for_user', $cols) ? 'purchased_for_user' : null)));
    $dept_col = in_array('existing_dept', $cols) ? 'existing_dept' : (in_array('user_dept', $cols) ? 'user_dept' : null);
    $desig_col = in_array('existing_user_designation', $cols) ? 'existing_user_designation' : (in_array('user_designation', $cols) ? 'user_designation' : null);
    $serial_col = in_array('prd_serial_number', $cols) ? 'prd_serial_number' : null;
    
    return [
        'filter_col' => $filter_col,
        'name_col' => $name_col,
        'dept_col' => $dept_col,
        'desig_col' => $desig_col,
        'serial_col' => $serial_col,
        'cols' => $cols
    ];
}

// 4. DATABASE VALIDATION
function ensureReturnColumns($pdo, $table, &$cols) {
    if (!in_array('return_status', $cols)) {
        try { $pdo->exec("ALTER TABLE `$table` ADD COLUMN `return_status` VARCHAR(100) DEFAULT NULL"); } catch (Exception $e) {}
        $cols[] = 'return_status';
    }
    if (!in_array('item_condition', $cols)) {
        try { $pdo->exec("ALTER TABLE `$table` ADD COLUMN `item_condition` VARCHAR(100) DEFAULT NULL"); } catch (Exception $e) {}
        $cols[] = 'item_condition';
    }
}

if ($_SERVER['REQUEST_METHOD'] == 'POST') {
    if (isset($_POST['action']) && $_POST['action'] == 'search') {
        $searched_emp_id = trim($_POST['emp_id']);

        foreach ($tables as $table) {
            $mapping = getTableMapping($pdo, $table);
            if (!$mapping['filter_col']) continue;

            $filter_col = $mapping['filter_col'];
            $name_col = $mapping['name_col'];
            $select_name = $name_col ? "`$name_col` AS existing_user" : "NULL AS existing_user";
            
            $dept_col = $mapping['dept_col'];
            $select_dept = $dept_col ? "`$dept_col` AS existing_dept" : "NULL AS existing_dept";

            // Make sure columns like item_name and brand_model exist to prevent errors
            $has_item_name = in_array('item_name', $mapping['cols']);
            $has_brand_model = in_array('brand_model', $mapping['cols']);
            $sel_item = $has_item_name ? "item_name" : "'' AS item_name";
            $sel_brand = $has_brand_model ? "brand_model" : "'' AS brand_model";
            $has_delete = in_array('delete_flag', $mapping['cols']);
            $has_scrap = in_array('scrap_flag', $mapping['cols']);
            $conds = ["`$filter_col` = :emp_id"];
            if ($has_delete) $conds[] = "delete_flag = 0";
            if ($has_scrap) $conds[] = "scrap_flag = 0";
            $where = implode(" AND ", $conds);

            $query = "SELECT purbani_serial_number, $sel_item, $sel_brand, $select_name, $select_dept FROM `$table` WHERE $where";
            try {
                $stmt = $pdo->prepare($query);
                $stmt->execute([':emp_id' => $searched_emp_id]);
                $results = $stmt->fetchAll(PDO::FETCH_ASSOC);

                if ($results) {
                    foreach ($results as $row) {
                        $assigned_assets[] = [
                            'table' => $table,
                            'purbani_serial_number' => $row['purbani_serial_number'],
                            'item_name' => $row['item_name'],
                            'brand_model' => $row['brand_model']
                        ];
                        if (!$emp_details && !empty($row['existing_user'])) {
                            $emp_details = ['name' => $row['existing_user'], 'dept' => $row['existing_dept']];
                        }
                    }
                }
            } catch (Exception $e) { }
        }

        if (empty($assigned_assets)) {
            $message = "No active assets found for Employee ID: " . htmlspecialchars($searched_emp_id);
            $alert_type = "warning";
        }
    } elseif (isset($_POST['action']) && $_POST['action'] == 'release') {
        $searched_emp_id = trim($_POST['emp_id']);
        $resign_date = !empty($_POST['resign_date']) ? $_POST['resign_date'] : null;
        $last_working_date = !empty($_POST['last_working_date']) ? $_POST['last_working_date'] : null;
        $release_date_str = date('d-M-Y h:i A');
        $comment_append = "[Cleared to IT Stock on $release_date_str]";
        $released_count = 0;

        $return_status_arr = $_POST['return_status'] ?? [];
        $item_condition_arr = $_POST['item_condition'] ?? [];
        $asset_tables = $_POST['asset_tables'] ?? [];

        foreach ($asset_tables as $psn => $table) {
            $mapping = getTableMapping($pdo, $table);
            if (!$mapping['filter_col']) continue;
            
            ensureReturnColumns($pdo, $table, $mapping['cols']);

            $r_status = $return_status_arr[$psn] ?? 'Returned to IT';
            $i_condition = $item_condition_arr[$psn] ?? 'Good';

            $serial_select = $mapping['serial_col'] ? "`{$mapping['serial_col']}`" : "NULL";
            $name_select = $mapping['name_col'] ? "`{$mapping['name_col']}`" : "NULL";
            $dept_select = $mapping['dept_col'] ? "`{$mapping['dept_col']}`" : "NULL";
            $desig_select = $mapping['desig_col'] ? "`{$mapping['desig_col']}`" : "NULL";
            $has_item_name = in_array('item_name', $mapping['cols']);
            $sel_item = $has_item_name ? "item_name" : "'Unknown' AS item_name";

            $fetch_query = "SELECT $serial_select AS original_serial, $name_select AS existing_user, $dept_select AS existing_dept, $desig_select AS existing_user_designation, $sel_item FROM `$table` WHERE purbani_serial_number = :psn";
            try {
                $stmt_fetch = $pdo->prepare($fetch_query);
                $stmt_fetch->execute([':psn' => $psn]);
                $item = $stmt_fetch->fetch(PDO::FETCH_ASSOC);

                if ($item) {
                    $hist_query = "INSERT INTO user_history (emp_id, emp_name, designation, department, resign_date, last_working_date, device_category, purbani_serial_number, original_prd_serial_number, return_status, item_condition) VALUES (:emp_id, :emp_name, :designation, :department, :resign_date, :last_working_date, :device_category, :purbani_serial_number, :original_prd_serial_number, :return_status, :item_condition)";
                    $stmt_hist = $pdo->prepare($hist_query);
                    $stmt_hist->execute([
                        ':emp_id' => $searched_emp_id,
                        ':emp_name' => $item['existing_user'] ?? 'N/A',
                        ':designation' => $item['existing_user_designation'] ?? 'N/A',
                        ':department' => $item['existing_dept'] ?? 'N/A',
                        ':resign_date' => $resign_date,
                        ':last_working_date' => $last_working_date,
                        ':device_category' => $item['item_name'],
                        ':purbani_serial_number' => $psn,
                        ':original_prd_serial_number' => $item['original_serial'] ?? 'N/A',
                        ':return_status' => $r_status,
                        ':item_condition' => $i_condition
                    ]);

                    // Set the assignment user key to NULL (FK is SET NULL on delete; 0 is invalid via FK).
                    $update_parts = ["`{$mapping['filter_col']}` = NULL", "return_status = :r_status", "item_condition = :i_condition"];
                    if (in_array('comments', $mapping['cols'])) $update_parts[] = "comments = CONCAT(IFNULL(comments, ''), ' | ', :comment)";
                    if ($mapping['name_col']) $update_parts[] = "`{$mapping['name_col']}` = 'IT Stock'";
                    if ($mapping['desig_col']) $update_parts[] = "`{$mapping['desig_col']}` = 'N/A'";
                    if ($mapping['dept_col']) $update_parts[] = "`{$mapping['dept_col']}` = 'IT'";

                    $update_query = "UPDATE `$table` SET " . implode(", ", $update_parts) . " WHERE purbani_serial_number = :psn";
                    $stmt_update = $pdo->prepare($update_query);
                    
                    $params = [':r_status' => $r_status, ':i_condition' => $i_condition, ':psn' => $psn];
                    if (in_array('comments', $mapping['cols'])) $params[':comment'] = $comment_append;
                    
                    $stmt_update->execute($params);
                    $released_count += $stmt_update->rowCount();
                }
            } catch (Exception $e) {
                error_log("Clearance error for table $table: " . $e->getMessage());
                $message .= " Error clearing from $table: " . $e->getMessage() . ".";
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
    <title>IT Asset Clearance</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0-alpha3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.7.2/css/all.min.css">
    <style>
        @import url('https://fonts.googleapis.com/css2?family=Outfit:wght@300;400;500;600;700&family=Inter:wght@300;400;500;600&display=swap');

        body {
            background: #f8fafc; position: sticky; top: 0; z-index: 10;
            font-family: 'Inter', sans-serif;
            font-size: 14px;
            color: #334155;
            margin: 0;
            padding: 0;
        }

        .main-content-wrapper {
            padding: 1rem 1rem;
            max-width: 1200px;
            margin: auto;
        }

        /* Top Title */
        .page-title {
            font-family: 'Outfit', sans-serif;
            color: #0f172a;
            font-weight: 800;
            font-size: 1.25rem;
            margin-bottom: 1rem;
            display: flex;
            align-items: center;
            gap: 10px;
        }

        /* Stats Cards */
        .stats-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(240px, 1fr));
            gap: 1rem;
            margin-bottom: 1rem;
        }
        .stat-card {
            background: #fff;
            border-radius: 12px;
            padding: 1rem;
            border: 1px solid #e2e8f0;
            box-shadow: 0 4px 6px -1px rgba(0, 0, 0, 0.05);
            display: flex;
            align-items: center;
            gap: 15px;
            transition: transform 0.2s;
        }
        .stat-card:hover { transform: translateY(-3px); }
        .stat-icon {
            width: 40px;
            height: 40px;
            border-radius: 12px;
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 1.1rem;
        }
        .stat-icon.blue { background: #e0f2fe; color: #0284c7; }
        .stat-icon.orange { background: #ffedd5; color: #ea580c; }
        .stat-icon.green { background: #dcfce7; color: #16a34a; }
        .stat-icon.purple { background: #f3e8ff; color: #9333ea; }
        .stat-details h4 { margin: 0; font-size: 1.25rem; font-weight: 700; color: #0f172a; }
        .stat-details p { margin: 0; font-size: 0.85rem; color: #64748b; font-weight: 500; text-transform: uppercase; letter-spacing: 0.5px; }

        /* Card Base */
        .base-card {
            background: #fff;
            border-radius: 12px;
            padding: 1rem;
            border: 1px solid #e2e8f0;
            box-shadow: 0 4px 6px -1px rgba(0, 0, 0, 0.05);
            margin-bottom: 1rem;
        }

        /* Search Section */
        .search-container {
            display: flex;
            gap: 15px;
            align-items: center;
        }
        .search-input {
            flex: 1;
            padding: 8px 16px;
            border: 2px solid #e2e8f0;
            border-radius: 8px;
            font-size: 15px;
            transition: border-color 0.3s;
        }
        .search-input:focus { border-color: #3b82f6; outline: none; }
        .btn-search {
            padding: 8px 20px;
            background: #2563eb;
            color: white;
            border: none;
            border-radius: 8px;
            font-weight: 600;
            transition: background 0.3s;
        }
        .btn-search:hover { background: #1d4ed8; color: white; }

        /* Profile Section */
        .profile-header {
            display: flex;
            align-items: center;
            gap: 20px;
            padding-bottom: 1rem;
            margin-bottom: 1rem;
            border-bottom: 1px solid #e2e8f0;
        }
        .profile-avatar {
            width: 48px;
            height: 48px;
            background: #e0e7ff;
            color: #4338ca;
            border-radius: 16px;
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 1.25rem;
            font-weight: 700;
        }
        .profile-info h3 { margin: 0 0 5px; font-size: 1.1rem; font-weight: 700; color: #0f172a; }
        .profile-info p { margin: 0; color: #64748b; font-size: 0.9rem; font-weight: 500; }
        
        /* Table Styles */
        .table-responsive { border-radius: 8px; border: 1px solid #e2e8f0; max-height: 250px; overflow-y: auto; }
        .table { margin-bottom: 0; }
        .table thead th {
            background: #f8fafc; position: sticky; top: 0; z-index: 10;
            font-weight: 600;
            text-transform: uppercase;
            font-size: 12px;
            letter-spacing: 0.5px;
            color: #475569;
            padding: 8px 12px;
            border-bottom: 2px solid #e2e8f0;
        }
        .table tbody td {
            padding: 8px 12px;
            vertical-align: middle;
            font-size: 14px;
            color: #334155;
            border-bottom: 1px solid #e2e8f0;
        }
        
        .badge-cat { background: #f1f5f9; color: #475569; padding: 5px 10px; border-radius: 6px; font-weight: 600; font-size: 12px; }
        
        .form-select-sm { padding: 6px 12px; border-radius: 6px; border-color: #cbd5e1; }

        .btn-release {
            background: #2563eb;
            color: white;
            padding: 10px 24px;
            border-radius: 8px;
            font-weight: 600;
            border: none;
            transition: all 0.3s;
        }
        .btn-release:hover { background: #1d4ed8; transform: translateY(-2px); box-shadow: 0 4px 12px rgba(37, 99, 235, 0.2); color:white; }
    </style>
</head>
<body>
<div class="container-fluid p-0">
<div class="row g-0">
<!-- SIDEBAR -->
<?php include 'sidebar.php'; ?>

<!-- MAIN CONTENT -->
<div class="col-md-9 col-lg-10 p-2" style="height: 100vh; overflow-y: auto;">
    <div class="main-content-wrapper">
        <h2 class="page-title"><i class="fa-solid fa-clipboard-user text-primary"></i> Clearance Dashboard</h2>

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
            <div class="alert alert-<?= $alert_type ?> mb-4 shadow-sm">
                <i class="fa-solid fa-circle-info me-2"></i> <?= $message ?>
            </div>
        <?php endif; ?>

                <!-- SEARCH SECTION -->
        <div class="base-card">
            <h6 class="mb-2 fw-bold" style="color: #0f172a;">Search Employee</h6>
            <form action="resign.php" method="POST">
                <input type="hidden" name="action" value="search">
                <div class="search-container">
                    <input type="text" class="search-input" name="emp_id" placeholder="Enter Employee ID (e.g., 18003835)" required value="<?= htmlspecialchars($searched_emp_id) ?>">
                    <button type="submit" class="btn-search"><i class="fa-solid fa-magnifying-glass me-2"></i> Find Assets</button>
                </div>
            </form>
        </div>

        <?php if (!empty($assigned_assets)): ?>
            <!-- EMPLOYEE PROFILE & ASSETS -->
            <div class="base-card">
                <div class="profile-header">
                    <div class="profile-avatar"><i class="fa-regular fa-user"></i></div>
                    <div class="profile-info">
                        <h3><?= htmlspecialchars($emp_details['name'] ?? 'Unknown Employee') ?></h3>
                        <p><i class="fa-regular fa-id-badge me-1"></i> ID: <strong><?= htmlspecialchars($searched_emp_id) ?></strong> &nbsp;|&nbsp; <i class="fa-solid fa-briefcase me-1"></i> Dept: <?= htmlspecialchars($emp_details['dept'] ?? 'N/A') ?></p>
                    </div>
                </div>

                <form action="resign.php" method="POST" id="releaseForm">
                    <input type="hidden" name="action" value="release">
                    <input type="hidden" name="emp_id" value="<?= htmlspecialchars($searched_emp_id) ?>">
                    
                    <h5 class="mb-3 fw-bold text-primary"><i class="fa-solid fa-boxes-stacked me-2"></i> Assigned Assets (<?= count($assigned_assets) ?>)</h5>
                    
                    <div class="table-responsive mb-4">
                        <table class="table table-hover">
                            <thead>
                                <tr>
                                    <th>Category</th>
                                    <th>Purbani Serial No</th>
                                    <th>Item Details</th>
                                    <th style="width: 160px;">Return Status</th>
                                    <th style="width: 140px;">Condition</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($assigned_assets as $asset): ?>
                                    <tr>
                                        <td><span class="badge-cat"><?= strtoupper(htmlspecialchars($asset['table'])) ?></span></td>
                                        <td class="fw-bold" style="color: #3b82f6;"><?= htmlspecialchars($asset['purbani_serial_number']) ?></td>
                                        <td>
                                            <div class="fw-bold text-dark"><?= htmlspecialchars($asset['item_name']) ?></div>
                                            <small class="text-muted"><?= htmlspecialchars($asset['brand_model']) ?></small>
                                        </td>
                                        <td>
                                            <select name="return_status[<?= htmlspecialchars($asset['purbani_serial_number']) ?>]" class="form-select form-select-sm">
                                                <option value="Returned to IT">Returned to IT</option>
                                                <option value="Missing">Missing</option>
                                                <option value="Pending">Pending</option>
                                            </select>
                                        </td>
                                        <td>
                                            <select name="item_condition[<?= htmlspecialchars($asset['purbani_serial_number']) ?>]" class="form-select form-select-sm">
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

                    <div class="row g-3 mb-4">
                        <div class="col-md-6">
                            <label class="form-label fw-bold text-secondary text-uppercase" style="font-size:12px;">Resign Date</label>
                            <input type="date" name="resign_date" class="form-control" required>
                        </div>
                        <div class="col-md-6">
                            <label class="form-label fw-bold text-secondary text-uppercase" style="font-size:12px;">Last Working Date</label>
                            <input type="date" name="last_working_date" class="form-control" required>
                        </div>
                    </div>

                    <div class="text-end border-top pt-3">
                        <button type="submit" class="btn-release" onclick="return confirm('Are you sure you want to release these assets and process clearance?');">
                            <i class="fa-solid fa-clipboard-check me-2"></i> Finalize Clearance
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