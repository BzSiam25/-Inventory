<?php
session_start();
if (!isset($_SESSION['logged_in']) || !$_SESSION['logged_in']) {
  header("Location: login.php");
  exit;
}
require 'config.php';

$is_admin = (isset($_SESSION['is_admin']) && $_SESSION['is_admin']);
$user_branch = isset($_SESSION['factory_name']) ? $_SESSION['factory_name'] : 'HO';

$stock_in_id = (int)($_GET['id'] ?? 0);

// Fetch stock_in main details
$stmt = $pdo->prepare("SELECT s.*, p.product_name FROM stock_in s LEFT JOIN products p ON s.product_id = p.id WHERE s.id = ?");
$stmt->execute([$stock_in_id]);
$stock_in = $stmt->fetch(PDO::FETCH_ASSOC);

if (!$stock_in) {
    die("Stock In record not found.");
}

// RBAC check
if (!$is_admin && $stock_in['company_code'] !== $user_branch) {
    die("Access denied. You do not have permission to view this record.");
}

// Fetch document count
$stmt_docs = $pdo->prepare("SELECT COUNT(*) FROM stock_in_documents WHERE stock_in_id = ? AND status = 'active'");
$stmt_docs->execute([$stock_in_id]);
$doc_count = (int)$stmt_docs->fetchColumn();
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <title>Print Stock In Voucher - #<?= htmlspecialchars($stock_in['id']) ?></title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <style>
        body { font-family: 'Inter', sans-serif; padding: 30px; background: #fff; }
        .voucher-header { border-bottom: 2px solid #0f172a; padding-bottom: 15px; margin-bottom: 20px; }
        .voucher-title { font-weight: 800; text-transform: uppercase; letter-spacing: 1px; color: #0F172A; }
        .voucher-details td { padding: 5px 10px; font-size: 0.85rem; }
        .voucher-details td.label { font-weight: bold; color: #475569; width: 250px; }
        .footer-sigs { margin-top: 60px; }
        .sig-line { border-top: 1px solid #94a3b8; text-align: center; font-size: 0.8rem; font-weight: bold; padding-top: 5px; width: 200px; }
        @media print {
            body { padding: 0; }
            .no-print { display: none; }
        }
    </style>
</head>
<body>
    <div class="no-print mb-4 text-end">
        <button onclick="window.print();" class="btn btn-primary"><i class="fas fa-print"></i> Print Voucher</button>
        <a href="stock_in_details.php?id=<?= $stock_in_id ?>" class="btn btn-outline-secondary">Back to Details</a>
    </div>

    <div class="voucher-header d-flex justify-content-between align-items-center">
        <div>
            <h4 class="voucher-title m-0">Stock In Receipt Voucher</h4>
            <small class="text-muted">Purbani Group IT Inventory Management System</small>
        </div>
        <div class="text-end">
            <h5 class="m-0 fw-bold">Voucher ID: #<?= htmlspecialchars($stock_in['id']) ?></h5>
            <small class="text-muted">Date: <?= htmlspecialchars(date('Y-M-d', strtotime($stock_in['created_at']))) ?></small>
        </div>
    </div>

    <table class="table table-bordered voucher-details">
        <tbody>
            <tr>
                <td class="label">Company Code / Branch</td>
                <td><?= htmlspecialchars($stock_in['company_code'] ?? '') ?></td>
            </tr>
            <tr>
                <td class="label">Product Name / Catalog Item</td>
                <td class="fw-bold text-primary"><?= htmlspecialchars($stock_in['product_name'] ?? '') ?></td>
            </tr>
            <tr>
                <td class="label">Brand / Model</td>
                <td><?= htmlspecialchars($stock_in['brand_model'] ?? '-') ?></td>
            </tr>
            <tr>
                <td class="label">Quantity Received</td>
                <td class="fw-bold text-danger"><?= htmlspecialchars($stock_in['quantity'] ?? '') ?></td>
            </tr>
            <tr>
                <td class="label">Unique ID (Short Code)</td>
                <td><?= htmlspecialchars($stock_in['unique_id'] ?? '-') ?></td>
            </tr>
            <tr>
                <td class="label">PRD Serial Number / Range</td>
                <td class="fw-bold text-primary">
                    <?php 
                    $qty = (int)($stock_in['quantity'] ?? 1);
                    $co = $stock_in['company_code'] ?? '';
                    $uniq = $stock_in['unique_id'] ?? '';
                    $sl = $stock_in['sl_no'] ?? '';
                    
                    if ($qty > 1 && !empty($co) && !empty($uniq) && is_numeric($sl)) {
                        $end_sl = (int)$sl + $qty - 1;
                        echo "{$co}-{$uniq}-{$sl} &rarr; {$co}-{$uniq}-{$end_sl} ({$qty} Units)";
                    } else {
                        echo htmlspecialchars($stock_in['product_prd_serial_number'] ?: (!empty($co) && !empty($uniq) && !empty($sl) ? "{$co}-{$uniq}-{$sl}" : '-'));
                    }
                    ?>
                </td>
            </tr>
            <tr>
                <td class="label">Hardware S/N</td>
                <td><?= htmlspecialchars($stock_in['prd_serial_number'] ?? '-') ?></td>
            </tr>
            <tr>
                <td class="label">SR Date</td>
                <td><?= htmlspecialchars(date('Y-M-d', strtotime($stock_in['sr_date']))) ?></td>
            </tr>
            <tr>
                <td class="label">Challan / Invoice Reference</td>
                <td><?= htmlspecialchars($stock_in['challan_no'] ?? '-') ?></td>
            </tr>
            <tr>
                <td class="label">Purchase From</td>
                <td><?= htmlspecialchars($stock_in['purchase_from'] ?? '-') ?></td>
            </tr>
            <tr>
                <td class="label">Attached Procurement Documents</td>
                <td class="fw-bold">
                    Attached Documents: <?= $doc_count > 0 ? 'Yes' : 'No' ?> <br>
                    Document Count: <?= $doc_count ?>
                </td>
            </tr>
            <tr>
                <td class="label">Comments / Purpose</td>
                <td><?= htmlspecialchars($stock_in['comments'] ?? '-') ?></td>
            </tr>
        </tbody>
    </table>

    <div class="footer-sigs d-flex justify-content-between">
        <div class="sig-line">Prepared By</div>
        <div class="sig-line">Received By</div>
        <div class="sig-line">Authorized Signatory</div>
    </div>

    <script>
        window.addEventListener('DOMContentLoaded', (event) => {
            setTimeout(function() {
                window.print();
            }, 500);
        });
    </script>
</body>
</html>
