<?php

require __DIR__ . '/config.php';
require_once __DIR__ . '/custom_columns_helper.php';

header('Cache-Control: private, no-store');
$super = is_super_admin();
$mine = !$super || ($_GET['view'] ?? '') === 'mine';
$installed = asset_draft_columns_installed($pdo);
if (!$installed && ($_SERVER['REQUEST_METHOD'] ?? '') === 'GET') {
    $target = $super ? 'asset_serial_columns.php?view=review'
        : (inventory_can_module($pdo, 'assets') ? 'asset_serial_columns.php?view=mine' : 'dashboard.php');
    header('Location: ' . $target, true, 302);
    exit;
}
$_SESSION['draft_column_review_csrf'] ??= bin2hex(random_bytes(32));
$escape = static fn($value): string => htmlspecialchars((string)$value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
$company = asset_draft_read($_GET, 'company');
$category = (int)asset_draft_read($_GET, 'category');
$companies = get_factory_names();
$filters = array_filter(['company'=>$company,'category'=>$category]);
$url = static fn(array $query = []): string => 'asset_draft_columns.php?' . http_build_query($query + $filters);

if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST') {
    if (!$super || !hash_equals($_SESSION['draft_column_review_csrf'], asset_draft_read($_POST, 'csrf'))) {
        http_response_code(403);
        exit('Super Admin access and an active review session are required.');
    }
    try {
        $decision = asset_draft_read($_POST, 'decision');
        asset_draft_decide_column($pdo, asset_draft_id($_POST, 'id'), $decision);
        $_SESSION['draft_column_notice'] = ['success', $decision === 'approved' ? 'Field added to this asset draft.' : 'Field request rejected.'];
    } catch (Throwable $error) {
        if (!$error instanceof DomainException) error_log('Draft field decision failed: ' . get_class($error) . ' (' . $error->getCode() . ')');
        $_SESSION['draft_column_notice'] = ['danger', $error instanceof DomainException ? $error->getMessage() : 'Could not save the decision. Try again.'];
    }
    header('Location: ' . $url(), true, 303);
    exit;
}

$notice = $_SESSION['draft_column_notice'] ?? null;
unset($_SESSION['draft_column_notice']);
$rows = $categories = [];
$total = 0;
$page = max(1,(int)asset_draft_read($_GET,'page'));
$pages = 1;
if ($installed) {
    $params = [];
    if ($mine) {
        $from = "FROM asset_entry_drafts d WHERE d.requester_id=? AND d.requester_super=?";
        $params = [$_SESSION['emp_id'], $super ? 1 : 0];
        if (!$super) {
            $from .= ' AND d.company_code=?';
            $params[] = get_user_company();
        }
        $columns = 'd.id,d.company_code,d.category_name,d.category_slug,d.entry_route,d.brand_model,d.hardware_serial,d.stock_tag,d.state,d.created_at';
        $order = 'd.id DESC';
    } else {
        $categories = $pdo->query("SELECT DISTINCT d.category_id,d.category_name FROM asset_entry_drafts d JOIN asset_draft_column_requests c ON c.draft_id=d.id WHERE c.status='pending' ORDER BY d.category_name")
            ->fetchAll(PDO::FETCH_KEY_PAIR);
        $from = "FROM asset_entry_drafts d JOIN asset_draft_column_requests c ON c.draft_id=d.id WHERE c.status='pending'";
        if ($company !== '') { $from .= ' AND d.company_code=?'; $params[] = $company; }
        if ($category) { $from .= ' AND d.category_id=?'; $params[] = $category; }
        $columns = 'c.id AS request_id,c.field_key,c.label,c.field_type,c.is_required,c.reason,c.requested_at,d.id,d.company_code,d.category_name,d.category_slug,d.brand_model,d.hardware_serial,d.stock_tag,d.requester_name,d.form_payload';
        $order = 'c.id ASC';
    }
    $count = $pdo->prepare('SELECT COUNT(*) ' . $from);
    $count->execute($params);
    $total = (int)$count->fetchColumn();
    $pages = max(1,(int)ceil($total / 25));
    $page = min($page,$pages);
    $offset = ($page-1)*25;
    $query = $pdo->prepare("SELECT $columns $from ORDER BY $order LIMIT 25 OFFSET $offset");
    $query->execute($params);
    $rows = $query->fetchAll(PDO::FETCH_ASSOC);
    if (!$mine) {
        $draftPositions = [];
        foreach ($rows as &$row) {
            if (!isset($draftPositions[$row['id']])) {
                try { $draftPositions[$row['id']] = asset_approval_open($row['form_payload'])['draft_positions'] ?? []; }
                catch (Throwable $error) { $draftPositions[$row['id']] = []; }
            }
            $position = $draftPositions[$row['id']][$row['field_key']] ?? '__last__';
            $option = asset_draft_position_options($row['category_slug'])[$position] ?? '';
            $row['placement'] = $position === '__last__' ? 'End of asset form' : ($option ? 'After ' . $option : 'End of asset form');
            unset($row['form_payload']);
        }
        unset($row);
    }
}
$page_title = $mine ? 'My Asset Drafts' : 'Column Requests';
?>
<!doctype html>
<html lang="en">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title><?= $escape($page_title) ?> | Purbani IT Inventory</title>
  <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
  <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.7.2/css/all.min.css" rel="stylesheet">
