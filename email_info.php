<?php
session_start();
header('Cache-Control: no-store, private');
require 'config.php';
if (is_file(__DIR__ . '/vendor/autoload.php')) {
    require_once __DIR__ . '/vendor/autoload.php';
}

use PhpOffice\PhpSpreadsheet\IOFactory;

// Check if user is logged in
if (!isset($_SESSION['logged_in']) && !isset($_SESSION['emp_id'])) {
   header("Location: login.php");
   exit;
}

$emp_id       = $_SESSION['emp_id'] ?? '';
$factory_name = $_SESSION['factory_name'] ?? null;
$admin_user   = null;

// Use the central role helpers; never rewrite the session role or company from this page.
$is_super_admin = is_super_admin();
$is_admin       = $is_super_admin || is_company_admin();
// The signed-in account: Super Admin from `admin`, Company Admin from `users` (company-scoped).
$own_account_table = $is_super_admin ? 'admin' : 'users';
if ($is_admin && !empty($emp_id) && isset($pdo)) {
    try {
        $stmt_admin = $pdo->prepare($is_super_admin ? "SELECT * FROM admin WHERE emp_id = ? LIMIT 1" : "SELECT * FROM users WHERE emp_id = ? AND role = 'admin' LIMIT 1");
        $stmt_admin->execute([$emp_id]);
        $admin_user = $stmt_admin->fetch(PDO::FETCH_ASSOC) ?: null;
    } catch (Exception $e) {}
}
if (!$is_super_admin) {
    $factory_name = get_user_company();
}

// Strictly Super Admin and Admin only. Moderators are completely blocked from Email Info.
if (!$is_super_admin && !$is_admin && !inventory_can_module($pdo,'email')) {
    $_SESSION['error'] = "Access Denied: Email Information module is restricted to Administrators only.";
    header("Location: dashboard.php");
    exit();
}

// Require password re-authentication for the currently logged-in account
check_sensitive_page_auth($pdo, 'email_info', 'Email Information');

$is_ho_user = $is_super_admin;
require_once __DIR__.'/email_directory_sync.php';
ensure_email_progress_schema($pdo);
$_SESSION['email_request_save_csrf'] ??= bin2hex(random_bytes(32));

// AJAX Handler for Super Admin Password Reveal / Lock / Change My Password
if (isset($_POST['ajax_action'])) {
  header('Content-Type: application/json');
  $action = $_POST['ajax_action'];

  if ($action === 'unlock_passwords') {
    $pin = trim($_POST['auth_pin'] ?? '');
    // Super Admin or Company Admin, using their own account password, can reveal stored passwords.
    $authorized = $is_admin && !empty($admin_user) && inventory_password_verify($pin, (string)$admin_user['password']);

    if ($authorized) {
      $_SESSION['super_admin_unlocked'] = true;
      echo json_encode(['status' => 'success', 'message' => 'Verified. Passwords revealed for this session.']);
    } else {
      echo json_encode(['status' => 'error', 'message' => 'Incorrect password. Use your own account password.']);
    }
    exit;
  }

  if ($action === 'lock_passwords') {
    $_SESSION['super_admin_unlocked'] = false;
    unset($_SESSION['super_admin_unlocked']);
    echo json_encode(['status' => 'success', 'message' => 'Passwords have been securely locked.']);
    exit;
  }

  if ($action === 'change_master_password') {
    $current_password = trim($_POST['current_password'] ?? '');
    $new_password = trim($_POST['new_password'] ?? '');
    $confirm_password = trim($_POST['confirm_password'] ?? '');

    if (empty($current_password) || empty($new_password) || empty($confirm_password)) {
      echo json_encode(['status' => 'error', 'message' => 'All fields are required.']);
      exit;
    }

    if ($new_password !== $confirm_password) {
      echo json_encode(['status' => 'error', 'message' => 'New password and confirmation password do not match.']);
      exit;
    }

    if (strlen($new_password) < 4) {
      echo json_encode(['status' => 'error', 'message' => 'New password must be at least 4 characters long.']);
      exit;
    }

    if (!$is_admin || empty($admin_user)) {
      http_response_code(403);
      echo json_encode(['status' => 'error', 'message' => 'Only an administrator can change this password.']);
      exit;
    }
    if (!inventory_password_verify($current_password, (string)$admin_user['password'])) {
      echo json_encode(['status' => 'error', 'message' => 'Current password is incorrect.']);
      exit;
    }

    try {
      // Update only the signed-in administrator's own account.
      $upd_admin = $pdo->prepare("UPDATE `$own_account_table` SET password = ? WHERE id = ?");
      $upd_admin->execute([inventory_password_hash($new_password), $admin_user['id']]);

      // 3. Store the new master password in session and grant unlocked status
      $_SESSION['super_admin_unlocked'] = true;

      echo json_encode([
        'status' => 'success',
        'message' => 'Your password was updated. Passwords are unlocked for this session.'
      ]);
    } catch (PDOException $e) {
      echo json_encode(['status' => 'error', 'message' => 'Database error updating password: ' . $e->getMessage()]);
    }
    exit;
  }
}

$passwords_unlocked = $is_admin && !empty($_SESSION['super_admin_unlocked']);

// Handle delete single record
if (isset($_GET['delete_id'])) {
  $delete_id = $_GET['delete_id'];
  if ($is_ho_user) {
    $pdo->prepare("DELETE FROM email_info WHERE id = ?")->execute([$delete_id]);
    header("Location: email_info.php");
    exit;
  } elseif (!empty($factory_name)) {
    $del = $pdo->prepare("DELETE FROM email_info WHERE id = ? AND company = ?");
    $del->execute([$delete_id, $factory_name]);
    header("Location: email_info.php");
    exit;
  }
}

// Handle delete all records (admin only)
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['delete_all']) && ($is_admin || $is_super_admin)) {
  try {
    if (!$is_super_admin) {
      $del_e = $pdo->prepare("DELETE FROM email_info WHERE company = ?");
      $del_e->execute([$factory_name]);
      $message = "All records for {$factory_name} have been deleted.";
    } else {
      $pdo->exec("DELETE FROM email_info");
      $message = "All records have been deleted.";
    }
  } catch (PDOException $e) {
    $message = "Database error: " . $e->getMessage();
  }
}

// Handle XLSX upload (admin only)
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['upload_xlsx']) && $is_admin) {
  if (!isset($_FILES['xlsx_file']) || $_FILES['xlsx_file']['error'] !== UPLOAD_ERR_OK) {
    $message = "XLSX file upload failed.";
  } else {
    $file = $_FILES['xlsx_file']['tmp_name'];

    try {
      $spreadsheet = IOFactory::load($file);
      $worksheet = $spreadsheet->getActiveSheet();

      $insert_stmt = $pdo->prepare("
        INSERT INTO email_info (company, email, name, designation, department, section, emp_id, created_by, created_at)
        VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)
      ");

      // Build column map from the header row (row 1), so any column order works.
      $headerMap = [];
      foreach ($worksheet->getRowIterator(1, 1) as $headerRow) {
        $ci = $headerRow->getCellIterator();
        $ci->setIterateOnlyExistingCells(false);
        $colIndex = 0;
        foreach ($ci as $cell) {
          $header = strtolower(trim((string) $cell->getValue()));
          $header = preg_replace('/\s+/', ' ', $header);
          $key = null;
          if (strpos($header, 'company') !== false) $key = 'company';
          elseif (preg_match('/(^|[\s_])(emp(ployee)?)?\s*id|sap/i', $header) && strpos($header, 'email') === false && strpos($header, 'name') === false) $key = 'emp_id';
          elseif (strpos($header, 'email') !== false) $key = 'email';
          elseif (preg_match('/(name|employee)/i', $header)) $key = 'name';
          elseif (strpos($header, 'designation') !== false) $key = 'designation';
          elseif (strpos($header, 'department') !== false) $key = 'department';
          elseif (strpos($header, 'section') !== false) $key = 'section';
          if ($key && !isset($headerMap[$key])) $headerMap[$key] = $colIndex;
          $colIndex++;
        }
      }

      // Fall back to positional mapping if no recognizable headers were found.
      if (count($headerMap) === 0) {
        $headerMap = ['company' => 0, 'email' => 1, 'name' => 2, 'designation' => 3, 'department' => 4, 'section' => 5];
      }

      $inserted = 0;
      $rowIndex = 1;
      foreach ($worksheet->getRowIterator() as $row) {
        if ($rowIndex++ == 1) continue; // Skip header row

        $cellIterator = $row->getCellIterator();
        $cellIterator->setIterateOnlyExistingCells(false);

        $cells = [];
        foreach ($cellIterator as $cell) {
          $v = trim((string) $cell->getValue());
          // Excel formula errors (#N/A, #REF!, etc.) become null.
          if ($v === '' || preg_match('/^#(N\/A|REF|VALUE|DIV\/0|NAME|NULL|NUM)!?$/', $v)) $v = null;
          $cells[] = $v;
        }

        $get = function ($key) use ($cells, $headerMap) {
          return isset($headerMap[$key]) && isset($cells[$headerMap[$key]]) ? $cells[$headerMap[$key]] : null;
        };

        $company_xlsx = $is_ho_user ? ($get('company') ?? 'HO') : $factory_name;
        $email = $get('email');
        $name = $get('name');
        $designation = $get('designation');
        $department = $get('department');
        $section = $get('section');
        $xlsx_emp_id = $get('emp_id');

        if (!$name && !$email) continue; // Skip rows with neither name nor email

        // email column is NOT NULL — use empty string fallback if missing
        if ($email === null) $email = '';

        try {
          $import_creator = !empty($emp_id) ? "XLSX Import ($emp_id)" : 'XLSX Import';
          $insert_stmt->execute([$company_xlsx, $email, $name, $designation, $department, $section, $xlsx_emp_id, $import_creator, date('Y-m-d H:i:s')]);
          $inserted++;
        } catch (PDOException $e) {
          // skip errors
          continue;
        }
      }
      $message = "$inserted record(s) inserted successfully from XLSX.";
    } catch (Exception $e) {
      $message = "Error reading XLSX file: " . $e->getMessage();
    }
  }
}

