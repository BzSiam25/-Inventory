<?php
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}
if (!isset($_SESSION['logged_in']) || !$_SESSION['logged_in']) {
  require_once __DIR__ . '/login_required.php';
  inventory_login_required();
}
require 'config.php';
require_once __DIR__ . '/stock_in_qr_helper.php';

$is_admin = (isset($_SESSION['is_admin']) && $_SESSION['is_admin']);
$user_branch = isset($_SESSION['factory_name']) ? $_SESSION['factory_name'] : 'HO';

$stock_in_id = (int)($_GET['id'] ?? 0);

// Fetch stock_in main details with product category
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
$qrAvailable = stock_in_qr_unit($stock_in) !== null
    && check_company_access(trim((string)$stock_in['company_code']) ?: $stock_in['consignee_company'])
    && stock_in_qr_lookup($pdo, $stock_in_id) !== null;

// Handle delete action (soft delete)
if (isset($_GET['action']) && $_GET['action'] == 'delete_doc') {
    $doc_id = (int)$_GET['doc_id'];
    $stmt_doc = $pdo->prepare("SELECT * FROM stock_in_documents WHERE id = ? AND stock_in_id = ?");
    $stmt_doc->execute([$doc_id, $stock_in_id]);
    $doc = $stmt_doc->fetch(PDO::FETCH_ASSOC);
    if ($doc) {
        $stmt_del = $pdo->prepare("UPDATE stock_in_documents SET status = 'deleted' WHERE id = ?");
        $stmt_del->execute([$doc_id]);
        header("Location: stock_in_details.php?id=" . $stock_in_id . "&msg=deleted");
        exit;
    }
}

