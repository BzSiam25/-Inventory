<?php
require 'config.php';
session_start();

$is_admin = (isset($_SESSION['is_admin']) && $_SESSION['is_admin']);
$user_branch = isset($_SESSION['factory_name']) ? $_SESSION['factory_name'] : 'HO';

// Handle Stock In Delete Action
if (isset($_GET['action']) && $_GET['action'] == 'delete' && isset($_GET['id'])) {
    $delete_id = (int)$_GET['id'];
    try {
        $stmt_fetch = $pdo->prepare("SELECT product_id, quantity, company_code FROM stock_in WHERE id = ?");
        $stmt_fetch->execute([$delete_id]);
        $st_row = $stmt_fetch->fetch(PDO::FETCH_ASSOC);

        if ($st_row) {
            $pid = (int)$st_row['product_id'];
            $qty = (int)$st_row['quantity'];
            $ccode = $st_row['company_code'];

            if ($pid > 0 && $qty > 0) {
                // Deduct current stock from products table
                $stmt_sub_master = $pdo->prepare("UPDATE products SET current_stock = GREATEST(0, current_stock - ?) WHERE id = ?");
                $stmt_sub_master->execute([$qty, $pid]);

                // Deduct current stock from branch_stocks table
                $stmt_sub_branch = $pdo->prepare("UPDATE branch_stocks SET current_stock = GREATEST(0, current_stock - ?) WHERE product_id = ? AND company_name = ?");
                $stmt_sub_branch->execute([$qty, $pid, $ccode]);
            }

            // Delete associated documents
            $stmt_del_docs = $pdo->prepare("DELETE FROM stock_in_documents WHERE stock_in_id = ?");
            $stmt_del_docs->execute([$delete_id]);

            // Delete stock_in entry
            $stmt_del = $pdo->prepare("DELETE FROM stock_in WHERE id = ?");
            $stmt_del->execute([$delete_id]);

            $_SESSION['flash_msg'] = "Stock In record #{$delete_id} deleted successfully!";
        }
    } catch (PDOException $e) {
        $_SESSION['flash_error'] = "Failed to delete record: " . $e->getMessage();
    }
    header("Location: view_stock_in.php");
    exit;
}

$whereClause = "WHERE 1=1";
$params = [];
if (!$is_admin) {
    // Branch users can only see their own company's stock
    $whereClause .= " AND s.company_code = :company_code";
    $params[':company_code'] = $user_branch;
}

// Search filters
if (!empty($_GET['search_doc_type'])) {
    $whereClause .= " AND s.id IN (SELECT stock_in_id FROM stock_in_documents WHERE document_type = :search_doc_type AND status = 'active')";
    $params[':search_doc_type'] = $_GET['search_doc_type'];
}
if (!empty($_GET['search_orig_name'])) {
    $whereClause .= " AND s.id IN (SELECT stock_in_id FROM stock_in_documents WHERE original_file_name LIKE :search_orig_name AND status = 'active')";
    $params[':search_orig_name'] = '%' . $_GET['search_orig_name'] . '%';
}
if (!empty($_GET['search_challan'])) {
    $whereClause .= " AND s.challan_no LIKE :search_challan";
    $params[':search_challan'] = '%' . $_GET['search_challan'] . '%';
}
if (!empty($_GET['search_supplier'])) {
    $whereClause .= " AND s.purchase_from LIKE :search_supplier";
    $params[':search_supplier'] = '%' . $_GET['search_supplier'] . '%';
}
if (!empty($_GET['search_date'])) {
    $whereClause .= " AND s.sr_date = :search_date";
    $params[':search_date'] = $_GET['search_date'];
}

