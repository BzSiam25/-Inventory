<?php
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}
if (!isset($_SESSION['logged_in']) || !$_SESSION['logged_in']) {
    require_once __DIR__ . '/login_required.php';
    inventory_login_required();
}

require_once 'config.php';

// --------------------------------------------------------------------
// 1. Strict RBAC & Company Branch Resolution from Database
// --------------------------------------------------------------------
$is_super_admin = is_super_admin();
$is_admin = $is_super_admin || is_company_admin();
$user_branch = get_user_company();
if (empty($user_branch)) {
    $user_branch = 'HO';
}

// --------------------------------------------------------------------
// 2. Fetch Active Companies List from Database
// --------------------------------------------------------------------
$all_companies = [];
try {
    $comp_stmt = $pdo->query("SELECT company_code, company_name FROM companies WHERE is_active = 1 ORDER BY id ASC");
    $all_companies = $comp_stmt->fetchAll(PDO::FETCH_ASSOC);
} catch (Exception $e) {}

if (empty($all_companies)) {
    $default_codes = ['HO' => 'Head Office', 'STML' => 'Shohagpur Textiles Mills LTD.', 'KSML' => 'Karim Spinning Mills LTD.', 'KTL' => 'Karim Textile LTD.', 'PFL' => 'Purbani Fabrics LTD.', 'PYDL' => 'Purbani Yarn Dyeing LTD.', 'PRSL' => 'Purbani Rotor Spinning LTD.', 'PSSL' => 'Purbani Synthetic Spinning LTD.', 'PFS' => 'Purbani Fashion LTD.', 'BH' => 'Baridhara Residence'];
    foreach ($default_codes as $code => $name) {
        $all_companies[] = ['company_code' => $code, 'company_name' => $name];
    }
}

// Map for quick company name lookup
$company_names_map = [];
foreach ($all_companies as $c) {
    $company_names_map[$c['company_code']] = $c['company_name'];
}

// Ensure schema contains company_code
try {
    $pdo->exec("ALTER TABLE stock_out ADD COLUMN IF NOT EXISTS company_code VARCHAR(100)");
} catch (PDOException $e) {}

// Clean up any empty company_code entries with graceful fallback
try {
    $pdo->exec("UPDATE stock_out SET company_code = 'HO' WHERE company_code IS NULL OR company_code = ''");
} catch (Exception $e) {}

// Flash message if set
$message = '';
if (isset($_SESSION['flash_message'])) {
    $message = $_SESSION['flash_message'];
    unset($_SESSION['flash_message']);
}

// --------------------------------------------------------------------
// 3. Build Filter Conditions & Company Boundary Scoping
// --------------------------------------------------------------------
require_once __DIR__ . '/stock_out_ledger_helper.php';

$selected_company = 'ALL';
if ($is_super_admin) {
    if (isset($_GET['company']) && trim($_GET['company']) !== '' && strtoupper(trim($_GET['company'])) !== 'ALL') {
        $selected_company = strtoupper(trim($_GET['company']));
    } else {
        $selected_company = 'ALL';
    }
} else {
    $selected_company = $user_branch;
}

$source_filter = strtolower(trim($_GET['source'] ?? 'all'));
if (!in_array($source_filter, ['all', 'new_stock', 'old_stock'], true)) {
    $source_filter = 'all';
}
$search = trim($_GET['search'] ?? '');
$category_filter = trim($_GET['category'] ?? '');
$start_date = trim($_GET['start_date'] ?? '');
$end_date = trim($_GET['end_date'] ?? '');
$per_page_param = trim($_GET['per_page'] ?? '25');
$per_page = ($per_page_param === 'all') ? 999999 : max(5, min(500, (int)$per_page_param));
$page = max(1, (int)($_GET['page'] ?? 1));

$ledger = stock_out_collect_ledger($pdo, [
    'company' => $selected_company,
    'source' => $source_filter,
    'search' => $search,
    'category' => $category_filter,
    'start_date' => $start_date,
    'end_date' => $end_date,
], $company_names_map);

$allFilteredRows = $ledger['records'];
$metrics = $ledger['metrics'];
$distinct_categories = $ledger['categories'];

// --------------------------------------------------------------------
// 4. CSV Export Action (Unified New Stock In + Old Stock In)
// --------------------------------------------------------------------
if (isset($_GET['action']) && $_GET['action'] === 'export_csv') {
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename=stock_out_ledger_' . date('Ymd_His') . '.csv');
    $output = fopen('php://output', 'w');
    fwrite($output, "\xEF\xBB\xBF");
    fputcsv($output, [
        'Record ID', 'Source', 'Issue Date', 'Company', 'Product Name', 'Brand / Model',
        'Category', 'Purbani Serial', 'Hardware Serial', 'Quantity Issued', 'Employee ID',
        'Receiver Name', 'Designation', 'Department', 'Stock Location', 'Condition',
        'Origin / Return Source', 'Previous Holder', 'Original Purchaser', 'Recorded By',
        'Remarks', 'Recorded At'
    ]);
    foreach ($allFilteredRows as $cr) {
        fputcsv($output, [
            $cr['record_key'],
            $cr['source_label'],
            $cr['out_date'],
            $cr['company_code'],
            $cr['product_name'],
            $cr['brand_model'],
            $cr['category'],
            $cr['purbani_serial_number'],
            $cr['hardware_serial'],
            $cr['quantity'],
            $cr['emp_id'],
            $cr['receiver_name'],
            $cr['receiver_designation'],
            $cr['receiver_department'],
            $cr['stock_location'],
            $cr['condition'],
            $cr['source_origin'],
            $cr['previous_holder'],
            $cr['purchase_origin'],
            $cr['recorded_by'],
            $cr['remarks'],
            $cr['created_at'],
        ]);
    }
    fclose($output);
    exit;
}

