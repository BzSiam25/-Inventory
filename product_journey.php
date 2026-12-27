<?php
// product_journey.php - Centralized Asset Lifecycle & Journey Hub
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}
if (!isset($_SESSION['logged_in']) || !$_SESSION['logged_in']) {
    require_once __DIR__ . '/login_required.php';
    inventory_login_required();
}

require_once 'config.php';
require_once __DIR__ . '/product_journey_helper.php';
require_once __DIR__ . '/asset_draft_columns_helper.php';
require_once __DIR__ . '/asset_serial_columns_helper.php';

$is_super_admin = is_super_admin();
$user_company   = get_user_company();
$is_admin       = is_company_admin() || $is_super_admin;
$factory_names  = get_factory_names();
$enforced_company = $is_super_admin ? null : $user_company;

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'GET' && isset($_GET['live_custody'])) {
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-store, private');
    if (!inventory_can_module($pdo, 'journey') || (!$is_super_admin && $user_company === '')) {
        http_response_code(403);
        exit('{}');
    }
    $assetId = filter_var($_GET['live_custody'], FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
    if (!$assetId) {
        http_response_code(400);
        exit('{}');
    }
    session_write_close();
    $live = get_product_complete_journey($pdo, '', $enforced_company, $assetId);
    if (!$live) {
        http_response_code(404);
        exit('{}');
    }
    $custody = $live['custody'];
    ob_start();
    require __DIR__ . '/partials/product_journey_custody.php';
    $card = ob_get_clean();
    echo json_encode([
        'html' => $card,
        'holder' => $custody['holder_label'],
        'current_asset' => $live['current_asset'],
    ], JSON_INVALID_UTF8_SUBSTITUTE);
    exit;
}

$_SESSION['product_journey_csrf'] ??= bin2hex(random_bytes(32));

// Real-time AJAX endpoints for attaching/removing asset invoices & challans from Product Journey
if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST' && isset($_POST['doc_action'])) {
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-store');
    try {
        if (!hash_equals($_SESSION['product_journey_csrf'], (string)($_POST['csrf'] ?? ''))) {
            http_response_code(403);
            throw new RuntimeException('Session expired. Refresh the page and try again.');
        }
        if (!$is_admin && !inventory_can_manage_module($pdo, 'assets') && !inventory_can_manage_module($pdo, 'receiving')) {
            http_response_code(403);
            throw new RuntimeException('Administrator permission is required to attach or remove documents.');
        }
        $action = (string)$_POST['doc_action'];
        $assetId = (int)($_POST['asset_id'] ?? 0);
        if ($action === 'upload') {
            $res = journey_attach_asset_documents($pdo, $assetId, $_FILES['invoice_files'] ?? [], [
                'document_type' => $_POST['document_type'] ?? 'Payment Invoice / Challan',
                'vendor_name' => $_POST['vendor_name'] ?? '',
                'invoice_no' => $_POST['invoice_no'] ?? '',
                'invoice_date' => $_POST['invoice_date'] ?? '',
            ]);
            $refreshed = get_product_complete_journey($pdo, $res['serial'], $enforced_company);
            echo json_encode([
                'success' => true,
                'message' => $res['added'] . ' invoice / challan file(s) attached.',
                'documents' => $refreshed['stock_in_documents'] ?? [],
            ], JSON_UNESCAPED_UNICODE);
            exit;
        }
        if ($action === 'delete') {
            $docIdx = (int)($_POST['manual_index'] ?? -1);
            $res = journey_delete_asset_document($pdo, $assetId, $docIdx);
            $refreshed = get_product_complete_journey($pdo, $res['serial'], $enforced_company);
            echo json_encode([
                'success' => true,
                'message' => 'Removed "' . $res['removed_name'] . '".',
                'documents' => $refreshed['stock_in_documents'] ?? [],
            ], JSON_UNESCAPED_UNICODE);
            exit;
        }
        http_response_code(400);
        echo json_encode(['success' => false, 'message' => 'Unsupported action.']);
    } catch (Throwable $e) {
        if (http_response_code() < 400) http_response_code(422);
        echo json_encode(['success' => false, 'message' => $e->getMessage()], JSON_UNESCAPED_UNICODE);
    }
    exit;
}

$search_term = trim($_GET['search'] ?? ($_GET['serial'] ?? ($_GET['q'] ?? '')));

$matches = [];
$journey = null;
$error_message = '';
$tag_ambiguity = false;

