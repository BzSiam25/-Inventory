<?php
// upload.php
// Dual-Mode Bulk Upload: Single Category Upload & Master Multi-Sheet Ledger Upload
if (session_status() === PHP_SESSION_NONE) session_start();
header("Cache-Control: no-cache, no-store, must-revalidate");
header("Pragma: no-cache");

if (!isset($_SESSION['logged_in']) || !$_SESSION['logged_in']) {
  require_once __DIR__ . '/login_required.php';
  inventory_login_required();
}

require_once __DIR__ . '/config.php';
require_once __DIR__ . '/custom_columns_helper.php';
require_once __DIR__ . '/ledger_import_categories.php';
$is_super_admin = is_super_admin();
$is_admin = is_company_admin() || $is_super_admin;
$user_factory = get_user_company();

function ensure_upload_history_failed_data_column(PDO $pdo): bool {
    try {
        $column = $pdo->query("SHOW COLUMNS FROM `upload_history` LIKE 'failed_data_json'")->fetch(PDO::FETCH_ASSOC);
        if (!$column) {
            $pdo->exec('ALTER TABLE `upload_history` ADD COLUMN `failed_data_json` LONGTEXT NULL AFTER `failed_rows`');
        }
        return true;
    } catch (Throwable $error) {
        try {
            $column = $pdo->query("SHOW COLUMNS FROM `upload_history` LIKE 'failed_data_json'")->fetch(PDO::FETCH_ASSOC);
            if ($column) return true;
        } catch (Throwable $checkError) {}
        error_log('Unable to prepare upload-history failed-row storage: ' . $error->getMessage());
        return false;
    }
}

function upload_history_entry_owned_by(string $uploadedBy, string $empId): bool {
    $empId = trim($empId);
    if ($empId === '') return false;
    $suffix = '(' . $empId . ')';
    return substr($uploadedBy, -strlen($suffix)) === $suffix;
}

$uploadHistoryFailureStorageReady = ensure_upload_history_failed_data_column($pdo);

if (($_GET['action'] ?? '') === 'register_ledger_category') {
    header('Content-Type: application/json');
    $data = json_decode(file_get_contents('php://input'), true);
    if ($_SERVER['REQUEST_METHOD'] !== 'POST' || !$is_admin
        || empty($_SESSION['ledger_category_csrf'])
        || !hash_equals($_SESSION['ledger_category_csrf'], (string) ($data['csrf'] ?? ''))) {
        http_response_code(403);
        echo json_encode(['status' => 'error', 'message' => 'Category creation requires an administrator and an active upload session.']);
        exit;
    }
    try {
        ledger_register_category($pdo, (string) ($data['slug'] ?? ''), (string) ($data['name'] ?? ''), (string) ($data['prefix'] ?? ''));
        echo json_encode(['status' => 'success']);
    } catch (InvalidArgumentException $error) {
        http_response_code(422);
        echo json_encode(['status' => 'error', 'message' => $error->getMessage()]);
    } catch (PDOException $error) {
        error_log('Ledger category creation failed: ' . $error->getCode());
        http_response_code(500);
        echo json_encode(['status' => 'error', 'message' => 'The category could not be saved. Please try again.']);
    }
    exit;
}

// AJAX Endpoint: Fetch columns dynamically based on selected category schema
if (isset($_GET['action']) && $_GET['action'] === 'get_columns') {
    header('Content-Type: application/json');
    $category = $_GET['category'] ?? '';
    $table_name = get_table_for_category($pdo, $category);
    
    try {
        $stmt = $pdo->prepare("SHOW COLUMNS FROM `$table_name`");
        $stmt->execute();
        $columns = $stmt->fetchAll(PDO::FETCH_ASSOC);
        
        // Fetch custom column labels dynamically from custom_fields JSON
        $custom_labels = [];
        try {
            foreach (get_custom_columns($pdo, $table_name) as $cc) {
                $custom_labels[$cc['column_name']] = $cc['label'];
            }
        } catch (Exception $ce) {}
        
        $protected_fields = ['id', 'delete_flag', 'transfer_flag', 'scrap_flag', 'h_w_replace_history', 'created_at', 'updated_at'];
        $system_fields = ['serial_no', 'purbani_serial_number', 'item_name', 'emp_id', 'date_and_time'];
        
        $response_cols = [];
        foreach ($columns as $col) {
            $col_name = $col['Field'];
            
            $classification = 'user_editable';
            if (in_array($col_name, $protected_fields)) {
                $classification = 'protected';
            } elseif (in_array($col_name, $system_fields)) {
                $classification = 'system_generated';
            }
            
            $label = $custom_labels[$col_name] ?? str_replace('_', ' ', ucwords($col_name));
            $required = (($col['Null'] ?? 'YES') === 'NO' && ($col['Default'] ?? null) === null && strpos($col['Extra'] ?? '', 'auto_increment') === false);
            
            $response_cols[] = [
                'name' => $col_name,
                'label' => $label,
                'required' => $required,
                'type' => $classification
            ];
        }
        
        echo json_encode(['status' => 'success', 'columns' => $response_cols]);
    } catch (Exception $e) {
        echo json_encode(['status' => 'error', 'message' => $e->getMessage()]);
    }
    exit;
}

// Backend handler: Log upload history
if (isset($_GET['action']) && $_GET['action'] === 'log_upload_history') {
    header('Content-Type: application/json');
    $raw = file_get_contents('php://input');
    $data = json_decode($raw, true) ?: [];

    // Determine user string
    $emp_id = $_SESSION['emp_id'] ?? 'Admin';
    $name = $_SESSION['name'] ?? '';
    if (empty($name) && !empty($_SESSION['emp_id'])) {
        try {
            $u_stmt = $pdo->prepare("SELECT name FROM employee_info WHERE emp_id = ?");
            $u_stmt->execute([$_SESSION['emp_id']]);
            $name = $u_stmt->fetchColumn() ?: '';
        } catch (Exception $e) {}
    }
    $uploaded_by = !empty($name) ? ($name . " (" . $emp_id . ")") : $emp_id;

    $entries = isset($data['entries']) && is_array($data['entries']) ? $data['entries'] : [$data];
    try {
        $stmt = $uploadHistoryFailureStorageReady
            ? $pdo->prepare("INSERT INTO upload_history (file_name, uploaded_by, category, total_rows, inserted_rows, skipped_rows, failed_rows, failed_data_json) VALUES (?, ?, ?, ?, ?, ?, ?, ?)")
            : $pdo->prepare("INSERT INTO upload_history (file_name, uploaded_by, category, total_rows, inserted_rows, skipped_rows, failed_rows) VALUES (?, ?, ?, ?, ?, ?, ?)");
        foreach ($entries as $item) {
            $f_name = trim($item['file_name'] ?? 'Uploaded_File.xlsx');
            $cat = trim($item['category'] ?? 'General');
            $tot = intval($item['total_rows'] ?? 0);
            $ins = intval($item['inserted_rows'] ?? 0);
            $skip = intval($item['skipped_rows'] ?? 0);
            $fail = intval($item['failed_rows'] ?? 0);
            $failedData = isset($item['failed_data']) && is_array($item['failed_data']) ? array_values($item['failed_data']) : [];
            $failedDataJson = ($uploadHistoryFailureStorageReady && $failedData)
                ? json_encode($failedData, JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE)
                : null;

            if (!empty($f_name)) {
                $params = [$f_name, $uploaded_by, $cat, $tot, $ins, $skip, $fail];
                if ($uploadHistoryFailureStorageReady) $params[] = $failedDataJson;
                $stmt->execute($params);
            }
        }
        echo json_encode(['status' => 'success']);
    } catch (Exception $e) {
        echo json_encode(['status' => 'error', 'message' => $e->getMessage()]);
    }
    exit;
}

// Backend handler: Get upload history
if (isset($_GET['action']) && $_GET['action'] === 'get_upload_history') {
    header('Content-Type: application/json');
    try {
        $failedAvailableExpr = $uploadHistoryFailureStorageReady
            ? "CASE WHEN failed_data_json IS NOT NULL AND failed_data_json <> '' THEN 1 ELSE 0 END"
            : '0';
        $stmt = $pdo->query("SELECT id, file_name, uploaded_by, DATE_FORMAT(upload_time, '%Y-%b-%d %h:%i:%s %p') as upload_time_formatted, category, total_rows, inserted_rows, skipped_rows, failed_rows, $failedAvailableExpr AS failed_data_available FROM upload_history ORDER BY id DESC LIMIT 15");
        $logs = $stmt->fetchAll(PDO::FETCH_ASSOC);
        $empId = (string)($_SESSION['emp_id'] ?? '');
        foreach ($logs as &$log) {
            $log['can_download_failed_data'] = $is_admin || upload_history_entry_owned_by((string)$log['uploaded_by'], $empId) ? 1 : 0;
        }
        unset($log);
        echo json_encode(['status' => 'success', 'history' => $logs]);
    } catch (Exception $e) {
        echo json_encode(['status' => 'error', 'message' => $e->getMessage()]);
    }
    exit;
}

// Fetch failed-row details only when the user requests a download.
if (isset($_GET['action']) && $_GET['action'] === 'get_upload_failed_rows') {
    header('Content-Type: application/json; charset=utf-8');
    $id = filter_input(INPUT_GET, 'id', FILTER_VALIDATE_INT) ?: 0;
    if ($id < 1 || !$uploadHistoryFailureStorageReady) {
        http_response_code($id < 1 ? 422 : 500);
        echo json_encode(['status' => 'error', 'message' => 'Failed-row details are unavailable.']);
        exit;
    }
    try {
        $stmt = $pdo->prepare('SELECT uploaded_by, failed_rows, failed_data_json FROM upload_history WHERE id = ? LIMIT 1');
        $stmt->execute([$id]);
        $entry = $stmt->fetch(PDO::FETCH_ASSOC);
        if (!$entry) {
            http_response_code(404);
            echo json_encode(['status' => 'error', 'message' => 'Upload history entry not found.']);
            exit;
        }
        $isOwner = upload_history_entry_owned_by((string)$entry['uploaded_by'], (string)($_SESSION['emp_id'] ?? ''));
        if (!$is_admin && !$isOwner) {
            http_response_code(403);
            echo json_encode(['status' => 'error', 'message' => 'You can download failed rows only from your own uploads.']);
            exit;
        }
        $failedRows = json_decode((string)($entry['failed_data_json'] ?? ''), true);
        if ((int)$entry['failed_rows'] < 1 || !is_array($failedRows) || !$failedRows) {
            echo json_encode(['status' => 'unavailable', 'message' => 'This upload history entry does not contain saved failed-row details.']);
            exit;
        }
        echo json_encode(['status' => 'success', 'records' => $failedRows], JSON_INVALID_UTF8_SUBSTITUTE);
    } catch (Throwable $error) {
        error_log('Failed to read upload-history failure details: ' . $error->getMessage());
        http_response_code(500);
        echo json_encode(['status' => 'error', 'message' => 'Could not load failed-row details.']);
    }
    exit;
}

// Backend handler: Delete individual upload history item
if (isset($_GET['action']) && $_GET['action'] === 'delete_upload_history_item') {
    header('Content-Type: application/json');
    $raw = file_get_contents('php://input');
    $data = json_decode($raw, true) ?: [];
    $id = intval($data['id'] ?? ($_GET['id'] ?? 0));

    if ($id > 0) {
        try {
            $stmt = $pdo->prepare("DELETE FROM upload_history WHERE id = ?");
            $stmt->execute([$id]);
            echo json_encode(['status' => 'success']);
        } catch (Exception $e) {
            echo json_encode(['status' => 'error', 'message' => $e->getMessage()]);
        }
    } else {
        echo json_encode(['status' => 'error', 'message' => 'Invalid history ID.']);
    }
    exit;
}

// Backend handler: Clear all upload history
if (isset($_GET['action']) && $_GET['action'] === 'clear_upload_history') {
    header('Content-Type: application/json');
    try {
        $pdo->exec("DELETE FROM upload_history");
        echo json_encode(['status' => 'success']);
    } catch (Exception $e) {
        echo json_encode(['status' => 'error', 'message' => $e->getMessage()]);
    }
    exit;
}

// Match existing categories by name or slug, including inactive records.
$db_categories_json = [];
try {
    $cat_stmt = $pdo->query("SELECT name, slug FROM categories ORDER BY name ASC");
    $db_categories_json = $cat_stmt->fetchAll(PDO::FETCH_ASSOC);
} catch (Exception $e) {}