// --------------------------------------------------------------------
// 5. Summary Metrics & Pagination
// --------------------------------------------------------------------
$total_out_records = $metrics['total_records'];
$total_units_dispatched = $metrics['total_units'];
$new_stock_units = $metrics['new_stock_units'];
$new_stock_records = $metrics['new_stock_records'];
$old_stock_units = $metrics['old_stock_units'];
$old_stock_records = $metrics['old_stock_records'];
$distinct_products_out = $metrics['distinct_products'];
$month_units_dispatched = $metrics['month_units'];

$filtered_count = count($allFilteredRows);
$total_pages = ($per_page_param === 'all') ? 1 : max(1, (int)ceil($filtered_count / $per_page));
$page = min($page, $total_pages);
$offset = ($page - 1) * $per_page;
$stockHistory = ($per_page_param === 'all')
    ? $allFilteredRows
    : array_slice($allFilteredRows, $offset, $per_page);
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Stock Out Ledger - IT Asset Management</title>
    <!-- Bootstrap 5 & FontAwesome & Inter Font -->
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css" rel="stylesheet">
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@300;400;500;600;700;800&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="css/stock_out.css?v=<?= filemtime(__DIR__ . '/css/stock_out.css') ?>">
    <link rel="stylesheet" href="css/universal_report.css?v=<?= filemtime(__DIR__ . '/css/universal_report.css') ?>">
    <style>
        @page { size: A4 landscape; margin: 0 !important; }
        @media print {
            .sidebar-column, .sidebar-backdrop, .inventory-sidebar-resizer, #superAdminSystemPausedBar, .modal, .modal-backdrop {
                display: none !important;
            }
            body.stock-out-page,
            body.stock-out-page > .container-fluid > .row {
                display: block !important;
                background: #fff !important;
            }
            #stockOutWorkspace {
                width: 100% !important;
                max-width: 100% !important;
                padding: 10mm !important;
                margin: 0 !important;
                height: auto !important;
                overflow: visible !important;
            }
            #stockOutWorkspace > :not(.so-print-sheet) {
                display: none !important;
            }
            .so-print-sheet {
                display: block !important;
                border: 0 !important;
                border-radius: 0 !important;
                box-shadow: none !important;
                padding: 0 !important;
            }
        }
    </style>
