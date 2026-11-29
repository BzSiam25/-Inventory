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

$where_clauses[]=($show_deleted?'':'NOT ')."EXISTS (SELECT 1 FROM purchase_history_hidden h WHERE h.source_type=u.src_type AND h.source_id=u.raw_id)";
$where_sql = implode(' AND ', $where_clauses);

// Check optional legacy column on stock_in so fresh schemas without returned_asset_id work cleanly
$stock_in_has_returned_col = false;
$stock_in_has_req_item_col = false;
$stock_in_has_receipt_col = false;
try {
    $si_cols = $pdo->query("SHOW COLUMNS FROM stock_in")->fetchAll(PDO::FETCH_COLUMN);
    $stock_in_has_returned_col = in_array('returned_asset_id', $si_cols, true);
    $stock_in_has_req_item_col = in_array('requisition_item_id', $si_cols, true);
    $stock_in_has_receipt_col = in_array('vendor_receipt_id', $si_cols, true);
} catch (Exception $e) {}
$stock_in_return_cond = $stock_in_has_returned_col
    ? " AND (COALESCE(s.returned_asset_id,0)=0 OR NOT EXISTS (SELECT 1 FROM assets returned_asset WHERE returned_asset.id=s.returned_asset_id AND returned_asset.delete_flag=0))"
    : "";

// Live requisition resolution: follow the current requisition item / vendor receipt links first,
// then the stock-in record, then the snapshot saved on the asset. Aliases map renumbered requisitions.
ensure_requisition_number_schema($pdo);
$req_item_sql = fn(string $id) => "(SELECT NULLIF(ri.requisition_id,'') COLLATE utf8mb4_unicode_ci FROM requisition_items ri WHERE ri.id=$id LIMIT 1)";
$req_receipt_sql = fn(string $id) => "(SELECT NULLIF(rr.requisition_id,'') COLLATE utf8mb4_unicode_ci FROM requisition_vendor_receipts rr WHERE rr.id=$id LIMIT 1)";
$asset_json_id = fn(string $key) => "CAST(JSON_UNQUOTE(JSON_EXTRACT(IF(JSON_VALID(a.custom_fields),a.custom_fields,'{}'),'$.$key')) AS UNSIGNED)";
$asset_req_sql = 'COALESCE('.implode(',', array_filter([
    $req_item_sql($asset_json_id('requisition_item_id')),
    $stock_in_has_req_item_col ? $req_item_sql('ps.requisition_item_id') : null,
    $req_receipt_sql($asset_json_id('purchase_receipt_id')),
    $stock_in_has_receipt_col ? $req_receipt_sql('ps.vendor_receipt_id') : null,
    "NULLIF(ps.requisition_id,'')",
    "NULLIF(JSON_UNQUOTE(JSON_EXTRACT(IF(JSON_VALID(a.custom_fields),a.custom_fields,'{}'),'$.requisition_id')),'')",
    "''",
])).')';
$stock_req_sql = 'COALESCE('.implode(',', array_filter([
    $stock_in_has_req_item_col ? $req_item_sql('s.requisition_item_id') : null,
    $stock_in_has_receipt_col ? $req_receipt_sql('s.vendor_receipt_id') : null,
    "NULLIF(s.requisition_id,'')",
    "''",
])).')';