// Gracefully ensure created_by and password columns exist
try {
  $pdo->exec("ALTER TABLE email_info ADD COLUMN IF NOT EXISTS created_by VARCHAR(100) DEFAULT NULL AFTER emp_id");
} catch (Exception $e) {
  // Ignored if already existing or unsupported syntax
}
try {
  $pdo->exec("ALTER TABLE email_info ADD COLUMN IF NOT EXISTS password VARCHAR(255) DEFAULT NULL AFTER email");
} catch (Exception $e) {
  // Ignored if already existing or unsupported syntax
}

// Handover updates the linked requisition, without changing the saved email or password.
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['record_email_handover'])) {
    try {
        if (!hash_equals($_SESSION['email_request_save_csrf'], $_POST['request_csrf'] ?? '')) throw new RuntimeException('Session expired. Refresh and try again.');
        record_email_directory_handover($pdo, (int)($_POST['handover_account_id'] ?? 0), (int)($_POST['handover_item_id'] ?? 0), trim($_POST['handover_date'] ?? ''), trim($_POST['handover_note'] ?? ''));
        $message = 'Email access marked Handed Over. Requisition progress updated.';
        if (($_POST['handover_ajax'] ?? '') === '1') {
            header('Content-Type: application/json');
            echo json_encode(['success'=>true,'date'=>trim($_POST['handover_date']),'message'=>$message]);exit;
        }
    } catch (Throwable $e) {
        $message = $e->getMessage();
        if (($_POST['handover_ajax'] ?? '') === '1') {http_response_code(422);header('Content-Type: application/json');echo json_encode(['success'=>false,'message'=>$message]);exit;}
    }
}

// Handle insert/update (both Admin and Moderator allowed)
if ($_SERVER['REQUEST_METHOD'] === 'POST' && !isset($_POST['delete_all']) && !isset($_POST['upload_xlsx']) && !isset($_POST['record_email_handover'])) {
    $id = $_POST['id'] ?? '';
    $company = $is_ho_user ? (!empty($_POST['company']) ? trim($_POST['company']) : ($factory_name ?: 'HO')) : $factory_name;
    $email = trim($_POST['email'] ?? '');
    $password = !empty($_POST['password']) ? trim($_POST['password']) : null;
    $name = $_POST['name'] ?? null;
    $designation = $_POST['designation'] ?? null;
    $department = $_POST['department'] ?? null;
    $section = $_POST['section'] ?? null;
    $form_emp_id = !empty($_POST['emp_id']) ? (is_numeric($_POST['emp_id']) ? (int)$_POST['emp_id'] : null) : null;
    $created_by = !empty(trim($_POST['created_by'] ?? '')) ? trim($_POST['created_by']) : ($is_admin ? 'Admin' : "Moderator ($emp_id)");
    $created_at = date('Y-m-d H:i:s');

    if (!empty($email) && !empty($company)) {
        $requestSave = !empty($_POST['request_item_id']);
        try {
            if ($requestSave) {
                if (!hash_equals($_SESSION['email_request_save_csrf'], $_POST['request_csrf'] ?? '')) throw new RuntimeException('Session expired. Refresh and try again.');
                $pdo->beginTransaction();
            }
            if ($id) {
                // Ensure non-HO user cannot update records from another company
                if (!$is_ho_user) {
                    $chk = $pdo->prepare("SELECT id FROM email_info WHERE id = ? AND company = ?");
                    $chk->execute([$id, $factory_name]);
                    if (!$chk->fetch()) {
                        $message = "Unauthorized: You can only edit records for your company.";
                        throw new RuntimeException('Company access denied.');
                    }
                }
                if ($password !== null) {
                    $stmt = $pdo->prepare("UPDATE email_info SET company=?, email=?, password=?, name=?, designation=?, department=?, section=?, emp_id=?, created_by=? WHERE id=?");
                    $stmt->execute([$company, $email, $password, $name, $designation, $department, $section, $form_emp_id, $created_by, $id]);
                } else {
                    $stmt = $pdo->prepare("UPDATE email_info SET company=?, email=?, name=?, designation=?, department=?, section=?, emp_id=?, created_by=? WHERE id=?");
                    $stmt->execute([$company, $email, $name, $designation, $department, $section, $form_emp_id, $created_by, $id]);
                }
                $message = "Record updated successfully.";
            } else {
                // Check for existing record to prevent duplication (Upsert logic)
                $existing_id = null;
                $chk_email = $pdo->prepare("SELECT id FROM email_info WHERE email = ? AND company = ? LIMIT 1");
                $chk_email->execute([$email, $company]);
                $res_email = $chk_email->fetch();
                if ($res_email) $existing_id = $res_email['id'];

                if ($existing_id) {
                    // Update existing record instead of inserting a duplicate
                    if ($password !== null) {
                        $stmt = $pdo->prepare("UPDATE email_info SET company=?, email=?, password=?, name=?, designation=?, department=?, section=?, emp_id=?, created_by=? WHERE id=?");
                        $stmt->execute([$company, $email, $password, $name, $designation, $department, $section, $form_emp_id, $created_by, $existing_id]);
                    } else {
                        $stmt = $pdo->prepare("UPDATE email_info SET company=?, email=?, name=?, designation=?, department=?, section=?, emp_id=?, created_by=? WHERE id=?");
                        $stmt->execute([$company, $email, $name, $designation, $department, $section, $form_emp_id, $created_by, $existing_id]);
                    }
                    $message = "Existing record updated successfully to prevent duplication.";
                } else {
                    $stmt = $pdo->prepare("INSERT INTO email_info (company, email, password, name, designation, department, section, emp_id, created_by, created_at) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)");
                    $stmt->execute([$company, $email, $password, $name, $designation, $department, $section, $form_emp_id, $created_by, $created_at]);
                    $message = "Record saved successfully.";
                    $just_inserted = true;
                }
            }
            if ($requestSave) {
                $savedEmailId = (int)($id ?: ($existing_id ?? $pdo->lastInsertId()));
                link_email_directory_request($pdo, (int)$_POST['request_item_id'], $savedEmailId, (string)$form_emp_id);
                $pdo->commit();
                $message = 'Email record saved. Selected request marked Created.';
            }
        } catch (Throwable $e) {
            if ($requestSave && $pdo->inTransaction()) $pdo->rollBack();
            $message = "Database error: " . $e->getMessage();
        }
    } else {
        $message = "Company and Email fields are required.";
    }
}

// Saving, importing, and opening the directory also reconcile older request records.
require_once __DIR__.'/email_directory_sync.php';
ensure_email_progress_schema($pdo);
try {
    $syncCount = 0;
    foreach (get_factory_names() as $code => $label) {
        if (check_company_access($code)) $syncCount += sync_email_directory_progress($pdo, $code);
    }
    if ($syncCount) $message = ($message ?? '').' '.$syncCount.' email request(s) automatically marked Created.';
} catch (Throwable $e) {
    error_log('Email directory progress synchronization failed: '.$e->getMessage());
    $message = ($message ?? '').' Email progress could not sync. Open View Progress to retry.';
}

$pendingEmailRequests = pending_email_directory_requests($pdo);
$emailHandoverLinks = email_directory_handover_links($pdo);

// Handle CSV export (still CSV export as before)
if (isset($_GET['export']) && $_GET['export'] === 'csv') {
  header('Content-Type: text/csv; charset=UTF-8');
  header('Content-Disposition: attachment; filename="email_info.csv"');
  $output = fopen('php://output', 'w');
  fwrite($output, "\xEF\xBB\xBF"); // UTF-8 BOM so Excel opens headers/values correctly
  fputcsv($output, ['ID', 'Company', 'Email', 'Name', 'Designation', 'Department', 'Section', 'Emp ID', 'Created By', 'Created Date']);

  $cols = 'id, company, email, name, designation, department, section, emp_id, created_by, created_at';
  if ($is_ho_user) {
    $stmt = $pdo->query("SELECT $cols FROM email_info ORDER BY id ASC");
  } elseif (!empty($factory_name)) {
    $stmt = $pdo->prepare("SELECT $cols FROM email_info WHERE company = ? ORDER BY id ASC");
    $stmt->execute([$factory_name]);
  } else {
    $stmt = $pdo->query("SELECT $cols FROM email_info WHERE 1=0");
  }

  foreach ($stmt as $row) {
    fputcsv($output, [$row['id'], $row['company'], $row['email'], $row['name'], $row['designation'], $row['department'], $row['section'], $row['emp_id'], $row['created_by'] ?? 'N/A', $row['created_at'] ?? '']);
  }
  fclose($output);
  exit;
}

// Fetch records in chronological order (oldest at top, newest appended at bottom)
try {
  if ($is_ho_user) {
    $stmt = $pdo->query("SELECT * FROM email_info ORDER BY id ASC");
  } elseif (!empty($factory_name)) {
    $stmt = $pdo->prepare("SELECT * FROM email_info WHERE company = ? ORDER BY id ASC");
    $stmt->execute([$factory_name]);
  } else {
    $stmt = $pdo->query("SELECT * FROM email_info WHERE 1=0");
  }
  $records = $stmt ? $stmt->fetchAll(PDO::FETCH_ASSOC) : [];
} catch (PDOException $e) {
  $records = [];
  $message = "Database error: " . $e->getMessage();
}

