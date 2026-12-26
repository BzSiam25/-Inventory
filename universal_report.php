<?php
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}
if (empty($_SESSION['logged_in'])) {
    require_once __DIR__ . '/login_required.php';
    inventory_login_required();
}

require_once __DIR__ . '/config.php';
require_once __DIR__ . '/universal_report_helper.php';

header('Cache-Control: private, no-store');
if (!inventory_can_module($pdo, 'company_stock_report')) {
    http_response_code(403);
    exit('Access denied.');
}

$allSections = universal_report_sections();
$modules = universal_report_modules();
$canBuy = inventory_can_module($pdo,'purchases');
$rules = [
    'purchases'=>['purchases'], 'employees'=>['employees','employee_devices'],
    'transfers'=>['transfers'], 'maintenance'=>['repairs','asset_upgrades'],
    'requisitions'=>['product_req','email_req','service_req'],
];
foreach ($rules as $key=>$rights) {
    if (!array_filter($rights, static fn($right)=>inventory_can_module($pdo,$right))) unset($modules[$key]);
}
if (!is_super_admin() && !is_company_admin()) unset($modules['approvals']);
$presets = universal_report_presets();
$activePreset = trim((string)($_GET['preset'] ?? ''));
$requestedSections = $_GET['sections'] ?? null;

$requestedModule = trim((string)($_GET['module'] ?? ''));
if ($requestedModule !== '' && !isset($modules[$requestedModule])) {
    http_response_code(403);
    exit('Report unavailable.');
}
if (!$canBuy) unset($presets['procurement']);
if ($requestedModule !== '' && isset($modules[$requestedModule])) {
    $activeModule = $requestedModule;
} elseif ($activePreset !== '' || is_array($requestedSections)) {
    $activeModule = 'custom';
} else {
    $activeModule = 'overview';
}

if ($activeModule !== 'custom' && is_array($modules[$activeModule]['sections'])) {
    $requestedSections = $modules[$activeModule]['sections'];
    $activePreset = '';
} elseif ($activePreset !== '' && isset($presets[$activePreset]) && !is_array($requestedSections)) {
    $requestedSections = $presets[$activePreset]['sections'];
}
$paperSizes = ['A4'=>'A4', 'A3'=>'A3', 'Letter'=>'letter', 'Legal'=>'legal'];
$paperSize = (string)($_GET['paper_size'] ?? 'A4');
if (!isset($paperSizes[$paperSize])) $paperSize = 'A4';
$orientation = ($_GET['orientation'] ?? 'landscape') === 'portrait' ? 'portrait' : 'landscape';
$pageMargins = [];
foreach (['top','right','bottom','left'] as $edge) {
    $rawMargin = $_GET['margin_'.$edge] ?? '1';
    $pageMargins[$edge] = is_numeric($rawMargin) ? max(0, min(5, (float)$rawMargin)) : 1.0;
}
$pageMarginCss = implode(' ', array_map(static fn($edge) => rtrim(rtrim(number_format($pageMargins[$edge], 1, '.', ''), '0'), '.') . 'cm', ['top','right','bottom','left']));
$showSignatures = ($_GET['signatures'] ?? '1') !== '0';
$customTitle = trim((string)($_GET['title'] ?? ''));

$operations = in_array($activeModule,['activity','transfers','maintenance','requisitions','approvals'],true);
$stockOnly = in_array($activeModule,['stock','scrap'],true);
$period = $operations || in_array($activeModule,['custom','stock','purchases'],true);
$search = trim((string)($_GET['q'] ?? ''));
$columns = report_columns();
if ($activeModule === 'stock' && $canBuy) $columns['price'] = 'Unit Price (BDT)';
$chosen = array_values(array_unique(array_intersect(array_filter((array)($_GET['columns'] ?? []),'is_string'),array_keys($columns))));
if (!$chosen) {
    $chosen = ['office','category','tag','serial','product','holder','department','status','qty'];
    if (isset($columns['price'])) $chosen[] = 'price';
}
$columnOrder = array_unique(array_merge($chosen,array_keys($columns)));
$own = !$pdo->inTransaction();
if ($own) $pdo->beginTransaction();
try {
$report = universal_report_build($pdo, [
    'module'=>$activeModule, 'q'=>$search, 'status'=>($operations || $activeModule==='purchases') ? '' : ($_GET['status'] ?? ''),
    'office' => $_GET['office'] ?? '',
    'category' => $operations ? '' : ($_GET['category'] ?? ''),
    'department' => $operations || $stockOnly || $activeModule==='purchases' ? '' : ($_GET['department'] ?? ''),
    'since' => $period ? ($_GET['since'] ?? '') : '',
    'until' => $period ? ($_GET['until'] ?? '') : '',
    'sections' => $requestedSections,
]);

if ($own) $pdo->commit();
} catch (Throwable $e) {
    if ($own && $pdo->inTransaction()) $pdo->rollBack();
    error_log('Report Center: '.$e->getMessage());
    http_response_code($e instanceof InvalidArgumentException ? 403 : 503);
    exit('Report unavailable. Check office access or try again.');
}
if (($_GET['format'] ?? '') === 'json') {
    header('Content-Type: application/json; charset=utf-8');
    if ($activeModule === 'custom' && isset($_GET['columns'])) {
        $keys = array_flip($chosen);
        $report['asset_list'] = array_map(static fn($unit)=>array_intersect_key($unit,$keys),$report['asset_list']);
    }
    $report = array_intersect_key($report, array_flip(array_merge(['meta'], $report['meta']['sections'])));
    echo json_encode($report, JSON_THROW_ON_ERROR | JSON_INVALID_UTF8_SUBSTITUTE | JSON_UNESCAPED_UNICODE);
    exit;
}

