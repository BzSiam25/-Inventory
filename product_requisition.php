<?php
session_start();
if (!isset($_SESSION['logged_in']) || !$_SESSION['logged_in']) {
  header("Location: login.php");
  exit;
}
require 'config.php';
try {
    // Dynamically create tables if they don't exist
    $pdo->exec("CREATE TABLE IF NOT EXISTS product_requisition (
        id INT AUTO_INCREMENT PRIMARY KEY,
        requisition_id VARCHAR(50) NOT NULL,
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
    $prefix = "HO-Requisition-";
    $sql_last = "SELECT requisition_id FROM product_requisition WHERE requisition_id LIKE '$prefix%' ORDER BY id DESC LIMIT 1";
    $result_last = $pdo->query($sql_last);
    if ($result_last && $result_last->rowCount() > 0) {
        $row_last = $result_last->fetch(PDO::FETCH_ASSOC);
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
                requisition_id, req_date, emp_join_date, emp_status, requested_by, 
                designation, dept, section, emp_id, beneficiary_name, 
                beneficiary_emp_id, beneficiary_designation, beneficiary_dept, beneficiary_section, 
                required_type, others_type
            ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)");

            $stmt->execute([
                $requisition_id, $req_date, $first_b['join_date'], $first_b['status'], $requested_by, 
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

            // 3. Array-based insert logic for dynamic items
            if (!empty($_POST['item_name']) && is_array($_POST['item_name'])) {
                $stmt_item = $pdo->prepare("INSERT INTO requisition_items (requisition_id, item_name, specification, quantity, company_name, required_for, purpose_reason, product_status) VALUES (?, ?, ?, ?, ?, ?, ?, ?)");
                for ($i = 0; $i < count($_POST['item_name']); $i++) {
                    if (!empty($_POST['item_name'][$i])) {
                        $stmt_item->execute([
                            $requisition_id,
                            $_POST['item_name'][$i],
                            $_POST['specification'][$i] ?? '',
                            $_POST['quantity'][$i] ?? 1,
                            $_POST['company_name'][$i] ?? '',
                            $_POST['required_for'][$i] ?? '',
                            $_POST['purpose_reason'][$i] ?? '',
                            $_POST['product_status'][$i] ?? 'New'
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
    @import url('https://fonts.googleapis.com/css2?family=Inter:wght@300;400;500;600;700&display=swap');
    .req-card {
        background: rgba(255, 255, 255, 0.95);
        border-radius: 16px;
        box-shadow: 0 10px 30px rgba(0,0,0,0.08);
        border: none;
        backdrop-filter: blur(10px);
        overflow: hidden;
    }
    .req-header {
        background: linear-gradient(135deg, #0f172a 0%, #2563eb 100%);
        color: white;
        padding: 25px;
        text-align: center;
        font-family: 'Inter', sans-serif;
    }
    .req-header h3 { font-weight: 700; margin-bottom: 5px; }
    .req-header p { opacity: 0.8; margin-bottom: 0; font-size: 14px; }
    .req-body { padding: 40px; }
    .form-control, .form-select {
        border-radius: 8px;
        padding: 12px 15px;
        border: 1px solid #e1e5eb;
        background-color: #f8fafc;
        transition: all 0.3s ease;
        font-size: 14.5px;
    }
    .form-control:focus, .form-select:focus {
        border-color: #2563eb;
        box-shadow: 0 0 0 4px rgba(37, 99, 235, 0.1);
        background-color: #fff;
    }
    .form-label { font-weight: 600; color: #495057; font-family: 'Inter', sans-serif; font-size: 14px; margin-bottom: 8px; }
    .btn-submit {
        background: linear-gradient(135deg, #2563eb, #0f172a);
        border: none;
        padding: 12px 25px;
        border-radius: 8px;
        color: white;
        font-weight: 600;
        letter-spacing: 0.5px;
        transition: all 0.3s ease;
        width: 100%;
        margin-top: 20px;
    }
    .btn-submit:hover {
        transform: translateY(-2px);
        box-shadow: 0 8px 20px rgba(37, 99, 235, 0.3);
        color: white;
    }
    .fetch-btn {
        background: #e2e8f0; border: none; color: #475569; font-weight: 600; border-radius: 8px; padding: 12px; margin-left: 10px; transition: all 0.3s;
    }
    .fetch-btn:hover { background: #cbd5e1; }
    .section-label { background: #f1f5f9; padding: 10px 15px; border-left: 4px solid #2563eb; font-weight: bold; margin-bottom: 15px; font-size: 15px; }
    .subsection-label { background: #f8fafc; padding: 8px 15px; border-left: 3px solid #94a3b8; border-bottom: 1px solid #e2e8f0; font-weight: 700; color: #334155; margin-bottom: 15px; font-size: 14px; }
    .form-card { background: white; padding: 30px; border-radius: 12px; box-shadow: 0 5px 15px rgba(0,0,0,0.05); }
    .header-title { font-size: 1.5rem; font-weight: 700; color: #111827; margin-bottom: 20px; display: flex; align-items: center; gap: 10px; }
    .header-title i { color: #2563eb; }
    .btn-purple { background: #2563eb; color: white; border: none; padding: 10px 20px; font-weight: bold; }
    .btn-purple:hover { background: #732d91; color: white; }
    
    /* Beneficiary Card Styling */
    .beneficiary-card {
        background: #fafafa;
        border: 1px solid #e2e8f0;
        border-radius: 10px;
        padding: 20px;
        margin-bottom: 20px;
        position: relative;
        transition: all 0.2s ease-in-out;
    }
    .beneficiary-card:hover {
        border-color: #cbd5e1;
        box-shadow: 0 4px 12px rgba(0,0,0,0.03);
    }
    .beneficiary-card-header {
        display: flex;
        justify-content: space-between;
        align-items: center;
        margin-bottom: 15px;
        padding-bottom: 10px;
        border-bottom: 1px solid #edf2f7;
    }
    .beneficiary-title {
        font-weight: 700;
        color: #1e293b;
        font-size: 15px;
        display: flex;
        align-items: center;
        gap: 8px;
    }
  </style>
</head>
<body>
<div class="container-fluid p-0">
<div class="row g-0">
<?php include 'sidebar.php'; ?>
<div class="col-md-9 col-lg-10 p-4" style="height: 100vh; overflow-y: auto; background-color: #f4f7f6;">
<div class="container mt-3 max-w-4xl" style="max-width: 900px;">
<h3 class="header-title"><i class="fas fa-file-signature"></i> Official Product Requisition</h3>
<?= $message ?>
<div class="form-card">
<form method="POST" action="" id="reqForm">

<!-- Section 1 – Requester Details -->
<div class="section-label">SECTION 1 – Requester Details</div>
<div class="row g-3 mb-4">
    <div class="col-md-4">
        <label class="form-label">Requisition Date</label>
        <input type="date" name="req_date" class="form-control" value="<?= date('Y-m-d') ?>" required>
    </div>
    <div class="col-md-4">
        <label class="form-label">ID</label>
        <div class="d-flex">
            <input type="text" name="emp_id" id="emp_id" class="form-control" placeholder="Requester ID" required>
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
<div class="section-label mb-3">
    <span>SECTION 2 – Beneficiary & Requisition Details</span>
</div>

<!-- Subsection: Beneficiary Details -->
<div class="subsection-label d-flex justify-content-between align-items-center mb-3">
    <span>Beneficiary Details</span>
    <button type="button" class="btn btn-sm btn-primary fw-bold" onclick="addBeneficiaryBlock()"><i class="fas fa-plus me-1"></i> Add Beneficiary</button>
</div>

<div id="beneficiaries_container">
    <div class="beneficiary-card" data-b-index="1">
        <div class="beneficiary-card-header">
            <span class="beneficiary-title"><i class="fas fa-user-tag text-primary"></i> Beneficiary #1</span>
            <div class="remove-b-wrapper" style="display: none;">
                <button type="button" class="btn btn-sm btn-outline-danger fw-bold" onclick="removeBeneficiaryBlock(this)"><i class="fas fa-trash me-1"></i> Remove Beneficiary</button>
            </div>
        </div>
        <div class="row g-3">
            <div class="col-md-3">
                <label class="form-label">Employee Status</label>
                <select name="emp_status[]" class="form-select">
                    <option value="New">New</option>
                    <option value="Old">Old</option>
                </select>
            </div>
            <div class="col-md-3">
                <label class="form-label">Employee Joining Date</label>
                <input type="date" name="emp_join_date[]" class="form-control b-join-date">
            </div>
            <div class="col-md-3">
                <label class="form-label">Beneficiary ID</label>
                <div class="d-flex">
                    <input type="text" name="beneficiary_emp_id[]" class="form-control b-emp-id" placeholder="Beneficiary ID" required>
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
<div class="subsection-label d-flex justify-content-between align-items-center mt-4 mb-3">
    <span>Requisition Details</span>
    <button type="button" class="btn btn-sm btn-success fw-bold" onclick="addItemRow()"><i class="fas fa-plus me-1"></i> Add Item</button>
</div>

<div id="dynamic_items">
    <div class="row g-3 item-row mb-3 border-bottom pb-3">
        <div class="col-md-4"><label class="form-label">Item Name</label><input type="text" name="item_name[]" class="form-control" required></div>
        <div class="col-md-2"><label class="form-label">Quantity</label><input type="number" name="quantity[]" class="form-control" value="1" min="1" required></div>
        <div class="col-md-3"><label class="form-label">Company</label><input type="text" name="company_name[]" class="form-control" required></div>
        <div class="col-md-3"><label class="form-label">User / Required for</label><input type="text" name="required_for[]" class="form-control"></div>
        <div class="col-md-6"><label class="form-label">Specification</label><input type="text" name="specification[]" class="form-control" placeholder="e.g. 16GB RAM, Intel i7..."></div>
        <div class="col-md-6"><label class="form-label">Purpose / Reason</label><input type="text" name="purpose_reason[]" class="form-control"></div>
        <div class="col-md-3"><label class="form-label">New/Replacement</label>
            <select name="product_status[]" class="form-select"><option value="New">New</option><option value="Replacement">Replacement</option></select>
        </div>
        <div class="col-md-3 text-end align-self-end">
            <!-- First item row cannot be removed -->
        </div>
    </div>
</div>

<div class="mt-4 text-end">
    <button type="submit" class="btn btn-purple shadow-sm"><i class="fas fa-print me-2"></i> Generate Standard Print Form</button>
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
            
            // Show/hide remove button based on total cards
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
                    <button type="button" class="btn btn-sm btn-outline-danger fw-bold" onclick="removeBeneficiaryBlock(this)"><i class="fas fa-trash me-1"></i> Remove Beneficiary</button>
                </div>
            </div>
            <div class="row g-3">
                <div class="col-md-3">
                    <label class="form-label">Employee Status</label>
                    <select name="emp_status[]" class="form-select">
                        <option value="New">New</option>
                        <option value="Old">Old</option>
                    </select>
                </div>
                <div class="col-md-3">
                    <label class="form-label">Employee Joining Date</label>
                    <input type="date" name="emp_join_date[]" class="form-control b-join-date">
                </div>
                <div class="col-md-3">
                    <label class="form-label">Beneficiary ID</label>
                    <div class="d-flex">
                        <input type="text" name="beneficiary_emp_id[]" class="form-control b-emp-id" placeholder="Beneficiary ID" required>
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

    function addItemRow() {
        let rowHtml = `
        <div class="row g-3 item-row mb-3 border-bottom pb-3">
            <div class="col-md-4"><label class="form-label">Item Name</label><input type="text" name="item_name[]" class="form-control" required></div>
            <div class="col-md-2"><label class="form-label">Quantity</label><input type="number" name="quantity[]" class="form-control" value="1" min="1" required></div>
            <div class="col-md-3"><label class="form-label">Company</label><input type="text" name="company_name[]" class="form-control" required></div>
            <div class="col-md-3"><label class="form-label">User / Required for</label><input type="text" name="required_for[]" class="form-control"></div>
            <div class="col-md-6"><label class="form-label">Specification</label><input type="text" name="specification[]" class="form-control" placeholder="e.g. 16GB RAM, Intel i7..."></div>
            <div class="col-md-6"><label class="form-label">Purpose / Reason</label><input type="text" name="purpose_reason[]" class="form-control"></div>
            <div class="col-md-3"><label class="form-label">New/Replacement</label>
                <select name="product_status[]" class="form-select"><option value="New">New</option><option value="Replacement">Replacement</option></select>
            </div>
            <div class="col-md-3 text-end align-self-end">
                <button type="button" class="btn btn-danger btn-sm fw-bold" onclick="this.closest('.item-row').remove()"><i class="fas fa-trash me-1"></i> Remove</button>
            </div>
        </div>`;
        $('#dynamic_items').append(rowHtml);
    }
</script>
<script src="js/employee_autofill.js"></script>
</body>
</html>
