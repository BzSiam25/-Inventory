<?php

require __DIR__ . '/config.php';
require_once __DIR__ . '/custom_columns_helper.php';
require_once __DIR__ . '/asset_assignment_approval_helper.php';

header('Cache-Control: private, no-store');
if (!is_super_admin() || empty($_SESSION['logged_in'])) {
    http_response_code(403);
    exit('Super Admin access is required.');
}

$installed = asset_approval_installed($pdo);
$_SESSION['asset_approval_review_csrf'] ??= bin2hex(random_bytes(32));
$read = static fn(array $input, string $key): string => is_string($input[$key] ?? null) ? trim($input[$key]) : '';
$filters = ['company' => $read($_GET, 'company'), 'category' => (int)$read($_GET, 'category'), 'request' => (int)$read($_GET, 'request')];
$url = static fn(array $query = []): string => 'asset_assignment_approvals.php?' . http_build_query(array_filter($query + $filters));

if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST') {
    if (!hash_equals($_SESSION['asset_approval_review_csrf'], $read($_POST, 'csrf'))) {
        http_response_code(403);
        exit('Refresh the approval page and try again.');
    }
    try {
        if (!$installed) throw new DomainException('The asset approval migration has not been installed.');
        $decision = $read($_POST, 'decision');
        $id = (int)$read($_POST, 'id');
        asset_approval_decide($pdo, $id, $decision, $read($_POST, 'note'));
        $_SESSION['asset_approval_notice'] = ['success', "Request AA-$id was $decision."];
    } catch (Throwable $error) {
        if (!$error instanceof DomainException) error_log('Asset approval decision failed: ' . get_class($error) . ' (' . $error->getCode() . ')');
        $_SESSION['asset_approval_notice'] = ['danger', $error instanceof DomainException ? $error->getMessage() : 'Could not complete the decision. The request is still pending.'];
    }
    header('Location: ' . $url(['request' => 0]), true, 303);
    exit;
}

