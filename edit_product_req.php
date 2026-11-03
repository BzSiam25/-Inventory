<?php
session_start();
if (!isset($_SESSION['logged_in']) || !$_SESSION['logged_in']) {
  header("Location: login.php");
  exit;
}
require 'config.php';
require_once __DIR__ . '/requisition_receiving_helper.php';
ensure_requisition_receiving_schema($pdo);
require_once __DIR__.'/requisition_invoice_helper.php';
ensure_requisition_invoice_schema($pdo);

if (!isset($_GET['req_id'])) {
    die("Requisition ID is missing.");
}
$req_id = trim($_GET['req_id']);

$is_super_admin = is_super_admin();
$is_admin       = is_company_admin() || $is_super_admin;
$user_company   = get_user_company();
$factory_names  = get_factory_names();

// Enforce RBAC Company Access Control
$stmt_auth = $pdo->prepare("
    SELECT pr.company_name, 
           (SELECT ri.company_name FROM requisition_items ri WHERE ri.requisition_id = pr.requisition_id AND ri.company_name IS NOT NULL AND ri.company_name != '' LIMIT 1) AS item_company 
    FROM product_requisition pr 
    WHERE pr.requisition_id = ? 
    LIMIT 1
");
$stmt_auth->execute([$req_id]);
$auth_row = $stmt_auth->fetch(PDO::FETCH_ASSOC);
if (!$auth_row) {
    die("Requisition not found.");
}
$req_company = !empty($auth_row['company_name']) ? $auth_row['company_name'] : (!empty($auth_row['item_company']) ? $auth_row['item_company'] : 'HO');
if (!check_company_access($req_company)) {
    die("<div style='padding:25px; margin:20px; font-family:system-ui,sans-serif; background:#fef2f2; border:1px solid #fecaca; border-radius:10px; color:#991b1b;'>
        <h4 style='margin:0 0 8px;'><i class='fas fa-shield-alt'></i> 403 Forbidden - Access Denied</h4>
        <p style='margin:0 0 12px; font-size:14px;'>You do not have permission to view or edit requisitions belonging to <strong>" . htmlspecialchars($req_company) . "</strong>.</p>
        <a href='requisition_history.php' style='color:#2563eb; font-weight:600; text-decoration:none;'>&larr; Return to Requisition History</a>
    </div>");
}

$message = '';

if ($_SERVER['REQUEST_METHOD'] == 'POST') {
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
        $others_type = $_POST['others_type'] ?? '';
        $required_type = trim($_POST['required_type'] ?? '');

        // Legacy first beneficiary fallback & multi-beneficiary summary aggregation
        $first_b = $beneficiaries_data[0];
        $agg_b_names   = implode(', ', array_unique(array_filter(array_column($beneficiaries_data, 'name'))));
        $agg_b_emp_ids = implode(', ', array_unique(array_filter(array_column($beneficiaries_data, 'emp_id'))));
        $agg_b_desigs  = implode(', ', array_unique(array_filter(array_column($beneficiaries_data, 'designation'))));
        $agg_b_depts   = implode(', ', array_unique(array_filter(array_column($beneficiaries_data, 'dept'))));
        $agg_b_secs    = implode(', ', array_unique(array_filter(array_column($beneficiaries_data, 'section'))));

        try {
            $pdo->beginTransaction();
            $invoiceCheck=$pdo->prepare('SELECT id FROM requisition_invoices WHERE requisition_id=? LIMIT 1 FOR UPDATE');
            $invoiceCheck->execute([$req_id]);
            if($invoiceCheck->fetchColumn())throw new RuntimeException('This requisition has saved invoices. Its product records cannot be replaced. Receive remaining deliveries from Requisition History.');

            // 1. Update parent requisition record
            $stmt = $pdo->prepare("UPDATE product_requisition SET 
                req_date=?, emp_join_date=?, emp_status=?, requested_by=?, designation=?, 
                dept=?, section=?, emp_id=?, beneficiary_name=?, beneficiary_emp_id=?, 
                beneficiary_designation=?, beneficiary_dept=?, beneficiary_section=?, 
                required_type=?, others_type=? 
                WHERE requisition_id=?");
                
            $stmt->execute([
                $req_date, $first_b['join_date'], $first_b['status'], $requested_by, $designation, 
                $dept, $section, $emp_id, $agg_b_names, $agg_b_emp_ids, 
                $agg_b_desigs, $agg_b_depts, $agg_b_secs, 
                $required_type, $others_type, $req_id
            ]);

            // 2. Replace beneficiary records in child table
            $pdo->prepare("DELETE FROM requisition_beneficiaries WHERE requisition_id=?")->execute([$req_id]);

            $stmt_b = $pdo->prepare("INSERT INTO requisition_beneficiaries (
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

            // 3. Preserve existing received quantities before updating items
            $existing_items_stmt = $pdo->prepare("SELECT item_name, received_qty FROM requisition_items WHERE requisition_id = ?");
            $existing_items_stmt->execute([$req_id]);
            $existing_received_by_name = [];
            while ($ex = $existing_items_stmt->fetch(PDO::FETCH_ASSOC)) {
                $existing_received_by_name[strtolower(trim($ex['item_name']))] = (int)$ex['received_qty'];
            }

            // Replace item records with accurate quantity & due calculations
            $pdo->prepare("DELETE FROM requisition_items WHERE requisition_id=?")->execute([$req_id]);

            if (!empty($_POST['item_name']) && is_array($_POST['item_name'])) {
                $stmt_item = $pdo->prepare("INSERT INTO requisition_items (
                    requisition_id, item_name, specification, quantity, 
                    company_name, required_for, purpose_reason, product_status,
                    requested_qty, received_qty, due_qty, receiving_status
                ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)");

                $total_new_due = 0;
                $total_new_recv = 0;

                for ($i = 0; $i < count($_POST['item_name']); $i++) {
                    if (!empty($_POST['item_name'][$i])) {
                        $item_name = trim($_POST['item_name'][$i]);
                        $qty = max(1, (int)($_POST['quantity'][$i] ?? 1));
                        $recv = $existing_received_by_name[strtolower($item_name)] ?? 0;
                        $recv = min($recv, $qty);
                        $due = max(0, $qty - $recv);
                        $item_status = ($due == 0) ? 'Completed' : (($recv > 0) ? 'Partial' : 'Pending');

                        $total_new_due += $due;
                        $total_new_recv += $recv;

                        $row_comp = $is_super_admin 
                            ? (!empty($_POST['company_name'][$i]) ? trim($_POST['company_name'][$i]) : $req_company) 
                            : $req_company;

                        $stmt_item->execute([
                            $req_id,
                            $item_name,
                            $_POST['specification'][$i] ?? '',
                            $qty,
                            $row_comp,
                            $_POST['required_for'][$i] ?? '',
                            $_POST['purpose_reason'][$i] ?? '',
                            $_POST['product_status'][$i] ?? 'New',
                            $qty,
                            $recv,
                            $due,
                            $item_status
                        ]);
                    }
                }

                // Aggregate item summary fields for parent product_requisition record
                $agg_item_names = implode(', ', array_unique(array_filter(array_map('trim', $_POST['item_name'] ?? []))));
                $agg_specs      = implode('; ', array_filter(array_map('trim', $_POST['specification'] ?? [])));
                $agg_req_fors   = implode(', ', array_filter(array_map('trim', $_POST['required_for'] ?? [])));
                $agg_purposes   = implode('; ', array_filter(array_map('trim', $_POST['purpose_reason'] ?? [])));
                $agg_prod_stats = implode(', ', array_unique(array_filter(array_map('trim', $_POST['product_status'] ?? []))));
                $agg_serials    = implode(', ', array_filter(array_map('trim', $_POST['serial_no'] ?? [])));
                $total_qty      = array_sum(array_map('intval', $_POST['quantity'] ?? []));
                if ($total_qty <= 0) $total_qty = 1;

                // Update parent receiving_status, company_name, and aggregated item summary fields
                $parent_status = ($total_new_due == 0 && ($total_new_due + $total_new_recv) > 0) ? 'Completed' : (($total_new_recv > 0) ? 'Partial' : 'Pending');
                $pdo->prepare("UPDATE product_requisition SET 
                    company_name = ?, receiving_status = ?,
                    item_name = ?, specification = ?, quantity = ?, required_for = ?, 
                    purpose_reason = ?, product_status = ?, serial_no = ?
                    WHERE requisition_id = ?"
                )->execute([
                    $req_company, $parent_status,
                    $agg_item_names, $agg_specs, $total_qty, $agg_req_fors,
                    $agg_purposes, $agg_prod_stats, $agg_serials,
                    $req_id
                ]);
            }

            $pdo->commit();
            $message = "<div class='alert alert-success'><i class='fas fa-check-circle me-2'></i> Requisition Updated successfully!</div>";
        } catch (Exception $e) {
            $pdo->rollBack();
            $message = "<div class='alert alert-danger'><i class='fas fa-exclamation-circle me-2'></i> Error: " . htmlspecialchars($e->getMessage()) . "</div>";
        }
    }
}

// Fetch current header data
$stmt = $pdo->prepare("SELECT * FROM product_requisition WHERE requisition_id = ?");
$stmt->execute([$req_id]);
$req = $stmt->fetch(PDO::FETCH_ASSOC);

if (!$req) {
    die("Requisition not found!");
}

// Fetch beneficiaries from requisition_beneficiaries
$stmt_b = $pdo->prepare("SELECT * FROM requisition_beneficiaries WHERE requisition_id = ? ORDER BY id ASC");
$stmt_b->execute([$req_id]);
$beneficiaries = $stmt_b->fetchAll(PDO::FETCH_ASSOC);

// Legacy fallback if no rows in requisition_beneficiaries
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

// Fetch items
$stmt_items = $pdo->prepare("SELECT * FROM requisition_items WHERE requisition_id = ? ORDER BY id ASC");
$stmt_items->execute([$req_id]);
$items = $stmt_items->fetchAll(PDO::FETCH_ASSOC);
if (empty($items)) {
    $items = [
        ['item_name'=>'', 'specification'=>'', 'quantity'=>1, 'company_name'=>'', 'required_for'=>'', 'purpose_reason'=>'', 'product_status'=>'New']
    ];
}
$factory_names = get_factory_names();
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <title>Edit Product Requisition</title>
  <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0-alpha3/dist/css/bootstrap.min.css" rel="stylesheet">
  <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.7.2/css/all.min.css">
  <link rel="stylesheet" href="css/dashboard.css">
  <style>
    @import url('https://fonts.googleapis.com/css2?family=Inter:wght@300;400;500;600;700&display=swap');
    .section-label { background: #f1f5f9; padding: 10px 15px; border-left: 4px solid #2563eb; font-weight: bold; margin-bottom: 15px; font-size: 15px; }
    .subsection-label { background: #f8fafc; padding: 8px 15px; border-left: 3px solid #94a3b8; border-bottom: 1px solid #e2e8f0; font-weight: 700; color: #334155; margin-bottom: 15px; font-size: 14px; }
    .form-card { background: white; padding: 30px; border-radius: 12px; box-shadow: 0 5px 15px rgba(0,0,0,0.05); }
    .header-title { font-weight: bold; color: #334155; margin-bottom: 20px; border-bottom: 2px solid #e2e8f0; padding-bottom: 10px; }
    .btn-purple { background: #2563eb; color: white; border: none; padding: 10px 20px; font-weight: bold; }
    .btn-purple:hover { background: #732d91; color: white; }
    .fetch-btn { background: #e2e8f0; border: none; color: #475569; font-weight: 600; border-radius: 8px; padding: 12px; margin-left: 10px; transition: all 0.3s; }
    .fetch-btn:hover { background: #cbd5e1; }
    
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
    
    .item-row {
        background: #fafafa;
        border: 1px solid #e2e8f0;
        border-radius: 10px;
        padding: 20px;
        margin-bottom: 20px;
        position: relative;
        transition: all 0.2s ease-in-out;
    }
    .item-row:hover {
        border-color: #cbd5e1;
        box-shadow: 0 4px 12px rgba(0,0,0,0.03);
    }
    .item-card-header {
        display: flex;
        justify-content: space-between;
        align-items: center;
        margin-bottom: 15px;
        padding-bottom: 10px;
        border-bottom: 1px solid #edf2f7;
    }
    .item-tagline {
        font-weight: 700;
        color: #059669;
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
    <a href="print_product_req.php?req_id=<?= urlencode($req_id) ?>" class="btn btn-secondary"><i class="fas fa-arrow-left me-1"></i> Back to Print</a>
</div>
<?= $message ?>
<div class="form-card">
<form method="POST" action="" id="reqForm">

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

<!-- Subsection: Requisition Details -->
<div class="subsection-label d-flex justify-content-between align-items-center mt-4 mb-3">
    <span>Requisition Details</span>
    <button type="button" class="btn btn-sm btn-success fw-bold" onclick="addItemRow()"><i class="fas fa-plus me-1"></i> Add Item</button>
</div>

<div id="dynamic_items">
    <?php foreach($items as $index => $item): ?>
    <div class="item-row mb-3" data-item-index="<?= $index + 1 ?>">
        <div class="item-card-header">
            <span class="item-tagline"><i class="fas fa-boxes-stacked text-success"></i> Item for Beneficiary <?= $index + 1 ?></span>
            <div class="remove-item-wrapper" style="<?= count($items) > 1 ? '' : 'display: none;' ?>">
                <button type="button" class="btn btn-sm btn-outline-danger fw-bold" onclick="removeItemRow(this)"><i class="fas fa-trash me-1"></i> Remove Item</button>
            </div>
        </div>
        <div class="row g-3">
            <div class="col-md-4"><label class="form-label">Item Name</label><input type="text" name="item_name[]" class="form-control" value="<?= htmlspecialchars($item['item_name'] ?? '') ?>" placeholder="e.g. Laptop, Monitor" required></div>
            <div class="col-md-2"><label class="form-label">Quantity</label><input type="number" name="quantity[]" class="form-control" value="<?= htmlspecialchars($item['quantity'] ?? '1') ?>" min="1" required></div>
            <div class="col-md-3">
                <label class="form-label">Company</label>
                <?php if ($is_super_admin): ?>
                    <select name="company_name[]" class="form-select" required>
                        <option value="">-- Select Company --</option>
                        <?php 
                        $found_saved_company = false;
                        foreach ($factory_names as $code => $name): 
                            $is_sel = (trim($item['company_name'] ?? '') === $code);
                            if ($is_sel) $found_saved_company = true;
                        ?>
                            <option value="<?= htmlspecialchars($code) ?>" <?= $is_sel ? 'selected' : '' ?>>
                                <?= htmlspecialchars($code) ?> (<?= htmlspecialchars($name) ?>)
                            </option>
                        <?php endforeach; ?>
                        <?php if (!$found_saved_company && !empty($item['company_name'])): ?>
                            <option value="<?= htmlspecialchars($item['company_name']) ?>" selected>
                                <?= htmlspecialchars($item['company_name']) ?> (Legacy)
                            </option>
                        <?php endif; ?>
                    </select>
                <?php else: ?>
                    <input type="text" class="form-control" style="background-color: #f1f5f9;" value="<?= htmlspecialchars($req_company) ?>" readonly>
                    <input type="hidden" name="company_name[]" value="<?= htmlspecialchars($req_company) ?>">
                <?php endif; ?>
            </div>
            <div class="col-md-3"><label class="form-label">User / Required for</label><input type="text" name="required_for[]" class="form-control" value="<?= htmlspecialchars($item['required_for'] ?? '') ?>" placeholder="Target user"></div>
            <div class="col-md-5"><label class="form-label">Specification</label><input type="text" name="specification[]" class="form-control" value="<?= htmlspecialchars($item['specification'] ?? '') ?>" placeholder="e.g. 16GB RAM, Intel i7..."></div>
            <div class="col-md-5"><label class="form-label">Purpose / Reason</label><input type="text" name="purpose_reason[]" class="form-control" value="<?= htmlspecialchars($item['purpose_reason'] ?? '') ?>" placeholder="Reason for requisition"></div>
            <div class="col-md-2"><label class="form-label">Status</label>
                <select name="product_status[]" class="form-select">
                    <option value="New" <?= ($item['product_status'] ?? '') == 'New' ? 'selected' : '' ?>>New</option>
                    <option value="Replacement" <?= ($item['product_status'] ?? '') == 'Replacement' ? 'selected' : '' ?>>Replacement</option>
                </select>
            </div>
        </div>
    </div>
    <?php endforeach; ?>
</div>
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
    const reqCompany = <?= json_encode($req_company) ?>;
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
            : `<input type="text" class="form-control" style="background-color: #f1f5f9;" value="${reqCompany}" readonly><input type="hidden" name="company_name[]" value="${reqCompany}">`;

        let rowHtml = `
        <div class="item-row mb-3" data-item-index="${count}">
            <div class="item-card-header">
                <span class="item-tagline"><i class="fas fa-boxes-stacked text-success"></i> Item for Beneficiary ${count}</span>
                <div class="remove-item-wrapper">
                    <button type="button" class="btn btn-sm btn-outline-danger fw-bold" onclick="removeItemRow(this)"><i class="fas fa-trash me-1"></i> Remove Item</button>
                </div>
            </div>
            <div class="row g-3">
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
