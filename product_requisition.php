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

$departments_list = [];
try {
    $departments_list = $pdo->query("SELECT DISTINCT department FROM employee_info WHERE department IS NOT NULL AND TRIM(department) != '' ORDER BY department ASC")->fetchAll(PDO::FETCH_COLUMN);
} catch (Exception $e) {}

// Product name suggestions for the shared (department / whole office) product list
$department_sections = [];
try {
    $section_query = $pdo->prepare("SELECT DISTINCT company, department, section FROM employee_info WHERE department IS NOT NULL AND TRIM(department) != '' AND section IS NOT NULL AND TRIM(section) != ''" . ($is_super_admin ? '' : ' AND company = ?') . ' ORDER BY company, department, section');
    $section_query->execute($is_super_admin ? [] : [$user_branch]);
    foreach ($section_query->fetchAll(PDO::FETCH_ASSOC) as $section_row) {
        $section_company = trim($section_row['company']);
        foreach ($factory_names as $company_code => $company_label) {
            if (strcasecmp($section_company, $company_code) === 0 || strcasecmp($section_company, $company_label) === 0) {
                $section_company = $company_code;
                break;
            }
        }
        $department_sections[$section_company][trim($section_row['department'])][] = trim($section_row['section']);
    }
} catch (Exception $e) { error_log('Department section lookup failed: ' . $e->getMessage()); }

