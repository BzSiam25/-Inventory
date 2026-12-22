<?php
// repair_management.php
require_once 'config.php';
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

// Check if user is logged in
if (!isset($_SESSION['logged_in']) || !$_SESSION['logged_in']) {
    require_once __DIR__ . '/login_required.php';
    inventory_login_required();
}

$is_admin = isset($_SESSION['is_admin']) && $_SESSION['is_admin'];

// 1. AJAX FETCH DEVICE ACTION
if (isset($_GET['action']) && $_GET['action'] == 'fetch_device') {
    header('Content-Type: application/json');
    $serial = isset($_GET['serial']) ? trim($_GET['serial']) : '';
    if (empty($serial)) {
        echo json_encode(['status' => 'error', 'message' => 'Serial number is empty']);
        exit;
    }

    try {
        $stmt = $pdo->prepare("
            SELECT a.id,
                   COALESCE(a.item_name, 'N/A') AS item_name,
                   COALESCE(a.brand_model, 'N/A') AS brand_model,
                   COALESCE(a.location, 'N/A') AS location,
                   COALESCE(a.present_condition, 'In Stock') AS present_condition,
                   COALESCE(c.name, 'General') AS category_name,
                   COALESCE(a.purbani_serial_number, 'N/A') AS purbani_serial_number,
                   COALESCE(a.prd_serial_number, 'N/A') AS prd_serial_number,
                   COALESCE(e.emp_id, CAST(NULLIF(JSON_UNQUOTE(JSON_EXTRACT(a.custom_fields, '$.existing_user_id')), '') AS UNSIGNED)) AS emp_id,
                   COALESCE(e.name, JSON_UNQUOTE(JSON_EXTRACT(a.custom_fields, '$.existing_user')), 'N/A') AS emp_name,
                   COALESCE(e.designation, JSON_UNQUOTE(JSON_EXTRACT(a.custom_fields, '$.existing_user_designation')), 'N/A') AS emp_designation,
                   COALESCE(e.department, JSON_UNQUOTE(JSON_EXTRACT(a.custom_fields, '$.existing_dept')), 'N/A') AS emp_department,
                   COALESCE(e.company, JSON_UNQUOTE(JSON_EXTRACT(a.custom_fields, '$.existing_company')), 'N/A') AS emp_company,
                   COALESCE(e.section, JSON_UNQUOTE(JSON_EXTRACT(a.custom_fields, '$.existing_section')), 'N/A') AS emp_section
            FROM assets a
            LEFT JOIN categories c ON a.category_id = c.id
            LEFT JOIN employee_info e ON e.emp_id = CAST(NULLIF(JSON_UNQUOTE(JSON_EXTRACT(a.custom_fields, '$.existing_user_id')), '') AS UNSIGNED)
            WHERE (a.purbani_serial_number = :serial OR a.prd_serial_number = :serial)
              AND a.delete_flag = 0
            LIMIT 1
        ");
        $stmt->execute([':serial' => $serial]);
        $device = $stmt->fetch(PDO::FETCH_ASSOC);

        if ($device) {
            // Fetch repair history for this device
            $hasActorCols = inventory_operation_column_exists($pdo, 'asset_repairs', 'performed_by');
            $actorSelect = $hasActorCols ? ', performed_by, performed_by_name' : '';
            $hist_stmt = $pdo->prepare("SELECT id, serial_number, repair_date, issue_description, cost, receipt_file, remarks$actorSelect FROM asset_repairs WHERE asset_id = ? ORDER BY repair_date DESC");
            $hist_stmt->execute([$device['id']]);
            $history = $hist_stmt->fetchAll(PDO::FETCH_ASSOC);

            echo json_encode([
                'status' => 'success',
                'device' => $device,
                'history' => $history
            ]);
        } else {
            echo json_encode(['status' => 'error', 'message' => 'No active device found with this serial number.']);
        }
    } catch (PDOException $e) {
        echo json_encode(['status' => 'error', 'message' => 'Database error: ' . $e->getMessage()]);
    }
    exit;
}

// AJAX FETCH ALL ASSETS FOR AUTOCOMPLETE
if (isset($_GET['action']) && $_GET['action'] == 'fetch_assets') {
    header('Content-Type: application/json');
    $term = isset($_GET['term']) ? trim($_GET['term']) : '';

    try {
        if (empty($term)) {
            echo json_encode([]);
            exit;
        }

        $stmt = $pdo->prepare("
            SELECT a.purbani_serial_number, a.item_name, a.brand_model
            FROM assets a
            WHERE (a.purbani_serial_number LIKE :term OR a.prd_serial_number LIKE :term OR a.item_name LIKE :term)
              AND a.delete_flag = 0
            LIMIT 20
        ");
        $stmt->execute([':term' => '%' . $term . '%']);
        $assets = $stmt->fetchAll(PDO::FETCH_ASSOC);

        echo json_encode($assets);
    } catch (PDOException $e) {
        echo json_encode(['status' => 'error', 'message' => 'Database error: ' . $e->getMessage()]);
    }
    exit;
}

$success_message = "";
$error_message = "";

if (isset($_SESSION['flash_success'])) {
    $success_message = $_SESSION['flash_success'];
    unset($_SESSION['flash_success']);
}

// 2. POST ADD REPAIR RECORD ACTION
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'add_repair') {
    $is_ajax = !empty($_SERVER['HTTP_X_REQUESTED_WITH']) && strtolower($_SERVER['HTTP_X_REQUESTED_WITH']) == 'xmlhttprequest';

    if (!$is_admin) {
        if ($is_ajax) {
            header('Content-Type: application/json');
            echo json_encode(['status' => 'error', 'message' => 'Unauthorized: Only administrators can add repair logs.']);
            exit;
        }
        $error_message = "Unauthorized: Only administrators can add repair logs.";
    } else {
        $asset_id = isset($_POST['asset_id']) ? intval($_POST['asset_id']) : 0;
        $serial_number = isset($_POST['serial_number']) ? trim($_POST['serial_number']) : '';
        $repair_date = isset($_POST['repair_date']) ? trim($_POST['repair_date']) : '';
        $issue_description = isset($_POST['issue_description']) ? trim($_POST['issue_description']) : '';
        $cost = isset($_POST['cost']) ? floatval($_POST['cost']) : 0.0;
        $remarks = isset($_POST['remarks']) ? trim($_POST['remarks']) : '';

        $receipt_file = null;

        // Strict mandatory validation for all fields in add_repair
        $has_receipt = isset($_FILES['receipt_file']) && $_FILES['receipt_file']['error'] === UPLOAD_ERR_OK && ($_FILES['receipt_file']['size'] ?? 0) > 0;
        
        if ($asset_id <= 0 || empty($repair_date) || !isset($_POST['cost']) || trim($_POST['cost']) === '' || empty($issue_description) || empty($remarks) || !$has_receipt) {
            $error_message = "All fields are mandatory. Please provide Repair Date, Cost, Receipt/Invoice file, Issue Description, and Remarks.";
            if ($is_ajax) {
                header('Content-Type: application/json');
                echo json_encode(['status' => 'error', 'message' => $error_message]);
                exit;
            }
        } else {
            // File upload logic
            $file_tmp = $_FILES['receipt_file']['tmp_name'];
            $file_name = $_FILES['receipt_file']['name'];
            $file_ext = strtolower(pathinfo($file_name, PATHINFO_EXTENSION));

            $allowed_exts = ['pdf', 'jpg', 'jpeg', 'png'];
            if (in_array($file_ext, $allowed_exts)) {
                $upload_dir = 'uploads/receipts/';
                if (!is_dir($upload_dir)) {
                    mkdir($upload_dir, 0777, true);
                }

                $new_file_name = uniqid('receipt_', true) . '.' . $file_ext;
                $dest_path = $upload_dir . $new_file_name;
                if (move_uploaded_file($file_tmp, $dest_path)) {
                    $receipt_file = $dest_path;
                } else {
                    $error_message = "Failed to upload receipt file.";
                    if ($is_ajax) {
                        header('Content-Type: application/json');
                        echo json_encode(['status' => 'error', 'message' => $error_message]);
                        exit;
                    }
                }
            } else {
                $error_message = "Invalid file extension. Only PDF, JPG, JPEG, and PNG files are allowed.";
                if ($is_ajax) {
                    header('Content-Type: application/json');
                    echo json_encode(['status' => 'error', 'message' => $error_message]);
                    exit;
                }
            }

            if (empty($error_message)) {
                try {
                    if (is_file(__DIR__ . '/operation_audit_helper.php')) {
                        require_once __DIR__ . '/operation_audit_helper.php';
                    }
                    $op = function_exists('inventory_current_operator') ? inventory_current_operator($pdo) : null;
                    if ($op && function_exists('inventory_operation_column_exists') && inventory_operation_column_exists($pdo, 'asset_repairs', 'performed_by')) {
                        $stmt = $pdo->prepare("
                            INSERT INTO asset_repairs (asset_id, serial_number, repair_date, issue_description, cost, receipt_file, remarks, performed_by, performed_by_name)
                            VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)
                        ");
                        $stmt->execute([$asset_id, $serial_number, $repair_date, $issue_description, $cost, $receipt_file, $remarks, $op['emp_id'], $op['name']]);
                    } else {
                        $stmt = $pdo->prepare("
                            INSERT INTO asset_repairs (asset_id, serial_number, repair_date, issue_description, cost, receipt_file, remarks)
                            VALUES (?, ?, ?, ?, ?, ?, ?)
                        ");
                        $stmt->execute([$asset_id, $serial_number, $repair_date, $issue_description, $cost, $receipt_file, $remarks]);
                    }
                    if (function_exists('inventory_asset_audit_stamp')) {
                        inventory_asset_audit_stamp($pdo, (int)$asset_id, ['last_updated_by'], $op);
                        inventory_record_operation($pdo, [
                            'module' => 'repair',
                            'action' => 'repair',
                            'target_type' => 'asset',
                            'target_id' => (int)$asset_id,
                            'target_tag' => (string)$serial_number,
                            'summary' => "Repair recorded for {$serial_number}: {$issue_description}",
                        ]);
                    }

                    if ($is_ajax) {
                        header('Content-Type: application/json');
                        echo json_encode(['status' => 'success', 'message' => 'Repair record added successfully!']);
                        exit;
                    }

                    $_SESSION['flash_success'] = 'Repair record added successfully!';
                    header("Location: repair_management.php?serial=" . urlencode($serial_number));
                    exit;
                } catch (PDOException $e) {
                    $error_message = 'Failed to save repair record: ' . $e->getMessage();
                    if ($is_ajax) {
                        header('Content-Type: application/json');
                        echo json_encode(['status' => 'error', 'message' => $error_message]);
                        exit;
                    }
                }
            }
        }
    }
}

// 3. POST UPDATE REPAIR RECORD ACTION
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'update_repair') {
    $is_ajax = !empty($_SERVER['HTTP_X_REQUESTED_WITH']) && strtolower($_SERVER['HTTP_X_REQUESTED_WITH']) == 'xmlhttprequest';

    if (!$is_admin) {
        if ($is_ajax) {
            header('Content-Type: application/json');
            echo json_encode(['status' => 'error', 'message' => 'Unauthorized: Only administrators can update repair logs.']);
            exit;
        }
        $error_message = "Unauthorized: Only administrators can update repair logs.";
    } else {
        $repair_id = isset($_POST['repair_id']) ? intval($_POST['repair_id']) : 0;
        $serial_number = isset($_POST['serial_number']) ? trim($_POST['serial_number']) : '';
        $repair_date = isset($_POST['repair_date']) ? trim($_POST['repair_date']) : '';
        $issue_description = isset($_POST['issue_description']) ? trim($_POST['issue_description']) : '';
        $cost = isset($_POST['cost']) ? floatval($_POST['cost']) : 0.0;
        $remarks = isset($_POST['remarks']) ? trim($_POST['remarks']) : '';

        if ($repair_id <= 0 || empty($repair_date) || !isset($_POST['cost']) || trim($_POST['cost']) === '' || empty($issue_description) || empty($remarks)) {
            $error_message = 'All fields (Repair Date, Cost, Issue Description, and Remarks) are mandatory.';
            if ($is_ajax) {
                header('Content-Type: application/json');
                echo json_encode(['status' => 'error', 'message' => $error_message]);
                exit;
            }
        } else {
            try {
                // Fetch existing record to keep receipt if not replaced
                $st_cur = $pdo->prepare("SELECT receipt_file FROM asset_repairs WHERE id = ?");
                $st_cur->execute([$repair_id]);
                $existing_rec = $st_cur->fetch(PDO::FETCH_ASSOC);

                if (!$existing_rec) {
                    $error_message = 'Maintenance record not found.';
                    if ($is_ajax) {
                        header('Content-Type: application/json');
                        echo json_encode(['status' => 'error', 'message' => $error_message]);
                        exit;
                    }
                } else {
                    $receipt_file = $existing_rec['receipt_file'];

                    // If a replacement file was uploaded
                    if (isset($_FILES['receipt_file']) && $_FILES['receipt_file']['error'] == UPLOAD_ERR_OK && ($_FILES['receipt_file']['size'] ?? 0) > 0) {
                        $file_tmp = $_FILES['receipt_file']['tmp_name'];
                        $file_name = $_FILES['receipt_file']['name'];
                        $file_ext = strtolower(pathinfo($file_name, PATHINFO_EXTENSION));
                        $allowed_exts = ['pdf', 'jpg', 'jpeg', 'png'];

                        if (in_array($file_ext, $allowed_exts)) {
                            $upload_dir = 'uploads/receipts/';
                            if (!is_dir($upload_dir)) {
                                mkdir($upload_dir, 0777, true);
                            }
                            $new_file_name = uniqid('receipt_', true) . '.' . $file_ext;
                            $dest_path = $upload_dir . $new_file_name;
                            if (move_uploaded_file($file_tmp, $dest_path)) {
                                $receipt_file = $dest_path;
                            }
                        } else {
                            $error_message = "Invalid file extension. Only PDF, JPG, JPEG, and PNG files are allowed.";
                            if ($is_ajax) {
                                header('Content-Type: application/json');
                                echo json_encode(['status' => 'error', 'message' => $error_message]);
                                exit;
                            }
                        }
                    }

                    if (empty($receipt_file)) {
                        $error_message = "A receipt / invoice file is required.";
                        if ($is_ajax) {
                            header('Content-Type: application/json');
                            echo json_encode(['status' => 'error', 'message' => $error_message]);
                            exit;
                        }
                    }

                    if (empty($error_message)) {
                        $up_stmt = $pdo->prepare("
                            UPDATE asset_repairs 
                            SET repair_date = ?, issue_description = ?, cost = ?, receipt_file = ?, remarks = ? 
                            WHERE id = ?
                        ");
                        $up_stmt->execute([$repair_date, $issue_description, $cost, $receipt_file, $remarks, $repair_id]);

                        if ($is_ajax) {
                            header('Content-Type: application/json');
                            echo json_encode(['status' => 'success', 'message' => 'Maintenance record updated successfully!']);
                            exit;
                        }

                        $_SESSION['flash_success'] = 'Maintenance record updated successfully!';
                        header("Location: repair_management.php?serial=" . urlencode($serial_number));
                        exit;
                    }
                }
            } catch (PDOException $e) {
                $error_message = 'Failed to update record: ' . $e->getMessage();
                if ($is_ajax) {
                    header('Content-Type: application/json');
                    echo json_encode(['status' => 'error', 'message' => $error_message]);
                    exit;
                }
            }
        }
    }
}

// Quick summary metrics (automatically company-scoped via CentralizedPDOWrapper)
$repair_stats = ['total_repairs' => 0, 'serviced_assets' => 0, 'month_repairs' => 0, 'total_cost' => 0.0];
try {
    $rs = $pdo->query("SELECT COUNT(*) AS total_repairs, COUNT(DISTINCT asset_id) AS serviced_assets, COALESCE(SUM(CASE WHEN MONTH(repair_date)=MONTH(CURDATE()) AND YEAR(repair_date)=YEAR(CURDATE()) THEN 1 ELSE 0 END),0) AS month_repairs, COALESCE(SUM(cost),0) AS total_cost FROM asset_repairs")->fetch(PDO::FETCH_ASSOC);
    if ($rs) {
        $repair_stats = [
            'total_repairs' => (int)$rs['total_repairs'],
            'serviced_assets' => (int)$rs['serviced_assets'],
            'month_repairs' => (int)$rs['month_repairs'],
            'total_cost' => (float)$rs['total_cost'],
        ];
    }
} catch (Throwable $e) {}

// Page metadata for header.php
$page_icon = 'fas fa-screwdriver-wrench';
$page_title = 'Asset Repair & Maintenance';
$page_subtitle = 'Manage repairs, costs, and maintenance history for assets.';
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title>Repair &amp; Maintenance — Purbani IT</title>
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

    .main-content-repair {
      height: 100vh;
      overflow-y: auto;
      padding: 16px 20px;
      scrollbar-width: thin;
      scrollbar-color: #b4c3d7 transparent;
    }

    .main-content-repair::-webkit-scrollbar { width: 6px; }
    .main-content-repair::-webkit-scrollbar-track { background: transparent; }
    .main-content-repair::-webkit-scrollbar-thumb { background: #cbd5e1; border-radius: 4px; }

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

    /* Unified Metric Strip */
    .repair-stats-strip {
      display: grid;
      grid-template-columns: repeat(4, minmax(0, 1fr));
      background: #ffffff;
      border: 1px solid #dce4ef;
      border-radius: 8px;
      margin-bottom: 12px;
      overflow: hidden;
    }
    @media (max-width: 900px) {
      .repair-stats-strip { grid-template-columns: repeat(2, minmax(0, 1fr)); }
    }
    .repair-stat-item {
      padding: 10px 14px;
      border-right: 1px solid #e6edf5;
      display: flex;
      align-items: center;
      gap: 10px;
    }
    .repair-stat-item:last-child { border-right: 0; }
    .repair-stat-icon {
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
    .repair-stat-val {
      font-size: 16px;
      font-weight: 700;
      color: #193454;
      line-height: 1.2;
      font-variant-numeric: tabular-nums;
      margin: 0;
    }
    .repair-stat-lbl {
      font-size: 10px;
      color: #62758d;
      font-weight: 500;
      margin: 1px 0 0;
    }

    .card-compact {
      background: #ffffff;
      border: 1px solid #dce4ef;
      border-radius: 8px;
      margin-bottom: 12px;
      overflow: hidden;
    }

    .card-header-compact {
      padding: 9px 14px;
      border-bottom: 1px solid #e6edf5;
      background: #f8fafd;
      font-weight: 600;
      font-size: 12px;
      display: flex;
      align-items: center;
      justify-content: space-between;
      color: #193454;
    }
    .card-header-compact i { color: #2459ba; }

    .card-body-compact { padding: 12px 14px; }

    .search-input-group {
      position: relative;
      display: flex;
      align-items: center;
    }
    .search-input-group input {
      padding-left: 32px !important;
      height: 32px !important;
      border-radius: 6px !important;
      border: 1px solid #cfdbe8 !important;
      background: #fcfdff !important;
      font-size: 11.5px !important;
      color: #193454 !important;
      box-shadow: none !important;
    }
    .search-input-group input:focus {
      background: #ffffff !important;
      box-shadow: 0 0 0 3px rgba(36, 89, 186, 0.12) !important;
      border-color: #2459ba !important;
    }
    .search-input-group i {
      position: absolute;
      left: 11px;
      top: 50%;
      transform: translateY(-50%);
      color: #64748b;
      font-size: 12px;
      pointer-events: none;
      z-index: 2;
    }
    .autocomplete-results {
      position: absolute;
      top: 34px;
      left: 0;
      right: 0;
      background: #ffffff;
      border: 1px solid #cfdbe8;
      border-radius: 6px;
      max-height: 280px;
      overflow-y: auto;
      z-index: 1000;
      box-shadow: 0 10px 24px rgba(25, 52, 84, 0.12);
      display: none;
    }
    .autocomplete-item {
      padding: 8px 12px;
      cursor: pointer;
      border-bottom: 1px solid #eef2f7;
      display: flex;
      flex-direction: column;
    }
    .autocomplete-item:hover { background-color: #f1f6fd; }
    .autocomplete-item .item-main {
      font-size: 11.5px;
      font-weight: 600;
      color: #193454;
      display: flex;
      justify-content: space-between;
      align-items: center;
    }
    .autocomplete-item .item-sub { font-size: 10.5px; color: #62758d; }
    .autocomplete-item .item-sn {
      font-family: ui-monospace, SFMono-Regular, Consolas, monospace;
      font-size: 10.5px;
      font-weight: 600;
      color: #2459ba;
      background: #edf3ff;
      border: 1px solid #d6e3fa;
      padding: 1px 6px;
      border-radius: 4px;
      margin-left: 8px;
    }

    .btn-search-repair, .btn-save-repair {
      height: 32px;
      padding: 0 14px;
      background: #2459ba;
      color: #ffffff;
      border: 1px solid #2459ba;
      border-radius: 6px;
      font-weight: 600;
      font-size: 11.5px;
      display: inline-flex;
      align-items: center;
      justify-content: center;
      gap: 6px;
      transition: background 0.15s ease, border-color 0.15s ease;
    }
    .btn-search-repair:hover, .btn-save-repair:hover {
      background: #1b4696;
      border-color: #1b4696;
      color: #ffffff;
    }

    .info-label {
      font-size: 10px;
      font-weight: 600;
      color: #62758d;
      margin-bottom: 2px;
    }
    .info-value {
      font-size: 12px;
      font-weight: 600;
      color: #193454;
    }
    .info-card {
      background: #f8fafd;
      border: 1px solid #e2eaf4;
      border-radius: 6px;
      padding: 7px 10px;
      height: 100%;
    }
    .info-card.highlight {
      background: #f1f6fd;
      border-color: #d4e2f5;
    }

    .form-label {
      font-weight: 600 !important;
      color: #4a627d !important;
      font-size: 10.5px !important;
      margin-bottom: 4px !important;
    }

    .form-control, .form-select {
      height: 32px !important;
      border-radius: 6px !important;
      padding: 4px 10px !important;
      border: 1px solid #cfdbe8 !important;
      background-color: #fcfdff !important;
      font-size: 11.5px !important;
      color: #193454 !important;
      box-shadow: none !important;
    }
    .form-control:focus, .form-select:focus {
      background-color: #ffffff !important;
      border-color: #2459ba !important;
      box-shadow: 0 0 0 3px rgba(36, 89, 186, 0.12) !important;
    }
    textarea.form-control {
      height: auto !important;
      padding: 6px 10px !important;
    }

    .table-responsive {
      border-radius: 7px;
      border: 1px solid #dce4ef;
      max-height: 320px;
      overflow-y: auto;
    }
    .table {
      margin-bottom: 0;
      font-size: 11.5px;
      border-collapse: separate;
      border-spacing: 0;
    }
    .table thead th {
      background: #193454;
      color: #f4f7fc;
      position: sticky;
      top: 0;
      z-index: 10;
      font-weight: 600;
      text-transform: uppercase;
      font-size: 9.5px;
      letter-spacing: 0.05em;
      padding: 9px 12px;
      border: 0;
      border-right: 1px solid rgba(255, 255, 255, 0.06);
    }
    .table tbody td {
      padding: 8px 12px;
      vertical-align: middle;
      color: #263e5b;
      border-bottom: 1px solid #e9eff6;
      font-size: 11.5px;
      background: #ffffff;
    }
    .table tbody tr:nth-child(even) > td { background: #f8fafd; }
    .table tbody tr:hover > td { background-color: #edf3fc; }
    .table tfoot td {
      background: #f1f6fc;
      border-top: 1px solid #d4e2f5;
      padding: 8px 12px;
      color: #193454;
    }

    /* Print report styling */
    @media print {
      .sidebar-column, #mainSidebar, .dashboard-header, .repair-stats-strip, .search-card, .repair-form-card, .no-print {
        display: none !important;
      }
      .col-md-9, .col-lg-10 {
        width: 100% !important;
        max-width: 100% !important;
        flex: 0 0 100% !important;
      }
      body { background-color: #fff !important; color: #000 !important; }
      .card-compact { border: none !important; box-shadow: none !important; }
      .print-header {
        display: block !important;
        text-align: center;
        margin-bottom: 20px;
        border-bottom: 2px solid #000;
        padding-bottom: 10px;
      }
    }
    .print-header { display: none; }
  </style>
</head>
<body>
<div class="container-fluid p-0">
  <div class="row g-0">
    <!-- SIDEBAR -->
    <?php include 'sidebar.php'; ?>
    
    <!-- MAIN CONTENT COLUMN -->
    <div class="col-md-9 col-lg-10 main-content-repair">
      <div>
        
        <!-- Header -->
        <div class="dashboard-header no-print">
          <div class="header-title-group">
            <div class="header-icon-badge">
              <i class="fas fa-screwdriver-wrench"></i>
            </div>
            <div>
              <div class="workspace-breadcrumb"><a href="dashboard.php">Dashboard</a> / Repair &amp; Maintenance</div>
              <h1 class="dashboard-title">Asset Repair &amp; Maintenance</h1>
              <p class="dashboard-subtitle">Search any device by serial number, review custody details, and record maintenance invoices.</p>
            </div>
          </div>
          <a href="service_requisition.php" class="btn btn-sm btn-light border" style="font-size: 11px; font-weight: 600; color: #263e5b;">
            <i class="fas fa-file-invoice me-1"></i> Service Requisitions
          </a>
        </div>

        <!-- Summary Strip -->
        <div class="repair-stats-strip no-print">
          <div class="repair-stat-item">
            <div class="repair-stat-icon"><i class="fas fa-screwdriver-wrench"></i></div>
            <div>
              <p class="repair-stat-val"><?= number_format($repair_stats['total_repairs']) ?></p>
              <p class="repair-stat-lbl">Logged Repairs</p>
            </div>
          </div>
          <div class="repair-stat-item">
            <div class="repair-stat-icon"><i class="fas fa-box"></i></div>
            <div>
              <p class="repair-stat-val"><?= number_format($repair_stats['serviced_assets']) ?></p>
              <p class="repair-stat-lbl">Serviced Devices</p>
            </div>
          </div>
          <div class="repair-stat-item">
            <div class="repair-stat-icon"><i class="far fa-calendar"></i></div>
            <div>
              <p class="repair-stat-val"><?= number_format($repair_stats['month_repairs']) ?></p>
              <p class="repair-stat-lbl">This Month</p>
            </div>
          </div>
          <div class="repair-stat-item">
            <div class="repair-stat-icon"><i class="fas fa-coins"></i></div>
            <div>
              <p class="repair-stat-val">৳ <?= number_format($repair_stats['total_cost'], 2) ?></p>
              <p class="repair-stat-lbl">Total Maintenance Spend</p>
            </div>
          </div>
        </div>
        
        <!-- Print Header -->
        <div class="print-header">
          <h2 style="font-weight: 900; margin: 0;">Purbani Group</h2>
          <p style="margin: 2px 0;"><strong>Asset Repair & Maintenance Report</strong></p>
          <p style="margin: 2px 0; font-size: 11px;">Generated on: <?php echo date('Y-M-d h:i A'); ?> | Asset Serial: <span id="printReportAssetInfo">-</span></p>
        </div>

        <?php if (!empty($success_message)): ?>
          <div class="alert alert-success alert-dismissible fade show no-print mb-3 py-2 px-3 rounded-2" style="font-size: 0.82rem;" role="alert">
            <i class="fas fa-check-circle me-1.5"></i> <?= htmlspecialchars($success_message) ?>
            <button type="button" class="btn-close py-2" data-bs-dismiss="alert" aria-label="Close"></button>
          </div>
        <?php endif; ?>

        <?php if (!empty($error_message)): ?>
          <div class="alert alert-danger alert-dismissible fade show no-print mb-3 py-2 px-3 rounded-2" style="font-size: 0.82rem;" role="alert">
            <i class="fas fa-exclamation-circle me-1.5"></i> <?= htmlspecialchars($error_message) ?>
            <button type="button" class="btn-close py-2" data-bs-dismiss="alert" aria-label="Close"></button>
          </div>
        <?php endif; ?>

        <!-- SEARCH CARD -->
        <div class="card-compact search-card no-print">
          <div class="card-header-compact">
            <span><i class="fas fa-search me-1.5 text-primary"></i> Search Asset for Maintenance</span>
          </div>
          <div class="card-body-compact">
            <form id="searchForm">
              <div class="row g-2 align-items-center">
                <div class="col-md-9">
                  <div class="search-input-group">
                    <i class="fas fa-search"></i>
                    <input type="text" id="serialInput" class="form-control" placeholder="Type Asset Name or Serial Number..." required autocomplete="off">
                    <div id="autocompleteResults" class="autocomplete-results"></div>
                  </div>
                </div>
                <div class="col-md-3">
                  <button type="submit" class="btn-search-repair w-100">
                    <i class="fas fa-search"></i> Search Details
                    <span class="spinner-border spinner-border-sm ms-1" id="loadingSpinner" style="display: none;" role="status" aria-hidden="true"></span>
                  </button>
                </div>
              </div>
            </form>
          </div>
        </div>

        <!-- DEVICE DETAILS CARD -->
        <div class="card-compact" id="deviceDetailsCard" style="display: none;">
          <div class="card-header-compact">
            <span><i class="fas fa-box me-1.5"></i> Asset Details</span>
          </div>
          <div class="card-body-compact">
            <div class="row g-2">
              <div class="col-md-4 col-sm-6">
                <div class="info-card">
                  <div class="info-label">Asset Name</div>
                  <div class="info-value" id="detailName">-</div>
                </div>
              </div>
              <div class="col-md-2 col-sm-6">
                <div class="info-card">
                  <div class="info-label">Category</div>
                  <div class="info-value" id="detailCategory">-</div>
                </div>
              </div>
              <div class="col-md-3 col-sm-6">
                <div class="info-card">
                  <div class="info-label">Brand / Model</div>
                  <div class="info-value" id="detailModel">-</div>
                </div>
              </div>
              <div class="col-md-3 col-sm-6">
                <div class="info-card">
                  <div class="info-label">Location</div>
                  <div class="info-value" id="detailLocation">-</div>
                </div>
              </div>
              <div class="col-md-12 text-end">
                <div class="mt-1">
                  <span class="info-label me-1">Condition:</span>
                  <span class="badge" id="detailStatus" style="font-size: 0.74rem;">-</span>
                </div>
              </div>
              
              <!-- CURRENT ASSIGNEE DETAILS -->
              <div class="row g-2 mt-1 border-top pt-2 mx-0 w-100" id="assigneeDetailsRow" style="display: none;">
                <div class="col-md-3 col-sm-6 px-1">
                  <div class="info-card highlight">
                    <div class="info-label">Current Assignee</div>
                    <div class="info-value" id="detailAssignee">-</div>
                  </div>
                </div>
                <div class="col-md-3 col-sm-6 px-1">
                  <div class="info-card highlight">
                    <div class="info-label">Designation</div>
                    <div class="info-value" id="detailDesignation">-</div>
                  </div>
                </div>
                <div class="col-md-2 col-sm-6 px-1">
                  <div class="info-card highlight">
                    <div class="info-label">Section</div>
                    <div class="info-value" id="detailSection">-</div>
                  </div>
                </div>
                <div class="col-md-4 col-sm-6 px-1">
                  <div class="info-card highlight">
                    <div class="info-label">Department & Company</div>
                    <div class="info-value" id="detailDeptCompany">-</div>
                  </div>
                </div>
              </div>
            </div>
          </div>
        </div>

        <!-- REPAIR ENTRY FORM CARD -->
        <?php if ($is_admin): ?>
        <div class="card-compact repair-form-card no-print" id="repairFormCard" style="display: none;">
          <div class="card-header-compact">
            <span><i class="fas fa-file-pen me-1.5"></i> Record Repair &amp; Maintenance</span>
          </div>
          <div class="card-body-compact">
            <form action="repair_management.php" method="POST" enctype="multipart/form-data">
              <input type="hidden" name="action" value="add_repair">
              <input type="hidden" name="asset_id" id="formAssetId">
              <input type="hidden" name="serial_number" id="formSerialNumber">
              
              <div class="row g-2">
                <div class="col-md-4">
                  <label class="form-label">Repair Date <span class="text-danger">*</span></label>
                  <input type="date" name="repair_date" class="form-control" value="<?php echo date('Y-m-d'); ?>" required>
                </div>
                <div class="col-md-4">
                  <label class="form-label">Cost (Tk) <span class="text-danger">*</span></label>
                  <div class="input-group">
                    <input type="number" step="0.01" name="cost" class="form-control" placeholder="0.00" required>
                    <span class="input-group-text py-0" style="font-size: 0.78rem; font-weight: 600;">Tk</span>
                  </div>
                </div>
                <div class="col-md-4">
                  <label class="form-label">Receipt / Invoice (PDF/Image) <span class="text-danger">*</span></label>
                  <input type="file" name="receipt_file" class="form-control" accept="image/*,.pdf" required>
                </div>
                <div class="col-md-6">
                  <label class="form-label">Issue Description <span class="text-danger">*</span></label>
                  <textarea name="issue_description" class="form-control" rows="2" placeholder="Describe the physical/logical issue..." required></textarea>
                </div>
                <div class="col-md-6">
                  <label class="form-label">Remarks / Actions Taken <span class="text-danger">*</span></label>
                  <textarea name="remarks" class="form-control" rows="2" placeholder="Any additional notes or contractor details..." required></textarea>
                </div>
                <div class="col-md-12 text-end pt-1">
                  <button type="submit" class="btn-save-repair">
                    <i class="fas fa-save"></i> Save Repair Log
                  </button>
                </div>
              </div>
            </form>
          </div>
        </div>
        <?php endif; ?>

        <!-- REPAIR HISTORY CARD -->
        <div class="card-compact" id="repairHistoryCard" style="display: none;">
          <div class="card-header-compact">
            <span><i class="fas fa-history me-1.5 text-primary"></i> Maintenance History</span>
            <button class="btn btn-outline-primary btn-sm no-print py-0.5 px-2 rounded-2" onclick="window.print()" style="font-size: 0.76rem; font-weight: 600;">
              <i class="fas fa-print me-1"></i> Print Report
            </button>
          </div>
          <div class="card-body-compact">
            <div class="table-responsive">
              <table class="table table-hover align-middle">
                <thead>
                  <tr>
                    <th style="width: 13%;">Date</th>
                    <th style="width: 31%;">Issue Description</th>
                    <th style="width: 14%;">Cost</th>
                    <th style="width: 14%;">Receipt</th>
                    <th style="width: 16%;">Remarks</th>
                    <th style="width: 14%;">Recorded By</th>
                    <?php if ($is_admin): ?>
                    <th style="width: 10%;" class="text-center no-print">Action</th>
                    <?php endif; ?>
                  </tr>
                </thead>
                <tbody id="historyTableBody">
                  <!-- Loaded Dynamically via JS -->
                </tbody>
                <tfoot>
                  <tr class="table-info fw-bold" style="font-size: 0.8rem;">
                    <td colspan="2" class="text-end text-uppercase" style="letter-spacing: 0.4px;">Cumulative Cost:</td>
                    <td id="totalCostDisplay" colspan="<?php echo $is_admin ? '5' : '4'; ?>" class="fw-bold text-primary">0.00 Tk</td>
                  </tr>
                </tfoot>
              </table>
            </div>
          </div>
        </div>

        <!-- EDIT REPAIR MODAL -->
        <?php if ($is_admin): ?>
        <div class="modal fade" id="editRepairModal" tabindex="-1" aria-labelledby="editRepairModalLabel" aria-hidden="true">
          <div class="modal-dialog modal-dialog-centered modal-lg">
            <div class="modal-content" style="border-radius: 10px; border: 1px solid #dce4ef; overflow: hidden; box-shadow: 0 20px 60px rgba(25,52,84,0.22);">
              <div class="modal-header py-2.5 px-3" style="background: #193454; color: #fff; border-bottom: 1px solid #24466e;">
                <h6 class="modal-title fw-bold mb-0" id="editRepairModalLabel" style="font-size: 13.5px;">
                  <i class="fas fa-pen-to-square me-1.5"></i> Edit Maintenance Record
                </h6>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Close"></button>
              </div>
              <form id="editRepairForm" enctype="multipart/form-data">
                <input type="hidden" name="action" value="update_repair">
                <input type="hidden" name="repair_id" id="editRepairId">
                <input type="hidden" name="serial_number" id="editSerialNumber">
                <div class="modal-body p-3">
                  <div class="row g-2">
                    <div class="col-md-6">
                      <label class="form-label">Repair Date <span class="text-danger">*</span></label>
                      <input type="date" name="repair_date" id="editRepairDate" class="form-control" required>
                    </div>
                    <div class="col-md-6">
                      <label class="form-label">Cost (Tk) <span class="text-danger">*</span></label>
                      <div class="input-group">
                        <input type="number" step="0.01" name="cost" id="editCost" class="form-control" placeholder="0.00" required>
                        <span class="input-group-text py-0" style="font-size: 0.78rem; font-weight: 600;">Tk</span>
                      </div>
                    </div>
                    <div class="col-md-12">
                      <label class="form-label">Receipt / Invoice (PDF/Image) <span class="text-danger">*</span></label>
                      <input type="file" name="receipt_file" id="editReceiptFile" class="form-control" accept="image/*,.pdf">
                      <div id="editCurrentReceiptWrapper" class="mt-1" style="font-size: 0.76rem; display: none;">
                        <span class="text-muted">Current file:</span> 
                        <a id="editCurrentReceiptLink" href="#" target="_blank" class="fw-semibold text-primary text-decoration-none">
                          <i class="fas fa-file-invoice me-1"></i> View Attached Receipt
                        </a>
                        <span class="text-muted ms-1">(Upload a new file only to replace it)</span>
                      </div>
                    </div>
                    <div class="col-md-6">
                      <label class="form-label">Issue Description <span class="text-danger">*</span></label>
                      <textarea name="issue_description" id="editIssueDescription" class="form-control" rows="3" placeholder="Describe the physical/logical issue..." required></textarea>
                    </div>
                    <div class="col-md-6">
                      <label class="form-label">Remarks / Actions Taken <span class="text-danger">*</span></label>
                      <textarea name="remarks" id="editRemarks" class="form-control" rows="3" placeholder="Any additional notes or contractor details..." required></textarea>
                    </div>
                  </div>
                </div>
                <div class="modal-footer py-2 px-3 bg-light border-top d-flex justify-content-between">
                  <button type="button" class="btn btn-sm btn-secondary px-3" data-bs-dismiss="modal">Cancel</button>
                  <button type="submit" class="btn-save-repair py-1.5 px-3">
                    <i class="fas fa-save me-1"></i> Update Record
                  </button>
                </div>
              </form>
            </div>
          </div>
        </div>
        <?php endif; ?>

      </div> <!-- end container -->
    </div>
  </div>
</div>

<div class="toast-container position-fixed bottom-0 end-0 p-3 no-print" style="z-index: 1090;"></div>
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0-alpha3/dist/js/bootstrap.bundle.min.js"></script>
<script>
document.addEventListener("DOMContentLoaded", () => {
    const isAdmin = <?php echo $is_admin ? 'true' : 'false'; ?>;
    const searchForm = document.getElementById("searchForm");
    const serialInput = document.getElementById("serialInput");
    const deviceDetailsCard = document.getElementById("deviceDetailsCard");
    const repairFormCard = document.getElementById("repairFormCard");
    const repairHistoryCard = document.getElementById("repairHistoryCard");
    const loadingSpinner = document.getElementById("loadingSpinner");
    
    function performSearch(serial) {
        if (!serial) return;
        
        loadingSpinner.style.display = "inline-block";
        
        fetch(`repair_management.php?action=fetch_device&serial=${encodeURIComponent(serial)}`)
            .then(res => res.json())
            .then(data => {
                loadingSpinner.style.display = "none";
                if (data.status === "success") {
                    // Populate details
                    document.getElementById("detailName").textContent = data.device.item_name || 'N/A';
                    document.getElementById("detailCategory").textContent = data.device.category_name || 'N/A';
                    document.getElementById("detailModel").textContent = data.device.brand_model || 'N/A';
                    document.getElementById("detailLocation").textContent = data.device.location || 'N/A';
                    
                    const statusBadge = document.getElementById("detailStatus");
                    statusBadge.textContent = data.device.present_condition || 'N/A';
                    statusBadge.className = "badge";
                    
                    const condition = (data.device.present_condition || '').toLowerCase();
                    if (condition.includes('good') || condition.includes('stock')) {
                        statusBadge.classList.add("bg-success");
                    } else if (condition.includes('assign')) {
                        statusBadge.classList.add("bg-primary");
                    } else if (condition.includes('damage') || condition.includes('repair')) {
                        statusBadge.classList.add("bg-warning", "text-dark");
                    } else {
                        statusBadge.classList.add("bg-secondary");
                    }
                    
                    // Populate current assignee details
                    const assigneeRow = document.getElementById("assigneeDetailsRow");
                    if (assigneeRow) {
                        if (data.device.emp_id) {
                            assigneeRow.style.display = "flex";
                            document.getElementById("detailAssignee").textContent = `${data.device.emp_name || 'N/A'} (ID: ${data.device.emp_id})`;
                            document.getElementById("detailDesignation").textContent = data.device.emp_designation || 'N/A';
                            document.getElementById("detailSection").textContent = data.device.emp_section || 'N/A';
                            document.getElementById("detailDeptCompany").textContent = `${data.device.emp_department || 'N/A'} (${data.device.emp_company || 'N/A'})`;
                        } else {
                            assigneeRow.style.display = "flex";
                            document.getElementById("detailAssignee").textContent = "Not Assigned (In Stock)";
                            document.getElementById("detailDesignation").textContent = "N/A";
                            document.getElementById("detailSection").textContent = "N/A";
                            document.getElementById("detailDeptCompany").textContent = "N/A";
                        }
                    }
                    
                    // Populate hidden fields in form
                    const formAssetId = document.getElementById("formAssetId");
                    const formSerialNumber = document.getElementById("formSerialNumber");
                    if (formAssetId) formAssetId.value = data.device.id;
                    if (formSerialNumber) formSerialNumber.value = serial;
                    
                    // Show modules
                    deviceDetailsCard.style.display = "block";
                    if (repairFormCard) repairFormCard.style.display = "block";
                    repairHistoryCard.style.display = "block";
                    
                    // History logs
                    const tbody = document.getElementById("historyTableBody");
                    tbody.innerHTML = "";
                    let totalCost = 0;
                    
                    if (data.history && data.history.length > 0) {
                        data.history.forEach(item => {
                            const cost = parseFloat(item.cost) || 0;
                            totalCost += cost;
                            
                            const tr = document.createElement("tr");
                            
                            const tdDate = document.createElement("td");
                            tdDate.textContent = item.repair_date;
                            tr.appendChild(tdDate);
                            
                            const tdIssue = document.createElement("td");
                            tdIssue.textContent = item.issue_description;
                            tr.appendChild(tdIssue);
                            
                            const tdCost = document.createElement("td");
                            tdCost.textContent = cost.toLocaleString('en-US', { minimumFractionDigits: 2 }) + " Tk";
                            tr.appendChild(tdCost);
                            
                            const tdReceipt = document.createElement("td");
                            if (item.receipt_file) {
                                const link = document.createElement("a");
                                link.href = item.receipt_file;
                                link.target = "_blank";
                                link.className = "btn btn-sm btn-outline-primary no-print";
                                link.innerHTML = '<i class="fas fa-receipt me-1"></i> View Invoice';
                                tdReceipt.appendChild(link);
                                
                                // For print, display simple file note
                                const printNote = document.createElement("span");
                                printNote.className = "d-none d-print-inline text-muted small";
                                printNote.textContent = "[Attached File]";
                                tdReceipt.appendChild(printNote);
                            } else {
                                tdReceipt.textContent = "No invoice uploaded";
                                tdReceipt.className = "text-muted small";
                            }
                            tr.appendChild(tdReceipt);
                            
                            const tdRemarks = document.createElement("td");
                            tdRemarks.textContent = item.remarks || '-';
                            tr.appendChild(tdRemarks);

                            const tdRecordedBy = document.createElement("td");
                            const actorName = (item.performed_by_name || '').trim();
                            const actorId = (item.performed_by || '').trim();
                            tdRecordedBy.textContent = actorName && actorId ? `${actorName} (${actorId})` : (actorName || actorId || '-');
                            tr.appendChild(tdRecordedBy);
                            
                            if (isAdmin) {
                                const tdAction = document.createElement("td");
                                tdAction.className = "text-center no-print";
                                const editBtn = document.createElement("button");
                                editBtn.type = "button";
                                editBtn.className = "btn btn-sm btn-outline-primary py-0.5 px-2 rounded-2";
                                editBtn.style.fontSize = "0.76rem";
                                editBtn.style.fontWeight = "600";
                                editBtn.innerHTML = '<i class="fas fa-edit me-1"></i> Edit';
                                editBtn.addEventListener("click", () => {
                                    openEditRepairModal(item);
                                });
                                tdAction.appendChild(editBtn);
                                tr.appendChild(tdAction);
                            }

                            tbody.appendChild(tr);
                        });
                    } else {
                        tbody.innerHTML = `<tr><td colspan="${isAdmin ? 7 : 6}" class="text-center text-muted py-4"><i class="fas fa-wrench fa-2x mb-2 text-secondary" style="opacity: 0.3;"></i><br>No maintenance or repair record registered yet for this asset.</td></tr>`;
                    }
                    
                    document.getElementById("totalCostDisplay").textContent = totalCost.toLocaleString('en-US', { minimumFractionDigits: 2 }) + " Tk";
                    document.getElementById("printReportAssetInfo").textContent = `${data.device.item_name} (Serial: ${serial})`;
                } else {
                    deviceDetailsCard.style.display = "none";
                    if (repairFormCard) repairFormCard.style.display = "none";
                    repairHistoryCard.style.display = "none";
                    alert(data.message || "Asset not found.");
                }
            })
            .catch(err => {
                loadingSpinner.style.display = "none";
                console.error(err);
                alert("An error occurred while fetching device details.");
            });
    }

    // Autocomplete Logic
    serialInput.addEventListener("input", async () => {
        const term = serialInput.value.trim();
        if (term.length < 2) {
            autocompleteResults.style.display = "none";
            return;
        }

        try {
            const res = await fetch(`repair_management.php?action=fetch_assets&term=${encodeURIComponent(term)}`);
            const assets = await res.json();

            if (assets && assets.length > 0) {
                autocompleteResults.innerHTML = "";
                assets.forEach(asset => {
                    const div = document.createElement("div");
                    div.className = "autocomplete-item";
                    div.innerHTML = `
                        <div class="item-main">
                            <span>${asset.item_name} ${asset.brand_model ? `(${asset.brand_model})` : ''}</span>
                            <span class="item-sn">${asset.purbani_serial_number}</span>
                        </div>
                        <div class="item-sub">Serial: ${asset.purbani_serial_number}</div>
                    `;
                    div.addEventListener("click", () => {
                        serialInput.value = asset.purbani_serial_number;
                        autocompleteResults.style.display = "none";
                        performSearch(asset.purbani_serial_number);
                    });
                    autocompleteResults.appendChild(div);
                });
                autocompleteResults.style.display = "block";
            } else {
                autocompleteResults.style.display = "none";
            }
        } catch (err) {
            console.error("Autocomplete error:", err);
        }
    });

    // Close autocomplete when clicking outside
    document.addEventListener("click", (e) => {
        if (!serialInput.contains(e.target) && !autocompleteResults.contains(e.target)) {
            autocompleteResults.style.display = "none";
        }
    });

    searchForm.addEventListener("submit", (e) => {
        e.preventDefault();
        performSearch(serialInput.value.trim());
    });

    // Open Edit Repair Modal
    let editRepairModalInstance = null;
    function openEditRepairModal(item) {
        document.getElementById("editRepairId").value = item.id;
        document.getElementById("editSerialNumber").value = item.serial_number || document.getElementById("formSerialNumber").value;
        document.getElementById("editRepairDate").value = item.repair_date || '';
        document.getElementById("editCost").value = item.cost || '';
        document.getElementById("editIssueDescription").value = item.issue_description || '';
        document.getElementById("editRemarks").value = item.remarks || '';

        const editFileInput = document.getElementById("editReceiptFile");
        if (editFileInput) editFileInput.value = "";

        const wrapper = document.getElementById("editCurrentReceiptWrapper");
        const link = document.getElementById("editCurrentReceiptLink");
        if (item.receipt_file) {
            wrapper.style.display = "block";
            link.href = item.receipt_file;
            editFileInput.removeAttribute("required");
        } else {
            wrapper.style.display = "none";
            link.href = "#";
            editFileInput.setAttribute("required", "required");
        }

        const modalEl = document.getElementById("editRepairModal");
        if (modalEl) {
            if (!editRepairModalInstance) {
                editRepairModalInstance = new bootstrap.Modal(modalEl);
            }
            editRepairModalInstance.show();
        }
    }

    // Handle Edit Repair Form Submission via AJAX
    const editRepairForm = document.getElementById("editRepairForm");
    if (editRepairForm) {
        editRepairForm.addEventListener("submit", async (e) => {
            e.preventDefault();

            const submitBtn = editRepairForm.querySelector('button[type="submit"]');
            const originalBtnHtml = submitBtn.innerHTML;

            const repairDate = document.getElementById("editRepairDate").value.trim();
            const costVal = document.getElementById("editCost").value.trim();
            const issueDesc = document.getElementById("editIssueDescription").value.trim();
            const remarksVal = document.getElementById("editRemarks").value.trim();
            const fileInput = document.getElementById("editReceiptFile");
            const currentReceiptWrapper = document.getElementById("editCurrentReceiptWrapper");
            const hasExistingReceipt = currentReceiptWrapper && currentReceiptWrapper.style.display !== "none";

            if (!repairDate || costVal === '' || !issueDesc || !remarksVal || (!hasExistingReceipt && (!fileInput.files || fileInput.files.length === 0))) {
                alert("All fields (Repair Date, Cost, Receipt/Invoice, Issue Description, Remarks) are mandatory.");
                return;
            }

            submitBtn.disabled = true;
            submitBtn.innerHTML = '<span class="spinner-border spinner-border-sm me-1" role="status" aria-hidden="true"></span> Updating...';

            const formData = new FormData(editRepairForm);

            try {
                const response = await fetch('repair_management.php', {
                    method: 'POST',
                    body: formData,
                    headers: {
                        'X-Requested-With': 'XMLHttpRequest'
                    }
                });
                const result = await response.json();

                if (result.status === 'success') {
                    showToast(result.message, 'success');
                    if (editRepairModalInstance) {
                        editRepairModalInstance.hide();
                    }
                    const currentSerial = document.getElementById("formSerialNumber").value;
                    performSearch(currentSerial);
                } else {
                    alert(result.message || "An error occurred while updating the repair record.");
                }
            } catch (err) {
                console.error(err);
                alert("A network error occurred. Please try again.");
            } finally {
                submitBtn.disabled = false;
                submitBtn.innerHTML = originalBtnHtml;
            }
        });
    }

    // Handle Repair Form Submission via AJAX
    const repairForm = document.querySelector('form[action="repair_management.php"][method="POST"]');
    if (repairForm) {
        repairForm.addEventListener("submit", async (e) => {
            e.preventDefault();

            const submitBtn = repairForm.querySelector('button[type="submit"]');
            const originalBtnHtml = submitBtn.innerHTML;

            // Strict validation: all fields mandatory
            const repairDate = repairForm.querySelector('[name="repair_date"]').value.trim();
            const costVal = repairForm.querySelector('[name="cost"]').value.trim();
            const receiptFileInput = repairForm.querySelector('[name="receipt_file"]');
            const issueDesc = repairForm.querySelector('[name="issue_description"]').value.trim();
            const remarksVal = repairForm.querySelector('[name="remarks"]').value.trim();

            if (!repairDate || costVal === '' || !issueDesc || !remarksVal || !receiptFileInput.files || receiptFileInput.files.length === 0) {
                alert("All fields are mandatory. Please provide Repair Date, Cost, Receipt/Invoice file, Issue Description, and Remarks.");
                return;
            }

            submitBtn.disabled = true;
            submitBtn.innerHTML = '<span class="spinner-border spinner-border-sm me-1" role="status" aria-hidden="true"></span> Saving...';

            const formData = new FormData(repairForm);
            formData.append('XMLHttpRequest', 'true'); // Mock header for PHP check if needed, but fetch handles it

            try {
                const response = await fetch('repair_management.php', {
                    method: 'POST',
                    body: formData,
                    headers: {
                        'X-Requested-With': 'XMLHttpRequest'
                    }
                });
                const result = await response.json();

                if (result.status === 'success') {
                    // 1. Show success notification
                    showToast(result.message, 'success');

                    // 2. Reset form
                    repairForm.reset();
                    // Set default date again
                    repairForm.querySelector('[name="repair_date"]').value = new Date().toISOString().split('T')[0];

                    // 3. Refresh the history table
                    const currentSerial = document.getElementById("formSerialNumber").value;
                    performSearch(currentSerial);
                } else {
                    alert(result.message || "An error occurred while saving the repair record.");
                }
            } catch (err) {
                console.error(err);
                alert("A network error occurred. Please try again.");
            } finally {
                submitBtn.disabled = false;
                submitBtn.innerHTML = originalBtnHtml;
            }
        });
    }

    function showToast(message, type = 'info') {
        const toastContainer = document.querySelector('.toast-container');
        if (!toastContainer) return;

        const bgClass = type === 'success' ? 'bg-success' : (type === 'danger' ? 'bg-danger' : 'bg-primary');
        const icon = type === 'success' ? 'fas fa-check-circle' : (type === 'danger' ? 'fas fa-exclamation-circle' : 'fas fa-info-circle');

        const toastHtml = `
            <div class="toast align-items-center ${bgClass} text-white border-0 shadow-lg fade show" role="alert" aria-live="assertive" aria-atomic="true" data-bs-delay="4000" style="min-width: 300px; max-width: 420px; border-radius: 8px; margin-bottom: 0.5rem;">
                <div class="d-flex align-items-center py-2 px-3">
                    <i class="${icon} me-2 fs-5"></i>
                    <div class="flex-grow-1" style="font-size: 0.85rem; font-weight: 500; line-height: 1.4;">${message}</div>
                    <button type="button" class="btn-close btn-close-white ms-2" data-bs-dismiss="toast" aria-label="Close"></button>
                </div>
            </div>`;

        toastContainer.insertAdjacentHTML('beforeend', toastHtml);

        // Initialize the new toast
        const toasts = document.querySelectorAll('.toast');
        toasts.forEach(t => {
            if (t.classList.contains('show')) {
                new bootstrap.Toast(t).show();
            }
        });

        // Auto-remove after delay
        setTimeout(() => {
            const toastEl = toastContainer.querySelector('.toast:last-child');
            if (toastEl) {
                const bsToast = bootstrap.Toast.getInstance(toastEl);
                if (bsToast) bsToast.hide();
                else toastEl.remove();
            }
        }, 4000);
    }

    // Auto-fetch if serial is in query parameter
    const urlParams = new URLSearchParams(window.location.search);
    const serialQuery = urlParams.get("serial");
    if (serialQuery) {
        serialInput.value = serialQuery;
        performSearch(serialQuery);
    }
});
</script>
