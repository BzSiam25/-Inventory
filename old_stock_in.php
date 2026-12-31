<?php
if (session_status() === PHP_SESSION_NONE) session_start();
if (empty($_SESSION['logged_in'])) { require_once __DIR__ . '/login_required.php'; inventory_login_required(); }
require_once __DIR__ . '/config.php';
require_once __DIR__ . '/office_transfer_helper.php';
require_once __DIR__ . '/return_stock_helper.php';
require_once __DIR__ . '/asset_upgrade_helper.php';
require_once __DIR__ . '/inventory_operation_approval_helper.php';

$companies = get_factory_names();
$company = is_super_admin() ? trim($_GET['company'] ?? $_POST['company'] ?? 'HO') : get_user_company();
if (!isset($companies[$company]) || !check_company_access($company)) { http_response_code(403); exit('Company access denied.'); }
header('Cache-Control: no-store');
$_SESSION['old_stock_csrf'] ??= bin2hex(random_bytes(32));
$error = '';
$initialMode = ($_GET['mode'] ?? $_POST['mode'] ?? '') === 'parts' ? 'parts' : 'devices';
$componentTypes = asset_upgrade_types();

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
    try {
        if (!hash_equals($_SESSION['old_stock_csrf'], (string)($_POST['csrf'] ?? ''))) {
            throw new RuntimeException('Session expired. Refresh Old Stock In and try again.');
        }
        $action = $_POST['stock_action'] ?? '';
        $stockAssetId = (int)($_POST['asset_id'] ?? 0);
        if (!in_array($action, ['assign_part', 'reassign', 'release'], true)) {
            throw new RuntimeException('Invalid Old Stock action.');
        }
        $stockItem = array_column(old_stock_assets($pdo, $company), null, 'id')[$stockAssetId] ?? null;
        if (!$stockItem) throw new RuntimeException('This item is no longer listed in this office’s Old Stock In.');
        if ($action === 'assign_part') {
            if ($stockItem['item_kind'] !== 'part') throw new RuntimeException('Select a part or component.');
            $targetAssetId = (int)($_POST['target_asset_id'] ?? 0);
            $componentType = trim((string)($_POST['component_type'] ?? ''));
            $afterSpec = trim((string)($_POST['after_spec'] ?? ''));
            $date = trim((string)($_POST['date'] ?? ''));
            $note = trim((string)($_POST['note'] ?? ''));
            $tz = new DateTimeZone('Asia/Dhaka');
            $now = new DateTimeImmutable('now', $tz);
            $dateObj = DateTimeImmutable::createFromFormat('!Y-m-d', $date, $tz);
            if (!$dateObj || $dateObj->format('Y-m-d') !== $date || $date > $now->format('Y-m-d')) {
                throw new InvalidArgumentException('Enter a valid date, today or earlier.');
            }
            $performedAt = $date === $now->format('Y-m-d')
                ? $now->format('Y-m-d\TH:i')
                : ($date . 'T12:00');
            $upgradeInput = [
                'asset_id' => $targetAssetId,
                'performed_at' => $performedAt,
                'note' => $note !== '' ? $note : 'Assigned from Old Stock In (Parts)',
                'lines' => [[
                    'type' => $componentType,
                    'source' => 'old',
                    'id' => $stockAssetId,
                    'quantity' => 1,
                    'after' => $afterSpec,
                ]],
            ];
            $plan = asset_upgrade_plan($pdo, $company, $upgradeInput, false);
            $upgradeInput['preview_token'] = asset_upgrade_preview_token($plan, $_SESSION['old_stock_csrf']);
            $upgradeInput['request_key'] = bin2hex(random_bytes(20));
            if (operation_approval_is_moderator()) {
                $id = operation_approval_request_upgrade($pdo, 'upgrade', $company, $upgradeInput, $_SESSION['old_stock_csrf']);
                header('Location: inventory_operation_approvals.php?id=' . $id, true, 303);
                exit;
            }
            $upgradeId = asset_upgrade_confirm($pdo, $company, $upgradeInput, (string)$_SESSION['emp_id'], $_SESSION['old_stock_csrf']);
            $_SESSION['old_stock_message'] = "Part assigned to device (Upgrade #$upgradeId). Device specifications and component history have been updated.";
            header('Location: old_stock_in.php?' . http_build_query(['company' => $company, 'mode' => 'parts']));
            exit;
        }
        if ($action === 'reassign' && operation_approval_is_moderator()) {
            $input = ['mode'=>'reassign'] + array_intersect_key($_POST, array_flip(['employee_id','version','date','note']));
            $input['note'] ??= '';
            $id = operation_approval_request_transfer($pdo, 'internal', $company, $stockAssetId, $input);
            header('Location: inventory_operation_approvals.php?id=' . $id, true, 303);
            exit;
        }
        process_return_stock_action($pdo, $action, $stockAssetId, $company, $_POST);
        $_SESSION['old_stock_message'] = $action === 'reassign'
            ? 'Item assigned from Old Stock In. New user and the full return/reassignment history have been saved.'
            : 'Repair completed. Item is now available for assignment.';
        header('Location: old_stock_in.php?' . http_build_query(['company' => $company, 'mode' => $initialMode]));
        exit;
    } catch (Throwable $e) {
        $error = $e->getMessage();
    }
}

