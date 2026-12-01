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
check_sensitive_page_auth($pdo, 'system_info', 'System Information');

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

$href = static fn(int $page): string => '?' . http_build_query(array_filter([
    'status' => $status,
    'company_filter' => $superAdmin ? $company : '',
    'cat' => $category,
    'q' => $search,
    'page' => $page,
], static fn($value): bool => $value !== ''));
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
            <header class="top-action-bar d-flex justify-content-between flex-wrap">
                <div class="page-heading">
                    <h1 class="d-flex align-items-center"><i class="fas fa-desktop" aria-hidden="true"></i> System Info</h1>
                    <p class="directory-subtitle">Browse asset records and their system information.</p>
                </div>
                <a href="?relock=1" class="btn btn-outline-secondary btn-sm"><i class="fas fa-lock" aria-hidden="true"></i> Lock</a>
            </header>

            <section class="stripe-table-container" aria-label="System Info directory">
                <form method="get" class="directory-toolbar">
                    <div>
                        <label for="status-filter">Column View</label>
                        <select id="status-filter" name="status" class="form-select form-select-sm">
                            <?php foreach ($statusOptions as $value => $label): ?>
                                <option value="<?= $h($value) ?>" <?= $status === $value ? 'selected' : '' ?>><?= $h($label) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <?php if ($superAdmin): ?>
                        <div>
                            <label for="company-filter">Company</label>
                            <select id="company-filter" name="company_filter" class="form-select form-select-sm">
                                <option value="">All Companies</option>
                                <?php foreach ($factoryNames + ($company ? [$company => $company] : []) as $code => $name): ?>
                                    <option value="<?= $h($code) ?>" <?= $company === $code ? 'selected' : '' ?>><?= $h($name) ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                    <?php endif; ?>
                    <div>
                        <label for="category-filter">Category</label>
                        <select id="category-filter" name="cat" class="form-select form-select-sm">
                            <option value="">All Categories</option>
                            <?php foreach ($categoryOptions as $name): ?>
                                <option value="<?= $h($name) ?>" <?= $category === $name ? 'selected' : '' ?>><?= $h($name) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="directory-search">
                        <label for="system-search">Asset tag or model</label>
                        <input type="search" id="system-search" name="q" class="form-control form-control-sm" value="<?= $h($search) ?>">
                    </div>
                    <button type="submit" class="btn btn-primary btn-sm">Apply</button>
                    <div class="directory-downloads d-flex flex-wrap gap-2">
                        <button type="submit" name="export" value="pdf" class="btn btn-outline-primary btn-sm">
                            <i class="fas fa-file-pdf" aria-hidden="true"></i> Download PDF
                        </button>
                        <button type="submit" name="export" value="xlsx" class="btn btn-outline-primary btn-sm">
                            <i class="fas fa-file-excel" aria-hidden="true"></i> Download Excel
                        </button>
                    </div>
                </form>
                <div class="directory-table-toolbar">
                    <div class="directory-table-title">
                        <h2>Assets</h2>
                        <span class="directory-count"><?= number_format($directory['total']) ?></span>
                    </div>
                    <?php if ($systemColumnCount): ?>
                        <nav class="directory-jump" aria-label="Jump to columns">
                            <button type="button" data-column-target="asset-columns">Asset fields</button>
                            <button type="button" data-column-target="system-columns">System Info <i class="fas fa-arrow-right" aria-hidden="true"></i></button>
                        </nav>
                    <?php endif; ?>
                </div>
                <div class="table-responsive directory-scroll" id="directory-scroll" role="region" aria-label="Asset table. Scroll horizontally for more columns." tabindex="0">
                    <table class="table stripe-table directory-table align-middle">
                        <colgroup span="<?= $assetColumnCount ?>"></colgroup>
                        <?php if ($systemColumnCount): ?><colgroup span="<?= $systemColumnCount ?>"></colgroup><?php endif; ?>
                        <thead>
                            <tr class="directory-groups">
                                <th scope="colgroup" id="asset-columns" colspan="<?= $assetColumnCount ?>">Asset Information</th>
                                <?php if ($systemColumnCount): ?>
                                    <th scope="colgroup" id="system-columns" colspan="<?= $systemColumnCount ?>">System Info</th>
                                <?php endif; ?>
                            </tr>
                            <tr>
                                <?php foreach ($columns as $label): ?><th scope="col"><?= $h($label) ?></th><?php endforeach; ?>
                            </tr>
                        </thead>
                        <tbody>
                        <?php if (!$directory['rows']): ?>
                            <tr><td colspan="<?= count($columns) ?>" class="text-center py-4">No assets match these filters.</td></tr>
                        <?php endif; ?>
                        <?php foreach ($directory['rows'] as $row):
                            $values = asset_system_info_row_values($row, $directory, $columns, $legacyLabels);
                            ?>
                            <tr>
                                <?php foreach ($columns as $key => $label): ?>
                                    <?php $value = $values[$key] ?? ''; ?>
                                    <td class="<?= $key === 'asset_tag' ? 'directory-tag' : '' ?>">
                                        <?php if ($key === 'additional_info' && $value): ?>
                                            <details class="directory-detail">
                                                <summary>View <?= count($value) ?> fields</summary>
                                                <dl class="mt-1 mb-0">
                                                    <?php foreach ($value as $field): ?><dt><?= $h($field['label']) ?></dt><dd><?= $h($field['value']) ?></dd><?php endforeach; ?>
                                                </dl>
                                            </details>
                                        <?php elseif ($value === '' || $key === 'additional_info'): ?>—
                                        <?php elseif (asset_system_info_cell_is_secret($key, $label)): ?>
                                            <details class="directory-detail"><summary aria-label="<?= $h('Show ' . $label) ?>">Show</summary><div class="directory-value"><?= $h($value) ?></div></details>
                                        <?php else: ?><div class="directory-value"><?= $h($value) ?></div><?php endif; ?>
                                        <?php if ($key === 'asset_tag' && $row['asset_id'] === null): ?>
                                            <span class="d-block text-secondary fw-normal">Legacy record</span>
                                        <?php endif; ?>
                                    </td>
                                <?php endforeach; ?>
                            </tr>
                        <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
                <footer class="directory-footer">
                    <span><?= number_format($firstRecord) ?>–<?= number_format($lastRecord) ?> of <?= number_format($directory['total']) ?> records</span>
                    <?php if ($directory['pages'] > 1): ?>
                        <nav aria-label="System Info pages" class="d-flex align-items-center gap-2">
                            <?php if ($directory['page'] > 1): ?><a class="btn btn-sm btn-outline-primary" href="<?= $h($href($directory['page'] - 1)) ?>">Previous</a><?php endif; ?>
                            <span>Page <?= $directory['page'] ?> of <?= $directory['pages'] ?></span>
                            <?php if ($directory['page'] < $directory['pages']): ?><a class="btn btn-sm btn-outline-primary" href="<?= $h($href($directory['page'] + 1)) ?>">Next</a><?php endif; ?>
                        </nav>
                    <?php endif; ?>
                </footer>
            </section>
        </main>
    </div>
</div>
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0-alpha3/dist/js/bootstrap.bundle.min.js"></script>
<script>
document.getElementById('status-filter').addEventListener('change', event => event.target.form.requestSubmit());
const directoryScroll = document.getElementById('directory-scroll');
document.querySelectorAll('[data-column-target]').forEach(button => button.addEventListener('click', () => {
    const heading = document.getElementById(button.dataset.columnTarget);
    const anchor = directoryScroll.querySelector('thead tr:last-child th');
    const offset = heading.getBoundingClientRect().left - directoryScroll.getBoundingClientRect().left;
    directoryScroll.scrollLeft += offset - (button.dataset.columnTarget === 'system-columns' ? anchor.offsetWidth : 0);
}));
</script>
</body>
</html>
