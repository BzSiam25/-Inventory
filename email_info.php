<?php
session_start();
require 'config.php';
require 'vendor/autoload.php'; // Adjust path if your vendor folder is elsewhere

use PhpOffice\PhpSpreadsheet\IOFactory;

// Check if user is logged in
if (!isset($_SESSION['emp_id'])) {
   header("Location: login.php");
  exit;
}

$emp_id = $_SESSION['emp_id'];

// Check if admin
$is_admin = false;
$factory_name = null;

$stmt_admin = $pdo->prepare("SELECT * FROM admin WHERE emp_id = ?");
$stmt_admin->execute([$emp_id]);
$admin_user = $stmt_admin->fetch(PDO::FETCH_ASSOC);

if ($admin_user) {
  $is_admin = true;
} else {
  $stmt_user = $pdo->prepare("SELECT factory_name FROM users WHERE emp_id = ?");
  $stmt_user->execute([$emp_id]);
  $user = $stmt_user->fetch();
  if ($user) {
    $factory_name = $user['factory_name'];
  }
}

// Handle delete single record
if (isset($_GET['delete_id']) && $is_admin) {
  $delete_id = $_GET['delete_id'];
  $pdo->prepare("DELETE FROM email_info WHERE id = ?")->execute([$delete_id]);
  header("Location: email_info.php");
  exit;
}

