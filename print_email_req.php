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
            margin: 20px auto;
            padding: 30px 35px;
            box-shadow: 0 0 15px rgba(0,0,0,0.1);
            box-sizing: border-box;
            min-height: 290mm;
            display: flex;
            flex-direction: column;
        }

        .header-table { width: 100% !important; border-collapse: collapse !important; margin-bottom: 20px !important; border: none !important; }
        .header-table td { border: none !important; padding: 0 !important; vertical-align: middle !important; }

        .form-main-title {
            font-size: 20px;
            font-weight: 800;
            text-align: center;
            text-transform: uppercase;
            letter-spacing: 0.5px;
            margin-bottom: 20px;
            color: #000;
        }

        .section-header {
            background-color: #f1f5f9;
            font-weight: 800;
            font-size: 14px;
            padding: 8px 12px;
            border: 1px solid #000 !important;
            border-bottom: none !important;
            text-transform: uppercase;
            letter-spacing: 0.5px;
            margin-top: 15px;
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
            margin-bottom: 5px !important;
            margin-top: 0 !important;
            table-layout: fixed !important;
        }
        .form-table td, .form-table th,
        .b-table td, .b-table th {
            border: none !important;
            border-right: 1px solid #000 !important;
            border-bottom: 1px solid #000 !important;
            background-clip: padding-box !important;
            padding: 7px 10px;
            font-size: 12.5px;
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
            font-size: 11.5px;
            font-weight: 800;
            text-align: center;
            line-height: 1.25;
        }
        .b-table td {
            padding: 6px 6px;
            font-size: 11.5px;
            vertical-align: middle;
            word-wrap: break-word;
            overflow-wrap: break-word;
            white-space: normal;
            line-height: 1.3;
        }

        /* Signatures Section */
        .signatures-wrapper, .signatures {
            margin-top: auto !important;
            display: flex;
            justify-content: space-between;
            padding-top: 40px;
            page-break-inside: avoid;
        }
        .sig-box {
            text-align: center;
            width: 22%;
        }
        .sig-line {
            border-top: 1px solid #000;
            padding-top: 6px;
            font-weight: 700;
            font-size: 12px;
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
                padding: 12mm 15mm 12mm 15mm !important;
                box-sizing: border-box !important;
            }
            .print-container {
                box-shadow: none !important;
                margin: 0 !important;
                width: 100% !important;
                max-width: 100% !important;
                padding: 0 !important;
                min-height: calc(297mm - 24mm) !important;
                display: flex !important;
                flex-direction: column !important;
                justify-content: flex-start !important;
            }
            .no-print { display: none !important; }
            .hide-on-print { display: none !important; }

            .section-header {
                border: 1px solid #000 !important;
                border-bottom: none !important;
                margin-bottom: 0 !important;
                margin-top: 15px !important;
            }
            
            table.form-table, table.b-table {
                border-collapse: separate !important;
                border-spacing: 0 !important;
                border-top: 1px solid #000 !important;
                border-left: 1px solid #000 !important;
                border-right: none !important;
                border-bottom: none !important;
                margin-bottom: 5px !important;
                width: 100% !important;
                table-layout: fixed !important;
            }
            
            .form-table th, .form-table td,
            .b-table th, .b-table td {
                border: none !important;
                border-right: 1px solid #000 !important;
                border-bottom: 1px solid #000 !important;
                background-clip: padding-box !important;
            }

            thead { display: table-header-group; }
            tr { page-break-inside: avoid; }
            .signatures-wrapper, .signatures {
                margin-top: auto !important;
                padding-top: 25px !important;
                page-break-inside: avoid !important;
            }
        }
    </style>
</head>
<body>

<div class="container text-center mt-4 mb-3 no-print">
    <button onclick="window.print()" class="btn btn-dark px-4 py-2 fw-bold shadow-sm"><i class="fas fa-print me-2"></i> Print Requisition</button>
    <a href="edit_email_req.php?req_id=<?= urlencode($req_id) ?>" class="btn btn-primary px-4 py-2 ms-2 fw-bold shadow-sm"><i class="fas fa-edit me-2"></i> Edit</a>
    <a href="email_requisition.php" class="btn btn-secondary px-4 py-2 ms-2 fw-bold shadow-sm"><i class="fas fa-arrow-left me-2"></i> Back to Form</a>
</div>