if ($search_term !== '') {
    $selected_asset_id = filter_var($_GET['asset'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]) ?: null;
    $journey = get_product_complete_journey($pdo, $search_term, $enforced_company, null, $selected_asset_id);
    if ($selected_asset_id === null && empty($journey['searched_old_asset_tag'])) {
        $ids = journey_asset_tag_aliases($pdo, $search_term, $enforced_company);
        if ($ids && !empty($journey['identity']['asset_id'])) {
            $ids[] = $journey['identity']['asset_id'];
        }
        $ids = array_unique($ids);
        if (count($ids) > 1) {
            $matches = find_matching_assets($pdo, $search_term, $enforced_company, $ids);
            $journey = null;
            $tag_ambiguity = true;
        }
    }
    
    // If not exact or if user entered a partial query, check matches
    // A pinned device must never fall back to another unit with a similar tag.
    if (!$journey && $selected_asset_id !== null) {
        $error_message = 'History is unavailable for this device.';
    } elseif (!$journey && !$tag_ambiguity) {
        $matches = find_matching_assets($pdo, $search_term, $enforced_company);
        if (count($matches) === 1) {
            $single_serial = !empty($matches[0]['purbani_serial_number']) ? $matches[0]['purbani_serial_number'] : $matches[0]['prd_serial_number'];
            $journey = get_product_complete_journey($pdo, $single_serial, $enforced_company);
            $matches = [];
        } elseif (empty($matches)) {
            $error_message = "No asset found matching \"$search_term\". Please check the Asset Tag, Hardware Serial, or Challan Number.";
        }
    }
} else {
    // Recent assets for quick access
    $recent_assets = find_matching_assets($pdo, '', $enforced_company);
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Asset Journey Hub | Purbani Group</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0-alpha3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.7.2/css/all.min.css">
    <link rel="stylesheet" href="css/dashboard.css">
    <link rel="stylesheet" href="css/product_journey.css?v=<?= filemtime(__DIR__ . '/css/product_journey.css') ?>">
</head>
<body class="product-journey-page">
<div class="container-fluid p-0">
  <div class="row g-0">
    <?php include 'sidebar.php'; ?>
    <main class="col-md-9 col-lg-10 journey-workspace">

      <header class="journey-page-heading no-print">
        <div class="journey-heading-copy"><span class="journey-eyebrow">PRODUCT TRACKING</span><h1>Product Journey</h1><p>Purchase, ownership and service history in one place.</p></div>
        <form method="GET" action="product_journey.php" class="journey-search-form" role="search">
          <label for="journeySearch">Find an asset</label>
          <div class="journey-search-control"><i class="fas fa-search" aria-hidden="true"></i><input id="journeySearch" type="search" name="search" placeholder="Asset tag, serial or challan number" value="<?= htmlspecialchars($search_term) ?>" required><button type="submit" class="btn btn-primary">Track <i class="fas fa-arrow-right ms-1" aria-hidden="true"></i></button></div>
        </form>
        <button type="button" class="journey-print btn" onclick="window.print()"><i class="fas fa-print me-2" aria-hidden="true"></i>Print</button>
      </header>

      <?php if (!empty($error_message)): ?>
        <div class="alert alert-warning border border-warning-subtle d-flex align-items-center gap-2 mb-4" role="alert">
          <i class="fas fa-exclamation-triangle text-warning fs-5"></i>
          <div><?= htmlspecialchars($error_message) ?></div>
        </div>
      <?php endif; ?>

      <!-- Case 1: Multiple Matches Found -->
      <?php if (!empty($matches)): ?>
        <div class="card-custom">
          <div class="card-custom-header">
            <span><i class="fas fa-list-check text-primary me-2"></i>Multiple Matching Assets Found (<?= count($matches) ?>)</span>
            <span class="text-muted small">Click any asset to view its complete journey</span>
          </div>
          <div class="table-responsive">
            <table class="table table-hover align-middle mb-0">
              <thead class="table-light">
                <tr class="small text-muted text-uppercase">
                  <th class="ps-3">Asset Tag</th>
                  <th>Hardware S/N</th>
                  <th>Brand / Model</th>
                  <th>Category</th>
                  <th>Company</th>
                  <th>Status</th>
                  <th>Current User / Custody</th>
                  <th class="text-end pe-3">Action</th>
                </tr>
              </thead>
              <tbody>
                <?php foreach ($matches as $m): 
                    $sn = !empty($m['purbani_serial_number']) ? $m['purbani_serial_number'] : $m['prd_serial_number'];
                ?>
                  <tr>
                    <td class="ps-3">
                      <span class="tag-pill tag-purbani"><?= htmlspecialchars($m['purbani_serial_number'] ?: 'N/A') ?></span>
                    </td>
                    <td>
                      <span class="tag-pill tag-hardware"><?= htmlspecialchars($m['prd_serial_number'] ?: 'N/A') ?></span>
                    </td>
                    <td class="fw-semibold text-dark"><?= htmlspecialchars($m['brand_model'] ?: $m['item_name']) ?></td>
                    <td>
                      <i class="<?= htmlspecialchars($m['category_icon'] ?? 'fas fa-box') ?> text-muted me-1"></i>
                      <?= htmlspecialchars($m['category_name'] ?: 'Asset') ?>
                    </td>
                    <td><span class="badge bg-light text-dark border"><?= htmlspecialchars($m['company_code']) ?></span></td>
                    <td>
                      <span class="badge <?= stripos($m['status'] ?? '', 'stock') !== false ? 'bg-success-subtle text-success border border-success-subtle' : 'bg-primary-subtle text-primary border border-primary-subtle' ?>">
                        <?= htmlspecialchars($m['status'] ?? 'Active') ?>
                      </span>
                    </td>
                    <td>
                      <div class="fw-medium"><?= htmlspecialchars($m['custody']['holder_label']) ?></div>
                      <?php if ($m['custody']['emp_dept'] !== ''): ?>
                        <div class="text-muted" style="font-size: 0.72rem;"><?= htmlspecialchars($m['custody']['emp_dept']) ?></div>
                      <?php endif; ?>
                    </td>
                    <td class="text-end pe-3">
                      <a href="product_journey.php?<?= htmlspecialchars(http_build_query($tag_ambiguity ? ['search' => $search_term, 'asset' => $m['asset_id']] : ['search' => $sn])) ?>" class="btn btn-sm btn-primary px-3 py-1 rounded-2">
                        View Journey <i class="fas fa-arrow-right ms-1"></i>
                      </a>
                    </td>
                  </tr>
                <?php endforeach; ?>
              </tbody>
            </table>
          </div>
        </div>
      <?php endif; ?>

      <!-- Case 2: Journey Found & Displayed -->
      <?php if ($journey): 
          $id = $journey['identity'];
          $custody = $journey['custody'];
          $specs = $journey['specs'];
          $usageNotes = array_values(array_filter(
              array_map('trim', preg_split('/\r\n|\r|\n/', $journey['asset_comments'])),
              static fn(string $line): bool => $line !== ''
          ));
      ?>
        <?php if ($journey['searched_old_asset_tag'] !== ''): ?>
          <dialog id="journeyRetagNotice" class="journey-retag-notice no-print" aria-labelledby="journeyRetagTitle">
            <header class="journey-retag-header">
              <span class="journey-retag-icon" aria-hidden="true"><i class="fas fa-arrow-right-arrow-left"></i></span>
              <h2 id="journeyRetagTitle">Asset transferred</h2>
              <button type="submit" form="journeyRetagActions" class="journey-retag-close" aria-label="Close">×</button>
            </header>
            <div class="journey-retag-flow">
              <dl class="journey-retag-source">
                <dt>Previous Asset Tag</dt>
                <dd><?= htmlspecialchars($journey['searched_old_asset_tag']) ?></dd>
              </dl>
              <span class="journey-retag-direction" aria-hidden="true">→</span>
              <dl class="journey-retag-destination">
                <dt>Current Asset Tag</dt>
                <dd data-current-tag><?= htmlspecialchars($journey['current_asset_tag'] ?: 'Not recorded') ?></dd>
                <dt class="journey-retag-office-label">Current Office</dt>
                <dd data-current-office><?= htmlspecialchars($id['company_code'] ?: 'Not recorded') ?></dd>
              </dl>
            </div>
            <form id="journeyRetagActions" method="dialog" class="journey-retag-actions">
              <button type="submit" class="btn btn-primary" autofocus>View Journey <span aria-hidden="true">→</span></button>
            </form>
          </dialog>
        <?php endif; ?>
        <!-- Asset Identity Hero Card -->
        <div class="asset-hero-card">
          <div class="d-flex align-items-center gap-3">
            <div class="asset-avatar-box">
              <i class="<?= htmlspecialchars($id['category_icon'] ?: 'fas fa-laptop') ?>"></i>
            </div>
            <div>
              <div class="d-flex align-items-center gap-2 flex-wrap mb-1">
                <span class="badge bg-primary bg-opacity-10 text-primary border border-primary border-opacity-25 px-2 py-0.5 rounded">
                  <?= htmlspecialchars($id['category_name']) ?>
                </span>
                <span class="tag-pill tag-purbani"><i class="fas fa-tag me-1"></i><?= htmlspecialchars($id['purbani_serial_number']) ?></span>
                <?php if (!empty($id['prd_serial_number'])): ?>
                  <span class="tag-pill tag-hardware"><i class="fas fa-barcode me-1"></i><?= htmlspecialchars($id['prd_serial_number']) ?></span>
                <?php endif; ?>
                <span class="badge <?= stripos($id['status'], 'stock') !== false ? 'bg-success-subtle text-success border border-success-subtle' : 'bg-primary-subtle text-primary border border-primary-subtle' ?>">
                  <?= htmlspecialchars($id['status']) ?>
                </span>
              </div>
              <h3 class="fw-bold mb-0 text-dark"><?= htmlspecialchars($id['brand_model'] ?: $id['item_name']) ?></h3>
              <div class="text-muted small mt-0.5">
                <i class="fas fa-building me-1 text-secondary"></i> Branch: <strong><?= htmlspecialchars($id['company_code']) ?></strong>
                <?php if (!empty($id['purchase_date'])): ?>
                  <span class="mx-1.5">&bull;</span> <i class="fas fa-calendar-alt me-1 text-secondary"></i> Acquired: <?= htmlspecialchars($id['purchase_date']) ?>
                <?php endif; ?>
                <?php if (!empty($id['unit_price']) && (float)$id['unit_price'] > 0): ?>
                  <span class="mx-1.5">&bull;</span> <i class="fas fa-receipt me-1 text-secondary"></i> &#2547; <?= number_format((float)$id['unit_price'], 2) ?>
                <?php endif; ?>
              </div>
            </div>
          </div>

          <div class="d-flex align-items-center gap-2 no-print btn-action-group">
            <?php if (!empty($id['purbani_serial_number'])): ?>
              <a href="repair_management.php?serial=<?= urlencode($id['purbani_serial_number']) ?>" class="btn btn-outline-danger btn-sm rounded-2 py-1.5 px-2.5" title="Log or View Repairs">
                <i class="fas fa-wrench me-1"></i> Repair Record
              </a>
              <a href="transfer_center.php?search=<?= urlencode($id['purbani_serial_number']) ?>" class="btn btn-outline-warning btn-sm rounded-2 py-1.5 px-2.5 text-dark" title="Transfer Device">
                <i class="fas fa-exchange-alt me-1"></i> Transfer Asset
              </a>
            <?php endif; ?>
            <a href="product_journey.php" class="btn btn-light border btn-sm rounded-2 py-1.5 px-2.5 text-secondary">
              <i class="fas fa-arrow-left me-1"></i> New Search
            </a>
          </div>
        </div>

        <div class="journey-overview" aria-label="Journey overview">
          <div><span class="journey-overview-icon"><i class="fas fa-route" aria-hidden="true"></i></span><div><small>Recorded events</small><strong><?= count($journey['timeline_events']) ?> <?= count($journey['timeline_events']) === 1 ? 'milestone' : 'milestones' ?></strong></div></div>
          <div><span class="journey-overview-icon"><i class="fas fa-building" aria-hidden="true"></i></span><div><small>Current branch</small><strong><?= htmlspecialchars($id['company_code']) ?></strong></div></div>
          <div><span class="journey-overview-icon"><i class="fas fa-user-shield" aria-hidden="true"></i></span><div><small>Current custody</small><strong id="journeyCustodyOverview"><?= htmlspecialchars($custody['holder_label']) ?></strong></div></div>
        </div>
        <div class="row g-3 journey-detail-layout">
          <!-- Left Column: Custody & Hardware Specs -->
          <div class="col-lg-4 journey-sidebar">
            <div class="card-custom" id="journeyCustodyCard" data-asset-id="<?= (int)$id['asset_id'] ?>">
              <?php require __DIR__ . '/partials/product_journey_custody.php'; ?>
            </div>
            <?php
              $journeyAssetId = (int)($id['asset_id'] ?? 0);
              $serialFieldsReady = $journeyAssetId && asset_serial_columns_installed($pdo);
              $draftFieldValues = $serialFieldsReady ? asset_serial_columns($pdo, $journeyAssetId)
                  : ($journeyAssetId ? asset_draft_field_values($pdo, $journeyAssetId) : []);
              $canOpenSerialFields = $serialFieldsReady && inventory_can_module($pdo, 'assets');
            ?>
            <?php if ($draftFieldValues || $canOpenSerialFields): ?>
            <section class="card-custom" aria-labelledby="asset-extra-fields-title">
              <div class="card-custom-header" id="asset-extra-fields-title">Extra fields for this asset</div>
              <div class="card-custom-body">
                <?php if ($draftFieldValues): ?><dl class="mb-0">
                <?php foreach ($draftFieldValues as $field): ?>
                  <dt><?= htmlspecialchars($field['label'], ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?></dt>
                  <dd><?= htmlspecialchars(($field['field_value'] ?? '') === '' ? '—' : $field['field_value'], ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?></dd>
                <?php endforeach; ?>
                </dl><?php endif; ?>
                <?php if ($canOpenSerialFields): ?><a href="asset_serial_columns.php?asset=<?= $journeyAssetId ?>">Manage asset columns</a><?php endif; ?>
              </div>
            </section>
            <?php endif; ?>

            <?php
              $qrVersions = $journey['qr_versions'] ?? [];
              if (!$qrVersions && !empty($id['asset_id'])) {
                  $legacyQr = stock_in_qr_latest_for_assets($pdo, [[
                      'id' => $id['asset_id'], 'company_code' => $id['company_code'],
                      'purbani_serial_number' => $id['purbani_serial_number'],
                      'prd_serial_number' => $id['prd_serial_number'],
                  ]], (string)$id['company_code']);
                  if (isset($legacyQr[(int)$id['asset_id']])) {
                      $qrVersions[] = [
                          'id' => $legacyQr[(int)$id['asset_id']]['id'], 'version_no' => 1,
                          'event_type' => 'initial', 'source_stock_in_id' => $legacyQr[(int)$id['asset_id']]['id'],
                          'created_at' => '', 'snapshot' => [
                              'asset_tag' => $id['purbani_serial_number'], 'product_serial' => $id['prd_serial_number'],
                              'category' => $id['category_name'], 'brand_model' => $id['brand_model'],
                              'configuration' => [['label' => 'Specification', 'value' => $legacyQr[(int)$id['asset_id']]['unit']['specification']]],
                          ],
                      ];
                  }
              }
            ?>
            <section class="card-custom journey-qr-card" aria-labelledby="journeyQrHistoryTitle">
              <div class="card-custom-header">
                <span id="journeyQrHistoryTitle"><i class="fas fa-qrcode text-primary me-2" aria-hidden="true"></i>Device QR history</span>
                <span class="text-muted small"><?= count($qrVersions) ?> version<?= count($qrVersions) === 1 ? '' : 's' ?></span>
              </div>
              <div class="card-custom-body">
                <?php if (!$qrVersions): ?>
                  <p class="text-muted small mb-0">No device QR has been generated for this asset yet.</p>
                <?php else: ?>
                  <div class="d-grid gap-3">
                    <?php foreach ($qrVersions as $qrIndex => $qrVersion):
                      $isCurrentQr = $qrIndex === count($qrVersions) - 1;
                      $isLegacyQr = !empty($qrVersion['source_stock_in_id']);
                      $qrHref = $isLegacyQr
                          ? 'stock_in_qr.php?id=' . (int)$qrVersion['source_stock_in_id']
                          : 'asset_qr.php?version_id=' . (int)$qrVersion['id'];
                      $qrImage = $qrHref . '&format=preview';
                      $qrSnapshot = $qrVersion['snapshot'] ?? [];
                    ?>
                      <article class="d-flex gap-3 align-items-start border rounded-3 p-2">
                        <a href="<?= htmlspecialchars($qrHref, ENT_QUOTES) ?>" target="_blank" rel="noopener" aria-label="Open device QR version <?= (int)$qrVersion['version_no'] ?>">
                          <img src="<?= htmlspecialchars($qrImage, ENT_QUOTES) ?>" width="82" height="82" loading="lazy" alt="QR version <?= (int)$qrVersion['version_no'] ?>">
                        </a>
                        <div class="small min-w-0">
                          <div class="d-flex flex-wrap align-items-center gap-2 mb-1">
                            <strong>QR v<?= (int)$qrVersion['version_no'] ?></strong>
                            <?php if ($isCurrentQr): ?><span class="badge bg-success-subtle text-success">Current</span><?php else: ?><span class="badge bg-secondary-subtle text-secondary">Previous</span><?php endif; ?>
                          </div>
                          <div><?= $qrVersion['event_type'] === 'upgrade' ? 'After asset upgrade' : 'Original device QR' ?></div>
                          <?php if (!empty($qrVersion['created_at'])): ?><div class="text-muted"><?= htmlspecialchars((string)$qrVersion['created_at']) ?></div><?php endif; ?>
                          <?php foreach (($qrSnapshot['configuration'] ?? []) as $spec): ?>
                            <?php if (trim((string)($spec['value'] ?? '')) !== ''): ?><div class="text-muted"><?= htmlspecialchars((string)$spec['label']) ?>: <?= htmlspecialchars((string)$spec['value']) ?></div><?php endif; ?>
                          <?php endforeach; ?>
                          <a class="d-inline-block mt-1" href="<?= htmlspecialchars($qrHref, ENT_QUOTES) ?>" target="_blank" rel="noopener">Open QR label</a>
                        </div>
                      </article>
                    <?php endforeach; ?>
                  </div>
                <?php endif; ?>
              </div>
            </section>

            <!-- Attached Documents Card (Always rendered so Documents tab shows auto-linked invoices + optional attach) -->
            <?php
              $journey_docs = $journey['stock_in_documents'] ?? [];
              $can_attach_docs = ($is_admin || inventory_can_manage_module($pdo, 'assets') || inventory_can_manage_module($pdo, 'receiving')) && !empty($id['asset_id']);
            ?>
            <div class="card-custom journey-documents-card" id="journeyDocumentsCard"
                 data-asset-id="<?= (int)($id['asset_id'] ?? 0) ?>"
                 data-csrf="<?= htmlspecialchars($_SESSION['product_journey_csrf']) ?>"
                 data-doc-count="<?= count($journey_docs) ?>">
              <div class="card-custom-header">
                <div class="d-flex align-items-center gap-2">
                  <span><i class="fas fa-file-invoice text-primary me-2"></i>Payment Invoices &amp; Challans</span>
                  <span class="badge bg-primary-subtle text-primary border border-primary-subtle" id="journeyDocCountBadge"><?= count($journey_docs) ?></span>
                </div>
                <?php if ($can_attach_docs): ?>
                  <button type="button" class="btn btn-sm btn-primary py-1 px-2 no-print" id="journeyToggleAttachBtn" style="font-size: 11px;">
                    <i class="fas fa-paperclip me-1"></i> Attach Invoice / Challan
                  </button>
                <?php endif; ?>
              </div>
              <div class="card-custom-body">
                <div id="journeyDocFeedback" class="d-none" role="alert"></div>

                <?php if ($can_attach_docs): ?>
                  <form id="journeyDocAttachForm" class="pj-attach-form no-print mb-3" enctype="multipart/form-data" hidden>
                    <div class="row g-2 mb-2">
                      <div class="col-sm-4">
                        <label class="form-label mb-1 small fw-semibold text-muted" for="pjDocVendor">Shop / Vendor Name</label>
                        <input type="text" class="form-control form-control-sm" id="pjDocVendor" name="vendor_name" value="<?= htmlspecialchars($id['purchase_from'] ?? '') ?>" placeholder="e.g., Star Tech, Ryans">
                      </div>
                      <div class="col-sm-3">
                        <label class="form-label mb-1 small fw-semibold text-muted" for="pjDocInvoiceNo">Invoice / Challan No</label>
                        <input type="text" class="form-control form-control-sm" id="pjDocInvoiceNo" name="invoice_no" placeholder="e.g., INV-2026-104">
                      </div>
                      <div class="col-sm-2">
                        <label class="form-label mb-1 small fw-semibold text-muted" for="pjDocDate">Invoice Date</label>
                        <input type="date" class="form-control form-control-sm" id="pjDocDate" name="invoice_date" value="<?= htmlspecialchars(!empty($id['purchase_date']) && $id['purchase_date'] !== '0000-00-00' ? substr((string)$id['purchase_date'], 0, 10) : date('Y-m-d')) ?>">
                      </div>
                      <div class="col-sm-3">
                        <label class="form-label mb-1 small fw-semibold text-muted" for="pjDocType">Document Type</label>
                        <select class="form-select form-select-sm" id="pjDocType" name="document_type">
                          <option value="Payment Invoice">Payment Invoice</option>
                          <option value="Challan Copy">Challan Copy</option>
                          <option value="Payment Invoice / Challan" selected>Payment Invoice / Challan</option>
                          <option value="Warranty Card">Warranty Card</option>
                        </select>
                      </div>
                    </div>
                    <div class="d-flex flex-wrap align-items-center justify-content-between gap-2">
                      <input type="file" class="form-control form-control-sm" id="pjDocFiles" name="invoice_files[]" accept=".pdf,.jpg,.jpeg,.png,.webp,application/pdf,image/jpeg,image/png,image/webp" multiple required style="max-width: 360px;">
                      <div class="d-flex gap-2">
                        <button type="button" class="btn btn-sm btn-light border" id="pjDocCancelBtn">Cancel</button>
                        <button type="submit" class="btn btn-sm btn-primary" id="pjDocUploadBtn">
                          <i class="fas fa-upload me-1"></i> Upload Document
                        </button>
                      </div>
                    </div>
                  </form>
                <?php endif; ?>

                <div id="journeyDocList" class="pj-doc-list"></div>
                <script id="journeyDocsInitialData" type="application/json"><?= json_encode($journey_docs, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_UNICODE) ?></script>
              </div>
            </div>
          </div>

          <!-- Right Column: Visual Lifecycle Journey Timeline -->
          <div class="col-lg-8 journey-history">
            <?php if ($usageNotes): ?>
              <section class="card-custom journey-usage-card" aria-labelledby="journeyUsageNotesTitle">
                <div class="card-custom-header">
                  <span id="journeyUsageNotesTitle"><i class="fas fa-comment-dots text-primary me-2" aria-hidden="true"></i>Usage Notes</span>
                </div>
                <div class="card-custom-body">
                  <ol class="journey-usage-notes">
                    <?php foreach ($usageNotes as $note): ?>
                      <li><?= htmlspecialchars($note, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?></li>
                    <?php endforeach; ?>
                  </ol>
                </div>
              </section>
            <?php endif; ?>
            <div class="card-custom">
              <div class="card-custom-header">
                <div>
                  <i class="fas fa-timeline text-primary me-2"></i>
                  <span>Journey timeline</span>
                </div>
                <div class="text-muted small">
                  <?= count($journey['timeline_events']) ?> Recorded Milestone<?= count($journey['timeline_events']) > 1 ? 's' : '' ?>
                </div>
              </div>
              <div class="card-custom-body">
                <div class="journey-timeline">
                  <?php foreach ($journey['timeline_events'] as $idx => $event): 
                      $is_last = ($idx === count($journey['timeline_events']) - 1);
                  ?>
                    <div class="timeline-item <?= $is_last ? 'active' : '' ?>">
                      <div class="timeline-icon-marker">
                        <i class="<?= htmlspecialchars($event['icon']) ?>"></i>
                      </div>
                      <div class="timeline-card">
                        <div class="d-flex flex-wrap align-items-center justify-content-between gap-2 mb-2">
                          <div class="d-flex align-items-center gap-2">
                            <span class="badge <?= htmlspecialchars($event['badge_class']) ?>">
                              <?= htmlspecialchars($event['badge']) ?>
                            </span>
                            <h6 class="fw-bold mb-0 text-dark"><?= htmlspecialchars($event['title']) ?></h6>
                          </div>
                          <?php if (!empty($event['date'])): ?>
                            <?php
                              $eventDay = substr($event['date'], 0, 10);
                              $eventTime = $event['recorded_time'] ?? '';
                            ?>
                            <time class="text-muted small fw-semibold" datetime="<?= htmlspecialchars($eventDay . ($eventTime !== '' ? 'T' . $eventTime : '')) ?>">
                              <i class="far fa-clock me-1 text-secondary" aria-hidden="true"></i><?= htmlspecialchars(date('d M Y', strtotime($eventDay)) . ($eventTime !== '' ? ', ' . $eventTime : '')) ?>
                            </time>
                          <?php endif; ?>
                        </div>

                        <p class="text-secondary mb-2" style="font-size: 0.84rem;">
                          <?= htmlspecialchars($event['summary']) ?>
                        </p>

                        <?php if (!empty($event['transfer_cards'])): ?>
                          <div class="journey-transfer-cards">
                            <?php foreach ($event['transfer_cards'] as $cardTitle => $fields): ?>
                              <section class="journey-transfer-card" aria-label="<?= htmlspecialchars($cardTitle) ?>">
                                <div class="journey-transfer-card-title"><?= htmlspecialchars($cardTitle) ?></div>
                                <dl class="journey-transfer-fields">
                                  <?php foreach ($fields as $label => $value): ?>
                                    <div>
                                      <dt><?= htmlspecialchars($label) ?></dt>
                                      <dd><?= htmlspecialchars($value !== '' ? $value : 'Not recorded') ?></dd>
                                    </div>
                                  <?php endforeach; ?>
                                </dl>
                              </section>
                            <?php endforeach; ?>
                          </div>
                        <?php elseif (!empty($event['details'])): ?>
                          <div class="bg-light p-2.5 rounded-2 border mb-2">
                            <div class="row g-2">
                              <?php foreach ($event['details'] as $lbl => $val): if ($val === '' || $val === null) continue; ?>
                                <div class="col-sm-6">
                                  <div class="text-muted" style="font-size: 0.72rem; font-weight: 600; text-transform: uppercase;"><?= htmlspecialchars($lbl) ?></div>
                                  <div class="fw-semibold text-dark" style="font-size: 0.82rem;"><?= htmlspecialchars($val) ?></div>
                                </div>
                              <?php endforeach; ?>
                            </div>
                          </div>
                        <?php endif; ?>
                        <?php if (!empty($event['recorded_at']) && empty($event['recorded_time'])): ?>
                          <div class="journey-transfer-recorded">Recorded at <?= htmlspecialchars($event['recorded_at']) ?></div>
                        <?php endif; ?>

                        <!-- Attached documents in timeline step -->
                        <?php if (!empty($event['documents'])): ?>
                          <div class="d-flex align-items-center gap-2 flex-wrap mt-2">
                            <span class="text-muted small fw-semibold"><i class="fas fa-paperclip me-1"></i>Challan Copy:</span>
                            <?php foreach ($event['documents'] as $edoc): ?>
                              <a href="<?= htmlspecialchars($edoc['view_url'] ?? $edoc['file_path']) ?>" target="_blank" rel="noopener" class="badge bg-white text-primary border py-1 px-2 text-decoration-none">
                                <i class="fas <?= !empty($edoc['is_image']) ? 'fa-file-image text-primary' : 'fa-file-pdf text-danger' ?> me-1"></i><?= htmlspecialchars($edoc['original_file_name']) ?>
                              </a>
                            <?php endforeach; ?>
                          </div>
                        <?php endif; ?>

                        <!-- Direct Action Link -->
                        <?php if (!empty($event['action_url'])): ?>
                          <div class="mt-2 text-end no-print">
                            <a href="<?= htmlspecialchars($event['action_url']) ?>" target="_blank" class="btn btn-sm btn-outline-primary py-0.5 px-2 rounded-2" style="font-size: 0.74rem;">
                              <?= htmlspecialchars($event['action_label'] ?? 'View Record') ?> <i class="fas fa-external-link-alt ms-1"></i>
                            </a>
                          </div>
                        <?php endif; ?>
                      </div>
                    </div>
                  <?php endforeach; ?>

                  <!-- Live Active Health / Final Step -->
                  <div class="timeline-item active journey-current-state">
                    <div class="timeline-icon-marker" style="border-color: #10B981; color: #10B981; background: #ECFDF5;">
                      <i class="fas fa-circle-check"></i>
                    </div>
                    <div class="timeline-card" style="border-color: #A7F3D0; background: #F0FDF4;">
                      <div class="d-flex align-items-center justify-content-between">
                        <div class="d-flex align-items-center gap-2">
                          <span class="badge bg-success text-white">Live State</span>
                          <h6 class="fw-bold mb-0 text-success-emphasis">Current Operational Condition</h6>
                        </div>
                        <span class="badge bg-success-subtle text-success border border-success-subtle px-2 py-1 fw-bold">
                          <?= htmlspecialchars($id['status']) ?>
                        </span>
                      </div>
                      <p class="text-secondary small mt-1 mb-0">
                        Asset is currently tracked as <strong><?= htmlspecialchars($id['status']) ?></strong> in <strong><?= htmlspecialchars($id['company_code']) ?></strong>.
                        Current custody is <strong><?= htmlspecialchars($custody['holder_label']) ?></strong>.
                      </p>
                    </div>
                  </div>

                </div>
              </div>
            </div>
          </div>
        </div>

            <!-- Hardware Specifications Card -->
            <section class="card-custom journey-specifications">
              <div class="card-custom-header">
                <span><i class="fas fa-microchip text-primary me-2"></i>Asset Specifications</span>
                <span class="text-muted small"><?= htmlspecialchars($id['category_name']) ?></span>
              </div>
              <div class="card-custom-body p-0">
                <table class="table spec-table table-sm mb-0">
                  <tbody>
                    <?php if ($journey['ledger_details']): ?>
                      <?php foreach ($journey['ledger_details'] as [$label, $value]): ?>
                        <tr>
                          <th scope="row"><?= htmlspecialchars($label) ?></th>
                          <td><?= htmlspecialchars($value === '' ? '—' : $value) ?></td>
                        </tr>
                      <?php endforeach; ?>
                    <?php else: ?>
                    <tr>
                      <th>Brand / Model</th>
                      <td class="fw-semibold text-dark"><?= htmlspecialchars($id['brand_model'] ?: 'N/A') ?></td>
                    </tr>
                    <?php if (!empty($specs['processor'])): ?>
                      <tr>
                        <th>Processor</th>
                        <td><?= htmlspecialchars($specs['processor']) ?></td>
                      </tr>
                    <?php endif; ?>
                    <?php if (!empty($specs['ram'])): ?>
                      <tr>
                        <th>RAM</th>
                        <td><?= htmlspecialchars($specs['ram']) ?></td>
                      </tr>
                    <?php endif; ?>
                    <?php if (!empty($specs['storage_ssd']) || !empty($specs['storage_nvme']) || !empty($specs['storage_hdd'])): ?>
                      <tr>
                        <th>Storage</th>
                        <td>
                          <?php 
                            $storage_parts = [];
                            if (!empty($specs['storage_nvme'])) $storage_parts[] = "NVMe: {$specs['storage_nvme']}";
                            if (!empty($specs['storage_ssd'])) $storage_parts[] = "SSD: {$specs['storage_ssd']}";
                            if (!empty($specs['storage_hdd'])) $storage_parts[] = "HDD: {$specs['storage_hdd']}";
                            echo htmlspecialchars(implode(', ', $storage_parts));
                          ?>
                        </td>
                      </tr>
                    <?php endif; ?>
                    <?php if (!empty($specs['display_size'])): ?>
                      <tr>
                        <th>Display</th>
                        <td><?= htmlspecialchars($specs['display_size']) ?></td>
                      </tr>
                    <?php endif; ?>
                    <tr>
                      <th>Warranty</th>
                      <td><?= htmlspecialchars($id['warranty_period'] ?: 'N/A') ?></td>
                    </tr>
                    <tr>
                      <th>Supplier / Vendor</th>
                      <td><?= htmlspecialchars($id['purchase_from'] ?: 'N/A') ?></td>
                    </tr>
                    <?php if (!empty($specs['raw_spec'])): ?>
                      <tr>
                        <th>Details</th>
                        <td><?= htmlspecialchars($specs['raw_spec']) ?></td>
                      </tr>
                    <?php endif; ?>
                    <?php endif; ?>
                  </tbody>
                </table>
              </div>
            </section>


      <!-- Case 3: Empty Default State (Instructions & Fast Suggestions) -->
      <?php elseif (empty($matches) && empty($error_message)): ?>
        <section class="journey-start">
          <div class="journey-start-intro">
            <span class="journey-eyebrow">YOUR ASSET, EVERY STEP</span>
            <h2>One asset.<br>Its complete story.</h2>
            <p>Find purchase records, ownership changes and service history in one place.</p>
            <form method="get" class="journey-start-search">
              <label for="start-asset-search">Asset tag, hardware serial or challan number</label>
              <div class="journey-search-control"><i class="fas fa-search" aria-hidden="true"></i><input id="start-asset-search" name="search" placeholder="e.g. HO-LP-125" required><button class="btn btn-primary" type="submit">Find asset &rarr;</button></div>
            </form>
            <div class="journey-start-steps"><span>01 <b>Find your asset</b></span><span>02 <b>Explore its history</b></span><span>03 <b>View records</b></span></div>
          </div>
          <div class="journey-start-guide"><span class="journey-guide-icon"><i class="fas fa-route" aria-hidden="true"></i></span><h3>From purchase<br>to present.</h3><p>Follow the records behind every device.</p><ul><li>Purchase &amp; stock entry</li><li>Assignment &amp; transfers</li><li>Repair &amp; maintenance</li><li>Current custody &amp; condition</li></ul></div>
        </section>
        <?php if (!empty($recent_assets)): ?>
          <section class="journey-recent"><header><div><span class="journey-eyebrow">QUICK ACCESS</span><h2>Recently active assets</h2></div><span>Select an asset to explore its journey</span></header><div class="journey-recent-grid">
          <?php foreach (array_slice($recent_assets, 0, 6) as $ra):
              $sn = !empty($ra['purbani_serial_number']) ? $ra['purbani_serial_number'] : $ra['prd_serial_number']; ?>
            <a href="product_journey.php?search=<?= urlencode($sn) ?>" class="journey-recent-asset">
              <div class="journey-recent-top"><span class="tag-pill tag-purbani"><?= htmlspecialchars($sn) ?></span><span><?= htmlspecialchars($ra['company_code']) ?></span></div>
              <h3><?= htmlspecialchars($ra['brand_model'] ?: $ra['item_name']) ?></h3>
              <p><?= !empty($ra['user_name']) ? htmlspecialchars($ra['user_name']) : htmlspecialchars($ra['status'] ?? 'In Stock') ?></p><span class="journey-recent-arrow" aria-hidden="true">&nearr;</span>
            </a>
          <?php endforeach; ?>
          </div></section>
        <?php endif; ?>
      <?php endif; ?>

    </main>
  </div>
</div>

<!-- Inline Document Preview Modal (PDF / Image) -->
<div class="modal fade" id="journeyDocPreviewModal" tabindex="-1" aria-labelledby="journeyDocPreviewTitle" aria-hidden="true">
  <div class="modal-dialog modal-xl modal-dialog-centered modal-dialog-scrollable">
    <div class="modal-content" style="border-radius:10px;overflow:hidden;">
      <div class="modal-header py-2 px-3 bg-light">
        <div>
          <h5 class="modal-title fw-bold mb-0" id="journeyDocPreviewTitle" style="font-size:14px;">Document Preview</h5>
          <div id="journeyDocPreviewMeta" class="small text-muted" style="font-size:11.5px;"></div>
        </div>
        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
      </div>
      <div class="modal-body p-3" id="journeyDocPreviewBody"></div>
      <div class="modal-footer py-2 px-3 bg-light">
        <a href="#" id="journeyDocPreviewOpen" target="_blank" rel="noopener" class="btn btn-sm btn-outline-primary"><i class="fas fa-arrow-up-right-from-square me-1"></i>Open in New Tab</a>
        <a href="#" id="journeyDocPreviewDownload" class="btn btn-sm btn-primary"><i class="fas fa-download me-1"></i>Download</a>
        <button type="button" class="btn btn-sm btn-secondary" data-bs-dismiss="modal">Close</button>
      </div>
    </div>
  </div>
</div>

<script src="https://code.jquery.com/jquery-3.6.0.min.js"></script>
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0-alpha3/dist/js/bootstrap.bundle.min.js"></script>
<script src="js/product_journey.js?v=<?= filemtime(__DIR__ . '/js/product_journey.js') ?>"></script>
</body>
</html>
