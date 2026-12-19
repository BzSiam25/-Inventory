<?php
session_start();
if (!isset($_SESSION['logged_in']) || !$_SESSION['logged_in']) {
  require_once __DIR__ . '/login_required.php';
  inventory_login_required();
}
require 'config.php';

// --- SMART ROUTER FOR NEW PRINT PAGES ---
if (isset($_GET['type']) && isset($_GET['id'])) {
    $id = $_GET['id'];
    if ($_GET['type'] == 'email') {
        $req_id = is_numeric($id) ? "HO-Email-" . $id : $id;
        header("Location: print_email_req.php?req_id=" . urlencode($req_id));
        exit;
    } elseif ($_GET['type'] == 'product') {
        $req_id = is_numeric($id) ? "HO-Requisition-" . $id : $id;
        header("Location: print_product_req.php?req_id=" . urlencode($req_id));
        exit;
    }
}
// ----------------------------------------

$type = $_GET['type'] ?? '';
$id = $_GET['id'] ?? 0;

if (!$type || !$id) die("Invalid request.");

$data = null;
if ($type === 'product') {
    $stmt = $pdo->prepare("SELECT r.*, e.name, e.designation, e.department, e.company FROM product_requisition r JOIN employee_info e ON r.emp_id = e.emp_id WHERE r.id = ?");
    $stmt->execute([$id]);
    $data = $stmt->fetch(PDO::FETCH_ASSOC);
    $title = "Product Requisition Form";
} elseif ($type === 'email') {
    $stmt = $pdo->prepare("SELECT r.*, e.name, e.designation, e.department, e.company FROM email_requisition r JOIN employee_info e ON r.emp_id = e.emp_id WHERE r.id = ?");
    $stmt->execute([$id]);
    $data = $stmt->fetch(PDO::FETCH_ASSOC);
    $title = "Email ID Requisition Form";
}

