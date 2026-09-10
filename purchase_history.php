<?php
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}
require_once 'config.php';

// Authentication Check
if (!isset($_SESSION['emp_id']) && (!isset($_SESSION['logged_in']) || !$_SESSION['logged_in'])) {
    header("Location: login.php");
    exit;
}

$is_admin = (!empty($_SESSION['is_admin']) && $_SESSION['is_admin']) || (isset($_SESSION['role']) && $_SESSION['role'] === 'admin');
$user_branch = isset($_SESSION['factory_name']) ? $_SESSION['factory_name'] : 'HO';

// 1. Fetch Dynamic Dropdown Options (Years, Categories, Vendors, Companies)
$available_years = [];
try {
    $y_stmt = $pdo->query("SELECT DISTINCT YEAR(sr_date) AS yr FROM stock_in WHERE sr_date IS NOT NULL AND sr_date != '0000-00-00' ORDER BY yr DESC");
    $available_years = $y_stmt->fetchAll(PDO::FETCH_COLUMN);
} catch (Exception $e) {}
if (empty($available_years)) {
    $available_years = [(int)date('Y')];
}

$available_categories = [];
try {
    $c_stmt = $pdo->query("SELECT DISTINCT category FROM products WHERE category IS NOT NULL AND category != '' ORDER BY category ASC");
    $available_categories = $c_stmt->fetchAll(PDO::FETCH_COLUMN);
} catch (Exception $e) {}

$available_vendors = [];
try {
    $v_stmt = $pdo->query("SELECT DISTINCT purchase_from FROM stock_in WHERE purchase_from IS NOT NULL AND TRIM(purchase_from) != '' ORDER BY purchase_from ASC");
    $available_vendors = $v_stmt->fetchAll(PDO::FETCH_COLUMN);
} catch (Exception $e) {}

$all_companies = ['HO', 'STML', 'KSML', 'KTL', 'PFL', 'PYDL', 'PRSL', 'PSSL', 'PFS'];

// 2. Extract and Sanitize Filters
$filter_year = isset($_GET['filter_year']) ? trim($_GET['filter_year']) : '';
$filter_month = isset($_GET['filter_month']) ? trim($_GET['filter_month']) : '';
$filter_category = isset($_GET['filter_category']) ? trim($_GET['filter_category']) : '';
$filter_vendor = isset($_GET['filter_vendor']) ? trim($_GET['filter_vendor']) : '';
$filter_company = $is_admin ? (isset($_GET['filter_company']) ? trim($_GET['filter_company']) : '') : $user_branch;
$search_query = isset($_GET['search']) ? trim($_GET['search']) : '';

// 3. Build Safe SQL Query
$where_clauses = ["1=1"];
$params = [];

if (!$is_admin) {
    $where_clauses[] = "(s.company_code = :user_branch OR s.consignee_company = :user_branch)";
    $params[':user_branch'] = $user_branch;
} elseif (!empty($filter_company)) {
    $where_clauses[] = "(s.company_code = :filter_company OR s.consignee_company = :filter_company)";
    $params[':filter_company'] = $filter_company;
}

if (!empty($filter_year) && is_numeric($filter_year)) {
    $where_clauses[] = "YEAR(s.sr_date) = :filter_year";
    $params[':filter_year'] = (int)$filter_year;
}

if (!empty($filter_month) && is_numeric($filter_month) && $filter_month >= 1 && $filter_month <= 12) {
    $where_clauses[] = "MONTH(s.sr_date) = :filter_month";
    $params[':filter_month'] = (int)$filter_month;
}

if (!empty($filter_category)) {
    $where_clauses[] = "(p.category = :filter_category OR LOWER(p.category) = LOWER(:filter_category))";
    $params[':filter_category'] = $filter_category;
}

if (!empty($filter_vendor)) {
    $where_clauses[] = "s.purchase_from = :filter_vendor";
    $params[':filter_vendor'] = $filter_vendor;
}

if (!empty($search_query)) {
    $where_clauses[] = "(
        p.product_name LIKE :sq 
        OR s.brand_model LIKE :sq 
        OR s.challan_no LIKE :sq 
        OR s.purchase_from LIKE :sq 
        OR s.purbani_serial_number LIKE :sq 
        OR s.prd_serial_number LIKE :sq
        OR s.specification LIKE :sq
        OR s.purchase_for_user LIKE :sq
    )";
    $params[':sq'] = '%' . $search_query . '%';
}

$where_sql = implode(' AND ', $where_clauses);

// 4. Fetch Summary Analytics & Metrics
$total_spend = 0.0;
$total_quantity = 0;
$total_transactions = 0;
$total_vendors = 0;
$avg_unit_price = 0.0;
$priced_records_count = 0;

try {
    $summary_sql = "SELECT 
        COUNT(s.id) AS total_records,
        SUM(s.quantity) AS total_qty,
        SUM(COALESCE(s.total_cost, s.unit_price * s.quantity, 0)) AS total_cost_sum,
        AVG(CASE WHEN s.unit_price > 0 THEN s.unit_price ELSE NULL END) AS avg_price,
        COUNT(CASE WHEN s.unit_price > 0 THEN s.id ELSE NULL END) AS priced_count,
        COUNT(DISTINCT NULLIF(TRIM(s.purchase_from), '')) AS distinct_vendors
    FROM stock_in s
    LEFT JOIN products p ON s.product_id = p.id
    WHERE $where_sql";

    $sum_stmt = $pdo->prepare($summary_sql);
    $sum_stmt->execute($params);
    $summary_row = $sum_stmt->fetch(PDO::FETCH_ASSOC);

    if ($summary_row) {
        $total_transactions = (int)($summary_row['total_records'] ?? 0);
        $total_quantity = (int)($summary_row['total_qty'] ?? 0);
        $total_spend = (float)($summary_row['total_cost_sum'] ?? 0);
        $avg_unit_price = (float)($summary_row['avg_price'] ?? 0);
        $priced_records_count = (int)($summary_row['priced_count'] ?? 0);
        $total_vendors = (int)($summary_row['distinct_vendors'] ?? 0);
    }
} catch (Exception $e) {}

// Fetch Category Spend Breakdown
$category_breakdown = [];
try {
    $cat_breakdown_sql = "SELECT 
        COALESCE(NULLIF(TRIM(p.category), ''), 'General') AS cat_name,
        COUNT(s.id) as item_count,
        SUM(s.quantity) as cat_qty,
        SUM(COALESCE(s.total_cost, s.unit_price * s.quantity, 0)) as cat_spend
    FROM stock_in s
    LEFT JOIN products p ON s.product_id = p.id
    WHERE $where_sql
    GROUP BY cat_name
    ORDER BY cat_qty DESC, cat_spend DESC";

    $cb_stmt = $pdo->prepare($cat_breakdown_sql);
    $cb_stmt->execute($params);
    $category_breakdown = $cb_stmt->fetchAll(PDO::FETCH_ASSOC);
} catch (Exception $e) {}

