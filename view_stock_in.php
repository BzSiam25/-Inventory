<?php
require 'config.php';
session_start();

$is_super_admin = is_super_admin();
$is_admin = is_company_admin() || $is_super_admin;
$user_branch = get_user_company();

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

            if (!$is_super_admin && strcasecmp((string)$ccode, (string)$user_branch) !== 0) {
                throw new Exception("Unauthorized: You cannot delete stock records for another company.");
            }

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
    } catch (Exception $e) {
        $_SESSION['flash_error'] = "Failed to delete record: " . $e->getMessage();
    }
    header("Location: view_stock_in.php");
    exit;
}

$whereClause = "WHERE 1=1";
$params = [];
if (!$is_super_admin) {
    // Non-super-admins can only see their own company's stock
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
                $row['purbani_serial_number'] ?? $row['product_prd_serial_number'] ?? '',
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

// Calculate KPI Totals
$total_records = count($stock_data);
$total_qty = array_sum(array_column($stock_data, 'quantity'));
$total_docs = array_sum(array_column($stock_data, 'doc_count'));
$distinct_branches = count(array_unique(array_filter(array_column($stock_data, 'company_code'))));
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Stock In Records | Asset Management</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css" rel="stylesheet">
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800&family=JetBrains+Mono:wght@500;600;700&display=swap" rel="stylesheet">
    <style>
        :root {
            --bg-page: #f8fafc;
            --card-bg: #ffffff;
            --border-color: #e2e8f0;
            --border-hover: #cbd5e1;
            --text-primary: #0f172a;
            --text-secondary: #475569;
            --text-muted: #94a3b8;
            --primary: #2563eb;
            --primary-hover: #1d4ed8;
            --primary-soft: #eff6ff;
            --success: #059669;
            --success-soft: #ecfdf5;
            --warning: #d97706;
            --warning-soft: #fffbeb;
            --danger: #dc2626;
            --danger-soft: #fef2f2;
            --indigo: #4f46e5;
            --indigo-soft: #e0e7ff;
            --radius-md: 12px;
            --radius-lg: 16px;
            --shadow-sm: 0 1px 3px 0 rgba(0, 0, 0, 0.05);
            --shadow-md: 0 4px 12px -2px rgba(15, 23, 42, 0.06), 0 2px 6px -1px rgba(15, 23, 42, 0.03);
            --shadow-hover: 0 12px 28px -4px rgba(15, 23, 42, 0.1), 0 4px 10px -2px rgba(15, 23, 42, 0.04);
        }

        body { 
            background-color: var(--bg-page);
            font-family: 'Inter', system-ui, -apple-system, BlinkMacSystemFont, sans-serif; 
            margin: 0;
            padding: 0;
            color: var(--text-primary);
            overflow-x: hidden;
            -webkit-font-smoothing: antialiased;
        }

        .font-mono {
            font-family: 'JetBrains Mono', monospace !important;
        }

        /* ── Main Layout Wrapper ── */
        .main-content-area {
            height: 100vh;
            display: flex;
            flex-direction: column;
            overflow-y: auto;
            background-color: var(--bg-page);
            padding: 24px 32px 48px 32px;
        }

        /* ── Top Page Header ── */
        .page-header {
            background: var(--card-bg);
            border: 1px solid var(--border-color);
            border-radius: var(--radius-lg);
            padding: 20px 28px;
            margin-bottom: 24px;
            box-shadow: var(--shadow-sm);
            display: flex;
            justify-content: space-between;
            align-items: center;
            flex-wrap: wrap;
            gap: 16px;
        }

        .page-header-title {
            font-size: 1.25rem;
            font-weight: 800;
            color: var(--text-primary);
            margin: 0;
            display: flex;
            align-items: center;
            gap: 10px;
            letter-spacing: -0.3px;
        }

        .page-header-subtitle {
            font-size: 0.85rem;
            color: var(--text-secondary);
            margin: 4px 0 0 0;
        }

        /* ── View Toggle & Action Buttons ── */
        .view-switcher-group {
            display: inline-flex;
            background: #f1f5f9;
            padding: 3px;
            border-radius: 10px;
            gap: 2px;
        }

        .view-toggle-btn {
            border: none;
            background: transparent;
            color: var(--text-secondary);
            font-size: 0.82rem;
            font-weight: 600;
            padding: 7px 14px;
            border-radius: 8px;
            cursor: pointer;
            transition: all 0.2s ease;
            display: inline-flex;
            align-items: center;
            gap: 6px;
        }

        .view-toggle-btn.active {
            background: #ffffff;
            color: var(--primary);
            box-shadow: 0 2px 6px rgba(0, 0, 0, 0.06);
        }

        .btn-action-outline {
            background: #ffffff;
            border: 1px solid var(--border-color);
            color: var(--text-secondary);
            font-weight: 600;
            font-size: 0.82rem;
            padding: 8px 16px;
            border-radius: 8px;
            transition: all 0.2s ease;
            text-decoration: none;
            display: inline-flex;
            align-items: center;
            gap: 6px;
        }
        .btn-action-outline:hover {
            background: #f8fafc;
            border-color: var(--border-hover);
            color: var(--text-primary);
        }

        .btn-action-primary {
            background: var(--primary);
            border: 1px solid var(--primary);
            color: #ffffff;
            font-weight: 600;
            font-size: 0.82rem;
            padding: 8px 18px;
            border-radius: 8px;
            transition: all 0.2s ease;
            text-decoration: none;
            display: inline-flex;
            align-items: center;
            gap: 6px;
        }
        .btn-action-primary:hover {
            background: var(--primary-hover);
            border-color: var(--primary-hover);
            color: #ffffff;
            box-shadow: 0 4px 12px rgba(37, 99, 235, 0.25);
        }

        /* ── Simple KPI Stats Row ── */
        .kpi-row {
            margin-bottom: 24px;
        }

        .kpi-card-simple {
            background: var(--card-bg);
            border: 1px solid var(--border-color);
            border-radius: var(--radius-md);
            padding: 16px 20px;
            display: flex;
            align-items: center;
            justify-content: space-between;
            box-shadow: var(--shadow-sm);
            transition: all 0.2s ease;
        }
        .kpi-card-simple:hover {
            border-color: var(--border-hover);
            transform: translateY(-2px);
            box-shadow: var(--shadow-md);
        }

        .kpi-card-label {
            font-size: 0.72rem;
            font-weight: 700;
            color: var(--text-secondary);
            text-transform: uppercase;
            letter-spacing: 0.5px;
            margin-bottom: 2px;
        }

        .kpi-card-num {
            font-size: 1.5rem;
            font-weight: 800;
            color: var(--text-primary);
            line-height: 1.1;
        }

        .kpi-icon-pill {
            width: 42px;
            height: 42px;
            border-radius: 10px;
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 1.1rem;
        }

        /* ── Clean Filter Panel ── */
        .filter-card {
            background: var(--card-bg);
            border: 1px solid var(--border-color);
            border-radius: var(--radius-md);
            padding: 18px 22px;
            margin-bottom: 28px;
            box-shadow: var(--shadow-sm);
        }

        .filter-header-title {
            font-size: 0.8rem;
            font-weight: 700;
            color: var(--text-secondary);
            text-transform: uppercase;
            letter-spacing: 0.5px;
            margin-bottom: 12px;
            display: flex;
            align-items: center;
            gap: 6px;
        }

        .filter-input-label {
            font-size: 0.72rem;
            font-weight: 600;
            color: var(--text-secondary);
            margin-bottom: 4px;
        }

        .form-control-simple {
            height: 38px;
            font-size: 0.82rem;
            border-radius: 8px;
            border: 1px solid #cbd5e1;
            padding: 6px 12px;
            color: var(--text-primary);
            background-color: #ffffff;
            transition: all 0.15s ease;
        }
        .form-control-simple:focus {
            border-color: var(--primary);
            box-shadow: 0 0 0 3px rgba(37, 99, 235, 0.12);
            outline: none;
        }

        /* ── CLEAN & DISTINCT ASSET CARDS ── */
        .asset-card-clean {
            background: var(--card-bg);
            border: 1px solid var(--border-color);
            border-radius: var(--radius-lg);
            padding: 22px;
            height: 100%;
            display: flex;
            flex-direction: column;
            box-shadow: var(--shadow-sm);
            transition: all 0.25s ease;
            position: relative;
        }
        .asset-card-clean:hover {
            border-color: #93c5fd;
            transform: translateY(-4px);
            box-shadow: var(--shadow-hover);
        }

        /* Card Top Header */
        .card-top-row {
            display: flex;
            justify-content: space-between;
            align-items: center;
            margin-bottom: 14px;
            padding-bottom: 12px;
            border-bottom: 1px solid #f1f5f9;
        }

        .company-badge-pill {
            font-size: 0.75rem;
            font-weight: 800;
            padding: 4px 10px;
            border-radius: 6px;
            background: #f1f5f9;
            color: var(--text-primary);
            border: 1px solid #e2e8f0;
            display: inline-flex;
            align-items: center;
            gap: 4px;
        }

        .asset-id-text {
            font-size: 0.75rem;
            color: var(--text-muted);
            font-family: 'JetBrains Mono', monospace;
        }

        /* Status Badge */
        .status-pill {
            display: inline-flex;
            align-items: center;
            gap: 5px;
            padding: 4px 10px;
            border-radius: 20px;
            font-size: 0.72rem;
            font-weight: 700;
        }
        .status-pill.in-stock {
            background: var(--success-soft);
            color: var(--success);
            border: 1px solid #a7f3d0;
        }
        .status-pill.assigned {
            background: var(--primary-soft);
            color: var(--primary);
            border: 1px solid #bfdbfe;
        }
        .status-pill.damaged {
            background: var(--danger-soft);
            color: var(--danger);
            border: 1px solid #fecaca;
        }

        /* Title Area */
        .asset-title-main {
            font-size: 1.08rem;
            font-weight: 800;
            color: var(--text-primary);
            margin: 0 0 2px 0;
            line-height: 1.3;
        }

        .asset-brand-sub {
            font-size: 0.82rem;
            font-weight: 600;
            color: var(--text-secondary);
            margin-bottom: 14px;
        }

        /* Serial & Units Bar */
        .serial-units-banner {
            background: #f8fafc;
            border: 1px solid #e2e8f0;
            border-radius: 10px;
            padding: 10px 14px;
            margin-bottom: 14px;
            display: flex;
            justify-content: space-between;
            align-items: center;
        }

        .serial-banner-label {
            font-size: 0.68rem;
            font-weight: 700;
            color: var(--text-muted);
            text-transform: uppercase;
            letter-spacing: 0.5px;
        }

        .serial-banner-code {
            font-size: 0.88rem;
            font-weight: 700;
            color: var(--primary);
            font-family: 'JetBrains Mono', monospace;
        }

        .units-badge {
            background: #ede9fe;
            color: #6d28d9;
            font-size: 0.75rem;
            font-weight: 700;
            padding: 4px 10px;
            border-radius: 6px;
            border: 1px solid #ddd6fe;
            font-family: 'JetBrains Mono', monospace;
            white-space: nowrap;
        }

        /* Key-Value Details (Clean structured list) */
        .card-details-grid {
            display: grid;
            grid-template-columns: 1fr 1fr;
            gap: 10px 14px;
            margin-bottom: 14px;
            font-size: 0.82rem;
        }

        .detail-item {
            display: flex;
            flex-direction: column;
        }

        .detail-label {
            font-size: 0.68rem;
            font-weight: 600;
            color: var(--text-muted);
            text-transform: uppercase;
            letter-spacing: 0.4px;
            margin-bottom: 1px;
        }

        .detail-value {
            font-weight: 600;
            color: var(--text-primary);
            overflow: hidden;
            text-overflow: ellipsis;
            white-space: nowrap;
        }

        /* Target Assignment Row */
        .assignment-note-row {
            background: #f0fdf4;
            border: 1px solid #bbf7d0;
            border-radius: 8px;
            padding: 8px 12px;
            margin-bottom: 14px;
            font-size: 0.78rem;
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 8px;
        }

        .assignment-note-text {
            color: #166534;
            font-weight: 600;
        }

        /* Documents Row */
        .doc-attachment-row {
            margin-top: auto;
            padding-top: 12px;
            border-top: 1px solid #f1f5f9;
            margin-bottom: 14px;
        }

        .doc-link-chip {
            display: inline-flex;
            align-items: center;
            gap: 5px;
            padding: 3px 8px;
            background: #f8fafc;
            border: 1px solid #e2e8f0;
            border-radius: 6px;
            font-size: 0.72rem;
            color: var(--text-secondary);
            text-decoration: none;
            max-width: 160px;
            overflow: hidden;
            text-overflow: ellipsis;
            white-space: nowrap;
            transition: all 0.15s ease;
        }
        .doc-link-chip:hover {
            background: #eff6ff;
            border-color: #bfdbfe;
            color: var(--primary);
        }

        /* Action Buttons at bottom of card */
        .card-action-footer {
            display: flex;
            gap: 8px;
            align-items: center;
        }

        .btn-card-main {
            flex: 1;
            background: var(--primary-soft);
            border: 1px solid #bfdbfe;
            color: var(--primary);
            font-size: 0.8rem;
            font-weight: 700;
            padding: 8px 12px;
            border-radius: 8px;
            text-align: center;
            text-decoration: none;
            transition: all 0.15s ease;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            gap: 6px;
        }
        .btn-card-main:hover {
            background: var(--primary);
            border-color: var(--primary);
            color: #ffffff;
        }

        .btn-card-icon {
            width: 36px;
            height: 36px;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            border-radius: 8px;
            border: 1px solid var(--border-color);
            background: #ffffff;
            color: var(--text-secondary);
            text-decoration: none;
            transition: all 0.15s ease;
            font-size: 0.85rem;
        }
        .btn-card-icon:hover {
            background: #f8fafc;
            border-color: var(--border-hover);
            color: var(--text-primary);
        }
        .btn-card-icon.delete:hover {
            background: var(--danger-soft);
            border-color: #fecaca;
            color: var(--danger);
        }

        /* ── Polished Data Table View ── */
        .table-view-card {
            background: var(--card-bg);
            border: 1px solid var(--border-color);
            border-radius: var(--radius-lg);
            overflow: hidden;
            box-shadow: var(--shadow-sm);
            margin-bottom: 40px;
        }

        .erp-data-table {
            width: 100%;
            margin-bottom: 0;
            border-collapse: collapse;
            font-size: 0.82rem;
            white-space: nowrap;
        }
        .erp-data-table thead th {
            background: #0f172a;
            color: #f8fafc;
            font-weight: 700;
            font-size: 0.72rem;
            text-transform: uppercase;
            letter-spacing: 0.5px;
            padding: 14px 16px;
            border-bottom: 2px solid #1e293b;
            position: sticky;
            top: 0;
            z-index: 10;
        }
        .erp-data-table tbody td {
            padding: 12px 16px;
            border-bottom: 1px solid #f1f5f9;
            color: var(--text-secondary);
            vertical-align: middle;
        }
        .erp-data-table tbody tr:hover td {
            background-color: #f8fafc;
            color: var(--text-primary);
        }
        .erp-data-table tbody tr:nth-child(even) td {
            background-color: #fafcff;
        }
    </style>
</head>
<body>
<div class="container-fluid p-0">
    <div class="row g-0">
        <?php include 'sidebar.php'; ?>
        
        <div class="col-md-9 col-lg-10 p-0">
            <div class="main-content-area">
                
                <!-- 1. Top Header Banner -->
                <div class="page-header">
                    <div>
                        <h1 class="page-header-title">
                            <i class="fas fa-boxes-packing text-primary"></i> Stock In Records
                        </h1>
                        <p class="page-header-subtitle">
                            Centralized log of master asset arrivals, unique serial tracking, and procurement attachments
                        </p>
                    </div>
                    <div class="d-flex align-items-center gap-2 flex-wrap">
                        <!-- Mode Switcher -->
                        <div class="view-switcher-group">
                            <button type="button" class="view-toggle-btn active" id="btn-view-cards" onclick="switchView('cards')">
                                <i class="fas fa-grip-vertical"></i> Cards
                            </button>
                            <button type="button" class="view-toggle-btn" id="btn-view-table" onclick="switchView('table')">
                                <i class="fas fa-table-list"></i> Table
                            </button>
                        </div>
                        
                        <a href="purchase_history.php" class="btn-action-outline" title="View Financial Spending & Purchase Analytics">
                            <i class="fas fa-chart-line text-primary"></i> Purchase Analytics
                        </a>

                        <a href="?<?= http_build_query(array_merge($_GET, ['export' => 'csv'])) ?>" class="btn-action-outline">
                            <i class="fas fa-file-excel text-success"></i> Export CSV
                        </a>
                        
                        <a href="stock_in.php" class="btn-action-primary">
                            <i class="fas fa-plus"></i> New Stock In
                        </a>
                    </div>
                </div>

                <!-- Flash Messages -->
                <?php if (isset($_SESSION['flash_msg'])): ?>
                    <div class="alert alert-success alert-dismissible fade show mb-4 border-0 shadow-sm" role="alert">
                        <i class="fas fa-check-circle me-2 text-success"></i> <?= htmlspecialchars($_SESSION['flash_msg']) ?>
                        <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
                    </div>
                    <?php unset($_SESSION['flash_msg']); ?>
                <?php endif; ?>
                <?php if (isset($_SESSION['flash_error'])): ?>
                    <div class="alert alert-danger alert-dismissible fade show mb-4 border-0 shadow-sm" role="alert">
                        <i class="fas fa-exclamation-triangle me-2 text-danger"></i> <?= htmlspecialchars($_SESSION['flash_error']) ?>
                        <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
                    </div>
                    <?php unset($_SESSION['flash_error']); ?>
                <?php endif; ?>

                <!-- 2. Simple KPI Stats Row -->
                <div class="row g-3 kpi-row">
                    <div class="col-xl-3 col-sm-6">
                        <div class="kpi-card-simple">
                            <div>
                                <div class="kpi-card-label">Total Batches</div>
                                <div class="kpi-card-num"><?= number_format($total_records) ?></div>
                            </div>
                            <div class="kpi-icon-pill" style="background:#eff6ff; color:#2563eb;">
                                <i class="fas fa-layer-group"></i>
                            </div>
                        </div>
                    </div>
                    <div class="col-xl-3 col-sm-6">
                        <div class="kpi-card-simple">
                            <div>
                                <div class="kpi-card-label">Stocked Units</div>
                                <div class="kpi-card-num" style="color:#059669;"><?= number_format($total_qty) ?></div>
                            </div>
                            <div class="kpi-icon-pill" style="background:#ecfdf5; color:#059669;">
                                <i class="fas fa-cubes"></i>
                            </div>
                        </div>
                    </div>
                    <div class="col-xl-3 col-sm-6">
                        <div class="kpi-card-simple">
                            <div>
                                <div class="kpi-card-label">Attached Documents</div>
                                <div class="kpi-card-num" style="color:#4f46e5;"><?= number_format($total_docs) ?></div>
                            </div>
                            <div class="kpi-icon-pill" style="background:#e0e7ff; color:#4f46e5;">
                                <i class="fas fa-paperclip"></i>
                            </div>
                        </div>
                    </div>
                    <div class="col-xl-3 col-sm-6">
                        <div class="kpi-card-simple">
                            <div>
                                <div class="kpi-card-label">Active Companies</div>
                                <div class="kpi-card-num"><?= number_format($distinct_branches) ?></div>
                            </div>
                            <div class="kpi-icon-pill" style="background:#f1f5f9; color:#475569;">
                                <i class="fas fa-building"></i>
                            </div>
                        </div>
                    </div>
                </div>

                <!-- 3. Clean Search Filter Panel -->
                <div class="filter-card">
                    <div class="filter-header-title">
                        <i class="fas fa-sliders text-primary"></i> Search & Filter Inventory
                    </div>
                    <form method="GET" action="" class="row g-3 align-items-end">
                        <div class="col-md-2 col-sm-6">
                            <div class="filter-input-label">Doc Type</div>
                            <select name="search_doc_type" class="form-select form-control-simple">
                                <option value="">All Types</option>
                                <option value="Challan" <?= ($_GET['search_doc_type'] ?? '') == 'Challan' ? 'selected' : '' ?>>Challan</option>
                                <option value="Invoice" <?= ($_GET['search_doc_type'] ?? '') == 'Invoice' ? 'selected' : '' ?>>Invoice</option>
                                <option value="Warranty" <?= ($_GET['search_doc_type'] ?? '') == 'Warranty' ? 'selected' : '' ?>>Warranty</option>
                                <option value="Purchase Order" <?= ($_GET['search_doc_type'] ?? '') == 'Purchase Order' ? 'selected' : '' ?>>Purchase Order</option>
                                <option value="Delivery Note" <?= ($_GET['search_doc_type'] ?? '') == 'Delivery Note' ? 'selected' : '' ?>>Delivery Note</option>
                                <option value="Other" <?= ($_GET['search_doc_type'] ?? '') == 'Other' ? 'selected' : '' ?>>Other</option>
                            </select>
                        </div>
                        <div class="col-md-2 col-sm-6">
                            <div class="filter-input-label">File Name</div>
                            <input type="text" name="search_orig_name" class="form-control form-control-simple" placeholder="e.g. invoice.pdf" value="<?= htmlspecialchars($_GET['search_orig_name'] ?? '') ?>">
                        </div>
                        <div class="col-md-2 col-sm-6">
                            <div class="filter-input-label">Challan No.</div>
                            <input type="text" name="search_challan" class="form-control form-control-simple" placeholder="e.g. CH-2026" value="<?= htmlspecialchars($_GET['search_challan'] ?? '') ?>">
                        </div>
                        <div class="col-md-2 col-sm-6">
                            <div class="filter-input-label">Supplier / Vendor</div>
                            <input type="text" name="search_supplier" class="form-control form-control-simple" placeholder="e.g. Star Tech" value="<?= htmlspecialchars($_GET['search_supplier'] ?? '') ?>">
                        </div>
                        <div class="col-md-2 col-sm-6">
                            <div class="filter-input-label">Purchase Date</div>
                            <input type="date" name="search_date" class="form-control form-control-simple" value="<?= htmlspecialchars($_GET['search_date'] ?? '') ?>">
                        </div>
                        <div class="col-md-2 col-sm-6 d-flex gap-2">
                            <button type="submit" class="btn btn-primary flex-fill font-weight-bold" style="height:38px; border-radius:8px; font-size:0.82rem;">
                                <i class="fas fa-search me-1"></i> Filter
                            </button>
                            <a href="view_stock_in.php" class="btn btn-outline-secondary d-flex align-items-center justify-content-center px-3" style="height:38px; border-radius:8px; font-size:0.82rem;" title="Reset Filters">
                                <i class="fas fa-rotate-left"></i>
                            </a>
                        </div>
                    </form>
                </div>

                <!-- 4. VIEW MODE 1: CLEAN ASSET CARDS GRID (DEFAULT) -->
                <div id="container-cards-view">
                    <?php if (count($stock_data) > 0): ?>
                        <div class="row g-4 mb-5">
                            <?php foreach ($stock_data as $row): 
                                $qty = (int)($row['quantity'] ?? 1);
                                $co = $row['company_code'] ?? '';
                                $uniq = $row['unique_id'] ?? '';
                                $sl = $row['sl_no'] ?? '';
                                $pname = $row['product_name'] ?? 'Asset Item';
                                $bmodel = $row['brand_model'] ?? 'Unspecified';

                                // Determine icon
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
                            <div class="col-xl-4 col-lg-6 col-md-6 col-12">
                                <div class="asset-card-clean">
                                    
                                    <!-- Card Header -->
                                    <div class="card-top-row">
                                        <div class="d-flex align-items-center gap-2">
                                            <span class="company-badge-pill font-mono">
                                                <i class="fas fa-building text-secondary"></i> <?= htmlspecialchars($co) ?>
                                            </span>
                                            <span class="asset-id-text">#<?= $row['id'] ?></span>
                                        </div>
                                        <div>
                                            <?php 
                                            $st = $row['present_status'] ?? 'In Stock';
                                            if ($st === 'In Stock') {
                                                echo '<span class="status-pill in-stock"><i class="fas fa-check-circle"></i> In Stock</span>';
                                            } elseif ($st === 'Assigned') {
                                                echo '<span class="status-pill assigned"><i class="fas fa-user-check"></i> Assigned</span>';
                                            } else {
                                                echo '<span class="status-pill damaged"><i class="fas fa-triangle-exclamation"></i> ' . htmlspecialchars($st) . '</span>';
                                            }
                                            ?>
                                        </div>
                                    </div>

                                    <!-- Asset Title & Model -->
                                    <div class="d-flex align-items-start gap-2 mb-2">
                                        <div class="mt-1 text-primary" style="font-size: 1.1rem;">
                                            <i class="fas <?= $icon_class ?>"></i>
                                        </div>
                                        <div>
                                            <h2 class="asset-title-main"><?= htmlspecialchars($pname) ?></h2>
                                            <div class="asset-brand-sub"><?= htmlspecialchars($bmodel) ?></div>
                                        </div>
                                    </div>

                                    <!-- Purbani Serial / Range & Quantity Banner -->
                                    <div class="serial-units-banner">
                                        <div>
                                            <div class="serial-banner-label">Purbani Serial Range</div>
                                            <div class="serial-banner-code">
                                                <?php 
                                                if ($qty > 1 && !empty($co) && !empty($uniq) && is_numeric($sl)) {
                                                    $end_sl = (int)$sl + $qty - 1;
                                                    echo "{$co}-{$uniq}-{$sl} &rarr; {$co}-{$uniq}-{$end_sl}";
                                                } else {
                                                    $purbani_sn = $row['purbani_serial_number'] ?? $row['product_prd_serial_number'] ?? '';
                                                    echo htmlspecialchars($purbani_sn ?: (!empty($co) && !empty($uniq) && !empty($sl) ? "{$co}-{$uniq}-{$sl}" : '-'));
                                                }
                                                ?>
                                            </div>
                                        </div>
                                        <div>
                                            <span class="units-badge">
                                                <?= $qty ?> <?= $qty == 1 ? 'Unit' : 'Units' ?>
                                            </span>
                                        </div>
                                    </div>

                                    <!-- Key Details Grid (Clean structured list) -->
                                    <div class="card-details-grid">
                                        <div class="detail-item">
                                            <span class="detail-label">Manufacturer S/N</span>
                                            <span class="detail-value font-mono"><?= htmlspecialchars($row['prd_serial_number'] ?: '-') ?></span>
                                        </div>
                                        <div class="detail-item">
                                            <span class="detail-label">Purchase Date</span>
                                            <span class="detail-value"><?= !empty($row['sr_date']) ? htmlspecialchars(fmt_date($row['sr_date'])) : '-' ?></span>
                                        </div>
                                        <div class="detail-item">
                                            <span class="detail-label">Challan / Invoice</span>
                                            <span class="detail-value font-mono"><?= htmlspecialchars($row['challan_no'] ?: '-') ?></span>
                                        </div>
                                        <div class="detail-item">
                                            <span class="detail-label">Supplier</span>
                                            <span class="detail-value text-primary"><?= htmlspecialchars($row['purchase_from'] ?: '-') ?></span>
                                        </div>
                                    </div>

                                    <!-- Target Assignment (if present) -->
                                    <?php if (!empty($row['purchase_for_user'])): ?>
                                    <div class="assignment-note-row">
                                        <div class="assignment-note-text">
                                            <i class="fas fa-user-check me-1"></i> Assigned to: <strong><?= htmlspecialchars($row['purchase_for_user']) ?></strong>
                                            <?php if (!empty($row['purchased_for_user_id'])): ?>
                                                <span class="font-mono text-muted">(<?= htmlspecialchars($row['purchased_for_user_id']) ?>)</span>
                                            <?php endif; ?>
                                        </div>
                                        <?php if (!empty($row['purchased_user_dept'])): ?>
                                            <span class="text-muted small font-mono"><?= htmlspecialchars($row['purchased_user_dept']) ?></span>
                                        <?php endif; ?>
                                    </div>
                                    <?php endif; ?>

                                    <!-- Attached Documents (if present) -->
                                    <?php if (!empty($row['doc_list'])): ?>
                                    <div class="doc-attachment-row">
                                        <div class="detail-label mb-1">
                                            <i class="fas fa-paperclip text-primary me-1"></i> Attached Documents (<?= (int)($row['doc_count'] ?? 0) ?>)
                                        </div>
                                        <div class="d-flex flex-wrap gap-1">
                                            <?php 
                                            $doc_items = explode('||', $row['doc_list']);
                                            foreach ($doc_items as $di) {
                                                $parts = explode(':', $di, 3);
                                                if (count($parts) === 3) {
                                                    $doc_id = (int)$parts[0];
                                                    $doc_type = htmlspecialchars($parts[1]);
                                                    $doc_name = htmlspecialchars($parts[2]);
                                                    echo "<a href='download.php?id={$doc_id}' target='_blank' class='doc-link-chip' title='{$doc_type}: {$doc_name}'><i class='fas fa-file-pdf text-danger'></i> {$doc_name}</a>";
                                                }
                                            }
                                            ?>
                                        </div>
                                    </div>
                                    <?php endif; ?>

                                    <!-- Action Buttons Footer -->
                                    <div class="card-action-footer mt-auto pt-2">
                                        <a href="stock_in_details.php?id=<?= $row['id'] ?>" class="btn-card-main">
                                            <i class="fas fa-eye"></i> View Details
                                        </a>
                                        <a href="print_stock_in.php?id=<?= $row['id'] ?>" target="_blank" class="btn-card-icon" title="Print Voucher">
                                            <i class="fas fa-print"></i>
                                        </a>
                                        <a href="view_stock_in.php?action=delete&id=<?= $row['id'] ?>" onclick="return confirm('Are you sure you want to delete Stock In #<?= $row['id'] ?>? This will adjust product stock.');" class="btn-card-icon delete" title="Delete Record">
                                            <i class="fas fa-trash-alt"></i>
                                        </a>
                                    </div>

                                </div>
                            </div>
                            <?php endforeach; ?>
                        </div>
                    <?php else: ?>
                        <div class="text-center py-5 bg-white border rounded-4 my-4 shadow-sm">
                            <i class="fas fa-folder-open fa-3x mb-3 text-secondary opacity-50"></i>
                            <h5 class="fw-bold text-dark m-0">No stock in records found</h5>
                            <p class="text-muted small mt-1">Try adjusting your search filters or record a new stock entry.</p>
                        </div>
                    <?php endif; ?>
                </div>

                <!-- 5. VIEW MODE 2: POLISHED DATA TABLE VIEW -->
                <div id="container-table-view" class="table-view-card d-none">
                    <div class="table-responsive">
                        <table class="erp-data-table">
                            <thead>
                                <tr>
                                    <th style="min-width: 140px;">Actions</th>
                                    <th>Company</th>
                                    <th>Unique ID</th>
                                    <th>SL No.</th>
                                    <th>Purbani Serial Range</th>
                                    <th>Product Name</th>
                                    <th>Brand / Model</th>
                                    <th>Manufacturer S/N</th>
                                    <th class="text-center">Qty</th>
                                    <th>SR Date</th>
                                    <th>Challan No.</th>
                                    <th>Purchase From</th>
                                    <th>Status</th>
                                    <th>Assigned User</th>
                                    <th>Attached Files</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php if (count($stock_data) > 0): ?>
                                    <?php foreach ($stock_data as $row): 
                                        $qty = (int)($row['quantity'] ?? 1);
                                        $co = $row['company_code'] ?? '';
                                        $uniq = $row['unique_id'] ?? '';
                                        $sl = $row['sl_no'] ?? '';
                                    ?>
                                    <tr>
                                        <td>
                                            <div class="d-flex align-items-center gap-1">
                                                <a href="stock_in_details.php?id=<?= $row['id'] ?>" class="btn btn-sm btn-outline-primary py-0 px-2 font-weight-bold" style="font-size:0.75rem;">
                                                    <i class="fas fa-eye"></i>
                                                </a>
                                                <a href="print_stock_in.php?id=<?= $row['id'] ?>" target="_blank" class="btn btn-sm btn-outline-secondary py-0 px-2" style="font-size:0.75rem;">
                                                    <i class="fas fa-print"></i>
                                                </a>
                                                <a href="view_stock_in.php?action=delete&id=<?= $row['id'] ?>" onclick="return confirm('Are you sure you want to delete Stock In #<?= $row['id'] ?>? This will adjust product stock.');" class="btn btn-sm btn-outline-danger py-0 px-2" style="font-size:0.75rem;">
                                                    <i class="fas fa-trash-alt"></i>
                                                </a>
                                            </div>
                                        </td>
                                        <td><span class="company-badge-pill font-mono"><?= htmlspecialchars($co) ?></span></td>
                                        <td><span class="font-mono text-secondary"><?= htmlspecialchars($row['unique_id'] ?? '-') ?></span></td>
                                        <td><span class="font-mono text-muted"><?= htmlspecialchars($row['sl_no'] ?? '-') ?></span></td>
                                        <td>
                                            <?php 
                                            if ($qty > 1 && !empty($co) && !empty($uniq) && is_numeric($sl)) {
                                                $end_sl = (int)$sl + $qty - 1;
                                                echo "<span class='font-mono text-primary fw-bold'>{$co}-{$uniq}-{$sl} &rarr; {$co}-{$uniq}-{$end_sl}</span>";
                                            } else {
                                                $purbani_sn = $row['purbani_serial_number'] ?? $row['product_prd_serial_number'] ?? '';
                                                echo "<span class='font-mono fw-bold text-dark'>" . htmlspecialchars($purbani_sn ?: (!empty($co) && !empty($uniq) && !empty($sl) ? "{$co}-{$uniq}-{$sl}" : '-')) . "</span>";
                                            }
                                            ?>
                                        </td>
                                        <td class="fw-bold text-dark"><?= htmlspecialchars($row['product_name'] ?? '') ?></td>
                                        <td class="fw-semibold"><?= htmlspecialchars($row['brand_model'] ?? '-') ?></td>
                                        <td><span class="font-mono text-secondary"><?= htmlspecialchars($row['prd_serial_number'] ?? '-') ?></span></td>
                                        <td class="text-center">
                                            <span class="units-badge"><?= $qty ?></span>
                                        </td>
                                        <td><?= !empty($row['sr_date']) ? htmlspecialchars(fmt_date($row['sr_date'])) : '-' ?></td>
                                        <td><span class="font-mono"><?= htmlspecialchars($row['challan_no'] ?? '-') ?></span></td>
                                        <td class="fw-semibold text-primary"><?= htmlspecialchars($row['purchase_from'] ?? '-') ?></td>
                                        <td>
                                            <?php 
                                            $st = $row['present_status'] ?? 'In Stock';
                                            if ($st === 'In Stock') {
                                                echo '<span class="status-pill in-stock"><i class="fas fa-check-circle"></i> In Stock</span>';
                                            } elseif ($st === 'Assigned') {
                                                echo '<span class="status-pill assigned"><i class="fas fa-user-check"></i> Assigned</span>';
                                            } else {
                                                echo '<span class="status-pill damaged"><i class="fas fa-triangle-exclamation"></i> ' . htmlspecialchars($st) . '</span>';
                                            }
                                            ?>
                                        </td>
                                        <td>
                                            <?php if (!empty($row['purchase_for_user'])): ?>
                                                <span class="fw-semibold text-dark"><i class="fas fa-user me-1 text-secondary"></i> <?= htmlspecialchars($row['purchase_for_user']) ?></span>
                                            <?php else: ?>
                                                <span class="text-muted">-</span>
                                            <?php endif; ?>
                                        </td>
                                        <td>
                                            <?php if (!empty($row['doc_list'])): ?>
                                                <span class="badge bg-light text-dark border font-mono"><?= (int)($row['doc_count'] ?? 0) ?> file(s)</span>
                                            <?php else: ?>
                                                <span class="text-muted small">None</span>
                                            <?php endif; ?>
                                        </td>
                                    </tr>
                                    <?php endforeach; ?>
                                <?php endif; ?>
                            </tbody>
                        </table>
                    </div>
                </div>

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