</head>
<body class="stock-out-page">
<div class="container-fluid p-0">
    <div class="row g-0">
        <?php include 'sidebar.php'; ?>
        <main class="col-md-9 col-lg-10 stock-workspace" id="stockOutWorkspace">

            <?php
            $export_params = $_GET;
            $export_params['action'] = 'export_csv';
            $export_url = 'stock_out.php?' . http_build_query($export_params);
            $active_filter_count = (int)($search !== '')
                + (int)($source_filter !== 'all')
                + (int)($category_filter !== '' && strtoupper($category_filter) !== 'ALL')
                + (int)($start_date !== '')
                + (int)($end_date !== '')
                + (int)($is_super_admin && $selected_company !== 'ALL');
            ?>

            <!-- Top Header & Breadcrumb Strip -->
            <header class="so-header-strip">
                <div class="so-header-left">
                    <button type="button" class="btn btn-sm btn-outline-secondary d-md-none mobile-sidebar-toggle" aria-label="Open navigation menu">
                        <i class="fas fa-bars"></i>
                    </button>
                    <div class="so-icon-badge" title="Stock Out History">
                        <i class="fas fa-boxes-packing"></i>
                    </div>
                    <div class="so-title-group">
                        <nav class="so-breadcrumb" aria-label="Breadcrumb">
                            <a href="dashboard.php">Dashboard</a>
                            <i class="fas fa-chevron-right" aria-hidden="true"></i>
                            <a href="stock_in.php">Product Tracking</a>
                            <i class="fas fa-chevron-right" aria-hidden="true"></i>
                            <span class="text-dark fw-semibold" aria-current="page">Stock Out</span>
                        </nav>
                        <div class="so-title-row">
                            <h1 class="so-page-title">Stock Out Ledger</h1>
                            <span class="so-scope-pill" title="<?= htmlspecialchars($company_names_map[$selected_company] ?? $selected_company) ?>">
                                <i class="fas <?= $is_super_admin ? 'fa-building' : 'fa-lock' ?>"></i>
                                <?= $selected_company === 'ALL' ? 'All Companies (' . count($all_companies) . ')' : htmlspecialchars($selected_company . ' - ' . ($company_names_map[$selected_company] ?? '')) ?>
                            </span>
                        </div>
                    </div>
                </div>
                <div class="so-header-actions">
                    <a href="stock_in.php" class="so-btn" title="Navigate to New Stock In page">
                        <i class="fas fa-box-open text-primary"></i> New Stock In
                    </a>
                    <a href="old_stock_in.php" class="so-btn" title="Navigate to Old Stock In page">
                        <i class="fas fa-rotate-left text-warning"></i> Old Stock In
                    </a>
                    <a href="<?= htmlspecialchars($export_url) ?>" class="so-btn so-btn-primary" id="exportStockOut" title="Export current filtered list to CSV">
                        <i class="fas fa-file-csv"></i> Export CSV
                    </a>
                    <button type="button" onclick="window.print()" class="so-btn" id="printStockOutBtn" title="Print Stock Out Report (A4 Universal Format)">
                        <i class="fas fa-print text-primary"></i> Print Report
                    </button>
                </div>
            </header>

            <?= $message ?>

            <!-- Compact Metrics Summary Row -->
            <section class="so-metrics-row" aria-label="Stock out summary metrics">
                <article class="so-metric-tile">
                    <div class="so-metric-info">
                        <span class="so-metric-label">Total Stocked Out</span>
                        <strong class="so-metric-num"><?= number_format($total_units_dispatched) ?> <small class="so-metric-sub">(<?= number_format($total_out_records) ?> rec)</small></strong>
                    </div>
                    <div class="so-metric-icon-box so-icon-blue" title="Combined units issued from New Stock In and Old Stock In">
                        <i class="fas fa-boxes-stacked"></i>
                    </div>
                </article>
                <article class="so-metric-tile">
                    <div class="so-metric-info">
                        <span class="so-metric-label">From New Stock In</span>
                        <strong class="so-metric-num"><?= number_format($new_stock_units) ?> <small class="so-metric-sub">(<?= number_format($new_stock_records) ?> rec)</small></strong>
                    </div>
                    <div class="so-metric-icon-box so-icon-emerald" title="Dispatched from New Stock In">
                        <i class="fas fa-box-open"></i>
                    </div>
                </article>
                <article class="so-metric-tile">
                    <div class="so-metric-info">
                        <span class="so-metric-label">From Old Stock In</span>
                        <strong class="so-metric-num"><?= number_format($old_stock_units) ?> <small class="so-metric-sub">(<?= number_format($old_stock_records) ?> rec)</small></strong>
                    </div>
                    <div class="so-metric-icon-box so-icon-purple" title="Reassigned / stocked out from Old Stock In">
                        <i class="fas fa-rotate-left"></i>
                    </div>
                </article>
                <article class="so-metric-tile">
                    <div class="so-metric-info">
                        <span class="so-metric-label">Issued This Month</span>
                        <strong class="so-metric-num"><?= number_format($month_units_dispatched) ?></strong>
                    </div>
                    <div class="so-metric-icon-box so-icon-amber" title="<?= date('F Y') ?> units dispatched (New + Old)">
                        <i class="fas fa-calendar-check"></i>
                    </div>
                </article>
            </section>

            <!-- Compact Unified Filter Toolbar -->
            <div class="so-filter-card">
                <form method="GET" action="stock_out.php" id="filterForm" role="search" aria-label="Filter stock out ledger">
                    <input type="hidden" name="per_page" id="filterPerPage" value="<?= htmlspecialchars($per_page_param) ?>">
                    <div class="so-filter-form">
                        <div class="so-filter-search">
                            <label for="stockSearch" class="so-filter-label">Search records</label>
                            <i class="fas fa-search" aria-hidden="true"></i>
                            <input id="stockSearch" type="search" name="search" class="form-control so-form-control" placeholder="Search product, serial, employee ID/name, remarks..." value="<?= htmlspecialchars($search) ?>">
                        </div>

                        <div class="so-filter-item">
                            <label for="stockSource" class="so-filter-label">Stock source</label>
                            <select name="source" id="stockSource" class="form-select so-form-select" title="Filter by New Stock In or Old Stock In">
                                <option value="all" <?= $source_filter === 'all' ? 'selected' : '' ?>>All Sources</option>
                                <option value="new_stock" <?= $source_filter === 'new_stock' ? 'selected' : '' ?>>New Stock In</option>
                                <option value="old_stock" <?= $source_filter === 'old_stock' ? 'selected' : '' ?>>Old Stock In</option>
                            </select>
                        </div>

                        <?php if ($is_super_admin): ?>
                            <div class="so-filter-item">
                                <label for="stockCompany" class="so-filter-label">Company</label>
                                <select name="company" id="stockCompany" class="form-select so-form-select" title="Filter by company branch">
                                    <option value="ALL" <?= $selected_company === 'ALL' ? 'selected' : '' ?>>All Companies</option>
                                    <?php foreach ($all_companies as $cmp): ?>
                                        <option value="<?= htmlspecialchars($cmp['company_code']) ?>" <?= $selected_company === $cmp['company_code'] ? 'selected' : '' ?>>
                                            <?= htmlspecialchars($cmp['company_code'] . ' - ' . $cmp['company_name']) ?>
                                        </option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                        <?php else: ?>
                            <input type="hidden" name="company" value="<?= htmlspecialchars($user_branch) ?>">
                        <?php endif; ?>

                        <div class="so-filter-item">
                            <label for="stockCategory" class="so-filter-label">Product category</label>
                            <select name="category" id="stockCategory" class="form-select so-form-select" title="Filter by product category">
                                <option value="">All Categories</option>
                                <?php foreach ($distinct_categories as $cat): ?>
                                    <option value="<?= htmlspecialchars($cat) ?>" <?= $category_filter === $cat ? 'selected' : '' ?>>
                                        <?= htmlspecialchars($cat) ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>

                        <div class="so-filter-date" title="Start date filter">
                            <label for="stockStartDate" class="so-filter-label">From date</label>
                            <input id="stockStartDate" type="date" name="start_date" class="form-control so-form-control" value="<?= htmlspecialchars($start_date) ?>" aria-label="From date">
                        </div>

                        <div class="so-filter-date" title="End date filter">
                            <label for="stockEndDate" class="so-filter-label">To date</label>
                            <input id="stockEndDate" type="date" name="end_date" class="form-control so-form-control" value="<?= htmlspecialchars($end_date) ?>" aria-label="To date">
                        </div>

                        <div class="so-filter-actions">
                            <button type="submit" class="so-btn-filter" title="Apply selected filters">
                                <i class="fas fa-filter"></i> Filter
                            </button>
                            <a href="stock_out.php" class="so-btn-reset" id="resetFilters" title="Clear all active filters">
                                <i class="fas fa-rotate-left"></i> Reset
                            </a>
                            <?php if ($active_filter_count > 0): ?>
                                <span class="so-filter-badge" title="<?= $active_filter_count ?> filters active"><?= $active_filter_count ?> active</span>
                            <?php endif; ?>
                        </div>
                    </div>
                </form>
            </div>

            <!-- Ledger Table Card (Fixed Viewport, Internal Scroll Only) -->
            <div class="so-table-card">
                <div class="so-table-card-header">
                    <div class="d-flex align-items-center gap-2 flex-wrap">
                        <h2 class="so-table-card-title">
                            <i class="fas fa-clock-rotate-left text-primary"></i>
                            Dispatch History
                            <span class="so-badge-count"><?= number_format($filtered_count) ?> records</span>
                        </h2>
                        <div class="so-source-tabs" role="navigation" aria-label="Filter by stock source">
                            <?php
                            $tabBase = $_GET;
                            unset($tabBase['page'], $tabBase['action']);
                            foreach ([
                                'all' => ['All', $total_out_records],
                                'new_stock' => ['New Stock In', $new_stock_records],
                                'old_stock' => ['Old Stock In', $old_stock_records],
                            ] as $sKey => [$sTitle, $sCnt]):
                                $tabBase['source'] = $sKey;
                                $tabHref = 'stock_out.php?' . http_build_query($tabBase);
                            ?>
                            <a href="<?= htmlspecialchars($tabHref) ?>" class="so-source-tab <?= $source_filter === $sKey ? 'active' : '' ?>">
                                <?= htmlspecialchars($sTitle) ?> <span><?= number_format($sCnt) ?></span>
                            </a>
                            <?php endforeach; ?>
                        </div>
                    </div>
                    <span class="so-sort-indicator">
                        <i class="fas fa-arrow-down-wide-short text-primary"></i> Newest First
                    </span>
                </div>

                <div class="ledger-table-container" tabindex="0" role="region" aria-label="Stock out records. Scroll here to view more rows; column headings remain visible.">
                    <table class="table table-hover align-middle ledger-table">
                        <caption class="visually-hidden">Stock out history records from New Stock In and Old Stock In</caption>
                        <thead>
                            <tr>
                                <th scope="col" style="width: 10%;">Issue date</th>
                                <th scope="col" style="width: 12%;">Source</th>
                                <th scope="col" style="width: 24%;">Product &amp; Serial</th>
                                <th scope="col" style="width: 13%;">Category</th>
                                <th scope="col" style="width: 7%;">Company</th>
                                <th scope="col" style="width: 5%;" class="text-center">Qty</th>
                                <th scope="col" style="width: 21%;">Received by</th>
                                <th scope="col" style="width: 8%;" class="text-center">Details</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php if (!empty($stockHistory)): ?>
                                <?php
                                foreach ($stockHistory as $row):
                                    $is_old = ($row['source_type'] === 'old_stock');
                                    $rec_name = $row['receiver_name'] ?: 'Unknown';
                                    $rec_dept = $row['receiver_department'] ?: '';
                                    $rec_desig = $row['receiver_designation'] ?: '';
                                    $co = $row['company_code'] ?: 'HO';
                                    $product_label = $row['product_name'] ?: 'Device';
                                    $brand_label = $row['brand_model'] ?: '';
                                    $psn_label = $row['purbani_serial_number'] ?: '';
                                    $hw_label = $row['hardware_serial'] ?: '';
                                    $date_label = !empty($row['out_date']) ? date('d M Y', strtotime($row['out_date'])) : 'N/A';

                                    $detail_payload = [
                                        'id' => $row['record_key'],
                                        'source_type' => $row['source_type'],
                                        'source_label' => $row['source_label'],
                                        'source_origin' => $row['source_origin'],
                                        'date' => $date_label,
                                        'company' => $co . ' (' . ($company_names_map[$co] ?? $co) . ')',
                                        'product' => $product_label,
                                        'brand_model' => $brand_label,
                                        'category' => $row['category'] ?: 'General',
                                        'qty' => (int)$row['quantity'],
                                        'purbani_serial' => $psn_label,
                                        'current_tag' => $row['current_asset_tag'] ?: '',
                                        'hardware_serial' => $hw_label,
                                        'empid' => $row['emp_id'] ?: '',
                                        'empname' => $rec_name,
                                        'desig' => $rec_desig,
                                        'dept' => trim($rec_dept . ($row['receiver_section'] ? ' / ' . $row['receiver_section'] : '')),
                                        'stock_location' => $row['stock_location'] ?: '',
                                        'condition' => $row['condition'] ?: '',
                                        'cycle' => (int)($row['cycle'] ?? 0),
                                        'previous_holder' => $row['previous_holder'] ?: '',
                                        'purchase_origin' => $row['purchase_origin'] ?: '',
                                        'vendor' => $row['vendor'] ?: '',
                                        'challan_no' => $row['challan_no'] ?: '',
                                        'requisition_id' => $row['requisition_id'] ?: '',
                                        'warranty_period' => $row['warranty_period'] ?: '',
                                        'recorded_by' => $row['recorded_by'] ?: '',
                                        'remarks' => $row['remarks'] ?: '',
                                        'created' => $row['created_at'] ?: '',
                                    ];
                                ?>
                                <tr>
                                    <td class="so-clean-date" title="Record #<?= htmlspecialchars($row['record_key']) ?>"><?= htmlspecialchars($date_label) ?></td>
                                    <td>
                                        <span class="so-source-badge <?= $is_old ? 'so-source-old' : 'so-source-new' ?>">
                                            <i class="fas <?= $is_old ? 'fa-rotate-left' : 'fa-box-open' ?>"></i>
                                            <?= htmlspecialchars($row['source_label']) ?>
                                        </span>
                                    </td>
                                    <td>
                                        <div class="so-clean-product" title="<?= htmlspecialchars($product_label . ($brand_label ? ' · ' . $brand_label : '')) ?>">
                                            <?= htmlspecialchars($product_label) ?>
                                            <?php if ($brand_label !== ''): ?>
                                                <span class="so-product-model">· <?= htmlspecialchars($brand_label) ?></span>
                                            <?php endif; ?>
                                        </div>
                                        <?php if ($psn_label !== '' || $hw_label !== ''): ?>
                                            <div class="so-serial-sub">
                                                <?php if ($psn_label !== ''): ?><span class="so-serial-chip"><?= htmlspecialchars($psn_label) ?></span><?php endif; ?>
                                                <?php if ($hw_label !== ''): ?><span class="so-hw-chip" title="Hardware S/N">S/N: <?= htmlspecialchars($hw_label) ?></span><?php endif; ?>
                                            </div>
                                        <?php endif; ?>
                                    </td>
                                    <td><div class="so-clean-category" title="<?= htmlspecialchars($row['category'] ?: 'General') ?>"><?= htmlspecialchars($row['category'] ?: 'General') ?></div></td>
                                    <td title="<?= htmlspecialchars($company_names_map[$co] ?? $co) ?>"><?= htmlspecialchars($co) ?></td>
                                    <td class="text-center so-clean-quantity"><?= (int)$row['quantity'] ?></td>
                                    <td>
                                        <div class="so-clean-receiver" title="<?= htmlspecialchars('ID: ' . ($row['emp_id'] ?: 'N/A') . ($rec_dept ? ' · ' . $rec_dept : '')) ?>"><?= htmlspecialchars($rec_name) ?></div>
                                        <div class="so-receiver-sub">
                                            <?= htmlspecialchars(implode(' · ', array_filter([
                                                $row['emp_id'] ? 'ID: ' . $row['emp_id'] : '',
                                                $rec_dept ?: $rec_desig,
                                            ]))) ?>
                                        </div>
                                    </td>
                                    <td class="text-center">
                                        <button type="button" class="btn-action-view btn-view-details"
                                                title="View full stock-out details"
                                                aria-label="View details for dispatch #<?= htmlspecialchars($row['record_key']) ?>"
                                                data-detail="<?= htmlspecialchars(json_encode($detail_payload, JSON_UNESCAPED_UNICODE), ENT_QUOTES, 'UTF-8') ?>">
                                            View
                                        </button>
                                    </td>
                                </tr>
                                <?php endforeach; ?>
                            <?php else: ?>
                                <tr>
                                    <td colspan="8">
                                        <div class="so-empty-state">
                                            <div class="so-empty-icon"><i class="fas fa-box-open"></i></div>
                                            <h3 class="so-empty-title">No dispatches found</h3>
                                            <p class="so-empty-desc">No New Stock In or Old Stock In stock-out records match your selected filters.</p>
                                            <a href="stock_out.php" class="so-btn so-btn-primary">Clear all filters</a>
                                        </div>
                                    </td>
                                </tr>
                            <?php endif; ?>
                        </tbody>
                    </table>
                </div>

                <!-- Compact Pagination Footer (Pinned at table bottom) -->
                <div class="so-pagination-bar">
                    <div class="so-pagination-info">
                        Showing <b><?= $filtered_count > 0 ? $offset + 1 : 0 ?></b> to <b><?= min($offset + $per_page, $filtered_count) ?></b> of <b><?= number_format($filtered_count) ?></b> records
                    </div>

                    <div class="so-per-page-group">
                        <label for="quickPerPage" class="mb-0">Rows:</label>
                        <select id="quickPerPage" class="form-select so-per-page-select" onchange="changePerPage(this.value)">
                            <?php foreach (['10', '25', '50', '100', 'all'] as $size): ?>
                                <option value="<?= $size ?>" <?= $per_page_param === $size ? 'selected' : '' ?>>
                                    <?= $size === 'all' ? 'All' : $size ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>

                    <?php if ($total_pages > 1): ?>
                    <nav class="so-pagination-nav" aria-label="Dispatch history pagination">
                        <ul class="pagination pagination-sm mb-0">
                            <?php
                            $query_params = $_GET;

                            // First Page Link
                            if ($page > 1) {
                                $query_params['page'] = 1;
                                echo '<li class="page-item"><a class="page-link" href="stock_out.php?' . http_build_query($query_params) . '" title="First Page"><i class="fas fa-angles-left"></i></a></li>';
                            } else {
                                echo '<li class="page-item disabled"><span class="page-link"><i class="fas fa-angles-left"></i></span></li>';
                            }

                            // Previous Page Link
                            if ($page > 1) {
                                $query_params['page'] = $page - 1;
                                echo '<li class="page-item"><a class="page-link" href="stock_out.php?' . http_build_query($query_params) . '" title="Previous Page"><i class="fas fa-chevron-left"></i></a></li>';
                            } else {
                                echo '<li class="page-item disabled"><span class="page-link"><i class="fas fa-chevron-left"></i></span></li>';
                            }

                            // Windowed Page Numbers
                            $start_p = max(1, $page - 2);
                            $end_p = min($total_pages, $page + 2);
                            if ($start_p > 1) {
                                $query_params['page'] = 1;
                                echo '<li class="page-item"><a class="page-link" href="stock_out.php?' . http_build_query($query_params) . '">1</a></li>';
                                if ($start_p > 2) echo '<li class="page-item disabled"><span class="page-link">&hellip;</span></li>';
                            }
                            for ($p_idx = $start_p; $p_idx <= $end_p; $p_idx++) {
                                $query_params['page'] = $p_idx;
                                $active = ($p_idx == $page) ? 'active' : '';
                                echo '<li class="page-item ' . $active . '"><a class="page-link" href="stock_out.php?' . http_build_query($query_params) . '">' . $p_idx . '</a></li>';
                            }
                            if ($end_p < $total_pages) {
                                if ($end_p < $total_pages - 1) echo '<li class="page-item disabled"><span class="page-link">&hellip;</span></li>';
                                $query_params['page'] = $total_pages;
                                echo '<li class="page-item"><a class="page-link" href="stock_out.php?' . http_build_query($query_params) . '">' . $total_pages . '</a></li>';
                            }

                            // Next Page Link
                            if ($page < $total_pages) {
                                $query_params['page'] = $page + 1;
                                echo '<li class="page-item"><a class="page-link" href="stock_out.php?' . http_build_query($query_params) . '" title="Next Page"><i class="fas fa-chevron-right"></i></a></li>';
                            } else {
                                echo '<li class="page-item disabled"><span class="page-link"><i class="fas fa-chevron-right"></i></span></li>';
                            }

                            // Last Page Link
                            if ($page < $total_pages) {
                                $query_params['page'] = $total_pages;
                                echo '<li class="page-item"><a class="page-link" href="stock_out.php?' . http_build_query($query_params) . '" title="Last Page"><i class="fas fa-angles-right"></i></a></li>';
                            } else {
                                echo '<li class="page-item disabled"><span class="page-link"><i class="fas fa-angles-right"></i></span></li>';
                            }
                            ?>
                        </ul>
                    </nav>
                    <?php endif; ?>
                </div>
            </div>

            <!-- Printable A4 Report Sheet (Universal Report Format) -->
            <?php
            $printScopeLabel = $selected_company === 'ALL'
                ? 'All Companies (' . count($all_companies) . ')'
                : ($selected_company . ' — ' . ($company_names_map[$selected_company] ?? $selected_company));
            $printSourceLabel = match ($source_filter) {
                'new_stock' => 'New Stock In',
                'old_stock' => 'Old Stock In',
                default => 'All Sources (New + Old)',
            };
            $printPeriodLabel = ($start_date !== '' || $end_date !== '')
                ? (($start_date !== '' ? $start_date : 'Start') . ' to ' . ($end_date !== '' ? $end_date : 'Present'))
                : 'All Dates';
            $printActor = trim((string)($_SESSION['name'] ?? $_SESSION['user_name'] ?? $_SESSION['emp_id'] ?? 'System'));
            $printFilteredUnits = array_sum(array_map(static fn(array $r): int => (int)($r['quantity'] ?? 0), $allFilteredRows));
            ?>
            <article class="ur-sheet so-print-sheet d-none d-print-block" aria-label="Printable Stock Out Report">
                <header class="ur-sheet-header">
                    <div class="ur-brand">
                        <img src="img/logo_purbani.png" alt="Purbani Group" class="ur-logo" onerror="this.hidden=true">
                        <div>
                            <p class="ur-org">PURBANI GROUP · IT ASSET MANAGEMENT</p>
                            <h2>Stock Out Ledger Report</h2>
                        </div>
                    </div>
                    <dl class="ur-sheet-meta">
                        <div><dt>Office Scope</dt><dd><?= htmlspecialchars($printScopeLabel) ?></dd></div>
                        <div><dt>Stock Source</dt><dd><?= htmlspecialchars($printSourceLabel) ?></dd></div>
                        <div><dt>Activity Period</dt><dd><?= htmlspecialchars($printPeriodLabel) ?></dd></div>
                        <?php if ($category_filter !== ''): ?>
                        <div><dt>Category</dt><dd><?= htmlspecialchars($category_filter) ?></dd></div>
                        <?php endif; ?>
                        <div><dt>Generated By</dt><dd><?= htmlspecialchars($printActor) ?></dd></div>
                        <div><dt>Generated At</dt><dd><?= htmlspecialchars(date('d M Y, h:i A')) ?></dd></div>
                    </dl>
                </header>

                <section class="ur-section">
                    <h3>1. Executive KPI Summary</h3>
                    <div class="ur-kpi-grid">
                        <div class="ur-kpi ur-kpi-total"><span>Total Stocked Out</span><strong><?= number_format($total_units_dispatched) ?></strong></div>
                        <div class="ur-kpi"><span>From New Stock In</span><strong><?= number_format($new_stock_units) ?></strong></div>
                        <div class="ur-kpi"><span>From Old Stock In</span><strong><?= number_format($old_stock_units) ?></strong></div>
                        <div class="ur-kpi"><span>Issued This Month</span><strong><?= number_format($month_units_dispatched) ?></strong></div>
                        <div class="ur-kpi ur-kpi-spend"><span>Filtered Records</span><strong><?= number_format($filtered_count) ?></strong></div>
                    </div>
                </section>

                <section class="ur-section">
                    <h3>2. Stock Out Dispatch Ledger <small>(<?= number_format($filtered_count) ?> records)</small></h3>
                    <?php if (!empty($allFilteredRows)): ?>
                    <div class="ur-table-wrap">
                        <table class="ur-table ur-table-compact">
                            <thead>
                                <tr>
                                    <th>#</th>
                                    <th>Issue Date</th>
                                    <th>Source</th>
                                    <th>Product &amp; Model</th>
                                    <th>Tag / Serial</th>
                                    <th>Category</th>
                                    <th>Company</th>
                                    <th class="num">Qty</th>
                                    <th>Received By</th>
                                    <th>Issued By</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($allFilteredRows as $idx => $pr):
                                    $prDate = !empty($pr['out_date']) ? date('d M Y', strtotime($pr['out_date'])) : '—';
                                    $prTag = trim((string)($pr['purbani_serial_number'] ?: $pr['current_asset_tag'] ?: ''));
                                    $prHw = trim((string)($pr['hardware_serial'] ?: ''));
                                    $prRec = trim((string)($pr['receiver_name'] ?: 'Unknown'));
                                    $prEmp = trim((string)($pr['emp_id'] ?: ''));
                                    $prDept = trim((string)($pr['receiver_department'] ?: ''));
                                ?>
                                <tr>
                                    <td class="ur-mono"><?= $idx + 1 ?></td>
                                    <td class="ur-mono"><?= htmlspecialchars($prDate) ?></td>
                                    <td><?= htmlspecialchars($pr['source_label'] ?? '') ?></td>
                                    <td>
                                        <strong><?= htmlspecialchars($pr['product_name'] ?: 'Device') ?></strong>
                                        <?php if (!empty($pr['brand_model'])): ?>
                                            <br><small><?= htmlspecialchars($pr['brand_model']) ?></small>
                                        <?php endif; ?>
                                    </td>
                                    <td class="ur-mono">
                                        <?= $prTag !== '' ? htmlspecialchars($prTag) : '' ?>
                                        <?= ($prTag !== '' && $prHw !== '') ? '<br>' : '' ?>
                                        <?= $prHw !== '' ? '<small>S/N: ' . htmlspecialchars($prHw) . '</small>' : ($prTag === '' ? '—' : '') ?>
                                    </td>
                                    <td><?= htmlspecialchars($pr['category'] ?: 'General') ?></td>
                                    <td><span class="ur-code"><?= htmlspecialchars($pr['company_code'] ?: 'HO') ?></span></td>
                                    <td class="num"><?= (int)($pr['quantity'] ?? 1) ?></td>
                                    <td>
                                        <?= htmlspecialchars($prRec) ?>
                                        <?php if ($prEmp !== '' || $prDept !== ''): ?>
                                            <br><small><?= htmlspecialchars(implode(' · ', array_filter([$prEmp ? 'ID: ' . $prEmp : '', $prDept]))) ?></small>
                                        <?php endif; ?>
                                    </td>
                                    <td><?= htmlspecialchars($pr['recorded_by'] ?: '—') ?></td>
                                </tr>
                                <?php endforeach; ?>
                            </tbody>
                            <tfoot>
                                <tr>
                                    <td colspan="7">Total Filtered Dispatches</td>
                                    <td class="num"><?= number_format($printFilteredUnits) ?></td>
                                    <td colspan="2"></td>
                                </tr>
                            </tfoot>
                        </table>
                    </div>
                    <?php else: ?>
                    <p class="ur-empty">No stock out records match the selected filters.</p>
                    <?php endif; ?>
                </section>

                <footer class="ur-signatures">
                    <div class="ur-sig-col"><span>Prepared By</span><small>IT Operations / Store</small></div>
                    <div class="ur-sig-col"><span>Reviewed By</span><small>IT Manager / Admin</small></div>
                    <div class="ur-sig-col"><span>Approved By</span><small>Head of IT / Management</small></div>
                </footer>
            </article>

        </main>
    </div>
