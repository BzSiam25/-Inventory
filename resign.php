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
            font-family: 'Inter', sans-serif;
            color: #0f172a;
            font-weight: 700;
            font-size: 1.5rem;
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