$notice = $_SESSION['asset_approval_notice'] ?? null;
unset($_SESSION['asset_approval_notice']);
$companies = get_factory_names();
$groups = $installed ? $pdo->query("SELECT company_code, category_id, category_name, COUNT(*) AS total
    FROM asset_assignment_approvals WHERE status='pending' GROUP BY company_code, category_id, category_name
    ORDER BY company_code, category_name")->fetchAll(PDO::FETCH_ASSOC) : [];
$companyCounts = $categoryCounts = $categoryLabels = [];
foreach ($groups as $group) {
    $code = $group['company_code'];
    $categoryId = (int)$group['category_id'];
    $companyCounts[$code] = ($companyCounts[$code] ?? 0) + (int)$group['total'];
    if ($filters['company'] === '' || $filters['company'] === $code) {
        $categoryCounts[$categoryId] = ($categoryCounts[$categoryId] ?? 0) + (int)$group['total'];
        $categoryLabels[$categoryId] = $group['category_name'];
    }
}

$where = ["status='pending'"];
$args = [];
foreach (['company' => 'company_code', 'category' => 'category_id', 'request' => 'id'] as $key => $column) {
    if ($filters[$key]) {
        $where[] = "$column=?";
        $args[] = $filters[$key];
    }
}
$rows = [];
$filteredCount = 0;
$page = max(1, (int)$read($_GET, 'page'));
$pages = 1;
if ($installed) {
    $criteria = implode(' AND ', $where);
    $countQuery = $pdo->prepare("SELECT COUNT(*) FROM asset_assignment_approvals WHERE $criteria");
    $countQuery->execute($args);
    $filteredCount = (int)$countQuery->fetchColumn();
    $pages = max(1, (int)ceil($filteredCount / 25));
    $page = min($page, $pages);
    $offset = ($page - 1) * 25;
    $list = $pdo->prepare("SELECT id, company_code, category_name, item_name, brand_model, hardware_serial,
        stock_reference, assignee, requester_name, requested_by, requested_at
        FROM asset_assignment_approvals WHERE $criteria ORDER BY id DESC LIMIT 25 OFFSET $offset");
    $list->execute($args);
    $rows = $list->fetchAll(PDO::FETCH_ASSOC);
}
$escape = static fn($value): string => htmlspecialchars((string)$value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
$page_title = 'Asset Approvals';
$page_icon = 'fas fa-clipboard-check';
$page_subtitle = 'Review asset assignments to employees and departments.';
?>
<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Asset Approvals | Purbani IT Inventory</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.7.2/css/all.min.css" rel="stylesheet">
    <link rel="stylesheet" href="css/operation_approvals.css?v=<?= filemtime(__DIR__ . '/css/operation_approvals.css') ?>">
<link rel="stylesheet" href="css/admin_workspace_premium.css?v=<?= filemtime(__DIR__ . '/css/admin_workspace_premium.css') ?>">
    <link rel="stylesheet" href="css/admin_approvals.css?v=<?= filemtime(__DIR__ . '/css/admin_approvals.css') ?>">
</head>
<body class="bg-light">
<div class="container-fluid p-0">
  <div class="row g-0">
    <?php require __DIR__ . '/sidebar.php'; ?>
    <main class="col-md-9 col-lg-10 operation-page premium-admin-page admin-approvals assignment-page">
      <?php require __DIR__ . '/header.php'; ?>
      <div class="operation-list">
        <?php if ($notice): ?><div class="alert alert-<?= $escape($notice[0]) ?>" role="status"><?= $escape($notice[1]) ?></div><?php endif; ?>
        <?php if (!$installed): ?><p class="alert alert-warning">Install the asset approval database migration to open the queue.</p><?php else: ?>
        <form method="get" class="filter-card assignment-filters">
          <label class="form-label mb-0">Company
            <select name="company" class="form-select">
              <option value="">All companies (<?= array_sum($companyCounts) ?>)</option>
              <?php foreach ($companies as $code => $name): ?>
              <option value="<?= $escape($code) ?>" <?= $filters['company'] === $code ? 'selected' : '' ?>><?= $escape($name) ?> (<?= $companyCounts[$code] ?? 0 ?>)</option>
              <?php endforeach; ?>
            </select>
          </label>
          <label class="form-label mb-0">Product category
            <select name="category" class="form-select">
              <option value="0">All categories</option>
              <?php foreach ($categoryLabels as $id => $label): ?>
              <option value="<?= $id ?>" <?= $filters['category'] === $id ? 'selected' : '' ?>><?= $escape($label) ?> (<?= $categoryCounts[$id] ?>)</option>
              <?php endforeach; ?>
            </select>
          </label>
          <button class="btn btn-primary" type="submit"><i class="fas fa-filter me-1" aria-hidden="true"></i> Apply filters</button>
          <?php if (array_filter($filters)): ?><a class="btn btn-outline-secondary" href="asset_assignment_approvals.php">Clear filters</a><?php endif; ?>
        </form>
        <?php if ($groups && !$filters['request']): ?>
        <details class="operation-card operation-details">
          <summary class="fw-semibold">Pending by company and category</summary>
          <div class="table-responsive mt-2"><table class="table table-sm mb-0">
            <thead><tr><th scope="col">Company</th><th scope="col">Category</th><th scope="col">Pending</th></tr></thead>
            <tbody><?php foreach ($groups as $group): ?><tr>
              <td><?= $escape($companies[$group['company_code']] ?? $group['company_code']) ?></td>
              <td><?= $escape($group['category_name']) ?></td>
              <td><a href="<?= $escape($url(['company' => $group['company_code'], 'category' => $group['category_id']])) ?>"><?= (int)$group['total'] ?></a></td>
            </tr><?php endforeach; ?></tbody>
          </table></div>
        </details>
        <?php endif; ?>
        <section aria-labelledby="pending-heading">
          <div class="d-flex align-items-center justify-content-between gap-2 mb-3 mt-4">
            <h2 class="h6 fw-bold mb-0" id="pending-heading">Pending requests (<?= $filteredCount ?>)</h2>
            <span class="operation-status is-pending"><span data-asset-approval-count><?= array_sum($companyCounts) ?></span> pending across all companies</span>
          </div>
          <?php if (!$rows): ?>
            <div class="operation-empty"><i class="fas fa-inbox operation-icon" aria-hidden="true"></i>
              <p><?= array_filter($filters) ? 'No pending requests match these filters.' : 'No assignments waiting for approval.' ?></p>
            </div>
          <?php endif; ?>
          <?php foreach ($rows as $row): ?>
            <article class="operation-card" aria-labelledby="assignment-<?= (int)$row['id'] ?>">
              <header class="operation-card-header">
                <i class="fas fa-box operation-icon" aria-hidden="true"></i>
                <div class="operation-heading">
                  <h3 id="assignment-<?= (int)$row['id'] ?>"><?= $escape($row['item_name']) ?> <?= $escape($row['brand_model']) ?> <span><?= $escape($row['category_name']) ?></span></h3>
                  <div class="operation-reference">AA-<?= (int)$row['id'] ?> · <?= $escape($row['requested_at']) ?></div>
                </div>
                <span class="operation-status is-pending">Pending</span>
              </header>
              <div class="operation-details">
                <dl class="operation-fields">
                  <div><dt>Company</dt><dd><?= $escape($companies[$row['company_code']] ?? $row['company_code']) ?></dd></div>
                  <div><dt>Stock tag</dt><dd><?= $escape($row['stock_reference'] ?: '—') ?></dd></div>
                  <div><dt>Product serial</dt><dd><?= $escape($row['hardware_serial'] ?: '—') ?></dd></div>
                  <div><dt>Assign to</dt><dd><?= $escape($row['assignee']) ?></dd></div>
                  <div><dt>Requested by</dt><dd><?= $escape($row['requester_name']) ?><small><?= $escape($row['requested_by']) ?></small></dd></div>
                </dl>
              </div>
              <form method="post" class="operation-review justify-content-end">
                <div class="operation-actions">
                  <input type="hidden" name="csrf" value="<?= $escape($_SESSION['asset_approval_review_csrf']) ?>">
                  <input type="hidden" name="id" value="<?= (int)$row['id'] ?>">
                  <button type="submit" class="btn btn-sm btn-primary" name="decision" value="approved"><i class="fas fa-check me-1" aria-hidden="true"></i> Approve</button>
                  <button type="submit" class="btn btn-sm btn-outline-danger" name="decision" value="rejected">Reject</button>
                </div>
              </form>
            </article>
          <?php endforeach; ?>
          <?php if ($pages > 1): ?><nav class="d-flex align-items-center gap-3 p-3" aria-label="Approval pages">
            <?php if ($page > 1): ?><a href="<?= $escape($url(['page' => $page - 1])) ?>">Previous</a><?php endif; ?>
            <span>Page <?= $page ?> of <?= $pages ?></span>
            <?php if ($page < $pages): ?><a href="<?= $escape($url(['page' => $page + 1])) ?>">Next</a><?php endif; ?>
          </nav><?php endif; ?>
        </section>
        <?php endif; ?>
      </div>
    </main>
  </div>
</div>
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>
