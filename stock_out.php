<?php
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}
if (!isset($_SESSION['logged_in']) || !$_SESSION['logged_in']) {
    header("Location: login.php");
    exit;
}

require_once 'config.php';

// --------------------------------------------------------------------
// 1. Strict RBAC & Company Branch Resolution from Database
// --------------------------------------------------------------------
$is_super_admin = false;
$is_admin = false;
$user_branch = 'HO';

// Synchronize identity against admin table (Super Admin)
if (!empty($_SESSION['emp_id'])) {
    try {
        $chk_sa = $pdo->prepare("SELECT id, name FROM admin WHERE emp_id = ? LIMIT 1");
        $chk_sa->execute([$_SESSION['emp_id']]);
        if ($chk_sa->fetch()) {
            $is_super_admin = true;
            $is_admin = true;
            $_SESSION['is_super_admin'] = 1;
            $_SESSION['role'] = 'super_admin';
            if (empty($_SESSION['factory_name'])) $_SESSION['factory_name'] = 'HO';
        }
    } catch (Exception $e) {}
}

if (!$is_super_admin) {
    if (!empty($_SESSION['is_super_admin']) || (isset($_SESSION['role']) && $_SESSION['role'] === 'super_admin')) {
        $is_super_admin = true;
        $is_admin = true;
    }
}

// Synchronize against users table for company branch and role
if (!$is_super_admin && !empty($_SESSION['emp_id'])) {
    try {
        $chk_u = $pdo->prepare("SELECT id, role, factory_name FROM users WHERE emp_id = ? LIMIT 1");
        $chk_u->execute([$_SESSION['emp_id']]);
        $u_row = $chk_u->fetch(PDO::FETCH_ASSOC);
        if ($u_row) {
            if (!empty($u_row['factory_name'])) {
                $_SESSION['factory_name'] = trim($u_row['factory_name']);
                $_SESSION['branch'] = trim($u_row['factory_name']);
            }
            if (($u_row['role'] ?? '') === 'admin') {
                $is_admin = true;
                $_SESSION['is_admin'] = 1;
                $_SESSION['role'] = 'admin';
            } else {
                $is_admin = false;
                $_SESSION['is_admin'] = 0;
                $_SESSION['role'] = 'moderator';
            }
        }
    } catch (Exception $e) {}
}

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

$search = trim($_GET['search'] ?? '');
$category_filter = trim($_GET['category'] ?? '');
$start_date = trim($_GET['start_date'] ?? '');
$end_date = trim($_GET['end_date'] ?? '');
$per_page_param = trim($_GET['per_page'] ?? '25');
$per_page = ($per_page_param === 'all') ? 999999 : max(5, min(500, (int)$per_page_param));
$page = max(1, (int)($_GET['page'] ?? 1));
$offset = ($page - 1) * $per_page;

$where_clauses = ["1=1"];
$params = [];

// Company filter enforcement
if ($selected_company !== 'ALL') {
    $where_clauses[] = "s.company_code = :company_code";
    $params[':company_code'] = $selected_company;
}

// Search filter
if ($search !== '') {
    $where_clauses[] = "(
        p.product_name LIKE :search
        OR p.category LIKE :search
        OR s.emp_id LIKE :search
        OR e.name LIKE :search
        OR e.department LIKE :search
        OR e.designation LIKE :search
        OR s.remarks LIKE :search
        OR s.company_code LIKE :search
    )";
    $params[':search'] = '%' . $search . '%';
}

// Category filter
if ($category_filter !== '' && strtoupper($category_filter) !== 'ALL') {
    $where_clauses[] = "p.category = :category";
    $params[':category'] = $category_filter;
}

// Date Range filter
if ($start_date !== '') {
    $where_clauses[] = "s.out_date >= :start_date";
    $params[':start_date'] = $start_date;
}
if ($end_date !== '') {
    $where_clauses[] = "s.out_date <= :end_date";
    $params[':end_date'] = $end_date;
}

