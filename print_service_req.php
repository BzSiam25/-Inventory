<?php
if (session_status() === PHP_SESSION_NONE) session_start();
if (empty($_SESSION['logged_in'])) { require_once __DIR__ . '/login_required.php'; inventory_login_required(); }
require_once __DIR__ . '/config.php';
require_once __DIR__ . '/service_requisition_helper.php';
ensure_service_requisition_schema($pdo);
try { $request = get_service_requisition($pdo, trim((string) ($_GET['req_id'] ?? ''))); }
catch (RuntimeException $error) { http_response_code(404); exit('Service requisition unavailable or access denied.'); }
$h = static fn($value) => htmlspecialchars((string) ($value ?? ''), ENT_QUOTES, 'UTF-8');

$beneficiaries = [];
foreach ($request['items'] as $item) {
    $key = implode('|', [$item['beneficiary_emp_id'], $item['user_required_for'], $item['beneficiary_designation'], $item['beneficiary_department'], $item['beneficiary_section']]);
    $beneficiaries[$key] = $item;
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width,initial-scale=1">
    <title>Print Service Requisition — <?= $h($request['requisition_id']) ?></title>
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0-alpha3/dist/css/bootstrap.min.css">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.7.2/css/all.min.css">
    <link rel="stylesheet" href="css/service_requisition_print.css?v=20261112-1">
</head>
<body>
<div class="container text-center mt-3 mb-2 no-print service-print-actions">
    <button type="button" onclick="window.print()" class="btn btn-dark px-4 py-2 fw-bold shadow-sm"><i class="fas fa-print me-2"></i> Print Requisition</button>
    <?php if (can_edit_service_requisition($request)): ?>
        <a href="service_requisition.php?req_id=<?= urlencode($request['requisition_id']) ?>" class="btn btn-primary px-4 py-2 fw-bold shadow-sm"><i class="fas fa-edit me-2"></i> Edit</a>
    <?php endif; ?>
    <a href="service_requisition.php?company=<?= urlencode($request['company_code']) ?>" class="btn btn-secondary px-4 py-2 fw-bold shadow-sm"><i class="fas fa-arrow-left me-2"></i> Back to Form</a>
    <a href="requisition_history.php" class="btn btn-outline-primary px-4 py-2 fw-bold">Requisition History</a>
</div>
<main class="print-container">
    <table class="header-table"><tr>
        <td style="width:25%"></td>
        <td style="width:50%;text-align:center"><h1 class="company-header-title">Purbani Group</h1><div class="company-header-req-id"><?= $h($request['requisition_id']) ?></div></td>
        <td style="width:25%;text-align:right"><img src="img/logo_purbani.png" alt="Purbani Logo" class="company-header-logo"></td>
    </tr></table>
    <div class="form-main-title">Service Requisition Form</div>

    <div class="section-header">SECTION 1 – Requester Details</div>
    <table class="form-table"><tbody>
        <tr><td class="lbl-col" style="width:18%">Requisition Date</td><td class="val-col" style="width:32%"><?= $h($request['req_date']) ?></td><td class="lbl-col" style="width:18%">Department / Section</td><td class="val-col" style="width:32%"><?= $h(implode(' / ',array_filter([$request['department'],$request['section']]))) ?></td></tr>
        <tr><td class="lbl-col">Requested By</td><td class="val-col fw-bold"><?= $h($request['requested_by']) ?></td><td class="lbl-col">Designation</td><td class="val-col"><?= $h($request['designation']) ?></td></tr>
        <tr><td class="lbl-col">Employee ID</td><td class="val-col fw-bold"><?= $h($request['emp_id'] ?: '—') ?></td><td class="lbl-col">Join Date</td><td class="val-col"><?= $h($request['emp_join_date'] ?: '—') ?></td></tr>
        <tr><td class="lbl-col">Required Type</td><td class="val-col"><?= $h($request['required_type'].($request['required_type']==='Others'?' — '.$request['other_type']:'')) ?></td><td class="lbl-col">Employee Status</td><td class="val-col"><?= $h($request['emp_status']) ?></td></tr>
    </tbody></table>

    <div class="section-header hide-on-print">SECTION 2 – Beneficiary Details (Total: <?= count($beneficiaries) ?>)</div>
    <table class="b-table text-center hide-on-print">
        <thead><tr><th style="width:5%">SL</th><th style="width:13%">Employee ID</th><th style="width:25%">Beneficiary Name</th><th style="width:19%">Designation</th><th style="width:23%">Department</th><th style="width:15%">Section</th></tr></thead>
        <tbody><?php $beneficiaryIndex=0; foreach($beneficiaries as $beneficiary): ?><tr>
            <td class="fw-bold"><?= ++$beneficiaryIndex ?></td><td class="fw-bold"><?= $h($beneficiary['beneficiary_emp_id']) ?></td>
            <td class="fw-bold service-print-text"><?= $h($beneficiary['user_required_for']) ?></td><td class="service-print-text"><?= $h($beneficiary['beneficiary_designation']) ?></td>
            <td class="service-print-text"><?= $h($beneficiary['beneficiary_department']) ?></td><td class="service-print-text"><?= $h($beneficiary['beneficiary_section']) ?></td>
        </tr><?php endforeach; ?></tbody>
    </table>

    <div class="section-header"><span class="d-none d-print-inline">SECTION 2 – </span><span class="d-print-none">SECTION 3 – </span>Requisition Details</div>
    <table class="b-table text-center">
        <colgroup><col style="width:4%"><col style="width:25%"><col style="width:8%"><col style="width:28%"><col style="width:15%"><col style="width:12%"><col style="width:8%"></colgroup>
        <thead><tr><th>Sl.<br>No.</th><th>Item Name</th><th>Quantity</th><th>User / Required for</th><th>Purpose / Reason</th><th>New or<br>Replacement</th><th>Company</th></tr></thead>
        <tbody><?php foreach($request['items'] as $index=>$item): ?><tr>
            <td class="fw-bold"><?= $index+1 ?></td>
            <td class="service-print-text"><strong><?= $h($item['item_name']) ?></strong>
                <?php if($item['asset_name'] || $item['purbani_serial'] || $item['hardware_serial']): ?><div class="service-print-asset">
                    <?php if($item['asset_name'] && $item['asset_name']!==$item['item_name']): ?><?= $h($item['asset_name']) ?><br><?php endif; ?>
                    <?php if($item['purbani_serial']): ?>Asset tag — <?= $h($item['purbani_serial']) ?><br><?php endif; ?>
                    <?php if($item['hardware_serial']): ?>Hardware S/N — <?= $h($item['hardware_serial']) ?><?php endif; ?>
                </div><?php endif; ?>
            </td>
            <td class="fw-bold"><?= (int)$item['quantity'] ?></td>
            <td class="service-print-text"><div class="user-req-card"><div class="service-print-name"><?= $h($item['user_required_for']) ?></div>
                <?php if($item['beneficiary_emp_id']): ?><span class="service-print-user-field">ID — <?= $h($item['beneficiary_emp_id']) ?></span><?php endif; ?>
                <?php foreach(['beneficiary_designation'=>'Designation','beneficiary_department'=>'Department','beneficiary_section'=>'Section'] as $key=>$label): if(!empty($item[$key])): ?><span class="service-print-user-field"><?= $label ?> — <?= $h($item[$key]) ?></span><?php endif; endforeach; ?>
            </div></td>
            <td class="service-print-text"><?= nl2br($h($item['purpose_reason'])) ?></td><td><?= $h($item['request_status']) ?></td><td><?= $h($request['company_code']) ?></td>
        </tr><?php endforeach; ?></tbody>
    </table>
    <?php if ($request['receipts']): ?>
    <section class="hide-on-print">
        <div class="section-header">Service Return Records</div>
        <table class="b-table text-center"><thead><tr><th>Received Date</th><th>Item</th><th>Quantity</th><th>Signed Gate Pass</th><th>Received By</th></tr></thead><tbody>
        <?php foreach ($request['receipts'] as $receipt): ?><tr>
            <td><?= $h($receipt['received_date']) ?></td><td class="service-print-text"><?= $h($receipt['item_name']) ?></td><td><?= (int)$receipt['quantity'] ?></td>
            <td><?php foreach ($receipt['documents'] as $document): ?><a href="<?= $h($document['payment_slip_path']) ?>" target="_blank" rel="noopener">View Gate Pass</a><?php endforeach; ?></td><td><?= $h($receipt['received_by']) ?></td>
        </tr><?php endforeach; ?></tbody></table>
    </section>
    <?php endif; ?>
    <div class="signatures-wrapper">
        <?php foreach(['Sr. Officer - IT','Head of IT/Manager-IT','Sr. DGM (Acc. & Fin)','Director'] as $signature): ?><div class="sig-box"><div class="sig-line"><?= htmlspecialchars($signature, ENT_QUOTES, 'UTF-8') ?></div></div><?php endforeach; ?>
    </div>
</main>
</body></html>