// Fetch master/active companies from central configuration / table
$master_companies = get_factory_names();

// Compute statistics for the new UI
$total_emails = count($records);
$companies = $is_ho_user ? count($master_companies) : (!empty($records) ? 1 : (empty($factory_name) ? 0 : 1));
$departments = count(array_unique(array_filter(array_column($records, 'department'))));
$new_this_month = min($total_emails, 12); // Mock data for new this month

// Pagination for the view table
$records_per_page = 10;
$total_pages = max(1, (int)ceil($total_emails / $records_per_page));
if (!empty($just_inserted)) {
  $page = $total_pages; // Navigate directly to last page to view newly appended record
} else {
  $page = isset($_GET['page']) ? max(1, (int)$_GET['page']) : 1;
}
$page = min($page, $total_pages);
$page_records = ($total_emails > 0) ? array_slice($records, ($page - 1) * $records_per_page, $records_per_page) : [];

?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8" />
  <title>Email Management Center</title>
  <meta name="viewport" content="width=device-width, initial-scale=1" />
  <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/css/bootstrap.min.css" rel="stylesheet" />
  <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.0/css/all.min.css" rel="stylesheet" />
  <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&display=swap" rel="stylesheet">
  <style>
    body {
        font-family: 'Inter', system-ui, -apple-system, sans-serif;
        background-color: #f8fafc;
        color: #1e293b;
        margin: 0;
        padding: 0;
        min-height: 100vh;
    }
    /* Modern Scrollbars */
    ::-webkit-scrollbar { width: 6px; height: 6px; }
    ::-webkit-scrollbar-track { background: #f1f5f9; }
    ::-webkit-scrollbar-thumb { background: #cbd5e1; border-radius: 4px; }
    ::-webkit-scrollbar-thumb:hover { background: #94a3b8; }

    .main-wrapper { padding: 16px 20px; height: 100vh; overflow-y: auto; }

    /* Page Header */
    .page-header {
        display: flex;
        justify-content: space-between;
        align-items: center;
        flex-wrap: wrap;
        gap: 12px;
        margin-bottom: 12px;
        padding-bottom: 10px;
        border-bottom: 1px solid #e2e8f0;
    }
    .page-title {
        font-size: 1.2rem;
        font-weight: 700;
        color: #0f172a;
        margin: 0;
        display: flex;
        align-items: center;
        gap: 8px;
        letter-spacing: -0.01em;
    }
    .page-subtitle {
        color: #64748b;
        font-size: 0.78rem;
        margin: 1px 0 0 0;
    }

    /* Buttons */
    .btn-custom {
        font-size: 0.78rem;
        font-weight: 600;
        padding: 5px 12px;
        border-radius: 6px;
        display: inline-flex;
        align-items: center;
        gap: 6px;
        transition: all 0.15s ease-in-out;
        text-decoration: none;
        cursor: pointer;
        line-height: 1.4;
    }
    .btn-custom-primary { background-color: #2563eb; color: #ffffff; border: 1px solid #2563eb; }
    .btn-custom-primary:hover { background-color: #1d4ed8; color: #ffffff; box-shadow: 0 2px 5px rgba(37,99,235,0.2); }
    .btn-custom-secondary { background-color: #ffffff; color: #334155; border: 1px solid #cbd5e1; }
    .btn-custom-secondary:hover { background-color: #f1f5f9; color: #0f172a; border-color: #94a3b8; }
    .btn-custom-success { background-color: #059669; color: #ffffff; border: 1px solid #059669; }
    .btn-custom-success:hover { background-color: #047857; color: #ffffff; box-shadow: 0 2px 5px rgba(5,150,105,0.2); }
    .btn-custom-danger { background-color: #dc2626; color: #ffffff; border: 1px solid #dc2626; }
    .btn-custom-danger:hover { background-color: #b91c1c; color: #ffffff; }

    /* Compact KPI Summary Bar */
    .kpi-card {
        background: #ffffff;
        border: 1px solid #e2e8f0;
        border-radius: 8px;
        padding: 8px 12px;
        display: flex;
        align-items: center;
        gap: 10px;
        box-shadow: 0 1px 2px rgba(15,23,42,0.02);
        transition: all 0.15s ease-in-out;
    }
    .kpi-card:hover {
        border-color: #cbd5e1;
        box-shadow: 0 2px 6px rgba(15,23,42,0.04);
    }
    .kpi-icon {
        width: 32px;
        height: 32px;
        border-radius: 6px;
        display: flex;
        align-items: center;
        justify-content: center;
        font-size: 0.9rem;
        flex-shrink: 0;
    }
    .kpi-label { font-size: 0.68rem; color: #64748b; font-weight: 700; text-transform: uppercase; letter-spacing: 0.4px; margin: 0; }
    .kpi-value { font-size: 1.1rem; color: #0f172a; font-weight: 700; margin: 0; line-height: 1.2; }

    /* App Cards */
    .app-card {
        background: #ffffff;
        border: 1px solid #e2e8f0;
        border-radius: 8px;
        box-shadow: 0 1px 3px rgba(15,23,42,0.03);
        margin-bottom: 12px;
    }
    .app-card-header {
        padding: 8px 14px;
        border-bottom: 1px solid #f1f5f9;
        display: flex;
        align-items: center;
        justify-content: space-between;
        background-color: #ffffff;
        border-radius: 8px 8px 0 0;
    }
    .app-card-title {
        font-size: 0.85rem;
        font-weight: 700;
        color: #0f172a;
        margin: 0;
        display: flex;
        align-items: center;
        gap: 6px;
    }

    /* Forms */
    .form-label-sm { font-size: 0.74rem; font-weight: 600; color: #475569; margin-bottom: 2px; }
    .form-control-sm-custom, .form-select-sm-custom {
        font-size: 0.8rem;
        padding: 5px 9px;
        border-radius: 6px;
        border: 1px solid #cbd5e1;
        background-color: #f8fafc;
        color: #0f172a;
        transition: all 0.15s ease-in-out;
    }
    .form-control-sm-custom:focus, .form-select-sm-custom:focus {
        background-color: #ffffff;
        border-color: #2563eb;
        box-shadow: 0 0 0 3px rgba(37, 99, 235, 0.1);
        outline: none;
    }
    .input-icon-group { position: relative; }
    .input-icon-group i {
        position: absolute;
        left: 10px;
        top: 50%;
        transform: translateY(-50%);
        color: #94a3b8;
        font-size: 0.78rem;
        pointer-events: none;
        z-index: 2;
    }
    .input-icon-group .form-control-sm-custom, .input-icon-group .form-select-sm-custom { padding-left: 28px; }

    /* Filter Toolbar */
    .filter-toolbar {
        background-color: #ffffff;
        padding: 10px 14px;
        border-bottom: 1px solid #e2e8f0;
        border-radius: 8px 8px 0 0;
    }

    /* Enterprise Data Table */
    .table-scroll-container {
        overflow-x: auto;
        overflow-y: auto;
        max-height: calc(100vh - 290px);
        min-height: 280px;
    }
    .enterprise-table {
        width: 100%;
        border-collapse: separate;
        border-spacing: 0;
        margin: 0;
    }
    .enterprise-table th {
        background: #0f172a;
        color: #f8fafc;
        font-size: 0.72rem;
        text-transform: uppercase;
        letter-spacing: 0.05em;
        font-weight: 700;
        padding: 8px 10px;
        border-bottom: 2px solid #0284c7;
        position: sticky;
        top: 0;
        z-index: 10;
        white-space: nowrap;
    }
    .enterprise-table td {
        padding: 6px 10px;
        font-size: 0.78rem;
        color: #334155;
        border-bottom: 1px solid #f1f5f9;
        vertical-align: middle;
    }
    .enterprise-table tbody tr:nth-child(even) { background-color: #f8fafc; }
    .enterprise-table tbody tr:hover { background-color: #f1f5f9; }

    /* Action Buttons in Table */
    .tbl-btn {
        width: 26px;
        height: 26px;
        border-radius: 5px;
        display: inline-flex;
        align-items: center;
        justify-content: center;
        border: none;
        background: transparent;
        transition: all 0.15s;
        cursor: pointer;
        color: #64748b;
        font-size: 0.78rem;
        text-decoration: none;
    }
    .tbl-btn:hover { background-color: #e2e8f0; color: #0f172a; }
    .tbl-btn.edit:hover { background-color: #dbeafe; color: #2563eb; }
    .tbl-btn.delete:hover { background-color: #fee2e2; color: #dc2626; }

    /* Badges */
    .badge-status { padding: 3px 8px; border-radius: 12px; font-size: 0.7rem; font-weight: 600; display: inline-flex; align-items: center; gap: 4px; }
    .badge-active { background-color: #d1fae5; color: #065f46; }

    /* Alerts */
    .app-alert { border-radius: 6px; padding: 8px 12px; margin-bottom: 12px; font-size: 0.8rem; display: flex; align-items: center; gap: 8px; font-weight: 500; }
    .app-alert-info { background-color: #eff6ff; color: #1d4ed8; border: 1px solid #bfdbfe; }

  </style>
  <link rel="stylesheet" href="css/info_directory_pages.css?v=20261027">
  <link rel="stylesheet" href="css/email_info.css?v=<?= filemtime(__DIR__ . '/css/email_info.css') ?>">
</head>
<body class="info-directory-page email-directory-page">
<div class="container-fluid p-0">
<div class="row g-0">
<!-- SIDEBAR MUST BE FIRST -->
<?php include 'sidebar.php'; ?>
<!-- MAIN CONTENT MUST BE SECOND -->
<div class="col-md-9 col-lg-10 main-wrapper">

    <!-- Top Page Header -->
    <header class="page-header email-header">
        <div>
            <h1 class="page-title"><i class="fas fa-envelope" aria-hidden="true"></i> Email Directory</h1>
            <p class="page-subtitle">Find and manage corporate email accounts.</p>
        </div>
        <div class="email-header-actions">
            <a href="?export=csv" class="btn-custom btn-custom-secondary">
                <i class="fas fa-file-csv" aria-hidden="true"></i> Export CSV
            </a>
            <?php if ($is_admin): ?>
            <button type="button" class="btn-custom btn-custom-primary" data-bs-toggle="modal" data-bs-target="#uploadXlsxModal">
                <i class="fas fa-file-excel"></i> Import XLSX
            </button>
            <?php endif; ?>
            <a href="?relock=1" class="btn-custom email-lock">
                <i class="fas fa-lock" aria-hidden="true"></i> Lock Page
            </a>
        </div>
    </header>

    <!-- Alert Notification -->
    <?php if (!empty($message)): ?>
        <div id="messageAlert" class="app-alert app-alert-info">
            <i class="fas fa-info-circle fs-6"></i>
            <div><?= htmlspecialchars($message) ?></div>
        </div>
    <?php endif; ?>

    <!-- Compact KPI Summary Bar -->
    <div class="row g-2 mb-3 email-kpis">
        <div class="col-6 col-md-3">
            <div class="kpi-card">
                <div class="kpi-icon">
                    <i class="fas fa-envelope"></i>
                </div>
                <div>
                    <h6 class="kpi-label">Total Emails</h6>
                    <p class="kpi-value"><?= $total_emails ?></p>
                </div>
            </div>
        </div>
        <div class="col-6 col-md-3">
            <div class="kpi-card">
                <div class="kpi-icon">
                    <i class="fas fa-building"></i>
                </div>
                <div>
                    <h6 class="kpi-label">Companies</h6>
                    <p class="kpi-value"><?= $companies ?></p>
                </div>
            </div>
        </div>
        <div class="col-6 col-md-3">
            <div class="kpi-card">
                <div class="kpi-icon">
                    <i class="fas fa-sitemap"></i>
                </div>
                <div>
                    <h6 class="kpi-label">Departments</h6>
                    <p class="kpi-value"><?= $departments ?></p>
                </div>
            </div>
        </div>
        <div class="col-6 col-md-3">
            <div class="kpi-card">
                <div class="kpi-icon">
                    <i class="fas fa-chart-line"></i>
                </div>
                <div>
                    <h6 class="kpi-label">New This Month</h6>
                    <p class="kpi-value"><?= $new_this_month ?></p>
                </div>
            </div>
        </div>
    </div>

    <div class="app-card" id="pendingEmailRequests">
        <div class="app-card-header"><h2 class="app-card-title"><i class="fas fa-envelope-open-text text-primary"></i> Pending Email Requests <span class="badge bg-primary"><?= count($pendingEmailRequests) ?></span></h2></div>
        <p class="px-3 pt-2 mb-2 small text-muted">Select a request to fill the email form. Save the email record to mark that request Created.</p>
        <div class="email-pending-scroll" role="region" aria-label="Pending email requests" tabindex="0"><table class="table table-sm mb-0"><thead><tr><th>Requisition</th><th>Company</th><th>Requested Email</th><th>Beneficiary</th><th>Action</th></tr></thead><tbody>
        <?php foreach ($pendingEmailRequests as $requestIndex=>$request): ?>
        <tr><td><?= htmlspecialchars($request['req_id']) ?></td><td><?= htmlspecialchars($request['company']) ?></td><td><?= htmlspecialchars($request['email']) ?></td><td><?= htmlspecialchars($request['name']) ?><br><small><?= htmlspecialchars($request['emp_id']) ?> · <?= htmlspecialchars($request['department']) ?></small></td><td><?php if (!empty($request['duplicate_of'])): ?><span class="badge bg-warning text-dark">Already created in <?= htmlspecialchars($request['duplicate_of']) ?></span><br><a class="small" href="email_requisition_progress.php?req_id=<?= urlencode($request['req_id']) ?>">Cancel this duplicate</a><?php else: ?><button type="button" class="btn-custom btn-custom-primary" onclick="addRequestedEmail(<?= (int)$requestIndex ?>)">Add Email Info</button><?php endif; ?></td></tr>
        <?php endforeach; ?>
        <?php if (!$pendingEmailRequests): ?><tr><td colspan="5" class="p-3 text-muted">No pending email requests.</td></tr><?php endif; ?>
        </tbody></table></div>
    </div>

    <!-- Collapsible Add / Edit Form -->
    <div class="app-card">
        <div class="app-card-header">
            <h2 class="app-card-title">
                <i class="fas fa-user-edit text-primary"></i> Add / Edit Email Record
            </h2>
            <button type="button" class="btn-custom btn-custom-secondary" id="toggleFormBtn"
                    aria-controls="emailFormContainer" aria-expanded="false" onclick="toggleEmailForm()">
                <i class="fas fa-chevron-down me-1"></i> Show Form
            </button>
        </div>

        <div id="emailFormContainer" class="collapse">
            <div id="emailForm" class="p-3 border-top" style="border-color: #f1f5f9 !important;">
                <form method="POST" class="row g-2">
                    <input type="hidden" name="id" id="id" />
                    <input type="hidden" name="request_item_id" id="request_item_id" value="" />
                    <input type="hidden" name="request_csrf" value="<?= htmlspecialchars($_SESSION['email_request_save_csrf'], ENT_QUOTES) ?>" />
                    <div id="selectedEmailRequest" class="col-12 small text-primary" role="status"></div>

                    <div class="col-md-3">
                        <label class="form-label-sm">Company <span class="text-danger">*</span></label>
                        <div class="input-icon-group">
                            <i class="fas fa-building"></i>
                            <select class="form-select-sm-custom w-100" name="company" id="company" required>
                                <option value="" disabled <?= empty($factory_name) ? 'selected' : '' ?>>-- Select Company --</option>
                                <?php foreach ($master_companies as $code => $name): ?>
                                <?php if ($is_ho_user || $factory_name === $code): ?>
                                <option value="<?= htmlspecialchars($code) ?>" <?= ((!$is_ho_user && $factory_name === $code) || ($is_ho_user && $factory_name === $code)) ? 'selected' : '' ?>><?= htmlspecialchars($name) ?> (<?= htmlspecialchars($code) ?>)</option>
                                <?php endif; ?>
                                <?php endforeach; ?>
                            </select>
                        </div>
                    </div>

                    <div class="col-md-3">
                        <label class="form-label-sm">Employee ID</label>
                        <div class="input-icon-group">
                            <i class="fas fa-id-badge"></i>
                            <input type="text" class="form-control-sm-custom w-100" name="emp_id" id="emp_id" placeholder="e.g. EMP123" />
                        </div>
                    </div>

                    <div class="col-md-3">
                        <label class="form-label-sm">Employee Name</label>
                        <div class="input-icon-group">
                            <i class="fas fa-user"></i>
                            <input type="text" class="form-control-sm-custom w-100" name="name" id="name" placeholder="John Doe" />
                        </div>
                    </div>

                    <div class="col-md-3">
                        <label class="form-label-sm">Corporate Email <span class="text-danger">*</span></label>
                        <div class="input-icon-group">
                            <i class="fas fa-at"></i>
                            <input type="email" class="form-control-sm-custom w-100" name="email" id="email" required placeholder="john@company.com" />
                        </div>
                    </div>

                    <div class="col-md-3">
                        <label class="form-label-sm d-flex justify-content-between align-items-center">
                            <span>Password</span>
                            <button type="button" class="btn btn-sm btn-link p-0 text-primary fw-semibold" style="font-size: 0.7rem; text-decoration: none;" onclick="generatePassword()">
                                <i class="fas fa-magic me-0.5"></i> Auto
                            </button>
                        </label>
                        <div class="input-icon-group">
                            <i class="fas fa-key"></i>
                            <input type="text" class="form-control-sm-custom w-100" name="password" id="password" placeholder="e.g. XabC4829%" autocomplete="off" />
                        </div>
                    </div>

                    <div class="col-md-3">
                        <label class="form-label-sm">Department</label>
                        <div class="input-icon-group">
                            <i class="fas fa-sitemap"></i>
                            <input type="text" class="form-control-sm-custom w-100" name="department" id="department" placeholder="IT" />
                        </div>
                    </div>

                    <div class="col-md-2">
                        <label class="form-label-sm">Section</label>
                        <div class="input-icon-group">
                            <i class="fas fa-layer-group"></i>
                            <input type="text" class="form-control-sm-custom w-100" name="section" id="section" placeholder="Sales" />
                        </div>
                    </div>

                    <div class="col-md-2">
                        <label class="form-label-sm">Designation</label>
                        <div class="input-icon-group">
                            <i class="fas fa-briefcase"></i>
                            <input type="text" class="form-control-sm-custom w-100" name="designation" id="designation" placeholder="Manager" />
                        </div>
                    </div>

                    <div class="col-md-2">
                        <label class="form-label-sm">Created By</label>
                        <div class="input-icon-group">
                            <i class="fas fa-user-edit"></i>
                            <input type="text" class="form-control-sm-custom w-100" name="created_by" id="created_by" placeholder="<?= htmlspecialchars($emp_id ?: 'Admin') ?>" value="<?= htmlspecialchars($emp_id ?: 'Admin') ?>" />
                        </div>
                    </div>

                    <div class="col-12 mt-2 text-end">
                        <button type="reset" class="btn-custom btn-custom-secondary me-1" onclick="document.getElementById('id').value='';">
                            Cancel
                        </button>
                        <button type="submit" class="btn-custom btn-custom-primary">
                            <i class="fas fa-save"></i> Save Record
                        </button>
                    </div>
                </form>
            </div>
        </div>
    </div>

    <section class="app-card overflow-hidden email-directory-card" aria-labelledby="email-records-title">
        <div class="app-card-header email-records-header">
            <div class="email-records-title">
                <h2 class="app-card-title" id="email-records-title">Email Accounts</h2>
                <span id="emailVisibleCount" class="email-count" aria-live="polite"><?= count($page_records) ?> shown</span>
            </div>
            <?php if ($is_admin): ?>
                <?php if ($passwords_unlocked): ?>
                    <button type="button" class="btn-custom btn-custom-secondary" onclick="togglePasswordLock(false)">
                        <i class="fas fa-lock" aria-hidden="true"></i> Lock Passwords
                    </button>
                <?php else: ?>
                    <button type="button" class="btn-custom btn-custom-primary" data-bs-toggle="modal" data-bs-target="#unlockPasswordModal">
                        <i class="fas fa-key" aria-hidden="true"></i> Reveal Passwords
                    </button>
                <?php endif; ?>
            <?php endif; ?>
        </div>
        <div class="filter-toolbar email-filter-bar" role="search" aria-label="Filter email accounts">
            <div class="email-search-field">
                <label class="form-label-sm" for="searchInput">Search accounts</label>
                <div class="input-icon-group">
                    <i class="fas fa-search" aria-hidden="true"></i>
                    <input type="search" class="form-control-sm-custom w-100" id="searchInput" placeholder="Name, email, or employee ID" />
                </div>
            </div>
            <div>
                <label class="form-label-sm" for="companyFilter">Company</label>
                <select class="form-select-sm-custom w-100" id="companyFilter">
                    <?php if ($is_ho_user): ?>
                        <option value="">All Companies</option>
                        <?php foreach ($master_companies as $code => $name): ?>
                            <option value="<?= htmlspecialchars($code) ?>"><?= htmlspecialchars($code) ?> - <?= htmlspecialchars($name) ?></option>
                        <?php endforeach; ?>
                    <?php else: ?>
                        <option value="<?= htmlspecialchars($factory_name) ?>"><?= htmlspecialchars($factory_name) ?></option>
                    <?php endif; ?>
                </select>
            </div>
            <div>
                <label class="form-label-sm" for="departmentFilter">Department</label>
                <select class="form-select-sm-custom w-100" id="departmentFilter">
                    <option value="">All Departments</option>
                    <?php $deps_list = array_unique(array_filter(array_column($records, 'department'))); sort($deps_list); ?>
                    <?php foreach ($deps_list as $departmentOption): ?>
                        <option value="<?= htmlspecialchars($departmentOption) ?>"><?= htmlspecialchars($departmentOption) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="email-filter-actions">
                <button type="button" class="btn-custom btn-custom-secondary" id="emailResetFilters">Reset</button>
                <button type="button" class="btn-custom btn-custom-secondary" aria-label="Refresh Email Directory" title="Refresh Page" onclick="window.location.reload();">
                    <i class="fas fa-sync-alt" aria-hidden="true"></i>
                </button>
            </div>
        </div>

        <?php if (count($page_records) > 0): ?>
        <div class="table-scroll-container" role="region" aria-label="Email accounts table" tabindex="0">
            <table class="enterprise-table" id="dataTable">
                <thead>
                    <tr>                        <th style="width: 45px;">SL</th>
                        <th>Company</th>
                        <th>Employee Name</th>
                        <th>Corporate Email</th>
                        <th>Requisition</th>
                        <th>Password</th>
                        <th>Department</th>
                        <th>Section</th>
                        <th>Designation</th>
                        <th>Emp ID</th>
                        <th>Created By</th>
                        <th>Created Date</th>
                        <th>Status</th>
                        <th class="text-end">Actions</th>
                    </tr>
                </thead>
                <tbody>
                    <?php $sl = ($page - 1) * $records_per_page + 1; ?>
                    <?php foreach ($page_records as $row): ?>
                    <?php $handover = $emailHandoverLinks[(int)$row['id']] ?? null; ?>
                    <tr class="table-row" data-company="<?= htmlspecialchars($row['company'] ?? '') ?>" data-department="<?= htmlspecialchars($row['department'] ?? '') ?>">
                        <td class="fw-medium text-muted"><?= $sl++ ?></td>
                        <td><span class="fw-semibold text-dark"><?= htmlspecialchars($row['company'] ?? '-') ?></span></td>
                        <td>
                            <div class="d-flex align-items-center gap-2">
                                <div class="rounded-circle d-flex align-items-center justify-content-center text-primary fw-bold" style="width: 28px; height: 28px; font-size: 12px; background-color: #eff6ff;">
                                    <?= strtoupper(substr(htmlspecialchars($row['name'] ?: $row['email'] ?: 'U'), 0, 1)) ?>
                                </div>
                                <?= htmlspecialchars($row['name'] ?: '-') ?>
                            </div>
                        </td>
                        <td><a href="mailto:<?= htmlspecialchars($row['email'] ?? '') ?>" class="text-decoration-none text-primary"><?= htmlspecialchars($row['email'] ?? '-') ?></a></td>
                        <td class="text-nowrap"><?php if ($handover): ?><a href="email_requisition_progress.php?req_id=<?= urlencode($handover['req_id']) ?>" class="text-decoration-none fw-semibold" title="Open requisition progress"><?= htmlspecialchars($handover['req_id']) ?></a><?php else: ?><span class="text-muted small" title="Not created from a requisition">—</span><?php endif; ?></td>
                        <td>
                            <?php if ($passwords_unlocked): ?>
                                <?php if (!empty($row['password'])): ?>
                                <div class="d-flex align-items-center gap-1">
                                    <code class="bg-light px-2 py-1 rounded text-dark border font-monospace" style="font-size: 0.78rem;"><?= htmlspecialchars($row['password']) ?></code>
                                    <button type="button" class="btn btn-sm btn-link p-0 text-muted" onclick="navigator.clipboard.writeText('<?= htmlspecialchars($row['password'], ENT_QUOTES) ?>'); this.innerHTML='<i class=\'fas fa-check text-success\'></i>'; setTimeout(() => this.innerHTML='<i class=\'fas fa-copy\'></i>', 1500);" title="Copy password">
                                        <i class="fas fa-copy" style="font-size: 0.75rem;"></i>
                                    </button>
                                </div>
                                <?php else: ?>
                                <span class="text-muted small">-</span>
                                <?php endif; ?>
                            <?php else: ?>
                                <span class="badge bg-light text-secondary border font-monospace py-1 px-2" style="letter-spacing: 2px; font-size: 0.72rem;" title="Protected by Super Admin">
                                    <i class="fas fa-lock me-1 text-muted"></i>••••••••
                                </span>
                            <?php endif; ?>
                        </td>
                        <td><?= htmlspecialchars($row['department'] ?: '-') ?></td>
                        <td><span class="text-muted"><?= htmlspecialchars($row['section'] ?? '') ?: '-' ?></span></td>
                        <td><span class="text-muted"><?= htmlspecialchars($row['designation'] ?: '-') ?></span></td>
                        <td><code class="bg-light px-2 py-1 rounded text-dark border"><?= htmlspecialchars($row['emp_id'] ?? 'N/A') ?></code></td>
                        <td><span class="badge bg-light text-dark border fw-normal"><?= htmlspecialchars($row['created_by'] ?? 'N/A') ?></span></td>
                        <td><span class="text-muted small text-nowrap"><?= !empty($row['created_at']) ? date('M d, Y h:i A', strtotime($row['created_at'])) : '-' ?></span></td>
                        <td><span class="status-badge status-active"><i class="fas fa-circle" style="font-size: 6px;"></i> Active</span></td>
                        <td class="text-end text-nowrap">
                            <?php if ($handover && $handover['status'] === 'created'): ?>
                            <button type="button" class="btn-custom btn-custom-primary" onclick='event.preventDefault();event.stopPropagation();openEmailHandover(<?= json_encode(['account_id'=>(int)$row['id'],'item_id'=>$handover['item_id'],'email'=>$row['email'],'req_id'=>$handover['req_id']],JSON_HEX_TAG|JSON_HEX_APOS|JSON_HEX_QUOT|JSON_HEX_AMP) ?>,this)'>Mark as Handed Over</button>
                            <?php elseif ($handover): ?><span class="badge bg-success">Handed Over <?= htmlspecialchars($handover['date']) ?></span><?php endif; ?>

                            <?php
                            $row_data = $row;
                            if (!$passwords_unlocked) {
                                unset($row_data['password']);
                            }
                            $view_data = $row_data + ['requisition' => $handover['req_id'] ?? '', 'requisition_status' => $handover ? ($handover['status'] === 'handed_over' ? 'Handed Over ' . $handover['date'] : 'Created, awaiting handover') : ''];
                            ?>
                            <button type="button" class="action-btn" title="View" onclick='event.preventDefault();event.stopPropagation();viewEmailRecord(<?= json_encode($view_data, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP) ?>)'><i class="fas fa-eye"></i></button>
                            <button class="action-btn edit" title="Edit" onclick='editRow(<?= json_encode($row_data, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP) ?>)'><i class="fas fa-edit"></i></button>
                            <?php if ($is_ho_user || !empty($factory_name)): ?>
                            <a href="email_info.php?delete_id=<?= $row['id'] ?>" class="action-btn delete" title="Delete" onclick="return confirm('Are you sure you want to delete this record?');"><i class="fas fa-trash-alt"></i></a>
                            <?php endif; ?>
                        </td>
                    </tr>
                    <?php endforeach; ?>
                    <tr id="emailFilterEmpty" hidden><td colspan="14" class="email-no-match">No accounts on this page match these filters.</td></tr>
                </tbody>
            </table>
        </div>
        <?php else: ?>
        <!-- Empty State -->
        <div class="empty-state">
            <i class="fas fa-inbox empty-icon"></i>
            <h3>No records found</h3>
            <p>Get started by adding a new email record or importing a batch of records via XLSX.</p>
            <?php if ($is_admin): ?>
            <button type="button" class="btn-custom btn-custom-primary mt-2" onclick="toggleEmailForm(true); document.getElementById('toggleFormBtn').scrollIntoView({behavior: 'smooth'})">
                <i class="fas fa-plus"></i> Add First Record
            </button>
            <?php endif; ?>
        </div>
        <?php endif; ?>

        <?php if ($total_pages > 1): ?>
        <nav aria-label="Page navigation" class="d-flex justify-content-center mt-3 pb-3">
            <ul class="pagination pagination-sm mb-0">
                <li class="page-item <?= ($page <= 1) ? 'disabled' : '' ?>">
                    <a class="page-link" href="?page=1" aria-label="First">&laquo; First</a>
                </li>
                <li class="page-item <?= ($page <= 1) ? 'disabled' : '' ?>">
                    <a class="page-link" href="?page=<?= $page - 1 ?>" aria-label="Previous">Previous</a>
                </li>
                <?php $start = max(1, $page - 2); $end = min($total_pages, $start + 4); $start = max(1, $end - 4); ?>
                <?php for ($i = $start; $i <= $end; $i++): ?>
                <li class="page-item <?= ($i === $page) ? 'active' : '' ?>">
                    <a class="page-link" href="?page=<?= $i ?>"><?= $i ?></a>
                </li>
                <?php endfor; ?>
                <li class="page-item <?= ($page >= $total_pages) ? 'disabled' : '' ?>">
                    <a class="page-link" href="?page=<?= $page + 1 ?>" aria-label="Next">Next</a>
                </li>
                <li class="page-item <?= ($page >= $total_pages) ? 'disabled' : '' ?>">
                    <a class="page-link" href="?page=<?= $total_pages ?>" aria-label="Last">Last &raquo;</a>
                </li>
            </ul>
        </nav>
        <?php endif; ?>
        <?php if ($is_admin && count($records) > 0): ?>
        <div class="email-directory-admin">
            <form method="POST" class="m-0" onsubmit="return confirm('Are you sure you want to delete ALL records in your scope?');">
                <input type="hidden" name="delete_all" value="1" />
                <button type="submit" class="btn-custom btn-custom-danger"><i class="fas fa-trash-alt" aria-hidden="true"></i> Delete All Records</button>
            </form>
        </div>
        <?php endif; ?>
    </section>

</div>
</div>
</div>

<!-- Upload XLSX Modal -->
<?php if ($is_admin): ?>
<div class="modal fade email-import-modal" id="uploadXlsxModal" tabindex="-1" aria-labelledby="emailImportTitle" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered modal-dialog-scrollable">
        <form method="POST" enctype="multipart/form-data" class="modal-content">
            <input type="hidden" name="upload_xlsx" value="1">
            <div class="modal-header">
                <div class="email-import-heading">
                    <span class="email-import-icon"><i class="fas fa-file-excel" aria-hidden="true"></i></span>
                    <div>
                        <h2 class="modal-title" id="emailImportTitle">Import Email Accounts</h2>
                    </div>
                </div>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body">
                <div class="email-import-dropzone" id="emailImportDropzone">
                    <input type="file" name="xlsx_file" id="emailImportFile" class="visually-hidden"
                           accept=".xlsx" aria-describedby="emailImportFileStatus" required>
                    <label for="emailImportFile">
                        <span class="email-import-upload-icon"><i class="fas fa-arrow-up-from-bracket" aria-hidden="true"></i></span>
                        <span class="email-import-drop-title">Drop an Excel workbook here</span>
                        <span class="email-import-browse">Browse files</span>
                        <small>One .xlsx file</small>
                    </label>
                </div>
                <div class="email-import-selection" id="emailImportSelection" hidden>
                    <span class="email-import-upload-icon"><i class="fas fa-file-excel" aria-hidden="true"></i></span>
                    <div>
                        <strong id="emailImportFileName"></strong>
                        <small>Ready to import</small>
                    </div>
                    <button type="button" class="btn-custom btn-custom-secondary" id="emailImportRemove">Remove</button>
                </div>
                <p id="emailImportFileStatus" class="email-import-file-status text-danger" role="status" hidden></p>
                <details class="email-import-instructions">
                    <summary>Workbook format</summary>
                    <p>Put the column names in the first row.</p>
                    <ul aria-label="Suggested column headers">
                        <li>company</li><li>email</li><li>name</li><li>designation</li><li>department</li>
                    </ul>
                </details>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn-custom btn-custom-secondary" data-bs-dismiss="modal">Cancel</button>
                <button type="submit" class="btn-custom btn-custom-primary" id="emailImportSubmit">
                    <span>Import Workbook</span>
                </button>
            </div>
        </form>
    </div>
</div>
<?php endif; ?>

<!-- Super Admin Unlock & Change Master Password Modal -->
<div class="modal fade" id="unlockPasswordModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered" style="max-width: 420px;">
        <div class="modal-content shadow-lg border-0 rounded-4">
            <div class="modal-header bg-light py-3 border-0">
                <h6 class="modal-title fw-bold text-dark mb-0 d-flex align-items-center gap-2" id="masterModalTitle">
                    <div class="rounded-circle bg-primary bg-opacity-10 text-primary p-2 d-flex align-items-center justify-content-center" style="width: 32px; height: 32px;">
                        <i class="fas fa-shield-alt"></i>
                    </div>
                    <span>Administrator Verification</span>
                </h6>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body p-4 pt-2">
                <!-- VIEW 1: UNLOCK / REVEAL PASSWORDS -->
                <div id="modalUnlockView">
                    <p class="small text-muted mb-3">
                        Enter your own account password to reveal stored email passwords.
                    </p>
                    <div id="unlockError" class="alert alert-danger py-2 px-3 small d-none rounded-3 mb-3"></div>
                    <form id="unlockForm" onsubmit="submitUnlockPassword(event)">
                        <div class="mb-3">
                            <label class="form-label small fw-semibold text-dark">Your Account Password</label>
                            <div class="input-icon-wrapper">
                                <i class="fas fa-key"></i>
                                <input type="password" id="authPinInput" class="form-control" placeholder="Your account password..." required autocomplete="current-password" autofocus />
                            </div>
                        </div>
                        <div class="d-grid mb-3">
                            <button type="submit" id="btnSubmitUnlock" class="btn btn-primary-modern justify-content-center py-2">
                                <i class="fas fa-unlock-alt me-1"></i> Verify & Reveal
                            </button>
                        </div>
                        <div class="text-center pt-2 border-top">
                            <button type="button" class="btn btn-link btn-sm text-decoration-none text-primary p-0 fw-semibold" onclick="toggleMasterPasswordView('change')">
                                <i class="fas fa-cog me-1"></i> Change My Password
                            </button>
                        </div>
                    </form>
                </div>

                <!-- VIEW 2: CHANGE MASTER PASSWORD -->
                <div id="modalChangeView" class="d-none">
                    <p class="small text-muted mb-3">
                        Change your own account password. This also changes the password you sign in with.
                    </p>
                    <div id="changeError" class="alert alert-danger py-2 px-3 small d-none rounded-3 mb-3"></div>
                    <div id="changeSuccess" class="alert alert-success py-2 px-3 small d-none rounded-3 mb-3"></div>
                    <form id="changeMasterForm" onsubmit="submitChangeMasterPassword(event)">
                        <div class="mb-3">
                            <label class="form-label small fw-semibold text-dark">Current Password</label>
                            <div class="input-icon-wrapper">
                                <i class="fas fa-lock"></i>
                                <input type="password" id="currMasterPass" class="form-control" placeholder="Current password..." required autocomplete="current-password" />
                            </div>
                        </div>
                        <div class="mb-3">
                            <label class="form-label small fw-semibold text-dark">New Password</label>
                            <div class="input-icon-wrapper">
                                <i class="fas fa-key"></i>
                                <input type="password" id="newMasterPass" class="form-control" placeholder="Min. 4 characters..." required minlength="4" autocomplete="new-password" />
                            </div>
                        </div>
                        <div class="mb-3">
                            <label class="form-label small fw-semibold text-dark">Confirm New Password</label>
                            <div class="input-icon-wrapper">
                                <i class="fas fa-check-double"></i>
                                <input type="password" id="confirmMasterPass" class="form-control" placeholder="Re-enter new password..." required minlength="4" autocomplete="new-password" />
                            </div>
                        </div>
                        <div class="d-grid mb-3">
                            <button type="submit" id="btnSubmitChangePass" class="btn btn-primary-modern justify-content-center py-2">
                                <i class="fas fa-save me-1"></i> Update Password
                            </button>
                        </div>
                        <div class="text-center pt-2 border-top">
                            <button type="button" class="btn btn-link btn-sm text-decoration-none text-secondary p-0 fw-semibold" onclick="toggleMasterPasswordView('unlock')">
                                <i class="fas fa-arrow-left me-1"></i> Back to Verify & Reveal
                            </button>
                        </div>
                    </form>
                </div>
            </div>
        </div>
    </div>
</div>

<dialog id="emailHandoverDialog" style="border:1px solid #cad9eb;border-radius:12px;padding:0;width:min(440px,94vw);color:#193b66">
<form method="post" action="email_handover.php" style="margin:0" onsubmit="confirmEmailHandover(event); return false;">
<div style="padding:16px 20px;background:#edf3fc;border-bottom:1px solid #d4e0f1"><h2 style="font-size:17px;margin:0">Mark as Handed Over</h2><p id="handoverEmailLabel" style="font-size:12px;margin:6px 0 0;overflow-wrap:anywhere"></p></div>
<div style="padding:18px 20px;display:grid;gap:12px">
<p class="small mb-0">Confirm that email account access has been given to the beneficiary.</p><p role="alert" class="small text-danger mb-0"></p>
<input type="hidden" name="record_email_handover" value="1"><input type="hidden" name="request_csrf" value="<?= htmlspecialchars($_SESSION['email_request_save_csrf'],ENT_QUOTES) ?>">
<input type="hidden" name="handover_account_id" id="handoverAccountId"><input type="hidden" name="handover_item_id" id="handoverItemId">
<label class="small">Handover Date *<input type="date" class="form-control" name="handover_date" value="<?= date('Y-m-d') ?>" max="<?= date('Y-m-d') ?>" required></label>
<label class="small">Note (optional)<textarea class="form-control" name="handover_note" maxlength="1000" rows="3" placeholder="Handover details"></textarea></label>
</div><div style="padding:12px 20px;background:#f7faff;display:flex;justify-content:flex-end;gap:8px"><button type="button" class="btn-custom btn-custom-secondary" onclick="document.getElementById('emailHandoverDialog').close()">Cancel</button><button type="button" data-confirm-handover class="btn-custom btn-custom-primary" onclick="confirmEmailHandover(event)">Confirm Handover</button></div>
</form></dialog><style>#emailHandoverDialog::backdrop{background:#112b4866;backdrop-filter:blur(4px)}</style>
<dialog id="emailViewDialog" style="border:1px solid #cad9eb;border-radius:12px;padding:0;width:min(460px,94vw);color:#193b66">
<div style="padding:16px 20px;background:#edf3fc;border-bottom:1px solid #d4e0f1"><h2 style="font-size:17px;margin:0">Email Record</h2><p id="emailViewTitle" style="font-size:12px;margin:6px 0 0;overflow-wrap:anywhere"></p></div>
<dl id="emailViewBody" style="padding:16px 20px;margin:0;display:grid;grid-template-columns:130px 1fr;gap:8px 12px;font-size:13px"></dl>
<div style="padding:12px 20px;background:#f7faff;display:flex;justify-content:flex-end;gap:8px"><button type="button" class="btn-custom btn-custom-secondary" onclick="document.getElementById('emailViewDialog').close()">Close</button></div>
</dialog><style>#emailViewDialog::backdrop{background:#112b4866;backdrop-filter:blur(4px)}#emailViewBody dt{color:#64748b;font-weight:600}#emailViewBody dd{margin:0;overflow-wrap:anywhere}</style>
<script src="https://code.jquery.com/jquery-3.6.0.min.js"></script>
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/js/bootstrap.bundle.min.js"></script>
<?php if ($is_admin): ?>
<script src="js/email_import_dialog.js?v=<?= filemtime(__DIR__ . '/js/email_import_dialog.js') ?>"></script>
<?php endif; ?>
<script>
    // Toggle between Unlock view and Change Master Password view
    function toggleMasterPasswordView(mode) {
        const unlockView = document.getElementById('modalUnlockView');
        const changeView = document.getElementById('modalChangeView');
        const modalTitle = document.getElementById('masterModalTitle');
        const unlockErr = document.getElementById('unlockError');
        const changeErr = document.getElementById('changeError');
        const changeSucc = document.getElementById('changeSuccess');

        if (unlockErr) unlockErr.classList.add('d-none');
        if (changeErr) changeErr.classList.add('d-none');
        if (changeSucc) changeSucc.classList.add('d-none');

        if (mode === 'change') {
            unlockView.classList.add('d-none');
            changeView.classList.remove('d-none');
            if (modalTitle) {
                modalTitle.innerHTML = `
                    <div class="rounded-circle bg-warning bg-opacity-10 text-warning p-2 d-flex align-items-center justify-content-center" style="width: 32px; height: 32px;">
                        <i class="fas fa-key"></i>
                    </div>
                    <span>Change My Password</span>
                `;
            }
            setTimeout(() => {
                const inp = document.getElementById('currMasterPass');
                if (inp) inp.focus();
            }, 100);
        } else {
            changeView.classList.add('d-none');
            unlockView.classList.remove('d-none');
            if (modalTitle) {
                modalTitle.innerHTML = `
                    <div class="rounded-circle bg-primary bg-opacity-10 text-primary p-2 d-flex align-items-center justify-content-center" style="width: 32px; height: 32px;">
                        <i class="fas fa-shield-alt"></i>
                    </div>
                    <span>Administrator Verification</span>
                `;
            }
            setTimeout(() => {
                const inp = document.getElementById('authPinInput');
                if (inp) inp.focus();
            }, 100);
        }
    }

    // Super Admin password unlock / lock AJAX helpers
    function submitUnlockPassword(e) {
        if (e) e.preventDefault();
        const pin = document.getElementById('authPinInput').value.trim();
        const errDiv = document.getElementById('unlockError');
        const btn = document.getElementById('btnSubmitUnlock');

        if (!pin) {
            errDiv.innerText = 'Please enter an authorization PIN or password.';
            errDiv.classList.remove('d-none');
            return;
        }

        btn.disabled = true;
        btn.innerHTML = '<i class="fas fa-spinner fa-spin me-1"></i> Verifying...';

        $.post('email_info.php', { ajax_action: 'unlock_passwords', auth_pin: pin }, function(res) {
            btn.disabled = false;
            btn.innerHTML = '<i class="fas fa-unlock-alt me-1"></i> Verify & Reveal';
            if (res.status === 'success') {
                window.location.reload();
            } else {
                errDiv.innerText = res.message || 'Authorization failed.';
                errDiv.classList.remove('d-none');
            }
        }, 'json').fail(function() {
            btn.disabled = false;
            btn.innerHTML = '<i class="fas fa-unlock-alt me-1"></i> Verify & Reveal';
            errDiv.innerText = 'Network error during authorization.';
            errDiv.classList.remove('d-none');
        });
    }

    // Submit Change Master Password AJAX
    function submitChangeMasterPassword(e) {
        if (e) e.preventDefault();
        const currentPass = document.getElementById('currMasterPass').value.trim();
        const newPass = document.getElementById('newMasterPass').value.trim();
        const confirmPass = document.getElementById('confirmMasterPass').value.trim();
        const errDiv = document.getElementById('changeError');
        const succDiv = document.getElementById('changeSuccess');
        const btn = document.getElementById('btnSubmitChangePass');

        errDiv.classList.add('d-none');
        succDiv.classList.add('d-none');

        if (!currentPass || !newPass || !confirmPass) {
            errDiv.innerText = 'Please fill out all fields.';
            errDiv.classList.remove('d-none');
            return;
        }

        if (newPass !== confirmPass) {
            errDiv.innerText = 'New password and confirmation do not match.';
            errDiv.classList.remove('d-none');
            return;
        }

        if (newPass.length < 4) {
            errDiv.innerText = 'New password must be at least 4 characters long.';
            errDiv.classList.remove('d-none');
            return;
        }

        btn.disabled = true;
        btn.innerHTML = '<i class="fas fa-spinner fa-spin me-1"></i> Updating...';

        $.post('email_info.php', {
            ajax_action: 'change_master_password',
            current_password: currentPass,
            new_password: newPass,
            confirm_password: confirmPass
        }, function(res) {
            btn.disabled = false;
            btn.innerHTML = '<i class="fas fa-save me-1"></i> Update Password';
            if (res.status === 'success') {
                succDiv.innerText = res.message || 'Master password updated successfully!';
                succDiv.classList.remove('d-none');
                setTimeout(() => {
                    window.location.reload();
                }, 1200);
            } else {
                errDiv.innerText = res.message || 'Failed to update master password.';
                errDiv.classList.remove('d-none');
            }
        }, 'json').fail(function() {
            btn.disabled = false;
            btn.innerHTML = '<i class="fas fa-save me-1"></i> Update Password';
            errDiv.innerText = 'Network error during password update.';
            errDiv.classList.remove('d-none');
        });
    }

    function togglePasswordLock(unlock) {
        if (!unlock) {
            $.post('email_info.php', { ajax_action: 'lock_passwords' }, function() {
                window.location.reload();
            }, 'json');
        }
    }
    // Fade out alert
    window.addEventListener('DOMContentLoaded', () => {
        const msg = document.getElementById('messageAlert');
        if (msg) {
            setTimeout(() => {
                msg.style.transition = 'opacity 0.5s ease';
                msg.style.opacity = '0';
                setTimeout(() => msg.remove(), 500);
            }, 3000);
        }
    });

    // Password generator matching pattern: 1 Upper, 2 Lower, 1 Upper, 4 digits (1000-9999), 1 Special (% or &)
    function generatePassword() {
        const upper = "ABCDEFGHIJKLMNOPQRSTUVWXYZ";
        const lower = "abcdefghijklmnopqrstuvwxyz";
        const specials = ["%", "&"];

        const c1 = upper.charAt(Math.floor(Math.random() * upper.length));
        const c2 = lower.charAt(Math.floor(Math.random() * lower.length));
        const c3 = lower.charAt(Math.floor(Math.random() * lower.length));
        const c4 = upper.charAt(Math.floor(Math.random() * upper.length));
        const num = Math.floor(1000 + Math.random() * 9000); // 1000-9999
        const spec = specials[Math.floor(Math.random() * specials.length)];

        const pass = `${c1}${c2}${c3}${c4}${num}${spec}`;
        const passInput = document.getElementById('password');
        if (passInput) {
            passInput.value = pass;
            passInput.focus();
            passInput.select();
        }
    }

    // Lock even when the page is left open or restored from the browser back cache.
    // Use server-calculated remaining time; workstation clock differences must not relock the page.
    const emailInfoRemainingMs = <?= max(0, 600 - (time() - (int)($_SESSION['auth_unlocked_time_email_info_'.($_SESSION['emp_id'] ?? '')] ?? 0))) ?> * 1000;
    const emailInfoDeadline = performance.now() + emailInfoRemainingMs;
    const lockExpiredEmailInfo = () => {
        if (performance.now() >= emailInfoDeadline) location.replace('email_info.php?relock=1');
    };
    setTimeout(lockExpiredEmailInfo, emailInfoRemainingMs);
    window.addEventListener('pageshow', event => { if (event.persisted) location.replace('email_info.php?relock=1'); else lockExpiredEmailInfo(); });
    document.addEventListener('visibilitychange', lockExpiredEmailInfo);

    let handoverActionButton = null;
    // Read-only details of one email record, including the requisition it was created for
    function viewEmailRecord(row) {
        const body = document.getElementById('emailViewBody');
        body.replaceChildren();
        document.getElementById('emailViewTitle').textContent = row.email || '';
        const fields = [['Company','company'],['Employee','name'],['Employee ID','emp_id'],['Corporate Email','email'],['Department','department'],['Section','section'],['Designation','designation'],['Requisition','requisition'],['Request Status','requisition_status'],['Created By','created_by'],['Created Date','created_at']];
        if (Object.prototype.hasOwnProperty.call(row, 'password')) fields.splice(4, 0, ['Password','password']);
        for (const [label, key] of fields) {
            const dt = document.createElement('dt'); dt.textContent = label;
            const dd = document.createElement('dd');
            const value = (row[key] ?? '').toString().trim();
            if (key === 'requisition' && value) {
                const a = document.createElement('a'); a.href = 'email_requisition_progress.php?req_id=' + encodeURIComponent(value); a.textContent = value; dd.append(a);
            } else {
                dd.textContent = value || (key === 'requisition' ? 'Not created from a requisition' : '—');
            }
            body.append(dt, dd);
        }
        document.getElementById('emailViewDialog').showModal();
    }

    function openEmailHandover(row, button) {
        const dialog=document.getElementById('emailHandoverDialog');
        dialog.querySelector('form').reset();
        dialog.querySelector('[role="alert"]').textContent='';
        document.getElementById('handoverAccountId').value=row.account_id;
        document.getElementById('handoverItemId').value=row.item_id;
        document.getElementById('handoverEmailLabel').textContent=row.email+' — '+row.req_id;
        handoverActionButton=button;
        if (!dialog.open) dialog.showModal();
    }
    async function confirmEmailHandover(event) {
        event.preventDefault();
        const form=document.querySelector('#emailHandoverDialog form'), submit=form.querySelector('[data-confirm-handover]'), error=form.querySelector('[role="alert"]');
        if (!form.reportValidity()) return;
        if (submit.disabled) return;
        submit.disabled=true;error.textContent='';
        try {
            const body=new FormData(form);body.set('handover_ajax','1');
            const response=await fetch('email_handover.php',{method:'POST',body,credentials:'same-origin',redirect:'error',headers:{Accept:'application/json'}});
            if (!(response.headers.get('content-type')||'').includes('application/json')) throw Error('Your Email Info access expired. Unlock the page again to continue.');
            const result=await response.json();
            if (!response.ok||!result.success) throw Error(result.message||'Handover could not be saved.');
            if (handoverActionButton) {const badge=document.createElement('span');badge.className='badge bg-success';badge.textContent='Handed Over '+result.date;handoverActionButton.replaceWith(badge);}
            document.getElementById('emailHandoverDialog').close();
        } catch (problem) {error.textContent=problem.message||'Connection failed. Please try again.';}
        finally {submit.disabled=false;}
    }
    const pendingEmailRequests = <?= json_encode($pendingEmailRequests, JSON_HEX_TAG|JSON_HEX_AMP|JSON_HEX_APOS|JSON_HEX_QUOT) ?>;
    function addRequestedEmail(index) {
        const row = pendingEmailRequests[index];
        if (!row) return;
        const form = document.querySelector('#emailForm form');
        form.reset();
        document.getElementById('id').value = '';
        document.getElementById('request_item_id').value = row.item_id;
        for (const field of ['company','email','emp_id','name','designation','department','section']) document.getElementById(field).value = row[field] || '';
        document.getElementById('password').value = '';
        document.getElementById('selectedEmailRequest').textContent = 'Selected request: ' + row.req_id + ' — ' + row.email;
        toggleEmailForm(true);
        document.getElementById('emailForm').scrollIntoView({behavior:'smooth',block:'center'});
    }
    document.querySelector('#emailForm form').addEventListener('reset', () => {
        document.getElementById('request_item_id').value = '';
        document.getElementById('selectedEmailRequest').textContent = '';
    });

    // Edit functionality
    function editRow(row) {
        document.getElementById('request_item_id').value='';
        document.getElementById('selectedEmailRequest').textContent='';
        // Expand form if collapsed
        toggleEmailForm(true);

        document.getElementById('id').value = row.id;
        document.getElementById('company').value = row.company;
        document.getElementById('email').value = row.email;
        if (document.getElementById('password')) {
            document.getElementById('password').value = row.password || '';
        }
        document.getElementById('name').value = row.name;
        document.getElementById('designation').value = row.designation;
        document.getElementById('department').value = row.department;
        document.getElementById('section').value = row.section || '';
        document.getElementById('emp_id').value = row.emp_id || '';
        if (document.getElementById('created_by')) {
            document.getElementById('created_by').value = row.created_by || '';
        }
        document.getElementById('emailForm').scrollIntoView({ behavior: 'smooth' });
    }

    // Toggle form visibility
    function toggleEmailForm(forceOpen = null) {
        const container = document.getElementById('emailFormContainer');
        const btn = document.getElementById('toggleFormBtn');

        if (!container || !btn) return;

        const isShown = container.classList.contains('show');
        const shouldOpen = (forceOpen !== null) ? forceOpen : !isShown;
        btn.setAttribute('aria-expanded', String(shouldOpen));

        if (shouldOpen) {
            const bsCollapse = new bootstrap.Collapse(container, { toggle: false });
            bsCollapse.show();
            btn.innerHTML = '<i class="fas fa-chevron-up me-1"></i> Hide Form';
        } else {
            const bsCollapse = new bootstrap.Collapse(container, { toggle: false });
            bsCollapse.hide();
            btn.innerHTML = '<i class="fas fa-chevron-down me-1"></i> Show Form';
        }
    }

    // Client-side filtering logic
    function filterTable() {
        const searchInput = document.getElementById('searchInput').value.toLowerCase();
        const companyFilter = document.getElementById('companyFilter').value.toLowerCase();
        const deptFilter = document.getElementById('departmentFilter').value.toLowerCase();
        const rows = document.querySelectorAll('.table-row');
        let visible = 0;

        rows.forEach(row => {
            const text = row.innerText.toLowerCase();
            const company = row.getAttribute('data-company').toLowerCase();
            const department = row.getAttribute('data-department').toLowerCase();

            const matchesSearch = text.includes(searchInput);
            const matchesCompany = companyFilter === '' || company === companyFilter;
            const matchesDept = deptFilter === '' || department === deptFilter;

            if (matchesSearch && matchesCompany && matchesDept) {
                row.style.display = '';
                visible++;
            } else {
                row.style.display = 'none';
            }
        });
        document.getElementById('emailVisibleCount').textContent = visible + ' shown';
        const emptyRow = document.getElementById('emailFilterEmpty');
        if (emptyRow) emptyRow.hidden = visible > 0;
    }

    const searchInput = document.getElementById('searchInput');
    if (searchInput) searchInput.addEventListener('input', filterTable);

    const compFilter = document.getElementById('companyFilter');
    if (compFilter) compFilter.addEventListener('change', filterTable);

    const deptFilter = document.getElementById('departmentFilter');
    if (deptFilter) deptFilter.addEventListener('change', filterTable);

    document.getElementById('emailResetFilters').addEventListener('click', () => {
        searchInput.value = '';
        compFilter.selectedIndex = 0;
        deptFilter.selectedIndex = 0;
        filterTable();
    });
</script>
<script>
    // Auto-fill employee details (Section, Designation, Department, Name) from Employee Info
    // when an Employee ID is entered, same mechanism as the asset entry forms.
    $(document).ready(function() {
        var $empId = $('#emp_id');
        $empId.on('change blur', function() {
            var empId = $(this).val().trim();
            if (empId === '') return;

            $.post('fetch_employee.php', { emp_id: empId }, function(response) {
                try {
                    var res = typeof response === 'object' ? response : JSON.parse(response);
                    if (res.status === 'success' && res.data) {
                        if (res.data.name) $('#name').val(res.data.name);
                        if (res.data.designation) $('#designation').val(res.data.designation);
                        if (res.data.department) $('#department').val(res.data.department);
                        if (res.data.section) $('#section').val(res.data.section);
                        if (res.data.company) $('#company').val(res.data.company);
                    }
                } catch (e) {
                    console.error('Error fetching employee details:', e);
                }
            });
        });
    });
</script>
<?php include 'footer.php'; ?>
</body>
</html>
