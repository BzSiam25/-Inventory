<?php
// Main Stock In — Per-Product Dedicated Live Page
// Shows real-time New Stock In + Old Stock In counts and full unit details for a single product category.
if (session_status() === PHP_SESSION_NONE) session_start();
if (empty($_SESSION['logged_in'])) { require_once __DIR__ . '/login_required.php'; inventory_login_required(); }
require_once __DIR__ . '/config.php';
require_once __DIR__ . '/main_stock_helper.php';

$requested = is_super_admin() ? trim((string)($_GET['company'] ?? 'ALL')) : null;
try {
    $scope = main_stock_scope($requested);
} catch (Throwable $e) {
    http_response_code(403);
    exit('Company access denied.');
}

$deviceKey = strtolower(trim((string)($_GET['device'] ?? '')));
if ($deviceKey === '') {
    header('Location: main_stock_in.php' . (count($scope) === 1 ? '?company=' . urlencode(array_key_first($scope)) : ''));
    exit;
}

if (($_GET['action'] ?? '') === 'live') {
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-store');
    try {
        $snapshot = main_stock_product_snapshot($pdo, $deviceKey, $scope);
        if (($_GET['since'] ?? '') === $snapshot['version']) {
            echo json_encode([
                'success' => true,
                'unchanged' => true,
                'version' => $snapshot['version'],
                'generated_at' => $snapshot['generated_at'],
            ]);
        } else {
            echo json_encode(['success' => true] + $snapshot, JSON_HEX_TAG | JSON_HEX_AMP | JSON_UNESCAPED_UNICODE);
        }
    } catch (InvalidArgumentException $e) {
        http_response_code(404);
        echo json_encode(['success' => false, 'message' => $e->getMessage()]);
    } catch (Throwable $e) {
        error_log('Main stock product live failed: ' . $e->getMessage());
        http_response_code(503);
        echo json_encode(['success' => false, 'message' => 'Product stock data is temporarily unavailable.']);
    }
    exit;
}

try {
    $snapshot = main_stock_product_snapshot($pdo, $deviceKey, $scope);
} catch (InvalidArgumentException $e) {
    header('Location: main_stock_in.php');
    exit;
}

$device = $snapshot['device'];
$companyParam = count($scope) > 1 ? 'ALL' : array_key_first($scope);

if (($_GET['action'] ?? '') === 'export_csv') {
    $safeSlug = preg_replace('/[^a-z0-9_-]/i', '_', $device['key']);
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="main_stock_' . $safeSlug . '_' . date('Ymd_His') . '.csv"');
    $out = fopen('php://output', 'w');
    fwrite($out, "\xEF\xBB\xBF");
    fputcsv($out, [
        'Record ID', 'Source', 'Product Category', 'Company', 'Name', 'Brand / Model',
        'Purbani Serial Tag', 'Hardware Serial', 'Specifications', 'Status', 'Condition',
        'Location', 'Origin', 'Vendor', 'Challan No', 'Requisition ID', 'Warranty',
        'Unit Price', 'Total Cost', 'Purchased For', 'Previous Holder', 'Received Date', 'Qty', 'Notes'
    ]);
    foreach ($snapshot['items'] as $it) {
        fputcsv($out, [
            $it['record_id'], $it['source_label'], $device['title'], $it['company'], $it['name'],
            $it['model'], $it['tag'], $it['serial'], $it['specification'], $it['status'],
            $it['condition'], $it['location'], $it['origin'], $it['vendor'], $it['challan_no'],
            $it['requisition_id'], $it['warranty'], $it['unit_price'], $it['total_cost'],
            $it['purchased_for'], $it['previous_holder'], $it['received'], $it['qty'], $it['comments'],
        ]);
    }
    fclose($out);
    exit;
}

