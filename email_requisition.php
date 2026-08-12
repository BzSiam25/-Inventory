<?php
session_start();
if (!isset($_SESSION['logged_in']) || !$_SESSION['logged_in']) {
  header("Location: login.php");
  exit;
}
require 'config.php';

try {
    $pdo->exec("CREATE TABLE IF NOT EXISTS email_requisition (
        id INT AUTO_INCREMENT PRIMARY KEY,
        requisition_id VARCHAR(50) NOT NULL,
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

    $pdo->exec("ALTER TABLE email_requisition ADD COLUMN IF NOT EXISTS requisition_id varchar(50) AFTER id");
    $pdo->exec("ALTER TABLE email_requisition ADD COLUMN IF NOT EXISTS emp_join_date date AFTER req_date");
    $pdo->exec("ALTER TABLE email_requisition ADD COLUMN IF NOT EXISTS emp_status varchar(50) AFTER emp_join_date");
    $pdo->exec("ALTER TABLE email_requisition ADD COLUMN IF NOT EXISTS requested_by varchar(150) AFTER emp_status");
    $pdo->exec("ALTER TABLE email_requisition ADD COLUMN IF NOT EXISTS designation varchar(150) AFTER requested_by");
    $pdo->exec("ALTER TABLE email_requisition ADD COLUMN IF NOT EXISTS dept varchar(150) AFTER designation");
    $pdo->exec("ALTER TABLE email_requisition ADD COLUMN IF NOT EXISTS section varchar(150) AFTER dept");
    $pdo->exec("ALTER TABLE email_requisition ADD COLUMN IF NOT EXISTS beneficiary_name varchar(150) AFTER emp_id");
    $pdo->exec("ALTER TABLE email_requisition ADD COLUMN IF NOT EXISTS beneficiary_emp_id varchar(50) AFTER beneficiary_name");
    $pdo->exec("ALTER TABLE email_requisition ADD COLUMN IF NOT EXISTS beneficiary_designation varchar(150) AFTER beneficiary_emp_id");
    $pdo->exec("ALTER TABLE email_requisition ADD COLUMN IF NOT EXISTS beneficiary_dept varchar(150) AFTER beneficiary_designation");
    $pdo->exec("ALTER TABLE email_requisition ADD COLUMN IF NOT EXISTS beneficiary_section varchar(150) AFTER beneficiary_dept");
    $pdo->exec("ALTER TABLE email_requisition ADD COLUMN IF NOT EXISTS suggested_email varchar(150)");
    $pdo->exec("ALTER TABLE email_requisition ADD COLUMN IF NOT EXISTS group_access text");
    $pdo->exec("ALTER TABLE email_requisition ADD COLUMN IF NOT EXISTS justification text");
} catch (PDOException $e) {}

$message = '';

if ($_SERVER['REQUEST_METHOD'] == 'POST') {
    $prefix = "HO-Email-";
    $sql_last = "SELECT requisition_id FROM email_requisition WHERE requisition_id LIKE '$prefix%' ORDER BY id DESC LIMIT 1";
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
    $requested_by = $_POST['requested_by'] ?? ''; 
    $emp_id = $_POST['emp_id'] ?? ''; 
    $dept = $_POST['dept'] ?? '';
    $section = $_POST['section'] ?? '';
    $designation = $_POST['designation'] ?? ''; 

    // Section 2: Beneficiary Details
    $emp_status = $_POST['emp_status'] ?? 'New';
    $emp_join_date = !empty($_POST['emp_join_date']) ? $_POST['emp_join_date'] : null; 
    $beneficiary_name = $_POST['beneficiary_name'] ?? '';
    $beneficiary_emp_id = $_POST['beneficiary_emp_id'] ?? '';
    $beneficiary_designation = $_POST['beneficiary_designation'] ?? '';
    $beneficiary_dept = $_POST['beneficiary_dept'] ?? '';
    $beneficiary_section = $_POST['beneficiary_section'] ?? '';

    // Section 3: Requisition Details
    $suggested_email = $_POST['suggested_email'] ?? '';
    $group_access = $_POST['group_access'] ?? '';
    $justification = $_POST['justification'] ?? '';

    try {
        $stmt = $pdo->prepare("INSERT INTO email_requisition (
            requisition_id, req_date, emp_join_date, emp_status, requested_by, 
            designation, dept, section, emp_id, beneficiary_name, 
            beneficiary_emp_id, beneficiary_designation, beneficiary_dept, beneficiary_section, 
            suggested_email, group_access, justification
        ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)");

        $stmt->execute([
            $requisition_id, $req_date, $emp_join_date, $emp_status, $requested_by, 
            $designation, $dept, $section, $emp_id, $beneficiary_name, 
            $beneficiary_emp_id, $beneficiary_designation, $beneficiary_dept, $beneficiary_section, 
            $suggested_email, $group_access, $justification
        ]);

        require_once 'notification_helper.php';
        $person_target = !empty($beneficiary_name) ? $beneficiary_name : $requested_by;
        create_notification(
            $pdo,
            'Email Requisition',
            'Email Requisition Issued',
            "Req #{$requisition_id} ({$suggested_email}) for {$person_target}",
            $requisition_id,
            'Requisition',
            null,
            $person_target,
            "print_email_req.php?req_id=" . urlencode($requisition_id)
        );

        $message = "<div class='alert alert-success'><i class='fas fa-check-circle'></i> Requisition Saved! Generating Official Form...</div>";
        echo "<script>setTimeout(function() { window.open('print_email_req.php?req_id=$requisition_id', '_blank'); }, 1500);</script>";
    } catch (Exception $e) {
        $message = "<div class='alert alert-danger'>Error: " . $e->getMessage() . "</div>";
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
    @import url('https://fonts.googleapis.com/css2?family=Inter:wght@300;400;500;600;700&display=swap');
    .section-label { background: #f1f5f9; padding: 10px 15px; border-left: 4px solid #2563eb; font-weight: bold; margin-bottom: 15px; font-size: 15px; }
    .form-card { background: white; padding: 30px; border-radius: 12px; box-shadow: 0 5px 15px rgba(0,0,0,0.05); }
    .header-title { font-size: 1.5rem; font-weight: 700; color: #111827; margin-bottom: 20px; display: flex; align-items: center; gap: 10px; }
    .header-title i { color: #2563eb; }
    .btn-purple { background: #2563eb; color: white; border: none; padding: 10px 20px; font-weight: bold; }
    .btn-purple:hover { background: #732d91; color: white; }
    .fetch-btn { background: #e2e8f0; border: none; color: #475569; font-weight: 600; border-radius: 8px; padding: 12px; margin-left: 10px; transition: all 0.3s; }
    .fetch-btn:hover { background: #cbd5e1; }
    .input-group-text { border-top-left-radius: 0; border-bottom-left-radius: 0; border-left: none; background: #e2e8f0; font-weight:600; color:#475569; }
    .form-control.with-addon { border-top-right-radius: 0; border-bottom-right-radius: 0; border-right: none;}
    .form-label { font-weight: 600; color: #495057; font-family: 'Inter', sans-serif; font-size: 14px; margin-bottom: 8px; }
  </style>
</head>
<body>
<div class="container-fluid p-0">
<div class="row g-0">
<?php include 'sidebar.php'; ?>
<div class="col-md-9 col-lg-10 p-4" style="height: 100vh; overflow-y: auto; background-color: #f4f7f6;">
<div class="container mt-3 max-w-4xl" style="max-width: 900px;">
<h3 class="header-title"><i class="fas fa-envelope-open-text"></i> Official Email Requisition</h3>
<?= $message ?>
<div class="form-card">
<form method="POST" action="">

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

<!-- Section 2 – Beneficiary Details -->
<div class="section-label">SECTION 2 – Beneficiary Details</div>
<div class="row g-3 mb-4">
    <div class="col-md-3">
        <label class="form-label">Employee Status</label>
        <select name="emp_status" class="form-select">
            <option value="New">New</option>
            <option value="Old">Old</option>
        </select>
    </div>
    <div class="col-md-3">
        <label class="form-label">Employee Joining Date</label>
        <input type="date" name="emp_join_date" id="emp_join_date" class="form-control">
    </div>
    <div class="col-md-3">
        <label class="form-label">ID</label>
        <div class="d-flex">
            <input type="text" name="beneficiary_emp_id" id="beneficiary_emp_id" class="form-control" placeholder="Beneficiary ID">
            <button type="button" class="fetch-btn" id="fetchBeneficiary" title="Search Beneficiary"><i class="fas fa-search"></i></button>
        </div>
    </div>
    <div class="col-md-3">
        <label class="form-label">Name</label>
        <input type="text" name="beneficiary_name" id="beneficiary_name" class="form-control" placeholder="Beneficiary Name">
    </div>
    <div class="col-md-4">
        <label class="form-label">Designation</label>
        <input type="text" name="beneficiary_designation" id="beneficiary_designation" class="form-control" placeholder="Designation">
    </div>
    <div class="col-md-4">
        <label class="form-label">Department</label>
        <input type="text" name="beneficiary_dept" id="beneficiary_dept" class="form-control" placeholder="Department">
    </div>
    <div class="col-md-4">
        <label class="form-label">Section</label>
        <input type="text" name="beneficiary_section" id="beneficiary_section" class="form-control" placeholder="Section">
    </div>
</div>

<!-- Section 3 – Requisition Details -->
<div class="section-label d-flex justify-content-between align-items-center mt-4">
    <span>SECTION 3 – Requisition Details</span>
</div>
<div class="row g-3">
    <div class="col-12 mb-3">
        <label class="fw-bold mb-2">Suggested Email Address</label>
        <div class="input-group">
            <input type="text" class="form-control with-addon" name="suggested_email" required placeholder="e.g. john.doe">
            <span class="input-group-text">@purbanigroup.com</span>
        </div>
    </div>
    <div class="col-12 mb-3">
        <label class="fw-bold mb-2">Access / Group Requirements</label>
        <textarea class="form-control" name="group_access" rows="2" placeholder="e.g. Add to 'Sales Team' group, give access to shared mailbox..."></textarea>
    </div>
    <div class="col-12 mb-3">
        <label class="fw-bold mb-2">Justification / Reason</label>
        <textarea class="form-control" name="justification" rows="3" required placeholder="Why is this email account needed?"></textarea>
    </div>
</div>

<div class="mt-4 text-end">
<button type="submit" class="btn btn-purple"><i class="fas fa-print"></i> Generate Standard Print Form</button>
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

    // Auto-fetch Beneficiary Details
    function fetchBeneficiaryDetails() {
        let empId = $('#beneficiary_emp_id').val().trim();
        if(!empId) return;
        
        $.post('fetch_employee.php', { emp_id: empId }, function(data) {
            try {
                let res = typeof data === 'string' ? JSON.parse(data) : data;
                if(res.status == 'success') {
                    if(res.data.name) $('#beneficiary_name').val(res.data.name);
                    if(res.data.designation) $('#beneficiary_designation').val(res.data.designation);
                    if(res.data.section) $('#beneficiary_section').val(res.data.section);
                    if(res.data.department) $('#beneficiary_dept').val(res.data.department);
                    if(res.data.date_of_joining) $('#emp_join_date').val(res.data.date_of_joining);
                }
            } catch(e) {}
        });
    }

    $('#fetchRequester').click(function() {
        let empId = $('#emp_id').val().trim();
        if(!empId) return alert("Please enter Requester Employee ID");
        fetchRequesterDetails();
    });

    $('#fetchBeneficiary').click(function() {
        let empId = $('#beneficiary_emp_id').val().trim();
        if(!empId) return alert("Please enter Beneficiary Employee ID");
        fetchBeneficiaryDetails();
    });

    $('#emp_id').on('change blur', fetchRequesterDetails);
    $('#beneficiary_emp_id').on('change blur', fetchBeneficiaryDetails);
</script>
<script src="js/employee_autofill.js"></script>
</body>
</html>
