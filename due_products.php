<?php
// due_products.php
$dueLiveRequest=(($_SERVER['REQUEST_METHOD']??'GET')==='GET'&&($_GET['action']??'')==='live');
if($dueLiveRequest)define('INVENTORY_DUE_LIVE_READ',true);
header('Cache-Control: no-store, private');
// Dedicated Enterprise Due Product Tracking & Management Ledger
require_once __DIR__ . '/config.php';
require_once __DIR__ . '/requisition_receiving_helper.php';
require_once __DIR__.'/requisition_documents_helper.php';
require_once __DIR__.'/due_receipt_entries_helper.php';

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

if (!isset($_SESSION['logged_in']) || !$_SESSION['logged_in']) {
    require_once __DIR__ . '/login_required.php';
    inventory_login_required();
}

if(!$dueLiveRequest)ensure_requisition_receiving_schema($pdo);
require_once __DIR__.'/requisition_invoice_helper.php';
if(!$dueLiveRequest)ensure_requisition_invoice_schema($pdo);
if(!$dueLiveRequest)ensure_service_requisition_schema($pdo);
$_SESSION['requisition_invoice_csrf']??=bin2hex(random_bytes(32));
if(empty($_SESSION['due_receive_csrf']))$_SESSION['due_receive_csrf']=bin2hex(random_bytes(32));

if (isset($_GET['action']) && $_GET['action'] === 'get_service_receive_data') {
    header('Content-Type: application/json; charset=utf-8'); header('Cache-Control: no-store');
    try {
        if (!inventory_can_manage_module($pdo,'receiving')) throw new RuntimeException('Administrator access required.');
        $request = get_service_requisition($pdo,trim((string)($_GET['req_id']??'')));
        $selected = null;
        foreach ($request['items'] as $item) if ((int)$item['id']===(int)($_GET['item_id']??0)) $selected=$item;
        if (!$selected) throw new InvalidArgumentException('Service item not found.');
        echo json_encode(['success'=>true,'item'=>$selected,'requisition_id'=>$request['requisition_id'],
            'due_qty'=>max(0,(int)$selected['quantity']-(int)$selected['received_qty']),
            'submission_token'=>bin2hex(random_bytes(32))],JSON_HEX_TAG|JSON_HEX_AMP);
    } catch (Throwable $error) {
        http_response_code(422); echo json_encode(['success'=>false,'message'=>$error instanceof PDOException?'Could not load this service item.':$error->getMessage()]);
    }
    exit;
}

if (($_SERVER['REQUEST_METHOD']??'')==='POST' && ($_POST['action']??'')==='receive_service') {
    header('Content-Type: application/json; charset=utf-8');
    $uploaded=[];
    try {
        if (!hash_equals($_SESSION['due_receive_csrf'],(string)($_POST['csrf']??''))) throw new RuntimeException('Session expired. Reload before receiving.');
        $quantity=isset($_POST['quantity'])?filter_var($_POST['quantity'],FILTER_VALIDATE_INT):null;
        if ($quantity===false) throw new InvalidArgumentException('Enter a whole receiving quantity.');
        $result=receive_service_product($pdo,trim((string)($_POST['requisition_id']??'')),(int)($_POST['service_item_id']??0),$quantity,
            (string)($_POST['submission_token']??''),static function()use(&$uploaded){
                $upload=$_FILES['gate_pass']??[];
                if(count(requisition_document_files($upload))!==1)throw new InvalidArgumentException('Upload one signed gate pass.');
                $uploaded=store_requisition_receipt_documents($upload,[],[],[]);
                return $uploaded;
            });
        echo json_encode(['success'=>true,'message'=>'Service return received. Signed gate pass saved.','receipt_id'=>$result['id']]);
    } catch (Throwable $error) {
        foreach($uploaded as $document){
            if(!service_gate_pass_is_referenced($pdo,$document['payment_slip_path']))@unlink(__DIR__.'/'.$document['payment_slip_path']);
        }
        http_response_code(422);echo json_encode(['success'=>false,'message'=>$error instanceof PDOException?'Could not receive this service item. Please try again.':$error->getMessage()]);
    }
    exit;
}