if (($_GET['action'] ?? '') === 'employee_lookup') {
    header('Content-Type: application/json');
    try {
        echo json_encode(['success' => true, 'employee' => find_company_employee($pdo, $company, trim($_GET['employee_id'] ?? ''))], JSON_HEX_TAG | JSON_HEX_AMP);
    } catch (Throwable $e) {
        http_response_code(422);
        echo json_encode(['success' => false, 'message' => $e->getMessage()]);
    }
    exit;
}

if (($_GET['action'] ?? '') === 'device_lookup') {
    session_write_close();
    header('Content-Type: application/json; charset=utf-8');
    try {
        $term = is_string($_GET['q'] ?? null) ? trim($_GET['q']) : '';
        $matches = $term === '' ? [] : asset_upgrade_find_targets($pdo, $company, mb_substr($term, 0, 150));
        echo json_encode(['success' => true, 'matches' => $matches], JSON_HEX_TAG | JSON_HEX_AMP | JSON_UNESCAPED_UNICODE);
    } catch (Throwable $e) {
        http_response_code(422);
        echo json_encode(['success' => false, 'message' => $e->getMessage()]);
    }
    exit;
}

if (($_GET['action'] ?? '') === 'device_details') {
    session_write_close();
    header('Content-Type: application/json; charset=utf-8');
    try {
        $targetId = asset_upgrade_positive_id($_GET['target_asset_id'] ?? null);
        if (!$targetId) {
            throw new InvalidArgumentException('Select a valid target device.');
        }
        $summary = asset_upgrade_target_summary($pdo, asset_upgrade_target($pdo, $company, $targetId));
        echo json_encode(['success' => true, 'device' => $summary], JSON_HEX_TAG | JSON_HEX_AMP | JSON_UNESCAPED_UNICODE);
    } catch (Throwable $e) {
        http_response_code(422);
        echo json_encode(['success' => false, 'message' => $e->getMessage()]);
    }
    exit;
}

if (($_GET['action'] ?? '') === 'usage') {
    header('Content-Type: application/json');
    try {
        $rows = old_stock_assets($pdo, $company);
        $id = (int)($_GET['asset_id'] ?? 0);
        $found = null;
        foreach ($rows as $row) if ($row['id'] === $id) $found = $row;
        if (!$found) throw new RuntimeException('This item is not in this office’s Old Stock In.');
        $usage = get_internal_asset_usage($pdo, $id, $company);
        $usage['purchase_origin'] = $found['purchase_origin'];
        $usage['office'] = $found['office'];
        $usage['clearance'] = $found['clearance'];
        echo json_encode($usage, JSON_HEX_TAG | JSON_HEX_AMP);
    } catch (Throwable $e) {
        http_response_code(404);
        echo json_encode(['success' => false, 'message' => $e->getMessage()]);
    }
    exit;
}