$where_sql = implode(' AND ', $where_clauses);

// --------------------------------------------------------------------
// 4. CSV Export Action
// --------------------------------------------------------------------
if (isset($_GET['action']) && $_GET['action'] === 'export_csv') {
    $csv_sql = "
        SELECT
            s.id, s.out_date, s.company_code, p.product_name, p.category,
            s.quantity, s.emp_id, e.name AS receiver_name,
            e.designation, e.department, s.remarks, s.created_at
        FROM stock_out s
        LEFT JOIN products p ON s.product_id = p.id
        LEFT JOIN employee_info e ON s.emp_id = e.emp_id
        WHERE {$where_sql}
        ORDER BY s.out_date DESC, s.id DESC
    ";
    $csv_stmt = $pdo->prepare($csv_sql);
    $csv_stmt->execute($params);
    $csv_rows = $csv_stmt->fetchAll(PDO::FETCH_ASSOC);

    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename=stock_out_ledger_' . date('Ymd_His') . '.csv');
    $output = fopen('php://output', 'w');
    fputcsv($output, ['ID', 'Date', 'Company', 'Product Name', 'Category', 'Quantity Issued', 'Employee ID', 'Receiver Name', 'Designation', 'Department', 'Remarks', 'Recorded At']);
    foreach ($csv_rows as $cr) {
        fputcsv($output, [
            $cr['id'],
            $cr['out_date'],
            $cr['company_code'],
            $cr['product_name'] ?? 'N/A',
            $cr['category'] ?? 'General',
            $cr['quantity'],
            $cr['emp_id'],
            $cr['receiver_name'] ?? 'N/A',
            $cr['designation'] ?? 'N/A',
            $cr['department'] ?? 'N/A',
            $cr['remarks'] ?? '',
            $cr['created_at']
        ]);
    }
    fclose($output);
    exit;
}

// --------------------------------------------------------------------
// 5. Summary Metrics (Scoped by RBAC company boundary)
// --------------------------------------------------------------------
$metric_company_sql = "";
$metric_company_params = [];
if ($selected_company !== 'ALL') {
    $metric_company_sql = " WHERE company_code = :m_comp ";
    $metric_company_params[':m_comp'] = $selected_company;
}

// Total Dispatched Records & Units
$m_stmt1 = $pdo->prepare("SELECT COUNT(*) AS total_records, COALESCE(SUM(quantity), 0) AS total_units FROM stock_out {$metric_company_sql}");
$m_stmt1->execute($metric_company_params);
$m_res1 = $m_stmt1->fetch(PDO::FETCH_ASSOC);
$total_out_records = (int)($m_res1['total_records'] ?? 0);
$total_units_dispatched = (int)($m_res1['total_units'] ?? 0);

// Distinct Products Issued
$m_stmt2 = $pdo->prepare("SELECT COUNT(DISTINCT product_id) FROM stock_out {$metric_company_sql}");
$m_stmt2->execute($metric_company_params);
$distinct_products_out = (int)$m_stmt2->fetchColumn();

// Units Dispatched This Month
$cur_month_start = date('Y-m-01');
$m_stmt3_sql = "SELECT COALESCE(SUM(quantity), 0) FROM stock_out WHERE out_date >= :month_start " . ($selected_company !== 'ALL' ? "AND company_code = :m_comp2" : "");
$m_stmt3_params = [':month_start' => $cur_month_start];
if ($selected_company !== 'ALL') {
    $m_stmt3_params[':m_comp2'] = $selected_company;
}
$m_stmt3 = $pdo->prepare($m_stmt3_sql);
$m_stmt3->execute($m_stmt3_params);
$month_units_dispatched = (int)$m_stmt3->fetchColumn();

