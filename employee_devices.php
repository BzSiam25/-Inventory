<?php

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}
if (empty($_SESSION['logged_in'])) {
    require_once __DIR__ . '/login_required.php';
    inventory_login_required();
}

require __DIR__ . '/config.php';
require __DIR__ . '/employee_devices_helper.php';

header('Cache-Control: private, no-store');
$office = is_super_admin() ? null : get_user_company();
$companies = get_factory_names();
if ($office !== null && !isset($companies[$office])) {
    http_response_code(403);
    exit('Company access denied.');
}

// Live autocomplete suggestions endpoint (works like the View section search module).
if (($_GET['suggest'] ?? '') === '1') {
    session_write_close();
    header('Content-Type: application/json; charset=utf-8');
    $term = is_string($_GET['q'] ?? null) ? trim($_GET['q']) : '';
    try {
        $data = $term === ''
            ? ['matches' => [], 'total' => 0]
            : employee_device_search_suggestions($pdo, mb_substr($term, 0, 150), $office, 12);
        echo json_encode($data, JSON_THROW_ON_ERROR | JSON_INVALID_UTF8_SUBSTITUTE | JSON_UNESCAPED_UNICODE);
    } catch (Throwable $exception) {
        error_log('Employee device suggest: ' . $exception->getMessage());
        http_response_code(500);
        echo json_encode(['matches' => [], 'total' => 0, 'error' => 'Search unavailable.']);
    }
    exit;
}

$live = ($_GET['live'] ?? '') === '1';
$rawEmployeeId = is_string($_GET['employee_id'] ?? null) ? trim($_GET['employee_id']) : '';
$rawSearch = is_string($_GET['search'] ?? null) ? trim($_GET['search']) : '';
$rawAssetId = isset($_GET['asset_id']) ? (int)$_GET['asset_id'] : 0;
$highlightAssetId = isset($_GET['highlight_asset']) ? (int)$_GET['highlight_asset'] : 0;

$input = $rawSearch !== '' ? $rawSearch : $rawEmployeeId;
$report = null;
$disambiguation = [];
$error = '';

$hasQuery = array_key_exists('search', $_GET) || array_key_exists('employee_id', $_GET) || $rawAssetId > 0;
if ($hasQuery) {
    if ($live) {
        session_write_close();
    }
    try {
        $pdo->beginTransaction();
        if ($rawAssetId > 0) {
            $report = employee_device_single_asset_report($pdo, $rawAssetId, $office);
            if (!$report) {
                $error = 'This device is not currently assigned to an employee in the accessible records.';
                http_response_code(404);
            } elseif ($input === '' && !empty($report['devices'][0]['tag'])) {
                $input = (string)$report['devices'][0]['tag'];
            }
        } elseif ($rawEmployeeId !== '' && $rawSearch === '') {
            // Preserve strict legacy behavior when numeric employee_id is passed directly,
            // while also supporting text passed via employee_id gracefully.
            if (preg_match('/^[0-9]{1,10}$/D', $rawEmployeeId) && ltrim($rawEmployeeId, '0') !== '') {
                $report = employee_device_report($pdo, ltrim($rawEmployeeId, '0'), $office);
                if ($highlightAssetId > 0) {
                    $report['highlight_asset_id'] = $highlightAssetId;
                }
            } else {
                $resolved = employee_device_resolve_search($pdo, $rawEmployeeId, $office);
                if ($resolved['type'] === 'employee') {
                    $report = employee_device_report($pdo, $resolved['employee_id'], $office);
                } elseif ($resolved['type'] === 'asset') {
                    $report = employee_device_single_asset_report($pdo, $resolved['asset_id'], $office);
                    if (!$report) {
                        $error = 'This device is not currently assigned to an employee in the accessible records.';
                        http_response_code(404);
                    }
                } elseif ($resolved['type'] === 'multiple') {
                    $disambiguation = $resolved['matches'];
                } else {
                    $error = 'No matching employee or device was found.';
                    http_response_code(404);
                }
            }
        } elseif ($input !== '') {
            $resolved = employee_device_resolve_search($pdo, mb_substr($input, 0, 150), $office);
            if ($resolved['type'] === 'employee') {
                $report = employee_device_report($pdo, $resolved['employee_id'], $office);
                if ($highlightAssetId > 0) {
                    $report['highlight_asset_id'] = $highlightAssetId;
                }
            } elseif ($resolved['type'] === 'asset') {
                $report = employee_device_single_asset_report($pdo, $resolved['asset_id'], $office);
            } elseif ($resolved['type'] === 'multiple') {
                $disambiguation = $resolved['matches'];
            } else {
                $error = 'No matching employee or device was found for "' . $input . '".';
                http_response_code(404);
            }
        } elseif (array_key_exists('employee_id', $_GET) || array_key_exists('search', $_GET)) {
            $error = 'Enter an asset tag, product serial, employee name, or ID.';
            http_response_code(400);
        }
        $pdo->commit();
    } catch (Throwable $exception) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        error_log('Employee device report: ' . $exception->getMessage());
        $error = 'Unable to load assigned devices. Please try again.';
        http_response_code(500);
    }
}

