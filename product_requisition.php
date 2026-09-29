<?php
session_start();
if (!isset($_SESSION['logged_in']) || !$_SESSION['logged_in']) {
  header("Location: login.php");
  exit;
}
require 'config.php';
require_once __DIR__ . '/requisition_receiving_helper.php';
ensure_requisition_receiving_schema($pdo);

$is_super_admin = is_super_admin();
$is_admin       = is_company_admin() || $is_super_admin;
$user_branch    = get_user_company();
$factory_names  = get_factory_names();

try {
    // Dynamically create tables if they don't exist
    $pdo->exec("CREATE TABLE IF NOT EXISTS product_requisition (
        id INT AUTO_INCREMENT PRIMARY KEY,
        requisition_id VARCHAR(50) NOT NULL,
        company_name VARCHAR(100) NULL,
        req_date DATE NULL,
        emp_join_date DATE NULL,
        emp_status VARCHAR(50) NULL,
        requested_by VARCHAR(150) NULL,
        designation VARCHAR(100) NULL,
        dept VARCHAR(100) NULL,
        section VARCHAR(100) NULL,
        emp_id VARCHAR(50) NULL,
        beneficiary_name VARCHAR(150) NULL,
        beneficiary_emp_id VARCHAR(50) NULL,
        beneficiary_designation VARCHAR(100) NULL,
        beneficiary_dept VARCHAR(100) NULL,
        beneficiary_section VARCHAR(100) NULL,
        required_type VARCHAR(50) NULL,
        others_type VARCHAR(150) NULL,
        created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
    )");
    
    $pdo->exec("CREATE TABLE IF NOT EXISTS requisition_items (
        id INT AUTO_INCREMENT PRIMARY KEY,
        requisition_id VARCHAR(50) NOT NULL,
        item_name VARCHAR(150) NULL,
        specification TEXT NULL,
        quantity INT DEFAULT 1,
        company_name VARCHAR(150) NULL,
        required_for VARCHAR(150) NULL,
        purpose_reason TEXT NULL,
        product_status VARCHAR(50) NULL
    )");

    $pdo->exec("CREATE TABLE IF NOT EXISTS requisition_beneficiaries (
        id INT AUTO_INCREMENT PRIMARY KEY,
        requisition_id VARCHAR(50) NOT NULL,
        employee_status VARCHAR(50) DEFAULT 'New',
        employee_join_date DATE NULL,
        beneficiary_emp_id VARCHAR(50) NOT NULL,
        beneficiary_name VARCHAR(150) NOT NULL,
        beneficiary_designation VARCHAR(100) NULL,
        beneficiary_dept VARCHAR(100) NULL,
        beneficiary_section VARCHAR(100) NULL,
        created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
        INDEX idx_req_id (requisition_id),
        INDEX idx_beneficiary_emp_id (beneficiary_emp_id),
        UNIQUE KEY uk_req_emp (requisition_id, beneficiary_emp_id)
    )");
} catch (PDOException $e) {}

