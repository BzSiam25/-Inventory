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

// 1. Fetch Dynamic Dropdown Options from Real Database Records
$available_years = [];
try {
    $y_stmt = $pdo->query("
        SELECT DISTINCT yr FROM (
            SELECT YEAR(purchase_date) AS yr FROM assets WHERE purchase_date IS NOT NULL AND purchase_date != '0000-00-00'
            UNION
            SELECT YEAR(sr_date) AS yr FROM stock_in WHERE sr_date IS NOT NULL AND sr_date != '0000-00-00'
        ) t 
        WHERE yr IS NOT NULL 
        ORDER BY yr DESC
    ");
    $available_years = $y_stmt->fetchAll(PDO::FETCH_COLUMN);
} catch (Exception $e) {}
if (empty($available_years)) {
    $available_years = [(int)date('Y')];
}

$available_categories = [];
try {
    $c_stmt = $pdo->query("
        SELECT DISTINCT cat_name FROM (
            SELECT c.name AS cat_name FROM categories c WHERE c.name IS NOT NULL AND c.name != ''
            UNION
            SELECT DISTINCT category AS cat_name FROM products WHERE category IS NOT NULL AND category != ''
        ) t 
        ORDER BY cat_name ASC
    ");
    $available_categories = $c_stmt->fetchAll(PDO::FETCH_COLUMN);
} catch (Exception $e) {}

$available_vendors = [];
try {
    $v_stmt = $pdo->query("
        SELECT DISTINCT vendor FROM (
            SELECT purchase_from AS vendor FROM assets WHERE purchase_from IS NOT NULL AND TRIM(purchase_from) != ''
            UNION
            SELECT purchase_from AS vendor FROM stock_in WHERE purchase_from IS NOT NULL AND TRIM(purchase_from) != ''
        ) t 
        ORDER BY vendor ASC
    ");
    $available_vendors = $v_stmt->fetchAll(PDO::FETCH_COLUMN);
} catch (Exception $e) {}

$all_companies = ['HO', 'STML', 'KSML', 'KTL', 'PFL', 'PYDL', 'PRSL', 'PSSL', 'PFS', 'BH'];

// 2. Extract and Sanitize Filters
$filter_year = isset($_GET['filter_year']) ? trim($_GET['filter_year']) : '';
$filter_month = isset($_GET['filter_month']) ? trim($_GET['filter_month']) : '';
$filter_category = isset($_GET['filter_category']) ? trim($_GET['filter_category']) : '';
$filter_vendor = isset($_GET['filter_vendor']) ? trim($_GET['filter_vendor']) : '';
$filter_company = $is_admin ? (isset($_GET['filter_company']) ? trim($_GET['filter_company']) : '') : $user_branch;
$search_query = isset($_GET['search']) ? trim($_GET['search']) : '';
$per_page_param = isset($_GET['per_page']) ? trim($_GET['per_page']) : '50';
$per_page = ($per_page_param === 'all') ? 999999 : max(10, min(200, (int)$per_page_param));
$page = max(1, (int)(isset($_GET['page']) ? $_GET['page'] : 1));

// 3. Build Unified Dynamic Subquery & Filter Conditions
$where_clauses = ["1=1"];
$params = [];

if (!$is_admin) {
    $where_clauses[] = "company_code = :user_branch";
    $params[':user_branch'] = $user_branch;
} elseif (!empty($filter_company)) {
    $where_clauses[] = "company_code = :filter_company";
    $params[':filter_company'] = $filter_company;
}

if (!empty($filter_year) && is_numeric($filter_year)) {
    $where_clauses[] = "YEAR(purchase_date) = :filter_year";
    $params[':filter_year'] = (int)$filter_year;
}

if (!empty($filter_month) && is_numeric($filter_month) && $filter_month >= 1 && $filter_month <= 12) {
    $where_clauses[] = "MONTH(purchase_date) = :filter_month";
    $params[':filter_month'] = (int)$filter_month;
}

if (!empty($filter_category)) {
    $where_clauses[] = "LOWER(category_name) = LOWER(:filter_category)";
    $params[':filter_category'] = $filter_category;
}

if (!empty($filter_vendor)) {
    $where_clauses[] = "purchase_from = :filter_vendor";
    $params[':filter_vendor'] = $filter_vendor;
}

if (!empty($search_query)) {
    $where_clauses[] = "(
        product_name LIKE :sq 
        OR brand_model LIKE :sq 
        OR asset_tag LIKE :sq 
        OR serial_no LIKE :sq 
        OR purchase_from LIKE :sq 
        OR challan_no LIKE :sq 
        OR custom_data LIKE :sq 
        OR comments LIKE :sq
    )";
    $params[':sq'] = '%' . $search_query . '%';
}

$where_sql = implode(' AND ', $where_clauses);

// Unified Raw Query Block
$base_union_sql = "
    SELECT 
        'asset' AS src_type,
        a.id AS raw_id,
        a.purchase_date AS purchase_date,
        a.item_name AS product_name,
        a.brand_model AS brand_model,
        COALESCE(c.name, a.item_name, 'General') AS category_name,
        a.company_code AS company_code,
        '' AS challan_no,
        a.purchase_from AS purchase_from,
        1 AS quantity,
        COALESCE(a.unit_price, 0.00) AS unit_price,
        COALESCE(a.unit_price, 0.00) AS total_cost,
        a.purbani_serial_number AS asset_tag,
        a.prd_serial_number AS serial_no,
        a.warranty_period AS warranty_period,
        a.present_condition AS present_condition,
        a.comments AS comments,
        a.custom_fields AS custom_data,
        NULL AS doc_count,
        NULL AS doc_list
    FROM assets a
    LEFT JOIN categories c ON a.category_id = c.id
    WHERE a.delete_flag = 0

    UNION ALL

    SELECT 
        'stock_in' AS src_type,
        s.id AS raw_id,
        s.sr_date AS purchase_date,
        COALESCE(p.product_name, s.brand_model, 'General Product') AS product_name,
        s.brand_model AS brand_model,
        COALESCE(p.category, 'General') AS category_name,
        COALESCE(s.company_code, s.consignee_company, 'HO') AS company_code,
        s.challan_no AS challan_no,
        s.purchase_from AS purchase_from,
        s.quantity AS quantity,
        COALESCE(s.unit_price, 0.00) AS unit_price,
        COALESCE(s.total_cost, s.unit_price * s.quantity, 0.00) AS total_cost,
        COALESCE(s.purbani_serial_number, s.product_prd_serial_number, '') AS asset_tag,
        s.prd_serial_number AS serial_no,
        COALESCE(s.service_warranty, s.replacement_warranty, '') AS warranty_period,
        s.present_status AS present_condition,
        s.comments AS comments,
        s.specification AS custom_data,
        (SELECT COUNT(*) FROM stock_in_documents d WHERE d.stock_in_id = s.id AND d.status = 'active') AS doc_count,
        (SELECT GROUP_CONCAT(CONCAT(d.id, ':', d.document_type, ':', d.original_file_name) SEPARATOR '||') FROM stock_in_documents d WHERE d.stock_in_id = s.id AND d.status = 'active') AS doc_list
    FROM stock_in s
    LEFT JOIN products p ON s.product_id = p.id
    WHERE s.purbani_serial_number IS NULL OR s.purbani_serial_number = '' OR s.purbani_serial_number NOT IN (SELECT purbani_serial_number FROM assets WHERE purbani_serial_number IS NOT NULL AND purbani_serial_number != '')
";

// 4. Summary Key Performance Metrics
$total_spend = 0.0;
$total_quantity = 0;
$total_records = 0;
$total_vendors = 0;
$avg_unit_price = 0.0;
$priced_records_count = 0;

try {
    $summary_sql = "SELECT 
        COUNT(*) AS total_records,
        SUM(quantity) AS total_qty,
        SUM(total_cost) AS total_cost_sum,
        AVG(CASE WHEN unit_price > 0 THEN unit_price ELSE NULL END) AS avg_price,
        COUNT(CASE WHEN unit_price > 0 THEN raw_id ELSE NULL END) AS priced_count,
        COUNT(DISTINCT NULLIF(TRIM(purchase_from), '')) AS distinct_vendors
    FROM ($base_union_sql) u
    WHERE $where_sql";

    $sum_stmt = $pdo->prepare($summary_sql);
    $sum_stmt->execute($params);
    $summary_row = $sum_stmt->fetch(PDO::FETCH_ASSOC);

    if ($summary_row) {
        $total_records = (int)($summary_row['total_records'] ?? 0);
        $total_quantity = (int)($summary_row['total_qty'] ?? 0);
        $total_spend = (float)($summary_row['total_cost_sum'] ?? 0);
        $avg_unit_price = (float)($summary_row['avg_price'] ?? 0);
        $priced_records_count = (int)($summary_row['priced_count'] ?? 0);
        $total_vendors = (int)($summary_row['distinct_vendors'] ?? 0);
    }
} catch (Exception $e) {}

// Calculate Pagination
$total_pages = ($per_page > 0 && $total_records > 0) ? (int)ceil($total_records / $per_page) : 1;
$page = min($total_pages, max(1, $page));
$offset = ($page - 1) * $per_page;

// 5. Fetch Paginated Detailed Purchase Records
$data_sql = "SELECT * FROM ($base_union_sql) u
WHERE $where_sql
ORDER BY purchase_date DESC, raw_id DESC";

if ($per_page_param !== 'all') {
    $data_sql .= " LIMIT $per_page OFFSET $offset";
}

$stmt = $pdo->prepare($data_sql);
$stmt->execute($params);
$purchases = $stmt->fetchAll(PDO::FETCH_ASSOC);

// 6. CSV Export Handler
if (isset($_GET['export']) && $_GET['export'] === 'csv') {
    $filename = "Purchase_History_" . date('Ymd_His') . ".csv";
    header('Content-Type: text/csv; charset=UTF-8');
    header('Content-Disposition: attachment; filename="' . $filename . '"');
    header('Pragma: no-cache');
    header('Expires: 0');
    
    $out = fopen('php://output', 'w');
    fprintf($out, chr(0xEF).chr(0xBB).chr(0xBF));
    
    fputcsv($out, [
        'ID', 'Source', 'Purchase Date', 'Product Name', 'Brand / Model', 'Category', 
        'Company / Branch', 'Asset Tag', 'Serial (S/N)', 'Challan No.', 'Supplier / Vendor', 
        'Quantity', 'Unit Price (BDT)', 'Total Cost (BDT)', 'Warranty Period', 'Condition / Status'
    ]);
    
    $export_stmt = $pdo->prepare("SELECT * FROM ($base_union_sql) u WHERE $where_sql ORDER BY purchase_date DESC, raw_id DESC");
    $export_stmt->execute($params);
    while ($row = $export_stmt->fetch(PDO::FETCH_ASSOC)) {
        $u_price = (float)($row['unit_price'] ?? 0);
        $t_cost = (float)($row['total_cost'] ?? 0);
        
        fputcsv($out, [
            $row['raw_id'],
            $row['src_type'],
            $row['purchase_date'] ?? '',
            $row['product_name'] ?? 'N/A',
            $row['brand_model'] ?? '',
            $row['category_name'] ?? 'General',
            $row['company_code'] ?? '',
            $row['asset_tag'] ?? '',
            $row['serial_no'] ?? '',
            $row['challan_no'] ?? '',
            $row['purchase_from'] ?? 'Unspecified',
            $row['quantity'] ?? 1,
            $u_price > 0 ? number_format($u_price, 2, '.', '') : '0.00',
            $t_cost > 0 ? number_format($t_cost, 2, '.', '') : '0.00',
            $row['warranty_period'] ?? '',
            $row['present_condition'] ?? ''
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
    <title>Purchase History & Procurement Analytics</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.7.2/css/all.min.css">
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800&family=JetBrains+Mono:wght@500;600;700&display=swap" rel="stylesheet">
    <style>
        :root {
            --primary: #2563EB;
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
            --slate-900: #0f172a;
            --slate-800: #1e293b;
            --slate-700: #334155;
            --slate-600: #475569;
            --slate-400: #94a3b8;
            --slate-200: #e2e8f0;
            --slate-100: #f1f5f9;
            --slate-50: #f8fafc;
            --bg-body: #F5F7FA;
        }

        body {
            font-family: 'Inter', system-ui, -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, sans-serif;
            background-color: var(--bg-body);
            color: var(--slate-700);
            font-size: 0.84rem;
            line-height: 1.5;
            margin: 0;
            padding: 0;
            min-height: 100vh;
        }

        .font-mono {
            font-family: 'JetBrains Mono', monospace !important;
        }

        .main-wrapper {
            padding: 24px 30px 48px 30px;
            height: 100vh;
            overflow-y: auto;
        }

        /* ── Header Section ── */
        .page-header-box {
            background: #ffffff;
            border-radius: 14px;
            border: 1px solid #e5e7eb;
            padding: 20px 24px;
            margin-bottom: 24px;
            box-shadow: 0 1px 3px rgba(0, 0, 0, 0.04);
            display: flex;
            justify-content: space-between;
            align-items: center;
            flex-wrap: wrap;
            gap: 16px;
        }

        .breadcrumb-trail {
            font-size: 0.75rem;
            font-weight: 500;
            color: var(--slate-400);
            margin-bottom: 4px;
            display: flex;
            align-items: center;
            gap: 6px;
        }
        .breadcrumb-trail a {
            color: var(--slate-600);
            text-decoration: none;
            transition: color 0.15s ease;
        }
        .breadcrumb-trail a:hover {
            color: var(--primary);
        }

        .header-title {
            font-size: 1.35rem;
            font-weight: 800;
            color: #111827;
            margin: 0;
            display: flex;
            align-items: center;
            gap: 10px;
            letter-spacing: -0.02em;
        }

        .header-title-badge {
            width: 36px;
            height: 36px;
            border-radius: 9px;
            background: linear-gradient(135deg, #2563eb, #1d4ed8);
            color: #ffffff;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            font-size: 1rem;
            box-shadow: 0 3px 8px rgba(37, 99, 235, 0.25);
        }

        .header-subtitle {
            font-size: 0.82rem;
            color: #6b7280;
            margin: 3px 0 0 0;
        }

        /* ── Modern Buttons ── */
        .btn-modern-primary {
            background: linear-gradient(135deg, #2563eb, #1d4ed8);
            color: #ffffff;
            border: none;
            border-radius: 8px;
            padding: 8px 16px;
            font-weight: 600;
            font-size: 0.82rem;
            transition: all 0.2s;
            box-shadow: 0 2px 4px rgba(37, 99, 235, 0.15);
            display: inline-flex;
            align-items: center;
            gap: 6px;
            text-decoration: none;
            cursor: pointer;
        }
        .btn-modern-primary:hover {
            background: linear-gradient(135deg, #1d4ed8, #1e40af);
            color: #ffffff;
            transform: translateY(-1px);
            box-shadow: 0 4px 8px rgba(37, 99, 235, 0.25);
        }

        .btn-modern-secondary {
            background: #ffffff;
            color: #374151;
            border: 1px solid #d1d5db;
            border-radius: 8px;
            padding: 8px 14px;
            font-weight: 600;
            font-size: 0.82rem;
            transition: all 0.2s;
            display: inline-flex;
            align-items: center;
            gap: 6px;
            box-shadow: 0 1px 2px rgba(0,0,0,0.04);
            text-decoration: none;
            cursor: pointer;
        }
        .btn-modern-secondary:hover {
            background: #f9fafb;
            border-color: #9ca3af;
            color: #111827;
        }

        /* ── Summary Stat Cards ── */
        .stat-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(220px, 1fr));
            gap: 16px;
            margin-bottom: 24px;
        }

        .stat-card-box {
            background: #ffffff;
            border-radius: 12px;
            padding: 18px 20px;
            box-shadow: 0 1px 3px rgba(0, 0, 0, 0.04);
            border: 1px solid #e5e7eb;
            display: flex;
            align-items: center;
            justify-content: space-between;
            transition: transform 0.2s ease, box-shadow 0.2s ease;
        }
        .stat-card-box:hover {
            transform: translateY(-2px);
            box-shadow: 0 6px 16px rgba(0, 0, 0, 0.06);
        }

        .stat-card-label {
            font-size: 0.72rem;
            color: #6b7280;
            font-weight: 700;
            text-transform: uppercase;
            letter-spacing: 0.5px;
            margin-bottom: 4px;
        }

        .stat-card-val {
            font-size: 1.45rem;
            color: #111827;
            font-weight: 800;
            line-height: 1.15;
            letter-spacing: -0.02em;
        }

        .stat-card-sub {
            font-size: 0.72rem;
            color: #9ca3af;
            margin-top: 4px;
        }

        .stat-card-icon {
            width: 44px;
            height: 44px;
            border-radius: 10px;
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 1.15rem;
            flex-shrink: 0;
        }

        /* ── Filter Card Section ── */
        .filter-panel-card {
            background: #ffffff;
            border-radius: 12px;
            box-shadow: 0 1px 3px rgba(0, 0, 0, 0.04);
            border: 1px solid #e5e7eb;
            padding: 18px 22px;
            margin-bottom: 24px;
        }

        .filter-header-row {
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
            color: var(--slate-700);
            text-transform: uppercase;
            letter-spacing: 0.5px;
            display: flex;
            align-items: center;
            gap: 6px;
        }

        .form-ctrl-label {
            font-weight: 600;
            color: #374151;
            font-size: 0.72rem;
            margin-bottom: 4px;
            display: block;
        }

        .form-ctrl-modern {
            border-radius: 8px;
            border: 1px solid #d1d5db;
            padding: 7px 11px;
            font-size: 0.83rem;
            color: #111827;
            transition: all 0.2s;
            background-color: #f9fafb;
            width: 100%;
            height: 36px;
        }
        .form-ctrl-modern:focus {
            background-color: #ffffff;
            border-color: #2563eb;
            box-shadow: 0 0 0 3px rgba(37, 99, 235, 0.12);
            outline: none;
        }

        .search-box-wrap {
            position: relative;
        }
        .search-box-wrap i {
            position: absolute;
            left: 11px;
            top: 50%;
            transform: translateY(-50%);
            color: #9ca3af;
            font-size: 0.8rem;
        }
        .form-ctrl-modern.has-icon {
            padding-left: 30px;
        }

        /* Filter Pills */
        .pills-tray {
            display: flex;
            flex-wrap: wrap;
            gap: 6px;
            align-items: center;
            margin-top: 12px;
            padding-top: 10px;
            border-top: 1px dashed #e5e7eb;
        }

        .filter-chip {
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
        .filter-chip-remove {
            color: #3b82f6;
            text-decoration: none;
            font-weight: bold;
            margin-left: 2px;
        }
        .filter-chip-remove:hover {
            color: #1d4ed8;
        }

        /* ── Enterprise Ledger Table ── */
        .table-panel-wrapper {
            background: #ffffff;
            border-radius: 14px;
            box-shadow: 0 1px 3px rgba(0, 0, 0, 0.04);
            border: 1px solid #e5e7eb;
            overflow: hidden;
            margin-bottom: 24px;
        }

        .table-panel-header {
            padding: 16px 22px;
            border-bottom: 1px solid #e5e7eb;
            display: flex;
            justify-content: space-between;
            align-items: center;
            flex-wrap: wrap;
            gap: 12px;
            background: #ffffff;
        }

        .table-panel-title {
            font-size: 0.9rem;
            font-weight: 700;
            color: #111827;
            display: flex;
            align-items: center;
            gap: 8px;
        }

        .records-counter-badge {
            background: #eff6ff;
            color: #2563eb;
            border: 1px solid #bfdbfe;
            font-size: 0.72rem;
            font-weight: 700;
            padding: 2px 8px;
            border-radius: 20px;
        }

        .modern-ledger-table {
            width: 100%;
            border-collapse: separate;
            border-spacing: 0;
            margin: 0;
            font-size: 0.81rem;
        }

        .modern-ledger-table thead th {
            background-color: #f8fafc;
            color: #475569;
            font-size: 0.72rem;
            text-transform: uppercase;
            letter-spacing: 0.05em;
            font-weight: 700;
            padding: 12px 16px;
            border-bottom: 1px solid #e5e7eb;
            white-space: nowrap;
            vertical-align: middle;
        }

        .modern-ledger-table tbody td {
            padding: 12px 16px;
            border-bottom: 1px solid #f1f5f9;
            color: #334155;
            vertical-align: middle;
        }

        .modern-ledger-table tbody tr {
            transition: background-color 0.15s ease;
        }
        .modern-ledger-table tbody tr:hover td {
            background-color: #f8fbff;
        }

        .modern-ledger-table tfoot td {
            padding: 14px 16px;
            background: #f8fafc;
            border-top: 2px solid #e5e7eb;
            font-weight: 700;
        }

        /* Colored Badges */
        .badge-cat-box {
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

        .badge-branch-box {
            background-color: #eff6ff;
            color: #1e40af;
            font-weight: 700;
            font-size: 0.72rem;
            padding: 2px 7px;
            border-radius: 5px;
            border: 1px solid #bfdbfe;
            white-space: nowrap;
        }

        .badge-tag-box {
            color: #0f172a;
            font-weight: 700;
            font-size: 0.76rem;
            background: #f8fafc;
            border: 1px solid #e2e8f0;
            padding: 2px 7px;
            border-radius: 5px;
            white-space: nowrap;
        }

        .btn-inspect-action {
            width: 30px;
            height: 30px;
            border-radius: 6px;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            background-color: #f1f5f9;
            color: #475569;
            border: 1px solid #e2e8f0;
            transition: all 0.2s;
            cursor: pointer;
            font-size: 0.8rem;
            text-decoration: none;
        }
        .btn-inspect-action:hover {
            background-color: #dbeafe;
            color: #2563EB;
            border-color: #bfdbfe;
        }

        /* ── Pagination ── */
        .pagination-bar {
            display: flex;
            justify-content: space-between;
            align-items: center;
            padding: 14px 22px;
            background: #ffffff;
            border-top: 1px solid #f1f5f9;
            flex-wrap: wrap;
            gap: 12px;
            font-size: 0.78rem;
            color: #6b7280;
        }

        .pagination-buttons {
            display: flex;
            align-items: center;
            gap: 4px;
        }

        .pag-btn {
            padding: 5px 10px;
            border-radius: 6px;
            border: 1px solid #e5e7eb;
            color: #374151;
            text-decoration: none;
            font-weight: 500;
            font-size: 0.78rem;
            background: #ffffff;
            transition: all 0.15s;
        }
        .pag-btn:hover {
            background-color: #f3f4f6;
            color: #111827;
        }
        .pag-btn.active {
            background-color: #2563eb;
            border-color: #2563eb;
            color: #ffffff;
            font-weight: 700;
        }
        .pag-btn.disabled {
            color: #9ca3af;
            background: #f9fafb;
            border-color: #e5e7eb;
            pointer-events: none;
        }

        /* ── Detail Inspection Modal ── */
        .modal-sheet-custom .modal-content {
            border-radius: 16px;
            border: none;
            box-shadow: 0 25px 50px -12px rgba(0, 0, 0, 0.25);
            overflow: hidden;
        }

        .modal-sheet-custom .modal-header {
            padding: 18px 24px;
            background: linear-gradient(135deg, #1e40af 0%, #2563eb 100%);
            color: #ffffff;
            align-items: center;
        }

        .modal-sheet-custom .modal-title {
            font-size: 1rem;
            font-weight: 700;
            color: #ffffff;
            display: flex;
            align-items: center;
            gap: 8px;
        }

        .modal-sheet-custom .modal-body {
            padding: 22px;
            background: #F8FAFC;
        }

        .info-card-box {
            background: #ffffff;
            border: 1px solid #e2e8f0;
            border-radius: 10px;
            padding: 16px;
            height: 100%;
        }

        .info-card-heading {
            font-size: 0.75rem;
            font-weight: 700;
            text-transform: uppercase;
            letter-spacing: 0.5px;
            color: #64748b;
            margin-bottom: 12px;
            display: flex;
            align-items: center;
            gap: 6px;
            border-bottom: 1px solid #f1f5f9;
            padding-bottom: 8px;
        }

        .detail-row {
            display: flex;
            justify-content: space-between;
            padding: 5px 0;
            font-size: 0.78rem;
            border-bottom: 1px solid #f8fafc;
        }
        .detail-row:last-child {
            border-bottom: none;
        }
        .detail-lbl {
            color: #64748b;
            font-weight: 500;
        }
        .detail-val {
            color: #0f172a;
            font-weight: 600;
            text-align: right;
        }

        /* Print Media Styles */
        @media print {
            .sidebar-column, #mainSidebar, .no-print, .btn-modern-primary, .btn-modern-secondary, .filter-panel-card, .pagination-bar {
                display: none !important;
            }
            .main-wrapper {
                padding: 0 !important;
                height: auto !important;
                overflow: visible !important;
            }
            body {
                background: #ffffff !important;
                color: #000000 !important;
                font-size: 9pt;
            }
            .table-panel-wrapper {
                border: 1px solid #ddd !important;
                box-shadow: none !important;
            }
            .modern-ledger-table thead th {
                background: #f1f5f9 !important;
                color: #000000 !important;
            }
        }
    </style>
</head>
<body>
<div class="container-fluid p-0">
<div class="row g-0">

    <!-- Global App Sidebar -->
    <?php include 'sidebar.php'; ?>

    <!-- Main Workspace -->
    <div class="col-md-9 col-lg-10 p-0 main-wrapper">
        
        <!-- 1. Modern Page Header -->
        <div class="page-header-box">
            <div>
                <div class="breadcrumb-trail">
                    <a href="dashboard.php"><i class="fas fa-home"></i> Dashboard</a>
                    <i class="fas fa-chevron-right" style="font-size: 0.6rem;"></i>
                    <a href="product_list.php">Inventory</a>
                    <i class="fas fa-chevron-right" style="font-size: 0.6rem;"></i>
                    <span class="text-primary fw-semibold">Purchase History & Analytics</span>
                </div>
                <h1 class="header-title">
                    <span class="header-title-badge"><i class="fas fa-file-invoice-dollar"></i></span>
                    Purchase History & Procurement Analytics
                </h1>
                <p class="header-subtitle">Comprehensive dynamic audit trail of all asset procurements, supplier spend analytics, and equipment purchase logs.</p>
            </div>
            
            <div class="d-flex align-items-center gap-2 no-print flex-wrap">
                <a href="stock_in.php" class="btn-modern-primary">
                    <i class="fas fa-plus"></i> New Stock In
                </a>
                <a href="view_stock_in.php" class="btn-modern-secondary">
                    <i class="fas fa-boxes-stacked text-primary"></i> Stock In Records
                </a>
                <a href="purchase_history.php?export=csv<?= !empty($_SERVER['QUERY_STRING']) ? '&' . htmlspecialchars($_SERVER['QUERY_STRING']) : '' ?>" class="btn-modern-secondary" title="Export Filtered Records to CSV">
                    <i class="fas fa-file-excel text-success"></i> Export CSV
                </a>
                <button type="button" onclick="window.print()" class="btn-modern-secondary" title="Print Purchase Report">
                    <i class="fas fa-print text-primary"></i> Print
                </button>
            </div>
        </div>

        <!-- 2. Vibrant KPI Stat Cards -->
        <div class="stat-grid">
            <!-- Stat 1: Total Spend -->
            <div class="stat-card-box">
                <div>
                    <div class="stat-card-label">Total Procurement Spend</div>
                    <div class="stat-card-val font-mono text-primary">
                        ৳ <?= number_format($total_spend, 2) ?>
                    </div>
                    <div class="stat-card-sub">
                        <i class="fas fa-wallet text-primary me-1"></i>
                        <span><?= $priced_records_count > 0 ? "Priced records: $priced_records_count" : "Dynamic procurement log" ?></span>
                    </div>
                </div>
                <div class="stat-card-icon" style="background: var(--primary-soft); color: var(--primary);">
                    <i class="fas fa-coins"></i>
                </div>
            </div>

            <!-- Stat 2: Procured Units -->
            <div class="stat-card-box">
                <div>
                    <div class="stat-card-label">Items Procured</div>
                    <div class="stat-card-val font-mono text-success">
                        <?= number_format($total_quantity) ?> <span style="font-size: 0.85rem; font-weight: 600;">Units</span>
                    </div>
                    <div class="stat-card-sub">
                        <i class="fas fa-boxes-stacked text-success me-1"></i>
                        <span>Total physical assets received</span>
                    </div>
                </div>
                <div class="stat-card-icon" style="background: var(--success-soft); color: var(--success);">
                    <i class="fas fa-cubes"></i>
                </div>
            </div>

            <!-- Stat 3: Purchase Records -->
            <div class="stat-card-box">
                <div>
                    <div class="stat-card-label">Procurement Entries</div>
                    <div class="stat-card-val font-mono" style="color: var(--indigo);">
                        <?= number_format($total_records) ?> <span style="font-size: 0.85rem; font-weight: 600;">Records</span>
                    </div>
                    <div class="stat-card-sub">
                        <i class="fas fa-receipt text-muted me-1"></i>
                        <span>Historical asset records</span>
                    </div>
                </div>
                <div class="stat-card-icon" style="background: var(--indigo-soft); color: var(--indigo);">
                    <i class="fas fa-receipt"></i>
                </div>
            </div>

            <!-- Stat 4: Active Suppliers -->
            <div class="stat-card-box">
                <div>
                    <div class="stat-card-label">Active Suppliers</div>
                    <div class="stat-card-val font-mono" style="color: var(--amber);">
                        <?= number_format($total_vendors) ?> <span style="font-size: 0.85rem; font-weight: 600;">Vendors</span>
                    </div>
                    <div class="stat-card-sub">
                        <i class="fas fa-handshake text-muted me-1"></i>
                        <span><?= $avg_unit_price > 0 ? "Avg: ৳ " . number_format($avg_unit_price, 2) : "Registered partners & dealers" ?></span>
                    </div>
                </div>
                <div class="stat-card-icon" style="background: var(--amber-soft); color: var(--amber);">
                    <i class="fas fa-handshake"></i>
                </div>
            </div>
        </div>

        <!-- 3. Dynamic Filter Command Card -->
        <div class="filter-panel-card no-print">
            <div class="filter-header-row">
                <div class="filter-header-title">
                    <i class="fas fa-sliders text-primary"></i>
                    <span>Dynamic Procurement Filters</span>
                    <?php if ($active_filters_count > 0): ?>
                        <span class="records-counter-badge ms-1">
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
                        <label class="form-ctrl-label">Purchase Year</label>
                        <select name="filter_year" class="form-ctrl-modern">
                            <option value="">All Years (<?= count($available_years) ?>)</option>
                            <?php foreach ($available_years as $yr): ?>
                                <option value="<?= htmlspecialchars($yr) ?>" <?= (string)$filter_year === (string)$yr ? 'selected' : '' ?>>
                                    Year <?= htmlspecialchars($yr) ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>

                    <!-- Month Filter -->
                    <div class="col-6 col-md-2">
                        <label class="form-ctrl-label">Purchase Month</label>
                        <select name="filter_month" class="form-ctrl-modern">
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
                        <label class="form-ctrl-label">Category</label>
                        <select name="filter_category" class="form-ctrl-modern">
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
                        <label class="form-ctrl-label">Supplier / Vendor</label>
                        <select name="filter_vendor" class="form-ctrl-modern">
                            <option value="">All Suppliers (<?= count($available_vendors) ?>)</option>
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
                        <label class="form-ctrl-label">Company / Branch</label>
                        <select name="filter_company" class="form-ctrl-modern">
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
                        <label class="form-ctrl-label">Branch Scoped</label>
                        <input type="text" class="form-ctrl-modern bg-light text-muted" value="<?= htmlspecialchars($user_branch) ?>" readonly>
                    </div>
                    <?php endif; ?>

                    <!-- Keyword Search -->
                    <div class="col-12 col-md-2 d-flex gap-2">
                        <div class="flex-grow-1">
                            <label class="form-ctrl-label">Search</label>
                            <div class="search-box-wrap">
                                <i class="fas fa-search"></i>
                                <input type="text" name="search" class="form-ctrl-modern has-icon" placeholder="Tag, S/N, Model..." value="<?= htmlspecialchars($search_query) ?>">
                            </div>
                        </div>
                        <button type="submit" class="btn-modern-primary px-3 align-self-end" style="height: 36px;" title="Apply Filters">
                            <i class="fas fa-filter"></i>
                        </button>
                    </div>
                </div>
            </form>

            <!-- Active Filters Breadcrumb Tray -->
            <?php if ($active_filters_count > 0): ?>
                <div class="pills-tray">
                    <span class="text-muted" style="font-size: 0.72rem; font-weight: 600;">Active Filters:</span>
                    <?php if (!empty($filter_year)): ?>
                        <span class="filter-chip">
                            Year: <?= htmlspecialchars($filter_year) ?>
                            <a href="<?= 'purchase_history.php?' . http_build_query(array_merge($_GET, ['filter_year' => '', 'page' => 1])) ?>" class="filter-chip-remove">×</a>
                        </span>
                    <?php endif; ?>
                    <?php if (!empty($filter_month)): ?>
                        <span class="filter-chip">
                            Month: <?= $month_names[(int)$filter_month] ?? $filter_month ?>
                            <a href="<?= 'purchase_history.php?' . http_build_query(array_merge($_GET, ['filter_month' => '', 'page' => 1])) ?>" class="filter-chip-remove">×</a>
                        </span>
                    <?php endif; ?>
                    <?php if (!empty($filter_category)): ?>
                        <span class="filter-chip">
                            Category: <?= htmlspecialchars($filter_category) ?>
                            <a href="<?= 'purchase_history.php?' . http_build_query(array_merge($_GET, ['filter_category' => '', 'page' => 1])) ?>" class="filter-chip-remove">×</a>
                        </span>
                    <?php endif; ?>
                    <?php if (!empty($filter_vendor)): ?>
                        <span class="filter-chip">
                            Supplier: <?= htmlspecialchars($filter_vendor) ?>
                            <a href="<?= 'purchase_history.php?' . http_build_query(array_merge($_GET, ['filter_vendor' => '', 'page' => 1])) ?>" class="filter-chip-remove">×</a>
                        </span>
                    <?php endif; ?>
                    <?php if (!empty($filter_company) && $is_admin): ?>
                        <span class="filter-chip">
                            Branch: <?= htmlspecialchars($filter_company) ?>
                            <a href="<?= 'purchase_history.php?' . http_build_query(array_merge($_GET, ['filter_company' => '', 'page' => 1])) ?>" class="filter-chip-remove">×</a>
                        </span>
                    <?php endif; ?>
                    <?php if (!empty($search_query)): ?>
                        <span class="filter-chip">
                            "<?= htmlspecialchars($search_query) ?>"
                            <a href="<?= 'purchase_history.php?' . http_build_query(array_merge($_GET, ['search' => '', 'page' => 1])) ?>" class="filter-chip-remove">×</a>
                        </span>
                    <?php endif; ?>
                    <a href="purchase_history.php" class="text-primary text-decoration-none fw-semibold ms-2" style="font-size: 0.74rem;">Clear All</a>
                </div>
            <?php endif; ?>
        </div>

        <!-- 4. High-Density Enterprise Table Card -->
        <div class="table-panel-wrapper">
            <div class="table-panel-header">
                <div class="table-panel-title">
                    <i class="fas fa-list-check text-primary"></i>
                    <span>Procurement Audit Ledger</span>
                    <span class="records-counter-badge font-mono"><?= number_format($total_records) ?> dynamic entries</span>
                </div>
                <div class="d-flex align-items-center gap-3" style="font-size: 0.78rem; color: #6b7280;">
                    <div>
                        Show:
                        <a href="<?= 'purchase_history.php?' . http_build_query(array_merge($_GET, ['per_page' => '25', 'page' => 1])) ?>" class="text-decoration-none <?= $per_page === 25 ? 'fw-bold text-dark' : 'text-muted' ?>">25</a> |
                        <a href="<?= 'purchase_history.php?' . http_build_query(array_merge($_GET, ['per_page' => '50', 'page' => 1])) ?>" class="text-decoration-none <?= $per_page === 50 ? 'fw-bold text-dark' : 'text-muted' ?>">50</a> |
                        <a href="<?= 'purchase_history.php?' . http_build_query(array_merge($_GET, ['per_page' => '100', 'page' => 1])) ?>" class="text-decoration-none <?= $per_page === 100 ? 'fw-bold text-dark' : 'text-muted' ?>">100</a> |
                        <a href="<?= 'purchase_history.php?' . http_build_query(array_merge($_GET, ['per_page' => 'all', 'page' => 1])) ?>" class="text-decoration-none <?= $per_page_param === 'all' ? 'fw-bold text-dark' : 'text-muted' ?>">All</a>
                    </div>
                </div>
            </div>

            <div class="table-responsive">
                <table class="table modern-ledger-table">
                    <thead>
                        <tr>
                            <th width="3%">#</th>
                            <th width="10%">Purchase Date</th>
                            <th width="20%">Product & Model</th>
                            <th width="12%">Category</th>
                            <th width="7%">Branch</th>
                            <th width="13%">Asset Tag</th>
                            <th width="13%">Supplier / Vendor</th>
                            <th width="5%" class="text-center">Qty</th>
                            <th width="8%" class="text-end">Unit Price</th>
                            <th width="10%" class="text-end">Total Cost</th>
                            <th width="4%" class="text-center no-print">Action</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if (!empty($purchases)): ?>
                            <?php 
                            $sl = $offset + 1;
                            foreach ($purchases as $p): 
                                $unit_pr = (float)($p['unit_price'] ?? 0);
                                $tot_co = (float)($p['total_cost'] ?? 0);
                                $cat_label = !empty($p['category_name']) ? $p['category_name'] : 'General';
                                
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
                                
                                // Parse custom fields if JSON
                                $parsed_user = '';
                                $parsed_spec = '';
                                if (!empty($p['custom_data'])) {
                                    $json = json_decode($p['custom_data'], true);
                                    if (is_array($json)) {
                                        $parsed_user = $json['purchased_for_user'] ?? ($json['purchase_for'] ?? ($json['existing_user'] ?? ''));
                                        $parsed_spec = $json['specification'] ?? '';
                                        if (empty($parsed_spec)) {
                                            $parts = [];
                                            if (!empty($json['processor'])) $parts[] = $json['processor'];
                                            if (!empty($json['ram'])) $parts[] = 'RAM: ' . $json['ram'];
                                            if (!empty($json['ssd'])) $parts[] = 'SSD: ' . $json['ssd'];
                                            if (!empty($json['hdd'])) $parts[] = 'HDD: ' . $json['hdd'];
                                            $parsed_spec = implode(' | ', $parts);
                                        }
                                    } else {
                                        $parsed_spec = $p['custom_data'];
                                    }
                                }
                            ?>
                            <tr>
                                <td class="font-mono text-muted"><?= $sl++ ?></td>
                                <td class="font-mono fw-semibold text-dark whitespace-nowrap">
                                    <i class="far fa-calendar-alt text-muted me-1"></i>
                                    <?= !empty($p['purchase_date']) && $p['purchase_date'] !== '0000-00-00' ? date('Y-M-d', strtotime($p['purchase_date'])) : '<span class="text-muted">—</span>' ?>
                                </td>
                                <td>
                                    <div class="fw-bold text-dark"><?= htmlspecialchars($p['product_name'] ?? 'Asset #' . $p['raw_id']) ?></div>
                                    <?php if (!empty($p['brand_model'])): ?>
                                        <div class="text-muted" style="font-size: 0.74rem;">
                                            <i class="fas fa-tag me-1" style="font-size: 0.65rem;"></i><?= htmlspecialchars($p['brand_model']) ?>
                                        </div>
                                    <?php endif; ?>
                                </td>
                                <td>
                                    <span class="badge-cat-box">
                                        <i class="fas <?= $cat_icon ?> text-primary"></i>
                                        <?= htmlspecialchars($cat_label) ?>
                                    </span>
                                </td>
                                <td>
                                    <span class="badge-branch-box font-mono">
                                        <?= htmlspecialchars($p['company_code'] ?: 'HO') ?>
                                    </span>
                                </td>
                                <td>
                                    <?php if (!empty($p['asset_tag'])): ?>
                                        <span class="badge-tag-box font-mono">
                                            <?= htmlspecialchars($p['asset_tag']) ?>
                                        </span>
                                    <?php elseif (!empty($p['serial_no'])): ?>
                                        <span class="font-mono text-muted" style="font-size: 0.74rem;">
                                            S/N: <?= htmlspecialchars($p['serial_no']) ?>
                                        </span>
                                    <?php else: ?>
                                        <span class="text-muted" style="font-size: 0.72rem;">—</span>
                                    <?php endif; ?>
                                </td>
                                <td>
                                    <?php if (!empty($p['purchase_from'])): ?>
                                        <span class="fw-semibold text-dark">
                                            <?= htmlspecialchars($p['purchase_from']) ?>
                                        </span>
                                    <?php else: ?>
                                        <span class="text-muted fst-italic" style="font-size: 0.72rem;">Unspecified</span>
                                    <?php endif; ?>
                                </td>
                                <td class="text-center font-mono">
                                    <span class="badge bg-light text-dark border"><?= (int)($p['quantity'] ?? 1) ?></span>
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
                                    <button type="button" class="btn-inspect-action btn-view-purchase-details" 
                                            data-bs-toggle="modal" 
                                            data-bs-target="#purchaseDetailsModal"
                                            data-id="<?= $p['raw_id'] ?>"
                                            data-source="<?= $p['src_type'] ?>"
                                            data-date="<?= htmlspecialchars($p['purchase_date'] ?? '') ?>"
                                            data-product="<?= htmlspecialchars($p['product_name'] ?? '') ?>"
                                            data-category="<?= htmlspecialchars($cat_label) ?>"
                                            data-brand="<?= htmlspecialchars($p['brand_model'] ?? '') ?>"
                                            data-company="<?= htmlspecialchars($p['company_code'] ?? '') ?>"
                                            data-challan="<?= htmlspecialchars($p['challan_no'] ?? '') ?>"
                                            data-vendor="<?= htmlspecialchars($p['purchase_from'] ?? '') ?>"
                                            data-qty="<?= $p['quantity'] ?? 1 ?>"
                                            data-unitprice="<?= $unit_pr > 0 ? number_format($unit_pr, 2) : '0.00' ?>"
                                            data-totalcost="<?= $tot_co > 0 ? number_format($tot_co, 2) : '0.00' ?>"
                                            data-warranty="<?= htmlspecialchars($p['warranty_period'] ?? '') ?>"
                                            data-user="<?= htmlspecialchars($parsed_user) ?>"
                                            data-spec="<?= htmlspecialchars($parsed_spec) ?>"
                                            data-psn="<?= htmlspecialchars($p['asset_tag'] ?? '') ?>"
                                            data-mfg="<?= htmlspecialchars($p['serial_no'] ?? '') ?>"
                                            data-comments="<?= htmlspecialchars($p['comments'] ?? '') ?>"
                                            data-docs="<?= htmlspecialchars($p['doc_list'] ?? '') ?>"
                                            title="View Full Procurement Inspection">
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
                                    <div class="fw-bold text-dark fs-6">No Dynamic Records Found</div>
                                    <div class="text-muted" style="font-size: 0.78rem;">Try clearing or adjusting your filter criteria.</div>
                                </td>
                            </tr>
                        <?php endif; ?>
                    </tbody>
                    <?php if (!empty($purchases)): ?>
                    <tfoot>
                        <tr>
                            <td colspan="7" class="text-end text-dark uppercase" style="font-size: 0.75rem; letter-spacing: 0.4px;">Total Filtered Procurement:</td>
                            <td class="text-center font-mono"><span class="badge bg-dark text-white"><?= number_format($total_quantity) ?></span></td>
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

            <!-- Pagination Bar -->
            <?php if ($total_pages > 1 && $per_page_param !== 'all'): ?>
                <div class="pagination-bar no-print">
                    <div>
                        Showing <span class="fw-bold text-dark"><?= $offset + 1 ?></span> to <span class="fw-bold text-dark"><?= min($total_records, $offset + count($purchases)) ?></span> of <span class="fw-bold text-dark"><?= number_format($total_records) ?></span> entries
                    </div>
                    <div class="pagination-buttons">
                        <?php if ($page > 1): ?>
                            <a href="<?= 'purchase_history.php?' . http_build_query(array_merge($_GET, ['page' => $page - 1])) ?>" class="pag-btn">
                                <i class="fas fa-chevron-left me-1"></i> Prev
                            </a>
                        <?php else: ?>
                            <span class="pag-btn disabled"><i class="fas fa-chevron-left me-1"></i> Prev</span>
                        <?php endif; ?>

                        <?php 
                        $start_p = max(1, $page - 2);
                        $end_p = min($total_pages, $page + 2);
                        if ($start_p > 1) {
                            echo '<a href="purchase_history.php?' . http_build_query(array_merge($_GET, ['page' => 1])) . '" class="pag-btn">1</a>';
                            if ($start_p > 2) echo '<span class="px-1 text-muted">…</span>';
                        }
                        for ($i = $start_p; $i <= $end_p; $i++) {
                            $active = ($i === $page) ? 'active' : '';
                            echo '<a href="purchase_history.php?' . http_build_query(array_merge($_GET, ['page' => $i])) . '" class="pag-btn ' . $active . '">' . $i . '</a>';
                        }
                        if ($end_p < $total_pages) {
                            if ($end_p < $total_pages - 1) echo '<span class="px-1 text-muted">…</span>';
                            echo '<a href="purchase_history.php?' . http_build_query(array_merge($_GET, ['page' => $total_pages])) . '" class="pag-btn">' . $total_pages . '</a>';
                        }
                        ?>

                        <?php if ($page < $total_pages): ?>
                            <a href="<?= 'purchase_history.php?' . http_build_query(array_merge($_GET, ['page' => $page + 1])) ?>" class="pag-btn">
                                Next <i class="fas fa-chevron-right ms-1"></i>
                            </a>
                        <?php else: ?>
                            <span class="pag-btn disabled">Next <i class="fas fa-chevron-right ms-1"></i></span>
                        <?php endif; ?>
                    </div>
                </div>
            <?php endif; ?>
        </div>

    </div>
</div>
</div>

<!-- Detailed Line-Item Inspection Modal -->
<div class="modal fade modal-sheet-custom" id="purchaseDetailsModal" tabindex="-1" aria-labelledby="purchaseDetailsModalLabel" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered modal-lg">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title" id="purchaseDetailsModalLabel">
                    <i class="fas fa-file-invoice"></i> Procurement Line-Item Inspection
                </h5>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body">
                <div class="row g-3">
                    <!-- Product Info Box -->
                    <div class="col-md-6">
                        <div class="info-card-box">
                            <div class="info-card-heading">
                                <i class="fas fa-cube text-primary"></i> Product Details
                            </div>
                            <div class="detail-row">
                                <span class="detail-lbl">Product:</span>
                                <span class="detail-val" id="modal-product"></span>
                            </div>
                            <div class="detail-row">
                                <span class="detail-lbl">Category:</span>
                                <span class="detail-val" id="modal-category"></span>
                            </div>
                            <div class="detail-row">
                                <span class="detail-lbl">Brand / Model:</span>
                                <span class="detail-val" id="modal-brand"></span>
                            </div>
                            <div class="detail-row">
                                <span class="detail-lbl">Asset Tag:</span>
                                <span class="detail-val font-mono text-primary" id="modal-psn"></span>
                            </div>
                            <div class="detail-row">
                                <span class="detail-lbl">Serial Number:</span>
                                <span class="detail-val font-mono" id="modal-mfg"></span>
                            </div>
                            <div class="detail-row">
                                <span class="detail-lbl">Specifications:</span>
                                <span class="detail-val" id="modal-spec" style="max-width: 60%; font-size: 0.74rem;"></span>
                            </div>
                        </div>
                    </div>

                    <!-- Financial Box -->
                    <div class="col-md-6">
                        <div class="info-card-box">
                            <div class="info-card-heading">
                                <i class="fas fa-receipt text-success"></i> Financial & Supplier
                            </div>
                            <div class="detail-row">
                                <span class="detail-lbl">Purchase Date:</span>
                                <span class="detail-val font-mono" id="modal-date"></span>
                            </div>
                            <div class="detail-row">
                                <span class="detail-lbl">Challan / Invoice:</span>
                                <span class="detail-val font-mono" id="modal-challan"></span>
                            </div>
                            <div class="detail-row">
                                <span class="detail-lbl">Supplier / Vendor:</span>
                                <span class="detail-val text-dark" id="modal-vendor"></span>
                            </div>
                            <div class="detail-row">
                                <span class="detail-lbl">Procured Qty:</span>
                                <span class="detail-val font-mono" id="modal-qty"></span>
                            </div>
                            <div class="detail-row">
                                <span class="detail-lbl">Unit Price:</span>
                                <span class="detail-val font-mono">৳ <span id="modal-unitprice"></span></span>
                            </div>
                            <div class="detail-row">
                                <span class="detail-lbl">Total Cost:</span>
                                <span class="detail-val font-mono text-primary fs-6">৳ <span id="modal-totalcost"></span></span>
                            </div>
                        </div>
                    </div>

                    <!-- Warranty & Allocation Box -->
                    <div class="col-md-12">
                        <div class="info-card-box">
                            <div class="info-card-heading">
                                <i class="fas fa-shield-halved text-amber" style="color: var(--amber);"></i> Allocation & Warranty
                            </div>
                            <div class="row g-2" style="font-size: 0.78rem;">
                                <div class="col-md-4">
                                    <span class="detail-lbl d-block">Branch:</span>
                                    <span class="badge-branch-box font-mono mt-1" id="modal-company"></span>
                                </div>
                                <div class="col-md-4">
                                    <span class="detail-lbl d-block">Warranty:</span>
                                    <span class="fw-semibold text-dark" id="modal-warranty"></span>
                                </div>
                                <div class="col-md-4">
                                    <span class="detail-lbl d-block">Initial Assigned User:</span>
                                    <span class="fw-semibold text-dark" id="modal-user"></span>
                                </div>
                                <div class="col-md-12 mt-2">
                                    <span class="detail-lbl d-block">Comments / Remarks:</span>
                                    <span class="text-secondary" id="modal-comments"></span>
                                </div>
                            </div>
                        </div>
                    </div>

                    <!-- Documents Box -->
                    <div class="col-md-12">
                        <div class="info-card-box">
                            <div class="info-card-heading">
                                <i class="fas fa-paperclip text-primary"></i> Attached Procurement Documents
                            </div>
                            <div id="modal-docs-container" style="font-size: 0.78rem;">
                                <span class="text-muted">No documents attached to this record.</span>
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
        $('#modal-product').text(btn.data('product') || '—');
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

        var cmp = btn.data('company') || 'HO';
        $('#modal-company').text(cmp);
        $('#modal-warranty').text(btn.data('warranty') || 'None');
        $('#modal-user').text(btn.data('user') || 'Unassigned / In Stock');
        $('#modal-comments').text(btn.data('comments') || 'None');

        // Documents handling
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