</div>

<!-- ============================================================================== -->
<!-- MODAL: TRANSACTION DETAILS VIEW -->
<!-- ============================================================================== -->
<div class="modal fade" id="viewDetailsModal" tabindex="-1" aria-labelledby="dispatchDetailsTitle" aria-hidden="true">
    <div class="modal-dialog modal-lg modal-dialog-centered modal-dialog-scrollable">
        <div class="modal-content so-modal-content">
            <div class="modal-header so-modal-header">
                <h5 class="modal-title" id="dispatchDetailsTitle">
                    <i class="fas fa-file-invoice text-info"></i> Stock Out Record #<span id="dtl_id"></span>
                </h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body so-modal-body">
                <table class="table table-bordered so-modal-table">
                    <tbody>
                        <tr>
                            <th scope="row" style="width: 30%;">Stock Source</th>
                            <td id="dtl_source"></td>
                        </tr>
                        <tr>
                            <th scope="row">Dispatch / Handover Date</th>
                            <td id="dtl_date" class="fw-semibold"></td>
                        </tr>
                        <tr>
                            <th scope="row">Company Branch</th>
                            <td id="dtl_company"></td>
                        </tr>
                        <tr>
                            <th scope="row">Product &amp; Model</th>
                            <td>
                                <div id="dtl_product" class="fw-bold text-dark"></div>
                                <div id="dtl_brand_model" class="text-muted small"></div>
                            </td>
                        </tr>
                        <tr>
                            <th scope="row">Category &amp; Quantity</th>
                            <td id="dtl_category_qty"></td>
                        </tr>
                        <tr id="dtl_serial_row">
                            <th scope="row">Asset Tag / Hardware S/N</th>
                            <td id="dtl_serials"></td>
                        </tr>
                        <tr id="dtl_condition_row">
                            <th scope="row">Condition &amp; Stock Location</th>
                            <td id="dtl_condition_loc"></td>
                        </tr>
                        <tr>
                            <th scope="row">Received By (Employee)</th>
                            <td>
                                <div id="dtl_empname" class="fw-bold text-dark"></div>
                                <div id="dtl_empmeta" class="text-muted small"></div>
                            </td>
                        </tr>
                        <tr id="dtl_prev_holder_row" class="d-none">
                            <th scope="row">Returned By (Previous User)</th>
                            <td id="dtl_prev_holder"></td>
                        </tr>
                        <tr id="dtl_purchase_origin_row" class="d-none">
                            <th scope="row">Original Purchased For</th>
                            <td id="dtl_purchase_origin"></td>
                        </tr>
                        <tr id="dtl_procurement_row" class="d-none">
                            <th scope="row">Vendor / Challan / Warranty</th>
                            <td id="dtl_procurement"></td>
                        </tr>
                        <tr id="dtl_recorded_by_row" class="d-none">
                            <th scope="row">Recorded By</th>
                            <td id="dtl_recorded_by"></td>
                        </tr>
                        <tr>
                            <th scope="row">Remarks / Handover Note</th>
                            <td id="dtl_remarks" style="word-break: break-word;"></td>
                        </tr>
                        <tr>
                            <th scope="row">System Timestamp</th>
                            <td id="dtl_created" class="text-muted small font-monospace"></td>
                        </tr>
                    </tbody>
                </table>
            </div>
            <div class="modal-footer so-modal-footer">
                <button type="button" class="so-btn" data-bs-dismiss="modal">Close</button>
            </div>
        </div>
    </div>
