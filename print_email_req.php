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
    <link rel="stylesheet" href="css/print_template.css">
    <style>
        .b-table {
            width: 100%;
            border-collapse: collapse;
            margin-top: 5px;
        }
        .b-table th, .b-table td {
            border: 1px solid #000;
            padding: 6px 8px;
            font-size: 13px;
        }
        .b-table th {
            background-color: #f2f2f2;
            font-weight: bold;
            text-align: center;
        }
    </style>
</head>
<body>

<div class="container text-center mt-4 mb-2 no-print">
    <button onclick="window.print()" class="btn btn-dark px-4 py-2 fw-bold shadow-sm"><i class="fas fa-print me-2"></i> Print Requisition</button>
    <a href="edit_email_req.php?req_id=<?= urlencode($req_id) ?>" class="btn btn-primary px-4 py-2 ms-2 fw-bold shadow-sm"><i class="fas fa-edit me-2"></i> Edit</a>
    <a href="email_requisition.php" class="btn btn-secondary px-4 py-2 ms-2 fw-bold shadow-sm"><i class="fas fa-arrow-left me-2"></i> Back to Form</a>
</div>

<div class="print-container">
    <table style="width: 100%; border-collapse: collapse; border: none; margin-bottom: 20px; margin-top: 10px;">
    <tr>
    <td style="width: 25%; border: none;"></td>
    <td style="width: 50%; text-align: center; border: none; vertical-align: middle;">
    <h1 style="font-weight: 900; font-size: 42px; margin: 0; padding: 0; color: #000; font-family: 'Arial Black', Arial, sans-serif; letter-spacing: -1px;">Purbani Group</h1>
    <h3 style="font-size: 17px; font-weight: bold; text-decoration: underline; margin-top: 0px; color: #000; margin-bottom: 0;"><?= htmlspecialchars($row['requisition_id']) ?></h3>
    </td>
    <td style="width: 25%; text-align: right; border: none; vertical-align: middle;">
    <img src="img/logo_purbani.png" alt="Purbani Logo" style="max-width: 170px; height: auto;">
    </td>
    </tr>
    </table>

    <!-- Section 1 – Requester Details -->
    <div class="section-title">SECTION 1 Requester Details</div>
    <table>
        <tr>
            <td class="td-label" width="18%">Requisition Date</td>
            <td class="td-value" width="32%"><?= htmlspecialchars($row['req_date'] ?? '') ?></td>
            <td class="td-label" width="18%">Requester ID</td>
            <td class="td-value" width="32%"><?= htmlspecialchars($row['emp_id'] ?? '') ?></td>
        </tr>
        <tr>
            <td class="td-label">Requested User Name</td>
            <td class="td-value fw-bold"><?= htmlspecialchars($row['requested_by'] ?? '') ?></td>
            <td class="td-label">Designation</td>
            <td class="td-value"><?= htmlspecialchars($row['designation'] ?? '') ?></td>
        </tr>
        <tr>
            <td class="td-label">Department</td>
            <td class="td-value"><?= htmlspecialchars($row['dept'] ?? '') ?></td>
            <td class="td-label">Section</td>
            <td class="td-value"><?= htmlspecialchars($row['section'] ?? '') ?></td>
        </tr>
    </table>

    <!-- Section 2 – Beneficiary Details -->
    <div class="section-title" style="margin-top: 15px;">SECTION 2 Beneficiary Details (Total: <?= count($beneficiaries) ?>)</div>
    <table class="b-table text-center">
        <thead>
            <tr>
                <th width="5%">SL</th>
                <th width="14%">Employee ID</th>
                <th width="23%">Beneficiary Name</th>
                <th width="18%">Designation</th>
                <th width="16%">Department</th>
                <th width="12%">Section</th>
                <th width="6%">Status</th>
                <th width="6%">Joining Date</th>
            </tr>
        </thead>
        <tbody>
            <?php foreach ($beneficiaries as $b_idx => $b): ?>
            <tr>
                <td><?= $b_idx + 1 ?></td>
                <td class="fw-bold"><?= htmlspecialchars($b['beneficiary_emp_id'] ?? '') ?></td>
                <td class="fw-bold text-start"><?= htmlspecialchars($b['beneficiary_name'] ?? '') ?></td>
                <td><?= htmlspecialchars($b['beneficiary_designation'] ?? '') ?></td>
                <td><?= htmlspecialchars($b['beneficiary_dept'] ?? '') ?></td>
                <td><?= htmlspecialchars($b['beneficiary_section'] ?? '') ?></td>
                <td><?= htmlspecialchars($b['employee_status'] ?? 'New') ?></td>
                <td><?= htmlspecialchars($b['employee_join_date'] ?? '') ?></td>
            </tr>
            <?php endforeach; ?>
        </tbody>
    </table>

    <!-- Section 3 – Email Requisition Details -->
    <div class="section-title" style="margin-top: 15px;">SECTION 3 Email Requisition Details (Total: <?= count($email_items) ?>)</div>
    <?php if (count($email_items) > 1): ?>
    <table class="b-table text-center">
        <thead>
            <tr>
                <th width="5%">SL</th>
                <th width="30%">Suggested Email Address</th>
                <th width="32%">Access / Group Requirements</th>
                <th width="33%">Justification / Reason</th>
            </tr>
        </thead>
        <tbody>
            <?php foreach ($email_items as $e_idx => $e_item): ?>
            <tr>
                <td><?= $e_idx + 1 ?></td>
                <td class="fw-bold text-start"><?= htmlspecialchars($e_item['suggested_email'] ?? '') ?><?php if (!empty($e_item['suggested_email']) && strpos($e_item['suggested_email'], '@') === false) echo '@purbanigroup.com'; ?></td>
                <td class="text-start"><?= nl2br(htmlspecialchars($e_item['group_access'] ?? '—')) ?></td>
                <td class="text-start"><?= nl2br(htmlspecialchars($e_item['justification'] ?? '—')) ?></td>
            </tr>
            <?php endforeach; ?>
        </tbody>
    </table>
    <?php else: 
        $single_item = !empty($email_items) ? $email_items[0] : $row;
    ?>
    <table>
        <tr>
            <td class="td-label" style="width: 30%;">Suggested Email</td>
            <td class="td-value fw-bold"><?= htmlspecialchars($single_item['suggested_email'] ?? '') ?><?php if (!empty($single_item['suggested_email']) && strpos($single_item['suggested_email'], '@') === false) echo '@purbanigroup.com'; ?></td>
        </tr>
        <tr>
            <td class="td-label">Group Access</td>
            <td class="td-value"><?= nl2br(htmlspecialchars($single_item['group_access'] ?? '')) ?></td>
        </tr>
        <tr>
            <td class="td-label">Justification / Reason</td>
            <td class="td-value"><?= nl2br(htmlspecialchars($single_item['justification'] ?? '')) ?></td>
        </tr>
    </table>
    <?php endif; ?>

    <div class="signatures">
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