</head>
<body class="bg-light">
<div class="container-fluid p-0"><div class="row g-0">
  <?php require __DIR__ . '/sidebar.php'; ?>
  <main class="col-md-9 col-lg-10">
    <?php require __DIR__ . '/header.php'; ?>
    <div class="p-3 p-lg-4">
      <div class="d-flex flex-wrap align-items-center justify-content-between gap-2 mb-3">
        <h1 class="h4 fw-bold mb-0"><?= $escape($page_title) ?></h1>
        <?php if ($super): ?><div class="d-flex flex-wrap gap-2">
          <a class="btn btn-sm btn-outline-primary" href="asset_serial_columns.php?view=review">Registered asset requests</a>
          <a class="btn btn-sm btn-outline-primary" href="asset_draft_columns.php<?= $mine ? '' : '?view=mine' ?>"><?= $mine ? 'Review draft requests' : 'My asset drafts' ?></a>
        </div><?php endif; ?>
      </div>
      <?php if ($notice): ?><div class="alert alert-<?= $escape($notice[0]) ?>" role="status"><?= $escape($notice[1]) ?></div><?php endif; ?>
      <?php if (!$installed): ?>
        <div class="alert alert-warning">Install the asset draft columns migration to use this module.</div>
      <?php else: ?>
        <?php if (!$mine): ?>
          <form method="get" class="bg-white border rounded p-3 mb-3 d-flex flex-wrap align-items-end gap-3">
            <label>Company<select name="company" class="form-select"><option value="">All companies</option>
              <?php foreach ($companies as $code=>$name): ?><option value="<?= $escape($code) ?>" <?= $company === $code ? 'selected' : '' ?>><?= $escape($name) ?></option><?php endforeach; ?>
            </select></label>
            <label>Product category<select name="category" class="form-select"><option value="0">All categories</option>
              <?php foreach ($categories as $id=>$name): ?><option value="<?= (int)$id ?>" <?= $category === (int)$id ? 'selected' : '' ?>><?= $escape($name) ?></option><?php endforeach; ?>
            </select></label>
            <button class="btn btn-primary" type="submit">Filter requests</button>
          </form>
        <?php endif; ?>
        <section class="bg-white border rounded overflow-hidden" aria-labelledby="draft-list-heading">
          <h2 class="h6 fw-bold p-3 mb-0" id="draft-list-heading"><?= $mine ? 'Drafts' : 'Pending requests' ?> (<?= $total ?>)</h2>
          <?php if (!$rows): ?><p class="text-secondary px-3">There are no <?= $mine ? 'asset drafts' : 'pending field requests' ?> to show.</p><?php else: ?>
          <div class="table-responsive"><table class="table align-middle mb-0">
            <thead class="table-light"><tr><th scope="col">Draft</th><th scope="col">Company / category</th><th scope="col">Device</th><th scope="col"><?= $mine ? 'Extra fields' : 'Requested field' ?></th><th scope="col"><?= $mine ? 'Assignment status' : 'Decision' ?></th></tr></thead>
            <tbody>
            <?php foreach ($rows as $r): ?>
              <tr>
                <td><strong>#<?= (int)$r['id'] ?></strong><?php if (!$mine): ?><br><small><?= $escape($r['requester_name']) ?></small><?php endif; ?></td>
                <td><?= $escape($companies[$r['company_code']] ?? $r['company_code']) ?><br><small><?= $escape($r['category_name']) ?></small></td>
                <td><?= $escape($r['brand_model']) ?>
                  <?php if ($r['stock_tag']): ?><br><small>Purbani Serial <?= $escape($r['stock_tag']) ?></small><?php endif; ?>
                  <?php if ($r['hardware_serial']): ?><br><small>Product Serial <?= $escape($r['hardware_serial']) ?></small><?php endif; ?></td>
                <?php if ($mine): ?>
                  <td><?php foreach (asset_draft_columns($pdo,(int)$r['id']) as $field): ?><div><?= $escape($field['label']) ?> <small class="text-secondary">· <?= $escape(ucfirst($field['status'])) ?></small></div><?php endforeach; ?></td>
                  <td><?php if ($r['state'] === 'draft'): ?><a class="btn btn-sm btn-primary" href="<?= $escape(asset_draft_entry_url($r)) ?>">Open draft</a>
                  <?php else: ?><?= $r['state'] === 'assigned' ? 'Assigned' : 'Waiting for assignment approval' ?><?php endif; ?></td>
                <?php else: ?>
                  <td><strong><?= $escape($r['label']) ?></strong><br><small><?= $escape(ucfirst($r['field_type'])) ?> · <?= $r['is_required'] ? 'Required' : 'Optional' ?><br><?= $escape($r['placement']) ?></small>
                    <?php if ($r['reason'] !== ''): ?><br><?= $escape($r['reason']) ?><?php endif; ?></td>
                  <td><form method="post" class="d-flex gap-2 flex-wrap">
                    <input type="hidden" name="id" value="<?= (int)$r['request_id'] ?>">
                    <input type="hidden" name="csrf" value="<?= $escape($_SESSION['draft_column_review_csrf']) ?>">
                    <button class="btn btn-sm btn-primary" type="submit" name="decision" value="approved">Add to draft</button>
                    <button class="btn btn-sm btn-outline-danger" type="submit" name="decision" value="rejected">Reject</button>
                  </form></td>
                <?php endif; ?>
              </tr>
            <?php endforeach; ?>
            </tbody>
          </table></div>
          <?php endif; ?>
          <?php if ($pages > 1): ?><nav aria-label="Draft pages" class="d-flex align-items-center gap-3 p-3">
            <?php if ($page > 1): ?><a href="<?= $escape($url(array_filter(['page'=>$page-1,'view'=>$mine?'mine':'']))) ?>">Previous</a><?php endif; ?>
            <span>Page <?= $page ?> of <?= $pages ?></span>
            <?php if ($page < $pages): ?><a href="<?= $escape($url(array_filter(['page'=>$page+1,'view'=>$mine?'mine':'']))) ?>">Next</a><?php endif; ?>
          </nav><?php endif; ?>
        </section>
      <?php endif; ?>
    </div>
  </main>
</div></div>
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>
