<?php
session_start();
if (!isset($_SESSION['logged_in']) || !$_SESSION['logged_in']) {
  header("Location: login.php");
  exit;
}
require 'config.php';
require_once __DIR__.'/email_requisition_items_helper.php';
require_once __DIR__.'/email_progress_helper.php';
ensure_email_progress_schema($pdo);
$_SESSION['edit_email_csrf']??=bin2hex(random_bytes(32));

if (!isset($_GET['req_id'])) {
    die("Requisition ID is missing.");
}
$req_id = trim($_GET['req_id']);

$is_super_admin = is_super_admin();
$is_admin       = is_company_admin() || $is_super_admin;
$user_company   = get_user_company();
$factory_names  = function_exists('get_factory_names') ? get_factory_names() : ['HO' => 'Head Office'];

// RBAC Company Authorization Check
$stmt_auth = $pdo->prepare("SELECT company_name FROM email_requisition WHERE requisition_id = ? LIMIT 1");
$stmt_auth->execute([$req_id]);
$req_company = $stmt_auth->fetchColumn();
if ($req_company === false) {
    die("Requisition not found.");
}
$req_company = !empty($req_company) ? $req_company : 'HO';
if (!check_company_access($req_company)) {
    die("<div style='padding:25px; margin:20px; font-family:system-ui,sans-serif; background:#fef2f2; border:1px solid #fecaca; border-radius:10px; color:#991b1b;'>
        <h4 style='margin:0 0 8px;'><i class='fas fa-shield-alt'></i> 403 Forbidden - Access Denied</h4>
        <p style='margin:0 0 12px; font-size:14px;'>You do not have permission to view or edit requisitions belonging to <strong>" . htmlspecialchars($req_company) . "</strong>.</p>
        <a href='requisition_history.php' style='color:#2563eb; font-weight:600; text-decoration:none;'>&larr; Return to Requisition History</a>
    </div>");
}

$message = '';

if ($_SERVER['REQUEST_METHOD'] == 'POST') {
    if(!hash_equals($_SESSION['edit_email_csrf'],$_POST['csrf']??'')){http_response_code(403);exit('Session expired. Refresh and try again.');}
    // Section 1: Requester Details
    $req_date = !empty($_POST['req_date']) ? $_POST['req_date'] : null; 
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
        // Legacy first beneficiary fallback
        $first_b = $beneficiaries_data[0];

        try {
            $email_items=normalize_email_request_items($_POST);
            $suggested_email=$email_items[0]['suggested_email'];$group_access=$email_items[0]['group_access'];$justification=$email_items[0]['justification'];
            $pdo->beginTransaction();

            $target_company = $is_super_admin 
                ? (!empty($_POST['company_code']) ? trim($_POST['company_code']) : $req_company) 
                : $req_company;

            if(!isset($factory_names[$target_company])||!check_company_access($target_company))throw new RuntimeException('Company access denied.');

            $lock_parent=$pdo->prepare('SELECT company_name FROM email_requisition WHERE requisition_id=? LIMIT 1 FOR UPDATE');$lock_parent->execute([$req_id]);$locked_company=$lock_parent->fetchColumn();
            if(($locked_company?:'HO')!==$req_company)throw new RuntimeException('This requisition changed company. Refresh before editing.');
            if($target_company!==$req_company){$check_progress=$pdo->prepare("SELECT COUNT(*) FROM email_requisition_items WHERE requisition_id=? AND COALESCE(JSON_UNQUOTE(JSON_EXTRACT(IF(JSON_VALID(fulfillment_details),fulfillment_details,'{}'),'$.status')),'pending')<>'pending'");$check_progress->execute([$req_id]);if($check_progress->fetchColumn())throw new RuntimeException('A requisition with progress cannot move to another company.');}

            // 1. Update parent email requisition record
            $stmt = $pdo->prepare("UPDATE email_requisition SET 
                company_name=?, req_date=?, emp_join_date=?, emp_status=?, requested_by=?, designation=?, 
                dept=?, section=?, emp_id=?, beneficiary_name=?, beneficiary_emp_id=?, 
                beneficiary_designation=?, beneficiary_dept=?, beneficiary_section=?, 
                suggested_email=?, group_access=?, justification=? 
                WHERE requisition_id=?");

            $stmt->execute([
                $target_company, $req_date, $first_b['join_date'], $first_b['status'], $requested_by, $designation, 
                $dept, $section, $emp_id, $first_b['name'], $first_b['emp_id'], 
                $first_b['designation'], $first_b['dept'], $first_b['section'], 
                $suggested_email, $group_access, $justification, $req_id
            ]);

            // 2. Replace beneficiary records in child table
            $pdo->prepare("DELETE FROM email_requisition_beneficiaries WHERE requisition_id=?")->execute([$req_id]);

            $stmt_b = $pdo->prepare("INSERT INTO email_requisition_beneficiaries (
                requisition_id, employee_status, employee_join_date, beneficiary_emp_id, 
                beneficiary_name, beneficiary_designation, beneficiary_dept, beneficiary_section
            ) VALUES (?, ?, ?, ?, ?, ?, ?, ?)");

            foreach ($beneficiaries_data as $b) {
                $stmt_b->execute([
                    $req_id,
                    $b['status'],
                    $b['join_date'],
                    $b['emp_id'],
                    $b['name'],
                    $b['designation'],
                    $b['dept'],
                    $b['section']
                ]);
            }

            save_email_request_items($pdo,$req_id,$email_items);
            $pdo->commit();
            $message = "<div class='alert alert-success'><i class='fas fa-check-circle me-2'></i> Requisition Updated successfully!</div>";
        } catch (Exception $e) {
            if($pdo->inTransaction())$pdo->rollBack();
            $message = "<div class='alert alert-danger'><i class='fas fa-exclamation-circle me-2'></i> Error: " . htmlspecialchars($e->getMessage()) . "</div>";
        }
    }
}

// Fetch current header data
$stmt = $pdo->prepare("SELECT * FROM email_requisition WHERE requisition_id = ?");
$stmt->execute([$req_id]);
$req = $stmt->fetch(PDO::FETCH_ASSOC);

if (!$req) {
    die("Requisition not found!");
}

$email_items_query=$pdo->prepare('SELECT id,suggested_email,group_access,justification FROM email_requisition_items WHERE requisition_id=? ORDER BY id');$email_items_query->execute([$req_id]);$email_items=$email_items_query->fetchAll(PDO::FETCH_ASSOC);
if(!$email_items)$email_items=[['id'=>0,'suggested_email'=>$req['suggested_email']??'','group_access'=>$req['group_access']??'','justification'=>$req['justification']??'']];
if($_SERVER['REQUEST_METHOD']==='POST'&&is_array($_POST['suggested_email']??null)&&strpos($message,'alert-danger')!==false){$email_items=[];foreach(array_slice($_POST['suggested_email'],0,100) as $i=>$email)$email_items[]=['id'=>(int)($_POST['email_item_id'][$i]??0),'suggested_email'=>is_scalar($email)?$email:'','group_access'=>is_scalar($_POST['group_access'][$i]??'')?($_POST['group_access'][$i]??''):'','justification'=>is_scalar($_POST['justification'][$i]??'')?($_POST['justification'][$i]??''):''];}

// Fetch beneficiaries from email_requisition_beneficiaries
$stmt_b = $pdo->prepare("SELECT * FROM email_requisition_beneficiaries WHERE requisition_id = ? ORDER BY id ASC");
$stmt_b->execute([$req_id]);
$beneficiaries = $stmt_b->fetchAll(PDO::FETCH_ASSOC);

// Legacy fallback if no rows in child table
if (empty($beneficiaries)) {
    $beneficiaries = [
        [
            'employee_status' => $req['emp_status'] ?? 'New',
            'employee_join_date' => $req['emp_join_date'] ?? null,
            'beneficiary_emp_id' => $req['beneficiary_emp_id'] ?? '',
            'beneficiary_name' => $req['beneficiary_name'] ?? '',
            'beneficiary_designation' => $req['beneficiary_designation'] ?? '',
            'beneficiary_dept' => $req['beneficiary_dept'] ?? '',
            'beneficiary_section' => $req['beneficiary_section'] ?? ''
        ]
    ];
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <title>Edit Email Requisition</title>
  <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0-alpha3/dist/css/bootstrap.min.css" rel="stylesheet">
  <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.7.2/css/all.min.css">
  <link rel="stylesheet" href="css/dashboard.css">
  <style>
    @import url('https://fonts.googleapis.com/css2?family=Inter:wght@300;400;500;600;700&display=swap');
    .section-label { background: #f1f5f9; padding: 10px 15px; border-left: 4px solid #2563eb; font-weight: bold; margin-bottom: 15px; font-size: 15px; }
    .form-card { background: white; padding: 30px; border-radius: 12px; box-shadow: 0 5px 15px rgba(0,0,0,0.05); }
    .header-title { font-weight: bold; color: #334155; margin-bottom: 20px; border-bottom: 2px solid #e2e8f0; padding-bottom: 10px; }
    .btn-purple { background: #2563eb; color: white; border: none; padding: 10px 20px; font-weight: bold; }
    .btn-purple:hover { background: #732d91; color: white; }
    .fetch-btn { background: #e2e8f0; border: none; color: #475569; font-weight: 600; border-radius: 8px; padding: 12px; margin-left: 10px; transition: all 0.3s; }
    .fetch-btn:hover { background: #cbd5e1; }
    .input-group-text { border-top-left-radius: 0; border-bottom-left-radius: 0; border-left: none; background: #e2e8f0; font-weight:600; color:#475569; }
    .form-control.with-addon { border-top-right-radius: 0; border-bottom-right-radius: 0; border-right: none;}
    .form-label { font-weight: 600; color: #495057; font-family: 'Inter', sans-serif; font-size: 14px; margin-bottom: 8px; }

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
<div class="d-flex justify-content-between align-items-center mb-3">
    <h3 class="header-title mb-0"><i class="fas fa-edit me-2"></i> Edit Requisition: <?= htmlspecialchars($req_id) ?></h3>
    <a class="btn btn-primary" href="email_requisition_progress.php?req_id=<?=urlencode($req_id)?>">View Progress</a>
    <a href="print_email_req.php?req_id=<?= urlencode($req_id) ?>" class="btn btn-secondary"><i class="fas fa-arrow-left me-1"></i> Back to Print</a>
</div>
<?= $message ?>
<div class="form-card">
<form method="POST" action="" id="emailReqForm"><input type="hidden" name="csrf" value="<?=htmlspecialchars($_SESSION['edit_email_csrf'],ENT_QUOTES,'UTF-8')?>">

<!-- Section 1 – Requester Details -->
<div class="section-label">SECTION 1 – Requester Details</div>
<div class="row g-3 mb-4">
    <div class="col-md-4">
        <label class="form-label">Requisition Date</label>
        <input type="date" name="req_date" class="form-control" value="<?= htmlspecialchars($req['req_date'] ?? date('Y-m-d')) ?>" required>
    </div>
    <div class="col-md-4">
        <label class="form-label">ID</label>
        <div class="d-flex">
            <input type="text" name="emp_id" id="emp_id" class="form-control" value="<?= htmlspecialchars($req['emp_id'] ?? '') ?>" required>
            <button type="button" class="fetch-btn" id="fetchRequester" title="Search Requester"><i class="fas fa-search"></i></button>
        </div>
    </div>
    <div class="col-md-4">
        <label class="form-label">Requested User Name</label>
        <input type="text" name="requested_by" id="requested_by" class="form-control" value="<?= htmlspecialchars($req['requested_by'] ?? '') ?>" required>
    </div>
    <div class="col-md-4">
        <label class="form-label">Department</label>
        <input type="text" name="dept" id="dept" class="form-control" value="<?= htmlspecialchars($req['dept'] ?? '') ?>" required>
    </div>
    <div class="col-md-4">
        <label class="form-label">Section</label>
        <input type="text" name="section" id="section" class="form-control" value="<?= htmlspecialchars($req['section'] ?? '') ?>">
    </div>
    <div class="col-md-4">
        <label class="form-label">Designation</label>
        <input type="text" name="designation" id="designation" class="form-control" value="<?= htmlspecialchars($req['designation'] ?? '') ?>" required>
    </div>
    <div class="col-md-4">
        <label class="form-label">Company</label>
        <?php if ($is_super_admin): ?>
            <select name="company_code" class="form-select" required>
                <?php foreach ($factory_names as $code => $name): ?>
                    <option value="<?= htmlspecialchars($code) ?>" <?= ($req_company === $code) ? 'selected' : '' ?>><?= htmlspecialchars($code) ?> (<?= htmlspecialchars($name) ?>)</option>
                <?php endforeach; ?>
            </select>
        <?php else: ?>
            <input type="text" class="form-control" style="background-color: #f1f5f9;" value="<?= htmlspecialchars($req_company) ?>" readonly>
            <input type="hidden" name="company_code" value="<?= htmlspecialchars($req_company) ?>">
        <?php endif; ?>
    </div>
</div>

<!-- Section 2 – Beneficiary Details -->
<div class="section-label d-flex justify-content-between align-items-center mb-3">
    <span>SECTION 2 – Beneficiary Details</span>
    <button type="button" class="btn btn-sm btn-primary fw-bold" onclick="addBeneficiaryBlock()"><i class="fas fa-plus me-1"></i> Add Beneficiary</button>
</div>

<div id="beneficiaries_container">
    <?php foreach ($beneficiaries as $b_idx => $b): ?>
    <div class="beneficiary-card" data-b-index="<?= $b_idx + 1 ?>">
        <div class="beneficiary-card-header">
            <span class="beneficiary-title"><i class="fas fa-user-tag text-primary"></i> Beneficiary #<?= $b_idx + 1 ?></span>
            <div class="remove-b-wrapper" style="<?= count($beneficiaries) <= 1 ? 'display: none;' : '' ?>">
                <button type="button" class="btn btn-sm btn-outline-danger fw-bold" onclick="removeBeneficiaryBlock(this)"><i class="fas fa-trash me-1"></i> Remove Beneficiary</button>
            </div>
        </div>
        <div class="row g-3">
            <div class="col-md-3">
                <label class="form-label">Employee Status</label>
                <select name="emp_status[]" class="form-select">
                    <option value="New" <?= ($b['employee_status'] ?? 'New') == 'New' ? 'selected' : '' ?>>New</option>
                    <option value="Old" <?= ($b['employee_status'] ?? '') == 'Old' ? 'selected' : '' ?>>Old</option>
                </select>
            </div>
            <div class="col-md-3">
                <label class="form-label">Employee Joining Date</label>
                <input type="date" name="emp_join_date[]" class="form-control b-join-date" value="<?= htmlspecialchars($b['employee_join_date'] ?? '') ?>">
            </div>
            <div class="col-md-3">
                <label class="form-label">Beneficiary ID</label>
                <div class="d-flex">
                    <input type="text" name="beneficiary_emp_id[]" class="form-control b-emp-id" placeholder="Beneficiary ID" value="<?= htmlspecialchars($b['beneficiary_emp_id'] ?? '') ?>" required>
                    <button type="button" class="fetch-btn search-b-btn" title="Search Beneficiary"><i class="fas fa-search"></i></button>
                </div>
            </div>
            <div class="col-md-3">
                <label class="form-label">Beneficiary Name</label>
                <input type="text" name="beneficiary_name[]" class="form-control b-name" placeholder="Beneficiary Name" value="<?= htmlspecialchars($b['beneficiary_name'] ?? '') ?>" required>
            </div>
            <div class="col-md-4">
                <label class="form-label">Designation</label>
                <input type="text" name="beneficiary_designation[]" class="form-control b-desig" placeholder="Designation" value="<?= htmlspecialchars($b['beneficiary_designation'] ?? '') ?>">
            </div>
            <div class="col-md-4">
                <label class="form-label">Department</label>
                <input type="text" name="beneficiary_dept[]" class="form-control b-dept" placeholder="Department" value="<?= htmlspecialchars($b['beneficiary_dept'] ?? '') ?>">
            </div>
            <div class="col-md-4">
                <label class="form-label">Section</label>
                <input type="text" name="beneficiary_section[]" class="form-control b-sec" placeholder="Section" value="<?= htmlspecialchars($b['beneficiary_section'] ?? '') ?>">
            </div>
        </div>
    </div>
    <?php endforeach; ?>
</div>

<!-- Section 3 – Requisition Details -->
<div class="section-label d-flex justify-content-between align-items-center mt-4 mb-3"><span>SECTION 3 – Email Requisition Details</span><button type="button" class="btn btn-sm btn-primary" id="addEmailRequest"><i class="fas fa-plus me-1"></i> Add Email</button></div>
<div id="emailRequestItems"><?php foreach($email_items as $email_item):?><section class="email-request-item border rounded-3 p-3 mb-3"><div class="d-flex justify-content-between align-items-center mb-3"><strong class="email-request-number"></strong><button type="button" class="btn btn-sm btn-outline-danger remove-email-request">Remove</button></div><input type="hidden" name="email_item_id[]" value="<?=(int)$email_item['id']?>"><div class="row g-3"><div class="col-12"><label class="fw-bold mb-2">Suggested Email Address</label><div class="input-group"><input type="text" maxlength="150" name="suggested_email[]" class="form-control" value="<?=htmlspecialchars($email_item['suggested_email'],ENT_QUOTES,'UTF-8')?>" required placeholder="e.g. john.doe"><span class="input-group-text">@purbanigroup.com</span></div></div><div class="col-md-6"><label class="fw-bold mb-2">Access / Group Requirements</label><textarea name="group_access[]" class="form-control" rows="2"><?=htmlspecialchars($email_item['group_access']??'',ENT_QUOTES,'UTF-8')?></textarea></div><div class="col-md-6"><label class="fw-bold mb-2">Justification / Reason</label><textarea name="justification[]" class="form-control" rows="2" required><?=htmlspecialchars($email_item['justification']??'',ENT_QUOTES,'UTF-8')?></textarea></div></div></section><?php endforeach;?></div>
<script src="js/edit_email_items.js?v=20261029-1"></script>

<div class="mt-4 text-end">
<button type="submit" class="btn btn-purple shadow-sm"><i class="fas fa-save me-2"></i> Update Requisition</button>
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
</script>
<script src="js/employee_autofill.js?v=<?= filemtime(__DIR__ . '/js/employee_autofill.js') ?>"></script>
</body>
</html>