<div class="print-container">
    <!-- Company Header -->
    <table class="header-table">
        <tr>
            <td style="width: 25%;"></td>
            <td style="width: 50%; text-align: center;">
                <h1 style="font-weight: 900; font-size: 38px; margin: 0; padding: 0; color: #000; font-family: 'Arial Black', Arial, sans-serif; letter-spacing: -1px;">Purbani Group</h1>
                <div style="font-size: 14px; font-weight: 800; text-decoration: underline; margin-top: 2px; color: #000;"><?= htmlspecialchars($row['requisition_id']) ?></div>
            </td>
            <td style="width: 25%; text-align: right;">
                <img src="img/logo_purbani.png" alt="Purbani Logo" style="max-width: 170px; height: auto;">
            </td>
        </tr>
    </table>

    <div class="form-main-title">Email ID Requisition Form</div>

    <!-- SECTION 1 – Requester Details -->
    <div class="section-header">SECTION 1 – Requester Details</div>
    <table class="form-table">
        <tr>
            <td class="lbl-col" style="width: 18%;">Requisition Date</td>
            <td class="val-col" style="width: 32%;"><?= htmlspecialchars($row['req_date'] ?? '') ?></td>
            <td class="lbl-col" style="width: 18%;">Requester ID</td>
            <td class="val-col" style="width: 32%; font-weight: 700;"><?= htmlspecialchars($row['emp_id'] ?? '') ?></td>
        </tr>
        <tr>
            <td class="lbl-col">Requested User</td>
            <td class="val-col" style="font-weight: 700;"><?= htmlspecialchars($row['requested_by'] ?? '') ?></td>
            <td class="lbl-col">Designation</td>
            <td class="val-col"><?= htmlspecialchars($row['designation'] ?? '') ?></td>
        </tr>
        <tr>
            <td class="lbl-col">Department</td>
            <td class="val-col"><?= htmlspecialchars($row['dept'] ?? '') ?></td>
            <td class="lbl-col">Section</td>
            <td class="val-col"><?= htmlspecialchars($row['section'] ?? '') ?></td>
        </tr>
    </table>

    <!-- SECTION 2 – Beneficiary Details -->
    <div class="section-header" style="margin-top: 15px;">SECTION 2 – Beneficiary Details (Total: <?= count($beneficiaries) ?>)</div>
    <table class="b-table text-center">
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

    <!-- SECTION 3 – Email Requisition Details -->
    <div class="section-header" style="margin-top: 15px;">SECTION 3 – Email Requisition Details (Total: <?= count($email_items) ?>)</div>
    <?php if (count($email_items) > 1): ?>
    <table class="b-table text-center">
        <thead>
            <tr>
                <th style="width: 5%;">SL</th>
                <th style="width: 30%;">Suggested Email Address</th>
                <th style="width: 32%;">Access / Group Requirements</th>
                <th style="width: 33%;">Justification / Reason</th>
            </tr>
        </thead>
        <tbody>
            <?php foreach ($email_items as $e_idx => $e_item): ?>
            <tr>
                <td style="font-weight: 700;"><?= $e_idx + 1 ?></td>
                <td style="font-weight: 700; text-align: left;"><?= htmlspecialchars($e_item['suggested_email'] ?? '') ?><?php if (!empty($e_item['suggested_email']) && strpos($e_item['suggested_email'], '@') === false) echo '@purbanigroup.com'; ?></td>
                <td style="text-align: left;"><?= nl2br(htmlspecialchars($e_item['group_access'] ?? '—')) ?></td>
                <td style="text-align: left;"><?= nl2br(htmlspecialchars($e_item['justification'] ?? '—')) ?></td>
            </tr>
            <?php endforeach; ?>
        </tbody>
    </table>
    <?php else: 
        $single_item = !empty($email_items) ? $email_items[0] : $row;
    ?>
    <table class="form-table">
        <tr>
            <td class="lbl-col" style="width: 25%;">Suggested Email</td>
            <td class="val-col" style="width: 75%; font-weight: 700;"><?= htmlspecialchars($single_item['suggested_email'] ?? '') ?><?php if (!empty($single_item['suggested_email']) && strpos($single_item['suggested_email'], '@') === false) echo '@purbanigroup.com'; ?></td>
        </tr>
        <tr>
            <td class="lbl-col">Group Access</td>
            <td class="val-col"><?= nl2br(htmlspecialchars($single_item['group_access'] ?? '—')) ?></td>
        </tr>
        <tr>
            <td class="lbl-col">Justification / Reason</td>
            <td class="val-col"><?= nl2br(htmlspecialchars($single_item['justification'] ?? '—')) ?></td>
        </tr>
    </table>
    <?php endif; ?>

    <div class="signatures-wrapper">
        <div class="sig-box"><div class="sig-line">Prepared By</div></div>
        <div class="sig-box"><div class="sig-line">Head of IT</div></div>
        <div class="sig-box"><div class="sig-line">Executive Director</div></div>
        <div class="sig-box"><div class="sig-line">Director</div></div>
    </div>
</div>

<script src="https://code.jquery.com/jquery-3.6.0.min.js"></script>
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0-alpha3/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>
