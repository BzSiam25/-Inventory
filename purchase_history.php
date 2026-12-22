<?php
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}
require_once 'config.php';

// Authentication Check
if (!isset($_SESSION['emp_id']) && (!isset($_SESSION['logged_in']) || !$_SESSION['logged_in'])) {
    require_once __DIR__ . '/login_required.php';
    inventory_login_required();
}

$is_super_admin = is_super_admin();
$is_admin = is_company_admin() || $is_super_admin;
$user_branch = get_user_company();
require_once __DIR__.'/purchase_history_visibility_helper.php';
ensure_purchase_history_visibility_schema($pdo);
if(empty($_SESSION['purchase_history_csrf']))$_SESSION['purchase_history_csrf']=bin2hex(random_bytes(32));
$show_deleted=$is_admin&&($_GET['history_view']??'')==='deleted';
if(($_SERVER['REQUEST_METHOD']??'GET')==='POST'&&isset($_POST['history_action'])){
    try{
        if(!hash_equals($_SESSION['purchase_history_csrf'],(string)($_POST['csrf']??'')))throw new RuntimeException('Session expired. Refresh the page and try again.');
        $action=$_POST['history_action'];if(!in_array($action,['delete','restore'],true))throw new InvalidArgumentException('Invalid history action.');
        change_purchase_history_visibility($pdo,(string)($_POST['source_type']??''),(int)($_POST['source_id']??0),$action==='restore');
        $_SESSION['purchase_history_message']=$action==='restore'?'Purchase history restored.':'Purchase history deleted. Stock and device records are unchanged.';
    }catch(Throwable $e){$_SESSION['purchase_history_error']=$e->getMessage();}
    $return_query=$_GET;unset($return_query['export']);header('Location: purchase_history.php'.($return_query?'?'.http_build_query($return_query):''));exit;
}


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
            SELECT DISTINCT category AS cat_name FROM stock_catalog WHERE category IS NOT NULL AND category != ''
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
$filter_start_date = isset($_GET['filter_start_date']) ? trim($_GET['filter_start_date']) : '';
$filter_end_date = isset($_GET['filter_end_date']) ? trim($_GET['filter_end_date']) : '';
$filter_year = isset($_GET['filter_year']) ? trim($_GET['filter_year']) : '';
$filter_month = isset($_GET['filter_month']) ? trim($_GET['filter_month']) : '';
$filter_category = isset($_GET['filter_category']) ? trim($_GET['filter_category']) : '';
$filter_vendor = isset($_GET['filter_vendor']) ? trim($_GET['filter_vendor']) : '';
$filter_company = $is_super_admin ? (isset($_GET['filter_company']) ? trim($_GET['filter_company']) : '') : $user_branch;
$search_query = isset($_GET['search']) ? trim($_GET['search']) : '';
$per_page_param = isset($_GET['per_page']) ? trim($_GET['per_page']) : '10';
$per_page = ($per_page_param === 'all') ? 999999 : max(5, min(500, (int)$per_page_param));
$page = max(1, (int)(isset($_GET['page']) ? $_GET['page'] : 1));

// Fallback for legacy year/month filter URL parameters
if (empty($filter_start_date) && empty($filter_end_date)) {
    if (!empty($filter_year) && is_numeric($filter_year)) {
        if (!empty($filter_month) && is_numeric($filter_month) && $filter_month >= 1 && $filter_month <= 12) {
            $filter_start_date = sprintf('%04d-%02d-01', (int)$filter_year, (int)$filter_month);
            $filter_end_date = date('Y-m-t', strtotime($filter_start_date));
        } else {
            $filter_start_date = sprintf('%04d-01-01', (int)$filter_year);
            $filter_end_date = sprintf('%04d-12-31', (int)$filter_year);
        }
    }
}

// 3. Build Unified Dynamic Subquery & Filter Conditions
$where_clauses = ["1=1"];
$params = [];

if (!$is_super_admin) {
    $where_clauses[] = "company_code = :user_branch";
    $params[':user_branch'] = $user_branch;
} elseif (!empty($filter_company)) {
    $where_clauses[] = "company_code = :filter_company";
    $params[':filter_company'] = $filter_company;
}

if (!empty($filter_start_date)) {
    $where_clauses[] = "DATE(purchase_date) >= :filter_start_date";
    $params[':filter_start_date'] = $filter_start_date;
}

if (!empty($filter_end_date)) {
    $where_clauses[] = "DATE(purchase_date) <= :filter_end_date";
    $params[':filter_end_date'] = $filter_end_date;
}

if (!empty($filter_category)) {
    $where_clauses[] = "LOWER(category_name) = LOWER(:filter_category)";
    $params[':filter_category'] = $filter_category;
}

if (!empty($filter_vendor)) {
    $where_clauses[] = "purchase_from = :filter_vendor";
    $params[':filter_vendor'] = $filter_vendor;
}

require_once __DIR__.'/purchase_history_search_helper.php';
$search_filter = purchase_history_search_filter($search_query);
if ($search_filter['sql'] !== '') {
    $where_clauses[] = '(' . $search_filter['sql'] . ')';
    $params = array_merge($params, $search_filter['params']);
}

$where_clauses[]=($show_deleted?'':'NOT ')."EXISTS (SELECT 1 FROM purchase_history_delete h WHERE h.source_type=u.src_type AND h.source_id=u.raw_id)";
$where_sql = implode(' AND ', $where_clauses);

require_once __DIR__ . '/purchase_history_ledger_helper.php';
ensure_requisition_number_schema($pdo);
$base_union_sql = purchase_history_ledger_sql($pdo);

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
foreach($purchases as &$purchase){
    $documents=json_decode($purchase['recovered_documents']??'[]',true)?:[];$extra=[];
    foreach($documents as $index=>$document){if(empty($document['payment_slip_path']))continue;$name=$document['payment_slip_original_name']??basename($document['payment_slip_path']);$extra[]='asset-'.$purchase['raw_id'].'-'.$index.':Invoice:'.str_replace('||',' ',$name);}
    if($extra){$purchase['doc_list']=implode('||',array_filter([$purchase['doc_list']??'',implode('||',$extra)]));$purchase['doc_count']=(int)$purchase['doc_count']+count($extra);}
}unset($purchase);


