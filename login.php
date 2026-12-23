<?php
// Company sign-in: Company Admins and Moderators. Super Admins use super_admin_login.php.
session_start();
include('config.php');
require_once __DIR__ . '/login_auth_helper.php';

// Old links to the Admin tab go to the Super Admin page.
if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'GET' && (($_GET['role'] ?? '') === 'admin' || ($_GET['login_role'] ?? '') === 'admin')) {
    header('Location: super_admin_login.php');
    exit();
}

$companies = get_factory_names();
$error = '';
$entered_emp = '';
$entered_company = '';
$entered_role = 'moderator';
if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
    $reconnectLoginDatabase = function () use ($host, $port, $db_name, $username, $password, $pdo_options) {
        return new CentralizedPDOWrapper("mysql:host=$host;port=$port;dbname=$db_name", $username, $password, $pdo_options);
    };
    $entered_emp = trim((string)($_POST['emp_id'] ?? ''));
    $entered_company = trim((string)($_POST['factory_name'] ?? ''));
    $entered_role = ($_POST['account_role'] ?? '') === 'admin' ? 'admin' : 'moderator';
    $role_label = $entered_role === 'admin' ? 'Company Admin' : 'Moderator';
    try {
        if (!in_array($_POST['account_role'] ?? '', ['admin', 'moderator'], true)) {
            $error = 'Select Company Admin or Moderator.';
        } elseif (!array_key_exists($entered_company, $companies)) {
            $error = 'Select your company.';
        } elseif (inventory_login_company_user($pdo, $entered_emp, (string)($_POST['password'] ?? ''), $entered_company, $entered_role, inventory_login_reader($pdo, $reconnectLoginDatabase))) {
            header('Location: dashboard.php');
            exit();
        } else {
            $error = "No {$role_label} account matches this Employee ID, password and company.";
        }
    } catch (PDOException | InventorySchemaException $exception) {
        error_log('Login database failure: ' . $exception->getMessage());
        http_response_code(503);
        $error = 'Sign-in is temporarily unavailable. Please try again shortly.';
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width,initial-scale=1.0">
<title>Company Sign In — IT Asset Management | Purbani Group</title>
<link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0-alpha3/dist/css/bootstrap.min.css" rel="stylesheet">
<link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800;900&display=swap" rel="stylesheet">
<link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.7.2/css/all.min.css" rel="stylesheet">
<link rel="icon" href="img/logo_purbani.png">
<link rel="stylesheet" href="css/login_base.css?v=20261122-1">
<link rel="stylesheet" href="css/login_premium.css?v=20261122-1">
<link rel="stylesheet" href="css/login_portals.css?v=20261122-3">
<?php require_once __DIR__ . '/partials/select_menu.php'; ?>
</head>
<body class="login-workspace-page login-portal-company">
<div class="split">
<aside class="login-photo-panel" aria-label="IT infrastructure">
  <img src="img/server-room.png.png" alt="Server racks and an IT inventory dashboard">
</aside>
<main class="right">
<div class="card-wrapper">
<div class="card-glass">
<div class="card-header">
  <span class="portal-badge"><i class="fas fa-building"></i> Company Portal</span>
  <h2>IT Workspace</h2>
  <p>For Company Admins and Moderators · Purbani Group</p>
</div>
<?php if ($error !== ''): ?><div class="alert-box" role="alert"><i class="fas fa-circle-exclamation"></i> <?= htmlspecialchars($error) ?></div><?php endif; ?>
<form id="loginForm" action="login.php" method="POST" autocomplete="on">
<div class="role-switch" role="radiogroup" aria-label="Sign in as">
  <label class="role-option"><input type="radio" name="account_role" value="admin" <?= $entered_role === 'admin' ? 'checked' : '' ?> required><span><i class="fas fa-user-tie"></i> Company Admin</span></label>
  <label class="role-option"><input type="radio" name="account_role" value="moderator" <?= $entered_role === 'moderator' ? 'checked' : '' ?>><span><i class="fas fa-user-gear"></i> Moderator</span></label>
</div>
<div class="form-group"><label for="factory_name">Company</label><div class="input-wrap"><span class="input-icon"><i class="fas fa-building"></i></span>
<select class="select-field" id="factory_name" name="factory_name" required>
<option value="" disabled <?= $entered_company === '' ? 'selected' : '' ?>>Select your company</option>
<?php foreach ($companies as $code => $label): ?>
<option value="<?= htmlspecialchars($code) ?>" <?= $entered_company === (string)$code ? 'selected' : '' ?>><?= htmlspecialchars($code) ?> — <?= htmlspecialchars($label) ?></option>
<?php endforeach; ?>
</select></div></div>
<div class="form-group"><label for="emp_id">Employee ID</label><div class="input-wrap"><span class="input-icon"><i class="fas fa-id-badge"></i></span><input type="text" inputmode="numeric" class="field" id="emp_id" name="emp_id" value="<?= htmlspecialchars($entered_emp) ?>" placeholder="Enter your employee ID" autocomplete="username" required></div></div>
<div class="form-group"><label for="password">Password</label><div class="input-wrap"><span class="input-icon"><i class="fas fa-lock"></i></span><input type="password" class="field" id="password" name="password" placeholder="Enter your password" autocomplete="current-password" required><button type="button" class="toggle-pw" data-toggle-password="password" aria-label="Show password"><i class="far fa-eye"></i></button></div></div>
<p class="portal-note"><i class="fas fa-circle-info"></i> Forgot your password? Ask your Company Admin to reset it.</p>
<button type="submit" class="btn-gradient" name="login"><i class="fas fa-right-to-bracket"></i> Sign In</button>
</form>
<a href="index.php" class="btn-outlined"><i class="fas fa-arrow-left"></i> Return to Homepage</a>
<div class="links-row"><a href="super_admin_login.php"><i class="fas fa-user-shield"></i> Super Admin sign in</a></div>
</div>
</div>
</main>
</div>
<script src="js/login_portal.js?v=20261122-1"></script>
</body>
</html>