if (!$data) die("<div style='padding:50px; text-align:center; font-family:sans-serif;'><h3>Requisition not found.</h3><a href='dashboard.php'>Go Back</a></div>");
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <title><?= $title ?></title>
  <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0-alpha3/dist/css/bootstrap.min.css" rel="stylesheet">
  <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.7.2/css/all.min.css">
  <style>
    body { background: #f0f2f5; padding: 40px; font-family: 'Times New Roman', serif; }
    .print-container {
        max-width: 800px;
        margin: 0 auto;
        background: white;
        padding: 50px 60px;
        box-shadow: 0 10px 30px rgba(0,0,0,0.1);
        border-radius: 8px;
    }
    .form-title { text-align: center; font-weight: bold; font-size: 26px; text-transform: uppercase; margin-bottom: 30px; border-bottom: 2px solid #2c3e50; padding-bottom: 15px; color: #2c3e50; }
    .info-table { width: 100%; margin-bottom: 30px; border-collapse: collapse; }
    .info-table td { padding: 10px 0; font-size: 16px; color: #34495e; }
    .info-table .label { font-weight: bold; width: 160px; color: #2c3e50; }
    .content-box { border: 1px solid #bdc3c7; padding: 25px; margin-bottom: 30px; min-height: 150px; border-radius: 6px; background: #fafbfc;}
    .content-box h5 { font-weight: bold; border-bottom: 1px dashed #bdc3c7; padding-bottom: 10px; margin-bottom: 15px; font-size: 17px; color: #2c3e50;}
    .content-box p { font-size: 16px; line-height: 1.6; color: #34495e; }
    .signature-row { margin-top: 100px; display: flex; justify-content: space-between; }
    .signature-box { text-align: center; width: 30%; }
    .signature-line { border-top: 1px solid #2c3e50; margin-top: 50px; padding-top: 8px; font-weight: bold; font-size: 15px; color: #2c3e50;}
    
    @media print {
        body { background: white; padding: 0; }
        .print-container { box-shadow: none; padding: 0; width: 100%; max-width: 100%; border-radius: 0; }
        .no-print { display: none !important; }
        .content-box { border: 1px solid #000; background: transparent; }
        .form-title, .info-table .label, .signature-line, .content-box h5 { color: #000; }
        .info-table td, .content-box p { color: #000; }
    }
  </style>
</head>
<body>

<div class="text-center mb-4 no-print">
    <button onclick="window.print()" class="btn btn-dark btn-lg px-5 shadow-sm"><i class="fas fa-print me-2"></i> Print Form</button>
    <a href="dashboard.php" class="btn btn-outline-secondary btn-lg ms-3 shadow-sm"><i class="fas fa-arrow-left me-2"></i> Back to Dashboard</a>
</div>

<div class="print-container">
    <div style="text-align: center; margin-bottom: 30px;">
        <!-- Logo -->
        <img src="img/logo_purbani.png" alt="Purbani Logo" style="max-height: 65px; height: auto;">
    </div>
    
    <div class="form-title"><?= $title ?></div>
    
    <table class="info-table">
        <tr>
            <td class="label">Date:</td>
            <td><strong><?= date('Y-M-d', strtotime($data['req_date'])) ?></strong></td>
            <td class="label" style="text-align: right; padding-right: 20px;">Req. ID:</td>
            <td><strong>#<?= str_pad($data['id'], 5, '0', STR_PAD_LEFT) ?></strong></td>
        </tr>
        <tr>
            <td class="label">Employee Name:</td>
            <td colspan="3"><strong style="font-size: 18px;"><?= htmlspecialchars($data['name']) ?></strong> <span style="color: #7f8c8d;">(ID: <?= htmlspecialchars($data['emp_id']) ?>)</span></td>
        </tr>
        <tr>
            <td class="label">Designation:</td>
            <td><?= htmlspecialchars($data['designation']) ?></td>
            <td class="label" style="text-align: right; padding-right: 20px;">Department:</td>
            <td><?= htmlspecialchars($data['department']) ?></td>
        </tr>
        <tr>
            <td class="label">Company/Location:</td>
            <td colspan="3"><?= htmlspecialchars($data['company'] ?? 'N/A') ?></td>
        </tr>
    </table>
    
    <?php if($type === 'product'): ?>
    <div class="content-box">
        <h5>Product / Hardware Requested</h5>
        <p><strong style="color: #2c3e50;">Category:</strong> <?= htmlspecialchars($data['product_category']) ?></p>
        <p style="margin-top: 15px;"><strong style="color: #2c3e50;">Details & Specifications:</strong><br><?= nl2br(htmlspecialchars($data['product_details'])) ?></p>
    </div>
    <?php elseif($type === 'email'): ?>
    <div class="content-box">
        <h5>Email Configuration Details</h5>
        <p><strong style="color: #2c3e50;">Suggested Email:</strong> <?= htmlspecialchars($data['suggested_email']) ?>@purbanigroup.com</p>
        <p style="margin-top: 15px;"><strong style="color: #2c3e50;">Access Requirements:</strong><br><?= nl2br(htmlspecialchars($data['group_access'] ?? '')) ?></p>
    </div>
    <?php endif; ?>
    
    <div class="content-box">
        <h5>Justification / Reason</h5>
        <p><?= nl2br(htmlspecialchars($data['justification'])) ?></p>
    </div>
    
    <div class="signature-row">
        <div class="signature-box">
            <div class="signature-line">Prepared By</div>
        </div>
        <div class="signature-box">
            <div class="signature-line">Head of IT/Manager</div>
        </div>
        <div class="signature-box">
            <div class="signature-line">Head of Department</div>
        </div>
    </div>
</div>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0-alpha3/dist/js/bootstrap.bundle.min.js"></script>
<script src="https://code.jquery.com/jquery-3.6.0.min.js"></script>
<script src="js/employee_autofill.js?v=<?= filemtime(__DIR__ . '/js/employee_autofill.js') ?>"></script>
</body>
</html>