// --------------------------------------------------------------------
// 6. Fetch Paginated Stock Out Ledger History
// --------------------------------------------------------------------
$count_sql = "
    SELECT COUNT(*)
    FROM stock_out s
    LEFT JOIN products p ON s.product_id = p.id
    LEFT JOIN employee_info e ON s.emp_id = e.emp_id
    WHERE {$where_sql}
";
$count_stmt = $pdo->prepare($count_sql);
$count_stmt->execute($params);
$filtered_count = (int)$count_stmt->fetchColumn();
$total_pages = ($per_page_param === 'all') ? 1 : max(1, (int)ceil($filtered_count / $per_page));

$ledger_sql = "
    SELECT
        s.*,
        p.product_name,
        p.category,
        e.name AS receiver_name,
        e.designation AS receiver_designation,
        e.department AS receiver_department,
        e.company AS receiver_company
    FROM stock_out s
    LEFT JOIN products p ON s.product_id = p.id
    LEFT JOIN employee_info e ON s.emp_id = e.emp_id
    WHERE {$where_sql}
    ORDER BY s.out_date DESC, s.id DESC
";
if ($per_page_param !== 'all') {
    $ledger_sql .= " LIMIT {$per_page} OFFSET {$offset} ";
}

$historyStmt = $pdo->prepare($ledger_sql);
$historyStmt->execute($params);
$stockHistory = $historyStmt->fetchAll(PDO::FETCH_ASSOC);

