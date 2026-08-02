<?php
$file_path = 'C:/Users/User/asset/inventory/resign.php';

$new_code = <<<'PHP'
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

// 1. DYNAMIC TABLE DISCOVERY
$tables = [];
try {
    $stmt = $pdo->query("
        SELECT TABLE_NAME 
        FROM information_schema.COLUMNS 
        WHERE TABLE_SCHEMA = DATABASE() 
        AND COLUMN_NAME = 'purbani_serial_number'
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
                    $hist_query = "INSERT INTO user_history (emp_id, emp_name, designation, department, resign_date, last_working_date, device_category, purbani_serial_number, original_prd_serial_number) VALUES (:emp_id, :emp_name, :designation, :department, :resign_date, :last_working_date, :device_category, :purbani_serial_number, :original_prd_serial_number)";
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
                        ':original_prd_serial_number' => $item['original_serial'] ?? 'N/A'
                    ]);

                    $update_parts = ["`{$mapping['filter_col']}` = 0", "return_status = :r_status", "item_condition = :i_condition"];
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
            background: linear-gradient(135deg, #f4f7f6 0%, #e2e8f0 100%);
            font-family: 'Inter', sans-serif;
            font-size: 14px !important;
            color: #1e293b;
            overflow-x: hidden !important;
            min-height: 100vh;
            margin: 0;
            padding: 0;
        }

        .main-content-wrapper {
            padding: 1.5rem !important;
            max-width: 1100px;
            margin: auto;
        }

        h2 {
            font-family: 'Outfit', sans-serif;
            background: linear-gradient(90deg, #3b82f6, #8b5cf6);
            -webkit-background-clip: text;
            -webkit-text-fill-color: transparent;
            font-weight: 800;
            letter-spacing: -0.5px;
            font-size: 1.5rem !important;
        }

        .clearance-card {
            background: rgba(255, 255, 255, 0.85);
            backdrop-filter: blur(16px);
            border-radius: 12px;
            box-shadow: 0 4px 15px rgba(0, 0, 0, 0.04), 0 1px 3px rgba(0,0,0,0.02);
            padding: 20px;
            margin-bottom: 20px;
            border: 1px solid rgba(255, 255, 255, 0.6);
            transition: transform 0.3s ease, box-shadow 0.3s ease;
        }

        .clearance-card:hover {
            transform: translateY(-2px);
            box-shadow: 0 10px 20px rgba(0, 0, 0, 0.06);
        }

        .clearance-card h5 {
            font-family: 'Outfit', sans-serif;
            font-weight: 600;
            font-size: 1.1rem !important;
            color: #334155;
            margin-bottom: 1rem;
        }

        .input-group {
            box-shadow: 0 2px 10px rgba(0, 0, 0, 0.05);
            border-radius: 6px;
        }

        .search-input-pill {
            border-radius: 6px 0 0 6px !important;
            border: 1px solid #e2e8f0 !important;
            background: #ffffff !important;
            padding: 8px 12px !important;
            font-size: 14px !important;
            color: #334155;
            transition: all 0.3s ease;
        }

        .search-input-pill:focus {
            background: #ffffff !important;
            border-color: #8b5cf6 !important;
            box-shadow: inset 0 0 0 1px #8b5cf6 !important;
            outline: none;
        }

        .search-btn-pill {
            border-radius: 0 6px 6px 0 !important;
            background: linear-gradient(135deg, #0f172a, #2563eb) !important;
            color: white !important;
            border: none !important;
            padding: 8px 16px !important;
            font-weight: 600;
            font-family: 'Outfit', sans-serif;
            letter-spacing: 0.5px;
            font-size: 14px !important;
            transition: all 0.3s ease;
        }

        .search-btn-pill:hover {
            background: linear-gradient(135deg, #3d0a40, #732d91) !important;
            box-shadow: 0 4px 10px rgba(15, 23, 42, 0.3);
        }

        .view-table-container {
            border-radius: 12px;
            overflow: hidden;
            box-shadow: 0 4px 15px rgba(0, 0, 0, 0.03);
            border: 1px solid #e2e8f0;
            margin-bottom: 20px;
            background: white;
            overflow-x: auto;
        }

        .view-table {
            width: 100% !important;
            border-collapse: collapse !important;
            margin: 0;
            white-space: nowrap;
        }

        .view-table thead th {
            background: #f8fafc !important;
            color: #64748b !important;
            font-family: 'Outfit', sans-serif;
            font-weight: 600;
            text-transform: uppercase;
            font-size: 12.5px !important;
            letter-spacing: 0.5px;
            padding: 10px 12px !important;
            border-bottom: 2px solid #e2e8f0;
        }

        .view-table td {
            padding: 8px 12px !important;
            font-size: 13.5px !important;
            color: #334155;
            vertical-align: middle;
            border-bottom: 1px solid #f1f5f9;
        }

        .view-table tbody tr {
            transition: all 0.2s ease;
        }

        .view-table tbody tr:hover {
            background: #f8fafc;
        }

        .emp-badge {
            background: linear-gradient(135deg, #e0e7ff, #c7d2fe);
            color: #4338ca;
            padding: 6px 15px;
            border-radius: 6px;
            font-family: 'Outfit', sans-serif;
            font-weight: 600;
            font-size: 14px !important;
            display: inline-flex;
            align-items: center;
            gap: 8px;
        }

        .btn-danger {
            background: linear-gradient(135deg, #ef4444, #dc2626) !important;
            border: none !important;
            border-radius: 6px !important;
            padding: 8px 16px !important;
            font-weight: 600;
            font-family: 'Outfit', sans-serif;
            font-size: 14px !important;
            transition: all 0.3s ease !important;
            box-shadow: 0 4px 10px rgba(239, 68, 68, 0.2);
        }

        .btn-danger:hover {
            transform: translateY(-2px);
            box-shadow: 0 6px 15px rgba(239, 68, 68, 0.3);
            background: linear-gradient(135deg, #dc2626, #b91c1c) !important;
        }

        .form-label {
            font-family: 'Outfit', sans-serif;
            color: #475569;
            font-weight: 600;
            font-size: 14px !important;
            margin-bottom: 6px;
        }

        .form-control[type="date"] {
            border-radius: 6px !important;
            border: 1px solid #e2e8f0;
            padding: 8px 12px !important;
            font-size: 14px !important;
            color: #334155;
            font-family: 'Inter', sans-serif;
            transition: all 0.3s ease;
            background: #ffffff;
            height: auto !important;
        }

        .form-control[type="date"]:focus {
            border-color: #8b5cf6;
            box-shadow: inset 0 0 0 1px #8b5cf6 !important;
            outline: none;
        }

        .badge.bg-secondary {
            background: #f1f5f9 !important;
            color: #475569 !important;
            font-weight: 600;
            padding: 6px 12px;
            font-size: 13.5px !important;
            border-radius: 6px;
            font-family: 'Outfit', sans-serif;
            letter-spacing: 0.5px;
        }
        
        .alert {
            border-radius: 8px;
            border: none;
            padding: 1rem 1.5rem;
            font-family: 'Outfit', sans-serif;
            font-weight: 500;
            font-size: 14px !important;
        }
        
        .alert-success { background: #dcfce7; color: #166534; }
        .alert-warning { background: #fef9c3; color: #854d0e; }
        .alert-danger { background: #fee2e2; color: #991b1b; }
    </style>
</head>
<body>
<div class="container-fluid p-0">
<div class="row g-0">
<!-- SIDEBAR MUST BE FIRST -->
<?php include 'sidebar.php'; ?>
<!-- MAIN CONTENT MUST BE SECOND -->
<div class="col-md-9 col-lg-10 p-4" style="height: 100vh; overflow-y: auto; background-color: #f4f7f6;">
    <div class="main-content-wrapper">
        <div class="d-flex align-items-center mb-5 mt-3">
            <h2 class="m-0">Employee Clearance & Offboarding</h2>
        </div>

        <?php if ($message): ?>
            <div class="alert alert-<?= $alert_type ?> shadow-sm" style="border-radius: 8px;">
                <?= $message ?>
            </div>
        <?php endif; ?>

        <div class="clearance-card">
            <h5 class="mb-3">Search Resigning Employee</h5>
            <form action="resign.php" method="POST">
                <input type="hidden" name="action" value="search">
                <div class="input-group">
                    <input type="text" class="form-control search-input-pill" name="emp_id" placeholder="Enter Employee ID (e.g., 18003835)" required value="<?= htmlspecialchars($searched_emp_id) ?>">
                    <button type="submit" class="btn search-btn-pill"><i class="fa fa-search"></i> Scan Assets</button>
                </div>
            </form>
        </div>

        <?php if (!empty($assigned_assets)): ?>
            <div class="clearance-card">
                <div class="d-flex justify-content-between align-items-center border-bottom pb-3 mb-3">
                    <div>
                        <div class="emp-badge"><i class="fa fa-user me-2"></i> <?= htmlspecialchars($emp_details['name'] ?? 'Employee ID: ' . $searched_emp_id) ?></div>
                        <p class="mb-0 text-muted mt-2">Employee ID: <strong><?= htmlspecialchars($searched_emp_id) ?></strong> | Dept: <?= htmlspecialchars($emp_details['dept'] ?? 'N/A') ?></p>
                    </div>
                    <div class="text-end">
                        <h3 class="m-0 text-danger" style="font-weight: 800;"><?= count($assigned_assets) ?></h3>
                        <small class="text-muted">Assets Found</small>
                    </div>
                </div>

                <div class="view-table-container">
                    <form action="resign.php" method="POST" id="releaseForm">
                    <input type="hidden" name="action" value="release">
                    <input type="hidden" name="emp_id" value="<?= htmlspecialchars($searched_emp_id) ?>"> 
                    <table class="view-table">
                        <thead>
                            <tr>
                                <th>Category</th>
                                <th>Purbani Serial No</th>
                                <th>Item Name</th>
                                <th>Brand/Model</th>
                                <th>Return Status</th>
                                <th>Condition</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($assigned_assets as $asset): ?>
                                <tr>
                                    <td><span class="badge bg-secondary"><?= strtoupper(htmlspecialchars($asset['table'])) ?></span></td>
                                    <td style="font-weight: 600; color: #4f46e5;"><?= htmlspecialchars($asset['purbani_serial_number']) ?></td>
                                    <td><?= htmlspecialchars($asset['item_name']) ?></td>
                                    <td><?= htmlspecialchars($asset['brand_model']) ?></td>
                                    <td>
                                        <select name="return_status[<?= htmlspecialchars($asset['purbani_serial_number']) ?>]" class="form-select form-select-sm" style="width:140px;">
                                            <option value="Returned to IT">Returned to IT</option>
                                            <option value="Returned to HR">Returned to HR</option>
                                            <option value="Missing">Missing</option>
                                        </select>
                                    </td>
                                    <td>
                                        <select name="item_condition[<?= htmlspecialchars($asset['purbani_serial_number']) ?>]" class="form-select form-select-sm" style="width:120px;">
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

                <div class="mt-4 pt-3 border-top text-end">
                        <div class="mb-3 text-start">
                            <div class="row">
                                <div class="col-md-6 mb-2">
                                    <label class="form-label fw-bold">Resign Date</label>
                                    <input type="date" name="resign_date" class="form-control" required>
                                </div>
                                <div class="col-md-6 mb-2">
                                    <label class="form-label fw-bold">Last Working Date</label>
                                    <input type="date" name="last_working_date" class="form-control" required>
                                </div>
                            </div>
                        </div>
                        <button type="submit" class="btn btn-danger px-4 py-2" style="border-radius: 8px; font-weight: 600;" onclick="return confirm('Are you sure you want to release these assets? They will be moved to IT Stock immediately.');">
                            <i class="fa fa-unlock-alt me-2"></i> Confirm Clearance & Release Assets
                        </button>
                    </form>
                </div>
            </div>
        <?php endif; ?>
    </div>
<?php include 'footer.php'; ?>
PHP;

file_put_contents($file_path, $new_code);
echo "Done";
