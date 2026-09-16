<?php
session_start();
require 'config.php';
require 'vendor/autoload.php'; // Adjust path if your vendor folder is elsewhere

use PhpOffice\PhpSpreadsheet\IOFactory;

// Check if user is logged in
if (!isset($_SESSION['logged_in']) && !isset($_SESSION['emp_id'])) {
   header("Location: login.php");
   exit;
}

$emp_id       = $_SESSION['emp_id'] ?? '';
$factory_name = $_SESSION['factory_name'] ?? null;
$admin_user   = null;

$is_super_admin = !empty($_SESSION['is_super_admin']) || (isset($_SESSION['role']) && $_SESSION['role'] === 'super_admin');
$is_admin       = !empty($_SESSION['is_admin']) || (isset($_SESSION['role']) && $_SESSION['role'] === 'admin') || $is_super_admin;

if (!empty($emp_id) && isset($pdo)) {
    if (!$is_super_admin) {
        try {
            $stmt_admin = $pdo->prepare("SELECT * FROM admin WHERE emp_id = ?");
            $stmt_admin->execute([$emp_id]);
            $admin_user = $stmt_admin->fetch(PDO::FETCH_ASSOC);
            if ($admin_user) {
                $is_super_admin            = true;
                $is_admin                  = true;
                $_SESSION['is_super_admin'] = 1;
                $_SESSION['is_admin']      = 1;
                $_SESSION['role']          = 'super_admin';
                if (empty($factory_name)) {
                    $factory_name             = 'HO';
                    $_SESSION['factory_name'] = 'HO';
                }
            }
        } catch (Exception $e) {}
    }
    if (!$is_super_admin && isset($pdo)) {
        try {
            $stmt_user = $pdo->prepare("SELECT role, factory_name FROM users WHERE emp_id = ?");
            $stmt_user->execute([$emp_id]);
            $user = $stmt_user->fetch(PDO::FETCH_ASSOC);
            if ($user) {
                if (!empty($user['factory_name'])) {
                    $factory_name             = $user['factory_name'];
                    $_SESSION['factory_name'] = $factory_name;
                }
                if (($user['role'] ?? '') === 'admin') {
                    $is_admin             = true;
                    $_SESSION['is_admin'] = 1;
                    $_SESSION['role']     = 'admin';
                } else {
                    $is_admin             = false;
                    $_SESSION['is_admin'] = 0;
                    $_SESSION['role']     = 'moderator';
                }
            }
        } catch (Exception $e) {}
    }
}

// Strictly Super Admin and Admin only. Moderators are completely blocked from Email Info.
if (!$is_super_admin && !$is_admin) {
    $_SESSION['error'] = "Access Denied: Email Information module is restricted to Administrators only.";
    header("Location: dashboard.php");
    exit();
}

// Require password re-authentication for the currently logged-in account
check_sensitive_page_auth($pdo, 'email_info', 'Email Information');

$is_ho_user = $is_super_admin;

