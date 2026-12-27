<?php
require __DIR__ . '/config.php';
require_once __DIR__ . '/asset_serial_columns_helper.php';
header('Cache-Control: private, no-store');

$super = is_super_admin();
$review = ($_GET['view'] ?? '') === 'review';
if ($review && !$super) { http_response_code(403); exit('Super Admin access is required.'); }
$assetId = max(0, (int)($_GET['asset'] ?? 0));
$stockId = max(0, (int)($_GET['stock'] ?? 0));
$mine = ($_GET['view'] ?? '') === 'mine';
if ($mine && ($super || empty($_SESSION['emp_id']) || !inventory_can_module($pdo, 'assets') || $_SERVER['REQUEST_METHOD'] !== 'GET')) {
    http_response_code(403);
    exit('Company asset access is required.');
}
$reviewRequestId = ($review || $mine) ? max(0, (int)($_GET['request'] ?? 0)) : 0;
$mode = ($_GET['mode'] ?? '') === 'delete' ? 'delete' : 'add';
$companies = get_factory_names();
$company = $super ? asset_draft_read($_GET, 'company') : get_user_company();
if ($company !== '' && !isset($companies[$company])) $company = '';
$category = asset_draft_read($_GET, 'category');
$term = mb_substr(asset_draft_read($_GET, 'serial'), 0, 150);
$installed = asset_serial_columns_installed($pdo);
$_SESSION['asset_serial_columns_csrf'] ??= bin2hex(random_bytes(32));
$notice = $_SESSION['asset_serial_column_notice'] ?? null;
unset($_SESSION['asset_serial_column_notice']);
$stockUnit = null;
$hasStockColumnAccess = inventory_can_module($pdo, 'assets');
$canRequestStockColumn = $hasStockColumnAccess && asset_serial_stock_columns_installed($pdo);
if (($_GET['inline'] ?? '') === '1' && $_SERVER['REQUEST_METHOD'] === 'GET' && $mode === 'delete') {
    header('Content-Type: application/json; charset=utf-8');
    try {
        if (!$hasStockColumnAccess || !$installed) throw new DomainException('Asset column request setup is unavailable. Contact your administrator.');
        if ($company === '' || !check_company_access($company)) throw new DomainException('Select a company you can access.');
        $fields = asset_serial_category_field_catalog($pdo,$company,$category);
        echo json_encode(['success'=>true,'fields'=>$fields], JSON_INVALID_UTF8_SUBSTITUTE);
    } catch (Throwable $error) {
        http_response_code($error instanceof DomainException ? 422 : 500);
        echo json_encode(['success'=>false,'message'=>$error instanceof DomainException ? $error->getMessage() : 'Could not load the active columns.'], JSON_INVALID_UTF8_SUBSTITUTE);
    }
    exit;
}
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_GET['inline'] ?? '') === '1') {
    header('Content-Type: application/json; charset=utf-8');
    if (!hash_equals($_SESSION['asset_serial_columns_csrf'], asset_draft_read($_POST, 'csrf'))) {
        http_response_code(403);
        echo json_encode(['message'=>'Refresh Add Asset before submitting.']);
        exit;
    }
    try {
        if (!$hasStockColumnAccess) {
            http_response_code(403);
            echo json_encode(['message'=>'You do not have permission to request an asset column.']);
            exit;
        }
        $deleting = $mode === 'delete';
        $targetType = asset_draft_read($_POST, 'target_type');
        if ($deleting && $targetType === 'category') {
            if (!$installed) throw new DomainException('Asset column request setup is unavailable. Contact your administrator.');
            $requestId = asset_serial_category_field_delete_request($pdo,$company,$category,$_POST);
        } else {
            if (!$canRequestStockColumn) throw new DomainException('Stock In column request setup is unavailable. Contact your administrator.');
            $requestId = $deleting
                ? throw new DomainException('Select a valid Add Asset field.')
                : asset_serial_column_stock_request($pdo, $stockId, $company, $_POST);
        }
        echo json_encode([
            'success'=>true,
            'message'=>$deleting
                ? 'Field removal request sent for Super Admin approval. Reference #' . $requestId . '.'
                : ($super ? 'Column approved for this stock unit.' : 'Request successfully sent to Super Admin. Reference #' . $requestId . '.'),
            'hidden_field_key'=>null,
        ], JSON_INVALID_UTF8_SUBSTITUTE);
    } catch (Throwable $error) {
        if (!$error instanceof DomainException) error_log('Add Asset column request: ' . $error->getMessage());
        http_response_code($error instanceof DomainException ? 422 : 500);
        echo json_encode(['message'=>$error instanceof DomainException ? $error->getMessage() : 'The column request could not be sent. Try again or contact your administrator.']);
    }
    exit;
}
if ($installed && !$review && !$assetId && $stockId && $mode === 'add') {
    try {
        $stockUnit = asset_serial_column_stock_target($pdo, $stockId, $company, $category);
    } catch (DomainException $error) {
        http_response_code(404);
        $notice = ['warning', $error->getMessage()];
    }
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!hash_equals($_SESSION['asset_serial_columns_csrf'], asset_draft_read($_POST, 'csrf'))) {
        http_response_code(403);
        exit('Refresh this page before submitting.');
    }
    try {
        if (!$installed) throw new DomainException('Asset field setup is required.');
        if ($review) {
            asset_serial_column_decide($pdo, (int)($_POST['request'] ?? 0), asset_draft_read($_POST, 'decision'), asset_draft_read($_POST, 'rejection_reason'));
            $_SESSION['asset_serial_column_notice'] = ['success', 'Request reviewed.'];
        } elseif ($stockId && !$assetId && $mode === 'add') {
            if (!$stockUnit) throw new DomainException('The selected Stock In unit is unavailable.');
            $requestId = asset_serial_column_stock_request($pdo, $stockId, $stockUnit['company_code'], $_POST);
            $_SESSION['asset_serial_column_notice'] = ['success', $super ? 'Column approved for this stock unit.' : "Request successfully sent to Super Admin. Reference #$requestId."];
            header('Location: asset_serial_columns.php?' . http_build_query(['mode'=>'add','stock'=>$stockId,'company'=>$stockUnit['company_code'],'category'=>$stockUnit['category_slug']]), true, 303);
            exit;
        } else {
            $action = asset_draft_read($_POST, 'operation');
            $requestId=asset_serial_column_submit($pdo, $assetId, $action, $_POST);
            $_SESSION['asset_serial_column_notice'] = ['success', $action === 'value' ? 'Field value saved.'
                : ($action === 'delete' ? "Delete request sent to Super Admin for approval. Reference #$requestId."
                    : ($super ? 'Field added to this asset.' : "Add request sent to Super Admin for approval. Reference #$requestId."))];
        }
        header('Location: asset_serial_columns.php?' . http_build_query($review ? ['view'=>'review'] : ['asset'=>$assetId,'mode'=>$mode]), true, 303);
        exit;
    } catch (Throwable $error) {
        if (!$error instanceof DomainException) error_log('Asset serial columns: ' . $error->getMessage());
        $notice = ['danger', $error instanceof DomainException ? $error->getMessage() : 'Could not save the field change. Try again.'];
    }
}