$data = ['company' => $company, 'mode' => $initialMode, 'rows' => old_stock_assets($pdo, $company)];
if (($_GET['action'] ?? '') === 'live') {
    header('Content-Type: application/json');
    echo json_encode(['success' => true] + $data, JSON_HEX_TAG | JSON_HEX_AMP);
    exit;
}
function os_h($v) { return htmlspecialchars((string)$v, ENT_QUOTES, 'UTF-8'); }
$todayDhaka = (new DateTimeImmutable('now', new DateTimeZone('Asia/Dhaka')))->format('Y-m-d');
?>
<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width,initial-scale=1">
    <title>Old Stock In</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.7.2/css/all.min.css" rel="stylesheet">
    <link href="css/asset_live_search.css" rel="stylesheet">
    <link href="css/old_stock_in.css?v=20261227-1" rel="stylesheet">
</head>
<body>
<div class="container-fluid p-0"><div class="row g-0">
<?php include 'sidebar.php'; ?>
<main class="col-md-9 col-lg-10 old-stock-page">
    <header class="old-stock-heading">
        <div class="old-stock-title-group">
            <span class="old-stock-title-icon" aria-hidden="true"><svg width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round"><path d="m12 3 8 4.5v9L12 21l-8-4.5v-9L12 3Z"/><path d="m4 7.5 8 4.5 8-4.5M12 12v9m-4-16 8 4.5"/></svg></span>
            <div>
                <p class="old-stock-eyebrow"><?= os_h($companies[$company]) ?> <span>/ Device &amp; parts lifecycle</span></p>
                <h1>Old Stock In <span class="old-stock-office"><?= os_h($company) ?></span></h1>
                <p>Assign devices to employees, install parts in devices, or issue Other components directly to employees.</p>
            </div>
        </div>
        <div class="old-stock-heading-actions">
            <a class="btn btn-outline-secondary btn-sm" href="internal_transfers.php?company=<?= urlencode($company) ?>">Internal Transfer</a>
            <a class="btn btn-primary btn-sm" href="transfer_center.php?company=<?= urlencode($company) ?>">Office Transfer <span aria-hidden="true">→</span></a>
        </div>
    </header>
    <?php if ($error): ?><div class="alert alert-danger" role="alert"><?= os_h($error) ?></div><?php endif; ?>
    <?php if (!empty($_SESSION['old_stock_message'])): ?><div class="alert alert-success" role="status"><?= os_h($_SESSION['old_stock_message']) ?></div><?php unset($_SESSION['old_stock_message']); endif; ?>

    <section class="old-stock-ledger" aria-label="Old stock inventory">
        <div class="old-stock-ledger-heading">
            <div>
                <h2><span id="oldStockHeadingTitle">Device inventory</span> <span id="oldStockCount"></span></h2>
                <p id="oldStockHeadingSubtitle">Complete devices ready for assignment or repair.</p>
            </div>
            <div class="old-stock-mode-wrap">
                <div class="old-stock-mode-toggle" role="tablist" aria-label="Old Stock In module">
                    <button type="button" role="tab" class="old-stock-mode-btn <?= $initialMode === 'devices' ? 'active' : '' ?>" data-old-stock-mode="devices" aria-selected="<?= $initialMode === 'devices' ? 'true' : 'false' ?>">
                        <i class="fas fa-laptop" aria-hidden="true"></i> Devices <span data-old-stock-mode-count="devices">0</span>
                    </button>
                    <button type="button" role="tab" class="old-stock-mode-btn <?= $initialMode === 'parts' ? 'active' : '' ?>" data-old-stock-mode="parts" aria-selected="<?= $initialMode === 'parts' ? 'true' : 'false' ?>">
                        <i class="fas fa-memory" aria-hidden="true"></i> Parts &amp; Components <span data-old-stock-mode-count="parts">0</span>
                    </button>
                </div>
                <small id="oldStockLive" class="old-stock-live" role="status">Live · every 10 seconds</small>
            </div>
        </div>
        <div class="old-stock-controls">
            <div class="old-stock-filter-row">
                <nav class="old-stock-tabs" aria-label="Item status">
                    <?php foreach (['all' => 'All items', 'available' => 'Available', 'repair' => 'Under repair', 'assigned' => 'Office arrivals'] as $key => $label): ?>
                    <button type="button" class="old-stock-tab <?= $key === 'all' ? 'active' : '' ?>" data-old-stock-status="<?= $key ?>" aria-pressed="<?= $key === 'all' ? 'true' : 'false' ?>"><?= os_h($label) ?> <span data-old-stock-count="<?= $key ?>">0</span></button>
                    <?php endforeach; ?>
                </nav>
                <div class="old-stock-part-types" id="oldStockPartTypes" hidden aria-label="Filter by part type">
                    <button type="button" class="old-stock-part-pill active" data-part-type="all">All parts</button>
                    <?php foreach ($componentTypes as $typeKey => [$typeLabel]): ?>
                    <button type="button" class="old-stock-part-pill" data-part-type="<?= os_h($typeKey) ?>"><?= os_h($typeLabel) ?></button>
                    <?php endforeach; ?>
                </div>
            </div>
            <div class="old-stock-toolbar">
                <label class="old-stock-search"><i class="fas fa-search" aria-hidden="true"></i><input type="search" id="oldStockSearch" placeholder="Search device, part, serial or employee" aria-label="Search old stock items"></label>
                <div class="old-stock-filter-actions">
                    <?php if (is_super_admin()): ?>
                    <label class="visually-hidden" for="oldStockCompany">Office</label>
                    <select id="oldStockCompany">
                        <?php foreach ($companies as $code => $name): ?>
                        <option value="<?= os_h($code) ?>" <?= $code === $company ? 'selected' : '' ?>><?= os_h($name) ?> (<?= os_h($code) ?>)</option>
                        <?php endforeach; ?>
                    </select>
                    <?php endif; ?>
                    <button type="button" class="btn btn-outline-secondary btn-sm" id="oldStockRefresh"><i class="fas fa-rotate" aria-hidden="true"></i> Refresh</button>
                </div>
            </div>
        </div>
        <div class="old-stock-scroll old-stock-inventory-scroll">
            <table class="old-stock-inventory">
                <colgroup><col style="width:20%"><col style="width:14%"><col style="width:17%"><col style="width:22%"><col style="width:13%"><col style="width:14%"></colgroup>
                <thead><tr><th id="oldStockFirstCol">Device &amp; serial</th><th>Source &amp; received</th><th>Purchased for</th><th>User / Custody</th><th>Status</th><th class="old-stock-action-heading">Actions</th></tr></thead>
                <tbody id="oldStockRows"></tbody>
            </table>
        </div>
        <footer class="old-stock-ledger-footer"><span id="oldStockResult" role="status"></span><span><i class="fas fa-history" aria-hidden="true"></i> View opens the full history.</span></footer>
    </section>

    <dialog id="oldStockView" aria-labelledby="oldStockHistoryTitle">
        <header><div><p class="old-stock-eyebrow">ITEM HISTORY</p><h2 id="oldStockHistoryTitle">Users &amp; stock movements</h2><p id="oldStockViewAsset"></p></div><button type="button" class="old-stock-close" id="oldStockViewClose" aria-label="Close user history">×</button></header>
        <div class="old-stock-view-body old-stock-history-body">
            <p id="oldStockViewStatus" role="status"></p>
            <section class="old-stock-specifications" aria-labelledby="oldStockSpecificationsTitle">
                <div class="old-stock-section-title"><h3 id="oldStockSpecificationsTitle">Product specifications</h3><p>Specifications saved for this item.</p></div>
                <dl id="oldStockSpecifications" class="old-stock-spec-grid"></dl>
                <p id="oldStockSpecificationsEmpty" class="old-stock-spec-empty" hidden>No product specifications were recorded for this item.</p>
            </section>
            <section class="old-stock-current" id="oldStockCurrent" aria-label="Current device status" hidden><span class="old-stock-current-icon" aria-hidden="true">●</span><div><span class="old-stock-history-label">CURRENTLY</span><strong id="oldStockCurrentTitle"></strong><p id="oldStockCurrentDetail"></p></div><span id="oldStockCurrentBadge" class="old-stock-state"></span></section>
            <section class="old-stock-clearance-summary" id="oldStockClearance" hidden><span class="old-stock-clearance-tag">IT Clearance</span><strong>Received by IT through clearance</strong><p id="oldStockClearanceDetails"></p></section>
            <section class="old-stock-origin old-stock-purchase-summary"><span>Purchased For User · original beneficiary</span><strong id="oldStockOrigin"></strong><p id="oldStockOriginDetails"></p></section>
            <section class="old-stock-user-section"><div class="old-stock-section-title"><h3>Employee history <span id="oldStockUserCount"></span></h3><p>People who used this item. Stock periods are shown separately below.</p></div><div class="old-stock-scroll"><table class="old-stock-user-table"><thead><tr><th>Employee / Office</th><th>Designation / Department</th><th>Date of Joining</th><th>Device received</th><th>Device handed over</th><th>Status / Note</th></tr></thead><tbody id="oldStockHistory"></tbody></table></div><p class="old-stock-history-hint">— means the date or detail was not saved in an earlier record.</p></section>
            <section class="old-stock-movement-section"><div class="old-stock-section-title"><h3>Stock movements</h3><p>Returns, repair completion and assignments from Old Stock In.</p></div><div id="oldStockMovements"></div></section>
        </div>
    </dialog>

    <!-- Dialog 1: Assign full Device to Employee (or Complete repair) -->
    <dialog id="oldStockAssign">
        <form method="post" id="oldStockAssignForm">
            <header><div><p class="old-stock-eyebrow">OLD STOCK IN · DEVICE</p><h2 id="oldStockAssignTitle">Assign returned device</h2><p id="oldStockAssignAsset"></p></div><button type="button" id="oldStockAssignClose" class="old-stock-close" aria-label="Close assignment">×</button></header>
            <div class="old-stock-view-body">
                <input type="hidden" name="csrf" value="<?= os_h($_SESSION['old_stock_csrf']) ?>">
                <input type="hidden" name="company" value="<?= os_h($company) ?>">
                <input type="hidden" name="mode" id="oldStockAssignMode" value="devices">
                <input type="hidden" name="asset_id" id="oldStockAssignId">
                <input type="hidden" name="version" id="oldStockAssignVersion">
                <input type="hidden" name="stock_action" id="oldStockAssignAction" value="reassign">
                <div class="old-stock-origin"><span>Purchased For User · unchanged</span><strong id="oldStockAssignOrigin"></strong></div>
                <div class="old-stock-origin"><span>Returned by · previous user</span><strong id="oldStockAssignPrevious"></strong></div>
                <div id="oldStockReceiver">
                    <label for="oldStockEmployeeId">New user’s employee ID<span class="input-group"><input id="oldStockEmployeeId" name="employee_id" autocomplete="off" placeholder="Employee ID from Manage Employees"><button type="button" class="btn btn-outline-primary" id="oldStockEmployeeFind">Find</button></span></label>
                    <p id="oldStockEmployeeStatus" role="status" aria-live="polite"></p>
                    <div class="old-stock-receiver-grid">
                        <?php foreach (['Name' => 'Employee name', 'Designation' => 'Designation', 'Department' => 'Department', 'Section' => 'Section', 'JoiningDate' => 'Date of Joining'] as $key => $label): ?>
                        <label for="oldStockEmployee<?= $key ?>"><?= os_h($label) ?><input id="oldStockEmployee<?= $key ?>" readonly placeholder="Auto-filled"></label>
                        <?php endforeach; ?>
                    </div>
                </div>
                <label for="oldStockAssignDate">Action date<input type="date" id="oldStockAssignDate" name="date" value="<?= os_h($todayDhaka) ?>" max="<?= os_h($todayDhaka) ?>" required></label>
                <label for="oldStockAssignNote">Note<input id="oldStockAssignNote" name="note" maxlength="1000" placeholder="Optional handover or repair note"></label>
            </div>
            <footer><button type="button" id="oldStockAssignCancel" class="btn btn-outline-secondary btn-sm">Cancel</button><button type="submit" id="oldStockAssignConfirm" class="btn btn-primary btn-sm" disabled>Confirm assignment</button></footer>
        </form>
    </dialog>

    <!-- Dialog 2: Assign Part / Component (RAM, SSD, HDD, etc.) to a Target Device -->
    <dialog id="oldStockAssignPart">
        <form method="post" id="oldStockAssignPartForm">
            <header><div><p class="old-stock-eyebrow">OLD STOCK IN · PARTS &amp; COMPONENTS</p><h2 id="oldStockPartTitle">Assign part to device</h2><p id="oldStockPartAsset"></p></div><button type="button" id="oldStockPartClose" class="old-stock-close" aria-label="Close part assignment">×</button></header>
            <div class="old-stock-view-body">
                <input type="hidden" name="csrf" value="<?= os_h($_SESSION['old_stock_csrf']) ?>">
                <input type="hidden" name="company" value="<?= os_h($company) ?>">
                <input type="hidden" name="mode" value="parts">
                <input type="hidden" name="stock_action" value="assign_part">
                <input type="hidden" name="asset_id" id="oldStockPartAssetId">
                <input type="hidden" name="target_asset_id" id="oldStockPartTargetId">

                <div class="old-stock-origin"><span>Selected part specification</span><strong id="oldStockPartSpec"></strong></div>

                <label for="oldStockPartType">Component type
                    <select id="oldStockPartType" name="component_type" required>
                        <?php foreach ($componentTypes as $typeKey => [$typeLabel]): ?>
                        <option value="<?= os_h($typeKey) ?>"><?= os_h($typeLabel) ?></option>
                        <?php endforeach; ?>
                    </select>
                </label>

                <div class="old-stock-device-search-wrap">
                    <label for="oldStockTargetDeviceSearch">Target device (Asset tag, product serial, employee name or ID)
                        <span class="input-group">
                            <input id="oldStockTargetDeviceSearch" type="search" autocomplete="off" placeholder="Search e.g. HO-DC-2 or employee name/ID" role="combobox" aria-autocomplete="list" aria-controls="oldStockTargetDeviceSuggestions" aria-expanded="false">
                            <button type="button" class="btn btn-outline-primary" id="oldStockTargetDeviceFind">Find</button>
                            <button type="button" class="btn btn-outline-secondary" id="oldStockTargetDeviceClear" hidden>Clear</button>
                        </span>
                    </label>
                    <ul id="oldStockTargetDeviceSuggestions" class="asset-search-suggestions" role="listbox" aria-label="Matching target devices" hidden></ul>
                    <p id="oldStockTargetDeviceStatus" role="status" aria-live="polite"></p>
                </div>

                <div class="old-stock-origin" id="oldStockPartTargetSummary" hidden>
                    <span>Target device &amp; current user</span>
                    <strong id="oldStockPartTargetInfo"></strong>
                    <small id="oldStockPartTargetHolder"></small>
                </div>

                <div class="old-stock-receiver-grid">
                    <label for="oldStockPartBeforeSpec">Current specification on device<input id="oldStockPartBeforeSpec" readonly placeholder="Select a target device"></label>
                    <label for="oldStockPartAfterSpec">Final specification after install<input id="oldStockPartAfterSpec" name="after_spec" maxlength="255" placeholder="e.g. 16 GB DDR4" required></label>
                </div>

                <label for="oldStockPartDate">Install date<input type="date" id="oldStockPartDate" name="date" value="<?= os_h($todayDhaka) ?>" max="<?= os_h($todayDhaka) ?>" required></label>
                <label for="oldStockPartNote">Note<input id="oldStockPartNote" name="note" maxlength="1000" placeholder="Optional installation note"></label>
            </div>
            <footer><button type="button" id="oldStockPartCancel" class="btn btn-outline-secondary btn-sm">Cancel</button><button type="submit" id="oldStockPartConfirm" class="btn btn-primary btn-sm" disabled>Confirm part assignment</button></footer>
        </form>
    </dialog>
</main>
</div></div>
<script>window.oldStockConfig=<?= json_encode($data, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?>;</script>
<script src="js/old_stock_in.js?v=20261227-1"></script>
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>
