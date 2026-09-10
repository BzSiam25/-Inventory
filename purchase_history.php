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
    
    // Export full dataset for export action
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
    <title>Purchases — Purbani IT Inventory</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css" rel="stylesheet">
    <style>
        :root {
            --apple-bg: #f5f5f7;
            --apple-card: #ffffff;
            --apple-border: rgba(0, 0, 0, 0.08);
            --apple-border-subtle: rgba(0, 0, 0, 0.04);
            --apple-text-primary: #1d1d1f;
            --apple-text-secondary: #86868b;
            --apple-text-tertiary: #aeaeb2;
            --apple-blue: #0071e3;
            --apple-blue-hover: #0077ed;
            --apple-blue-soft: #e8f2fc;
            --apple-gray-subtle: #fbfbfd;
            --apple-gray-pill: #f2f2f7;
            --apple-gray-pill-hover: #e5e5ea;
            --apple-radius-card: 14px;
            --apple-radius-control: 8px;
            --apple-shadow: 0 2px 8px rgba(0, 0, 0, 0.04), 0 1px 2px rgba(0, 0, 0, 0.02);
            --apple-shadow-sheet: 0 20px 40px rgba(0, 0, 0, 0.12), 0 1px 3px rgba(0, 0, 0, 0.05);
        }

        * {
            box-sizing: border-box;
        }

        body {
            background-color: var(--apple-bg);
            font-family: -apple-system, BlinkMacSystemFont, "SF Pro Text", "SF Pro Display", "Helvetica Neue", Helvetica, Arial, sans-serif;
            color: var(--apple-text-primary);
            font-size: 13px;
            line-height: 1.47059;
            margin: 0;
            padding: 0;
            overflow-x: hidden;
            -webkit-font-smoothing: antialiased;
            -moz-osx-font-smoothing: grayscale;
            letter-spacing: -0.011em;
        }

        .font-numeric {
            font-variant-numeric: tabular-nums;
            letter-spacing: -0.015em;
        }

        /* ── Main Layout Viewport ── */
        .apple-main-viewport {
            height: 100vh;
            display: flex;
            flex-direction: column;
            overflow-y: auto;
            background-color: var(--apple-bg);
            padding: 32px 36px 48px 36px;
        }

        /* ── Apple Header Bar ── */
        .apple-header-bar {
            display: flex;
            justify-content: space-between;
            align-items: flex-end;
            margin-bottom: 28px;
            gap: 16px;
            flex-wrap: wrap;
        }

        .apple-title-group {
            display: flex;
            flex-direction: column;
            gap: 3px;
        }

        .apple-eyebrow {
            font-size: 11px;
            font-weight: 600;
            text-transform: uppercase;
            letter-spacing: 0.04em;
            color: var(--apple-text-secondary);
            display: flex;
            align-items: center;
            gap: 6px;
        }

        .apple-eyebrow a {
            color: var(--apple-text-secondary);
            text-decoration: none;
            transition: color 0.15s ease;
        }
        .apple-eyebrow a:hover {
            color: var(--apple-blue);
        }

        .apple-page-title {
            font-size: 26px;
            font-weight: 700;
            color: var(--apple-text-primary);
            letter-spacing: -0.025em;
            margin: 0;
            line-height: 1.2;
        }

        .apple-page-caption {
            font-size: 13px;
            color: var(--apple-text-secondary);
            margin: 2px 0 0 0;
            font-weight: 400;
        }

        /* ── Mac-Style Action Buttons ── */
        .apple-actions-group {
            display: flex;
            align-items: center;
            gap: 8px;
            flex-wrap: wrap;
        }

        .btn-apple-primary {
            background-color: var(--apple-blue);
            color: #ffffff;
            border: 1px solid var(--apple-blue);
            font-size: 12.5px;
            font-weight: 500;
            padding: 7px 15px;
            border-radius: var(--apple-radius-control);
            text-decoration: none;
            display: inline-flex;
            align-items: center;
            gap: 6px;
            cursor: pointer;
            transition: all 0.15s ease;
            box-shadow: 0 1px 2px rgba(0, 113, 227, 0.2);
        }
        .btn-apple-primary:hover {
            background-color: var(--apple-blue-hover);
            border-color: var(--apple-blue-hover);
            color: #ffffff;
        }

        .btn-apple-secondary {
            background-color: var(--apple-card);
            color: var(--apple-text-primary);
            border: 1px solid var(--apple-border);
            font-size: 12.5px;
            font-weight: 500;
            padding: 7px 13px;
            border-radius: var(--apple-radius-control);
            text-decoration: none;
            display: inline-flex;
            align-items: center;
            gap: 6px;
            cursor: pointer;
            transition: all 0.15s ease;
            box-shadow: 0 1px 2px rgba(0, 0, 0, 0.02);
        }
        .btn-apple-secondary:hover {
            background-color: #fbfbfd;
            border-color: rgba(0, 0, 0, 0.15);
            color: var(--apple-text-primary);
        }

        /* ── Minimalist KPI Cards ── */
        .apple-metrics-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(220px, 1fr));
            gap: 16px;
            margin-bottom: 24px;
        }

        .apple-metric-card {
            background: var(--apple-card);
            border: 1px solid var(--apple-border);
            border-radius: var(--apple-radius-card);
            padding: 20px 22px;
            box-shadow: var(--apple-shadow);
            display: flex;
            flex-direction: column;
            justify-content: space-between;
            transition: transform 0.15s ease, box-shadow 0.15s ease;
        }
        .apple-metric-card:hover {
            box-shadow: 0 4px 14px rgba(0, 0, 0, 0.06);
            transform: translateY(-1px);
        }

        .apple-metric-label {
            font-size: 12px;
            font-weight: 500;
            color: var(--apple-text-secondary);
            display: flex;
            justify-content: space-between;
            align-items: center;
            margin-bottom: 8px;
        }

        .apple-metric-icon {
            color: var(--apple-text-secondary);
            font-size: 13px;
            opacity: 0.7;
        }

        .apple-metric-value {
            font-size: 24px;
            font-weight: 700;
            letter-spacing: -0.03em;
            color: var(--apple-text-primary);
            line-height: 1.15;
        }

        .apple-metric-footnote {
            font-size: 11.5px;
            color: var(--apple-text-secondary);
            margin-top: 6px;
            font-weight: 400;
        }

        /* ── Mac-Style Filters & Controls Card ── */
        .apple-filter-card {
            background: var(--apple-card);
            border: 1px solid var(--apple-border);
            border-radius: var(--apple-radius-card);
            padding: 16px 20px;
            margin-bottom: 24px;
            box-shadow: var(--apple-shadow);
        }

        .mac-control-label {
            font-size: 11px;
            font-weight: 500;
            color: var(--apple-text-secondary);
            margin-bottom: 5px;
            display: block;
        }

        .mac-select, .mac-input {
            width: 100%;
            height: 34px;
            background-color: #fbfbfd;
            border: 1px solid var(--apple-border);
            border-radius: var(--apple-radius-control);
            padding: 0 11px;
            font-size: 12.5px;
            color: var(--apple-text-primary);
            font-family: inherit;
            transition: all 0.15s ease;
            box-shadow: inset 0 1px 2px rgba(0, 0, 0, 0.02);
            -webkit-appearance: none;
            appearance: none;
            outline: none;
        }

        .mac-select {
            background-image: url("data:image/svg+xml;charset=UTF-8,%3csvg xmlns='http://www.w3.org/2000/svg' viewBox='0 0 24 24' fill='none' stroke='%2386868b' stroke-width='2' stroke-linecap='round' stroke-linejoin='round'%3e%3cpolyline points='6 9 12 15 18 9'%3e%3c/polyline%3e%3c/svg%3e");
            background-repeat: no-repeat;
            background-position: right 10px center;
            background-size: 12px;
            padding-right: 28px;
            cursor: pointer;
        }

        .mac-select:focus, .mac-input:focus {
            background-color: #ffffff;
            border-color: var(--apple-blue);
            box-shadow: 0 0 0 3px rgba(0, 113, 227, 0.15);
        }

        .mac-search-wrapper {
            position: relative;
        }
        .mac-search-icon {
            position: absolute;
            left: 11px;
            top: 50%;
            transform: translateY(-50%);
            color: var(--apple-text-secondary);
            font-size: 12px;
            pointer-events: none;
        }
        .mac-input.search-input {
            padding-left: 30px;
        }

        /* Active Filter Chips */
        .mac-pills-bar {
            display: flex;
            flex-wrap: wrap;
            gap: 6px;
            align-items: center;
            margin-top: 14px;
            padding-top: 12px;
            border-top: 1px solid var(--apple-border-subtle);
        }

        .mac-filter-pill {
            display: inline-flex;
            align-items: center;
            gap: 6px;
            background: var(--apple-gray-pill);
            color: var(--apple-text-primary);
            padding: 4px 10px;
            border-radius: 20px;
            font-size: 11.5px;
            font-weight: 500;
            border: 1px solid transparent;
            transition: background-color 0.15s;
        }
        .mac-filter-pill:hover {
            background: var(--apple-gray-pill-hover);
        }
        .mac-pill-close {
            color: var(--apple-text-secondary);
            text-decoration: none;
            font-size: 13px;
            line-height: 1;
            margin-left: 2px;
        }
        .mac-pill-close:hover {
            color: var(--apple-text-primary);
        }

        .mac-clear-all {
            font-size: 11.5px;
            color: var(--apple-blue);
            text-decoration: none;
            font-weight: 500;
            margin-left: 6px;
        }
        .mac-clear-all:hover {
            text-decoration: underline;
        }

        /* ── Apple-Grade Table Card ── */
        .apple-table-card {
            background: var(--apple-card);
            border: 1px solid var(--apple-border);
            border-radius: var(--apple-radius-card);
            box-shadow: var(--apple-shadow);
            overflow: hidden;
            margin-bottom: 24px;
        }

        .apple-table-header {
            padding: 16px 22px;
            border-bottom: 1px solid var(--apple-border);
            display: flex;
            justify-content: space-between;
            align-items: center;
            flex-wrap: wrap;
            gap: 12px;
            background: #ffffff;
        }

        .apple-table-title {
            font-size: 13.5px;
            font-weight: 600;
            color: var(--apple-text-primary);
            display: flex;
            align-items: center;
            gap: 8px;
        }

        .apple-count-badge {
            background: var(--apple-gray-pill);
            color: var(--apple-text-secondary);
            font-size: 11px;
            font-weight: 600;
            padding: 2px 8px;
            border-radius: 12px;
        }

        .apple-table {
            width: 100%;
            margin-bottom: 0;
            border-collapse: collapse;
            font-size: 12.5px;
        }

        .apple-table thead th {
            background: var(--apple-gray-subtle);
            color: var(--apple-text-secondary);
            font-weight: 600;
            font-size: 11px;
            text-transform: uppercase;
            letter-spacing: 0.04em;
            padding: 12px 18px;
            border-bottom: 1px solid var(--apple-border);
            white-space: nowrap;
            vertical-align: middle;
        }

        .apple-table tbody td {
            padding: 13px 18px;
            border-bottom: 1px solid var(--apple-border-subtle);
            color: var(--apple-text-primary);
            vertical-align: middle;
            transition: background-color 0.15s ease;
        }

        .apple-table tbody tr {
            transition: background-color 0.15s ease;
        }
        .apple-table tbody tr:hover td {
            background-color: #f9f9fb;
        }

        .apple-table tfoot td {
            padding: 14px 18px;
            background: var(--apple-gray-subtle);
            border-top: 1px solid var(--apple-border);
            font-weight: 600;
        }

        /* Apple UI Badges */
        .apple-badge-category {
            background: var(--apple-gray-pill);
            color: var(--apple-text-primary);
            font-weight: 500;
            font-size: 11.5px;
            padding: 3px 8px;
            border-radius: 6px;
            display: inline-flex;
            align-items: center;
            gap: 5px;
            white-space: nowrap;
        }

        .apple-badge-branch {
            background: #ffffff;
            color: var(--apple-text-secondary);
            font-weight: 600;
            font-size: 11px;
            padding: 2px 6px;
            border-radius: 5px;
            border: 1px solid var(--apple-border);
            white-space: nowrap;
        }

        .apple-badge-qty {
            background: var(--apple-gray-pill);
            color: var(--apple-text-primary);
            font-weight: 600;
            font-size: 12px;
            padding: 3px 8px;
            border-radius: 6px;
        }

        .apple-badge-challan {
            color: var(--apple-text-secondary);
            font-size: 12px;
            font-weight: 500;
            display: inline-flex;
            align-items: center;
            gap: 4px;
        }

        .apple-action-circle {
            width: 28px;
            height: 28px;
            border-radius: 50%;
            border: 1px solid var(--apple-border);
            background: #ffffff;
            color: var(--apple-text-secondary);
            display: inline-flex;
            align-items: center;
            justify-content: center;
            font-size: 11px;
            cursor: pointer;
            transition: all 0.15s ease;
            text-decoration: none;
        }
        .apple-action-circle:hover {
            background: var(--apple-gray-pill);
            color: var(--apple-text-primary);
            border-color: rgba(0, 0, 0, 0.15);
        }

        /* ── Minimalist Pagination Bar ── */
        .apple-pagination-wrapper {
            display: flex;
            justify-content: space-between;
            align-items: center;
            padding: 14px 22px;
            background: #ffffff;
            border-top: 1px solid var(--apple-border-subtle);
            flex-wrap: wrap;
            gap: 12px;
            font-size: 12px;
            color: var(--apple-text-secondary);
        }

        .apple-pagination-nav {
            display: flex;
            align-items: center;
            gap: 4px;
        }

        .apple-page-link {
            padding: 5px 10px;
            border-radius: 6px;
            border: 1px solid transparent;
            color: var(--apple-text-primary);
            text-decoration: none;
            font-weight: 500;
            font-size: 12px;
            transition: all 0.15s;
        }
        .apple-page-link:hover {
            background-color: var(--apple-gray-pill);
        }
        .apple-page-link.active {
            background-color: var(--apple-blue);
            color: #ffffff;
            font-weight: 600;
        }
        .apple-page-link.disabled {
            color: var(--apple-text-tertiary);
            pointer-events: none;
        }

        /* ── Apple-Style Modal Sheet ── */
        .modal-sheet .modal-content {
            border-radius: 16px;
            border: 1px solid var(--apple-border);
            box-shadow: var(--apple-shadow-sheet);
            background: #ffffff;
            overflow: hidden;
        }

        .modal-sheet .modal-header {
            padding: 18px 24px;
            border-bottom: 1px solid var(--apple-border);
            background: #ffffff;
            align-items: center;
        }

        .modal-sheet .modal-title {
            font-size: 16px;
            font-weight: 600;
            letter-spacing: -0.015em;
            color: var(--apple-text-primary);
        }

        .modal-sheet .btn-close-apple {
            width: 28px;
            height: 28px;
            border-radius: 50%;
            background: var(--apple-gray-pill);
            border: none;
            display: flex;
            align-items: center;
            justify-content: center;
            color: var(--apple-text-secondary);
            font-size: 12px;
            cursor: pointer;
            transition: background-color 0.15s;
        }
        .modal-sheet .btn-close-apple:hover {
            background: var(--apple-gray-pill-hover);
            color: var(--apple-text-primary);
        }

        .modal-sheet .modal-body {
            padding: 24px;
            background: var(--apple-bg);
        }

        .apple-spec-box {
            background: #ffffff;
            border: 1px solid var(--apple-border);
            border-radius: 12px;
            padding: 16px 18px;
            height: 100%;
        }

        .apple-spec-title {
            font-size: 11px;
            font-weight: 600;
            text-transform: uppercase;
            letter-spacing: 0.04em;
            color: var(--apple-text-secondary);
            margin-bottom: 12px;
            display: flex;
            align-items: center;
            gap: 6px;
        }

        .apple-spec-row {
            display: flex;
            justify-content: space-between;
            padding: 6px 0;
            font-size: 12.5px;
            border-bottom: 1px solid var(--apple-border-subtle);
        }
        .apple-spec-row:last-child {
            border-bottom: none;
        }
        .apple-spec-label {
            color: var(--apple-text-secondary);
            font-weight: 400;
        }
        .apple-spec-val {
            color: var(--apple-text-primary);
            font-weight: 500;
            text-align: right;
        }

        /* Print Media Styles */
        @media print {
            .sidebar-column, #mainSidebar, .no-print, .apple-actions-group, .apple-filter-card, .apple-pagination-wrapper {
                display: none !important;
            }
            .apple-main-viewport {
                padding: 0 !important;
                height: auto !important;
                overflow: visible !important;
            }
            body {
                background: #ffffff !important;
                color: #000000 !important;
                font-size: 9pt;
            }
            .apple-table-card {
                border: 1px solid #ddd !important;
                box-shadow: none !important;
            }
            .apple-table thead th {
                background: #f5f5f7 !important;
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

    <!-- Apple Main Workspace -->
    <div class="col-md-9 col-lg-10 p-0 apple-main-viewport">
        
        <!-- 1. Apple-Inspired Header -->
        <div class="apple-header-bar">
            <div class="apple-title-group">
                <div class="apple-eyebrow">
                    <a href="dashboard.php">Dashboard</a>
                    <span>/</span>
                    <a href="product_list.php">Inventory</a>
                    <span>/</span>
                    <span>Procurement</span>
                </div>
                <h1 class="apple-page-title">Purchase History</h1>
                <p class="apple-page-caption">Complete dynamic audit trail of all asset procurements, equipment purchases, and supplier spending.</p>
            </div>
            
            <div class="apple-actions-group no-print">
                <a href="stock_in.php" class="btn-apple-primary">
                    <i class="fas fa-plus"></i> New Stock In
                </a>
                <a href="view_stock_in.php" class="btn-apple-secondary">
                    <i class="fas fa-boxes-stacked"></i> Stock In Records
                </a>
                <a href="purchase_history.php?export=csv<?= !empty($_SERVER['QUERY_STRING']) ? '&' . htmlspecialchars($_SERVER['QUERY_STRING']) : '' ?>" class="btn-apple-secondary" title="Download CSV">
                    <i class="fas fa-arrow-down-to-bracket"></i> Export
                </a>
                <button type="button" onclick="window.print()" class="btn-apple-secondary" title="Print Sheet">
                    <i class="fas fa-print"></i> Print
                </button>
            </div>
        </div>

        <!-- 2. Clean KPI Stat Cards -->
        <div class="apple-metrics-grid">
            <!-- Metric 1: Total Spend -->
            <div class="apple-metric-card">
                <div class="apple-metric-label">
                    <span>Total Procurement Spend</span>
                    <i class="fas fa-wallet apple-metric-icon"></i>
                </div>
                <div class="apple-metric-value font-numeric" style="color: var(--apple-blue);">
                    ৳ <?= number_format($total_spend, 2) ?>
                </div>
                <div class="apple-metric-footnote">
                    <?= $priced_records_count > 0 ? "Priced purchases: $priced_records_count" : "Dynamic procurement log" ?>
                </div>
            </div>

            <!-- Metric 2: Procured Units -->
            <div class="apple-metric-card">
                <div class="apple-metric-label">
                    <span>Items Procured</span>
                    <i class="fas fa-boxes-stacked apple-metric-icon"></i>
                </div>
                <div class="apple-metric-value font-numeric">
                    <?= number_format($total_quantity) ?> <span style="font-size: 15px; font-weight: 500; color: var(--apple-text-secondary);">Units</span>
                </div>
                <div class="apple-metric-footnote">
                    Total physical assets acquired
                </div>
            </div>

            <!-- Metric 3: Purchase Batches / Assets -->
            <div class="apple-metric-card">
                <div class="apple-metric-label">
                    <span>Purchase Entries</span>
                    <i class="fas fa-receipt apple-metric-icon"></i>
                </div>
                <div class="apple-metric-value font-numeric">
                    <?= number_format($total_records) ?> <span style="font-size: 15px; font-weight: 500; color: var(--apple-text-secondary);">Records</span>
                </div>
                <div class="apple-metric-footnote">
                    Historical equipment logs
                </div>
            </div>

            <!-- Metric 4: Active Suppliers -->
            <div class="apple-metric-card">
                <div class="apple-metric-label">
                    <span>Active Suppliers</span>
                    <i class="fas fa-handshake apple-metric-icon"></i>
                </div>
                <div class="apple-metric-value font-numeric">
                    <?= number_format($total_vendors) ?> <span style="font-size: 15px; font-weight: 500; color: var(--apple-text-secondary);">Vendors</span>
                </div>
                <div class="apple-metric-footnote">
                    <?= $avg_unit_price > 0 ? "Avg: ৳ " . number_format($avg_unit_price, 2) : "Verified suppliers & dealers" ?>
                </div>
            </div>
        </div>

        <!-- 3. Mac-Style Minimalist Filters & Controls Card -->
        <div class="apple-filter-card no-print">
            <form method="GET" action="purchase_history.php">
                <div class="row g-2 align-items-end">
                    <!-- Year Filter -->
                    <div class="col-6 col-md-2">
                        <label class="mac-control-label">Year</label>
                        <select name="filter_year" class="mac-select">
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
                        <label class="mac-control-label">Month</label>
                        <select name="filter_month" class="mac-select">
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
                        <label class="mac-control-label">Category</label>
                        <select name="filter_category" class="mac-select">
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
                        <label class="mac-control-label">Supplier / Vendor</label>
                        <select name="filter_vendor" class="mac-select">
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
                        <label class="mac-control-label">Branch</label>
                        <select name="filter_company" class="mac-select">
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
                        <label class="mac-control-label">Branch</label>
                        <input type="text" class="mac-input" value="<?= htmlspecialchars($user_branch) ?>" readonly style="background:#f2f2f7; color:#86868b;">
                    </div>
                    <?php endif; ?>

                    <!-- Keyword Search -->
                    <div class="col-12 col-md-2 d-flex gap-2">
                        <div class="flex-grow-1">
                            <label class="mac-control-label">Search</label>
                            <div class="mac-search-wrapper">
                                <i class="fas fa-search mac-search-icon"></i>
                                <input type="text" name="search" class="mac-input search-input" placeholder="Search tag, serial, vendor..." value="<?= htmlspecialchars($search_query) ?>">
                            </div>
                        </div>
                        <button type="submit" class="btn-apple-primary px-3 align-self-end" style="height: 34px;" title="Filter">
                            <i class="fas fa-sliders"></i>
                        </button>
                    </div>
                </div>
            </form>

            <!-- Active Filters Chip Tray -->
            <?php if ($active_filters_count > 0): ?>
                <div class="mac-pills-bar">
                    <span style="font-size: 11.5px; color: var(--apple-text-secondary);">Filtered by:</span>
                    <?php if (!empty($filter_year)): ?>
                        <span class="mac-filter-pill">
                            Year: <?= htmlspecialchars($filter_year) ?>
                            <a href="<?= 'purchase_history.php?' . http_build_query(array_merge($_GET, ['filter_year' => '', 'page' => 1])) ?>" class="mac-pill-close">×</a>
                        </span>
                    <?php endif; ?>
                    <?php if (!empty($filter_month)): ?>
                        <span class="mac-filter-pill">
                            Month: <?= $month_names[(int)$filter_month] ?? $filter_month ?>
                            <a href="<?= 'purchase_history.php?' . http_build_query(array_merge($_GET, ['filter_month' => '', 'page' => 1])) ?>" class="mac-pill-close">×</a>
                        </span>
                    <?php endif; ?>
                    <?php if (!empty($filter_category)): ?>
                        <span class="mac-filter-pill">
                            Category: <?= htmlspecialchars($filter_category) ?>
                            <a href="<?= 'purchase_history.php?' . http_build_query(array_merge($_GET, ['filter_category' => '', 'page' => 1])) ?>" class="mac-pill-close">×</a>
                        </span>
                    <?php endif; ?>
                    <?php if (!empty($filter_vendor)): ?>
                        <span class="mac-filter-pill">
                            Supplier: <?= htmlspecialchars($filter_vendor) ?>
                            <a href="<?= 'purchase_history.php?' . http_build_query(array_merge($_GET, ['filter_vendor' => '', 'page' => 1])) ?>" class="mac-pill-close">×</a>
                        </span>
                    <?php endif; ?>
                    <?php if (!empty($filter_company) && $is_admin): ?>
                        <span class="mac-filter-pill">
                            Branch: <?= htmlspecialchars($filter_company) ?>
                            <a href="<?= 'purchase_history.php?' . http_build_query(array_merge($_GET, ['filter_company' => '', 'page' => 1])) ?>" class="mac-pill-close">×</a>
                        </span>
                    <?php endif; ?>
                    <?php if (!empty($search_query)): ?>
                        <span class="mac-filter-pill">
                            "<?= htmlspecialchars($search_query) ?>"
                            <a href="<?= 'purchase_history.php?' . http_build_query(array_merge($_GET, ['search' => '', 'page' => 1])) ?>" class="mac-pill-close">×</a>
                        </span>
                    <?php endif; ?>
                    <a href="purchase_history.php" class="mac-clear-all">Reset All</a>
                </div>
            <?php endif; ?>
        </div>

        <!-- 4. High-End Clean Table Card -->
        <div class="apple-table-card">
            <div class="apple-table-header">
                <div class="apple-table-title">
                    <span>Procurement Audit Ledger</span>
                    <span class="apple-count-badge font-numeric"><?= number_format($total_records) ?> dynamic entries</span>
                </div>
                <div class="d-flex align-items-center gap-3" style="font-size: 12px; color: var(--apple-text-secondary);">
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
                <table class="apple-table">
                    <thead>
                        <tr>
                            <th width="3%">#</th>
                            <th width="10%">Date</th>
                            <th width="20%">Product & Model</th>
                            <th width="12%">Category</th>
                            <th width="7%">Branch</th>
                            <th width="12%">Asset Tag</th>
                            <th width="13%">Supplier / Vendor</th>
                            <th width="5%" class="text-center">Qty</th>
                            <th width="8%" class="text-end">Unit Price</th>
                            <th width="10%" class="text-end">Total Cost</th>
                            <th width="4%" class="text-center no-print"></th>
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
                                <td class="font-numeric" style="color: var(--apple-text-tertiary);"><?= $sl++ ?></td>
                                <td class="font-numeric whitespace-nowrap" style="color: var(--apple-text-primary); font-weight: 500;">
                                    <?= !empty($p['purchase_date']) && $p['purchase_date'] !== '0000-00-00' ? date('M d, Y', strtotime($p['purchase_date'])) : '<span style="color: var(--apple-text-tertiary);">—</span>' ?>
                                </td>
                                <td>
                                    <div style="font-weight: 600; color: var(--apple-text-primary);"><?= htmlspecialchars($p['product_name'] ?? 'Asset #' . $p['raw_id']) ?></div>
                                    <?php if (!empty($p['brand_model'])): ?>
                                        <div style="font-size: 11.5px; color: var(--apple-text-secondary); margin-top: 1px;">
                                            <?= htmlspecialchars($p['brand_model']) ?>
                                        </div>
                                    <?php endif; ?>
                                </td>
                                <td>
                                    <span class="apple-badge-category">
                                        <?= htmlspecialchars($cat_label) ?>
                                    </span>
                                </td>
                                <td>
                                    <span class="apple-badge-branch font-numeric">
                                        <?= htmlspecialchars($p['company_code'] ?: 'HO') ?>
                                    </span>
                                </td>
                                <td>
                                    <?php if (!empty($p['asset_tag'])): ?>
                                        <span class="apple-badge-challan font-numeric" style="color: var(--apple-text-primary); font-weight: 600;">
                                            <?= htmlspecialchars($p['asset_tag']) ?>
                                        </span>
                                    <?php elseif (!empty($p['serial_no'])): ?>
                                        <span class="apple-badge-challan font-numeric">
                                            S/N: <?= htmlspecialchars($p['serial_no']) ?>
                                        </span>
                                    <?php else: ?>
                                        <span style="color: var(--apple-text-tertiary);">—</span>
                                    <?php endif; ?>
                                </td>
                                <td>
                                    <?php if (!empty($p['purchase_from'])): ?>
                                        <span style="color: var(--apple-text-primary); font-weight: 500;">
                                            <?= htmlspecialchars($p['purchase_from']) ?>
                                        </span>
                                    <?php else: ?>
                                        <span style="color: var(--apple-text-tertiary); font-style: italic;">Unspecified</span>
                                    <?php endif; ?>
                                </td>
                                <td class="text-center font-numeric">
                                    <span class="apple-badge-qty"><?= (int)($p['quantity'] ?? 1) ?></span>
                                </td>
                                <td class="text-end font-numeric" style="color: var(--apple-text-secondary);">
                                    <?php if ($unit_pr > 0): ?>
                                        ৳ <?= number_format($unit_pr, 2) ?>
                                    <?php else: ?>
                                        <span style="color: var(--apple-text-tertiary);">—</span>
                                    <?php endif; ?>
                                </td>
                                <td class="text-end font-numeric" style="font-weight: 600; color: var(--apple-text-primary);">
                                    <?php if ($tot_co > 0): ?>
                                        ৳ <?= number_format($tot_co, 2) ?>
                                    <?php else: ?>
                                        <span style="color: var(--apple-text-tertiary); font-weight: normal;">—</span>
                                    <?php endif; ?>
                                </td>
                                <td class="text-center no-print">
                                    <button type="button" class="apple-action-circle btn-view-purchase-details" 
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
                                            title="View Details">
                                        <i class="fas fa-chevron-right"></i>
                                    </button>
                                </td>
                            </tr>
                            <?php endforeach; ?>
                        <?php else: ?>
                            <tr>
                                <td colspan="11" class="text-center py-5">
                                    <div style="color: var(--apple-text-tertiary); font-size: 2rem; margin-bottom: 8px;">
                                        <i class="fas fa-inbox"></i>
                                    </div>
                                    <div style="font-weight: 600; color: var(--apple-text-primary); font-size: 14px;">No Dynamic Records Found</div>
                                    <div style="color: var(--apple-text-secondary); font-size: 12px; margin-top: 2px;">Try adjusting your year, month, or search filters.</div>
                                </td>
                            </tr>
                        <?php endif; ?>
                    </tbody>
                    <?php if (!empty($purchases)): ?>
                    <tfoot>
                        <tr>
                            <td colspan="7" class="text-end" style="color: var(--apple-text-secondary); font-size: 11.5px; text-transform: uppercase; letter-spacing: 0.04em;">Total Dynamic Procurement</td>
                            <td class="text-center font-numeric"><span class="apple-badge-qty"><?= number_format($total_quantity) ?></span></td>
                            <td class="text-end font-numeric" style="color: var(--apple-text-secondary); font-size: 11.5px;">
                                <?= $avg_unit_price > 0 ? 'Avg: ৳' . number_format($avg_unit_price, 2) : '—' ?>
                            </td>
                            <td class="text-end font-numeric" style="font-weight: 700; color: var(--apple-blue); font-size: 13.5px;">
                                ৳ <?= number_format($total_spend, 2) ?>
                            </td>
                            <td class="no-print"></td>
                        </tr>
                    </tfoot>
                    <?php endif; ?>
                </table>
            </div>

            <!-- Apple-Style Pagination Controls -->
            <?php if ($total_pages > 1 && $per_page_param !== 'all'): ?>
                <div class="apple-pagination-wrapper no-print">
                    <div>
                        Showing <span class="fw-semibold text-dark"><?= $offset + 1 ?></span> to <span class="fw-semibold text-dark"><?= min($total_records, $offset + count($purchases)) ?></span> of <span class="fw-semibold text-dark"><?= number_format($total_records) ?></span> entries
                    </div>
                    <div class="apple-pagination-nav">
                        <?php if ($page > 1): ?>
                            <a href="<?= 'purchase_history.php?' . http_build_query(array_merge($_GET, ['page' => $page - 1])) ?>" class="apple-page-link">
                                <i class="fas fa-chevron-left me-1"></i> Previous
                            </a>
                        <?php else: ?>
                            <span class="apple-page-link disabled"><i class="fas fa-chevron-left me-1"></i> Previous</span>
                        <?php endif; ?>

                        <?php 
                        $start_p = max(1, $page - 2);
                        $end_p = min($total_pages, $page + 2);
                        if ($start_p > 1) {
                            echo '<a href="purchase_history.php?' . http_build_query(array_merge($_GET, ['page' => 1])) . '" class="apple-page-link">1</a>';
                            if ($start_p > 2) echo '<span class="px-1 text-muted">…</span>';
                        }
                        for ($i = $start_p; $i <= $end_p; $i++) {
                            $active = ($i === $page) ? 'active' : '';
                            echo '<a href="purchase_history.php?' . http_build_query(array_merge($_GET, ['page' => $i])) . '" class="apple-page-link ' . $active . '">' . $i . '</a>';
                        }
                        if ($end_p < $total_pages) {
                            if ($end_p < $total_pages - 1) echo '<span class="px-1 text-muted">…</span>';
                            echo '<a href="purchase_history.php?' . http_build_query(array_merge($_GET, ['page' => $total_pages])) . '" class="apple-page-link">' . $total_pages . '</a>';
                        }
                        ?>

                        <?php if ($page < $total_pages): ?>
                            <a href="<?= 'purchase_history.php?' . http_build_query(array_merge($_GET, ['page' => $page + 1])) ?>" class="apple-page-link">
                                Next <i class="fas fa-chevron-right ms-1"></i>
                            </a>
                        <?php else: ?>
                            <span class="apple-page-link disabled">Next <i class="fas fa-chevron-right ms-1"></i></span>
                        <?php endif; ?>
                    </div>
                </div>
            <?php endif; ?>
        </div>

    </div>
</div>
</div>

<!-- Apple-Style Inspection Sheet Modal -->
<div class="modal fade modal-sheet" id="purchaseDetailsModal" tabindex="-1" aria-labelledby="purchaseDetailsModalLabel" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered modal-lg">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title" id="purchaseDetailsModalLabel">Line-Item Inspection</h5>
                <button type="button" class="btn-close-apple" data-bs-dismiss="modal" aria-label="Close">
                    <i class="fas fa-times"></i>
                </button>
            </div>
            <div class="modal-body">
                <div class="row g-3">
                    <!-- Product Details Box -->
                    <div class="col-md-6">
                        <div class="apple-spec-box">
                            <div class="apple-spec-title">
                                <i class="fas fa-cube"></i> Product Information
                            </div>
                            <div class="apple-spec-row">
                                <span class="apple-spec-label">Product Name</span>
                                <span class="apple-spec-val" id="modal-product"></span>
                            </div>
                            <div class="apple-spec-row">
                                <span class="apple-spec-label">Category</span>
                                <span class="apple-spec-val" id="modal-category"></span>
                            </div>
                            <div class="apple-spec-row">
                                <span class="apple-spec-label">Brand / Model</span>
                                <span class="apple-spec-val" id="modal-brand"></span>
                            </div>
                            <div class="apple-spec-row">
                                <span class="apple-spec-label">Asset Tag</span>
                                <span class="apple-spec-val font-numeric" id="modal-psn"></span>
                            </div>
                            <div class="apple-spec-row">
                                <span class="apple-spec-label">Serial Number</span>
                                <span class="apple-spec-val font-numeric" id="modal-mfg"></span>
                            </div>
                            <div class="apple-spec-row">
                                <span class="apple-spec-label">Specs</span>
                                <span class="apple-spec-val" id="modal-spec" style="max-width: 60%; font-size: 11.5px;"></span>
                            </div>
                        </div>
                    </div>

                    <!-- Financial & Supplier Box -->
                    <div class="col-md-6">
                        <div class="apple-spec-box">
                            <div class="apple-spec-title">
                                <i class="fas fa-receipt"></i> Financial & Supplier
                            </div>
                            <div class="apple-spec-row">
                                <span class="apple-spec-label">Purchase Date</span>
                                <span class="apple-spec-val font-numeric" id="modal-date"></span>
                            </div>
                            <div class="apple-spec-row">
                                <span class="apple-spec-label">Challan / Invoice</span>
                                <span class="apple-spec-val font-numeric" id="modal-challan"></span>
                            </div>
                            <div class="apple-spec-row">
                                <span class="apple-spec-label">Supplier / Vendor</span>
                                <span class="apple-spec-val" id="modal-vendor"></span>
                            </div>
                            <div class="apple-spec-row">
                                <span class="apple-spec-label">Quantity</span>
                                <span class="apple-spec-val font-numeric" id="modal-qty"></span>
                            </div>
                            <div class="apple-spec-row">
                                <span class="apple-spec-label">Unit Price</span>
                                <span class="apple-spec-val font-numeric">৳ <span id="modal-unitprice"></span></span>
                            </div>
                            <div class="apple-spec-row">
                                <span class="apple-spec-label">Total Cost</span>
                                <span class="apple-spec-val font-numeric" style="color: var(--apple-blue); font-weight: 700;">৳ <span id="modal-totalcost"></span></span>
                            </div>
                        </div>
                    </div>

                    <!-- Warranty & Assignment Box -->
                    <div class="col-md-12">
                        <div class="apple-spec-box">
                            <div class="apple-spec-title">
                                <i class="fas fa-shield-halved"></i> Warranty & Allocation
                            </div>
                            <div class="row g-2" style="font-size: 12px;">
                                <div class="col-md-4">
                                    <span class="apple-spec-label d-block">Branch:</span>
                                    <span class="apple-badge-branch font-numeric mt-1" id="modal-company"></span>
                                </div>
                                <div class="col-md-4">
                                    <span class="apple-spec-label d-block">Warranty:</span>
                                    <span class="fw-medium text-dark" id="modal-warranty"></span>
                                </div>
                                <div class="col-md-4">
                                    <span class="apple-spec-label d-block">Assigned User:</span>
                                    <span class="fw-medium text-dark" id="modal-user"></span>
                                </div>
                                <div class="col-md-12 mt-2">
                                    <span class="apple-spec-label d-block">Remarks / Comments:</span>
                                    <span class="text-secondary" id="modal-comments"></span>
                                </div>
                            </div>
                        </div>
                    </div>

                    <!-- Documents Box -->
                    <div class="col-md-12">
                        <div class="apple-spec-box">
                            <div class="apple-spec-title">
                                <i class="fas fa-paperclip"></i> Attached Documents
                            </div>
                            <div id="modal-docs-container" style="font-size: 12px;">
                                <span style="color: var(--apple-text-secondary);">No documents attached.</span>
                            </div>
                        </div>
                    </div>
                </div>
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
                    html += '<a href="download_doc.php?id=' + docId + '" target="_blank" class="btn-apple-secondary" style="font-size: 11.5px; padding: 4px 10px;">' +
                            '<i class="fas fa-file-pdf" style="color: #ff3b30;"></i> ' +
                            '<span>' + docType + ': ' + docName + '</span>' +
                            '</a>';
                }
            });
            html += '</div>';
            docsContainer.html(html);
        } else {
            docsContainer.html('<span style="color: var(--apple-text-secondary);"><i class="fas fa-info-circle me-1"></i> No documents attached to this record.</span>');
        }
    });
});
</script>
</body>
</html>
