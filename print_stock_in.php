<?php
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}
if (!isset($_SESSION['logged_in']) || !$_SESSION['logged_in']) {
  require_once __DIR__ . '/login_required.php';
  inventory_login_required();
}
require 'config.php';

$is_admin = (isset($_SESSION['is_admin']) && $_SESSION['is_admin']);
$user_branch = isset($_SESSION['factory_name']) ? $_SESSION['factory_name'] : 'HO';

$stock_in_id = (int)($_GET['id'] ?? 0);

// Fetch stock_in main details
$stmt = $pdo->prepare("
    SELECT s.*, p.product_name, p.category, p.tracking_type 
    FROM stock_in s 
    LEFT JOIN stock_catalog p ON s.product_id = p.id
    WHERE s.id = ?
");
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

// Fetch actual individual assets created for this stock-in batch from the assets table
$cat_name = $stock_in['category'] ?? '';
$cid = null;
if (!empty($cat_name)) {
    $cat_stmt = $pdo->prepare("SELECT id, slug, name FROM categories WHERE slug = ? OR name = ? OR slug = ? OR name = ?");
    $cat_slug_alt = strtolower(str_replace('_', '-', $cat_name));
    $cat_slug_under = strtolower(str_replace('-', '_', $cat_name));
    $cat_stmt->execute([$cat_name, $cat_name, $cat_slug_alt, $cat_slug_under]);
    $cat_row = $cat_stmt->fetch(PDO::FETCH_ASSOC);
    if ($cat_row) {
        $cid = (int)$cat_row['id'];
    }
}

$start_sl = (int)($stock_in['sl_no'] ?? 0);
$qty = (int)($stock_in['quantity'] ?? 1);
$end_sl = $start_sl + $qty - 1;
$batch_assets = [];

if ($cid && $start_sl > 0) {
    $stmt_assets = $pdo->prepare("
        SELECT id, category_id, company_code, unique_code, serial_no, purbani_serial_number, prd_serial_number, item_name, brand_model, present_condition, created_at
        FROM assets
        WHERE category_id = ?
          AND company_code = ?
          AND serial_no BETWEEN ? AND ?
        ORDER BY serial_no ASC
    ");
    $stmt_assets->execute([$cid, $stock_in['company_code'], $start_sl, $end_sl]);
    $batch_assets = $stmt_assets->fetchAll(PDO::FETCH_ASSOC);
}

// Fallback matching by purbani_serial_number or timestamp proximity if not matched by sequence
$purbani_tag = trim($stock_in['purbani_serial_number'] ?? $stock_in['product_prd_serial_number'] ?? '');
if (empty($batch_assets) && (!empty($purbani_tag) || ($cid && ($stock_in['tracking_type'] ?? '') === 'Serialized Asset'))) {
    $stmt_fallback = $pdo->prepare("
        SELECT id, category_id, company_code, unique_code, serial_no, purbani_serial_number, prd_serial_number, item_name, brand_model, present_condition, created_at
        FROM assets
        WHERE company_code = ?
          AND (
            (? != '' AND purbani_serial_number = ?)
            OR (? > 0 AND category_id = ? AND ABS(TIMESTAMPDIFF(SECOND, created_at, ?)) <= 120)
          )
        ORDER BY serial_no ASC
    ");
    $created_time = $stock_in['created_at'] ?? date('Y-m-d H:i:s');
    $cid_val = (int)$cid;
    $stmt_fallback->execute([
        $stock_in['company_code'],
        $purbani_tag,
        $purbani_tag,
        $cid_val,
        $cid_val,
        $created_time
    ]);
    $batch_assets = $stmt_fallback->fetchAll(PDO::FETCH_ASSOC);
}

$co = $stock_in['company_code'] ?? '';
$uniq = $stock_in['unique_id'] ?? '';
$sl = $stock_in['sl_no'] ?? '';
$has_seq = (!empty($co) && !empty($uniq) && is_numeric($sl));
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <title>Print Stock In Voucher - #<?= htmlspecialchars($stock_in['id']) ?></title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700;800&family=JetBrains+Mono:wght@400;500;600&display=swap" rel="stylesheet">
    <style>
        body { font-family: 'Plus Jakarta Sans', sans-serif; padding: 30px; background: #fff; color: #0f172a; }
        .voucher-header { border-bottom: 2px solid #0f172a; padding-bottom: 15px; margin-bottom: 20px; }
        .voucher-title { font-weight: 800; text-transform: uppercase; letter-spacing: 1px; color: #0F172A; }
        .voucher-details td { padding: 6px 12px; font-size: 0.85rem; }
        .voucher-details td.label { font-weight: bold; color: #475569; width: 240px; background-color: #f8fafc; }
        .font-mono { font-family: 'JetBrains Mono', monospace; }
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
            <h4 class="voucher-title m-0">New Stock In Receipt Voucher</h4>
            <small class="text-muted">Purbani Group IT Asset &amp; Inventory Management System</small>
        </div>
        <div class="text-end">
            <h5 class="m-0 fw-bold">Voucher ID: #<?= htmlspecialchars($stock_in['id']) ?></h5>
            <small class="text-muted">Date: <?= htmlspecialchars(date('d M Y, h:i A', strtotime($stock_in['created_at']))) ?></small>
        </div>
    </div>

    <table class="table table-bordered voucher-details mb-4">
        <tbody>
            <tr>
                <td class="label">Company / Branch</td>
                <td class="fw-bold"><?= htmlspecialchars($stock_in['company_code'] ?? '') ?></td>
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
                <td class="fw-bold text-danger"><?= htmlspecialchars($stock_in['quantity'] ?? '') ?> Units</td>
            </tr>
            <tr>
                <td class="label">Purbani Serial Range</td>
                <td class="fw-bold text-success font-mono">
                    <?php 
                    $main_purbani_sn = $stock_in['purbani_serial_number'] ?? $stock_in['product_prd_serial_number'] ?? '';
                    if ($qty > 1 && $has_seq) {
                        $end_sl = (int)$sl + $qty - 1;
                        echo "{$co}-{$uniq}-{$sl} &rarr; {$co}-{$uniq}-{$end_sl} ({$qty} Units)";
                    } else {
                        echo htmlspecialchars($main_purbani_sn ?: (!empty($co) && !empty($uniq) && !empty($sl) ? "{$co}-{$uniq}-{$sl}" : '-'));
                    }
                    ?>
                </td>
            </tr>
            <tr>
                <td class="label">Purchase (SR) Date</td>
                <td><?= htmlspecialchars(fmt_date($stock_in['sr_date'] ?? '')) ?></td>
            </tr>
            <tr>
                <td class="label">Challan / Invoice Reference</td>
                <td class="font-mono"><?= htmlspecialchars($stock_in['challan_no'] ?? '-') ?></td>
            </tr>
            <tr>
                <td class="label">Purchase From / Supplier</td>
                <td><?= htmlspecialchars($stock_in['purchase_from'] ?? '-') ?></td>
            </tr>
            <tr>
                <td class="label">Target Assignment</td>
                <td><?= htmlspecialchars($stock_in['purchase_for_user'] ?: 'Unassigned / For Inventory') ?> <?= !empty($stock_in['purchased_for_user_id']) ? '(ID: ' . htmlspecialchars($stock_in['purchased_for_user_id']) . ')' : '' ?></td>
            </tr>
            <tr>
                <td class="label">Specification</td>
                <td style="font-size:0.8rem;"><?= htmlspecialchars($stock_in['specification'] ?? '-') ?></td>
            </tr>
            <tr>
                <td class="label">Comments / Purpose</td>
                <td style="font-size:0.8rem;"><?= htmlspecialchars($stock_in['comments'] ?? '-') ?></td>
            </tr>
            <tr>
                <td class="label">Attached Documents</td>
                <td><?= $doc_count > 0 ? "Yes ({$doc_count} attachment(s))" : 'None' ?></td>
            </tr>
        </tbody>
    </table>

    <!-- Itemized Serial Numbers Breakdown -->
    <h6 class="fw-bold text-dark mb-2"><i class="fas fa-list-ol"></i> Itemized Asset Serial Numbers</h6>
    <table class="table table-bordered table-sm align-middle text-center mb-4" style="font-size: 0.8rem;">
        <thead class="table-light">
            <tr>
                <th width="8%">#</th>
                <th width="32%">Purbani Serial Number (Asset Tag)</th>
                <th width="35%">Manufacturer Serial Number (Hardware S/N)</th>
                <th width="15%">Sequence No</th>
                <th width="10%">Status</th>
            </tr>
        </thead>
        <tbody>
            <?php if (!empty($batch_assets)): ?>
                <?php foreach ($batch_assets as $idx => $asset): ?>
                <tr>
                    <td class="fw-bold font-mono text-muted"><?= ($idx + 1) ?></td>
                    <td class="fw-bold text-success font-mono"><?= htmlspecialchars($asset['purbani_serial_number']) ?></td>
                    <td class="fw-bold text-primary font-mono"><?= htmlspecialchars($asset['prd_serial_number'] ?: 'N/A') ?></td>
                    <td class="font-mono">SL-<?= htmlspecialchars($asset['serial_no']) ?></td>
                    <td><?= htmlspecialchars($asset['present_condition'] ?? 'In Stock') ?></td>
                </tr>
                <?php endforeach; ?>
            <?php elseif ($qty > 1 && $has_seq): ?>
                <?php for ($i = 0; $i < $qty; $i++): 
                    $current_num = (int)$sl + $i;
                    $unit_purbani_sn = "{$co}-{$uniq}-{$current_num}";
                ?>
                <tr>
                    <td class="fw-bold font-mono text-muted"><?= ($i + 1) ?></td>
                    <td class="fw-bold text-success font-mono"><?= $unit_purbani_sn ?></td>
                    <td class="fw-bold text-primary font-mono"><?= htmlspecialchars($stock_in['prd_serial_number'] ?: 'N/A') ?></td>
                    <td class="font-mono">SL-<?= $current_num ?></td>
                    <td><?= htmlspecialchars($stock_in['present_status'] ?? 'In Stock') ?></td>
                </tr>
                <?php endfor; ?>
            <?php else: ?>
                <tr>
                    <td class="fw-bold font-mono text-muted">1</td>
                    <td class="fw-bold text-success font-mono"><?= htmlspecialchars($main_purbani_sn ?: ($has_seq ? "{$co}-{$uniq}-{$sl}" : '-')) ?></td>
                    <td class="fw-bold text-primary font-mono"><?= htmlspecialchars($stock_in['prd_serial_number'] ?: 'N/A') ?></td>
                    <td class="font-mono"><?= $has_seq ? "SL-{$sl}" : '-' ?></td>
                    <td><?= htmlspecialchars($stock_in['present_status'] ?? 'In Stock') ?></td>
                </tr>
            <?php endif; ?>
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