$meta = $report['meta'];
$selectedSet = array_flip($meta['sections']);
$kpi = $report['kpi'];
$defaultModuleTitle = $activePreset !== '' && isset($presets[$activePreset])
    ? $presets[$activePreset]['label']
    : ($modules[$activeModule]['title'] ?? 'IT Asset Report');
$reportTitle = $customTitle !== '' ? $customTitle : $defaultModuleTitle;

$moduleQueryBase = array_filter([
    'office' => $meta['office_code'],
    'category' => $meta['category'],
    'department' => $meta['department'],
    'since' => $meta['since'],
    'until' => $meta['until'],
    'orientation' => $orientation !== 'landscape' ? $orientation : '',
    'signatures' => $showSignatures ? '' : '0',
], static fn($v) => $v !== '');
$moduleUrl = static function (string $key) use ($moduleQueryBase): string {
    return 'universal_report.php?' . http_build_query(['module' => $key] + $moduleQueryBase);
};

$h = static fn($v): string => htmlspecialchars((string)$v, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
$fmt = static fn($n): string => number_format((int)$n);
$bdt = static fn($n): string => '৳ ' . number_format((float)$n, 2);
?>
<!doctype html>
<html lang="en">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width,initial-scale=1">
<title><?= $h($reportTitle) ?> | Purbani IT Inventory</title>
<link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
<link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.7.2/css/all.min.css" rel="stylesheet">
<link href="css/universal_report.css?v=<?= filemtime(__DIR__ . '/css/universal_report.css') ?>" rel="stylesheet">
<link rel="stylesheet" media="screen" href="css/admin_workspace_premium.css?v=<?= filemtime(__DIR__ . '/css/admin_workspace_premium.css') ?>">
<style id="urPageRule">@page { size: <?= $h($paperSizes[$paperSize]) ?> <?= $orientation ?>; margin: 0 !important; }</style>
</head>
<body class="ur-body">
<div class="container-fluid p-0"><div class="row g-0">
<?php require __DIR__ . '/sidebar.php'; ?>
<main class="col-md-9 col-lg-10 ur-page premium-admin-page">
    <div class="ur-workspace">
        <header class="dashboard-header no-print">
            <div class="header-icon-badge"><i class="fas fa-chart-bar" aria-hidden="true"></i></div>
            <div>
                <h1 class="dashboard-title">Report Center</h1>
                <p class="dashboard-subtitle">Create, filter and download inventory reports.</p>
            </div>
        </header>
        <section class="ur-controls filter-card no-print" aria-label="Report Center Builder">
            <form method="get" action="universal_report.php" id="urFilterForm" class="ur-form">
                <input type="hidden" name="module" value="<?= $h($activeModule) ?>">
                <input type="hidden" name="preset" id="urPresetInput" value="<?= $h($activePreset) ?>">

                <section class="rc-stage" aria-labelledby="rcSelect">
                    <div class="rc-stage-head">
                        <h2 id="rcSelect"><span>1</span>Select Report</h2>
                        <div class="rc-type">
                            <label class="visually-hidden" for="reportType">Report type</label>
                            <select class="form-select form-select-sm" id="reportType">
                                <?php foreach ($modules as $key=>$mod): ?>
                                <option value="<?= $h($moduleUrl($key)) ?>" <?= $activeModule===$key?'selected':'' ?>><?= $h($mod['label']) ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                    </div>
                    <?php if ($activeModule === 'custom'): ?>
                    <details id="rcSections" class="rc-fold">
                        <summary>Choose sections <small id="urSectionCountMeta"><?= count($meta['sections']) ?> selected</small></summary>
                    <div class="ur-step">
                        <div class="ur-step-head">
                            <span class="ur-step-label">Sections to include</span>
                            <div class="ur-dynamic-bulk">
                                <button type="button" class="ur-link-btn" id="urSelectAllBtn">Select all</button>
                                <span aria-hidden="true">·</span>
                                <button type="button" class="ur-link-btn" id="urClearAllBtn">Clear all</button>
                            </div>
                        </div>
                        <div class="ur-presets" role="group" aria-label="Report presets">
                            <span class="ur-step-label me-1">Quick templates</span>
                            <?php foreach ($presets as $pKey => $preset): ?>
                            <button type="button" class="ur-preset-btn <?= $activePreset === $pKey ? 'active' : '' ?>" data-preset="<?= $h($pKey) ?>" data-sections="<?= $h(implode(',', $preset['sections'])) ?>">
                                <?= $h($preset['label']) ?>
                            </button>
                            <?php endforeach; ?>
                        </div>
                        <div class="ur-grouped-sections">
                            <div class="ur-sec-group">
                                <span class="ur-sec-group-title">Inventory</span>
                                <div class="ur-section-checks">
                                    <?php foreach (['kpi' => 'Asset Overview', 'office_summary' => 'By Office', 'category_breakdown' => 'By Category', 'department_summary' => 'By Department', 'activity_summary' => 'Activity','events'=>'Activity details', 'asset_list' => 'Asset Register'] as $sKey => $sShort): ?>
                                    <label class="ur-check ur-check-pill">
                                        <input type="checkbox" name="sections[]" value="<?= $h($sKey) ?>" <?= isset($selectedSet[$sKey]) ? 'checked' : '' ?>>
                                        <span><?= $h($sShort) ?></span>
                                    </label>
                                    <?php endforeach; ?>
                                </div>
                            </div>
                            <div class="ur-sec-group">
                                <?php if ($canBuy): ?><span class="ur-sec-group-title">Purchases</span>
                                <div class="ur-section-checks">
                                    <?php foreach (['purchase_trend' => 'Monthly Spend', 'purchase_history' => 'Purchase History'] as $sKey => $sShort): ?>
                                    <label class="ur-check ur-check-pill">
                                        <input type="checkbox" name="sections[]" value="<?= $h($sKey) ?>" <?= isset($selectedSet[$sKey]) ? 'checked' : '' ?>>
                                        <span><?= $h($sShort) ?></span>
                                    </label>
                                    <?php endforeach; ?>
                                </div><?php endif; ?>
                            </div>
                        </div>
                    </div>
                    </details>
                    <?php endif; ?>

                    <?php if ($activeModule==='custom' || in_array('asset_list',$requestedSections ?? [],true)): ?>
                    <section id="assetColumns" aria-labelledby="columnHeading" <?= isset($selectedSet['asset_list']) ? '' : 'hidden' ?>>
                        <div class="rc-toolbar">
                            <strong id="columnHeading">Asset Columns</strong>
                            <span id="columnCount" role="status"></span>
                            <button type="button" class="ur-link-btn" id="columnsAll">Select All</button>
                            <button type="button" class="ur-link-btn" id="columnsNone">Clear All</button>
                        </div>
                        <p>Check columns to show them. Drag or use arrow keys to reorder.</p>
                        <div class="rc-fields-grid">
                        <?php foreach ($columnOrder as $key): ?>
                            <div data-column="<?= $key ?>">
                                <button type="button" class="rc-grip" aria-label="Move <?= $h($columns[$key]) ?>">⠿</button>
                                <label><input type="checkbox" name="columns[]" value="<?= $key ?>" <?= in_array($key,$chosen,true)?'checked':'' ?>> <?= $h($columns[$key]) ?></label>
                            </div>
                        <?php endforeach; ?>
                        </div>
                        <script type="application/json" id="columnData"><?= json_encode([
                            'labels'=>$columns,
                            'extra'=>array_map(static fn($r)=>array_diff_key($r,array_flip($chosen)), $report['asset_list']),
                        ], JSON_HEX_TAG | JSON_INVALID_UTF8_SUBSTITUTE) ?></script>
                    </section>
                    <?php endif; ?>
                </section>

                <section class="rc-stage" aria-labelledby="rcFilter">
                    <div class="rc-stage-head">
                        <h2 id="rcFilter"><span>2</span>Apply Filters</h2>
                    </div>
                    <div class="ur-filter-grid">
                        <label class="filter-label">Office
                            <select name="office" class="form-select form-select-sm">
                                <?php if (count($meta['available_offices']) > 1): ?>
                                <option value="">All offices</option>
                                <?php endif; ?>
                                <?php foreach ($meta['available_offices'] as $code => $name): ?>
                                <option value="<?= $h($code) ?>" <?= $meta['office_code'] === $code ? 'selected' : '' ?>><?= $h($name) ?> (<?= $h($code) ?>)</option>
                                <?php endforeach; ?>
                            </select>
                        </label>
                        <?php if (!$operations): ?><label class="filter-label">Category
                            <select name="category" class="form-select form-select-sm">
                                <option value="">All categories</option>
                                <?php foreach ($meta['available_categories'] as $cat): ?>
                                <option value="<?= $h($cat) ?>" <?= $meta['category'] === $cat ? 'selected' : '' ?>><?= $h($cat) ?></option>
                                <?php endforeach; ?>
                            </select>
                        </label>
                        <?php endif; if (!$operations && !$stockOnly && $activeModule!=="purchases"): ?><label class="filter-label">Department
                            <select name="department" class="form-select form-select-sm">
                                <option value="">All departments</option>
                                <?php foreach ($meta['available_departments'] as $dept): ?>
                                <option value="<?= $h($dept) ?>" <?= $meta['department'] === $dept ? 'selected' : '' ?>><?= $h($dept) ?></option>
                                <?php endforeach; ?>
                            </select>
                        </label>
                        <?php endif; ?>
                        <label class="filter-label">Search
                            <input name="q" class="form-control form-control-sm" value="<?= $h($search) ?>" placeholder="<?= $operations?'Reference, module or status':($activeModule==='purchases'?'Vendor, invoice or serial':'Find an asset') ?>">
                        </label>
                        <?php if (!$operations && $activeModule!=='purchases'): ?>
                        <label class="filter-label">Asset status<select name="status" class="form-select form-select-sm">
                            <option value="">All statuses</option>
                            <?php foreach ($meta['statuses'] as $st): ?><option <?= ($_GET['status']??'')===$st?'selected':'' ?>><?= $h($st) ?></option><?php endforeach; ?>
                        </select></label>
                        <?php endif; ?>
                    </div>
                    <?php if ($period): ?>
                    <details class="rc-fold rc-period" <?= $meta['since'] || $meta['until'] ? 'open' : '' ?>>
                        <summary>Date range</summary>
                        <div class="ur-filter-grid">
                        <label class="filter-label">Quick dates<select class="form-select form-select-sm" id="rcDates">
                            <option value="">Select period</option><option value="today">Today</option><option value="yesterday">Yesterday</option>
                            <option value="week">This week</option><option value="month">This month</option><option value="last">Last month</option><option value="year">This year</option><option value="all">All dates</option>
                        </select></label>
                        <label class="filter-label">From
                            <input type="date" name="since" class="form-control form-control-sm" value="<?= $h($meta['since']) ?>">
                        </label>
                        <label class="filter-label">To
                            <input type="date" name="until" class="form-control form-control-sm" value="<?= $h($meta['until']) ?>">
                        </label>
                        </div>
                        <?php if (in_array($activeModule, ['stock','custom'], true)): ?><small>Dates apply to activity and purchases only.</small><?php endif; ?>
                    </details>
                    <?php endif; ?>
                </section>

                <section class="rc-stage" aria-labelledby="rcGenerate">
                    <div class="rc-stage-head">
                        <h2 id="rcGenerate"><span>3</span>Generate &amp; Download</h2>
                    </div>
                    <div class="ur-toolbar-actions ur-page-options">
                        <label class="ur-inline-opt filter-label">Report title
                            <input type="text" name="title" id="urTitleInput" aria-label="Report title" class="form-control form-control-sm" maxlength="120" value="<?= $h($customTitle) ?>" placeholder="<?= $h($defaultModuleTitle) ?>" data-default-title="<?= $h($defaultModuleTitle) ?>">
                        </label>
                        <label class="ur-check ur-sig-check">
                            <input type="hidden" name="signatures" value="0">
                            <input type="checkbox" name="signatures" id="urSignaturesToggle" value="1" <?= $showSignatures ? 'checked' : '' ?>>
                            <span>Signatures</span>
                        </label>
                        <button type="button" class="btn btn-sm ur-btn-secondary" id="urOpenPageSetup"><i class="fas fa-file-alt me-1"></i>Page setup</button>
                    </div>
                    <dialog class="ur-page-setup-dialog" id="urPageSetupDialog" aria-labelledby="urPageSetupTitle">
                        <div class="ur-page-setup-head">
                            <div><span class="ur-setup-kicker">DOCUMENT SETTINGS</span><h3 id="urPageSetupTitle">Page setup</h3></div>
                            <button type="button" class="ur-dialog-close" id="urClosePageSetup" aria-label="Close page setup">&times;</button>
                        </div>
                        <div class="ur-page-setup-body">
                            <div class="ur-page-setup-fields">
                                <label>Paper size
                                    <select name="paper_size" id="urPaperSize" class="form-select form-select-sm">
                                        <?php foreach (['A4'=>'A4 · 210 × 297 mm','A3'=>'A3 · 297 × 420 mm','Letter'=>'Letter · 8.5 × 11 in','Legal'=>'Legal · 8.5 × 14 in'] as $size=>$label): ?>
                                        <option value="<?= $h($size) ?>" <?= $paperSize===$size?'selected':'' ?>><?= $h($label) ?></option>
                                        <?php endforeach; ?>
                                    </select>
                                </label>
                                <label>Orientation
                                    <select name="orientation" id="urOrientation" class="form-select form-select-sm">
                                        <option value="portrait" <?= $orientation==='portrait'?'selected':'' ?>>Portrait</option>
                                        <option value="landscape" <?= $orientation==='landscape'?'selected':'' ?>>Landscape</option>
                                    </select>
                                </label>
                                <fieldset class="ur-margin-fields"><legend>Margins <small>centimeters</small></legend>
                                    <?php foreach (['top'=>'Top','right'=>'Right','bottom'=>'Bottom','left'=>'Left'] as $edge=>$label): ?>
                                    <label><?= $h($label) ?>
                                        <input type="number" name="margin_<?= $h($edge) ?>" id="urMargin<?= ucfirst($edge) ?>" class="form-control form-control-sm" min="0" max="5" step="0.1" value="<?= $h(number_format($pageMargins[$edge],1,'.','')) ?>">
                                    </label>
                                    <?php endforeach; ?>
                                </fieldset>
                            </div>
                            <div class="ur-page-setup-preview-wrap" aria-live="polite">
                                <div class="ur-page-setup-preview" id="urPageSetupPreview" aria-label="Page margin preview">
                                    <div class="ur-page-setup-preview-content"></div>
                                </div>
                                <p id="urPageSetupSummary">A4 · Landscape · 1 cm margins</p>
                                <small>Long reports continue onto additional pages. Table headers repeat when a table flows to another page.</small>
                            </div>
                        </div>
                        <div class="ur-page-setup-footer">
                            <button type="button" class="btn btn-sm ur-btn-ghost" id="urCancelPageSetup">Cancel</button>
                            <button type="button" class="btn btn-sm ur-btn-primary" id="urApplyPageSetup">Apply</button>
                        </div>
                    </dialog>
                    <div class="ur-toolbar">
                        <div class="ur-toolbar-actions">
                            <a href="<?= $h('universal_report.php?module=' . urlencode($activeModule)) ?>" class="btn btn-sm ur-btn-ghost">Reset</a>
                            <button type="submit" class="btn btn-sm ur-btn-primary">Generate report</button>
                        </div>
                        <div class="ur-primary-actions">
                            <button type="button" class="btn btn-sm ur-btn-secondary" id="urCsv">CSV</button> <button type="button" class="btn btn-sm ur-btn-secondary" id="urExcelBtn"><i class="fas fa-file-excel me-1"></i>Excel</button>
                            <button type="button" class="btn btn-sm ur-btn-secondary" id="urPrintBtn"><i class="fas fa-print me-1"></i>Print / Save PDF</button>
                        </div>
                    </div>
                </section>
            </form>
        </section>

        <!-- Printable Report Center Sheet -->
        <article class="ur-sheet<?= $activeModule !== 'custom' ? ' ur-sheet-module' : '' ?>" id="universalReportSheet" style="--ur-margin-top:<?= $h(number_format($pageMargins['top'],1,'.','')) ?>cm;--ur-margin-right:<?= $h(number_format($pageMargins['right'],1,'.','')) ?>cm;--ur-margin-bottom:<?= $h(number_format($pageMargins['bottom'],1,'.','')) ?>cm;--ur-margin-left:<?= $h(number_format($pageMargins['left'],1,'.','')) ?>cm">
            <header class="ur-sheet-header">
                <div class="ur-brand">
                    <img src="img/logo_purbani.png" alt="Purbani Group" class="ur-logo" onerror="this.hidden=true">
                    <div>
                        <p class="ur-org">PURBANI GROUP · IT ASSET MANAGEMENT</p>
                        <h2><?= $h($reportTitle) ?></h2>
                    </div>
                </div>
                <dl class="ur-sheet-meta">
                    <div><dt>Office Scope</dt><dd><?= $h($meta['office_label']) ?></dd></div>
                    <?php if ($search!==''): ?><div><dt>Search</dt><dd><?= $h($search) ?></dd></div><?php endif; ?>
                    <?php if ($period): ?><div><dt>Activity Period</dt><dd><?= $h($meta['date_range_label']) ?></dd></div><?php endif; ?>
                    <?php if ($meta['category'] !== ''): ?><div><dt>Category</dt><dd><?= $h($meta['category']) ?></dd></div><?php endif; ?>
                    <?php if ($meta['department'] !== ''): ?><div><dt>Department</dt><dd><?= $h($meta['department']) ?></dd></div><?php endif; ?>
                    <div><dt>Generated By</dt><dd><?= $h($meta['generated_by']) ?></dd></div>
                    <div><dt>Generated At</dt><dd><?= $h($meta['generated_at']) ?></dd></div>
                </dl>
            </header>

            <p class="ur-empty no-print" id="urNoSectionsMsg" hidden>No sections selected. Check one or more sections above to include them in your report.</p>

            <?php if ($activeModule==='custom' || isset($selectedSet['kpi'])): ?>
            <section class="ur-section" data-section="kpi" <?= isset($selectedSet['kpi']) ? '' : 'hidden' ?>>
                <h3 data-base-title="Asset Overview"><span>Asset Overview</span><button type="button" class="ur-sec-remove no-print" data-remove-section="kpi" title="Remove this section">&times;</button></h3>
                <div class="ur-kpi-grid">
                    <div class="ur-kpi ur-kpi-total"><span>Total Units</span><strong><?= $fmt($kpi['total']) ?></strong></div>
                    <div class="ur-kpi"><span>Assigned</span><strong><?= $fmt($kpi['Assigned']) ?></strong></div>
                    <div class="ur-kpi"><span>New Stock</span><strong><?= $fmt($kpi['New stock']) ?></strong></div>
                    <div class="ur-kpi"><span>Old Stock</span><strong><?= $fmt($kpi['Old stock']) ?></strong></div>
                    <div class="ur-kpi"><span>Under Repair</span><strong><?= $fmt($kpi['Under repair']) ?></strong></div>
                    <div class="ur-kpi"><span>Unassigned</span><strong><?= $fmt($kpi['Unassigned']) ?></strong></div>
                    <div class="ur-kpi"><span>Scrap</span><strong><?= $fmt($kpi['Scrap']) ?></strong></div>
                    <?php if ($canBuy && $activeModule==="custom"): ?><div class="ur-kpi ur-kpi-spend"><span>Purchase Spend (Period)</span><strong><?= $h($bdt($kpi['purchase_spend_bdt'])) ?></strong></div><?php endif; ?>
                </div>
            </section>

            <?php endif; if ($activeModule==='custom' || isset($selectedSet['office_summary'])): ?>
            <section class="ur-section" data-section="office_summary" <?= isset($selectedSet['office_summary']) ? '' : 'hidden' ?>>
                <h3 data-base-title="Office-wise Inventory Summary"><span>Office-wise Inventory Summary</span><button type="button" class="ur-sec-remove no-print" data-remove-section="office_summary" title="Remove this section">&times;</button></h3>
                <div class="ur-table-wrap">
                    <table class="ur-table">
                        <thead>
                            <tr>
                                <th>Office / Company</th>
                                <th class="num">Assigned</th>
                                <th class="num">New Stock</th>
                                <th class="num">Old Stock</th>
                                <th class="num">Under Repair</th>
                                <th class="num">Scrap</th>
                                <th class="num">Unassigned</th>
                                <th class="num">Total</th>
                            </tr>
                        </thead>
                        <tbody>
                        <?php foreach ($report['office_summary'] as $row): ?>
                            <tr>
                                <td><strong><?= $h($row['name']) ?></strong> <span class="ur-code"><?= $h($row['code']) ?></span></td>
                                <td class="num"><?= $fmt($row['Assigned']) ?></td>
                                <td class="num"><?= $fmt($row['New stock']) ?></td>
                                <td class="num"><?= $fmt($row['Old stock']) ?></td>
                                <td class="num"><?= $fmt($row['Under repair']) ?></td>
                                <td class="num"><?= $fmt($row['Scrap']) ?></td>
                                <td class="num"><?= $fmt($row['Unassigned']) ?></td>
                                <td class="num"><strong><?= $fmt($row['total']) ?></strong></td>
                            </tr>
                        <?php endforeach; ?>
                        </tbody>
                        <tfoot>
                            <tr>
                                <td>Total</td>
                                <td class="num"><?= $fmt($kpi['Assigned']) ?></td>
                                <td class="num"><?= $fmt($kpi['New stock']) ?></td>
                                <td class="num"><?= $fmt($kpi['Old stock']) ?></td>
                                <td class="num"><?= $fmt($kpi['Under repair']) ?></td>
                                <td class="num"><?= $fmt($kpi['Scrap']) ?></td>
                                <td class="num"><?= $fmt($kpi['Unassigned']) ?></td>
                                <td class="num"><?= $fmt($kpi['total']) ?></td>
                            </tr>
                        </tfoot>
                    </table>
                </div>
            </section>

            <?php endif; if ($activeModule==='custom' || isset($selectedSet['category_breakdown'])): ?>
            <section class="ur-section" data-section="category_breakdown" <?= isset($selectedSet['category_breakdown']) ? '' : 'hidden' ?>>
                <h3 data-base-title="Category-wise Inventory Breakdown"><span>Category-wise Inventory Breakdown</span><button type="button" class="ur-sec-remove no-print" data-remove-section="category_breakdown" title="Remove this section">&times;</button></h3>
                <?php if (!$report['category_breakdown']): ?>
                <p class="ur-empty">No product records match the selected filters.</p>
                <?php else: ?>
                <div class="ur-table-wrap">
                    <table class="ur-table">
                        <thead>
                            <tr>
                                <th>Product Category</th>
                                <th class="num">Assigned</th>
                                <th class="num">New Stock</th>
                                <th class="num">Old Stock</th>
                                <th class="num">Under Repair</th>
                                <th class="num">Scrap</th>
                                <th class="num">Unassigned</th>
                                <th class="num">Total</th>
                            </tr>
                        </thead>
                        <tbody>
                        <?php foreach ($report['category_breakdown'] as $row): ?>
                            <tr>
                                <td><strong><?= $h($row['category']) ?></strong><progress aria-label="Share of inventory" value="<?= (int)$row['total'] ?>" max="<?= max(1,$kpi['total']) ?>"></progress></td>
                                <td class="num"><?= $fmt($row['Assigned']) ?></td>
                                <td class="num"><?= $fmt($row['New stock']) ?></td>
                                <td class="num"><?= $fmt($row['Old stock']) ?></td>
                                <td class="num"><?= $fmt($row['Under repair']) ?></td>
                                <td class="num"><?= $fmt($row['Scrap']) ?></td>
                                <td class="num"><?= $fmt($row['Unassigned']) ?></td>
                                <td class="num"><strong><?= $fmt($row['total']) ?></strong></td>
                            </tr>
                        <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
                <?php endif; ?>
            </section>

            <?php endif; if ($activeModule==='custom' || isset($selectedSet['activity_summary'])): ?>
            <section class="ur-section" data-section="activity_summary" <?= isset($selectedSet['activity_summary']) ? '' : 'hidden' ?>>
                <h3 data-base-title="Office Activity &amp; Operations Summary"><span>Office Activity &amp; Operations Summary <small>(<?= $h($meta['date_range_label']) ?>)</small></span><button type="button" class="ur-sec-remove no-print" data-remove-section="activity_summary" title="Remove this section">&times;</button></h3>
                <?php if (!$report['activity_summary']): ?>
                <p class="ur-empty">No activity modules available for this account.</p>
                <?php else: ?>
                <div class="ur-table-wrap">
                    <table class="ur-table">
                        <thead>
                            <tr>
                                <th>Module</th>
                                <th class="num">Total Count / Units</th>
                                <th class="num">Amount (BDT)</th>
                                <th>Status Breakdown</th>
                            </tr>
                        </thead>
                        <tbody>
                        <?php foreach ($report['activity_summary'] as $row): ?>
                            <tr>
                                <td><strong><?= $h($row['module']) ?></strong></td>
                                <td class="num"><strong><?= $fmt($row['total_qty']) ?></strong></td>
                                <td class="num"><?= $row['is_financial'] ? $h($bdt($row['amount_bdt'])) : '—' ?></td>
                                <td><?= $h($row['breakdown']) ?></td>
                            </tr>
                        <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
                <?php endif; ?>
            </section>

            <?php endif; if ($activeModule==='custom' || isset($selectedSet['purchase_trend'])): ?>
            <section class="ur-section" data-section="purchase_trend" <?= isset($selectedSet['purchase_trend']) ? '' : 'hidden' ?>>
                <h3 data-base-title="Monthly Purchase Spend"><span>Monthly Purchase Spend <small>(Selected period)</small></span><button type="button" class="ur-sec-remove no-print" data-remove-section="purchase_trend" title="Remove this section">&times;</button></h3>
                <?php if (!$report['purchase_trend']): ?>
                <p class="ur-empty">No purchase records in the selected period.</p>
                <?php else: ?>
                <div class="ur-table-wrap">
                    <table class="ur-table">
                        <thead>
                            <tr>
                                <th>Month</th>
                                <th class="num">Purchased Units</th>
                                <th class="num">Total Spend (BDT)</th>
                            </tr>
                        </thead>
                        <tbody>
                        <?php
                        $trendUnits = 0;
                        $trendSpend = 0.0;
                        foreach ($report['purchase_trend'] as $row):
                            $trendUnits += (int)$row['qty'];
                            $trendSpend += (float)$row['amount_bdt'];
                        ?>
                            <tr>
                                <td class="ur-mono"><?= $h($row['month']) ?></td>
                                <td class="num"><?= $fmt($row['qty']) ?></td>
                                <td class="num"><strong><?= $h($bdt($row['amount_bdt'])) ?></strong></td>
                            </tr>
                        <?php endforeach; ?>
                        </tbody>
                        <tfoot>
                            <tr>
                                <td>Total (Shown Months)</td>
                                <td class="num"><?= $fmt($trendUnits) ?></td>
                                <td class="num"><?= $h($bdt($trendSpend)) ?></td>
                            </tr>
                        </tfoot>
                    </table>
                </div>
                <?php endif; ?>
            </section>

            <?php endif; if ($activeModule==='custom' || isset($selectedSet['purchase_history'])): ?>
            <section class="ur-section" data-section="purchase_history" <?= isset($selectedSet['purchase_history']) ? '' : 'hidden' ?>>
                <h3 data-base-title="Purchase History"><span>Purchase History <small>(<?= $fmt($meta['purchase_history_total'] ?? count($report['purchase_history'] ?? [])) ?> records<?= !empty($meta['purchase_history_capped']) ? ', showing first ' . $fmt(count($report['purchase_history'])) : '' ?> · <?= $h($meta['date_range_label']) ?>)</small></span><button type="button" class="ur-sec-remove no-print" data-remove-section="purchase_history" title="Remove this section">&times;</button></h3>
                <?php if (empty($report['purchase_history'])): ?>
                <p class="ur-empty">No purchase history records match the selected filters.</p>
                <?php else: ?>
                <div class="ur-table-wrap">
                    <table class="ur-table ur-table-compact">
                        <thead>
                            <tr>
                                <th>#</th>
                                <th>Date</th>
                                <th>Office</th>
                                <th>Category</th>
                                <th>Product / Model</th>
                                <th>Tag / Serial</th>
                                <th>Vendor</th>
                                <th>Invoice / challan</th><th>Requisition</th>
                                <th class="num">Qty</th>
                                <th class="num">Unit Price</th>
                                <th class="num">Total Cost</th>
                            </tr>
                        </thead>
                        <tbody>
                        <?php
                        $phQty = 0; $phCost = 0.0;
                        foreach ($report['purchase_history'] as $i => $row):
                            $phQty += (int)$row['qty'];
                            $phCost += (float)$row['total_cost_bdt'];
                            $tagSerial = trim($row['asset_tag'] . ($row['asset_tag'] !== '' && $row['serial_no'] !== '' ? ' / ' : '') . $row['serial_no']);
                        ?>
                            <tr>
                                <td class="ur-mono"><?= $i + 1 ?></td>
                                <td class="ur-mono text-nowrap"><?= $h($row['date'] ?: '—') ?></td>
                                <td><span class="ur-code"><?= $h($row['office']) ?></span></td>
                                <td><?= $h($row['category']) ?></td>
                                <td><?= $h($row['product'] ?: '—') ?></td>
                                <td class="ur-mono"><?= $h($tagSerial ?: '—') ?></td>
                                <td><?= $h($row['vendor'] ?: '—') ?></td>
                                <td><?= $h($row['invoice'] ?: '—') ?></td><td><?= $h($row['requisition_id'] ?: '—') ?></td>
                                <td class="num"><?= $fmt($row['qty']) ?></td>
                                <td class="num"><?= $row['unit_price_bdt'] > 0 ? $h($bdt($row['unit_price_bdt'])) : '—' ?></td>
                                <td class="num"><strong><?= $row['total_cost_bdt'] > 0 ? $h($bdt($row['total_cost_bdt'])) : '—' ?></strong></td>
                            </tr>
                        <?php endforeach; ?>
                        </tbody>
                        <tfoot>
                            <tr>
                                <td colspan="9">Total</td>
                                <td class="num"><?= $fmt($phQty) ?></td>
                                <td></td>
                                <td class="num"><?= $h($bdt($phCost)) ?></td>
                            </tr>
                        </tfoot>
                    </table>
                </div>
                <?php endif; ?>
            </section>

            <?php endif; if ($activeModule==='custom' || isset($selectedSet['department_summary'])): ?>
            <section class="ur-section" data-section="department_summary" <?= isset($selectedSet['department_summary']) ? '' : 'hidden' ?>>
                <h3 data-base-title="Department Breakdown"><span>Department Breakdown</span><button type="button" class="ur-sec-remove no-print" data-remove-section="department_summary" title="Remove this section">&times;</button></h3>
                <?php if (!$report['department_summary']): ?>
                <p class="ur-empty">No department assignment or employee records found.</p>
                <?php else: ?>
                <div class="ur-table-wrap">
                    <table class="ur-table">
                        <thead>
                            <tr>
                                <th>Department</th>
                                <th class="num">Assigned Assets</th>
                                <th class="num">Employees</th>
                            </tr>
                        </thead>
                        <tbody>
                        <?php foreach ($report['department_summary'] as $row): ?>
                            <tr>
                                <td><strong><?= $h($row['department']) ?></strong></td>
                                <td class="num"><?= $fmt($row['assigned_assets']) ?></td>
                                <td class="num"><?= $fmt($row['employees']) ?></td>
                            </tr>
                        <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
                <?php endif; ?>
            </section>

            <?php endif; require __DIR__.'/partials/report_center_details.php'; ?>
            <footer class="ur-signatures" id="urSignaturesBlock" <?= $showSignatures ? '' : 'hidden' ?>>
                <div class="ur-sig-col"><span>Prepared By</span><small><?= $h($meta['generated_by']) ?></small></div>
                <div class="ur-sig-col"><span>Checked By</span><small>IT Operations</small></div>
                <div class="ur-sig-col"><span>Approved By</span><small>Management / HOD</small></div>
            </footer>
        </article>
    </div>
</main>
</div></div>

<script src="js/xlsx.full.min.js"></script>
<script src="js/universal_report.js?v=<?= filemtime(__DIR__ . '/js/universal_report.js') ?>" defer></script>
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>
