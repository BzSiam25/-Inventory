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
$presets = universal_report_presets();
$activePreset = trim((string)($_GET['preset'] ?? ''));
$requestedSections = $_GET['sections'] ?? null;
if ($activePreset !== '' && isset($presets[$activePreset]) && !is_array($requestedSections)) {
    $requestedSections = $presets[$activePreset]['sections'];
}
$orientation = ($_GET['orientation'] ?? 'landscape') === 'portrait' ? 'portrait' : 'landscape';
$showSignatures = ($_GET['signatures'] ?? '1') !== '0';
$customTitle = trim((string)($_GET['title'] ?? ''));

$report = universal_report_build($pdo, [
    'office' => $_GET['office'] ?? '',
    'category' => $_GET['category'] ?? '',
    'department' => $_GET['department'] ?? '',
    'since' => $_GET['since'] ?? '',
    'until' => $_GET['until'] ?? '',
    'sections' => $requestedSections,
]);

if (($_GET['format'] ?? '') === 'json') {
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode($report, JSON_THROW_ON_ERROR | JSON_INVALID_UTF8_SUBSTITUTE | JSON_UNESCAPED_UNICODE);
    exit;
}

$meta = $report['meta'];
$selectedSet = array_flip($meta['sections']);
$kpi = $report['kpi'];
$reportTitle = $customTitle !== ''
    ? $customTitle
    : ($activePreset !== '' && isset($presets[$activePreset])
        ? $presets[$activePreset]['label']
        : 'Universal IT Inventory Report');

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
<style id="urPageRule">@page { size: A4 <?= $orientation === 'portrait' ? 'portrait' : 'landscape' ?>; margin: 0 !important; }</style>
</head>
<body class="ur-body">
<div class="container-fluid p-0"><div class="row g-0">
<?php require __DIR__ . '/sidebar.php'; ?>
<main class="col-md-9 col-lg-10 ur-page">
    <div class="ur-workspace">
        <!-- Screen-only Minimal Builder Controls -->
        <section class="ur-controls no-print" aria-label="Universal Report Builder">
            <header class="ur-controls-head">
                <div class="ur-title-group">
                    <div>
                        <p class="ur-eyebrow">PRODUCT TRACKING · <span>Universal Report</span></p>
                        <h1>Universal Report</h1>
                    </div>
                </div>
                <div class="ur-primary-actions">
                    <button type="button" class="btn btn-sm ur-btn-secondary" id="urExcelBtn"><i class="fas fa-file-excel me-1"></i>Export Excel</button>
                    <button type="button" class="btn btn-sm ur-btn-primary" id="urPrintBtn"><i class="fas fa-print me-1"></i>Print / Save PDF</button>
                </div>
            </header>

            <form method="get" action="universal_report.php" id="urFilterForm" class="ur-form">
                <input type="hidden" name="preset" id="urPresetInput" value="<?= $h($activePreset) ?>">

                <div class="ur-bar-top">
                    <div class="ur-presets" role="group" aria-label="Report presets">
                        <?php foreach ($presets as $pKey => $preset): ?>
                        <button type="button" class="ur-preset-btn <?= $activePreset === $pKey ? 'active' : '' ?>" data-preset="<?= $h($pKey) ?>" data-sections="<?= $h(implode(',', $preset['sections'])) ?>">
                            <?= $h($preset['label']) ?>
                        </button>
                        <?php endforeach; ?>
                    </div>
                    <div class="ur-form-actions">
                        <a href="universal_report.php" class="btn btn-sm ur-btn-ghost">Reset</a>
                        <button type="submit" class="btn btn-sm ur-btn-primary">Apply</button>
                    </div>
                </div>

                <div class="ur-filter-grid">
                    <label>Office
                        <select name="office" class="form-select form-select-sm">
                            <?php if (count($meta['available_offices']) > 1): ?>
                            <option value="">All accessible offices</option>
                            <?php endif; ?>
                            <?php foreach ($meta['available_offices'] as $code => $name): ?>
                            <option value="<?= $h($code) ?>" <?= $meta['office_code'] === $code ? 'selected' : '' ?>><?= $h($name) ?> (<?= $h($code) ?>)</option>
                            <?php endforeach; ?>
                        </select>
                    </label>
                    <label>Category
                        <select name="category" class="form-select form-select-sm">
                            <option value="">All categories</option>
                            <?php foreach ($meta['available_categories'] as $cat): ?>
                            <option value="<?= $h($cat) ?>" <?= $meta['category'] === $cat ? 'selected' : '' ?>><?= $h($cat) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </label>
                    <label>Department
                        <select name="department" class="form-select form-select-sm">
                            <option value="">All departments</option>
                            <?php foreach ($meta['available_departments'] as $dept): ?>
                            <option value="<?= $h($dept) ?>" <?= $meta['department'] === $dept ? 'selected' : '' ?>><?= $h($dept) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </label>
                    <label>From
                        <input type="date" name="since" class="form-control form-control-sm" value="<?= $h($meta['since']) ?>">
                    </label>
                    <label>To
                        <input type="date" name="until" class="form-control form-control-sm" value="<?= $h($meta['until']) ?>">
                    </label>
                </div>

                <details class="ur-customize">
                    <summary>
                        <span><i class="fas fa-sliders-h me-1" aria-hidden="true"></i>Customize sections, title &amp; print layout</span>
                        <span class="ur-customize-meta"><?= count($meta['sections']) ?> sections · A4 <?= $h(ucfirst($orientation)) ?></span>
                    </summary>
                    <div class="ur-customize-body">
                        <div class="ur-section-checks">
                            <?php foreach ($allSections as $sKey => $sInfo): ?>
                            <label class="ur-check">
                                <input type="checkbox" name="sections[]" value="<?= $h($sKey) ?>" <?= isset($selectedSet[$sKey]) ? 'checked' : '' ?>>
                                <span><?= $h($sInfo['label']) ?></span>
                            </label>
                            <?php endforeach; ?>
                        </div>
                        <div class="ur-options-bar">
                            <label class="ur-inline-opt">
                                Report title
                                <input type="text" name="title" class="form-control form-control-sm" maxlength="120" value="<?= $h($customTitle) ?>" placeholder="Universal IT Inventory Report">
                            </label>
                            <label class="ur-inline-opt">
                                Layout
                                <select name="orientation" id="urOrientation" class="form-select form-select-sm">
                                    <option value="landscape" <?= $orientation === 'landscape' ? 'selected' : '' ?>>A4 Landscape</option>
                                    <option value="portrait" <?= $orientation === 'portrait' ? 'selected' : '' ?>>A4 Portrait</option>
                                </select>
                            </label>
                            <label class="ur-check ur-sig-check">
                                <input type="hidden" name="signatures" value="0">
                                <input type="checkbox" name="signatures" id="urSignaturesToggle" value="1" <?= $showSignatures ? 'checked' : '' ?>>
                                <span>Signature block</span>
                            </label>
                        </div>
                    </div>
                </details>
            </form>
        </section>

        <!-- Printable Universal Report Sheet -->
        <article class="ur-sheet" id="universalReportSheet">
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
                    <div><dt>Activity Period</dt><dd><?= $h($meta['date_range_label']) ?></dd></div>
                    <?php if ($meta['category'] !== ''): ?><div><dt>Category</dt><dd><?= $h($meta['category']) ?></dd></div><?php endif; ?>
                    <?php if ($meta['department'] !== ''): ?><div><dt>Department</dt><dd><?= $h($meta['department']) ?></dd></div><?php endif; ?>
                    <div><dt>Generated By</dt><dd><?= $h($meta['generated_by']) ?></dd></div>
                    <div><dt>Generated At</dt><dd><?= $h($meta['generated_at']) ?></dd></div>
                </dl>
            </header>

            <?php if (isset($selectedSet['kpi'])): ?>
            <section class="ur-section">
                <h3>1. Executive KPI Summary</h3>
                <div class="ur-kpi-grid">
                    <div class="ur-kpi ur-kpi-total"><span>Total Units</span><strong><?= $fmt($kpi['total']) ?></strong></div>
                    <div class="ur-kpi"><span>Assigned</span><strong><?= $fmt($kpi['Assigned']) ?></strong></div>
                    <div class="ur-kpi"><span>New Stock</span><strong><?= $fmt($kpi['New stock']) ?></strong></div>
                    <div class="ur-kpi"><span>Old Stock</span><strong><?= $fmt($kpi['Old stock']) ?></strong></div>
                    <div class="ur-kpi"><span>Under Repair</span><strong><?= $fmt($kpi['Under repair']) ?></strong></div>
                    <div class="ur-kpi"><span>Scrap</span><strong><?= $fmt($kpi['Scrap']) ?></strong></div>
                    <div class="ur-kpi ur-kpi-spend"><span>Purchase Spend (Period)</span><strong><?= $h($bdt($kpi['purchase_spend_bdt'])) ?></strong></div>
                </div>
            </section>
            <?php endif; ?>

            <?php if (isset($selectedSet['office_summary'])): ?>
            <section class="ur-section">
                <h3>Office-wise Inventory Summary</h3>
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
            <?php endif; ?>

            <?php if (isset($selectedSet['category_breakdown'])): ?>
            <section class="ur-section">
                <h3>Category-wise Inventory Breakdown</h3>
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
                                <th class="num">Total</th>
                            </tr>
                        </thead>
                        <tbody>
                        <?php foreach ($report['category_breakdown'] as $row): ?>
                            <tr>
                                <td><strong><?= $h($row['category']) ?></strong></td>
                                <td class="num"><?= $fmt($row['Assigned']) ?></td>
                                <td class="num"><?= $fmt($row['New stock']) ?></td>
                                <td class="num"><?= $fmt($row['Old stock']) ?></td>
                                <td class="num"><?= $fmt($row['Under repair']) ?></td>
                                <td class="num"><?= $fmt($row['Scrap']) ?></td>
                                <td class="num"><strong><?= $fmt($row['total']) ?></strong></td>
                            </tr>
                        <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
                <?php endif; ?>
            </section>
            <?php endif; ?>

            <?php if (isset($selectedSet['activity_summary'])): ?>
            <section class="ur-section">
                <h3>Office Activity &amp; Operations Summary <small>(<?= $h($meta['date_range_label']) ?>)</small></h3>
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
            <?php endif; ?>

            <?php if (isset($selectedSet['purchase_trend'])): ?>
            <section class="ur-section">
                <h3>Monthly Purchase Spend <small>(Latest 12 months with purchases)</small></h3>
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
            <?php endif; ?>

            <?php if (isset($selectedSet['department_summary'])): ?>
            <section class="ur-section">
                <h3>Department Breakdown</h3>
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
            <?php endif; ?>

            <?php if (isset($selectedSet['asset_list'])): ?>
            <section class="ur-section">
                <h3>Detailed Asset Register <small>(Showing <?= count($report['asset_list']) ?> of <?= $fmt($meta['asset_list_total']) ?> units<?= $meta['asset_list_capped'] ? ' · capped at 500 for print safety; use filters to narrow' : '' ?>)</small></h3>
                <?php if (!$report['asset_list']): ?>
                <p class="ur-empty">No asset records match the selected filters.</p>
                <?php else: ?>
                <div class="ur-table-wrap">
                    <table class="ur-table ur-table-compact">
                        <thead>
                            <tr>
                                <th>Office</th>
                                <th>Category</th>
                                <th>Asset Tag</th>
                                <th>Product Serial</th>
                                <th>Brand / Model</th>
                                <th>Key Specs</th>
                                <th>Holder / Dept</th>
                                <th>Status</th>
                                <th class="num">Qty</th>
                            </tr>
                        </thead>
                        <tbody>
                        <?php foreach ($report['asset_list'] as $item): ?>
                            <tr>
                                <td><span class="ur-code"><?= $h($item['office']) ?></span></td>
                                <td><?= $h($item['category']) ?></td>
                                <td class="ur-mono"><?= $h($item['tag'] ?: '—') ?></td>
                                <td class="ur-mono"><?= $h($item['serial'] ?: '—') ?></td>
                                <td><?= $h($item['product'] ?: '—') ?></td>
                                <td><?= $h($item['spec'] ?: '—') ?></td>
                                <td><?= $h(trim($item['holder'] . ($item['department'] !== '' && !str_contains($item['holder'], $item['department']) ? ' · ' . $item['department'] : '')) ?: '—') ?></td>
                                <td><?= $h($item['status']) ?></td>
                                <td class="num"><?= $fmt($item['qty']) ?></td>
                            </tr>
                        <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
                <?php endif; ?>
            </section>
            <?php endif; ?>

            <footer class="ur-signatures" id="urSignaturesBlock" <?= $showSignatures ? '' : 'hidden' ?>>
                <div class="ur-sig-col"><span>Prepared By</span><small><?= $h($meta['generated_by']) ?></small></div>
                <div class="ur-sig-col"><span>Checked By</span><small>IT Operations</small></div>
                <div class="ur-sig-col"><span>Approved By</span><small>Management / HOD</small></div>
            </footer>
        </article>
    </div>
</main>
</div></div>
<script>window.universalReportData = <?= json_encode($report, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_INVALID_UTF8_SUBSTITUTE) ?>; window.universalReportTitle = <?= json_encode($reportTitle, JSON_HEX_TAG | JSON_HEX_AMP) ?>;</script>
<script src="js/xlsx.full.min.js"></script>
<script src="js/universal_report.js?v=<?= filemtime(__DIR__ . '/js/universal_report.js') ?>" defer></script>
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>
