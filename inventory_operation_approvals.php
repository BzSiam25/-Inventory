<?php
require __DIR__ . '/config.php';
require_once __DIR__ . '/inventory_operation_approval_helper.php';
header('Cache-Control: private, no-store');
$_SESSION['inventory_operation_csrf'] ??= bin2hex(random_bytes(32));
$installed = operation_approval_installed($pdo);
$error = '';
$flash = $_SESSION['inventory_operation_message'] ?? '';
unset($_SESSION['inventory_operation_message']);
$id = max(0, (int)($_GET['id'] ?? 0));
if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
    $id = (int)($_POST['id'] ?? 0);
    try {
        if (!$installed || !hash_equals($_SESSION['inventory_operation_csrf'], (string)($_POST['csrf'] ?? ''))) {
            throw new DomainException('Refresh the approvals page before reviewing a request.');
        }
        $decision = (string)($_POST['decision'] ?? '');
        operation_approval_decide($pdo, $id, $decision, trim((string)($_POST['note'] ?? '')));
        $_SESSION['inventory_operation_message'] = $decision === 'approved' ? "Request #$id approved and applied." : "Request #$id rejected.";
        header('Location: inventory_operation_approvals.php?id=' . $id, true, 303);
        exit;
    } catch (Throwable $failure) {
        if ($failure instanceof PDOException) error_log('Operation approval: ' . $failure->getMessage());
        $error = $failure instanceof PDOException ? 'The operation could not be applied. The request is still pending.' : $failure->getMessage();
    }
}
$requests = [];
$filter = ($_GET['status'] ?? '') === 'reviewed' ? 'reviewed' : 'pending';
$page = max(1, min(10000, (int)($_GET['page'] ?? 1)));
$more = false;
$counts = ['pending'=>0,'reviewed'=>0];
if ($installed) {
    [$where, $params] = operation_approval_where();
    $totals = $pdo->prepare("SELECT status, COUNT(*) AS total FROM inventory_operation_approvals WHERE $where GROUP BY status");
    $totals->execute($params);
    foreach ($totals->fetchAll(PDO::FETCH_KEY_PAIR) as $status => $total) {
        $counts[$status === 'pending' ? 'pending' : 'reviewed'] += (int)$total;
    }
    if ($id > 0) {
        $where .= ' AND id=?';
        $params[] = $id;
    } else {
        $where .= $filter === 'pending' ? " AND status='pending'" : " AND status<>'pending'";
    }
    $offset = ($page - 1) * 20;
    $query = $pdo->prepare("SELECT * FROM inventory_operation_approvals WHERE $where ORDER BY id DESC LIMIT 21 OFFSET $offset");
    $query->execute($params);
    $requests = $query->fetchAll(PDO::FETCH_ASSOC);
    $more = count($requests) > 20;
    if ($more) array_pop($requests);
}
$h = static fn($value) => htmlspecialchars((string)$value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
$labels = ['office'=>'Office Transfer','internal'=>'Internal Transfer','upgrade'=>'Asset Upgrade','exchange'=>'Component Exchange'];
$pageTitle = operation_approval_is_moderator() ? 'My Operation Requests' : 'Operation Approvals';
$page_title = $pageTitle;
$page_icon = 'fas fa-clipboard-list';
$page_subtitle = operation_approval_is_moderator() ? 'Track your transfer and upgrade requests.' : 'Review transfer and upgrade requests.';
$operationIcons = ['office'=>'fa-right-left','internal'=>'fa-people-arrows','upgrade'=>'fa-microchip','exchange'=>'fa-screwdriver-wrench'];
?>
<!doctype html>
<html lang="en">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title><?= $h($pageTitle) ?> | Purbani IT Inventory</title>
  <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css">
  <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.7.2/css/all.min.css">
  <link rel="stylesheet" href="css/operation_approvals.css?v=<?= filemtime(__DIR__ . '/css/operation_approvals.css') ?>">
<link rel="stylesheet" href="css/admin_workspace_premium.css?v=<?= filemtime(__DIR__ . '/css/admin_workspace_premium.css') ?>">
    <link rel="stylesheet" href="css/admin_approvals.css?v=<?= filemtime(__DIR__ . '/css/admin_approvals.css') ?>">
</head>
<body>
<div class="container-fluid p-0"><div class="row g-0">
<?php include __DIR__ . '/sidebar.php'; ?>
<main class="col-lg-10 col-md-9 operation-page premium-admin-page admin-approvals" aria-label="<?= $h($pageTitle) ?>">
  <?php require __DIR__ . '/header.php'; ?>
  <div class="operation-list">
    <nav class="operation-tabs" aria-label="Request status">
      <?php if ($id): ?><a href="inventory_operation_approvals.php"><i class="fas fa-arrow-left" aria-hidden="true"></i> All requests</a><?php endif; ?>
      <?php foreach (['pending'=>'Pending', 'reviewed'=>'Reviewed'] as $key => $label): ?>
        <a <?= !$id && $filter === $key ? 'aria-current="page"' : '' ?> href="inventory_operation_approvals.php?status=<?= $h($key) ?>">
          <?= $h($label) ?> <span><?= $counts[$key] ?></span>
        </a>
      <?php endforeach; ?>
    </nav>
  <?php if ($error): ?><p class="alert alert-danger" role="alert"><?= $h($error) ?></p><?php endif; ?>
  <?php if ($flash): ?><p class="alert alert-success" role="status"><?= $h($flash) ?></p><?php endif; ?>
  <?php if (!$installed): ?><p class="alert alert-warning">Apply the operation approval migration to enable this page.</p>
  <?php elseif (!$requests): ?>
    <div class="operation-empty">
      <i class="fas fa-inbox operation-icon" aria-hidden="true"></i>
      <p><?= $id ? 'This request is unavailable.' : ($filter === 'pending' ? 'No pending requests' : 'No reviewed requests') ?></p>
    </div>
  <?php endif; ?>
  <?php foreach ($requests as $request):
      $summary = json_decode($request['payload'], true, 512, JSON_THROW_ON_ERROR)['summary'];
      $pending = $request['status'] === 'pending';
  ?>
    <article class="operation-card" aria-labelledby="request-<?= (int)$request['id'] ?>">
      <header class="operation-card-header">
        <i class="fas <?= $h($operationIcons[$request['kind']]) ?> operation-icon" aria-hidden="true"></i>
        <div class="operation-heading">
          <h2 id="request-<?= (int)$request['id'] ?>"><?= $h($labels[$request['kind']]) ?> <span><?= $h($request['asset_tag']) ?></span></h2>
          <div class="operation-reference">Request #<?= $h($request['id']) ?><?= !empty($summary['action']) && $summary['action'] !== $labels[$request['kind']] ? ' · ' . $h($summary['action']) : '' ?></div>
        </div>
        <span class="operation-status is-<?= $h($request['status']) ?>"><?= $h(ucfirst($request['status'])) ?></span>
      </header>
      <div class="operation-details">
      <dl class="operation-fields">
        <div><dt><?= isset($summary['destination']) ? 'Transfer route' : 'Office' ?></dt><dd><?= $h($request['company_code']) ?><?= isset($summary['destination']) ? ' → ' . $h($summary['destination']) : '' ?></dd></div>
        <div><dt>Requested by</dt><dd><?= $h($request['requester_name']) ?> <small><?= $h($request['requested_by']) ?></small></dd></div>
        <div><dt>Work date</dt><dd><?= $h($summary['date']) ?></dd></div>
        <?php if (isset($summary['recipient'])): ?><div><dt>Recipient</dt><dd><?= $h($summary['recipient']) ?> <?php if ($summary['employee_id'] !== ''): ?><small><?= $h($summary['employee_id']) ?></small><?php endif; ?></dd></div><?php endif; ?>
      </dl>
      <?php if (is_super_admin() && $request['kind'] === 'office' && (int)$request['asset_id'] > 0): ?>
        <a class="btn btn-sm btn-outline-primary mt-3" target="_blank" rel="noopener"
           href="product_journey.php?<?= $h(http_build_query(['search' => $request['asset_tag'], 'asset' => (int)$request['asset_id']])) ?>"
           aria-label="View full device history for <?= $h($request['asset_tag']) ?> (opens in a new tab)">
          <i class="fas fa-clock-rotate-left me-1" aria-hidden="true"></i> View full device history
          <i class="fas fa-arrow-up-right-from-square ms-1" aria-hidden="true"></i>
        </a>
      <?php endif; ?>
      <?php if (!empty($summary['note'])): ?><p class="operation-note"><strong>Request note</strong> <?= $h($summary['note']) ?></p><?php endif; ?>
      <?php if (!empty($summary['changes'])): ?>
        <h3 class="operation-changes-title">Component changes</h3>
        <ul class="operation-changes">
          <?php foreach ($summary['changes'] as $change): ?>
            <li>
            <?php if ($request['kind'] === 'exchange'): ?>
              <?= $h($change['event_label']) ?> · <?= $h($change['component_type_label']) ?> <?= $h($change['spec_label']) ?>
              · <?= $h($change['from_before_spec']) ?> → <?= $h($change['from_after_spec']) ?>
              <?php if ($change['to_target']): ?> · <?= $h($change['to_target']['tag']) ?> <?= $h($change['to_before_spec']) ?> → <?= $h($change['to_after_spec']) ?><?php endif; ?>
            <?php else: ?>
              <?= $h(asset_upgrade_types()[$change['type']][0] ?? $change['type']) ?> · <?= $h($change['before']) ?> → <?= $h($change['after']) ?>
              · <?= $change['source'] === 'new' ? 'New Stock In' : 'Old Stock In' ?> #<?= $h($change['id']) ?> × <?= $h($change['quantity']) ?>
              <?php if (!empty($change['details']['serial'])): ?> · <?= $h($change['details']['serial']) ?><?php endif; ?>
            <?php endif; ?>
            </li>
          <?php endforeach; ?>
        </ul>
      <?php endif; ?>
      </div>
      <?php if ($pending && operation_approval_can_decide($request)): ?>
        <form method="post" class="operation-review">
          <input type="hidden" name="id" value="<?= $h($request['id']) ?>">
          <input type="hidden" name="csrf" value="<?= $h($_SESSION['inventory_operation_csrf']) ?>">
          <label>Decision note <span>(optional)</span><input type="text" name="note" class="form-control" maxlength="500"></label>
          <div class="operation-actions">
            <button class="btn btn-outline-danger" name="decision" value="rejected">Reject</button>
            <button class="btn btn-primary" name="decision" value="approved"><i class="fas fa-check" aria-hidden="true"></i> Approve and apply</button>
          </div>
        </form>
      <?php elseif ($pending): ?>
        <p class="operation-result">Waiting for <?= $request['kind'] === 'office' ? 'Super Admin' : 'Company Admin' ?> approval.</p>
      <?php else: ?>
        <p class="operation-result">Reviewed by <?= $h($request['decided_by']) ?> · <?= $h($request['decided_at']) ?><?= $request['decision_note'] ? ' · ' . $h($request['decision_note']) : '' ?></p>
      <?php endif; ?>
    </article>
  <?php endforeach; ?>
  <?php if (!$id && ($page > 1 || $more)): ?>
    <nav aria-label="Request pages">
      <?php if ($page > 1): ?><a class="btn btn-sm btn-outline-primary" href="?status=<?= $h($filter) ?>&amp;page=<?= $page - 1 ?>">Previous</a><?php endif; ?>
      <?php if ($more): ?><a class="btn btn-sm btn-outline-primary" href="?status=<?= $h($filter) ?>&amp;page=<?= $page + 1 ?>">Next</a><?php endif; ?>
    </nav>
  <?php endif; ?>
  </div>
</main>
</div></div>
</body>
</html>