// Fetch Top Vendors Breakdown
$top_vendors = [];
try {
    $vendor_breakdown_sql = "SELECT 
        COALESCE(NULLIF(TRIM(s.purchase_from), ''), 'Unspecified') AS vendor_name,
        COUNT(s.id) as order_count,
        SUM(s.quantity) as vendor_qty,
        SUM(COALESCE(s.total_cost, s.unit_price * s.quantity, 0)) as vendor_spend
    FROM stock_in s
    LEFT JOIN products p ON s.product_id = p.id
    WHERE $where_sql
    GROUP BY vendor_name
    ORDER BY vendor_qty DESC, vendor_spend DESC
    LIMIT 5";

    $vb_stmt = $pdo->prepare($vendor_breakdown_sql);
    $vb_stmt->execute($params);
    $top_vendors = $vb_stmt->fetchAll(PDO::FETCH_ASSOC);
} catch (Exception $e) {}

// 5. Fetch Detailed Purchase Records
$data_sql = "SELECT 
    s.*,
    p.product_name,
    p.category AS product_category,
    p.tracking_type,
    (SELECT COUNT(*) FROM stock_in_documents d WHERE d.stock_in_id = s.id AND d.status = 'active') as doc_count,
    (SELECT GROUP_CONCAT(CONCAT(d.id, ':', d.document_type, ':', d.original_file_name) SEPARATOR '||') FROM stock_in_documents d WHERE d.stock_in_id = s.id AND d.status = 'active') as doc_list
FROM stock_in s
LEFT JOIN products p ON s.product_id = p.id
WHERE $where_sql
ORDER BY s.sr_date DESC, s.id DESC";

$stmt = $pdo->prepare($data_sql);
$stmt->execute($params);
$purchases = $stmt->fetchAll(PDO::FETCH_ASSOC);

// 6. Handle CSV Export
if (isset($_GET['export']) && $_GET['export'] === 'csv') {
    $filename = "Purchase_History_" . date('Ymd_His') . ".csv";
    header('Content-Type: text/csv; charset=UTF-8');
    header('Content-Disposition: attachment; filename="' . $filename . '"');
    header('Pragma: no-cache');
    header('Expires: 0');
    
    $out = fopen('php://output', 'w');
    // UTF-8 BOM for Excel compatibility
    fprintf($out, chr(0xEF).chr(0xBB).chr(0xBF));
    
    fputcsv($out, [
        'Purchase ID', 'Purchase Date (SR Date)', 'Product Name', 'Category', 'Brand / Model', 
        'Company / Branch', 'Challan / Invoice No.', 'Supplier / Vendor', 'Quantity', 
        'Unit Price (BDT)', 'Total Cost (BDT)', 'Replacement Warranty', 'Service Warranty', 
        'Purchased For User', 'Hardware Serial (S/N)', 'Company Asset Tag'
    ]);
    
    foreach ($purchases as $row) {
        $u_price = (float)($row['unit_price'] ?? 0);
        $t_cost = (float)($row['total_cost'] ?? ($u_price * ($row['quantity'] ?? 1)));
        
        fputcsv($out, [
            $row['id'],
            $row['sr_date'] ?? '',
            $row['product_name'] ?? 'N/A',
            $row['product_category'] ?? 'General',
            $row['brand_model'] ?? '',
            $row['company_code'] ?? ($row['consignee_company'] ?? ''),
            $row['challan_no'] ?? '',
            $row['purchase_from'] ?? 'Unspecified',
            $row['quantity'] ?? 1,
            $u_price > 0 ? number_format($u_price, 2, '.', '') : '0.00',
            $t_cost > 0 ? number_format($t_cost, 2, '.', '') : '0.00',
            $row['replacement_warranty'] ?? '',
            $row['service_warranty'] ?? '',
            $row['purchase_for_user'] ?? '',
            $row['prd_serial_number'] ?? '',
            $row['purbani_serial_number'] ?? ($row['product_prd_serial_number'] ?? '')
        ]);
    }
    
    fclose($out);
    exit;
}

$month_names = [
    1 => 'January', 2 => 'February', 3 => 'March', 4 => 'April',
    5 => 'May', 6 => 'June', 7 => 'July', 8 => 'August',
    9 => 'September', 10 => 'October', 11 => 'November', 12 => 'December'
];