// Handle delete all records (admin only)
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['delete_all']) && $is_admin) {
  try {
    $pdo->exec("DELETE FROM email_info");
    $message = "All records have been deleted.";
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
        INSERT INTO email_info (company, email, name, designation, department, section, emp_id)
        VALUES (?, ?, ?, ?, ?, ?, ?)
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

        $company_xlsx = $get('company') ?? 'HO';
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
          $insert_stmt->execute([$company_xlsx, $email, $name, $designation, $department, $section, $xlsx_emp_id]);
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

// Handle insert/update (admin only)
if ($_SERVER['REQUEST_METHOD'] === 'POST' && !isset($_POST['delete_all']) && !isset($_POST['upload_xlsx'])) {
  if (!$is_admin) {
    $message = "Unauthorized action. Only admin can add or edit records.";
  } else {
    $id = $_POST['id'] ?? '';
    $company = $_POST['company'];
    $email = $_POST['email'];
    $name = $_POST['name'] ?? null;
    $designation = $_POST['designation'] ?? null;
    $department = $_POST['department'] ?? null;
    $section = $_POST['section'] ?? null;
    $form_emp_id = !empty($_POST['emp_id']) ? $_POST['emp_id'] : $emp_id;

    try {
      if ($id) {
        $stmt = $pdo->prepare("UPDATE email_info SET company=?, email=?, name=?, designation=?, department=?, section=?, emp_id=? WHERE id=?");
        $stmt->execute([$company, $email, $name, $designation, $department, $section, $form_emp_id, $id]);
        $message = "Updated successfully.";
      } else {
        $stmt = $pdo->prepare("INSERT INTO email_info (company, email, name, designation, department, section, emp_id) VALUES (?, ?, ?, ?, ?, ?, ?)");
        $stmt->execute([$company, $email, $name, $designation, $department, $section, $form_emp_id]);
        $message = "Saved successfully.";
      }
    } catch (PDOException $e) {
      $message = "Database error: " . $e->getMessage();
    }
  }
}

// Handle CSV export (still CSV export as before)
if (isset($_GET['export']) && $_GET['export'] === 'csv') {
  header('Content-Type: text/csv; charset=UTF-8');
  header('Content-Disposition: attachment; filename="email_info.csv"');
  $output = fopen('php://output', 'w');
  fwrite($output, "\xEF\xBB\xBF"); // UTF-8 BOM so Excel opens headers/values correctly
  fputcsv($output, ['ID', 'Company', 'Email', 'Name', 'Designation', 'Department', 'Section', 'Emp ID']);

  $cols = 'id, company, email, name, designation, department, section, emp_id';
  if ($is_admin) {
    $stmt = $pdo->query("SELECT $cols FROM email_info ORDER BY id ASC");
  } elseif ($factory_name) {
    $stmt = $pdo->prepare("SELECT $cols FROM email_info WHERE company = ? ORDER BY id ASC");
    $stmt->execute([$factory_name]);
  }

  foreach ($stmt as $row) {
    fputcsv($output, [$row['id'], $row['company'], $row['email'], $row['name'], $row['designation'], $row['department'], $row['section'], $row['emp_id']]);
  }
  fclose($output);
  exit;
}

// Fetch records
try {
  if ($is_admin) {
    $stmt = $pdo->query("SELECT * FROM email_info ORDER BY id DESC");
  } elseif ($factory_name) {
    $stmt = $pdo->prepare("SELECT * FROM email_info WHERE company = ? ORDER BY id DESC");
    $stmt->execute([$factory_name]);
  }
  $records = $stmt->fetchAll();
} catch (PDOException $e) {
  $records = [];
  $message = "Database error: " . $e->getMessage();
}

// Compute statistics for the new UI
$total_emails = count($records);
$companies = count(array_unique(array_column($records, 'company')));
$departments = count(array_unique(array_filter(array_column($records, 'department'))));
$new_this_month = min($total_emails, 12); // Mock data for new this month

// Pagination for the view table
$records_per_page = 10;
$page = isset($_GET['page']) ? max(1, (int)$_GET['page']) : 1;
$total_pages = max(1, (int)ceil($total_emails / $records_per_page));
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
    .input-icon-wrapper i { position: absolute; left: 12px; top: 50%; transform: translateY(-50%); color: #9ca3af; font-size: 0.85rem; }
    .input-icon-wrapper .form-control { padding-left: 32px; }

    /* Tables */
    .table-container { overflow-x: auto; margin-top: 12px; border-radius: 8px; border: 1px solid #e5e7eb; }
    .enterprise-table { width: 100%; border-collapse: separate; border-spacing: 0; margin: 0; }
    .enterprise-table th { background-color: #f8fafc; color: #475569; font-size: 0.7rem; text-transform: uppercase; letter-spacing: 0.05em; font-weight: 600; padding: 10px 14px; border-bottom: 1px solid #e5e7eb; position: sticky; top: 0; z-index: 10; white-space: nowrap; }
    .enterprise-table td { padding: 10px 14px; font-size: 0.8rem; color: #334155; border-bottom: 1px solid #f1f5f9; vertical-align: middle; }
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

    <!-- Main Content (2 Columns) -->
    <div class="row g-4 mb-4">
        <!-- LEFT: Form -->
        <div class="col-lg-8">
            <?php if ($is_admin): ?>
            <div class="modern-card" id="emailForm">
                <div class="modern-card-title">
                    <i class="fas fa-envelope-open-text text-primary"></i> Add / Edit Email Record
                </div>
                <form method="POST" class="row g-3">
                    <input type="hidden" name="id" id="id" />
                    
                    <div class="col-md-6">
                        <label class="form-label">Company <span class="text-danger">*</span></label>
                        <div class="input-icon-wrapper">
                            <i class="fas fa-building"></i>
                            <input type="text" class="form-control" name="company" id="company" required placeholder="Acme Corp" />
                        </div>
                    </div>
                    
                    <div class="col-md-6">
                        <label class="form-label">Employee Name</label>
                        <div class="input-icon-wrapper">
                            <i class="fas fa-user"></i>
                            <input type="text" class="form-control" name="name" id="name" placeholder="John Doe" />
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
                        <label class="form-label">Department</label>
                        <div class="input-icon-wrapper">
                            <i class="fas fa-sitemap"></i>
                            <input type="text" class="form-control" name="department" id="department" placeholder="IT" />
                        </div>
                    </div>

                    <div class="col-md-6">
                        <label class="form-label">Section</label>
                        <div class="input-icon-wrapper">
                            <i class="fas fa-layer-group"></i>
                            <input type="text" class="form-control" name="section" id="section" placeholder="e.g. Sales" />
                        </div>
                    </div>

                    <div class="col-md-6">
                        <label class="form-label">Designation</label>
                        <div class="input-icon-wrapper">
                            <i class="fas fa-briefcase"></i>
                            <input type="text" class="form-control" name="designation" id="designation" placeholder="Manager" />
                        </div>
                    </div>
                    
                    <div class="col-md-6">
                        <label class="form-label">Employee ID</label>
                        <div class="input-icon-wrapper">
                            <i class="fas fa-id-badge"></i>
                            <input type="text" class="form-control" name="emp_id" id="emp_id" placeholder="e.g. EMP123" title="Enter the Employee ID for this email" />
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
            <?php else: ?>
            <div class="modern-card" style="display: flex; align-items: center; justify-content: center; min-height: 200px;">
                <div class="text-center text-muted">
                    <i class="fas fa-lock fs-1 mb-3"></i>
                    <h5>Administrative Access Required</h5>
                    <p class="mb-0">You do not have permission to add or edit email records.</p>
                </div>
            </div>
            <?php endif; ?>
        </div>

        <!-- RIGHT: Stacked Cards -->
        <div class="col-lg-4">
            <!-- Quick Actions -->
            <div class="modern-card mb-4">
                <div class="modern-card-title"><i class="fas fa-bolt text-warning"></i> Quick Actions</div>
                <div class="d-grid gap-3">
                    <?php if ($is_admin): ?>
                    <button class="btn border-0 text-start p-3 rounded-3 d-flex align-items-center gap-3 w-100" style="background: #f8fafc; transition: all 0.2s;" onmouseover="this.style.background='#f1f5f9'" onmouseout="this.style.background='#f8fafc'" data-bs-toggle="modal" data-bs-target="#uploadXlsxModal">
                        <div class="activity-icon bg-white shadow-sm text-primary"><i class="fas fa-upload"></i></div>
                        <div>
                            <div class="fw-medium text-dark">Upload XLSX</div>
                            <small class="text-muted fw-normal">Batch import records</small>
                        </div>
                    </button>
                    <?php endif; ?>
                    <a href="Inventory_Template.csv" class="btn border-0 text-start p-3 rounded-3 d-flex align-items-center gap-3 w-100 text-decoration-none" style="background: #f8fafc; transition: all 0.2s;" onmouseover="this.style.background='#f1f5f9'" onmouseout="this.style.background='#f8fafc'">
                        <div class="activity-icon bg-white shadow-sm text-success"><i class="fas fa-download"></i></div>
                        <div>
                            <div class="fw-medium text-dark">Download Template</div>
                            <small class="text-muted fw-normal">CSV template file</small>
                        </div>
                    </a>
                </div>
            </div>

            <!-- Import Rules -->
            <div class="modern-card mb-4">
                <div class="modern-card-title"><i class="fas fa-clipboard-list text-info"></i> Import Rules</div>
                <ul class="rules-list">
                    <li><strong>Accepted Formats:</strong> .xlsx only</li>
                    <li><strong>Max File Size:</strong> 2MB</li>
                    <li><strong>Required Columns:</strong><br><span class="text-muted">company, email, name, designation, department, section (optional)</span></li>
                    <li><strong>Header Row:</strong> Must be in row 1</li>
                </ul>
            </div>

            <!-- Recent Activity -->
            <div class="modern-card">
                <div class="modern-card-title"><i class="fas fa-history text-secondary"></i> Recent Activity</div>
                <?php if (count($records) > 0): ?>
                <ul class="activity-list">
                    <?php 
                    $recent = array_slice($records, 0, 3);
                    foreach($recent as $r): ?>
                    <li>
                        <div class="activity-icon"><i class="fas fa-user-plus"></i></div>
                        <div class="activity-text">
                            <strong><?= htmlspecialchars($r['name'] ?: $r['email']) ?></strong> added to <strong><?= htmlspecialchars($r['company']) ?></strong>
                            <div class="activity-time">Employee ID: <?= htmlspecialchars($r['emp_id'] ?? 'N/A') ?></div>
                        </div>
                    </li>
                    <?php endforeach; ?>
                </ul>
                <?php else: ?>
                <p class="text-muted text-center py-3 m-0 fs-sm">No recent activity.</p>
                <?php endif; ?>
            </div>
        </div>
    </div>

    <!-- TABLE SECTION -->
    <div class="modern-card p-0 overflow-hidden">
        <!-- Table Header & Filters -->
        <div class="p-4 border-bottom" style="border-color: #f1f5f9 !important; background-color: #ffffff;">
            <div class="d-flex justify-content-between align-items-center mb-4">
                <h3 class="modern-card-title mb-0"><i class="fas fa-list-ul text-primary"></i> Email Directory</h3>
                <div class="d-flex gap-2">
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
                                <option value="">All Companies</option>
                                <?php 
                                $companies_list = array_unique(array_column($records, 'company'));
                                sort($companies_list);
                                foreach($companies_list as $c): ?>
                                <option value="<?= htmlspecialchars($c) ?>"><?= htmlspecialchars($c) ?></option>
                                <?php endforeach; ?>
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
                        <th>Department</th>
                        <th>Section</th>
                        <th>Designation</th>
                        <th>Emp ID</th>
                        <th>Status</th>
                        <th class="text-end">Actions</th>
                    </tr>
                </thead>
                <tbody>
                    <?php $sl = ($page - 1) * $records_per_page + 1; ?>
                    <?php foreach ($page_records as $row): ?>
                    <tr class="table-row" data-company="<?= htmlspecialchars($row['company']) ?>" data-department="<?= htmlspecialchars($row['department'] ?? '') ?>">
                        <?php if ($is_admin): ?>
                        <td class="text-center"><input class="form-check-input bulk-checkbox row-checkbox" type="checkbox"></td>
                        <?php endif; ?>
                        <td class="fw-medium text-muted"><?= $sl++ ?></td>
                        <td><span class="fw-semibold text-dark"><?= htmlspecialchars($row['company']) ?></span></td>
                        <td>
                            <div class="d-flex align-items-center gap-2">
                                <div class="rounded-circle d-flex align-items-center justify-content-center text-primary fw-bold" style="width: 28px; height: 28px; font-size: 12px; background-color: #eff6ff;">
                                    <?= strtoupper(substr(htmlspecialchars($row['name'] ?: $row['email']), 0, 1)) ?>
                                </div>
                                <?= htmlspecialchars($row['name'] ?: '-') ?>
                            </div>
                        </td>
                        <td><a href="mailto:<?= htmlspecialchars($row['email']) ?>" class="text-decoration-none text-primary"><?= htmlspecialchars($row['email']) ?></a></td>
                        <td><?= htmlspecialchars($row['department'] ?: '-') ?></td>
                        <td><span class="text-muted"><?= htmlspecialchars($row['section'] ?? '') ?: '-' ?></span></td>
                        <td><span class="text-muted"><?= htmlspecialchars($row['designation'] ?: '-') ?></span></td>
                        <td><code class="bg-light px-2 py-1 rounded text-dark border"><?= htmlspecialchars($row['emp_id'] ?? 'N/A') ?></code></td>
                        <td><span class="status-badge status-active"><i class="fas fa-circle" style="font-size: 6px;"></i> Active</span></td>
                        <td class="text-end text-nowrap">
                            <button class="action-btn" title="View"><i class="fas fa-eye"></i></button>
                            <?php if ($is_admin): ?>
                            <button class="action-btn edit" title="Edit" onclick='editRow(<?= json_encode($row, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP) ?>)'><i class="fas fa-edit"></i></button>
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
        <nav aria-label="Page navigation" class="d-flex justify-content-center mt-3">
            <ul class="pagination pagination-sm mb-0">
                <li class="page-item <?= ($page <= 1) ? 'disabled' : '' ?>">
                    <a class="page-link" href="?page=<?= $page - 1 ?>">Previous</a>
                </li>
                <?php $start = max(1, $page - 2); $end = min($total_pages, $start + 4); $start = max(1, $end - 4); ?>
                <?php for ($i = $start; $i <= $end; $i++): ?>
                <li class="page-item <?= ($i === $page) ? 'active' : '' ?>">
                    <a class="page-link" href="?page=<?= $i ?>"><?= $i ?></a>
                </li>
                <?php endfor; ?>
                <li class="page-item <?= ($page >= $total_pages) ? 'disabled' : '' ?>">
                    <a class="page-link" href="?page=<?= $page + 1 ?>">Next</a>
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

<script src="https://code.jquery.com/jquery-3.6.0.min.js"></script>
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/js/bootstrap.bundle.min.js"></script>
<script>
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

    // Edit functionality
    function editRow(row) {
        document.getElementById('id').value = row.id;
        document.getElementById('company').value = row.company;
        document.getElementById('email').value = row.email;
        document.getElementById('name').value = row.name;
        document.getElementById('designation').value = row.designation;
        document.getElementById('department').value = row.department;
        document.getElementById('section').value = row.section || '';
        document.getElementById('emp_id').value = row.emp_id || '';
        document.getElementById('emailForm').scrollIntoView({ behavior: 'smooth' });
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