// Unified Raw Query Block
$base_union_sql = "
  SELECT ru.*, COALESCE(NULLIF(ral.new_id,''), ru.requisition_ref) COLLATE utf8mb4_unicode_ci AS requisition_id FROM (
    SELECT
        ('asset') COLLATE utf8mb4_unicode_ci AS src_type,a.id AS raw_id,
        COALESCE(NULLIF(a.purchase_date,'0000-00-00'),ps.sr_date,vr.received_date) AS purchase_date,
        (a.item_name) COLLATE utf8mb4_unicode_ci AS product_name,
        a.brand_model COLLATE utf8mb4_unicode_ci AS brand_model,
        (COALESCE(c.name,a.item_name,'General')) COLLATE utf8mb4_unicode_ci AS category_name,
        a.company_code COLLATE utf8mb4_unicode_ci AS company_code,
        (COALESCE(NULLIF(ps.challan_no,''),vr.invoice_no,'')) COLLATE utf8mb4_unicode_ci AS challan_no,
        (COALESCE(NULLIF(a.purchase_from,''),ps.purchase_from,vr.vendor_name,'')) COLLATE utf8mb4_unicode_ci AS purchase_from,
        1 AS quantity,
        COALESCE(NULLIF(a.unit_price,0),NULLIF(ps.unit_price,0),vr.unit_price,0) AS unit_price,
        COALESCE(NULLIF(a.unit_price,0),NULLIF(ps.unit_price,0),vr.unit_price,0) AS total_cost,
        (a.purbani_serial_number) COLLATE utf8mb4_unicode_ci AS asset_tag,
        (a.prd_serial_number) COLLATE utf8mb4_unicode_ci AS serial_no,
        a.warranty_period COLLATE utf8mb4_unicode_ci AS warranty_period,
        a.present_condition COLLATE utf8mb4_unicode_ci AS present_condition,
        a.comments COLLATE utf8mb4_unicode_ci AS comments,
        (a.custom_fields) COLLATE utf8mb4_unicode_ci AS custom_data,
        (CONCAT_WS(' | ',a.unique_code,a.serial_no,a.emp_id,a.location,ps.requisition_id,vr.requisition_id)) COLLATE utf8mb4_unicode_ci AS search_metadata,
        ($asset_req_sql) COLLATE utf8mb4_unicode_ci AS requisition_ref,
        (SELECT COUNT(*) FROM stock_in_documents d WHERE d.stock_in_id=ps.id AND d.status='active') AS doc_count,
        ((SELECT GROUP_CONCAT(CONCAT(d.id,':',COALESCE(NULLIF(d.document_type,''),'Document'),':',COALESCE(NULLIF(d.original_file_name,''),d.stored_file_name,'Attachment')) SEPARATOR '||') FROM stock_in_documents d WHERE d.stock_in_id=ps.id AND d.status='active')) COLLATE utf8mb4_unicode_ci AS doc_list,
        CONVERT(JSON_EXTRACT(IF(JSON_VALID(a.custom_fields),a.custom_fields,'{}'),'$.purchase_documents') USING utf8mb4) COLLATE utf8mb4_unicode_ci AS recovered_documents
    FROM assets a LEFT JOIN categories c ON c.id=a.category_id
    LEFT JOIN stock_in ps ON ps.id=(
        SELECT s2.id FROM stock_in s2 WHERE (s2.company_code COLLATE utf8mb4_unicode_ci=a.company_code COLLATE utf8mb4_unicode_ci OR s2.consignee_company COLLATE utf8mb4_unicode_ci=a.company_code COLLATE utf8mb4_unicode_ci) AND (
          s2.id=CAST(JSON_UNQUOTE(JSON_EXTRACT(IF(JSON_VALID(a.custom_fields),a.custom_fields,'{}'),'$.stock_in_id')) AS UNSIGNED)
          OR (NULLIF(a.purbani_serial_number,'') IS NOT NULL AND s2.purbani_serial_number COLLATE utf8mb4_unicode_ci=a.purbani_serial_number COLLATE utf8mb4_unicode_ci AND (NULLIF(a.prd_serial_number,'') IS NULL OR s2.prd_serial_number COLLATE utf8mb4_unicode_ci=a.prd_serial_number COLLATE utf8mb4_unicode_ci))
          OR (NULLIF(a.prd_serial_number,'') IS NOT NULL AND a.prd_serial_number NOT IN ('N/A','NA','0','-') AND s2.prd_serial_number COLLATE utf8mb4_unicode_ci=a.prd_serial_number COLLATE utf8mb4_unicode_ci)
        ) ORDER BY (s2.id=CAST(JSON_UNQUOTE(JSON_EXTRACT(IF(JSON_VALID(a.custom_fields),a.custom_fields,'{}'),'$.stock_in_id')) AS UNSIGNED)) DESC,s2.id DESC LIMIT 1
    )
    LEFT JOIN requisition_vendor_receipts vr ON vr.id=CAST(JSON_UNQUOTE(JSON_EXTRACT(IF(JSON_VALID(a.custom_fields),a.custom_fields,'{}'),'$.purchase_receipt_id')) AS UNSIGNED) AND vr.company_code COLLATE utf8mb4_unicode_ci=a.company_code COLLATE utf8mb4_unicode_ci
    WHERE a.delete_flag=0
    UNION ALL
    SELECT 
        ('stock_in') COLLATE utf8mb4_unicode_ci AS src_type,s.id AS raw_id,s.sr_date AS purchase_date,
        (COALESCE(p.product_name,s.brand_model,'General Product')) COLLATE utf8mb4_unicode_ci AS product_name,
        s.brand_model COLLATE utf8mb4_unicode_ci AS brand_model,
        (COALESCE(p.category,'General')) COLLATE utf8mb4_unicode_ci AS category_name,
        (COALESCE(s.company_code,s.consignee_company,'HO')) COLLATE utf8mb4_unicode_ci AS company_code,
        s.challan_no COLLATE utf8mb4_unicode_ci AS challan_no,
        s.purchase_from COLLATE utf8mb4_unicode_ci AS purchase_from,s.quantity,
        COALESCE(NULLIF(s.unit_price,0),s.total_cost/NULLIF(s.quantity,0),0) AS unit_price,
        COALESCE(NULLIF(s.unit_price,0)*s.quantity,s.total_cost,0) AS total_cost,
        (COALESCE(NULLIF(s.purbani_serial_number,''),s.product_prd_serial_number,'')) COLLATE utf8mb4_unicode_ci AS asset_tag,
        (s.prd_serial_number) COLLATE utf8mb4_unicode_ci AS serial_no,
        (CONCAT_WS(' | ',NULLIF(s.replacement_warranty,''),NULLIF(s.service_warranty,''))) COLLATE utf8mb4_unicode_ci AS warranty_period,
        (s.present_status) COLLATE utf8mb4_unicode_ci AS present_condition,
        s.comments COLLATE utf8mb4_unicode_ci AS comments,
        (CONCAT_WS(' | ',s.specification,s.purchase_for_user,s.purchased_for_user_id,s.purchased_user_dept,s.purchased_user_designation,s.requisition_id,s.sl_no,s.unique_id)) COLLATE utf8mb4_unicode_ci AS custom_data,
        (CONCAT_WS(' | ',s.product_prd_serial_number,s.purbani_serial_number,s.prd_serial_number)) COLLATE utf8mb4_unicode_ci AS search_metadata,
        ($stock_req_sql) COLLATE utf8mb4_unicode_ci AS requisition_ref,
        (SELECT COUNT(*) FROM stock_in_documents d WHERE d.stock_in_id=s.id AND d.status='active') AS doc_count,
        ((SELECT GROUP_CONCAT(CONCAT(d.id,':',COALESCE(NULLIF(d.document_type,''),'Document'),':',COALESCE(NULLIF(d.original_file_name,''),d.stored_file_name,'Attachment')) SEPARATOR '||') FROM stock_in_documents d WHERE d.stock_in_id=s.id AND d.status='active')) COLLATE utf8mb4_unicode_ci AS doc_list,
        CONVERT(NULL USING utf8mb4) COLLATE utf8mb4_unicode_ci AS recovered_documents
    FROM stock_in s LEFT JOIN products p ON p.id=s.product_id
    WHERE s.quantity>0{$stock_in_return_cond}
  ) ru LEFT JOIN requisition_number_aliases ral ON ral.old_id COLLATE utf8mb4_unicode_ci=ru.requisition_ref AND ru.requisition_ref<>''
    AND NOT EXISTS (SELECT 1 FROM product_requisition live_pr WHERE live_pr.requisition_id COLLATE utf8mb4_unicode_ci=ru.requisition_ref)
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
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800&family=JetBrains+Mono:wght@400;500;600;700&display=swap" rel="stylesheet">
    <style>
        /* ── Project Design System Palette (Corporate Blue & Slate) ── */
        :root {
            --stripe-canvas: #f8fafc;
            --stripe-card: #ffffff;
            --stripe-border: #e2e8f0;
            --stripe-border-focus: #2563eb;
            --stripe-text-primary: #0f172a;
            --stripe-text-secondary: #475569;
            --stripe-text-muted: #94a3b8;
            --stripe-brand: #2563eb;
            --stripe-brand-hover: #1d4ed8;
            --stripe-brand-soft: #eff6ff;
            --stripe-green: #059669;
            --stripe-green-soft: #ecfdf5;
            --stripe-amber: #d97706;
            --stripe-amber-soft: #fffbeb;
            --stripe-teal: #0d9488;
            --stripe-radius-sm: 6px;
            --stripe-radius-md: 10px;
            --stripe-radius-lg: 14px;
            --stripe-radius-pill: 30px;
            --stripe-shadow-sm: 0 1px 3px rgba(0, 0, 0, 0.05), 0 1px 2px rgba(0, 0, 0, 0.03);
            --stripe-shadow-md: 0 4px 12px rgba(15, 23, 42, 0.06), 0 1px 3px rgba(15, 23, 42, 0.03);
            --stripe-shadow-hover: 0 8px 20px rgba(15, 23, 42, 0.08), 0 2px 6px rgba(15, 23, 42, 0.04);
        }

        html, body {
            height: 100%;
            margin: 0;
            padding: 0;
            overflow: hidden;
            background-color: var(--stripe-canvas);
            font-family: 'Inter', -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, sans-serif;
            color: var(--stripe-text-secondary);
            font-size: 13.5px;
            line-height: 1.5;
            -webkit-font-smoothing: antialiased;
        }

        /* ── Universal Visible Scrollbar Styles ── */
        ::-webkit-scrollbar {
            width: 10px;
            height: 10px;
        }
        ::-webkit-scrollbar-track {
            background: #f1f5f9;
        }
        ::-webkit-scrollbar-thumb {
            background: #cbd5e1;
            border-radius: 6px;
            border: 2px solid #f1f5f9;
        }
        ::-webkit-scrollbar-thumb:hover {
            background: #94a3b8;
        }
        * {
            scrollbar-width: thin;
            scrollbar-color: #cbd5e1 #f1f5f9;
        }

        .font-mono {
            font-family: 'JetBrains Mono', monospace !important;
            font-variant-numeric: tabular-nums;
        }

        /* ── Main Viewport Wrapper ── */
        .stripe-viewport {
            height: 100vh;
            max-height: 100vh;
            overflow-y: scroll !important;
            overflow-x: hidden;
            background-color: var(--stripe-canvas);
            padding: 42px 36px 60px 48px;
            display: block;
            position: relative;
        }

        /* ── Top Header Section ── */
        .stripe-header-bar {
            display: flex;
            justify-content: space-between;
            align-items: flex-end;
            margin-top: 12px;
            margin-bottom: 26px;
            padding-bottom: 22px;
            border-bottom: 1px solid var(--stripe-border);
            gap: 16px;
            flex-wrap: wrap;
        }

        .stripe-header-left {
            display: flex;
            flex-direction: column;
            gap: 6px;
            padding: 4px 0 4px 16px;
            border-left: 4px solid var(--stripe-brand);
        }

        .stripe-breadcrumb {
            font-size: 11.5px;
            font-weight: 500;
            color: var(--stripe-text-muted);
            margin-bottom: 3px;
            display: inline-flex;
            align-items: center;
            gap: 6px;
            line-height: 1;
            letter-spacing: 0.01em;
        }
        .stripe-breadcrumb a {
            color: var(--stripe-text-secondary);
            text-decoration: none;
            transition: color 0.15s ease;
            display: inline-flex;
            align-items: center;
            gap: 4px;
        }
        .stripe-breadcrumb a:hover {
            color: var(--stripe-brand);
        }
        .stripe-bc-sep {
            font-size: 8px;
            color: #a3acb9;
            flex-shrink: 0;
        }
        .stripe-bc-current {
            color: var(--stripe-brand);
            font-weight: 600;
        }

        .stripe-heading {
            font-size: 22px;
            font-weight: 700;
            color: var(--stripe-text-primary);
            letter-spacing: -0.025em;
            margin: 0;
            line-height: 1.3;
            display: inline-flex;
            align-items: center;
            gap: 12px;
        }

        .stripe-heading-icon {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            width: 34px;
            height: 34px;
            border-radius: 8px;
            background-color: var(--stripe-brand-soft);
            color: var(--stripe-brand);
            border: 1px solid #bfdbfe;
            font-size: 15px;
            flex-shrink: 0;
            line-height: 1;
        }

        .stripe-heading-icon i {
            display: inline-block;
            line-height: 1;
        }

        .stripe-heading-text {
            display: inline-block;
            line-height: 1.25;
        }

        .stripe-subheading {
            font-size: 13px;
            color: var(--stripe-text-secondary);
            margin: 0;
            line-height: 1.45;
            font-weight: 400;
        }

        .stripe-header-actions {
            display: flex;
            align-items: center;
            gap: 8px;
            flex-wrap: wrap;
        }

        /* ── Action Buttons ── */
        .btn-stripe-primary {
            background-color: var(--stripe-brand);
            color: #ffffff;
            border: 1px solid var(--stripe-brand);
            border-radius: var(--stripe-radius-pill);
            padding: 0 16px;
            height: 36px;
            font-size: 12.5px;
            font-weight: 600;
            display: inline-flex;
            align-items: center;
            gap: 6px;
            text-decoration: none;
            cursor: pointer;
            box-shadow: 0 1px 3px rgba(37, 99, 235, 0.25);
            transition: all 0.15s ease;
            white-space: nowrap;
        }
        .btn-stripe-primary:hover {
            background-color: var(--stripe-brand-hover);
            border-color: var(--stripe-brand-hover);
            color: #ffffff;
            transform: translateY(-1px);
            box-shadow: 0 3px 6px rgba(37, 99, 235, 0.35);
        }

        .btn-stripe-secondary {
            background-color: #ffffff;
            color: var(--stripe-text-primary);
            border: 1px solid var(--stripe-border);
            border-radius: var(--stripe-radius-pill);
            padding: 0 14px;
            height: 36px;
            font-size: 12.5px;
            font-weight: 500;
            display: inline-flex;
            align-items: center;
            gap: 6px;
            text-decoration: none;
            cursor: pointer;
            box-shadow: var(--stripe-shadow-sm);
            transition: all 0.15s ease;
            white-space: nowrap;
        }
        .btn-stripe-secondary:hover {
            background-color: #fafbfc;
            border-color: #cbd5e1;
            color: var(--stripe-text-primary);
            transform: translateY(-1px);
        }

        /* ── Stripe Financial Metric KPI Cards ── */
        .stripe-kpi-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(220px, 1fr));
            gap: 16px;
            margin-bottom: 24px;
        }

        .stripe-kpi-card {
            background: var(--stripe-card);
            border: 1px solid var(--stripe-border);
            border-radius: var(--stripe-radius-md);
            padding: 18px 22px;
            box-shadow: var(--stripe-shadow-sm);
            display: flex;
            flex-direction: column;
            justify-content: space-between;
            transition: transform 0.15s ease, box-shadow 0.15s ease;
            position: relative;
        }
        .stripe-kpi-card:hover {
            transform: translateY(-1px);
            box-shadow: var(--stripe-shadow-md);
        }

        .stripe-kpi-header {
            display: flex;
            justify-content: space-between;
            align-items: center;
            margin-bottom: 6px;
        }

        .stripe-kpi-title {
            font-size: 11px;
            font-weight: 700;
            text-transform: uppercase;
            letter-spacing: 0.05em;
            color: var(--stripe-text-muted);
        }

        .stripe-kpi-icon {
            font-size: 13px;
            color: var(--stripe-text-muted);
        }

        .stripe-kpi-amount {
            font-size: 26px;
            font-weight: 700;
            letter-spacing: -0.025em;
            color: var(--stripe-text-primary);
            line-height: 1.15;
            margin: 2px 0 4px 0;
        }

        .stripe-kpi-subtext {
            font-size: 12px;
            color: var(--stripe-text-secondary);
            display: flex;
            align-items: center;
            gap: 5px;
        }

        /* ── Sticky Filter & Query Parameters Control Panel ── */
        .stripe-filter-card {
            background: var(--stripe-card);
            border: 1px solid var(--stripe-border);
            border-radius: var(--stripe-radius-md);
            padding: 16px 22px;
            box-shadow: 0 4px 14px -2px rgba(15, 23, 42, 0.08), 0 1px 3px rgba(0, 0, 0, 0.04);
            margin-bottom: 24px;
            position: sticky;
            top: 0;
            z-index: 100;
        }

        .stripe-filter-header {
            display: flex;
            justify-content: space-between;
            align-items: center;
            margin-bottom: 14px;
            padding-bottom: 10px;
            border-bottom: 1px solid #edf2f7;
        }

        .stripe-filter-heading {
            font-size: 12px;
            font-weight: 700;
            text-transform: uppercase;
            letter-spacing: 0.04em;
            color: var(--stripe-text-secondary);
            display: flex;
            align-items: center;
            gap: 6px;
        }

        .stripe-ctrl-label {
            font-size: 11.5px;
            font-weight: 600;
            color: var(--stripe-text-secondary);
            margin-bottom: 5px;
            display: block;
        }

        /* Pill Select Inputs */
        .stripe-pill-select {
            width: 100%;
            height: 36px;
            background-color: #ffffff;
            border: 1px solid var(--stripe-border);
            border-radius: var(--stripe-radius-pill);
            padding: 0 32px 0 14px;
            font-size: 12.5px;
            font-weight: 500;
            color: var(--stripe-text-primary);
            font-family: inherit;
            transition: all 0.15s ease;
            box-shadow: inset 0 1px 2px rgba(0, 0, 0, 0.02);
            -webkit-appearance: none;
            appearance: none;
            outline: none;
            background-image: url("data:image/svg+xml;charset=UTF-8,%3csvg xmlns='http://www.w3.org/2000/svg' viewBox='0 0 24 24' fill='none' stroke='%234f566b' stroke-width='2' stroke-linecap='round' stroke-linejoin='round'%3e%3cpolyline points='6 9 12 15 18 9'%3e%3c/polyline%3e%3c/svg%3e");
            background-repeat: no-repeat;
            background-position: right 12px center;
            background-size: 12px;
            cursor: pointer;
        }

        .stripe-pill-select:focus {
            border-color: var(--stripe-brand);
            box-shadow: 0 0 0 3px rgba(37, 99, 235, 0.15);
        }

        .stripe-search-wrap {
            position: relative;
        }
        .stripe-search-icon {
            position: absolute;
            left: 14px;
            top: 50%;
            transform: translateY(-50%);
            color: var(--stripe-text-muted);
            font-size: 12px;
            pointer-events: none;
        }
        .stripe-search-input {
            width: 100%;
            height: 36px;
            background-color: #ffffff;
            border: 1px solid var(--stripe-border);
            border-radius: var(--stripe-radius-pill);
            padding: 0 32px 0 34px;
            font-size: 12.5px;
            font-weight: 500;
            color: var(--stripe-text-primary);
            outline: none;
            transition: all 0.15s ease;
            box-shadow: inset 0 1px 2px rgba(0, 0, 0, 0.02);
        }
        .stripe-search-clear {
            position: absolute;
            right: 12px;
            top: 50%;
            transform: translateY(-50%);
            color: #94a3b8;
            text-decoration: none;
            font-size: 13px;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            line-height: 1;
        }
        .stripe-search-clear:hover {
            color: #ef4444;
        }
        .stripe-search-input:focus {
            border-color: var(--stripe-brand);
            box-shadow: 0 0 0 3px rgba(37, 99, 235, 0.15);
        }

        /* Pill Active Filter Badges */
        .stripe-pill-tray {
            display: flex;
            flex-wrap: wrap;
            gap: 6px;
            align-items: center;
            margin-top: 14px;
            padding-top: 12px;
            border-top: 1px dashed #e2e8f0;
        }

        .stripe-filter-tag {
            display: inline-flex;
            align-items: center;
            gap: 5px;
            background: var(--stripe-brand-soft);
            color: var(--stripe-brand);
            border: 1px solid #bfdbfe;
            padding: 3px 10px;
            border-radius: 16px;
            font-size: 12px;
            font-weight: 600;
        }
        .stripe-tag-close {
            color: #3b82f6;
            text-decoration: none;
            font-size: 13px;
            line-height: 1;
            margin-left: 2px;
        }
        .stripe-tag-close:hover {
            color: var(--stripe-brand-hover);
        }

        /* ── Stripe Data Table Card ── */
        .stripe-table-card {
            background: var(--stripe-card);
            border: 1px solid var(--stripe-border);
            border-radius: var(--stripe-radius-md);
            box-shadow: var(--stripe-shadow-sm);
            margin-bottom: 30px;
            width: 100%;
        }

        .stripe-table-header {
            padding: 16px 22px;
            border-bottom: 1px solid var(--stripe-border);
            display: flex;
            justify-content: space-between;
            align-items: center;
            flex-wrap: wrap;
            gap: 12px;
            background: #ffffff;
            border-top-left-radius: var(--stripe-radius-md);
            border-top-right-radius: var(--stripe-radius-md);
        }

        .stripe-table-title {
            font-size: 14px;
            font-weight: 700;
            color: var(--stripe-text-primary);
            display: flex;
            align-items: center;
            gap: 8px;
        }

        .stripe-counter-pill {
            background: var(--stripe-brand-soft);
            color: var(--stripe-brand);
            font-size: 11.5px;
            font-weight: 700;
            padding: 2px 9px;
            border-radius: 12px;
        }

        .table-responsive {
            width: 100%;
            overflow-x: auto !important;
            -webkit-overflow-scrolling: touch;
        }

        .stripe-table {
            width: 100%;
            margin-bottom: 0;
            border-collapse: separate;
            border-spacing: 0;
            font-size: 13px;
        }

        .stripe-table thead th {
            background-color: #fafbfc;
            color: var(--stripe-text-muted);
            font-weight: 600;
            font-size: 11px;
            text-transform: uppercase;
            letter-spacing: 0.05em;
            padding: 12px 18px;
            border-bottom: 1px solid var(--stripe-border);
            white-space: nowrap;
            vertical-align: middle;
            position: sticky;
            top: 0;
            z-index: 5;
            box-shadow: 0 1px 2px rgba(0, 0, 0, 0.03);
        }

        .stripe-table tbody td {
            padding: 13px 18px;
            border-bottom: 1px solid #edf2f7;
            color: var(--stripe-text-primary);
            vertical-align: middle;
            transition: background-color 0.15s ease;
        }

        .stripe-table tbody tr {
            transition: background-color 0.15s ease;
        }
        .stripe-table tbody tr:hover td {
            background-color: #f7f9fc;
        }

        .stripe-table tfoot td {
            padding: 14px 18px;
            background: #fafbfc;
            border-top: 1px solid var(--stripe-border);
            font-weight: 700;
        }

        /* Stripe Category & Supplier Badges */
        .stripe-cat-badge {
            background-color: #eff6ff;
            color: #1d4ed8;
            border: 1px solid #dbeafe;
            font-weight: 600;
            font-size: 11.5px;
            padding: 3px 8px;
            border-radius: 6px;
            display: inline-flex;
            align-items: center;
            gap: 5px;
            white-space: nowrap;
        }

        .stripe-branch-badge {
            background-color: #ffffff;
            color: var(--stripe-text-secondary);
            font-weight: 600;
            font-size: 11px;
            padding: 2px 7px;
            border-radius: 5px;
            border: 1px solid var(--stripe-border);
            white-space: nowrap;
        }

        .stripe-vendor-badge {
            background-color: #f8fafc;
            color: var(--stripe-text-primary);
            font-weight: 500;
            font-size: 12px;
            padding: 2px 7px;
            border-radius: 5px;
            border: 1px solid var(--stripe-border);
            display: inline-block;
            max-width: 180px;
            overflow: hidden;
            text-overflow: ellipsis;
            white-space: nowrap;
        }

        .stripe-tag-badge {
            font-size: 12px;
            font-weight: 600;
            color: var(--stripe-text-primary);
            white-space: nowrap;
        }

        .stripe-qty-badge {
            background: #f1f3f6;
            color: var(--stripe-text-primary);
            font-weight: 600;
            font-size: 12px;
            padding: 2px 8px;
            border-radius: 12px;
        }

        .stripe-btn-view {
            padding: 4px 10px;
            border-radius: var(--stripe-radius-pill);
            border: 1px solid var(--stripe-border);
            background: #ffffff;
            color: var(--stripe-text-secondary);
            font-size: 12px;
            font-weight: 600;
            cursor: pointer;
            transition: all 0.15s ease;
            text-decoration: none;
            display: inline-flex;
            align-items: center;
            gap: 4px;
        }
        .stripe-btn-view:hover {
            background-color: var(--stripe-brand-soft);
            border-color: #bfdbfe;
            color: var(--stripe-brand);
        }

        /* ── Book-Style Pagination & Navigation ── */
        .stripe-pagination-bar {
            display: flex;
            justify-content: space-between;
            align-items: center;
            padding: 14px 22px;
            background: #ffffff;
            border-top: 1px solid var(--stripe-border);
            flex-wrap: wrap;
            gap: 14px;
            font-size: 13px;
            color: var(--stripe-text-secondary);
        }

        .stripe-page-btn {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            min-width: 32px;
            height: 32px;
            padding: 0 10px;
            border-radius: 8px;
            border: 1px solid var(--stripe-border);
            color: var(--stripe-text-primary);
            text-decoration: none;
            font-weight: 600;
            font-size: 12.5px;
            background: #ffffff;
            transition: all 0.15s ease;
        }
        .stripe-page-btn:hover {
            background-color: var(--stripe-brand-soft);
            border-color: #bfdbfe;
            color: var(--stripe-brand);
        }
        .stripe-page-btn.active {
            background-color: var(--stripe-brand);
            border-color: var(--stripe-brand);
            color: #ffffff;
            font-weight: 700;
            box-shadow: 0 2px 4px rgba(37, 99, 235, 0.25);
        }
        .stripe-page-btn.disabled {
            color: var(--stripe-text-muted);
            background: #f8fafc;
            border-color: #e2e8f0;
            cursor: not-allowed;
            pointer-events: none;
            opacity: 0.6;
        }

        .stripe-perpage-pill {
            display: inline-flex;
            align-items: center;
            padding: 4px 10px;
            border-radius: 20px;
            border: 1px solid var(--stripe-border);
            background: #ffffff;
            color: var(--stripe-text-secondary);
            font-size: 12px;
            font-weight: 600;
            text-decoration: none;
            transition: all 0.15s ease;
            line-height: 1.2;
        }
        .stripe-perpage-pill:hover {
            background: #f1f5f9;
            color: var(--stripe-text-primary);
            border-color: #cbd5e1;
        }
        .stripe-perpage-pill.active {
            background: var(--stripe-brand-soft);
            color: var(--stripe-brand);
            border-color: #bfdbfe;
            font-weight: 700;
        }

        .stripe-page-jump-input {
            width: 48px;
            height: 30px;
            padding: 0 4px;
            text-align: center;
            font-size: 12.5px;
            font-weight: 600;
            border: 1px solid var(--stripe-border);
            border-radius: 6px;
            outline: none;
            background: #ffffff;
            color: var(--stripe-text-primary);
            transition: border-color 0.15s;
        }
        .stripe-page-jump-input:focus {
            border-color: var(--stripe-brand);
            box-shadow: 0 0 0 2px rgba(37, 99, 235, 0.15);
        }

        /* ── Stripe Modal Sheet ── */
        .modal-stripe .modal-content {
            border-radius: 12px;
            border: 1px solid var(--stripe-border);
            box-shadow: 0 20px 40px rgba(0, 0, 0, 0.12);
            background: #ffffff;
            overflow: hidden;
        }

        .modal-stripe .modal-header {
            padding: 18px 24px;
            border-bottom: 1px solid var(--stripe-border);
            background: #ffffff;
            align-items: center;
        }

        .modal-stripe .modal-title {
            font-size: 15px;
            font-weight: 700;
            color: var(--stripe-text-primary);
            display: flex;
            align-items: center;
            gap: 8px;
        }

        .modal-stripe .modal-body {
            padding: 24px;
            background: var(--stripe-canvas);
        }

        .stripe-detail-box {
            background: #ffffff;
            border: 1px solid var(--stripe-border);
            border-radius: 8px;
            padding: 16px 18px;
            height: 100%;
        }

        .stripe-detail-heading {
            font-size: 11px;
            font-weight: 700;
            text-transform: uppercase;
            letter-spacing: 0.05em;
            color: var(--stripe-text-muted);
            margin-bottom: 12px;
            display: flex;
            align-items: center;
            gap: 6px;
            border-bottom: 1px solid #f0f3f7;
            padding-bottom: 6px;
        }

        .stripe-detail-row {
            display: flex;
            justify-content: space-between;
            padding: 6px 0;
            font-size: 12.5px;
            border-bottom: 1px solid #f8f9fa;
        }
        .stripe-detail-row:last-child {
            border-bottom: none;
        }
        .stripe-detail-label {
            color: var(--stripe-text-secondary);
        }
        .stripe-detail-value {
            color: var(--stripe-text-primary);
            font-weight: 600;
            text-align: right;
        }

        /* Print Media Styles */
        @media print {
            .sidebar-column, #mainSidebar, .no-print, .btn-stripe-primary, .btn-stripe-secondary, .stripe-filter-card, .stripe-pagination-bar {
                display: none !important;
            }
            .stripe-viewport {
                padding: 0 !important;
                height: auto !important;
                overflow: visible !important;
            }
            body {
                background: #ffffff !important;
                color: #000000 !important;
                font-size: 9pt;
            }
            .stripe-table-card {
                border: 1px solid #ddd !important;
                box-shadow: none !important;
            }
            .stripe-table thead th {
                background: #f8f9fa !important;
                color: #000000 !important;
            }
        }
        /* A shared horizontal/vertical scroll container keeps headings visible. */
        .purchase-ledger-scroll{max-height:65vh;overflow:auto!important;position:relative;isolation:isolate;scrollbar-width:thin}
        .purchase-ledger-scroll .stripe-table{border-collapse:separate;border-spacing:0}
        .purchase-ledger-scroll .stripe-table thead th{position:sticky;top:0;z-index:6;background:#193454;color:#fff;border-bottom:1px solid #35557e;box-shadow:0 2px 0 #d3dfed}
        .purchase-ledger-scroll .stripe-table thead th+th{border-left:1px solid #35557e}
        @media print{.purchase-ledger-scroll{max-height:none!important;overflow:visible!important}.purchase-ledger-scroll .stripe-table thead th{position:static}}
        /* Compact purchase overview and query controls. */
        .stripe-viewport .stripe-header-bar{padding:10px 0 12px;margin-bottom:12px;gap:10px}
        .stripe-viewport .stripe-breadcrumb{font-size:10px;margin-bottom:5px}
        .stripe-viewport .stripe-heading{font-size:18px;gap:8px;margin-bottom:4px}
        .stripe-viewport .stripe-heading-text{font-size:18px}
        .stripe-viewport .stripe-heading-icon{width:28px;height:28px;border-radius:6px}
        .stripe-viewport .stripe-heading-icon i{font-size:13px}
        .stripe-viewport .stripe-subheading{font-size:11px;line-height:1.4;margin-bottom:0}
        .stripe-viewport .stripe-header-actions{gap:7px}
        .stripe-viewport :is(.btn-stripe-primary,.btn-stripe-secondary){padding:6px 10px;font-size:11px;min-height:30px}
        .stripe-viewport .stripe-kpi-grid{gap:10px;margin-bottom:12px;grid-template-columns:repeat(4,minmax(0,1fr))}
        .stripe-viewport .stripe-kpi-card{padding:10px 13px;border-radius:7px}
        .stripe-viewport .stripe-kpi-header{margin-bottom:4px}
        .stripe-viewport .stripe-kpi-title{font-size:9px;letter-spacing:.02em}
        .stripe-viewport .stripe-kpi-amount{font-size:20px;margin:1px 0 3px}
        .stripe-viewport .stripe-kpi-amount>span{font-size:11px!important}
        .stripe-viewport .stripe-kpi-subtext{font-size:10px;gap:4px}
        .stripe-viewport .stripe-filter-card{padding:10px 14px;margin-bottom:12px;border-radius:7px}
        .stripe-viewport .stripe-filter-header{margin-bottom:8px;padding-bottom:6px}
        .stripe-viewport .stripe-filter-heading{font-size:10px}
        .stripe-viewport .stripe-ctrl-label{font-size:10px;margin-bottom:3px}
        .stripe-viewport :is(.stripe-pill-select,.stripe-search-input){height:30px;font-size:11px}
        @media(max-width:767px){.stripe-viewport .stripe-kpi-grid{grid-template-columns:repeat(2,minmax(0,1fr))}}
    </style>
</head>
<body>
<div class="container-fluid p-0">
<div class="row g-0">

    <!-- Global App Sidebar -->
    <?php include 'sidebar.php'; ?>

    <!-- Main Workspace -->
    <div class="col-md-9 col-lg-10 p-0 stripe-viewport">
        
        <!-- 1. Stripe Dashboard Header -->
        <div class="stripe-header-bar">
            <div class="stripe-header-left">
                <div class="stripe-breadcrumb">
                    <a href="dashboard.php"><i class="fas fa-house me-1"></i> Dashboard</a>
                    <i class="fas fa-chevron-right stripe-bc-sep"></i>
                    <a href="stock_in.php">Inventory</a>
                    <i class="fas fa-chevron-right stripe-bc-sep"></i>
                    <span class="stripe-bc-current">Purchases &amp; Spend</span>
                </div>
                <h1 class="stripe-heading">
                    <span class="stripe-heading-icon">
                        <i class="fas fa-file-invoice-dollar"></i>
                    </span>
                    <span class="stripe-heading-text">Purchase History &amp; Procurement</span>
                </h1>
            </div>
            
            <div class="stripe-header-actions no-print">
                <a href="purchase_history.php?export=csv<?= !empty($_SERVER['QUERY_STRING']) ? '&' . htmlspecialchars($_SERVER['QUERY_STRING']) : '' ?>" class="btn-stripe-secondary" title="Export to CSV">
                    <i class="fas fa-file-excel" style="color: #00875a;"></i> Export CSV
                </a>
                <button type="button" onclick="window.print()" class="btn-stripe-secondary" title="Print Sheet">
                    <i class="fas fa-print"></i> Print
                </button>
                <?php if ($is_admin): ?>
                <a class="btn-stripe-secondary" href="purchase_history.php?<?= htmlspecialchars(http_build_query(array_merge($_GET, ['history_view' => $show_deleted ? 'active' : 'deleted', 'page' => 1]))) ?>" title="<?= $show_deleted ? 'Active History' : 'Deleted History' ?>">
                    <i class="fas <?= $show_deleted ? 'fa-undo' : 'fa-trash-alt' ?>"></i> <?= $show_deleted ? 'Active History' : 'Deleted History' ?>
                </a>
                <?php endif; ?>
            </div>
        </div>

        <?php foreach(['purchase_history_message'=>'success','purchase_history_error'=>'danger'] as $flash=>$level):if(!empty($_SESSION[$flash])):?>
        <div class="alert alert-<?=$level?> py-2 small" role="status"><?=htmlspecialchars($_SESSION[$flash])?></div>
        <?php unset($_SESSION[$flash]);endif;endforeach;?>
        <?php if ($show_deleted): ?><div class="mb-2 no-print"><span class="small text-muted">Deleted purchase history — restore any record below.</span></div><?php endif; ?>
        <!-- 3. Stripe Pill-Shaped Filter Control Panel -->
        <div class="stripe-filter-card no-print">
            <div class="stripe-filter-header">
                <div class="stripe-filter-heading">
                    <i class="fas fa-sliders" style="color: var(--stripe-brand);"></i>
                    <span>Filter & Query Parameters</span>
                    <?php if ($active_filters_count > 0): ?>
                        <span class="stripe-counter-pill ms-1">
                            <?= $active_filters_count ?> Active
                        </span>
                    <?php endif; ?>
                </div>
                <?php if ($active_filters_count > 0): ?>
                    <a href="purchase_history.php" class="text-danger text-decoration-none fw-semibold" style="font-size: 12px;">
                        <i class="fas fa-rotate-left me-1"></i> Reset Filters
                    </a>
                <?php endif; ?>
            </div>

            <form method="GET" action="purchase_history.php" class="stripe-filter-form">
                <?php if ($per_page_param !== '10'): ?>
                    <input type="hidden" name="per_page" value="<?= htmlspecialchars($per_page_param) ?>">
                <?php endif; ?>
                <?php if ($show_deleted): ?>
                    <input type="hidden" name="history_view" value="deleted">
                <?php endif; ?>
                <div class="row g-2 align-items-end">
                    <!-- Keyword Search -->
                    <div class="col-12 col-md-4 col-lg-3">
                        <label class="stripe-ctrl-label"><i class="fas fa-search me-1"></i>Search</label>
                        <div class="stripe-search-wrap">
                            <i class="fas fa-search stripe-search-icon"></i>
                            <input type="text" name="search" class="stripe-search-input" placeholder="Tag, serial, product, vendor, user, req#..." value="<?= htmlspecialchars($search_query) ?>" autocomplete="off">
                            <?php if ($search_query !== ''): ?>
                                <a href="<?= 'purchase_history.php?' . http_build_query(array_merge($_GET, ['search' => '', 'page' => 1])) ?>" class="stripe-search-clear" title="Clear search">
                                    <i class="fas fa-times-circle"></i>
                                </a>
                            <?php endif; ?>
                        </div>
                    </div>

                    <!-- Category Filter -->
                    <div class="col-6 col-md-2 col-lg-2">
                        <label class="stripe-ctrl-label"><i class="fas fa-box me-1"></i>Category</label>
                        <select name="filter_category" class="stripe-pill-select" onchange="this.form.submit()">
                            <option value="">All Categories</option>
                            <?php foreach ($available_categories as $cat): ?>
                                <option value="<?= htmlspecialchars($cat) ?>" <?= strtolower($filter_category) === strtolower($cat) ? 'selected' : '' ?>>
                                    <?= htmlspecialchars($cat) ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>

                    <!-- Vendor Filter -->
                    <div class="col-6 col-md-2 col-lg-2">
                        <label class="stripe-ctrl-label"><i class="fas fa-handshake me-1"></i>Supplier / Vendor</label>
                        <select name="filter_vendor" class="stripe-pill-select" onchange="this.form.submit()">
                            <option value="">All Suppliers (<?= count($available_vendors) ?>)</option>
                            <?php foreach ($available_vendors as $v): ?>
                                <option value="<?= htmlspecialchars($v) ?>" <?= $filter_vendor === $v ? 'selected' : '' ?>>
                                    <?= htmlspecialchars($v) ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>

                    <!-- Branch Filter (Admin Only) -->
                    <?php if ($is_super_admin): ?>
                    <div class="col-6 col-md-2 col-lg-1">
                        <label class="stripe-ctrl-label"><i class="fas fa-building me-1"></i>Branch</label>
                        <select name="filter_company" class="stripe-pill-select" onchange="this.form.submit()">
                            <option value="">All Branches</option>
                            <?php foreach ($all_companies as $cmp): ?>
                                <option value="<?= $cmp ?>" <?= $filter_company === $cmp ? 'selected' : '' ?>>
                                    <?= $cmp ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <?php else: ?>
                    <div class="col-6 col-md-2 col-lg-1">
                        <label class="stripe-ctrl-label"><i class="fas fa-building me-1"></i>Branch</label>
                        <input type="text" class="stripe-pill-select" value="<?= htmlspecialchars($user_branch) ?>" readonly style="background:#f8fafc; color:#8898aa;">
                    </div>
                    <?php endif; ?>

                    <!-- From Date Filter -->
                    <div class="col-6 col-md-2 col-lg-2">
                        <label class="stripe-ctrl-label"><i class="far fa-calendar-alt me-1"></i>From Date</label>
                        <input type="text" id="filter_start_date" name="filter_start_date" class="stripe-pill-select date-picker" placeholder="YYYY-MM-DD" value="<?= htmlspecialchars($filter_start_date) ?>" autocomplete="off">
                    </div>

                    <!-- To Date Filter & Submit Actions -->
                    <div class="col-6 col-md-2 col-lg-2">
                        <label class="stripe-ctrl-label"><i class="far fa-calendar-alt me-1"></i>To Date</label>
                        <div class="d-flex gap-1">
                            <input type="text" id="filter_end_date" name="filter_end_date" class="stripe-pill-select date-picker flex-grow-1" placeholder="YYYY-MM-DD" value="<?= htmlspecialchars($filter_end_date) ?>" autocomplete="off">
                            <button type="submit" class="btn-stripe-primary px-2 d-inline-flex align-items-center justify-content-center" style="height: 30px; min-width: 32px;" title="Search & Filter">
                                <i class="fas fa-search"></i>
                            </button>
                            <?php if ($active_filters_count > 0): ?>
                                <a href="purchase_history.php<?= $show_deleted ? '?history_view=deleted' : '' ?>" class="btn-stripe-secondary px-2 d-inline-flex align-items-center justify-content-center" style="height: 30px; min-width: 30px;" title="Reset All Filters">
                                    <i class="fas fa-rotate-left text-danger" style="font-size: 11px;"></i>
                                </a>
                            <?php endif; ?>
                        </div>
                    </div>
                </div>
            </form>

            <!-- Active Filters Chip Tray -->
            <?php if ($active_filters_count > 0): ?>
                <div class="stripe-pill-tray">
                    <span style="font-size: 12px; color: var(--stripe-text-secondary); font-weight: 500;">Filtered by:</span>
                    <?php if (!empty($filter_start_date) || !empty($filter_end_date)): ?>
                        <span class="stripe-filter-tag">
                            <i class="far fa-calendar-alt me-1"></i>
                            Date: <?= htmlspecialchars($filter_start_date ?: 'Start') ?> to <?= htmlspecialchars($filter_end_date ?: 'Present') ?>
                            <a href="<?= 'purchase_history.php?' . http_build_query(array_merge($_GET, ['filter_start_date' => '', 'filter_end_date' => '', 'filter_year' => '', 'filter_month' => '', 'page' => 1])) ?>" class="stripe-tag-close">&times;</a>
                        </span>
                    <?php endif; ?>
                    <?php if (!empty($filter_category)): ?>
                        <span class="stripe-filter-tag">
                            Category: <?= htmlspecialchars($filter_category) ?>
                            <a href="<?= 'purchase_history.php?' . http_build_query(array_merge($_GET, ['filter_category' => '', 'page' => 1])) ?>" class="stripe-tag-close">&times;</a>
                        </span>
                    <?php endif; ?>
                    <?php if (!empty($filter_vendor)): ?>
                        <span class="stripe-filter-tag">
                            Supplier: <?= htmlspecialchars($filter_vendor) ?>
                            <a href="<?= 'purchase_history.php?' . http_build_query(array_merge($_GET, ['filter_vendor' => '', 'page' => 1])) ?>" class="stripe-tag-close">&times;</a>
                        </span>
                    <?php endif; ?>
                    <?php if (!empty($filter_company) && $is_super_admin): ?>
                        <span class="stripe-filter-tag">
                            Branch: <?= htmlspecialchars($filter_company) ?>
                            <a href="<?= 'purchase_history.php?' . http_build_query(array_merge($_GET, ['filter_company' => '', 'page' => 1])) ?>" class="stripe-tag-close">&times;</a>
                        </span>
                    <?php endif; ?>
                    <?php if ($search_query !== ''): ?>
                        <span class="stripe-filter-tag">
                            "<?= htmlspecialchars($search_query) ?>"
                            <a href="<?= 'purchase_history.php?' . http_build_query(array_merge($_GET, ['search' => '', 'page' => 1])) ?>" class="stripe-tag-close">&times;</a>
                        </span>
                    <?php endif; ?>
                    <a href="purchase_history.php" class="text-decoration-none fw-semibold ms-2" style="color: var(--stripe-brand); font-size: 12px;">Clear All</a>
                </div>
            <?php endif; ?>
        </div>

        <!-- 4. Stripe Financial Data Table Card -->
        <div class="stripe-table-card">
            <div class="stripe-table-header">
                <div class="d-flex align-items-center gap-3 flex-wrap">
                    <div class="stripe-table-title">
                        <i class="fas fa-list-ul" style="color: var(--stripe-brand);"></i>
                        <span>Financial Procurement Ledger</span>
                        <span class="stripe-counter-pill font-mono"><?= number_format($total_records) ?> entries</span>
                    </div>

                    <!-- Per Page Switcher -->
                    <div class="d-flex align-items-center gap-1 ms-md-2" style="font-size: 12px;">
                        <span class="text-muted fw-semibold">Show:</span>
                        <a href="<?= 'purchase_history.php?' . http_build_query(array_merge($_GET, ['per_page' => '10', 'page' => 1])) ?>" class="stripe-perpage-pill <?= $per_page === 10 && $per_page_param !== 'all' ? 'active' : '' ?>">10</a>
                        <a href="<?= 'purchase_history.php?' . http_build_query(array_merge($_GET, ['per_page' => '25', 'page' => 1])) ?>" class="stripe-perpage-pill <?= $per_page === 25 ? 'active' : '' ?>">25</a>
                        <a href="<?= 'purchase_history.php?' . http_build_query(array_merge($_GET, ['per_page' => '50', 'page' => 1])) ?>" class="stripe-perpage-pill <?= $per_page === 50 ? 'active' : '' ?>">50</a>
                        <a href="<?= 'purchase_history.php?' . http_build_query(array_merge($_GET, ['per_page' => '100', 'page' => 1])) ?>" class="stripe-perpage-pill <?= $per_page === 100 ? 'active' : '' ?>">100</a>
                        <a href="<?= 'purchase_history.php?' . http_build_query(array_merge($_GET, ['per_page' => '250', 'page' => 1])) ?>" class="stripe-perpage-pill <?= $per_page === 250 ? 'active' : '' ?>">250</a>
                        <a href="<?= 'purchase_history.php?' . http_build_query(array_merge($_GET, ['per_page' => 'all', 'page' => 1])) ?>" class="stripe-perpage-pill <?= $per_page_param === 'all' ? 'active' : '' ?>">All (<?= number_format($total_records) ?>)</a>
                    </div>
                </div>

                <!-- Top Book-Style Mini Pager (Quick Flip) -->
                <?php if ($total_pages > 1 && $per_page_param !== 'all'): ?>
                    <div class="d-flex align-items-center gap-2 no-print flex-wrap">
                        <span class="text-muted fw-medium font-mono" style="font-size: 12px;">
                            Page <strong class="text-dark"><?= $page ?></strong> of <strong class="text-dark"><?= $total_pages ?></strong>
                        </span>
                        <div class="d-flex align-items-center gap-1">
                            <?php if ($page > 1): ?>
                                <a href="<?= 'purchase_history.php?' . http_build_query(array_merge($_GET, ['page' => 1])) ?>" class="stripe-page-btn py-0 px-2" style="height: 28px; font-size: 11px;" title="First Page">
                                    <i class="fas fa-angles-left"></i>
                                </a>
                                <a href="<?= 'purchase_history.php?' . http_build_query(array_merge($_GET, ['page' => $page - 1])) ?>" class="stripe-page-btn py-0 px-2" style="height: 28px; font-size: 11px;" title="Previous Page">
                                    <i class="fas fa-chevron-left"></i> Prev
                                </a>
                            <?php else: ?>
                                <span class="stripe-page-btn disabled py-0 px-2" style="height: 28px; font-size: 11px;"><i class="fas fa-angles-left"></i></span>
                                <span class="stripe-page-btn disabled py-0 px-2" style="height: 28px; font-size: 11px;"><i class="fas fa-chevron-left"></i> Prev</span>
                            <?php endif; ?>

                            <?php if ($page < $total_pages): ?>
                                <a href="<?= 'purchase_history.php?' . http_build_query(array_merge($_GET, ['page' => $page + 1])) ?>" class="stripe-page-btn py-0 px-2" style="height: 28px; font-size: 11px;" title="Next Page">
                                    Next <i class="fas fa-chevron-right"></i>
                                </a>
                                <a href="<?= 'purchase_history.php?' . http_build_query(array_merge($_GET, ['page' => $total_pages])) ?>" class="stripe-page-btn py-0 px-2" style="height: 28px; font-size: 11px;" title="Last Page">
                                    <i class="fas fa-angles-right"></i>
                                </a>
                            <?php else: ?>
                                <span class="stripe-page-btn disabled py-0 px-2" style="height: 28px; font-size: 11px;">Next <i class="fas fa-chevron-right"></i></span>
                                <span class="stripe-page-btn disabled py-0 px-2" style="height: 28px; font-size: 11px;"><i class="fas fa-angles-right"></i></span>
                            <?php endif; ?>
                        </div>
                    </div>
                <?php endif; ?>
            </div>

            <div class="table-responsive purchase-ledger-scroll" tabindex="0" role="region" aria-label="Purchase records">
                <table class="stripe-table">
                    <thead>
                        <tr>
                            <th width="3%">#</th>
                            <th width="9%">Purchase Date</th>
                            <th width="17%">Product & Model</th>
                            <th width="11%">Category</th>
                            <th width="6%">Branch</th>
                            <th width="11%">Asset Tag</th>
                            <th width="11%">Requisition No.</th>
                            <th width="12%">Supplier / Vendor</th>
                            <th width="4%" class="text-center">Qty</th>
                            <th width="8%" class="text-end">Unit Price</th>
                            <th width="9%" class="text-end">Total Amount</th>
                            <th width="5%" class="text-center no-print">Actions</th>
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
                                <td class="font-mono text-muted" style="font-size: 12px;"><?= $sl++ ?></td>
                                <td class="font-mono whitespace-nowrap" style="color: var(--stripe-text-primary); font-weight: 500;">
                                    <?= !empty($p['purchase_date']) && $p['purchase_date'] !== '0000-00-00' ? date('d M Y', strtotime($p['purchase_date'])) : '<span class="text-muted">—</span>' ?>
                                </td>
                                <td>
                                    <div style="font-weight: 600; color: var(--stripe-text-primary);">
                                        <?= htmlspecialchars($p['product_name'] ?? 'Asset #' . $p['raw_id']) ?>
                                        <?php if (!empty($p['doc_count']) && (int)$p['doc_count'] > 0): ?>
                                            <span class="badge bg-light text-secondary ms-1 border" title="<?= (int)$p['doc_count'] ?> Attached Document(s)">
                                                <i class="fas fa-paperclip text-primary" style="font-size: 10px;"></i> <?= (int)$p['doc_count'] ?>
                                            </span>
                                        <?php endif; ?>
                                    </div>
                                    <?php if (!empty($p['brand_model'])): ?>
                                        <div style="font-size: 12px; color: var(--stripe-text-secondary); margin-top: 1px;">
                                            <?= htmlspecialchars($p['brand_model']) ?>
                                        </div>
                                    <?php endif; ?>
                                </td>
                                <td>
                                    <span class="stripe-cat-badge">
                                        <i class="fas <?= $cat_icon ?>"></i>
                                        <?= htmlspecialchars($cat_label) ?>
                                    </span>
                                </td>
                                <td>
                                    <span class="stripe-branch-badge font-mono">
                                        <?= htmlspecialchars($p['company_code'] ?: 'HO') ?>
                                    </span>
                                </td>
                                <td>
                                    <?php if (!empty($p['asset_tag'])): ?>
                                        <div class="d-inline-flex align-items-center gap-1">
                                            <span class="stripe-tag-badge font-mono">
                                                <?= htmlspecialchars($p['asset_tag']) ?>
                                            </span>
                                            <a href="product_journey.php?search=<?= urlencode($p['asset_tag']) ?>" class="btn btn-sm btn-outline-info py-0 px-1 border-0" title="Track Full Journey" style="font-size: 11px;">
                                                <i class="fas fa-route"></i>
                                            </a>
                                        </div>
                                    <?php elseif (!empty($p['serial_no'])): ?>
                                        <div class="d-inline-flex align-items-center gap-1">
                                            <span class="font-mono text-muted" style="font-size: 12px;">
                                                S/N: <?= htmlspecialchars($p['serial_no']) ?>
                                            </span>
                                            <a href="product_journey.php?search=<?= urlencode($p['serial_no']) ?>" class="btn btn-sm btn-outline-info py-0 px-1 border-0" title="Track Full Journey" style="font-size: 11px;">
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
                                            <span class="badge bg-light text-primary border font-mono" style="font-size: 11px; padding: 3px 6px; font-weight: 600;" title="Requisition Number">
                                                <i class="fas fa-file-invoice text-primary me-1" style="font-size: 10px;"></i><?= htmlspecialchars($p['requisition_id']) ?>
                                            </span>
                                            <a href="print_product_req.php?req_id=<?= urlencode($p['requisition_id']) ?>" target="_blank" class="btn btn-sm btn-outline-primary py-0 px-1 border-0" title="View Requisition Document" style="font-size: 11px;">
                                                <i class="fas fa-arrow-up-right-from-square"></i>
                                            </a>
                                        </div>
                                    <?php else: ?>
                                        <span class="text-muted">—</span>
                                    <?php endif; ?>
                                </td>
                                <td>
                                    <?php if (!empty($p['purchase_from'])): ?>
                                        <span class="stripe-vendor-badge" title="<?= htmlspecialchars($p['purchase_from']) ?>">
                                             <?= htmlspecialchars($p['purchase_from']) ?>
                                        </span>
                                    <?php else: ?>
                                        <span class="text-muted fst-italic" style="font-size: 12px;">Unspecified</span>
                                    <?php endif; ?>
                                </td>
                                <td class="text-center font-mono">
                                    <span class="stripe-qty-badge"><?= (int)($p['quantity'] ?? 1) ?></span>
                                </td>
                                <td class="text-end font-mono" style="color: var(--stripe-text-secondary);">
                                    <?php if ($unit_pr > 0): ?>
                                        ৳ <?= number_format($unit_pr, 2) ?>
                                    <?php else: ?>
                                        <span class="text-muted fst-italic">—</span>
                                    <?php endif; ?>
                                </td>
                                <td class="text-end font-mono" style="font-weight: 700; color: var(--stripe-text-primary);">
                                    <?php if ($tot_co > 0): ?>
                                        ৳ <?= number_format($tot_co, 2) ?>
                                    <?php else: ?>
                                        <span class="text-muted fst-italic" style="font-weight: normal;">—</span>
                                    <?php endif; ?>
                                </td>
                                <td class="text-center no-print">
                                    <button type="button" class="stripe-btn-view btn-view-purchase-details" 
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
                                    <?php if($is_admin):?>
                                    <form method="post" class="mt-1" onsubmit="return confirm('<?=$show_deleted?'Restore this purchase history record?':'Delete this purchase history record? Stock and device records will stay unchanged.'?>')">
                                      <input type="hidden" name="csrf" value="<?=htmlspecialchars($_SESSION['purchase_history_csrf'],ENT_QUOTES)?>">
                                      <input type="hidden" name="source_type" value="<?=htmlspecialchars($p['src_type'],ENT_QUOTES)?>">
                                      <input type="hidden" name="source_id" value="<?=(int)$p['raw_id']?>">
                                      <button type="submit" name="history_action" value="<?=$show_deleted?'restore':'delete'?>" class="btn btn-sm <?=$show_deleted?'btn-outline-primary':'btn-outline-danger'?>" style="font-size:10px;padding:3px 6px"><i class="fas <?=$show_deleted?'fa-undo':'fa-trash-alt'?>" aria-hidden="true"></i> <?=$show_deleted?'Restore':'Delete'?></button>
                                    </form>
                                    <?php endif;?>
                                </td>
                            </tr>
                            <?php endforeach; ?>
                        <?php else: ?>
                            <tr>
                                <td colspan="12" class="text-center py-5">
                                    <div class="text-muted mb-2" style="font-size: 2.2rem; opacity: 0.5;">
                                        <i class="fas fa-inbox"></i>
                                    </div>
                                    <div class="fw-bold fs-6" style="color: var(--stripe-text-primary);">No Procurement Entries Found</div>
                                    <div class="text-muted" style="font-size: 12.5px;">Try broadening your search or resetting active filters.</div>
                                </td>
                            </tr>
                        <?php endif; ?>
                    </tbody>
                    <?php if (!empty($purchases)): ?>
                    <tfoot>
                        <tr>
                            <td colspan="8" class="text-end text-uppercase" style="font-size: 11px; letter-spacing: 0.05em; color: var(--stripe-text-muted);">Total Filtered Procurement:</td>
                            <td class="text-center font-mono"><span class="stripe-qty-badge"><?= number_format($total_quantity) ?></span></td>
                            <td class="text-end text-muted font-mono" style="font-size: 12px;">
                                <?= $avg_unit_price > 0 ? 'Avg: ৳' . number_format($avg_unit_price, 2) : '—' ?>
                            </td>
                            <td class="text-end font-mono" style="font-weight: 800; color: var(--stripe-brand); font-size: 14px;">
                                ৳ <?= number_format($total_spend, 2) ?>
                            </td>
                            <td class="no-print"></td>
                        </tr>
                    </tfoot>
                    <?php endif; ?>
                </table>
            </div>

            <!-- Complete Book-Style Pagination & Page Number Module -->
            <?php if ($total_pages > 1 && $per_page_param !== 'all'): ?>
                <div class="stripe-pagination-bar no-print">
                    <!-- Left: Showing records summary -->
                    <div class="d-flex align-items-center gap-2">
                        <i class="fas fa-book-open text-primary"></i>
                        <span>
                            Showing entries <strong class="font-mono text-dark"><?= $offset + 1 ?></strong> to <strong class="font-mono text-dark"><?= min($total_records, $offset + count($purchases)) ?></strong> of <strong class="font-mono text-dark"><?= number_format($total_records) ?></strong>
                        </span>
                    </div>

                    <!-- Center: Full Book Page Numbers (1, 2, 3, 4, 5... X) -->
                    <div class="d-flex align-items-center gap-1 flex-wrap">
                        <!-- First Page -->
                        <?php if ($page > 1): ?>
                            <a href="<?= 'purchase_history.php?' . http_build_query(array_merge($_GET, ['page' => 1])) ?>" class="stripe-page-btn" title="First Page (Page 1)">
                                <i class="fas fa-angles-left"></i>
                            </a>
                            <a href="<?= 'purchase_history.php?' . http_build_query(array_merge($_GET, ['page' => $page - 1])) ?>" class="stripe-page-btn" title="Previous Page">
                                <i class="fas fa-chevron-left me-1"></i> Prev
                            </a>
                        <?php else: ?>
                            <span class="stripe-page-btn disabled" title="First Page"><i class="fas fa-angles-left"></i></span>
                            <span class="stripe-page-btn disabled"><i class="fas fa-chevron-left me-1"></i> Prev</span>
                        <?php endif; ?>

                        <!-- Numbered Pages with Smart Book Sliding Window -->
                        <?php 
                        $window_size = 3;
                        $start_p = max(1, $page - $window_size);
                        $end_p = min($total_pages, $page + $window_size);

                        if ($start_p > 1) {
                            echo '<a href="purchase_history.php?' . http_build_query(array_merge($_GET, ['page' => 1])) . '" class="stripe-page-btn font-mono" title="Page 1">1</a>';
                            if ($start_p > 2) {
                                echo '<span class="px-1 text-muted fw-bold">…</span>';
                            }
                        }

                        for ($i = $start_p; $i <= $end_p; $i++) {
                            $active = ($i === $page) ? 'active' : '';
                            echo '<a href="purchase_history.php?' . http_build_query(array_merge($_GET, ['page' => $i])) . '" class="stripe-page-btn font-mono ' . $active . '" title="Page ' . $i . '">' . $i . '</a>';
                        }

                        if ($end_p < $total_pages) {
                            if ($end_p < $total_pages - 1) {
                                echo '<span class="px-1 text-muted fw-bold">…</span>';
                            }
                            echo '<a href="purchase_history.php?' . http_build_query(array_merge($_GET, ['page' => $total_pages])) . '" class="stripe-page-btn font-mono" title="Page ' . $total_pages . '">' . $total_pages . '</a>';
                        }
                        ?>

                        <!-- Next Page -->
                        <?php if ($page < $total_pages): ?>
                            <a href="<?= 'purchase_history.php?' . http_build_query(array_merge($_GET, ['page' => $page + 1])) ?>" class="stripe-page-btn" title="Next Page">
                                Next <i class="fas fa-chevron-right ms-1"></i>
                            </a>
                            <a href="<?= 'purchase_history.php?' . http_build_query(array_merge($_GET, ['page' => $total_pages])) ?>" class="stripe-page-btn" title="Last Page (Page <?= $total_pages ?>)">
                                <i class="fas fa-angles-right"></i>
                            </a>
                        <?php else: ?>
                            <span class="stripe-page-btn disabled">Next <i class="fas fa-chevron-right ms-1"></i></span>
                            <span class="stripe-page-btn disabled" title="Last Page"><i class="fas fa-angles-right"></i></span>
                        <?php endif; ?>
                    </div>

                    <!-- Right: Quick Jump to Page Box -->
                    <form method="GET" action="purchase_history.php" class="d-flex align-items-center gap-2 m-0">
                        <?php foreach ($_GET as $k => $v): if ($k !== 'page'): ?>
                            <input type="hidden" name="<?= htmlspecialchars($k) ?>" value="<?= htmlspecialchars($v) ?>">
                        <?php endif; endforeach; ?>
                        <span class="text-muted small fw-semibold">Go to page:</span>
                        <input type="number" name="page" min="1" max="<?= $total_pages ?>" value="<?= $page ?>" class="stripe-page-jump-input font-mono" title="Type page number and press enter">
                        <button type="submit" class="btn btn-sm btn-primary py-1 px-2 fw-semibold" style="height: 30px; font-size: 11.5px; border-radius: 6px;">Go</button>
                    </form>
                </div>
            <?php elseif ($per_page_param === 'all' && $total_records > 0): ?>
                <div class="stripe-pagination-bar no-print text-center justify-content-center">
                    <span class="text-muted">
                        <i class="fas fa-check-circle text-success me-1"></i> Showing all <strong class="text-dark font-mono"><?= number_format($total_records) ?></strong> procurement ledger entries simultaneously.
                    </span>
                </div>
            <?php endif; ?>
        </div>

    </div>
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