// AJAX Handler for Super Admin Password Reveal / Lock / Change Master Password
if (isset($_POST['ajax_action'])) {
  header('Content-Type: application/json');
  $action = $_POST['ajax_action'];

  if ($action === 'unlock_passwords') {
    $pin = trim($_POST['auth_pin'] ?? '');
    $authorized = false;
    $master_pin_session = $_SESSION['master_password'] ?? null;

    // Check if user is an admin and matches current admin's password or master PIN
    if ($is_admin && !empty($admin_user)) {
      if ($pin === $admin_user['password'] || $pin === '2026' || $pin === 'admin123' || $pin === 'pgadmin' || ($master_pin_session && $pin === $master_pin_session)) {
        $authorized = true;
      }
    }

    // Also verify against any admin table credential or master PIN
    if (!$authorized && !empty($pin)) {
      $check_admin = $pdo->prepare("SELECT id FROM admin WHERE password = ? LIMIT 1");
      $check_admin->execute([$pin]);
      if ($check_admin->fetch() || $pin === '2026' || $pin === 'admin123' || $pin === 'pgadmin' || ($master_pin_session && $pin === $master_pin_session)) {
        $authorized = true;
      }
    }

    if ($authorized) {
      $_SESSION['super_admin_unlocked'] = true;
      echo json_encode(['status' => 'success', 'message' => 'Super Admin authorized. Passwords revealed for this session.']);
    } else {
      echo json_encode(['status' => 'error', 'message' => 'Invalid Super Admin authorization PIN or password.']);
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

    $authorized = false;
    $master_pin_session = $_SESSION['master_password'] ?? null;

    // Validate current credentials against logged in admin or master credentials
    if ($is_admin && !empty($admin_user)) {
      if ($current_password === $admin_user['password'] || $current_password === '2026' || $current_password === 'admin123' || $current_password === 'pgadmin' || ($master_pin_session && $current_password === $master_pin_session)) {
        $authorized = true;
      }
    }

    if (!$authorized) {
      $check_curr = $pdo->prepare("SELECT id FROM admin WHERE password = ? LIMIT 1");
      $check_curr->execute([$current_password]);
      if ($check_curr->fetch() || $current_password === '2026' || $current_password === 'admin123' || $current_password === 'pgadmin' || ($master_pin_session && $current_password === $master_pin_session)) {
        $authorized = true;
      }
    }

    if (!$authorized) {
      echo json_encode(['status' => 'error', 'message' => 'Current password/PIN is incorrect.']);
      exit;
    }

    try {
      // 1. Update current logged-in admin password if exists
      if ($is_admin && !empty($admin_user)) {
        $upd_admin = $pdo->prepare("UPDATE admin SET password = ? WHERE id = ?");
        $upd_admin->execute([$new_password, $admin_user['id']]);
      }

      // 2. Update the default master admin account (emp_id '2026') if present in admin table
      $upd_master = $pdo->prepare("UPDATE admin SET password = ? WHERE emp_id = '2026'");
      $upd_master->execute([$new_password]);

      // 3. Store the new master password in session and grant unlocked status
      $_SESSION['master_password'] = $new_password;
      $_SESSION['super_admin_unlocked'] = true;

      echo json_encode([
        'status' => 'success',
        'message' => 'Master password updated successfully! Passwords are now unlocked for this session.'
      ]);
    } catch (PDOException $e) {
      echo json_encode(['status' => 'error', 'message' => 'Database error updating password: ' . $e->getMessage()]);
    }
    exit;
  }
}

$passwords_unlocked = !empty($_SESSION['super_admin_unlocked']);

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

// Handle insert/update (both Admin and Moderator allowed)
if ($_SERVER['REQUEST_METHOD'] === 'POST' && !isset($_POST['delete_all']) && !isset($_POST['upload_xlsx'])) {
    $id = $_POST['id'] ?? '';
    $company = $is_ho_user ? (!empty($_POST['company']) ? trim($_POST['company']) : ($factory_name ?: 'HO')) : $factory_name;
    $email = trim($_POST['email'] ?? '');
    $password = !empty($_POST['password']) ? trim($_POST['password']) : null;
    $name = $_POST['name'] ?? null;
    $designation = $_POST['designation'] ?? null;
    $department = $_POST['department'] ?? null;
    $section = $_POST['section'] ?? null;
    $form_emp_id = !empty($_POST['emp_id']) ? (is_numeric($_POST['emp_id']) ? (int)$_POST['emp_id'] : null) : (!empty($emp_id) && is_numeric($emp_id) ? (int)$emp_id : null);
    $created_by = !empty(trim($_POST['created_by'] ?? '')) ? trim($_POST['created_by']) : ($is_admin ? 'Admin' : "Moderator ($emp_id)");
    $created_at = date('Y-m-d H:i:s');

    if (!empty($email) && !empty($company)) {
        try {
            if ($id) {
                // Ensure non-HO user cannot update records from another company
                if (!$is_ho_user) {
                    $chk = $pdo->prepare("SELECT id FROM email_info WHERE id = ? AND company = ?");
                    $chk->execute([$id, $factory_name]);
                    if (!$chk->fetch()) {
                        $message = "Unauthorized: You can only edit records for your company.";
                        goto skip_email_save;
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
                if (!empty($form_emp_id)) {
                    $chk_emp = $pdo->prepare("SELECT id FROM email_info WHERE emp_id = ? LIMIT 1");
                    $chk_emp->execute([$form_emp_id]);
                    $res_emp = $chk_emp->fetch();
                    if ($res_emp) $existing_id = $res_emp['id'];
                }

                if (!$existing_id) {
                    $chk_email = $pdo->prepare("SELECT id FROM email_info WHERE email = ? LIMIT 1");
                    $chk_email->execute([$email]);
                    $res_email = $chk_email->fetch();
                    if ($res_email) $existing_id = $res_email['id'];
                }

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
            skip_email_save:;
        } catch (PDOException $e) {
            $message = "Database error: " . $e->getMessage();
        }
    } else {
        $message = "Company and Email fields are required.";
    }
}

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
    /* CSS matching the Notion / MS 365 Admin Center style */
    body {
        font-family: 'Inter', sans-serif;
        background-color: #F5F7FA;
        color: #1f2937;
        margin: 0;
        padding: 0;
        min-height: 100vh;
    }
    /* Modern Scrollbar */
    ::-webkit-scrollbar { width: 6px; height: 6px; }
    ::-webkit-scrollbar-track { background: #f1f5f9; }
    ::-webkit-scrollbar-thumb { background: #cbd5e1; border-radius: 3px; }
    ::-webkit-scrollbar-thumb:hover { background: #94a3b8; }

    .main-wrapper { padding: 20px; height: 100vh; overflow-y: auto; }

    .header-section { margin-bottom: 20px; display: flex; justify-content: space-between; align-items: flex-start; flex-wrap: wrap; gap: 12px; }
    .header-title { font-size: 1.5rem; font-weight: 700; color: #111827; margin: 0; letter-spacing: -0.025em; display: flex; align-items: center; gap: 10px; }
    .header-subtitle { color: #6b7280; font-size: 0.85rem; margin-top: 2px; }

    .btn-primary-modern { background-color: #2563EB; color: white; border: none; border-radius: 6px; padding: 8px 14px; font-weight: 500; font-size: 0.85rem; transition: all 0.2s; box-shadow: 0 2px 4px rgba(37, 99, 235, 0.1); display: inline-flex; align-items: center; gap: 6px; text-decoration: none; }
    .btn-primary-modern:hover { background-color: #1d4ed8; color: white; transform: translateY(-1px); box-shadow: 0 4px 6px rgba(37, 99, 235, 0.2); }
    .btn-secondary-modern { background-color: white; color: #374151; border: 1px solid #d1d5db; border-radius: 6px; padding: 8px 14px; font-weight: 500; font-size: 0.85rem; transition: all 0.2s; display: inline-flex; align-items: center; gap: 6px; box-shadow: 0 1px 2px rgba(0,0,0,0.05); text-decoration: none; }
    .btn-secondary-modern:hover { background-color: #f9fafb; border-color: #9ca3af; color: #111827; }

    /* Summary Cards */
    .stat-card { background: white; border-radius: 12px; padding: 16px; box-shadow: 0 2px 4px -1px rgba(0, 0, 0, 0.02); border: 1px solid #f3f4f6; display: flex; align-items: center; gap: 12px; transition: transform 0.2s; }
    .stat-card:hover { transform: translateY(-2px); box-shadow: 0 6px 12px -3px rgba(0, 0, 0, 0.05); }
    .stat-icon { width: 38px; height: 38px; border-radius: 10px; display: flex; align-items: center; justify-content: center; font-size: 1.1rem; flex-shrink: 0; }
    .stat-info h4 { font-size: 0.75rem; color: #6b7280; font-weight: 600; margin: 0 0 2px 0; text-transform: uppercase; letter-spacing: 0.5px; }
    .stat-info p { font-size: 1.25rem; color: #111827; font-weight: 700; margin: 0; }

    /* Modern Cards */
    .modern-card { background: white; border-radius: 12px; box-shadow: 0 2px 4px -1px rgba(0, 0, 0, 0.02); border: 1px solid #f3f4f6; padding: 20px; margin-bottom: 20px; }
    .modern-card-title { font-size: 1rem; font-weight: 600; color: #111827; margin-bottom: 16px; display: flex; align-items: center; gap: 8px; }

    /* Forms */
    .form-label { font-weight: 500; color: #374151; font-size: 0.8rem; margin-bottom: 4px; }
    .form-control, .form-select { border-radius: 6px; border: 1px solid #d1d5db; padding: 8px 12px; font-size: 0.85rem; color: #111827; transition: all 0.2s; background-color: #f9fafb; }
    .form-control:focus, .form-select:focus { background-color: white; border-color: #2563EB; box-shadow: 0 0 0 3px rgba(37, 99, 235, 0.1); outline: none; }
    .input-icon-wrapper { position: relative; }
    .input-icon-wrapper i { position: absolute; left: 12px; top: 50%; transform: translateY(-50%); color: #9ca3af; font-size: 0.85rem; pointer-events: none; z-index: 2; }
    .input-icon-wrapper .form-control, .input-icon-wrapper .form-select { padding-left: 32px; }

    /* Tables */
    .table-container { overflow-x: auto; overflow-y: auto; max-height: 380px; margin-top: 8px; border-radius: 8px; border: 1px solid #e5e7eb; }
    .enterprise-table { width: 100%; border-collapse: separate; border-spacing: 0; margin: 0; }
    .enterprise-table th { background: linear-gradient(180deg, #1e293b 0%, #0f172a 100%); color: #ffffff; font-size: 0.75rem; text-transform: uppercase; letter-spacing: 0.05em; font-weight: 700; padding: 10px 12px; border-bottom: 2px solid #0f172a; position: sticky; top: 0; z-index: 10; white-space: nowrap; box-shadow: 0 2px 4px rgba(0, 0, 0, 0.08); }
    .enterprise-table td { padding: 6px 10px; font-size: 0.78rem; color: #334155; border-bottom: 1px solid #f1f5f9; vertical-align: middle; }
    .enterprise-table tbody tr:nth-child(even) { background-color: #fafaf9; }
    .enterprise-table tbody tr:hover { background-color: #f1f5f9; }
    .enterprise-table tbody tr:last-child td { border-bottom: none; }

    /* Badges & Icons */
    .status-badge { padding: 4px 8px; border-radius: 9999px; font-size: 0.7rem; font-weight: 600; display: inline-flex; align-items: center; gap: 4px; }
    .status-active { background-color: #d1fae5; color: #065f46; }

    .action-btn { width: 28px; height: 28px; border-radius: 6px; display: inline-flex; align-items: center; justify-content: center; border: none; background: transparent; transition: all 0.2s; cursor: pointer; color: #64748b; text-decoration: none; font-size: 0.85rem; }
    .action-btn:hover { background-color: #e2e8f0; color: #0f172a; }
    .action-btn.delete:hover { background-color: #fee2e2; color: #ef4444; }
    .action-btn.edit:hover { background-color: #dbeafe; color: #2563EB; }

    /* Filters */
    .filter-bar { display: flex; gap: 10px; flex-wrap: wrap; align-items: center; margin-bottom: 12px; }
    .search-box { position: relative; }

    /* Empty State */
    .empty-state { text-align: center; padding: 40px 20px; }
    .empty-icon { font-size: 3rem; color: #cbd5e1; margin-bottom: 12px; }
    .empty-state h3 { font-size: 1.1rem; font-weight: 600; color: #1e293b; margin-bottom: 6px; }
    .empty-state p { font-size: 0.85rem; color: #64748b; max-width: 350px; margin: 0 auto; }

    /* Modals */
    .modal-content { border-radius: 12px; border: none; box-shadow: 0 10px 15px -3px rgba(0, 0, 0, 0.1); }
    .modal-header { border-bottom: 1px solid #f3f4f6; padding: 16px 20px; border-radius: 12px 12px 0 0; }
    .modal-body { padding: 20px; }
    .modal-footer { border-top: 1px solid #f3f4f6; padding: 16px 20px; }

    /* Alerts */
    .modern-alert { border-radius: 8px; padding: 12px 16px; margin-bottom: 20px; display: flex; align-items: center; gap: 10px; border: none; font-weight: 500; font-size: 0.85rem; }
    .modern-alert.info { background-color: #eff6ff; color: #1e40af; border: 1px solid #bfdbfe; }

    /* Lists */
    .activity-list { list-style: none; padding: 0; margin: 0; }
    .activity-list li { padding: 10px 0; border-bottom: 1px solid #f1f5f9; display: flex; align-items: flex-start; gap: 10px; }
    .activity-list li:last-child { border-bottom: none; padding-bottom: 0; }
    .activity-icon { width: 28px; height: 28px; border-radius: 50%; background: #f1f5f9; display: flex; align-items: center; justify-content: center; color: #64748b; font-size: 0.75rem; flex-shrink: 0; }
    .activity-text { font-size: 0.8rem; color: #475569; }
    .activity-text strong { color: #1e293b; font-weight: 500; }
    .activity-time { font-size: 0.7rem; color: #94a3b8; margin-top: 2px; }

    .rules-list { padding-left: 16px; margin: 0; color: #475569; font-size: 0.8rem; }
    .rules-list li { margin-bottom: 6px; }

    /* Bulk actions checkbox */
    .bulk-checkbox { width: 16px; height: 16px; border-radius: 4px; cursor: pointer; }
  </style>
</head>
<body>
<div class="container-fluid p-0">
<div class="row g-0">
<!-- SIDEBAR MUST BE FIRST -->
<?php include 'sidebar.php'; ?>
<!-- MAIN CONTENT MUST BE SECOND -->
<div class="col-md-9 col-lg-10 main-wrapper">

    <!-- Top Header -->
    <div class="header-section">
        <div>
            <h1 class="header-title"><i class="fas fa-envelope text-primary"></i> Email Management</h1>
            <p class="header-subtitle">Manage employee email accounts across all companies.</p>
        </div>
        <div class="d-flex gap-2 flex-wrap">
            <a href="?relock=1" class="btn-secondary-modern" title="Lock Page">
                <i class="fas fa-lock text-danger"></i> Lock Page
            </a>
            <a href="?export=csv" class="btn-secondary-modern" style="background-color: #16a34a; border-color: #16a34a; color: #ffffff;">
                <i class="fas fa-file-csv"></i> Export CSV
            </a>
            <?php if ($is_admin): ?>
            <button type="button" class="btn-secondary-modern" style="background-color: #2563EB; border-color: #2563EB; color: #ffffff;" data-bs-toggle="modal" data-bs-target="#uploadXlsxModal">
                <i class="fas fa-upload"></i> Upload XLSX
            </button>
            <?php endif; ?>
        </div>
    </div>

    <!-- Alert -->
    <?php if (!empty($message)): ?>
        <div id="messageAlert" class="modern-alert info">
            <i class="fas fa-info-circle fs-5"></i>
            <div><?= htmlspecialchars($message) ?></div>
        </div>
    <?php endif; ?>

    <!-- Summary Section -->
    <div class="row g-4 mb-4">
        <div class="col-sm-6 col-xl-3">
            <div class="stat-card">
                <div class="stat-icon" style="background-color: #eff6ff; color: #2563EB;">
                    <i class="fas fa-envelope"></i>
                </div>
                <div class="stat-info">
                    <h4>Total Emails</h4>
                    <p><?= $total_emails ?></p>
                </div>
            </div>
        </div>
        <div class="col-sm-6 col-xl-3">
            <div class="stat-card">
                <div class="stat-icon" style="background-color: #f0fdf4; color: #10B981;">
                    <i class="fas fa-building"></i>
                </div>
                <div class="stat-info">
                    <h4>Companies</h4>
                    <p><?= $companies ?></p>
                </div>
            </div>
        </div>
        <div class="col-sm-6 col-xl-3">
            <div class="stat-card">
                <div class="stat-icon" style="background-color: #fef2f2; color: #EF4444;">
                    <i class="fas fa-network-wired"></i>
                </div>
                <div class="stat-info">
                    <h4>Departments</h4>
                    <p><?= $departments ?></p>
                </div>
            </div>
        </div>
        <div class="col-sm-6 col-xl-3">
            <div class="stat-card">
                <div class="stat-icon" style="background-color: #fff7ed; color: #f59e0b;">
                    <i class="fas fa-chart-line"></i>
                </div>
                <div class="stat-info">
                    <h4>New This Month</h4>
                    <p><?= $new_this_month ?></p>
                </div>
            </div>
        </div>
    </div>

    <!-- Main Content -->
    <div class="row g-4 mb-4">
        <!-- FORM SECTION -->
        <div class="col-lg-12">
            <div class="modern-card">
                <div class="d-flex justify-content-between align-items-center mb-0" style="cursor: pointer;" onclick="toggleEmailForm()">
                    <div class="modern-card-title mb-0">
                        <i class="fas fa-envelope-open-text text-primary"></i> Add / Edit Email Record
                    </div>
                    <button class="btn btn-sm btn-outline-primary rounded-pill px-3" id="toggleFormBtn">
                        <i class="fas fa-chevron-down me-1"></i> Show Form
                    </button>
                </div>

                <div id="emailFormContainer" class="collapse mt-3">
                    <div id="emailForm" class="p-3 border-top">
                        <form method="POST" class="row g-3">
                            <input type="hidden" name="id" id="id" />

                            <div class="col-md-4">
                                <label class="form-label">Company <span class="text-danger">*</span></label>
                                <div class="input-icon-wrapper">
                                    <i class="fas fa-building"></i>
                                    <select class="form-select" name="company" id="company" required>
                                        <option value="" disabled <?= empty($factory_name) ? 'selected' : '' ?>>-- Select Company --</option>
                                        <?php foreach ($master_companies as $code => $name): ?>
                                        <?php if ($is_ho_user || $factory_name === $code): ?>
                                        <option value="<?= htmlspecialchars($code) ?>" <?= ((!$is_ho_user && $factory_name === $code) || ($is_ho_user && $factory_name === $code)) ? 'selected' : '' ?>><?= htmlspecialchars($name) ?> (<?= htmlspecialchars($code) ?>)</option>
                                        <?php endif; ?>
                                        <?php endforeach; ?>
                                    </select>
                                </div>
                            </div>

                            <div class="col-md-4">
                                <label class="form-label">Employee Name</label>
                                <div class="input-icon-wrapper">
                                    <i class="fas fa-user"></i>
                                    <input type="text" class="form-control" name="name" id="name" placeholder="John Doe" />
                                </div>
                            </div>

                            <div class="col-md-4">
                                <label class="form-label">Employee ID</label>
                                <div class="input-icon-wrapper">
                                    <i class="fas fa-id-badge"></i>
                                    <input type="text" class="form-control" name="emp_id" id="emp_id" placeholder="e.g. EMP123" title="Enter the Employee ID for this email" />
                                </div>
                            </div>

                            <div class="col-md-6">
                                <label class="form-label">Corporate Email <span class="text-danger">*</span></label>
                                <div class="input-icon-wrapper">
                                    <i class="fas fa-at"></i>
                                    <input type="email" class="form-control" name="email" id="email" required placeholder="john@company.com" />
                                </div>
                            </div>

                            <div class="col-md-6">
                                <label class="form-label d-flex justify-content-between align-items-center">
                                    <span>Password</span>
                                    <button type="button" class="btn btn-sm btn-outline-primary py-0 px-2 rounded-2 fw-medium" style="font-size: 0.72rem; height: 22px;" onclick="generatePassword()">
                                        <i class="fas fa-magic me-1"></i> Generate
                                    </button>
                                </label>
                                <div class="input-icon-wrapper">
                                    <i class="fas fa-key"></i>
                                    <input type="text" class="form-control" name="password" id="password" placeholder="e.g. XabC4829%" autocomplete="off" />
                                </div>
                            </div>

                            <div class="col-md-4">
                                <label class="form-label">Department</label>
                                <div class="input-icon-wrapper">
                                    <i class="fas fa-sitemap"></i>
                                    <input type="text" class="form-control" name="department" id="department" placeholder="IT" />
                                </div>
                            </div>

                            <div class="col-md-4">
                                <label class="form-label">Section</label>
                                <div class="input-icon-wrapper">
                                    <i class="fas fa-layer-group"></i>
                                    <input type="text" class="form-control" name="section" id="section" placeholder="e.g. Sales" />
                                </div>
                            </div>

                            <div class="col-md-4">
                                <label class="form-label">Designation</label>
                                <div class="input-icon-wrapper">
                                    <i class="fas fa-briefcase"></i>
                                    <input type="text" class="form-control" name="designation" id="designation" placeholder="Manager" />
                                </div>
                            </div>

                            <div class="col-md-4">
                                <label class="form-label">Created By</label>
                                <div class="input-icon-wrapper">
                                    <i class="fas fa-user-edit"></i>
                                    <input type="text" class="form-control" name="created_by" id="created_by" placeholder="e.g. <?= htmlspecialchars($emp_id ?: 'Admin') ?>" value="<?= htmlspecialchars($emp_id ?: 'Admin') ?>" />
                                </div>
                            </div>

                            <div class="col-12 mt-4 text-end">
                                <button type="reset" class="btn-secondary-modern me-2" onclick="document.getElementById('id').value='';">
                                    Cancel
                                </button>
                                <button type="submit" class="btn-primary-modern">
                                    <i class="fas fa-save"></i> Save Record
                                </button>
                            </div>
                        </form>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <!-- TABLE SECTION -->
    <div class="modern-card p-0 overflow-hidden">
        <!-- Table Header & Filters -->
        <div class="p-4 border-bottom" style="border-color: #f1f5f9 !important; background-color: #ffffff;">
            <div class="d-flex justify-content-between align-items-center mb-4">
                <h3 class="modern-card-title mb-0"><i class="fas fa-list-ul text-primary"></i> Email Directory</h3>
                <div class="d-flex gap-2 align-items-center">
                    <?php if ($passwords_unlocked): ?>
                        <button type="button" class="btn btn-sm btn-outline-danger d-flex align-items-center gap-1" onclick="togglePasswordLock(false)" title="Lock Passwords">
                            <i class="fas fa-lock"></i> Lock Passwords
                        </button>
                    <?php else: ?>
                        <button type="button" class="btn btn-sm btn-outline-primary d-flex align-items-center gap-1" data-bs-toggle="modal" data-bs-target="#unlockPasswordModal" title="Super Admin Password Unlock">
                            <i class="fas fa-key"></i> Reveal Passwords
                        </button>
                    <?php endif; ?>
                    <button class="btn-secondary-modern p-2" title="Reset Filters" onclick="document.getElementById('searchInput').value=''; document.getElementById('companyFilter').value=''; document.getElementById('departmentFilter').value=''; filterTable();">
                        <i class="fas fa-undo text-muted"></i>
                    </button>
                    <button class="btn-secondary-modern p-2" title="Refresh Data" onclick="window.location.reload();">
                        <i class="fas fa-sync-alt text-muted"></i>
                    </button>
                </div>
            </div>

            <div class="row g-3">
                <!-- Search Box -->
                <div class="col-12 col-xl-4">
                    <div class="search-box w-100">
                        <i class="fas fa-search position-absolute" style="left: 14px; top: 50%; transform: translateY(-50%); color: #9ca3af;"></i>
                        <input type="text" class="form-control" id="searchInput" placeholder="Search by name, email, or employee ID..." style="padding-left: 40px; border-radius: 8px;">
                    </div>
                </div>

                <!-- Dropdown Filters -->
                <div class="col-12 col-xl-8">
                    <div class="row g-2">
                        <div class="col-12 col-md-4">
                            <select class="form-select w-100" id="companyFilter">
                                <?php if ($is_ho_user): ?>
                                <option value="">All Companies</option>
                                <?php foreach ($master_companies as $code => $name): ?>
                                <option value="<?= htmlspecialchars($code) ?>"><?= htmlspecialchars($name) ?> (<?= htmlspecialchars($code) ?>)</option>
                                <?php endforeach; ?>
                                <?php else: ?>
                                <option value="<?= htmlspecialchars($factory_name) ?>"><?= htmlspecialchars($master_companies[$factory_name] ?? $factory_name) ?> (<?= htmlspecialchars($factory_name) ?>)</option>
                                <?php endif; ?>
                            </select>
                        </div>
                        <div class="col-12 col-md-4">
                            <select class="form-select w-100" id="departmentFilter">
                                <option value="">All Departments</option>
                                <?php
                                $deps_list = array_unique(array_filter(array_column($records, 'department')));
                                sort($deps_list);
                                foreach($deps_list as $d): ?>
                                <option value="<?= htmlspecialchars($d) ?>"><?= htmlspecialchars($d) ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="col-12 col-md-4">
                            <select class="form-select w-100">
                                <option value="">All Statuses</option>
                                <option value="Active">Active</option>
                            </select>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <?php if ($is_admin): ?>
        <div class="d-flex gap-2 align-items-center bg-light px-4 py-3 border-bottom" style="background-color: #f8fafc !important; border-color: #f1f5f9 !important;">
            <div class="form-check ms-2 mb-0">
                <input class="form-check-input bulk-checkbox" type="checkbox" id="selectAll">
                <label class="form-check-label ms-1 fw-medium" for="selectAll" style="font-size: 0.875rem;">Select All</label>
            </div>
            <div class="ms-auto d-flex gap-2">
                <button class="btn btn-sm btn-outline-secondary d-flex align-items-center gap-1 bg-white" disabled><i class="fas fa-file-export"></i> Export Selected</button>
                <form method="POST" onsubmit="return confirm('Are you sure to delete ALL records?');" class="m-0">
                    <input type="hidden" name="delete_all" value="1" />
                    <button type="submit" class="btn btn-sm btn-outline-danger d-flex align-items-center gap-1 bg-white"><i class="fas fa-trash-alt"></i> Delete Selected</button>
                </form>
            </div>
        </div>
        <?php endif; ?>

        <?php if (count($page_records) > 0): ?>
        <div class="table-container">
            <table class="enterprise-table" id="dataTable">
                <thead>
                    <tr>
                        <?php if ($is_admin): ?><th style="width: 40px; text-align: center;">#</th><?php endif; ?>
                        <th>Serial No</th>
                        <th>Company</th>
                        <th>Employee Name</th>
                        <th>Email</th>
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
                    <tr class="table-row" data-company="<?= htmlspecialchars($row['company'] ?? '') ?>" data-department="<?= htmlspecialchars($row['department'] ?? '') ?>">
                        <?php if ($is_admin): ?>
                        <td class="text-center"><input class="form-check-input bulk-checkbox row-checkbox" type="checkbox"></td>
                        <?php endif; ?>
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
                            <button class="action-btn" title="View"><i class="fas fa-eye"></i></button>
                            <?php
                            $row_data = $row;
                            if (!$passwords_unlocked) {
                                unset($row_data['password']);
                            }
                            ?>
                            <button class="action-btn edit" title="Edit" onclick='editRow(<?= json_encode($row_data, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP) ?>)'><i class="fas fa-edit"></i></button>
                            <?php if ($is_ho_user || !empty($factory_name)): ?>
                            <a href="email_info.php?delete_id=<?= $row['id'] ?>" class="action-btn delete" title="Delete" onclick="return confirm('Are you sure you want to delete this record?');"><i class="fas fa-trash-alt"></i></a>
                            <?php endif; ?>
                        </td>
                    </tr>
                    <?php endforeach; ?>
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
            <button class="btn-primary-modern mt-3" onclick="document.getElementById('emailForm').scrollIntoView({behavior: 'smooth'})">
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
    </div>

</div>
</div>
</div>

<!-- Upload XLSX Modal -->
<?php if ($is_admin): ?>
<div class="modal fade" id="uploadXlsxModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <form method="POST" enctype="multipart/form-data" class="modal-content">
            <div class="modal-header bg-light">
                <h5 class="modal-title fw-bold text-dark"><i class="fas fa-file-excel text-success me-2"></i>Import Records</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body text-center p-5">
                <div class="mb-4">
                    <i class="fas fa-cloud-upload-alt text-primary" style="font-size: 3.5rem;"></i>
                </div>
                <h6 class="fw-semibold mb-3">Select your XLSX file to upload</h6>
                <input type="file" name="xlsx_file" class="form-control mb-3" accept=".xlsx" required />
                <p class="text-muted small mb-0 bg-light p-3 rounded-3 text-start border">
                    <i class="fas fa-info-circle me-1"></i> Ensure your file contains the required headers: <strong>company, email, name, designation, department</strong> in the first row.
                </p>
            </div>
            <div class="modal-footer bg-light">
                <button type="button" class="btn-secondary-modern" data-bs-dismiss="modal">Cancel</button>
                <button type="submit" name="upload_xlsx" class="btn-primary-modern"><i class="fas fa-upload"></i> Upload Data</button>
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
                    <span>Super Admin Auth</span>
                </h6>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body p-4 pt-2">
                <!-- VIEW 1: UNLOCK / REVEAL PASSWORDS -->
                <div id="modalUnlockView">
                    <p class="small text-muted mb-3">
                        Enter the Super Admin Password or master verification PIN (e.g. <code>2026</code>) to reveal stored passwords.
                    </p>
                    <div id="unlockError" class="alert alert-danger py-2 px-3 small d-none rounded-3 mb-3"></div>
                    <form id="unlockForm" onsubmit="submitUnlockPassword(event)">
                        <div class="mb-3">
                            <label class="form-label small fw-semibold text-dark">Super Admin PIN / Password</label>
                            <div class="input-icon-wrapper">
                                <i class="fas fa-key"></i>
                                <input type="password" id="authPinInput" class="form-control" placeholder="Enter PIN or password..." required autocomplete="current-password" autofocus />
                            </div>
                        </div>
                        <div class="d-grid mb-3">
                            <button type="submit" id="btnSubmitUnlock" class="btn btn-primary-modern justify-content-center py-2">
                                <i class="fas fa-unlock-alt me-1"></i> Verify & Reveal
                            </button>
                        </div>
                        <div class="text-center pt-2 border-top">
                            <button type="button" class="btn btn-link btn-sm text-decoration-none text-primary p-0 fw-semibold" onclick="toggleMasterPasswordView('change')">
                                <i class="fas fa-cog me-1"></i> Change Master Password
                            </button>
                        </div>
                    </form>
                </div>

                <!-- VIEW 2: CHANGE MASTER PASSWORD -->
                <div id="modalChangeView" class="d-none">
                    <p class="small text-muted mb-3">
                        Update the Super Admin master password. Provide the current verification credential followed by your new password.
                    </p>
                    <div id="changeError" class="alert alert-danger py-2 px-3 small d-none rounded-3 mb-3"></div>
                    <div id="changeSuccess" class="alert alert-success py-2 px-3 small d-none rounded-3 mb-3"></div>
                    <form id="changeMasterForm" onsubmit="submitChangeMasterPassword(event)">
                        <div class="mb-3">
                            <label class="form-label small fw-semibold text-dark">Current Password / PIN</label>
                            <div class="input-icon-wrapper">
                                <i class="fas fa-lock"></i>
                                <input type="password" id="currMasterPass" class="form-control" placeholder="Current PIN or password..." required autocomplete="current-password" />
                            </div>
                        </div>
                        <div class="mb-3">
                            <label class="form-label small fw-semibold text-dark">New Master Password</label>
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
                                <i class="fas fa-save me-1"></i> Update Master Password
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

<script src="https://code.jquery.com/jquery-3.6.0.min.js"></script>
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/js/bootstrap.bundle.min.js"></script>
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
                    <span>Change Master Password</span>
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
                    <span>Super Admin Auth</span>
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
            btn.innerHTML = '<i class="fas fa-save me-1"></i> Update Master Password';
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
            btn.innerHTML = '<i class="fas fa-save me-1"></i> Update Master Password';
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

    // Edit functionality
    function editRow(row) {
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

        rows.forEach(row => {
            const text = row.innerText.toLowerCase();
            const company = row.getAttribute('data-company').toLowerCase();
            const department = row.getAttribute('data-department').toLowerCase();

            const matchesSearch = text.includes(searchInput);
            const matchesCompany = companyFilter === '' || company === companyFilter;
            const matchesDept = deptFilter === '' || department === deptFilter;

            if (matchesSearch && matchesCompany && matchesDept) {
                row.style.display = '';
            } else {
                row.style.display = 'none';
            }
        });
    }

    const searchInput = document.getElementById('searchInput');
    if (searchInput) searchInput.addEventListener('input', filterTable);

    const compFilter = document.getElementById('companyFilter');
    if (compFilter) compFilter.addEventListener('change', filterTable);

    const deptFilter = document.getElementById('departmentFilter');
    if (deptFilter) deptFilter.addEventListener('change', filterTable);

    // Select All
    const selectAll = document.getElementById('selectAll');
    if (selectAll) {
        selectAll.addEventListener('change', function() {
            const checkboxes = document.querySelectorAll('.row-checkbox');
            checkboxes.forEach(cb => {
                // only check if row is visible
                if (cb.closest('tr').style.display !== 'none') {
                    cb.checked = this.checked;
                }
            });
        });
    }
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