// --------------------------------------------------------------------
// 0A. AJAX: GET REQUISITION RECEIVING DATA
// --------------------------------------------------------------------
if (isset($_GET['action']) && $_GET['action'] === 'get_req_receive_data') {
    header('Content-Type: application/json');
    $req_id = trim($_GET['req_id'] ?? '');
    $data = get_product_requisition_receiving_data($pdo, $req_id);
    if ($data) {
        $parent = $data['requisition'];
        foreach($data['items'] as &$specItem){$specItem['resolved_category']=requisition_spec_category($pdo,$specItem);$specItem['spec_fields']=asset_spec_fields($specItem['resolved_category']);}unset($specItem);
        $items = $data['items'];
        $req_company = !empty($parent['company_name']) ? $parent['company_name'] : (!empty($items[0]['company_name']) ? $items[0]['company_name'] : 'HO');
        if (function_exists('check_company_access') && !check_company_access($req_company)) {
            echo json_encode(['status' => 'error', 'message' => 'Unauthorized: You do not have permission to access requisitions belonging to ' . htmlspecialchars($req_company) . '.']);
            exit;
        }
        $data['invoices']=get_requisition_invoices($pdo,$req_id);
        $data['invoice_csrf']=$_SESSION['requisition_invoice_csrf'];
        echo json_encode(['status' => 'success', 'data' => $data]);
    } else {
        echo json_encode(['status' => 'error', 'message' => 'Requisition not found or has no product items.']);
    }
    exit;
}

// --------------------------------------------------------------------
// 0B. POST: PROCESS RECEIVING TRANSACTION DIRECTLY
// --------------------------------------------------------------------
if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST' && isset($_POST['action']) && $_POST['action'] === 'process_receive') {
    $is_sa_post = is_super_admin();
    $user_comp_post = get_user_company();
    $req_id = trim($_POST['requisition_id'] ?? '');
    $recv_qtys = $_POST['receiving_now'] ?? [];
    $target_company = $is_sa_post ? trim($_POST['company_code'] ?? 'HO') : $user_comp_post;

    $receive_ajax=strpos($_SERVER['HTTP_ACCEPT']??'','application/json')!==false;
    if(!inventory_can_manage_module($pdo,'receiving')||!hash_equals($_SESSION['due_receive_csrf'],(string)($_POST['csrf']??''))){http_response_code(403);if($receive_ajax){header('Content-Type: application/json');echo json_encode(['success'=>false,'message'=>'Access denied or session expired. Refresh and try again.']);}else echo 'Access denied or session expired.';exit;}
    $metadata=['payment_documents'=>[]];
    try {
        $request=get_product_requisition_receiving_data($pdo,$req_id);
        if(!$request||!check_company_access($request['requisition']['company_name']?:'HO'))throw new RuntimeException('Requisition unavailable or access denied.');
        $item_id=(int)($_POST['requisition_item_id']??0);$selected_item=null;
        foreach($request['items'] as $item)if((int)$item['id']===$item_id){$selected_item=$item;break;}
        if(!$selected_item)throw new InvalidArgumentException('Requisition item not found.');
        $due=max(0,(int)($selected_item['requested_qty']?:$selected_item['quantity'])-(int)$selected_item['received_qty']);
        foreach($request['items'] as &$specItem){$specItem['resolved_category']=requisition_spec_category($pdo,$specItem);}unset($specItem);
        $entry_data=build_due_product_receipts($_POST['entries']??[],$request['items'],$item_id,$_FILES['entry_documents']??[],get_factory_names(),fn($company)=>check_company_access($company),get_requisition_invoices($pdo,$req_id));
        $recv_qtys=$entry_data['receiving_now'];$metadata=$entry_data['metadata'];
        $metadata['payment_documents']=store_requisition_receipt_documents([],$entry_data['vendor_files'],$metadata['vendor_lines'],$recv_qtys);
        if($metadata['payment_documents'])$metadata=array_merge($metadata,$metadata['payment_documents'][0]);
        $pdo->beginTransaction();
        foreach(array_keys($recv_qtys) as $receivingItem)prepare_due_requisition_invoices($pdo,$req_id,(int)$receivingItem,$metadata);
        $res = process_requisition_partial_receiving($pdo, $req_id, $recv_qtys, $metadata);
        $pdo->commit();
        if($receive_ajax){header('Content-Type: application/json');echo json_encode(['success'=>true,'message'=>$res['message']]);exit;}
        $_SESSION['flash_success'] = $res['message'];
    } catch (Throwable $e) {
        if($pdo->inTransaction())$pdo->rollBack();
        cleanup_unlinked_receipt_documents($pdo,$metadata['payment_documents']);
        if($receive_ajax){http_response_code(422);header('Content-Type: application/json');echo json_encode(['success'=>false,'message'=>$e->getMessage()]);exit;}
        $_SESSION['flash_error'] = "Failed to process receipt: " . $e->getMessage();
    }

    $redirect_params = $_GET;
    unset($redirect_params['action'], $redirect_params['req_id']);
    $url = 'due_products.php' . (!empty($redirect_params) ? '?' . http_build_query($redirect_params) : '');
    header("Location: " . $url);
    exit;
}