// Fetch active documents
$stmt_docs = $pdo->prepare("
    SELECT DISTINCT d.* 
    FROM stock_in_documents d
    WHERE d.status = 'active'
      AND (
        d.stock_in_id = :sid
        OR (d.stock_in_id = 0 AND d.uploaded_at >= DATE_SUB(:created_at, INTERVAL 10 MINUTE))
      )
    ORDER BY d.id ASC
");
$stmt_docs->execute([
    ':sid' => $stock_in_id,
    ':created_at' => $stock_in['created_at'] ?? date('Y-m-d H:i:s')
]);
$documents = $stmt_docs->fetchAll(PDO::FETCH_ASSOC);

// Fetch actual individual assets created for this stock-in batch from the assets table
$cat_name = $stock_in['category'] ?? '';
$cid = null;
$cat_slug = '';
if (!empty($cat_name)) {
    $cat_stmt = $pdo->prepare("SELECT id, slug, name FROM categories WHERE slug = ? OR name = ? OR slug = ? OR name = ?");
    $cat_slug_alt = strtolower(str_replace('_', '-', $cat_name));
    $cat_slug_under = strtolower(str_replace('-', '_', $cat_name));
    $cat_stmt->execute([$cat_name, $cat_name, $cat_slug_alt, $cat_slug_under]);
    $cat_row = $cat_stmt->fetch(PDO::FETCH_ASSOC);
    if ($cat_row) {
        $cid = (int)$cat_row['id'];
        $cat_slug = $cat_row['slug'];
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

$message = '';
if (isset($_GET['msg']) && $_GET['msg'] == 'deleted') {
    $message = "<div class='alert alert-warning alert-dismissible fade show'><i class='fas fa-trash-alt me-2'></i> Document soft deleted successfully! Files are preserved on disk.<button type='button' class='btn-close' data-bs-dismiss='alert'></button></div>";
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>New Stock In Entry #<?= $stock_in_id ?> Details | Inventory</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css" rel="stylesheet">
    <link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700;800&family=JetBrains+Mono:wght@400;500;600&display=swap" rel="stylesheet">
    <style>
        body { 
            background-color: #f8fafc; 
            color: #334155; 
            font-family: 'Plus Jakarta Sans', sans-serif; 
        }
        .details-card { 
            background: #ffffff; 
            border-radius: 12px; 
            box-shadow: 0 2px 12px rgba(0, 0, 0, 0.04); 
            border: 1px solid #e2e8f0; 
            margin-bottom: 24px; 
            overflow: hidden;
        }
        .details-header { 
            background-color: #ffffff; 
            border-bottom: 1px solid #f1f5f9; 
            padding: 16px 22px; 
            font-weight: 700; 
            color: #0f172a; 
            font-size: 1.02rem; 
        }
        .details-body { 
            padding: 22px; 
        }
        .label-title { 
            font-weight: 700; 
            color: #64748b; 
            font-size: 0.72rem; 
            text-transform: uppercase; 
            letter-spacing: 0.5px;
            margin-bottom: 4px; 
        }
        .label-value { 
            color: #0f172a; 
            font-size: 0.92rem; 
            font-weight: 600; 
        }
        .font-mono {
            font-family: 'JetBrains Mono', monospace;
        }
        .badge-type { 
            background: #eff6ff; 
            color: #2563eb; 
            font-weight: 700; 
            font-size: 0.75rem; 
            text-transform: uppercase; 
            padding: 5px 10px; 
            border-radius: 6px; 
            border: 1px solid #bfdbfe;
        }
        .tag-badge {
            display: inline-flex;
            align-items: center;
            gap: 4px;
            padding: 4px 10px;
            border-radius: 6px;
            font-size: 0.8rem;
            font-weight: 700;
        }
        .tag-purbani {
            background-color: #f0fdf4;
            color: #166534;
            border: 1px solid #bbf7d0;
        }
        .tag-mfg {
            background-color: #eff6ff;
            color: #1e40af;
            border: 1px solid #bfdbfe;
        }
    </style>
</head>
<body>
<div class="container-fluid p-0">
    <div class="row g-0">
        <?php include 'sidebar.php'; ?>
        <div class="col-md-9 col-lg-10 p-4" style="height: 100vh; overflow-y: auto;">
            
            <div class="d-flex justify-content-between align-items-center mb-4">
                <div>
                    <h4 class="fw-extrabold m-0 text-dark"><i class="fas fa-file-invoice me-2 text-primary"></i> Stock In Voucher #<?= $stock_in_id ?></h4>
                    <span class="text-muted small">Recorded on <?= htmlspecialchars(date('F d, Y \a\t h:i A', strtotime($stock_in['created_at']))) ?></span>
                </div>
                <div>
                    <a href="stock_in.php" class="btn btn-outline-secondary btn-sm me-2"><i class="fas fa-arrow-left me-1"></i> Back to New Stock In</a>
                    <a href="print_stock_in.php?id=<?= $stock_in_id ?>" target="_blank" class="btn btn-success btn-sm me-2"><i class="fas fa-print me-1"></i> Print Voucher</a>
                    <?php if ($qrAvailable): ?>
                        <a href="stock_in_qr.php?id=<?= $stock_in_id ?>" class="btn btn-outline-primary btn-sm me-2"><i class="fas fa-qrcode me-1" aria-hidden="true"></i> QR label</a>
                    <?php endif; ?>
                    <a href="stock_in.php" class="btn btn-primary btn-sm"><i class="fas fa-plus me-1"></i> Add New Stock In</a>
                </div>
            </div>
            
            <?= $message ?>
            
            <div class="row">
                <div class="col-lg-8">
                    <!-- Main Stock In Details -->
                    <div class="details-card">
                        <div class="details-header d-flex justify-content-between align-items-center">
                            <span><i class="fas fa-info-circle me-2 text-primary"></i> Transaction &amp; Product Information</span>
                            <span class="badge bg-light text-dark border font-mono">ID: #<?= $stock_in_id ?></span>
                        </div>
                        <div class="details-body">
                            <div class="row g-3">
                                <div class="col-md-3 col-6">
                                    <div class="label-title">Company / Branch</div>
                                    <div class="label-value"><span class="badge bg-primary-subtle text-primary border border-primary-subtle"><?= htmlspecialchars($stock_in['company_code'] ?? '') ?></span></div>
                                </div>
                                <div class="col-md-3 col-6">
                                    <div class="label-title">Product Name</div>
                                    <div class="label-value fw-bold text-primary"><?= htmlspecialchars($stock_in['product_name'] ?? '') ?></div>
                                </div>
                                <div class="col-md-3 col-6">
                                    <div class="label-title">Quantity Received</div>
                                    <div class="label-value fw-bold text-danger"><?= htmlspecialchars($stock_in['quantity'] ?? '') ?> Units</div>
                                </div>
                                <div class="col-md-3 col-6">
                                    <div class="label-title">Purchase (SR) Date</div>
                                    <div class="label-value"><?= htmlspecialchars(fmt_date($stock_in['sr_date'] ?? '')) ?></div>
                                </div>
                                
                                <div class="col-md-3 col-6">
                                    <div class="label-title">Unique Code</div>
                                    <div class="label-value font-mono"><?= htmlspecialchars($stock_in['unique_id'] ?? '-') ?></div>
                                </div>
                                <div class="col-md-3 col-6">
                                    <div class="label-title">Starting SL No</div>
                                    <div class="label-value font-mono"><?= htmlspecialchars($stock_in['sl_no'] ?? '-') ?></div>
                                </div>
                                <div class="col-md-3 col-6">
                                    <div class="label-title">Purbani Serial Range</div>
                                    <div class="label-value fw-bold text-success font-mono">
                                        <?php 
                                        $main_purbani_sn = $stock_in['purbani_serial_number'] ?? $stock_in['product_prd_serial_number'] ?? '';
                                        if ($qty > 1 && $has_seq) {
                                            $end_sl = (int)$sl + $qty - 1;
                                            echo htmlspecialchars("{$co}-{$uniq}-{$sl} – {$co}-{$uniq}-{$end_sl}");
                                        } else {
                                            echo htmlspecialchars($main_purbani_sn ?: (!empty($co) && !empty($uniq) && !empty($sl) ? "{$co}-{$uniq}-{$sl}" : '-'));
                                        }
                                        ?>
                                    </div>
                                </div>
                                <div class="col-md-3 col-6">
                                    <div class="label-title">Manufacturer S/N</div>
                                    <div class="label-value font-mono">
                                        <?php if ($qty > 1): ?>
                                            <span class="text-muted small">See Unit Breakdown (<?= $qty ?> Units)</span>
                                        <?php else: ?>
                                            <?= htmlspecialchars($stock_in['prd_serial_number'] ?? '-') ?>
                                        <?php endif; ?>
                                    </div>
                                </div>
                                
                                <div class="col-md-4">
                                    <div class="label-title">Brand / Model</div>
                                    <div class="label-value"><?= htmlspecialchars($stock_in['brand_model'] ?? '-') ?></div>
                                </div>
                                <div class="col-md-4">
                                    <div class="label-title">Challan / Invoice No.</div>
                                    <div class="label-value font-mono"><?= htmlspecialchars($stock_in['challan_no'] ?? '-') ?></div>
                                </div>
                                <div class="col-md-4">
                                    <div class="label-title">Purchase From</div>
                                    <div class="label-value"><?= htmlspecialchars($stock_in['purchase_from'] ?? '-') ?></div>
                                </div>
                                
                                <div class="col-12">
                                    <div class="label-title">Specification</div>
                                    <div class="label-value text-muted" style="font-size:0.85rem;"><?= htmlspecialchars($stock_in['specification'] ?? '-') ?></div>
                                </div>
                                <div class="col-12">
                                    <div class="label-title">Comments</div>
                                    <div class="label-value text-muted" style="font-size:0.85rem;"><?= htmlspecialchars($stock_in['comments'] ?? '-') ?></div>
                                </div>
                            </div>
                        </div>
                    </div>

                    <!-- Individual Asset Units Breakdown Table -->
                    <div class="details-card">
                        <div class="details-header d-flex justify-content-between align-items-center">
                            <span><i class="fas fa-boxes-stacked me-2 text-primary"></i> Stocked Asset Units &amp; Serial Breakdown (<?= max($qty, count($batch_assets)) ?> Units)</span>
                            <?php if ($has_seq): ?>
                            <span class="badge bg-primary-subtle text-primary border border-primary-subtle font-mono" style="font-size: 0.8rem;">
                                <?= "{$co}-{$uniq}-{$sl}" ?> &rarr; <?= "{$co}-{$uniq}-" . ((int)$sl + $qty - 1) ?>
                            </span>
                            <?php endif; ?>
                        </div>
                        <div class="details-body p-0">
                            <div class="table-responsive">
                                <table class="table table-hover align-middle m-0" style="font-size: 0.85rem;">
                                    <thead class="table-light">
                                        <tr>
                                            <th style="width: 70px;" class="text-center">Unit #</th>
                                            <th>Purbani Serial Number <small class="text-muted d-block" style="font-size:0.7rem;">(Company Asset Tag)</small></th>
                                            <th>Manufacturer Serial Number <small class="text-muted d-block" style="font-size:0.7rem;">(Hardware S/N / Barcode)</small></th>
                                            <th>Sequence No</th>
                                            <th>Status</th>
                                            <?php if (!empty($cat_slug)): ?>
                                            <th class="text-center">Action</th>
                                            <?php endif; ?>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        <?php if (!empty($batch_assets)): ?>
                                            <?php foreach ($batch_assets as $idx => $asset): ?>
                                            <tr>
                                                <td class="text-center font-mono text-muted fw-bold"><?= ($idx + 1) ?></td>
                                                <td>
                                                    <span class="tag-badge tag-purbani font-mono">
                                                        <i class="fas fa-tag"></i> <?= htmlspecialchars($asset['purbani_serial_number']) ?>
                                                    </span>
                                                </td>
                                                <td>
                                                    <span class="tag-badge tag-mfg font-mono">
                                                        <i class="fas fa-barcode"></i> <?= htmlspecialchars($asset['prd_serial_number'] ?: 'N/A') ?>
                                                    </span>
                                                </td>
                                                <td class="font-mono text-muted">SL-<?= htmlspecialchars($asset['serial_no']) ?></td>
                                                <td>
                                                    <span class="badge bg-success-subtle text-success border border-success-subtle">
                                                        <?= htmlspecialchars($asset['present_condition'] ?? 'In Stock') ?>
                                                    </span>
                                                </td>
                                                <?php if (!empty($cat_slug)): ?>
                                                <td class="text-center">
                                                    <div class="d-inline-flex gap-1">
                                                        <a href="product_journey.php?search=<?= urlencode($asset['purbani_serial_number']) ?>" class="btn btn-sm btn-outline-info py-0 px-2" style="font-size:0.75rem;" title="View Product Journey">
                                                            <i class="fas fa-route"></i>
                                                        </a>
                                                        <a href="view_details.php?company=<?= urlencode($asset['company_code']) ?>" class="btn btn-sm btn-outline-primary py-0 px-2" style="font-size:0.75rem;" title="View Asset Inventory">
                                                            <i class="fas fa-external-link-alt"></i>
                                                        </a>
                                                    </div>
                                                </td>
                                                <?php endif; ?>
                                            </tr>
                                            <?php endforeach; ?>
                                        <?php elseif ($qty > 1 && $has_seq): ?>
                                            <?php for ($i = 0; $i < $qty; $i++): 
                                                $current_num = (int)$sl + $i;
                                                $unit_purbani_sn = "{$co}-{$uniq}-{$current_num}";
                                            ?>
                                            <tr>
                                                <td class="text-center font-mono text-muted fw-bold"><?= ($i + 1) ?></td>
                                                <td>
                                                    <span class="tag-badge tag-purbani font-mono">
                                                        <i class="fas fa-tag"></i> <?= $unit_purbani_sn ?>
                                                    </span>
                                                </td>
                                                <td>
                                                    <span class="tag-badge tag-mfg font-mono">
                                                        <i class="fas fa-barcode"></i> <?= htmlspecialchars($stock_in['prd_serial_number'] ?: 'N/A') ?>
                                                    </span>
                                                </td>
                                                <td class="font-mono text-muted">SL-<?= $current_num ?></td>
                                                <td>
                                                    <span class="badge bg-success-subtle text-success border border-success-subtle">
                                                        <?= htmlspecialchars($stock_in['present_status'] ?? 'In Stock') ?>
                                                    </span>
                                                </td>
                                                <?php if (!empty($cat_slug)): ?>
                                                <td class="text-center">
                                                    <a href="product_journey.php?search=<?= urlencode($unit_purbani_sn) ?>" class="btn btn-sm btn-outline-info py-0 px-2" style="font-size:0.75rem;" title="View Product Journey">
                                                        <i class="fas fa-route"></i>
                                                    </a>
                                                </td>
                                                <?php endif; ?>
                                            </tr>
                                            <?php endfor; ?>
                                        <?php else: ?>
                                            <tr>
                                                <td class="text-center font-mono text-muted fw-bold">1</td>
                                                <td>
                                                    <span class="tag-badge tag-purbani font-mono">
                                                        <i class="fas fa-tag"></i> <?= htmlspecialchars($main_purbani_sn ?: ($has_seq ? "{$co}-{$uniq}-{$sl}" : '-')) ?>
                                                    </span>
                                                </td>
                                                <td>
                                                    <span class="tag-badge tag-mfg font-mono">
                                                        <i class="fas fa-barcode"></i> <?= htmlspecialchars($stock_in['prd_serial_number'] ?: 'N/A') ?>
                                                    </span>
                                                </td>
                                                <td class="font-mono text-muted"><?= $has_seq ? "SL-{$sl}" : '-' ?></td>
                                                <td>
                                                    <span class="badge bg-success-subtle text-success border border-success-subtle">
                                                        <?= htmlspecialchars($stock_in['present_status'] ?? 'In Stock') ?>
                                                    </span>
                                                </td>
                                                <?php if (!empty($cat_slug)): ?>
                                                <td class="text-center">
                                                    <?php $lookup_sn = $main_purbani_sn ?: ($has_seq ? "{$co}-{$uniq}-{$sl}" : ($stock_in['prd_serial_number'] ?: '')); ?>
                                                    <?php if ($lookup_sn): ?>
                                                        <a href="product_journey.php?search=<?= urlencode($lookup_sn) ?>" class="btn btn-sm btn-outline-info py-0 px-2" style="font-size:0.75rem;" title="View Product Journey">
                                                            <i class="fas fa-route"></i>
                                                        </a>
                                                    <?php else: ?>-<?php endif; ?>
                                                </td>
                                                <?php endif; ?>
                                            </tr>
                                        <?php endif; ?>
                                    </tbody>
                                </table>
                            </div>
                        </div>
                    </div>
                </div>
                
                <div class="col-lg-4">
                    <!-- Right side: Assignment -->
                    <div class="details-card">
                        <div class="details-header"><i class="fas fa-user-check me-2 text-primary"></i> Target Assignment</div>
                        <div class="details-body">
                            <div class="row g-3">
                                <div class="col-12">
                                    <div class="label-title">Purchased for User</div>
                                    <div class="label-value">
                                        <?= htmlspecialchars($stock_in['purchase_for_user'] ?: 'Unassigned / For Inventory') ?> 
                                        <?php if (!empty($stock_in['purchased_for_user_id'])): ?>
                                            <span class="badge bg-light text-dark border font-mono">ID: <?= htmlspecialchars($stock_in['purchased_for_user_id']) ?></span>
                                        <?php endif; ?>
                                    </div>
                                </div>
                                <div class="col-12">
                                    <div class="label-title">Designation & Department</div>
                                    <div class="label-value"><?= htmlspecialchars($stock_in['purchased_user_designation'] ?: '-') ?> | <?= htmlspecialchars($stock_in['purchased_user_dept'] ?: '-') ?></div>
                                </div>
                                <div class="col-12">
                                    <div class="label-title">Present Status</div>
                                    <div class="label-value"><span class="badge bg-success"><?= htmlspecialchars($stock_in['present_status'] ?: 'In Stock') ?></span></div>
                                </div>
                            </div>
                        </div>
                    </div>

                    <!-- Warranty Info -->
                    <div class="details-card">
                        <div class="details-header"><i class="fas fa-shield-halved me-2 text-primary"></i> Warranty Information</div>
                        <div class="details-body">
                            <div class="row g-3">
                                <div class="col-6">
                                    <div class="label-title">Replacement Warranty</div>
                                    <div class="label-value"><?= htmlspecialchars($stock_in['replacement_warranty'] ? $stock_in['replacement_warranty'] . ' Year(s)' : 'N/A') ?></div>
                                </div>
                                <div class="col-6">
                                    <div class="label-title">Service Warranty</div>
                                    <div class="label-value"><?= htmlspecialchars($stock_in['service_warranty'] ? $stock_in['service_warranty'] . ' Year(s)' : 'N/A') ?></div>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
            
            <!-- Document List Section -->
            <div class="details-card mt-2">
                <div class="details-header"><i class="fas fa-paperclip me-2 text-primary"></i> Attached Procurement Documents (<?= count($documents) ?>)</div>
                <div class="details-body">
                    <?php if (count($documents) > 0): ?>
                        <div class="table-responsive">
                            <table class="table table-striped table-hover align-middle text-center" style="font-size: 0.85rem;">
                                <thead class="table-light">
                                    <tr>
                                        <th width="15%">Document Type</th>
                                        <th width="30%">Original File Name</th>
                                        <th width="15%">File Size</th>
                                        <th width="15%">Uploaded At</th>
                                        <th width="10%">Uploaded By</th>
                                        <th width="15%">Actions</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php foreach ($documents as $doc): ?>
                                        <tr>
                                            <td><span class="badge-type"><?= htmlspecialchars($doc['document_type']) ?></span></td>
                                            <td class="text-start fw-bold"><?= htmlspecialchars($doc['original_file_name']) ?></td>
                                            <td><?= number_format($doc['file_size'] / 1024, 2) ?> KB</td>
                                            <td><?= htmlspecialchars(date('Y-M-d H:i', strtotime($doc['uploaded_at']))) ?></td>
                                            <td><span class="badge bg-secondary"><?= htmlspecialchars($doc['uploaded_by']) ?></span></td>
                                            <td>
                                                <!-- Open securely via download.php -->
                                                <a href="download.php?id=<?= $doc['id'] ?>" target="_blank" class="btn btn-sm btn-outline-primary py-0 px-2" title="Open inline"><i class="fas fa-external-link-alt"></i> Open</a>
                                                <!-- Download securely via download.php -->
                                                <a href="download.php?id=<?= $doc['id'] ?>&download=1" class="btn btn-sm btn-outline-success py-0 px-2" title="Download file"><i class="fas fa-download"></i></a>
                                                <!-- Delete doc (only for auth/admin or creator) -->
                                                <a href="stock_in_details.php?id=<?= $stock_in_id ?>&action=delete_doc&doc_id=<?= $doc['id'] ?>" onclick="return confirm('Are you sure you want to delete this document?');" class="btn btn-sm btn-outline-danger py-0 px-2" title="Delete attachment"><i class="fas fa-trash"></i></a>
                                            </td>
                                        </tr>
                                    <?php endforeach; ?>
                                </tbody>
                            </table>
                        </div>
                    <?php else: ?>
                        <div class="text-center py-4 text-muted">
                            <i class="fas fa-folder-open fa-2x mb-2 text-secondary"></i>
                            <p class="m-0">No documents uploaded for this stock entry.</p>
                        </div>
                    <?php endif; ?>
                </div>
            </div>

        </div>
    </div>
</div>
<script src="https://code.jquery.com/jquery-3.6.0.min.js"></script>
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>