$allCompanies = get_factory_names();
$isSuper = is_super_admin();
$scopeLabel = count($scope) > 1 ? 'All companies' : (array_key_first($scope) . ' — ' . reset($scope));
$backUrl = 'main_stock_in.php' . ($companyParam !== 'ALL' ? '?company=' . urlencode($companyParam) : '');
$exportUrl = 'main_stock_product.php?device=' . urlencode($device['key']) . '&company=' . urlencode($companyParam) . '&action=export_csv';
function msp_h($v) { return htmlspecialchars((string)$v, ENT_QUOTES, 'UTF-8'); }
?>
<!doctype html>
<html lang="en">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width,initial-scale=1">
<title><?= msp_h($device['title']) ?> Stock In — Main Stock In</title>
<link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
<link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.7.2/css/all.min.css" rel="stylesheet">
<link href="css/main_stock_in.css?v=<?= filemtime(__DIR__ . '/css/main_stock_in.css') ?>" rel="stylesheet">
</head>
<body>
<div class="container-fluid p-0"><div class="row g-0">
<?php include 'sidebar.php'; ?>
<main class="col-md-9 col-lg-10 ms-page">
  <header class="ms-heading">
    <div class="ms-title-group">
      <span class="ms-title-icon" aria-hidden="true"><i class="fas <?= msp_h($device['icon']) ?>"></i></span>
      <div>
        <p class="ms-eyebrow">
          <a href="<?= msp_h($backUrl) ?>" class="ms-breadcrumb-link">MAIN STOCK IN</a>
          &nbsp;/&nbsp;<span><?= msp_h($device['title']) ?></span>
          &nbsp;·&nbsp;<span><?= msp_h($scopeLabel) ?></span>
        </p>
        <h1><?= msp_h($device['title']) ?> Stock In</h1>
        <p>Live New Stock In &amp; Old Stock In breakdown and full unit details for <?= msp_h($device['title']) ?>.</p>
      </div>
    </div>
    <div class="ms-heading-actions flex-wrap">
      <a href="<?= msp_h($backUrl) ?>" class="btn btn-sm btn-outline-secondary">
        <i class="fas fa-arrow-left me-1" aria-hidden="true"></i> All Products
      </a>
      <label class="visually-hidden" for="mspDeviceSwitch">Switch product</label>
      <select id="mspDeviceSwitch" class="form-select form-select-sm ms-compact-select" title="Switch product category">
        <?php foreach ($snapshot['all_devices'] as $dLink): ?>
          <option value="<?= msp_h($dLink['key']) ?>" <?= $dLink['key'] === $device['key'] ? 'selected' : '' ?>><?= msp_h($dLink['title']) ?></option>
        <?php endforeach; ?>
      </select>
      <?php if ($isSuper): ?>
        <label class="visually-hidden" for="mspCompany">Company</label>
        <select id="mspCompany" class="form-select form-select-sm">
          <option value="ALL" <?= count($scope) > 1 ? 'selected' : '' ?>>All companies</option>
          <?php foreach ($allCompanies as $code => $name): ?>
            <option value="<?= msp_h($code) ?>" <?= count($scope) === 1 && isset($scope[$code]) ? 'selected' : '' ?>><?= msp_h($code) ?> — <?= msp_h($name) ?></option>
          <?php endforeach; ?>
        </select>
      <?php endif; ?>
      <a href="<?= msp_h($exportUrl) ?>" class="btn btn-sm btn-primary" id="mspExportBtn">
        <i class="fas fa-file-csv me-1" aria-hidden="true"></i> Export CSV
      </a>
      <span id="mspLive" class="ms-live" role="status"><span class="ms-live-dot" aria-hidden="true"></span><span id="mspLiveText">Live</span></span>
    </div>
  </header>

  <section class="ms-kpis" aria-label="<?= msp_h($device['title']) ?> stock totals">
    <article class="ms-kpi ms-kpi-total">
      <span>Total <?= msp_h($device['title']) ?> in stock</span>
      <strong id="mspTotal">0</strong>
      <small id="mspDeployedNote">New + Old</small>
    </article>
    <article class="ms-kpi">
      <span><i class="fas fa-dolly-flatbed"></i> New Stock In</span>
      <strong id="mspNew">0</strong>
      <small>Received from requisitions / purchases</small>
    </article>
    <article class="ms-kpi">
      <span><i class="fas fa-box-open"></i> Old Stock · available</span>
      <strong id="mspOldAvailable">0</strong>
      <small>Returned / cleared &amp; ready to assign</small>
    </article>
    <article class="ms-kpi">
      <span><i class="fas fa-screwdriver-wrench"></i> Old Stock · under repair</span>
      <strong id="mspOldRepair">0</strong>
      <small>Held under repair</small>
    </article>
  </section>

  <section class="ms-companies" id="mspCompaniesSection" aria-label="Stock by company" hidden>
    <div class="ms-section-head">
      <h2><?= msp_h($device['title']) ?> stock by company</h2>
      <p>Select a company to view only its <?= msp_h($device['title']) ?> stock-in records.</p>
    </div>
    <div class="ms-company-grid" id="mspCompanies"></div>
  </section>

  <section class="ms-card" aria-label="<?= msp_h($device['title']) ?> stock-in units">
    <div class="ms-section-head ms-units-head">
      <div>
        <h2><?= msp_h($device['title']) ?> Stock-In Units <span id="mspUnitCount" class="ms-count"></span></h2>
        <p id="mspUnitNote">Complete live data from New Stock In and Old Stock In</p>
      </div>
      <div class="ms-toolbar">
        <div class="ms-tabs" role="group" aria-label="Stock source filter">
          <button type="button" class="ms-tab active" data-source="all" aria-pressed="true">All</button>
          <button type="button" class="ms-tab" data-source="new" aria-pressed="false">New Stock In</button>
          <button type="button" class="ms-tab" data-source="old" aria-pressed="false">Old Stock In</button>
        </div>
        <div class="ms-tabs" role="group" aria-label="Status filter">
          <button type="button" class="ms-tab ms-status-tab active" data-status="all" aria-pressed="true">All Status</button>
          <button type="button" class="ms-tab ms-status-tab" data-status="Available" aria-pressed="false">Available</button>
          <button type="button" class="ms-tab ms-status-tab" data-status="Under repair" aria-pressed="false">Under repair</button>
        </div>
        <label class="ms-search">
          <i class="fas fa-search" aria-hidden="true"></i>
          <input type="search" id="mspSearch" placeholder="Search model, tag, serial, spec, vendor..." aria-label="Search units">
        </label>
      </div>
    </div>
    <div class="ms-scroll ms-units-scroll">
      <table class="ms-table ms-units-table">
        <thead>
          <tr>
            <th>Source</th>
            <th>Name &amp; Model</th>
            <th>Tag / Hardware S/N</th>
            <th>Specifications</th>
            <?php if (count($scope) > 1): ?><th>Company</th><?php endif; ?>
            <th>Status &amp; Location</th>
            <th>Origin / Vendor</th>
            <th>Received</th>
            <th class="num">Qty</th>
            <th class="num">Details</th>
          </tr>
        </thead>
        <tbody id="mspUnits"></tbody>
      </table>
    </div>
    <p class="ms-empty" id="mspEmpty" hidden>No <?= msp_h($device['title']) ?> units currently in stock match these filters.</p>
  </section>
