<?php

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}
if (empty($_SESSION['logged_in'])) {
    header('Location: login.php');
    exit;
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

$live = ($_GET['live'] ?? '') === '1';
$input = is_string($_GET['employee_id'] ?? null) ? trim($_GET['employee_id']) : '';
$id = ltrim($input, '0');
$report = null;
$error = '';
if (array_key_exists('employee_id', $_GET)) {
    if ($id === '' || !preg_match('/^[0-9]{1,10}$/D', $input)) {
        $error = 'Enter a valid employee ID.';
        http_response_code(400);
    } else {
        if ($live) {
            session_write_close();
        }
        try {
            $pdo->beginTransaction();
            $report = employee_device_report($pdo, $id, $office);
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
    <link rel="stylesheet" href="css/employee_devices.css?v=4">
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
            <form class="device-search" method="get" action="employee_devices.php">
                <label for="employeeId">Employee ID</label>
                <div class="device-search-controls">
                    <input class="form-control" id="employeeId" name="employee_id" value="<?= $escape($input) ?>" inputmode="numeric" pattern="[0-9]{1,10}" maxlength="10" required <?= $error ? 'aria-describedby="deviceSearchError"' : '' ?>>
                    <button class="btn btn-primary" type="submit"><i class="fas fa-search" aria-hidden="true"></i> Search</button>
                </div>
            </form>
            <?php if ($report): ?>
            <div class="device-actions">
                <p id="deviceRefreshStatus" class="device-refresh" role="status"></p>
                <button class="btn btn-outline-primary" id="devicePrint" type="button" disabled><i class="fas fa-print" aria-hidden="true"></i> Print report</button>
            </div>
            <?php endif; ?>
        </div>
        <?php if ($error): ?><p class="alert alert-danger" id="deviceSearchError" role="alert"><?= $escape($error) ?></p><?php endif; ?>
        <?php if ($report): ?>
        <div id="deviceReport" data-employee-id="<?= $escape($id) ?>">
            <?php require __DIR__ . '/partials/employee_device_report.php'; ?>
        </div>
        <?php elseif (!$error): ?>
        <p class="device-message">Enter an employee ID to see their assigned devices.</p>
        <?php endif; ?>
        </div>
    </main>
</div></div>
<script src="js/employee_devices.js?v=2" defer></script>
</body>
</html>