// --------------------------------------------------------------------
// 1. DATA EXTRACTION & METRICS
// --------------------------------------------------------------------
$flash_success = $_SESSION['flash_success'] ?? '';
$flash_error = $_SESSION['flash_error'] ?? '';
if(!$dueLiveRequest)unset($_SESSION['flash_success'], $_SESSION['flash_error']);

$is_super_admin = is_super_admin();
$is_admin       = inventory_can_manage_module($pdo,'receiving');
$user_company   = get_user_company();

$q = trim($_GET['q'] ?? '');
$category = trim($_GET['category'] ?? 'all');

// Strict Company Isolation (RBAC): non-super-admins are strictly locked to their session company
if (!$is_super_admin) {
    $company = !empty($user_company) ? $user_company : 'HO';
} else {
    $company = trim($_GET['company'] ?? 'all');
}

// Read all displayed totals and rows from one consistent database snapshot.
$ownsDueSnapshot=!$pdo->inTransaction();
if($ownsDueSnapshot){$pdo->exec('SET TRANSACTION ISOLATION LEVEL REPEATABLE READ');$pdo->beginTransaction();}
// Company Scoped metrics (Super Admin sees all, restricted users see only their company)
$system_metrics = get_system_due_metrics($pdo, $company==='all'?null:$company);

// Unfiltered due items scoped by RBAC
$all_unfiltered_due = get_all_due_requisition_items($pdo, [], $is_super_admin ? null : $company);

$category_counts = ['all' => 0];
$company_counts = ['all' => count($all_unfiltered_due)];

foreach ($all_unfiltered_due as $d_it) {
    $cat_k = $d_it['category_meta']['key'] ?? 'others';
    if($company==='all'||$d_it['company_code']===$company){$category_counts['all']++;$category_counts[$cat_k] = ($category_counts[$cat_k] ?? 0) + 1;}

    $cmp = $d_it['company_code'] ?? 'HO';
    $company_counts[$cmp] = ($company_counts[$cmp] ?? 0) + 1;
}

// Filtered list according to current request
$filters = [
    'q' => $q,
    'category' => $category,
    'company' => $company
];
$due_items = get_all_due_requisition_items($pdo, $filters, $is_super_admin ? null : $company);

// Pagination
$per_page = isset($_GET['per_page']) ? max(5, min(100, (int)$_GET['per_page'])) : 10;
$page = isset($_GET['page']) ? max(1, (int)$_GET['page']) : 1;
$total_records = count($due_items);
$total_pages = max(1, (int)ceil($total_records / $per_page));
if ($page > $total_pages) $page = $total_pages;
$offset = ($page - 1) * $per_page;
$paged_items = array_slice($due_items, $offset, $per_page);

// Filtered subset totals
$filtered_due_qty_sum = array_sum(array_column($due_items, 'due_qty'));
$filtered_req_qty_sum = array_sum(array_column($due_items, 'requested_qty'));
$filtered_recv_qty_sum = array_sum(array_column($due_items, 'received_qty'));

