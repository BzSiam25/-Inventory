<?php

require __DIR__ . '/config.php';
require_once __DIR__ . '/main_stock_helper.php';
require_once __DIR__ . '/company_stock_report_helper.php';

header('Cache-Control: private, no-store');
$views = ['total' => 'Total products', 'assigned' => 'Assigned to employees', 'stock' => 'Stock in'];
$requestedView = $_GET['view'] ?? '';
$view = is_string($requestedView) && isset($views[$requestedView]) ? $requestedView : 'total';
$assigned = $view === 'assigned';
$totalView = $view === 'total';
$viewLabel = $views[$view];
$requestedCompany = is_string($_GET['company'] ?? null) ? trim($_GET['company']) : 'ALL';
$allCompanies = get_factory_names();
try {
    $companies = main_stock_scope($requestedCompany);
} catch (InvalidArgumentException | RuntimeException $error) {
    http_response_code(403);
    exit('Company access denied.');
}
$ownsSnapshot = !$pdo->inTransaction();
try {
    if ($ownsSnapshot) $pdo->beginTransaction();
    $report = company_stock_report($pdo, $companies, $view);
    if ($ownsSnapshot) $pdo->commit();
} catch (PDOException | JsonException $error) {
    if ($ownsSnapshot && $pdo->inTransaction()) $pdo->rollBack();
    error_log('Company stock report: ' . $error->getMessage());
    http_response_code(503);
    exit('The company stock report is temporarily unavailable.');
}

$generatedAt = new DateTimeImmutable('now', new DateTimeZone('Asia/Dhaka'));
$selectedCompany = count($companies) === 1 ? array_key_first($companies) : 'ALL';
$scopeLabel = count($companies) === 1 ? reset($companies) : 'All companies';
$totalUnits = array_sum(array_column($report, 'units'));
$url = static fn(array $query = []): string => 'company_stock_report.php?' . http_build_query($query + ['view' => $view]);
$escape = static fn(string|int $value): string => htmlspecialchars((string)$value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
$time = '<time data-stock-time datetime="' . $escape($generatedAt->format(DATE_ATOM)) . '">'
    . $escape($generatedAt->format('d M Y, g:i:s A')) . ' (Dhaka)</time>';

if (($_GET['format'] ?? '') === 'csv') {
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="company-' . $view . '-' . $generatedAt->format('Y-m-d') . '.csv"');
    $output = fopen('php://output', 'w');
    fwrite($output, "\xEF\xBB\xBF");
    // Prefix cells that spreadsheet applications could interpret as formulas.
    $safe = static fn(string $value): string => preg_match('/^(?:\s*[=+@-]|[\t\r\n])/', $value) ? "'" . $value : $value;
    $columns = match ($view) {
        'total' => ['Assigned Assets', 'Old Stock In', 'New Stock In', 'Total products'],
        'assigned' => ['Category', 'Product', 'Employee ID', 'Employee', 'Assigned units'],
        'stock' => ['Category', 'Product', 'Old Stock In', 'New Stock In', 'Stock In total'],
    };
    fputcsv($output, ['Company code', 'Company', ...$columns, 'Report time (Dhaka)'], ',', '"', '');
    foreach ($report as $code => $company) {
        $prefix = [$safe($code), $safe($company['name'])];
        $timestamp = $generatedAt->format('Y-m-d H:i:s');
        if ($totalView) {
            fputcsv($output, [...$prefix, $company['assigned'], $company['old'], $company['new'], $company['units'], $timestamp], ',', '"', '');
            continue;
        }
        foreach ($company['products'] ?: [['category' => '', 'name' => '', 'quantity' => 0]] as $product) {
            $values = $assigned
                ? [$safe($product['employee_id'] ?? ''), $safe($product['employee'] ?? ''), $product['quantity']]
                : [$product['old'] ?? 0, $product['new'] ?? 0, $product['quantity']];
            fputcsv($output, [...$prefix, $safe($product['category']), $safe($product['name']), ...$values, $timestamp], ',', '"', '');
        }
    }
    fclose($output);
    exit;
}

if (($_GET['format'] ?? '') === 'live') {
    header('Content-Type: text/html; charset=utf-8');
    echo $time;
    require __DIR__ . '/partials/company_stock_report_snapshot.php';
    exit;
}
?>
<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Company Stock Report | Purbani IT Inventory</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.7.2/css/all.min.css" rel="stylesheet">
    <link href="css/company_stock_report.css?v=5" rel="stylesheet">
</head>
<body>
<div class="container-fluid p-0">
    <div class="row g-0">
        <?php require __DIR__ . '/sidebar.php'; ?>
        <main class="col-md-9 col-lg-10 company-stock-report" data-stock-live-url="<?= $escape($url(['company' => $selectedCompany, 'format' => 'live'])) ?>">
            <header class="company-stock-header">
                <div class="company-stock-title">
                    <span class="company-stock-icon" aria-hidden="true"><i class="fas fa-boxes-stacked"></i></span>
                    <div>
                        <h1>Company Stock Report</h1>
                        <p><?= $escape($scopeLabel) ?> <span aria-hidden="true">·</span> <?= $escape($viewLabel) ?> <span aria-hidden="true">·</span> <span>As of <?= $time ?></span></p>
                        <p class="company-stock-refresh" data-stock-status role="status" hidden></p>
                    </div>
                </div>
                <div class="company-stock-actions">
                    <a class="btn company-stock-export" href="<?= $escape($url(['company' => $selectedCompany, 'format' => 'csv'])) ?>"><i class="fas fa-download" aria-hidden="true"></i> Export CSV</a>
                    <button type="button" class="btn company-stock-print" data-stock-print><i class="fas fa-print" aria-hidden="true"></i> Print report</button>
                </div>
            </header>

            <form method="get" class="company-stock-filter">
                <?php if (is_super_admin() && count($allCompanies) > 1): ?>
                    <div class="company-stock-filter-field">
                        <label for="reportCompany" class="form-label">Company</label>
                        <select name="company" id="reportCompany" class="form-select">
                            <option value="ALL">All companies</option>
                            <?php foreach ($allCompanies as $code => $name): ?>
                                <option value="<?= $escape($code) ?>" <?= $selectedCompany === $code ? 'selected' : '' ?>><?= $escape("$name ($code)") ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                <?php endif; ?>
                <div class="company-stock-filter-field">
                    <label for="reportView" class="form-label">Show</label>
                    <select name="view" id="reportView" class="form-select">
                        <?php foreach ($views as $key => $label): ?>
                            <option value="<?= $escape($key) ?>" <?= $view === $key ? 'selected' : '' ?>><?= $escape($label) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <button type="submit" class="btn btn-primary">Apply filter</button>
            </form>

            <?php require __DIR__ . '/partials/company_stock_report_snapshot.php'; ?>
        </main>
    </div>
</div>
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
<script src="js/company_stock_report.js?v=2" defer></script>
</body>
</html>
