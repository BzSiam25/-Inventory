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

$message = '';
if (isset($_GET['msg']) && $_GET['msg'] == 'deleted') {
    $message = "<div class='alert alert-warning alert-dismissible fade show'><i class='fas fa-trash-alt me-2'></i> Document soft deleted successfully! Files are preserved on disk.<button type='button' class='btn-close' data-bs-dismiss='alert'></button></div>";
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <title>Stock In Entry Details</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css" rel="stylesheet">
    <style>
        body { background-color: #f6f9fc; color: #425466; font-family: 'Roboto', sans-serif; }
        .details-card { background: #ffffff; border-radius: 8px; box-shadow: 0 4px 15px rgba(50, 50, 93, 0.05); border: 1px solid #e6ebf1; margin-bottom: 20px; }
        .details-header { background-color: #f8fafc; border-bottom: 1px solid #e6ebf1; padding: 15px 20px; font-weight: 700; color: #0a2540; font-size: 1.05rem; }
        .details-body { padding: 20px; }
        .label-title { font-weight: 700; color: #8898aa; font-size: 0.75rem; text-transform: uppercase; margin-bottom: 2px; }
        .label-value { color: #0a2540; font-size: 0.9rem; font-weight: 500; }
        .badge-type { background: #e0e6fd; color: #4c52f8; font-weight: 700; font-size: 0.75rem; text-transform: uppercase; padding: 4px 8px; border-radius: 4px; }
    </style>
</head>
<body>
<div class="container-fluid p-0">
    <div class="row g-0">
        <?php include 'sidebar.php'; ?>
        <div class="col-md-9 col-lg-10 p-4" style="height: 100vh; overflow-y: auto;">
            
            <div class="d-flex justify-content-between align-items-center mb-4">
                <h4 class="fw-bold m-0 text-dark"><i class="fas fa-info-circle me-2 text-primary"></i> Stock In Entry Details</h4>
                <div>
                    <a href="view_stock_in.php" class="btn btn-outline-secondary btn-sm me-2"><i class="fas fa-arrow-left me-1"></i> Back to Grid</a>
                    <a href="print_stock_in.php?id=<?= $stock_in_id ?>" target="_blank" class="btn btn-success btn-sm me-2"><i class="fas fa-print me-1"></i> Print Voucher</a>
                    <a href="stock_in.php" class="btn btn-primary btn-sm"><i class="fas fa-plus me-1"></i> New Stock In</a>
                </div>
            </div>
            
            <?= $message ?>
            
            <div class="row">
                <div class="col-lg-8">
                    <!-- Main Stock In Details -->
                    <div class="details-card">
                        <div class="details-header"><i class="fas fa-info-circle me-2 text-primary"></i> Transaction Information</div>
                        <div class="details-body">
                            <div class="row g-3">
                                <div class="col-md-3">
                                    <div class="label-title">Company Code</div>
                                    <div class="label-value"><?= htmlspecialchars($stock_in['company_code'] ?? '') ?></div>
                                </div>
                                <div class="col-md-3">
                                    <div class="label-title">Product Name</div>
                                    <div class="label-value fw-bold text-primary"><?= htmlspecialchars($stock_in['product_name'] ?? '') ?></div>
                                </div>
                                <div class="col-md-3">
                                    <div class="label-title">Quantity</div>
                                    <div class="label-value fw-bold text-danger"><?= htmlspecialchars($stock_in['quantity'] ?? '') ?></div>
                                </div>
                                <div class="col-md-3">
                                    <div class="label-title">SR Date</div>
                                    <div class="label-value"><?= htmlspecialchars(fmt_date($stock_in['sr_date'] ?? '')) ?></div>
                                </div>
                                
                                <div class="col-md-3">
                                    <div class="label-title">Unique ID</div>
                                    <div class="label-value"><?= htmlspecialchars($stock_in['unique_id'] ?? '-') ?></div>
                                </div>
                                <div class="col-md-3">
                                    <div class="label-title">SL No</div>
                                    <div class="label-value"><?= htmlspecialchars($stock_in['sl_no'] ?? '-') ?></div>
                                </div>
                                <div class="col-md-3">
                                    <?php 
                                    $qty = (int)($stock_in['quantity'] ?? 1);
                                    $co = $stock_in['company_code'] ?? '';
                                    $uniq = $stock_in['unique_id'] ?? '';
                                    $sl = $stock_in['sl_no'] ?? '';
                                    $has_seq = (!empty($co) && !empty($uniq) && is_numeric($sl));

                                    if ($qty > 1): ?>
                                        <div class="label-title">PRODUCT SERIAL RANGE</div>
                                        <div class="label-value fw-bold text-primary">
                                            <?php 
                                            if ($has_seq) {
                                                $end_sl = (int)$sl + $qty - 1;
                                                echo htmlspecialchars("{$co}-{$uniq}-{$sl} – {$co}-{$uniq}-{$end_sl}");
                                                echo "<br><span class='text-muted small' style='font-weight: 500;'>({$qty} Units)</span>";
                                            } else {
                                                echo htmlspecialchars($stock_in['product_prd_serial_number'] ?? '-');
                                            }
                                            ?>
                                        </div>
                                    <?php else: ?>
                                        <div class="label-title">PRODUCT SERIAL</div>
                                        <div class="label-value fw-bold text-primary">
                                            <?php 
                                            if ($has_seq) {
                                                echo htmlspecialchars("{$co}-{$uniq}-{$sl}");
                                            } else {
                                                echo htmlspecialchars($stock_in['product_prd_serial_number'] ?? '-');
                                            }
                                            ?>
                                        </div>
                                    <?php endif; ?>
                                </div>
                                <div class="col-md-3">
                                    <div class="label-title">Hardware S/N</div>
                                    <div class="label-value"><?= htmlspecialchars($stock_in['prd_serial_number'] ?? '-') ?></div>
                                </div>
                                
                                <div class="col-md-4">
                                    <div class="label-title">Brand / Model</div>
                                    <div class="label-value"><?= htmlspecialchars($stock_in['brand_model'] ?? '-') ?></div>
                                </div>
                                <div class="col-md-4">
                                    <div class="label-title">Challan / Invoice No.</div>
                                    <div class="label-value"><?= htmlspecialchars($stock_in['challan_no'] ?? '-') ?></div>
                                </div>
                                <div class="col-md-4">
                                    <div class="label-title">Purchase From</div>
                                    <div class="label-value"><?= htmlspecialchars($stock_in['purchase_from'] ?? '-') ?></div>
                                </div>
                                
                                <div class="col-12">
                                    <div class="label-title">Specification</div>
                                    <div class="label-value text-muted"><?= htmlspecialchars($stock_in['specification'] ?? '-') ?></div>
                                </div>
                                <div class="col-12">
                                    <div class="label-title">Comments</div>
                                    <div class="label-value"><?= htmlspecialchars($stock_in['comments'] ?? '-') ?></div>
                                </div>
                            </div>
                        </div>
                    </div>

                    <?php if ($qty > 1 && !empty($co) && !empty($uniq) && is_numeric($sl)): ?>
                    <!-- PRD Serial Number Breakout Table for Multi-Quantity Stock In -->
                    <div class="details-card">
                        <div class="details-header d-flex justify-content-between align-items-center">
                            <span><i class="fas fa-barcode me-2 text-primary"></i> Generated PRD Serial Numbers (<?= $qty ?> Units Batch)</span>
                            <span class="badge bg-primary-subtle text-primary border border-primary-subtle font-monospace" style="font-size: 0.8rem;"><?= "{$co}-{$uniq}-{$sl}" ?> &rarr; <?= "{$co}-{$uniq}-" . ((int)$sl + $qty - 1) ?></span>
                        </div>
                        <div class="details-body p-3">
                            <div class="table-responsive">
                                <table class="table table-sm table-hover table-bordered align-middle m-0" style="font-size: 0.85rem;">
                                    <thead class="table-light">
                                        <tr>
                                            <th style="width: 80px;" class="text-center">Unit #</th>
                                            <th>PRD Serial Number</th>
                                            <th>Sequence No</th>
                                            <th>Status</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        <?php for ($i = 0; $i < $qty; $i++): 
                                            $current_num = (int)$sl + $i;
                                            $unit_prd_sn = "{$co}-{$uniq}-{$current_num}";
                                        ?>
                                        <tr>
                                            <td class="text-center font-monospace text-muted"><?= ($i + 1) ?></td>
                                            <td class="fw-bold text-primary font-monospace"><i class="fas fa-tag me-1 text-secondary"></i> <?= $unit_prd_sn ?></td>
                                            <td>SL-<?= $current_num ?></td>
                                            <td><span class="badge bg-success-subtle text-success border border-success-subtle">Available in Batch</span></td>
                                        </tr>
                                        <?php endfor; ?>
                                    </tbody>
                                </table>
                            </div>
                        </div>
                    </div>
                    <?php endif; ?>
                </div>
                
                <div class="col-lg-4">
                    <!-- Right side: Assignment -->
                    <div class="details-card">
                        <div class="details-header"><i class="fas fa-user-check me-2 text-primary"></i> Target Assignment</div>
                        <div class="details-body">
                            <div class="row g-3">
                                <div class="col-12">
                                    <div class="label-title">Purchased for User</div>
                                    <div class="label-value"><?= htmlspecialchars($stock_in['purchase_for_user'] ?? '-') ?> (ID: <?= htmlspecialchars($stock_in['purchased_for_user_id'] ?? '-') ?>)</div>
                                </div>
                                <div class="col-12">
                                    <div class="label-title">Designation & Department</div>
                                    <div class="label-value"><?= htmlspecialchars($stock_in['purchased_user_designation'] ?? '-') ?> | <?= htmlspecialchars($stock_in['purchased_user_dept'] ?? '-') ?></div>
                                </div>
                                <div class="col-12">
                                    <div class="label-title">Present Status</div>
                                    <div class="label-value"><span class="badge bg-success"><?= htmlspecialchars($stock_in['present_status'] ?? '-') ?></span></div>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
            
            <!-- Document List Section -->
            <div class="details-card mt-4">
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
