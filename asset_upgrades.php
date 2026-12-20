<?php

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}
if (empty($_SESSION['logged_in'])) {
    require_once __DIR__ . '/login_required.php';
    inventory_login_required();
}
require __DIR__ . '/config.php';
require_once __DIR__ . '/asset_upgrade_helper.php';
require_once __DIR__ . '/asset_exchange_helper.php';
require_once __DIR__ . '/inventory_operation_approval_helper.php';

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
            $categoryId = asset_upgrade_positive_id($_GET['category_id'] ?? null);
            $excludeId = asset_upgrade_positive_id($_GET['exclude_id'] ?? null);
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
                    ? asset_upgrade_source_details($pdo, asset_upgrade_source($pdo, $office, $source, $id, $type, false), $source, $type)
                    : throw new InvalidArgumentException('Choose a valid component and stock source.'),
                'exchange_categories' => asset_exchange_categories($pdo),
                'exchange_devices' => asset_exchange_devices($pdo, $office, $categoryId, mb_substr($term, 0, 150), $excludeId),
                'exchange_device' => asset_exchange_device_details($pdo, $office, $id),
                'component_history' => asset_exchange_component_detail($pdo, $office, $id)
                    ?: throw new InvalidArgumentException('Component history record was not found in this office.'),
                default => throw new InvalidArgumentException('Unknown report action.'),
            };
        } elseif ($method === 'POST' && in_array($api, ['preview', 'confirm', 'exchange_preview', 'exchange_confirm'], true)) {
            if (!hash_equals($secret, (string)($_SERVER['HTTP_X_CSRF_TOKEN'] ?? ''))) {
                http_response_code(403);
                throw new InvalidArgumentException('Refresh the page and try again.');
            }
            $body = file_get_contents('php://input', false, null, 0, 32001);
            $input = strlen($body) <= 32000 ? json_decode($body, true) : null;
            if (!is_array($input)) {
                throw new InvalidArgumentException('Invalid request details.');
            }
            session_write_close();
            if ($api === 'preview') {
                $plan = asset_upgrade_plan($pdo, $office, $input);
                $result = asset_upgrade_preview_data($plan) + [
                    'preview_token' => asset_upgrade_preview_token($plan, $secret),
                    'request_key' => bin2hex(random_bytes(20)),
                ];
            } elseif (operation_approval_is_moderator() && in_array($api, ['confirm','exchange_confirm'], true)) {
                $kind = $api === 'confirm' ? 'upgrade' : 'exchange';
                $result = ['approval_id' => operation_approval_request_upgrade($pdo, $kind, $office, $input, $secret)];
            } elseif ($api === 'confirm') {
                $result = ['id' => asset_upgrade_confirm($pdo, $office, $input, $operator, $secret)];
            } elseif ($api === 'exchange_preview') {
                $plan = asset_exchange_plan($pdo, $office, $input);
                $result = asset_exchange_preview_data($plan) + [
                    'preview_token' => asset_exchange_preview_token($plan, $secret),
                    'request_key' => bin2hex(random_bytes(20)),
                ];
            } else {
                $result = asset_exchange_confirm($pdo, $office, $input, $operator, $secret);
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
$exchangeSetupRequired = false;
$recordId = asset_upgrade_positive_id($_GET['record'] ?? null);
$componentId = asset_upgrade_positive_id($_GET['component'] ?? null);
$exchangeBatchId = asset_upgrade_positive_id($_GET['exchange_batch'] ?? null);
$page = max(1, min(10000, asset_upgrade_positive_id($_GET['page'] ?? 1)));
$filters = array_intersect_key($_GET, array_flip(['asset', 'employee', 'date', 'requisition']));
$componentFilters = array_intersect_key($_GET, array_flip(['q', 'type', 'status']));
$requestedView = is_string($_GET['view'] ?? null) ? $_GET['view'] : '';

if ($recordId || $componentId || $exchangeBatchId) {
    $activeView = 'detail';
} elseif ($requestedView === 'exchange' && $canWrite) {
    $activeView = 'exchange';
} elseif ($requestedView === 'component_history') {
    $activeView = 'component_history';
} elseif (!$canWrite || $requestedView === 'history' || $filters !== [] || $page > 1) {
    $activeView = 'history';
} else {
    $activeView = 'upgrade';
}

$exchangeCategories = [];
$componentRecords = [];
$componentDetail = null;
$exchangeBatchDetail = null;

try {
    if ($recordId) {
        $record = asset_upgrade_query($pdo, 'SELECT * FROM asset_upgrades WHERE id = ? AND company_code = ?', [$recordId, $office])->fetch(PDO::FETCH_ASSOC);
        if (!$record) {
            http_response_code(404);
        } else {
            $components = asset_upgrade_query($pdo, 'SELECT * FROM asset_upgrade_components WHERE upgrade_id = ? ORDER BY id', [$recordId])->fetchAll(PDO::FETCH_ASSOC);
        }
    } elseif ($componentId) {
        $exchangeSetupRequired = !asset_exchange_tables_exist($pdo);
        if (!$exchangeSetupRequired) {
            $componentDetail = asset_exchange_component_detail($pdo, $office, $componentId);
            if (!$componentDetail) {
                http_response_code(404);
            }
        }
    } elseif ($exchangeBatchId) {
        $exchangeSetupRequired = !asset_exchange_tables_exist($pdo);
        if (!$exchangeSetupRequired) {
            $exchangeBatchDetail = asset_exchange_batch_detail($pdo, $office, $exchangeBatchId);
            if (!$exchangeBatchDetail) {
                http_response_code(404);
            }
        }
    } elseif ($activeView === 'exchange') {
        $exchangeSetupRequired = !asset_exchange_tables_exist($pdo);
        if (!$exchangeSetupRequired) {
            $exchangeCategories = asset_exchange_categories($pdo);
        }
    } elseif ($activeView === 'component_history') {
        $exchangeSetupRequired = !asset_exchange_tables_exist($pdo);
        if (!$exchangeSetupRequired) {
            $componentRecords = asset_exchange_component_list($pdo, $office, $_GET);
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
$canOpenPendingDetails = $canWrite && inventory_can_module($pdo, 'stock_in');
$historyUrl = static fn(array $params = []): string => $url(['view' => 'history'] + $params);
$exchangeUrl = static fn(array $params = []): string => $url(['view' => 'exchange'] + $params);
$componentHistoryUrl = static fn(array $params = []): string => $url(['view' => 'component_history'] + $params);
$now = (new DateTimeImmutable('now', new DateTimeZone('Asia/Dhaka')))->format('Y-m-d\TH:i');
$eventTypes = asset_exchange_event_types();
?>
<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Asset Upgrades | Purbani IT Inventory</title>
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0-alpha3/dist/css/bootstrap.min.css">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.7.2/css/all.min.css">
    <link rel="stylesheet" href="css/asset_upgrades.css?v=16">
    <link rel="stylesheet" href="css/asset_live_search.css">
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
            <?php if ($activeView === 'history' || $recordId): ?><input type="hidden" name="view" value="history">
            <?php elseif ($activeView === 'exchange'): ?><input type="hidden" name="view" value="exchange">
            <?php elseif ($activeView === 'component_history' || $componentId || $exchangeBatchId): ?><input type="hidden" name="view" value="component_history">
            <?php endif; ?>
            <select class="form-select" id="upgradeOffice" name="company">
                <?php foreach ($companies as $code => $name): ?>
                <option value="<?= $h($code) ?>" <?= $code === $office ? 'selected' : '' ?>><?= $h($name) ?></option>
                <?php endforeach; ?>
            </select><button class="btn btn-outline-secondary">Apply</button>
        </form>
        <?php endif; ?>
    </header>
    <?php if (!$setupRequired && !$recordId && !$componentId && !$exchangeBatchId): ?>
        <nav class="upgrade-nav" aria-label="Asset Upgrades sections">
            <?php if ($canWrite): ?>
            <a href="<?= $h($url()) ?>" <?= $activeView === 'upgrade' ? 'aria-current="page"' : '' ?>>New upgrade</a>
            <a href="<?= $h($exchangeUrl()) ?>" <?= $activeView === 'exchange' ? 'aria-current="page"' : '' ?>>Exchange &amp; Transfer</a>
            <?php endif; ?>
            <a href="<?= $h($historyUrl()) ?>" <?= $activeView === 'history' ? 'aria-current="page"' : '' ?>>Upgrade history</a>
            <a href="<?= $h($componentHistoryUrl()) ?>" <?= $activeView === 'component_history' ? 'aria-current="page"' : '' ?>>Component transfer history</a>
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
    <?php elseif ($exchangeBatchId): ?>
        <p class="upgrade-back"><a href="<?= $h($componentHistoryUrl()) ?>"><i class="fa-solid fa-arrow-left" aria-hidden="true"></i> Component transfer history</a></p>
        <?php if ($exchangeSetupRequired): ?>
            <p class="alert alert-warning">The Component Exchange database migration is required. Contact your inventory administrator.</p>
        <?php elseif (!$exchangeBatchDetail): ?>
            <p class="alert alert-warning">Exchange record was not found in this office.</p>
        <?php else: $batch = $exchangeBatchDetail['batch']; $emp = json_decode($batch['source_employee_snapshot'], true) ?: []; ?>
            <section class="upgrade-card">
                <div class="upgrade-card-heading">
                    <h2>Exchange Batch #<?= $h($batch['id']) ?> · <?= $h($batch['source_tag'] ?: $batch['source_serial']) ?></h2>
                    <p><?= $h($batch['source_category_name']) ?> · <?= $h($batch['source_model']) ?></p>
                </div>
                <div class="upgrade-section">
                    <dl class="upgrade-details">
                        <div><dt>Office</dt><dd><?= $h($batch['company_code']) ?></dd></div>
                        <div><dt>Source device holder</dt><dd><?= $h($emp['holder_label'] ?? 'Not recorded') ?> <?= $h($emp['emp_id'] ?? '') ?></dd></div>
                        <div><dt>Work date and time (Dhaka)</dt><dd><?= $h($batch['performed_at']) ?></dd></div>
                        <div><dt>Recorded at</dt><dd><?= $h($batch['recorded_at']) ?></dd></div>
                        <div><dt>Operator</dt><dd><?= $h($batch['recorded_by']) ?></dd></div>
                    </dl>
                    <?php if ($batch['note'] !== ''): ?><p class="upgrade-record-note"><strong>Notes</strong><br><?= $h($batch['note']) ?></p><?php endif; ?>
                </div>
            </section>
            <?php foreach ($exchangeBatchDetail['events'] as $ev): ?>
                <section class="upgrade-card">
                    <div class="upgrade-card-heading exchange-event-heading">
                        <div>
                            <h3><?= $h(asset_exchange_component_type_label($ev)) ?> · <code><?= $h($ev['component_code']) ?></code></h3>
                            <p><?= $h($ev['spec_label']) ?><?= $ev['brand_model'] !== '' ? ' · ' . $h($ev['brand_model']) : '' ?><?= $ev['serial_number'] !== '' ? ' · S/N: ' . $h($ev['serial_number']) : '' ?></p>
                        </div>
                        <div class="exchange-event-actions">
                            <span class="exchange-badge exchange-badge-<?= $h($ev['event_type']) ?>"><?= $h($eventTypes[$ev['event_type']] ?? $ev['event_type']) ?></span>
                            <a class="btn btn-sm btn-outline-primary" href="<?= $h($url(['component' => $ev['component_id']])) ?>">Full component history</a>
                        </div>
                    </div>
                    <div class="upgrade-section">
                        <dl class="upgrade-details upgrade-change">
                            <div><dt>Source device (<?= $h($ev['from_asset_tag']) ?>)</dt><dd><?= $h($ev['from_before_spec'] ?: 'Not recorded') ?> → <?= $h($ev['from_after_spec']) ?></dd></div>
                            <?php if ($ev['event_type'] === 'transfer_to_device'): ?>
                                <div><dt>Destination device (<?= $h($ev['to_asset_tag']) ?>)</dt><dd><?= $h($ev['to_before_spec'] ?: 'Not recorded') ?> → <?= $h($ev['to_after_spec']) ?></dd></div>
                            <?php elseif ($ev['event_type'] === 'old_stock_in'): ?>
                                <div><dt>Destination</dt><dd>Old Stock In (<?= $h($ev['condition_label']) ?>) · Asset #<?= $h($ev['old_stock_asset_id']) ?></dd></div>
                            <?php else: ?>
                                <div><dt>Destination</dt><dd>Scrap (<?= $h($ev['condition_label']) ?>) · Ref: <?= $h($ev['scrap_serial_number']) ?></dd></div>
                            <?php endif; ?>
                            <?php if ($ev['reason'] !== ''): ?><div><dt>Reason / note</dt><dd><?= $h($ev['reason']) ?></dd></div><?php endif; ?>
                        </dl>
                    </div>
                </section>
            <?php endforeach; ?>
        <?php endif; ?>
    <?php elseif ($componentId): ?>
        <p class="upgrade-back"><a href="<?= $h($componentHistoryUrl()) ?>"><i class="fa-solid fa-arrow-left" aria-hidden="true"></i> Component transfer history</a></p>
        <?php if ($exchangeSetupRequired): ?>
            <p class="alert alert-warning">The Component Exchange database migration is required. Contact your inventory administrator.</p>
        <?php elseif (!$componentDetail): ?>
            <p class="alert alert-warning">Component record was not found in this office.</p>
        <?php else: $comp = $componentDetail['component']; $compEvents = $componentDetail['events']; ?>
            <section class="upgrade-card">
                <div class="upgrade-card-heading exchange-event-heading">
                    <div>
                        <h2><code><?= $h($comp['component_code']) ?></code> · <?= $h(asset_exchange_component_type_label($comp)) ?></h2>
                        <p><?= $h($comp['spec_label']) ?><?= $comp['brand_model'] !== '' ? ' · ' . $h($comp['brand_model']) : '' ?><?= $comp['serial_number'] !== '' ? ' · Hardware S/N: ' . $h($comp['serial_number']) : '' ?></p>
                    </div>
                    <span class="exchange-badge exchange-status-<?= $h($comp['current_status']) ?>"><?= $h(ucwords(str_replace('_', ' ', $comp['current_status']))) ?></span>
                </div>
                <div class="upgrade-section">
                    <dl class="upgrade-details">
                        <div><dt>ID source</dt><dd><?= $comp['id_source'] === 'purbani_serial' ? 'Existing Purbani Serial' : 'Parent-derived Component ID' ?></dd></div>
                        <div><dt>Origin</dt><dd><?= $comp['origin_asset_tag'] ? 'Extracted from ' . $h($comp['origin_asset_tag']) : $h(ucwords(str_replace('_', ' ', $comp['origin_type']))) ?></dd></div>
                        <div><dt>Current location</dt><dd>
                            <?php if ($comp['current_status'] === 'installed' && $comp['current_asset_tag']): ?>
                                <?= $h($comp['current_asset_tag']) ?><?= $comp['current_asset_model'] ? ' (' . $h($comp['current_asset_model']) . ')' : '' ?>
                            <?php elseif ($comp['current_status'] === 'old_stock'): ?>
                                Old Stock In (Asset #<?= $h($comp['old_stock_asset_id']) ?>)
                            <?php elseif ($comp['current_status'] === 'assigned_employee'): ?>
                                With employee (Asset #<?= $h($comp['old_stock_asset_id']) ?>)
                            <?php else: ?>
                                Scrapped (Ref: <?= $h($comp['scrap_serial_number']) ?>)
                            <?php endif; ?>
                        </dd></div>
                        <div><dt>Total recorded events</dt><dd><?= count($compEvents) ?></dd></div>
                    </dl>
                </div>
            </section>
            <section class="upgrade-card">
                <div class="upgrade-card-heading"><h2>Complete Transfer &amp; Lifecycle Timeline</h2></div>
                <div class="upgrade-section">
                    <ol class="exchange-timeline">
                        <?php foreach ($compEvents as $idx => $ev): ?>
                            <li class="exchange-timeline-item">
                                <div class="exchange-timeline-header">
                                    <strong>#<?= $idx + 1 ?> · <?= $h($eventTypes[$ev['event_type']] ?? ucwords(str_replace('_', ' ', $ev['event_type']))) ?></strong>
                                    <span><?= $h($ev['performed_at']) ?> · by <?= $h($ev['recorded_by']) ?></span>
                                </div>
                                <div class="exchange-timeline-body">
                                    <?php if ($ev['event_type'] === 'transfer_to_device'): ?>
                                        <p><strong><?= $h($ev['from_asset_tag']) ?></strong> <span class="text-muted">(<?= $h($ev['from_before_spec'] ?: 'Not recorded') ?> → <?= $h($ev['from_after_spec']) ?>)</span>
                                        <i class="fa-solid fa-arrow-right mx-1" aria-hidden="true"></i>
                                        <strong><?= $h($ev['to_asset_tag']) ?></strong> <span class="text-muted">(<?= $h($ev['to_before_spec'] ?: 'Not recorded') ?> → <?= $h($ev['to_after_spec']) ?>)</span></p>
                                    <?php elseif ($ev['event_type'] === 'old_stock_in'): ?>
                                        <p>Extracted from <strong><?= $h($ev['from_asset_tag']) ?></strong> (<?= $h($ev['from_before_spec'] ?: 'Not recorded') ?> → <?= $h($ev['from_after_spec']) ?>) → <strong>Old Stock In</strong> (<?= $h($ev['condition_label']) ?>)</p>
                                    <?php elseif ($ev['event_type'] === 'scrap'): ?>
                                        <p>Extracted from <strong><?= $h($ev['from_asset_tag']) ?></strong> (<?= $h($ev['from_before_spec'] ?: 'Not recorded') ?> → <?= $h($ev['from_after_spec']) ?>) → <strong>Scrap</strong> (Ref: <?= $h($ev['scrap_serial_number']) ?>)</p>
                                    <?php else: ?>
                                        <p>Installed into <strong><?= $h($ev['to_asset_tag']) ?></strong> (<?= $h($ev['to_before_spec'] ?: 'Not recorded') ?> → <?= $h($ev['to_after_spec']) ?>)</p>
                                    <?php endif; ?>
                                    <?php if ($ev['reason'] !== ''): ?><p class="small text-muted mb-1">Note: <?= $h($ev['reason']) ?></p><?php endif; ?>
                                    <div class="exchange-timeline-links">
                                        <?php if ($ev['batch_id']): ?><a href="<?= $h($url(['exchange_batch' => $ev['batch_id']])) ?>">Exchange Batch #<?= $h($ev['batch_id']) ?></a><?php endif; ?>
                                        <?php if ($ev['upgrade_id']): ?><a href="<?= $h($url(['record' => $ev['upgrade_id']])) ?>">Upgrade #<?= $h($ev['upgrade_id']) ?></a><?php endif; ?>
                                    </div>
                                </div>
                            </li>
                        <?php endforeach; ?>
                        <?php if (!$compEvents): ?><li class="upgrade-empty">No lifecycle events recorded yet.</li><?php endif; ?>
                    </ol>
                </div>
            </section>
        <?php endif; ?>
    <?php elseif ($activeView === 'exchange'): ?>
        <?php if ($exchangeSetupRequired): ?>
            <p class="alert alert-warning">The Component Exchange database migration is required. Run <code>database/migrations/asset_component_exchange.sql</code>.</p>
        <?php else: ?>
            <section id="exchangeEntry" data-office="<?= $h($office) ?>" data-csrf="<?= $h($secret) ?>">
                <form id="exchangeForm">
                    <div class="upgrade-editor">
                        <section class="upgrade-card upgrade-section upgrade-device-panel" aria-labelledby="exchangeDeviceTitle">
                            <h2 id="exchangeDeviceTitle">Source Device</h2>
                            <div class="upgrade-fields upgrade-device-fields">
                                <label>Product category
                                    <select class="form-select" id="exchangeCategory" required>
                                        <option value="">Select product category…</option>
                                        <?php foreach ($exchangeCategories as $cat): ?>
                                        <option value="<?= $h($cat['id']) ?>"><?= $h($cat['name']) ?></option>
                                        <?php endforeach; ?>
                                    </select>
                                </label>
                                <div class="exchange-search-wrap">
                                    <label for="exchangeDeviceSearch">Search device by tag, serial, employee name or ID</label>
                                    <div class="upgrade-search">
                                        <input class="form-control" type="search" id="exchangeDeviceSearch" maxlength="150" autocomplete="off" role="combobox" aria-autocomplete="list" aria-controls="exchangeDeviceSuggestions" aria-expanded="false" disabled>
                                        <button type="button" class="btn btn-outline-secondary" id="exchangeDeviceClear" hidden>Clear</button>
                                    </div>
                                    <ul id="exchangeDeviceSuggestions" class="asset-search-suggestions" role="listbox" aria-label="Matching devices" hidden></ul>
                                    <p class="upgrade-target-status" id="exchangeDeviceStatus" role="status"></p>
                                </div>
                                <label>Device
                                    <select class="form-select" id="exchangeSourceDevice" required disabled>
                                        <option value="">Select a category first…</option>
                                    </select>
                                </label>
                                <div id="exchangeSourceHolder" aria-live="polite"></div>
                                <section class="upgrade-configuration" id="exchangeSourceConfig" hidden>
                                    <h3>Current configuration</h3>
                                    <dl id="exchangeSourceConfigFields"></dl>
                                </section>
                                <section class="upgrade-configuration" id="exchangeInstalledBox" hidden>
                                    <h3>Tracked components installed on this device</h3>
                                    <p id="exchangeInstalledStatus" class="small text-muted mb-1"></p>
                                    <ul class="exchange-installed-list" id="exchangeInstalledList"></ul>
                                </section>
                                <label>Work date and time (Dhaka)<input class="form-control" type="datetime-local" id="exchangeDate" value="<?= $h($now) ?>" required></label>
                            </div>
                            <label class="upgrade-note">Batch notes <span>(optional)</span><textarea class="form-control" id="exchangeNote" maxlength="1000" rows="3"></textarea></label>
                        </section>

                        <section class="upgrade-card upgrade-section upgrade-components-panel" aria-labelledby="exchangeEventsTitle">
                            <div class="upgrade-section-heading">
                                <h2 id="exchangeEventsTitle">Component Events</h2>
                                <button type="button" class="btn btn-outline-primary" id="exchangeAddEvent"><i class="fa-solid fa-plus" aria-hidden="true"></i> Add event</button>
                            </div>
                            <div id="exchangeEventLines"></div>
                            <template id="exchangeEventTemplate">
                                <fieldset class="upgrade-part exchange-event-row">
                                    <legend>Event</legend>
                                    <div class="upgrade-fields exchange-row-top">
                                        <label>Event action
                                            <select class="form-select" data-field="event_type" required>
                                                <?php foreach ($eventTypes as $evKey => $evLabel): ?>
                                                <option value="<?= $h($evKey) ?>"><?= $h($evLabel) ?></option>
                                                <?php endforeach; ?>
                                            </select>
                                        </label>
                                        <label>Component on source device
                                            <select class="form-select" data-field="component_id">
                                                <option value="">Built-in / untracked component</option>
                                            </select>
                                        </label>
                                        <label>Component type
                                            <select class="form-select" data-field="component_type" required>
                                                <?php foreach ($types as $key => [$label]): ?>
                                                <option value="<?= $h($key) ?>"><?= $h($label) ?></option>
                                                <?php endforeach; ?>
                                            </select>
                                        </label>
                                    </div>
                                    <label class="exchange-other-type" data-field="component_type_name_wrap" hidden>Component type name
                                        <input class="form-control" data-field="component_type_name" maxlength="100" placeholder="e.g. Wi-Fi card" disabled>
                                    </label>
                                    <div class="upgrade-fields exchange-row-meta">
                                        <label>Component specification<input class="form-control" data-field="spec_label" maxlength="255" required></label>
                                        <label>Brand / model <span>(optional)</span><input class="form-control" data-field="brand_model" maxlength="255"></label>
                                        <label>Hardware serial <span>(optional)</span><input class="form-control" data-field="serial_number" maxlength="191"></label>
                                    </div>
                                    <div class="upgrade-fields exchange-row-source-spec">
                                        <label>Source device current spec<input class="form-control" data-field="from_before" readonly></label>
                                        <label>Source device final spec<input class="form-control" data-field="from_after_spec" maxlength="255" required></label>
                                    </div>
                                    <div class="exchange-panel-transfer" data-panel="transfer_to_device">
                                        <div class="upgrade-fields exchange-row-target">
                                            <label>Destination category
                                                <select class="form-select" data-field="to_category_id">
                                                    <option value="">Select destination category…</option>
                                                    <?php foreach ($exchangeCategories as $cat): ?>
                                                    <option value="<?= $h($cat['id']) ?>"><?= $h($cat['name']) ?></option>
                                                    <?php endforeach; ?>
                                                </select>
                                            </label>
                                            <div class="exchange-destination-picker">
                                                <label>Search destination devices
                                                    <input type="search" class="form-control" data-field="to_device_search"
                                                        placeholder="Employee name, ID, asset tag or serial" maxlength="150" autocomplete="off" disabled>
                                                </label>
                                                <label>Destination device
                                                    <select class="form-select" data-field="to_asset_id" disabled>
                                                        <option value="">Select destination category first…</option>
                                                    </select>
                                                </label>
                                                <p class="text-muted mb-0" data-field="to_device_status" role="status" hidden></p>
                                            </div>
                                        </div>
                                        <div class="upgrade-fields exchange-row-target-spec">
                                            <label>Destination current spec<input class="form-control" data-field="to_before" readonly></label>
                                            <label>Destination final spec<input class="form-control" data-field="to_after_spec" maxlength="255"></label>
                                        </div>
                                    </div>
                                    <div class="exchange-panel-old-stock" data-panel="old_stock_in" hidden>
                                        <div class="upgrade-fields exchange-row-disposition">
                                            <label>Condition
                                                <select class="form-select" data-field="old_condition">
                                                    <option value="Working">Working</option>
                                                    <option value="Needs Repair">Needs Repair</option>
                                                </select>
                                            </label>
                                            <label>Stock location<input class="form-control" data-field="location" maxlength="150" value="IT Store"></label>
                                        </div>
                                    </div>
                                    <div class="exchange-panel-scrap" data-panel="scrap" hidden>
                                        <div class="upgrade-fields exchange-row-disposition">
                                            <label>Scrap condition<input class="form-control" data-field="scrap_condition" maxlength="64" value="Faulty / Scrap"></label>
                                        </div>
                                    </div>
                                    <div class="upgrade-fields exchange-row-reason">
                                        <label>Event note / reason <span>(optional)</span><input class="form-control" data-field="reason" maxlength="500"></label>
                                    </div>
                                    <button type="button" class="btn btn-sm upgrade-remove" data-action="remove" hidden><i class="fa-solid fa-xmark" aria-hidden="true"></i> Remove event</button>
                                </fieldset>
                            </template>
                        </section>
                    </div>
                    <div class="upgrade-footer">
                        <p id="exchangeStatus" role="status"></p>
                        <button type="submit" class="btn btn-primary" id="exchangePreviewButton">Preview exchange <i class="fa-solid fa-arrow-right" aria-hidden="true"></i></button>
                    </div>
                </form>
                <section id="exchangePreview" hidden aria-labelledby="exchangePreviewTitle">
                    <h3 id="exchangePreviewTitle" tabindex="-1">Review and confirm exchange</h3>
                    <div id="exchangePreviewContent"></div>
                    <div class="upgrade-review-actions">
                        <button type="button" class="btn btn-outline-secondary" id="exchangeEdit">Back to editing</button>
                        <button type="button" class="btn btn-primary" id="exchangeConfirm"><?= operation_approval_is_moderator() ? 'Request approval' : 'Confirm exchange' ?></button>
                    </div>
                </section>
            </section>
        <?php endif; ?>
    <?php elseif ($activeView === 'component_history'): ?>
        <?php if ($exchangeSetupRequired): ?>
            <p class="alert alert-warning">The Component Exchange database migration is required. Run <code>database/migrations/asset_component_exchange.sql</code>.</p>
        <?php else: ?>
            <section class="upgrade-card" id="componentHistory">
                <div class="upgrade-card-heading">
                    <h2>Component transfer history</h2>
                    <p>Track every physical component across devices, Old Stock In, and Scrap.</p>
                </div>
                <form class="upgrade-fields exchange-history-filter" method="get">
                    <input type="hidden" name="company" value="<?= $h($office) ?>">
                    <input type="hidden" name="view" value="component_history">
                    <label>Search (Component ID, serial, spec, or device tag)<input class="form-control" name="q" type="text" value="<?= $h($componentFilters['q'] ?? '') ?>"></label>
                    <label>Component type
                        <select class="form-select" name="type">
                            <option value="">All types</option>
                            <?php foreach ($types as $key => [$label]): ?>
                            <option value="<?= $h($key) ?>" <?= ($componentFilters['type'] ?? '') === $key ? 'selected' : '' ?>><?= $h($label) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </label>
                    <label>Current status
                        <select class="form-select" name="status">
                            <option value="">All statuses</option>
                            <option value="installed" <?= ($componentFilters['status'] ?? '') === 'installed' ? 'selected' : '' ?>>Installed</option>
                            <option value="old_stock" <?= ($componentFilters['status'] ?? '') === 'old_stock' ? 'selected' : '' ?>>Old Stock In</option>
                            <option value="scrapped" <?= ($componentFilters['status'] ?? '') === 'scrapped' ? 'selected' : '' ?>>Scrapped</option>
                            <option value="assigned_employee" <?= ($componentFilters['status'] ?? '') === 'assigned_employee' ? 'selected' : '' ?>>Assigned to employee</option>
                        </select>
                    </label>
                    <div class="upgrade-toolbar"><button class="btn btn-outline-primary">Filter</button><a href="<?= $h($componentHistoryUrl()) ?>">Clear</a></div>
                </form>
                <div class="table-responsive" tabindex="0" role="region" aria-label="Tracked components">
                    <table class="table align-middle">
                        <thead><tr><th>Component ID</th><th>Type &amp; Spec</th><th>Current Status / Location</th><th>Events</th><th>Last Activity</th><th>History</th></tr></thead>
                        <tbody>
                        <?php foreach (array_slice($componentRecords, 0, 30) as $row): ?>
                            <tr>
                                <td><code><?= $h($row['component_code']) ?></code><?php if ($row['serial_number'] !== ''): ?><div class="small text-muted">S/N: <?= $h($row['serial_number']) ?></div><?php endif; ?></td>
                                <td><strong><?= $h(asset_exchange_component_type_label($row)) ?></strong> · <?= $h($row['spec_label']) ?></td>
                                <td>
                                    <span class="exchange-badge exchange-status-<?= $h($row['current_status']) ?>"><?= $h(ucwords(str_replace('_', ' ', $row['current_status']))) ?></span>
                                    <?php if ($row['current_status'] === 'installed' && $row['current_asset_tag']): ?>
                                        <span class="ms-1"><?= $h($row['current_asset_tag']) ?></span>
                                    <?php elseif ($row['current_status'] === 'scrapped' && $row['scrap_serial_number']): ?>
                                        <span class="ms-1 small text-muted"><?= $h($row['scrap_serial_number']) ?></span>
                                    <?php endif; ?>
                                </td>
                                <td><?= $h($row['event_count']) ?></td>
                                <td><?= $h($row['last_event_at'] ?: $row['updated_at']) ?></td>
                                <td><a href="<?= $h($url(['component' => $row['id']])) ?>">View journey</a></td>
                            </tr>
                        <?php endforeach; ?>
                        <?php if (!$componentRecords): ?><tr><td colspan="6" class="upgrade-empty">No tracked component transfers found yet.</td></tr><?php endif; ?>
                        </tbody>
                    </table>
                </div>
                <?php if ($page > 1 || count($componentRecords) > 30): ?>
                <div class="upgrade-toolbar upgrade-pagination">
                    <?php if ($page > 1): ?><a href="<?= $h($componentHistoryUrl(['page' => $page - 1] + $componentFilters)) ?>">Previous</a><?php endif; ?>
                    <?php if (count($componentRecords) > 30): ?><a href="<?= $h($componentHistoryUrl(['page' => $page + 1] + $componentFilters)) ?>">Next</a><?php endif; ?>
                </div>
                <?php endif; ?>
            </section>
        <?php endif; ?>
    <?php elseif ($activeView === 'upgrade'): ?>
            <section id="upgradeEntry" data-office="<?= $h($office) ?>" data-csrf="<?= $h($secret) ?>" data-can-open-pending="<?= $canOpenPendingDetails ? '1' : '0' ?>">
                <form id="upgradeForm">
                    <div class="upgrade-editor">
                    <section class="upgrade-card upgrade-section upgrade-device-panel" aria-labelledby="upgradeDeviceTitle">
                        <h2 id="upgradeDeviceTitle">Device</h2>
                        <div class="upgrade-fields upgrade-device-fields">
                            <div class="exchange-search-wrap"><label for="upgradeTargetSearch">Asset tag, product serial, employee name or ID</label>
                                <div class="upgrade-search">
                                    <input class="form-control" type="search" id="upgradeTargetSearch" maxlength="150" autocomplete="off" placeholder="Asset tag, product serial, employee name or ID" aria-label="Asset tag, product serial, employee name or ID" role="combobox" aria-autocomplete="list" aria-controls="upgradeTargetSuggestions" aria-expanded="false" aria-describedby="upgradeTargetStatus">
                                    <button type="button" class="btn btn-outline-primary" id="upgradeFind"><i class="fa-solid fa-magnifying-glass" aria-hidden="true"></i> Find device</button>
                                    <button type="button" class="btn btn-outline-secondary" id="upgradeTargetClear" hidden>Clear</button>
                                </div>
                                <ul id="upgradeTargetSuggestions" class="asset-search-suggestions" role="listbox" aria-label="Matching devices" hidden></ul>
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
                        <button type="button" class="btn btn-primary" id="upgradeConfirm"><?= operation_approval_is_moderator() ? 'Request approval' : 'Confirm upgrade' ?></button>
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
    </div>
</main></div></div>
<script src="js/asset_upgrades.js?v=12" defer></script>
<script src="js/asset_exchange.js?v=8" defer></script>
</body></html>
