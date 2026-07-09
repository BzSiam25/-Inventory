<?php
session_start();
if (!isset($_SESSION['logged_in']) || !$_SESSION['logged_in']) {
  header("Location: login.php");
  exit;
}
require 'config.php';
if (!isset($_GET['req_id'])) { die("Requisition ID missing!"); }
$req_id = $_GET['req_id'];

// Using PDO to prevent undefined variable $conn error
$sql = "SELECT * FROM product_requisition WHERE requisition_id = " . $pdo->quote($req_id);
$result = $pdo->query($sql);
if ($result->rowCount() == 0) { die("Requisition not found!"); }
$row = $result->fetch(PDO::FETCH_ASSOC);

$items_sql = "SELECT * FROM requisition_items WHERE requisition_id = " . $pdo->quote($req_id);
$items_result = $pdo->query($items_sql);
$items = $items_result->fetchAll(PDO::FETCH_ASSOC); // Fetching as array for the HTML iteration below

$isNew = ($row['emp_status'] == 'New') ? '<i class="fas fa-check-square text-dark"></i>' : '<i class="fas fa-square" style="color: #ccc;"></i>';
$isOld = ($row['emp_status'] == 'Old') ? '<i class="fas fa-check-square text-dark"></i>' : '<i class="fas fa-square" style="color: #ccc;"></i>';
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Print Requisition - <?= htmlspecialchars($row['requisition_id'] ?? '') ?></title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0-alpha3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.7.2/css/all.min.css">
    <link rel="stylesheet" href="css/print_template.css">
</head>
<body>

<div class="container text-center mt-4 mb-2 no-print">
    <button onclick="window.print()" class="btn btn-dark px-4 py-2 fw-bold shadow-sm"><i class="fas fa-print me-2"></i> Print Requisition</button>
    <!-- Edit Button -->
    <a href="edit_product_req.php?req_id=<?= urlencode($req_id) ?>" class="btn btn-primary px-4 py-2 ms-2 fw-bold shadow-sm"><i class="fas fa-edit me-2"></i> Edit</a>
    <a href="product_requisition.php" class="btn btn-secondary px-4 py-2 ms-2 fw-bold shadow-sm"><i class="fas fa-arrow-left me-2"></i> Back to Form</a>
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
    <img src="img/logo.png" alt="Purbani Logo" style="max-width: 160px;">
    </td>
    </tr>
    </table>
    
    <table>
        <tr>
            <td class="td-label">Date</td>
            <td class="td-value"><?= htmlspecialchars($row['req_date'] ?? '') ?></td>
            <td class="td-label">Join Date</td>
            <td class="td-value"><?= htmlspecialchars($row['emp_join_date'] ?? '') ?></td>
            <td class="td-label">Employee Status</td>
            <td class="td-value"><?= $isNew ?> New &nbsp;&nbsp; <?= $isOld ?> Old</td>
        </tr>
        <tr>
            <td class="td-label">Requested By</td>
            <td colspan="5" class="td-value fw-bold"><?= htmlspecialchars($row['requested_by'] ?? '') ?></td>
        </tr>
        <tr>
            <td class="td-label">Designation</td>
            <td colspan="5" class="td-value"><?= htmlspecialchars($row['designation'] ?? '') ?></td>
        </tr>
        <tr>
            <td class="td-label">Department</td>
            <td colspan="3" class="td-value"><?= htmlspecialchars($row['dept'] ?? '') ?></td>
            <td class="td-label">Employee ID</td>
            <td class="td-value fw-bold"><?= htmlspecialchars($row['emp_id'] ?? '') ?></td>
        </tr>
        <tr>
            <td class="td-label">Required Type</td>
            <td colspan="5" class="td-value" style="padding-left: 10px; padding-top: 8px; padding-bottom: 8px;">
                <?= nl2br(htmlspecialchars($row['required_type'] ?? '')) ?>
            </td>
        </tr>
    </table>

    <div class="section-title">SECTION 2 Requisition Details</div>
    <table class="text-center">
        <tr class="td-label fw-bold">
            <td width="6%">Sl.<br>No.</td>
            <td width="24%">Item Name</td>
            <td width="10%">Quantity</td>
            <td width="20%">User/Required for</td>
            <td width="20%">Purpose/Reason</td>
            <td width="10%">New or<br>Replacement</td>
            <td width="10%">Company</td>
        </tr>
        <?php 
        if (!empty($items)): 
            $sl = 1; 
            foreach ($items as $item): 
        ?>
        <tr class="td-value">
            <td><?= $sl++ ?></td>
            <td class="fw-bold">
                <?= htmlspecialchars($item['item_name'] ?? '') ?>
                <?php if (!empty($item['specification'])): ?>
                    <br><small style="font-weight: normal; color: #555;"><?= htmlspecialchars($item['specification']) ?></small>
                <?php endif; ?>
            </td>
            <td><?= htmlspecialchars($item['quantity'] ?? '') ?></td>
            <td><?= htmlspecialchars($item['required_for'] ?? '') ?></td>
            <td><?= nl2br(htmlspecialchars($item['purpose_reason'] ?? '')) ?></td>
            <td><?= htmlspecialchars($item['product_status'] ?? '') ?></td>
            <td><?= htmlspecialchars($item['company_name'] ?? '') ?></td>
        </tr>
        <?php 
            endforeach; 
        else: 
        ?>
        <tr><td colspan="7" class="text-muted p-3">No items found for this requisition.</td></tr>
        <?php endif; ?>
    </table>

    <div class="signatures">
        <div class="sig-box"><div class="sig-line">Prepared By</div></div>
        <div class="sig-box"><div class="sig-line">Head of IT</div></div>
        <div class="sig-box"><div class="sig-line">Executive Director</div></div>
        <div class="sig-box"><div class="sig-line">Director</div></div>
    </div>
</div>

<script src="https://code.jquery.com/jquery-3.6.0.min.js"></script>
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0-alpha3/dist/js/bootstrap.bundle.min.js"></script>
<script>
window.onload = function() {
    // Optional: auto print
    // setTimeout(function() { window.print(); }, 500);
};
</script>
</body>
</html>
