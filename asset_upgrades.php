<?php

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}
if (empty($_SESSION['logged_in'])) {
    header('Location: login.php');
    exit;
}
require __DIR__ . '/config.php';
require_once __DIR__ . '/asset_upgrade_helper.php';

header('Cache-Control: private, no-store');
$companies = get_factory_names();
$requested = is_string($_GET['company'] ?? null) ? $_GET['company'] : null;
$office = $requested ?? (get_user_company() ?: 'HO');
if (!isset($companies[$office]) || !check_company_access($office)) {
    http_response_code(403);
    exit('Company access denied.');
}
$canWrite = inventory_can_manage_module($pdo, 'asset_upgrades');
$_SESSION['asset_upgrade_csrf'] ??= bin2hex(random_bytes(32));
$secret = $_SESSION['asset_upgrade_csrf'];
$operator = (string)$_SESSION['emp_id'];
$types = asset_upgrade_types();
$api = $_GET['api'] ?? '';
$method = $_SERVER['REQUEST_METHOD'] ?? 'GET';

if ($api !== '') {
    header('Content-Type: application/json; charset=utf-8');
    try {
        if (!$canWrite) {
            http_response_code(403);
            throw new InvalidArgumentException('You do not have access to record upgrades.');
        }
        if ($method === 'GET') {
            $id = asset_upgrade_positive_id($_GET['id'] ?? null);
            $term = is_string($_GET['q'] ?? null) ? trim($_GET['q']) : '';
            $source = $_GET['source'] ?? '';
            $type = $_GET['type'] ?? '';
            session_write_close();
            $result = match ($api) {
                'targets' => asset_upgrade_find_targets($pdo, $office, mb_substr($term, 0, 150)),
                'target' => asset_upgrade_target_summary($pdo, asset_upgrade_target($pdo, $office, $id)),
                'sources' => in_array($source, ['new', 'old'], true) && is_string($type) && isset($types[$type])
                    ? asset_upgrade_sources($pdo, $office, $source, $type, mb_substr($term, 0, 150))
                    : throw new InvalidArgumentException('Choose a component and stock source.'),
                'source' => in_array($source, ['new', 'old'], true) && is_string($type) && isset($types[$type])
                    ? asset_upgrade_source_details($pdo, asset_upgrade_source($pdo, $office, $source, $id, $type, false), $source)
                    : throw new InvalidArgumentException('Choose a valid component and stock source.'),
                default => throw new InvalidArgumentException('Unknown report action.'),
            };
        } elseif ($method === 'POST' && in_array($api, ['preview', 'confirm'], true)) {
            if (!hash_equals($secret, (string)($_SERVER['HTTP_X_CSRF_TOKEN'] ?? ''))) {
                http_response_code(403);
                throw new InvalidArgumentException('Refresh the page and try again.');
            }
            $body = file_get_contents('php://input', false, null, 0, 32001);
            $input = strlen($body) <= 32000 ? json_decode($body, true) : null;
            if (!is_array($input)) {
                throw new InvalidArgumentException('Invalid upgrade details.');
            }
            session_write_close();
            if ($api === 'preview') {
                $plan = asset_upgrade_plan($pdo, $office, $input);
                $result = asset_upgrade_preview_data($plan) + [
                    'preview_token' => asset_upgrade_preview_token($plan, $secret),
                    'request_key' => bin2hex(random_bytes(20)),
                ];
            } else {
                $result = ['id' => asset_upgrade_confirm($pdo, $office, $input, $operator, $secret)];
            }
        } else {
            http_response_code(405);
            throw new InvalidArgumentException('Method not allowed.');
        }
        echo asset_upgrade_json(['data' => $result]);
    } catch (InvalidArgumentException $error) {
        if (http_response_code() < 400) {
            http_response_code(422);
        }
        echo asset_upgrade_json(['error' => $error->getMessage()]);
    } catch (Throwable $error) {
        http_response_code(409);
        error_log('Asset upgrade: ' . $error->getMessage());
        echo asset_upgrade_json(['error' => $error instanceof PDOException
            ? 'The upgrade could not be saved or loaded. Refresh and try again.' : $error->getMessage()]);
    }
    exit;
}

