<?php
// Main Stock In: Old Stock In + New Stock In together, counted per device, updated live.
// Super Admin: every company (or one chosen). Company Admin / Moderator: their own company only.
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

if (($_GET['action'] ?? '') === 'live') {
    header('Content-Type: application/json');
    header('Cache-Control: no-store');
    try {
        $snapshot = main_stock_snapshot($pdo, $scope);
        if (($_GET['since'] ?? '') === $snapshot['version']) {
            echo json_encode(['success' => true, 'unchanged' => true, 'version' => $snapshot['version'], 'generated_at' => $snapshot['generated_at']]);
        } else {
            echo json_encode(['success' => true] + $snapshot, JSON_HEX_TAG | JSON_HEX_AMP);
        }
    } catch (Throwable $e) {
        error_log('Main stock live failed: ' . $e->getMessage());
        http_response_code(503);
        echo json_encode(['success' => false, 'message' => 'Stock data is temporarily unavailable.']);
    }
    exit;
}

$snapshot = main_stock_snapshot($pdo, $scope);
$allCompanies = get_factory_names();
$isSuper = is_super_admin();
$scopeLabel = count($scope) > 1 ? 'All companies' : (array_key_first($scope) . ' — ' . reset($scope));
function ms_h($v) { return htmlspecialchars((string)$v, ENT_QUOTES, 'UTF-8'); }
?>
<!doctype html>
<html lang="en">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width,initial-scale=1">
<title>Main Stock In — IT Asset Management</title>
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
      <span class="ms-title-icon" aria-hidden="true"><i class="fas fa-warehouse"></i></span>
      <div>
        <p class="ms-eyebrow">INVENTORY · <span><?= ms_h($scopeLabel) ?></span></p>
        <h1>Main Stock In</h1>
        <p>Old Stock In and New Stock In together, counted per device.</p>
      </div>
    </div>
    <div class="ms-heading-actions">
      <?php if ($isSuper): ?>
        <label class="visually-hidden" for="msCompany">Company</label>
        <select id="msCompany" class="form-select form-select-sm">
          <option value="ALL" <?= count($scope) > 1 ? 'selected' : '' ?>>All companies</option>
          <?php foreach ($allCompanies as $code => $name): ?>
            <option value="<?= ms_h($code) ?>" <?= count($scope) === 1 && isset($scope[$code]) ? 'selected' : '' ?>><?= ms_h($code) ?> — <?= ms_h($name) ?></option>
          <?php endforeach; ?>
        </select>
      <?php endif; ?>
      <span id="msLive" class="ms-live" role="status"><span class="ms-live-dot" aria-hidden="true"></span><span id="msLiveText">Live</span></span>
    </div>
  </header>

  <section class="ms-kpis" aria-label="Stock totals">
    <article class="ms-kpi ms-kpi-total"><span>Total in stock</span><strong id="msTotal">0</strong><small>New + Old</small></article>
    <article class="ms-kpi"><span><i class="fas fa-dolly-flatbed"></i> New Stock In</span><strong id="msNew">0</strong><small>Received from requisitions</small></article>
    <article class="ms-kpi"><span><i class="fas fa-box-open"></i> Old Stock · available</span><strong id="msOldAvailable">0</strong><small>Returned / cleared devices</small></article>
    <article class="ms-kpi"><span><i class="fas fa-screwdriver-wrench"></i> Old Stock · under repair</span><strong id="msOldRepair">0</strong><small>Not yet assignable</small></article>
  </section>

  <section class="ms-companies" id="msCompaniesSection" aria-label="Stock by company" hidden>
    <div class="ms-section-head"><h2>By company</h2><p>Select a company to see only its stock.</p></div>
    <div class="ms-company-grid" id="msCompanies"></div>
  </section>

  <section class="ms-card" aria-label="Stock by device">
    <div class="ms-section-head"><h2>Device-wise stock</h2><p>Click any product to open its dedicated real-time stock-in page.</p></div>
    <div class="ms-scroll">
      <table class="ms-table ms-device-table">
        <thead><tr><th>Device</th><th class="num">New Stock In</th><th class="num">Old · available</th><th class="num">Old · repair</th><th class="num">Total</th><th class="ms-share-col">Share</th></tr></thead>
        <tbody id="msDevices"></tbody>
        <tfoot><tr><th>Total</th><th class="num" id="msFootNew">0</th><th class="num" id="msFootOldA">0</th><th class="num" id="msFootOldR">0</th><th class="num" id="msFootTotal">0</th><th></th></tr></tfoot>
      </table>
    </div>
  </section>

  <section class="ms-card" aria-label="Units in stock">
    <div class="ms-section-head ms-units-head">
      <div><h2>Units in stock <span id="msUnitCount" class="ms-count"></span></h2><p id="msUnitFilterNote">All devices</p></div>
      <div class="ms-toolbar">
        <div class="ms-tabs" role="group" aria-label="Stock source">
          <button type="button" class="ms-tab active" data-source="all" aria-pressed="true">All</button>
          <button type="button" class="ms-tab" data-source="new" aria-pressed="false">New Stock In</button>
          <button type="button" class="ms-tab" data-source="old" aria-pressed="false">Old Stock In</button>
        </div>
        <label class="ms-search"><i class="fas fa-search" aria-hidden="true"></i><input type="search" id="msSearch" placeholder="Search name, model, tag or serial" aria-label="Search units"></label>
        <button type="button" class="btn btn-sm btn-outline-secondary" id="msClearDevice" hidden>Show all devices</button>
      </div>
    </div>
    <div class="ms-scroll ms-units-scroll">
      <table class="ms-table ms-units-table">
        <thead><tr><th>Source</th><th>Device</th><th>Name &amp; model</th><th>Tag / serial</th><?php if (count($scope) > 1): ?><th>Company</th><?php endif; ?><th>Status</th><th>From</th><th>Received</th><th class="num">Qty</th></tr></thead>
        <tbody id="msUnits"></tbody>
      </table>
    </div>
    <p class="ms-empty" id="msEmpty" hidden>No units match.</p>
  </section>
</main>
</div></div>
<script>window.mainStockConfig=<?= json_encode(['snapshot' => $snapshot, 'company' => count($scope) > 1 ? 'ALL' : array_key_first($scope), 'multi' => count($scope) > 1, 'super' => $isSuper], JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?>;</script>
<script src="js/main_stock_in.js?v=<?= filemtime(__DIR__ . '/js/main_stock_in.js') ?>"></script>
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>