$message = '';
if ($_SERVER['REQUEST_METHOD'] == 'POST') {
    $target_company = $is_super_admin 
        ? (!empty($_POST['company_name'][0]) ? trim($_POST['company_name'][0]) : 'HO') 
        : (!empty($user_branch) ? $user_branch : 'HO');

    $prefix = $target_company . "-Requisition-";
    $stmt_last = $pdo->prepare("SELECT requisition_id FROM product_requisition WHERE requisition_id LIKE ? ORDER BY id DESC LIMIT 1");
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

    if (!empty($validation_error)) {
        $message = "<div class='alert alert-danger'><i class='fas fa-exclamation-triangle me-2'></i>" . htmlspecialchars($validation_error) . "</div>";
    } else {
        // Section 3: Requisition Details
        $others_type = $_POST['others_type'] ?? '';
        $required_type = trim($_POST['required_type'] ?? '');

        // Legacy first beneficiary fallback
        $first_b = $beneficiaries_data[0];

        try {
            $pdo->beginTransaction();

            // 1. Insert parent requisition header
            $stmt = $pdo->prepare("INSERT INTO product_requisition (
                requisition_id, company_name, req_date, emp_join_date, emp_status, requested_by, 
                designation, dept, section, emp_id, beneficiary_name, 
                beneficiary_emp_id, beneficiary_designation, beneficiary_dept, beneficiary_section, 
                required_type, others_type, receiving_status
            ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 'Pending')");

            $stmt->execute([
                $requisition_id, $target_company, $req_date, $first_b['join_date'], $first_b['status'], $requested_by, 
                $designation, $dept, $section, $emp_id, $first_b['name'], 
                $first_b['emp_id'], $first_b['designation'], $first_b['dept'], $first_b['section'], 
                $required_type, $others_type
            ]);

            // 2. Insert all beneficiaries into requisition_beneficiaries
            $stmt_b = $pdo->prepare("INSERT INTO requisition_beneficiaries (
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

            // 3. Array-based insert logic for dynamic items with quantity tracking
            if (!empty($_POST['item_name']) && is_array($_POST['item_name'])) {
                $stmt_item = $pdo->prepare("INSERT INTO requisition_items (
                    requisition_id, item_name, specification, quantity, 
                    company_name, required_for, purpose_reason, product_status,
                    requested_qty, received_qty, due_qty, receiving_status
                ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, 0, ?, 'Pending')");

                for ($i = 0; $i < count($_POST['item_name']); $i++) {
                    if (!empty($_POST['item_name'][$i])) {
                        $item_qty = max(1, (int)($_POST['quantity'][$i] ?? 1));
                        $row_company = $is_super_admin 
                            ? (!empty($_POST['company_name'][$i]) ? trim($_POST['company_name'][$i]) : $target_company) 
                            : $target_company;

                        $stmt_item->execute([
                            $requisition_id,
                            $_POST['item_name'][$i],
                            $_POST['specification'][$i] ?? '',
                            $item_qty,
                            $row_company,
                            $_POST['required_for'][$i] ?? '',
                            $_POST['purpose_reason'][$i] ?? '',
                            $_POST['product_status'][$i] ?? 'New',
                            $item_qty, // requested_qty
                            $item_qty  // due_qty (initially = requested_qty)
                        ]);
                    }
                }
            }

            $pdo->commit();

            require_once 'notification_helper.php';
            $b_count = count($beneficiaries_data);
            $person_target = $first_b['name'];
            $notification_msg = ($b_count > 1) 
                ? "Req #{$requisition_id} issued for {$b_count} beneficiaries ({$person_target}, etc.)" 
                : "Req #{$requisition_id} issued for {$person_target}";

            create_notification(
                $pdo,
                'Product Requisition',
                'Product Requisition Issued',
                $notification_msg,
                $requisition_id,
                'Requisition',
                null,
                $person_target,
                "print_product_req.php?req_id=" . urlencode($requisition_id)
            );

            $message = "<div class='alert alert-success'><i class='fas fa-check-circle me-2'></i> Requisition Saved! Generating Official Form...</div>";
            echo "<script>setTimeout(function() { window.open('print_product_req.php?req_id=$requisition_id', '_blank'); }, 1500);</script>";
        } catch (Exception $e) {
            $pdo->rollBack();
            $message = "<div class='alert alert-danger'><i class='fas fa-exclamation-circle me-2'></i> Error: " . htmlspecialchars($e->getMessage()) . "</div>";
        }
    }
}
$factory_names = get_factory_names();
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title>Product Requisition</title>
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
    
    /* Compact Item Row */
    .item-row {
        background: #FAFBFD;
        border: 1px solid #E2E8F0;
        border-radius: 8px;
        padding: 12px;
        margin-bottom: 10px;
        transition: all 0.2s ease-in-out;
    }
    
    .item-row:hover {
        border-color: #CBD5E1;
        box-shadow: 0 2px 8px rgba(0,0,0,0.03);
    }
    
    .item-card-header {
        display: flex;
        justify-content: space-between;
        align-items: center;
        margin-bottom: 10px;
        padding-bottom: 6px;
        border-bottom: 1px solid #EDF2F7;
    }
    
    .item-tagline {
        font-weight: 700;
        color: #059669;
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
        <i class="fas fa-file-invoice"></i>
      </div>
      <div>
        <h1 class="dashboard-title">Official Product Requisition</h1>
        <p class="dashboard-subtitle">Create & generate official IT hardware and software requisitions</p>
      </div>
    </div>
    <div class="d-flex align-items-center gap-2">
      <span class="badge bg-primary bg-opacity-10 text-primary border border-primary-subtle px-2.5 py-1.5 rounded-pill shadow-xs" style="font-size: 0.78rem;">
        <i class="fas fa-plus-circle me-1"></i>New Entry
      </span>
    </div>
  </div>

<?= $message ?>

<div class="form-card-compact">
<form method="POST" action="" id="reqForm">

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
</div>

<!-- Section 2 – Beneficiary & Requisition Details -->
<div class="section-label mb-2">
    <i class="fas fa-users-gear text-primary"></i> SECTION 2 – Beneficiary & Requisition Details
</div>

<!-- Subsection: Beneficiary Details -->
<div class="subsection-label d-flex justify-content-between align-items-center mb-2">
    <span><i class="fas fa-id-card text-purple me-1"></i> Beneficiary Details</span>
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

<!-- Subsection: Requisition Details -->
<div class="subsection-label d-flex justify-content-between align-items-center mt-3 mb-2">
    <span><i class="fas fa-boxes-stacked text-success me-1"></i> Requisition Items</span>
    <button type="button" class="btn btn-sm btn-success py-0.5 px-2 rounded-2" style="font-size: 0.74rem; font-weight: 600;" onclick="addItemRow()"><i class="fas fa-plus me-1"></i> Add Item</button>
</div>

<div id="dynamic_items">
    <div class="item-row mb-2" data-item-index="1">
        <div class="item-card-header">
            <span class="item-tagline"><i class="fas fa-boxes-stacked text-success"></i> Item for Beneficiary 1</span>
            <div class="remove-item-wrapper" style="display: none;">
                <button type="button" class="btn btn-sm btn-outline-danger py-0.5 px-2 rounded-2" style="font-size: 0.72rem;" onclick="removeItemRow(this)"><i class="fas fa-trash me-1"></i> Remove</button>
            </div>
        </div>
        <div class="row g-2">
            <div class="col-md-4"><label class="form-label">Item Name</label><input type="text" name="item_name[]" class="form-control" placeholder="e.g. Laptop, Monitor" required></div>
            <div class="col-md-2"><label class="form-label">Quantity</label><input type="number" name="quantity[]" class="form-control" value="1" min="1" required></div>
            <div class="col-md-3">
                <label class="form-label">Company</label>
                <?php if ($is_super_admin): ?>
                    <select name="company_name[]" class="form-select" required>
                        <option value="">-- Select Company --</option>
                        <?php foreach ($factory_names as $code => $name): ?>
                            <option value="<?= htmlspecialchars($code) ?>"><?= htmlspecialchars($code) ?> (<?= htmlspecialchars($name) ?>)</option>
                        <?php endforeach; ?>
                    </select>
                <?php else: ?>
                    <input type="text" class="form-control" style="background-color: #f1f5f9;" value="<?= htmlspecialchars($user_branch) ?>" readonly>
                    <input type="hidden" name="company_name[]" value="<?= htmlspecialchars($user_branch) ?>">
                <?php endif; ?>
            </div>
            <div class="col-md-3"><label class="form-label">User / Required for</label><input type="text" name="required_for[]" class="form-control" placeholder="Target user"></div>
            <div class="col-md-5"><label class="form-label">Specification</label><input type="text" name="specification[]" class="form-control" placeholder="e.g. 16GB RAM, Intel i7..."></div>
            <div class="col-md-5"><label class="form-label">Purpose / Reason</label><input type="text" name="purpose_reason[]" class="form-control" placeholder="Reason for requisition"></div>
            <div class="col-md-2"><label class="form-label">Status</label>
                <select name="product_status[]" class="form-select"><option value="New">New</option><option value="Replacement">Replacement</option></select>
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
                    updateItemNumbers();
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

    $(document).on('input change', '.b-name, .b-emp-id', function() {
        updateItemNumbers();
    });

    // Dynamic Beneficiary Cards Management
    function updateBeneficiaryNumbers() {
        let $cards = $('#beneficiaries_container .beneficiary-card');
        $cards.each(function(index) {
            let num = index + 1;
            $(this).attr('data-b-index', num);
            $(this).find('.beneficiary-title').html('<i class="fas fa-user-tag text-primary"></i> Beneficiary #' + num);
            
            // Show/hide remove button based on total cards
            if ($cards.length > 1) {
                $(this).find('.remove-b-wrapper').show();
            } else {
                $(this).find('.remove-b-wrapper').hide();
            }
        });
        updateItemNumbers();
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

    // Dynamic Items Management & Beneficiary Linking
    function updateItemNumbers() {
        let $items = $('#dynamic_items .item-row');
        let $beneficiaries = $('#beneficiaries_container .beneficiary-card');

        let allBList = [];
        $beneficiaries.each(function() {
            let n = ($(this).find('.b-name').val() || '').trim();
            let id = ($(this).find('.b-emp-id').val() || '').trim();
            if (n || id) {
                allBList.push(n ? (id ? `${n} (${id})` : n) : `ID: ${id}`);
            }
        });
        let allBStr = allBList.join(', ');

        $items.each(function(index) {
            let num = index + 1;
            $(this).attr('data-item-index', num);

            let bInfo = '';
            let $userField = $(this).find('input[name="required_for[]"]');
            let currentVal = $userField.val().trim();
            let prevAuto = $userField.data('auto-val') || '';

            if ($items.length === 1 && allBList.length > 1) {
                bInfo = ` (All ${allBList.length} Beneficiaries)`;
                if (!currentVal || currentVal === prevAuto) {
                    $userField.val(allBStr);
                    $userField.data('auto-val', allBStr);
                }
            } else if (index < $beneficiaries.length) {
                let $bCard = $($beneficiaries[index]);
                let nameVal = ($bCard.find('.b-name').val() || '').trim();
                let empIdVal = ($bCard.find('.b-emp-id').val() || '').trim();
                if (nameVal) {
                    bInfo = ` (${nameVal})`;
                } else if (empIdVal) {
                    bInfo = ` (ID: ${empIdVal})`;
                }

                let autoVal = nameVal ? (empIdVal ? `${nameVal} (${empIdVal})` : nameVal) : (empIdVal ? `ID: ${empIdVal}` : '');
                if (autoVal && (!currentVal || currentVal === prevAuto)) {
                    $userField.val(autoVal);
                    $userField.data('auto-val', autoVal);
                }
            }

            let taglineText = ($items.length === 1 && allBList.length > 1)
                ? `Item for All Beneficiaries${bInfo}`
                : `Item for Beneficiary ${num}${bInfo}`;
            $(this).find('.item-tagline').html(`<i class="fas fa-boxes-stacked text-success"></i> ${taglineText}`);

            if ($items.length > 1) {
                $(this).find('.remove-item-wrapper').show();
            } else {
                $(this).find('.remove-item-wrapper').hide();
            }
        });
    }

    const isSuperAdmin = <?= $is_super_admin ? 'true' : 'false' ?>;
    const userBranch = <?= json_encode($user_branch) ?>;
    const companySelectOptionsHtml = `
        <option value="">-- Select Company --</option>
        <?php foreach ($factory_names as $code => $name): ?>
            <option value="<?= htmlspecialchars($code) ?>"><?= htmlspecialchars($code) ?> (<?= htmlspecialchars($name) ?>)</option>
        <?php endforeach; ?>
    `;

    function addItemRow() {
        let count = $('#dynamic_items .item-row').length + 1;
        let companyFieldHtml = isSuperAdmin
            ? `<select name="company_name[]" class="form-select" required>${companySelectOptionsHtml}</select>`
            : `<input type="text" class="form-control" style="background-color: #f1f5f9;" value="${userBranch}" readonly><input type="hidden" name="company_name[]" value="${userBranch}">`;

        let rowHtml = `
        <div class="item-row mb-2" data-item-index="${count}">
            <div class="item-card-header">
                <span class="item-tagline"><i class="fas fa-boxes-stacked text-success"></i> Item for Beneficiary ${count}</span>
                <div class="remove-item-wrapper">
                    <button type="button" class="btn btn-sm btn-outline-danger py-0.5 px-2 rounded-2" style="font-size: 0.72rem;" onclick="removeItemRow(this)"><i class="fas fa-trash me-1"></i> Remove</button>
                </div>
            </div>
            <div class="row g-2">
                <div class="col-md-4"><label class="form-label">Item Name</label><input type="text" name="item_name[]" class="form-control" placeholder="e.g. Laptop, Monitor" required></div>
                <div class="col-md-2"><label class="form-label">Quantity</label><input type="number" name="quantity[]" class="form-control" value="1" min="1" required></div>
                <div class="col-md-3">
                    <label class="form-label">Company</label>
                    ${companyFieldHtml}
                </div>
                <div class="col-md-3"><label class="form-label">User / Required for</label><input type="text" name="required_for[]" class="form-control" placeholder="Target user"></div>
                <div class="col-md-5"><label class="form-label">Specification</label><input type="text" name="specification[]" class="form-control" placeholder="e.g. 16GB RAM, Intel i7..."></div>
                <div class="col-md-5"><label class="form-label">Purpose / Reason</label><input type="text" name="purpose_reason[]" class="form-control" placeholder="Reason for requisition"></div>
                <div class="col-md-2"><label class="form-label">Status</label>
                    <select name="product_status[]" class="form-select"><option value="New">New</option><option value="Replacement">Replacement</option></select>
                </div>
            </div>
        </div>`;
        $('#dynamic_items').append(rowHtml);
        updateItemNumbers();
    }

    function removeItemRow(btn) {
        if ($('#dynamic_items .item-row').length <= 1) return;
        $(btn).closest('.item-row').remove();
        updateItemNumbers();
    }

    // Auto-resolve Employee IDs entered directly in User / Required for field
    $(document).on('change blur', 'input[name="required_for[]"]', function() {
        let $input = $(this);
        let rawVal = $input.val().trim();
        if (!rawVal) return;

        let tokens = rawVal.split(/[,;\n]+/).map(t => t.trim()).filter(Boolean);
        let needsFetch = false;
        tokens.forEach(function(tok) {
            if (/^\d{3,10}$/.test(tok)) {
                needsFetch = true;
            }
        });

        if (needsFetch) {
            let promises = tokens.map(function(tok) {
                if (/^\d{3,10}$/.test(tok)) {
                    return $.post('fetch_employee.php', { emp_id: tok }).then(function(res) {
                        try {
                            let data = typeof res === 'object' ? res : JSON.parse(res);
                            if (data.status === 'success' && data.data && data.data.name) {
                                return `${data.data.name} (${tok})`;
                            }
                        } catch(e) {}
                        return tok;
                    });
                } else {
                    return $.Deferred().resolve(tok).promise();
                }
            });

            $.when.apply($, promises).done(function() {
                let resolvedTokens = Array.prototype.slice.call(arguments);
                let newVal = resolvedTokens.join(', ');
                $input.val(newVal);
                $input.data('auto-val', newVal);
            });
        }
    });

    $(document).ready(function() {
        updateBeneficiaryNumbers();
        updateItemNumbers();
    });
</script>
<script src="js/employee_autofill.js?v=<?= filemtime(__DIR__ . '/js/employee_autofill.js') ?>"></script>
</body>
</html>