$records = [];
$record = null;
$components = [];
$setupRequired = false;
$recordId = asset_upgrade_positive_id($_GET['record'] ?? null);
$page = max(1, min(10000, asset_upgrade_positive_id($_GET['page'] ?? 1)));
try {
    if ($recordId) {
        $record = asset_upgrade_query($pdo, 'SELECT * FROM asset_upgrades WHERE id = ? AND company_code = ?', [$recordId, $office])->fetch(PDO::FETCH_ASSOC);
        if (!$record) {
            http_response_code(404);
        } else {
            $components = asset_upgrade_query($pdo, 'SELECT * FROM asset_upgrade_components WHERE upgrade_id = ? ORDER BY id', [$recordId])->fetchAll(PDO::FETCH_ASSOC);
        }
    } else {
        $records = asset_upgrade_history($pdo, $office, $_GET);
    }
} catch (PDOException $error) {
    if ((int)($error->errorInfo[1] ?? 0) !== 1146) {
        throw $error;
    }
    $setupRequired = true;
    http_response_code(503);
}
$h = static fn($value): string => htmlspecialchars((string)$value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
$url = static fn(array $params = []): string => 'asset_upgrades.php?' . http_build_query(['company' => $office] + $params);
$filters = array_intersect_key($_GET, array_flip(['asset', 'employee', 'date', 'requisition']));
$showHistory = !$canWrite || ($_GET['view'] ?? '') === 'history' || $filters !== [] || $page > 1;
$canOpenPendingDetails = $canWrite && inventory_can_module($pdo, 'stock_in');
$historyUrl = static fn(array $params = []): string => $url(['view' => 'history'] + $params);
$now = (new DateTimeImmutable('now', new DateTimeZone('Asia/Dhaka')))->format('Y-m-d\TH:i');
?>
<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Asset Upgrades | Purbani IT Inventory</title>
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0-alpha3/dist/css/bootstrap.min.css">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.7.2/css/all.min.css">
    <link rel="stylesheet" href="css/asset_upgrades.css?v=7">
</head>
<body><div class="container-fluid p-0"><div class="row g-0">
<?php require __DIR__ . '/sidebar.php'; ?>
<main class="col-md-9 col-lg-10 upgrades-page">
    <div class="upgrades-workspace">
    <header class="upgrades-header">
        <div>
            <h1><span class="upgrade-title-icon" aria-hidden="true"><i class="fa-solid fa-screwdriver-wrench"></i></span> Asset Upgrades</h1>
            <?php if (!is_super_admin()): ?><p><?= $h($companies[$office]) ?></p><?php endif; ?>
        </div>
        <?php if (is_super_admin()): ?>
        <form class="upgrade-toolbar" method="get"><label for="upgradeOffice">Office</label>
            <?php if ($showHistory || $recordId): ?><input type="hidden" name="view" value="history"><?php endif; ?>
            <select class="form-select" id="upgradeOffice" name="company">
                <?php foreach ($companies as $code => $name): ?>
                <option value="<?= $h($code) ?>" <?= $code === $office ? 'selected' : '' ?>><?= $h($name) ?></option>
                <?php endforeach; ?>
            </select><button class="btn btn-outline-secondary">Apply</button>
        </form>
        <?php endif; ?>
    </header>
    <?php if (!$setupRequired && !$recordId && $canWrite): ?>
        <nav class="upgrade-nav" aria-label="Asset Upgrades sections">
            <a href="<?= $h($url()) ?>" <?= $showHistory ? '' : 'aria-current="page"' ?>>New upgrade</a>
            <a href="<?= $h($historyUrl()) ?>" <?= $showHistory ? 'aria-current="page"' : '' ?>>Upgrade history</a>
        </nav>
    <?php endif; ?>
    <?php if ($setupRequired): ?>
        <p class="alert alert-warning">The Asset Upgrade database migration is required. Contact your inventory administrator.</p>
    <?php elseif ($recordId): ?>
        <p class="upgrade-back"><a href="<?= $h($historyUrl()) ?>"><i class="fa-solid fa-arrow-left" aria-hidden="true"></i> Upgrade history</a></p>
        <?php if (!$record): ?><p class="alert alert-warning">Upgrade record was not found in this office.</p>
        <?php else: $employee = json_decode($record['employee_snapshot'], true) ?: []; ?>
        <section class="upgrade-card">
            <div class="upgrade-card-heading">
                <h2>Upgrade #<?= $h($record['id']) ?> · <?= $h($record['target_tag'] ?: $record['target_serial']) ?></h2>
                <p><?= $h($record['target_model']) ?></p>
            </div>
            <div class="upgrade-section">
                <dl class="upgrade-details">
                    <div><dt>Office</dt><dd><?= $h($record['company_code']) ?></dd></div>
                    <div><dt>Employee</dt><dd><?= $h($employee['holder_label'] ?? 'Not recorded') ?> <?= $h($employee['emp_id'] ?? '') ?></dd></div>
                    <div><dt>Work date and time (Dhaka)</dt><dd><?= $h($record['performed_at']) ?></dd></div>
                    <div><dt>Recorded at</dt><dd><?= $h($record['recorded_at']) ?></dd></div>
                    <div><dt>Operator</dt><dd><?= $h($record['recorded_by']) ?></dd></div>
                </dl>
                <?php if ($record['note'] !== ''): ?><p class="upgrade-record-note"><strong>Notes</strong><br><?= $h($record['note']) ?></p><?php endif; ?>
            </div>
        </section>
        <?php foreach ($components as $component): ?>
            <?php $details = json_decode($component['source_snapshot'], true) ?: []; ?>
            <section class="upgrade-card">
                <div class="upgrade-card-heading">
                    <h3><?= $h($types[$component['component_type']][0] ?? $component['component_type']) ?></h3>
                    <p><?= $component['source_type'] === 'new' ? 'New Stock In' : 'Old Stock In' ?> #<?= $h($component['source_id']) ?> · Qty <?= $h($component['quantity']) ?></p>
                </div>
                <div class="upgrade-section">
                    <dl class="upgrade-details upgrade-change">
                        <div><dt>Previous specification</dt><dd><?= $h($component['before_spec'] ?: 'Not recorded') ?></dd></div>
                        <div><dt>Final specification</dt><dd><?= $h($component['after_spec']) ?></dd></div>
                    </dl>
                    <?php require __DIR__ . '/partials/asset_upgrade_procurement.php'; ?>
                </div>
            </section>
        <?php endforeach; ?>
        <?php endif; ?>
    <?php else: ?>
        <?php if (!$showHistory): ?>
            <section id="upgradeEntry" data-office="<?= $h($office) ?>" data-csrf="<?= $h($secret) ?>" data-can-open-pending="<?= $canOpenPendingDetails ? '1' : '0' ?>">
                <form id="upgradeForm">
                    <div class="upgrade-editor">
                    <section class="upgrade-card upgrade-section upgrade-device-panel" aria-labelledby="upgradeDeviceTitle">
                        <h2 id="upgradeDeviceTitle">Device</h2>
                        <div class="upgrade-fields upgrade-device-fields">
                            <div><label for="upgradeTargetSearch">Asset tag, hardware serial or Employee ID</label>
                                <div class="upgrade-search"><input class="form-control" type="search" id="upgradeTargetSearch" maxlength="150" autocomplete="off" aria-describedby="upgradeTargetStatus"><button type="button" class="btn btn-outline-primary" id="upgradeFind"><i class="fa-solid fa-magnifying-glass" aria-hidden="true"></i> Find device</button></div>
                                <p class="upgrade-target-status" id="upgradeTargetStatus" role="status"></p>
                            </div>
                            <div id="upgradeTargetResults" hidden>
                                <label for="upgradeTarget">Matching devices</label>
                                <select class="form-select" id="upgradeTarget" aria-describedby="upgradeTargetStatus"></select>
                            </div>
                            <div id="upgradeHolder" aria-live="polite"></div>
                            <section class="upgrade-configuration" id="upgradeConfiguration" aria-labelledby="upgradeConfigurationTitle" hidden>
                                <h3 id="upgradeConfigurationTitle">Current configuration</h3>
                                <p id="upgradeConfigurationStatus" role="status"></p>
                                <dl id="upgradeConfigurationFields"></dl>
                            </section>
                            <label>Work date and time (Dhaka)<input class="form-control" type="datetime-local" id="upgradeDate" value="<?= $h($now) ?>" required></label>
                        </div>
                        <label class="upgrade-note">Notes <span>(optional)</span><textarea class="form-control" id="upgradeNote" maxlength="1000" rows="3"></textarea></label>
                    </section>
                    <section class="upgrade-card upgrade-section upgrade-components-panel" aria-labelledby="upgradeComponentsTitle">
                    <div class="upgrade-section-heading">
                        <h2 id="upgradeComponentsTitle">Components</h2>
                        <button type="button" class="btn btn-outline-primary" id="upgradeAddLine"><i class="fa-solid fa-plus" aria-hidden="true"></i> Add component</button>
                    </div>
                    <div id="upgradeLines"></div>
                    <template id="upgradeLineTemplate">
                        <fieldset class="upgrade-part">
                            <legend>Component</legend>
                            <div class="upgrade-fields upgrade-spec-fields">
                                <label>Type<select class="form-select" data-field="type"><?php foreach ($types as $key => [$label]): ?><option value="<?= $h($key) ?>"><?= $h($label) ?></option><?php endforeach; ?></select></label>
                                <label>Current specification<input class="form-control" data-field="before" readonly></label>
                                <label>Final specification<input class="form-control" data-field="after" maxlength="255" required></label>
                            </div>
                            <div class="upgrade-fields upgrade-stock-fields">
                                <label>Stock source<select class="form-select" data-field="source"><option value="new">New Stock In</option><option value="old">Old Stock In</option></select></label>
                                <div class="upgrade-stock-search"><label>Find component<input class="form-control" type="search" data-field="term" maxlength="150"></label><button type="button" class="btn btn-outline-primary" data-action="stock">Find stock</button></div>
                                <label>Stock record<select class="form-select" data-field="id" required><option value="">Loading stock…</option></select></label>
                                <label>Quantity<input class="form-control" type="number" data-field="quantity" min="1" step="1" value="1" required></label>
                            </div>
                            <div class="upgrade-pending-stock" data-pending-stock></div>
                            <div data-source-details></div>
                            <button type="button" class="btn btn-sm upgrade-remove" data-action="remove" hidden><i class="fa-solid fa-xmark" aria-hidden="true"></i> Remove component</button>
                        </fieldset>
                    </template>
                    </section>
                    </div>
                    <div class="upgrade-footer">
                        <p id="upgradeStatus" role="status"></p>
                        <button type="submit" class="btn btn-primary" id="upgradePreviewButton">Preview upgrade <i class="fa-solid fa-arrow-right" aria-hidden="true"></i></button>
                    </div>
                </form>
                <section id="upgradePreview" hidden aria-labelledby="upgradePreviewTitle">
                    <h3 id="upgradePreviewTitle" tabindex="-1">Review and confirm</h3>
                    <div id="upgradePreviewContent"></div>
                    <div class="upgrade-review-actions">
                        <button type="button" class="btn btn-outline-secondary" id="upgradeEdit">Back to editing</button>
                        <button type="button" class="btn btn-primary" id="upgradeConfirm">Confirm upgrade</button>
                    </div>
                </section>
            </section>
        <?php else: ?>
        <section class="upgrade-card" id="upgradeHistory">
            <div class="upgrade-card-heading"><h2>Upgrade history</h2></div>
            <form class="upgrade-fields upgrade-history-filter" method="get">
                <input type="hidden" name="company" value="<?= $h($office) ?>">
                <input type="hidden" name="view" value="history">
                <?php foreach (['asset' => 'Asset tag or serial', 'employee' => 'Employee ID', 'date' => 'Date', 'requisition' => 'Original requisition'] as $key => $label): ?>
                <label><?= $h($label) ?><input class="form-control" name="<?= $h($key) ?>" type="<?= $key === 'date' ? 'date' : 'text' ?>" value="<?= $h(is_string($filters[$key] ?? null) ? $filters[$key] : '') ?>"></label>
                <?php endforeach; ?>
                <div class="upgrade-toolbar"><button class="btn btn-outline-primary">Filter</button><a href="<?= $h($historyUrl()) ?>">Clear</a></div>
            </form>
            <div class="table-responsive" tabindex="0" role="region" aria-label="Upgrade records"><table class="table align-middle">
                <thead><tr><th>Work date</th><th>Asset tag</th><th>Device</th><th>Employee</th><th>Record</th></tr></thead>
                <tbody>
                <?php foreach (array_slice($records, 0, 30) as $row): $employee = json_decode($row['employee_snapshot'], true) ?: []; ?>
                <tr><td><?= $h($row['performed_at']) ?></td><td><?= $h($row['target_tag']) ?></td><td><?= $h($row['target_model']) ?></td>
                    <td><?= $h($employee['holder_label'] ?? 'Not recorded') ?> <?= $h($row['employee_id']) ?></td>
                    <td><a href="<?= $h($url(['record' => $row['id']])) ?>">View #<?= $h($row['id']) ?></a></td></tr>
                <?php endforeach; ?>
                <?php if (!$records): ?><tr><td colspan="5" class="upgrade-empty">No upgrades found.</td></tr><?php endif; ?>
                </tbody>
            </table></div>
            <?php if ($page > 1 || count($records) > 30): ?>
            <div class="upgrade-toolbar upgrade-pagination">
                <?php if ($page > 1): ?><a href="<?= $h($historyUrl(['page' => $page - 1] + $filters)) ?>">Previous</a><?php endif; ?>
                <?php if (count($records) > 30): ?><a href="<?= $h($historyUrl(['page' => $page + 1] + $filters)) ?>">Next</a><?php endif; ?>
            </div>
            <?php endif; ?>
        </section>
        <?php endif; ?>
    <?php endif; ?>
    </div>
</main></div></div>
<script src="js/asset_upgrades.js?v=7" defer></script>
</body></html>
