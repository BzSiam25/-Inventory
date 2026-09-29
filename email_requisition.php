<?php
session_start();
if (!isset($_SESSION['logged_in']) || !$_SESSION['logged_in']) {
  header("Location: login.php");
  exit;
}
require 'config.php';

$is_super_admin = is_super_admin();
$is_admin       = is_company_admin() || $is_super_admin;
$user_branch    = get_user_company();
$factory_names  = get_factory_names();

try {
    $pdo->exec("CREATE TABLE IF NOT EXISTS email_requisition (
        id INT AUTO_INCREMENT PRIMARY KEY,
        requisition_id VARCHAR(50) NOT NULL,
        company_name VARCHAR(100) NULL,
        req_date DATE NULL,
        emp_join_date DATE NULL,
        emp_status VARCHAR(50) NULL,
        requested_by VARCHAR(150) NULL,
        designation VARCHAR(150) NULL,
        dept VARCHAR(150) NULL,
        section VARCHAR(150) NULL,
        emp_id VARCHAR(50) NULL,
        beneficiary_name VARCHAR(150) NULL,
        beneficiary_emp_id VARCHAR(50) NULL,
        beneficiary_designation VARCHAR(150) NULL,
        beneficiary_dept VARCHAR(150) NULL,
        beneficiary_section VARCHAR(150) NULL,
        suggested_email VARCHAR(150) NULL,
        group_access TEXT NULL,
        justification TEXT NULL,
        created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
    )");

    $pdo->exec("CREATE TABLE IF NOT EXISTS email_requisition_beneficiaries (
        id INT AUTO_INCREMENT PRIMARY KEY,
        requisition_id VARCHAR(50) NOT NULL,
        employee_status VARCHAR(50) DEFAULT 'New',
        employee_join_date DATE NULL,
        beneficiary_emp_id VARCHAR(50) NOT NULL,
        beneficiary_name VARCHAR(150) NOT NULL,
        beneficiary_designation VARCHAR(150) NULL,
        beneficiary_dept VARCHAR(150) NULL,
        beneficiary_section VARCHAR(150) NULL,
        created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
        INDEX idx_email_req_id (requisition_id),
        INDEX idx_email_beneficiary_emp_id (beneficiary_emp_id),
        UNIQUE KEY uk_email_req_emp (requisition_id, beneficiary_emp_id)
    )");

    $pdo->exec("CREATE TABLE IF NOT EXISTS email_requisition_items (
        id INT AUTO_INCREMENT PRIMARY KEY,
        requisition_id VARCHAR(50) NOT NULL,
        suggested_email VARCHAR(150) NULL,
        group_access TEXT NULL,
        justification TEXT NULL,
        created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
        INDEX idx_items_req_id (requisition_id)
    )");
} catch (PDOException $e) {}

$message = '';

