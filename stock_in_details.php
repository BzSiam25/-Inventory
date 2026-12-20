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

require_once __DIR__ . '/stock_unit_employee_snapshot.php';
$h = static function ($value): string {
    $text = is_scalar($value) ? trim((string)$value) : '';
    return htmlspecialchars($text === '' ? '—' : $text, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
};
$main_purbani_sn = $purbani_tag;
$serialDisplay = $main_purbani_sn ?: ($has_seq ? "{$co}-{$uniq}-{$sl}" : '');
if ($qty > 1 && $has_seq) {
    $serialDisplay = "{$co}-{$uniq}-{$sl} – {$co}-{$uniq}-{$end_sl}";
}
$spec = json_decode($stock_in['specification_data'] ?? '', true);
if (!is_array($spec)) $spec = [];
$person = stock_unit_employee_snapshot($pdo, $stock_in, $spec, false);
$specFields = ['processor'=>'Processor', 'ram'=>'RAM (GB)', 'display_size'=>'Display (inches)',
    'nv'=>'SATA M.2 NVMe', 'ssd'=>'SATA SSD', 'hdd'=>'HDD', 'motherboard'=>'Motherboard', 'graphics_card'=>'Graphics card'];
$hasStructuredSpec = array_intersect_key($spec, $specFields);
$recordedSpec = trim((string)($stock_in['specification'] ?? ''));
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
    <link rel="stylesheet" href="css/stock_in_details.css">
</head>
<body>
<div class="container-fluid p-0">
    <div class="row g-0">
        <?php include 'sidebar.php'; ?>
        <main class="col-md-9 col-lg-10 voucher">
            <div class="voucher-page">
                <header class="voucher-toolbar">
                    <a href="stock_in.php"><i class="fas fa-arrow-left me-2"></i>New Stock In</a>
                    <div class="d-flex gap-2 flex-wrap">
                        <a href="stock_in.php" class="btn btn-light border">Add New Stock In</a>
                        <?php if ($qrAvailable): ?>
                            <a href="stock_in_qr.php?id=<?= $stock_in_id ?>" class="btn btn-light border"><i class="fas fa-qrcode me-2"></i>QR label</a>
                        <?php endif; ?>
                        <a href="print_stock_in.php?id=<?= $stock_in_id ?>" target="_blank" class="btn btn-primary"><i class="fas fa-print me-2"></i>Print Voucher</a>
                    </div>
                </header>
                <?= $message ?>
                <section class="details-card voucher-overview">
                    <div class="voucher-title">
                        <div>
                            <div>Stock In Voucher #<?= $stock_in_id ?> · <?= $h($stock_in['created_at']) ?></div>
                            <h1><?= $h($stock_in['product_name'] ?? null) ?> · <?= $h($stock_in['brand_model'] ?? null) ?></h1>
                        </div>
                        <span class="voucher-status"><?= $h($stock_in['present_status']) ?></span>
                    </div>
                    <dl class="voucher-grid">
                        <div><dt>Company / Branch</dt><dd><?= $h($co) ?></dd></div>
                        <div><dt>Purbani Serial<?= $qty > 1 ? ' Range' : '' ?></dt><dd><?= $h($serialDisplay) ?></dd></div>
                        <div><dt>Product Serial</dt><dd><?= $qty > 1 ? 'See unit breakdown' : $h($stock_in['prd_serial_number']) ?></dd></div>
                        <div><dt>Quantity received</dt><dd><?= $qty ?> <?= $qty === 1 ? 'unit' : 'units' ?></dd></div>
                    </dl>
                </section>
                <div class="voucher-columns">
                    <section class="details-card">
                        <h2 class="details-header"><i class="fas fa-microchip"></i>Product specifications</h2>
                        <dl class="voucher-grid">
                            <?php foreach ($specFields as $key => $label): ?>
                                <?php if (isset($spec[$key]) && is_scalar($spec[$key]) && trim((string)$spec[$key]) !== ''): ?>
                                    <div><dt><?= $label ?></dt><dd><?= $h($spec[$key]) ?></dd></div>
                                <?php endif; ?>
                            <?php endforeach; ?>
                            <?php if ($hasStructuredSpec && $recordedSpec !== ''): ?>
                                <div class="wide"><details><summary>Original specification</summary><?= $h($recordedSpec) ?></details></div>
                            <?php elseif (!$hasStructuredSpec): ?>
                                <div class="wide"><dt>Specification</dt><dd><?= $h($recordedSpec) ?></dd></div>
                            <?php endif; ?>
                            <div><dt>Unique code</dt><dd><?= $h($uniq) ?></dd></div>
                            <div><dt>Starting serial no.</dt><dd><?= $h($sl) ?></dd></div>
                        </dl>
                    </section>
                    <section class="details-card">
                        <h2 class="details-header"><i class="fas fa-file-invoice"></i>Purchase &amp; warranty</h2>
                        <dl class="voucher-grid">
                            <div><dt>Supplier</dt><dd><?= $h($stock_in['purchase_from']) ?></dd></div>
                            <div><dt>Challan / Invoice no.</dt><dd><?= $h($stock_in['challan_no']) ?></dd></div>
                            <div><dt>Purchase date</dt><dd><?= $h(fmt_date($stock_in['sr_date'] ?? '')) ?></dd></div>
                            <div><dt>Unit price</dt><dd><?= is_numeric($stock_in['unit_price'] ?? null) ? '৳ ' . number_format((float)$stock_in['unit_price'], 2) : '—' ?></dd></div>
                            <?php foreach (['replacement_warranty'=>'Replacement warranty','service_warranty'=>'Service warranty'] as $key=>$label): ?>
                                <?php $term = trim((string)($stock_in[$key] ?? '')) ?: ($spec[$key] ?? ''); ?>
                                <div><dt><?= $label ?></dt><dd><?= $h(is_numeric($term) ? $term . ((float)$term === 1.0 ? ' year' : ' years') : $term) ?></dd></div>
                            <?php endforeach; ?>
                        </dl>
                    </section>
                    <section class="details-card">
                        <h2 class="details-header"><i class="fas fa-user"></i>Purchased for</h2>
                        <dl class="voucher-grid">
                            <?php foreach (['name'=>'Employee','emp_id'=>'Employee ID','designation'=>'Designation','department'=>'Department','section'=>'Section','company'=>'Company'] as $key=>$label): ?>
                                <div><dt><?= $label ?></dt><dd><?= $h($person[$key]) ?></dd></div>
                            <?php endforeach; ?>
                        </dl>
                    </section>
                    <section class="details-card">
                        <h2 class="details-header"><i class="fas fa-comment-alt"></i>Comments</h2>
                        <div class="details-body"><?= nl2br($h($stock_in['comments'])) ?></div>
                    </section>
                </div>
                <!-- Individual Asset Units Breakdown Table -->
                <div class="details-card">
                        <div class="details-header d-flex justify-content-between align-items-center">
                            <span><i class="fas fa-boxes-stacked me-2 text-primary"></i> Unit breakdown</span>
                            <?php if ($has_seq && $qty > 1): ?>
                            <span class="badge bg-primary-subtle text-primary border border-primary-subtle font-mono" style="font-size: 0.8rem;">
                                <?= $h($serialDisplay) ?>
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
                                                        <i class="fas fa-tag"></i> <?= $h($unit_purbani_sn) ?>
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
                <!-- Document List Section -->
            <div class="details-card mt-2">
                <div class="details-header"><i class="fas fa-paperclip me-2 text-primary"></i> Documents (<?= count($documents) ?>)</div>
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
        </main>
    </div>
</div>
<script src="https://code.jquery.com/jquery-3.6.0.min.js"></script>
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>

