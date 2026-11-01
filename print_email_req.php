<?php
session_start();
if (!isset($_SESSION['logged_in']) || !$_SESSION['logged_in']) {
  header("Location: login.php");
  exit;
}
require 'config.php';
if (!isset($_GET['req_id'])) { die("Requisition ID missing!"); }
$req_id = $_GET['req_id'];

// Fetch from email_requisition
$sql = "SELECT * FROM email_requisition WHERE requisition_id = " . $pdo->quote($req_id);
$result = $pdo->query($sql);
if ($result->rowCount() == 0) { die("Requisition not found!"); }
$row = $result->fetch(PDO::FETCH_ASSOC);

$req_company = !empty($row['company_name']) ? $row['company_name'] : 'HO';
if (function_exists('check_company_access') && !check_company_access($req_company)) {
    die("<div style='padding:25px; margin:20px; font-family:system-ui,sans-serif; background:#fef2f2; border:1px solid #fecaca; border-radius:10px; color:#991b1b;'>
        <h4 style='margin:0 0 8px;'><i class='fas fa-shield-alt'></i> 403 Forbidden - Access Denied</h4>
        <p style='margin:0 0 12px; font-size:14px;'>You do not have permission to print or view requisitions belonging to <strong>" . htmlspecialchars($req_company) . "</strong>.</p>
        <a href='requisition_history.php' style='color:#2563eb; font-weight:600; text-decoration:none;'>&larr; Return to Requisition History</a>
    </div>");
}

// Fetch Beneficiaries from email_requisition_beneficiaries
$b_sql = "SELECT * FROM email_requisition_beneficiaries WHERE requisition_id = " . $pdo->quote($req_id) . " ORDER BY id ASC";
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

// Fetch Email Accounts from email_requisition_items
$items_sql = "SELECT * FROM email_requisition_items WHERE requisition_id = " . $pdo->quote($req_id) . " ORDER BY id ASC";
$items_result = $pdo->query($items_sql);
$email_items = $items_result ? $items_result->fetchAll(PDO::FETCH_ASSOC) : [];

if (empty($email_items) && !empty($row['suggested_email'])) {
    $email_items = [
        [
            'suggested_email' => $row['suggested_email'],
            'group_access' => $row['group_access'] ?? '',
            'justification' => $row['justification'] ?? ''
        ]
    ];
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Print Email Requisition - <?= htmlspecialchars($row['requisition_id'] ?? '') ?></title>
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
            min-height: 290mm;
            display: flex;
            flex-direction: column;
            justify-content: flex-start;
        }

        .header-table { width: 100% !important; border-collapse: collapse !important; margin-bottom: 6px !important; border: none !important; }
        .header-table td { border: none !important; padding: 0 !important; vertical-align: middle !important; }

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

        .form-table, .b-table {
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
        .b-table td, .b-table th {
            border: none !important;
            border-right: 1px solid #000 !important;
            border-bottom: 1px solid #000 !important;
            background-clip: padding-box !important;
            padding: 6px 9px;
            font-size: 12px;
            vertical-align: middle;
        }
        .lbl-col, .td-label {
            font-weight: 700;
            background-color: #f8fafc;
            color: #000;
            width: 18%;
        }
        .val-col, .td-value {
            font-weight: 500;
            color: #000;
        }

        /* Section 2 & 3 Tables */
        .b-table th {
            background-color: #f8fafc;
            padding: 6px 4px;
            font-size: 11px;
            font-weight: 800;
            text-align: center;
            line-height: 1.25;
        }
        .b-table td {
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
        .signatures-wrapper, .signatures {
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
                margin: 0 !important; /* Suppresses browser default header and footer */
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
            table.b-table {
                margin-bottom: 4px !important;
            }
            table.form-table, table.b-table {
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
            .b-table th, .b-table td {
                border: none !important;
                border-right: 1px solid #000 !important;
                border-bottom: 1px solid #000 !important;
                background-clip: padding-box !important;
                padding: 4px 6px !important;
            }

            thead { display: table-header-group; }
            tr { page-break-inside: avoid; }
            .signatures-wrapper, .signatures {
                margin-top: auto !important;
                padding-top: 20px !important;
                page-break-inside: avoid !important;
            }
        }
        .b-table td.mail-id-cell{white-space:nowrap!important;word-break:normal!important;overflow-wrap:normal!important;font-weight:700;text-align:left;font-size:10px!important}
        .mail-id-value{display:inline-block;white-space:nowrap;transform-origin:left center}
        .email-items-table thead th{font-size:9.5px!important;line-height:1.3!important;padding:5px 3px!important;white-space:normal!important;word-break:normal!important;overflow-wrap:normal!important;vertical-align:middle;text-align:center}
    </style>
</head>
<body>

<div class="container text-center mt-3 mb-2 no-print">
    <button onclick="window.print()" class="btn btn-dark px-4 py-2 fw-bold shadow-sm"><i class="fas fa-print me-2"></i> Print Requisition</button>
    <a href="email_requisition_progress.php?req_id=<?=urlencode($req_id)?>" class="btn btn-outline-primary px-4 py-2 ms-2 fw-bold">View Progress</a>
    <a href="edit_email_req.php?req_id=<?= urlencode($req_id) ?>" class="btn btn-primary px-4 py-2 ms-2 fw-bold shadow-sm"><i class="fas fa-edit me-2"></i> Edit</a>
    <a href="email_requisition.php" class="btn btn-secondary px-4 py-2 ms-2 fw-bold shadow-sm"><i class="fas fa-arrow-left me-2"></i> Back to Form</a>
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

    <div class="form-main-title">Email ID Requisition Form</div>

    <!-- SECTION 1 – Requester Details (Standardized Layout) -->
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
    <div class="section-header hide-on-print" style="margin-top: 10px;">SECTION 2 – Beneficiary Details (Total: <?= count($beneficiaries) ?>)</div>
    <table class="b-table text-center hide-on-print">
        <thead>
            <tr>
                <th style="width: 5%;">SL</th>
                <th style="width: 13%;">Employee ID</th>
                <th style="width: 20%;">Beneficiary Name</th>
                <th style="width: 16%;">Designation</th>
                <th style="width: 15%;">Department</th>
                <th style="width: 11%;">Section</th>
                <th style="width: 8%;">Status</th>
                <th style="width: 12%;">Joining Date</th>
            </tr>
        </thead>
        <tbody>
            <?php foreach ($beneficiaries as $b_idx => $b): ?>
            <tr>
                <td style="font-weight: 700;"><?= $b_idx + 1 ?></td>
                <td style="font-weight: 700;"><?= htmlspecialchars($b['beneficiary_emp_id'] ?? '') ?></td>
                <td style="font-weight: 700; text-align: left;"><?= htmlspecialchars($b['beneficiary_name'] ?? '') ?></td>
                <td style="text-align: left;"><?= htmlspecialchars($b['beneficiary_designation'] ?? '') ?></td>
                <td style="text-align: left;"><?= htmlspecialchars($b['beneficiary_dept'] ?? '') ?></td>
                <td style="text-align: left;"><?= htmlspecialchars($b['beneficiary_section'] ?? '') ?></td>
                <td><?= htmlspecialchars($b['employee_status'] ?? 'New') ?></td>
                <td><?= htmlspecialchars($b['employee_join_date'] ?? '') ?></td>
            </tr>
            <?php endforeach; ?>
        </tbody>
    </table>

    <!-- Requisition Details -->
    <div class="section-header" style="margin-top: 10px;"><span class="d-none d-print-inline">SECTION 2 – </span><span class="d-print-none">SECTION 3 – </span>Requisition Details</div>
    <table class="b-table text-center email-items-table">
        <thead>
            <tr>
                <th style="width: 4%;">Sl.<br>No.</th>
                <th style="width: 30%;">Mail ID</th>
                <th style="width: 8%;">Quantity</th>
                <th style="width: 24%;">User / Required for</th>
                <th style="width: 14%;">Purpose / Reason</th>
                <th style="width: 11%;">New or<br>Replacement</th>
                <th style="width: 9%;">Company</th>
            </tr>
        </thead>
        <tbody>
            <?php 
            if (!empty($email_items)):
                foreach ($email_items as $e_idx => $e_item): 
                    $suggested_email = trim($e_item['suggested_email'] ?? '');
                    if (!empty($suggested_email) && strpos($suggested_email, '@') === false) {
                        $suggested_email .= '@purbanigroup.com';
                    }
                    
                    $target_b = [];
                    if (count($beneficiaries) == 1) {
                        $target_b = [$beneficiaries[0]];
                    } elseif (count($email_items) === 1 && !empty($beneficiaries)) {
                        // Single email item covers all added beneficiaries
                        $target_b = $beneficiaries;
                    } elseif (isset($beneficiaries[$e_idx])) {
                        $target_b = [$beneficiaries[$e_idx]];
                    } else {
                        $target_b = $beneficiaries;
                    }

                    // Beneficiary status (New or Replacement)
                    $b_status = !empty($target_b[0]['employee_status']) 
                        ? $target_b[0]['employee_status'] 
                        : ($row['emp_status'] ?? 'New');

                    // Company
                    $b_company = !empty($row['company_name']) ? $row['company_name'] : 'HO';
            ?>
            <tr>
                <td style="font-weight: 700;"><?= $e_idx + 1 ?></td>
                <td class="mail-id-cell">
                    <span class="mail-id-value"><?= htmlspecialchars($suggested_email) ?></span>
                </td>
                <td style="font-weight: 700;">1</td>
                <td style="text-align: left; vertical-align: top;">
                    <?php if (!empty($target_b)): ?>
                        <?php foreach ($target_b as $b_sub_idx => $b): 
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
                                
                                <?php if (!empty($b_id)): ?>
                                    <div class="user-req-row">
                                        <span class="user-req-label">Employee ID:</span>
                                        <span class="user-req-val"><?= htmlspecialchars($b_id) ?></span>
                                    </div>
                                <?php endif; ?>
                            </div>
                        <?php endforeach; ?>
                    <?php else: ?>
                        <span style="color: #666;">—</span>
                    <?php endif; ?>
                </td>
                <td style="text-align: left;"><?= nl2br(htmlspecialchars($e_item['justification'] ?? $row['justification'] ?? '—')) ?></td>
                <td><?= htmlspecialchars($b_status) ?></td>
                <td><?= htmlspecialchars($b_company) ?></td>
            </tr>
            <?php 
                endforeach;
            else:
            ?>
            <tr><td colspan="7" class="text-muted p-3">No email items found for this requisition.</td></tr>
            <?php endif; ?>
        </tbody>
    </table>

    <div class="signatures-wrapper">
        <div class="sig-box"><div class="sig-line">Prepared By</div></div>
        <div class="sig-box"><div class="sig-line">Head of IT/Manager</div></div>
        <div class="sig-box"><div class="sig-line">Executive Director</div></div>
        <div class="sig-box"><div class="sig-line">Director</div></div>
    </div>
</div>

<script src="https://code.jquery.com/jquery-3.6.0.min.js"></script>
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0-alpha3/dist/js/bootstrap.bundle.min.js"></script>
<script>
(function(){
 function fitMailIds(){document.querySelectorAll('.mail-id-value').forEach(span=>{
    span.style.transform='';span.style.fontSize='';
    const cell=span.parentElement,style=getComputedStyle(cell),available=cell.clientWidth-parseFloat(style.paddingLeft)-parseFloat(style.paddingRight);
    if(available>0&&span.getBoundingClientRect().width>available){
      const base=parseFloat(getComputedStyle(span).fontSize),natural=span.getBoundingClientRect().width;
      span.style.fontSize=Math.max(8,base*available/natural)+'px';
      const width=span.getBoundingClientRect().width;if(width>available)span.style.transform='scaleX('+(available/width)+')';
    }
 });}
 if(document.fonts)document.fonts.ready.then(fitMailIds);else fitMailIds();
 window.addEventListener('resize',fitMailIds);window.addEventListener('beforeprint',fitMailIds);window.addEventListener('afterprint',fitMailIds);
})();
</script>
</body>
</html>