</div>

<script src="https://code.jquery.com/jquery-3.6.0.min.js"></script>
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
<script>
function changePerPage(perPageVal) {
    const url = new URL(window.location.href);
    url.searchParams.set('per_page', perPageVal);
    url.searchParams.set('page', '1');
    window.location.href = url.toString();
}

$(document).ready(function() {
    var lastDispatchButton = null;

    // Synchronize per-page hidden input when filter form is submitted
    $('#filterForm').on('submit', function() {
        $('#filterPerPage').val($('#quickPerPage').val());
    });

    // Populate and open full details modal
    $('.btn-view-details').on('click', function() {
        lastDispatchButton = this;
        var d = {};
        try {
            d = JSON.parse($(this).attr('data-detail') || '{}');
        } catch (e) {}

        $('#dtl_id').text(d.id || '');
        var isOld = d.source_type === 'old_stock';
        var srcWrap = $('#dtl_source').empty();
        srcWrap.append(
            $('<span>').addClass('so-source-badge ' + (isOld ? 'so-source-old' : 'so-source-new')).text(d.source_label || '')
        );
        if (d.source_origin && d.source_origin !== d.source_label) {
            srcWrap.append($('<span>').addClass('text-muted small ms-2').text(d.source_origin));
        }
        if (d.cycle && d.cycle > 0) {
            srcWrap.append($('<span>').addClass('badge bg-light text-secondary border ms-2').text('Cycle #' + d.cycle));
        }

        $('#dtl_date').text(d.date || 'N/A');
        $('#dtl_company').empty().append($('<span>').addClass('badge-company-pill').text(d.company || ''));
        $('#dtl_product').text(d.product || 'N/A');
        $('#dtl_brand_model').text(d.brand_model ? ('Brand / Model: ' + d.brand_model) : '');

        var catQty = $('#dtl_category_qty').empty();
        catQty.append($('<span>').addClass('so-cat-pill me-2').text(d.category || 'General'));
        catQty.append($('<span>').addClass('badge-qty-pill').text((d.qty || 1) + ' unit(s) issued'));

        var serCell = $('#dtl_serials').empty();
        var hasSerial = false;
        if (d.purbani_serial) {
            hasSerial = true;
            serCell.append($('<span>').addClass('so-serial-chip me-2').text('Tag: ' + d.purbani_serial));
        }
        if (d.current_tag && d.current_tag !== d.purbani_serial) {
            hasSerial = true;
            serCell.append($('<span>').addClass('badge bg-info-subtle text-info-emphasis border me-2').text('Current Tag: ' + d.current_tag));
        }
        if (d.hardware_serial) {
            hasSerial = true;
            serCell.append($('<span>').addClass('so-hw-chip').text('Hardware S/N: ' + d.hardware_serial));
        }
        $('#dtl_serial_row').toggleClass('d-none', !hasSerial);

        var condParts = [];
        if (d.condition) condParts.push('Condition: ' + d.condition);
        if (d.stock_location) condParts.push('From: ' + d.stock_location);
        $('#dtl_condition_loc').text(condParts.join(' · '));
        $('#dtl_condition_row').toggleClass('d-none', condParts.length === 0);

        $('#dtl_empname').text(d.empname || 'Unknown');
        var meta = 'ID: ' + (d.empid || 'N/A');
        if (d.desig) meta += ' · ' + d.desig;
        if (d.dept) meta += ' · ' + d.dept;
        $('#dtl_empmeta').text(meta);

        $('#dtl_prev_holder').text(d.previous_holder || '');
        $('#dtl_prev_holder_row').toggleClass('d-none', !d.previous_holder);

        $('#dtl_purchase_origin').text(d.purchase_origin || '');
        $('#dtl_purchase_origin_row').toggleClass('d-none', !d.purchase_origin);

        var procParts = [];
        if (d.vendor) procParts.push('Vendor: ' + d.vendor);
        if (d.challan_no) procParts.push('Challan: ' + d.challan_no);
        if (d.requisition_id) procParts.push('Requisition: ' + d.requisition_id);
        if (d.warranty_period) procParts.push('Warranty: ' + d.warranty_period);
        $('#dtl_procurement').text(procParts.join(' · '));
        $('#dtl_procurement_row').toggleClass('d-none', procParts.length === 0);

        $('#dtl_recorded_by').text(d.recorded_by || '');
        $('#dtl_recorded_by_row').toggleClass('d-none', !d.recorded_by);

        $('#dtl_remarks').text(d.remarks || 'None provided');
        $('#dtl_created').text(d.created || 'N/A');

        var modal = bootstrap.Modal.getOrCreateInstance(document.getElementById('viewDetailsModal'));
        modal.show();
    });

    $('#viewDetailsModal').on('hidden.bs.modal', function() {
        if (lastDispatchButton) {
            lastDispatchButton.focus();
        }
    });
});
</script>
</body>
</html>