// 6. CSV Export Handler
if (isset($_GET['export']) && $_GET['export'] === 'csv') {
    $filename = "Stripe_Procurement_Report_" . date('Ymd_His') . ".csv";
    header('Content-Type: text/csv; charset=UTF-8');
    header('Content-Disposition: attachment; filename="' . $filename . '"');
    header('Pragma: no-cache');
    header('Expires: 0');
    
    $out = fopen('php://output', 'w');
    fprintf($out, chr(0xEF).chr(0xBB).chr(0xBF));
    
    fputcsv($out, [
        'ID', 'Source', 'Purchase Date', 'Product Name', 'Brand / Model', 'Category', 
        'Company / Branch', 'Asset Tag', 'Requisition No.', 'Serial (S/N)', 'Challan No.', 'Supplier / Vendor', 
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
            $row['requisition_id'] ?? '',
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
    1 => 'Jan', 2 => 'Feb', 3 => 'Mar', 4 => 'Apr',
    5 => 'May', 6 => 'Jun', 7 => 'Jul', 8 => 'Aug',
    9 => 'Sep', 10 => 'Oct', 11 => 'Nov', 12 => 'Dec'
];

$active_filters_count = 0;
if (!empty($filter_start_date)) $active_filters_count++;
if (!empty($filter_end_date)) $active_filters_count++;
if (!empty($filter_category)) $active_filters_count++;
if (!empty($filter_vendor)) $active_filters_count++;
if (!empty($filter_company) && $is_super_admin) $active_filters_count++;
if ($search_query !== '') $active_filters_count++;
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Procurement & Purchases — Financial Dashboard</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.7.2/css/all.min.css">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/flatpickr/dist/flatpickr.min.css">
    <link rel="stylesheet" href="css/universal_report.css?v=<?= filemtime(__DIR__ . '/css/universal_report.css') ?>">
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800&family=JetBrains+Mono:wght@400;500;600;700&display=swap" rel="stylesheet">
    <style>
        :root {
            --ph-bg: #f8f9fb;
            --ph-surface: #ffffff;
            --ph-subtle: #f4f6f9;
            --ph-border: #e6e9ef;
            --ph-border-strong: #cfd6e1;
            --ph-text: #193454;
            --ph-muted: #5e738e;
            --ph-navy: #193454;
            --ph-brand: #2459ba;
            --ph-brand-hover: #193454;
            --ph-brand-soft: #eef4ff;
            --ph-green: #059669;
            --ph-amber: #d97706;
        }

        html, body {
            margin: 0;
            padding: 0;
            background: var(--ph-bg);
            color: var(--ph-text);
            font-family: 'Inter', -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, sans-serif;
            font-size: 13px;
            line-height: 1.5;
            -webkit-font-smoothing: antialiased;
        }

        .font-mono {
            font-family: 'JetBrains Mono', ui-monospace, monospace !important;
            font-variant-numeric: tabular-nums;
        }

        .ph-page {
            min-height: 100vh;
            padding: clamp(16px, 2.2vw, 28px);
            background: var(--ph-bg);
        }

        .ph-shell {
            max-width: 1440px;
            margin: 0 auto;
            display: grid;
            gap: 16px;
        }

        /* Minimal Header */
        .ph-header {
            display: flex;
            flex-wrap: wrap;
            align-items: flex-end;
            justify-content: space-between;
            gap: 12px;
            padding-bottom: 14px;
            border-bottom: 1px solid var(--ph-border);
        }
        .ph-eyebrow {
            margin: 0 0 2px;
            font-size: 10.5px;
            font-weight: 600;
            letter-spacing: 0.08em;
            text-transform: uppercase;
            color: var(--ph-muted);
        }
        .ph-eyebrow span { color: var(--ph-brand); }
        .ph-title {
            margin: 0;
            font-size: 20px;
            font-weight: 650;
            letter-spacing: -0.02em;
            color: var(--ph-text);
            display: inline-flex;
            align-items: center;
            gap: 10px;
        }
        .ph-count-pill {
            font-size: 11px;
            font-weight: 600;
            color: var(--ph-navy);
            background: var(--ph-brand-soft);
            border: 1px solid #c7d9f7;
            border-radius: 999px;
            padding: 2px 9px;
        }
        .ph-actions {
            display: flex;
            flex-wrap: wrap;
            align-items: center;
            gap: 8px;
        }

        /* Minimal Buttons */
        .ph-btn {
            display: inline-flex;
            align-items: center;
            gap: 6px;
            height: 33px;
            padding: 0 12px;
            border-radius: 8px;
            font-size: 12px;
            font-weight: 500;
            text-decoration: none;
            cursor: pointer;
            transition: background-color 0.15s ease, border-color 0.15s ease, color 0.15s ease;
            white-space: nowrap;
        }
        .ph-btn-secondary {
            background: var(--ph-surface);
            color: var(--ph-navy);
            border: 1px solid #c5d4e8;
        }
        .ph-btn-secondary:hover {
            background: var(--ph-brand-soft);
            border-color: var(--ph-brand);
            color: var(--ph-brand);
        }
        .ph-btn-primary {
            background: var(--ph-navy);
            color: #ffffff;
            border: 1px solid var(--ph-navy);
            font-weight: 600;
        }
        .ph-btn-primary:hover {
            background: var(--ph-brand);
            border-color: var(--ph-brand);
            color: #ffffff;
        }

        /* Minimal KPI Strip */
        .ph-kpi-strip {
            display: grid;
            grid-template-columns: repeat(4, minmax(0, 1fr));
            background: var(--ph-surface);
            border: 1px solid var(--ph-border);
            border-top: 3px solid var(--ph-navy);
            border-radius: 10px;
            overflow: hidden;
        }
        .ph-kpi-cell {
            padding: 12px 16px;
            display: flex;
            flex-direction: column;
            gap: 2px;
        }
        .ph-kpi-cell + .ph-kpi-cell {
            border-left: 1px solid var(--ph-border);
        }
        .ph-kpi-label {
            font-size: 10.5px;
            font-weight: 600;
            text-transform: uppercase;
            letter-spacing: 0.05em;
            color: var(--ph-muted);
        }
        .ph-kpi-value {
            font-size: 18px;
            font-weight: 700;
            color: var(--ph-text);
            letter-spacing: -0.02em;
        }
        .ph-kpi-sub {
            font-size: 11px;
            color: var(--ph-muted);
        }
        @media (max-width: 767px) {
            .ph-kpi-strip { grid-template-columns: repeat(2, minmax(0, 1fr)); }
            .ph-kpi-cell:nth-child(3) { border-left: 0; border-top: 1px solid var(--ph-border); }
            .ph-kpi-cell:nth-child(4) { border-top: 1px solid var(--ph-border); }
        }

        /* Minimal Filter Card */
        .ph-filter-card {
            background: var(--ph-surface);
            border: 1px solid var(--ph-border);
            border-radius: 10px;
            padding: 14px 16px;
        }
        .ph-ctrl-label {
            display: block;
            font-size: 11px;
            font-weight: 600;
            color: var(--ph-muted);
            margin-bottom: 4px;
        }
        .ph-input, .ph-select {
            width: 100%;
            height: 33px;
            padding: 0 10px;
            font-size: 12px;
            color: var(--ph-text);
            background: var(--ph-surface);
            border: 1px solid var(--ph-border);
            border-radius: 8px;
            outline: none;
            transition: border-color 0.15s ease, box-shadow 0.15s ease;
        }
        .ph-input:focus, .ph-select:focus {
            border-color: var(--ph-brand);
            box-shadow: 0 0 0 3px rgba(36, 89, 186, 0.08);
        }
        .ph-search-wrap {
            position: relative;
        }
        .ph-search-wrap .ph-search-icon {
            position: absolute;
            left: 10px;
            top: 50%;
            transform: translateY(-50%);
            font-size: 11.5px;
            color: var(--ph-muted);
            pointer-events: none;
        }
        .ph-search-wrap .ph-input {
            padding-left: 30px;
            padding-right: 26px;
        }
        .ph-search-clear {
            position: absolute;
            right: 8px;
            top: 50%;
            transform: translateY(-50%);
            color: var(--ph-muted);
            font-size: 12px;
            text-decoration: none;
        }
        .ph-search-clear:hover { color: var(--ph-text); }

        .ph-chip-tray {
            display: flex;
            flex-wrap: wrap;
            align-items: center;
            gap: 6px;
            margin-top: 10px;
            padding-top: 10px;
            border-top: 1px solid var(--ph-border);
        }
        .ph-chip {
            display: inline-flex;
            align-items: center;
            gap: 6px;
            padding: 2px 9px;
            border-radius: 999px;
            background: var(--ph-subtle);
            border: 1px solid var(--ph-border);
            font-size: 11px;
            color: var(--ph-text);
        }
        .ph-chip a {
            color: var(--ph-muted);
            text-decoration: none;
            font-weight: 700;
            line-height: 1;
        }
        .ph-chip a:hover { color: #dc2626; }

        /* Minimal Table Card */
        .ph-table-card {
            background: var(--ph-surface);
            border: 1px solid var(--ph-border);
            border-radius: 10px;
            overflow: hidden;
        }
        .ph-table-toolbar {
            display: flex;
            flex-wrap: wrap;
            align-items: center;
            justify-content: space-between;
            gap: 10px;
            padding: 10px 16px;
            border-bottom: 1px solid var(--ph-border);
            background: var(--ph-surface);
        }
        .ph-perpage-group {
            display: inline-flex;
            align-items: center;
            gap: 4px;
            font-size: 11.5px;
            color: var(--ph-muted);
        }
        .ph-perpage-pill {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            min-width: 28px;
            height: 24px;
            padding: 0 7px;
            border-radius: 6px;
            font-size: 11px;
            font-weight: 500;
            color: var(--ph-muted);
            text-decoration: none;
            border: 1px solid transparent;
        }
        .ph-perpage-pill:hover {
            background: var(--ph-subtle);
            color: var(--ph-text);
        }
        .ph-perpage-pill.active {
            background: var(--ph-brand-soft);
            color: var(--ph-brand);
            border-color: #c7d9f7;
            font-weight: 600;
        }

        .purchase-ledger-scroll {
            max-height: 66vh;
            overflow: auto;
            position: relative;
            scrollbar-width: thin;
        }
        .ph-table {
            width: 100%;
            border-collapse: separate;
            border-spacing: 0;
            margin: 0;
            font-size: 12.5px;
        }
        .ph-table thead th {
            position: sticky;
            top: 0;
            z-index: 5;
            background: var(--ph-navy);
            color: #ffffff;
            font-size: 11px;
            font-weight: 600;
            text-transform: uppercase;
            letter-spacing: 0.04em;
            padding: 11px 12px;
            border-bottom: 2px solid var(--ph-brand);
            white-space: nowrap;
        }
        .ph-table thead th + th {
            border-left: 1px solid rgba(255, 255, 255, 0.12);
        }
        .ph-table tbody td {
            padding: 10px 12px;
            border-bottom: 1px solid #f1f5f9;
            vertical-align: middle;
            color: #1e293b;
        }
        .ph-table tbody tr:hover td {
            background: #f4f7fc;
        }
        .ph-table tfoot td {
            padding: 10px 12px;
            background: var(--ph-brand-soft);
            border-top: 2px solid #c7d9f7;
            color: var(--ph-navy);
            font-weight: 600;
        }

        .ph-cat-label {
            display: inline-flex;
            align-items: center;
            gap: 6px;
            font-size: 12px;
            color: #334155;
        }
        .ph-cat-label i {
            color: var(--ph-muted);
            font-size: 11px;
        }
        .ph-badge {
            display: inline-flex;
            align-items: center;
            padding: 2px 7px;
            border-radius: 6px;
            font-size: 11px;
            font-weight: 600;
            background: var(--ph-subtle);
            color: #334155;
            border: 1px solid var(--ph-border);
        }
        .ph-badge-tag {
            background: var(--ph-brand-soft);
            color: var(--ph-brand);
            border-color: #dbeafe;
        }
        .ph-icon-link {
            color: var(--ph-muted);
            padding: 2px 4px;
            border-radius: 4px;
            font-size: 11px;
            text-decoration: none;
        }
        .ph-icon-link:hover {
            color: var(--ph-brand);
            background: var(--ph-brand-soft);
        }
        .ph-action-btn {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            height: 26px;
            padding: 0 9px;
            border-radius: 6px;
            font-size: 11.5px;
            font-weight: 500;
            background: var(--ph-surface);
            color: var(--ph-text);
            border: 1px solid var(--ph-border);
            cursor: pointer;
        }
        .ph-action-btn:hover {
            background: var(--ph-subtle);
            border-color: var(--ph-border-strong);
        }

        /* Minimal Pagination */
        .ph-pagination {
            display: flex;
            flex-wrap: wrap;
            align-items: center;
            justify-content: space-between;
            gap: 10px;
            padding: 10px 16px;
            border-top: 1px solid var(--ph-border);
            background: var(--ph-surface);
            font-size: 12px;
            color: var(--ph-muted);
        }
        .ph-page-btn {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            min-width: 28px;
            height: 28px;
            padding: 0 8px;
            border-radius: 6px;
            font-size: 11.5px;
            font-weight: 500;
            color: var(--ph-text);
            background: var(--ph-surface);
            border: 1px solid var(--ph-border);
            text-decoration: none;
        }
        .ph-page-btn:hover:not(.disabled):not(.active) {
            background: var(--ph-subtle);
            border-color: var(--ph-border-strong);
        }
        .ph-page-btn.active {
            background: var(--ph-brand);
            border-color: var(--ph-brand);
            color: #ffffff;
            font-weight: 600;
        }
        .ph-page-btn.disabled {
            opacity: 0.45;
            pointer-events: none;
        }
        .ph-page-jump {
            width: 54px;
            height: 28px;
            padding: 0 6px;
            border: 1px solid var(--ph-border);
            border-radius: 6px;
            font-size: 12px;
            text-align: center;
        }

        /* Minimal Modal Details */
        .modal-stripe .modal-content {
            border: 1px solid var(--ph-border);
            border-radius: 12px;
            box-shadow: 0 16px 40px rgba(15, 23, 42, 0.14);
        }
        .modal-stripe .modal-header {
            background: var(--ph-surface);
            border-bottom: 1px solid var(--ph-border);
            padding: 14px 20px;
        }
        .modal-stripe .modal-title {
            font-size: 15px;
            font-weight: 650;
            color: var(--ph-text);
            display: inline-flex;
            align-items: center;
            gap: 8px;
        }
        .modal-stripe .modal-body {
            background: var(--ph-bg);
            padding: 16px 20px;
        }
        .stripe-detail-box {
            background: var(--ph-surface);
            border: 1px solid var(--ph-border);
            border-radius: 8px;
            padding: 12px 14px;
            height: 100%;
        }
        .stripe-detail-heading {
            font-size: 11px;
            font-weight: 650;
            text-transform: uppercase;
            letter-spacing: 0.05em;
            color: var(--ph-muted);
            padding-bottom: 8px;
            margin-bottom: 8px;
            border-bottom: 1px solid var(--ph-border);
            display: flex;
            align-items: center;
            gap: 6px;
        }
        .stripe-detail-row {
            display: flex;
            justify-content: space-between;
            align-items: baseline;
            gap: 10px;
            padding: 4px 0;
            font-size: 12px;
        }
        .stripe-detail-label { color: var(--ph-muted); }
        .stripe-detail-value { font-weight: 600; color: var(--ph-text); text-align: right; }
        .stripe-branch-badge {
            display: inline-flex;
            padding: 2px 7px;
            border-radius: 6px;
            font-size: 11px;
            font-weight: 600;
            background: var(--ph-subtle);
            border: 1px solid var(--ph-border);
        }
        .btn-stripe-secondary {
            background: var(--ph-surface);
            color: var(--ph-text);
            border: 1px solid var(--ph-border);
            border-radius: 8px;
            padding: 5px 12px;
            font-size: 12px;
            font-weight: 500;
            text-decoration: none;
        }

        @page { size: A4 landscape; margin: 0 !important; }
        @media print {
            .sidebar-column, #mainSidebar, .sidebar-backdrop, .inventory-sidebar-resizer, #superAdminSystemPausedBar, .no-print, .modal, .modal-backdrop {
                display: none !important;
            }
            body, body > .container-fluid > .row {
                display: block !important;
                background: #fff !important;
            }
            .ph-page {
                width: 100% !important;
                max-width: 100% !important;
                padding: 10mm !important;
                margin: 0 !important;
                background: #fff !important;
                min-height: 0 !important;
            }
            .ph-shell { max-width: none !important; display: block !important; }
            .ph-shell > :not(.ph-print-sheet) { display: none !important; }
            .ph-print-sheet {
                display: block !important;
                border: 0 !important;
                border-radius: 0 !important;
                box-shadow: none !important;
                padding: 0 !important;
            }
        }
        </style>
</head>
<body>
<div class="container-fluid p-0">
<div class="row g-0">

    <?php include 'sidebar.php'; ?>

    <main class="col-md-9 col-lg-10 ph-page">
        <div class="ph-shell">

            <!-- Minimal Header -->
            <header class="ph-header">
                <div>
                    <p class="ph-eyebrow">PRODUCT TRACKING · <span>Purchase History</span></p>
                    <h1 class="ph-title">
                        Purchase History
                        <span class="ph-count-pill font-mono"><?= number_format($total_records) ?> entries</span>
                    </h1>
                </div>
                <div class="ph-actions no-print">
                    <a href="purchase_history.php?export=csv<?= !empty($_SERVER['QUERY_STRING']) ? '&' . htmlspecialchars($_SERVER['QUERY_STRING']) : '' ?>" class="ph-btn ph-btn-secondary">
                        <i class="fas fa-file-csv" style="color: var(--ph-green);"></i> Export CSV
                    </a>
                    <button type="button" onclick="window.print()" class="ph-btn ph-btn-secondary">
                        <i class="fas fa-print"></i> Print
                    </button>
                    <?php if ($is_admin): ?>
                    <a class="ph-btn ph-btn-secondary" href="purchase_history.php?<?= htmlspecialchars(http_build_query(array_merge($_GET, ['history_view' => $show_deleted ? 'active' : 'deleted', 'page' => 1]))) ?>">
                        <i class="fas <?= $show_deleted ? 'fa-rotate-left' : 'fa-trash-can' ?>"></i> <?= $show_deleted ? 'Active History' : 'Deleted History' ?>
                    </a>
                    <?php endif; ?>
                </div>
            </header>

            <?php foreach (['purchase_history_message' => 'success', 'purchase_history_error' => 'danger'] as $flash => $level): if (!empty($_SESSION[$flash])): ?>
                <div class="alert alert-<?= $level ?> py-2 mb-0 small" role="status"><?= htmlspecialchars($_SESSION[$flash]) ?></div>
            <?php unset($_SESSION[$flash]); endif; endforeach; ?>

            <?php if ($show_deleted): ?>
                <div class="small text-muted no-print">Viewing deleted purchase history — restore any record below.</div>
            <?php endif; ?>

            <!-- Minimal Summary Strip -->
            <section class="ph-kpi-strip" aria-label="Procurement summary">
                <div class="ph-kpi-cell">
                    <span class="ph-kpi-label">Total Spend</span>
                    <span class="ph-kpi-value font-mono">৳ <?= number_format($total_spend, 2) ?></span>
                    <span class="ph-kpi-sub"><?= number_format($priced_records_count) ?> priced records</span>
                </div>
                <div class="ph-kpi-cell">
                    <span class="ph-kpi-label">Total Quantity</span>
                    <span class="ph-kpi-value font-mono"><?= number_format($total_quantity) ?></span>
                    <span class="ph-kpi-sub">Units procured</span>
                </div>
                <div class="ph-kpi-cell">
                    <span class="ph-kpi-label">Avg Unit Price</span>
                    <span class="ph-kpi-value font-mono"><?= $avg_unit_price > 0 ? '৳ ' . number_format($avg_unit_price, 2) : '—' ?></span>
                    <span class="ph-kpi-sub">Across priced items</span>
                </div>
                <div class="ph-kpi-cell">
                    <span class="ph-kpi-label">Suppliers</span>
                    <span class="ph-kpi-value font-mono"><?= number_format($total_vendors) ?></span>
                    <span class="ph-kpi-sub">Distinct vendors</span>
                </div>
            </section>

            <!-- Minimal Filter Bar -->
            <section class="ph-filter-card no-print" aria-label="Filter purchases">
                <form method="GET" action="purchase_history.php">
                    <?php if ($per_page_param !== '10'): ?>
                        <input type="hidden" name="per_page" value="<?= htmlspecialchars($per_page_param) ?>">
                    <?php endif; ?>
                    <?php if ($show_deleted): ?>
                        <input type="hidden" name="history_view" value="deleted">
                    <?php endif; ?>
                    <div class="row g-2 align-items-end">
                        <div class="col-12 col-md-4 col-lg-3">
                            <label class="ph-ctrl-label" for="phSearch">Search</label>
                            <div class="ph-search-wrap">
                                <i class="fas fa-search ph-search-icon"></i>
                                <input id="phSearch" type="text" name="search" class="ph-input" placeholder="Tag, serial, product, vendor, req#..." value="<?= htmlspecialchars($search_query) ?>" autocomplete="off">
                                <?php if ($search_query !== ''): ?>
                                    <a href="<?= 'purchase_history.php?' . http_build_query(array_merge($_GET, ['search' => '', 'page' => 1])) ?>" class="ph-search-clear" title="Clear search">&times;</a>
                                <?php endif; ?>
                            </div>
                        </div>
                        <div class="col-6 col-md-2 col-lg-2">
                            <label class="ph-ctrl-label" for="phCategory">Category</label>
                            <select id="phCategory" name="filter_category" class="ph-select" onchange="this.form.submit()">
                                <option value="">All Categories</option>
                                <?php foreach ($available_categories as $cat): ?>
                                    <option value="<?= htmlspecialchars($cat) ?>" <?= strtolower($filter_category) === strtolower($cat) ? 'selected' : '' ?>>
                                        <?= htmlspecialchars($cat) ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="col-6 col-md-2 col-lg-2">
                            <label class="ph-ctrl-label" for="phVendor">Supplier</label>
                            <select id="phVendor" name="filter_vendor" class="ph-select" onchange="this.form.submit()">
                                <option value="">All Suppliers</option>
                                <?php foreach ($available_vendors as $v): ?>
                                    <option value="<?= htmlspecialchars($v) ?>" <?= $filter_vendor === $v ? 'selected' : '' ?>>
                                        <?= htmlspecialchars($v) ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <?php if ($is_super_admin): ?>
                        <div class="col-6 col-md-2 col-lg-1">
                            <label class="ph-ctrl-label" for="phCompany">Branch</label>
                            <select id="phCompany" name="filter_company" class="ph-select" onchange="this.form.submit()">
                                <option value="">All</option>
                                <?php foreach ($all_companies as $cmp): ?>
                                    <option value="<?= $cmp ?>" <?= $filter_company === $cmp ? 'selected' : '' ?>><?= $cmp ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <?php else: ?>
                        <div class="col-6 col-md-2 col-lg-1">
                            <label class="ph-ctrl-label" for="phCompanyReadonly">Branch</label>
                            <input id="phCompanyReadonly" type="text" class="ph-input" value="<?= htmlspecialchars($user_branch) ?>" readonly style="background: var(--ph-subtle); color: var(--ph-muted);">
                        </div>
                        <?php endif; ?>
                        <div class="col-6 col-md-2 col-lg-2">
                            <label class="ph-ctrl-label" for="filter_start_date">From</label>
                            <input type="text" id="filter_start_date" name="filter_start_date" class="ph-input date-picker" placeholder="YYYY-MM-DD" value="<?= htmlspecialchars($filter_start_date) ?>" autocomplete="off">
                        </div>
                        <div class="col-12 col-md-4 col-lg-2">
                            <label class="ph-ctrl-label" for="filter_end_date">To</label>
                            <div class="d-flex gap-1">
                                <input type="text" id="filter_end_date" name="filter_end_date" class="ph-input date-picker flex-grow-1" placeholder="YYYY-MM-DD" value="<?= htmlspecialchars($filter_end_date) ?>" autocomplete="off">
                                <button type="submit" class="ph-btn ph-btn-primary px-3" title="Apply Filters">Apply</button>
                            </div>
                        </div>
                    </div>
                </form>

                <?php if ($active_filters_count > 0): ?>
                <div class="ph-chip-tray">
                    <span class="small text-muted">Active:</span>
                    <?php if (!empty($filter_start_date) || !empty($filter_end_date)): ?>
                        <span class="ph-chip">
                            Date: <?= htmlspecialchars($filter_start_date ?: 'Start') ?> – <?= htmlspecialchars($filter_end_date ?: 'Now') ?>
                            <a href="<?= 'purchase_history.php?' . http_build_query(array_merge($_GET, ['filter_start_date' => '', 'filter_end_date' => '', 'filter_year' => '', 'filter_month' => '', 'page' => 1])) ?>">&times;</a>
                        </span>
                    <?php endif; ?>
                    <?php if (!empty($filter_category)): ?>
                        <span class="ph-chip">
                            <?= htmlspecialchars($filter_category) ?>
                            <a href="<?= 'purchase_history.php?' . http_build_query(array_merge($_GET, ['filter_category' => '', 'page' => 1])) ?>">&times;</a>
                        </span>
                    <?php endif; ?>
                    <?php if (!empty($filter_vendor)): ?>
                        <span class="ph-chip">
                            <?= htmlspecialchars($filter_vendor) ?>
                            <a href="<?= 'purchase_history.php?' . http_build_query(array_merge($_GET, ['filter_vendor' => '', 'page' => 1])) ?>">&times;</a>
                        </span>
                    <?php endif; ?>
                    <?php if (!empty($filter_company) && $is_super_admin): ?>
                        <span class="ph-chip">
                            <?= htmlspecialchars($filter_company) ?>
                            <a href="<?= 'purchase_history.php?' . http_build_query(array_merge($_GET, ['filter_company' => '', 'page' => 1])) ?>">&times;</a>
                        </span>
                    <?php endif; ?>
                    <?php if ($search_query !== ''): ?>
                        <span class="ph-chip">
                            "<?= htmlspecialchars($search_query) ?>"
                            <a href="<?= 'purchase_history.php?' . http_build_query(array_merge($_GET, ['search' => '', 'page' => 1])) ?>">&times;</a>
                        </span>
                    <?php endif; ?>
                    <a href="purchase_history.php<?= $show_deleted ? '?history_view=deleted' : '' ?>" class="ms-1 small text-decoration-none" style="color: var(--ph-brand); font-weight: 500;">Reset all</a>
                </div>
                <?php endif; ?>
            </section>

            <!-- Minimal Data Table -->
            <section class="ph-table-card" aria-label="Purchase ledger">
                <div class="ph-table-toolbar no-print">
                    <div class="ph-perpage-group">
                        <span>Rows:</span>
                        <?php foreach (['10' => '10', '25' => '25', '50' => '50', '100' => '100', '250' => '250', 'all' => 'All'] as $ppVal => $ppLabel):
                            $isPpActive = ($ppVal === 'all') ? ($per_page_param === 'all') : ($per_page === (int)$ppVal && $per_page_param !== 'all');
                        ?>
                            <a href="<?= 'purchase_history.php?' . http_build_query(array_merge($_GET, ['per_page' => $ppVal, 'page' => 1])) ?>" class="ph-perpage-pill <?= $isPpActive ? 'active' : '' ?>"><?= $ppLabel ?></a>
                        <?php endforeach; ?>
                    </div>

                    <?php if ($total_pages > 1 && $per_page_param !== 'all'): ?>
                        <div class="d-flex align-items-center gap-2">
                            <span class="small text-muted font-mono">Page <strong class="text-dark"><?= $page ?></strong> / <?= $total_pages ?></span>
                            <div class="d-flex align-items-center gap-1">
                                <a href="<?= 'purchase_history.php?' . http_build_query(array_merge($_GET, ['page' => max(1, $page - 1)])) ?>" class="ph-page-btn <?= $page <= 1 ? 'disabled' : '' ?>" title="Previous Page">
                                    <i class="fas fa-chevron-left"></i>
                                </a>
                                <a href="<?= 'purchase_history.php?' . http_build_query(array_merge($_GET, ['page' => min($total_pages, $page + 1)])) ?>" class="ph-page-btn <?= $page >= $total_pages ? 'disabled' : '' ?>" title="Next Page">
                                    <i class="fas fa-chevron-right"></i>
                                </a>
                            </div>
                        </div>
                    <?php endif; ?>
                </div>

                <div class="table-responsive purchase-ledger-scroll" tabindex="0" role="region" aria-label="Purchase records">
                    <table class="ph-table">
                        <thead>
                            <tr>
                                <th width="3%">#</th>
                                <th width="9%">Date</th>
                                <th width="18%">Product &amp; Model</th>
                                <th width="11%">Category</th>
                                <th width="6%">Branch</th>
                                <th width="11%">Asset Tag</th>
                                <th width="11%">Requisition</th>
                                <th width="12%">Supplier</th>
                                <th width="4%" class="text-center">Qty</th>
                                <th width="7%" class="text-end">Unit Price</th>
                                <th width="8%" class="text-end">Total</th>
                                <th width="7%" class="text-center no-print">Actions</th>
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
                                    <td class="font-mono text-muted" style="font-size: 11.5px;"><?= $sl++ ?></td>
                                    <td class="font-mono text-nowrap" style="font-size: 12px;">
                                        <?= !empty($p['purchase_date']) && $p['purchase_date'] !== '0000-00-00' ? date('d M Y', strtotime($p['purchase_date'])) : '<span class="text-muted">—</span>' ?>
                                    </td>
                                    <td>
                                        <div class="fw-semibold" style="color: var(--ph-text);">
                                            <?= htmlspecialchars($p['product_name'] ?? 'Asset #' . $p['raw_id']) ?>
                                            <?php if (!empty($p['doc_count']) && (int)$p['doc_count'] > 0): ?>
                                                <span class="ms-1 text-muted font-mono" style="font-size: 11px;" title="<?= (int)$p['doc_count'] ?> Attached Document(s)">
                                                    <i class="fas fa-paperclip"></i> <?= (int)$p['doc_count'] ?>
                                                </span>
                                            <?php endif; ?>
                                        </div>
                                        <?php if (!empty($p['brand_model'])): ?>
                                            <div class="text-muted" style="font-size: 11.5px;"><?= htmlspecialchars($p['brand_model']) ?></div>
                                        <?php endif; ?>
                                    </td>
                                    <td>
                                        <span class="ph-cat-label">
                                            <i class="fas <?= $cat_icon ?>"></i>
                                            <?= htmlspecialchars($cat_label) ?>
                                        </span>
                                    </td>
                                    <td>
                                        <span class="ph-badge font-mono"><?= htmlspecialchars($p['company_code'] ?: 'HO') ?></span>
                                    </td>
                                    <td>
                                        <?php if (!empty($p['asset_tag'])): ?>
                                            <div class="d-inline-flex align-items-center gap-1">
                                                <span class="ph-badge ph-badge-tag font-mono"><?= htmlspecialchars($p['asset_tag']) ?></span>
                                                <a href="product_journey.php?search=<?= urlencode($p['asset_tag']) ?>" class="ph-icon-link" title="Track Full Journey">
                                                    <i class="fas fa-route"></i>
                                                </a>
                                            </div>
                                        <?php elseif (!empty($p['serial_no'])): ?>
                                            <div class="d-inline-flex align-items-center gap-1">
                                                <span class="font-mono text-muted" style="font-size: 11.5px;">S/N: <?= htmlspecialchars($p['serial_no']) ?></span>
                                                <a href="product_journey.php?search=<?= urlencode($p['serial_no']) ?>" class="ph-icon-link" title="Track Full Journey">
                                                    <i class="fas fa-route"></i>
                                                </a>
                                            </div>
                                        <?php else: ?>
                                            <span class="text-muted">—</span>
                                        <?php endif; ?>
                                    </td>
                                    <td>
                                        <?php if (!empty($p['requisition_id'])): ?>
                                            <div class="d-inline-flex align-items-center gap-1">
                                                <span class="ph-badge font-mono"><?= htmlspecialchars($p['requisition_id']) ?></span>
                                                <a href="print_product_req.php?req_id=<?= urlencode($p['requisition_id']) ?>" target="_blank" class="ph-icon-link" title="View Requisition">
                                                    <i class="fas fa-arrow-up-right-from-square"></i>
                                                </a>
                                            </div>
                                        <?php else: ?>
                                            <span class="text-muted">—</span>
                                        <?php endif; ?>
                                    </td>
                                    <td>
                                        <?php if (!empty($p['purchase_from'])): ?>
                                            <span title="<?= htmlspecialchars($p['purchase_from']) ?>"><?= htmlspecialchars($p['purchase_from']) ?></span>
                                        <?php else: ?>
                                            <span class="text-muted">Unspecified</span>
                                        <?php endif; ?>
                                    </td>
                                    <td class="text-center font-mono"><?= (int)($p['quantity'] ?? 1) ?></td>
                                    <td class="text-end font-mono text-muted">
                                        <?= $unit_pr > 0 ? '৳ ' . number_format($unit_pr, 2) : '—' ?>
                                    </td>
                                    <td class="text-end font-mono fw-semibold">
                                        <?= $tot_co > 0 ? '৳ ' . number_format($tot_co, 2) : '—' ?>
                                    </td>
                                    <td class="text-center no-print">
                                        <div class="d-inline-flex align-items-center gap-1">
                                            <button type="button" class="ph-action-btn btn-view-purchase-details"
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
                                                    data-req="<?= htmlspecialchars($p['requisition_id'] ?? '') ?>"
                                                    data-mfg="<?= htmlspecialchars($p['serial_no'] ?? '') ?>"
                                                    data-comments="<?= htmlspecialchars($p['comments'] ?? '') ?>"
                                                    data-docs="<?= htmlspecialchars($p['doc_list'] ?? '') ?>"
                                                    title="View Details">
                                                View
                                            </button>
                                            <?php if ($is_admin): ?>
                                            <form method="post" class="m-0" onsubmit="return confirm('<?= $show_deleted ? 'Restore this purchase history record?' : 'Delete this purchase history record? Stock and device records will stay unchanged.' ?>')">
                                                <input type="hidden" name="csrf" value="<?= htmlspecialchars($_SESSION['purchase_history_csrf'], ENT_QUOTES) ?>">
                                                <input type="hidden" name="source_type" value="<?= htmlspecialchars($p['src_type'], ENT_QUOTES) ?>">
                                                <input type="hidden" name="source_id" value="<?= (int)$p['raw_id'] ?>">
                                                <button type="submit" name="history_action" value="<?= $show_deleted ? 'restore' : 'delete' ?>" class="ph-action-btn <?= $show_deleted ? 'text-primary' : 'text-danger' ?>" title="<?= $show_deleted ? 'Restore' : 'Delete' ?>">
                                                    <i class="fas <?= $show_deleted ? 'fa-undo' : 'fa-trash-alt' ?>" aria-hidden="true"></i>
                                                </button>
                                            </form>
                                            <?php endif; ?>
                                        </div>
                                    </td>
                                </tr>
                                <?php endforeach; ?>
                            <?php else: ?>
                                <tr>
                                    <td colspan="12" class="text-center py-5 text-muted">
                                        <i class="fas fa-inbox fa-2x mb-2 d-block opacity-50"></i>
                                        <div class="fw-semibold text-dark">No Procurement Entries Found</div>
                                        <div class="small">Try broadening your search or resetting active filters.</div>
                                    </td>
                                </tr>
                            <?php endif; ?>
                        </tbody>
                        <?php if (!empty($purchases)): ?>
                        <tfoot>
                            <tr>
                                <td colspan="8" class="text-end text-uppercase small text-muted" style="letter-spacing: 0.04em;">Total Filtered Procurement:</td>
                                <td class="text-center font-mono"><?= number_format($total_quantity) ?></td>
                                <td class="text-end text-muted font-mono small">
                                    <?= $avg_unit_price > 0 ? 'Avg: ৳' . number_format($avg_unit_price, 2) : '—' ?>
                                </td>
                                <td class="text-end font-mono" style="color: var(--ph-brand); font-size: 13.5px;">
                                    ৳ <?= number_format($total_spend, 2) ?>
                                </td>
                                <td class="no-print"></td>
                            </tr>
                        </tfoot>
                        <?php endif; ?>
                    </table>
                </div>

                <?php if ($total_pages > 1 && $per_page_param !== 'all'): ?>
                    <div class="ph-pagination no-print">
                        <div>
                            Showing <strong class="font-mono text-dark"><?= $offset + 1 ?>–<?= min($total_records, $offset + count($purchases)) ?></strong> of <strong class="font-mono text-dark"><?= number_format($total_records) ?></strong>
                        </div>
                        <div class="d-flex align-items-center gap-1 flex-wrap">
                            <a href="<?= 'purchase_history.php?' . http_build_query(array_merge($_GET, ['page' => max(1, $page - 1)])) ?>" class="ph-page-btn <?= $page <= 1 ? 'disabled' : '' ?>">Prev</a>
                            <?php
                            $window_size = 2;
                            $start_p = max(1, $page - $window_size);
                            $end_p = min($total_pages, $page + $window_size);
                            if ($start_p > 1) {
                                echo '<a href="purchase_history.php?' . http_build_query(array_merge($_GET, ['page' => 1])) . '" class="ph-page-btn font-mono">1</a>';
                                if ($start_p > 2) echo '<span class="px-1">…</span>';
                            }
                            for ($i = $start_p; $i <= $end_p; $i++) {
                                $active = ($i === $page) ? 'active' : '';
                                echo '<a href="purchase_history.php?' . http_build_query(array_merge($_GET, ['page' => $i])) . '" class="ph-page-btn font-mono ' . $active . '">' . $i . '</a>';
                            }
                            if ($end_p < $total_pages) {
                                if ($end_p < $total_pages - 1) echo '<span class="px-1">…</span>';
                                echo '<a href="purchase_history.php?' . http_build_query(array_merge($_GET, ['page' => $total_pages])) . '" class="ph-page-btn font-mono">' . $total_pages . '</a>';
                            }
                            ?>
                            <a href="<?= 'purchase_history.php?' . http_build_query(array_merge($_GET, ['page' => min($total_pages, $page + 1)])) ?>" class="ph-page-btn <?= $page >= $total_pages ? 'disabled' : '' ?>">Next</a>
                        </div>
                        <form method="GET" action="purchase_history.php" class="d-flex align-items-center gap-1 m-0">
                            <?php foreach ($_GET as $k => $v): if ($k !== 'page'): ?>
                                <input type="hidden" name="<?= htmlspecialchars($k) ?>" value="<?= htmlspecialchars($v) ?>">
                            <?php endif; endforeach; ?>
                            <span>Page</span>
                            <input type="number" name="page" min="1" max="<?= $total_pages ?>" value="<?= $page ?>" class="ph-page-jump font-mono">
                            <button type="submit" class="ph-page-btn">Go</button>
                        </form>
                    </div>
                <?php endif; ?>
            </section>

            <!-- Printable A4 Report Sheet (Universal Report Format) -->
            <?php
            $printRows = $purchases;
            if ($per_page_param !== 'all' && $total_records > count($purchases)) {
                try {
                    $print_stmt = $pdo->prepare("SELECT * FROM ($base_union_sql) u WHERE $where_sql ORDER BY purchase_date DESC, raw_id DESC LIMIT 2000");
                    $print_stmt->execute($params);
                    $printRows = $print_stmt->fetchAll(PDO::FETCH_ASSOC);
                } catch (Exception $e) {}
            }
            $printOfficeLabel = $is_super_admin
                ? ($filter_company !== '' ? $filter_company : 'All Companies')
                : $user_branch;
            $printPeriodLabel = ($filter_start_date !== '' || $filter_end_date !== '')
                ? (($filter_start_date !== '' ? $filter_start_date : 'Start') . ' to ' . ($filter_end_date !== '' ? $filter_end_date : 'Present'))
                : 'All Dates';
            $printActor = trim((string)($_SESSION['name'] ?? $_SESSION['user_name'] ?? $_SESSION['emp_id'] ?? 'System'));
            ?>
            <article class="ur-sheet ph-print-sheet d-none d-print-block" aria-label="Printable Purchase History Report">
                <header class="ur-sheet-header">
                    <div class="ur-brand">
                        <img src="img/logo_purbani.png" alt="Purbani Group" class="ur-logo" onerror="this.hidden=true">
                        <div>
                            <p class="ur-org">PURBANI GROUP · IT ASSET MANAGEMENT</p>
                            <h2>Purchase History &amp; Procurement Report</h2>
                        </div>
                    </div>
                    <dl class="ur-sheet-meta">
                        <div><dt>Office Scope</dt><dd><?= htmlspecialchars($printOfficeLabel) ?></dd></div>
                        <div><dt>Activity Period</dt><dd><?= htmlspecialchars($printPeriodLabel) ?></dd></div>
                        <?php if ($filter_category !== ''): ?>
                        <div><dt>Category</dt><dd><?= htmlspecialchars($filter_category) ?></dd></div>
                        <?php endif; ?>
                        <?php if ($filter_vendor !== ''): ?>
                        <div><dt>Supplier</dt><dd><?= htmlspecialchars($filter_vendor) ?></dd></div>
                        <?php endif; ?>
                        <div><dt>Generated By</dt><dd><?= htmlspecialchars($printActor) ?></dd></div>
                        <div><dt>Generated At</dt><dd><?= htmlspecialchars(date('d M Y, h:i A')) ?></dd></div>
                    </dl>
                </header>

                <section class="ur-section">
                    <h3>1. Executive KPI Summary</h3>
                    <div class="ur-kpi-grid">
                        <div class="ur-kpi ur-kpi-total"><span>Total Spend</span><strong>৳ <?= number_format($total_spend, 2) ?></strong></div>
                        <div class="ur-kpi"><span>Total Quantity</span><strong><?= number_format($total_quantity) ?></strong></div>
                        <div class="ur-kpi"><span>Avg Unit Price</span><strong><?= $avg_unit_price > 0 ? '৳ ' . number_format($avg_unit_price, 2) : '—' ?></strong></div>
                        <div class="ur-kpi"><span>Suppliers</span><strong><?= number_format($total_vendors) ?></strong></div>
                        <div class="ur-kpi ur-kpi-spend"><span>Filtered Records</span><strong><?= number_format($total_records) ?></strong></div>
                    </div>
                </section>

                <section class="ur-section">
                    <h3>2. Procurement Ledger <small>(<?= number_format(count($printRows)) ?> of <?= number_format($total_records) ?> records)</small></h3>
                    <?php if (!empty($printRows)): ?>
                    <div class="ur-table-wrap">
                        <table class="ur-table ur-table-compact">
                            <thead>
                                <tr>
                                    <th>#</th>
                                    <th>Date</th>
                                    <th>Product &amp; Model</th>
                                    <th>Category</th>
                                    <th>Branch</th>
                                    <th>Tag / Serial</th>
                                    <th>Requisition</th>
                                    <th>Supplier</th>
                                    <th class="num">Qty</th>
                                    <th class="num">Unit Price</th>
                                    <th class="num">Total</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($printRows as $idx => $pr):
                                    $uPr = (float)($pr['unit_price'] ?? 0);
                                    $tCo = (float)($pr['total_cost'] ?? 0);
                                    $prDate = !empty($pr['purchase_date']) && $pr['purchase_date'] !== '0000-00-00' ? date('d M Y', strtotime($pr['purchase_date'])) : '—';
                                    $prTag = trim((string)($pr['asset_tag'] ?? ''));
                                    $prSn = trim((string)($pr['serial_no'] ?? ''));
                                ?>
                                <tr>
                                    <td class="ur-mono"><?= $idx + 1 ?></td>
                                    <td class="ur-mono"><?= htmlspecialchars($prDate) ?></td>
                                    <td>
                                        <strong><?= htmlspecialchars($pr['product_name'] ?? 'Asset #' . $pr['raw_id']) ?></strong>
                                        <?php if (!empty($pr['brand_model'])): ?>
                                            <br><small><?= htmlspecialchars($pr['brand_model']) ?></small>
                                        <?php endif; ?>
                                    </td>
                                    <td><?= htmlspecialchars(!empty($pr['category_name']) ? $pr['category_name'] : 'General') ?></td>
                                    <td><span class="ur-code"><?= htmlspecialchars($pr['company_code'] ?: 'HO') ?></span></td>
                                    <td class="ur-mono">
                                        <?= $prTag !== '' ? htmlspecialchars($prTag) : ($prSn !== '' ? 'S/N: ' . htmlspecialchars($prSn) : '—') ?>
                                    </td>
                                    <td class="ur-mono"><?= htmlspecialchars($pr['requisition_id'] ?: '—') ?></td>
                                    <td><?= htmlspecialchars($pr['purchase_from'] ?: 'Unspecified') ?></td>
                                    <td class="num"><?= (int)($pr['quantity'] ?? 1) ?></td>
                                    <td class="num"><?= $uPr > 0 ? '৳ ' . number_format($uPr, 2) : '—' ?></td>
                                    <td class="num"><strong><?= $tCo > 0 ? '৳ ' . number_format($tCo, 2) : '—' ?></strong></td>
                                </tr>
                                <?php endforeach; ?>
                            </tbody>
                            <tfoot>
                                <tr>
                                    <td colspan="8">Total Filtered Procurement</td>
                                    <td class="num"><?= number_format($total_quantity) ?></td>
                                    <td class="num"><?= $avg_unit_price > 0 ? 'Avg: ৳' . number_format($avg_unit_price, 2) : '—' ?></td>
                                    <td class="num">৳ <?= number_format($total_spend, 2) ?></td>
                                </tr>
                            </tfoot>
                        </table>
                    </div>
                    <?php else: ?>
                    <p class="ur-empty">No procurement entries match the selected filters.</p>
                    <?php endif; ?>
                </section>

                <footer class="ur-signatures">
                    <div class="ur-sig-col"><span>Prepared By</span><small>IT Operations / Procurement</small></div>
                    <div class="ur-sig-col"><span>Reviewed By</span><small>IT Manager / Admin</small></div>
                    <div class="ur-sig-col"><span>Approved By</span><small>Head of IT / Management</small></div>
                </footer>
            </article>

        </div>
    </main>
</div>
</div>

<!-- Stripe Modal Sheet Inspection -->
<div class="modal fade modal-stripe" id="purchaseDetailsModal" tabindex="-1" aria-labelledby="purchaseDetailsModalLabel" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered modal-lg">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title" id="purchaseDetailsModalLabel">
                    <i class="fas fa-receipt" style="color: var(--stripe-brand);"></i>
                    <span>Procurement Item Details</span>
                </h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body">
                <div class="row g-3">
                    <!-- Product Info Box -->
                    <div class="col-md-6">
                        <div class="stripe-detail-box">
                            <div class="stripe-detail-heading">
                                <i class="fas fa-cube" style="color: var(--stripe-brand);"></i> Product Specification
                            </div>
                            <div class="stripe-detail-row">
                                <span class="stripe-detail-label">Product Name</span>
                                <span class="stripe-detail-value" id="modal-product"></span>
                            </div>
                            <div class="stripe-detail-row">
                                <span class="stripe-detail-label">Category</span>
                                <span class="stripe-detail-value" id="modal-category"></span>
                            </div>
                            <div class="stripe-detail-row">
                                <span class="stripe-detail-label">Brand / Model</span>
                                <span class="stripe-detail-value" id="modal-brand"></span>
                            </div>
                            <div class="stripe-detail-row">
                                <span class="stripe-detail-label">Asset Tag</span>
                                <span class="stripe-detail-value font-mono" style="color: var(--stripe-brand);" id="modal-psn"></span>
                            </div>
                            <div class="stripe-detail-row">
                                <span class="stripe-detail-label">Serial Number</span>
                                <span class="stripe-detail-value font-mono" id="modal-mfg"></span>
                            </div>
                            <div class="stripe-detail-row">
                                <span class="stripe-detail-label">Requisition No.</span>
                                <span class="stripe-detail-value font-mono" id="modal-req"></span>
                            </div>
                            <div class="stripe-detail-row">
                                <span class="stripe-detail-label">Specs</span>
                                <span class="stripe-detail-value" id="modal-spec" style="max-width: 60%; font-size: 11.5px;"></span>
                            </div>
                        </div>
                    </div>

                    <!-- Financial Box -->
                    <div class="col-md-6">
                        <div class="stripe-detail-box">
                            <div class="stripe-detail-heading">
                                <i class="fas fa-coins" style="color: #00875a;"></i> Financial & Supplier
                            </div>
                            <div class="stripe-detail-row">
                                <span class="stripe-detail-label">Purchase Date</span>
                                <span class="stripe-detail-value font-mono" id="modal-date"></span>
                            </div>
                            <div class="stripe-detail-row">
                                <span class="stripe-detail-label">Challan / Invoice</span>
                                <span class="stripe-detail-value font-mono" id="modal-challan"></span>
                            </div>
                            <div class="stripe-detail-row">
                                <span class="stripe-detail-label">Supplier / Vendor</span>
                                <span class="stripe-detail-value" id="modal-vendor"></span>
                            </div>
                            <div class="stripe-detail-row">
                                <span class="stripe-detail-label">Procured Quantity</span>
                                <span class="stripe-detail-value font-mono" id="modal-qty"></span>
                            </div>
                            <div class="stripe-detail-row">
                                <span class="stripe-detail-label">Unit Price</span>
                                <span class="stripe-detail-value font-mono">৳ <span id="modal-unitprice"></span></span>
                            </div>
                            <div class="stripe-detail-row">
                                <span class="stripe-detail-label">Total Amount</span>
                                <span class="stripe-detail-value font-mono" style="color: var(--stripe-brand); font-size: 14px;">৳ <span id="modal-totalcost"></span></span>
                            </div>
                        </div>
                    </div>

                    <!-- Warranty & Allocation Box -->
                    <div class="col-md-12">
                        <div class="stripe-detail-box">
                            <div class="stripe-detail-heading">
                                <i class="fas fa-shield-halved" style="color: var(--stripe-amber);"></i> Allocation & Warranty
                            </div>
                            <div class="row g-2" style="font-size: 12.5px;">
                                <div class="col-md-4">
                                    <span class="stripe-detail-label d-block">Company / Branch:</span>
                                    <span class="stripe-branch-badge font-mono mt-1" id="modal-company"></span>
                                </div>
                                <div class="col-md-4">
                                    <span class="stripe-detail-label d-block">Warranty:</span>
                                    <span class="fw-semibold" style="color: var(--stripe-text-primary);" id="modal-warranty"></span>
                                </div>
                                <div class="col-md-4">
                                    <span class="stripe-detail-label d-block">Assigned User:</span>
                                    <span class="fw-semibold" style="color: var(--stripe-text-primary);" id="modal-user"></span>
                                </div>
                                <div class="col-md-12 mt-2">
                                    <span class="stripe-detail-label d-block">Comments / Remarks:</span>
                                    <span style="color: var(--stripe-text-secondary);" id="modal-comments"></span>
                                </div>
                            </div>
                        </div>
                    </div>

                    <!-- Documents Box -->
                    <div class="col-md-12">
                        <div class="stripe-detail-box">
                            <div class="stripe-detail-heading">
                                <i class="fas fa-paperclip" style="color: var(--stripe-brand);"></i> Attached Documents
                            </div>
                            <div id="modal-docs-container" style="font-size: 12.5px;">
                                <span class="text-muted">No documents attached to this record.</span>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
            <div class="modal-footer bg-white py-2 px-4 border-top">
                <button type="button" class="btn btn-sm btn-stripe-secondary" data-bs-dismiss="modal">Close</button>
            </div>
        </div>
    </div>
</div>

<script src="https://code.jquery.com/jquery-3.6.0.min.js"></script>
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
<script src="https://cdn.jsdelivr.net/npm/flatpickr"></script>
<script>
$(document).ready(function() {
    // Initialize Flatpickr Calendar Pickers
    if (typeof flatpickr !== 'undefined') {
        var fpEnd, fpStart;

        fpStart = flatpickr("#filter_start_date", {
            dateFormat: "Y-m-d",
            altInput: true,
            altFormat: "M j, Y",
            allowInput: true,
            defaultDate: "<?= htmlspecialchars($filter_start_date) ?>" || null,
            onChange: function(selectedDates, dateStr) {
                if (fpEnd) {
                    fpEnd.set('minDate', dateStr);
                }
            }
        });

        fpEnd = flatpickr("#filter_end_date", {
            dateFormat: "Y-m-d",
            altInput: true,
            altFormat: "M j, Y",
            allowInput: true,
            defaultDate: "<?= htmlspecialchars($filter_end_date) ?>" || null,
            onChange: function(selectedDates, dateStr) {
                if (fpStart) {
                    fpStart.set('maxDate', dateStr);
                }
            }
        });
    }
    $('.btn-view-purchase-details').on('click', function() {
        var btn = $(this);
        $('#modal-product').text(btn.data('product') || '—');
        $('#modal-category').text(btn.data('category') || 'General');
        $('#modal-brand').text(btn.data('brand') || '—');
        $('#modal-psn').text(btn.data('psn') || '—');
        $('#modal-mfg').text(btn.data('mfg') || '—');
        var reqId = String(btn.data('req') || '').trim();
        if (reqId) {
            $('#modal-req').html('<a href="print_product_req.php?req_id=' + encodeURIComponent(reqId) + '" target="_blank" class="badge bg-light text-primary border text-decoration-none py-1 px-2" style="font-size: 11.5px;"><i class="fas fa-file-invoice text-primary me-1"></i> ' + $('<div>').text(reqId).html() + ' <i class="fas fa-arrow-up-right-from-square ms-1" style="font-size: 10px;"></i></a>');
        } else {
            $('#modal-req').html('<span class="text-muted">—</span>');
        }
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
        var docsRaw = String(btn.attr('data-docs') || '').trim();
        var docsContainer = $('#modal-docs-container');
        docsContainer.empty();

        if (docsRaw.length > 0) {
            var items = docsRaw.split('||');
            var html = '<div class="d-flex flex-wrap gap-2">';
            items.forEach(function(item) {
                var parts = item.split(':');
                if (parts.length >= 3) {
                    var docId = parts[0];
                    var docType = parts[1];
                    var docName = parts.slice(2).join(':');

                    var iconClass = 'fa-file-alt';
                    var iconColor = '#4f566b';
                    var lowerName = (docName || '').toLowerCase();
                    if (lowerName.endsWith('.pdf') || docType.toLowerCase().includes('slip')) {
                        iconClass = 'fa-file-pdf';
                        iconColor = '#e11d48';
                    } else if (lowerName.match(/\.(png|jpe?g|gif|webp|bmp)$/)) {
                        iconClass = 'fa-file-image';
                        iconColor = '#0284c7';
                    } else if (lowerName.match(/\.(xlsx?|csv)$/)) {
                        iconClass = 'fa-file-excel';
                        iconColor = '#16a34a';
                    } else if (lowerName.match(/\.(docx?)$/)) {
                        iconClass = 'fa-file-word';
                        iconColor = '#2563eb';
                    }

                    var safeLabel = $('<div>').text(docType + ': ' + docName).html();
                    html += '<div class="btn-group btn-group-sm" role="group">' +
                            '<a href="download.php?id=' + encodeURIComponent(docId) + '" target="_blank" class="btn btn-sm btn-stripe-secondary d-inline-flex align-items-center gap-1" style="font-size: 11.5px; padding: 4px 10px;" title="Open ' + safeLabel + '">' +
                            '<i class="fas ' + iconClass + '" style="color: ' + iconColor + ';"></i> ' +
                            '<span>' + safeLabel + '</span> ' +
                            '<i class="fas fa-external-link-alt ms-1 text-muted" style="font-size: 10px;"></i>' +
                            '</a>' +
                            '<a href="download.php?id=' + encodeURIComponent(docId) + '&download=1" class="btn btn-sm btn-stripe-secondary d-inline-flex align-items-center px-2" style="font-size: 11.5px;" title="Download ' + safeLabel + '">' +
                            '<i class="fas fa-download text-muted"></i>' +
                            '</a>' +
                            '</div>';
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
