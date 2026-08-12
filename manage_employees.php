<?php
session_start();
require 'config.php';
require 'vendor/autoload.php'; // Required for PhpSpreadsheet

use PhpOffice\PhpSpreadsheet\IOFactory;

// Check if user is logged in
if (!isset($_SESSION['emp_id'])) {
    header("Location: login.php");
    exit;
}

$emp_id_logged_in = $_SESSION['emp_id'];

// Check if admin
$is_admin = false;
$factory_name_user = null;

$stmt_admin = $pdo->prepare("SELECT * FROM admin WHERE emp_id = ?");
$stmt_admin->execute([$emp_id_logged_in]);
$admin_user = $stmt_admin->fetch(PDO::FETCH_ASSOC);

if ($admin_user) {
    $is_admin = true;
} else {
    $stmt_user = $pdo->prepare("SELECT factory_name FROM users WHERE emp_id = ?");
    $stmt_user->execute([$emp_id_logged_in]);
    $user = $stmt_user->fetch();
    if ($user) {
        $factory_name_user = $user['factory_name'];
    }
}

$message = '';

// Handle Delete Action
if (isset($_GET['delete_id']) && $is_admin) {
    $delete_id = $_GET['delete_id'];
    try {
        $pdo->prepare("DELETE FROM employee_info WHERE emp_id = ?")->execute([$delete_id]);
        header("Location: manage_employees.php?msg=deleted");
        exit;
    } catch (PDOException $e) {
        $message = "<div class='alert alert-danger'>Error deleting record: " . htmlspecialchars($e->getMessage()) . "</div>";
    }
}

// Check for redirect messages
if (isset($_GET['msg']) && $_GET['msg'] === 'deleted') {
    $message = "<div class='alert alert-info'>Employee deleted successfully.</div>";
}

// Handle Manual Entry
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'add_manual') {
    if ($is_admin) {
        $emp_id = trim($_POST['emp_id'] ?? '');
        $name = trim($_POST['name'] ?? '');
        $email = trim($_POST['email'] ?? '');
        $designation = trim($_POST['designation'] ?? '');
        $section = trim($_POST['section'] ?? '');
        $department = trim($_POST['department'] ?? '');
        $company = trim($_POST['company'] ?? ''); // Map 'company' correctly
        $date_of_joining = !empty($_POST['date_of_joining']) ? $_POST['date_of_joining'] : null;

        if (!empty($emp_id) && !empty($name)) {
            try {
                $stmt = $pdo->prepare("INSERT INTO employee_info (emp_id, name, email, designation, section, department, company, date_of_joining) VALUES (?, ?, ?, ?, ?, ?, ?, ?)");
                $stmt->execute([$emp_id, $name, $email, $designation, $section, $department, $company, $date_of_joining]);
                
                require_once 'notification_helper.php';
                create_notification(
                    $pdo,
                    'Employee',
                    'New Employee Added',
                    "Added new employee {$name} (ID: {$emp_id}) in {$department} department",
                    $emp_id,
                    'Employee',
                    null,
                    $name,
                    'manage_employees.php'
                );

                $message = "<div class='alert alert-success'>Employee added successfully.</div>";
            } catch (PDOException $e) {
                $message = "<div class='alert alert-danger'>Database Error: " . htmlspecialchars($e->getMessage()) . "</div>";
            }
        } else {
            $message = "<div class='alert alert-warning'>Employee ID and Name are required.</div>";
        }
    } else {
        $message = "<div class='alert alert-danger'>Permission denied.</div>";
    }
}