// Fetch all upload history logs from the database
$upload_history_logs = [];
try {
    $failedAvailableExpr = $uploadHistoryFailureStorageReady
        ? "CASE WHEN failed_data_json IS NOT NULL AND failed_data_json <> '' THEN 1 ELSE 0 END"
        : '0';
    $stmt = $pdo->query("SELECT id, file_name, uploaded_by, DATE_FORMAT(upload_time, '%Y-%b-%d %h:%i:%s %p') as upload_time_formatted, category, total_rows, inserted_rows, skipped_rows, failed_rows, $failedAvailableExpr AS failed_data_available FROM upload_history ORDER BY id DESC LIMIT 15");
    $upload_history_logs = $stmt->fetchAll(PDO::FETCH_ASSOC);
    $currentEmpId = (string)($_SESSION['emp_id'] ?? '');
    foreach ($upload_history_logs as &$log) {
        $log['can_download_failed_data'] = $is_admin || upload_history_entry_owned_by((string)$log['uploaded_by'], $currentEmpId) ? 1 : 0;
    }
    unset($log);
} catch (Exception $e) {}
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title>Bulk Upload &amp; Master Ledger - Inventory</title>
  <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0-alpha3/dist/css/bootstrap.min.css" rel="stylesheet">
  <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
  <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800&display=swap" rel="stylesheet">
  <script src="js/xlsx.full.min.js"></script>
  <style>
      *, *::before, *::after { box-sizing: border-box; }
      body { font-family: 'Inter', -apple-system, BlinkMacSystemFont, 'Segoe UI', Roboto, sans-serif; font-size: 12.5px; background: #f8fafc; color: #1e293b; margin: 0; line-height: 1.45; }
      .pw { padding: 18px 24px; animation: fadeIn .25s ease-out; }
      @keyframes fadeIn { from { opacity: 0; transform: translateY(6px); } to { opacity: 1; transform: translateY(0); } }

      .page-title { font-size: 1.15rem; font-weight: 700; color: #0f172a; letter-spacing: -.3px; margin-bottom: 2px; }
      .page-desc { font-size: .78rem; color: #64748b; margin: 0; }

      /* Main container card */
      .upload-main-card { border: 1px solid #e2e8f0; border-radius: 10px; padding: 18px 20px; background: #fff; box-shadow: 0 1px 3px rgba(0,0,0,.02); margin-bottom: 18px; }
      .section-heading { font-size: .92rem; font-weight: 700; color: #0f172a; margin-bottom: 2px; }
      .section-sub { font-size: .76rem; color: #64748b; margin-bottom: 14px; }

      /* Compact Dropzone */
      .dropzone { border: 1.5px dashed #cbd5e1; border-radius: 10px; background: #f8fafc; padding: 24px 16px; text-align: center; cursor: pointer; transition: all .2s; }
      .dropzone:hover, .dropzone.dragover { border-color: #2563eb; background: #eff6ff; }
      .dropzone i { font-size: 1.8rem; color: #64748b; margin-bottom: 8px; display: inline-block; }
      .dropzone:hover i { color: #2563eb; }
      .dropzone p { margin: 0; font-size: .84rem; font-weight: 700; color: #1e293b; }
      .dropzone span { font-size: .74rem; color: #64748b; display: block; margin-top: 3px; }

      /* Form controls */
      .form-label { font-size: .76rem; font-weight: 600; color: #334155; margin-bottom: 3px; }
      .form-select, .form-control { font-size: .8rem; height: 36px; border-radius: 6px; border: 1px solid #cbd5e1; }
      .form-select:focus, .form-control:focus { border-color: #2563eb; box-shadow: 0 0 0 2px rgba(37,99,235,.15); }
      .btn-custom { padding: 6px 14px; font-size: .78rem; font-weight: 600; border-radius: 6px; }

      /* Preview wrap & tables */
      .preview-wrap { border: 1px solid #e2e8f0; border-radius: 8px; overflow: auto; max-height: 280px; }
      .preview-wrap table { width: 100%; font-size: .76rem; border-collapse: separate; border-spacing: 0; margin: 0; }
      .preview-wrap th { background: #f8fafc; color: #475569; font-weight: 700; padding: 6px 10px; border-bottom: 1px solid #e2e8f0; position: sticky; top: 0; z-index: 2; white-space: nowrap; font-size: .74rem; }
      .preview-wrap td { padding: 6px 10px; border-bottom: 1px solid #f1f5f9; color: #334155; white-space: nowrap; max-width: 180px; overflow: hidden; text-overflow: ellipsis; font-size: .76rem; }
      .col-mapped { background: #f0fdf4 !important; }
      .col-unmapped { background: #fef2f2 !important; color: #dc2626 !important; }
      .col-sys { background: #eff6ff !important; color: #2563eb !important; }

      .stat-grid { display: grid; grid-template-columns: repeat(auto-fit, minmax(100px, 1fr)); gap: 8px; }
      .stat-card { background: #f8fafc; border: 1px solid #e2e8f0; border-radius: 6px; padding: 8px 10px; text-align: center; }
      .stat-card .v { font-size: 1.15rem; font-weight: 800; line-height: 1.1; }
      .stat-card .l { font-size: .68rem; color: #64748b; font-weight: 600; margin-top: 1px; }

      /* Sheet allocation cards grid */
      .sheet-alloc-card { border: 1px solid #e2e8f0; border-radius: 8px; padding: 10px 12px; background: #fff; transition: all .15s; height: 100%; display: flex; flex-direction: column; justify-content: space-between; }
      .sheet-alloc-card:hover { border-color: #3b82f6; box-shadow: 0 2px 6px rgba(59,130,246,.08); }
      .sheet-alloc-card.active-sheet { border-color: #2563eb; background: #f8fafc; }
      .sheet-alloc-card.disabled-sheet { opacity: .5; background: #f8fafc; }

      .history-table { font-size: .76rem; }
      .history-table th { background: #f8fafc; font-weight: 700; color: #475569; border-bottom: 1px solid #e2e8f0; padding: 6px 10px; font-size: .74rem; }
      .history-table td { padding: 6px 10px; border-bottom: 1px solid #f1f5f9; }
      .history-file-link { display: inline; padding: 0; border: 0; background: transparent; color: #2459ba; font: inherit; font-weight: 600; text-align: left; cursor: pointer; text-decoration: underline; text-decoration-color: transparent; text-underline-offset: 2px; }
      .history-file-link:hover { color: #1d4ed8; text-decoration-color: currentColor; }
      .history-file-link:focus-visible { color: #1d4ed8; text-decoration-color: currentColor; outline: 2px solid #93c5fd; outline-offset: 2px; border-radius: 2px; }
      .history-clickable-row { cursor: pointer; }
      .history-clickable-row:hover td { background: #eff6ff; }
      .upload-history-detail-grid { display: grid; grid-template-columns: repeat(2, minmax(0, 1fr)); gap: 10px; }
      .upload-history-detail-item { min-width: 0; padding: 10px 12px; border: 1px solid #e2e8f0; border-radius: 8px; background: #f8fafc; }
      .upload-history-detail-label { display: block; margin-bottom: 3px; color: #64748b; font-size: .68rem; font-weight: 700; letter-spacing: .04em; text-transform: uppercase; }
      .upload-history-detail-value { display: block; overflow-wrap: anywhere; color: #193454; font-size: .82rem; font-weight: 600; }
      @media (max-width: 520px) { .upload-history-detail-grid { grid-template-columns: 1fr; } }
      .dashboard-header .search-bar { display: none !important; }
  </style>
  <link rel="stylesheet" href="css/upload_premium.css?v=<?= filemtime(__DIR__ . '/css/upload_premium.css') ?>">
  <link rel="stylesheet" href="css/upload_header.css?v=20261119-1">
  <script src="js/upload_history_pagination.js?v=20261028-1" defer></script>
</head>
<body class="upload-premium-page">
<div class="container-fluid p-0">
  <div class="row g-0">
      <?php include 'sidebar.php'; ?>
      <div class="col-md-9 col-lg-10 p-0 d-flex flex-column upload-workspace" style="height: 100vh; overflow-y: auto;">
          <?php $page_title = 'Upload & Import'; $page_subtitle = 'Import asset records from Excel spreadsheets.'; $page_icon = 'fas fa-upload'; $hide_header_search = true; include 'header.php'; ?>
          <div class="pw">
              
              <div class="import-heading">
                  <h1 class="page-title">Choose your workbook</h1>
                  <a href="#uploadHistoryContainer"><i class="fas fa-clock-rotate-left" aria-hidden="true"></i> Upload history</a>
              </div>
              <div class="mode-switcher-wrap" role="group" aria-label="Workbook type">
                  <button type="button" class="mode-tab-btn active" id="btnModeSingle" aria-pressed="true" aria-controls="singleUploadContainer">
                      <i class="fas fa-table" aria-hidden="true"></i>
                      <span>Single Category<small>Import the first sheet for one product category.</small></span>
                  </button>
                  <button type="button" class="mode-tab-btn" id="btnModeLedger" aria-pressed="false" aria-controls="ledgerUploadContainer">
                      <i class="fas fa-layer-group" aria-hidden="true"></i>
                      <span>Master Ledger<small>Choose multiple category sheets from one workbook.</small></span>
                  </button>
              </div>

              <div id="singleUploadContainer">
                  <div class="import-steps" id="stepIndicators" aria-label="Single Category progress">
                      <div class="step-card active"><span class="step-circle">1</span><span class="step-label">Company &amp; category</span></div>
                      <div class="step-card"><span class="step-circle">2</span><span class="step-label">Upload file</span></div>
                      <div class="step-card"><span class="step-circle">3</span><span class="step-label">Review &amp; import</span></div>
                  </div>
                  <!-- Step Content Card -->
                  <div class="upload-main-card">

                      <!-- ===== STEP 1: Company + Category ===== -->
                      <div id="step1Content">
                          <h6 class="section-heading">Where should these assets go?</h6>
                          <p class="section-sub">Select a company and product category to get started.</p>
                          <div class="row g-2">
                              <div class="col-md-6">
                                  <label class="form-label" for="selCompany">Company *</label>
                                  <select class="form-select" id="selCompany">
                                      <option value="" disabled <?= empty($user_factory) ? 'selected' : '' ?>>-- Select Company --</option>
                                      <?php
                                      $companies = get_factory_names();
                                      foreach ($companies as $code => $name) {
                                          if ($is_super_admin || $code === $user_factory) {
                                              $selected = (!$is_super_admin && $code === $user_factory) ? 'selected' : '';
                                              echo "<option value='" . htmlspecialchars($code) . "' $selected>" . htmlspecialchars($name) . " (" . htmlspecialchars($code) . ")</option>";
                                          }
                                      }
                                      ?>
                                  </select>
                              </div>
                              <div class="col-md-6">
                                  <label class="form-label" for="selCategory">Product category *</label>
                                  <select class="form-select" id="selCategory">
                                      <option value="" disabled selected>-- Select Category --</option>
                                      <?php
                                      if (!empty($db_categories_json)) {
                                          foreach ($db_categories_json as $c) {
                                              $cat_val = str_replace('-', '_', strtolower($c['slug']));
                                              echo "<option value='" . htmlspecialchars($cat_val) . "'>" . htmlspecialchars($c['name']) . "</option>";
                                          }
                                      } else {
                                          $default_cats = [
                                              'server' => 'Server', 'laptop' => 'Laptop', 'desktop_pc' => 'Desktop PC',
                                              'printer' => 'Printer', 'scanner' => 'Scanner', 'router_and_ap' => 'Router and AP',
                                              'switch' => 'Switch', 'photocopier' => 'Photocopier', 'dvr_nvr' => 'DVR NVR',
                                              'cctv' => 'CCTV Camera', 'projector' => 'Projector', 'pabx' => 'PABX',
                                              'attendance_device' => 'Attendance Device', 'accessories_and_others' => 'Accessories and Others'
                                          ];
                                          foreach ($default_cats as $val => $lbl) {
                                              echo "<option value='$val'>$lbl</option>";
                                          }
                                      }
                                      ?>
                                  </select>
                              </div>
                          </div>
                          <div class="import-footer">
                              <button class="btn btn-primary btn-custom" id="btnStep1Next">Continue to upload <i class="fas fa-arrow-right ms-2"></i></button>
                              <button class="btn btn-outline-success btn-custom" id="btnDownloadTemplate" type="button"><i class="fas fa-file-excel me-1"></i> Download Template</button>
                          </div>
                      </div>

                      <!-- ===== STEP 2: Upload ===== -->
                      <div id="step2Content" style="display: none;">
                          <h6 class="section-heading"><i class="fas fa-cloud-upload-alt text-primary me-2"></i>Upload your spreadsheet</h6>
                          <p class="section-sub">Drag &amp; drop your category Excel file (.xlsx, .xls).</p>
                          <div class="dropzone mb-2" id="uploadDropzone">
                              <i class="fas fa-file-excel text-success"></i>
                              <p>Drag &amp; drop Excel file here</p>
                              <span>or click to browse (.xlsx, .xls)</span>
                              <input type="file" id="fileInput" accept=".xlsx, .xls" class="d-none">
                          </div>
                          <div class="card p-2 border shadow-none d-none mb-2" id="fileInfo" style="border-radius: 8px; background: #f8fafc; max-width: 520px;">
                              <div class="d-flex justify-content-between align-items-center mb-1">
                                  <span class="small fw-semibold text-secondary">Selected file</span>
                                  <button type="button" class="btn btn-sm btn-outline-danger py-0 px-2" id="btnClearSingleFile" style="font-size: .72rem;"><i class="fas fa-times me-1"></i>Remove file</button>
                              </div>
                              <table class="table table-sm table-borderless mb-0" style="font-size: .76rem;">
                                  <tr><td class="text-secondary" style="width: 30%;">File:</td><td class="fw-bold" id="fileName">-</td></tr>
                                  <tr id="singleSheetRow" class="d-none">
                                      <td class="text-secondary align-middle">Sheet:</td>
                                      <td>
                                          <select id="singleSheetSelect" class="form-select form-select-sm" style="font-size: .75rem;"></select>
                                      </td>
                                  </tr>
                                  <tr><td class="text-secondary">Rows / Cols:</td><td><span id="fileRows">-</span> rows, <span id="fileCols">-</span> cols</td></tr>
                              </table>
                          </div>
                          <div class="alert alert-warning d-none py-2 px-3 mb-2" id="singleCategoryMismatchAlert" role="alert" style="font-size: .78rem; max-width: 520px;"></div>
                          <div class="d-flex gap-2">
                              <button class="btn btn-outline-secondary btn-custom" id="btnStep2Back"><i class="fas fa-arrow-left me-1"></i> Back</button>
                              <button class="btn btn-primary btn-custom" id="btnStep2Next" disabled>Next — Preview <i class="fas fa-arrow-right ms-1"></i></button>
                          </div>
                      </div>

                      <!-- ===== STEP 3: Preview & Import ===== -->
                      <div id="step3Content" style="display: none;">
                          <h6 class="section-heading"><i class="fas fa-table text-info me-2"></i>Check column matches</h6>
                          <p class="section-sub">Review column mappings. <span class="text-success fw-bold">Green</span> = mapped, <span class="text-danger fw-bold">Red</span> = ignored, <span class="text-primary fw-bold">Blue</span> = auto.</p>

                          <div class="row g-2 mb-2" id="colSummary">
                              <div class="col-4"><div class="p-1 px-2 bg-light border rounded text-center" style="font-size: .74rem;"><strong class="text-success">Mapped</strong>: <span id="colMappedCount">0</span></div></div>
                              <div class="col-4"><div class="p-1 px-2 bg-light border rounded text-center" style="font-size: .74rem;"><strong class="text-danger">Ignored</strong>: <span id="colUnmappedCount">0</span></div></div>
                              <div class="col-4"><div class="p-1 px-2 bg-light border rounded text-center" style="font-size: .74rem;"><strong class="text-primary">Auto</strong>: <span id="colSysCount">0</span></div></div>
                          </div>

                          <details class="import-details">
                              <summary>Review column mapping and sample rows</summary>
                          <div class="preview-wrap mb-2">
                              <table class="table align-middle" id="mappingTable">
                                  <thead><tr><th style="width: 35%;">Excel Column</th><th style="width: 45%;">Database Field</th><th style="width: 20%;">Status</th></tr></thead>
                                  <tbody id="mappingBody"></tbody>
                              </table>
                          </div>

                          <div class="preview-wrap mb-2">
                              <table class="table" id="dataPreview">
                                  <thead id="dataPreviewHead"><tr></tr></thead>
                                  <tbody id="dataPreviewBody"></tbody>
                              </table>
                          </div>

                          </details>
                          <section id="singleAssignments" class="p-3 border rounded mb-3" aria-label="Single Category asset assignments"></section>

                          <div class="stat-grid mb-3">
                              <div class="stat-card"><div class="v" id="statTotal">0</div><div class="l">Total Rows</div></div>
                              <div class="stat-card"><div class="v text-success" id="statMapped">0</div><div class="l">Import Columns</div></div>
                              <div class="stat-card"><div class="v text-danger" id="statUnmapped">0</div><div class="l">Ignored</div></div>
                          </div>

                          <div class="d-flex gap-2">
                              <button class="btn btn-outline-secondary btn-custom" id="btnStep3Back"><i class="fas fa-arrow-left me-1"></i> Back</button>
                              <button class="btn btn-success btn-custom" id="btnImport" disabled><i class="fas fa-upload me-1"></i> Import valid products</button>
                          </div>

                          <div id="importProgress" class="mt-2 d-none">
                              <div class="card p-2 border shadow-none text-center" style="background: #f8fafc; border-radius: 8px;">
                                  <h6 class="fw-bold text-primary mb-1" id="importStatusText" style="font-size: .8rem;">Importing...</h6>
                                  <div class="progress mx-auto mb-1" style="height: 6px; border-radius: 4px; max-width: 320px;">
                                      <div class="progress-bar progress-bar-striped progress-bar-animated bg-primary" id="importBar" style="width: 0%;"></div>
                                  </div>
                                  <div class="d-flex justify-content-center gap-3" style="font-size: .75rem;">
                                      <span class="text-success"><i class="fas fa-check-circle me-1"></i> Inserted: <span id="importOk">0</span></span>
                                      <span class="text-danger"><i class="fas fa-times-circle me-1"></i> Failed: <span id="importFail">0</span></span>
                                  </div>
                              </div>
                          </div>

                          <div id="importResult" class="mt-2 d-none">
                              <div class="card p-3 border shadow-none text-center" style="background: #f0fdf4; border-radius: 8px;">
                                  <i class="fas fa-check-circle text-success mb-1" style="font-size: 1.8rem;"></i>
                                  <h6 class="fw-bold text-success mb-1">Import Complete</h6>
                                  <p class="mb-2" style="font-size: .78rem;"><span id="resInserted">0</span> inserted / updated, <span id="resFailed">0</span> failed.</p>
                                  <div id="importErrorDetails" class="d-none mt-2 text-start p-2 bg-white rounded border" style="max-height: 180px; overflow-y: auto; font-size: .74rem;">
                                      <div class="d-flex justify-content-between align-items-center mb-1">
                                          <div class="fw-bold text-danger">Errors:</div>
                                          <button type="button" class="btn btn-sm btn-outline-danger" id="btnDownloadErrors" style="font-size: .7rem; padding: 2px 6px;">
                                              <i class="fas fa-file-download me-1"></i> Download Failed (.xlsx)
                                          </button>
                                      </div>
                                      <ul id="importErrorList" class="mb-0" style="list-style: none; padding: 0;"></ul>
                                  </div>
                                  <button class="btn btn-primary btn-custom mt-2" id="btnReset"><i class="fas fa-sync-alt me-1"></i> New Import</button>
                              </div>
                          </div>
                      </div>
                  </div>
              </div>

              <!-- ======================================================= -->
              <!-- CONTAINER 2: MASTER LEDGER MULTI-CATEGORY UPLOAD        -->
              <!-- ======================================================= -->
              <div id="ledgerUploadContainer" style="display: none;">
                  <div class="import-steps" id="ledgerSteps" aria-label="Master Ledger progress">
                      <div class="step-card active" aria-current="step"><span class="step-circle">1</span><span class="step-label">Upload ledger</span></div>
                      <div class="step-card"><span class="step-circle">2</span><span class="step-label">Review sheets</span></div>
                      <div class="step-card"><span class="step-circle">3</span><span class="step-label">Import results</span></div>
                  </div>
                  <div class="upload-main-card">
                      
                      <!-- Ledger Step 1: Company & Ledger File Drop -->
                      <div id="ledgerStep1">
                          <h6 class="section-heading">Upload your master ledger</h6>
                          <p class="section-sub">Select the company for all sheets in this workbook. You can exclude individual sheets in the next step.</p>

                          <div class="row g-2 mb-3">
                              <div class="col-12">
                                  <label class="form-label" for="ledgerCompany">Company *</label>
                                  <select class="form-select" id="ledgerCompany">
                                      <option value="" disabled <?= empty($user_factory) ? 'selected' : '' ?>>-- Select Company --</option>
                                      <?php
                                      foreach ($companies as $code => $name) {
                                          if ($is_super_admin || $code === $user_factory) {
                                              $selected = (!$is_super_admin && $code === $user_factory) ? 'selected' : '';
                                              echo "<option value='" . htmlspecialchars($code) . "' $selected>" . htmlspecialchars($name) . " (" . htmlspecialchars($code) . ")</option>";
                                          }
                                      }
                                      ?>
                                  </select>
                              </div>
                          </div>

                          <div class="dropzone mb-3" id="ledgerDropzone">
                              <i class="fas fa-file-excel text-primary"></i>
                              <p>Drag &amp; drop Master Ledger Excel file here</p>
                              <span>Or click to browse for an .xlsx or .xls file</span>
                              <input type="file" id="ledgerFileInput" accept=".xlsx, .xls" class="d-none">
                          </div>

                          <div class="alert alert-info border-0 rounded-2 d-flex align-items-center gap-2 p-2 px-3 mb-0" style="background: #eff6ff; font-size: .78rem; color: #1e40af;">
                              <i class="fas fa-info-circle text-primary"></i>
                              <div>
                                  You can check and correct rows before importing. Your original Excel file stays unchanged.
                              </div>
                          </div>
                      </div>

                      <!-- Ledger Step 2: Sheet Allocation Matrix & Review -->
                      <div id="ledgerStep2" style="display: none;">
                          <div class="d-flex justify-content-between align-items-center mb-2 flex-wrap gap-2 border-bottom pb-2">
                              <div>
                                  <h6 class="section-heading mb-0"><i class="fas fa-layer-group text-primary me-2"></i>Choose sheets to import</h6>
                                  <span class="text-secondary" style="font-size: .74rem;">Only selected sheets will be checked and imported.</span>
                              </div>
                              <div class="d-flex gap-1">
                                  <button type="button" class="btn btn-sm btn-outline-primary" id="btnLedgerSelectAll" style="font-size: .72rem; padding: 3px 8px;">Select All</button>
                                  <button type="button" class="btn btn-sm btn-outline-secondary" id="btnLedgerDeselectAll" style="font-size: .72rem; padding: 3px 8px;">Deselect All</button>
                              </div>
                          </div>

                          <!-- Summary Stats Banner -->
                          <div class="row g-2 mb-3">
                              <div class="col-md-4">
                                  <div class="p-2 bg-light border rounded-2 text-center">
                                      <div class="text-secondary" style="font-size: .68rem; font-weight: 600;">LEDGER FILE</div>
                                      <div class="fw-bold text-dark text-truncate" id="ledgerFileNameDisplay" style="font-size: .8rem;">-</div>
                                  </div>
                              </div>
                              <div class="col-md-4">
                                  <div class="p-2 bg-light border rounded-2 text-center">
                                      <div class="text-secondary" style="font-size: .68rem; font-weight: 600;">MATCHED CATEGORIES</div>
                                      <div class="fw-bold text-primary" id="ledgerMatchedCatCount" style="font-size: 1rem;">0</div>
                                  </div>
                              </div>
                              <div class="col-md-4">
                                  <div class="p-2 bg-light border rounded-2 text-center">
                                      <div class="text-secondary" style="font-size: .68rem; font-weight: 600;">TOTAL ASSETS FOUND</div>
                                      <div class="fw-bold text-success" id="ledgerTotalAssetsCount" style="font-size: 1rem;">0</div>
                                  </div>
                              </div>
                          </div>

                          <!-- Cards Grid (4 columns for compact balance) -->
                          <div class="row g-2 mb-3" id="ledgerCardsContainer">
                              <!-- Dynamic Allocation Cards will be rendered here -->
                          </div>

                          <section id="ledgerAssignments" class="p-3 border rounded mb-3" aria-label="Master Ledger asset assignments"></section>

                          <div class="d-flex justify-content-between align-items-center flex-wrap gap-2 pt-2 border-top">
                              <button type="button" class="btn btn-outline-secondary btn-custom" id="btnLedgerBackTo1">
                                  <i class="fas fa-arrow-left me-1"></i> Change File
                              </button>
                              <button type="button" class="btn btn-success btn-custom" id="btnStartLedgerImport">
                                  <i class="fas fa-rocket me-1"></i> Import valid products
                              </button>
                          </div>
                      </div>

                      <!-- Ledger Step 3: Coordinated Multi-Category Progress -->
                      <div id="ledgerProgressSection" style="display: none;" class="mt-2">
                          <div class="card p-3 border text-center shadow-none" style="background: #f8fafc; border-radius: 10px;">
                              <h6 class="fw-bold text-primary mb-1" id="ledgerProgressTitle" style="font-size: .88rem;">Processing Master Ledger...</h6>
                              <p class="text-secondary mb-2" id="ledgerProgressSubtitle" style="font-size: .76rem;">Allocating items into database tables...</p>
                              
                              <div class="progress mx-auto mb-2" style="height: 8px; border-radius: 4px; max-width: 400px;">
                                  <div class="progress-bar progress-bar-striped progress-bar-animated bg-primary" id="ledgerProgressBar" style="width: 0%;"></div>
                              </div>
                              
                              <div class="d-flex justify-content-center gap-3 mb-2" style="font-size: .8rem;">
                                  <span class="text-success fw-bold"><i class="fas fa-check-circle me-1"></i> Inserted: <span id="ledgerTotalSuccess">0</span></span>
                                  <span class="text-danger fw-bold"><i class="fas fa-times-circle me-1"></i> Failed: <span id="ledgerTotalFailed">0</span></span>
                              </div>

                              <div class="text-start p-2 bg-white rounded-2 border mx-auto" style="max-width: 580px; max-height: 180px; overflow-y: auto;">
                                  <div class="fw-bold text-secondary mb-1" style="font-size: .72rem;">CATEGORY ALLOCATION STATUS</div>
                                  <ul class="list-unstyled mb-0" id="ledgerLiveStatusList"></ul>
                              </div>
                          </div>
                      </div>

                      <!-- Ledger Step 4: Final Summary Report -->
                      <div id="ledgerResultSection" style="display: none;" class="mt-2">
                          <div class="card p-3 border text-center shadow-none" style="background: #f0fdf4; border-radius: 10px;">
                              <i class="fas fa-check-circle text-success mb-1" style="font-size: 2.2rem;"></i>
                              <h5 class="fw-bold text-success mb-1" style="font-size: 1rem;">Master Ledger Import Complete!</h5>
                              <p class="text-secondary mb-2" style="font-size: .78rem;">All products from your ledger have been allocated to their respective categories.</p>
                              
                              <div class="table-responsive bg-white rounded-2 border p-1 mb-2 text-start mx-auto" style="max-width: 580px; font-size: .76rem;">
                                  <table class="table table-sm mb-0">
                                      <thead><tr><th>Category</th><th>Sheet</th><th class="text-end">Inserted</th><th class="text-end">Failed</th></tr></thead>
                                      <tbody id="ledgerResultTableBody"></tbody>
                                  </table>
                              </div>

                              <div id="ledgerErrorDetailsBox" class="d-none mb-2 text-start p-2 bg-white rounded border mx-auto" style="max-width: 580px; max-height: 150px; overflow-y: auto; font-size: .74rem;">
                                  <div class="d-flex justify-content-between align-items-center mb-1">
                                      <div class="fw-bold text-danger">Failed Rows Detected:</div>
                                      <button type="button" class="btn btn-sm btn-outline-danger" id="btnDownloadLedgerErrors" style="font-size: .7rem; padding: 2px 6px;">
                                          <i class="fas fa-file-download me-1"></i> Download Failed Rows (.xlsx)
                                      </button>
                                  </div>
                                  <ul id="ledgerErrorList" class="mb-0" style="list-style: none; padding: 0;"></ul>
                              </div>

                              <div class="d-flex justify-content-center gap-2 flex-wrap">
                                  <button class="btn btn-primary btn-custom" id="btnResetLedger"><i class="fas fa-sync-alt me-1"></i> Upload Another Ledger</button>
                                  <a href="dashboard.php" class="btn btn-outline-secondary btn-custom"><i class="fas fa-th-large me-1"></i> Dashboard</a>
                              </div>
                          </div>
                      </div>

                  </div>
              </div>

              <!-- Modern Upload Success Popup Modal -->
              <div class="modal fade" id="uploadSuccessModal" tabindex="-1" aria-labelledby="uploadSuccessModalTitle" aria-hidden="true" data-bs-backdrop="static">
                <div class="modal-dialog modal-dialog-centered" style="max-width: 480px;">
                  <div class="modal-content border-0 shadow-lg" style="border-radius: 16px; overflow: hidden;">
                    <div class="modal-header border-0 pb-0 pt-4 px-4 justify-content-center position-relative">
                      <div class="text-center w-100">
                        <div class="d-inline-flex align-items-center justify-content-center rounded-circle mb-3" style="width: 70px; height: 70px; background: #ecfdf5; color: #10b981; border: 2px solid #a7f3d0;">
                          <i class="fas fa-check-circle fa-2x"></i>
                        </div>
                        <h5 class="modal-title fw-bold text-dark mb-1" id="uploadSuccessModalTitle">Upload Successful!</h5>
                        <p class="text-secondary small mb-0" id="uploadSuccessModalSubtitle">Your asset spreadsheet records have been successfully saved.</p>
                      </div>
                      <button type="button" class="btn-close position-absolute top-0 end-0 m-3" data-bs-dismiss="modal" aria-label="Close"></button>
                    </div>
                    <div class="modal-body px-4 py-3">
                      <!-- Summary Stats Card -->
                      <div class="p-3 rounded-3 mb-2" style="background: #f8fafc; border: 1px solid #e2e8f0;">
                        <div class="d-flex justify-content-between align-items-center mb-2 pb-2 border-bottom border-light">
                          <span class="text-secondary small fw-semibold">File Name:</span>
                          <span class="fw-bold text-dark text-truncate small" id="modalFileName" style="max-width: 250px;">-</span>
                        </div>
                        <div class="d-flex justify-content-between align-items-center mb-2 pb-2 border-bottom border-light">
                          <span class="text-secondary small fw-semibold">Category / Mode:</span>
                          <span class="fw-bold text-primary small" id="modalCategory">-</span>
                        </div>
                        <div class="row g-2 text-center pt-1 mb-2">
                          <div class="col-3">
                            <div class="p-2 rounded bg-white border">
                              <div class="text-muted" style="font-size: .62rem; font-weight: 700;">TOTAL</div>
                              <div class="fw-bold text-dark fs-6" id="modalTotalRows">0</div>
                            </div>
                          </div>
                          <div class="col-3">
                            <div class="p-2 rounded bg-white border border-success-subtle">
                              <div class="text-success" style="font-size: .62rem; font-weight: 700;">INSERTED</div>
                              <div class="fw-bold text-success fs-6" id="modalInsertedRows">0</div>
                            </div>
                          </div>
                          <div class="col-3">
                            <div class="p-2 rounded bg-white border border-warning-subtle">
                              <div class="text-warning" style="font-size: .62rem; font-weight: 700;">SKIPPED</div>
                              <div class="fw-bold text-warning fs-6" id="modalSkippedRows">0</div>
                            </div>
                          </div>
                          <div class="col-3">
                            <div class="p-2 rounded bg-white border border-danger-subtle">
                              <div class="text-danger" style="font-size: .62rem; font-weight: 700;">FAILED</div>
                              <div class="fw-bold text-danger fs-6" id="modalFailedRows">0</div>
                            </div>
                          </div>
                        </div>
                        <div class="p-2 rounded text-center small d-none" id="modalAutoRecoveredAlert" style="background: #eff6ff; color: #1d4ed8; border: 1px solid #bfdbfe; font-size: .72rem;">
                          <i class="fas fa-magic me-1 text-primary"></i> <span id="modalAutoRecoveredText">0 allocations auto-recovered from employee directory</span>
                        </div>
                      </div>
                    </div>
                    <div class="modal-footer border-0 pt-0 pb-4 px-4 justify-content-center gap-2">
                      <button type="button" class="btn btn-primary px-4 fw-semibold" data-bs-dismiss="modal" id="modalBtnDone" style="border-radius: 8px;">
                        <i class="fas fa-check me-1"></i> Done
                      </button>
                      <button type="button" class="btn btn-outline-danger px-3 d-none" id="modalBtnDownloadFailed" style="border-radius: 8px;">
                        <i class="fas fa-file-excel me-1"></i> Download Failed Rows
                      </button>
                      <button type="button" class="btn btn-outline-secondary px-3" id="modalBtnUploadAnother" style="border-radius: 8px;">
                        <i class="fas fa-plus me-1"></i> Upload Another
                      </button>
                      <a href="dashboard.php" class="btn btn-light px-3 text-secondary border" style="border-radius: 8px;">
                        <i class="fas fa-th-large me-1"></i> Dashboard
                      </a>
                    </div>
                  </div>
                </div>
              </div>

              <!-- Upload History Table -->
              <div class="upload-main-card p-3" id="uploadHistoryContainer">
                  <div class="import-heading">
                      <h2 class="section-heading">Upload history</h2>
                      <div class="d-flex align-items-center">
                          <span class="badge bg-light text-secondary border" id="uploadHistoryBadge"><?= count($upload_history_logs) ?> recorded</span>
                          <button class="btn btn-outline-danger btn-sm py-0 px-2 ms-2" id="clearAllHistoryBtn" style="font-size: .72rem; <?= empty($upload_history_logs) ? 'display: none;' : '' ?>" onclick="clearAllUploadHistory()" title="Delete all history entries"><i class="fas fa-trash-alt me-1"></i>Clear History</button>
                      </div>
                  </div>
                  <div class="upload-history-scroll" style="overflow-x: auto;">
                      <table class="table history-table mb-0">
                          <thead><tr><th>File</th><th>Category</th><th>User</th><th>Time</th><th>Total</th><th>Inserted</th><th>Skipped</th><th>Failed</th><th class="text-end">Action</th></tr></thead>
                          <tbody id="uploadHistoryTableBody">
                              <?php if (empty($upload_history_logs)): ?>
                              <tr id="emptyHistoryRow"><td colspan="9" class="text-center text-secondary py-3" style="font-size: .78rem;">No recent upload history found.</td></tr>
                              <?php else: ?>
                                  <?php foreach ($upload_history_logs as $log): ?>
                                  <tr class="history-clickable-row" data-id="<?= (int)$log['id'] ?>" data-file-name="<?= htmlspecialchars($log['file_name'], ENT_QUOTES, 'UTF-8') ?>" data-category="<?= htmlspecialchars($log['category'], ENT_QUOTES, 'UTF-8') ?>" data-user="<?= htmlspecialchars($log['uploaded_by'], ENT_QUOTES, 'UTF-8') ?>" data-time="<?= htmlspecialchars($log['upload_time_formatted'], ENT_QUOTES, 'UTF-8') ?>" data-total="<?= (int)$log['total_rows'] ?>" data-inserted="<?= (int)$log['inserted_rows'] ?>" data-skipped="<?= (int)$log['skipped_rows'] ?>" data-failed="<?= (int)$log['failed_rows'] ?>" data-failed-data-available="<?= (int)($log['failed_data_available'] ?? 0) ?>" data-can-download-failed="<?= (int)($log['can_download_failed_data'] ?? 0) ?>">
                                      <td class="text-truncate" style="max-width: 180px;" title="Click to view upload details">
                                          <button type="button" class="history-file-link"><?= htmlspecialchars($log['file_name']) ?></button>
                                      </td>
                                      <td><span class="badge bg-light text-dark border"><?= htmlspecialchars($log['category']) ?></span></td>
                                      <td><?= htmlspecialchars($log['uploaded_by']) ?></td>
                                      <td><?= htmlspecialchars($log['upload_time_formatted']) ?></td>
                                      <td><?= (int)$log['total_rows'] ?></td>
                                      <td class="text-success fw-bold"><?= (int)$log['inserted_rows'] ?></td>
                                      <td class="text-warning"><?= (int)$log['skipped_rows'] ?></td>
                                      <td class="<?= (int)$log['failed_rows'] > 0 ? 'text-danger fw-bold' : 'text-secondary' ?>"><?= (int)$log['failed_rows'] ?></td>
                                      <td class="text-end">
                                          <button class="btn btn-link text-danger p-0 border-0 btn-delete-history" onclick="deleteUploadHistoryItem(<?= (int)$log['id'] ?>)" title="Delete entry" style="font-size: .78rem;"><i class="fas fa-trash-alt"></i></button>
                                      </td>
                                  </tr>
                                  <?php endforeach; ?>
                              <?php endif; ?>
                          </tbody>
                      </table>
                  </div>
              </div>
              <div class="modal fade" id="uploadHistoryDetailModal" tabindex="-1" aria-labelledby="uploadHistoryDetailTitle" aria-hidden="true">
                  <div class="modal-dialog modal-dialog-centered">
                      <div class="modal-content border-0 shadow">
                          <div class="modal-header">
                              <div>
                                  <h5 class="modal-title fw-bold mb-1" id="uploadHistoryDetailTitle">Upload details</h5>
                                  <div class="small text-secondary">Summary of this spreadsheet import</div>
                              </div>
                              <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                          </div>
                          <div class="modal-body">
                              <div class="upload-history-detail-grid">
                                  <div class="upload-history-detail-item"><span class="upload-history-detail-label">File</span><span class="upload-history-detail-value" id="uploadDetailFile">—</span></div>
                                  <div class="upload-history-detail-item"><span class="upload-history-detail-label">Category</span><span class="upload-history-detail-value" id="uploadDetailCategory">—</span></div>
                                  <div class="upload-history-detail-item"><span class="upload-history-detail-label">Uploaded by</span><span class="upload-history-detail-value" id="uploadDetailUser">—</span></div>
                                  <div class="upload-history-detail-item"><span class="upload-history-detail-label">Upload time</span><span class="upload-history-detail-value" id="uploadDetailTime">—</span></div>
                                  <div class="upload-history-detail-item"><span class="upload-history-detail-label">Total rows</span><span class="upload-history-detail-value" id="uploadDetailTotal">0</span></div>
                                  <div class="upload-history-detail-item"><span class="upload-history-detail-label">Inserted</span><span class="upload-history-detail-value text-success" id="uploadDetailInserted">0</span></div>
                                  <div class="upload-history-detail-item"><span class="upload-history-detail-label">Skipped</span><span class="upload-history-detail-value text-warning" id="uploadDetailSkipped">0</span></div>
                                  <div class="upload-history-detail-item"><span class="upload-history-detail-label">Failed</span><span class="upload-history-detail-value text-danger" id="uploadDetailFailed">0</span></div>
                              </div>
                              <div class="alert alert-info small mt-3 mb-0 d-none" id="uploadDetailFailedUnavailable"></div>
                          </div>
                          <div class="modal-footer">
                              <button type="button" class="btn btn-outline-danger btn-sm d-none" id="uploadDetailDownloadFailed"><i class="fas fa-file-excel me-1"></i>Download failed rows</button>
                              <button type="button" class="btn btn-outline-secondary btn-sm" data-bs-dismiss="modal">Close</button>
                          </div>
                      </div>
                  </div>
              </div>
          </div>
      </div>
  </div>
</div>

<script src="js/upload_assignment_preview.js?v=<?= filemtime(__DIR__ . '/js/upload_assignment_preview.js') ?>"></script>
<script>
document.addEventListener('DOMContentLoaded', () => {
    const $ = id => document.getElementById(id);
    const dbCategories = <?= json_encode($db_categories_json, JSON_HEX_TAG | JSON_INVALID_UTF8_SUBSTITUTE) ?>;
    const ledgerBuiltins = <?= json_encode(ledger_builtin_categories(), JSON_HEX_TAG) ?>;
    const ledgerCategoryCsrf = <?= json_encode($is_admin ? ($_SESSION['ledger_category_csrf'] ??= bin2hex(random_bytes(32))) : null) ?>;

    // ── Mode Switcher Logic ──
    const btnModeSingle = $('btnModeSingle');
    const btnModeLedger = $('btnModeLedger');
    const singleContainer = $('singleUploadContainer');
    const ledgerContainer = $('ledgerUploadContainer');

    function switchWorkbook(ledger) {
        btnModeSingle.classList.toggle('active', !ledger);
        btnModeLedger.classList.toggle('active', ledger);
        btnModeSingle.setAttribute('aria-pressed', String(!ledger));
        btnModeLedger.setAttribute('aria-pressed', String(ledger));
        singleContainer.style.display = ledger ? 'none' : 'block';
        ledgerContainer.style.display = ledger ? 'block' : 'none';
    }
    btnModeSingle.addEventListener('click', () => switchWorkbook(false));
    btnModeLedger.addEventListener('click', () => switchWorkbook(true));

    function markStep(id, step) {
        $(id).querySelectorAll('.step-card').forEach((card, index) => {
            card.classList.toggle('active', index + 1 === step);
            card.classList.toggle('completed', index + 1 < step);
            if (index + 1 === step) card.setAttribute('aria-current', 'step');
            else card.removeAttribute('aria-current');
        });
    }

    for (const zone of document.querySelectorAll('.dropzone')) {
        zone.tabIndex = 0;
        zone.setAttribute('role', 'button');
        zone.addEventListener('keydown', event => {
            if (event.key === 'Enter' || event.key === ' ') {
                event.preventDefault();
                zone.click();
            }
        });
    }

    // ── Success Popup Modal & Dynamic History Refresh ──
    function escapeHtml(str) {
        if (str === null || str === undefined) return '';
        return String(str)
            .replace(/&/g, '&amp;')
            .replace(/</g, '&lt;')
            .replace(/>/g, '&gt;')
            .replace(/"/g, '&quot;')
            .replace(/'/g, '&#039;');
    }

    const uploadHistoryBody = $('uploadHistoryTableBody');
    if (uploadHistoryBody) {
        uploadHistoryBody.addEventListener('click', event => {
            if (event.target.closest('.btn-delete-history')) return;
            const row = event.target.closest('.history-clickable-row');
            if (!row) return;
            const details = {
                uploadDetailFile: row.dataset.fileName,
                uploadDetailCategory: row.dataset.category,
                uploadDetailUser: row.dataset.user,
                uploadDetailTime: row.dataset.time,
                uploadDetailTotal: row.dataset.total,
                uploadDetailInserted: row.dataset.inserted,
                uploadDetailSkipped: row.dataset.skipped,
                uploadDetailFailed: row.dataset.failed
            };
            Object.entries(details).forEach(([id, value]) => {
                const field = $(id);
                if (field) field.textContent = value || '—';
            });
            const failedCount = Number(row.dataset.failed) || 0;
            const hasFailedData = row.dataset.failedDataAvailable === '1';
            const canDownloadFailedData = row.dataset.canDownloadFailed === '1';
            const downloadButton = $('uploadDetailDownloadFailed');
            const unavailableMessage = $('uploadDetailFailedUnavailable');
            if (downloadButton) {
                downloadButton.classList.toggle('d-none', failedCount === 0);
                downloadButton.disabled = !hasFailedData || !canDownloadFailedData;
                downloadButton.dataset.historyId = row.dataset.id || '';
                downloadButton.dataset.fileName = row.dataset.fileName || 'Upload';
            }
            if (unavailableMessage) {
                unavailableMessage.textContent = !hasFailedData
                    ? 'Failed row details were not saved for this older upload.'
                    : 'Only the uploader or an administrator can download these failed rows.';
                unavailableMessage.classList.toggle('d-none', failedCount === 0 || (hasFailedData && canDownloadFailedData));
            }
            const modalElement = $('uploadHistoryDetailModal');
            if (modalElement && window.bootstrap?.Modal) {
                const modal = bootstrap.Modal.getInstance(modalElement) || new bootstrap.Modal(modalElement);
                modal.show();
            }
        });
    }

    const uploadDetailDownloadButton = $('uploadDetailDownloadFailed');
    if (uploadDetailDownloadButton) {
        uploadDetailDownloadButton.addEventListener('click', async () => {
            const id = uploadDetailDownloadButton.dataset.historyId;
            if (!id || uploadDetailDownloadButton.disabled) return;
            uploadDetailDownloadButton.disabled = true;
            try {
                const response = await fetch(`upload.php?action=get_upload_failed_rows&id=${encodeURIComponent(id)}`, {
                    headers: {'Accept': 'application/json'}
                });
                const result = await response.json();
                if (!response.ok || result.status !== 'success' || !Array.isArray(result.records) || !result.records.length) {
                    throw new Error(result.message || 'Failed rows are not available for download.');
                }
                const fileBase = (uploadDetailDownloadButton.dataset.fileName || 'Upload')
                    .replace(/\.[^/.]+$/, '')
                    .replace(/[<>:"/\\|?*]+/g, '_')
                    .slice(0, 100) || 'Upload';
                downloadFailedRows(result.records, `${fileBase}_Failed_Rows.xlsx`);
            } catch (error) {
                alert(error.message || 'Could not download failed rows.');
            } finally {
                uploadDetailDownloadButton.disabled = false;
            }
        });
    }

    async function refreshUploadHistoryTable() {
        try {
            const res = await fetch('upload.php?action=get_upload_history');
            const data = await res.json();
            if (data.status === 'success' && Array.isArray(data.history)) {
                const tbody = $('uploadHistoryTableBody');
                const badge = $('uploadHistoryBadge');
                const clearBtn = $('clearAllHistoryBtn');
                if (badge) badge.textContent = `${data.history.length} recorded`;
                if (clearBtn) clearBtn.style.display = data.history.length > 0 ? 'inline-block' : 'none';
                if (!tbody) return;
                if (data.history.length === 0) {
                    tbody.innerHTML = '<tr id="emptyHistoryRow"><td colspan="9" class="text-center text-secondary py-3" style="font-size: .78rem;">No recent upload history found.</td></tr>';
                } else {
                    tbody.innerHTML = data.history.map(log => `
                        <tr class="history-clickable-row" data-id="${parseInt(log.id) || 0}" data-file-name="${escapeHtml(log.file_name)}" data-category="${escapeHtml(log.category)}" data-user="${escapeHtml(log.uploaded_by)}" data-time="${escapeHtml(log.upload_time_formatted)}" data-total="${parseInt(log.total_rows) || 0}" data-inserted="${parseInt(log.inserted_rows) || 0}" data-skipped="${parseInt(log.skipped_rows) || 0}" data-failed="${parseInt(log.failed_rows) || 0}" data-failed-data-available="${parseInt(log.failed_data_available) || 0}" data-can-download-failed="${parseInt(log.can_download_failed_data) || 0}">
                            <td class="text-truncate" style="max-width: 180px;" title="Click to view upload details">
                                <button type="button" class="history-file-link">${escapeHtml(log.file_name)}</button>
                            </td>
                            <td><span class="badge bg-light text-dark border">${escapeHtml(log.category)}</span></td>
                            <td>${escapeHtml(log.uploaded_by)}</td>
                            <td>${escapeHtml(log.upload_time_formatted)}</td>
                            <td>${parseInt(log.total_rows) || 0}</td>
                            <td class="text-success fw-bold">${parseInt(log.inserted_rows) || 0}</td>
                            <td class="text-warning">${parseInt(log.skipped_rows) || 0}</td>
                            <td class="${(parseInt(log.failed_rows) || 0) > 0 ? 'text-danger fw-bold' : 'text-secondary'}">${parseInt(log.failed_rows) || 0}</td>
                            <td class="text-end">
                                <button class="btn btn-link text-danger p-0 border-0 btn-delete-history" onclick="deleteUploadHistoryItem(${log.id})" title="Delete entry" style="font-size: .78rem;"><i class="fas fa-trash-alt"></i></button>
                            </td>
                        </tr>
                    `).join('');
                }
            }
        } catch (e) {
            console.error('Failed to refresh upload history:', e);
        }
    }

    window.deleteUploadHistoryItem = async function(id) {
        if (!confirm('Are you sure you want to delete this history entry?')) return;
        try {
            const res = await fetch('upload.php?action=delete_upload_history_item', {
                method: 'POST',
                headers: { 'Content-Type': 'application/json' },
                body: JSON.stringify({ id: id })
            });
            const data = await res.json();
            if (data.status === 'success') {
                refreshUploadHistoryTable();
            } else {
                alert('Failed to delete entry: ' + (data.message || 'Unknown error'));
            }
        } catch (e) {
            console.error('Error deleting history item:', e);
            alert('An error occurred while deleting the history entry.');
        }
    };

    window.clearAllUploadHistory = async function() {
        if (!confirm('Are you sure you want to delete ALL upload history entries?')) return;
        try {
            const res = await fetch('upload.php?action=clear_upload_history', {
                method: 'POST'
            });
            const data = await res.json();
            if (data.status === 'success') {
                refreshUploadHistoryTable();
            } else {
                alert('Failed to clear history: ' + (data.message || 'Unknown error'));
            }
        } catch (e) {
            console.error('Error clearing upload history:', e);
            alert('An error occurred while clearing upload history.');
        }
    };

    function showSuccessModal(config) {
        const modalEl = document.getElementById('uploadSuccessModal');
        if (!modalEl) return;

        if ($('uploadSuccessModalTitle')) $('uploadSuccessModalTitle').textContent = config.title || 'Upload Successful!';
        if ($('uploadSuccessModalSubtitle')) $('uploadSuccessModalSubtitle').textContent = config.subtitle || 'Your asset spreadsheet records have been successfully saved.';
        if ($('modalFileName')) $('modalFileName').textContent = config.fileName || '-';
        if ($('modalCategory')) $('modalCategory').textContent = config.category || '-';
        if ($('modalTotalRows')) $('modalTotalRows').textContent = config.total || 0;
        if ($('modalInsertedRows')) $('modalInsertedRows').textContent = config.inserted || 0;
        if ($('modalSkippedRows')) $('modalSkippedRows').textContent = config.skipped || 0;
        if ($('modalFailedRows')) $('modalFailedRows').textContent = config.failed || 0;

        const autoRecovAlert = $('modalAutoRecoveredAlert');
        const autoRecovText = $('modalAutoRecoveredText');
        if (autoRecovAlert && autoRecovText) {
            const rc = config.autoRecovered || 0;
            if (rc > 0) {
                autoRecovText.textContent = `${rc} allocation detail(s) automatically restored from employee directory.`;
                autoRecovAlert.classList.remove('d-none');
            } else {
                autoRecovAlert.classList.add('d-none');
            }
        }

        // Some rows failed: say so and offer the failed-rows file right here.
        const failedCount = config.failed || 0;
        if (failedCount > 0 && $('uploadSuccessModalTitle')) {
            $('uploadSuccessModalTitle').textContent = `Upload finished: ${failedCount} row(s) failed`;
            $('uploadSuccessModalSubtitle').textContent = 'Failed rows were not saved. Download them, fix the employee details to match Manage Employees, and upload again.';
        }
        const btnDownloadFailed = $('modalBtnDownloadFailed');
        if (btnDownloadFailed) {
            btnDownloadFailed.classList.toggle('d-none', failedCount === 0);
            btnDownloadFailed.onclick = () => $(config.mode === 'ledger' ? 'btnDownloadLedgerErrors' : 'btnDownloadErrors')?.click();
        }

        const btnUploadAnother = $('modalBtnUploadAnother');
        if (btnUploadAnother) {
            btnUploadAnother.onclick = () => {
                const modalObj = bootstrap.Modal.getInstance(modalEl) || new bootstrap.Modal(modalEl);
                modalObj.hide();
                if (config.mode === 'ledger') {
                    const rBtn = $('btnResetLedger');
                    if (rBtn) rBtn.click();
                } else {
                    const rBtn = $('btnReset');
                    if (rBtn) rBtn.click();
                }
            };
        }

        const modalObj = bootstrap.Modal.getInstance(modalEl) || new bootstrap.Modal(modalEl);
        modalObj.show();
    }

    // ── Normalization Utilities ──
    function isPlaceholder(v) {
        const t = String(v || '').trim().toUpperCase();
        if (['', '-', '--', '---', 'N/A', 'NA', 'NULL', 'NONE', '0', '00', '000', '0000', '0000-00-00', '000-00-00', '00-00-0000', '0/0/0', '00/00/0000'].includes(t)) {
            return true;
        }
        if (/^[0\-\/\.\s]+$/.test(t)) {
            return true;
        }
        return false;
    }

    function isMeaningfulDataRow(rd, headers) {
        if (!rd || rd.length === 0) return false;
        for (let cIdx = 0; cIdx < rd.length; cIdx++) {
            const hName = String(headers[cIdx] || '').toLowerCase().trim();
            if (['company code', 'company', 'sl', 'sl no', 'sl no.', 'serial no', 'serial no.', 'unique code', 'purbani serial number', 'purbani serial no.'].includes(hName)) {
                continue;
            }
            const cellVal = String(rd[cIdx] || '').trim();
            if (cellVal !== '' && !isPlaceholder(cellVal) && !cellVal.startsWith('=COUNTIF')) {
                return true;
            }
        }
        return false;
    }

    function normalize(s) {
        s = String(s || '').toLowerCase().replace(/[^a-z0-9]/g, '');
        const aliases = {
            'serialnumber': 'prdserialnumber',
            'prdserial': 'prdserialnumber',
            'prdserialnumber': 'prdserialnumber',
            'productserialnumber': 'prdserialnumber',
            'productserialno': 'prdserialnumber',
            'productserial': 'prdserialnumber',
            'deviceserialnumber': 'prdserialnumber',
            'hardwareserialnumber': 'prdserialnumber',
            'mfgserialnumber': 'prdserialnumber',
            'manufacturerserialnumber': 'prdserialnumber',
            'pridserialnumber': 'prdserialnumber',
            'purbaniserialno': 'purbaniserialnumber',
            'purbaniserialnumber': 'purbaniserialnumber',
            'purbanitag': 'purbaniserialnumber',
            'assettag': 'purbaniserialnumber',
            'printertag': 'purbaniserialnumber',
            'laptoptag': 'purbaniserialnumber',
            'servertag': 'purbaniserialnumber',
            'company': 'companycode',
            'companycode': 'companycode',
            'uniquecode': 'uniquecode',
            'serialno': 'serialno',
            'sl': 'serialno',
            'slno': 'serialno',
            'itemname': 'itemname',
            'brandmodel': 'brandmodel',
            'brand': 'brandmodel',
            'model': 'brandmodel',
            'printermodel': 'brandmodel',
            'devicemodel': 'brandmodel',
            'specification': 'specification',
            'specs': 'specification',
            'usedfor': 'usedfor',
            'processor': 'processor',
            'processorr': 'processor',
            'cpu': 'processor',
            'motherboard': 'motherboard',
            'ramgb': 'ram',
            'ram': 'ram',
            'memory': 'ram',
            'm2nvme': 'nv',
            'nvme': 'nv',
            'm2': 'nv',
            'm2ssd': 'nv',
            'nv': 'nv',
            'ssd': 'ssd',
            'hdd': 'hdd',
            'harddisk': 'hdd',
            'displaysizeinch': 'displaysize',
            'displaysize': 'displaysize',
            'screensize': 'displaysize',
            'installedlocation': 'installedlocation',
            'installationlocation': 'installedlocation',
            'location': 'installedlocation',
            'purchasedate': 'purchasedate',
            'purchaseddate': 'purchasedate',
            'dateofpurchase': 'purchasedate',
            'purchasefromvendor': 'purchasefromvendor',
            'purchasedfromvendor': 'purchasefromvendor',
            'purchasefrom': 'purchasefromvendor',
            'purchasedfrom': 'purchasefromvendor',
            'vendor': 'purchasefromvendor',
            'supplier': 'purchasefromvendor',
            'replacementwarranty': 'warrantyperiod',
            'servicewarranty': 'warrantyperiod',
            'warrantyperiod': 'warrantyperiod',
            'warranty': 'warrantyperiod',
            'presentcondition': 'presentcondition',
            'presentconditon': 'presentcondition',
            'condition': 'presentcondition',
            'itemcondition': 'presentcondition',
            'status': 'presentcondition',
            'comments': 'comments',
            'comment': 'comments',
            'remarks': 'comments',
            'remark': 'comments',
            'recycleddamaged': 'comments',
            'existinguser': 'existinguser',
            'existingusername': 'existinguser',
            'existingusersname': 'existinguser',
            'user': 'existinguser',
            'username': 'existinguser',
            'currentuser': 'existinguser',
            'existinguserid': 'existinguserid',
            'existingusersid': 'existinguserid',
            'existinguserids': 'existinguserid',
            'existingempolyeeid': 'existinguserid',
            'empid': 'existinguserid',
            'employeeid': 'existinguserid',
            'userempid': 'existinguserid',
            'existinguserdesignation': 'existinguserdesignation',
            'existingusersdesignation': 'existinguserdesignation',
            'userdesignation': 'existinguserdesignation',
            'designation': 'existinguserdesignation',
            'existinguserdept': 'existingdept',
            'existingusersdept': 'existingdept',
            'existinguserdepartment': 'existingdept',
            'existingdept': 'existingdept',
            'userdept': 'existingdept',
            'department': 'existingdept',
            'dept': 'existingdept',
            'assigneddepartment': 'existingdept',
            'assigneddept': 'existingdept',
            'existingusercompany': 'existingcompany',
            'existinguserscompany': 'existingcompany',
            'existingcompany': 'existingcompany',
            'usercompany': 'existingcompany',
            'existingsection': 'existingsection',
            'existingusersection': 'existingsection',
            'existinguserssection': 'existingsection',
            'section': 'existingsection',
            'usersection': 'existingsection',
            'assignedsection': 'existingsection',
            'purchaseforuser': 'purchasedforuser',
            'purchasedforuser': 'purchasedforuser',
            'purchasefor': 'purchasedforuser',
            'assignedto': 'purchasedforuser',
            'purchaseforuserid': 'purchasedforuserid',
            'purchaseforuserdesignation': 'purchasedforuserdesignation',
            'purchasedforuserdesignation': 'purchasedforuserdesignation',
            'purchasedforusersdesignation': 'purchasedforuserdesignation',
            'purchasedforuserdesig': 'purchasedforuserdesignation',
            'purchasedforusersdesig': 'purchasedforuserdesignation',
            'purchaseforuserdepartment': 'purchasedfordept',
            'purchasedforuserdept': 'purchasedfordept',
            'purchasedfordept': 'purchasedfordept',
            'purchasedforusersection': 'purchasedforusersection',
            'purchasedusersection': 'purchasedforusersection',
            'purchasedusercompany': 'purchasedforusercompany',
            'purchaseduserscompany': 'purchasedforusercompany',
            'purchasedforusercompany': 'purchasedforusercompany',
            'printertype': 'type',
            'type': 'type',
            'colorbw': 'colorbw',
            'colororblackandwhite': 'colorbw',
            'tonercartiage': 'tonercartiage',
            'tonercartridge': 'tonercartiage',
            'toner': 'tonercartiage',
            'cartridge': 'tonercartiage',
            'mode': 'mode',
            'quantity': 'quantity',
            'qty': 'quantity',
            'assigndate': 'assigndate',
            'assigneddate': 'assigndate',
            'harddisk': 'hdd',
            'harddiskdrive': 'hdd',
            'info': 'comments'
        };
        return aliases[s] || s;
    }

    function ledgerCategoryKey(name) {
        return String(name).toLowerCase().replace(/[^a-z0-9]/g, '');
    }

    function matchSheetToCategory(sheetName, parsed) {
        const title = sheetName.trim();
        const key = ledgerCategoryKey(title);
        if (!key || /^(sheet\d+|recyclebin|systeminfo)$/.test(key)
            || ['donottouch', 'donttouch', 'backup', 'summary'].some(word => key.includes(word))) return null;

        const slug = title.toLowerCase().replace(/[^a-z0-9]+/g, '-').replace(/^-|-$/g, '');
        const builtin = Object.entries(ledgerBuiltins).find(([id, [name, , , aliases = []]]) =>
            [id, name, ...aliases].some(alias => ledgerCategoryKey(alias) === key));
        const canonicalSlug = builtin?.[0] || slug;
        const existing = dbCategories.filter(cat =>
            [cat.slug, cat.name].some(value => [key, ledgerCategoryKey(canonicalSlug)].includes(ledgerCategoryKey(value))));
        if (existing.length > 1) return null;
        if (existing.length === 1) return {slug: existing[0].slug, name: existing[0].name};
        if (key === 'scrap' || key === 'scrab') return {slug: 'scrap', name: 'Scrap'};
        if (builtin) {
            const [name, prefix] = builtin[1];
            return {slug: canonicalSlug, name, prefix, missing: true, builtin: true};
        }

        const headers = parsed.headers.map(normalize);
        if (!headers.some(header => ['brandmodel', 'prdserialnumber', 'purbaniserialnumber'].includes(header))) return null;
        const prefixes = new Set();
        for (const row of parsed.rows) {
            for (const [header, value] of Object.entries(row)) {
                const field = normalize(header);
                if (field === 'uniquecode' && /^[a-z0-9]{1,12}$/i.test(value) && !isPlaceholder(value)) {
                    prefixes.add(value.toUpperCase());
                }
                if (field === 'purbaniserialnumber') {
                    const tag = value.match(/^[a-z0-9]+-([a-z0-9]{1,12})-\d+$/i);
                    if (tag) prefixes.add(tag[1].toUpperCase());
                }
            }
        }
        return {slug, name: title, prefix: prefixes.size === 1 ? [...prefixes][0] : '', missing: true, builtin: false};
    }
    // Category Icon Helper
    function getCategoryIcon(slug) {
        const s = String(slug || '').toLowerCase();
        if (s.includes('laptop')) return 'fas fa-laptop text-primary';
        if (s.includes('desktop')) return 'fas fa-desktop text-success';
        if (s.includes('server')) return 'fas fa-server text-purple';
        if (s.includes('printer')) return 'fas fa-print text-warning';
        if (s.includes('scan')) return 'fas fa-qrcode text-info';
        if (s.includes('switch')) return 'fas fa-network-wired text-primary';
        if (s.includes('router') || s.includes('ap')) return 'fas fa-wifi text-info';
        if (s.includes('cctv')) return 'fas fa-video text-danger';
        if (s.includes('dvr') || s.includes('nvr')) return 'fas fa-compact-disc text-secondary';
        if (s.includes('photo')) return 'fas fa-copy text-secondary';
        if (s.includes('proj')) return 'fas fa-film text-warning';
        if (s.includes('pabx') || s.includes('phone')) return 'fas fa-phone text-primary';
        if (s.includes('attend')) return 'fas fa-fingerprint text-info';
        if (s.includes('scrap')) return 'fas fa-recycle text-danger';
        return 'fas fa-box text-secondary';
    }

    // =========================================================
    // SECTION 1: SINGLE CATEGORY BULK IMPORT LOGIC
    // =========================================================
    let selectedCompany = '';
    let selectedCategory = '';
    let activeColumns = [];
    let workbook = null;
    let file = null;
    let parsedHeaders = [];
    let parsedRows = [];
    let mappedCols = [];
    let failedRowsExportData = [];
    let singleSheetName = 'Failed Rows';

    function describeAssignmentRow(row) {
        const cells = Object.fromEntries(Object.entries(row).map(([header, value]) => [normalize(header), value]));
        const department = cells[normalize('existing_dept')];
        const section = cells[normalize('existing_section')];
        return {
            asset: [cells[normalize('purbani_serial_number')] || cells[normalize('prd_serial_number')],
                cells[normalize('item_name')] || cells[normalize('brand_model')]].filter(Boolean).join(' · '),
            employee: [cells[normalize('existing_user')], cells[normalize('existing_user_id')]].filter(Boolean).join(' · '),
            departmentSection: [department, section].filter(Boolean).join(' / ')
        };
    }

    function prepareAssignmentRows(rows, columns) {
        const sendable = columns.filter(column => column.db && column.type !== 'protected');
        return rows.map(row => Object.fromEntries(sendable.map(column => [column.db, row[column.excel] ?? ''])));
    }

    function prepareSingleAssignmentRows(rows, choices) {
        return prepareAssignmentRows(rows, mappedCols).map((row, index) => {
            if (!['auto', 'ledger_department'].includes(choices[index]?.type)) return row;
            for (const column of mappedCols.filter(mapping => !mapping.db)) {
                const field = normalize(column.excel);
                if (!['existingdept', 'existingsection'].includes(field)) continue;
                const alreadyMapped = Object.keys(row).some(key => normalize(key) === field);
                if (!alreadyMapped) row[field === 'existingdept' ? 'existing_dept' : 'existing_section'] = rows[index][column.excel] ?? '';
            }
            return row;
        });
    }

    function mapLedgerColumns(headers, columns) {
        return headers.map(header => {
            const normalized = normalize(header);
            let match = columns.find(column => normalize(column.name) === normalized || normalize(column.label) === normalized);
            const compact = header.toLowerCase().replace(/[^a-z0-9]/g, '');
            if (!match && compact !== 'serialno' && compact.includes('serial')) {
                match = columns.find(column => column.name === 'prd_serial_number');
            }
            if (match) return {excel: header, db: match.name, type: match.type};
            const key = header.toLowerCase().replace(/[^a-z0-9_]/g, '_').replace(/^_+|_+$/g, '');
            return {excel: header, db: key === 'id' ? null : key};
        });
    }

    function exportValidationFailures(records) {
        downloadFailedRows(records, 'Validation_Failed_Rows.xlsx');
    }
    $('singleAssignments').addEventListener('rowcorrected', buildPreview);
    const singleAssignments = createUploadAssignmentPreview($('singleAssignments'), describeAssignmentRow,
        (group, rows) => prepareSingleAssignmentRows(rows, singleAssignments.assignments(rows)), exportValidationFailures);
    const ledgerAssignments = createUploadAssignmentPreview($('ledgerAssignments'), describeAssignmentRow, async (group, rows) => {
        const response = group.missing ? null : await fetch(`upload.php?action=get_columns&category=${encodeURIComponent(group.category)}`);
        const data = response ? await response.json() : null;
        if (response && data.status !== 'success') throw new Error(data.message || 'Could not load category fields.');
        return prepareAssignmentRows(rows, mapLedgerColumns(group.headers, data?.columns ?? []));
    }, exportValidationFailures);

    const selCompany = $('selCompany');
    const selCategory = $('selCategory');
    const fileInput = $('fileInput');
    const dropzone = $('uploadDropzone');
    const fileInfo = $('fileInfo');

    function showStep(step) {
        document.querySelectorAll('[id^="step"]').forEach(el => { if (el.id.match(/^step\d+Content$/)) el.style.display = 'none'; });
        markStep('stepIndicators', step);
        const map = {1: 'step1Content', 2: 'step2Content', 3: 'step3Content'};
        const el = $(map[step]);
        if (el) el.style.display = 'block';
    }
    showStep(1);

    const btnDownloadTemplate = $('btnDownloadTemplate');
    if (btnDownloadTemplate) {
        btnDownloadTemplate.addEventListener('click', async () => {
            const cat = selCategory.value;
            const comp = selCompany.value || 'HO';
            if (!cat) { alert('Please select a category first.'); return; }
            try {
                const res = await fetch(`upload.php?action=get_columns&category=${encodeURIComponent(cat)}`);
                const data = await res.json();
                if (data.status !== 'success') { alert('Failed to load columns: ' + data.message); return; }
                const userCols = data.columns.filter(c => c.type === 'user_editable');
                const headers = userCols.map(c => c.label);
                const sampleRow = userCols.map(c => {
                    const n = c.name.toLowerCase();
                    if (n.includes('company')) return comp;
                    if (n.includes('brand') || n.includes('model')) return 'Dell / HP';
                    if (n.includes('serial') || n.includes('prd')) return 'SN-12345';
                    if (n.includes('date')) return '2026-08-01';
                    return 'Sample Data';
                });
                const wb = XLSX.utils.book_new();
                const ws = XLSX.utils.aoa_to_sheet([headers, sampleRow]);
                XLSX.utils.book_append_sheet(wb, ws, "Template");
                XLSX.writeFile(wb, `${comp}_${cat}_Bulk_Template.xlsx`);
            } catch (err) { alert('Error generating template: ' + err.message); }
        });
    }

    function resetSingleFileState() {
        workbook = null;
        file = null;
        parsedHeaders = [];
        parsedRows = [];
        mappedCols = [];
        failedRowsExportData = [];
        singleSheetName = 'Failed Rows';
        fileInput.value = '';
        $('fileName').textContent = '-';
        $('fileRows').textContent = '-';
        $('fileCols').textContent = '-';
        fileInfo.classList.add('d-none');
        $('singleSheetRow')?.classList.add('d-none');
        if ($('singleSheetSelect')) $('singleSheetSelect').innerHTML = '';
        const mismatchEl = $('singleCategoryMismatchAlert');
        if (mismatchEl) { mismatchEl.classList.add('d-none'); mismatchEl.innerHTML = ''; }
        $('btnStep2Next').disabled = true;
        $('importProgress').classList.add('d-none');
        $('importResult').classList.add('d-none');
        $('importErrorDetails').classList.add('d-none');
    }

    function detectCategoryFromLabel(text) {
        const norm = normalize(text || '');
        if (!norm) return null;
        const candidates = dbCategories.map(c => ({
            slug: String(c.slug || '').toLowerCase().replace(/-/g, '_'),
            name: String(c.name || ''),
        }));
        for (const c of candidates) {
            const slugNorm = normalize(c.slug);
            const nameNorm = normalize(c.name);
            if ((slugNorm && norm.includes(slugNorm)) || (nameNorm && norm.includes(nameNorm))) {
                return c;
            }
        }
        return null;
    }

    function pickBestSingleSheet(sheetNames) {
        if (!sheetNames || !sheetNames.length) return '';
        if (sheetNames.length === 1) return sheetNames[0];
        const targetSlugNorm = normalize(selectedCategory);
        const targetLabelNorm = normalize(selCategory.selectedOptions[0]?.textContent || '');
        const exact = sheetNames.find(name => {
            const n = normalize(name);
            return n === targetSlugNorm || (targetLabelNorm && n === targetLabelNorm);
        });
        if (exact) return exact;
        const partial = sheetNames.find(name => {
            const n = normalize(name);
            return (targetSlugNorm && n.includes(targetSlugNorm)) || (targetLabelNorm && n.includes(targetLabelNorm));
        });
        return partial || sheetNames[0];
    }

    function parseSingleSheet(wb, f, sheetName) {
        const ws = wb.Sheets[sheetName];
        if (!ws) {
            resetSingleFileState();
            alert('Selected worksheet could not be read.');
            return false;
        }
        const json = XLSX.utils.sheet_to_json(ws, {header: 1, raw: false});
        if (!json || json.length < 2) {
            parsedHeaders = [];
            parsedRows = [];
            mappedCols = [];
            $('fileRows').textContent = '0';
            $('fileCols').textContent = '0';
            $('btnStep2Next').disabled = true;
            alert(`Sheet "${sheetName}" has no data rows.`);
            return false;
        }

        const parsed = detectHeaderRowAndRows(json);
        if (parsed.rows.length === 0) {
            parsedHeaders = [];
            parsedRows = [];
            mappedCols = [];
            $('fileRows').textContent = '0';
            $('fileCols').textContent = String(parsed.headers.length);
            $('btnStep2Next').disabled = true;
            alert(`No meaningful asset data rows found in sheet "${sheetName}".`);
            return false;
        }

        const headers = parsed.headers;
        const rows = parsed.rows;

        workbook = wb; file = f; singleSheetName = sheetName; parsedHeaders = headers; parsedRows = rows;
        let knownSchemaMatches = 0;
        mappedCols = headers.map(h => {
            const n = normalize(h);
            let match = activeColumns.find(c => normalize(c.name) === n || normalize(c.label) === n);
            if (!match) {
                const hn = h.toLowerCase().replace(/[^a-z0-9]/g, '');
                if (hn !== 'serialno' && hn.indexOf('serial') !== -1) {
                    match = activeColumns.find(c => c.name === 'prd_serial_number');
                }
            }
            if (match) {
                if (match.type === 'user_editable') knownSchemaMatches++;
                return {excel: h, db: match.name, label: match.label, type: match.type};
            }
            const cleanKey = h.toLowerCase().replace(/[^a-z0-9_]/g, '_').replace(/^_+|_+$/g, '');
            if (cleanKey && cleanKey !== 'id') {
                return {excel: h, db: cleanKey, label: h, type: 'user_editable'};
            }
            return {excel: h, db: null, label: null, type: 'unknown'};
        });

        $('fileName').textContent = f.name;
        $('fileRows').textContent = rows.length;
        $('fileCols').textContent = headers.length;
        fileInfo.classList.remove('d-none');
        $('btnStep2Next').disabled = false;

        // Warn if the filename or sheet name appears to belong to another category, or no schema columns matched.
        const mismatchEl = $('singleCategoryMismatchAlert');
        if (mismatchEl) {
            const warnings = [];
            const selectedLabel = selCategory.selectedOptions[0]?.textContent.trim() || selectedCategory;
            const fileDetected = detectCategoryFromLabel(f.name);
            const sheetDetected = wb.SheetNames.length > 1 ? detectCategoryFromLabel(sheetName) : null;
            if (fileDetected && fileDetected.slug !== selectedCategory) {
                warnings.push(`The file name looks like <strong>${escapeHtml(fileDetected.name)}</strong>, but you selected <strong>${escapeHtml(selectedLabel)}</strong>.`);
            }
            if (sheetDetected && sheetDetected.slug !== selectedCategory) {
                warnings.push(`The selected sheet (<strong>${escapeHtml(sheetName)}</strong>) looks like <strong>${escapeHtml(sheetDetected.name)}</strong>, not <strong>${escapeHtml(selectedLabel)}</strong>. Choose the right sheet above or go Back to change category.`);
            } else if (wb.SheetNames.length > 1 && !sheetDetected) {
                warnings.push(`This workbook has <strong>${wb.SheetNames.length} sheets</strong>. Confirm that sheet <strong>${escapeHtml(sheetName)}</strong> is the right one for <strong>${escapeHtml(selectedLabel)}</strong> (or use Master Ledger mode for multi-sheet workbooks).`);
            }
            if (knownSchemaMatches === 0) {
                warnings.push(`None of the columns in this file matched the standard <strong>${escapeHtml(selectedLabel)}</strong> fields. Double-check that you uploaded the right file.`);
            }
            if (warnings.length) {
                mismatchEl.innerHTML = `<i class="fas fa-exclamation-triangle me-1"></i> ${warnings.join(' ')}`;
                mismatchEl.classList.remove('d-none');
            } else {
                mismatchEl.classList.add('d-none');
                mismatchEl.innerHTML = '';
            }
        }
        return true;
    }

    selCompany.addEventListener('change', resetSingleFileState);
    selCategory.addEventListener('change', resetSingleFileState);
    $('btnClearSingleFile')?.addEventListener('click', resetSingleFileState);
    $('singleSheetSelect')?.addEventListener('change', e => {
        if (workbook && file && e.target.value) {
            parseSingleSheet(workbook, file, e.target.value);
        }
    });

    $('btnStep1Next').addEventListener('click', async () => {
        const nextCompany = selCompany.value;
        const nextCategory = selCategory.value;
        if (!nextCompany) { alert('Select a company.'); return; }
        if (!nextCategory) { alert('Select a category.'); return; }
        if (nextCompany !== selectedCompany || nextCategory !== selectedCategory) {
            resetSingleFileState();
        }
        selectedCompany = nextCompany;
        selectedCategory = nextCategory;
        try {
            const res = await fetch(`upload.php?action=get_columns&category=${encodeURIComponent(selectedCategory)}`);
            const data = await res.json();
            if (data.status !== 'success') { alert('Failed to load schema: ' + data.message); return; }
            activeColumns = data.columns;
            showStep(2);
        } catch (err) { alert('Failed to load schema: ' + err.message); }
    });

    fileInput.addEventListener('click', e => e.stopPropagation());
    dropzone.addEventListener('click', e => {
        if (e.target === fileInput) return;
        fileInput.value = '';
        fileInput.click();
    });
    dropzone.addEventListener('dragover', e => { e.preventDefault(); dropzone.classList.add('dragover'); });
    dropzone.addEventListener('dragleave', () => dropzone.classList.remove('dragover'));
    dropzone.addEventListener('drop', e => { e.preventDefault(); dropzone.classList.remove('dragover'); if (e.dataTransfer.files.length) processFile(e.dataTransfer.files[0]); });
    fileInput.addEventListener('change', e => {
        const picked = e.target.files && e.target.files[0];
        if (picked) {
            processFile(picked);
        }
    });

    function processFile(f) {
        if (!f.name.match(/\.(xlsx|xls)$/i)) {
            resetSingleFileState();
            alert('Only .xlsx and .xls files are supported.');
            return;
        }
        resetSingleFileState();
        const reader = new FileReader();
        reader.onload = function(e) {
            try {
                const wb = XLSX.read(new Uint8Array(e.target.result), {type: 'array', cellFormula: true, cellNF: true});
                if (!wb.SheetNames || !wb.SheetNames.length) {
                    resetSingleFileState();
                    alert('This Excel workbook contains no sheets.');
                    return;
                }
                const bestSheet = pickBestSingleSheet(wb.SheetNames);
                const sheetRow = $('singleSheetRow');
                const sheetSelect = $('singleSheetSelect');
                if (sheetSelect && sheetRow) {
                    sheetSelect.innerHTML = '';
                    wb.SheetNames.forEach(name => {
                        const opt = document.createElement('option');
                        opt.value = name;
                        opt.textContent = name;
                        if (name === bestSheet) opt.selected = true;
                        sheetSelect.appendChild(opt);
                    });
                    sheetRow.classList.toggle('d-none', wb.SheetNames.length <= 1);
                }
                workbook = wb;
                file = f;
                $('fileName').textContent = f.name;
                fileInfo.classList.remove('d-none');
                parseSingleSheet(wb, f, bestSheet);
            } catch (err) {
                resetSingleFileState();
                alert('File parse error: ' + err.message);
            }
        };
        reader.readAsArrayBuffer(f);
    }

    $('btnStep2Back').addEventListener('click', () => showStep(1));
    $('btnStep2Next').addEventListener('click', () => { buildPreview(); showStep(3); });

    function buildPreview() {
        const mb = $('mappingBody'); mb.innerHTML = '';
        let mapped = 0, unmapped = 0, sys = 0;
        mappedCols.forEach((m, idx) => {
            const tr = document.createElement('tr');
            let statusBadge = '', cls = '';
            if (m.type === 'unknown' || !m.db) { statusBadge = '<span class="badge bg-danger" style="font-size:.68rem;">Ignored</span>'; cls = 'col-unmapped'; unmapped++; }
            else if (m.type === 'user_editable') { statusBadge = '<span class="badge bg-success" style="font-size:.68rem;">Mapped</span>'; cls = 'col-mapped'; mapped++; }
            else { statusBadge = `<span class="badge bg-primary" style="font-size:.68rem;">Auto</span>`; cls = 'col-sys'; sys++; }
            tr.className = cls;

            let selectHtml = `<select class="form-select form-select-sm map-select" data-idx="${idx}" style="font-size: .74rem; height: 28px; padding: 2px 6px;"><option value="">— Ignore —</option><optgroup label="Editable Fields">`;
            activeColumns.filter(c => c.type === 'user_editable').forEach(c => {
                const isSelected = (m.db === c.name) ? 'selected' : '';
                selectHtml += `<option value="${c.name}" ${isSelected}>${c.label}</option>`;
            });
            selectHtml += `</optgroup><optgroup label="Auto Fields">`;
            activeColumns.filter(c => c.type !== 'user_editable').forEach(c => {
                const isSelected = (m.db === c.name) ? 'selected' : '';
                selectHtml += `<option value="${c.name}" ${isSelected}>${c.label} [auto]</option>`;
            });
            selectHtml += `</optgroup></select>`;

            tr.innerHTML = `<td><strong>${escapeHtml(m.excel)}</strong></td><td>${selectHtml}</td><td>${statusBadge}</td>`;
            mb.appendChild(tr);
        });

        mb.querySelectorAll('.map-select').forEach(sel => {
            sel.addEventListener('change', e => {
                const idx = parseInt(e.target.dataset.idx);
                const chosenDb = e.target.value;
                if (!chosenDb) { mappedCols[idx].db = null; mappedCols[idx].label = null; mappedCols[idx].type = 'unknown'; }
                else {
                    const colObj = activeColumns.find(c => c.name === chosenDb);
                    if (colObj) { mappedCols[idx].db = colObj.name; mappedCols[idx].label = colObj.label; mappedCols[idx].type = colObj.type; }
                }
                buildPreview();
            });
        });

        $('colMappedCount').textContent = mapped;
        $('colUnmappedCount').textContent = unmapped;
        $('colSysCount').textContent = sys;

        const sendableCols = mappedCols.filter(m => m.db && m.type !== 'protected');
        const thead = $('dataPreviewHead'); thead.innerHTML = '<tr>' + (sendableCols.length ? sendableCols.map(m => `<th>${escapeHtml(m.label || m.db)}</th>`).join('') : '<th class="text-danger">No columns mapped</th>') + '</tr>';
        const tbody = $('dataPreviewBody'); tbody.innerHTML = '';
        parsedRows.slice(0, 8).forEach(row => {
            const tr = document.createElement('tr');
            tr.innerHTML = sendableCols.length ? sendableCols.map(m => `<td>${escapeHtml(row[m.excel] ?? '')}</td>`).join('') : '<td class="text-secondary">—</td>';
            tbody.appendChild(tr);
        });

        $('statTotal').textContent = parsedRows.length;
        $('statMapped').textContent = mapped;
        $('statUnmapped').textContent = unmapped;
        singleAssignments.setGroups(selectedCompany, [{sheetName: singleSheetName, category: selectedCategory,
            headers: parsedHeaders, categoryLabel: selCategory.selectedOptions[0]?.textContent.trim() || selectedCategory, rows: parsedRows}]);
        $('btnImport').disabled = (mapped === 0 || parsedRows.length === 0);
    }

    $('btnStep3Back').addEventListener('click', () => showStep(2));

    const btnDownloadErrors = $('btnDownloadErrors');
    if (btnDownloadErrors) {
        btnDownloadErrors.addEventListener('click', () => {
            downloadFailedRows(failedRowsExportData, `${selectedCompany || 'HO'}_${selectedCategory || 'Asset'}_Failed_Rows.xlsx`);
        });
    }

    $('btnImport').addEventListener('click', async () => {
        const btn = $('btnImport'); btn.disabled = true;
        if (!await singleAssignments.confirmImport()) { btn.disabled = false; return; }
        $('singleAssignments').inert = true;
        $('importProgress').classList.remove('d-none');
        $('importResult').classList.add('d-none');

        const assignments = singleAssignments.assignments(parsedRows);
        const chunkRows = prepareSingleAssignmentRows(parsedRows, assignments).map((row, index) => ({...row, _origIndex: index}));

        const total = chunkRows.length; const chunkSize = 25; const totalChunks = Math.ceil(total / chunkSize);
        let success = 0, fail = 0, skippedDups = 0, autoRecov = 0; const allErrors = []; failedRowsExportData = [];

        for (let ci = 0; ci < totalChunks; ci++) {
            const start = ci * chunkSize; const end = Math.min(start + chunkSize, total); const chunk = chunkRows.slice(start, end).filter(row => {
                const reason = singleAssignments.failure(parsedRows[row._origIndex]);
                if (!reason) return true;
                fail++;
                const record = failedRowRecord(singleSheetName, parsedHeaders, parsedRows, [], {index:row._origIndex, reason});
                failedRowsExportData.push(record);
                allErrors.push(record);
                return false;
            });
            $('importStatusText').textContent = `Importing rows ${start+1}–${end} of ${total}...`;

            try {
                if (!chunk.length) {
                    $('importFail').textContent = fail;
                    continue;
                }
                const res = await fetch('import_batch.php', {
                    method: 'POST', headers: {'Content-Type': 'application/json'},
                    body: JSON.stringify({category: selectedCategory, company: selectedCompany, rows: chunk,
                        assignments: chunk.map(row => assignments[row._origIndex])})
                });
                const result = await res.json();
                if (result.status === 'success') {
                    success += (result.imported || 0) + (result.updated || 0); fail += result.failed || 0;
                    skippedDups += result.skipped_duplicates || 0;
                    autoRecov += result.auto_recovered_count || 0;
                    if (result.errors && result.errors.length) {
                        result.errors.forEach(e => {
                            allErrors.push(e);
                const record = failedRowRecord(singleSheetName, parsedHeaders, parsedRows, chunk, e);
                            e.excelRow = record.excelRow;
                            failedRowsExportData.push(record);
                        });
                    }
                } else {
                    fail += chunk.length; const errMsg = result.message || 'Server error';
                    allErrors.push({row: `${start+1}–${end}`, column: 'System', reason: errMsg});
                    chunk.forEach(ch => failedRowsExportData.push(failedRowRecord(singleSheetName, parsedHeaders, parsedRows, [], {index: ch._origIndex, reason: errMsg})));
                }
            } catch (err) {
                fail += chunk.length; const errMsg = err.message || 'Network error';
                allErrors.push({row: `${start+1}–${end}`, column: 'Network', reason: errMsg});
                chunk.forEach(ch => failedRowsExportData.push(failedRowRecord(singleSheetName, parsedHeaders, parsedRows, [], {index: ch._origIndex, reason: errMsg})));
            }
            $('importBar').style.width = Math.round((end / total) * 100) + '%';
            $('importOk').textContent = success; $('importFail').textContent = fail;
        }

        $('singleAssignments').inert = false;
        $('importProgress').classList.add('d-none');
        $('importResult').classList.remove('d-none');
        $('resInserted').textContent = success; $('resFailed').textContent = fail;

        if (allErrors.length > 0) {
            const el = $('importErrorDetails'); const list = $('importErrorList'); list.innerHTML = '';
            allErrors.slice(-15).forEach(e => {
                const li = document.createElement('li'); li.className = 'py-1 border-bottom border-light';
                li.innerHTML = `<span class="text-secondary fw-semibold">Excel row ${escapeHtml(String(e.excelRow || e.row))}:</span> <span class="text-danger">${escapeHtml(String(e.reason || e.message || e))}</span>`;
                list.appendChild(li);
            });
            el.classList.remove('d-none');
        }

        // Log upload history to database & refresh history table
        try {
            await fetch('upload.php?action=log_upload_history', {
                method: 'POST',
                headers: {'Content-Type': 'application/json'},
                body: JSON.stringify({
                    file_name: file ? file.name : 'Single_Upload.xlsx',
                    category: selectedCategory || 'Asset',
                    total_rows: total,
                    inserted_rows: success,
                    skipped_rows: skippedDups,
                    failed_rows: fail,
                    failed_data: failedRowsExportData
                })
            });
            await refreshUploadHistoryTable();
        } catch (err) {
            console.error('Failed to log single upload history:', err);
        }

        // Trigger Success Popup Module
        showSuccessModal({
            title: fail ? 'Upload finished with failed rows' : 'Upload Completed Successfully!',
            subtitle: autoRecov > 0 
                ? `Processed ${total} row(s) (${autoRecov} allocation detail(s) auto-recovered from employee directory).`
                : `Successfully processed ${success} item(s) into ${selectedCategory || 'the database'}.`,
            fileName: file ? file.name : 'Single_Upload.xlsx',
            category: selectedCategory || 'Asset',
            total: total,
            inserted: success,
            skipped: skippedDups,
            failed: fail,
            autoRecovered: autoRecov,
            mode: 'single'
        });
    });

    $('btnReset').addEventListener('click', () => {
        selectedCompany = ''; selectedCategory = ''; activeColumns = [];
        selCompany.value = ''; selCategory.value = '';
        resetSingleFileState();
        showStep(1);
    });

    // =========================================================
    // SECTION 2: MASTER LEDGER MULTI-CATEGORY ENGINE
    // =========================================================
    let ledgerFile = null;
    let ledgerWorkbook = null;
    let ledgerCompanyVal = '';
    let parsedLedgerSheets = [];
    let ledgerFailedExportData = [];

    const ledgerCompany = $('ledgerCompany');
    const ledgerDropzone = $('ledgerDropzone');
    const ledgerFileInput = $('ledgerFileInput');

    const knownHeaderKeywords = ['company', 'unique', 'serial', 'item', 'brand', 'model', 'specification', 'processor', 'ram', 'purchase', 'warranty', 'condition', 'location', 'user', 'dept'];

    // Columns added to the downloadable failed-rows file; ignored when that file is uploaded again.
    const failureReportHeaders = ['Excel Row', 'Failure Reason'];
    function isFailureReportHeader(header) {
        return failureReportHeaders.some(name => normalize(name) === normalize(header));
    }

    // A repeated header (e.g. two "User Section" columns) must not overwrite the first one.
    // After a "Purchased for" column it belongs to the purchased-for user.
    function uniqueLedgerHeaders(headers) {
        const seen = new Set();
        let purchasedBlock = false;
        return headers.map(header => {
            if (!header) return header;
            const key = normalize(header);
            if (/^purchase/.test(String(header).toLowerCase().replace(/[^a-z]/g, ''))) purchasedBlock = true;
            let unique = header;
            if (seen.has(key)) {
                unique = purchasedBlock && !/^purchase/i.test(header) ? `Purchased for ${header}` : header;
                for (let n = 2; seen.has(normalize(unique)); n++) unique = `${header} (${n})`;
            }
            seen.add(normalize(unique));
            return unique;
        });
    }

    // Failed rows, kept per sheet so the download can be fixed and uploaded again.
    function failedRowRecord(sheetName, headers, rows, chunk, error) {
        const index = Number.isInteger(error.index) ? error.index : (chunk[0] ? chunk[0]._origIndex : -1);
        const row = rows[index] || {};
        return {sheet: sheetName, headers, row, excelRow: row.__excelRow || '', reason: error.reason};
    }

    function downloadFailedRows(records, fileName) {
        if (!records.length) return;
        const wb = XLSX.utils.book_new();
        const sheets = new Map();
        records.forEach(record => {
            if (!sheets.has(record.sheet)) sheets.set(record.sheet, record);
        });
        const used = new Set();
        sheets.forEach((first, sheetName) => {
            const rows = records.filter(record => record.sheet === sheetName);
            const aoa = [[...first.headers, ...failureReportHeaders],
                ...rows.map(record => [...first.headers.map(h => record.row[h] ?? ''), record.excelRow, record.reason])];
            let name = String(sheetName || 'Failed Rows').replace(/[\\/?*\[\]:]/g, ' ').slice(0, 31) || 'Failed Rows';
            for (let n = 2; used.has(name); n++) name = `${name.slice(0, 27)} (${n})`;
            used.add(name);
            const ws = XLSX.utils.aoa_to_sheet(aoa);
            ws['!cols'] = aoa[0].map((h, i) => ({wch: i === aoa[0].length - 1 ? 80 : Math.min(30, Math.max(10, String(h).length + 2))}));
            XLSX.utils.book_append_sheet(wb, ws, name);
        });
        XLSX.writeFile(wb, fileName);
    }

    function detectHeaderRowAndRows(sheetData) {
        if (!sheetData || sheetData.length === 0) return {headerRow: 0, headers: [], rows: []};
        
        let bestRow = 0;
        let bestScore = -1;
        let bestHeaders = [];

        for (let r = 0; r < Math.min(12, sheetData.length); r++) {
            const row = sheetData[r] || [];
            let score = 0;
            let count = 0;
            
            row.forEach(cell => {
                const val = String(cell || '').trim();
                if (val) {
                    count++;
                    const valLower = val.toLowerCase();
                    for (let kw of knownHeaderKeywords) {
                        if (valLower.includes(kw)) { score++; break; }
                    }
                }
            });

            if (score > bestScore && count >= 3) {
                bestScore = score;
                bestRow = r;
                bestHeaders = (row || []).map(h => String(h || '').trim());
            }
        }

        const dataRows = [];
        const rawHeaders = uniqueLedgerHeaders((sheetData[bestRow] || []).map(h => String(h || '').trim()));
        
        for (let r = bestRow + 1; r < sheetData.length; r++) {
            const rd = sheetData[r];
            if (!rd || rd.length === 0) continue;
            if (!isMeaningfulDataRow(rd, rawHeaders)) continue;

            const obj = {};
            rawHeaders.forEach((h, idx) => {
                if (h && !isFailureReportHeader(h)) {
                    obj[h] = (rd[idx] !== undefined && rd[idx] !== null) ? String(rd[idx]).trim() : '';
                }
            });
            // Original Excel row number, kept out of the uploaded values.
            Object.defineProperty(obj, '__excelRow', {value: r + 1, enumerable: false});
            dataRows.push(obj);
        }

        return {
            headerRow: bestRow + 1,
            headers: rawHeaders.filter(h => h && !isFailureReportHeader(h)),
            rows: dataRows
        };
    }

    ledgerFileInput.addEventListener('click', e => e.stopPropagation());
    ledgerDropzone.addEventListener('click', e => {
        if (e.target === ledgerFileInput) return;
        ledgerFileInput.value = '';
        ledgerFileInput.click();
    });
    ledgerDropzone.addEventListener('dragover', e => { e.preventDefault(); ledgerDropzone.classList.add('dragover'); });
    ledgerDropzone.addEventListener('dragleave', () => ledgerDropzone.classList.remove('dragover'));
    ledgerDropzone.addEventListener('drop', e => { e.preventDefault(); ledgerDropzone.classList.remove('dragover'); if (e.dataTransfer.files.length) processLedgerFile(e.dataTransfer.files[0]); });
    ledgerFileInput.addEventListener('change', e => { if (e.target.files.length) processLedgerFile(e.target.files[0]); });

    function processLedgerFile(f) {
        ledgerCompanyVal = ledgerCompany.value;
        if (!ledgerCompanyVal) {
            alert('Please select a Company first before uploading the Ledger.');
            ledgerCompany.focus();
            return;
        }
        if (!f.name.match(/\.(xlsx|xls)$/i)) {
            alert('Only .xlsx and .xls Excel files are supported.');
            return;
        }

        const reader = new FileReader();
        reader.onload = function(e) {
            try {
                const wb = XLSX.read(new Uint8Array(e.target.result), {type: 'array', cellFormula: true, cellNF: true});
                ledgerWorkbook = wb;
                ledgerFile = f;
                parsedLedgerSheets = [];

                let totalMatchedAssets = 0;

                wb.SheetNames.forEach(sheetName => {
                    const ws = wb.Sheets[sheetName];
                    const sheetData = XLSX.utils.sheet_to_json(ws, {header: 1, raw: false});
                    const parsed = detectHeaderRowAndRows(sheetData);
                    const category = matchSheetToCategory(sheetName, parsed);

                    if (category && parsed.rows.length > 0) {
                        parsedLedgerSheets.push({
                            sheetName: sheetName,
                            category: category.slug,
                            categoryLabel: category.name,
                            icon: getCategoryIcon(category.slug),
                            missing: Boolean(category.missing),
                            builtin: Boolean(category.builtin),
                            prefix: category.prefix || '',
                            headers: parsed.headers,
                            rows: parsed.rows,
                            count: parsed.rows.length,
                            selected: !category.missing || (category.builtin && Boolean(ledgerCategoryCsrf))
                        });
                        totalMatchedAssets += parsed.rows.length;
                    }
                });

                if (parsedLedgerSheets.length === 0) {
                    alert('No matching product category sheets with data found in this workbook. Please check sheet names.');
                    return;
                }

                $('ledgerFileNameDisplay').textContent = f.name;
                $('ledgerMatchedCatCount').textContent = parsedLedgerSheets.length;
                $('ledgerTotalAssetsCount').textContent = totalMatchedAssets.toLocaleString();

                renderLedgerAllocationCards();
                updateLedgerSelectedTotal();

                $('ledgerStep1').style.display = 'none';
                markStep('ledgerSteps', 2);
                $('ledgerStep2').style.display = 'block';

            } catch (err) {
                alert('Failed to parse Master Ledger: ' + err.message);
            }
        };
        reader.readAsArrayBuffer(f);
    }

    function renderLedgerAllocationCards() {
        const container = $('ledgerCardsContainer');
        container.innerHTML = '';

        parsedLedgerSheets.forEach((s, idx) => {
            const col = document.createElement('div');
            col.className = 'col-6 col-md-4 col-lg-3';
            const prefixField = s.missing && !s.builtin && ledgerCategoryCsrf
                ? `<label for="ledgerPrefix_${idx}" class="small fw-semibold mt-2">Asset tag prefix</label>
                   <input id="ledgerPrefix_${idx}" class="form-control form-control-sm ledger-category-prefix"
                          data-idx="${idx}" value="${escapeHtml(s.prefix)}" maxlength="12" placeholder="e.g. BCS">`
                : '';
            
            col.innerHTML = `
                <div class="sheet-alloc-card ${s.selected ? 'active-sheet' : 'disabled-sheet'}" id="cardSheet_${idx}">
                    <div>
                        <div class="d-flex justify-content-between align-items-center mb-1">
                            <div class="d-flex align-items-center gap-2 text-truncate">
                                <span style="font-size: 1rem;"><i class="${s.icon}"></i></span>
                                <div class="text-truncate">
                                    <div class="fw-bold text-dark text-truncate" style="font-size: .8rem;">${escapeHtml(s.categoryLabel)}</div>
                                    <span class="sheet-name-label text-secondary" style="font-size: .68rem;">Sheet: ${escapeHtml(s.sheetName)}</span>
                                </div>
                            </div>
                            <div class="form-check form-switch mb-0">
                                <input class="form-check-input sheet-toggle" type="checkbox" data-idx="${idx}" ${s.selected ? 'checked' : ''} ${s.missing && !ledgerCategoryCsrf ? 'disabled' : ''} aria-label="Import ${escapeHtml(s.sheetName)}" style="cursor: pointer; width: 1.8em; height: .95em;">
                            </div>
                        </div>
                        <div class="d-flex align-items-center justify-content-between mt-1 pt-1 border-top" style="font-size: .72rem;">
                            <span class="text-secondary"><code>${escapeHtml(s.category)}</code></span>
                            <span class="badge bg-success-subtle text-success fw-bold px-1 py-0 rounded" style="font-size: .68rem;">${s.count} Items</span>
                        </div>
                        ${s.missing ? `<div class="small text-primary mt-2">${ledgerCategoryCsrf
                            ? 'Missing category · will be created on import' : 'Missing category · administrator required'}${s.builtin ? ` (${escapeHtml(s.prefix)})` : ''}</div>` : ''}
                        ${prefixField}
                    </div>
                </div>
            `;
            container.appendChild(col);
        });

        container.querySelectorAll('.ledger-category-prefix').forEach(input => {
            input.addEventListener('input', () => {
                parsedLedgerSheets[Number(input.dataset.idx)].prefix = input.value.trim().toUpperCase();
                updateLedgerSelectedTotal();
            });
        });
        container.querySelectorAll('.sheet-toggle').forEach(t => {
            t.addEventListener('change', e => {
                const idx = parseInt(e.target.dataset.idx);
                parsedLedgerSheets[idx].selected = e.target.checked;
                const card = $(`cardSheet_${idx}`);
                if (card) {
                    card.classList.toggle('active-sheet', e.target.checked);
                    card.classList.toggle('disabled-sheet', !e.target.checked);
                }
                updateLedgerSelectedTotal();
            });
        });
    }

    function updateLedgerSelectedTotal() {
        let total = 0;
        let count = 0;
        parsedLedgerSheets.forEach(s => {
            if (s.selected) {
                total += s.count;
                count++;
            }
        });
        $('ledgerMatchedCatCount').textContent = count;
        $('ledgerTotalAssetsCount').textContent = total.toLocaleString();
        const missingPrefix = parsedLedgerSheets.some(s => s.selected && s.missing && !/^[a-z0-9]{1,12}$/i.test(s.prefix));
        $('btnStartLedgerImport').disabled = count === 0 || missingPrefix;
        ledgerAssignments.setGroups(ledgerCompanyVal, parsedLedgerSheets.filter(sheet => sheet.selected));
    }

    $('btnLedgerSelectAll').addEventListener('click', () => {
        parsedLedgerSheets.forEach(s => s.selected = !s.missing || Boolean(ledgerCategoryCsrf));
        renderLedgerAllocationCards();
        updateLedgerSelectedTotal();
    });

    $('btnLedgerDeselectAll').addEventListener('click', () => {
        parsedLedgerSheets.forEach(s => s.selected = false);
        renderLedgerAllocationCards();
        updateLedgerSelectedTotal();
    });

    $('btnLedgerBackTo1').addEventListener('click', () => {
        $('ledgerStep2').style.display = 'none';
        markStep('ledgerSteps', 1);
        $('ledgerStep1').style.display = 'block';
    });

    // ── Master Ledger Coordinated Import Execution ──
    $('btnStartLedgerImport').addEventListener('click', async () => {
        const selectedSheets = parsedLedgerSheets.filter(s => s.selected);
        if (selectedSheets.length === 0) {
            alert('Please select at least one category sheet to import.');
            return;
        }

        if (!await ledgerAssignments.confirmImport()) return;
        $('ledgerStep2').style.display = 'none';
        markStep('ledgerSteps', 3);
        $('ledgerProgressSection').style.display = 'block';
        $('ledgerResultSection').style.display = 'none';

        const statusList = $('ledgerLiveStatusList');
        statusList.innerHTML = '';
        selectedSheets.forEach((s, i) => {
            const li = document.createElement('li');
            li.id = `statusItem_${i}`;
            li.className = 'd-flex justify-content-between align-items-center py-1 border-bottom';
            li.style.fontSize = '.76rem';
            li.innerHTML = `
                <div><i class="${s.icon} me-1"></i><strong>${escapeHtml(s.categoryLabel)}</strong> <span class="text-secondary">(${s.count} rows)</span></div>
                <span class="badge bg-secondary" id="badgeItem_${i}" style="font-size: .68rem;"><i class="fas fa-clock me-1"></i> Waiting</span>
            `;
            statusList.appendChild(li);
        });

        let totalSuccess = 0;
        let totalFailed = 0;
        let totalSkipped = 0;
        let totalAutoRecov = 0;
        const resultSummary = [];
        ledgerFailedExportData = [];

        const totalSelected = selectedSheets.length;

        for (let i = 0; i < totalSelected; i++) {
            const currentSheet = selectedSheets[i];
            const badge = $(`badgeItem_${i}`);
            if (badge) {
                badge.className = 'badge bg-primary';
                badge.innerHTML = `<span class="spinner-border spinner-border-sm me-1" style="width: .6rem; height: .6rem;"></span> Importing...`;
            }

            $('ledgerProgressTitle').textContent = `Importing ${currentSheet.categoryLabel} (${i+1} of ${totalSelected})...`;

            const eligible = [];
            currentSheet.rows.forEach((row, index) => {
                const reason = ledgerAssignments.failure(row);
                if (reason) ledgerFailedExportData.push({category: currentSheet.categoryLabel,
                    ...failedRowRecord(currentSheet.sheetName, currentSheet.headers, currentSheet.rows, [], {index, reason})});
                else eligible.push(index);
            });
            let sheetCols = [];
            let categoryError = '';
            try {
                if (eligible.length && currentSheet.missing) {
                    const registration = await fetch('upload.php?action=register_ledger_category', {
                        method: 'POST',
                        headers: {'Content-Type': 'application/json'},
                        body: JSON.stringify({
                            csrf: ledgerCategoryCsrf,
                            slug: currentSheet.category,
                            name: currentSheet.categoryLabel,
                            prefix: currentSheet.prefix
                        })
                    });
                    const result = await registration.json();
                    if (!registration.ok || result.status !== 'success') {
                        throw new Error(result.message || 'The category could not be created.');
                    }
                    currentSheet.missing = false;
                    if (!dbCategories.some(cat => cat.slug === currentSheet.category)) {
                        dbCategories.push({slug: currentSheet.category, name: currentSheet.categoryLabel});
                    }
                }
                const colRes = eligible.length ? await fetch(`upload.php?action=get_columns&category=${encodeURIComponent(currentSheet.category)}`) : null;
                if (colRes) {
                    const colData = await colRes.json();
                    if (colData.status !== 'success') throw new Error('Could not load category fields.');
                    sheetCols = colData.columns;
                }
            } catch (error) {
                categoryError = error.message;
            }

            const transformedRows = prepareAssignmentRows(eligible.map(index => currentSheet.rows[index]), mapLedgerColumns(currentSheet.headers, sheetCols))
                .map((row, index) => ({...row, _origIndex: eligible[index]}));

            const chunkSize = 25;
            const chunksCount = Math.ceil(transformedRows.length / chunkSize);
            let sheetOk = 0;
            let sheetFail = currentSheet.rows.length - eligible.length;
            let sheetSkipped = 0;
            let sheetAutoRecov = 0;

            for (let c = 0; c < chunksCount; c++) {
                const start = c * chunkSize;
                const end = Math.min(start + chunkSize, transformedRows.length);
                const chunk = transformedRows.slice(start, end);

                try {
                    if (categoryError) throw new Error(categoryError);
                    const res = await fetch('import_batch.php', {
                        method: 'POST',
                        headers: {'Content-Type': 'application/json'},
                        body: JSON.stringify({
                            category: currentSheet.category,
                            company: ledgerCompanyVal,
                            rows: chunk,
                            assignments: ledgerAssignments.assignments(chunk.map(row => currentSheet.rows[row._origIndex]))
                        })
                    });
                    const rData = await res.json();
                    if (rData.status === 'success') {
                        sheetOk += (rData.imported || 0) + (rData.updated || 0);
                        sheetFail += rData.failed || 0;
                        sheetSkipped += rData.skipped_duplicates || 0;
                        sheetAutoRecov += rData.auto_recovered_count || 0;
                        if (rData.errors && rData.errors.length) {
                            rData.errors.forEach(e => {
                                ledgerFailedExportData.push({category: currentSheet.categoryLabel,
                                    ...failedRowRecord(currentSheet.sheetName, currentSheet.headers, currentSheet.rows, chunk, e)});
                            });
                        }
                    } else {
                        sheetFail += chunk.length;
                        const errMsg = rData.message || 'Server error';
                        chunk.forEach(ch => {
                            ledgerFailedExportData.push({category: currentSheet.categoryLabel,
                                ...failedRowRecord(currentSheet.sheetName, currentSheet.headers, currentSheet.rows, [], {index: ch._origIndex, reason: errMsg})});
                        });
                    }
                } catch (err) {
                    sheetFail += chunk.length;
                    const errMsg = err.message || 'Network error';
                    chunk.forEach(ch => {
                        ledgerFailedExportData.push({category: currentSheet.categoryLabel,
                            ...failedRowRecord(currentSheet.sheetName, currentSheet.headers, currentSheet.rows, [], {index: ch._origIndex, reason: errMsg})});
                    });
                }
            }

            totalSuccess += sheetOk;
            totalFailed += sheetFail;
            totalSkipped += sheetSkipped;
            totalAutoRecov += sheetAutoRecov;

            $('ledgerTotalSuccess').textContent = totalSuccess;
            $('ledgerTotalFailed').textContent = totalFailed;

            if (badge) {
                if (sheetFail === 0) {
                    badge.className = 'badge bg-success';
                    badge.innerHTML = `<i class="fas fa-check me-1"></i> ${sheetOk} Ok`;
                } else {
                    badge.className = 'badge bg-warning text-dark';
                    badge.innerHTML = `<i class="fas fa-check me-1"></i> ${sheetOk} | <i class="fas fa-times me-1"></i> ${sheetFail} Fail`;
                }
            }

            resultSummary.push({
                category: currentSheet.categoryLabel,
                sheet: currentSheet.sheetName,
                ok: sheetOk,
                fail: sheetFail,
                skipped: sheetSkipped,
                autoRecov: sheetAutoRecov
            });

            const pct = Math.round(((i + 1) / totalSelected) * 100);
            $('ledgerProgressBar').style.width = pct + '%';
        }

        $('ledgerProgressSection').style.display = 'none';
        $('ledgerResultSection').style.display = 'block';

        const resultTbody = $('ledgerResultTableBody');
        resultTbody.innerHTML = '';
        resultSummary.forEach(r => {
            const tr = document.createElement('tr');
            tr.innerHTML = `
                <td class="fw-bold">${escapeHtml(r.category)}</td>
                <td><code>${escapeHtml(r.sheet)}</code></td>
                <td class="text-end text-success fw-bold">${r.ok}</td>
                <td class="text-end ${r.fail > 0 ? 'text-danger fw-bold' : 'text-secondary'}">${r.fail}</td>
            `;
            resultTbody.appendChild(tr);
        });

        if (totalFailed > 0 && ledgerFailedExportData.length > 0) {
            const errBox = $('ledgerErrorDetailsBox');
            const errList = $('ledgerErrorList');
            errList.innerHTML = '';
            ledgerFailedExportData.slice(0, 15).forEach(e => {
                const li = document.createElement('li');
                li.className = 'py-1 border-bottom border-light';
                li.innerHTML = `<span class="fw-bold text-dark">[${escapeHtml(e.category)}, Excel row ${escapeHtml(String(e.excelRow))}]:</span> <span class="text-danger">${escapeHtml(e.reason || 'Failed')}</span>`;
                errList.appendChild(li);
            });
            errBox.classList.remove('d-none');
        }

        // Log all processed ledger sheets & consolidated summary to upload_history
        const ledgerLogs = resultSummary.map(r => ({
            file_name: ledgerFile ? ledgerFile.name : 'Master_Ledger.xlsx',
            category: r.category,
            total_rows: r.ok + r.fail + (r.skipped || 0),
            inserted_rows: r.ok,
            skipped_rows: r.skipped || 0,
            failed_rows: r.fail,
            failed_data: ledgerFailedExportData.filter(item => item.category === r.category && item.sheet === r.sheet)
        }));

        if (resultSummary.length > 1) {
            ledgerLogs.unshift({
                file_name: ledgerFile ? ledgerFile.name : 'Master_Ledger.xlsx',
                category: `Master Ledger (${resultSummary.length} Sheets)`,
                total_rows: totalSuccess + totalFailed + totalSkipped,
                inserted_rows: totalSuccess,
                skipped_rows: totalSkipped,
                failed_rows: totalFailed,
                failed_data: ledgerFailedExportData
            });
        }

        try {
            await fetch('upload.php?action=log_upload_history', {
                method: 'POST',
                headers: {'Content-Type': 'application/json'},
                body: JSON.stringify({ entries: ledgerLogs })
            });
            await refreshUploadHistoryTable();
        } catch (err) {
            console.error('Failed to log ledger upload history:', err);
        }

        // Trigger Success Popup Module
        showSuccessModal({
            title: totalFailed ? 'Ledger import finished with failed rows' : 'Master Ledger Imported Successfully!',
            subtitle: totalAutoRecov > 0
                ? `Allocated ${totalSuccess} item(s) across ${resultSummary.length} category sheet(s) (${totalAutoRecov} allocation detail(s) auto-recovered from employee directory).`
                : `Allocated ${totalSuccess} item(s) across ${resultSummary.length} category sheet(s).`,
            fileName: ledgerFile ? ledgerFile.name : 'Master_Ledger.xlsx',
            category: `Master Ledger (${resultSummary.length} Sheets)`,
            total: totalSuccess + totalFailed + totalSkipped,
            inserted: totalSuccess,
            skipped: totalSkipped,
            failed: totalFailed,
            autoRecovered: totalAutoRecov,
            mode: 'ledger'
        });
    });

    const btnDownloadLedgerErrors = $('btnDownloadLedgerErrors');
    if (btnDownloadLedgerErrors) {
        btnDownloadLedgerErrors.addEventListener('click', () => {
            downloadFailedRows(ledgerFailedExportData, `${ledgerCompanyVal || 'HO'}_Master_Ledger_Failed_Rows.xlsx`);
        });
    }

    $('btnResetLedger').addEventListener('click', () => {
        markStep('ledgerSteps', 1);
        ledgerFile = null; ledgerWorkbook = null; parsedLedgerSheets = []; ledgerFailedExportData = [];
        ledgerCompany.value = ''; ledgerFileInput.value = '';
        $('ledgerProgressBar').style.width = '0%';
        $('ledgerTotalSuccess').textContent = '0';
        $('ledgerTotalFailed').textContent = '0';
        $('ledgerErrorDetailsBox').classList.add('d-none');
        $('ledgerResultSection').style.display = 'none';
        $('ledgerProgressSection').style.display = 'none';
        $('ledgerStep2').style.display = 'none';
        $('ledgerStep1').style.display = 'block';
    });
});
</script>
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>