// Product name suggestions for the shared (department / whole office) product list
$product_suggestions = [];
try {
    $product_suggestions = $pdo->query("
        SELECT name FROM (
            SELECT product_name AS name FROM products WHERE product_name IS NOT NULL AND TRIM(product_name) != ''
            UNION
            SELECT name FROM categories WHERE status = 'active'
        ) t ORDER BY name ASC
    ")->fetchAll(PDO::FETCH_COLUMN);
} catch (Exception $e) {}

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
        requisition_mode VARCHAR(50) DEFAULT 'individual',
        location_room VARCHAR(150) NULL,
        created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
    )");

    // Safely verify & add requisition_mode and location_room columns if missing
    try {
        $check_mode = $pdo->query("SHOW COLUMNS FROM product_requisition LIKE 'requisition_mode'");
        if ($check_mode->rowCount() == 0) {
            $pdo->exec("ALTER TABLE product_requisition ADD COLUMN requisition_mode VARCHAR(50) DEFAULT 'individual'");
        }
        $check_loc = $pdo->query("SHOW COLUMNS FROM product_requisition LIKE 'location_room'");
        if ($check_loc->rowCount() == 0) {
            $pdo->exec("ALTER TABLE product_requisition ADD COLUMN location_room VARCHAR(150) NULL");
        }
        // Shared allocation scope: 'department' (one department) or 'office' (whole office / company)
        $check_scope = $pdo->query("SHOW COLUMNS FROM product_requisition LIKE 'allocation_scope'");
        if ($check_scope->rowCount() == 0) {
            $pdo->exec("ALTER TABLE product_requisition ADD COLUMN allocation_scope VARCHAR(20) NULL DEFAULT NULL AFTER location_room");
        }
        // Shared-asset custodian kept apart from beneficiary columns (hybrid requisitions fill those with employees)
        $check_cust = $pdo->query("SHOW COLUMNS FROM product_requisition LIKE 'custodian_emp_id'");
        if ($check_cust->rowCount() == 0) {
            $pdo->exec("ALTER TABLE product_requisition
                ADD COLUMN custodian_emp_id VARCHAR(50) NULL DEFAULT NULL AFTER allocation_scope,
                ADD COLUMN custodian_name VARCHAR(150) NULL DEFAULT NULL AFTER custodian_emp_id,
                ADD COLUMN custodian_designation VARCHAR(100) NULL DEFAULT NULL AFTER custodian_name");
        }
    } catch (Exception $ex) {}
    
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
    $requisition_mode = trim($_POST['requisition_mode'] ?? 'individual');
    if (!in_array($requisition_mode, ['individual', 'department'])) {
        $requisition_mode = 'individual';
    }

    $dept_company = trim($_POST['dept_company'] ?? '');
    $target_company = $is_super_admin 
        ? ($requisition_mode === 'department' && !empty($dept_company)
            ? $dept_company 
            : (!empty($_POST['company_name'][0]) ? trim($_POST['company_name'][0]) : 'HO'))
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

    // Section 2: Beneficiary Details Validation (Hybrid / Dual Allocation Supported)
    $beneficiaries_data = [];
    $seen_emp_ids = [];
    $validation_error = '';
    $location_room = null;

    // 1. Collect and validate Beneficiary Employees (Part A)
    $b_emp_ids = $_POST['beneficiary_emp_id'] ?? [];
    $b_names = $_POST['beneficiary_name'] ?? [];
    $b_designations = $_POST['beneficiary_designation'] ?? [];
    $b_depts = $_POST['beneficiary_dept'] ?? [];
    $b_sections = $_POST['beneficiary_section'] ?? [];
    $b_statuses = $_POST['emp_status'] ?? [];
    $b_join_dates = $_POST['emp_join_date'] ?? [];

    if (is_array($b_emp_ids)) {
        for ($i = 0; $i < count($b_emp_ids); $i++) {
            $cur_id = trim($b_emp_ids[$i] ?? '');
            $cur_name = trim($b_names[$i] ?? '');
            $cur_desig = trim($b_designations[$i] ?? '');
            $cur_dept = trim($b_depts[$i] ?? '');
            $cur_sec = trim($b_sections[$i] ?? '');
            $cur_status = trim($b_statuses[$i] ?? 'New');
            $cur_join = !empty($b_join_dates[$i]) ? $b_join_dates[$i] : null;

            // Only validate card if user began filling it
            if (!empty($cur_id) || !empty($cur_name)) {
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
    }

    // 2. Collect and validate Department / Shared Allocation (Part B)
    $enable_dept = !empty($_POST['enable_dept_allocation']) 
        || (isset($_POST['requisition_mode']) && $_POST['requisition_mode'] === 'department')
        || !empty($_POST['dept_name']);
    $dept_scope = (($_POST['dept_scope'] ?? '') === 'office') ? 'office' : 'department';
    $dept_name = trim($_POST['dept_name'] ?? '');
    if ($dept_name === '__other__' && !empty($_POST['dept_name_custom'])) {
        $dept_name = trim($_POST['dept_name_custom']);
    }
    $dept_company = trim($_POST['dept_company'] ?? '');
    if ($dept_scope === 'office' && !empty($_POST['enable_dept_allocation'])) {
        // Whole office / company: no single department, target is the entire office
        $office_company = !empty($dept_company) ? $dept_company : $target_company;
        $dept_name = $office_company === 'HO' ? 'Head Office All' : 'Whole Office (' . $office_company . ')';
    }
    $shared_kind = $dept_scope === 'office' ? 'Whole Office' : 'Department';
    $dept_section = trim($_POST['dept_section'] ?? '');
    $dept_location = trim($_POST['dept_location'] ?? '');
    $custodian_emp_id = trim($_POST['custodian_emp_id'] ?? '');
    $custodian_name = trim($_POST['custodian_name'] ?? '');
    $custodian_designation = trim($_POST['custodian_designation'] ?? '');

    $has_employees = count($beneficiaries_data) > 0;
    $has_dept = $enable_dept && (!empty($dept_name) && $dept_name !== '__other__');

    // If department toggle is explicitly checked or company is chosen, department name must be specified
    if (!empty($_POST['enable_dept_allocation']) && (empty($dept_name) || $dept_name === '__other__')) {
        $validation_error = "Target Department cannot be empty when Department / Shared allocation is enabled.";
    }

    $extra_shared_targets = [];
    if ($enable_dept) {
        foreach (($_POST['extra_scope'] ?? []) as $extra_index => $extra_scope) {
            $extra_company = trim($_POST['extra_company'][$extra_index] ?? '');
            $extra_department = trim($_POST['extra_department'][$extra_index] ?? '');
            if (!isset($factory_names[$extra_company]) || (!$is_super_admin && $extra_company !== $user_branch)) {
                $validation_error = 'Please select an authorized company for every shared allocation.';
                break;
            }
            if ($extra_scope !== 'office' && $extra_department === '') {
                $validation_error = 'Please select a department for every shared allocation.';
                break;
            }
            $extra_shared_targets[] = $extra_scope === 'office' ? ($extra_company === 'HO' ? 'Head Office All' : 'Whole Office (' . $extra_company . ')') : $extra_department . ' [' . $extra_company . ']';
        }
    }

    // 3. Ensure at least one target exists
    if (empty($validation_error)) {
        if (!$has_employees && !$has_dept) {
            $validation_error = "At least one allocation target is required (either an individual employee beneficiary in Part A or department shared allocation in Part B).";
        }
    }

    if (!empty($validation_error)) {
        $message = "<div class='alert alert-danger'><i class='fas fa-exclamation-triangle me-2'></i>" . htmlspecialchars($validation_error) . "</div>";
    } else {
        // Determine Requisition Mode
        if ($has_employees && $has_dept) {
            $requisition_mode = 'hybrid';
        } elseif ($has_dept) {
            $requisition_mode = 'department';
        } else {
            $requisition_mode = 'individual';
        }

        $location_room = $has_dept ? $dept_location : null;

        // Section 3: Requisition Details
        $others_type = $_POST['others_type'] ?? '';
        $required_type = trim($_POST['required_type'] ?? '');

        try {
            $pdo->beginTransaction();

            // Prepare summary fields for parent product_requisition record
            if ($requisition_mode === 'department') {
                $agg_b_names   = $dept_name . (!empty($custodian_name) ? " (Shared / Custodian: {$custodian_name})" : " (Shared Asset)");
                $agg_b_emp_ids = !empty($custodian_emp_id) ? $custodian_emp_id : 'DEPT';
                $agg_b_desigs  = !empty($custodian_designation) ? $custodian_designation : "{$shared_kind} Shared";
                $agg_b_depts   = $dept_name;
                $agg_b_secs    = $dept_section;
                $header_status = 'Existing';
                $header_join   = null;
            } elseif ($requisition_mode === 'hybrid') {
                $emp_names     = array_unique(array_filter(array_column($beneficiaries_data, 'name')));
                $agg_b_names   = implode(', ', $emp_names) . " & {$dept_name} (Shared)";
                $agg_b_emp_ids = implode(', ', array_unique(array_filter(array_column($beneficiaries_data, 'emp_id'))));
                $agg_b_desigs  = implode(', ', array_unique(array_filter(array_column($beneficiaries_data, 'designation'))));
                $agg_b_depts   = implode(', ', array_unique(array_filter(array_merge(array_column($beneficiaries_data, 'dept'), [$dept_name]))));
                $agg_b_secs    = implode(', ', array_unique(array_filter(array_merge(array_column($beneficiaries_data, 'section'), array_filter([$dept_section])))));
                $header_status = $beneficiaries_data[0]['status'] ?? 'Existing';
                $header_join   = $beneficiaries_data[0]['join_date'] ?? null;
            } else {
                $agg_b_names   = implode(', ', array_unique(array_filter(array_column($beneficiaries_data, 'name'))));
                $agg_b_emp_ids = implode(', ', array_unique(array_filter(array_column($beneficiaries_data, 'emp_id'))));
                $agg_b_desigs  = implode(', ', array_unique(array_filter(array_column($beneficiaries_data, 'designation'))));
                $agg_b_depts   = implode(', ', array_unique(array_filter(array_column($beneficiaries_data, 'dept'))));
                $agg_b_secs    = implode(', ', array_unique(array_filter(array_column($beneficiaries_data, 'section'))));
                $header_status = $beneficiaries_data[0]['status'] ?? 'Existing';
                $header_join   = $beneficiaries_data[0]['join_date'] ?? null;
            }

            if ($extra_shared_targets) {
                $agg_b_depts = implode(', ', array_unique(array_merge([$agg_b_depts], $extra_shared_targets)));
            }

            // Aggregate items
            $item_req_fors_raw = $_POST['required_for'] ?? $_POST['item_user'] ?? [];
            $agg_item_names = implode(', ', array_unique(array_filter(array_map('trim', $_POST['item_name'] ?? []))));
            $agg_specs      = implode('; ', array_filter(array_map('trim', $_POST['specification'] ?? [])));
            $agg_req_fors   = implode(', ', array_filter(array_map('trim', $item_req_fors_raw)));
            $agg_purposes   = implode('; ', array_filter(array_map('trim', $_POST['purpose_reason'] ?? [])));
            $agg_prod_stats = implode(', ', array_unique(array_filter(array_map('trim', $_POST['product_status'] ?? []))));
            $agg_serials    = implode(', ', array_filter(array_map('trim', $_POST['serial_no'] ?? [])));
            $total_qty      = array_sum(array_map('intval', $_POST['quantity'] ?? []));
            if ($total_qty <= 0) $total_qty = 1;

            // 1. Insert parent requisition header
            $stmt = $pdo->prepare("INSERT INTO product_requisition (
                requisition_id, company_name, req_date, emp_join_date, emp_status, requested_by, 
                designation, dept, section, emp_id, beneficiary_name, 
                beneficiary_emp_id, beneficiary_designation, beneficiary_dept, beneficiary_section, 
                required_type, others_type, receiving_status,
                item_name, specification, quantity, required_for, purpose_reason, product_status, serial_no,
                requisition_mode, location_room, allocation_scope,
                custodian_emp_id, custodian_name, custodian_designation
            ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 'Pending', ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)");

            $stmt->execute([
                $requisition_id, $target_company, $req_date, $header_join, $header_status, $requested_by, 
                $designation, $dept, $section, $emp_id, $agg_b_names, 
                $agg_b_emp_ids, $agg_b_desigs, $agg_b_depts, $agg_b_secs, 
                $required_type, $others_type,
                $agg_item_names, $agg_specs, $total_qty, $agg_req_fors, $agg_purposes, $agg_prod_stats, $agg_serials,
                $requisition_mode, $location_room, $has_dept ? $dept_scope : null,
                ($has_dept && $custodian_emp_id !== '') ? $custodian_emp_id : null,
                ($has_dept && $custodian_name !== '') ? $custodian_name : null,
                ($has_dept && $custodian_designation !== '') ? $custodian_designation : null
            ]);

            // 2. Insert into requisition_beneficiaries
            $stmt_b = $pdo->prepare("INSERT INTO requisition_beneficiaries (
                requisition_id, employee_status, employee_join_date, beneficiary_emp_id, 
                beneficiary_name, beneficiary_designation, beneficiary_dept, beneficiary_section
            ) VALUES (?, ?, ?, ?, ?, ?, ?, ?)");

            if ($has_employees) {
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
            } else {
                // Pure Department Mode: Insert single record for downstream ledger compatibility
                $stmt_b->execute([
                    $requisition_id,
                    'Existing',
                    null,
                    !empty($custodian_emp_id) ? $custodian_emp_id : 'DEPT',
                    $dept_name . (!empty($custodian_name) ? " (Shared / Custodian: {$custodian_name})" : " (Shared Asset)"),
                    !empty($custodian_designation) ? $custodian_designation : "{$shared_kind} Shared",
                    $dept_name,
                    $dept_section
                ]);
            }

            // 3. Array-based insert logic for dynamic items with quantity & serial number tracking
            if (!empty($_POST['item_name']) && is_array($_POST['item_name'])) {
                $stmt_item = $pdo->prepare("INSERT INTO requisition_items (
                    requisition_id, item_name, specification, quantity, 
                    company_name, required_for, purpose_reason, product_status, serial_no,
                    requested_qty, received_qty, due_qty, receiving_status
                ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 0, ?, 'Pending')");

                for ($i = 0; $i < count($_POST['item_name']); $i++) {
                    if (!empty($_POST['item_name'][$i])) {
                        $item_qty = max(1, (int)($_POST['quantity'][$i] ?? 1));
                        $row_company = $is_super_admin 
                            ? (!empty($_POST['company_name'][$i]) ? trim($_POST['company_name'][$i]) : (!empty($dept_company) ? $dept_company : $target_company)) 
                            : $target_company;
                        $item_sn = !empty($_POST['serial_no'][$i]) ? trim($_POST['serial_no'][$i]) : '';
                        $item_req_for = trim($item_req_fors_raw[$i] ?? '');

                        $stmt_item->execute([
                            $requisition_id,
                            $_POST['item_name'][$i],
                            $_POST['specification'][$i] ?? '',
                            $item_qty,
                            $row_company,
                            $item_req_for,
                            $_POST['purpose_reason'][$i] ?? '',
                            $_POST['product_status'][$i] ?? 'New',
                            $item_sn,
                            $item_qty, // requested_qty
                            $item_qty  // due_qty (initially = requested_qty)
                        ]);
                    }
                }
            }

            $pdo->commit();

            require_once 'notification_helper.php';
            if ($requisition_mode === 'hybrid') {
                $b_count = count($beneficiaries_data);
                $notification_msg = "Hybrid Req #{$requisition_id} issued for {$b_count} employee(s) & {$dept_name} (Shared)";
                $person_target = "{$beneficiaries_data[0]['name']} & {$dept_name}";
            } elseif ($requisition_mode === 'department') {
                $notification_msg = $dept_scope === 'office'
                    ? "Req #{$requisition_id} issued for {$dept_name} (Shared Asset)"
                    : "Req #{$requisition_id} issued for Department: {$dept_name} (Shared Asset)";
                $person_target = "{$dept_name} ({$shared_kind} Shared)";
            } else {
                $b_count = count($beneficiaries_data);
                $person_target = $beneficiaries_data[0]['name'] ?? 'Staff';
                $notification_msg = ($b_count > 1) 
                    ? "Req #{$requisition_id} issued for {$b_count} beneficiaries ({$person_target}, etc.)" 
                    : "Req #{$requisition_id} issued for {$person_target}";
            }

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
        height: 100vh;
        overflow: hidden;
        font-family: 'Plus Jakarta Sans', 'Inter', system-ui, sans-serif;
        background-color: #F8FAFC;
        font-size: 0.85rem;
        margin: 0;
        padding: 0;
    }
    
    .main-content-req {
        padding: 1rem 1.25rem !important;
        background-color: #F8FAFC;
        height: 100vh;
        overflow-y: auto !important;
        overflow-x: hidden !important;
    }

    @media (max-width: 768px) {
        html, body {
            height: auto !important;
            overflow: auto !important;
            overflow-x: hidden !important;
        }
        .main-content-req {
            height: auto !important;
            padding: 0.75rem !important;
        }
        .form-control, .form-select, .btn {
            min-height: 42px;
        }
        .item-row {
            padding: 10px !important;
        }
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
    
    /* Module Card Architecture & Visual Separation */
    .module-card {
        background: #FFFFFF;
        border: 1px solid #E2E8F0;
        border-radius: 12px;
        padding: 1.25rem;
        box-shadow: 0 2px 8px rgba(15, 23, 42, 0.04);
        transition: all 0.2s ease-in-out;
        position: relative;
    }
    
    .module-card:hover {
        box-shadow: 0 4px 16px rgba(15, 23, 42, 0.06);
    }
    
    .module-card.module-blue {
        border-top: 4px solid #2563EB !important;
    }
    
    .module-card.module-purple {
        border-top: 4px solid #8B5CF6 !important;
    }
    
    .module-card.module-emerald {
        border-top: 4px solid #10B981 !important;
    }
    
    .module-header {
        display: flex;
        align-items: center;
        justify-content: space-between;
        margin-bottom: 1.1rem;
        padding-bottom: 0.75rem;
        border-bottom: 1px dashed #E2E8F0;
        flex-wrap: wrap;
        gap: 10px;
    }
    
    .module-header-title-group {
        display: flex;
        align-items: center;
        gap: 12px;
    }
    
    .module-icon {
        width: 38px;
        height: 38px;
        border-radius: 10px;
        display: flex;
        align-items: center;
        justify-content: center;
        font-size: 1.05rem;
        font-weight: 700;
        flex-shrink: 0;
    }
    
    .bg-blue-light { background-color: #EFF6FF; color: #2563EB; }
    .bg-purple-light { background-color: #F5F3FF; color: #7C3AED; }
    .bg-emerald-light { background-color: #ECFDF5; color: #059669; }

    .module-title {
        font-size: 0.95rem;
        font-weight: 700;
        margin: 0;
        letter-spacing: -0.01em;
    }

    .text-blue-dark { color: #1E40AF; }
    .text-purple-dark { color: #5B21B6; }
    .text-emerald-dark { color: #065F46; }

    .module-subtitle {
        font-size: 0.76rem;
        color: #64748B;
        margin: 2px 0 0 0;
    }

    .step-badge {
        font-size: 0.7rem;
        font-weight: 700;
        padding: 0.25rem 0.65rem;
        border-radius: 20px;
        text-transform: uppercase;
        letter-spacing: 0.5px;
    }

    .bg-blue-subtle-pill { background: #DBEAFE; color: #1E40AF; }
    .bg-purple-subtle-pill { background: #EDE9FE; color: #5B21B6; }
    .bg-emerald-subtle-pill { background: #D1FAE5; color: #065F46; }

    .btn-purple {
        background-color: #7C3AED !important;
        color: #FFFFFF !important;
        font-weight: 600 !important;
        border: none !important;
        box-shadow: 0 2px 6px rgba(124, 58, 237, 0.25) !important;
        transition: all 0.2s !important;
    }
    .btn-purple:hover {
        background-color: #6D28D9 !important;
        color: #FFFFFF !important;
        transform: translateY(-1px);
        box-shadow: 0 4px 10px rgba(124, 58, 237, 0.35) !important;
    }

    .btn-emerald {
        background-color: #059669 !important;
        color: #FFFFFF !important;
        font-weight: 600 !important;
        border: none !important;
        box-shadow: 0 2px 6px rgba(5, 150, 105, 0.25) !important;
        transition: all 0.2s !important;
    }
    .btn-emerald:hover {
        background-color: #047857 !important;
        color: #FFFFFF !important;
        transform: translateY(-1px);
        box-shadow: 0 4px 10px rgba(5, 150, 105, 0.35) !important;
    }

    /* Subcard Styles */
    .beneficiary-card {
        background: #FAFBFD;
        border: 1px solid #E2E8F0;
        border-left: 4px solid #8B5CF6 !important;
        border-radius: 8px;
        padding: 1rem;
        margin-bottom: 0.85rem;
        transition: all 0.2s ease-in-out;
    }
    
    .beneficiary-card:hover {
        border-color: #CBD5E1;
        box-shadow: 0 3px 10px rgba(124, 58, 237, 0.06);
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
    
    .item-row {
        background: #FAFBFD;
        border: 1px solid #E2E8F0;
        border-left: 4px solid #10B981 !important;
        border-radius: 8px;
        padding: 1rem;
        margin-bottom: 0.85rem;
        transition: all 0.2s ease-in-out;
    }
    
    .item-row:hover {
        border-color: #CBD5E1;
        box-shadow: 0 3px 10px rgba(16, 185, 129, 0.06);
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
        background: linear-gradient(135deg, #2563EB, #1D4ED8);
        border: none;
        padding: 8px 24px;
        border-radius: 6px;
        color: #ffffff;
        font-weight: 600;
        font-size: 0.85rem;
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

    .form-action-bar {
        background: #FFFFFF;
        border: 1px solid #E2E8F0;
        border-radius: 12px;
        padding: 0.9rem 1.25rem;
        display: flex;
        align-items: center;
        justify-content: space-between;
        box-shadow: 0 2px 8px rgba(0,0,0,0.03);
        flex-wrap: wrap;
    }

    /* Hybrid Dual Allocation Panels */
    .allocation-panel {
        background: #FFFFFF;
        border: 1px solid #E2E8F0;
        border-radius: 10px;
        padding: 0.95rem 1.15rem;
        transition: all 0.2s ease-in-out;
    }
    .allocation-panel-purple {
        border-left: 4px solid #8B5CF6 !important;
        background: #FAF9FE;
        border-color: #EDE9FE;
    }
    .allocation-panel-blue {
        border-left: 4px solid #3B82F6 !important;
        background: #F8FAFD;
        border-color: #DBEAFE;
    }
    .allocation-panel-header {
        padding-bottom: 0.65rem;
        border-bottom: 1px dashed #E2E8F0;
    }
    .panel-icon {
        width: 30px;
        height: 30px;
        border-radius: 8px;
        display: inline-flex;
        align-items: center;
        justify-content: center;
        font-size: 0.85rem;
        font-weight: 700;
        flex-shrink: 0;
    }
    .panel-title {
        font-size: 0.86rem;
        font-weight: 700;
        color: #1E293B;
        margin: 0;
    }
    .panel-subtitle {
        font-size: 0.73rem;
        color: #64748B;
        margin: 1px 0 0 0;
    }
    .allocation-panel-body {
        padding-top: 0.75rem;
    }
    .form-check-input:checked {
        background-color: #2563EB !important;
        border-color: #2563EB !important;
    }
    .scope-option {
        display: flex;
        align-items: center;
        gap: 10px;
        min-width: 230px;
        padding: 8px 12px;
        border: 1.5px solid #cbd5e1;
        border-radius: 8px;
        background: #ffffff;
        cursor: pointer;
        transition: all 0.15s ease;
    }
    .scope-option i {
        font-size: 1rem;
        color: #64748b;
        width: 20px;
        text-align: center;
    }
    .scope-option span { display: flex; flex-direction: column; line-height: 1.25; }
    .scope-option strong { font-size: 0.8rem; color: #0f172a; }
    .scope-option small { font-size: 0.7rem; color: #64748b; }
    .scope-option:hover { border-color: #93c5fd; }
    .btn-check:checked + .scope-option {
        border-color: #2563eb;
        background: #eff6ff;
        box-shadow: 0 0 0 3px rgba(37, 99, 235, 0.12);
    }
    .btn-check:checked + .scope-option i { color: #2563eb; }
    .btn-check:focus-visible + .scope-option { outline: 2px solid #2563eb; outline-offset: 2px; }

    .shared-products {
        border-top: 1px dashed #cbd5e1;
        padding-top: 10px;
    }
    .shared-product-row {
        display: grid;
        grid-template-columns: 28px 1fr 130px 36px;
        gap: 8px;
        align-items: center;
        margin-bottom: 6px;
    }
    .shared-product-row .sp-num {
        width: 26px;
        height: 26px;
        border-radius: 50%;
        background: #dbeafe;
        color: #1d4ed8;
        font-size: 0.72rem;
        font-weight: 700;
        display: flex;
        align-items: center;
        justify-content: center;
    }
    .shared-product-row .input-group-text { font-size: 0.72rem; background: #f8fafc; }
    .shared-products-total { font-size: 0.74rem; font-weight: 600; color: #1d4ed8; }
    @media (max-width: 576px) {
        .shared-product-row { grid-template-columns: 26px 1fr 36px; }
        .shared-product-row .sp-qty-wrap { grid-column: 2 / 3; }
    }
    .item-row[data-sp-link] { border-left: 3px solid #3b82f6 !important; }
    .sp-badge {
        font-size: 0.66rem;
        font-weight: 700;
        background: #dbeafe;
        color: #1d4ed8;
        border-radius: 999px;
        padding: 2px 8px;
        margin-left: 6px;
    }

    .department-card {
        background: #FAFBFD;
        border: 1px solid #E2E8F0;
        border-radius: 8px;
        padding: 0.5rem 0;
        transition: all 0.2s ease-in-out;
    }
    optgroup {
        font-weight: 700 !important;
        color: #334155 !important;
        background-color: #F8FAFC !important;
    }
    optgroup option {
        font-weight: normal !important;
        color: #0F172A !important;
        background-color: #FFFFFF !important;
        padding: 4px 8px !important;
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

<div>
<form method="POST" action="" id="reqForm">

<!-- Module 1: Requester Details (Section 1) -->
<div class="module-card module-blue mb-3.5">
    <div class="module-header">
        <div class="module-header-title-group">
            <div class="module-icon bg-blue-light">
                <i class="fas fa-user-circle"></i>
            </div>
            <div>
                <h3 class="module-title text-blue-dark">SECTION 1 – Requester Details</h3>
                <p class="module-subtitle">Information of the employee creating and authorizing this requisition request</p>
            </div>
        </div>
    </div>
    
    <div class="row g-2.5">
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
</div>

<!-- Module 2: Beneficiary Details (Section 2 - Hybrid Dual Allocation) -->
<div class="module-card module-purple mb-3.5" id="module-beneficiary-card">
    <div class="module-header d-flex flex-wrap align-items-center justify-content-between gap-2">
        <div class="module-header-title-group">
            <div class="module-icon bg-purple-light" id="module-target-icon">
                <i class="fas fa-layer-group"></i>
            </div>
            <div>
                <h3 class="module-title text-purple-dark" id="module-target-title">SECTION 2 – Allocation Targets (Employees & Department)</h3>
                <p class="module-subtitle" id="module-target-subtitle">Assign items to individual employee beneficiaries, department shared allocation, or both (Hybrid Requisition)</p>
            </div>
        </div>

        <div class="d-flex align-items-center gap-2">
            <span class="badge bg-purple-subtle-pill px-2.5 py-1 rounded-pill shadow-xs" id="badge-dual-mode" style="font-size: 0.74rem;">
                <i class="fas fa-user me-1"></i> Individual Employee Mode
            </span>
            <input type="hidden" name="requisition_mode" id="requisition_mode" value="individual">
        </div>
    </div>

    <!-- PART A: Beneficiary Employees -->
    <div class="allocation-panel allocation-panel-purple mb-3">
        <div class="allocation-panel-header d-flex flex-wrap align-items-center justify-content-between gap-2">
            <div class="d-flex align-items-center gap-2">
                <span class="panel-icon bg-purple-light text-purple-dark">
                    <i class="fas fa-user-friends"></i>
                </span>
                <div>
                    <h4 class="panel-title">PART A – Beneficiary Employees</h4>
                    <p class="panel-subtitle">Assign requisition items directly to individual staff members</p>
                </div>
            </div>
            <div>
                <button type="button" class="btn btn-sm btn-purple rounded-2 px-3 py-1" style="font-size: 0.76rem;" onclick="addBeneficiaryBlock()">
                    <i class="fas fa-user-plus me-1"></i> Add Beneficiary
                </button>
            </div>
        </div>

        <div class="allocation-panel-body">
            <div id="beneficiaries_container">
                <div class="beneficiary-card" data-b-index="1">
                    <div class="beneficiary-card-header">
                        <span class="beneficiary-title"><i class="fas fa-user-tag text-primary"></i> Beneficiary #1</span>
                        <div class="d-flex align-items-center gap-1">
                            <button type="button" class="btn btn-sm btn-outline-secondary py-0.5 px-2 rounded-2 clear-b-btn" style="font-size: 0.72rem;" onclick="clearBeneficiaryCard(this)" title="Clear employee fields if requisition is for department shared only"><i class="fas fa-eraser me-1"></i> Clear</button>
                            <div class="remove-b-wrapper" style="display: none;">
                                <button type="button" class="btn btn-sm btn-outline-danger py-0.5 px-2 rounded-2" style="font-size: 0.72rem;" onclick="removeBeneficiaryBlock(this)"><i class="fas fa-trash me-1"></i> Remove</button>
                            </div>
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
                                <input type="text" name="beneficiary_emp_id[]" class="form-control b-emp-id input-with-fetch" placeholder="Beneficiary ID">
                                <button type="button" class="fetch-btn search-b-btn" title="Search Beneficiary"><i class="fas fa-search"></i></button>
                            </div>
                        </div>
                        <div class="col-md-3">
                            <label class="form-label">Beneficiary Name</label>
                            <input type="text" name="beneficiary_name[]" class="form-control b-name" placeholder="Beneficiary Name">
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
        </div>
    </div>

    <!-- PART B: Department / Shared Usage -->
    <div class="allocation-panel allocation-panel-blue">
        <div class="allocation-panel-header d-flex flex-wrap align-items-center justify-content-between gap-2">
            <div class="d-flex align-items-center gap-2">
                <span class="panel-icon bg-blue-light text-blue-dark">
                    <i class="fas fa-building"></i>
                </span>
                <div>
                    <h4 class="panel-title">PART B – Department / Whole Office Shared Usage</h4>
                    <p class="panel-subtitle">Buy items in bulk for a whole department or the entire office (shared pool, office room, or common facility)</p>
                </div>
            </div>
            <div class="form-check form-switch m-0 d-flex align-items-center gap-2">
                <input class="form-check-input" type="checkbox" role="switch" id="enable_dept_allocation" name="enable_dept_allocation" value="1" style="cursor: pointer; width: 2.2em; height: 1.15em;">
                <label class="form-check-label fw-bold text-primary" for="enable_dept_allocation" style="font-size: 0.78rem; cursor: pointer;">
                    Include Department / Office Shared
                </label>
            </div>
        </div>

        <div class="allocation-panel-body" id="department_mode_wrapper" style="display: none;">
            <div class="department-card mt-1 mb-0 border-0 p-0" style="background: transparent;">
                <div class="scope-picker mb-2">
                    <label class="form-label d-block mb-1">Allocate To <span class="text-danger">*</span></label>
                    <div class="d-flex flex-wrap gap-2">
                        <input type="radio" class="btn-check" name="dept_scope" id="dept_scope_department" value="department" autocomplete="off" checked>
                        <label class="scope-option" for="dept_scope_department">
                            <i class="fas fa-sitemap"></i>
                            <span><strong>Specific Department</strong><small>Whole department shares the items</small></span>
                        </label>
                        <input type="radio" class="btn-check" name="dept_scope" id="dept_scope_office" value="office" autocomplete="off">
                        <label class="scope-option" for="dept_scope_office">
                            <i class="fas fa-building"></i>
                            <span><strong>Whole Office / Company</strong><small>Entire office shares the items</small></span>
                        </label>
                    </div>
                </div>
                <div class="row g-2.5">
                    <div class="col-md-3">
                        <label class="form-label">Target Company / Branch <span class="text-danger">*</span></label>
                        <?php if ($is_super_admin): ?>
                            <select name="dept_company" id="dept_company" class="form-select">
                                <option value="">-- Select Company --</option>
                                <?php foreach ($factory_names as $code => $name): ?>
                                    <option value="<?= htmlspecialchars($code) ?>"><?= htmlspecialchars($code) ?> (<?= htmlspecialchars($name) ?>)</option>
                                <?php endforeach; ?>
                            </select>
                        <?php else: ?>
                            <input type="text" class="form-control" style="background-color: #f1f5f9;" value="<?= htmlspecialchars($user_branch) ?>" readonly>
                            <input type="hidden" name="dept_company" id="dept_company" value="<?= htmlspecialchars($user_branch) ?>">
                        <?php endif; ?>
                    </div>
                    <div class="col-md-4 dept-scope-only">
                        <label class="form-label">Target Department <span class="text-danger">*</span></label>
                        <select name="dept_name" id="dept_name" class="form-select">
                            <option value="">-- Select Department --</option>
                            <?php foreach ($departments_list as $d_name): ?>
                                <option value="<?= htmlspecialchars($d_name) ?>"><?= htmlspecialchars($d_name) ?></option>
                            <?php endforeach; ?>
                            <option value="__other__">+ Enter Custom Department</option>
                        </select>
                        <input type="text" name="dept_name_custom" id="dept_name_custom" class="form-control mt-1" placeholder="Type custom department name..." style="display: none;">
                    </div>
                    <div class="col-md-5 dept-scope-only">
                        <label class="form-label">Section / Sub-department</label>
                        <select name="dept_section" id="dept_section" class="form-select"><option value="">-- Select Department First --</option></select>
                    </div>
                    <div class="col-md-4">
                        <label class="form-label">Usage Location / Room</label>
                        <input type="text" name="dept_location" id="dept_location" class="form-control" placeholder="e.g. Accounts Room 302, Conference Hall, Server Room">
                    </div>
                </div>
                <div id="additional_shared_targets" class="mt-2"></div>
                <button type="button" id="add_shared_target" class="btn btn-sm btn-outline-primary mt-2">+ Add Department / Office</button>

                <!-- Products & Quantity for the shared target (each row becomes an item in Section 3) -->
                <div class="shared-products mt-2">
                    <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-1">
                        <div>
                            <label class="form-label mb-0">Products &amp; Quantity</label>
                            <div class="text-muted" style="font-size: 0.7rem;">Type the product and how many are needed. Each row is added to Section 3 automatically.</div>
                        </div>
                        <button type="button" class="btn btn-sm btn-outline-primary rounded-2 px-3 py-1" style="font-size: 0.76rem;" onclick="addSharedProductRow()">
                            <i class="fas fa-plus me-1"></i> Add Product
                        </button>
                    </div>
                    <div id="shared_products_list"></div>
                    <div class="shared-products-total" id="shared_products_total"></div>
                    <datalist id="shared_product_suggestions">
                        <?php foreach ($product_suggestions as $ps): ?>
                            <option value="<?= htmlspecialchars($ps) ?>">
                        <?php endforeach; ?>
                    </datalist>
                </div>
            </div>
        </div>
    </div>
</div>

<!-- Module 3: Requisition Items & Allocation (Section 2 - Part B) -->
<div class="module-card module-emerald mb-3.5">
    <div class="module-header">
        <div class="module-header-title-group">
            <div class="module-icon bg-emerald-light">
                <i class="fas fa-boxes-stacked"></i>
            </div>
            <div>
                <h3 class="module-title text-emerald-dark">SECTION 3 – Requisition Items & Allocation</h3>
                <p class="module-subtitle">Specify items, quantities, specifications, and target beneficiary assignments</p>
            </div>
        </div>
        <div class="d-flex align-items-center gap-2">
            <button type="button" class="btn btn-sm btn-emerald rounded-2 px-3 py-1" style="font-size: 0.76rem;" onclick="addItemRow()">
                <i class="fas fa-plus me-1"></i> Add Item Row
            </button>
        </div>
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
                <div class="col-md-3">
                    <label class="form-label">User / Required for</label>
                    <select name="required_for[]" class="form-select b-required-for-select" required>
                        <option value="">-- Select Beneficiary --</option>
                    </select>
                    <div class="invalid-feedback-custom text-danger small mt-1 b-select-warning" style="display:none; font-size:0.72rem;"><i class="fas fa-exclamation-circle me-1"></i>Assigned beneficiary was removed.</div>
                </div>
                <div class="col-md-4"><label class="form-label">Specification</label><input type="text" name="specification[]" class="form-control" placeholder="e.g. 16GB RAM, Intel i7..."></div>
                <div class="col-md-3"><label class="form-label">Serial No / S/N (Optional)</label><input type="text" name="serial_no[]" class="form-control" placeholder="e.g. SN-98765432"></div>
                <div class="col-md-3"><label class="form-label">Purpose / Reason</label><input type="text" name="purpose_reason[]" class="form-control" placeholder="Reason for requisition"></div>
                <div class="col-md-2"><label class="form-label">Status</label>
                    <select name="product_status[]" class="form-select"><option value="New">New</option><option value="Replacement">Replacement</option></select>
                </div>
            </div>
        </div>
    </div>
</div>

<!-- Form Footer Action Bar -->
<div class="form-action-bar mb-4">
    <div class="d-flex align-items-center gap-2">
        <span class="badge bg-purple-subtle-pill px-2.5 py-1 rounded-pill" id="badge-summary-beneficiaries">
            <i class="fas fa-user-tag me-1"></i> 1 Beneficiary
        </span>
        <span class="badge bg-emerald-subtle-pill px-2.5 py-1 rounded-pill" id="badge-summary-items">
            <i class="fas fa-box me-1"></i> 1 Item
        </span>
    </div>
    <div>
        <button type="submit" class="btn-submit-req"><i class="fas fa-print me-1"></i> Generate Standard Print Form</button>
    </div>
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

    $(document).on('input change', '.b-name, .b-emp-id, .b-desig', function() {
        refreshBeneficiaryDropdowns();
    });

    function isDepartmentAllocationActive() {
        return $('#enable_dept_allocation').is(':checked');
    }

    function isWholeOfficeScope() {
        return $('input[name="dept_scope"]:checked').val() === 'office';
    }

    function getSharedCompany() {
        return ($('#dept_company').val() || '').trim()
            || ($('#dynamic_items [name="company_name[]"]').first().val() || '').trim()
            || userBranch || '';
    }

    function getEffectiveDepartmentName() {
        if (isWholeOfficeScope()) {
            let comp = getSharedCompany();
            return comp === 'HO' ? 'Head Office All' : (comp ? `Whole Office (${comp})` : 'Whole Office');
        }
        let val = $('#dept_name').val();
        if (val === '__other__') {
            return ($('#dept_name_custom').val() || '').trim();
        }
        return (val || '').trim();
    }

    // Toggle switch for Part B (Department / Shared Usage)
    $('#enable_dept_allocation').on('change', function() {
        $('#additional_shared_targets input, #additional_shared_targets select').prop('disabled', !this.checked);
        if ($(this).is(':checked')) {
            $('#department_mode_wrapper').slideDown(180);
            if (isSuperAdmin && !$('#dept_company').val()) {
                let firstItemComp = $('#dynamic_items select[name="company_name[]"]').first().val();
                if (firstItemComp) $('#dept_company').val(firstItemComp);
            }
        } else {
            $('#department_mode_wrapper').slideUp(180);
        }
        if ($(this).is(':checked') && !$('#shared_products_list .shared-product-row').length) {
            addSharedProductRow();
        }
        syncAllSharedProducts(); // adds linked items when on, removes them when off
        refreshBeneficiaryDropdowns();
    });

    $('#dept_name').on('change', function() {
        if ($(this).val() === '__other__') {
            $('#dept_name_custom').slideDown(150).focus();
            $('#dept_name_custom').prop('required', true);
        } else {
            $('#dept_name_custom').slideUp(150).val('');
            $('#dept_name_custom').prop('required', false);
        }
        refreshBeneficiaryDropdowns();
    });

    $('#dept_name_custom, #dept_location, #dept_section').on('input change', function() {
        refreshBeneficiaryDropdowns();
    });

    // Department vs Whole Office scope
    function applyDeptScope() {
        let office = isWholeOfficeScope();
        $('.dept-scope-only').toggle(!office);
        if (office) {
            $('#dept_section').val('');
            $('#dept_name_custom').prop('required', false);
        } else if ($('#dept_name').val() === '__other__') {
            $('#dept_name_custom').prop('required', true);
        }
        refreshBeneficiaryDropdowns();
    }
    $('input[name="dept_scope"]').on('change', applyDeptScope);

    // ── Part B: Products & Quantity (each row drives one linked item row in Section 3) ──
    let sharedProductSeq = 0;

    function addSharedProductRow(name, qty) {
        let id = 'sp' + (++sharedProductSeq);
        let $row = $(`
            <div class="shared-product-row" data-sp-id="${id}">
                <span class="sp-num"></span>
                <input type="text" class="form-control sp-name" list="shared_product_suggestions" placeholder="Product name, e.g. Desktop PC, Monitor, UPS">
                <div class="input-group sp-qty-wrap">
                    <span class="input-group-text">Qty</span>
                    <input type="number" class="form-control sp-qty" min="1" value="1">
                </div>
                <button type="button" class="btn btn-sm btn-outline-danger sp-remove" title="Remove product"><i class="fas fa-trash"></i></button>
            </div>`);
        $row.find('.sp-name').val(name || '');
        $row.find('.sp-qty').val(qty || 1);
        $('#shared_products_list').append($row);
        renumberSharedProducts();
        syncSharedProduct($row);
        return $row;
    }

    function renumberSharedProducts() {
        let $rows = $('#shared_products_list .shared-product-row');
        let units = 0, products = 0;
        $rows.each(function(i) {
            $(this).find('.sp-num').text(i + 1);
            if (($(this).find('.sp-name').val() || '').trim()) {
                products++;
                units += Math.max(1, parseInt($(this).find('.sp-qty').val(), 10) || 1);
            }
        });
        $('#shared_products_total').html(products
            ? `<i class="fas fa-boxes-stacked me-1"></i>${products} product${products > 1 ? 's' : ''} · ${units} unit${units > 1 ? 's' : ''} for ${getEffectiveDepartmentName() || 'the shared target'}`
            : '');
    }

    function linkedItemRow(id) {
        return $('#dynamic_items .item-row[data-sp-link="' + id + '"]');
    }

    function unlinkItemRow($item) {
        $item.removeAttr('data-sp-link');
        $item.find('.sp-badge').remove();
        $item.find('[name="item_name[]"], [name="quantity[]"]').prop('readonly', false).css('background-color', '');
        $item.find('.b-required-for-select').data('user-touched', false).val('');
    }

    function dropLinkedItem(id) {
        let $item = linkedItemRow(id);
        if (!$item.length) return;
        if ($('#dynamic_items .item-row').length > 1) {
            $item.remove();
        } else {
            unlinkItemRow($item);
            $item.find('[name="item_name[]"]').val('');
            $item.find('[name="quantity[]"]').val(1);
        }
    }

    function syncSharedProduct($row) {
        let id = $row.attr('data-sp-id');
        let name = ($row.find('.sp-name').val() || '').trim();
        let qty = Math.max(1, parseInt($row.find('.sp-qty').val(), 10) || 1);
        let $item = linkedItemRow(id);

        if (!name || !isDepartmentAllocationActive()) {
            dropLinkedItem(id);
            refreshBeneficiaryDropdowns();
            renumberSharedProducts();
            return;
        }

        if (!$item.length) {
            // Reuse an untouched empty item row, otherwise add a new one
            $item = $('#dynamic_items .item-row').filter(function() {
                return !$(this).attr('data-sp-link') && !($(this).find('[name="item_name[]"]').val() || '').trim();
            }).first();
            if (!$item.length) {
                addItemRow();
                $item = $('#dynamic_items .item-row').last();
            }
            $item.attr('data-sp-link', id);
            $item.find('.item-tagline').after('<span class="sp-badge"><i class="fas fa-link me-1"></i>From Part B</span>');
            $item.find('[name="item_name[]"], [name="quantity[]"]').prop('readonly', true).css('background-color', '#f1f5f9');
            $item.find('.b-required-for-select').data('user-touched', true);
        }

        $item.find('[name="item_name[]"]').val(name);
        $item.find('[name="quantity[]"]').val(qty);
        let $comp = $item.find('select[name="company_name[]"]');
        if ($comp.length && !$comp.val() && $('#dept_company').val()) {
            $comp.val($('#dept_company').val());
        }
        refreshBeneficiaryDropdowns();
        renumberSharedProducts();
    }

    function syncAllSharedProducts() {
        $('#shared_products_list .shared-product-row').each(function() { syncSharedProduct($(this)); });
    }

    $(document).on('input change', '#shared_products_list .sp-name, #shared_products_list .sp-qty', function() {
        syncSharedProduct($(this).closest('.shared-product-row'));
    });

    $(document).on('click', '#shared_products_list .sp-remove', function() {
        let $row = $(this).closest('.shared-product-row');
        dropLinkedItem($row.attr('data-sp-id'));
        $row.remove();
        if (!$('#shared_products_list .shared-product-row').length) addSharedProductRow();
        refreshBeneficiaryDropdowns();
        renumberSharedProducts();
    });
    $(document).on('input change', '#dynamic_items [name="quantity[]"], #dynamic_items [name="company_name[]"]', function() {
        refreshBeneficiaryDropdowns();
    });

    const departmentSections = <?= json_encode($department_sections, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?>;
    function fillDepartmentSection(company, department, field, office) {
        const companyMap = departmentSections[company] || {};
        const matchedDepartment = Object.keys(companyMap).find(name => name.trim().toLowerCase() === String(department || '').trim().toLowerCase());
        const sections = [...new Set(office ? [] : (companyMap[matchedDepartment] || []))];
        const previous = field.val();
        field.empty().append(new Option(office ? '-- Not applicable --' : (sections.length ? '-- Select Section --' : '-- No section recorded --'), ''));
        sections.forEach(section => field.append(new Option(section, section)));
        field.val(sections.includes(previous) ? previous : (sections.length === 1 ? sections[0] : ''));
        field.attr('title', 'Department and section options from the employee directory.');
    }
    $('#dept_name, #dept_company, #dept_name_custom, input[name="dept_scope"]').on('change', function() {
        fillDepartmentSection($('#dept_company').val(), getEffectiveDepartmentName(), $('#dept_section'), isWholeOfficeScope());
        refreshBeneficiaryDropdowns();
    });
    $(document).on('change', '#additional_shared_targets .extra-scope, #additional_shared_targets [name="extra_company[]"], #additional_shared_targets .extra-department', function() {
        const card = $(this).closest('.extra-shared-target');
        fillDepartmentSection(card.find('[name="extra_company[]"]').val(), card.find('.extra-department').val(), card.find('[name="extra_section[]"]'), card.find('.extra-scope').val() === 'office');
        refreshBeneficiaryDropdowns();
    });

    // Additional shared targets use the same Section 3 allocation dropdowns.
    $('#add_shared_target').on('click', function() {
        const card = $('<div class="extra-shared-target border rounded-2 p-2 mb-2 bg-white"></div>');
        card.append('<div class="d-flex justify-content-between mb-2"><strong>Department / Office allocation</strong><button type="button" class="btn btn-sm btn-outline-danger remove-shared-target">Remove</button></div>');
        const fields = $('<div class="row g-2"></div>');
        const scope = $('<select name="extra_scope[]" class="form-select extra-scope"><option value="department">Specific Department</option><option value="office">Whole Office / Company</option></select>');
        const company = $('#dept_company').clone().removeAttr('id').attr('name', 'extra_company[]').val($('#dept_company').val());
        company.prop('required', true);
        const department = $('#dept_name').clone().removeAttr('id').attr('name', 'extra_department[]').addClass('extra-department');
        department.find('option[value="__other__"]').remove();
        department.prop('required', true);
        const section = $('<select name="extra_section[]" class="form-select"><option value="">-- Select Department First --</option></select>');
        const location = $('<input name="extra_location[]" class="form-control" placeholder="Usage Location / Room">');
        [['Allocate to',scope],['Company / Branch',company],['Department',department],['Section',section],['Location',location]].forEach(([label,control]) => {
            const column = $('<div class="col-md-4"></div>');
            column.append($('<label class="form-label"></label>').text(label),control); fields.append(column);
        });
        card.append(fields, '<small class="text-muted">Select this target for products in Section 3.</small>');
        $('#additional_shared_targets').append(card); refreshBeneficiaryDropdowns();
    });
    $(document).on('click','.remove-shared-target',function(){ $(this).closest('.extra-shared-target').remove(); refreshBeneficiaryDropdowns(); });
    $(document).on('input change','#additional_shared_targets input, #additional_shared_targets select',function(){
        const card=$(this).closest('.extra-shared-target');
        const office=card.find('.extra-scope').val()==='office';
        card.find('.extra-department').prop('required',!office).closest('.col-md-4').toggle(!office);
        refreshBeneficiaryDropdowns();
    });

    // Custodian search (legacy handler, fields no longer shown).
    function fetchCustodianDetails() {
        let empId = $('#custodian_emp_id').val().trim();
        if (!empId) {
            $('#custodian_name').val('');
            $('#custodian_designation').val('');
            refreshBeneficiaryDropdowns();
            return;
        }
        $.post('fetch_employee.php', { emp_id: empId }, function(data) {
            try {
                let res = typeof data === 'string' ? JSON.parse(data) : data;
                if (res.status === 'success') {
                    if (res.data.name) $('#custodian_name').val(res.data.name);
                    if (res.data.designation) $('#custodian_designation').val(res.data.designation);
                    if (res.data.department && !$('#dept_name').val() && !isWholeOfficeScope()) {
                        $('#dept_name').val(res.data.department);
                    }
                    if (res.data.section && !$('#dept_section').val()) {
                        $('#dept_section').val(res.data.section);
                    }
                    refreshBeneficiaryDropdowns();
                } else {
                    alert("Employee not found for ID: " + empId);
                }
            } catch(e) {}
        });
    }

    $('#fetchCustodian').click(function() {
        let empId = $('#custodian_emp_id').val().trim();
        if (!empId) return alert("Please enter Custodian Employee ID");
        fetchCustodianDetails();
    });

    $('#custodian_emp_id').on('change blur', fetchCustodianDetails);

    $('#dept_company').on('change', function() {
        let comp = $(this).val();
        if (comp && isSuperAdmin) {
            $('#dynamic_items select[name="company_name[]"]').each(function() {
                if (!$(this).val()) {
                    $(this).val(comp);
                }
            });
        }
        refreshBeneficiaryDropdowns();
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
        refreshBeneficiaryDropdowns();
    }

    function clearBeneficiaryCard(btn) {
        let $card = $(btn).closest('.beneficiary-card');
        $card.find('.b-emp-id, .b-name, .b-desig, .b-dept, .b-sec, .b-join-date').val('');
        $card.find('select[name="emp_status[]"]').val('New');
        refreshBeneficiaryDropdowns();
    }

    function addBeneficiaryBlock() {
        let count = $('#beneficiaries_container .beneficiary-card').length + 1;
        let html = `
        <div class="beneficiary-card" data-b-index="${count}">
            <div class="beneficiary-card-header">
                <span class="beneficiary-title"><i class="fas fa-user-tag text-primary"></i> Beneficiary #${count}</span>
                <div class="d-flex align-items-center gap-1">
                    <button type="button" class="btn btn-sm btn-outline-secondary py-0.5 px-2 rounded-2 clear-b-btn" style="font-size: 0.72rem;" onclick="clearBeneficiaryCard(this)" title="Clear employee fields"><i class="fas fa-eraser me-1"></i> Clear</button>
                    <div class="remove-b-wrapper">
                        <button type="button" class="btn btn-sm btn-outline-danger py-0.5 px-2 rounded-2" style="font-size: 0.72rem;" onclick="removeBeneficiaryBlock(this)"><i class="fas fa-trash me-1"></i> Remove</button>
                    </div>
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
                        <input type="text" name="beneficiary_emp_id[]" class="form-control b-emp-id input-with-fetch" placeholder="Beneficiary ID">
                        <button type="button" class="fetch-btn search-b-btn" title="Search Beneficiary"><i class="fas fa-search"></i></button>
                    </div>
                </div>
                <div class="col-md-3">
                    <label class="form-label">Beneficiary Name</label>
                    <input type="text" name="beneficiary_name[]" class="form-control b-name" placeholder="Beneficiary Name">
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

    // Reactive Unified Dropdown Function for Section 3
    function refreshBeneficiaryDropdowns() {
        let $cards = $('#beneficiaries_container .beneficiary-card');
        let $items = $('#dynamic_items .item-row');

        // 1. Gather individual employee options
        let empOptions = [];
        $cards.each(function(cardIdx) {
            let num = cardIdx + 1;
            let empId = ($(this).find('.b-emp-id').val() || '').trim();
            let name = ($(this).find('.b-name').val() || '').trim();
            let desig = ($(this).find('.b-desig').val() || '').trim();

            if (empId) {
                let formattedText = name 
                    ? (desig ? `${name} (${empId}) - ${desig}` : `${name} (${empId})`)
                    : `Beneficiary #${num} (${empId})`;
                empOptions.push({
                    val: formattedText,
                    text: formattedText,
                    empId: empId,
                    name: name
                });
            }
        });

        // 2. Gather department shared options
        let deptActive = isDepartmentAllocationActive();
        let deptName = getEffectiveDepartmentName();
        let location = ($('#dept_location').val() || '').trim();
        let section = ($('#dept_section').val() || '').trim();
        let custodianName = ($('#custodian_name').val() || '').trim();

        let deptOptions = [];
        if (deptActive) $('#additional_shared_targets .extra-shared-target').each(function(){
            const scope=$(this).find('[name="extra_scope[]"]').val();
            const company=$(this).find('[name="extra_company[]"]').val();
            const department=$(this).find('.extra-department').val();
            const section=($(this).find('[name="extra_section[]"]').val()||'').trim();
            const location=($(this).find('[name="extra_location[]"]').val()||'').trim();
            if (!company || (scope!=='office'&&!department)) return;
            const label=(scope==='office'?(company==='HO'?'Head Office All':`Whole Office (${company})`):`${department} [${company}]`)+[section,location].filter(Boolean).map(v=>' / '+v).join('')+' (Shared Asset)';
            deptOptions.push({val:label,text:label});
        });
        if (deptActive && deptName) {
            if (location) {
                let locLabel = `${deptName} - ${location} (Shared)`;
                deptOptions.push({ val: locLabel, text: locLabel });
            }
            let baseLabel = `${deptName} (Shared Asset)`;
            deptOptions.push({ val: baseLabel, text: baseLabel });

            if (custodianName) {
                let custLabel = `${deptName} (In-Charge: ${custodianName})`;
                deptOptions.push({ val: custLabel, text: custLabel });
            }
            if (section && section !== location) {
                let secLabel = `${deptName} (${section}) (Shared)`;
                deptOptions.push({ val: secLabel, text: secLabel });
            }
        }

        // 3. Determine Requisition Mode and update badge
        let mode = 'individual';
        if (empOptions.length > 0 && deptOptions.length > 0) {
            mode = 'hybrid';
        } else if (deptOptions.length > 0) {
            mode = 'department';
        } else {
            mode = 'individual';
        }
        $('#requisition_mode').val(mode);

        // Update header badge & action bar summary badges
        if (mode === 'hybrid') {
            $('#badge-dual-mode').html('<i class="fas fa-layer-group me-1"></i> Hybrid Requisition Mode').removeClass('bg-purple-subtle-pill bg-blue-subtle-pill text-primary text-purple-dark').addClass('bg-success-subtle text-success border border-success-subtle');
            $('#badge-summary-beneficiaries').html(`<i class="fas fa-layer-group me-1"></i> ${empOptions.length} Beneficiar${empOptions.length === 1 ? 'y' : 'ies'} + Dept Shared`);
        } else if (mode === 'department') {
            let sharedMode = isWholeOfficeScope() ? 'Whole Office Shared Mode' : 'Department Shared Mode';
            $('#badge-dual-mode').html(`<i class="fas fa-building me-1"></i> ${sharedMode}`).removeClass('bg-purple-subtle-pill text-purple-dark bg-success-subtle text-success border-success-subtle').addClass('bg-blue-subtle-pill text-primary');
            $('#badge-summary-beneficiaries').html(isWholeOfficeScope()
                ? `<i class="fas fa-building me-1"></i> ${deptName} Shared`
                : `<i class="fas fa-building me-1"></i> Department Shared (${deptName})`);
        } else {
            $('#badge-dual-mode').html('<i class="fas fa-user me-1"></i> Individual Employee Mode').removeClass('bg-blue-subtle-pill text-primary bg-success-subtle text-success border-success-subtle').addClass('bg-purple-subtle-pill text-purple-dark');
            $('#badge-summary-beneficiaries').html(`<i class="fas fa-user-tag me-1"></i> ${empOptions.length} Beneficiar${empOptions.length === 1 ? 'y' : 'ies'}`);
        }
        $('#badge-summary-items').html(`<i class="fas fa-box me-1"></i> ${$items.length} ${$items.length === 1 ? 'Item' : 'Items'}`);

        // Set of all valid values
        // "All Beneficiaries" = every employee added in Part A (not the department / office pool)
        const ALL_BENEFICIARIES = 'All Beneficiaries';
        let validVals = empOptions.length > 1 ? [ALL_BENEFICIARIES] : [];
        empOptions.forEach(o => validVals.push(o.val));
        deptOptions.forEach(o => validVals.push(o.val));

        // 4. Update each item row's dropdown
        $items.each(function(itemIdx) {
            let itemNum = itemIdx + 1;
            $(this).attr('data-item-index', itemNum);

            let $select = $(this).find('.b-required-for-select');
            let $warning = $(this).find('.b-select-warning');
            let currentVal = $select.val();
            let isUserTouched = $select.data('user-touched') === true;

            // Clear and rebuild options
            $select.empty();

            // Placeholder option
            let placeholderOpt = document.createElement('option');
            placeholderOpt.value = '';
            placeholderOpt.textContent = '-- Select Allocation Target --';
            $select.append(placeholderOpt);

            // One item for all Part A employees (e.g. same laptop model for several people)
            if (empOptions.length > 1) {
                let globalOpt = document.createElement('option');
                globalOpt.value = ALL_BENEFICIARIES;
                globalOpt.textContent = `👥 All Beneficiaries (${empOptions.length} employees)`;
                $select.append(globalOpt);
            }

            // Optgroup 1: Individual Employees
            if (empOptions.length > 0) {
                let empGroup = document.createElement('optgroup');
                empGroup.label = '👤 Individual Employees';
                empOptions.forEach(function(o) {
                    let opt = document.createElement('option');
                    opt.value = o.val;
                    opt.textContent = o.text;
                    empGroup.appendChild(opt);
                });
                $select.append(empGroup);
            }

            // Optgroup 2: Department / Shared Asset
            if (deptOptions.length > 0) {
                let deptGroup = document.createElement('optgroup');
                deptGroup.label = isWholeOfficeScope() ? '🏢 Whole Office / Shared Asset' : '🏢 Department / Shared Asset';
                deptOptions.forEach(function(o) {
                    let opt = document.createElement('option');
                    opt.value = o.val;
                    opt.textContent = o.text;
                    deptGroup.appendChild(opt);
                });
                $select.append(deptGroup);
            }

            // Items linked to a Part B product always go to the shared department / office target
            if ($(this).attr('data-sp-link') && deptOptions.length > 0) {
                let baseShared = deptOptions.find(o => o.val === `${deptName} (Shared Asset)`) || deptOptions[0];
                currentVal = deptOptions.some(o => o.val === currentVal) ? currentVal : baseShared.val;
            }

            // Selection retention or assignment
            if (currentVal && validVals.includes(currentVal)) {
                $select.val(currentVal);
                $warning.hide();
            } else if (currentVal && !validVals.includes(currentVal)) {
                $select.val('');
                $warning.show();
            } else {
                $warning.hide();
                if (!isUserTouched) {
                    if (itemIdx < empOptions.length) {
                        $select.val(empOptions[itemIdx].val);
                    } else if (deptOptions.length > 0) {
                        $select.val(deptOptions[0].val);
                    } else if (empOptions.length > 0) {
                        $select.val(empOptions[0].val);
                    }
                }
            }

            // Update Tagline
            let selectedVal = $select.val();
            let selectedText = $select.find('option:selected').text();
            let taglineText = '';
            let qty = Math.max(1, parseInt($(this).find('[name="quantity[]"]').val(), 10) || 1);

            if (selectedVal === ALL_BENEFICIARIES) {
                let names = empOptions.map(e => e.name || e.empId).join(', ');
                let short = qty < empOptions.length
                    ? ` <span class="text-danger">(Qty ${qty} &lt; ${empOptions.length} employees)</span>` : '';
                taglineText = `<i class="fas fa-users text-success"></i> Item #${itemNum} · ${qty} unit${qty > 1 ? 's' : ''} for All Beneficiaries: ${$('<div>').text(names).html()}${short}`;
            } else if (deptOptions.some(d => d.val === selectedVal)) {
                taglineText = `<i class="fas fa-building-circle-check text-primary"></i> ${isWholeOfficeScope() ? 'Whole Office' : 'Department'} Shared Item #${itemNum} · ${qty} unit${qty > 1 ? 's' : ''} (${selectedText})`;
            } else if (empOptions.some(e => e.val === selectedVal)) {
                taglineText = `<i class="fas fa-user-check text-purple"></i> Item #${itemNum} for ${selectedText}`;
            } else if (selectedVal) {
                taglineText = `<i class="fas fa-check-circle text-primary"></i> Item #${itemNum} for ${selectedText}`;
            } else {
                taglineText = `<i class="fas fa-boxes-stacked text-secondary"></i> Item #${itemNum}`;
            }

            $(this).find('.item-tagline').html(taglineText);

            if ($items.length > 1 && !$(this).attr('data-sp-link')) {
                $(this).find('.remove-item-wrapper').show();
            } else {
                $(this).find('.remove-item-wrapper').hide(); // linked items are removed from Part B
            }
        });

        if (typeof renumberSharedProducts === 'function') renumberSharedProducts();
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
        let defaultCompany = (isDepartmentAllocationActive() && $('#dept_company').val()) ? $('#dept_company').val() : '';

        let companyFieldHtml = isSuperAdmin
            ? `<select name="company_name[]" class="form-select" required>${companySelectOptionsHtml}</select>`
            : `<input type="text" class="form-control" style="background-color: #f1f5f9;" value="${userBranch}" readonly><input type="hidden" name="company_name[]" value="${userBranch}">`;

        let rowHtml = `
        <div class="item-row mb-2" data-item-index="${count}">
            <div class="item-card-header">
                <span class="item-tagline"><i class="fas fa-boxes-stacked text-secondary"></i> Item #${count}</span>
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
                <div class="col-md-3">
                    <label class="form-label">User / Required for</label>
                    <select name="required_for[]" class="form-select b-required-for-select" required>
                        <option value="">-- Select Allocation Target --</option>
                    </select>
                    <div class="invalid-feedback-custom text-danger small mt-1 b-select-warning" style="display:none; font-size:0.72rem;"><i class="fas fa-exclamation-circle me-1"></i>Assigned allocation target was removed or changed.</div>
                </div>
                <div class="col-md-4"><label class="form-label">Specification</label><input type="text" name="specification[]" class="form-control" placeholder="e.g. 16GB RAM, Intel i7..."></div>
                <div class="col-md-3"><label class="form-label">Serial No / S/N (Optional)</label><input type="text" name="serial_no[]" class="form-control" placeholder="e.g. SN-98765432"></div>
                <div class="col-md-3"><label class="form-label">Purpose / Reason</label><input type="text" name="purpose_reason[]" class="form-control" placeholder="Reason for requisition"></div>
                <div class="col-md-2"><label class="form-label">Status</label>
                    <select name="product_status[]" class="form-select"><option value="New">New</option><option value="Replacement">Replacement</option></select>
                </div>
            </div>
        </div>`;

        let $newRow = $(rowHtml);
        if (defaultCompany && isSuperAdmin) {
            $newRow.find('select[name="company_name[]"]').val(defaultCompany);
        }
        $('#dynamic_items').append($newRow);
        refreshBeneficiaryDropdowns();
    }

    function removeItemRow(btn) {
        if ($('#dynamic_items .item-row').length <= 1) return;
        $(btn).closest('.item-row').remove();
        refreshBeneficiaryDropdowns();
    }

    // Event listener when user changes dropdown selection manually
    $(document).on('change', '.b-required-for-select', function() {
        $(this).data('user-touched', true);
        $(this).removeClass('is-invalid');
        $(this).closest('.item-row').removeClass('border-danger');
        $(this).siblings('.b-select-warning').hide();
        // One unit per employee by default when an item is for all beneficiaries
        if ($(this).val() === 'All Beneficiaries') {
            let empCount = $('#beneficiaries_container .b-emp-id').filter(function() { return ($(this).val() || '').trim() !== ''; }).length;
            let $qty = $(this).closest('.item-row').find('[name="quantity[]"]');
            if (empCount > 1 && (parseInt($qty.val(), 10) || 1) === 1) $qty.val(empCount);
        }
        refreshBeneficiaryDropdowns(); // keeps the selection, updates the item tagline
    });

    // Form submit validation
    $('#reqForm').on('submit', function(e) {
        let deptActive = isDepartmentAllocationActive();
        let deptName = getEffectiveDepartmentName();

        if (deptActive) {
            if (!deptName) {
                e.preventDefault();
                alert('Please select or enter the Target Department in Part B.');
                $('#dept_name').focus();
                return false;
            }
            if (isSuperAdmin && !$('#dept_company').val()) {
                e.preventDefault();
                alert(isWholeOfficeScope()
                    ? 'Please select which Company / Office the items are for in Part B.'
                    : 'Please select the Target Company / Branch in Part B.');
                $('#dept_company').focus();
                return false;
            }
        }

        // Validate individual employee cards
        let empCount = 0;
        let empError = null;
        $('#beneficiaries_container .beneficiary-card').each(function(idx) {
            let empId = ($(this).find('.b-emp-id').val() || '').trim();
            let name = ($(this).find('.b-name').val() || '').trim();

            if (empId || name) {
                if (!empId) {
                    empError = `Please enter Beneficiary Employee ID for Beneficiary #${idx + 1}.`;
                    $(this).find('.b-emp-id').focus();
                    return false;
                }
                if (!name) {
                    empError = `Please enter Beneficiary Name for Beneficiary #${idx + 1}.`;
                    $(this).find('.b-name').focus();
                    return false;
                }
                empCount++;
            }
        });

        if (empError) {
            e.preventDefault();
            alert(empError);
            return false;
        }

        if (empCount === 0 && (!deptActive || !deptName)) {
            e.preventDefault();
            alert('Please specify at least one allocation target: fill in an Employee Beneficiary in Part A, or enable and configure Department Shared Allocation in Part B.');
            return false;
        }

        // Ensure every item row has an allocation selected
        let hasUnselected = false;
        let $firstInvalid = null;

        $('.b-required-for-select').each(function() {
            let val = ($(this).val() || '').trim();
            if (!val) {
                hasUnselected = true;
                $(this).addClass('is-invalid');
                if (!$firstInvalid) $firstInvalid = $(this);
            } else {
                $(this).removeClass('is-invalid');
            }
        });

        if (hasUnselected) {
            e.preventDefault();
            e.stopPropagation();
            alert('Please select an allocation target (User / Required for) for every item row.');
            if ($firstInvalid) {
                $firstInvalid.focus();
            }
            return false;
        }
    });

    $(document).ready(function() {
        updateBeneficiaryNumbers();
        refreshBeneficiaryDropdowns();
    });
</script>
<script src="js/employee_autofill.js?v=<?= filemtime(__DIR__ . '/js/employee_autofill.js') ?>"></script>
</body>
</html>