$escape = static fn($value): string => htmlspecialchars((string)$value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
if ($live) {
    if (!$report) {
        if (!$error) {
            http_response_code(400);
        }
        exit;
    }
    header('Content-Type: text/html; charset=utf-8');
    header('X-Inventory-Report: employee-devices');
    require __DIR__ . '/partials/employee_device_report.php';
    exit;
}
?>
<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Employee Devices | Purbani IT Inventory</title>
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0-alpha3/dist/css/bootstrap.min.css">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.7.2/css/all.min.css">
    <link rel="stylesheet" href="css/employee_devices.css?v=6">
</head>
<body class="employee-devices-page">
<div class="container-fluid p-0"><div class="row g-0">
    <?php require __DIR__ . '/sidebar.php'; ?>
    <main class="col-md-9 col-lg-10 employee-devices">
        <div class="device-workspace">
        <header class="device-header">
            <button class="device-menu mobile-sidebar-toggle" type="button" aria-label="Open navigation" aria-controls="mainSidebar"><span aria-hidden="true"></span></button>
            <h1>Employee Devices</h1>
            <span class="device-office"><i class="fas fa-building" aria-hidden="true"></i> <?= $escape($office === null ? 'All offices' : $companies[$office]) ?></span>
        </header>
        <div class="device-toolbar">
            <form class="device-search" id="deviceSearchForm" method="get" action="employee_devices.php">
                <label for="deviceSearchInput">Search</label>
                <div class="device-search-controls">
                    <div class="device-search-field">
                        <input
                            class="form-control"
                            id="deviceSearchInput"
                            name="search"
                            type="search"
                            value="<?= $escape($input) ?>"
                            maxlength="150"
                            autocomplete="off"
                            placeholder="Asset tag, product serial, employee name or ID"
                            aria-label="Asset tag, product serial, employee name or ID"
                            role="combobox"
                            aria-autocomplete="list"
                            aria-controls="deviceSearchSuggestions"
                            aria-expanded="false"
                            <?= $error ? 'aria-describedby="deviceSearchError"' : '' ?>
                        >
                        <ul id="deviceSearchSuggestions" class="device-search-suggestions" role="listbox" aria-label="Matching employees and devices" hidden></ul>
                    </div>
                    <button class="btn btn-primary" type="submit"><i class="fas fa-search" aria-hidden="true"></i> Search</button>
                    <button class="btn btn-outline-secondary" id="deviceSearchClear" type="button" <?= $input === '' ? 'hidden' : '' ?>>Clear</button>
                </div>
                <p id="deviceSearchStatus" class="device-search-status" role="status"></p>
            </form>
            <?php if ($report): ?>
            <div class="device-actions">
                <p id="deviceRefreshStatus" class="device-refresh" role="status"></p>
                <button class="btn btn-outline-primary" id="devicePrint" type="button" disabled><i class="fas fa-print" aria-hidden="true"></i> Print report</button>
            </div>
            <?php endif; ?>
        </div>
        <?php if ($error): ?><p class="alert alert-danger" id="deviceSearchError" role="alert"><?= $escape($error) ?></p><?php endif; ?>
        <?php if ($disambiguation): ?>
        <section class="device-panel device-matches" aria-labelledby="deviceMatchesTitle">
            <header class="device-inventory-header">
                <div class="device-inventory-heading">
                    <h2 id="deviceMatchesTitle">Multiple matches found</h2>
                    <span class="device-total"><?= count($disambiguation) ?> matches</span>
                </div>
                <p class="device-snapshot">Select an employee or device below</p>
            </header>
            <ul class="device-match-list">
                <?php foreach ($disambiguation as $match):
                    $targetUrl = $match['kind'] === 'employee'
                        ? 'employee_devices.php?' . http_build_query(['employee_id' => $match['employee_id']])
                        : ($match['employee_id'] !== ''
                            ? 'employee_devices.php?' . http_build_query(['employee_id' => $match['employee_id'], 'highlight_asset' => $match['asset_id']])
                            : 'employee_devices.php?' . http_build_query(['asset_id' => $match['asset_id']]));
                ?>
                <li>
                    <a href="<?= $escape($targetUrl) ?>" class="device-match-link">
                        <strong><?= $escape($match['label']) ?></strong>
                        <?php if ($match['user'] !== ''): ?><span class="device-match-badge"><?= $escape($match['user']) ?></span><?php endif; ?>
                        <span class="device-match-detail"><?= $escape($match['detail']) ?></span>
                    </a>
                </li>
                <?php endforeach; ?>
            </ul>
        </section>
        <?php elseif ($report): ?>
        <div
            id="deviceReport"
            data-report-mode="<?= $escape($report['mode'] ?? 'employee') ?>"
            data-employee-id="<?= $escape(($report['mode'] ?? 'employee') === 'employee' ? $report['id'] : '') ?>"
            data-asset-id="<?= $escape((string)($report['asset_id'] ?? '')) ?>"
            data-highlight-asset="<?= $escape((string)($report['highlight_asset_id'] ?? '')) ?>"
        >
            <?php require __DIR__ . '/partials/employee_device_report.php'; ?>
        </div>
        <?php elseif (!$error): ?>
        <p class="device-message">Search by employee name, employee ID, asset tag, or product serial to see currently assigned devices.</p>
        <?php endif; ?>
        </div>
    </main>
</div></div>
<script src="js/employee_devices.js?v=3" defer></script>
</body>
</html>
