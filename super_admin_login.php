<?php
// Super Admin sign-in. Company Admins and Moderators use login.php.
session_start();
include('config.php');
require_once __DIR__ . '/login_auth_helper.php';

$error = '';
$entered_emp = '';
if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
    $reconnectLoginDatabase = function () use ($host, $port, $db_name, $username, $password, $pdo_options) {
        return new CentralizedPDOWrapper("mysql:host=$host;port=$port;dbname=$db_name", $username, $password, $pdo_options);
    };
    $entered_emp = trim((string)($_POST['emp_id'] ?? ''));
    try {
        if (inventory_login_super_admin($pdo, $entered_emp, (string)($_POST['password'] ?? ''), inventory_login_reader($pdo, $reconnectLoginDatabase))) {
            header('Location: dashboard.php');
            exit();
        }
        $error = 'Invalid Super Admin credentials.';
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
<meta name="robots" content="noindex,nofollow">
<title>Super Admin Sign In — IT Asset Management | Purbani Group</title>
<link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0-alpha3/dist/css/bootstrap.min.css" rel="stylesheet">
<link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800;900&display=swap" rel="stylesheet">
<link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.7.2/css/all.min.css" rel="stylesheet">
<link rel="icon" href="img/logo_purbani.png">
<link rel="stylesheet" href="css/login_base.css?v=20261122-1">
<link rel="stylesheet" href="css/login_portals.css?v=20261122-1">
</head>
<body class="login-portal-super">
<main class="super-shell">
<div class="super-card">
  <div class="super-mark" aria-hidden="true"><i class="fas fa-user-shield"></i></div>
  <span class="portal-badge portal-badge-super"><i class="fas fa-lock"></i> Restricted · Super Admin only</span>
  <h1>Super Admin Console</h1>
  <p class="super-sub">Full access to every company in Purbani Group IT Asset Management.</p>
  <?php if ($error !== ''): ?><div class="alert-box" role="alert"><i class="fas fa-circle-exclamation"></i> <?= htmlspecialchars($error) ?></div><?php endif; ?>
  <form id="superLoginForm" action="super_admin_login.php" method="POST" autocomplete="on">
    <div class="form-group"><label for="emp_id">Super Admin ID</label><div class="input-wrap"><span class="input-icon"><i class="fas fa-id-badge"></i></span><input type="text" inputmode="numeric" class="field" id="emp_id" name="emp_id" value="<?= htmlspecialchars($entered_emp) ?>" placeholder="Enter your employee ID" autocomplete="username" required autofocus></div></div>
    <div class="form-group"><label for="password">Password</label><div class="input-wrap"><span class="input-icon"><i class="fas fa-key"></i></span><input type="password" class="field" id="password" name="password" placeholder="Enter your password" autocomplete="current-password" required><button type="button" class="toggle-pw" data-toggle-password="password" aria-label="Show password"><i class="far fa-eye"></i></button></div></div>
    <button type="submit" class="btn-gradient"><i class="fas fa-shield-halved"></i> Sign In as Super Admin</button>
  </form>
  <p class="portal-note"><i class="fas fa-circle-info"></i> Forgot your password? Another Super Admin can reset it from inside the system.</p>
  <div class="super-links">
    <a href="register.php"><i class="fas fa-user-plus"></i> Register Super Admin (secret key)</a>
    <a href="login.php"><i class="fas fa-building"></i> Company Admin / Moderator sign in</a>
  </div>
</div>
</main>
<script src="js/login_portal.js?v=20261122-1"></script>
</body>
</html>
