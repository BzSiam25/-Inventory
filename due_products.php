<?php
// due_products.php
// Dedicated Enterprise Due Product Tracking & Management Ledger
require_once __DIR__ . '/config.php';
require_once __DIR__ . '/requisition_receiving_helper.php';

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

if (!isset($_SESSION['logged_in']) || !$_SESSION['logged_in']) {
    header("Location: login.php");
    exit;
}

ensure_requisition_receiving_schema($pdo);

// --------------------------------------------------------------------
// 0A. AJAX: GET REQUISITION RECEIVING DATA
// --------------------------------------------------------------------
if (isset($_GET['action']) && $_GET['action'] === 'get_req_receive_data') {
    header('Content-Type: application/json');
    $req_id = trim($_GET['req_id'] ?? '');
    $data = get_product_requisition_receiving_data($pdo, $req_id);
    if ($data) {
        $parent = $data['requisition'];
        $items = $data['items'];
        $req_company = !empty($parent['company_name']) ? $parent['company_name'] : (!empty($items[0]['company_name']) ? $items[0]['company_name'] : 'HO');
        if (function_exists('check_company_access') && !check_company_access($req_company)) {
            echo json_encode(['status' => 'error', 'message' => 'Unauthorized: You do not have permission to access requisitions belonging to ' . htmlspecialchars($req_company) . '.']);
            exit;
        }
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

    // Handle payment invoice file upload
    $invoice_path = '';
    if (!empty($_FILES['payment_invoice']['name']) && $_FILES['payment_invoice']['error'] === UPLOAD_ERR_OK) {
        $upload_dir = __DIR__ . '/uploads/receipts/';
        if (!is_dir($upload_dir)) {
            mkdir($upload_dir, 0755, true);
        }
        $original_name = basename($_FILES['payment_invoice']['name']);
        $ext = strtolower(pathinfo($original_name, PATHINFO_EXTENSION));
        $allowed_exts = ['pdf', 'jpg', 'jpeg', 'png', 'webp'];
        if (in_array($ext, $allowed_exts)) {
            $safe_name = 'inv_' . preg_replace('/[^a-z0-9]/i', '_', pathinfo($original_name, PATHINFO_FILENAME));
            $filename = $safe_name . '_' . date('Ymd_His') . '_' . substr(md5(uniqid()), 0, 6) . '.' . $ext;
            $dest = $upload_dir . $filename;
            if (move_uploaded_file($_FILES['payment_invoice']['tmp_name'], $dest)) {
                $invoice_path = 'uploads/receipts/' . $filename;
            }
        }
    }

    $metadata = [
        'challan_no' => trim($_POST['challan_no'] ?? ''),
        'sr_date' => trim($_POST['sr_date'] ?? date('Y-m-d')),
        'purchase_from' => trim($_POST['purchase_from'] ?? ''),
        'company_code' => $target_company,
        'comments' => trim($_POST['comments'] ?? ''),
        'unit_price' => $_POST['unit_price'] ?? [],
        'vendor_lines' => $_POST['vendor_lines'] ?? [],
        'payment_invoice' => $invoice_path
    ];

    try {
        $res = process_requisition_partial_receiving($pdo, $req_id, $recv_qtys, $metadata);
        $_SESSION['flash_success'] = $res['message'];
    } catch (Exception $e) {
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
unset($_SESSION['flash_success'], $_SESSION['flash_error']);

$is_super_admin = is_super_admin();
$is_admin       = is_company_admin() || $is_super_admin;
$user_company   = get_user_company();

$q = trim($_GET['q'] ?? '');
$category = trim($_GET['category'] ?? 'all');

// Strict Company Isolation (RBAC): non-super-admins are strictly locked to their session company
if (!$is_super_admin) {
    $company = !empty($user_company) ? $user_company : 'HO';
} else {
    $company = trim($_GET['company'] ?? 'all');
}

// Company Scoped metrics (Super Admin sees all, restricted users see only their company)
$system_metrics = get_system_due_metrics($pdo, $is_super_admin ? null : $company);

// Unfiltered due items scoped by RBAC
$all_unfiltered_due = get_all_due_requisition_items($pdo, [], $is_super_admin ? null : $company);

$category_counts = ['all' => count($all_unfiltered_due)];
$company_counts = ['all' => count($all_unfiltered_due)];

foreach ($all_unfiltered_due as $d_it) {
    $cat_k = $d_it['category_meta']['key'] ?? 'others';
    $category_counts[$cat_k] = ($category_counts[$cat_k] ?? 0) + 1;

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
  <link rel="stylesheet" href="css/due_products_page.css?v=20261028-2">
  
  <!-- Vanilla JS Engine -->
  <script src="js/due-tracking.js" defer></script>
<script src="js/requisition_vendor_receiving.js?v=20261028-4" defer></script>
<link rel="stylesheet" href="css/requisition_vendor_receiving.css?v=20261028-4">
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
        <div class="due-title-row">
          <h1 class="due-title">Requisition Due Items</h1>
          <span class="due-badge-live">
            <span class="due-badge-pulse-dot"></span> Live pending ledger
          </span>
        </div>
        <p class="due-subtitle">Track pending products and receive deliveries against your requisitions.</p>
      </div>

      <div class="due-header-actions">
        <a href="requisition_history.php" class="due-btn due-btn-secondary">
          <i class="fas fa-history"></i> Requisition history
        </a>
        <a href="stock_in.php" class="due-btn due-btn-primary">
          <i class="fas fa-box-open"></i> Full stock in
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
        <div class="due-hero-label">Fulfillment progress</div>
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

    <!-- 3. CATEGORY PILL CHIPS -->
    <?php
    $cat_tabs = [
      'all' => ['label' => 'All due items', 'icon' => 'fas fa-layer-group'],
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

    <!-- 5. MAIN DUE PRODUCTS ROW-BASED LIST CONTAINER -->
    <div class="due-list-container">
      <div class="due-list-header">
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
                        data-action="open-receive"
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
<dialog id="receiveDialog" class="due-dialog" aria-labelledby="dialogTitle">
  <form id="receiveDialogForm" method="POST" action="due_products.php" enctype="multipart/form-data">
    <input type="hidden" name="action" value="process_receive">
    <input type="hidden" name="requisition_id" id="dialog_req_id" value="">

    <div class="due-dialog-header">
      <h3 class="due-dialog-title" id="dialogTitle">Receive due shipment</h3>
      <button type="button" class="due-dialog-close" aria-label="Close dialog">&times;</button>
    </div>

    <div class="due-dialog-body">
      <!-- Item Info Box -->
      <div class="due-dialog-item-box">
        <div id="dialog_item_title" class="due-dialog-item-title">Item name</div>
        <div id="dialog_item_meta" class="due-dialog-item-meta">Requisition &amp; requester details</div>
        <div id="dialog_item_progress" style="font-size:12px; font-weight:700; color:var(--color-teal); margin-top:6px;">0 of 0 received</div>
      </div>

      <!-- Shipment Details -->
      <div class="due-form-row">
        <div class="due-form-group">
          <label class="due-form-label" for="dialog_sr_date">
            Receiving date <span style="color:var(--color-danger)">*</span>
          </label>
          <input type="date" name="sr_date" id="dialog_sr_date" value="<?= date('Y-m-d') ?>" required class="due-form-control">
        </div>
        <div class="due-form-group">
          <label class="due-form-label" for="dialog_challan_no">
            Challan / invoice no
          </label>
          <input type="text" name="challan_no" id="dialog_challan_no" placeholder="e.g. CH-2026-091" class="due-form-control">
        </div>
      </div>

      <div class="due-form-row">
        <div class="due-form-group">
          <label class="due-form-label" for="dialog_purchase_from">
            Supplier / vendor
          </label>
          <input type="text" name="purchase_from" id="dialog_purchase_from" placeholder="e.g. Star Tech / Global Brand" class="due-form-control">
        </div>
        <div class="due-form-group">
          <label class="due-form-label" for="dialog_company_code">
            Target branch
          </label>
          <?php if ($is_super_admin): ?>
            <select name="company_code" id="dialog_company_code" class="due-form-control">
              <option value="HO" selected>HO (Head Office)</option>
              <option value="STML">STML</option>
              <option value="KSML">KSML</option>
              <option value="KTL">KTL</option>
              <option value="PFL">PFL</option>
              <option value="PYDL">PYDL</option>
              <option value="PRSL">PRSL</option>
              <option value="PSSL">PSSL</option>
              <option value="PFS">PFS</option>
              <option value="BH">BH</option>
            </select>
          <?php else: ?>
            <input type="text" class="due-form-control" value="<?= htmlspecialchars($company) ?>" readonly style="background:#f1f5f9;">
            <input type="hidden" name="company_code" id="dialog_company_code" value="<?= htmlspecialchars($company) ?>">
          <?php endif; ?>
        </div>
      </div>

      <!-- Dynamic Item Inputs (Quantity & Unit Price) -->
      <div id="dialog_items_container">
        <!-- Rendered by JS on row button click -->
      </div>

      <!-- Payment Invoice Upload -->
      <div class="due-form-group">
        <label class="due-form-label">
          <i class="fas fa-file-invoice" style="color:var(--color-brand);"></i> Payment invoice
          <span style="color:var(--color-muted); font-weight:400;"> (PDF, JPG, PNG — optional)</span>
        </label>
        <label class="due-invoice-upload-wrap" id="invoiceUploadLabel" for="payment_invoice">
          <input type="file" name="payment_invoice" id="payment_invoice" accept=".pdf,.jpg,.jpeg,.png,.webp">
          <div class="due-invoice-upload-icon">
            <i class="fas fa-cloud-upload-alt"></i>
          </div>
          <div class="due-invoice-upload-text">
            <strong>Click to upload invoice</strong>
            <span>PDF, JPG or PNG · Max 5 MB</span>
          </div>
        </label>
        <div class="due-invoice-file-name" id="invoiceFileName">
          <i class="fas fa-paperclip"></i>
          <span id="invoiceFileNameText"></span>
        </div>
      </div>

      <!-- Remarks -->
      <div class="due-form-group" style="margin-bottom:0;">
        <label class="due-form-label" for="dialog_comments">
          Remarks / shipment notes
        </label>
        <input type="text" name="comments" id="dialog_comments" placeholder="Optional notes about this shipment (e.g. partial batch 1 of 2)..." class="due-form-control">
      </div>
    </div>

    <div class="due-dialog-footer">
      <button type="button" class="due-btn due-btn-secondary" id="dialogCancelBtn">Cancel</button>
      <button type="submit" class="due-btn due-btn-primary" id="dialogConfirmBtn" style="background-color:var(--color-teal); border-color:var(--color-teal);">
        <i class="fas fa-check-circle"></i> Confirm &amp; push to stock-in
      </button>
    </div>
  </form>
</dialog>

<!-- Toast Container for instant notifications -->
<div id="dueToastContainer" class="due-toast-container" aria-live="polite"></div>

</body>
</html>
