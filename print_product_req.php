<?php
session_start();
if (!isset($_SESSION['logged_in']) || !$_SESSION['logged_in']) {
  header("Location: login.php");
  exit;
}
require 'config.php';
if (!isset($_GET['req_id'])) { die("Requisition ID missing!"); }
$req_id = $_GET['req_id'];

// Fetch Requisition Data
$sql = "SELECT * FROM product_requisition WHERE requisition_id = " . $pdo->quote($req_id);
$result = $pdo->query($sql);
if ($result->rowCount() == 0) { die("Requisition not found!"); }
$row = $result->fetch(PDO::FETCH_ASSOC);

// Check Company Authorization
$req_company = !empty($row['company_name']) ? $row['company_name'] : 'HO';
if (empty($row['company_name'])) {
    $chk_item = $pdo->prepare("SELECT company_name FROM requisition_items WHERE requisition_id = ? AND company_name IS NOT NULL AND company_name != '' LIMIT 1");
    $chk_item->execute([$req_id]);
    $item_comp = $chk_item->fetchColumn();
    if (!empty($item_comp)) $req_company = $item_comp;
}

if (function_exists('check_company_access') && !check_company_access($req_company)) {
    die("<div style='padding:25px; margin:20px; font-family:system-ui,sans-serif; background:#fef2f2; border:1px solid #fecaca; border-radius:10px; color:#991b1b;'>
        <h4 style='margin:0 0 8px;'><i class='fas fa-shield-alt'></i> 403 Forbidden - Access Denied</h4>
        <p style='margin:0 0 12px; font-size:14px;'>You do not have permission to print or view requisitions belonging to <strong>" . htmlspecialchars($req_company) . "</strong>.</p>
        <a href='requisition_history.php' style='color:#2563eb; font-weight:600; text-decoration:none;'>&larr; Return to Requisition History</a>
    </div>");
}

// Fetch Beneficiaries from requisition_beneficiaries
$b_sql = "SELECT * FROM requisition_beneficiaries WHERE requisition_id = " . $pdo->quote($req_id) . " ORDER BY id ASC";
$b_result = $pdo->query($b_sql);
$beneficiaries = $b_result ? $b_result->fetchAll(PDO::FETCH_ASSOC) : [];

// Legacy fallback if no rows in child table
if (empty($beneficiaries)) {
    $beneficiaries = [
        [
            'employee_status' => $row['emp_status'] ?? 'New',
            'employee_join_date' => $row['emp_join_date'] ?? null,
            'beneficiary_emp_id' => $row['beneficiary_emp_id'] ?? '',
            'beneficiary_name' => $row['beneficiary_name'] ?? '',
            'beneficiary_designation' => $row['beneficiary_designation'] ?? '',
            'beneficiary_dept' => $row['beneficiary_dept'] ?? '',
            'beneficiary_section' => $row['beneficiary_section'] ?? ''
        ]
    ];
}

$items_sql = "SELECT * FROM requisition_items WHERE requisition_id = " . $pdo->quote($req_id) . " ORDER BY id ASC";
$items_result = $pdo->query($items_sql);
$items = $items_result ? $items_result->fetchAll(PDO::FETCH_ASSOC) : [];

if (empty($items) && !empty($row['item_name'])) {
    $items = [
        [
            'item_name' => $row['item_name'],
            'specification' => $row['specification'] ?? '',
            'quantity' => $row['quantity'] ?? '1',
            'required_for' => $row['required_for'] ?? '',
            'purpose_reason' => $row['purpose_reason'] ?? '',
            'product_status' => $row['product_status'] ?? 'New',
            'company_name' => $row['company_name'] ?? 'HO'
        ]
    ];
}

// First beneficiary for section 1 metadata
$first_b = $beneficiaries[0] ?? [];

// Separate real employee beneficiaries from placeholder department records
$real_employee_beneficiaries = [];
foreach ($beneficiaries as $b_check) {
    $emp_id_clean = strtoupper(trim($b_check['beneficiary_emp_id'] ?? ''));
    if (!empty($emp_id_clean) && !in_array($emp_id_clean, ['DEPT', 'SHARED'])) {
        $real_employee_beneficiaries[] = $b_check;
    }
}
$has_real_employees = count($real_employee_beneficiaries) > 0;

$req_mode = strtolower(trim($row['requisition_mode'] ?? ''));
$dept_target_name = !empty($row['beneficiary_dept']) 
    ? $row['beneficiary_dept'] 
    : (!empty($row['dept']) ? $row['dept'] : 'Department');

$has_dept_allocation = (!empty($row['location_room']) 
    || stripos($row['beneficiary_name'] ?? '', '(Shared') !== false 
    || stripos($row['beneficiary_name'] ?? '', 'Shared Asset') !== false
    || $req_mode === 'department'
    || $req_mode === 'hybrid');

// Shared target is a single department or the whole office / company
$is_office_scope = strtolower(trim($row['allocation_scope'] ?? '')) === 'office';
if ($is_office_scope && preg_match('/Whole Office(?: \([^)]*\))?/', $dept_target_name, $m_office)) {
    $dept_target_name = $m_office[0];
}
$shared_kind_label = $is_office_scope ? 'Whole Office' : 'Department';
$shared_target_html = $is_office_scope
    ? htmlspecialchars($dept_target_name) . ' (Shared Asset)'
    : 'Department: ' . htmlspecialchars($dept_target_name) . ' (Shared Asset)';

// Shared-asset custodian: dedicated columns; older department-only requisitions kept it in the beneficiary fields.
// Never fall back to beneficiary fields for hybrid requisitions — those hold the Part A employees.
$custodian_id = trim($row['custodian_emp_id'] ?? '');
$custodian_nm = trim($row['custodian_name'] ?? '');
if ($custodian_id === '' && $custodian_nm === '' && $req_mode === 'department') {
    $legacy_id = trim($row['beneficiary_emp_id'] ?? '');
    if ($legacy_id !== '' && !in_array(strtoupper($legacy_id), ['DEPT', 'SHARED'])) {
        $custodian_id = $legacy_id;
        if (preg_match('/Custodian:\s*([^)]+)\)/', $row['beneficiary_name'] ?? '', $m_cust)) {
            $custodian_nm = trim($m_cust[1]);
        }
    }
}
$custodian_text = trim($custodian_nm . ($custodian_id !== '' ? " (ID: {$custodian_id})" : ''));

$is_hybrid_req = ($req_mode === 'hybrid') || ($has_real_employees && $has_dept_allocation && $req_mode !== 'department');
$is_dept_req = ($req_mode === 'department') || (!$has_real_employees && $has_dept_allocation);
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Product Requisition Form - <?= htmlspecialchars($row['requisition_id'] ?? '') ?></title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0-alpha3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.7.2/css/all.min.css">
    <style>
        @import url('https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800&display=swap');
        
        * { box-sizing: border-box; }
        body { font-family: 'Inter', Arial, sans-serif; background-color: #f8f9fa; color: #000; margin: 0; padding: 0; }
        
        .print-container {
            background: #ffffff;
            max-width: 900px;
            margin: 15px auto;
            padding: 18px 25px 22px;
            box-shadow: 0 0 15px rgba(0,0,0,0.08);
            box-sizing: border-box;
        }

        .header-table { width: 100%; border-collapse: collapse; margin-bottom: 6px; border: none !important; }
        .header-table td { border: none !important; padding: 0; vertical-align: middle; }

        .company-header-title {
            font-weight: 900;
            font-size: 24px;
            margin: 0;
            padding: 0;
            color: #000;
            font-family: 'Arial Black', Arial, sans-serif;
            letter-spacing: -0.5px;
            line-height: 1.1;
        }

        .company-header-req-id {
            font-size: 13px;
            font-weight: 800;
            text-decoration: underline;
            margin-top: 2px;
            color: #000;
            letter-spacing: 0.2px;
        }

        .company-header-logo {
            max-width: 140px;
            height: auto;
            display: inline-block;
        }

        .form-main-title {
            font-size: 14.5px;
            font-weight: 800;
            text-align: center;
            text-transform: uppercase;
            letter-spacing: 0.6px;
            margin-top: 4px;
            margin-bottom: 8px;
            color: #000;
        }

        .section-header {
            background-color: #f1f5f9;
            font-weight: 800;
            font-size: 12.5px;
            padding: 5px 10px;
            border: 1px solid #000 !important;
            border-bottom: none !important;
            text-transform: uppercase;
            letter-spacing: 0.5px;
            margin-top: 10px;
            margin-bottom: 0 !important;
        }

        .form-table, .items-table {
            width: 100% !important;
            border-collapse: separate !important;
            border-spacing: 0 !important;
            border-top: 1px solid #000 !important;
            border-left: 1px solid #000 !important;
            border-right: none !important;
            border-bottom: none !important;
            margin-bottom: 4px !important;
            margin-top: 0 !important;
            table-layout: fixed !important;
        }
        .form-table td, .form-table th,
        .items-table td, .items-table th {
            border: none !important;
            border-right: 1px solid #000 !important;
            border-bottom: 1px solid #000 !important;
            background-clip: padding-box !important;
            padding: 6px 9px;
            font-size: 12px;
            vertical-align: middle;
        }
        .lbl-col {
            font-weight: 700;
            background-color: #f8fafc;
            color: #000;
            width: 18%;
        }
        .val-col {
            font-weight: 500;
            color: #000;
        }

        /* Section 2 & 3 Items Table */
        .items-table th {
            background-color: #f8fafc;
            padding: 6px 4px;
            font-size: 11px;
            font-weight: 800;
            text-align: center;
            line-height: 1.25;
        }
        .items-table td {
            padding: 5px 6px;
            font-size: 11px;
            vertical-align: middle;
            word-wrap: break-word;
            overflow-wrap: break-word;
            white-space: normal;
            line-height: 1.3;
        }

        /* Stacked Row-Wise User / Required For Layout */
        .user-req-card {
            text-align: left;
            padding: 1px 0;
        }
        .user-req-divider {
            border-top: 1px dashed #cbd5e1;
            margin: 4px 0;
        }
        .user-req-name {
            font-weight: 800;
            font-size: 11.5px;
            color: #000;
            margin-bottom: 2px;
            line-height: 1.25;
        }
        .user-req-row {
            font-size: 10.5px;
            line-height: 1.35;
            margin-bottom: 1px;
            display: block;
            word-break: break-word;
        }
        .user-req-label {
            color: #475569;
            font-weight: 600;
            font-size: 10px;
            margin-right: 3px;
        }
        .user-req-val {
            color: #0f172a;
            font-weight: 600;
            font-size: 10.5px;
        }

        /* Signatures Section */
        .signatures-wrapper {
            margin-top: 45px;
            display: flex;
            justify-content: space-between;
            page-break-inside: avoid;
        }
        .sig-box {
            text-align: center;
            width: 22%;
        }
        .sig-line {
            border-top: 1px solid #000;
            padding-top: 5px;
            font-weight: 700;
            font-size: 11.5px;
            color: #000;
        }

        @media print {
            * {
                -webkit-print-color-adjust: exact !important;
                print-color-adjust: exact !important;
            }
            @page { 
                size: A4 portrait; 
                margin: 0 !important; /* Suppresses browser default header (title) and footer (URL) */
            }
            html, body {
                height: 100% !important;
                margin: 0 !important;
                padding: 0 !important;
                background: #fff !important;
            }
            body {
                padding: 10mm 14mm 10mm 14mm !important;
                box-sizing: border-box !important;
            }
            .print-container {
                box-shadow: none !important;
                margin: 0 !important;
                width: 100% !important;
                max-width: 100% !important;
                padding: 0 !important;
                min-height: calc(297mm - 20mm) !important;
                display: flex !important;
                flex-direction: column !important;
                justify-content: flex-start !important;
            }
            .no-print { display: none !important; }
            .hide-on-print { display: none !important; }

            .header-table { margin-bottom: 4px !important; }
            .company-header-title { font-size: 22px !important; }
            .company-header-req-id { font-size: 12px !important; }
            .company-header-logo { max-width: 125px !important; }
            .form-main-title { font-size: 13px !important; margin-top: 2px !important; margin-bottom: 6px !important; }

            .section-header {
                border: 1px solid #000 !important;
                border-bottom: none !important;
                margin-bottom: 0 !important;
                margin-top: 14px !important;
                padding: 4px 8px !important;
                font-size: 11.5px !important;
            }
            
            table.form-table {
                margin-bottom: 12px !important;
            }
            table.items-table {
                margin-bottom: 4px !important;
            }
            table.form-table, table.items-table {
                border-collapse: separate !important;
                border-spacing: 0 !important;
                border-top: 1px solid #000 !important;
                border-left: 1px solid #000 !important;
                border-right: none !important;
                border-bottom: none !important;
                width: 100% !important;
                table-layout: fixed !important;
            }
            
            .form-table th, .form-table td,
            .items-table th, .items-table td {
                border: none !important;
                border-right: 1px solid #000 !important;
                border-bottom: 1px solid #000 !important;
                background-clip: padding-box !important;
                padding: 4px 6px !important;
            }

            .user-req-name {
                font-weight: 800 !important;
                font-size: 11px !important;
                color: #000 !important;
                margin-bottom: 1px !important;
            }
            .user-req-row {
                font-size: 10px !important;
                line-height: 1.3 !important;
                margin-bottom: 1px !important;
                display: block !important;
            }
            .user-req-label {
                color: #334155 !important;
                font-weight: 600 !important;
                font-size: 9.5px !important;
            }
            .user-req-val {
                color: #000 !important;
                font-weight: 600 !important;
                font-size: 10px !important;
            }
            .user-req-divider {
                border-top: 1px dashed #94a3b8 !important;
                margin: 3px 0 !important;
            }

            thead { display: table-header-group; }
            tr { page-break-inside: avoid; }
            .signatures-wrapper {
                margin-top: auto !important; /* Dynamically anchors signatures at the bottom of the printed page */
                padding-top: 20px !important;
                page-break-inside: avoid !important;
            }
        }
    </style>
</head>
<body>

<div class="container text-center mt-3 mb-2 no-print">
    <button onclick="window.print()" class="btn btn-dark px-4 py-2 fw-bold shadow-sm"><i class="fas fa-print me-2"></i> Print Requisition</button>
    <a href="edit_product_req.php?req_id=<?= urlencode($req_id) ?>" class="btn btn-primary px-4 py-2 ms-2 fw-bold shadow-sm"><i class="fas fa-edit me-2"></i> Edit</a>
    <a href="product_requisition.php" class="btn btn-secondary px-4 py-2 ms-2 fw-bold shadow-sm"><i class="fas fa-arrow-left me-2"></i> Back to Form</a>
</div>

<div class="print-container">
    <!-- Company Header (Compressed, Professional) -->
    <table class="header-table">
        <tr>
            <td style="width: 25%;"></td>
            <td style="width: 50%; text-align: center;">
                <h1 class="company-header-title">Purbani Group</h1>
                <div class="company-header-req-id"><?= htmlspecialchars($row['requisition_id']) ?></div>
            </td>
            <td style="width: 25%; text-align: right;">
                <img src="img/logo_purbani.png" alt="Purbani Logo" class="company-header-logo">
            </td>
        </tr>
    </table>

    <div class="form-main-title">Requisition Form</div>

    <!-- SECTION 1 – Requester Details -->
    <div class="section-header">SECTION 1 – Requester Details</div>
    <table class="form-table">
        <tr>
            <td class="lbl-col" style="width: 18%;">Requisition Date</td>
            <td class="val-col" style="width: 32%;"><?= htmlspecialchars($row['req_date'] ?? '') ?></td>
            <td class="lbl-col" style="width: 18%;">Department / Section</td>
            <td class="val-col" style="width: 32%;"><?= htmlspecialchars($row['dept'] ?? '') ?><?= !empty($row['section']) ? ' / ' . htmlspecialchars($row['section']) : '' ?></td>
        </tr>
        <tr>
            <td class="lbl-col">Requested By</td>
            <td class="val-col" style="font-weight: 700;"><?= htmlspecialchars($row['requested_by'] ?? '') ?></td>
            <td class="lbl-col">Designation</td>
            <td class="val-col"><?= htmlspecialchars($row['designation'] ?? '') ?></td>
        </tr>
        <tr>
            <td class="lbl-col">Employee ID</td>
            <td class="val-col" colspan="3" style="font-weight: 700;"><?= htmlspecialchars($row['emp_id'] ?? '') ?></td>
        </tr>
    </table>

    <!-- SECTION 2 – Beneficiary Details (Visible on Webpage, Hidden on Print) -->
    <div class="section-header hide-on-print" style="margin-top: 10px;">
        SECTION 2 – <?php 
            if ($is_hybrid_req) {
                echo 'Allocation Targets (Employees & ' . $shared_kind_label . ' Shared)';
            } elseif ($is_dept_req) {
                echo $shared_kind_label . ' & Shared Allocation Details';
            } else {
                echo 'Beneficiary Details';
            }
        ?>
    </div>

    <?php if ($is_hybrid_req): ?>
        <!-- Hybrid Mode: Show Beneficiary Employees Table AND Department Shared Details -->
        <table class="items-table text-center hide-on-print">
            <thead>
                <tr>
                    <th style="width: 5%;">Sl. No.</th>
                    <th style="width: 13%;">Employee ID</th>
                    <th style="width: 19%;">Name</th>
                    <th style="width: 16%;">Designation</th>
                    <th style="width: 15%;">Department</th>
                    <th style="width: 11%;">Section</th>
                    <th style="width: 9%;">Status</th>
                    <th style="width: 12%;">Join Date</th>
                </tr>
            </thead>
            <tbody>
                <?php $bsl = 1; foreach ($real_employee_beneficiaries as $b_item): ?>
                <tr>
                    <td style="font-weight: 700;"><?= $bsl++ ?></td>
                    <td><?= htmlspecialchars($b_item['beneficiary_emp_id'] ?? '') ?></td>
                    <td style="text-align: left; font-weight: 700;"><?= htmlspecialchars($b_item['beneficiary_name'] ?? '') ?></td>
                    <td style="text-align: left;"><?= htmlspecialchars($b_item['beneficiary_designation'] ?? '') ?></td>
                    <td style="text-align: left;"><?= htmlspecialchars($b_item['beneficiary_dept'] ?? '') ?></td>
                    <td style="text-align: left;"><?= htmlspecialchars($b_item['beneficiary_section'] ?? '') ?></td>
                    <td><?= htmlspecialchars($b_item['employee_status'] ?? 'New') ?></td>
                    <td><?= htmlspecialchars($b_item['employee_join_date'] ?? '') ?></td>
                </tr>
                <?php endforeach; ?>
            </tbody>
        </table>

        <!-- Department Shared Asset Box for Hybrid Requisition -->
        <table class="items-table hide-on-print" style="margin-top: 4px !important;">
            <tr>
                <td style="width: 20%; font-weight: 700; background-color: #f8fafc;"><i class="fas fa-building text-primary me-1"></i> <?= $shared_kind_label ?> Shared Target</td>
                <td style="width: 30%; font-weight: 700;"><?= $shared_target_html ?></td>
                <td style="width: 20%; font-weight: 700; background-color: #f8fafc;">Section / Location</td>
                <td style="width: 30%;">
                    <?= htmlspecialchars($row['beneficiary_section'] ?? '') ?>
                    <?= !empty($row['location_room']) ? (!empty($row['beneficiary_section']) ? ' / ' : '') . htmlspecialchars($row['location_room']) : '' ?>
                </td>
            </tr>
            <?php if (!empty($row['location_room']) || $custodian_text !== ''): ?>
            <tr>
                <td style="font-weight: 700; background-color: #f8fafc;">Usage Room / Facility</td>
                <td><?= !empty($row['location_room']) ? htmlspecialchars($row['location_room']) : 'General Shared Pool' ?></td>
                <td style="font-weight: 700; background-color: #f8fafc;">Asset Custodian / In-Charge</td>
                <td>
                    <?php if ($custodian_text !== ''): ?>
                        <?= htmlspecialchars($custodian_text) ?>
                    <?php else: ?>
                        <span class="text-muted">Not assigned</span>
                    <?php endif; ?>
                </td>
            </tr>
            <?php endif; ?>
        </table>
    <?php elseif ($is_dept_req): ?>
        <!-- Pure Department Mode -->
        <table class="items-table text-center hide-on-print">
            <thead>
                <tr>
                    <th style="width: 5%;">Sl. No.</th>
                    <th style="width: 15%;">Allocation Type</th>
                    <th style="width: 25%;"><?= $is_office_scope ? 'Target Office' : 'Target Department' ?></th>
                    <th style="width: 20%;">Section / Location</th>
                    <th style="width: 23%;">Asset Custodian / In-Charge</th>
                    <th style="width: 12%;">Status</th>
                </tr>
            </thead>
            <tbody>
                <tr>
                    <td style="font-weight: 700;">1</td>
                    <td><span class="badge bg-primary px-2 py-1"><i class="fas fa-building me-1"></i> <?= $shared_kind_label ?> Shared</span></td>
                    <td style="text-align: left; font-weight: 700;"><?= $shared_target_html ?></td>
                    <td style="text-align: left;">
                        <?= htmlspecialchars($row['beneficiary_section'] ?? '') ?>
                        <?= !empty($row['location_room']) ? (!empty($row['beneficiary_section']) ? ' / ' : '') . htmlspecialchars($row['location_room']) : '' ?>
                    </td>
                    <td style="text-align: left;">
                        <?php if ($custodian_text !== ''): ?>
                            <strong><?= htmlspecialchars($custodian_text) ?></strong>
                        <?php else: ?>
                            <span class="text-muted">Not assigned</span>
                        <?php endif; ?>
                    </td>
                    <td><span class="badge bg-success-subtle text-success">Shared Asset</span></td>
                </tr>
            </tbody>
        </table>
    <?php else: ?>
        <!-- Pure Individual Employee Mode -->
        <table class="items-table text-center hide-on-print">
            <thead>
                <tr>
                    <th style="width: 5%;">Sl. No.</th>
                    <th style="width: 13%;">Employee ID</th>
                    <th style="width: 19%;">Name</th>
                    <th style="width: 16%;">Designation</th>
                    <th style="width: 15%;">Department</th>
                    <th style="width: 11%;">Section</th>
                    <th style="width: 9%;">Status</th>
                    <th style="width: 12%;">Join Date</th>
                </tr>
            </thead>
            <tbody>
                <?php if (!empty($beneficiaries)): ?>
                    <?php $bsl = 1; foreach ($beneficiaries as $b_item): ?>
                    <tr>
                        <td style="font-weight: 700;"><?= $bsl++ ?></td>
                        <td><?= htmlspecialchars($b_item['beneficiary_emp_id'] ?? '') ?></td>
                        <td style="text-align: left; font-weight: 700;"><?= htmlspecialchars($b_item['beneficiary_name'] ?? '') ?></td>
                        <td style="text-align: left;"><?= htmlspecialchars($b_item['beneficiary_designation'] ?? '') ?></td>
                        <td style="text-align: left;"><?= htmlspecialchars($b_item['beneficiary_dept'] ?? '') ?></td>
                        <td style="text-align: left;"><?= htmlspecialchars($b_item['beneficiary_section'] ?? '') ?></td>
                        <td><?= htmlspecialchars($b_item['employee_status'] ?? 'New') ?></td>
                        <td><?= htmlspecialchars($b_item['employee_join_date'] ?? '') ?></td>
                    </tr>
                    <?php endforeach; ?>
                <?php else: ?>
                    <tr><td colspan="8" class="text-muted p-3">No beneficiaries found for this requisition.</td></tr>
                <?php endif; ?>
            </tbody>
        </table>
    <?php endif; ?>

    <!-- Requisition Details -->
    <div class="section-header" style="margin-top: 10px;"><span class="d-none d-print-inline">SECTION 2 – </span><span class="d-print-none">SECTION 3 – </span>Requisition Details</div>
    <table class="items-table text-center">
        <thead>
            <tr>
                <th style="width: 5%;">Sl. No.</th>
                <th style="width: 21%;">Item Name</th>
                <th style="width: 8%;">Quantity</th>
                <th style="width: 28%;">User/Required for</th>
                <th style="width: 17%;">Purpose/Reason</th>
                <th style="width: 12%;">New or Replacement</th>
                <th style="width: 9%;">Company</th>
            </tr>
        </thead>
        <tbody>
            <?php 
            if (!empty($items)): 
                $sl = 1; 
                foreach ($items as $idx => $item): 
                    $user_req_for = !empty($item['required_for']) ? trim($item['required_for']) : '';
                    $target_beneficiaries = [];
                    
                    // 1. Try matching against known employee beneficiaries for this requisition
                    if (!empty($user_req_for) && !empty($beneficiaries)) {
                        $matched_list = [];
                        foreach ($beneficiaries as $b_cand) {
                            $cand_id = !empty($b_cand['beneficiary_emp_id']) ? (string)$b_cand['beneficiary_emp_id'] : '';
                            if (in_array(strtoupper($cand_id), ['DEPT', 'SHARED'])) continue;
                            $cand_name = !empty($b_cand['beneficiary_name']) ? (string)$b_cand['beneficiary_name'] : '';
                            
                            $matched = false;
                            if ($cand_id !== '' && stripos($user_req_for, $cand_id) !== false) {
                                $matched = true;
                            } elseif ($cand_name !== '' && stripos($user_req_for, $cand_name) !== false) {
                                $matched = true;
                            }
                            if ($matched) {
                                $matched_list[] = $b_cand;
                            }
                        }
                        if (!empty($matched_list)) {
                            $target_beneficiaries = $matched_list;
                        }
                    }

                    // Determine allocation category for this specific item
                    $is_item_all_shared = (stripos($user_req_for, 'All Beneficiaries') !== false || stripos($user_req_for, 'Shared Pool') !== false);
                    // "All Beneficiaries" means every Part A employee; without employees it falls back to the shared target
                    if ($is_item_all_shared && empty($real_employee_beneficiaries) && $has_dept_allocation) {
                        $is_item_all_shared = false;
                        $user_req_for = $dept_target_name . ' (Shared Asset)';
                    }
                    $is_item_dept = (!$is_item_all_shared && (
                        stripos($user_req_for, '(Shared') !== false 
                        || ($is_dept_req && empty($target_beneficiaries))
                        || (!empty($dept_target_name) && stripos($user_req_for, $dept_target_name) !== false && empty($target_beneficiaries))
                    ));

                    // 2. If user_req_for has employee text that wasn't in $beneficiaries, parse names and IDs directly
                    if (empty($target_beneficiaries) && !empty($user_req_for) && !$is_item_all_shared && !$is_item_dept) {
                        $parts = preg_split('/[,;\n]+/', $user_req_for);
                        $parsed_candidates = [];
                        foreach ($parts as $part) {
                            $part = trim($part);
                            if (empty($part)) continue;

                            $p_name = $part;
                            $p_id = '';
                            if (preg_match('/^(.*?)\s*\((\d+)\)$/', $part, $pm)) {
                                $p_name = trim($pm[1]);
                                $p_id = trim($pm[2]);
                            } elseif (preg_match('/\b(\d{3,10})\b/', $part, $pm)) {
                                $p_id = trim($pm[1]);
                                $p_name = trim(str_replace($pm[0], '', $part));
                            }

                            $p_desig = '';
                            $p_dept = '';
                            $p_sec = '';
                            if (!empty($p_id) && !in_array(strtoupper($p_id), ['DEPT', 'SHARED'])) {
                                try {
                                    $e_stmt = $pdo->prepare("SELECT name, designation, department, section FROM employee_info WHERE emp_id = ? LIMIT 1");
                                    $e_stmt->execute([$p_id]);
                                    $e_info = $e_stmt->fetch(PDO::FETCH_ASSOC);
                                    if ($e_info) {
                                        if (empty($p_name) && !empty($e_info['name'])) {
                                            $p_name = $e_info['name'];
                                        }
                                        $p_desig = $e_info['designation'] ?? '';
                                        $p_dept = $e_info['department'] ?? '';
                                        $p_sec = $e_info['section'] ?? '';
                                    }
                                } catch (Exception $e) {}
                            }

                            if (!empty($p_id) || !empty($p_name)) {
                                $parsed_candidates[] = [
                                    'beneficiary_name' => !empty($p_name) ? $p_name : ($p_id ? "ID: $p_id" : $part),
                                    'beneficiary_emp_id' => $p_id,
                                    'beneficiary_designation' => $p_desig,
                                    'beneficiary_dept' => $p_dept,
                                    'beneficiary_section' => $p_sec
                                ];
                            }
                        }
                        if (!empty($parsed_candidates)) {
                            $target_beneficiaries = $parsed_candidates;
                        }
                    }

                    // 3. Fallback mapping if still empty and this item is NOT department or all-shared
                    if (empty($target_beneficiaries) && !empty($real_employee_beneficiaries) && !$is_item_dept && !$is_item_all_shared) {
                        if (count($items) === 1) {
                            $target_beneficiaries = $real_employee_beneficiaries;
                        } elseif (isset($real_employee_beneficiaries[$idx])) {
                            $target_beneficiaries = [$real_employee_beneficiaries[$idx]];
                        } else {
                            $target_beneficiaries = $real_employee_beneficiaries;
                        }
                    }
            ?>
            <tr>
                <td style="font-weight: 700;"><?= $sl++ ?></td>
                <td style="text-align: left; font-weight: 700;">
                    <?= htmlspecialchars($item['item_name'] ?? '') ?>
                    <?php if (!empty($item['specification'])): ?>
                        <br><span style="font-weight: 400; font-size: 11px; color: #333;"><?= htmlspecialchars($item['specification']) ?></span>
                    <?php endif; ?>
                </td>
                <td style="font-weight: 700;"><?= htmlspecialchars($item['quantity'] ?? '1') ?></td>
                <td style="text-align: left; vertical-align: top;">
                    <?php if ($is_item_all_shared): ?>
                        <div class="user-req-card">
                            <?php foreach ($real_employee_beneficiaries as $ab_idx => $ab): ?>
                                <div class="user-req-row">
                                    <span class="user-req-label"><?= $ab_idx + 1 ?>.</span>
                                    <span class="user-req-val">
                                        <?= htmlspecialchars($ab['beneficiary_name'] ?? '') ?>
                                        <?php if (!empty($ab['beneficiary_emp_id'])): ?>(<?= htmlspecialchars($ab['beneficiary_emp_id']) ?>)<?php endif; ?>
                                        <?php if (!empty($ab['beneficiary_designation'])): ?> – <?= htmlspecialchars($ab['beneficiary_designation']) ?><?php endif; ?>
                                        <?php if (!empty($ab['beneficiary_dept'])): ?><br><span class="user-req-label">Department:</span> <?= htmlspecialchars($ab['beneficiary_dept']) ?><?php endif; ?>
                                        <?php if (!empty($ab['beneficiary_section'])): ?><br><span class="user-req-label">Section:</span> <?= htmlspecialchars($ab['beneficiary_section']) ?><?php endif; ?>
                                    </span>
                                </div>
                            <?php endforeach; ?>
                        </div>
                    <?php elseif ($is_item_dept): ?>
                        <div class="user-req-card">
                            <?php 
                            $loc_sec_display = '';
                            if (!empty($loc_sec_display)): 
                            ?>
                                <div class="user-req-row">
                                    <span class="user-req-label">Section/Loc:</span>
                                    <span class="user-req-val"><?= htmlspecialchars($loc_sec_display) ?></span>
                                </div>
                            <?php endif; ?>
                            <?php if (!empty($item['required_for']) && stripos($item['required_for'], $dept_target_name) === false): ?>
                                <div class="user-req-row">
                                    <span class="user-req-label">Required for:</span>
                                    <span class="user-req-val"><?= htmlspecialchars(str_replace(['Whole Head Office', 'Whole Office (HO)'], 'Head Office All', preg_replace('/\s*\(Shared Asset\)/i', '', $item['required_for']))) ?></span>
                                </div>
                            <?php elseif (!empty($item['required_for'])): ?>
                                <div class="user-req-row">
                                    <span class="user-req-label">Allocation:</span>
                                    <span class="user-req-val"><?= htmlspecialchars(str_replace(['Whole Head Office', 'Whole Office (HO)'], 'Head Office All', preg_replace('/\s*\(Shared Asset\)/i', '', $item['required_for']))) ?></span>
                                </div>
                            <?php endif; ?>
                            <?php if ($custodian_text !== ''): ?>
                                <div class="user-req-row">
                                    <span class="user-req-label">Custodian:</span>
                                    <span class="user-req-val"><?= htmlspecialchars($custodian_text) ?></span>
                                </div>
                            <?php endif; ?>
                        </div>
                    <?php elseif (!empty($target_beneficiaries)): ?>
                        <?php foreach ($target_beneficiaries as $b_sub_idx => $b): 
                            $b_name = $b['beneficiary_name'] ?? '';
                            $b_id = $b['beneficiary_emp_id'] ?? '';
                            $b_desig = $b['beneficiary_designation'] ?? '';
                            $b_dept = $b['beneficiary_dept'] ?? '';
                            if (!empty($b['beneficiary_section'])) {
                                $b_dept = !empty($b_dept) ? ($b_dept . ' / ' . $b['beneficiary_section']) : $b['beneficiary_section'];
                            }
                        ?>
                            <div class="user-req-card">
                                <?php if ($b_sub_idx > 0): ?>
                                    <div class="user-req-divider"></div>
                                <?php endif; ?>
                                
                                <div class="user-req-name"><?= htmlspecialchars($b_name) ?></div>
                                
                                <?php if (!empty($b_dept)): ?>
                                    <div class="user-req-row">
                                        <span class="user-req-label">Dept/Sec:</span>
                                        <span class="user-req-val"><?= htmlspecialchars($b_dept) ?></span>
                                    </div>
                                <?php endif; ?>
                                
                                <?php if (!empty($b_desig)): ?>
                                    <div class="user-req-row">
                                        <span class="user-req-label">Designation:</span>
                                        <span class="user-req-val"><?= htmlspecialchars($b_desig) ?></span>
                                    </div>
                                <?php endif; ?>
                                
                                <?php if (!empty($b_id) && !in_array(strtoupper($b_id), ['DEPT', 'SHARED'])): ?>
                                    <div class="user-req-row">
                                        <span class="user-req-label">Employee ID:</span>
                                        <span class="user-req-val"><?= htmlspecialchars($b_id) ?></span>
                                    </div>
                                <?php endif; ?>
                            </div>
                        <?php endforeach; ?>
                    <?php elseif (!empty($user_req_for)): ?>
                        <div class="user-req-card">
                            <div class="user-req-name"><?= htmlspecialchars($user_req_for) ?></div>
                        </div>
                    <?php else: ?>
                        <span style="color: #666;">—</span>
                    <?php endif; ?>
                </td>
                <td style="text-align: left;"><?= nl2br(htmlspecialchars($item['purpose_reason'] ?? '')) ?></td>
                <td><?= htmlspecialchars($item['product_status'] ?? 'New') ?></td>
                <td><?= htmlspecialchars($item['company_name'] ?? '') ?></td>
            </tr>
            <?php 
                endforeach; 
            else: 
            ?>
            <tr><td colspan="7" class="text-muted p-3">No items found for this requisition.</td></tr>
            <?php endif; ?>
        </tbody>
    </table>

    <!-- Signature Section -->
    <div class="signatures-wrapper">
        <div class="sig-box"><div class="sig-line">Prepared By</div></div>
        <div class="sig-box"><div class="sig-line">Head of IT/Manager</div></div>
        <div class="sig-box"><div class="sig-line">Executive Director</div></div>
        <div class="sig-box"><div class="sig-line">Director</div></div>
    </div>
</div>

<script src="https://code.jquery.com/jquery-3.6.0.min.js"></script>
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0-alpha3/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>
