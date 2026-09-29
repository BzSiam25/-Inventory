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

// Selected Company for the Ledger:
// SUPER ADMIN can view 'ALL' companies or pick any specific company.
// OTHER USERS are STRICTLY LOCKED to their assigned company ($user_branch).
$selected_company = 'ALL';
if ($is_super_admin) {
    if (isset($_GET['company']) && trim($_GET['company']) !== '' && strtoupper(trim($_GET['company'])) !== 'ALL') {
        $selected_company = strtoupper(trim($_GET['company']));
    } else {
        $selected_company = 'ALL';
    }
} else {
    // Non-super admin is ALWAYS locked to their company branch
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
// 5. Summary Metrics (Strictly scoped by RBAC company boundary)
// --------------------------------------------------------------------
$metric_company_sql = "";
$metric_company_params = [];
if ($selected_company !== 'ALL') {
    $metric_company_sql = " WHERE company_code = :m_comp ";
    $metric_company_params[':m_comp'] = $selected_company;
}

// Total Dispatched Records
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
    <title>Stock Out History Ledger - IT Asset Management</title>
    <!-- Bootstrap 5 & FontAwesome & Inter Font -->
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css" rel="stylesheet">
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@300;400;500;600;700;800;900&display=swap" rel="stylesheet">
    <style>
        :root {
            --primary: #2563eb;
            --primary-hover: #1d4ed8;
            --primary-soft: #eff6ff;
            --dark-slate: #0f172a;
            --slate-800: #1e293b;
            --slate-700: #334155;
            --slate-600: #475569;
            --slate-500: #64748b;
            --slate-400: #94a3b8;
            --slate-200: #e2e8f0;
            --slate-100: #f1f5f9;
            --slate-50: #f8fafc;
            --emerald: #10b981;
            --emerald-soft: #ecfdf5;
            --rose: #e11d48;
            --rose-soft: #fff1f2;
            --amber: #f59e0b;
            --amber-soft: #fef3c7;
            --indigo: #4f46e5;
            --indigo-soft: #eef2ff;
            --card-radius: 12px;
            --card-shadow: 0 4px 12px -2px rgba(15, 23, 42, 0.05), 0 2px 6px -1px rgba(15, 23, 42, 0.02);
            --card-hover-shadow: 0 10px 20px -3px rgba(15, 23, 42, 0.08);
        }

        body { 
            background-color: #f8fafc;
            font-family: 'Inter', system-ui, -apple-system, sans-serif; 
            color: var(--slate-700);
            min-height: 100vh;
        }

        /* Top Hero Header Banner */
        .page-header-banner {
            background: #ffffff;
            border: 1px solid var(--slate-200);
            border-radius: var(--card-radius);
            padding: 14px 20px;
            margin-bottom: 16px;
            box-shadow: var(--card-shadow);
        }
        .breadcrumb-nav {
            font-size: 0.75rem;
            color: var(--slate-400);
            margin-bottom: 2px;
            font-weight: 500;
        }
        .breadcrumb-nav a {
            color: var(--primary);
            text-decoration: none;
        }
        .breadcrumb-nav a:hover {
            color: var(--primary-hover);
        }
        .page-title {
            color: var(--dark-slate);
            font-size: 1.25rem;
            font-weight: 800;
            letter-spacing: -0.02em;
            margin: 0;
            display: flex;
            align-items: center;
        }
        .page-title-icon {
            width: 34px;
            height: 34px;
            border-radius: 8px;
            background: linear-gradient(135deg, #e11d48, #be123c);
            color: #ffffff;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            font-size: 1rem;
            margin-right: 12px;
            box-shadow: 0 3px 8px rgba(225, 29, 72, 0.25);
        }
        .page-subtitle {
            font-size: 0.8rem;
            color: var(--slate-500);
            margin-top: 3px;
            margin-bottom: 0;
        }

        /* Metrics Grid */
        .metric-card {
            background: #ffffff;
            border: 1px solid var(--slate-200);
            border-radius: var(--card-radius);
            padding: 14px 16px;
            box-shadow: var(--card-shadow);
            transition: all 0.2s ease;
            position: relative;
            overflow: hidden;
        }
        .metric-card:hover {
            transform: translateY(-2px);
            box-shadow: var(--card-hover-shadow);
            border-color: #cbd5e1;
        }
        .metric-card::before {
            content: '';
            position: absolute;
            left: 0;
            top: 0;
            bottom: 0;
            width: 4px;
        }
        .metric-card.rose::before { background: var(--rose); }
        .metric-card.primary::before { background: var(--primary); }
        .metric-card.amber::before { background: var(--amber); }
        .metric-card.emerald::before { background: var(--emerald); }
        
        .metric-icon-box {
            width: 36px;
            height: 36px;
            border-radius: 8px;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            font-size: 0.95rem;
        }
        .metric-card.rose .metric-icon-box { background: var(--rose-soft); color: var(--rose); }
        .metric-card.primary .metric-icon-box { background: var(--primary-soft); color: var(--primary); }
        .metric-card.amber .metric-icon-box { background: var(--amber-soft); color: var(--amber); }
        .metric-card.emerald .metric-icon-box { background: var(--emerald-soft); color: var(--emerald); }

        .metric-value {
            font-size: 1.45rem;
            font-weight: 800;
            color: var(--dark-slate);
            line-height: 1.2;
            letter-spacing: -0.02em;
        }
        .metric-label {
            font-size: 0.72rem;
            font-weight: 600;
            text-transform: uppercase;
            letter-spacing: 0.4px;
            color: var(--slate-500);
            margin-bottom: 2px;
        }

        /* Filter Section Card */
        .filter-card {
            background: #ffffff;
            border: 1px solid var(--slate-200);
            border-radius: var(--card-radius);
            padding: 14px 18px;
            box-shadow: var(--card-shadow);
            margin-bottom: 16px;
        }
        .filter-label {
            font-size: 0.68rem;
            font-weight: 700;
            text-transform: uppercase;
            letter-spacing: 0.4px;
            color: var(--slate-600);
            margin-bottom: 4px;
            display: block;
        }
        .form-control, .form-select {
            border-radius: 7px;
            border: 1px solid var(--slate-200);
            font-size: 0.8rem;
            color: var(--dark-slate);
            background-color: #ffffff;
            transition: all 0.15s ease;
            height: 34px;
            padding: 5px 10px;
        }
        .form-control:focus, .form-select:focus {
            border-color: var(--primary);
            box-shadow: 0 0 0 3px rgba(37, 99, 235, 0.12);
            outline: none;
        }

        /* Ledger Table Card */
        .ledger-card {
            background: #ffffff;
            border: 1px solid var(--slate-200);
            border-radius: var(--card-radius);
            box-shadow: var(--card-shadow);
            overflow: hidden;
            margin-bottom: 20px;
        }
        .ledger-header {
            padding: 12px 18px;
            background: #ffffff;
            border-bottom: 1px solid var(--slate-100);
            display: flex;
            align-items: center;
            justify-content: space-between;
            flex-wrap: wrap;
            gap: 10px;
        }
        .ledger-title {
            font-size: 0.92rem;
            font-weight: 700;
            color: var(--dark-slate);
            margin: 0;
            display: flex;
            align-items: center;
            gap: 8px;
        }
        .ledger-table-container {
            overflow-x: auto;
        }
        .ledger-table {
            margin-bottom: 0;
            font-size: 0.8rem;
        }
        .ledger-table th {
            background: #f8fafc;
            color: var(--slate-600);
            font-size: 0.68rem;
            font-weight: 700;
            text-transform: uppercase;
            letter-spacing: 0.5px;
            padding: 9px 12px;
            border-bottom: 1px solid var(--slate-200);
            white-space: nowrap;
            vertical-align: middle;
        }
        .ledger-table td {
            padding: 9px 12px;
            vertical-align: middle;
            border-bottom: 1px solid var(--slate-100);
            color: var(--slate-700);
        }
        .ledger-table tbody tr:hover {
            background-color: #f8fafc;
        }

        /* Buttons */
        .btn-secondary-action {
            background: #ffffff;
            color: var(--slate-700);
            border: 1px solid var(--slate-200);
            border-radius: 8px;
            font-weight: 600;
            font-size: 0.82rem;
            padding: 6px 14px;
            transition: all 0.2s ease;
            display: inline-flex;
            align-items: center;
            gap: 6px;
            text-decoration: none;
        }
        .btn-secondary-action:hover {
            background: var(--slate-50);
            border-color: #cbd5e1;
            color: var(--dark-slate);
            transform: translateY(-1px);
        }
        .btn-primary-action {
            background: linear-gradient(135deg, #2563eb, #1d4ed8);
            color: #ffffff;
            border: none;
            border-radius: 8px;
            font-weight: 600;
            font-size: 0.82rem;
            padding: 6px 14px;
            transition: all 0.2s ease;
            box-shadow: 0 2px 6px rgba(37, 99, 235, 0.25);
            display: inline-flex;
            align-items: center;
            gap: 6px;
            text-decoration: none;
        }
        .btn-primary-action:hover {
            background: linear-gradient(135deg, #1d4ed8, #1e40af);
            color: #ffffff;
            transform: translateY(-1px);
        }

        /* Badges */
        .badge {
            font-weight: 600;
            padding: 3px 8px;
            border-radius: 5px;
            font-size: 0.72rem;
            letter-spacing: 0.3px;
        }
        .badge-company { 
            background: #e0e7ff; 
            color: #4338ca;
            border: 1px solid #c7d2fe;
            font-weight: 700;
        }
        .badge-qty { 
            background: #fee2e2; 
            color: #b91c1c;
            border: 1px solid #fecaca;
            font-weight: 700;
        }
        .badge-category { 
            background: #f1f5f9; 
            color: #475569;
            border: 1px solid #e2e8f0;
            font-size: 0.68rem;
        }
        .badge-scope-locked {
            background: #fef2f2;
            color: #991b1b;
            border: 1px solid #fecaca;
            font-size: 0.72rem;
            display: inline-flex;
            align-items: center;
            gap: 4px;
            padding: 4px 9px;
            border-radius: 6px;
        }
        .badge-scope-admin {
            background: #eff6ff;
            color: #1e40af;
            border: 1px solid #bfdbfe;
            font-size: 0.72rem;
            display: inline-flex;
            align-items: center;
            gap: 4px;
            padding: 4px 9px;
            border-radius: 6px;
        }

        /* Receiver Avatar Box */
        .receiver-cell {
            display: flex;
            align-items: center;
            gap: 9px;
        }
        .receiver-avatar {
            width: 28px;
            height: 28px;
            border-radius: 50%;
            background: #e2e8f0;
            color: #475569;
            font-size: 0.75rem;
            font-weight: 700;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            flex-shrink: 0;
        }

        /* Modal styling */
        .modal-content {
            border-radius: 12px;
            border: 1px solid var(--slate-200);
            box-shadow: 0 15px 30px rgba(15, 23, 42, 0.15);
        }
        .modal-header {
            background: #f8fafc;
            border-bottom: 1px solid var(--slate-200);
            padding: 12px 18px;
            border-top-left-radius: 12px;
            border-top-right-radius: 12px;
        }
        .modal-title {
            font-weight: 700;
            font-size: 0.95rem;
            color: var(--dark-slate);
        }
        .modal-body {
            padding: 18px;
        }
        .modal-footer {
            border-top: 1px solid var(--slate-100);
            padding: 12px 18px;
        }

        /* Custom Scrollbar */
        ::-webkit-scrollbar { width: 5px; height: 5px; }
        ::-webkit-scrollbar-track { background: transparent; }
        ::-webkit-scrollbar-thumb { background: #cbd5e1; border-radius: 10px; }
        ::-webkit-scrollbar-thumb:hover { background: #94a3b8; }
    </style>
</head>
<body>
<div class="container-fluid p-0">
    <div class="row g-0">
        <?php include 'sidebar.php'; ?>
        <div class="col-md-9 col-lg-10 p-3" style="height: 100vh; overflow-y: auto;">
            
            <!-- Page Header Banner -->
            <div class="page-header-banner d-flex justify-content-between align-items-center flex-wrap gap-2">
                <div>
                    <div class="breadcrumb-nav">
                        <a href="dashboard.php"><i class="fas fa-home me-1"></i> Dashboard</a> / 
                        <a href="stock_in.php">Product Tracking</a> / 
                        <span class="text-secondary fw-semibold">Stock Out History</span>
                    </div>
                    <h4 class="page-title">
                        <span class="page-title-icon"><i class="fas fa-boxes-packing"></i></span>
                        Stock Out History Ledger
                    </h4>
                    <p class="page-subtitle">
                        <?php if ($is_super_admin): ?>
                            <span class="badge-scope-admin"><i class="fas fa-shield-halved"></i> Super Admin Mode — Full Access to All <?= count($all_companies) ?> Companies</span>
                        <?php else: ?>
                            <span class="badge-scope-locked"><i class="fas fa-lock"></i> Company Scoped Mode — Viewing only <b><?= htmlspecialchars($company_names_map[$user_branch] ?? $user_branch) ?> (<?= htmlspecialchars($user_branch) ?>)</b></span>
                        <?php endif; ?>
                    </p>
                </div>
                <div class="d-flex align-items-center gap-2">
                    <?php
                    // Build CSV export link preserving active filters
                    $export_params = $_GET;
                    $export_params['action'] = 'export_csv';
                    $export_url = 'stock_out.php?' . http_build_query($export_params);
                    ?>
                    <a href="<?= htmlspecialchars($export_url) ?>" class="btn-secondary-action">
                        <i class="fas fa-file-csv text-success"></i> Export CSV
                    </a>
                    <a href="stock_in.php" class="btn-secondary-action">
                        <i class="fas fa-box-open text-primary"></i> Stock In
                    </a>
                </div>
            </div>

            <!-- Flash Alert Messages -->
            <?= $message ?>

            <!-- Metrics Summary Cards -->
            <div class="row g-2 mb-3">
                <div class="col-6 col-md-3">
                    <div class="metric-card rose">
                        <div class="d-flex justify-content-between align-items-center">
                            <div>
                                <div class="metric-label">Stock Out Events</div>
                                <div class="metric-value"><?= number_format($total_out_records) ?></div>
                            </div>
                            <div class="metric-icon-box">
                                <i class="fas fa-truck-ramp-box"></i>
                            </div>
                        </div>
                    </div>
                </div>
                <div class="col-6 col-md-3">
                    <div class="metric-card primary">
                        <div class="d-flex justify-content-between align-items-center">
                            <div>
                                <div class="metric-label">Units Dispatched</div>
                                <div class="metric-value"><?= number_format($total_units_dispatched) ?></div>
                            </div>
                            <div class="metric-icon-box">
                                <i class="fas fa-cubes-stacked"></i>
                            </div>
                        </div>
                    </div>
                </div>
                <div class="col-6 col-md-3">
                    <div class="metric-card amber">
                        <div class="d-flex justify-content-between align-items-center">
                            <div>
                                <div class="metric-label">Distinct Products</div>
                                <div class="metric-value"><?= number_format($distinct_products_out) ?></div>
                            </div>
                            <div class="metric-icon-box">
                                <i class="fas fa-tags"></i>
                            </div>
                        </div>
                    </div>
                </div>
                <div class="col-6 col-md-3">
                    <div class="metric-card emerald">
                        <div class="d-flex justify-content-between align-items-center">
                            <div>
                                <div class="metric-label">Issued This Month</div>
                                <div class="metric-value"><?= number_format($month_units_dispatched) ?></div>
                            </div>
                            <div class="metric-icon-box">
                                <i class="fas fa-calendar-check"></i>
                            </div>
                        </div>
                    </div>
                </div>
            </div>

            <!-- Advanced Filter Bar -->
            <div class="filter-card">
                <form method="GET" action="stock_out.php" id="filterForm">
                    <div class="row g-2 align-items-end">
                        
                        <!-- Company Filter: Super Admin can choose any company, Normal users are locked to their own company -->
                        <div class="col-md-3 col-sm-6">
                            <label class="filter-label">
                                <i class="fas fa-building me-1"></i> Company Scope
                            </label>
                            <?php if ($is_super_admin): ?>
                                <select name="company" class="form-select form-select-sm" onchange="this.form.submit()">
                                    <option value="ALL" <?= $selected_company === 'ALL' ? 'selected' : '' ?>>🏢 All Companies (Enterprise Wide)</option>
                                    <?php foreach ($all_companies as $cmp): ?>
                                        <option value="<?= htmlspecialchars($cmp['company_code']) ?>" <?= $selected_company === $cmp['company_code'] ? 'selected' : '' ?>>
                                            <?= htmlspecialchars($cmp['company_code']) ?> — <?= htmlspecialchars($cmp['company_name']) ?>
                                        </option>
                                    <?php endforeach; ?>
                                </select>
                            <?php else: ?>
                                <div class="input-group input-group-sm">
                                    <span class="input-group-text bg-light text-muted border-end-0"><i class="fas fa-lock"></i></span>
                                    <input type="text" class="form-control form-control-sm bg-light border-start-0 fw-bold text-dark" 
                                           value="<?= htmlspecialchars($company_names_map[$user_branch] ?? $user_branch) ?> (<?= htmlspecialchars($user_branch) ?>)" 
                                           readonly title="Locked to your registered branch">
                                    <input type="hidden" name="company" value="<?= htmlspecialchars($user_branch) ?>">
                                </div>
                            <?php endif; ?>
                        </div>

                        <!-- Search Box -->
                        <div class="col-md-3 col-sm-6">
                            <label class="filter-label"><i class="fas fa-search me-1"></i> Search Records</label>
                            <input type="text" name="search" class="form-control form-control-sm" 
                                   placeholder="Product, Employee ID, Name, Remarks..." 
                                   value="<?= htmlspecialchars($search) ?>">
                        </div>

                        <!-- Category Filter -->
                        <div class="col-md-2 col-sm-4">
                            <label class="filter-label"><i class="fas fa-folder me-1"></i> Category</label>
                            <select name="category" class="form-select form-select-sm">
                                <option value="">All Categories</option>
                                <?php foreach ($distinct_categories as $cat): ?>
                                    <option value="<?= htmlspecialchars($cat) ?>" <?= $category_filter === $cat ? 'selected' : '' ?>>
                                        <?= htmlspecialchars($cat) ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>

                        <!-- Date Range -->
                        <div class="col-md-2 col-sm-4">
                            <label class="filter-label"><i class="fas fa-calendar-alt me-1"></i> From Date</label>
                            <input type="date" name="start_date" class="form-control form-control-sm" value="<?= htmlspecialchars($start_date) ?>">
                        </div>
                        <div class="col-md-2 col-sm-4">
                            <label class="filter-label"><i class="fas fa-calendar-alt me-1"></i> To Date</label>
                            <input type="date" name="end_date" class="form-control form-control-sm" value="<?= htmlspecialchars($end_date) ?>">
                        </div>

                    </div>

                    <div class="row g-2 mt-2 pt-2 border-top align-items-center">
                        <div class="col-auto">
                            <label class="filter-label mb-0"><i class="fas fa-list-ol me-1"></i> Rows Per Page:</label>
                        </div>
                        <div class="col-auto">
                            <select name="per_page" class="form-select form-select-sm" style="width: 85px;" onchange="this.form.submit()">
                                <option value="10" <?= $per_page_param === '10' ? 'selected' : '' ?>>10</option>
                                <option value="25" <?= $per_page_param === '25' ? 'selected' : '' ?>>25</option>
                                <option value="50" <?= $per_page_param === '50' ? 'selected' : '' ?>>50</option>
                                <option value="100" <?= $per_page_param === '100' ? 'selected' : '' ?>>100</option>
                                <option value="all" <?= $per_page_param === 'all' ? 'selected' : '' ?>>All</option>
                            </select>
                        </div>
                        <div class="col ms-auto text-end">
                            <button type="submit" class="btn btn-sm btn-primary-action px-3 py-1">
                                <i class="fas fa-filter"></i> Apply Filters
                            </button>
                            <a href="stock_out.php" class="btn btn-sm btn-secondary-action px-3 py-1 ms-1">
                                <i class="fas fa-undo"></i> Reset
                            </a>
                        </div>
                    </div>
                </form>
            </div>

            <!-- Stock Out History Ledger Card -->
            <div class="ledger-card">
                <div class="ledger-header">
                    <h5 class="ledger-title">
                        <i class="fas fa-history text-danger"></i>
                        <span>Stock Out Transactions Ledger</span>
                        <span class="badge bg-light text-dark border ms-2">
                            <?= number_format($filtered_count) ?> record<?= $filtered_count === 1 ? '' : 's' ?> found
                        </span>
                    </h5>
                    <div class="text-muted small">
                        <?php if ($selected_company === 'ALL'): ?>
                            Viewing across <b>all companies</b>
                        <?php else: ?>
                            Company: <span class="badge badge-company"><?= htmlspecialchars($selected_company) ?></span>
                        <?php endif; ?>
                    </div>
                </div>

                <div class="ledger-table-container">
                    <table class="table table-hover align-middle ledger-table mb-0">
                        <thead>
                            <tr>
                                <th style="width: 60px;">SL / ID</th>
                                <th style="width: 105px;">Out Date</th>
                                <th style="width: 90px;">Company</th>
                                <th>Product Name & Category</th>
                                <th style="width: 95px;" class="text-center">Issued Qty</th>
                                <th>Issued To (Receiver)</th>
                                <th>Remarks / Purpose / Serial S/N</th>
                                <th style="width: 80px;" class="text-center">Action</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php if (!empty($stockHistory)): ?>
                                <?php 
                                $sl = $offset + 1;
                                foreach ($stockHistory as $row): 
                                    $rec_name = !empty($row['receiver_name']) ? $row['receiver_name'] : 'Unknown';
                                    $rec_dept = !empty($row['receiver_department']) ? $row['receiver_department'] : '';
                                    $rec_desig = !empty($row['receiver_designation']) ? $row['receiver_designation'] : '';
                                    $first_letter = strtoupper(substr($rec_name, 0, 1));
                                    $co = $row['company_code'] ?? 'HO';
                                ?>
                                <tr>
                                    <td class="font-monospace text-muted">
                                        #<?= (int)$row['id'] ?>
                                    </td>
                                    <td class="text-nowrap fw-semibold text-dark">
                                        <i class="far fa-calendar-alt text-muted me-1 small"></i>
                                        <?= htmlspecialchars(date('Y-M-d', strtotime($row['out_date']))) ?>
                                    </td>
                                    <td>
                                        <span class="badge badge-company" title="<?= htmlspecialchars($company_names_map[$co] ?? $co) ?>">
                                            <?= htmlspecialchars($co) ?>
                                        </span>
                                    </td>
                                    <td>
                                        <div class="fw-bold text-dark" style="font-size: 0.83rem;">
                                            <?= htmlspecialchars($row['product_name'] ?? 'Product #' . $row['product_id']) ?>
                                        </div>
                                        <span class="badge badge-category">
                                            <i class="fas fa-tag me-1 text-muted"></i><?= htmlspecialchars($row['category'] ?? 'General') ?>
                                        </span>
                                    </td>
                                    <td class="text-center">
                                        <span class="badge badge-qty">
                                            <i class="fas fa-arrow-down me-1"></i>-<?= htmlspecialchars($row['quantity']) ?>
                                        </span>
                                    </td>
                                    <td>
                                        <div class="receiver-cell">
                                            <div class="receiver-avatar"><?= $first_letter ?></div>
                                            <div>
                                                <div class="fw-bold text-dark" style="font-size: 0.82rem;">
                                                    <?= htmlspecialchars($rec_name) ?>
                                                </div>
                                                <div class="text-muted small" style="font-size: 0.72rem;">
                                                    <span class="badge bg-light text-secondary border px-1">ID: <?= htmlspecialchars($row['emp_id']) ?></span>
                                                    <?php if ($rec_desig): ?> · <?= htmlspecialchars($rec_desig) ?><?php endif; ?>
                                                    <?php if ($rec_dept): ?> · <?= htmlspecialchars($rec_dept) ?><?php endif; ?>
                                                </div>
                                            </div>
                                        </div>
                                    </td>
                                    <td style="max-width: 280px;">
                                        <?php 
                                        $rem = $row['remarks'] ?? '';
                                        if (empty($rem) && !empty($row['requisition_id'])) {
                                            $rem = 'Requisition #' . $row['requisition_id'];
                                        }
                                        ?>
                                        <div class="text-truncate text-secondary" style="max-width: 270px;" title="<?= htmlspecialchars($rem) ?>">
                                            <?= htmlspecialchars($rem ?: '—') ?>
                                        </div>
                                    </td>
                                    <td class="text-center">
                                        <button type="button" class="btn btn-sm btn-outline-secondary py-1 px-2 btn-view-details" 
                                                data-id="<?= htmlspecialchars($row['id']) ?>"
                                                data-date="<?= htmlspecialchars(date('Y-M-d', strtotime($row['out_date']))) ?>"
                                                data-company="<?= htmlspecialchars($co) ?> (<?= htmlspecialchars($company_names_map[$co] ?? $co) ?>)"
                                                data-product="<?= htmlspecialchars($row['product_name'] ?? 'Product #' . $row['product_id']) ?>"
                                                data-category="<?= htmlspecialchars($row['category'] ?? 'General') ?>"
                                                data-qty="<?= htmlspecialchars($row['quantity']) ?>"
                                                data-empid="<?= htmlspecialchars($row['emp_id']) ?>"
                                                data-empname="<?= htmlspecialchars($rec_name) ?>"
                                                data-desig="<?= htmlspecialchars($rec_desig) ?>"
                                                data-dept="<?= htmlspecialchars($rec_dept) ?>"
                                                data-remarks="<?= htmlspecialchars($rem) ?>"
                                                data-created="<?= htmlspecialchars($row['created_at'] ?? '') ?>"
                                                title="View Transaction Details">
                                            <i class="fas fa-eye text-primary"></i>
                                        </button>
                                    </td>
                                </tr>
                                <?php endforeach; ?>
                            <?php else: ?>
                                <tr>
                                    <td colspan="8" class="text-center py-5">
                                        <div class="text-slate-400 mb-2">
                                            <i class="fas fa-box-open fa-3x" style="color: #cbd5e1;"></i>
                                        </div>
                                        <h6 class="fw-bold text-dark mb-1">No Stock Out Records Found</h6>
                                        <p class="text-muted small mb-0">No matching equipment dispatch transactions were found for the selected company or filters.</p>
                                    </td>
                                </tr>
                            <?php endif; ?>
                        </tbody>
                    </table>
                </div>

                <!-- Pagination Footer -->
                <?php if ($total_pages > 1 || $filtered_count > 0): ?>
                <div class="p-3 border-top d-flex justify-content-between align-items-center flex-wrap gap-2 bg-white">
                    <div class="text-muted small">
                        Showing <b><?= $filtered_count > 0 ? $offset + 1 : 0 ?></b> to <b><?= min($offset + $per_page, $filtered_count) ?></b> of <b><?= number_format($filtered_count) ?></b> entries
                    </div>
                    <?php if ($total_pages > 1): ?>
                    <nav>
                        <ul class="pagination pagination-sm mb-0">
                            <?php
                            $query_params = $_GET;
                            
                            // Previous Link
                            if ($page > 1) {
                                $query_params['page'] = $page - 1;
                                echo '<li class="page-item"><a class="page-link" href="stock_out.php?' . http_build_query($query_params) . '"><i class="fas fa-chevron-left"></i></a></li>';
                            } else {
                                echo '<li class="page-item disabled"><span class="page-link"><i class="fas fa-chevron-left"></i></span></li>';
                            }

                            // Page Number Links
                            $start_p = max(1, $page - 2);
                            $end_p = min($total_pages, $page + 2);
                            if ($start_p > 1) {
                                $query_params['page'] = 1;
                                echo '<li class="page-item"><a class="page-link" href="stock_out.php?' . http_build_query($query_params) . '">1</a></li>';
                                if ($start_p > 2) echo '<li class="page-item disabled"><span class="page-link">...</span></li>';
                            }
                            for ($p_idx = $start_p; $p_idx <= $end_p; $p_idx++) {
                                $query_params['page'] = $p_idx;
                                $active = ($p_idx == $page) ? 'active' : '';
                                echo '<li class="page-item ' . $active . '"><a class="page-link" href="stock_out.php?' . http_build_query($query_params) . '">' . $p_idx . '</a></li>';
                            }
                            if ($end_p < $total_pages) {
                                if ($end_p < $total_pages - 1) echo '<li class="page-item disabled"><span class="page-link">...</span></li>';
                                $query_params['page'] = $total_pages;
                                echo '<li class="page-item"><a class="page-link" href="stock_out.php?' . http_build_query($query_params) . '">' . $total_pages . '</a></li>';
                            }

                            // Next Link
                            if ($page < $total_pages) {
                                $query_params['page'] = $page + 1;
                                echo '<li class="page-item"><a class="page-link" href="stock_out.php?' . http_build_query($query_params) . '"><i class="fas fa-chevron-right"></i></a></li>';
                            } else {
                                echo '<li class="page-item disabled"><span class="page-link"><i class="fas fa-chevron-right"></i></span></li>';
                            }
                            ?>
                        </ul>
                    </nav>
                    <?php endif; ?>
                </div>
                <?php endif; ?>

            </div>

        </div>
    </div>
</div>

<!-- ============================================================================== -->
<!-- MODAL: TRANSACTION DETAILS VIEW -->
<!-- ============================================================================== -->
<div class="modal fade" id="viewDetailsModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-md modal-dialog-centered">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title">
                    <i class="fas fa-file-invoice text-primary me-2"></i> Stock Out Event Details #<span id="dtl_id"></span>
                </h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body p-0">
                <table class="table table-bordered mb-0" style="font-size: 0.84rem;">
                    <tbody>
                        <tr>
                            <th class="bg-light text-muted text-uppercase small" style="width: 35%;">Dispatch Date</th>
                            <td id="dtl_date" class="fw-bold"></td>
                        </tr>
                        <tr>
                            <th class="bg-light text-muted text-uppercase small">Company Branch</th>
                            <td id="dtl_company"></td>
                        </tr>
                        <tr>
                            <th class="bg-light text-muted text-uppercase small">Product Name</th>
                            <td id="dtl_product" class="fw-bold text-dark"></td>
                        </tr>
                        <tr>
                            <th class="bg-light text-muted text-uppercase small">Category</th>
                            <td id="dtl_category"></td>
                        </tr>
                        <tr>
                            <th class="bg-light text-muted text-uppercase small">Quantity Dispatched</th>
                            <td id="dtl_qty" class="fw-bold text-danger"></td>
                        </tr>
                        <tr>
                            <th class="bg-light text-muted text-uppercase small">Employee (Receiver)</th>
                            <td>
                                <div id="dtl_empname" class="fw-bold text-dark"></div>
                                <div id="dtl_empmeta" class="text-muted small"></div>
                            </td>
                        </tr>
                        <tr>
                            <th class="bg-light text-muted text-uppercase small">Remarks / Details</th>
                            <td id="dtl_remarks" style="word-break: break-word;"></td>
                        </tr>
                        <tr>
                            <th class="bg-light text-muted text-uppercase small">System Timestamp</th>
                            <td id="dtl_created" class="text-muted small"></td>
                        </tr>
                    </tbody>
                </table>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-secondary-action" data-bs-dismiss="modal">Close</button>
            </div>
        </div>
    </div>
</div>

<script src="https://code.jquery.com/jquery-3.6.0.min.js"></script>
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
<script>
$(document).ready(function() {
    // Details Modal Populate
    $('.btn-view-details').on('click', function() {
        var btn = $(this);
        $('#dtl_id').text(btn.data('id'));
        $('#dtl_date').text(btn.data('date'));
        $('#dtl_company').html('<span class="badge badge-company">' + btn.data('company') + '</span>');
        $('#dtl_product').text(btn.data('product'));
        $('#dtl_category').html('<span class="badge badge-category">' + btn.data('category') + '</span>');
        $('#dtl_qty').html('-' + btn.data('qty') + ' Unit(s)');
        $('#dtl_empname').text(btn.data('empname'));
        
        var meta = 'Emp ID: ' + btn.data('empid');
        if (btn.data('desig')) meta += ' · ' + btn.data('desig');
        if (btn.data('dept')) meta += ' · ' + btn.data('dept');
        $('#dtl_empmeta').text(meta);

        $('#dtl_remarks').text(btn.data('remarks') || 'None provided');
        $('#dtl_created').text(btn.data('created') || 'N/A');

        var modal = new bootstrap.Modal(document.getElementById('viewDetailsModal'));
        modal.show();
    });
});
</script>
</body>
</html>
