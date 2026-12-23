<?php
require_once __DIR__ . '/config.php';
require_once __DIR__ . '/main_stock_helper.php';
require_once __DIR__ . '/product_journey_helper.php';
require_once __DIR__ . '/inventory_activity_helper.php';

header('Cache-Control: private, no-store');
if (!inventory_can_module($pdo, 'company_stock_report')) {
    http_response_code(403);
    exit;
}

function analytics_snapshot(PDO $pdo, array $offices): array
{
    if (!$offices) return [];
    $stock = main_stock_snapshot($pdo, $offices, ensureIndexes: false);
    $categories = inventory_stock_all_categories($pdo);
    $titles = array_column($stock['devices'], 'title', 'key');
    $rows = $seen = $returned = [];
    // Reconcile individual units before filtering. A bulk receipt represents its remaining quantity.
    $add = static function ($office, $category, $status, $product, $tag, $serial, $qty = 1, $department = '', $assignment = '') use (&$rows, &$seen, $offices) {
        if (!isset($offices[$office])) return;
        if ($qty === 1) {
            $keys = [];
            foreach (['tag'=>$tag, 'hardware'=>$serial] as $kind=>$value) {
                $id = journey_linkable_serial((string)$value);
                if ($id !== '') $keys[] = $office.'|'.$kind.'|'.strtoupper($id);
            }
            foreach ($keys as $key) if (isset($seen[$key])) return;
            foreach ($keys as $key) $seen[$key] = true;
        }
        $rows[] = compact('office','category','status','product','tag','qty','department','assignment');
    };
    $marks = implode(',', array_fill(0, count($offices), '?'));
    $scrap = $pdo->prepare("SELECT company_code, item_name, purbani_serial_number, prd_serial_number FROM scrap WHERE company_code IN ($marks)");
    $scrap->execute(array_keys($offices));
    foreach ($scrap->fetchAll(PDO::FETCH_ASSOC) as $row) {
        $name = $row['item_name'] ?: 'Scrap';
        $key = inventory_stock_slug_category($name, $categories);
        $add($row['company_code'], $titles[$key] ?? $name, 'Scrap', $name, $row['purbani_serial_number'], $row['prd_serial_number']);
    }
    foreach ($stock['items'] as $item) {
        if ($item['source'] !== 'old') continue;
        $returned[$item['asset_id']] = true;
        $add($item['company'], $titles[$item['device']], $item['status'] === 'Under repair' ? 'Under repair' : 'Old stock',
            $item['name'], $item['tag'], $item['serial']);
    }
    $assets = $pdo->prepare("SELECT a.id, a.company_code, a.location, a.transfer_flag, a.item_name, a.brand_model,
        a.purbani_serial_number, a.prd_serial_number, a.present_condition, a.custom_fields, c.name AS category, c.slug
        FROM assets a LEFT JOIN categories c ON c.id=a.category_id
        WHERE a.delete_flag=0 AND a.scrap_flag=0 AND (a.company_code IN ($marks) OR a.location IN ($marks)) ORDER BY a.id DESC");
    $assets->execute([...array_keys($offices), ...array_keys($offices)]);
    $all = get_factory_names();
    $stockAssets = $receipts = [];
    foreach ($assets->fetchAll(PDO::FETCH_ASSOC) as $a) {
        if (isset($returned[$a['id']])) continue;
        $location = trim((string)$a['location']);
        if ($a['transfer_flag'] && !isset($all[$location])) continue;
        $office = isset($all[$location]) ? $location : $a['company_code'];
        if (!isset($offices[$office])) continue;
        $fields = json_decode($a['custom_fields'] ?: '{}', true, 512, JSON_THROW_ON_ERROR);
        $scope = $fields['allocation_scope'] ?? $fields['assignment_type'] ?? '';
        $department = trim((string)(($fields['allocation_department'] ?? '') ?: ($fields['existing_dept'] ?? $fields['assigned_department'] ?? $fields['user_dept'] ?? '')));
        $state = $fields['return_stock']['state'] ?? '';
        $condition = strtolower(trim((string)$a['present_condition']));
        $holder = '';
        foreach (['existing_user_id','existing_user','existing_user_name','user_id'] as $field) {
            if (journey_linkable_serial((string)($fields[$field] ?? '')) !== '') { $holder = 'Employee'; break; }
        }
        if (in_array($scope, ['department','office'], true)) $holder = 'Department';
        $status = match (true) {
            $condition === 'out of order' => 'Scrap',
            $state === 'repair' || $condition === 'under repair' => 'Under repair',
            $state === 'available' || $condition === 'stock in hand' => 'Old stock',
            $scope === 'stock' || ($condition === 'in stock' && !$holder) => 'New stock',
            $holder !== '' => 'Assigned',
            default => 'Unassigned',
        };
        $key = inventory_stock_slug_category((string)$a['slug'], $categories);
        $args = [$office, $titles[$key] ?? $a['category'] ?? 'Other devices', $status, $a['item_name'] ?: $a['brand_model'],
            $a['purbani_serial_number'], $a['prd_serial_number'], 1, $status === 'Assigned' ? $department : '', $status === 'Assigned' ? $holder : ''];
        if ($status === 'New stock') $stockAssets[] = [$args, (int)($fields['source_stock_in_id'] ?? 0)];
        else $add(...$args);
    }
    foreach ($stock['items'] as $item) {
        if ($item['source'] !== 'new') continue;
        $receipts[$item['stock_in_id']] = true;
        $add($item['company'], $titles[$item['device']], 'New stock', $item['name'], $item['tag'], $item['serial'], $item['qty']);
    }
    foreach ($stockAssets as [$args, $receipt]) {
        if (!isset($receipts[$receipt])) $add(...$args);
    }
    return $rows;
}

if (($_GET['format'] ?? '') === 'live') {
    header('Content-Type: application/json');
    $own = !$pdo->inTransaction();
    try {
        $offices = main_stock_scope('ALL');
        if ($own) $pdo->beginTransaction();
        $rows = analytics_snapshot($pdo, $offices);
        $catalog = inventory_stock_all_categories($pdo);
        $categories = [];
        foreach ($pdo->query("SELECT name, slug FROM categories WHERE status='active' OR status IS NULL") as $entry) {
            $key = inventory_stock_slug_category((string)$entry['slug'], $catalog)
                ?? inventory_stock_slug_category((string)$entry['name'], $catalog);
            $categories[] = $catalog[$key]['title'] ?? trim((string)$entry['name']);
        }
        $activity = inventory_activity($pdo, $offices);
        if ($own) $pdo->commit();
        echo json_encode(['offices'=>$offices, 'categories'=>$categories, 'rows'=>$rows, 'activity'=>$activity, 'updated'=>date('c')], JSON_THROW_ON_ERROR | JSON_INVALID_UTF8_SUBSTITUTE);
    } catch (Throwable $e) {
        if ($own && $pdo->inTransaction()) $pdo->rollBack();
        error_log('Inventory analytics: '.$e->getMessage());
        http_response_code(503);
        echo '{"error":"Inventory unavailable"}';
    }
    exit;
}
?>
<!doctype html>
<html lang="en">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>Dashboard | Purbani IT Inventory</title>
<link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css">
<link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.7.2/css/all.min.css">
<link rel="stylesheet" href="css/universal_report.css?v=<?= filemtime(__DIR__.'/css/universal_report.css') ?>">
<link rel="stylesheet" media="screen" href="css/admin_workspace_premium.css?v=<?= filemtime(__DIR__.'/css/admin_workspace_premium.css') ?>">
<link rel="stylesheet" href="css/inventory_analytics.css?v=<?= filemtime(__DIR__.'/css/inventory_analytics.css') ?>">
<style>
@page { size: A4 landscape; margin: 0 !important; }
@media print {
    .sidebar-column, .sidebar-backdrop, .inventory-sidebar-resizer, #superAdminSystemPausedBar, .no-print { display: none !important; }
    body, body > .container-fluid > .row { display: block !important; background: #fff !important; }
    main.analytics { width: 100% !important; max-width: 100% !important; padding: 10mm !important; background: #fff !important; }
    main.analytics > :not(#iaPurchasePrintSheet) { display: none !important; }
    #iaPurchasePrintSheet { display: block !important; border: 0 !important; box-shadow: none !important; padding: 0 !important; }
}
</style>
</head>
<body>
<div class="container-fluid p-0"><div class="row g-0">
<?php require __DIR__ . '/sidebar.php'; ?>
<main class="col-md-9 col-lg-10 analytics premium-admin-page">
    <header class="dashboard-header">
        <div class="ia-title">
            <div class="header-icon-badge"><i class="fas fa-chart-pie" aria-hidden="true"></i></div>
            <div>
                <h1 class="dashboard-title">Dashboard</h1>
                <p class="dashboard-subtitle">Track products, stock and assignments across offices.</p>
            </div>
        </div>
        <div class="tools"><span role="status" id="fresh">Loading inventory…</span>
        <button id="refresh" aria-label="Refresh inventory"><i class="fas fa-rotate"></i></button>
        <button id="csv" disabled>Export CSV</button>
        <?php if (inventory_can_module($pdo, 'company_stock_report')): ?>
        <a href="universal_report.php" id="universalReportBtn" class="ia-btn-link"><i class="fas fa-chart-bar me-1"></i>Report Center</a>
        <?php endif; ?></div>
    </header>
    <div class="tools filters filter-card">
        <label class="filter-label">Office<select class="form-select" id="office"></select></label>
        <label class="filter-label">Product category<select class="form-select" id="category"></select></label>
        <label class="filter-label">Department<select class="form-select" id="department"></select></label>
        <button id="resetFilters">Reset</button>
    </div>
    <div id="overview" hidden>
        <section id="metrics" aria-label="Product counts"></section>
        <div class="plots">
            <section><h2>Products by office</h2><div id="offices"></div></section>
            <section><h2>Inventory status</h2><div id="distribution"></div></section>
            <section><h2>Product categories</h2><div id="categories"></div></section>
            <section><h2>Assigned products</h2><div id="assignments"></div><div id="departments"></div></section>
        </div>
        <section><h2>Office summary</h2><div class="scroll"><table class="table" id="summary"></table></div></section>
        <p>Totals include scrap. Old stock excludes units under repair. Department filters show assigned products only.</p>
        <section id="headcount" hidden>
            <h2>Employees by department</h2>
            <div id="staffBars"></div>
        </section>
        <section id="purchaseInsightsPanel" hidden>
            <div class="ia-pi-head">
                <div>
                    <h2>Purchase Insights &amp; Price Range</h2>
                    <p class="ia-pi-sub">Quick purchase count, spend, and price range for the selected office and period.</p>
                </div>
                <div class="ia-pi-actions no-print">
                    <div class="ia-period-pills" role="group" aria-label="Purchase time range">
                        <button type="button" class="ia-period-btn" data-pi-range="1">Last 1 Day</button>
                        <button type="button" class="ia-period-btn" data-pi-range="7">Last 1 Week</button>
                        <button type="button" class="ia-period-btn active" data-pi-range="30">Last 1 Month</button>
                        <button type="button" class="ia-period-btn" data-pi-range="365">Last 1 Year</button>
                        <button type="button" class="ia-period-btn" data-pi-range="all">All Time</button>
                    </div>
                    <button type="button" id="iaPiPrintBtn" class="ia-pi-print-btn"><i class="fas fa-print me-1"></i>Print Report</button>
                    <a id="iaPiHistoryLink" href="purchase_history.php" class="ia-btn-link">View Ledger</a>
                </div>
            </div>
            <div class="ia-pi-grid" id="iaPiStats">
                <div class="ia-pi-stat"><span>Products Purchased</span><strong id="iaPiQty">0</strong></div>
                <div class="ia-pi-stat"><span>Total Spend</span><strong id="iaPiSpend">৳ 0.00</strong></div>
                <div class="ia-pi-stat"><span>Price Range (Min – Max)</span><strong id="iaPiRange">—</strong></div>
                <div class="ia-pi-stat"><span>Avg Unit Price</span><strong id="iaPiAvg">—</strong></div>
            </div>
        </section>
        <section id="activityPanel" hidden>
            <h2>Office activity</h2>
            <p>Uses the selected office and dates. Product filters apply to the inventory above. Request status is current, grouped by submission date. Undated records appear only under All dates.</p>
            <div class="tools filters">
                <label>From<input type="date" id="since"></label>
                <label>To<input type="date" id="until"></label>
                <button id="allTime">All dates</button>
                <button id="activityCsv">Export activity CSV</button>
            </div>
            <div id="activityNotice" role="status"></div>
            <div id="activities"></div>
            <div id="trend"></div>
        </section>
    </div>
    <dialog id="products"><button id="closeList">Close</button><h2 id="listTitle"></h2><div class="scroll"><table class="table" id="units"></table></div></dialog>
    <article class="ur-sheet d-none d-print-block" id="iaPurchasePrintSheet" aria-label="Printable Purchase Insights Report">
        <header class="ur-sheet-header">
            <div class="ur-brand">
                <img src="img/logo_purbani.png" alt="Purbani Group" class="ur-logo" onerror="this.hidden=true">
                <div>
                    <p class="ur-org">PURBANI GROUP · IT ASSET MANAGEMENT</p>
                    <h2>Purchase Summary &amp; Price Range Report</h2>
                </div>
            </div>
            <dl class="ur-sheet-meta">
                <div><dt>Office Scope</dt><dd id="iaPrintOffice">All Offices</dd></div>
                <div><dt>Period</dt><dd id="iaPrintPeriod">Last 1 Month</dd></div>
                <div><dt>Generated By</dt><dd><?= htmlspecialchars(trim((string)($_SESSION['name'] ?? $_SESSION['emp_id'] ?? 'System'))) ?></dd></div>
                <div><dt>Generated At</dt><dd id="iaPrintAt"></dd></div>
            </dl>
        </header>
        <section class="ur-section">
            <h3>1. Executive Purchase Summary</h3>
            <div class="ur-kpi-grid">
                <div class="ur-kpi ur-kpi-total"><span>Products Purchased</span><strong id="iaPrintQty">0</strong></div>
                <div class="ur-kpi ur-kpi-spend"><span>Total Spend</span><strong id="iaPrintSpend">৳ 0.00</strong></div>
                <div class="ur-kpi"><span>Min Unit Price</span><strong id="iaPrintMin">—</strong></div>
                <div class="ur-kpi"><span>Max Unit Price</span><strong id="iaPrintMax">—</strong></div>
                <div class="ur-kpi"><span>Avg Unit Price</span><strong id="iaPrintAvg">—</strong></div>
            </div>
        </section>
        <section class="ur-section">
            <h3>2. Purchase Breakdown</h3>
            <div class="ur-table-wrap">
                <table class="ur-table ur-table-compact">
                    <thead>
                        <tr>
                            <th>#</th>
                            <th>Date</th>
                            <th>Office</th>
                            <th class="num">Units</th>
                            <th class="num">Total Spend (BDT)</th>
                            <th class="num">Avg Unit Price (BDT)</th>
                        </tr>
                    </thead>
                    <tbody id="iaPrintBody"></tbody>
                </table>
            </div>
        </section>
        <footer class="ur-signatures">
            <div class="ur-sig-col"><span>Prepared By</span><small>IT Operations</small></div>
            <div class="ur-sig-col"><span>Reviewed By</span><small>IT Manager / Admin</small></div>
            <div class="ur-sig-col"><span>Approved By</span><small>Management</small></div>
        </footer>
    </article>
</main></div></div>
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
<script src="js/inventory_analytics.js?v=<?= filemtime(__DIR__.'/js/inventory_analytics.js') ?>"></script>
</body></html>