$active_filters_count = 0;
if (!empty($filter_year)) $active_filters_count++;
if (!empty($filter_month)) $active_filters_count++;
if (!empty($filter_category)) $active_filters_count++;
if (!empty($filter_vendor)) $active_filters_count++;
if (!empty($filter_company) && $is_admin) $active_filters_count++;
if (!empty($search_query)) $active_filters_count++;
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Purchase History & Financial Analytics - Purbani IT Inventory</title>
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
            --amber: #d97706;
            --amber-soft: #fffbeb;
            --indigo: #4f46e5;
            --indigo-soft: #eef2ff;
            --rose: #e11d48;
            --rose-soft: #fff1f2;
            --cyan: #0891b2;
            --cyan-soft: #ecfeff;
            --radius-sm: 8px;
            --radius-md: 12px;
            --radius-lg: 16px;
            --shadow-sm: 0 1px 3px 0 rgba(0, 0, 0, 0.05);
            --shadow-md: 0 4px 12px -2px rgba(15, 23, 42, 0.06), 0 2px 6px -1px rgba(15, 23, 42, 0.03);
            --shadow-hover: 0 10px 24px -3px rgba(15, 23, 42, 0.08), 0 4px 8px -2px rgba(15, 23, 42, 0.04);
        }

        body {
            background-color: var(--bg-page);
            font-family: 'Inter', system-ui, -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, sans-serif;
            color: var(--text-primary);
            font-size: 0.84rem;
            line-height: 1.5;
            margin: 0;
            padding: 0;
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

        /* ── Top Page Header Card ── */
        .page-header-card {
            background: var(--card-bg);
            border: 1px solid var(--border-color);
            border-radius: var(--radius-lg);
            padding: 20px 26px;
            margin-bottom: 24px;
            box-shadow: var(--shadow-sm);
            display: flex;
            justify-content: space-between;
            align-items: center;
            flex-wrap: wrap;
            gap: 16px;
        }

        .breadcrumb-nav {
            font-size: 0.76rem;
            color: var(--text-muted);
            margin-bottom: 6px;
            font-weight: 500;
            display: flex;
            align-items: center;
            gap: 6px;
        }
        .breadcrumb-nav a {
            color: var(--text-secondary);
            text-decoration: none;
            transition: color 0.15s;
        }
        .breadcrumb-nav a:hover {
            color: var(--primary);
        }

        .page-title {
            font-size: 1.3rem;
            font-weight: 800;
            color: var(--text-primary);
            margin: 0;
            display: flex;
            align-items: center;
            gap: 12px;
            letter-spacing: -0.3px;
        }

        .page-title-icon {
            width: 38px;
            height: 38px;
            border-radius: 10px;
            background: linear-gradient(135deg, #2563eb, #1d4ed8);
            color: #ffffff;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            font-size: 1.05rem;
            box-shadow: 0 4px 12px rgba(37, 99, 235, 0.25);
            flex-shrink: 0;
        }

        .page-subtitle {
            font-size: 0.82rem;
            color: var(--text-secondary);
            margin: 4px 0 0 0;
        }

        /* ── Action Buttons ── */
        .header-actions {
            display: flex;
            align-items: center;
            gap: 8px;
            flex-wrap: wrap;
        }

        .btn-action-primary {
            background: linear-gradient(135deg, #2563eb, #1d4ed8);
            border: 1px solid #1d4ed8;
            color: #ffffff;
            font-weight: 600;
            font-size: 0.82rem;
            padding: 8px 16px;
            border-radius: var(--radius-sm);
            box-shadow: 0 2px 6px rgba(37, 99, 235, 0.2);
            transition: all 0.2s ease;
            text-decoration: none;
            display: inline-flex;
            align-items: center;
            gap: 7px;
        }
        .btn-action-primary:hover {
            background: linear-gradient(135deg, #1d4ed8, #1e40af);
            color: #ffffff;
            transform: translateY(-1px);
            box-shadow: 0 4px 10px rgba(37, 99, 235, 0.3);
        }

        .btn-action-outline {
            background: #ffffff;
            border: 1px solid var(--border-color);
            color: var(--text-secondary);
            font-weight: 600;
            font-size: 0.82rem;
            padding: 8px 14px;
            border-radius: var(--radius-sm);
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

        /* ── Modern KPI Cards ── */
        .kpi-row {
            margin-bottom: 24px;
        }

        .kpi-card-simple {
            background: var(--card-bg);
            border: 1px solid var(--border-color);
            border-radius: var(--radius-md);
            padding: 18px 20px;
            box-shadow: var(--shadow-sm);
            display: flex;
            justify-content: space-between;
            align-items: center;
            transition: transform 0.2s ease, box-shadow 0.2s ease;
            height: 100%;
        }
        .kpi-card-simple:hover {
            transform: translateY(-2px);
            box-shadow: var(--shadow-hover);
        }

        .kpi-card-label {
            font-size: 0.72rem;
            font-weight: 700;
            text-transform: uppercase;
            letter-spacing: 0.5px;
            color: var(--text-muted);
            margin-bottom: 4px;
        }

        .kpi-card-num {
            font-size: 1.45rem;
            font-weight: 800;
            color: var(--text-primary);
            line-height: 1.15;
            letter-spacing: -0.5px;
        }

        .kpi-card-sub {
            font-size: 0.72rem;
            color: var(--text-secondary);
            margin-top: 4px;
            display: flex;
            align-items: center;
            gap: 4px;
        }

        .kpi-icon-pill {
            width: 44px;
            height: 44px;
            border-radius: 12px;
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 1.15rem;
            flex-shrink: 0;
        }

        /* ── Modern Filter Card ── */
        .filter-card {
            background: var(--card-bg);
            border: 1px solid var(--border-color);
            border-radius: var(--radius-md);
            padding: 18px 22px;
            margin-bottom: 24px;
            box-shadow: var(--shadow-sm);
        }

        .filter-header-bar {
            display: flex;
            justify-content: space-between;
            align-items: center;
            margin-bottom: 14px;
            padding-bottom: 10px;
            border-bottom: 1px solid #f1f5f9;
        }

        .filter-header-title {
            font-size: 0.78rem;
            font-weight: 700;
            color: var(--text-secondary);
            text-transform: uppercase;
            letter-spacing: 0.5px;
            display: flex;
            align-items: center;
            gap: 6px;
        }

        .filter-input-label {
            font-size: 0.72rem;
            font-weight: 600;
            color: var(--text-secondary);
            margin-bottom: 4px;
            display: block;
        }

        .form-control-simple {
            height: 38px;
            font-size: 0.82rem;
            border-radius: var(--radius-sm);
            border: 1px solid #cbd5e1;
            padding: 6px 12px;
            color: var(--text-primary);
            background-color: #ffffff;
            transition: all 0.15s ease;
            width: 100%;
        }
        .form-control-simple:focus {
            border-color: var(--primary);
            box-shadow: 0 0 0 3px rgba(37, 99, 235, 0.12);
            outline: none;
        }

        /* Active Filter Badges */
        .filter-pill-tray {
            display: flex;
            flex-wrap: wrap;
            gap: 6px;
            align-items: center;
            margin-top: 12px;
            padding-top: 10px;
            border-top: 1px dashed var(--border-color);
        }

        .filter-pill {
            display: inline-flex;
            align-items: center;
            gap: 5px;
            background: #eff6ff;
            color: #1e40af;
            border: 1px solid #bfdbfe;
            padding: 3px 9px;
            border-radius: 20px;
            font-size: 0.72rem;
            font-weight: 600;
        }
        .filter-pill-remove {
            color: #60a5fa;
            text-decoration: none;
            font-weight: bold;
            margin-left: 2px;
        }
        .filter-pill-remove:hover {
            color: #1e3a8a;
        }

        /* ── Spending Insights Panels ── */
        .insights-card {
            background: var(--card-bg);
            border: 1px solid var(--border-color);
            border-radius: var(--radius-md);
            padding: 18px 22px;
            box-shadow: var(--shadow-sm);
            margin-bottom: 24px;
            height: 100%;
        }

        .insights-title {
            font-size: 0.82rem;
            font-weight: 700;
            color: var(--text-primary);
            margin-bottom: 14px;
            display: flex;
            align-items: center;
            justify-content: space-between;
        }

        .progress-item {
            margin-bottom: 12px;
        }
        .progress-header {
            display: flex;
            justify-content: space-between;
            font-size: 0.76rem;
            font-weight: 600;
            margin-bottom: 4px;
        }
        .progress-slim {
            height: 6px;
            border-radius: 4px;
            background-color: #f1f5f9;
            overflow: hidden;
        }

        /* ── Polished Data Table Card ── */
        .table-view-card {
            background: var(--card-bg);
            border: 1px solid var(--border-color);
            border-radius: var(--radius-lg);
            overflow: hidden;
            box-shadow: var(--shadow-sm);
            margin-bottom: 40px;
        }

        .table-view-header {
            padding: 16px 22px;
            border-bottom: 1px solid var(--border-color);
            display: flex;
            justify-content: space-between;
            align-items: center;
            flex-wrap: wrap;
            gap: 10px;
            background: #ffffff;
        }

        .erp-data-table {
            width: 100%;
            margin-bottom: 0;
            border-collapse: collapse;
            font-size: 0.82rem;
        }
        .erp-data-table thead th {
            background: #0f172a;
            color: #f8fafc;
            font-weight: 700;
            font-size: 0.72rem;
            text-transform: uppercase;
            letter-spacing: 0.5px;
            padding: 12px 14px;
            border-bottom: 2px solid #1e293b;
            white-space: nowrap;
            vertical-align: middle;
        }
        .erp-data-table tbody td {
            padding: 11px 14px;
            border-bottom: 1px solid #f1f5f9;
            color: var(--text-secondary);
            vertical-align: middle;
        }
        .erp-data-table tbody tr {
            transition: background-color 0.15s ease;
        }
        .erp-data-table tbody tr:hover td {
            background-color: #f8fbff;
            color: var(--text-primary);
        }

        /* Badges & Chips */
        .badge-cat-pill {
            background-color: #f1f5f9;
            color: #334155;
            font-weight: 600;
            font-size: 0.72rem;
            padding: 3px 8px;
            border-radius: 6px;
            border: 1px solid #e2e8f0;
            display: inline-flex;
            align-items: center;
            gap: 5px;
            white-space: nowrap;
        }
        .badge-company-pill {
            background-color: #eff6ff;
            color: #1e40af;
            font-weight: 700;
            font-size: 0.72rem;
            padding: 2px 7px;
            border-radius: 5px;
            border: 1px solid #bfdbfe;
            white-space: nowrap;
        }
        .badge-vendor-pill {
            background-color: #f8fafc;
            color: var(--text-primary);
            font-weight: 600;
            font-size: 0.73rem;
            padding: 3px 8px;
            border-radius: 6px;
            border: 1px solid #e2e8f0;
            white-space: nowrap;
        }
        .badge-qty-pill {
            background-color: #f1f5f9;
            color: var(--text-primary);
            font-weight: 700;
            font-size: 0.76rem;
            padding: 3px 8px;
            border-radius: 6px;
            border: 1px solid #e2e8f0;
        }
        .badge-challan-pill {
            background-color: #f8fafc;
            color: var(--text-secondary);
            font-weight: 600;
            font-size: 0.73rem;
            padding: 2px 7px;
            border-radius: 5px;
            border: 1px solid #e2e8f0;
            display: inline-flex;
            align-items: center;
            gap: 4px;
        }

        /* Buttons & Actions */
        .btn-view-action {
            width: 30px;
            height: 30px;
            border-radius: 6px;
            border: 1px solid var(--border-color);
            background: #ffffff;
            color: var(--text-secondary);
            display: inline-flex;
            align-items: center;
            justify-content: center;
            font-size: 0.8rem;
            transition: all 0.15s ease;
        }
        .btn-view-action:hover {
            background: var(--primary-soft);
            border-color: #bfdbfe;
            color: var(--primary);
        }

        /* Print Optimization */
        @media print {
            .sidebar-column, #mainSidebar, .no-print, .header-actions, .filter-card, .insights-card {
                display: none !important;
            }
            .main-content-area {
                padding: 0 !important;
                height: auto !important;
                overflow: visible !important;
            }
            body {
                background: #ffffff !important;
                color: #000000 !important;
                font-size: 9pt;
            }
            .page-header-card {
                border: none !important;
                box-shadow: none !important;
                padding: 0 0 15px 0 !important;
            }
            .table-view-card {
                border: 1px solid #ddd !important;
                box-shadow: none !important;
            }
            .erp-data-table thead th {
                background: #f1f5f9 !important;
                color: #000000 !important;
            }
        }
    </style>
</head>
<body>
<div class="container-fluid p-0">
<div class="row g-0">

    <!-- Global System Sidebar -->
    <?php include 'sidebar.php'; ?>

    <!-- Main Workspace Container -->
    <div class="col-md-9 col-lg-10 p-0 main-content-area">
        
        <!-- 1. Executive Page Header -->
        <div class="page-header-card">
            <div>
                <div class="breadcrumb-nav">
                    <a href="dashboard.php"><i class="fas fa-home"></i> Dashboard</a>
                    <i class="fas fa-chevron-right" style="font-size: 0.6rem;"></i>
                    <a href="product_list.php">Inventory</a>
                    <i class="fas fa-chevron-right" style="font-size: 0.6rem;"></i>
                    <span class="text-primary fw-semibold">Purchase History & Analytics</span>
                </div>
                <h1 class="page-title">
                    <span class="page-title-icon"><i class="fas fa-file-invoice-dollar"></i></span>
                    Purchase History & Procurement Analytics
                </h1>
                <p class="page-subtitle">Historical procurement logs, financial spending analytics, supplier breakdowns, and monthly purchase audit trail.</p>
            </div>
            <div class="header-actions no-print">
                <a href="stock_in.php" class="btn-action-primary">
                    <i class="fas fa-plus"></i> New Stock In
                </a>
                <a href="view_stock_in.php" class="btn-action-outline">
                    <i class="fas fa-boxes-stacked"></i> Stock In Records
                </a>
                <a href="purchase_history.php?export=csv<?= !empty($_SERVER['QUERY_STRING']) ? '&' . htmlspecialchars($_SERVER['QUERY_STRING']) : '' ?>" class="btn-action-outline" title="Export to CSV">
                    <i class="fas fa-file-excel text-success"></i> Export CSV
                </a>
                <button type="button" onclick="window.print()" class="btn-action-outline" title="Print Procurement Report">
                    <i class="fas fa-print text-primary"></i> Print Report
                </button>
            </div>
        </div>

        <!-- 2. Clean KPI Stat Tiles -->
        <div class="row g-3 kpi-row">
            <!-- Total Recorded Spend -->
            <div class="col-xl-3 col-sm-6">
                <div class="kpi-card-simple">
                    <div>
                        <div class="kpi-card-label">Total Procurement Spend</div>
                        <div class="kpi-card-num font-mono text-primary">
                            ৳ <?= number_format($total_spend, 2) ?>
                        </div>
                        <div class="kpi-card-sub">
                            <i class="fas fa-info-circle text-primary"></i>
                            <span><?= $priced_records_count > 0 ? "Priced entries: $priced_records_count" : "Awaiting price entries" ?></span>
                        </div>
                    </div>
                    <div class="kpi-icon-pill" style="background: var(--primary-soft); color: var(--primary);">
                        <i class="fas fa-wallet"></i>
                    </div>
                </div>
            </div>

            <!-- Total Units Procured -->
            <div class="col-xl-3 col-sm-6">
                <div class="kpi-card-simple">
                    <div>
                        <div class="kpi-card-label">Items Procured</div>
                        <div class="kpi-card-num font-mono text-success">
                            <?= number_format($total_quantity) ?> <span style="font-size: 0.85rem; font-weight: 600;">Units</span>
                        </div>
                        <div class="kpi-card-sub">
                            <i class="fas fa-check-circle text-success"></i>
                            <span>Physical inventory received</span>
                        </div>
                    </div>
                    <div class="kpi-icon-pill" style="background: var(--success-soft); color: var(--success);">
                        <i class="fas fa-boxes-stacked"></i>
                    </div>
                </div>
            </div>

            <!-- Procurement Orders / Batches -->
            <div class="col-xl-3 col-sm-6">
                <div class="kpi-card-simple">
                    <div>
                        <div class="kpi-card-label">Purchase Transactions</div>
                        <div class="kpi-card-num font-mono" style="color: var(--indigo);">
                            <?= number_format($total_transactions) ?> <span style="font-size: 0.85rem; font-weight: 600;">Batches</span>
                        </div>
                        <div class="kpi-card-sub">
                            <i class="fas fa-receipt text-muted"></i>
                            <span>Distinct stock-in challans</span>
                        </div>
                    </div>
                    <div class="kpi-icon-pill" style="background: var(--indigo-soft); color: var(--indigo);">
                        <i class="fas fa-receipt"></i>
                    </div>
                </div>
            </div>

            <!-- Active Suppliers -->
            <div class="col-xl-3 col-sm-6">
                <div class="kpi-card-simple">
                    <div>
                        <div class="kpi-card-label">Active Suppliers</div>
                        <div class="kpi-card-num font-mono" style="color: var(--amber);">
                            <?= number_format($total_vendors) ?> <span style="font-size: 0.85rem; font-weight: 600;">Vendors</span>
                        </div>
                        <div class="kpi-card-sub">
                            <i class="fas fa-tag text-muted"></i>
                            <span>Avg Price: ৳ <?= number_format($avg_unit_price, 2) ?></span>
                        </div>
                    </div>
                    <div class="kpi-icon-pill" style="background: var(--amber-soft); color: var(--amber);">
                        <i class="fas fa-handshake"></i>
                    </div>
                </div>
            </div>
        </div>

        <!-- 3. Dynamic Filter Command Bar -->
        <div class="filter-card no-print">
            <div class="filter-header-bar">
                <div class="filter-header-title">
                    <i class="fas fa-sliders text-primary"></i>
                    <span>Procurement Filters & Search</span>
                    <?php if ($active_filters_count > 0): ?>
                        <span class="badge bg-primary text-white rounded-pill ms-1" style="font-size: 0.68rem;">
                            <?= $active_filters_count ?> Active
                        </span>
                    <?php endif; ?>
                </div>
                <?php if ($active_filters_count > 0): ?>
                    <a href="purchase_history.php" class="text-danger text-decoration-none fw-semibold" style="font-size: 0.74rem;">
                        <i class="fas fa-rotate-left me-1"></i> Reset All Filters
                    </a>
                <?php endif; ?>
            </div>

            <form method="GET" action="purchase_history.php">
                <div class="row g-2 align-items-end">
                    <!-- Year Filter -->
                    <div class="col-6 col-md-2">
                        <label class="filter-input-label">Year</label>
                        <select name="filter_year" class="form-control-simple">
                            <option value="">All Years</option>
                            <?php foreach ($available_years as $yr): ?>
                                <option value="<?= htmlspecialchars($yr) ?>" <?= (string)$filter_year === (string)$yr ? 'selected' : '' ?>>
                                    <?= htmlspecialchars($yr) ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>

                    <!-- Month Filter -->
                    <div class="col-6 col-md-2">
                        <label class="filter-input-label">Month</label>
                        <select name="filter_month" class="form-control-simple">
                            <option value="">All Months</option>
                            <?php foreach ($month_names as $m_num => $m_name): ?>
                                <option value="<?= $m_num ?>" <?= (string)$filter_month === (string)$m_num ? 'selected' : '' ?>>
                                    <?= $m_name ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>

                    <!-- Category Filter -->
                    <div class="col-6 col-md-2">
                        <label class="filter-input-label">Category</label>
                        <select name="filter_category" class="form-control-simple">
                            <option value="">All Categories</option>
                            <?php foreach ($available_categories as $cat): ?>
                                <option value="<?= htmlspecialchars($cat) ?>" <?= strtolower($filter_category) === strtolower($cat) ? 'selected' : '' ?>>
                                    <?= htmlspecialchars($cat) ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>

                    <!-- Vendor Filter -->
                    <div class="col-6 col-md-2">
                        <label class="filter-input-label">Supplier / Vendor</label>
                        <select name="filter_vendor" class="form-control-simple">
                            <option value="">All Suppliers</option>
                            <?php foreach ($available_vendors as $v): ?>
                                <option value="<?= htmlspecialchars($v) ?>" <?= $filter_vendor === $v ? 'selected' : '' ?>>
                                    <?= htmlspecialchars($v) ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>

                    <!-- Branch Filter (Admin Only) -->
                    <?php if ($is_admin): ?>
                    <div class="col-6 col-md-2">
                        <label class="filter-input-label">Company / Branch</label>
                        <select name="filter_company" class="form-control-simple">
                            <option value="">All Branches</option>
                            <?php foreach ($all_companies as $cmp): ?>
                                <option value="<?= $cmp ?>" <?= $filter_company === $cmp ? 'selected' : '' ?>>
                                    <?= $cmp ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <?php else: ?>
                    <div class="col-6 col-md-2">
                        <label class="filter-input-label">Branch Scoped</label>
                        <input type="text" class="form-control-simple bg-light text-muted" value="<?= htmlspecialchars($user_branch) ?>" readonly>
                    </div>
                    <?php endif; ?>

                    <!-- Keyword Search -->
                    <div class="col-12 col-md-2 d-flex gap-2">
                        <div class="flex-grow-1">
                            <label class="filter-input-label">Search</label>
                            <input type="text" name="search" class="form-control-simple" placeholder="Product, S/N, Challan..." value="<?= htmlspecialchars($search_query) ?>">
                        </div>
                        <button type="submit" class="btn-action-primary px-3 align-self-end" style="height: 38px;" title="Apply Filters">
                            <i class="fas fa-filter"></i>
                        </button>
                    </div>
                </div>
            </form>

            <!-- Active Filters Breadcrumb Pills -->
            <?php if ($active_filters_count > 0): ?>
                <div class="filter-pill-tray">
                    <span class="text-muted" style="font-size: 0.72rem; font-weight: 600;">Active Filters:</span>
                    <?php if (!empty($filter_year)): ?>
                        <span class="filter-pill">
                            Year: <?= htmlspecialchars($filter_year) ?>
                            <a href="<?= 'purchase_history.php?' . http_build_query(array_merge($_GET, ['filter_year' => ''])) ?>" class="filter-pill-remove">×</a>
                        </span>
                    <?php endif; ?>
                    <?php if (!empty($filter_month)): ?>
                        <span class="filter-pill">
                            Month: <?= $month_names[(int)$filter_month] ?? $filter_month ?>
                            <a href="<?= 'purchase_history.php?' . http_build_query(array_merge($_GET, ['filter_month' => ''])) ?>" class="filter-pill-remove">×</a>
                        </span>
                    <?php endif; ?>
                    <?php if (!empty($filter_category)): ?>
                        <span class="filter-pill">
                            Category: <?= htmlspecialchars($filter_category) ?>
                            <a href="<?= 'purchase_history.php?' . http_build_query(array_merge($_GET, ['filter_category' => ''])) ?>" class="filter-pill-remove">×</a>
                        </span>
                    <?php endif; ?>
                    <?php if (!empty($filter_vendor)): ?>
                        <span class="filter-pill">
                            Vendor: <?= htmlspecialchars($filter_vendor) ?>
                            <a href="<?= 'purchase_history.php?' . http_build_query(array_merge($_GET, ['filter_vendor' => ''])) ?>" class="filter-pill-remove">×</a>
                        </span>
                    <?php endif; ?>
                    <?php if (!empty($filter_company) && $is_admin): ?>
                        <span class="filter-pill">
                            Branch: <?= htmlspecialchars($filter_company) ?>
                            <a href="<?= 'purchase_history.php?' . http_build_query(array_merge($_GET, ['filter_company' => ''])) ?>" class="filter-pill-remove">×</a>
                        </span>
                    <?php endif; ?>
                    <?php if (!empty($search_query)): ?>
                        <span class="filter-pill">
                            Search: "<?= htmlspecialchars($search_query) ?>"
                            <a href="<?= 'purchase_history.php?' . http_build_query(array_merge($_GET, ['search' => ''])) ?>" class="filter-pill-remove">×</a>
                        </span>
                    <?php endif; ?>
                </div>
            <?php endif; ?>
        </div>

        <!-- 4. Visual Procurement Insights (Category Distribution & Top Vendors) -->
        <div class="row g-3 mb-4 no-print">
            <!-- Category Procurement Distribution -->
            <div class="col-lg-6">
                <div class="insights-card">
                    <div class="insights-title">
                        <span class="d-flex align-items-center gap-2">
                            <i class="fas fa-chart-pie text-primary"></i>
                            Category Procurement Distribution
                        </span>
                        <span class="text-muted" style="font-size: 0.72rem; font-weight: 500;">By Volume & Spend</span>
                    </div>
                    <?php if (!empty($category_breakdown)): ?>
                        <?php 
                        $colors = ['#2563eb', '#059669', '#4f46e5', '#d97706', '#e11d48', '#0891b2', '#7c3aed'];
                        $idx = 0;
                        foreach (array_slice($category_breakdown, 0, 5) as $cb): 
                            $pct_qty = ($total_quantity > 0) ? round(($cb['cat_qty'] / $total_quantity) * 100, 1) : 0;
                            $bar_color = $colors[$idx % count($colors)];
                            $idx++;
                        ?>
                            <div class="progress-item">
                                <div class="progress-header">
                                    <span class="text-dark">
                                        <i class="fas fa-circle me-1" style="font-size: 0.5rem; color: <?= $bar_color ?>;"></i>
                                        <?= htmlspecialchars($cb['cat_name']) ?>
                                    </span>
                                    <span>
                                        <span class="fw-bold text-dark"><?= $cb['cat_qty'] ?> Units</span>
                                        <?php if ($cb['cat_spend'] > 0): ?>
                                            <span class="text-primary ms-1 font-mono">(৳ <?= number_format($cb['cat_spend'], 2) ?>)</span>
                                        <?php endif; ?>
                                        <span class="text-muted ms-1"><?= $pct_qty ?>%</span>
                                    </span>
                                </div>
                                <div class="progress progress-slim">
                                    <div class="progress-bar" role="progressbar" style="width: <?= $pct_qty ?>%; background-color: <?= $bar_color ?>;"></div>
                                </div>
                            </div>
                        <?php endforeach; ?>
                    <?php else: ?>
                        <div class="text-center py-4 text-muted">
                            <i class="fas fa-chart-pie mb-2" style="font-size: 1.5rem; opacity: 0.4;"></i>
                            <div>No category data found for the selected filter.</div>
                        </div>
                    <?php endif; ?>
                </div>
            </div>

            <!-- Top Suppliers by Volume -->
            <div class="col-lg-6">
                <div class="insights-card">
                    <div class="insights-title">
                        <span class="d-flex align-items-center gap-2">
                            <i class="fas fa-building-columns text-indigo" style="color: var(--indigo);"></i>
                            Top Suppliers & Vendors
                        </span>
                        <span class="text-muted" style="font-size: 0.72rem; font-weight: 500;">Procurement Volume</span>
                    </div>
                    <?php if (!empty($top_vendors)): ?>
                        <div class="table-responsive">
                            <table class="table table-sm align-middle mb-0" style="font-size: 0.78rem;">
                                <thead>
                                    <tr class="text-muted" style="font-size: 0.7rem; border-bottom: 1px solid #f1f5f9;">
                                        <th>VENDOR / SUPPLIER</th>
                                        <th class="text-center">ORDERS</th>
                                        <th class="text-center">UNITS</th>
                                        <th class="text-end">TOTAL RECORDED</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php foreach ($top_vendors as $tv): ?>
                                    <tr>
                                        <td class="fw-semibold text-dark">
                                            <i class="fas fa-truck-ramp-box text-muted me-1"></i>
                                            <?= htmlspecialchars($tv['vendor_name']) ?>
                                        </td>
                                        <td class="text-center">
                                            <span class="badge bg-light text-dark border"><?= $tv['order_count'] ?></span>
                                        </td>
                                        <td class="text-center fw-bold font-mono"><?= $tv['vendor_qty'] ?></td>
                                        <td class="text-end fw-bold font-mono text-primary">
                                            <?= $tv['vendor_spend'] > 0 ? '৳ ' . number_format($tv['vendor_spend'], 2) : '<span class="text-muted fst-italic">—</span>' ?>
                                        </td>
                                    </tr>
                                    <?php endforeach; ?>
                                </tbody>
                            </table>
                        </div>
                    <?php else: ?>
                        <div class="text-center py-4 text-muted">
                            <i class="fas fa-handshake mb-2" style="font-size: 1.5rem; opacity: 0.4;"></i>
                            <div>No supplier data recorded yet.</div>
                        </div>
                    <?php endif; ?>
                </div>
            </div>
        </div>

        <!-- 5. Detailed Procurement Ledger Table -->
        <div class="table-view-card">
            <div class="table-view-header">
                <div class="d-flex align-items-center gap-2">
                    <i class="fas fa-list-check text-primary"></i>
                    <span class="fw-bold" style="font-size: 0.9rem; color: var(--text-primary);">Procurement Audit Ledger</span>
                    <span class="badge bg-primary-subtle text-primary border border-primary-subtle ms-1" style="font-size: 0.73rem;">
                        <?= count($purchases) ?> Records Found
                    </span>
                </div>
                <div class="text-muted" style="font-size: 0.75rem;">
                    Sorted chronologically by purchase date (newest first)
                </div>
            </div>

            <div class="table-responsive">
                <table class="table erp-data-table">
                    <thead>
                        <tr>
                            <th width="3%">#</th>
                            <th width="10%">Purchase Date</th>
                            <th width="22%">Product & Model</th>
                            <th width="12%">Category</th>
                            <th width="7%">Branch</th>
                            <th width="11%">Challan / Invoice</th>
                            <th width="12%">Supplier / Vendor</th>
                            <th width="6%" class="text-center">Qty</th>
                            <th width="8%" class="text-end">Unit Price</th>
                            <th width="11%" class="text-end">Total Cost</th>
                            <th width="5%" class="text-center no-print">Action</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if (!empty($purchases)): ?>
                            <?php 
                            $sl = 1;
                            foreach ($purchases as $p): 
                                $unit_pr = (float)($p['unit_price'] ?? 0);
                                $tot_co = (float)($p['total_cost'] ?? ($unit_pr * ($p['quantity'] ?? 1)));
                                $cat_label = !empty($p['product_category']) ? $p['product_category'] : 'General';
                                
                                // Category Icon mapping
                                $cat_icon = 'fa-box';
                                $low_cat = strtolower($cat_label);
                                if (strpos($low_cat, 'laptop') !== false) $cat_icon = 'fa-laptop';
                                elseif (strpos($low_cat, 'desktop') !== false) $cat_icon = 'fa-desktop';
                                elseif (strpos($low_cat, 'printer') !== false) $cat_icon = 'fa-print';
                                elseif (strpos($low_cat, 'server') !== false) $cat_icon = 'fa-server';
                                elseif (strpos($low_cat, 'scanner') !== false) $cat_icon = 'fa-qrcode';
                                elseif (strpos($low_cat, 'router') !== false || strpos($low_cat, 'switch') !== false) $cat_icon = 'fa-network-wired';
                                elseif (strpos($low_cat, 'cctv') !== false || strpos($low_cat, 'dvr') !== false) $cat_icon = 'fa-video';
                                elseif (strpos($low_cat, 'attendance') !== false) $cat_icon = 'fa-fingerprint';
                                elseif (strpos($low_cat, 'firewall') !== false) $cat_icon = 'fa-shield-halved';
                            ?>
                            <tr>
                                <td class="text-muted fw-semibold font-mono"><?= $sl++ ?></td>
                                <td class="fw-semibold text-dark whitespace-nowrap">
                                    <i class="far fa-calendar-alt text-muted me-1"></i>
                                    <?= !empty($p['sr_date']) && $p['sr_date'] !== '0000-00-00' ? date('Y-M-d', strtotime($p['sr_date'])) : '<span class="text-muted">—</span>' ?>
                                </td>
                                <td>
                                    <div class="fw-bold text-dark"><?= htmlspecialchars($p['product_name'] ?? 'Product #' . $p['product_id']) ?></div>
                                    <?php if (!empty($p['brand_model'])): ?>
                                        <div class="text-muted" style="font-size: 0.74rem;">
                                            <i class="fas fa-tag me-1" style="font-size: 0.65rem;"></i><?= htmlspecialchars($p['brand_model']) ?>
                                        </div>
                                    <?php endif; ?>
                                </td>
                                <td>
                                    <span class="badge-cat-pill">
                                        <i class="fas <?= $cat_icon ?> text-primary"></i>
                                        <?= htmlspecialchars($cat_label) ?>
                                    </span>
                                </td>
                                <td>
                                    <span class="badge-company-pill font-mono">
                                        <?= htmlspecialchars($p['company_code'] ?: ($p['consignee_company'] ?: 'HO')) ?>
                                    </span>
                                </td>
                                <td>
                                    <?php if (!empty($p['challan_no'])): ?>
                                        <span class="badge-challan-pill font-mono">
                                            <i class="fas fa-file-invoice text-muted"></i>
                                            <?= htmlspecialchars($p['challan_no']) ?>
                                        </span>
                                    <?php else: ?>
                                        <span class="text-muted" style="font-size: 0.72rem;">—</span>
                                    <?php endif; ?>
                                </td>
                                <td>
                                    <?php if (!empty($p['purchase_from'])): ?>
                                        <span class="badge-vendor-pill">
                                            <?= htmlspecialchars($p['purchase_from']) ?>
                                        </span>
                                    <?php else: ?>
                                        <span class="text-muted fst-italic" style="font-size: 0.72rem;">Unspecified</span>
                                    <?php endif; ?>
                                </td>
                                <td class="text-center">
                                    <span class="badge-qty-pill font-mono"><?= (int)($p['quantity'] ?? 1) ?></span>
                                </td>
                                <td class="text-end font-mono">
                                    <?php if ($unit_pr > 0): ?>
                                        ৳ <?= number_format($unit_pr, 2) ?>
                                    <?php else: ?>
                                        <span class="text-muted fst-italic">—</span>
                                    <?php endif; ?>
                                </td>
                                <td class="text-end font-mono">
                                    <?php if ($tot_co > 0): ?>
                                        <span class="fw-bold text-primary">৳ <?= number_format($tot_co, 2) ?></span>
                                    <?php else: ?>
                                        <span class="text-muted fst-italic">—</span>
                                    <?php endif; ?>
                                </td>
                                <td class="text-center no-print">
                                    <button type="button" class="btn-view-action btn-view-purchase-details" 
                                            data-bs-toggle="modal" 
                                            data-bs-target="#purchaseDetailsModal"
                                            data-id="<?= $p['id'] ?>"
                                            data-date="<?= htmlspecialchars($p['sr_date'] ?? '') ?>"
                                            data-product="<?= htmlspecialchars($p['product_name'] ?? '') ?>"
                                            data-category="<?= htmlspecialchars($cat_label) ?>"
                                            data-brand="<?= htmlspecialchars($p['brand_model'] ?? '') ?>"
                                            data-company="<?= htmlspecialchars($p['company_code'] ?? '') ?>"
                                            data-consignee="<?= htmlspecialchars($p['consignee_company'] ?? '') ?>"
                                            data-challan="<?= htmlspecialchars($p['challan_no'] ?? '') ?>"
                                            data-vendor="<?= htmlspecialchars($p['purchase_from'] ?? '') ?>"
                                            data-qty="<?= $p['quantity'] ?? 1 ?>"
                                            data-unitprice="<?= $unit_pr > 0 ? number_format($unit_pr, 2) : '0.00' ?>"
                                            data-totalcost="<?= $tot_co > 0 ? number_format($tot_co, 2) : '0.00' ?>"
                                            data-repwarranty="<?= htmlspecialchars($p['replacement_warranty'] ?? '') ?>"
                                            data-serwarranty="<?= htmlspecialchars($p['service_warranty'] ?? '') ?>"
                                            data-user="<?= htmlspecialchars($p['purchase_for_user'] ?? '') ?>"
                                            data-userid="<?= htmlspecialchars($p['purchased_for_user_id'] ?? '') ?>"
                                            data-desig="<?= htmlspecialchars($p['purchased_user_designation'] ?? '') ?>"
                                            data-dept="<?= htmlspecialchars($p['purchased_user_dept'] ?? '') ?>"
                                            data-spec="<?= htmlspecialchars($p['specification'] ?? '') ?>"
                                            data-psn="<?= htmlspecialchars($p['purbani_serial_number'] ?? ($p['product_prd_serial_number'] ?? '')) ?>"
                                            data-mfg="<?= htmlspecialchars($p['prd_serial_number'] ?? '') ?>"
                                            data-comments="<?= htmlspecialchars($p['comments'] ?? '') ?>"
                                            data-docs="<?= htmlspecialchars($p['doc_list'] ?? '') ?>"
                                            title="View Full Procurement Details">
                                        <i class="fas fa-eye"></i>
                                    </button>
                                </td>
                            </tr>
                            <?php endforeach; ?>
                        <?php else: ?>
                            <tr>
                                <td colspan="11" class="text-center py-5">
                                    <div class="text-muted mb-2" style="font-size: 2.2rem; opacity: 0.5;">
                                        <i class="fas fa-inbox"></i>
                                    </div>
                                    <div class="fw-bold text-dark fs-6">No Purchase Records Found</div>
                                    <div class="text-muted" style="font-size: 0.78rem;">Try clearing or broadening your filter criteria.</div>
                                </td>
                            </tr>
                        <?php endif; ?>
                    </tbody>
                    <?php if (!empty($purchases)): ?>
                    <tfoot class="bg-light fw-bold" style="border-top: 2px solid var(--border-color);">
                        <tr>
                            <td colspan="7" class="text-end text-dark uppercase" style="font-size: 0.75rem; letter-spacing: 0.4px;">Filtered Ledger Totals:</td>
                            <td class="text-center"><span class="badge bg-dark text-white font-mono"><?= number_format($total_quantity) ?></span></td>
                            <td class="text-end text-muted font-mono" style="font-size: 0.75rem;">
                                <?= $avg_unit_price > 0 ? 'Avg: ৳' . number_format($avg_unit_price, 2) : '—' ?>
                            </td>
                            <td class="text-end text-primary font-mono fs-6">
                                ৳ <?= number_format($total_spend, 2) ?>
                            </td>
                            <td class="no-print"></td>
                        </tr>
                    </tfoot>
                    <?php endif; ?>
                </table>
            </div>
        </div>

    </div>
</div>
</div>

<!-- Detailed Purchase Inspection Modal -->
<div class="modal fade" id="purchaseDetailsModal" tabindex="-1" aria-labelledby="purchaseDetailsModalLabel" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered modal-lg">
        <div class="modal-content border-0 shadow-lg" style="border-radius: var(--radius-lg); overflow: hidden;">
            <div class="modal-header bg-primary text-white py-3 px-4">
                <div class="d-flex align-items-center gap-2">
                    <i class="fas fa-file-invoice fs-5"></i>
                    <h5 class="modal-title fw-bold fs-6 mb-0" id="purchaseDetailsModalLabel">Procurement Line-Item Details</h5>
                </div>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body p-4 bg-slate-50">
                <div class="row g-3">
                    <!-- Basic Product Info Card -->
                    <div class="col-md-6">
                        <div class="bg-white p-3 rounded-3 border h-100 shadow-sm">
                            <h6 class="fw-bold text-dark border-bottom pb-2 mb-2" style="font-size: 0.82rem;">
                                <i class="fas fa-cube text-primary me-1"></i> Product Identification
                            </h6>
                            <table class="table table-sm table-borderless mb-0" style="font-size: 0.78rem;">
                                <tr><td class="text-muted" width="40%">Product:</td><td class="fw-bold text-dark" id="modal-product"></td></tr>
                                <tr><td class="text-muted">Category:</td><td><span class="badge-cat-pill" id="modal-category"></span></td></tr>
                                <tr><td class="text-muted">Brand / Model:</td><td class="fw-semibold" id="modal-brand"></td></tr>
                                <tr><td class="text-muted">Purbani Asset Tag:</td><td><span class="badge bg-dark text-white font-mono" id="modal-psn"></span></td></tr>
                                <tr><td class="text-muted">Hardware S/N:</td><td class="fw-semibold font-mono" id="modal-mfg"></td></tr>
                                <tr><td class="text-muted">Hardware Specs:</td><td class="text-secondary" id="modal-spec"></td></tr>
                            </table>
                        </div>
                    </div>

                    <!-- Financial & Vendor Info Card -->
                    <div class="col-md-6">
                        <div class="bg-white p-3 rounded-3 border h-100 shadow-sm">
                            <h6 class="fw-bold text-dark border-bottom pb-2 mb-2" style="font-size: 0.82rem;">
                                <i class="fas fa-receipt text-success me-1"></i> Financial & Supplier Info
                            </h6>
                            <table class="table table-sm table-borderless mb-0" style="font-size: 0.78rem;">
                                <tr><td class="text-muted" width="40%">Purchase Date:</td><td class="fw-bold font-mono" id="modal-date"></td></tr>
                                <tr><td class="text-muted">Challan / Invoice:</td><td class="fw-semibold font-mono" id="modal-challan"></td></tr>
                                <tr><td class="text-muted">Supplier / Vendor:</td><td class="fw-bold text-dark" id="modal-vendor"></td></tr>
                                <tr><td class="text-muted">Procured Quantity:</td><td><span class="badge bg-light text-dark border font-mono" id="modal-qty"></span></td></tr>
                                <tr><td class="text-muted">Unit Price:</td><td class="fw-semibold font-mono text-dark">৳ <span id="modal-unitprice"></span></td></tr>
                                <tr><td class="text-muted">Total Cost:</td><td class="fw-bold font-mono text-primary fs-6">৳ <span id="modal-totalcost"></span></td></tr>
                            </table>
                        </div>
                    </div>

                    <!-- Warranty & Assignment Info -->
                    <div class="col-md-12">
                        <div class="bg-white p-3 rounded-3 border shadow-sm">
                            <h6 class="fw-bold text-dark border-bottom pb-2 mb-2" style="font-size: 0.82rem;">
                                <i class="fas fa-shield-halved text-amber me-1" style="color: var(--amber);"></i> Warranty, Assignment & Remarks
                            </h6>
                            <div class="row g-2" style="font-size: 0.78rem;">
                                <div class="col-md-4">
                                    <span class="text-muted d-block">Company / Branch:</span>
                                    <span class="badge-company-pill mt-1" id="modal-company"></span>
                                </div>
                                <div class="col-md-4">
                                    <span class="text-muted d-block">Replacement Warranty:</span>
                                    <span class="fw-semibold" id="modal-repwarranty"></span>
                                </div>
                                <div class="col-md-4">
                                    <span class="text-muted d-block">Service Warranty:</span>
                                    <span class="fw-semibold" id="modal-serwarranty"></span>
                                </div>
                                <div class="col-md-6 mt-2">
                                    <span class="text-muted d-block">Initial Assigned User:</span>
                                    <span class="fw-semibold text-dark" id="modal-user"></span>
                                </div>
                                <div class="col-md-6 mt-2">
                                    <span class="text-muted d-block">Remarks / Comments:</span>
                                    <span class="text-secondary" id="modal-comments"></span>
                                </div>
                            </div>
                        </div>
                    </div>

                    <!-- Attached Documents -->
                    <div class="col-md-12">
                        <div class="bg-white p-3 rounded-3 border shadow-sm">
                            <h6 class="fw-bold text-dark border-bottom pb-2 mb-2" style="font-size: 0.82rem;">
                                <i class="fas fa-paperclip text-primary me-1"></i> Attached Procurement Documents
                            </h6>
                            <div id="modal-docs-container" style="font-size: 0.78rem;">
                                <span class="text-muted">No documents attached to this transaction.</span>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
            <div class="modal-footer bg-white py-2 px-4 border-top">
                <button type="button" class="btn btn-secondary btn-sm" data-bs-dismiss="modal">Close</button>
            </div>
        </div>
    </div>
</div>

<script src="https://code.jquery.com/jquery-3.6.0.min.js"></script>
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
<script>
$(document).ready(function() {
    $('.btn-view-purchase-details').on('click', function() {
        var btn = $(this);
        $('#modal-product').text(btn.data('product') || 'N/A');
        $('#modal-category').text(btn.data('category') || 'General');
        $('#modal-brand').text(btn.data('brand') || '—');
        $('#modal-psn').text(btn.data('psn') || '—');
        $('#modal-mfg').text(btn.data('mfg') || '—');
        $('#modal-spec').text(btn.data('spec') || '—');

        $('#modal-date').text(btn.data('date') || '—');
        $('#modal-challan').text(btn.data('challan') || '—');
        $('#modal-vendor').text(btn.data('vendor') || 'Unspecified');
        $('#modal-qty').text(btn.data('qty') + ' Units');
        $('#modal-unitprice').text(btn.data('unitprice') || '0.00');
        $('#modal-totalcost').text(btn.data('totalcost') || '0.00');

        var cmp = btn.data('company') || btn.data('consignee') || 'HO';
        $('#modal-company').text(cmp);
        $('#modal-repwarranty').text(btn.data('repwarranty') || 'None');
        $('#modal-serwarranty').text(btn.data('serwarranty') || 'None');

        var userText = btn.data('user') ? (btn.data('user') + (btn.data('desig') ? ' (' + btn.data('desig') + ')' : '')) : 'In Stock / Unassigned';
        $('#modal-user').text(userText);
        $('#modal-comments').text(btn.data('comments') || 'None');

        // Render document attachments
        var docsRaw = btn.data('docs');
        var docsContainer = $('#modal-docs-container');
        docsContainer.empty();

        if (docsRaw && docsRaw.length > 0) {
            var items = docsRaw.split('||');
            var html = '<div class="d-flex flex-wrap gap-2">';
            items.forEach(function(item) {
                var parts = item.split(':');
                if (parts.length >= 3) {
                    var docId = parts[0];
                    var docType = parts[1];
                    var docName = parts.slice(2).join(':');
                    html += '<a href="download_doc.php?id=' + docId + '" target="_blank" class="btn btn-sm btn-outline-secondary d-inline-flex align-items-center gap-1 text-decoration-none" style="font-size: 0.74rem;">' +
                            '<i class="fas fa-file-pdf text-danger"></i> ' +
                            '<span>' + docType + ': ' + docName + '</span>' +
                            '</a>';
                }
            });
            html += '</div>';
            docsContainer.html(html);
        } else {
            docsContainer.html('<span class="text-muted"><i class="fas fa-info-circle me-1"></i> No procurement documents attached to this record.</span>');
        }
    });
});
</script>
</body>
</html>