</main>
</div></div>

<!-- Unit Full Details Modal -->
<div class="modal fade" id="mspDetailModal" tabindex="-1" aria-labelledby="mspDetailTitle" aria-hidden="true">
  <div class="modal-dialog modal-lg modal-dialog-centered modal-dialog-scrollable">
    <div class="modal-content" style="border-radius:12px;border:1px solid #dce5f1;">
      <div class="modal-header" style="background:#f5f8fc;border-bottom:1px solid #dce5f1;">
        <h5 class="modal-title fw-bold" id="mspDetailTitle" style="color:#173654;font-size:15px;">Unit Details</h5>
        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
      </div>
      <div class="modal-body p-3">
        <table class="table table-bordered table-sm mb-0" style="font-size:12.5px;">
          <tbody id="mspDetailRows"></tbody>
        </table>
      </div>
      <div class="modal-footer" style="background:#f5f8fc;border-top:1px solid #dce5f1;">
        <button type="button" class="btn btn-sm btn-outline-secondary" data-bs-dismiss="modal">Close</button>
      </div>
    </div>
  </div>
</div>

<script>
window.mainStockProductConfig = <?= json_encode([
    'snapshot' => $snapshot,
    'device' => $device['key'],
    'company' => $companyParam,
    'multi' => count($scope) > 1,
    'super' => $isSuper,
], JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_UNICODE) ?>;
</script>
<script src="js/main_stock_product.js?v=<?= filemtime(__DIR__ . '/js/main_stock_product.js') ?>"></script>
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>
