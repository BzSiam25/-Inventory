<?php
require __DIR__ . '/config.php';
require_once __DIR__ . '/asset_serial_columns_helper.php';
header('Cache-Control: private, no-store');

$super = is_super_admin();
$review = ($_GET['view'] ?? '') === 'review';
if ($review && !$super) { http_response_code(403); exit('Super Admin access is required.'); }
$assetId = max(0, (int)($_GET['asset'] ?? 0));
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

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!hash_equals($_SESSION['asset_serial_columns_csrf'], asset_draft_read($_POST, 'csrf'))) {
        http_response_code(403);
        exit('Refresh this page before submitting.');
    }
    try {
        if (!$installed) throw new DomainException('Asset field setup is required.');
        if ($review) {
            asset_serial_column_decide($pdo, (int)($_POST['request'] ?? 0), asset_draft_read($_POST, 'decision'));
            $_SESSION['asset_serial_column_notice'] = ['success', 'Request reviewed.'];
        } else {
            $action = asset_draft_read($_POST, 'operation');
            asset_serial_column_submit($pdo, $assetId, $action, $_POST);
            $_SESSION['asset_serial_column_notice'] = ['success', $action === 'value' ? 'Field value saved.'
                : ($super ? ($action === 'add' ? 'Field added to this asset.' : 'Field removed from this asset.') : 'Request sent to Super Admin.')];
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
if ($installed && $review) {
    $offset = ($page - 1) * 25;
    $requests = $pdo->query("SELECT * FROM asset_serial_column_requests WHERE status='pending' ORDER BY id LIMIT 26 OFFSET $offset")->fetchAll(PDO::FETCH_ASSOC);
    $hasNext = count($requests) > 25;
    if ($hasNext) array_pop($requests);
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
}
$h = static fn($value): string => htmlspecialchars((string)$value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
$assetUrl = static fn(int $id): string => 'asset_serial_columns.php?' . http_build_query(['asset'=>$id,'mode'=>$mode]);
$page_title = $review ? 'Registered Asset Column Requests' : 'Asset Columns';
$page_icon = 'fas fa-columns';
$page_subtitle = $review ? 'Review field changes for individual registered assets.' : 'Manage extra fields for a specific serial number.';
$types = ['text'=>'Text','number'=>'Number','date'=>'Date'];
$csrf = $h($_SESSION['asset_serial_columns_csrf']);
?>
<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1">
    <title><?= $h($page_title) ?> | Purbani IT Inventory</title>
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.7.2/css/all.min.css">
</head>
<body class="bg-light">
<div class="container-fluid p-0"><div class="row g-0">
<?php require __DIR__ . '/sidebar.php'; ?>
<main class="col-md-9 col-lg-10">
    <?php require __DIR__ . '/header.php'; ?>
    <div class="p-3 p-lg-4 mx-auto" style="max-width:1200px">
        <?php if ($notice): ?><p class="alert alert-<?= $h($notice[0]) ?>" role="status"><?= $h($notice[1]) ?></p><?php endif; ?>
        <?php if (!$installed): ?><p class="alert alert-warning">The registered asset column migration is required.</p>
        <?php elseif ($review): ?>
            <a class="btn btn-sm btn-outline-primary mb-3" href="asset_draft_columns.php">Review draft column requests</a>
            <?php if (!$requests): ?><p class="border rounded bg-white p-3">No pending registered asset column requests.</p><?php endif; ?>
            <?php foreach ($requests as $request): $device = json_decode($request['asset_snapshot'], true, 512, JSON_THROW_ON_ERROR); ?>
                <article class="border rounded bg-white p-3 mb-3">
                    <h2 class="h6 fw-bold"><?= $request['operation'] === 'add' ? 'Add' : 'Delete' ?> column · <?= $h($request['label']) ?></h2>
                    <div><?= $h($companies[$device['company_code']] ?? $device['company_code']) ?> · <?= $h($device['category_name']) ?> · <?= $h($device['item_name']) ?> <?= $h($device['brand_model']) ?></div>
                    <div class="small mt-1"><strong>Purbani Serial</strong> <?= $h($device['purbani_serial_number'] ?: '—') ?> · <strong>Product Serial</strong> <?= $h($device['prd_serial_number'] ?: '—') ?></div>
                    <p class="small my-2">Requested by <?= $h($request['requester_name']) ?> · <?= $h($types[$request['field_type']]) ?><br><strong>Reason</strong> <?= $h($request['reason']) ?></p>
                    <form method="post" class="d-flex flex-wrap gap-2">
                        <input type="hidden" name="csrf" value="<?= $csrf ?>"><input type="hidden" name="request" value="<?= (int)$request['id'] ?>">
                        <button class="btn btn-primary btn-sm" name="decision" value="approved">Approve and apply</button>
                        <button class="btn btn-outline-danger btn-sm" name="decision" value="rejected">Reject</button>
                        <a class="btn btn-outline-secondary btn-sm" href="<?= $h($assetUrl((int)$request['asset_id'])) ?>">View asset</a>
                    </form>
                </article>
            <?php endforeach; ?>
            <nav aria-label="Request pages" class="d-flex gap-2">
                <?php if ($page > 1): ?><a href="?view=review&amp;page=<?= $page - 1 ?>">Previous</a><?php endif; ?>
                <?php if ($hasNext): ?><a href="?view=review&amp;page=<?= $page + 1 ?>">Next</a><?php endif; ?>
            </nav>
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
                        <p class="small text-secondary mb-0">Register a stock unit through Add Asset to manage its columns here.</p>
                    </div>
                    <div class="table-responsive">
                        <table class="table align-middle mb-0">
                            <thead class="table-light"><tr><th scope="col">Purbani Serial</th><th scope="col">Product Serial</th><th scope="col">Item / Model</th><th scope="col">Office</th><th scope="col">Status</th><th scope="col">Quantity</th></tr></thead>
                            <tbody><?php foreach ($stockResults as $unit): ?>
                                <tr>
                                    <td class="fw-semibold"><?= $h($unit['purbani_serial_number'] ?: '—') ?></td>
                                    <td><?= $h($unit['prd_serial_number'] ?: '—') ?></td>
                                    <td><?= $h($unit['product_name'] ?: ($unit['category_name'] ?: '—')) ?><?php if ($unit['brand_model']): ?><div class="small text-secondary"><?= $h($unit['brand_model']) ?></div><?php endif; ?></td>
                                    <td><?= $h($unit['company_code']) ?></td>
                                    <td><?= $h($unit['present_status'] ?: '—') ?></td>
                                    <td><?= $h($unit['quantity']) ?></td>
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
                                        <?php if (!$super): ?><label class="flex-grow-1">Reason<input name="reason" class="form-control form-control-sm" maxlength="500" required></label><?php endif; ?>
                                        <button class="btn btn-sm btn-outline-danger"><?= $super ? 'Delete this field' : 'Request Delete Column' ?></button>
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