$asset = null;
$fields = $requests = $results = $stockResults = [];
$hasNext = false;
$page = max(1, min(10000, (int)($_GET['page'] ?? 1)));
if ($installed && $mine) {
    $offset = ($page - 1) * 25;
    $params = [(string)$_SESSION['emp_id'], $company];
    $scope = "requested_by=? AND (company_code=? OR (company_code='GLOBAL' AND JSON_UNQUOTE(JSON_EXTRACT(asset_snapshot,'$.scope'))='category_config'))";
    $statusCounts = ['pending'=>0, 'approved'=>0, 'rejected'=>0];
    $count = $pdo->prepare("SELECT status, COUNT(*) FROM asset_serial_column_requests WHERE $scope GROUP BY status");
    $count->execute($params);
    $statusCounts = ['all'=>0] + array_replace($statusCounts, $count->fetchAll(PDO::FETCH_KEY_PAIR));
    $statusCounts['all'] = array_sum($statusCounts);
    $filter = asset_draft_read($_GET, 'status');
    if ($reviewRequestId || !isset($statusCounts[$filter])) $filter = 'all';
    if ($filter !== 'all') {
        $scope .= ' AND status=?';
        $params[] = $filter;
    }
    if ($reviewRequestId) {
        $scope .= ' AND id=?';
        $params[] = $reviewRequestId;
    }
    $query = $pdo->prepare("SELECT * FROM asset_serial_column_requests WHERE $scope ORDER BY id DESC LIMIT 26 OFFSET $offset");
    $query->execute($params);
    $requests = $query->fetchAll(PDO::FETCH_ASSOC);
    $hasNext = count($requests) > 25;
    if ($hasNext) array_pop($requests);
} elseif ($installed && $review) {
    if ($reviewRequestId) {
        $query = $pdo->prepare("SELECT * FROM asset_serial_column_requests WHERE status='pending' AND id=?");
        $query->execute([$reviewRequestId]);
        $requests = $query->fetchAll(PDO::FETCH_ASSOC);
    } else {
        $offset = ($page - 1) * 25;
        $requests = $pdo->query("SELECT * FROM asset_serial_column_requests WHERE status='pending' ORDER BY id LIMIT 26 OFFSET $offset")->fetchAll(PDO::FETCH_ASSOC);
        $hasNext = count($requests) > 25;
        if ($hasNext) array_pop($requests);
    }
} elseif ($installed && $assetId) {
    try {
        $asset = asset_serial_column_device($pdo, $assetId);
        $fields = asset_serial_columns($pdo, $assetId);
        $query = $pdo->prepare('SELECT operation,label,status,reason,requested_at FROM asset_serial_column_requests
            WHERE asset_id=?' . ($super ? '' : ' AND company_code=? AND requested_by=?') . ' ORDER BY id DESC LIMIT 20');
        $query->execute($super ? [$assetId] : [$assetId,$asset['company_code'],$_SESSION['emp_id']]);
        $requests = $query->fetchAll(PDO::FETCH_ASSOC);
    } catch (DomainException $error) {
        http_response_code(404);
        $notice = ['warning', $error->getMessage()];
    }
} elseif ($installed && $term !== '') {
    $query = $pdo->prepare("SELECT a.id,a.company_code,a.item_name,a.brand_model,a.purbani_serial_number,a.prd_serial_number,c.name AS category_name
        FROM assets a JOIN categories c ON c.id=a.category_id WHERE a.delete_flag=0 AND a.scrap_flag=0
        AND (a.purbani_serial_number LIKE ? ESCAPE '!' OR a.prd_serial_number LIKE ? ESCAPE '!')
        AND (?='' OR a.company_code=?) AND (?='' OR REPLACE(c.slug,'-','_')=REPLACE(?,'-','_')) ORDER BY a.purbani_serial_number,a.id LIMIT 30");
    $match = '%' . strtr($term,['!'=>'!!','%'=>'!%','_'=>'!_']) . '%';
    $query->execute([$match,$match,$company,$company,$category,$category]);
    $results = $query->fetchAll(PDO::FETCH_ASSOC);
    $stockResults = asset_serial_column_stock_matches($pdo, $match, $company, $category);
    if ($mode === 'add' && $canRequestStockColumn && $stockResults) {
        require_once __DIR__ . '/stock_availability_helper.php';
        $stockResults = stock_rows_with_custody($pdo, $stockResults);
    }
}
$h = static fn($value): string => htmlspecialchars((string)$value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
$assetUrl = static fn(int $id): string => 'asset_serial_columns.php?' . http_build_query(['asset'=>$id,'mode'=>$mode]);
$page_title = $mine ? 'My Column & Category Requests' : ($review ? 'Column & Category Requests' : 'Asset Columns');
$page_icon = 'fas fa-columns';
$page_subtitle = $review ? 'Review category and field change requests.' : 'Manage extra fields for a specific serial number.';
if ($mine) $page_subtitle = 'Track your requests and open approved fields.';
$types = ['text'=>'Text','number'=>'Number','date'=>'Date'];
$csrf = $h($_SESSION['asset_serial_columns_csrf']);
if ($installed && ($review || $mine)) {
    if ($review) $pendingCount = (int)$pdo->query("SELECT COUNT(*) FROM asset_serial_column_requests WHERE status='pending'")->fetchColumn();
    if (($_GET['fragment'] ?? '') === 'queue' && $_SERVER['REQUEST_METHOD'] === 'GET') {
        header('X-Column-Queue: 1');
        require __DIR__ . '/partials/column_request_list.php';
        exit;
    }
}
?>
<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1">
    <title><?= $h($page_title) ?> | Purbani IT Inventory</title>
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.7.2/css/all.min.css">
    <?php if ($review || $mine): ?><link rel="stylesheet" href="css/column_requests.css?v=<?= filemtime(__DIR__ . '/css/column_requests.css') ?>"><?php endif; ?>
    <?php if ($review): ?><link rel="stylesheet" href="css/admin_workspace_premium.css?v=<?= filemtime(__DIR__ . '/css/admin_workspace_premium.css') ?>">
    <link rel="stylesheet" href="css/admin_approvals.css?v=<?= filemtime(__DIR__ . '/css/admin_approvals.css') ?>"><?php endif; ?>
</head>
<body class="bg-light">
<div class="container-fluid p-0"><div class="row g-0">
<?php require __DIR__ . '/sidebar.php'; ?>
<main class="col-md-9 col-lg-10<?= $review ? ' premium-admin-page admin-approvals' : '' ?>">
    <?php require __DIR__ . '/header.php'; ?>
    <div class="<?= $review ? 'approval-queue' : 'p-3 p-lg-4 mx-auto' ?>" style="max-width:1200px">
        <?php if ($notice): ?><div id="columnActionToast" class="alert alert-<?= $h($notice[0]) ?> shadow position-fixed top-0 end-0 m-3" style="z-index:2055;max-width:min(440px,calc(100vw - 2rem))" role="status"><?= $h($notice[1]) ?></div><?php endif; ?>
        <?php if (!$installed): ?><p class="alert alert-warning">The registered asset column migration is required.</p>
        <?php elseif ($review || $mine): ?>
            <section id="columnQueue"><?php require __DIR__ . '/partials/column_request_list.php'; ?></section>
            <script>
            (() => {
                const queue = document.getElementById('columnQueue');
                const url = new URL(location.href);
                url.searchParams.set('fragment', 'queue');
                queue.addEventListener('click', event => {
                    const button = event.target.closest('.request-view');
                    if (button) document.getElementById(button.getAttribute('aria-controls')).showModal();
                });
                let busy = false;
                async function refreshQueue() {
                    if (busy || document.hidden || queue.querySelector('dialog[open], textarea:focus') || [...queue.querySelectorAll('textarea')].some(field => field.value)) return;
                    busy = true;
                    try {
                        const response = await fetch(url, {cache: 'no-store'});
                        if (!response.ok || response.headers.get('X-Column-Queue') !== '1') throw new Error();
                        const template = document.createElement('template');
                        template.innerHTML = await response.text();
                        if (queue.querySelector('dialog[open]') || [...queue.querySelectorAll('textarea')].some(field => field.value || field === document.activeElement)) return;
                        const summary = template.content.querySelector('.column-summary');
                        const current = queue.querySelector('.column-summary');
                        if (!current.contains(document.activeElement)) current.replaceWith(summary);
                        const previous = [...queue.children].slice(1);
                        const next = [...template.content.children];
                        if (previous.length !== next.length || next.some((node, i) => !node.isEqualNode(previous[i]))) {
                            queue.replaceChildren(summary, ...next);
                        }
                    } catch {
                        document.getElementById('columnSync').textContent = 'Refresh failed · Retrying in 10s';
                    } finally {
                        busy = false;
                    }
                }
                setInterval(refreshQueue, 10000);
                document.addEventListener('visibilitychange', refreshQueue);
            })();
            </script>
        <?php elseif ($stockUnit): ?>
            <section class="border rounded bg-white p-3 mb-3">
                <h2 class="h5 fw-bold"><?= $h($stockUnit['purbani_serial_number']) ?></h2>
                <p class="mb-0"><?= $h($stockUnit['company_code']) ?> · <?= $h($stockUnit['product_name']) ?> · <?= $h($stockUnit['brand_model']) ?> · Product Serial <?= $h($stockUnit['prd_serial_number'] ?: '—') ?></p>
            </section>
            <section class="border rounded bg-white p-3">
                <h2 class="h6 fw-bold">Request Add Column</h2>
                <form method="post" class="row g-3">
                    <input type="hidden" name="csrf" value="<?= $csrf ?>">
                    <label class="col-md-5">Column Name<input class="form-control" name="draft_label" maxlength="100" required></label>
                    <label class="col-md-3">Data Type<select class="form-select" name="draft_type" required><option value="">Select data type</option><?php foreach ($types as $key=>$label): ?><option value="<?= $h($key) ?>"><?= $h($label) ?></option><?php endforeach; ?></select></label>
                    <label class="col-md-4">Column Placement<select class="form-select" name="draft_position" required>
                        <option value="">Select placement</option>
                        <?php foreach (asset_draft_position_options($stockUnit['category_slug']) as $key=>$label): ?>
                            <option value="<?= $h($key) ?>"><?= $h($key === '__last__' ? $label : 'After ' . $label) ?></option>
                        <?php endforeach; ?>
                    </select></label>
                    <label class="col-12">Reason<textarea class="form-control" name="draft_reason" rows="3" maxlength="500" required></textarea></label>
                    <div class="col-12"><button class="btn btn-primary"><?= $super ? 'Approve column for this unit' : 'Send to Super Admin' ?></button></div>
                </form>
            </section>
        <?php elseif (!$asset): ?>
            <form method="get" class="border rounded bg-white p-3 mb-3 d-flex flex-wrap align-items-end gap-2">
                <input type="hidden" name="mode" value="<?= $h($mode) ?>">
                <input type="hidden" name="category" value="<?= $h($category) ?>">
                <?php if ($super): ?><label>Company<select class="form-select" name="company"><option value="">All companies</option>
                    <?php foreach ($companies as $code=>$name): ?><option value="<?= $h($code) ?>" <?= $company === $code ? 'selected' : '' ?>><?= $h($name) ?></option><?php endforeach; ?>
                </select></label><?php endif; ?>
                <label class="flex-grow-1">Purbani Serial or Product Serial<input class="form-control" name="serial" required maxlength="150" value="<?= $h($term) ?>"></label>
                <button class="btn btn-primary">Find asset</button>
            </form>
            <?php if ($term !== '' && !$results && !$stockResults): ?><p class="border rounded bg-white p-3">No assets or Stock In records matched this serial.</p><?php endif; ?>
            <?php if ($results): ?><div class="list-group">
                <?php foreach ($results as $device): ?>
                    <a href="<?= $h($assetUrl((int)$device['id'])) ?>" class="list-group-item list-group-item-action">
                        <strong><?= $h($device['purbani_serial_number'] ?: $device['prd_serial_number']) ?></strong>
                        <span class="d-block small text-secondary"><?= $h($device['company_code']) ?> · <?= $h($device['category_name']) ?> · <?= $h($device['brand_model']) ?> · Product Serial <?= $h($device['prd_serial_number'] ?: '—') ?></span>
                    </a>
                <?php endforeach; ?>
            </div><?php endif; ?>
            <?php if ($stockResults): ?>
                <section class="border rounded bg-white mt-3" aria-labelledby="stock-results-title">
                    <div class="border-bottom p-3">
                        <h2 id="stock-results-title" class="h6 fw-bold mb-1">Stock In results</h2>
                        <?php if ($mode === 'add'): ?>
                            <?php if ($canRequestStockColumn): ?>
                                <p class="small text-secondary mb-0">Request an extra field for an available stock unit before registering it.</p>
                            <?php elseif ($hasStockColumnAccess): ?>
                                <p class="small text-warning-emphasis mb-0">Install the Stock In column request schema update to enable requests.</p>
                            <?php else: ?>
                                <p class="small text-secondary mb-0">Asset management access is required to request a column for stock.</p>
                            <?php endif; ?>
                        <?php endif; ?>
                    </div>
                    <div class="table-responsive">
                        <table class="table align-middle mb-0">
                            <thead class="table-light"><tr><th scope="col">Purbani Serial</th><th scope="col">Product Serial</th><th scope="col">Item / Model</th><th scope="col">Office</th><th scope="col">Status</th><th scope="col">Quantity</th><?php if ($mode === 'add' && $canRequestStockColumn): ?><th scope="col">Action</th><?php endif; ?></tr></thead>
                            <tbody><?php foreach ($stockResults as $unit): ?>
                                <tr>
                                    <td class="fw-semibold"><?= $h($unit['purbani_serial_number'] ?: '—') ?></td>
                                    <td><?= $h($unit['prd_serial_number'] ?: '—') ?></td>
                                    <td><?= $h($unit['product_name'] ?: ($unit['category_name'] ?: '—')) ?><?php if ($unit['brand_model']): ?><div class="small text-secondary"><?= $h($unit['brand_model']) ?></div><?php endif; ?></td>
                                    <td><?= $h($unit['company_code']) ?></td>
                                    <td><?= $h($unit['present_status'] ?: '—') ?></td>
                                    <td><?= $h($unit['quantity']) ?></td>
                                    <?php if ($mode === 'add' && $canRequestStockColumn): ?><td>
                                        <?php if ($unit['category_slug'] && $unit['purbani_serial_number'] && stock_unit_availability($unit)['available'] > 0): ?>
                                            <a class="btn btn-sm btn-outline-primary" href="?<?= $h(http_build_query(['mode'=>'add','stock'=>$unit['id'],'company'=>$unit['company_code'],'category'=>$unit['category_slug']])) ?>">Request Add Column</a>
                                        <?php else: ?>—<?php endif; ?>
                                    </td><?php endif; ?>
                                </tr>
                            <?php endforeach; ?></tbody>
                        </table>
                    </div>
                </section>
            <?php endif; ?>
        <?php else: ?>
            <section class="border rounded bg-white p-3 mb-3">
                <h2 class="h5 fw-bold"><?= $h($asset['purbani_serial_number'] ?: ($asset['prd_serial_number'] ?: $asset['item_name'])) ?></h2>
                <p class="mb-2"><?= $h($companies[$asset['company_code']] ?? $asset['company_code']) ?> · <?= $h($asset['category_name']) ?> · <?= $h($asset['brand_model']) ?> · Product Serial <?= $h($asset['prd_serial_number'] ?: '—') ?></p>
                <a class="btn btn-sm btn-outline-secondary" href="?company=<?= $h(rawurlencode($asset['company_code'])) ?>&amp;category=<?= $h(rawurlencode($asset['slug'])) ?>&amp;mode=<?= $h($mode) ?>">Select another asset</a>
            </section>
            <div class="row g-3">
                <div class="col-lg-5 order-lg-<?= $mode === 'delete' ? '2' : '1' ?>">
                    <section class="border rounded bg-white p-3">
                        <h2 class="h6 fw-bold">Add Column</h2>
                        <form method="post" class="d-grid gap-2">
                            <input type="hidden" name="csrf" value="<?= $csrf ?>"><input type="hidden" name="operation" value="add">
                            <label>Field name<input class="form-control" name="label" required maxlength="100"></label>
                            <label>Field type<select class="form-select" name="field_type"><?php foreach ($types as $key=>$label): ?><option value="<?= $h($key) ?>"><?= $h($label) ?></option><?php endforeach; ?></select></label>
                            <?php if (!$super): ?><label>Reason<textarea name="reason" class="form-control" rows="2" maxlength="500" required></textarea></label><?php endif; ?>
                            <button class="btn btn-primary"><?= $super ? 'Add column to this asset' : 'Request Add Column' ?></button>
                        </form>
                    </section>
                </div>
                <div class="col-lg-7 order-lg-<?= $mode === 'delete' ? '1' : '2' ?>">
                    <section class="border rounded bg-white p-3">
                        <h2 class="h6 fw-bold">Extra fields for this asset</h2>
                        <?php if (!$fields): ?><p class="text-secondary mb-0">This asset has no extra fields.</p><?php endif; ?>
                        <?php foreach ($fields as $field): ?>
                            <div class="border-top pt-2 mt-2">
                                <form method="post" class="d-flex flex-wrap align-items-end gap-2">
                                    <input type="hidden" name="csrf" value="<?= $csrf ?>"><input type="hidden" name="field" value="<?= $h($field['field_ref']) ?>"><input type="hidden" name="operation" value="value">
                                    <label class="flex-grow-1 fw-semibold"><?= $h($field['label']) ?><input name="field_value" type="<?= $h($field['field_type']) ?>" <?= $field['field_type'] === 'number' ? 'step="any"' : '' ?> maxlength="2000" class="form-control form-control-sm" value="<?= $h($field['field_value']) ?>"></label>
                                    <button class="btn btn-sm btn-outline-primary">Save value</button>
                                </form>
                                <details class="mt-2">
                                    <summary class="small text-danger">Delete Column</summary>
                                    <form method="post" class="mt-2 d-flex flex-wrap align-items-end gap-2">
                                        <input type="hidden" name="csrf" value="<?= $csrf ?>"><input type="hidden" name="field" value="<?= $h($field['field_ref']) ?>"><input type="hidden" name="operation" value="delete">
                                        <label class="flex-grow-1">Why remove this field?<input name="reason" class="form-control form-control-sm" maxlength="500" required></label>
                                        <button class="btn btn-sm btn-outline-danger">Send delete request</button>
                                    </form>
                                </details>
                            </div>
                        <?php endforeach; ?>
                    </section>
                </div>
            </div>
            <?php if ($requests): ?><section class="border rounded bg-white p-3 mt-3">
                <h2 class="h6 fw-bold">Recent requests for this asset</h2>
                <?php foreach ($requests as $request): ?><div class="small"><?= $h(ucfirst($request['operation'])) ?> · <?= $h($request['label']) ?> · <?= $h(ucfirst($request['status'])) ?> · <?= $h($request['requested_at']) ?></div><?php endforeach; ?>
            </section><?php endif; ?>
        <?php endif; ?>
    </div>
</main>
</div></div>
</body>
</html>
