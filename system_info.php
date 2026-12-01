<?php
require_once __DIR__ . '/config.php';
require_once __DIR__ . '/custom_columns_helper.php';

if (empty($_SESSION['logged_in'])) {
    header('Location: login.php');
    exit();
}
if (!inventory_can_module($pdo, 'system')) {
    http_response_code(403);
    exit('You do not have access to System Info.');
}
header('Cache-Control: no-store, private');
header('Vary: X-Inventory-Fragment');
$tableRequest = ($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'GET'
    && ($_SERVER['HTTP_X_INVENTORY_FRAGMENT'] ?? '') === 'system-info-table';
check_sensitive_page_auth($pdo, 'system_info', 'System Information', $tableRequest);

if (!in_array($_SERVER['REQUEST_METHOD'] ?? 'GET', ['GET', 'HEAD'], true)) {
    header('Allow: GET, HEAD');
    http_response_code(405);
    exit('System Info is a read-only view. Enter System Info from Add Asset.');
}

$h = static fn($value): string => htmlspecialchars((string)$value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
$get = static fn(string $key): string => isset($_GET[$key]) && is_string($_GET[$key]) ? trim($_GET[$key]) : '';
$factoryNames = get_factory_names();
$superAdmin = is_super_admin();
$status = $get('status');
$company = $superAdmin ? employee_company_code($get('company_filter')) : get_user_company();
$category = $get('cat') ?: $get('type_filter');
$search = $get('q');
$requestedPage = max(1, (int)$get('page'));
$statusOptions = ['with' => 'With System Info', 'without' => 'Without System Info'];
if (!isset($statusOptions[$status])) {
    $status = 'with';
}
$includeSystemInfo = $status === 'with';
$export = $get('export');
if ($export !== '' && !in_array($export, ['pdf', 'xlsx'], true)) {
    http_response_code(400);
    exit('Choose PDF or Excel.');
}

if ($tableRequest) {
    session_write_close();
}
$companies = $company === '' ? [] : (isset($factoryNames[$company]) ? employee_company_aliases($company) : [$company]);
$filters = [
    'companies' => $companies,
    'category' => $category,
    'search' => $search,
];
$directory = asset_system_info_directory($pdo, $filters, $requestedPage, $export ? null : 50, $includeSystemInfo);
$columns = asset_system_info_columns($pdo, $filters, $includeSystemInfo);
$legacyLabels = $includeSystemInfo ? array_column(get_custom_columns($pdo, 'system_info'), 'label', 'column_name') : [];

if ($export !== '') {
    $autoload = __DIR__ . '/vendor/autoload.php';
    if (!is_file($autoload)) {
        http_response_code(503);
        exit('File export is unavailable until the project dependencies are installed.');
    }
    require_once $autoload;
    require_once __DIR__ . '/asset_system_info_export.php';

    $rows = asset_system_info_export_rows($directory, $columns, $legacyLabels);
    $filename = 'system-info-' . $status . '-' . date('Y-m-d') . '.' . $export;
    session_write_close();
    if ($export === 'pdf') {
        $pdf = build_asset_system_info_pdf($columns, $rows, $statusOptions[$status]);
        header('Content-Type: application/pdf');
        header('Content-Disposition: attachment; filename="' . $filename . '"');
        echo $pdf;
    } else {
        header('Content-Type: application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
        header('Content-Disposition: attachment; filename="' . $filename . '"');
        write_asset_system_info_excel($columns, $rows, 'php://output');
    }
    exit();
}
$systemColumnCount = count(array_filter(array_keys($columns), 'asset_system_info_is_system_column'));
$assetColumnCount = count($columns) - $systemColumnCount;
$firstRecord = $directory['total'] ? (($directory['page'] - 1) * 50 + 1) : 0;
$lastRecord = $firstRecord ? $firstRecord + count($directory['rows']) - 1 : 0;

$activeFilters = array_filter([
    'status' => $status,
    'company_filter' => $superAdmin ? $company : '',
    'cat' => $category,
    'q' => $search,
], static fn($value): bool => $value !== '');
$pageLink = static fn(int $page): string => '?' . http_build_query($activeFilters + ['page' => $page]);
$exportLink = static fn(string $format): string => '?' . http_build_query($activeFilters + ['export' => $format]);
if ($tableRequest) {
    header('Content-Type: text/html; charset=UTF-8');
    require __DIR__ . '/partials/system_info_results.php';
    exit;
}

$categoryOptions = array_unique(array_merge(
    $pdo->query("SELECT DISTINCT name FROM categories WHERE NULLIF(TRIM(name), '') IS NOT NULL")->fetchAll(PDO::FETCH_COLUMN),
    $pdo->query("SELECT DISTINCT device_type FROM system_info WHERE NULLIF(TRIM(device_type), '') IS NOT NULL")->fetchAll(PDO::FETCH_COLUMN)
));
if ($category !== '' && !in_array($category, $categoryOptions, true)) {
    $categoryOptions[] = $category;
}
if ($pdo->query("SELECT 1 FROM assets WHERE unique_code = 'RFLP' AND delete_flag = 0 LIMIT 1")->fetchColumn()
    && !in_array('RF Laptop', $categoryOptions, true)) {
    $categoryOptions[] = 'RF Laptop';
}
natcasesort($categoryOptions);
?>
<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>System Info | Purbani Group</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0-alpha3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.7.2/css/all.min.css" rel="stylesheet">
    <link href="css/info_directory_pages.css?v=20261027" rel="stylesheet">
    <link href="css/system_info.css?v=<?= filemtime(__DIR__ . '/css/system_info.css') ?>" rel="stylesheet">
</head>
<body class="info-directory-page system-directory-page">
<div class="container-fluid p-0">
    <div class="row g-0">
        <?php include __DIR__ . '/sidebar.php'; ?>
        <main class="col-md-9 col-lg-10 main-wrapper">
            <header class="directory-header">
                <div class="directory-heading">
                    <span class="directory-icon"><i class="fas fa-desktop" aria-hidden="true"></i></span>
                    <div>
                        <h1>System Info</h1>
                        <p>Browse asset records and export the current view.</p>
                    </div>
                </div>
                <div class="directory-actions" aria-label="Page actions">
                    <a href="<?= $h($exportLink('pdf')) ?>" id="directory-pdf" class="btn directory-export"><i class="fas fa-file-pdf" aria-hidden="true"></i> PDF</a>
                    <a href="<?= $h($exportLink('xlsx')) ?>" id="directory-excel" class="btn directory-export"><i class="fas fa-file-excel" aria-hidden="true"></i> Excel</a>
                    <a href="?relock=1" class="btn directory-lock"><i class="fas fa-lock" aria-hidden="true"></i> Lock</a>
                </div>
            </header>

            <form method="get" class="directory-toolbar" id="directory-filters" aria-label="Filter inventory assets">
                <div>
                    <label for="status-filter">Column View</label>
                    <select id="status-filter" name="status" class="form-select" data-auto-filter>
                        <?php foreach ($statusOptions as $value => $label): ?>
                            <option value="<?= $h($value) ?>" <?= $status === $value ? 'selected' : '' ?>><?= $h($label) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <?php if ($superAdmin): ?>
                    <div>
                        <label for="company-filter">Company</label>
                        <select id="company-filter" name="company_filter" class="form-select" data-auto-filter>
                            <option value="">All Companies</option>
                            <?php foreach ($factoryNames + ($company ? [$company => $company] : []) as $code => $name): ?>
                                <option value="<?= $h($code) ?>" <?= $company === $code ? 'selected' : '' ?>><?= $h($name) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                <?php endif; ?>
                <div>
                    <label for="category-filter">Category</label>
                    <select id="category-filter" name="cat" class="form-select" data-auto-filter>
                        <option value="">All Categories</option>
                        <?php foreach ($categoryOptions as $name): ?>
                            <option value="<?= $h($name) ?>" <?= $category === $name ? 'selected' : '' ?>><?= $h($name) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="directory-search">
                    <label for="system-search">Asset tag or model</label>
                    <div class="input-group">
                        <input type="search" id="system-search" name="q" class="form-control" value="<?= $h($search) ?>">
                        <button type="submit" class="btn btn-primary">Search</button>
                    </div>
                </div>
            </form>

            <p id="directory-update-status" class="directory-update-status" role="status" hidden></p>
            <?php require __DIR__ . '/partials/system_info_results.php'; ?>
        </main>
    </div>
</div>
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0-alpha3/dist/js/bootstrap.bundle.min.js"></script>
<script src="js/system_info.js?v=<?= filemtime(__DIR__ . '/js/system_info.js') ?>"></script>
</body>
</html>