// Handle Bulk Excel Upload
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'upload_excel') {
    if ($is_admin) {
        if (!isset($_FILES['xlsx_file']) || $_FILES['xlsx_file']['error'] !== UPLOAD_ERR_OK) {
            $message = "<div class='alert alert-warning'>XLSX file upload failed or no file selected.</div>";
        } else {
            $file = $_FILES['xlsx_file']['tmp_name'];

            try {
                $spreadsheet = IOFactory::load($file);
                $worksheet = $spreadsheet->getActiveSheet();

                $insert_stmt = $pdo->prepare("
                    INSERT INTO employee_info (emp_id, name, email, designation, department, company, date_of_joining, section)
                    VALUES (?, ?, ?, ?, ?, ?, ?, ?)
                    ON DUPLICATE KEY UPDATE 
                    name = VALUES(name), email = VALUES(email), designation = VALUES(designation), department = VALUES(department), company = VALUES(company), date_of_joining = VALUES(date_of_joining), section = VALUES(section)
                ");

                $inserted = 0;
                $header_map = [];
                $rowIndex = 1;
                foreach ($worksheet->getRowIterator() as $row) {
                    $cellIterator = $row->getCellIterator();
                    $cellIterator->setIterateOnlyExistingCells(false);

                    $cells = [];
                    foreach ($cellIterator as $cell) {
                        $val = '';
                        if (\PhpOffice\PhpSpreadsheet\Shared\Date::isDateTime($cell)) {
                            try {
                                $raw = $cell->isFormula() ? $cell->getCalculatedValue() : $cell->getValue();
                                if (!empty($raw) && is_numeric($raw)) {
                                    $val = \PhpOffice\PhpSpreadsheet\Shared\Date::excelToDateTimeObject((float)$raw)->format('Y-m-d');
                                } else {
                                    $val = (string) $raw;
                                }
                            } catch (\Exception $e) {
                                $val = (string) ($cell->isFormula() ? $cell->getOldCalculatedValue() : $cell->getValue());
                            }
                        } elseif ($cell->isFormula()) {
                            try {
                                $val = (string) $cell->getCalculatedValue();
                            } catch (\Exception $e) {
                                $val = (string) $cell->getOldCalculatedValue();
                            }
                        } else {
                            $val = (string) $cell->getValue();
                        }
                        $cells[] = trim($val);
                    }

                    // Read header row dynamically to build column map
                    if ($rowIndex === 1) {
                        foreach ($cells as $idx => $header) {
                            $norm = strtolower(trim(preg_replace('/\s+/', ' ', $header)));
                            if (in_array($norm, ['sap emp no', 'emp id', 'employee id', 'emp_id', 'sap emp id', 'emp no', 'id'])) {
                                $header_map['emp_id'] = $idx;
                            } elseif (in_array($norm, ['name', 'employee name', 'emp name', 'full name'])) {
                                $header_map['name'] = $idx;
                            } elseif (in_array($norm, ['designation', 'desig', 'job title', 'title'])) {
                                $header_map['designation'] = $idx;
                            } elseif (in_array($norm, ['section', 'sec', 'sub department', 'sub-dept'])) {
                                $header_map['section'] = $idx;
                            } elseif (in_array($norm, ['department', 'dept', 'dept.'])) {
                                $header_map['department'] = $idx;
                            } elseif (in_array($norm, ['date of joining', 'joining date', 'doj', 'date_of_joining', 'date of join'])) {
                                $header_map['date_of_joining'] = $idx;
                            } elseif (in_array($norm, ['email', 'e-mail', 'email address'])) {
                                $header_map['email'] = $idx;
                            } elseif (in_array($norm, ['company', 'factory', 'unit', 'location'])) {
                                $header_map['company'] = $idx;
                            }
                        }
                        $rowIndex++;
                        continue; // Skip processing header row
                    }
                    $rowIndex++;

                    // Extract cell values dynamically using header map
                    $emp_id_val = isset($header_map['emp_id']) ? ($cells[$header_map['emp_id']] ?? null) : null;
                    if (empty($emp_id_val)) continue; // Skip empty rows

                    $name_val        = isset($header_map['name'])            ? ($cells[$header_map['name']] ?? null)            : null;
                    $email_val       = isset($header_map['email'])           ? ($cells[$header_map['email']] ?? null)           : null;
                    $designation_val = isset($header_map['designation'])     ? ($cells[$header_map['designation']] ?? null)     : null;
                    $dept_val        = isset($header_map['department'])      ? ($cells[$header_map['department']] ?? null)      : null;
                    $section_val     = isset($header_map['section'])         ? ($cells[$header_map['section']] ?? null)         : null;
                    $company_val     = 'HO';

                    $doj_raw         = isset($header_map['date_of_joining']) ? ($cells[$header_map['date_of_joining']] ?? null) : null;
                    $doj_val         = !empty($doj_raw) ? date('Y-m-d', strtotime($doj_raw)) : null;
                    if ($doj_val === '1970-01-01' || $doj_val === false) {
                        $doj_val = !empty($doj_raw) ? $doj_raw : null;
                    }

                    try {
                        $insert_stmt->execute([$emp_id_val, $name_val, $email_val, $designation_val, $dept_val, $company_val, $doj_val, $section_val]);
                        $inserted++;
                    } catch (PDOException $e) {
                        // Skip row on error
                        continue;
                    }
                }
                $message = "<div class='alert alert-success'>Excel uploaded successfully. $inserted record(s) processed.</div>";
            } catch (Exception $e) {
                $message = "<div class='alert alert-danger'>Error reading XLSX file: " . htmlspecialchars($e->getMessage()) . "</div>";
            }
        }
    } else {
        $message = "<div class='alert alert-danger'>Permission denied.</div>";
    }
}

// Handle Bulk Delete actions (Delete Selected & Delete All)
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $is_admin) {
    if ($_POST['action'] === 'delete_selected') {
        if (isset($_POST['emp_ids']) && is_array($_POST['emp_ids']) && !empty($_POST['emp_ids'])) {
            $emp_ids = $_POST['emp_ids'];
            try {
                $placeholders = implode(',', array_fill(0, count($emp_ids), '?'));
                $stmt = $pdo->prepare("DELETE FROM employee_info WHERE emp_id IN ($placeholders)");
                $stmt->execute($emp_ids);
                $message = "<div class='alert alert-success'>Selected employee record(s) deleted successfully.</div>";
            } catch (PDOException $e) {
                $message = "<div class='alert alert-danger'>Error deleting selected records: " . htmlspecialchars($e->getMessage()) . "</div>";
            }
        } else {
            $message = "<div class='alert alert-warning'>No employee records selected for deletion.</div>";
        }
    } elseif ($_POST['action'] === 'delete_all') {
        try {
            $pdo->query("DELETE FROM employee_info")->execute();
            $message = "<div class='alert alert-success'>All employee records have been deleted successfully.</div>";
        } catch (PDOException $e) {
            $message = "<div class='alert alert-danger'>Error deleting all employee records: " . htmlspecialchars($e->getMessage()) . "</div>";
        }
    }
}

