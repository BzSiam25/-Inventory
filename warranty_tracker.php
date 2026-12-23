<?php
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}
if (!isset($_SESSION['logged_in']) || !$_SESSION['logged_in']) {
    require_once __DIR__ . '/login_required.php';
    inventory_login_required();
}

require_once __DIR__ . '/config.php';
require_once __DIR__ . '/warranty_helper.php';

$isSuperAdmin = is_super_admin();
$userCompany = get_user_company() ?: 'HO';
$allCompanies = function_exists('get_factory_names') ? get_factory_names() : [];

$filters = [
    'office' => $isSuperAdmin ? trim((string)($_GET['office'] ?? '')) : $userCompany,
    'category' => trim((string)($_GET['category'] ?? '')),
    'status' => trim((string)($_GET['status'] ?? '')),
    'search' => trim((string)($_GET['search'] ?? '')),
    'sort' => trim((string)($_GET['sort'] ?? 'soonest')),
];

$result = warranty_collect_products($pdo, $filters);
$items = $result['items'];
$summary = $result['summary'];
$categories = $result['categories'];

if (($_GET['export'] ?? '') === 'xlsx') {
    require_once __DIR__ . '/vendor/autoload.php';
    $spreadsheet = new \PhpOffice\PhpSpreadsheet\Spreadsheet();
    $sheet = $spreadsheet->getActiveSheet();
    $sheet->setTitle('Warranty Tracker');
    $headers = ['#', 'Office', 'Category', 'Asset Tag', 'Hardware Serial', 'Product & Model', 'Purchase Date', 'Warranty Period', 'Expiry Date', 'Remaining / Status', 'Days Left'];
    $sheet->fromArray($headers, null, 'A1');
    $lastCol = 'K';
    $sheet->getStyle('A1:' . $lastCol . '1')->applyFromArray([
        'font' => ['bold' => true, 'color' => ['rgb' => 'FFFFFF']],
        'fill' => [
            'fillType' => \PhpOffice\PhpSpreadsheet\Style\Fill::FILL_SOLID,
            'startColor' => ['rgb' => '193454'],
        ],
    ]);
    $rNum = 2;
    foreach ($items as $idx => $it) {
        $sheet->setCellValue('A' . $rNum, $idx + 1);
        $sheet->setCellValue('B' . $rNum, $it['office']);
        $sheet->setCellValue('C' . $rNum, $it['category']);
        $sheet->setCellValueExplicit('D' . $rNum, $it['tag'], \PhpOffice\PhpSpreadsheet\Cell\DataType::TYPE_STRING);
        $sheet->setCellValueExplicit('E' . $rNum, $it['serial'], \PhpOffice\PhpSpreadsheet\Cell\DataType::TYPE_STRING);
        $sheet->setCellValue('F' . $rNum, trim($it['product'] . ($it['brand_model'] && $it['brand_model'] !== $it['product'] ? ' · ' . $it['brand_model'] : '')));
        $sheet->setCellValue('G' . $rNum, $it['purchase_date'] ?: '—');
        $sheet->setCellValue('H' . $rNum, $it['warranty_period'] ?: '—');
        $sheet->setCellValue('I' . $rNum, $it['expiry_date'] ?: '—');
        $sheet->setCellValue('J' . $rNum, $it['status_label']);
        $sheet->setCellValue('K' . $rNum, $it['days_remaining'] !== null ? $it['days_remaining'] : '');
        $rNum++;
    }
    foreach (range('A', 'K') as $colLetter) {
        $sheet->getColumnDimension($colLetter)->setAutoSize(true);
    }
    $filename = 'Warranty_Tracker_' . date('Ymd_His') . '.xlsx';
    header('Content-Type: application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
    header('Content-Disposition: attachment; filename="' . $filename . '"');
    header('Cache-Control: max-age=0');
    $writer = new \PhpOffice\PhpSpreadsheet\Writer\Xlsx($spreadsheet);
    $writer->save('php://output');
    exit;
}

$h = static fn($v): string => htmlspecialchars((string)$v, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Warranty Tracker — Purbani IT Inventory</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.7.2/css/all.min.css" rel="stylesheet">
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&family=JetBrains+Mono:wght@400;500;600&display=swap" rel="stylesheet">
    <link href="css/universal_report.css?v=<?= filemtime(__DIR__ . '/css/universal_report.css') ?>" rel="stylesheet">
    <style>
        :root {
            --wt-bg: #f8f9fb;
            --wt-surface: #ffffff;
            --wt-border: #e6e9ef;
            --wt-navy: #193454;
            --wt-brand: #2459ba;
            --wt-muted: #5e738e;
            --wt-soft: #eef4ff;
        }
        body {
            background: var(--wt-bg);
            color: var(--wt-navy);
            font-family: 'Inter', system-ui, -apple-system, sans-serif;
            font-size: 13px;
        }
        .font-mono { font-family: 'JetBrains Mono', ui-monospace, monospace !important; }
        .wt-page { padding: clamp(16px, 2.2vw, 28px); min-height: 100vh; }
        .wt-shell { max-width: 1440px; margin: 0 auto; display: grid; gap: 16px; }
        .wt-header {
            display: flex;
            flex-wrap: wrap;
            align-items: flex-end;
            justify-content: space-between;
            gap: 12px;
            padding-bottom: 14px;
            border-bottom: 1px solid var(--wt-border);
        }
        .wt-eyebrow {
            margin: 0 0 2px;
            font-size: 10.5px;
            font-weight: 600;
            letter-spacing: .08em;
            text-transform: uppercase;
            color: var(--wt-muted);
        }
        .wt-eyebrow span { color: var(--wt-brand); }
        .wt-title {
            margin: 0;
            font-size: 20px;
            font-weight: 650;
            letter-spacing: -.02em;
            color: var(--wt-navy);
            display: inline-flex;
            align-items: center;
            gap: 10px;
        }
        .wt-pill {
            font-size: 11px;
            font-weight: 600;
            color: var(--wt-navy);
            background: var(--wt-soft);
            border: 1px solid #c7d9f7;
            border-radius: 999px;
            padding: 2px 9px;
        }
        .wt-actions { display: flex; flex-wrap: wrap; gap: 8px; }
        .wt-btn {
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
            border: 1px solid #c5d4e8;
            background: var(--wt-surface);
            color: var(--wt-navy);
        }
        .wt-btn:hover { background: var(--wt-soft); border-color: var(--wt-brand); color: var(--wt-brand); }
        .wt-btn-primary { background: var(--wt-navy); border-color: var(--wt-navy); color: #fff; font-weight: 600; }
        .wt-btn-primary:hover { background: var(--wt-brand); border-color: var(--wt-brand); color: #fff; }
        .wt-kpi-strip {
            display: grid;
            grid-template-columns: repeat(5, minmax(0, 1fr));
            background: var(--wt-surface);
            border: 1px solid var(--wt-border);
            border-top: 3px solid var(--wt-navy);
            border-radius: 10px;
            overflow: hidden;
        }
        .wt-kpi-cell { padding: 12px 16px; display: flex; flex-direction: column; gap: 2px; text-decoration: none; color: inherit; }
        .wt-kpi-cell + .wt-kpi-cell { border-left: 1px solid var(--wt-border); }
        .wt-kpi-cell:hover { background: #f8fafc; }
        .wt-kpi-label { font-size: 10.5px; font-weight: 600; text-transform: uppercase; letter-spacing: .05em; color: var(--wt-muted); }
        .wt-kpi-val { font-size: 18px; font-weight: 700; color: var(--wt-navy); }
        @media (max-width: 767px) {
            .wt-kpi-strip { grid-template-columns: repeat(2, minmax(0, 1fr)); }
        }
        .wt-filter-card {
            background: var(--wt-surface);
            border: 1px solid var(--wt-border);
            border-radius: 10px;
            padding: 14px 16px;
        }
        .wt-ctrl-label { display: block; font-size: 11px; font-weight: 600; color: var(--wt-muted); margin-bottom: 4px; }
        .wt-table-card {
            background: var(--wt-surface);
            border: 1px solid var(--wt-border);
            border-radius: 10px;
            overflow: hidden;
        }
        .wt-scroll { max-height: 66vh; overflow: auto; }
        .wt-table { width: 100%; border-collapse: separate; border-spacing: 0; font-size: 12.5px; }
        .wt-table thead th {
            position: sticky;
            top: 0;
            z-index: 4;
            background: var(--wt-navy);
            color: #fff;
            font-size: 11px;
            font-weight: 600;
            text-transform: uppercase;
            letter-spacing: .04em;
            padding: 11px 12px;
            border-bottom: 2px solid var(--wt-brand);
            white-space: nowrap;
        }
        .wt-table tbody td { padding: 10px 12px; border-bottom: 1px solid #f1f5f9; vertical-align: middle; }
        .wt-table tbody tr:hover td { background: #f4f7fc; }
        .wt-badge {
            display: inline-flex;
            align-items: center;
            padding: 2px 8px;
            border-radius: 999px;
            font-size: 11px;
            font-weight: 600;
            white-space: nowrap;
        }
        .wt-status-active { background: #ecfdf5; color: #047857; border: 1px solid #a7f3d0; }
        .wt-status-expiring_soon { background: #fffbeb; color: #b45309; border: 1px solid #fde68a; }
        .wt-status-expired { background: #fef2f2; color: #b91c1c; border: 1px solid #fecaca; }
        .wt-status-not_recorded { background: #f1f5f9; color: #475569; border: 1px solid #cbd5e1; }
        /* Custom Dropdown UI (.wt-combo) */
        .wt-combo { position: relative; width: 100%; }
        .wt-combo-trigger {
            width: 100%;
            height: 33px;
            padding: 0 28px 0 10px;
            background: #ffffff;
            border: 1px solid #cbd5e1;
            border-radius: 8px;
            font-size: 12px;
            color: var(--wt-navy);
            text-align: left;
            white-space: nowrap;
            overflow: hidden;
            text-overflow: ellipsis;
            cursor: pointer;
            position: relative;
            display: flex;
            align-items: center;
            transition: border-color 0.15s ease, box-shadow 0.15s ease;
        }
        .wt-combo-trigger:hover { border-color: #94a3b8; }
        .wt-combo.open .wt-combo-trigger,
        .wt-combo-trigger:focus {
            outline: none;
            border-color: var(--wt-brand);
            box-shadow: 0 0 0 3px rgba(36, 89, 186, 0.12);
        }
        .wt-combo-caret {
            position: absolute;
            right: 9px;
            top: 50%;
            transform: translateY(-50%);
            font-size: 10px;
            color: var(--wt-muted);
            pointer-events: none;
            transition: transform 0.15s ease;
        }
        .wt-combo.open .wt-combo-caret {
            transform: translateY(-50%) rotate(180deg);
            color: var(--wt-brand);
        }
        .wt-combo-menu {
            position: fixed;
            background: #ffffff;
            border: 1px solid #cbd5e1;
            border-radius: 10px;
            box-shadow: 0 12px 28px rgba(15, 23, 42, 0.16);
            z-index: 2060;
            display: none;
            flex-direction: column;
            max-height: 260px;
            overflow: hidden;
        }
        .wt-combo-search-wrap {
            padding: 7px 8px;
            border-bottom: 1px solid #e2e8f0;
            background: #f8fafc;
            flex-shrink: 0;
        }
        .wt-combo-search {
            width: 100%;
            height: 28px;
            padding: 0 8px;
            font-size: 12px;
            border: 1px solid #cbd5e1;
            border-radius: 6px;
            outline: none;
            background: #ffffff;
        }
        .wt-combo-search:focus { border-color: var(--wt-brand); }
        .wt-combo-list {
            flex: 1 1 auto;
            min-height: 0;
            max-height: 200px;
            overflow-y: auto;
            padding: 4px;
            scrollbar-width: thin;
        }
        .wt-combo-item {
            width: 100%;
            border: 0;
            background: transparent;
            text-align: left;
            padding: 6px 9px;
            border-radius: 6px;
            font-size: 12px;
            color: #334155;
            cursor: pointer;
            display: block;
        }
        .wt-combo-item:hover { background: var(--wt-soft); color: var(--wt-navy); }
        .wt-combo-item.active { background: var(--wt-navy); color: #ffffff; font-weight: 600; }
        .wt-combo-empty { padding: 10px; text-align: center; font-size: 11.5px; color: #94a3b8; }
        @page { size: A4 landscape; margin: 0 !important; }
        @media print {
            .sidebar-column, .sidebar-backdrop, .inventory-sidebar-resizer, #superAdminSystemPausedBar, .no-print { display: none !important; }
            body, body > .container-fluid > .row { display: block !important; background: #fff !important; }
            .wt-page { width: 100% !important; max-width: 100% !important; padding: 10mm !important; }
            .wt-shell { max-width: none !important; display: block !important; }
            .wt-shell > :not(.wt-print-sheet) { display: none !important; }
            .wt-print-sheet { display: block !important; border: 0 !important; box-shadow: none !important; padding: 0 !important; }
        }
    </style>
</head>
<body>
<div class="container-fluid p-0"><div class="row g-0">
    <?php include __DIR__ . '/sidebar.php'; ?>
    <main class="col-md-9 col-lg-10 wt-page">
        <div class="wt-shell">
            <header class="wt-header">
                <div>
                    <p class="wt-eyebrow">PRODUCT TRACKING · <span>Warranty Tracker</span></p>
                    <h1 class="wt-title">
                        Warranty Tracker
                        <span class="wt-pill font-mono"><?= number_format(count($items)) ?> shown</span>
                    </h1>
                </div>
                <div class="wt-actions no-print">
                    <a href="warranty_tracker.php?<?= $h(http_build_query(array_merge($filters, ['export' => 'xlsx']))) ?>" class="wt-btn">
                        <i class="fas fa-file-excel text-success"></i> Export Excel
                    </a>
                    <button type="button" onclick="window.print()" class="wt-btn wt-btn-primary">
                        <i class="fas fa-print"></i> Print / Save PDF
                    </button>
                </div>
            </header>

            <section class="wt-kpi-strip" aria-label="Warranty summary">
                <a class="wt-kpi-cell" href="warranty_tracker.php">
                    <span class="wt-kpi-label">Total Products</span>
                    <span class="wt-kpi-val font-mono"><?= number_format($summary['total']) ?></span>
                </a>
                <a class="wt-kpi-cell" href="warranty_tracker.php?status=active">
                    <span class="wt-kpi-label">Active (&gt; 30d)</span>
                    <span class="wt-kpi-val font-mono text-success"><?= number_format($summary['active']) ?></span>
                </a>
                <a class="wt-kpi-cell" href="warranty_tracker.php?status=expiring_soon">
                    <span class="wt-kpi-label">Expiring Soon (≤ 30d)</span>
                    <span class="wt-kpi-val font-mono text-warning"><?= number_format($summary['expiring_soon']) ?></span>
                </a>
                <a class="wt-kpi-cell" href="warranty_tracker.php?status=expired">
                    <span class="wt-kpi-label">Expired</span>
                    <span class="wt-kpi-val font-mono text-danger"><?= number_format($summary['expired']) ?></span>
                </a>
                <a class="wt-kpi-cell" href="warranty_tracker.php?status=not_recorded">
                    <span class="wt-kpi-label">Not Recorded</span>
                    <span class="wt-kpi-val font-mono text-secondary"><?= number_format($summary['not_recorded']) ?></span>
                </a>
            </section>

            <section class="wt-filter-card no-print">
                <form method="GET" action="warranty_tracker.php" class="d-flex flex-wrap flex-lg-nowrap align-items-end gap-2">
                    <div class="flex-grow-1" style="min-width: 190px;">
                        <label class="wt-ctrl-label" for="wtSearch">Search</label>
                        <input id="wtSearch" type="text" name="search" class="form-control form-control-sm" placeholder="Tag, serial, product..." value="<?= $h($filters['search']) ?>">
                    </div>
                    <?php if ($isSuperAdmin): ?>
                    <div style="min-width: 130px;">
                        <label class="wt-ctrl-label" for="wtOffice">Office</label>
                        <select id="wtOffice" name="office" class="form-select form-select-sm" onchange="this.form.submit()">
                            <option value="">All Offices</option>
                            <?php foreach ($allCompanies as $cCode => $cName): ?>
                            <option value="<?= $h($cCode) ?>" <?= $filters['office'] === $cCode ? 'selected' : '' ?>><?= $h($cCode) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <?php endif; ?>
                    <div style="min-width: 150px;">
                        <label class="wt-ctrl-label" for="wtCategory">Category</label>
                        <select id="wtCategory" name="category" class="form-select form-select-sm" onchange="this.form.submit()">
                            <option value="">All Categories</option>
                            <?php foreach ($categories as $cat): ?>
                            <option value="<?= $h($cat) ?>" <?= strcasecmp($filters['category'], $cat) === 0 ? 'selected' : '' ?>><?= $h($cat) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div style="min-width: 170px;">
                        <label class="wt-ctrl-label" for="wtStatus">Warranty Status</label>
                        <select id="wtStatus" name="status" class="form-select form-select-sm" onchange="this.form.submit()">
                            <option value="">All Statuses</option>
                            <option value="active" <?= $filters['status'] === 'active' ? 'selected' : '' ?>>Active (&gt; 30 days)</option>
                            <option value="expiring_soon" <?= $filters['status'] === 'expiring_soon' ? 'selected' : '' ?>>Expiring Soon (≤ 30 days)</option>
                            <option value="expiring_90" <?= $filters['status'] === 'expiring_90' ? 'selected' : '' ?>>Expiring Within 90 Days</option>
                            <option value="expired" <?= $filters['status'] === 'expired' ? 'selected' : '' ?>>Expired</option>
                            <option value="not_recorded" <?= $filters['status'] === 'not_recorded' ? 'selected' : '' ?>>Not Recorded</option>
                        </select>
                    </div>
                    <div style="min-width: 160px;">
                        <label class="wt-ctrl-label" for="wtSort">Sort By</label>
                        <select id="wtSort" name="sort" class="form-select form-select-sm" onchange="this.form.submit()">
                            <option value="soonest" <?= $filters['sort'] === 'soonest' ? 'selected' : '' ?>>Soonest Expiring</option>
                            <option value="longest" <?= $filters['sort'] === 'longest' ? 'selected' : '' ?>>Longest Remaining</option>
                            <option value="purchase_desc" <?= $filters['sort'] === 'purchase_desc' ? 'selected' : '' ?>>Newest Purchase</option>
                        </select>
                    </div>
                    <div class="d-flex gap-1 flex-shrink-0">
                        <button type="submit" class="wt-btn wt-btn-primary">Apply</button>
                        <a href="warranty_tracker.php" class="wt-btn">Reset</a>
                    </div>
                </form>
            </section>

            <section class="wt-table-card">
                <div class="wt-scroll">
                    <table class="wt-table">
                        <thead>
                            <tr>
                                <th>#</th>
                                <th>Office</th>
                                <th>Category</th>
                                <th>Asset Tag</th>
                                <th>Product &amp; Model</th>
                                <th>Purchase Date</th>
                                <th>Warranty</th>
                                <th>Expiry Date</th>
                                <th>Remaining</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php if (!$items): ?>
                            <tr><td colspan="9" class="text-center py-5 text-muted">No products match the selected filters.</td></tr>
                            <?php else: foreach ($items as $idx => $it): ?>
                            <tr>
                                <td class="font-mono text-muted"><?= $idx + 1 ?></td>
                                <td><span class="badge bg-light text-dark border font-mono"><?= $h($it['office']) ?></span></td>
                                <td><?= $h($it['category']) ?></td>
                                <td class="font-mono text-nowrap">
                                    <?php if ($it['tag'] !== ''): ?>
                                    <a href="product_journey.php?search=<?= urlencode($it['tag']) ?>" class="text-decoration-none fw-semibold"><?= $h($it['tag']) ?></a>
                                    <?php elseif ($it['serial'] !== ''): ?>
                                    <span class="text-muted">S/N: <?= $h($it['serial']) ?></span>
                                    <?php else: ?>
                                    <span class="text-muted">—</span>
                                    <?php endif; ?>
                                </td>
                                <td>
                                    <div class="fw-semibold"><?= $h($it['product']) ?></div>
                                    <?php if ($it['brand_model'] !== '' && $it['brand_model'] !== $it['product']): ?>
                                    <div class="small text-muted"><?= $h($it['brand_model']) ?></div>
                                    <?php endif; ?>
                                </td>
                                <td class="font-mono text-nowrap"><?= $h($it['purchase_date'] ?: '—') ?></td>
                                <td><?= $h($it['warranty_period'] ?: '—') ?></td>
                                <td class="font-mono text-nowrap"><?= $h($it['expiry_date'] ?: '—') ?></td>
                                <td><span class="wt-badge wt-status-<?= $h($it['status']) ?> font-mono"><?= $h($it['status_label']) ?></span></td>
                            </tr>
                            <?php endforeach; endif; ?>
                        </tbody>
                    </table>
                </div>
            </section>

            <!-- Printable A4 Report Sheet (Universal Report Format) -->
            <article class="ur-sheet wt-print-sheet d-none d-print-block" aria-label="Printable Warranty Tracker Report">
                <header class="ur-sheet-header">
                    <div class="ur-brand">
                        <img src="img/logo_purbani.png" alt="Purbani Group" class="ur-logo" onerror="this.hidden=true">
                        <div>
                            <p class="ur-org">PURBANI GROUP · IT ASSET MANAGEMENT</p>
                            <h2>Product Warranty Status Report</h2>
                        </div>
                    </div>
                    <dl class="ur-sheet-meta">
                        <div><dt>Office Scope</dt><dd><?= $h($filters['office'] ?: 'All Accessible Offices') ?></dd></div>
                        <div><dt>Status Filter</dt><dd><?= $h($filters['status'] ?: 'All Statuses') ?></dd></div>
                        <div><dt>Generated By</dt><dd><?= $h(trim((string)($_SESSION['name'] ?? $_SESSION['emp_id'] ?? 'System'))) ?></dd></div>
                        <div><dt>Generated At</dt><dd><?= $h(date('d M Y, h:i A')) ?></dd></div>
                    </dl>
                </header>
                <section class="ur-section">
                    <h3>1. Executive Warranty Summary</h3>
                    <div class="ur-kpi-grid">
                        <div class="ur-kpi ur-kpi-total"><span>Total Products</span><strong><?= number_format($summary['total']) ?></strong></div>
                        <div class="ur-kpi"><span>Active (&gt; 30d)</span><strong><?= number_format($summary['active']) ?></strong></div>
                        <div class="ur-kpi"><span>Expiring (≤ 30d)</span><strong><?= number_format($summary['expiring_soon']) ?></strong></div>
                        <div class="ur-kpi"><span>Expired</span><strong><?= number_format($summary['expired']) ?></strong></div>
                        <div class="ur-kpi"><span>Not Recorded</span><strong><?= number_format($summary['not_recorded']) ?></strong></div>
                    </div>
                </section>
                <section class="ur-section">
                    <h3>2. Product Warranty Schedule <small>(<?= number_format(count($items)) ?> items)</small></h3>
                    <div class="ur-table-wrap">
                        <table class="ur-table ur-table-compact">
                            <thead>
                                <tr>
                                    <th>#</th>
                                    <th>Office</th>
                                    <th>Category</th>
                                    <th>Asset Tag</th>
                                    <th>Product &amp; Model</th>
                                    <th>Purchase Date</th>
                                    <th>Warranty</th>
                                    <th>Expiry Date</th>
                                    <th>Remaining</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($items as $idx => $it): ?>
                                <tr>
                                    <td class="ur-mono"><?= $idx + 1 ?></td>
                                    <td><span class="ur-code"><?= $h($it['office']) ?></span></td>
                                    <td><?= $h($it['category']) ?></td>
                                    <td class="ur-mono"><?= $h($it['tag'] ?: ($it['serial'] ?: '—')) ?></td>
                                    <td><?= $h($it['product']) ?></td>
                                    <td class="ur-mono"><?= $h($it['purchase_date'] ?: '—') ?></td>
                                    <td><?= $h($it['warranty_period'] ?: '—') ?></td>
                                    <td class="ur-mono"><?= $h($it['expiry_date'] ?: '—') ?></td>
                                    <td class="ur-mono"><?= $h($it['status_label']) ?></td>
                                </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                </section>
                <footer class="ur-signatures">
                    <div class="ur-sig-col"><span>Prepared By</span><small>IT Operations</small></div>
                    <div class="ur-sig-col"><span>Reviewed By</span><small>IT Manager / Admin</small></div>
                    <div class="ur-sig-col"><span>Approved By</span><small>Management</small></div>
                </footer>
            </article>
        </div>
    </main>
</div></div>
<script>
document.addEventListener('DOMContentLoaded', function() {
    function initWtCombo(selectEl) {
        if (!selectEl || selectEl.dataset.wtInit === '1') return;
        selectEl.dataset.wtInit = '1';
        selectEl.style.display = 'none';

        const wrap = document.createElement('div');
        wrap.className = 'wt-combo';
        selectEl.parentNode.insertBefore(wrap, selectEl);
        wrap.appendChild(selectEl);

        const trigger = document.createElement('button');
        trigger.type = 'button';
        trigger.className = 'wt-combo-trigger';
        const triggerText = document.createElement('span');
        triggerText.className = 'text-truncate';
        const caret = document.createElement('i');
        caret.className = 'fas fa-chevron-down wt-combo-caret';
        trigger.appendChild(triggerText);
        trigger.appendChild(caret);

        const menu = document.createElement('div');
        menu.className = 'wt-combo-menu';
        const showSearch = selectEl.options.length > 6;
        let searchInput = null;
        if (showSearch) {
            const searchWrap = document.createElement('div');
            searchWrap.className = 'wt-combo-search-wrap';
            searchInput = document.createElement('input');
            searchInput.type = 'text';
            searchInput.className = 'wt-combo-search';
            searchInput.placeholder = 'Search...';
            searchWrap.appendChild(searchInput);
            menu.appendChild(searchWrap);
            searchInput.addEventListener('input', () => renderItems(searchInput.value));
            searchInput.addEventListener('click', e => e.stopPropagation());
        }

        const list = document.createElement('div');
        list.className = 'wt-combo-list';
        menu.appendChild(list);
        wrap.appendChild(trigger);
        document.body.appendChild(menu);

        function updateLabel() {
            const opt = selectEl.options[selectEl.selectedIndex];
            triggerText.textContent = opt ? opt.textContent : '';
        }

        function renderItems(q = '') {
            const query = q.trim().toLowerCase();
            list.innerHTML = '';
            let count = 0;
            Array.from(selectEl.options).forEach(opt => {
                const label = opt.textContent || '';
                if (query && !label.toLowerCase().includes(query)) return;
                count++;
                const item = document.createElement('button');
                item.type = 'button';
                item.className = 'wt-combo-item' + (selectEl.value === opt.value ? ' active' : '');
                item.textContent = label;
                item.addEventListener('click', () => {
                    selectEl.value = opt.value;
                    updateLabel();
                    menu.style.display = 'none';
                    wrap.classList.remove('open');
                    selectEl.form?.submit();
                });
                list.appendChild(item);
            });
            if (count === 0) {
                const empty = document.createElement('div');
                empty.className = 'wt-combo-empty';
                empty.textContent = 'No match found';
                list.appendChild(empty);
            }
        }

        function positionMenu() {
            const rect = trigger.getBoundingClientRect();
            const width = Math.max(rect.width, 190);
            const left = Math.min(rect.left, window.innerWidth - width - 12);
            const spaceBelow = window.innerHeight - rect.bottom - 12;
            menu.style.width = width + 'px';
            menu.style.left = Math.max(8, left) + 'px';
            menu.style.top = (rect.bottom + 4) + 'px';
            menu.style.maxHeight = Math.min(260, Math.max(140, spaceBelow)) + 'px';
        }

        wrap._menuEl = menu;
        trigger.addEventListener('click', e => {
            e.stopPropagation();
            const willOpen = !wrap.classList.contains('open');
            document.querySelectorAll('.wt-combo.open').forEach(el => {
                el.classList.remove('open');
                if (el._menuEl) el._menuEl.style.display = 'none';
            });
            if (willOpen) {
                if (searchInput) searchInput.value = '';
                renderItems('');
                positionMenu();
                menu.style.display = 'flex';
                wrap.classList.add('open');
                if (searchInput) setTimeout(() => searchInput.focus(), 20);
            }
        });
        menu.addEventListener('click', e => e.stopPropagation());
        updateLabel();
    }

    document.addEventListener('click', () => {
        document.querySelectorAll('.wt-combo.open').forEach(el => {
            el.classList.remove('open');
            if (el._menuEl) el._menuEl.style.display = 'none';
        });
    });

    ['wtOffice', 'wtCategory', 'wtStatus', 'wtSort'].forEach(id => initWtCombo(document.getElementById(id)));
});
</script>
</body>
</html>