// Distinct categories for filter dropdown
$distinct_categories = [];
try {
    $dc_stmt = $pdo->query("SELECT DISTINCT category FROM products WHERE category IS NOT NULL AND category != '' ORDER BY category ASC");
    $distinct_categories = $dc_stmt->fetchAll(PDO::FETCH_COLUMN);
} catch (Exception $e) {}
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
                    <a href="stock_in.php" class="so-btn" title="Navigate to Stock In page">
                        <i class="fas fa-box-open text-primary"></i> Stock In
                    </a>
                    <a href="<?= htmlspecialchars($export_url) ?>" class="so-btn so-btn-primary" id="exportStockOut" title="Export current filtered list to CSV">
                        <i class="fas fa-file-csv"></i> Export CSV
                    </a>
                </div>
            </header>

            <?= $message ?>

            <!-- Compact Metrics Summary Row -->
            <section class="so-metrics-row" aria-label="Stock out summary metrics">
                <article class="so-metric-tile">
                    <div class="so-metric-info">
                        <span class="so-metric-label">Total Units Issued</span>
                        <strong class="so-metric-num"><?= number_format($total_units_dispatched) ?></strong>
                    </div>
                    <div class="so-metric-icon-box so-icon-blue" title="Total equipment issued">
                        <i class="fas fa-boxes-stacked"></i>
                    </div>
                </article>
                <article class="so-metric-tile">
                    <div class="so-metric-info">
                        <span class="so-metric-label">Stock Out Records</span>
                        <strong class="so-metric-num"><?= number_format($total_out_records) ?></strong>
                    </div>
                    <div class="so-metric-icon-box so-icon-emerald" title="Total transaction records">
                        <i class="fas fa-receipt"></i>
                    </div>
                </article>
                <article class="so-metric-tile">
                    <div class="so-metric-info">
                        <span class="so-metric-label">Distinct Products</span>
                        <strong class="so-metric-num"><?= number_format($distinct_products_out) ?></strong>
                    </div>
                    <div class="so-metric-icon-box so-icon-purple" title="Unique product models dispatched">
                        <i class="fas fa-layer-group"></i>
                    </div>
                </article>
                <article class="so-metric-tile">
                    <div class="so-metric-info">
                        <span class="so-metric-label">Units Issued This Month</span>
                        <strong class="so-metric-num"><?= number_format($month_units_dispatched) ?></strong>
                    </div>
                    <div class="so-metric-icon-box so-icon-amber" title="<?= date('F Y') ?> units dispatched">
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
                            <input id="stockSearch" type="search" name="search" class="form-control so-form-control" placeholder="Search product, employee ID/name, remarks..." value="<?= htmlspecialchars($search) ?>">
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
                    <h2 class="so-table-card-title">
                        <i class="fas fa-clock-rotate-left text-primary"></i>
                        Dispatch History
                        <span class="so-badge-count"><?= number_format($filtered_count) ?> records</span>
                    </h2>
                    <span class="so-sort-indicator">
                        <i class="fas fa-arrow-down-wide-short text-primary"></i> Newest First
                    </span>
                </div>

                <div class="ledger-table-container" tabindex="0" role="region" aria-label="Stock out records. Scroll here to view more rows; column headings remain visible.">
                    <table class="table table-hover align-middle ledger-table">
                        <caption class="visually-hidden">Stock out history records</caption>
                        <thead>
                            <tr>
                                <th scope="col" style="width: 12%;">Issue date</th>
                                <th scope="col" style="width: 24%;">Product</th>
                                <th scope="col" style="width: 16%;">Category</th>
                                <th scope="col" style="width: 9%;">Company</th>
                                <th scope="col" style="width: 7%;" class="text-center">Quantity</th>
                                <th scope="col" style="width: 24%;">Received by</th>
                                <th scope="col" style="width: 8%;" class="text-center">Details</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php if (!empty($stockHistory)): ?>
                                <?php
                                foreach ($stockHistory as $row):
                                    $rec_name = !empty($row['receiver_name']) ? $row['receiver_name'] : 'Unknown';
                                    $rec_dept = !empty($row['receiver_department']) ? $row['receiver_department'] : '';
                                    $rec_desig = !empty($row['receiver_designation']) ? $row['receiver_designation'] : '';
                                    $co = $row['company_code'] ?? 'HO';
                                    $product_label = $row['product_name'] ?? 'Product #' . $row['product_id'];

                                    $rem = $row['remarks'] ?? '';
                                    if (empty($rem) && !empty($row['requisition_id'])) {
                                        $rem = 'Requisition #' . $row['requisition_id'];
                                    }
                                ?>
                                <tr>
                                    <td class="so-clean-date" title="Record #<?= (int)$row['id'] ?>"><?= htmlspecialchars(date('d M Y', strtotime($row['out_date']))) ?></td>
                                    <td><div class="so-clean-product" title="<?= htmlspecialchars($product_label) ?>"><?= htmlspecialchars($product_label) ?></div></td>
                                    <td><div class="so-clean-category" title="<?= htmlspecialchars($row['category'] ?? 'General') ?>"><?= htmlspecialchars($row['category'] ?? 'General') ?></div></td>
                                    <td title="<?= htmlspecialchars($company_names_map[$co] ?? $co) ?>"><?= htmlspecialchars($co) ?></td>
                                    <td class="text-center so-clean-quantity"><?= htmlspecialchars($row['quantity']) ?></td>
                                    <td><div class="so-clean-receiver" title="<?= htmlspecialchars('Employee ID: ' . ($row['emp_id'] ?: 'N/A') . ($rec_dept ? ' · ' . $rec_dept : '')) ?>"><?= htmlspecialchars($rec_name) ?></div></td>
                                    <td class="text-center">
                                        <button type="button" class="btn-action-view btn-view-details"
                                                title="View transaction details"
                                                aria-label="View details for dispatch #<?= (int)$row['id'] ?>"
                                                data-id="<?= htmlspecialchars($row['id']) ?>"
                                                data-date="<?= htmlspecialchars(date('d M Y', strtotime($row['out_date']))) ?>"
                                                data-company="<?= htmlspecialchars($co) ?> (<?= htmlspecialchars($company_names_map[$co] ?? $co) ?>)"
                                                data-product="<?= htmlspecialchars($product_label) ?>"
                                                data-category="<?= htmlspecialchars($row['category'] ?? 'General') ?>"
                                                data-qty="<?= htmlspecialchars($row['quantity']) ?>"
                                                data-empid="<?= htmlspecialchars($row['emp_id']) ?>"
                                                data-empname="<?= htmlspecialchars($rec_name) ?>"
                                                data-desig="<?= htmlspecialchars($rec_desig) ?>"
                                                data-dept="<?= htmlspecialchars($rec_dept) ?>"
                                                data-remarks="<?= htmlspecialchars($rem) ?>"
                                                data-created="<?= htmlspecialchars($row['created_at'] ?? '') ?>">
                                            View
                                        </button>
                                    </td>
                                </tr>
                                <?php endforeach; ?>
                            <?php else: ?>
                                <tr>
                                    <td colspan="7">
                                        <div class="so-empty-state">
                                            <div class="so-empty-icon"><i class="fas fa-box-open"></i></div>
                                            <h3 class="so-empty-title">No dispatches found</h3>
                                            <p class="so-empty-desc">No records match your selected search criteria or date filters.</p>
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

        </main>
    </div>
