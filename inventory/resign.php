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

// Dynamically fetch category names to scan, fallback to common tables if list is empty
$tables = ['laptop', 'desktop_pc', 'printer', 'router_and_ap', 'scanner', 'server', 'switch', 'pabx', 'photocopier', 'dvr_nvr'];
try {
    $stmt = $pdo->query("SELECT item_name FROM list");
    $db_tables = [];
    while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
        $db_tables[] = strtolower(str_replace([' ', '-'], '_', $row['item_name']));
    }
    if (!empty($db_tables)) $tables = array_unique(array_merge($tables, $db_tables));
} catch (Exception $e) {}

/**
 * Helper to get existing columns for a table to handle schema inconsistencies
 */
function getTableColumns($pdo, $table) {
    $columns = [];
    try {
        $stmt = $pdo->query("DESCRIBE `$table` ");
        while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
            $columns[] = $row['Field'];
        }
    } catch (Exception $e) {}
    return $columns;
}

if ($_SERVER['REQUEST_METHOD'] == 'POST') {
    if (isset($_POST['action']) && $_POST['action'] == 'search') {
        $searched_emp_id = trim($_POST['emp_id']);

        foreach ($tables as $table) {
            // Safe table check
            $check = $pdo->prepare("SHOW TABLES LIKE ?");
            $check->execute([$table]);
            if ($check->rowCount() > 0) {
                $cols = getTableColumns($pdo, $table);

                // Identify the correct filter ID column
                $filter_col = in_array('existing_user_id', $cols) ? 'existing_user_id' : (in_array('user_id', $cols) ? 'user_id' : (in_array('emp_id', $cols) ? 'emp_id' : null));
                
                if (!$filter_col) continue;

                // Identify name column
                $name_col = in_array('existing_user', $cols) ? 'existing_user' : (in_array('existing_user_name', $cols) ? 'existing_user_name' : (in_array('user_name', $cols) ? 'user_name' : (in_array('purchased_for_user', $cols) ? 'purchased_for_user' : null)));
                $select_name = $name_col ? "`$name_col` AS existing_user" : "NULL AS existing_user";

                // Identify dept column
                $dept_col = in_array('existing_dept', $cols) ? 'existing_dept' : (in_array('user_dept', $cols) ? 'user_dept' : null);
                $select_dept = $dept_col ? "`$dept_col` AS existing_dept" : "NULL AS existing_dept";

                $query = "SELECT purbani_serial_number, item_name, brand_model, $select_name, $select_dept FROM `$table` WHERE `$filter_col` = :emp_id AND delete_flag = 0 AND scrap_flag = 0";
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
                        if (!$emp_details && $row['existing_user']) {
                            $emp_details = ['name' => $row['existing_user'], 'dept' => $row['existing_dept']];
                        }
                    }
                }
            }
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

        foreach ($tables as $table) {
            $check = $pdo->prepare("SHOW TABLES LIKE ?");
            $check->execute([$table]);
            if ($check->rowCount() > 0) {
                $cols = getTableColumns($pdo, $table);
                
                // Identify the correct filter ID column
                $filter_col = in_array('existing_user_id', $cols) ? 'existing_user_id' : (in_array('user_id', $cols) ? 'user_id' : (in_array('emp_id', $cols) ? 'emp_id' : null));
                
                if (!$filter_col) continue; // Skip tables that don't have user assignment tracking

                // Identify name column
                $name_col = in_array('existing_user', $cols) ? 'existing_user' : (in_array('existing_user_name', $cols) ? 'existing_user_name' : (in_array('user_name', $cols) ? 'user_name' : (in_array('purchased_for_user', $cols) ? 'purchased_for_user' : null)));
                $select_name = $name_col ? "`$name_col` AS existing_user" : "NULL AS existing_user";

                // Identify dept column
                $dept_col = in_array('existing_dept', $cols) ? 'existing_dept' : (in_array('user_dept', $cols) ? 'user_dept' : null);
                $select_dept = $dept_col ? "`$dept_col` AS existing_dept" : "NULL AS existing_dept";

                // Identify designation column
                $desig_col = in_array('existing_user_designation', $cols) ? 'existing_user_designation' : (in_array('user_designation', $cols) ? 'user_designation' : null);
                $select_desig = $desig_col ? "`$desig_col` AS existing_user_designation" : "NULL AS existing_user_designation";

                // Identify serial number column
                $serial_col = in_array('prd_serial_number', $cols) ? 'prd_serial_number' : (in_array('serial_number', $cols) ? 'serial_number' : null);
                $select_serial = $serial_col ? "`$serial_col` AS original_serial" : "NULL AS original_serial";
                
                $fetch_query = "SELECT purbani_serial_number, $select_serial, $select_name, $select_dept, $select_desig, item_name FROM `$table` WHERE `$filter_col` = :emp_id AND delete_flag = 0 AND scrap_flag = 0";
                $stmt_fetch = $pdo->prepare($fetch_query);
                $stmt_fetch->execute([':emp_id' => $searched_emp_id]);
                $items_to_clear = $stmt_fetch->fetchAll(PDO::FETCH_ASSOC);

                foreach ($items_to_clear as $item) {
                    $hist_query = "INSERT INTO user_history (emp_id, emp_name, designation, department, resign_date, last_working_date, device_category, purbani_serial_number, original_serial_number) VALUES (:emp_id, :emp_name, :designation, :department, :resign_date, :last_working_date, :device_category, :purbani_serial_number, :original_serial_number)";
                    $stmt_hist = $pdo->prepare($hist_query);
                    $stmt_hist->execute([
                        ':emp_id' => $searched_emp_id,
                        ':emp_name' => $item['existing_user'] ?? 'N/A',
                        ':designation' => $item['existing_user_designation'] ?? 'N/A',
                        ':department' => $item['existing_dept'] ?? 'N/A',
                        ':resign_date' => $resign_date,
                        ':last_working_date' => $last_working_date,
                        ':device_category' => $item['item_name'],
                        ':purbani_serial_number' => $item['purbani_serial_number'],
                        ':original_serial_number' => $item['original_serial'] ?? 'N/A'
                    ]);
                }

                // Prepare update based on column names found
                $update_parts = ["`$filter_col` = 0", "comments = CONCAT(IFNULL(comments, ''), ' | ', :comment)"];
                if ($name_col) $update_parts[] = "`$name_col` = 'IT Stock'";
                if ($desig_col) $update_parts[] = "`$desig_col` = 'N/A'";
                if ($dept_col) $update_parts[] = "`$dept_col` = 'IT'";

                $update_query = "UPDATE `$table` SET " . implode(", ", $update_parts) . " WHERE `$filter_col` = :emp_id AND delete_flag = 0 AND scrap_flag = 0";
                try {
                    $stmt_update = $pdo->prepare($update_query);
                    $stmt_update->execute([':comment' => $comment_append, ':emp_id' => $searched_emp_id]);
                    $released_count += $stmt_update->rowCount();
                } catch (PDOException $e) {
                    // Log error but continue with other tables if one fails
                    error_log("Clearance error for table $table: " . $e->getMessage());
                    $message .= " Error clearing $table: " . $e->getMessage() . ".";
                }
            }
        }

        if ($released_count > 0) {
            $message = "Successfully released $released_count asset(s) and saved to User History!";
            $alert_type = "success";
        } else {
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
        body {
            background-color: #f8f9fa;
            font-family: 'Inter', 'Segoe UI', sans-serif;
            overflow-x: hidden !important;
            overflow-y: auto !important;
            min-height: 100vh;
            margin: 0;
            padding: 0;
        }

        .container-fluid {
            padding: 2rem !important;
            max-width: 1000px;
            margin: auto;
        }

        .clearance-card {
            background: white;
            border-radius: 12px;
            box-shadow: 0 4px 15px rgba(0, 0, 0, 0.05);
            padding: 2rem;
            margin-bottom: 2rem;
            border: 1px solid #e5e7eb;
        }

        .search-input-pill {
            border-radius: 8px 0 0 8px !important;
            border: 1px solid #d1d5db !important;
            background-color: #f9fafb !important;
            padding: 10px 16px !important;
        }

        .search-btn-pill {
            border-radius: 0 8px 8px 0 !important;
            background-color: #4a0e4e !important;
            color: white !important;
            border: 1px solid #4a0e4e !important;
            padding: 10px 24px !important;
        }

        .view-table-container {
            width: 100% !important;
            overflow-x: auto !important;
            margin-bottom: 2rem;
            border: 1px solid #edf2f7;
            border-radius: 10px;
        }

        .view-table {
            width: 100% !important;
            border-collapse: separate !important;
      border-spacing: 0 !important;
        }

        .view-table thead th {
            background-color: #4a0e4e !important;
            color: #ffffff !important;
            padding: 12px;
            text-align: left;
        }

        .view-table td {
            padding: 12px;
            border-bottom: 1px solid #eee;
        }

        .emp-badge {
            background-color: #e0e7ff;
            color: #4f46e5;
            padding: 8px 16px;
            border-radius: 50px;
            font-weight: 600;
            display: inline-block;
            margin-bottom: 1rem;
        }

        .sidebar-logo-container {
            text-align: left;
            padding-bottom: 20px;
            margin-bottom: 20px;
            border-bottom: 1px solid #eee;
        }

        /* Unified Search Button Styling */
        .search-btn-pill:hover {
            background-color: #3a0b3e !important;
            color: white !important;
        }
    
/* ===== GLOBAL TABLE LAYOUT RESET (authoritative override) ===== */
/* 1. Stop outer page from horizontally scrolling */
body, .main-content, .container-fluid {
  overflow-x: hidden !important;
}
/* 2. Strictly bound the table container and fix its scrollbars */
.view-table-container {
  width: 100% !important;
  max-width: 100% !important;
  height: auto !important;
  max-height: 75vh !important;
  overflow-x: auto !important;
  overflow-y: auto !important;
  display: block !important;
  padding: 0 !important;
  margin: 0 auto 1.5rem auto !important;
  box-sizing: border-box !important;
  border: 1px solid #e5e7eb !important;
  border-radius: 8px !important;
}
/* 3. Force the table to behave normally inside the container */
.view-table, .table {
  width: 100% !important;
  min-width: max-content !important;
  margin: 0 !important;
  border-collapse: collapse !important;
  display: table !important;
  table-layout: auto !important;
}</style>
</head>
<body>
    <div class="container-fluid">
        <!-- Logo Section -->
        <div class="sidebar-logo-container">
            <a href="dashboard.php">
                <img src="img/logo.jpg" alt="Purbani Logo" class="img-fluid" style="max-height: 55px; object-fit: contain;">
            </a>
        </div>

        <div class="d-flex align-items-center mb-4">
            <a href="dashboard.php" class="btn btn-light me-3 shadow-sm" style="border-radius: 8px;"><i class="fa fa-arrow-left"></i> Dashboard</a>
            <h2 class="m-0" style="font-size: 1.5rem; font-weight: 700; color: #4a0e4e;">Employee Clearance & Offboarding</h2>
        </div>

        <?php if ($message): ?>
            <div class="alert alert-<?= $alert_type ?> shadow-sm" style="border-radius: 8px;">
                <?= $message ?>
            </div>
        <?php endif; ?>

        <div class="clearance-card">
            <h5 class="mb-3" style="color: #4b5563;">Search Resigning Employee</h5>
            <form action="resign.php" method="POST">
                <input type="hidden" name="action" value="search">
                <div class="input-group">
                    <input type="number" class="form-control search-input-pill" name="emp_id" placeholder="Enter Employee ID (e.g., 18003835)" required value="<?= htmlspecialchars($searched_emp_id) ?>">
                    <button type="submit" class="btn search-btn-pill"><i class="fa fa-search"></i> Scan Assets</button>
                </div>
            </form>
        </div>

        <?php if (!empty($assigned_assets)): ?>
            <div class="clearance-card">
                <div class="d-flex justify-content-between align-items-center border-bottom pb-3 mb-3">
                    <div>
                        <div class="emp-badge"><i class="fa fa-user me-2"></i> <?= htmlspecialchars($emp_details['name'] ?? 'Employee ID: ' . $searched_emp_id) ?></div>
                        <p class="mb-0 text-muted">Employee ID: <strong><?= htmlspecialchars($searched_emp_id) ?></strong> | Dept: <?= htmlspecialchars($emp_details['dept'] ?? 'N/A') ?></p>
                    </div>
                    <div class="text-end">
                        <h3 class="m-0 text-danger" style="font-weight: 800;"><?= count($assigned_assets) ?></h3>
                        <small class="text-muted">Assets Found</small>
                    </div>
                </div>

                <div class="view-table-container">
                    <table class="view-table">
                        <thead>
                            <tr>
                                <th>Category</th>
                                <th>Purbani Serial No</th>
                                <th>Item Name</th>
                                <th>Brand/Model</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($assigned_assets as $asset): ?>
                                <tr>
                                    <td><span class="badge bg-secondary"><?= strtoupper(htmlspecialchars($asset['table'])) ?></span></td>
                                    <td style="font-weight: 600; color: #4f46e5;"><?= htmlspecialchars($asset['purbani_serial_number']) ?></td>
                                    <td><?= htmlspecialchars($asset['item_name']) ?></td>
                                    <td><?= htmlspecialchars($asset['brand_model']) ?></td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>

                <div class="mt-4 pt-3 border-top text-end">
                    <form action="resign.php" method="POST" onsubmit="return confirm('Are you sure you want to release these assets? They will be moved to IT Stock immediately.');">
                        <input type="hidden" name="action" value="release">
                        <input type="hidden" name="emp_id" value="<?= htmlspecialchars($searched_emp_id) ?>">   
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
                        <button type="submit" class="btn btn-danger px-4 py-2" style="border-radius: 8px; font-weight: 600;">
                            <i class="fa fa-unlock-alt me-2"></i> Confirm Clearance & Release Assets
                        </button>
                    </form>
                </div>
            </div>
        <?php endif; ?>
    </div>
</body>
</html>