if ($_SERVER['REQUEST_METHOD'] == 'POST') {
    $target_company = $is_super_admin 
        ? (!empty($_POST['company_code']) ? trim($_POST['company_code']) : 'HO') 
        : (!empty($user_branch) ? $user_branch : 'HO');

    $prefix = $target_company . "-Email-";
    $stmt_last = $pdo->prepare("SELECT requisition_id FROM email_requisition WHERE requisition_id LIKE ? ORDER BY id DESC LIMIT 1");
    $stmt_last->execute([$prefix . '%']);
    $row_last = $stmt_last->fetch(PDO::FETCH_ASSOC);
    if ($row_last) {
        $last_number = (int) str_replace($prefix, '', $row_last['requisition_id']);
        $new_number = $last_number + 1;
    } else {
        $new_number = 1;
    }
    $requisition_id = $prefix . $new_number;

    // Section 1: Requester Details
    $req_date = !empty($_POST['req_date']) ? $_POST['req_date'] : date('Y-m-d'); 
    $requested_by = trim($_POST['requested_by'] ?? ''); 
    $emp_id = trim($_POST['emp_id'] ?? ''); 
    $dept = trim($_POST['dept'] ?? '');
    $section = trim($_POST['section'] ?? '');
    $designation = trim($_POST['designation'] ?? ''); 

    // Section 2: Multi-Beneficiary Details Validation
    $b_emp_ids = $_POST['beneficiary_emp_id'] ?? [];
    $b_names = $_POST['beneficiary_name'] ?? [];
    $b_designations = $_POST['beneficiary_designation'] ?? [];
    $b_depts = $_POST['beneficiary_dept'] ?? [];
    $b_sections = $_POST['beneficiary_section'] ?? [];
    $b_statuses = $_POST['emp_status'] ?? [];
    $b_join_dates = $_POST['emp_join_date'] ?? [];

    $beneficiaries_data = [];
    $seen_emp_ids = [];
    $validation_error = '';

    if (!is_array($b_emp_ids) || count($b_emp_ids) === 0) {
        $validation_error = "At least one beneficiary is required.";
    } else {
        for ($i = 0; $i < count($b_emp_ids); $i++) {
            $cur_id = trim($b_emp_ids[$i] ?? '');
            $cur_name = trim($b_names[$i] ?? '');
            $cur_desig = trim($b_designations[$i] ?? '');
            $cur_dept = trim($b_depts[$i] ?? '');
            $cur_sec = trim($b_sections[$i] ?? '');
            $cur_status = trim($b_statuses[$i] ?? 'New');
            $cur_join = !empty($b_join_dates[$i]) ? $b_join_dates[$i] : null;

            if (empty($cur_id)) {
                $validation_error = "Beneficiary Employee ID cannot be empty (Beneficiary #" . ($i + 1) . ").";
                break;
            }
            if (empty($cur_name)) {
                $validation_error = "Beneficiary Name cannot be empty (Beneficiary #" . ($i + 1) . ").";
                break;
            }
            if (in_array($cur_id, $seen_emp_ids)) {
                $validation_error = "Beneficiary ID {$cur_id} has already been added to this requisition.";
                break;
            }
            $seen_emp_ids[] = $cur_id;

            $beneficiaries_data[] = [
                'emp_id' => $cur_id,
                'name' => $cur_name,
                'designation' => $cur_desig,
                'dept' => $cur_dept,
                'section' => $cur_sec,
                'status' => $cur_status,
                'join_date' => $cur_join
            ];
        }
    }

    // Section 3: Multi-Account Details Validation
    $emails = $_POST['suggested_email'] ?? [];
    $group_accesses = $_POST['group_access'] ?? [];
    $justifications = $_POST['justification'] ?? [];

    $email_items = [];
    if (is_array($emails)) {
        for ($i = 0; $i < count($emails); $i++) {
            $cur_email = trim($emails[$i] ?? '');
            $cur_grp = trim($group_accesses[$i] ?? '');
            $cur_just = trim($justifications[$i] ?? '');
            if (!empty($cur_email)) {
                $email_items[] = [
                    'suggested_email' => $cur_email,
                    'group_access' => $cur_grp,
                    'justification' => $cur_just
                ];
            }
        }
    } elseif (!empty($_POST['suggested_email'])) {
        $email_items[] = [
            'suggested_email' => trim($_POST['suggested_email']),
            'group_access' => trim($_POST['group_access'] ?? ''),
            'justification' => trim($_POST['justification'] ?? '')
        ];
    }

    if (empty($email_items) && empty($validation_error)) {
        $validation_error = "At least one suggested email address is required.";
    }

    if (!empty($validation_error)) {
        $message = "<div class='alert alert-danger'><i class='fas fa-exclamation-triangle me-2'></i>" . htmlspecialchars($validation_error) . "</div>";
    } else {
        $first_b = $beneficiaries_data[0];
        $first_email = $email_items[0];

        try {
            $pdo->beginTransaction();

            // 1. Insert parent email requisition record (saves primary account for backward compatibility)
            $stmt = $pdo->prepare("INSERT INTO email_requisition (
                requisition_id, company_name, req_date, emp_join_date, emp_status, requested_by, 
                designation, dept, section, emp_id, beneficiary_name, 
                beneficiary_emp_id, beneficiary_designation, beneficiary_dept, beneficiary_section, 
                suggested_email, group_access, justification
            ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)");

            $stmt->execute([
                $requisition_id, $target_company, $req_date, $first_b['join_date'], $first_b['status'], $requested_by, 
                $designation, $dept, $section, $emp_id, $first_b['name'], 
                $first_b['emp_id'], $first_b['designation'], $first_b['dept'], $first_b['section'], 
                $first_email['suggested_email'], $first_email['group_access'], $first_email['justification']
            ]);

            // 2. Insert all beneficiaries into email_requisition_beneficiaries
            $stmt_b = $pdo->prepare("INSERT INTO email_requisition_beneficiaries (
                requisition_id, employee_status, employee_join_date, beneficiary_emp_id, 
                beneficiary_name, beneficiary_designation, beneficiary_dept, beneficiary_section
            ) VALUES (?, ?, ?, ?, ?, ?, ?, ?)");

            foreach ($beneficiaries_data as $b) {
                $stmt_b->execute([
                    $requisition_id,
                    $b['status'],
                    $b['join_date'],
                    $b['emp_id'],
                    $b['name'],
                    $b['designation'],
                    $b['dept'],
                    $b['section']
                ]);
            }

            // 3. Insert all email items into email_requisition_items
            $stmt_item = $pdo->prepare("INSERT INTO email_requisition_items (
                requisition_id, suggested_email, group_access, justification
            ) VALUES (?, ?, ?, ?)");

            foreach ($email_items as $item) {
                $stmt_item->execute([
                    $requisition_id,
                    $item['suggested_email'],
                    $item['group_access'],
                    $item['justification']
                ]);
            }

            $pdo->commit();

            require_once 'notification_helper.php';
            $b_count = count($beneficiaries_data);
            $person_target = $first_b['name'];
            $notification_msg = ($b_count > 1) 
                ? "Req #{$requisition_id} issued for {$b_count} beneficiaries ({$person_target}, etc.)" 
                : "Req #{$requisition_id} ({$first_email['suggested_email']}) for {$person_target}";

            create_notification(
                $pdo,
                'Email Requisition',
                'Email Requisition Issued',
                $notification_msg,
                $requisition_id,
                'Requisition',
                null,
                $person_target,
                "print_email_req.php?req_id=" . urlencode($requisition_id)
            );

            $message = "<div class='alert alert-success'><i class='fas fa-check-circle me-2'></i> Requisition Saved! Generating Official Form...</div>";
            echo "<script>setTimeout(function() { window.open('print_email_req.php?req_id=$requisition_id', '_blank'); }, 1500);</script>";
        } catch (Exception $e) {
            $pdo->rollBack();
            $message = "<div class='alert alert-danger'><i class='fas fa-exclamation-circle me-2'></i> Error: " . htmlspecialchars($e->getMessage()) . "</div>";
        }
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title>Email Requisition</title>
  <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0-alpha3/dist/css/bootstrap.min.css" rel="stylesheet">
  <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.7.2/css/all.min.css">
  <link rel="stylesheet" href="css/dashboard.css">
  <style>
    @import url('https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700;800&family=Inter:wght@400;500;600;700&display=swap');
    
    html, body {
        height: 100vh !important;
        overflow: hidden !important;
        font-family: 'Plus Jakarta Sans', 'Inter', system-ui, sans-serif;
        background-color: #F8FAFC;
        font-size: 0.85rem;
        margin: 0;
        padding: 0;
    }
    
    .main-content-req {
        padding: 1rem 1.25rem !important;
        background-color: #F8FAFC;
        height: 100vh !important;
        overflow-y: auto !important;
        overflow-x: hidden !important;
    }
    
    /* Compact Dashboard Header */
    .dashboard-header {
        margin-bottom: 0.85rem;
        padding-bottom: 0.65rem;
        border-bottom: 1px solid #E2E8F0;
        display: flex;
        align-items: center;
        justify-content: space-between;
        flex-wrap: wrap;
        gap: 10px;
    }
    
    .header-title-group {
        display: flex;
        align-items: center;
        gap: 10px;
    }
    
    .header-icon-badge {
        width: 36px;
        height: 36px;
        border-radius: 9px;
        background: linear-gradient(135deg, #3B82F6, #2563EB);
        color: #ffffff;
        display: flex;
        align-items: center;
        justify-content: center;
        font-size: 1rem;
        box-shadow: 0 3px 8px rgba(37,99,235,0.22);
    }
    
    .dashboard-title {
        font-size: 1.15rem;
        font-weight: 700;
        color: #0F172A;
        margin: 0;
        letter-spacing: -0.01em;
    }
    
    .dashboard-subtitle {
        font-size: 0.78rem;
        color: #64748B;
        margin: 0;
    }
    
    /* Compact Form Card */
    .form-card-compact {
        background: #FFFFFF;
        border: 1px solid #E2E8F0;
        border-radius: 12px;
        padding: 1.25rem;
        box-shadow: 0 1px 4px rgba(0,0,0,0.03);
    }
    
    .form-control, .form-select {
        height: 35px !important;
        border-radius: 6px !important;
        padding: 0.35rem 0.65rem !important;
        border: 1px solid #CBD5E1 !important;
        background-color: #FFFFFF !important;
        font-size: 0.82rem !important;
        color: #0F172A !important;
    }
    
    textarea.form-control {
        height: auto !important;
    }
    
    .form-control:focus, .form-select:focus {
        border-color: #3B82F6 !important;
        box-shadow: 0 0 0 2px rgba(59, 130, 246, 0.15) !important;
    }
    
    .form-label {
        font-weight: 600 !important;
        color: #475569 !important;
        font-size: 0.74rem !important;
        margin-bottom: 3px !important;
        text-transform: uppercase !important;
        letter-spacing: 0.3px !important;
    }
    
    .fetch-btn {
        height: 35px !important;
        width: 36px !important;
        padding: 0 !important;
        display: inline-flex !important;
        align-items: center !important;
        justify-content: center !important;
        border-radius: 0 6px 6px 0 !important;
        border: 1px solid #CBD5E1 !important;
        border-left: none !important;
        background: #F1F5F9 !important;
        color: #475569 !important;
        transition: all 0.2s;
    }
    
    .fetch-btn:hover {
        background: #E2E8F0 !important;
        color: #0F172A !important;
    }
    
    .input-with-fetch {
        border-radius: 6px 0 0 6px !important;
    }
    
    .input-group-text-compact {
        height: 35px !important;
        border-radius: 0 6px 6px 0 !important;
        border: 1px solid #CBD5E1 !important;
        border-left: none !important;
        background: #F1F5F9 !important;
        color: #475569 !important;
        font-size: 0.82rem !important;
        font-weight: 600 !important;
        padding: 0 0.75rem !important;
        display: flex;
        align-items: center;
    }
    
    .input-email-addon {
        border-radius: 6px 0 0 6px !important;
        border-right: none !important;
    }
    
    .section-label {
        background: #F8FAFC;
        padding: 6px 12px;
        border-left: 3px solid #3B82F6;
        font-weight: 700;
        margin-bottom: 12px;
        font-size: 0.8rem;
        color: #0F172A;
        border-radius: 4px;
        display: flex;
        align-items: center;
        gap: 6px;
    }
    
    .subsection-label {
        background: #FAFBFD;
        padding: 5px 10px;
        border-left: 3px solid #8B5CF6;
        border-bottom: 1px solid #E2E8F0;
        font-weight: 700;
        color: #334155;
        margin-bottom: 10px;
        font-size: 0.78rem;
        border-radius: 4px;
    }
    
    /* Compact Beneficiary Card */
    .beneficiary-card {
        background: #FAFBFD;
        border: 1px solid #E2E8F0;
        border-radius: 8px;
        padding: 12px;
        margin-bottom: 10px;
        transition: all 0.2s ease-in-out;
    }
    
    .beneficiary-card:hover {
        border-color: #CBD5E1;
        box-shadow: 0 2px 8px rgba(0,0,0,0.03);
    }
    
    .beneficiary-card-header {
        display: flex;
        justify-content: space-between;
        align-items: center;
        margin-bottom: 10px;
        padding-bottom: 6px;
        border-bottom: 1px solid #EDF2F7;
    }
    
    .beneficiary-title {
        font-weight: 700;
        color: #1E293B;
        font-size: 0.8rem;
        display: flex;
        align-items: center;
        gap: 6px;
    }
    
    .btn-submit-req {
        background: linear-gradient(135deg, #3B82F6, #1D4ED8);
        border: none;
        padding: 8px 20px;
        border-radius: 6px;
        color: #ffffff;
        font-weight: 600;
        font-size: 0.84rem;
        transition: all 0.2s ease;
        box-shadow: 0 3px 8px rgba(37, 99, 235, 0.25);
        display: inline-flex;
        align-items: center;
        gap: 6px;
    }
    
    .btn-submit-req:hover {
        transform: translateY(-1px);
        box-shadow: 0 5px 12px rgba(37, 99, 235, 0.35);
        color: #ffffff;
    }
  </style>
</head>
<body>
<div class="container-fluid p-0">
<div class="row g-0">
<?php include 'sidebar.php'; ?>
<div class="col-md-9 col-lg-10 main-content-req">
<div class="container-fluid p-0" style="max-width: 1000px; margin: 0 auto;">
  
  <!-- Compact Page Header -->
  <div class="dashboard-header">
    <div class="header-title-group">
      <div class="header-icon-badge">
        <i class="fas fa-envelope-open-text"></i>
      </div>
      <div>
        <h1 class="dashboard-title">Official Email Requisition</h1>
        <p class="dashboard-subtitle">Create & generate official Purbani Group corporate email accounts</p>
      </div>
    </div>
  </div>

<?= $message ?>

<div class="form-card-compact">
<form method="POST" action="" id="emailReqForm">

<!-- Section 1 – Requester Details -->
<div class="section-label"><i class="fas fa-user-circle text-primary"></i> SECTION 1 – Requester Details</div>
<div class="row g-2 mb-3">
    <div class="col-md-4">
        <label class="form-label">Requisition Date</label>
        <input type="date" name="req_date" class="form-control" value="<?= date('Y-m-d') ?>" required>
    </div>
    <div class="col-md-4">
        <label class="form-label">Requester ID</label>
        <div class="d-flex">
            <input type="text" name="emp_id" id="emp_id" class="form-control input-with-fetch" placeholder="e.g. 2026" required>
            <button type="button" class="fetch-btn" id="fetchRequester" title="Search Requester"><i class="fas fa-search"></i></button>
        </div>
    </div>
    <div class="col-md-4">
        <label class="form-label">Requested User Name</label>
        <input type="text" name="requested_by" id="requested_by" class="form-control" placeholder="Requester Name" required>
    </div>
    <div class="col-md-4">
        <label class="form-label">Department</label>
        <input type="text" name="dept" id="dept" class="form-control" placeholder="Department" required>
    </div>
    <div class="col-md-4">
        <label class="form-label">Section</label>
        <input type="text" name="section" id="section" class="form-control" placeholder="Section">
    </div>
    <div class="col-md-4">
        <label class="form-label">Designation</label>
        <input type="text" name="designation" id="designation" class="form-control" placeholder="Designation" required>
    </div>
    <div class="col-md-4">
        <label class="form-label">Company</label>
        <?php if ($is_super_admin): ?>
            <select name="company_code" class="form-select" required>
                <?php foreach ($factory_names as $code => $name): ?>
                    <option value="<?= htmlspecialchars($code) ?>"><?= htmlspecialchars($code) ?> (<?= htmlspecialchars($name) ?>)</option>
                <?php endforeach; ?>
            </select>
        <?php else: ?>
            <input type="text" class="form-control" style="background-color: #f1f5f9;" value="<?= htmlspecialchars($user_branch) ?>" readonly>
            <input type="hidden" name="company_code" value="<?= htmlspecialchars($user_branch) ?>">
        <?php endif; ?>
    </div>
</div>

<!-- Section 2 – Beneficiary Details -->
<div class="section-label d-flex justify-content-between align-items-center mb-2">
    <span><i class="fas fa-id-card text-purple me-1"></i> SECTION 2 – Beneficiary Details</span>
    <button type="button" class="btn btn-sm btn-primary py-0.5 px-2 rounded-2" style="font-size: 0.74rem; font-weight: 600;" onclick="addBeneficiaryBlock()"><i class="fas fa-plus me-1"></i> Add Beneficiary</button>
</div>

<div id="beneficiaries_container">
    <div class="beneficiary-card" data-b-index="1">
        <div class="beneficiary-card-header">
            <span class="beneficiary-title"><i class="fas fa-user-tag text-primary"></i> Beneficiary #1</span>
            <div class="remove-b-wrapper" style="display: none;">
                <button type="button" class="btn btn-sm btn-outline-danger py-0.5 px-2 rounded-2" style="font-size: 0.72rem;" onclick="removeBeneficiaryBlock(this)"><i class="fas fa-trash me-1"></i> Remove</button>
            </div>
        </div>
        <div class="row g-2">
            <div class="col-md-3">
                <label class="form-label">Employee Status</label>
                <select name="emp_status[]" class="form-select">
                    <option value="New">New</option>
                    <option value="Old">Old</option>
                </select>
            </div>
            <div class="col-md-3">
                <label class="form-label">Joining Date</label>
                <input type="date" name="emp_join_date[]" class="form-control b-join-date">
            </div>
            <div class="col-md-3">
                <label class="form-label">Beneficiary ID</label>
                <div class="d-flex">
                    <input type="text" name="beneficiary_emp_id[]" class="form-control b-emp-id input-with-fetch" placeholder="Beneficiary ID" required>
                    <button type="button" class="fetch-btn search-b-btn" title="Search Beneficiary"><i class="fas fa-search"></i></button>
                </div>
            </div>
            <div class="col-md-3">
                <label class="form-label">Beneficiary Name</label>
                <input type="text" name="beneficiary_name[]" class="form-control b-name" placeholder="Beneficiary Name" required>
            </div>
            <div class="col-md-4">
                <label class="form-label">Designation</label>
                <input type="text" name="beneficiary_designation[]" class="form-control b-desig" placeholder="Designation">
            </div>
            <div class="col-md-4">
                <label class="form-label">Department</label>
                <input type="text" name="beneficiary_dept[]" class="form-control b-dept" placeholder="Department">
            </div>
            <div class="col-md-4">
                <label class="form-label">Section</label>
                <input type="text" name="beneficiary_section[]" class="form-control b-sec" placeholder="Section">
            </div>
        </div>
    </div>
</div>

<!-- Section 3 – Email Account Details -->
<div class="section-label d-flex justify-content-between align-items-center mt-3 mb-2">
    <span><i class="fas fa-at text-info me-1"></i> SECTION 3 – Email Account Details</span>
    <button type="button" class="btn btn-sm btn-primary py-0.5 px-2 rounded-2" style="font-size: 0.74rem; font-weight: 600;" onclick="addEmailAccountBlock()"><i class="fas fa-plus me-1"></i> Add Account</button>
</div>

<div id="email_accounts_container">
    <div class="beneficiary-card email-account-card" data-acc-index="1">
        <div class="beneficiary-card-header">
            <span class="beneficiary-title"><i class="fas fa-envelope text-info"></i> Account #1</span>
            <div class="remove-acc-wrapper" style="display: none;">
                <button type="button" class="btn btn-sm btn-outline-danger py-0.5 px-2 rounded-2" style="font-size: 0.72rem;" onclick="removeEmailAccountBlock(this)"><i class="fas fa-trash me-1"></i> Remove</button>
            </div>
        </div>
        <div class="row g-2">
            <div class="col-12 mb-1">
                <label class="form-label">Suggested Email Address</label>
                <div class="d-flex">
                    <input type="text" class="form-control input-email-addon" name="suggested_email[]" required placeholder="e.g. john.doe">
                    <span class="input-group-text-compact">@purbanigroup.com</span>
                </div>
            </div>
            <div class="col-12 mb-1">
                <label class="form-label">Access / Group Requirements</label>
                <textarea class="form-control" name="group_access[]" rows="2" placeholder="e.g. Add to 'Sales Team' group..."></textarea>
            </div>
            <div class="col-12 mb-1">
                <label class="form-label">Justification / Reason</label>
                <textarea class="form-control" name="justification[]" rows="2" required placeholder="Why is this corporate email account needed?"></textarea>
            </div>
        </div>
    </div>
</div>

<div class="mt-3 text-end pt-2 border-top">
    <button type="submit" class="btn-submit-req"><i class="fas fa-print"></i> Generate Standard Print Form</button>
</div>
</form>
</div>
</div>
</div>
</div>
</div>
<script src="https://code.jquery.com/jquery-3.6.0.min.js"></script>
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0-alpha3/dist/js/bootstrap.bundle.min.js"></script>
<script>
    // Auto-fetch Requester Details
    function fetchRequesterDetails() {
        let empId = $('#emp_id').val().trim();
        if(!empId) return;
        
        $.post('fetch_employee.php', { emp_id: empId }, function(data) {
            try {
                let res = typeof data === 'string' ? JSON.parse(data) : data;
                if(res.status == 'success') {
                    if(res.data.name) $('#requested_by').val(res.data.name);
                    if(res.data.designation) $('#designation').val(res.data.designation);
                    if(res.data.section) $('#section').val(res.data.section);
                    if(res.data.department) $('#dept').val(res.data.department);
                }
            } catch(e) {}
        });
    }

    // Scoped Auto-fetch for a specific Beneficiary Block
    function fetchScopedBeneficiaryDetails($card) {
        let $empInput = $card.find('.b-emp-id');
        let empId = $empInput.val().trim();
        if(!empId) return;
        
        $.post('fetch_employee.php', { emp_id: empId }, function(data) {
            try {
                let res = typeof data === 'string' ? JSON.parse(data) : data;
                if(res.status == 'success') {
                    if(res.data.name) $card.find('.b-name').val(res.data.name);
                    if(res.data.designation) $card.find('.b-desig').val(res.data.designation);
                    if(res.data.section) $card.find('.b-sec').val(res.data.section);
                    if(res.data.department) $card.find('.b-dept').val(res.data.department);
                    if(res.data.date_of_joining) $card.find('.b-join-date').val(res.data.date_of_joining);
                }
            } catch(e) {}
        });
    }

    $('#fetchRequester').click(function() {
        let empId = $('#emp_id').val().trim();
        if(!empId) return alert("Please enter Requester Employee ID");
        fetchRequesterDetails();
    });

    $('#emp_id').on('change blur', fetchRequesterDetails);

    // Delegated events for beneficiary cards
    $(document).on('click', '.search-b-btn', function() {
        let $card = $(this).closest('.beneficiary-card');
        let empId = $card.find('.b-emp-id').val().trim();
        if(!empId) return alert("Please enter Beneficiary Employee ID");
        fetchScopedBeneficiaryDetails($card);
    });

    $(document).on('change blur', '.b-emp-id', function() {
        let $card = $(this).closest('.beneficiary-card');
        fetchScopedBeneficiaryDetails($card);
    });

    // Dynamic Beneficiary Cards Management
    function updateBeneficiaryNumbers() {
        let $cards = $('#beneficiaries_container .beneficiary-card');
        $cards.each(function(index) {
            let num = index + 1;
            $(this).attr('data-b-index', num);
            $(this).find('.beneficiary-title').html('<i class="fas fa-user-tag text-primary"></i> Beneficiary #' + num);
            
            if ($cards.length > 1) {
                $(this).find('.remove-b-wrapper').show();
            } else {
                $(this).find('.remove-b-wrapper').hide();
            }
        });
    }

    function addBeneficiaryBlock() {
        let count = $('#beneficiaries_container .beneficiary-card').length + 1;
        let html = `
        <div class="beneficiary-card" data-b-index="${count}">
            <div class="beneficiary-card-header">
                <span class="beneficiary-title"><i class="fas fa-user-tag text-primary"></i> Beneficiary #${count}</span>
                <div class="remove-b-wrapper">
                    <button type="button" class="btn btn-sm btn-outline-danger py-0.5 px-2 rounded-2" style="font-size: 0.72rem;" onclick="removeBeneficiaryBlock(this)"><i class="fas fa-trash me-1"></i> Remove</button>
                </div>
            </div>
            <div class="row g-2">
                <div class="col-md-3">
                    <label class="form-label">Employee Status</label>
                    <select name="emp_status[]" class="form-select">
                        <option value="New">New</option>
                        <option value="Old">Old</option>
                    </select>
                </div>
                <div class="col-md-3">
                    <label class="form-label">Joining Date</label>
                    <input type="date" name="emp_join_date[]" class="form-control b-join-date">
                </div>
                <div class="col-md-3">
                    <label class="form-label">Beneficiary ID</label>
                    <div class="d-flex">
                        <input type="text" name="beneficiary_emp_id[]" class="form-control b-emp-id input-with-fetch" placeholder="Beneficiary ID" required>
                        <button type="button" class="fetch-btn search-b-btn" title="Search Beneficiary"><i class="fas fa-search"></i></button>
                    </div>
                </div>
                <div class="col-md-3">
                    <label class="form-label">Beneficiary Name</label>
                    <input type="text" name="beneficiary_name[]" class="form-control b-name" placeholder="Beneficiary Name" required>
                </div>
                <div class="col-md-4">
                    <label class="form-label">Designation</label>
                    <input type="text" name="beneficiary_designation[]" class="form-control b-desig" placeholder="Designation">
                </div>
                <div class="col-md-4">
                    <label class="form-label">Department</label>
                    <input type="text" name="beneficiary_dept[]" class="form-control b-dept" placeholder="Department">
                </div>
                <div class="col-md-4">
                    <label class="form-label">Section</label>
                    <input type="text" name="beneficiary_section[]" class="form-control b-sec" placeholder="Section">
                </div>
            </div>
        </div>`;
        $('#beneficiaries_container').append(html);
        updateBeneficiaryNumbers();
    }

    function removeBeneficiaryBlock(btn) {
        if ($('#beneficiaries_container .beneficiary-card').length <= 1) return;
        $(btn).closest('.beneficiary-card').remove();
        updateBeneficiaryNumbers();
    }

    // Dynamic Email Accounts Management
    function updateEmailAccountNumbers() {
        let $cards = $('#email_accounts_container .email-account-card');
        $cards.each(function(index) {
            let num = index + 1;
            $(this).attr('data-acc-index', num);
            $(this).find('.beneficiary-title').html('<i class="fas fa-envelope text-info"></i> Account #' + num);
            
            if ($cards.length > 1) {
                $(this).find('.remove-acc-wrapper').show();
            } else {
                $(this).find('.remove-acc-wrapper').hide();
            }
        });
    }

    function addEmailAccountBlock() {
        let count = $('#email_accounts_container .email-account-card').length + 1;
        let html = `
        <div class="beneficiary-card email-account-card" data-acc-index="${count}">
            <div class="beneficiary-card-header">
                <span class="beneficiary-title"><i class="fas fa-envelope text-info"></i> Account #${count}</span>
                <div class="remove-acc-wrapper">
                    <button type="button" class="btn btn-sm btn-outline-danger py-0.5 px-2 rounded-2" style="font-size: 0.72rem;" onclick="removeEmailAccountBlock(this)"><i class="fas fa-trash me-1"></i> Remove</button>
                </div>
            </div>
            <div class="row g-2">
                <div class="col-12 mb-1">
                    <label class="form-label">Suggested Email Address</label>
                    <div class="d-flex">
                        <input type="text" class="form-control input-email-addon" name="suggested_email[]" required placeholder="e.g. john.doe">
                        <span class="input-group-text-compact">@purbanigroup.com</span>
                    </div>
                </div>
                <div class="col-12 mb-1">
                    <label class="form-label">Access / Group Requirements</label>
                    <textarea class="form-control" name="group_access[]" rows="2" placeholder="e.g. Add to 'Sales Team' group..."></textarea>
                </div>
                <div class="col-12 mb-1">
                    <label class="form-label">Justification / Reason</label>
                    <textarea class="form-control" name="justification[]" rows="2" required placeholder="Why is this corporate email account needed?"></textarea>
                </div>
            </div>
        </div>`;
        $('#email_accounts_container').append(html);
        updateEmailAccountNumbers();
    }

    function removeEmailAccountBlock(btn) {
        if ($('#email_accounts_container .email-account-card').length <= 1) return;
        $(btn).closest('.email-account-card').remove();
        updateEmailAccountNumbers();
    }
</script>
<script src="js/employee_autofill.js?v=<?= filemtime(__DIR__ . '/js/employee_autofill.js') ?>"></script>
</body>
</html>