try {
    $sql = "SELECT s.*, p.product_name,
            (SELECT COUNT(*) FROM stock_in_documents d WHERE d.stock_in_id = s.id AND d.status = 'active') as doc_count,
            (SELECT GROUP_CONCAT(CONCAT(d.id, ':', d.document_type, ':', d.original_file_name) SEPARATOR '||') FROM stock_in_documents d WHERE d.stock_in_id = s.id AND d.status = 'active') as doc_list
            FROM stock_in s 
            LEFT JOIN products p ON s.product_id = p.id 
            $whereClause 
            ORDER BY s.id DESC";
            
    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);
    $stock_data = $stmt->fetchAll(PDO::FETCH_ASSOC);

    // CSV Export Handler
    if (isset($_GET['export']) && $_GET['export'] == 'csv') {
        header('Content-Type: text/csv; charset=utf-8');
        header('Content-Disposition: attachment; filename="stock_in_export_' . date('Ymd_His') . '.csv"');
        
        $output = fopen('php://output', 'w');
        
        $headers = [
            'Stock In ID', 'Company Code', 'Product Name', 'Quantity', 'SR Date', 
            'Unique ID', 'SL No', 'Product Serial', 'Serial Number', 'Brand/Model',
            'Specification', 'Consignee Company', 'Challan No.', 'Purchase From',
            'Replacement Warranty', 'Service Warranty', 'Purchase For User',
            'Purchased For User ID', 'User Designation', 'User Dept.',
            'Existing User Company', 'Present Status', 'Comments',
            'Document Count', 'Document Types'
        ];
        fputcsv($output, $headers);
        
        foreach ($stock_data as $row) {
            fputcsv($output, [
                $row['id'],
                $row['company_code'] ?? '',
                $row['product_name'] ?? '',
                $row['quantity'] ?? '',
                $row['sr_date'] ?? '',
                $row['unique_id'] ?? '',
                $row['sl_no'] ?? '',
                $row['product_prd_serial_number'] ?? '',
                $row['prd_serial_number'] ?? '',
                $row['brand_model'] ?? '',
                $row['specification'] ?? '',
                $row['consignee_company'] ?? '',
                $row['challan_no'] ?? '',
                $row['purchase_from'] ?? '',
                $row['replacement_warranty'] ?? '',
                $row['service_warranty'] ?? '',
                $row['purchase_for_user'] ?? '',
                $row['purchased_for_user_id'] ?? '',
                $row['purchased_user_designation'] ?? '',
                $row['purchased_user_dept'] ?? '',
                $row['existing_user_company'] ?? '',
                $row['present_status'] ?? '',
                $row['comments'] ?? '',
                $row['doc_count'] ?? 0,
                $row['doc_types'] ?? ''
            ]);
        }
        
        fclose($output);
        exit;
    }

} catch (PDOException $e) {
    die("Database Error: " . $e->getMessage());
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Stock In Inventory | Modern Asset Grid</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css" rel="stylesheet">
    <link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700;800&family=JetBrains+Mono:wght@500;700&display=swap" rel="stylesheet">
    <style>
        :root {
            --primary-dark: #0f172a;
            --primary-accent: #635bff;
            --primary-hover: #4f46e5;
            --bg-canvas: #f8fafc;
            --card-border: #e2e8f0;
            --text-main: #0f172a;
            --text-sub: #64748b;
        }

        body { 
            background-color: var(--bg-canvas);
            font-family: 'Plus Jakarta Sans', -apple-system, BlinkMacSystemFont, sans-serif; 
            overflow-x: hidden;
            margin: 0;
            padding: 0;
            color: var(--text-main);
        }

        .font-mono {
            font-family: 'JetBrains Mono', monospace !important;
        }

        /* Glassmorphism Header Bar */
        .page-header-card {
            background: #ffffff;
            border: 1px solid var(--card-border);
            border-radius: 16px;
            box-shadow: 0 4px 20px -2px rgba(15, 23, 42, 0.04);
            padding: 20px 24px;
            margin: 20px 24px 16px 24px;
        }

        /* KPI Cards */
        .kpi-card {
            background: #ffffff;
            border: 1px solid var(--card-border);
            border-radius: 14px;
            padding: 16px 20px;
            box-shadow: 0 2px 10px rgba(0,0,0,0.02);
            transition: all 0.25s ease;
        }
        .kpi-card:hover {
            transform: translateY(-2px);
            box-shadow: 0 8px 20px rgba(15, 23, 42, 0.06);
            border-color: #cbd5e1;
        }
        .kpi-title {
            font-size: 0.72rem;
            font-weight: 700;
            color: var(--text-sub);
            text-transform: uppercase;
            letter-spacing: 0.5px;
        }
        .kpi-value {
            font-size: 1.6rem;
            font-weight: 800;
            color: var(--primary-dark);
            margin-top: 4px;
            line-height: 1;
        }
        .kpi-icon {
            width: 42px;
            height: 42px;
            border-radius: 10px;
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 1.1rem;
        }

        /* Search Filter Panel */
        .filter-panel {
            background: #ffffff;
            border: 1px solid var(--card-border);
            border-radius: 14px;
            padding: 16px 20px;
            margin: 0 24px 16px 24px;
            box-shadow: 0 2px 10px rgba(0,0,0,0.02);
        }
        .filter-label {
            font-size: 0.7rem;
            font-weight: 700;
            color: var(--text-sub);
            text-transform: uppercase;
            letter-spacing: 0.4px;
            margin-bottom: 4px;
        }
        .form-control-custom {
            height: 38px;
            font-size: 0.83rem;
            border-radius: 8px;
            border: 1px solid #cbd5e1;
            padding: 6px 12px;
            transition: all 0.2s ease;
        }
        .form-control-custom:focus {
            border-color: var(--primary-accent);
            box-shadow: 0 0 0 3px rgba(99, 91, 255, 0.15);
        }

        /* Modern Asset Card Design */
        .asset-card {
            background: #ffffff;
            border: 1px solid var(--card-border);
            border-radius: 16px;
            padding: 20px;
            box-shadow: 0 4px 15px rgba(15, 23, 42, 0.03);
            transition: all 0.25s cubic-bezier(0.16, 1, 0.3, 1);
            height: 100%;
            display: flex;
            flex-direction: column;
            position: relative;
        }
        .asset-card:hover {
            transform: translateY(-4px);
            box-shadow: 0 12px 30px -5px rgba(15, 23, 42, 0.1);
            border-color: #cbd5e1;
        }

        .asset-card-header {
            display: flex;
            justify-content: space-between;
            align-items: center;
            margin-bottom: 12px;
            padding-bottom: 12px;
            border-bottom: 1px solid #f1f5f9;
        }

        .company-pill {
            font-size: 0.72rem;
            font-weight: 800;
            padding: 4px 10px;
            border-radius: 6px;
            background: #f1f5f9;
            color: #0f172a;
            border: 1px solid #e2e8f0;
        }

        .category-icon-box {
            width: 36px;
            height: 36px;
            border-radius: 10px;
            background: #eff6ff;
            color: #2563eb;
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 1rem;
        }

        .asset-title {
            font-size: 1.1rem;
            font-weight: 800;
            color: var(--primary-dark);
            margin: 0 0 2px 0;
            line-height: 1.3;
        }
        .asset-brand {
            font-size: 0.83rem;
            font-weight: 600;
            color: #475569;
        }

        .serial-range-box {
            background: #f8fafc;
            border: 1px dashed #cbd5e1;
            border-radius: 10px;
            padding: 8px 12px;
            margin: 12px 0;
        }

        .meta-grid {
            display: grid;
            grid-template-columns: 1fr 1fr;
            gap: 10px;
            margin-top: 10px;
            font-size: 0.8rem;
        }
        .meta-item {
            background: #fafafa;
            border: 1px solid #f1f5f9;
            border-radius: 8px;
            padding: 8px 10px;
        }
        .meta-label {
            font-size: 0.68rem;
            font-weight: 700;
            color: var(--text-sub);
            text-transform: uppercase;
            margin-bottom: 2px;
        }
        .meta-val {
            font-weight: 600;
            color: var(--text-main);
            overflow: hidden;
            text-overflow: ellipsis;
            white-space: nowrap;
        }

        .user-assigned-box {
            background: #f0fdf4;
            border: 1px solid #bbf7d0;
            border-radius: 10px;
            padding: 8px 12px;
            margin-top: 10px;
            font-size: 0.78rem;
        }

        .doc-section {
            margin-top: auto;
            padding-top: 12px;
            border-top: 1px solid #f1f5f9;
        }

        .card-actions {
            display: flex;
            gap: 8px;
            margin-top: 14px;
        }

        /* View Mode Switcher Buttons */
        .view-btn {
            border: 1px solid var(--card-border);
            background: #ffffff;
            color: var(--text-sub);
            font-weight: 700;
            padding: 6px 14px;
            font-size: 0.8rem;
            border-radius: 8px;
            transition: all 0.2s ease;
        }
        .view-btn.active {
            background: var(--primary-accent);
            color: #ffffff;
            border-color: var(--primary-accent);
            box-shadow: 0 4px 12px rgba(99, 91, 255, 0.25);
        }

        /* Status Badges */
        .badge-status {
            display: inline-flex;
            align-items: center;
            gap: 5px;
            padding: 4px 10px;
            border-radius: 20px;
            font-size: 0.72rem;
            font-weight: 700;
        }
        .status-in-stock { background: #ecfdf5; color: #047857; border: 1px solid #a7f3d0; }
        .status-assigned { background: #eff6ff; color: #1d4ed8; border: 1px solid #bfdbfe; }
        .status-damaged { background: #fef2f2; color: #b91c1c; border: 1px solid #fecaca; }

        /* Table Fallback Styling */
        .table-wrapper {
            flex: 1;
            overflow: auto;
            margin: 0 24px 24px 24px;
            background: #ffffff;
            border: 1px solid var(--card-border);
            border-radius: 16px;
            box-shadow: 0 10px 30px -5px rgba(0, 0, 0, 0.05);
        }
        .custom-grid-table {
            width: 100%;
            border-collapse: separate;
            border-spacing: 0;
            font-size: 0.83rem;
            white-space: nowrap;
        }
        .custom-grid-table thead th {
            position: sticky;
            top: 0;
            z-index: 20;
            background: #0f172a;
            color: #f8fafc;
            font-weight: 700;
            font-size: 0.73rem;
            text-transform: uppercase;
            letter-spacing: 0.6px;
            padding: 14px 16px;
            border-bottom: 2px solid #1e293b;
        }
        .custom-grid-table tbody td {
            padding: 12px 16px;
            border-bottom: 1px solid #f1f5f9;
            border-right: 1px solid #f1f5f9;
            vertical-align: middle;
            color: #334155;
        }
        .custom-grid-table tbody td:last-child { border-right: none; }
        .custom-grid-table tbody tr:hover td { background-color: #f8fafc; color: #0f172a; }
        .custom-grid-table tbody tr:nth-child(even) td { background-color: #fafafa; }
    </style>
</head>
<body>
<div class="container-fluid p-0">
    <div class="row g-0">
        <?php include 'sidebar.php'; ?>
        
        <div class="col-md-9 col-lg-10 p-0" style="height: 100vh; display: flex; flex-direction: column; overflow-y: auto;">
            
            <!-- Top Header Card -->
            <div class="page-header-card d-flex justify-content-between align-items-center">
                <div>
                    <h4 class="fw-extrabold m-0 text-dark d-flex align-items-center" style="font-weight: 800; letter-spacing: -0.5px;">
                        <i class="fas fa-boxes-packing text-primary me-3"></i> Enterprise Stock In Inventory
                    </h4>
                    <p class="text-muted small m-0 mt-1">Real-time centralized log of master stock arrivals and procurement attachments</p>
                </div>
                <div class="d-flex align-items-center gap-2">
                    <!-- View Switcher -->
                    <div class="btn-group me-2" role="group">
                        <button type="button" class="view-btn active" id="btn-view-cards" onclick="switchView('cards')">
                            <i class="fas fa-grip me-1"></i> Asset Cards
                        </button>
                        <button type="button" class="view-btn" id="btn-view-table" onclick="switchView('table')">
                            <i class="fas fa-list me-1"></i> Data Table
                        </button>
                    </div>
                    <a href="?<?= http_build_query(array_merge($_GET, ['export' => 'csv'])) ?>" class="btn btn-outline-success btn-sm fw-bold px-3 py-2" style="border-radius: 8px;">
                        <i class="fas fa-file-excel me-1"></i> Export CSV
                    </a>
                    <a href="stock_in.php" class="btn btn-primary btn-sm fw-bold px-3 py-2" style="border-radius: 8px; background: var(--primary-accent); border: none;">
                        <i class="fas fa-plus me-1"></i> New Stock In
                    </a>
                </div>
            </div>

            <?php if (isset($_SESSION['flash_msg'])): ?>
                <div class="alert alert-success alert-dismissible fade show mx-4 mb-3" role="alert">
                    <i class="fas fa-check-circle me-2"></i> <?= htmlspecialchars($_SESSION['flash_msg']) ?>
                    <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
                </div>
                <?php unset($_SESSION['flash_msg']); ?>
            <?php endif; ?>
            <?php if (isset($_SESSION['flash_error'])): ?>
                <div class="alert alert-danger alert-dismissible fade show mx-4 mb-3" role="alert">
                    <i class="fas fa-exclamation-triangle me-2"></i> <?= htmlspecialchars($_SESSION['flash_error']) ?>
                    <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
                </div>
                <?php unset($_SESSION['flash_error']); ?>
            <?php endif; ?>

            <?php
            // Calculate KPI Totals
            $total_records = count($stock_data);
            $total_qty = array_sum(array_column($stock_data, 'quantity'));
            $total_docs = array_sum(array_column($stock_data, 'doc_count'));
            $distinct_branches = count(array_unique(array_filter(array_column($stock_data, 'company_code'))));
            ?>

            <!-- Summary KPI Grid -->
            <div class="px-4 mb-3">
                <div class="row g-3">
                    <div class="col-md-3 col-sm-6">
                        <div class="kpi-card d-flex align-items-center justify-content-between">
                            <div>
                                <div class="kpi-title">Total Batches</div>
                                <div class="kpi-value"><?= number_format($total_records) ?></div>
                            </div>
                            <div class="kpi-icon bg-primary-subtle text-primary">
                                <i class="fas fa-layer-group"></i>
                            </div>
                        </div>
                    </div>
                    <div class="col-md-3 col-sm-6">
                        <div class="kpi-card d-flex align-items-center justify-content-between">
                            <div>
                                <div class="kpi-title">Stocked Units</div>
                                <div class="kpi-value text-success"><?= number_format($total_qty) ?></div>
                            </div>
                            <div class="kpi-icon bg-success-subtle text-success">
                                <i class="fas fa-cubes"></i>
                            </div>
                        </div>
                    </div>
                    <div class="col-md-3 col-sm-6">
                        <div class="kpi-card d-flex align-items-center justify-content-between">
                            <div>
                                <div class="kpi-title">Attached Files</div>
                                <div class="kpi-value text-indigo" style="color: #635bff;"><?= number_format($total_docs) ?></div>
                            </div>
                            <div class="kpi-icon bg-indigo-subtle" style="background: #e0e7ff; color: #4338ca;">
                                <i class="fas fa-paperclip"></i>
                            </div>
                        </div>
                    </div>
                    <div class="col-md-3 col-sm-6">
                        <div class="kpi-card d-flex align-items-center justify-content-between">
                            <div>
                                <div class="kpi-title">Active Companies</div>
                                <div class="kpi-value text-dark"><?= number_format($distinct_branches) ?></div>
                            </div>
                            <div class="kpi-icon bg-dark-subtle text-dark">
                                <i class="fas fa-building"></i>
                            </div>
                        </div>
                    </div>
                </div>
            </div>

            <!-- Search Filter Panel -->
            <div class="filter-panel">
                <form method="GET" action="" class="row g-2 align-items-end">
                    <div class="col-md-2">
                        <div class="filter-label"><i class="fas fa-filter me-1 text-primary"></i> Doc Type</div>
                        <select name="search_doc_type" class="form-select form-control-custom">
                            <option value="">-- All Types --</option>
                            <option value="Challan" <?= ($_GET['search_doc_type'] ?? '') == 'Challan' ? 'selected' : '' ?>>Challan</option>
                            <option value="Invoice" <?= ($_GET['search_doc_type'] ?? '') == 'Invoice' ? 'selected' : '' ?>>Invoice</option>
                            <option value="Warranty" <?= ($_GET['search_doc_type'] ?? '') == 'Warranty' ? 'selected' : '' ?>>Warranty</option>
                            <option value="Purchase Order" <?= ($_GET['search_doc_type'] ?? '') == 'Purchase Order' ? 'selected' : '' ?>>Purchase Order</option>
                            <option value="Delivery Note" <?= ($_GET['search_doc_type'] ?? '') == 'Delivery Note' ? 'selected' : '' ?>>Delivery Note</option>
                            <option value="Other" <?= ($_GET['search_doc_type'] ?? '') == 'Other' ? 'selected' : '' ?>>Other</option>
                        </select>
                    </div>
                    <div class="col-md-2">
                        <div class="filter-label"><i class="fas fa-file-lines me-1 text-primary"></i> File Name</div>
                        <input type="text" name="search_orig_name" class="form-control form-control-custom" placeholder="e.g. invoice.pdf" value="<?= htmlspecialchars($_GET['search_orig_name'] ?? '') ?>">
                    </div>
                    <div class="col-md-2">
                        <div class="filter-label"><i class="fas fa-hashtag me-1 text-primary"></i> Challan No.</div>
                        <input type="text" name="search_challan" class="form-control form-control-custom" placeholder="e.g. CH-2026" value="<?= htmlspecialchars($_GET['search_challan'] ?? '') ?>">
                    </div>
                    <div class="col-md-2">
                        <div class="filter-label"><i class="fas fa-store me-1 text-primary"></i> Supplier</div>
                        <input type="text" name="search_supplier" class="form-control form-control-custom" placeholder="e.g. Vendor Ltd" value="<?= htmlspecialchars($_GET['search_supplier'] ?? '') ?>">
                    </div>
                    <div class="col-md-2">
                        <div class="filter-label"><i class="fas fa-calendar-day me-1 text-primary"></i> Purchase Date</div>
                        <input type="date" name="search_date" class="form-control form-control-custom" value="<?= htmlspecialchars($_GET['search_date'] ?? '') ?>">
                    </div>
                    <div class="col-md-2 d-flex gap-2">
                        <button type="submit" class="btn btn-primary btn-sm flex-fill font-weight-bold" style="height:38px; border-radius:8px; background: var(--primary-accent); border:none;">
                            <i class="fas fa-search me-1"></i> Filter
                        </button>
                        <a href="view_stock_in.php" class="btn btn-outline-secondary btn-sm flex-fill d-flex align-items-center justify-content-center" style="height:38px; border-radius:8px;">
                            <i class="fas fa-rotate-left me-1"></i> Reset
                        </a>
                    </div>
                </form>
            </div>

            <!-- VIEW MODE 1: MODERN ASSET CARDS GRID (DEFAULT) -->
            <div id="container-cards-view" class="px-4 mb-5">
                <?php if (count($stock_data) > 0): ?>
                    <div class="row g-3">
                        <?php foreach ($stock_data as $row): 
                            $qty = (int)($row['quantity'] ?? 1);
                            $co = $row['company_code'] ?? '';
                            $uniq = $row['unique_id'] ?? '';
                            $sl = $row['sl_no'] ?? '';
                            $pname = $row['product_name'] ?? 'Asset Item';
                            $bmodel = $row['brand_model'] ?? 'Unspecified';

                            // Determine Icon by Product Name / Category
                            $icon_class = 'fa-cube';
                            $pname_lower = strtolower($pname);
                            if (strpos($pname_lower, 'laptop') !== false) $icon_class = 'fa-laptop';
                            elseif (strpos($pname_lower, 'server') !== false) $icon_class = 'fa-server';
                            elseif (strpos($pname_lower, 'desktop') !== false) $icon_class = 'fa-desktop';
                            elseif (strpos($pname_lower, 'printer') !== false) $icon_class = 'fa-print';
                            elseif (strpos($pname_lower, 'scanner') !== false) $icon_class = 'fa-qrcode';
                            elseif (strpos($pname_lower, 'cctv') !== false) $icon_class = 'fa-video';
                            elseif (strpos($pname_lower, 'router') !== false || strpos($pname_lower, 'access point') !== false) $icon_class = 'fa-wifi';
                            elseif (strpos($pname_lower, 'switch') !== false) $icon_class = 'fa-exchange-alt';
                            elseif (strpos($pname_lower, 'projector') !== false) $icon_class = 'fa-film';
                            elseif (strpos($pname_lower, 'pabx') !== false) $icon_class = 'fa-phone';
                            elseif (strpos($pname_lower, 'attendance') !== false) $icon_class = 'fa-fingerprint';
                        ?>
                        <div class="col-xl-4 col-lg-6 col-md-6">
                            <div class="asset-card">
                                <!-- Card Header -->
                                <div class="asset-card-header">
                                    <div class="d-flex align-items-center gap-2">
                                        <div class="category-icon-box">
                                            <i class="fas <?= $icon_class ?>"></i>
                                        </div>
                                        <div>
                                            <span class="company-pill font-mono"><?= htmlspecialchars($co) ?></span>
                                            <span class="ms-1 font-mono text-muted small">ID: #<?= $row['id'] ?></span>
                                        </div>
                                    </div>
                                    <div>
                                        <?php 
                                        $st = $row['present_status'] ?? 'In Stock';
                                        if ($st === 'In Stock') {
                                            echo '<span class="badge-status status-in-stock"><i class="fas fa-check-circle"></i> In Stock</span>';
                                        } elseif ($st === 'Assigned') {
                                            echo '<span class="badge-status status-assigned"><i class="fas fa-user-check"></i> Assigned</span>';
                                        } else {
                                            echo '<span class="badge-status status-damaged"><i class="fas fa-triangle-exclamation"></i> ' . htmlspecialchars($st) . '</span>';
                                        }
                                        ?>
                                    </div>
                                </div>

                                <!-- Asset Title & Model -->
                                <div>
                                    <h5 class="asset-title"><?= htmlspecialchars($pname) ?></h5>
                                    <div class="asset-brand"><i class="fas fa-tag me-1 text-primary"></i> <?= htmlspecialchars($bmodel) ?></div>
                                </div>

                                <!-- PRD Serial Range & Quantity -->
                                <div class="serial-range-box d-flex align-items-center justify-content-between">
                                    <div>
                                        <div class="meta-label">PRD Serial Range</div>
                                        <div class="font-mono fw-bold text-primary" style="font-size: 0.88rem;">
                                            <?php 
                                            if ($qty > 1 && !empty($co) && !empty($uniq) && is_numeric($sl)) {
                                                $end_sl = (int)$sl + $qty - 1;
                                                echo "{$co}-{$uniq}-{$sl} &rarr; {$co}-{$uniq}-{$end_sl}";
                                            } else {
                                                echo htmlspecialchars($row['product_prd_serial_number'] ?: (!empty($co) && !empty($uniq) && !empty($sl) ? "{$co}-{$uniq}-{$sl}" : '-'));
                                            }
                                            ?>
                                        </div>
                                    </div>
                                    <div>
                                        <span class="badge bg-purple-subtle text-purple border font-mono fw-extrabold px-3 py-2" style="background:#f3e8ff; color:#7e22ce; border-color:#d8b4fe; font-size:0.85rem; border-radius:8px;">
                                            <?= $qty ?> <?= $qty == 1 ? 'Unit' : 'Units' ?>
                                        </span>
                                    </div>
                                </div>

                                <!-- Key Metadata Grid -->
                                <div class="meta-grid">
                                    <div class="meta-item">
                                        <div class="meta-label">Hardware S/N</div>
                                        <div class="meta-val font-mono"><?= htmlspecialchars($row['prd_serial_number'] ?? '-') ?></div>
                                    </div>
                                    <div class="meta-item">
                                        <div class="meta-label">Purchase Date</div>
                                        <div class="meta-val"><?= !empty($row['sr_date']) ? htmlspecialchars(fmt_date($row['sr_date'])) : '-' ?></div>
                                    </div>
                                    <div class="meta-item">
                                        <div class="meta-label">Challan / Invoice</div>
                                        <div class="meta-val font-mono"><?= htmlspecialchars($row['challan_no'] ?? '-') ?></div>
                                    </div>
                                    <div class="meta-item">
                                        <div class="meta-label">Purchase From</div>
                                        <div class="meta-val text-primary"><?= htmlspecialchars($row['purchase_from'] ?? '-') ?></div>
                                    </div>
                                </div>

                                <!-- User Assignment (If Available) -->
                                <?php if (!empty($row['purchase_for_user'])): ?>
                                <div class="user-assigned-box d-flex align-items-center justify-content-between">
                                    <div>
                                        <div class="text-success fw-bold" style="font-size: 0.7rem; text-transform: uppercase;"><i class="fas fa-user-check me-1"></i> Target Assignment</div>
                                        <div class="fw-bold text-dark"><?= htmlspecialchars($row['purchase_for_user']) ?> <span class="font-mono text-muted small">(<?= htmlspecialchars($row['purchased_for_user_id'] ?? '-') ?>)</span></div>
                                    </div>
                                    <div class="text-end text-muted small font-mono">
                                        <?= htmlspecialchars($row['purchased_user_dept'] ?? '') ?>
                                    </div>
                                </div>
                                <?php endif; ?>

                                <!-- Attached Documents -->
                                <div class="doc-section mt-3">
                                    <div class="d-flex align-items-center justify-content-between mb-1">
                                        <span class="meta-label m-0"><i class="fas fa-paperclip me-1 text-primary"></i> Attached Procurement Documents</span>
                                        <span class="badge rounded-pill bg-light text-dark border font-mono" style="font-size: 0.68rem;"><?= (int)($row['doc_count'] ?? 0) ?> Files</span>
                                    </div>
                                    <?php if (!empty($row['doc_list'])): ?>
                                        <div class="d-flex flex-wrap gap-1 mt-1">
                                            <?php 
                                            $doc_items = explode('||', $row['doc_list']);
                                            foreach ($doc_items as $di) {
                                                $parts = explode(':', $di, 3);
                                                if (count($parts) === 3) {
                                                    $doc_id = (int)$parts[0];
                                                    $doc_type = htmlspecialchars($parts[1]);
                                                    $doc_name = htmlspecialchars($parts[2]);
                                                    echo "<a href='download.php?id={$doc_id}' target='_blank' class='doc-chip text-truncate' title='{$doc_type}: {$doc_name}'><i class='fas fa-file-pdf text-danger'></i> {$doc_name}</a>";
                                                }
                                            }
                                            ?>
                                        </div>
                                    <?php else: ?>
                                        <div class="text-muted small italic" style="font-size: 0.75rem;">No document files attached</div>
                                    <?php endif; ?>
                                </div>

                                <!-- Card Actions -->
                                <div class="card-actions">
                                    <a href="stock_in_details.php?id=<?= $row['id'] ?>" class="btn btn-primary btn-sm flex-fill fw-bold" style="background: var(--primary-accent); border: none; border-radius: 8px;">
                                        <i class="fas fa-eye me-1"></i> View Details
                                    </a>
                                    <a href="print_stock_in.php?id=<?= $row['id'] ?>" target="_blank" class="btn btn-outline-secondary btn-sm px-3" style="border-radius: 8px;" title="Print Voucher">
                                        <i class="fas fa-print"></i>
                                    </a>
                                    <a href="view_stock_in.php?action=delete&id=<?= $row['id'] ?>" onclick="return confirm('Are you sure you want to delete Stock In #<?= $row['id'] ?>? This will adjust product stock.');" class="btn btn-outline-danger btn-sm px-3" style="border-radius: 8px;" title="Delete Record">
                                        <i class="fas fa-trash-alt"></i>
                                    </a>
                                </div>
                            </div>
                        </div>
                        <?php endforeach; ?>
                    </div>
                <?php else: ?>
                    <div class="text-center py-5 background-white border rounded-4 my-4">
                        <i class="fas fa-folder-open fa-3x mb-3 text-secondary opacity-50"></i>
                        <h5 class="fw-bold text-dark m-0">No stock in records found</h5>
                        <p class="text-muted small">Try clearing search filters or add a new stock entry.</p>
                    </div>
                <?php endif; ?>
            </div>

            <!-- VIEW MODE 2: TABLE DATA GRID (FALLBACK/TOGGLE) -->
            <div id="container-table-view" class="table-wrapper d-none">
                <table class="custom-grid-table">
                    <thead>
                        <tr>
                            <th style="width: 140px;">Actions & Docs</th>
                            <th>Company</th>
                            <th>Unique ID</th>
                            <th>SL No.</th>
                            <th>PRD Serial Number / Range</th>
                            <th>Product Name</th>
                            <th>Brand / Model</th>
                            <th>Specification</th>
                            <th>Hardware S/N</th>
                            <th class="text-center">Qty</th>
                            <th>SR Date</th>
                            <th>Consignee</th>
                            <th>Challan No.</th>
                            <th>Purchase From</th>
                            <th>Replacement Warranty</th>
                            <th>Service Warranty</th>
                            <th>Purchased For User</th>
                            <th>User ID</th>
                            <th>Designation</th>
                            <th>Department</th>
                            <th>Existing User Company</th>
                            <th>Status</th>
                            <th>Comments</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if (count($stock_data) > 0): ?>
                            <?php foreach ($stock_data as $row): ?>
                            <tr>
                                <td>
                                    <?php $cnt = (int)($row['doc_count'] ?? 0); ?>
                                    <div class="d-flex flex-column gap-1">
                                        <a href="stock_in_details.php?id=<?= $row['id'] ?>" class="btn btn-sm btn-outline-primary py-0 px-2 font-weight-bold" style="font-size:0.75rem;">
                                            <i class="fas fa-eye me-1"></i> View Details
                                        </a>
                                        <a href="view_stock_in.php?action=delete&id=<?= $row['id'] ?>" onclick="return confirm('Are you sure you want to delete Stock In #<?= $row['id'] ?>? This will adjust product stock.');" class="btn btn-sm btn-outline-danger py-0 px-2 font-weight-bold" style="font-size:0.75rem;">
                                            <i class="fas fa-trash-alt me-1"></i> Delete
                                        </a>
                                        <?php if (!empty($row['doc_list'])): ?>
                                            <div class="d-flex flex-column gap-1 mt-1">
                                                <?php 
                                                $doc_items = explode('||', $row['doc_list']);
                                                foreach ($doc_items as $di) {
                                                    $parts = explode(':', $di, 3);
                                                    if (count($parts) === 3) {
                                                        $doc_id = (int)$parts[0];
                                                        $doc_type = htmlspecialchars($parts[1]);
                                                        $doc_name = htmlspecialchars($parts[2]);
                                                        echo "<a href='download.php?id={$doc_id}' target='_blank' class='doc-chip text-truncate' title='{$doc_type}: {$doc_name}'><i class='fas fa-file-pdf text-danger'></i> {$doc_name}</a>";
                                                    }
                                                }
                                                ?>
                                            </div>
                                        <?php endif; ?>
                                    </div>
                                </td>
                                <td><span class="badge bg-slate-subtle text-dark border font-mono px-2 py-1"><?= htmlspecialchars($row['company_code'] ?? '') ?></span></td>
                                <td><span class="fw-semibold text-secondary"><?= htmlspecialchars($row['unique_id'] ?? '-') ?></span></td>
                                <td><span class="font-mono text-muted"><?= htmlspecialchars($row['sl_no'] ?? '-') ?></span></td>
                                <td>
                                    <?php 
                                    $qty = (int)($row['quantity'] ?? 1);
                                    $co = $row['company_code'] ?? '';
                                    $uniq = $row['unique_id'] ?? '';
                                    $sl = $row['sl_no'] ?? '';
                                    if ($qty > 1 && !empty($co) && !empty($uniq) && is_numeric($sl)) {
                                        $end_sl = (int)$sl + $qty - 1;
                                        echo "<span class='badge bg-primary-subtle text-primary border border-primary-subtle font-mono px-2 py-1'>{$co}-{$uniq}-{$sl} &rarr; {$co}-{$uniq}-{$end_sl}</span>";
                                    } else {
                                        echo "<span class='font-mono fw-bold text-dark'>" . htmlspecialchars($row['product_prd_serial_number'] ?: (!empty($co) && !empty($uniq) && !empty($sl) ? "{$co}-{$uniq}-{$sl}" : '-')) . "</span>";
                                    }
                                    ?>
                                </td>
                                <td class="fw-bold text-dark"><?= htmlspecialchars($row['product_name'] ?? '') ?></td>
                                <td class="fw-semibold"><?= htmlspecialchars($row['brand_model'] ?? '-') ?></td>
                                <td class="text-muted text-truncate" style="max-width: 220px;" title="<?= htmlspecialchars($row['specification'] ?? '') ?>"><?= htmlspecialchars($row['specification'] ?? '-') ?></td>
                                <td><span class="font-mono text-secondary"><?= htmlspecialchars($row['prd_serial_number'] ?? '-') ?></span></td>
                                <td class="text-center">
                                    <span class="badge bg-purple-subtle text-purple border font-mono fw-bold px-2 py-1" style="background:#f3e8ff; color:#7e22ce; border-color:#d8b4fe;">
                                        <?= htmlspecialchars($row['quantity'] ?? '1') ?>
                                    </span>
                                </td>
                                <td><?= !empty($row['sr_date']) ? htmlspecialchars(fmt_date($row['sr_date'])) : '-' ?></td>
                                <td><?= htmlspecialchars($row['consignee_company'] ?? '-') ?></td>
                                <td><span class="font-mono"><?= htmlspecialchars($row['challan_no'] ?? '-') ?></span></td>
                                <td class="fw-semibold text-primary"><?= htmlspecialchars($row['purchase_from'] ?? '-') ?></td>
                                <td><?= htmlspecialchars($row['replacement_warranty'] ?? '-') ?></td>
                                <td><?= htmlspecialchars($row['service_warranty'] ?? '-') ?></td>
                                <td>
                                    <?php if (!empty($row['purchase_for_user'])): ?>
                                        <div class="fw-semibold text-dark"><i class="fas fa-user me-1 text-secondary"></i> <?= htmlspecialchars($row['purchase_for_user']) ?></div>
                                    <?php else: ?>
                                        <span class="text-muted">-</span>
                                    <?php endif; ?>
                                </td>
                                <td><span class="font-mono text-muted"><?= htmlspecialchars($row['purchased_for_user_id'] ?? '-') ?></span></td>
                                <td><?= htmlspecialchars($row['purchased_user_designation'] ?? '-') ?></td>
                                <td><?= htmlspecialchars($row['purchased_user_dept'] ?? '-') ?></td>
                                <td><?= htmlspecialchars($row['existing_user_company'] ?? '-') ?></td>
                                <td>
                                    <?php 
                                    $st = $row['present_status'] ?? 'In Stock';
                                    if ($st === 'In Stock') {
                                        echo '<span class="badge-status status-in-stock"><i class="fas fa-check-circle"></i> In Stock</span>';
                                    } elseif ($st === 'Assigned') {
                                        echo '<span class="badge-status status-assigned"><i class="fas fa-user-check"></i> Assigned</span>';
                                    } else {
                                        echo '<span class="badge-status status-damaged"><i class="fas fa-triangle-exclamation"></i> ' . htmlspecialchars($st) . '</span>';
                                    }
                                    ?>
                                </td>
                                <td class="text-muted text-truncate" style="max-width: 180px;" title="<?= htmlspecialchars($row['comments'] ?? '') ?>"><?= htmlspecialchars($row['comments'] ?? '-') ?></td>
                            </tr>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
            
        </div>
    </div>
</div>
<script src="https://code.jquery.com/jquery-3.6.0.min.js"></script>
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
<script>
function switchView(mode) {
    var cardsView = document.getElementById('container-cards-view');
    var tableView = document.getElementById('container-table-view');
    var btnCards = document.getElementById('btn-view-cards');
    var btnTable = document.getElementById('btn-view-table');

    if (mode === 'table') {
        cardsView.classList.add('d-none');
        tableView.classList.remove('d-none');
        btnCards.classList.remove('active');
        btnTable.classList.add('active');
        localStorage.setItem('stock_in_view_mode', 'table');
    } else {
        tableView.classList.add('d-none');
        cardsView.classList.remove('d-none');
        btnTable.classList.remove('active');
        btnCards.classList.add('active');
        localStorage.setItem('stock_in_view_mode', 'cards');
    }
}

// Restore user view preference
document.addEventListener('DOMContentLoaded', function() {
    var savedMode = localStorage.getItem('stock_in_view_mode') || 'cards';
    switchView(savedMode);
});
</script>
</body>
</html>