if($ownsDueSnapshot)$pdo->commit();
if($dueLiveRequest)header('X-Due-Snapshot: 1');
// Helper for generating stateful URLs
function build_due_url($params = []) {
    $current = $_GET;
    unset($current['action'], $current['req_id']);
    $merged = array_merge($current, $params);
    if (isset($merged['category']) && $merged['category'] === 'all') unset($merged['category']);
    if (isset($merged['company']) && $merged['company'] === 'all') unset($merged['company']);
    if (empty($merged['q'])) unset($merged['q']);
    if (isset($merged['page']) && $merged['page'] <= 1) unset($merged['page']);

    return 'due_products.php' . (!empty($merged) ? '?' . http_build_query($merged) : '');
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title>Due Product Tracking &amp; Management | IT Asset Management</title>
  
  <!-- Typography & Icons -->
  <link rel="preconnect" href="https://fonts.googleapis.com">
  <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
  <link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700;800&display=swap" rel="stylesheet">
  <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.7.2/css/all.min.css">
  
  <!-- Layout Stylesheet -->
  <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0-alpha3/dist/css/bootstrap.min.css" rel="stylesheet">
  <link rel="stylesheet" href="css/due-tracking.css">
  <link rel="stylesheet" href="css/due_products_page.css?v=20261116-6">
  
  <!-- Vanilla JS Engine -->
  <script src="js/due_invoice_manager.js?v=20261116-9" defer></script>
  <script src="js/due-tracking.js?v=20261119-3" defer></script>
  <script src="js/receive_window.js?v=20261116-8" defer></script>
  <script src="js/service_receiving.js?v=20261112-1" defer></script>
  <script src="js/due_live.js?v=20261116-1" defer></script>

<link rel="stylesheet" href="css/due_receiving_entries.css?v=20261119-2">
<link rel="stylesheet" href="css/receive_window.css?v=20261116-8">
</head>
<body>
<div class="container-fluid p-0">
<div class="row g-0">
  <!-- SIDEBAR -->
  <?php include 'sidebar.php'; ?>

  <!-- MAIN CONTENT AREA -->
  <div class="col-md-9 col-lg-10 p-0" style="height: 100vh; overflow-y: auto; background-color: var(--bg-page);">
  <main class="due-app-container">

    <!-- 1. PAGE HEADER -->
    <header class="due-header">
      <div class="due-header-info">
        <span class="due-page-eyebrow">RECEIVING WORKSPACE</span>
        <div class="due-title-row">
          <h1 class="due-title">Requisition Due Items</h1>
          <span class="due-badge-live">
            <span class="due-badge-pulse-dot"></span> <span id="dueLiveStatus" role="status" aria-live="polite">Live · updates every 10s</span>
          </span>
        </div>
        <p class="due-subtitle">Receive purchased products and service returns against your requisitions.</p>
      </div>

      <div class="due-header-actions">
        <a href="requisition_history.php" class="due-btn due-btn-secondary">
          <i class="fas fa-history"></i> Requisition history
        </a>
        <a href="stock_in.php" class="due-btn due-btn-primary">
          <i class="fas fa-box-open"></i> Stock In
        </a>
      </div>
    </header>

    <!-- Flash Notifications -->
    <?php if (!empty($flash_success)): ?>
      <div class="alert alert-success alert-dismissible fade show d-flex align-items-center mb-3" role="alert" style="font-size: 13px; border-radius: 8px;">
        <i class="fas fa-check-circle me-2 fs-6"></i>
        <div><?= $flash_success ?></div>
        <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
      </div>
    <?php endif; ?>
    <?php if (!empty($flash_error)): ?>
      <div class="alert alert-danger alert-dismissible fade show d-flex align-items-center mb-3" role="alert" style="font-size: 13px; border-radius: 8px;">
        <i class="fas fa-exclamation-circle me-2 fs-6"></i>
        <div><?= htmlspecialchars($flash_error) ?></div>
        <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
      </div>
    <?php endif; ?>

    <!-- 2. DARK SUMMARY PANEL (#1c2733) -->
    <?php
    $total_req_all = (int)$system_metrics['total_requested_qty'];
    $total_recv_all = (int)$system_metrics['total_received_qty'];
    $progress_pct = $total_req_all > 0 ? round(($total_recv_all / $total_req_all) * 100, 1) : 0;
    ?>
    <section class="due-summary-panel" aria-label="Fulfillment overview">
      <div class="due-summary-hero">
        <div class="due-hero-label">Fulfillment · all categories<?= $company!=='all'?' · '.htmlspecialchars($company):' · all companies' ?></div>
        <div class="due-hero-stat">
          <span class="due-hero-received"><?= number_format($total_recv_all) ?></span> of <?= number_format($total_req_all) ?> units received
          <span class="due-hero-pct"><?= $progress_pct ?>%</span>
        </div>
        <div class="due-progress-track" role="progressbar" aria-valuenow="<?= $progress_pct ?>" aria-valuemin="0" aria-valuemax="100" aria-label="Fulfillment percentage">
          <div class="due-progress-fill" style="width: <?= min(100, max(0, $progress_pct)) ?>%;"></div>
        </div>
      </div>

      <div class="due-summary-stats">
        <div class="due-stat-box">
          <div class="due-stat-val text-amber"><?= number_format($system_metrics['total_due_qty']) ?></div>
          <div class="due-stat-label">Units still due</div>
        </div>
        <div class="due-stat-box">
          <div class="due-stat-val"><?= number_format($system_metrics['total_due_items']) ?></div>
          <div class="due-stat-label">Line items waiting</div>
        </div>
        <div class="due-stat-box">
          <div class="due-stat-val"><?= number_format($system_metrics['total_due_requisitions']) ?></div>
          <div class="due-stat-label">Open requisitions</div>
        </div>
      </div>
    </section>

    <section class="due-filter-panel" aria-label="Filter due items">
    <!-- 3. CATEGORY PILL CHIPS -->
    <?php
    $cat_tabs = [
      'all' => ['label' => 'All due items', 'icon' => 'fas fa-layer-group'],
      'service' => ['label' => 'Service returns', 'icon' => 'fas fa-screwdriver-wrench'],
      'laptop' => ['label' => 'Laptop', 'icon' => 'fas fa-laptop'],
      'desktop' => ['label' => 'Desktop PC', 'icon' => 'fas fa-desktop'],
      'printer_scanner' => ['label' => 'Printer & scanner', 'icon' => 'fas fa-print'],
      'server' => ['label' => 'Server', 'icon' => 'fas fa-server'],
      'network' => ['label' => 'Network & CCTV', 'icon' => 'fas fa-network-wired'],
      'accessories' => ['label' => 'Accessories', 'icon' => 'fas fa-tools'],
      'others' => ['label' => 'General hardware', 'icon' => 'fas fa-box']
    ];
    ?>
    <nav class="due-chips-nav" aria-label="Filter items by category">
      <div class="due-chips-list">
        <?php foreach ($cat_tabs as $ck => $cinfo): 
            $cnt = $category_counts[$ck] ?? 0;
            $is_active = ($category === $ck);
            $tab_url = build_due_url(['category' => $ck, 'page' => 1]);
        ?>
          <a href="<?= htmlspecialchars($tab_url) ?>" 
             class="due-chip <?= $is_active ? 'is-active' : '' ?> <?= $cnt === 0 ? 'is-empty' : '' ?>">
            <i class="<?= $cinfo['icon'] ?>"></i>
            <span><?= htmlspecialchars($cinfo['label']) ?></span>
            <span class="due-chip-count"><?= number_format($cnt) ?></span>
          </a>
        <?php endforeach; ?>
      </div>
    </nav>

    <!-- 4. TOOLBAR -->
    <div class="due-toolbar">
      <form action="due_products.php" method="GET" class="due-toolbar-left" id="dueFilterForm">
        <?php if ($category !== 'all'): ?>
          <input type="hidden" name="category" value="<?= htmlspecialchars($category) ?>">
        <?php endif; ?>
        <?php if ($per_page !== 10): ?>
          <input type="hidden" name="per_page" value="<?= (int)$per_page ?>">
        <?php endif; ?>

        <!-- Search input with debounced instant filter & server submit on Enter -->
        <div class="due-search-wrapper">
          <i class="fas fa-search"></i>
          <input type="text" 
                 name="q" 
                 id="dueSearchInput" 
                 value="<?= htmlspecialchars($q) ?>" 
                 placeholder="Search requisition, item, user, ID..." 
                 class="due-search-input" 
                 autocomplete="off">
        </div>

        <!-- Company Select Filter -->
        <?php if ($is_super_admin): ?>
          <select name="company" id="companyFilterSelect" class="due-select" title="Filter by company">
            <option value="all" <?= $company === 'all' ? 'selected' : '' ?>>All companies (<?= count($all_unfiltered_due) ?>)</option>
            <?php foreach ($company_counts as $cmp_k => $cmp_c): if ($cmp_k === 'all') continue; ?>
              <option value="<?= htmlspecialchars($cmp_k) ?>" <?= $company === $cmp_k ? 'selected' : '' ?>>
                <?= htmlspecialchars($cmp_k) ?> (<?= $cmp_c ?>)
              </option>
            <?php endforeach; ?>
          </select>
        <?php else: ?>
          <span class="due-chip" style="pointer-events:none; background:#f1f5f9; border-color:#cbd5e1;">
            <i class="fas fa-building text-primary"></i> Company: <strong><?= htmlspecialchars($company) ?></strong>
          </span>
          <input type="hidden" name="company" value="<?= htmlspecialchars($company) ?>">
        <?php endif; ?>

        <?php if (!empty($q) || $category !== 'all' || $company !== 'all'): ?>
          <a href="due_products.php" class="due-btn-clear" title="Clear all active filters">
            <i class="fas fa-times"></i> Clear filters
          </a>
        <?php endif; ?>
      </form>

      <div class="due-toolbar-right">
        <!-- Per-Page Selector -->
        <select id="perPageSelect" class="due-select" title="Items per page">
          <option value="<?= htmlspecialchars(build_due_url(['per_page' => 10, 'page' => 1])) ?>" <?= $per_page == 10 ? 'selected' : '' ?>>10 / page</option>
          <option value="<?= htmlspecialchars(build_due_url(['per_page' => 20, 'page' => 1])) ?>" <?= $per_page == 20 ? 'selected' : '' ?>>20 / page</option>
          <option value="<?= htmlspecialchars(build_due_url(['per_page' => 50, 'page' => 1])) ?>" <?= $per_page == 50 ? 'selected' : '' ?>>50 / page</option>
        </select>
      </div>
    </div>

    </section>

    <!-- 5. MAIN DUE PRODUCTS ROW-BASED LIST CONTAINER -->
    <div class="due-list-container">
      <div class="due-list-header">
        <strong class="due-ledger-title">Pending products &amp; service returns</strong>
        <div class="due-showing-text">
          Showing <strong><?= $total_records > 0 ? ($offset + 1) : 0 ?></strong> - <strong><?= min($offset + $per_page, $total_records) ?></strong> of <strong><span id="dueVisibleCount"><?= $total_records ?></span></strong> due items 
          (Sum of due units on filter: <strong class="due-sum-badge"><?= number_format($filtered_due_qty_sum) ?></strong>)
        </div>
      </div>

      <?php if (empty($paged_items)): ?>
        <!-- Server-side Empty State -->
        <div class="due-empty-state">
          <i class="fas fa-box-open due-empty-icon"></i>
          <h3 class="due-empty-title">No due items match these filters</h3>
          <p class="due-empty-desc">Clear the search or pick another category.</p>
          <?php if (!empty($q) || $category !== 'all' || $company !== 'all'): ?>
            <a href="due_products.php" class="due-btn due-btn-secondary" style="margin-top:10px;">
              <i class="fas fa-undo me-1"></i> Reset filters
            </a>
          <?php endif; ?>
        </div>
      <?php else: ?>
        <div class="due-ledger-scroll" role="region" aria-label="Due items ledger" tabindex="0">
        <div class="due-column-headings"><span>Requisition</span><span>Required for</span><span>Product &amp; specification</span><span>Receiving progress</span><span>Actions</span></div>
        <div class="due-rows-wrapper" id="dueRowsWrapper">
          <?php foreach ($paged_items as $i => $item): 
              $cat_badge = $item['category_meta'];
              $req_qty = (int)$item['requested_qty'];
              $recv_qty = (int)$item['received_qty'];
              $due_qty = (int)$item['due_qty'];
              $item_pct = $req_qty > 0 ? min(100, max(0, round(($recv_qty / $req_qty) * 100))) : 0;
              $search_tokens = strtolower($item['requisition_id'] . ' ' . $item['beneficiary_name'] . ' ' . ($item['beneficiary_emp_id'] ?? '') . ' ' . ($item['beneficiary_dept'] ?? '') . ' ' . $item['item_name'] . ' ' . ($item['specification'] ?? '') . ' ' . $item['company_code']);
          ?>
            <article class="due-row-card" data-search-text="<?= htmlspecialchars($search_tokens) ?>">
              
              <!-- 1. Requisition block -->
              <div class="due-col-req">
                <a href="<?= $item['print_url'] ?>" target="_blank" class="due-req-link" title="View requisition document">
                  <i class="fas fa-file-lines"></i> <?= htmlspecialchars($item['requisition_id']) ?>
                </a>
                <span class="due-req-date">
                  <i class="far fa-calendar-alt me-1"></i><?= !empty($item['req_date']) ? date('M d, Y', strtotime($item['req_date'])) : 'N/A' ?>
                </span>
                <span class="due-branch-tag" title="Assigned branch / company">
                  <i class="fas fa-building me-1"></i><?= htmlspecialchars($item['company_code']) ?>
                </span>
              </div>

              <!-- 2. Requester block -->
              <div class="due-col-requester">
                <div class="due-requester-name">
                  <?= htmlspecialchars($item['beneficiary_name']) ?>
                </div>
                <div class="due-requester-meta">
                  <?php if (!empty($item['beneficiary_emp_id'])): ?>
                    <span class="due-emp-id-pill">ID: <?= htmlspecialchars($item['beneficiary_emp_id']) ?></span>
                  <?php endif; ?>
                  <?php if (!empty($item['beneficiary_designation']) && $item['beneficiary_designation'] !== 'N/A'): ?>
                    <span><?= htmlspecialchars($item['beneficiary_designation']) ?></span>
                  <?php endif; ?>
                  <?php if (!empty($item['beneficiary_dept']) && $item['beneficiary_dept'] !== 'N/A'): ?>
                    <div><?= htmlspecialchars($item['beneficiary_dept']) ?></div>
                  <?php endif; ?>
                </div>
              </div>

              <!-- 3. Product & Specs block -->
              <div class="due-col-product">
                <span class="due-cat-pill">
                  <i class="<?= $cat_badge['icon'] ?>"></i> <?= htmlspecialchars($item['category_name']) ?>
                </span>
                <div class="due-product-name">
                  <?= htmlspecialchars($item['item_name']) ?>
                </div>
                <?php if (!empty($item['specification'])): ?>
                  <div class="due-product-spec" title="<?= htmlspecialchars($item['specification']) ?>">
                    <?= htmlspecialchars($item['specification']) ?>
                  </div>
                <?php endif; ?>
              </div>

              <!-- 4. Quantity block -->
              <div class="due-col-qty">
                <div class="due-qty-progress-text">
                  <?= $recv_qty ?> of <?= $req_qty ?> received
                </div>
                <div class="due-qty-meter" role="progressbar" aria-valuenow="<?= $item_pct ?>" aria-valuemin="0" aria-valuemax="100">
                  <div class="due-qty-meter-fill" style="width: <?= $item_pct ?>%;"></div>
                </div>
                <div class="due-qty-remaining-text">
                  <i class="fas fa-exclamation-circle"></i> <?= $due_qty ?> due
                </div>
              </div>

              <!-- 5. Action block -->
              <div class="due-col-actions">
                <button type="button" 
                        class="due-btn-action-recv" 
                        data-action="<?= !empty($item['is_service']) ? 'open-service-receive' : 'open-receive' ?>"
                        data-req-id="<?= htmlspecialchars($item['requisition_id']) ?>"
                        data-item-id="<?= (int)$item['item_id'] ?>"
                        data-item-name="<?= htmlspecialchars($item['item_name']) ?>"
                        data-item-spec="<?= htmlspecialchars($item['specification'] ?? '') ?>"
                        data-due-qty="<?= $due_qty ?>"
                        data-req-qty="<?= $req_qty ?>"
                        data-recv-qty="<?= $recv_qty ?>"
                        data-beneficiary="<?= htmlspecialchars($item['beneficiary_name']) ?>"
                        data-emp-id="<?= htmlspecialchars($item['beneficiary_emp_id'] ?? '') ?>"
                        data-dept="<?= htmlspecialchars($item['beneficiary_dept'] ?? '') ?>"
                        data-company="<?= htmlspecialchars($item['company_code']) ?>"
                        title="Receive arriving quantity for this item">
                  <i class="fas fa-dolly"></i> Receive
                </button>
                <a href="<?= $item['print_url'] ?>" target="_blank" class="due-btn-action-print" title="Print requisition document">
                  <i class="fas fa-print"></i>
                </a>
              </div>

            </article>
          <?php endforeach; ?>

          <!-- Client-side instant filter empty state -->
          <div class="due-empty-state" id="dueClientEmptyState" style="display: none;">
            <i class="fas fa-filter due-empty-icon"></i>
            <h3 class="due-empty-title">No due items match these filters</h3>
            <p class="due-empty-desc">Clear the search or pick another category.</p>
          </div>
        </div>
        </div>
      <?php endif; ?>

      <!-- 6. PAGINATION BAR -->
      <?php if ($total_records > 0): ?>
        <div class="due-pagination-bar">
          <div class="due-page-info">
            Page <strong><?= $page ?></strong> of <strong><?= max(1, $total_pages) ?></strong>
          </div>

          <ul class="due-page-buttons">
            <li>
              <a class="due-page-link <?= $page <= 1 ? 'is-disabled' : '' ?>" 
                 href="<?= htmlspecialchars(build_due_url(['page' => 1])) ?>" 
                 title="First page">&laquo;</a>
            </li>
            <li>
              <a class="due-page-link <?= $page <= 1 ? 'is-disabled' : '' ?>" 
                 href="<?= htmlspecialchars(build_due_url(['page' => max(1, $page - 1)])) ?>" 
                 title="Previous page">&lsaquo;</a>
            </li>
            <?php 
              $start_p = max(1, $page - 2);
              $end_p = min($total_pages, $page + 2);
              if ($total_pages <= 1) {
                  $start_p = 1;
                  $end_p = 1;
              }
              for ($p = $start_p; $p <= $end_p; $p++):
            ?>
              <li>
                <a class="due-page-link <?= $p == $page ? 'is-current' : '' ?>" 
                   href="<?= htmlspecialchars(build_due_url(['page' => $p])) ?>"><?= $p ?></a>
              </li>
            <?php endfor; ?>
            <li>
              <a class="due-page-link <?= $page >= $total_pages ? 'is-disabled' : '' ?>" 
                 href="<?= htmlspecialchars(build_due_url(['page' => min($total_pages, $page + 1)])) ?>" 
                 title="Next page">&rsaquo;</a>
            </li>
            <li>
              <a class="due-page-link <?= $page >= $total_pages ? 'is-disabled' : '' ?>" 
                 href="<?= htmlspecialchars(build_due_url(['page' => $total_pages])) ?>" 
                 title="Last page">&raquo;</a>
            </li>
          </ul>
        </div>
      <?php endif; ?>
    </div>

  </main>
  </div>
</div>
</div>

<!-- ====================================================================== -->
<!-- 7. NATIVE <dialog> MODAL FOR QUICK / PARTIAL RECEIVING -->
<!-- ====================================================================== -->
<dialog id="receiveDialog" class="due-dialog due-receipt-dialog" aria-labelledby="dialogTitle">
  <form id="receiveDialogForm" method="POST" action="due_products.php" enctype="multipart/form-data">
    <input type="hidden" name="csrf" value="<?=htmlspecialchars($_SESSION['due_receive_csrf'],ENT_QUOTES)?>">
    <input type="hidden" name="action" value="process_receive">
    <input type="hidden" name="requisition_id" id="dialog_req_id">
    <input type="hidden" name="requisition_item_id" id="dialog_item_id">
    <div class="due-dialog-header"><div class="receive-window-heading"><span class="receive-window-mark" aria-hidden="true">↙</span><div><span class="receive-eyebrow">REQUISITION RECEIVING</span><h3 class="due-dialog-title" id="dialogTitle">Receive products</h3></div></div><div class="receive-window-actions"><span class="receive-resize-hint">Drag edges to resize</span><button type="button" class="receive-maximize" aria-label="Maximize popup" title="Maximize / restore">⛶</button><button type="button" class="due-dialog-close" aria-label="Close dialog">&times;</button></div></div>
    <div class="due-dialog-body">
      <section class="receive-context-bar"><div class="due-dialog-item-box"><span class="receive-context-label">RECEIVING FOR</span><div class="receive-product-title-row"><div id="dialog_item_title" class="due-dialog-item-title"></div><div id="dialog_item_progress"></div></div><div id="dialog_item_meta" class="due-dialog-item-meta"></div></div></section>
      <section class="receive-delivery-panel"><div class="receive-section-heading"><span class="receive-step-number">02</span><div><h4>Receive delivery</h4><p>Enter only the products in your hands today.</p></div></div>
      <fieldset id="receiveDeliveryFields">
      <div id="receiptEntries"></div>
      <button type="button" class="due-btn due-btn-secondary" id="addReceiptEntry"><i class="fas fa-plus" aria-hidden="true"></i> Add another delivery entry</button>
      <div class="receipt-totals"><p id="receiptEntryTotal" role="status"></p><div>Grand Total <strong id="receiptGrandTotal" aria-live="polite">0.00</strong></div></div>
      </fieldset>
      <p id="receiptEntryError" role="alert" hidden></p>
      </section>
    </div>
    <div class="due-dialog-footer"><button type="button" class="due-btn due-btn-secondary" id="dialogCancelBtn">Cancel</button><button type="submit" class="due-btn due-btn-primary" id="dialogConfirmBtn">Confirm &amp; Push to Stock-In</button></div>
  </form>
</dialog>
<dialog id="serviceReceiveDialog" class="due-dialog due-receipt-dialog" aria-labelledby="serviceReceiveTitle" style="max-width:560px">
  <form id="serviceReceiveForm" method="post" action="due_products.php" enctype="multipart/form-data">
    <input type="hidden" name="action" value="receive_service">
    <input type="hidden" name="csrf" value="<?=htmlspecialchars($_SESSION['due_receive_csrf'],ENT_QUOTES)?>">
    <input type="hidden" name="requisition_id"><input type="hidden" name="service_item_id"><input type="hidden" name="submission_token">
    <div class="due-dialog-header"><h3 class="due-dialog-title" id="serviceReceiveTitle">Receive Service Return</h3><button type="button" class="due-dialog-close" data-service-close aria-label="Close dialog">&times;</button></div>
    <div class="due-dialog-body">
      <div class="due-dialog-item-box"><strong id="serviceReceiveItem"></strong><div id="serviceReceiveMeta"></div></div>
      <p class="receipt-required-note">Upload the signed gate pass to confirm the device has returned from service.</p>
      <label class="receipt-entry-field" id="serviceReceiveQuantity">Units returned<input type="number" name="quantity" min="1" step="1" required></label>
      <label class="receipt-entry-field" style="margin-top:12px"><span>Signed Gate Pass <strong class="text-danger">*</strong></span><input type="file" name="gate_pass" required accept=".pdf,.jpg,.jpeg,.png,.webp"><small>PDF, JPG, PNG or WebP · Maximum 20 MB</small></label>
      <p id="serviceReceiveError" role="alert" hidden></p>
    </div>
    <div class="due-dialog-footer"><button type="button" class="due-btn due-btn-secondary" data-service-close>Cancel</button><button type="submit" class="due-btn due-btn-primary" id="serviceReceiveConfirm">Confirm Receive</button></div>
  </form>
</dialog>
<script>window.dueReceiptConfig=<?=json_encode(['companies'=>get_factory_names(),'restrictedCompany'=>$is_super_admin?null:$user_company,'today'=>date('Y-m-d')],JSON_HEX_TAG|JSON_HEX_AMP|JSON_HEX_APOS|JSON_HEX_QUOT)?>;</script>

<!-- Toast Container for instant notifications -->
<div id="dueToastContainer" class="due-toast-container" aria-live="polite"></div>

</body>
</html>