// Fetch all existing records
try {
    if ($is_admin) {
        $stmt = $pdo->query("SELECT * FROM employee_info ORDER BY emp_id ASC");
    } else {
        $stmt = $pdo->prepare("SELECT * FROM employee_info WHERE company = ? ORDER BY emp_id ASC");
        $stmt->execute([$factory_name_user]);
    }
    $employees = $stmt->fetchAll();
} catch (PDOException $e) {
    $employees = [];
    $message = "<div class='alert alert-danger'>Database error: " . htmlspecialchars($e->getMessage()) . "</div>";
}

// Extract unique values for dynamic dropdown filters
$distinct_designations = array_values(array_filter(array_unique(array_column($employees, 'designation'))));
sort($distinct_designations);

$distinct_sections = array_values(array_filter(array_unique(array_column($employees, 'section'))));
sort($distinct_sections);

$distinct_departments = array_values(array_filter(array_unique(array_column($employees, 'department'))));
sort($distinct_departments);

$distinct_companies = array_values(array_filter(array_unique(array_column($employees, 'company'))));
sort($distinct_companies);
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <title>Manage Employee Information</title>
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/css/bootstrap.min.css" rel="stylesheet" />
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.0/css/all.min.css" rel="stylesheet" />
    <style>
        @import url('https://fonts.googleapis.com/css2?family=Inter:wght@300;400;500;600;700&display=swap');
        
        body { font-family: 'Inter', sans-serif; background-color: #f8f9fa; color: #111827; font-size: 13px; }
        
        /* Header */
        .page-header { display: flex; justify-content: space-between; align-items: flex-start; margin-bottom: 1rem; }
        .page-title { font-weight: 700; font-size: 1.5rem; color: #111827; margin: 0; display: flex; align-items: center; gap: 10px; }
        .page-subtitle { color: #6b7280; font-size: 0.85rem; margin-top: 0.15rem; }

        /* Premium Cards */
        .premium-card { 
            background: #fff; 
            border-radius: 8px; 
            padding: 1rem; 
            border: 1px solid #f3f4f6; 
            box-shadow: 0 4px 6px -1px rgba(0,0,0,0.02); 
            margin-bottom: 1rem; 
        }
        .card-header-title { font-size: 0.95rem; font-weight: 600; color: #374151; margin-bottom: 0.75rem; display: flex; align-items: center; gap: 0.4rem; border-bottom: 1px solid #f3f4f6; padding-bottom: 0.5rem; }
        .card-header-title i { color: #4f46e5; }

        /* Form Inputs */
        .form-label { font-size: 0.8rem; font-weight: 600; color: #374151; margin-bottom: 0.2rem; }
        .form-control, .form-select { border: 1px solid #e5e7eb; border-radius: 6px; padding: 0.35rem 0.6rem; font-size: 0.8rem; color: #111827; background-color: #fff; transition: all 0.2s; }
        .form-control:focus, .form-select:focus { outline: none; border-color: #4f46e5; box-shadow: 0 0 0 3px rgba(79, 70, 229, 0.1); background-color: #fff; }

        /* Buttons */
        .btn-gradient { background: #2563eb; color: white; border: none; border-radius: 6px; padding: 0.4rem 0.75rem; font-weight: 500; font-size: 0.85rem; transition: background 0.2s; }
        .btn-gradient:hover { background: #1d4ed8; color: white; }
        .btn-delete-sm { background: none; border: 1px solid #fee2e2; border-radius: 6px; color: #dc2626; width: 28px; height: 28px; display: inline-flex; align-items: center; justify-content: center; transition: all 0.2s; }
        .btn-delete-sm:hover { background: #fee2e2; color: #991b1b; }
        .btn-action { border-radius: 6px; padding: 0.35rem 0.75rem; font-size: 0.8rem; font-weight: 500; }

        /* Filter Toolbar Card */
        .filter-card {
            background: #ffffff;
            border-radius: 8px;
            padding: 1rem;
            border: 1px solid #e5e7eb;
            box-shadow: 0 4px 6px -1px rgba(0,0,0,0.02);
            margin-bottom: 1rem;
        }

        /* Statistics Pills */
        .stat-pill {
            background: #f8fafc;
            border: 1px solid #e2e8f0;
            border-radius: 6px;
            padding: 0.35rem 0.75rem;
            font-size: 0.8rem;
            font-weight: 500;
            color: #475569;
            display: inline-flex;
            align-items: center;
            gap: 0.35rem;
        }
        .stat-pill strong {
            color: #0f172a;
            font-weight: 700;
        }

        /* Table Structure & ERP Aesthetics */
        .table-container { background: #fff; border-radius: 8px; border: 1px solid #e5e7eb; box-shadow: 0 4px 6px -1px rgba(0,0,0,0.02); overflow: hidden; margin-bottom: 1rem; }
        .table-responsive { max-height: 55vh; overflow-y: auto; overflow-x: auto; }
        .table { margin-bottom: 0; width: 100%; border-collapse: separate; border-spacing: 0; }
        .table thead th { position: sticky; top: 0; background: #f8fafc; color: #374151; font-weight: 600; font-size: 0.72rem; text-transform: uppercase; letter-spacing: 0.05em; padding: 0.65rem 0.8rem; border-bottom: 2px solid #e5e7eb; white-space: nowrap; z-index: 10; }
        .table tbody tr:nth-of-type(odd) { background-color: #ffffff; }
        .table tbody tr:nth-of-type(even) { background-color: #f9fafb; }
        .table tbody tr:hover { background-color: #eef2ff !important; transition: background-color 0.15s ease-in-out; }
        .table tbody td { padding: 0.55rem 0.8rem; vertical-align: middle; border-bottom: 1px solid #f3f4f6; font-size: 0.8rem; color: #4b5563; white-space: nowrap; }
        
        .emp-id-dark { color: #111827; font-weight: 700; }
        .date-text { color: #4b5563; font-weight: 500; }
        .badge-company { background: #e0e7ff; color: #4338ca; padding: 0.2rem 0.5rem; border-radius: 4px; font-weight: 600; font-size: 0.7rem; }
    </style>
</head>
<body>
<div class="container-fluid p-0">
<div class="row g-0">
<?php include 'sidebar.php'; ?>

<div class="col-md-9 col-lg-10 p-3" style="height: 100vh; overflow-y: auto;">
    
    <!-- HEADER -->
    <div class="page-header">
        <div>
            <h1 class="page-title"><i class="fa-solid fa-users-cog text-primary"></i> Manage Employee Information</h1>
            <p class="page-subtitle">Add, update, or import employee records across the organization.</p>
        </div>
    </div>

    <?= $message ?>

    <?php if ($is_admin): ?>
    <div class="row">
        <!-- Manual Entry Form -->
        <div class="col-lg-7">
            <div class="premium-card h-100">
                <div class="card-header-title"><i class="fa-solid fa-user-plus"></i> Manual Entry</div>
                <form method="POST" action="manage_employees.php" class="row g-3">
                    <input type="hidden" name="action" value="add_manual">
                    <div class="col-md-6">
                        <label class="form-label">Employee ID</label>
                        <input type="text" name="emp_id" class="form-control" placeholder="e.g. EMP001" required>
                    </div>
                    <div class="col-md-6">
                        <label class="form-label">Name</label>
                        <input type="text" name="name" class="form-control" placeholder="Full Name" required>
                    </div>
                    <div class="col-md-6">
                        <label class="form-label">Email</label>
                        <input type="email" name="email" class="form-control" placeholder="email@example.com" required>
                    </div>
                    <div class="col-md-6">
                        <label class="form-label">Designation</label>
                        <input type="text" name="designation" class="form-control" placeholder="e.g. Manager">
                    </div>
                    <div class="col-md-6">
                        <label class="form-label">Section</label>
                        <input type="text" name="section" class="form-control" placeholder="e.g. HR">
                    </div>
                    <div class="col-md-6">
                        <label class="form-label">Department</label>
                        <input type="text" name="department" class="form-control" placeholder="e.g. IT">
                    </div>
                    <div class="col-md-6">
                        <label class="form-label">Company (Factory)</label>
                        <input type="text" name="company" class="form-control" placeholder="e.g. PFL" required>
                    </div>
                    <div class="col-md-12">
                        <label class="form-label">Date of Joining</label>
                        <input type="date" name="date_of_joining" class="form-control">
                    </div>
                    <div class="col-12 mt-3">
                        <button type="submit" class="btn btn-gradient w-100"><i class="fa-solid fa-floppy-disk me-2"></i> Save Employee Record</button>
                    </div>
                </form>
            </div>
        </div>

        <!-- Bulk Excel Upload Form -->
        <div class="col-lg-5">
            <div class="premium-card h-100 d-flex flex-column">
                <div class="card-header-title"><i class="fa-solid fa-file-excel"></i> Bulk Excel Upload</div>
                <form method="POST" action="manage_employees.php" enctype="multipart/form-data" class="flex-grow-1 d-flex flex-column justify-content-center">
                    <input type="hidden" name="action" value="upload_excel">
                    <div class="mb-3">
                        <label class="form-label">Upload HR Excel Data (.xlsx)</label>
                        <input type="file" name="xlsx_file" class="form-control" accept=".xlsx" required>
                        <small class="text-muted mt-2 d-block" style="font-size: 0.8rem; line-height: 1.5;">
                            <strong>Expected columns:</strong><br>
                            Sr. No (col A), Emp ID (col B), Name (col C), Designation (col D), Section (col E), Department (col F), Email (col G).
                        </small>
                    </div>
                    <button type="submit" class="btn btn-gradient w-100"><i class="fa-solid fa-cloud-arrow-up me-2"></i> Upload & Import</button>
                </form>
            </div>
        </div>
    </div>
    <?php endif; ?>

    <!-- DATA TABLE -->
    <!-- FILTER / SEARCH TOOLBAR -->
    <div class="filter-card">
        <div class="card-header-title text-primary mb-2" style="border-bottom: none; padding-bottom: 0;">
            <i class="fa-solid fa-filter"></i> Employee Filter & Search Toolbar
        </div>
        <div class="row g-2">
            <div class="col-6 col-md-3 col-lg-2">
                <label class="form-label">Employee ID</label>
                <input type="text" id="filter_emp_id" class="form-control form-control-sm filter-input" placeholder="Search ID...">
            </div>
            <div class="col-6 col-md-3 col-lg-2">
                <label class="form-label">Employee Name</label>
                <input type="text" id="filter_name" class="form-control form-control-sm filter-input" placeholder="Search Name...">
            </div>
            <div class="col-6 col-md-3 col-lg-2">
                <label class="form-label">Email</label>
                <input type="text" id="filter_email" class="form-control form-control-sm filter-input" placeholder="Search Email...">
            </div>
            <div class="col-6 col-md-3 col-lg-2">
                <label class="form-label">Designation</label>
                <select id="filter_designation" class="form-select form-select-sm filter-input">
                    <option value="">All Designations</option>
                    <?php foreach ($distinct_designations as $desig): ?>
                        <option value="<?= htmlspecialchars($desig) ?>"><?= htmlspecialchars($desig) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="col-6 col-md-3 col-lg-2">
                <label class="form-label">Section</label>
                <select id="filter_section" class="form-select form-select-sm filter-input">
                    <option value="">All Sections</option>
                    <?php foreach ($distinct_sections as $sec): ?>
                        <option value="<?= htmlspecialchars($sec) ?>"><?= htmlspecialchars($sec) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="col-6 col-md-3 col-lg-2">
                <label class="form-label">Department</label>
                <select id="filter_department" class="form-select form-select-sm filter-input">
                    <option value="">All Departments</option>
                    <?php foreach ($distinct_departments as $dept): ?>
                        <option value="<?= htmlspecialchars($dept) ?>"><?= htmlspecialchars($dept) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="col-6 col-md-3 col-lg-2">
                <label class="form-label">Company</label>
                <select id="filter_company" class="form-select form-select-sm filter-input">
                    <option value="">All Companies</option>
                    <?php foreach ($distinct_companies as $comp): ?>
                        <option value="<?= htmlspecialchars($comp) ?>"><?= htmlspecialchars($comp) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="col-6 col-md-3 col-lg-2">
                <label class="form-label">DOJ From</label>
                <input type="date" id="filter_doj_from" class="form-control form-control-sm filter-input">
            </div>
            <div class="col-6 col-md-3 col-lg-2">
                <label class="form-label">DOJ To</label>
                <input type="date" id="filter_doj_to" class="form-control form-control-sm filter-input">
            </div>
            <div class="col-12 col-md-6 col-lg-4 d-flex align-items-end gap-2 mt-2 mt-lg-0">
                <button type="button" id="btn_search" class="btn btn-primary btn-sm px-3 flex-fill">
                    <i class="fa-solid fa-magnifying-glass me-1"></i> Search
                </button>
                <button type="button" id="btn_reset" class="btn btn-outline-secondary btn-sm px-3 flex-fill">
                    <i class="fa-solid fa-rotate-right me-1"></i> Reset
                </button>
            </div>
        </div>
    </div>

    <!-- DATA TABLE & STATISTICS -->
    <?php if ($is_admin): ?>
    <form method="POST" action="manage_employees.php" id="deleteForm">
    <?php endif; ?>

        <!-- STATISTICS BAR -->
        <div class="d-flex flex-wrap justify-content-between align-items-center mb-2 px-1 gap-2">
            <div class="d-flex flex-wrap gap-2 align-items-center">
                <div class="stat-pill"><i class="fa-solid fa-users text-primary"></i> Total Employees: <strong id="stat_total"><?= count($employees) ?></strong></div>
                <div class="stat-pill"><i class="fa-solid fa-eye text-success"></i> Showing: <strong id="stat_showing"><?= count($employees) ?></strong></div>
                <div class="stat-pill"><i class="fa-solid fa-filter text-info"></i> Filtered: <strong id="stat_filtered"><?= count($employees) ?></strong></div>
                <div class="stat-pill"><i class="fa-solid fa-square-check text-warning"></i> Selected: <strong id="stat_selected">0</strong></div>
            </div>
            <?php if ($is_admin): ?>
            <div>
                <button type="submit" name="action" value="delete_selected" class="btn btn-danger btn-action">
                    <i class="fa-solid fa-trash me-1"></i> Delete
                </button>
                <button type="submit" name="action" value="delete_all" class="btn btn-dark btn-action ms-2">
                    <i class="fa-solid fa-trash-can me-1"></i> Delete All
                </button>
            </div>
            <?php endif; ?>
        </div>

    <div class="table-container mt-2">
        <div class="table-responsive">
            <table class="table" id="employeeTable">
                <thead>
                    <tr>
                        <?php if ($is_admin): ?>
                        <th style="width: 40px; text-align: center;"><input type="checkbox" id="selectAll" class="form-check-input"></th>
                        <?php endif; ?>
                        <th>Emp ID</th>
                        <th>Name</th>
                        <th>Email</th>
                        <th>Designation</th>
                        <th>Section</th>
                        <th>Department</th>
                        <th>Company</th>
                        <th>Date of Joining</th>
                        <?php if ($is_admin): ?>
                        <th class="text-end">Action</th>
                        <?php endif; ?>
                    </tr>
                </thead>
                <tbody>
                    <?php if (count($employees) > 0): ?>
                        <?php foreach ($employees as $emp): ?>
                            <tr class="emp-row"
                                data-emp-id="<?= htmlspecialchars(strtolower($emp['emp_id'] ?? '')) ?>"
                                data-name="<?= htmlspecialchars(strtolower($emp['name'] ?? '')) ?>"
                                data-email="<?= htmlspecialchars(strtolower($emp['email'] ?? '')) ?>"
                                data-designation="<?= htmlspecialchars(strtolower($emp['designation'] ?? '')) ?>"
                                data-section="<?= htmlspecialchars(strtolower($emp['section'] ?? '')) ?>"
                                data-department="<?= htmlspecialchars(strtolower($emp['department'] ?? '')) ?>"
                                data-company="<?= htmlspecialchars(strtolower($emp['company'] ?? '')) ?>"
                                data-doj="<?= htmlspecialchars(!empty($emp['date_of_joining']) ? date('Y-m-d', strtotime($emp['date_of_joining'])) : '') ?>">
                                <?php if ($is_admin): ?>
                                <td style="text-align: center;"><input type="checkbox" name="emp_ids[]" value="<?= htmlspecialchars($emp['emp_id']) ?>" class="emp-checkbox form-check-input"></td>
                                <?php endif; ?>
                                <td class="emp-id-dark"><?= htmlspecialchars($emp['emp_id'] ?? '') ?></td>
                                <td><?= htmlspecialchars($emp['name'] ?? '') ?></td>
                                <td><?= htmlspecialchars($emp['email'] ?? '') ?></td>
                                <td><?= htmlspecialchars($emp['designation'] ?? '') ?></td>
                                <td><?= htmlspecialchars($emp['section'] ?? '') ?></td>
                                <td><?= htmlspecialchars($emp['department'] ?? '') ?></td>
                                <td><span class="badge-company"><?= htmlspecialchars($emp['company'] ?? '') ?></span></td>
                                <td class="date-text"><?= htmlspecialchars(!empty($emp['date_of_joining']) ? date('Y-M-d', strtotime($emp['date_of_joining'])) : 'N/A') ?></td>
                                <?php if ($is_admin): ?>
                                <td class="text-end">
                                    <a href="manage_employees.php?delete_id=<?= urlencode($emp['emp_id']) ?>" class="btn-delete-sm" onclick="return confirm('Are you sure you want to delete this employee?');" title="Delete">
                                        <i class="fa-solid fa-trash-can"></i>
                                    </a>
                                </td>
                                <?php endif; ?>
                            </tr>
                        <?php endforeach; ?>
                        <tr id="no-records-row" style="display: none;">
                            <td colspan="<?= $is_admin ? '9' : '7' ?>" class="text-center py-5 text-muted">
                                <i class="fa-solid fa-filter-circle-xmark mb-2" style="font-size:2rem; opacity:0.5;"></i><br>
                                No matching employee records found for the applied filter.
                            </td>
                        </tr>
                    <?php else: ?>
                        <tr>
                            <td colspan="<?= $is_admin ? '9' : '7' ?>" class="text-center py-5 text-muted">
                                <i class="fa-solid fa-folder-open mb-2" style="font-size:2rem; opacity:0.5;"></i><br>
                                No records found in the database.
                            </td>
                        </tr>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
    </div>
    <?php if ($is_admin): ?>
    </form>
    <?php endif; ?>

</div>
</div>
</div>
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/js/bootstrap.bundle.min.js"></script>
<script>
document.addEventListener('DOMContentLoaded', function () {
    const selectAll = document.getElementById('selectAll');
    const checkboxes = document.querySelectorAll('.emp-checkbox');
    const selectedCount = document.getElementById('stat_selected');
    const deleteForm = document.getElementById('deleteForm');

    if (selectAll) {
        selectAll.addEventListener('change', function () {
            document.querySelectorAll('.emp-row').forEach(row => {
                if (row.style.display !== 'none') {
                    const cb = row.querySelector('.emp-checkbox');
                    if (cb) cb.checked = this.checked;
                }
            });
            updateCount();
        });
    }

    checkboxes.forEach(cb => {
        cb.addEventListener('change', updateCount);
    });

    function updateCount() {
        if (selectedCount) {
            const checkedCount = document.querySelectorAll('.emp-checkbox:checked').length;
            selectedCount.textContent = checkedCount;
        }
    }

    // Client-side Filter Implementation
    function filterEmployees() {
        const empId = document.getElementById('filter_emp_id').value.trim().toLowerCase();
        const name = document.getElementById('filter_name').value.trim().toLowerCase();
        const email = document.getElementById('filter_email').value.trim().toLowerCase();
        const designation = document.getElementById('filter_designation').value.trim().toLowerCase();
        const section = document.getElementById('filter_section').value.trim().toLowerCase();
        const department = document.getElementById('filter_department').value.trim().toLowerCase();
        const company = document.getElementById('filter_company').value.trim().toLowerCase();
        const dojFrom = document.getElementById('filter_doj_from').value;
        const dojTo = document.getElementById('filter_doj_to').value;

        const rows = document.querySelectorAll('.emp-row');
        let visibleCount = 0;

        rows.forEach(row => {
            const rowEmpId = row.dataset.empId || '';
            const rowName = row.dataset.name || '';
            const rowEmail = row.dataset.email || '';
            const rowDesig = row.dataset.designation || '';
            const rowSec = row.dataset.section || '';
            const rowDept = row.dataset.department || '';
            const rowComp = row.dataset.company || '';
            const rowDoj = row.dataset.doj || '';

            let match = true;

            if (empId && !rowEmpId.includes(empId)) match = false;
            if (name && !rowName.includes(name)) match = false;
            if (email && !rowEmail.includes(email)) match = false;
            if (designation && rowDesig !== designation) match = false;
            if (section && rowSec !== section) match = false;
            if (department && rowDept !== department) match = false;
            if (company && rowComp !== company) match = false;

            if (dojFrom && (!rowDoj || rowDoj < dojFrom)) match = false;
            if (dojTo && (!rowDoj || rowDoj > dojTo)) match = false;

            if (match) {
                row.style.display = '';
                visibleCount++;
            } else {
                row.style.display = 'none';
                const cb = row.querySelector('.emp-checkbox');
                if (cb && cb.checked) {
                    cb.checked = false;
                }
            }
        });

        const noRecordsRow = document.getElementById('no-records-row');
        if (noRecordsRow) {
            noRecordsRow.style.display = (visibleCount === 0 && rows.length > 0) ? '' : 'none';
        }

        document.getElementById('stat_showing').textContent = visibleCount;
        document.getElementById('stat_filtered').textContent = visibleCount;
        updateCount();
    }

    function resetFilters() {
        document.querySelectorAll('.filter-input').forEach(input => {
            input.value = '';
        });
        filterEmployees();
    }

    // Trigger filtering ONLY on Search button click or Enter keypress
    document.getElementById('btn_search').addEventListener('click', filterEmployees);
    document.getElementById('btn_reset').addEventListener('click', resetFilters);

    document.querySelectorAll('.filter-input').forEach(input => {
        input.addEventListener('keypress', function(e) {
            if (e.key === 'Enter') {
                e.preventDefault();
                filterEmployees();
            }
        });
    });

    if (deleteForm) {
        deleteForm.addEventListener('submit', function (e) {
            const submitter = e.submitter;
            if (submitter && submitter.value === 'delete_selected') {
                const checkedCount = document.querySelectorAll('.emp-checkbox:checked').length;
                if (checkedCount === 0) {
                    alert('Please select at least one employee to delete.');
                    e.preventDefault();
                } else if (!confirm('Are you sure you want to delete the selected employee(s)?')) {
                    e.preventDefault();
                }
            } else if (submitter && submitter.value === 'delete_all') {
                if (!confirm('WARNING: Are you sure you want to delete ALL employee records? This action cannot be undone.')) {
                    e.preventDefault();
                }
            }
        });
    }
});
</script>
</body>
</html>