</div>

<!-- ============================================================================== -->
<!-- MODAL: TRANSACTION DETAILS VIEW -->
<!-- ============================================================================== -->
<div class="modal fade" id="viewDetailsModal" tabindex="-1" aria-labelledby="dispatchDetailsTitle" aria-hidden="true">
    <div class="modal-dialog modal-md modal-dialog-centered">
        <div class="modal-content so-modal-content">
            <div class="modal-header so-modal-header">
                <h5 class="modal-title" id="dispatchDetailsTitle">
                    <i class="fas fa-file-invoice text-info"></i> Dispatch Record #<span id="dtl_id"></span>
                </h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body so-modal-body">
                <table class="table table-bordered so-modal-table">
                    <tbody>
                        <tr>
                            <th scope="row">Dispatch Date</th>
                            <td id="dtl_date" class="fw-semibold"></td>
                        </tr>
                        <tr>
                            <th scope="row">Company Branch</th>
                            <td id="dtl_company"></td>
                        </tr>
                        <tr>
                            <th scope="row">Product Name</th>
                            <td id="dtl_product" class="fw-bold text-dark"></td>
                        </tr>
                        <tr>
                            <th scope="row">Category</th>
                            <td id="dtl_category"></td>
                        </tr>
                        <tr>
                            <th scope="row">Quantity Issued</th>
                            <td id="dtl_qty"></td>
                        </tr>
                        <tr>
                            <th scope="row">Recipient</th>
                            <td>
                                <div id="dtl_empname" class="fw-bold text-dark"></div>
                                <div id="dtl_empmeta" class="text-muted small"></div>
                            </td>
                        </tr>
                        <tr>
                            <th scope="row">Remarks / Details</th>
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

    // Populate and open details modal
    $('.btn-view-details').on('click', function() {
        lastDispatchButton = this;
        var btn = $(this);
        $('#dtl_id').text(btn.data('id'));
        $('#dtl_date').text(btn.data('date'));
        $('#dtl_company').empty().append(
            $('<span>').addClass('badge-company-pill').text(btn.data('company'))
        );
        $('#dtl_product').text(btn.data('product'));
        $('#dtl_category').empty().append($('<span>').addClass('so-cat-pill').text(btn.data('category')));
        $('#dtl_qty').empty().append($('<span>').addClass('badge-qty-pill').text(btn.data('qty') + ' unit(s) issued'));
        $('#dtl_empname').text(btn.data('empname'));

        var meta = 'ID: ' + (btn.data('empid') || 'N/A');
        if (btn.data('desig')) meta += ' · ' + btn.data('desig');
        if (btn.data('dept')) meta += ' · ' + btn.data('dept');
        $('#dtl_empmeta').text(meta);

        $('#dtl_remarks').text(btn.data('remarks') || 'None provided');
        $('#dtl_created').text(btn.data('created') || 'N/A');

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
