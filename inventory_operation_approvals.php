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
if ($installed) {
    [$where, $params] = operation_approval_where();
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
?>
<!doctype html>
<html lang="en">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title><?= $h($pageTitle) ?> | Purbani IT Inventory</title>
  <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css">
  <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.7.2/css/all.min.css">
  <style>
    body{background:#eff4fa;color:#173453}.operation-list{padding:clamp(1rem,3vw,2rem)}
    .operation-card{background:#fff;border:1px solid #cedbed;border-radius:.55rem;padding:1rem;overflow-wrap:anywhere}
    .operation-card dt{font-size:.8rem;color:#415b7c}.operation-card dd{margin-bottom:0}
  </style>
</head>
<body>
<div class="container-fluid"><div class="row">
<?php include __DIR__ . '/sidebar.php'; ?>
<main class="col-lg-10 col-md-9 operation-list">
  <div class="d-flex flex-wrap gap-2 align-items-center justify-content-between mb-3">
    <h1 class="h4 mb-0"><?= $h($pageTitle) ?></h1>
    <nav class="d-flex gap-2" aria-label="Request status">
      <a class="btn btn-sm <?= !$id && $filter === 'pending' ? 'btn-primary' : 'btn-outline-primary' ?>" href="inventory_operation_approvals.php">Pending</a>
      <a class="btn btn-sm <?= !$id && $filter === 'reviewed' ? 'btn-primary' : 'btn-outline-primary' ?>" href="inventory_operation_approvals.php?status=reviewed">Reviewed</a>
    </nav>
  </div>
  <?php if ($error): ?><p class="alert alert-danger" role="alert"><?= $h($error) ?></p><?php endif; ?>
  <?php if ($flash): ?><p class="alert alert-success" role="status"><?= $h($flash) ?></p><?php endif; ?>
  <?php if (!$installed): ?><p class="alert alert-warning">Apply the operation approval migration to enable this page.</p>
  <?php elseif (!$requests): ?><p class="operation-card"><?= $id ? 'This request is unavailable.' : 'No requests to show.' ?></p><?php endif; ?>
  <?php foreach ($requests as $request):
      $summary = json_decode($request['payload'], true, 512, JSON_THROW_ON_ERROR)['summary'];
      $pending = $request['status'] === 'pending';
  ?>
    <article class="operation-card mb-3" aria-labelledby="request-<?= (int)$request['id'] ?>">
      <div class="d-flex flex-wrap justify-content-between gap-2 mb-3">
        <h2 class="h6 mb-0" id="request-<?= (int)$request['id'] ?>">#<?= $h($request['id']) ?> · <?= $h($labels[$request['kind']]) ?> · <?= $h($request['asset_tag']) ?></h2>
        <span class="badge <?= $pending ? 'text-bg-warning' : ($request['status'] === 'approved' ? 'text-bg-success' : 'text-bg-secondary') ?>"><?= $h(ucfirst($request['status'])) ?></span>
      </div>
      <dl class="row g-2 mb-2">
        <div class="col-sm"><dt>Office</dt><dd><?= $h($request['company_code']) ?><?= isset($summary['destination']) ? ' → ' . $h($summary['destination']) : '' ?></dd></div>
        <div class="col-sm"><dt>Requested by</dt><dd><?= $h($request['requester_name']) ?> · <?= $h($request['requested_by']) ?></dd></div>
        <div class="col-sm"><dt>Work date</dt><dd><?= $h($summary['date']) ?></dd></div>
        <?php if (isset($summary['recipient'])): ?><div class="col-sm"><dt>Recipient</dt><dd><?= $h($summary['recipient']) ?> <?= $h($summary['employee_id']) ?></dd></div><?php endif; ?>
      </dl>
      <?php if (!empty($summary['action'])): ?><p class="mb-1"><?= $h($summary['action']) ?></p><?php endif; ?>
      <?php if (!empty($summary['note'])): ?><p class="mb-2"><?= $h($summary['note']) ?></p><?php endif; ?>
      <?php if (!empty($summary['changes'])): ?>
        <ul class="mb-3">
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
      <?php if ($pending && operation_approval_can_decide($request)): ?>
        <form method="post" class="d-flex flex-wrap align-items-end gap-2">
          <input type="hidden" name="id" value="<?= $h($request['id']) ?>">
          <input type="hidden" name="csrf" value="<?= $h($_SESSION['inventory_operation_csrf']) ?>">
          <label class="flex-grow-1">Decision note <input type="text" name="note" class="form-control form-control-sm" maxlength="500"></label>
          <button class="btn btn-primary btn-sm" name="decision" value="approved">Approve and apply</button>
          <button class="btn btn-outline-danger btn-sm" name="decision" value="rejected">Reject</button>
        </form>
      <?php elseif ($pending): ?>
        <p class="mb-0">Waiting for <?= $request['kind'] === 'office' ? 'Super Admin' : 'Company Admin' ?> approval.</p>
      <?php else: ?>
        <p class="mb-0">Reviewed by <?= $h($request['decided_by']) ?> · <?= $h($request['decided_at']) ?><?= $request['decision_note'] ? ' · ' . $h($request['decision_note']) : '' ?></p>
      <?php endif; ?>
    </article>
  <?php endforeach; ?>
  <?php if (!$id && ($page > 1 || $more)): ?>
    <nav aria-label="Request pages">
      <?php if ($page > 1): ?><a class="btn btn-sm btn-outline-primary" href="?status=<?= $h($filter) ?>&amp;page=<?= $page - 1 ?>">Previous</a><?php endif; ?>
      <?php if ($more): ?><a class="btn btn-sm btn-outline-primary" href="?status=<?= $h($filter) ?>&amp;page=<?= $page + 1 ?>">Next</a><?php endif; ?>
    </nav>
  <?php endif; ?>
</main>
</div></div>
</body>
</html>
