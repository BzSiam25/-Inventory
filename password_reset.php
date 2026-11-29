<?php
// Password Reset: Super Admin (all accounts), Company Admin (self + own-company Moderators), Moderator (self).
if (session_status() === PHP_SESSION_NONE) session_start();
if (empty($_SESSION['logged_in'])) { header('Location: login.php'); exit; }
require_once __DIR__ . '/config.php';
require_once __DIR__ . '/password_reset_helper.php';
header('Cache-Control: no-store');
$_SESSION['password_reset_csrf'] ??= bin2hex(random_bytes(32));

$message = $_SESSION['password_reset_message'] ?? '';
unset($_SESSION['password_reset_message']);
$error = '';
$openKey = '';
if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
    $openKey = (string)($_POST['account'] ?? '');
    try {
        if (!hash_equals($_SESSION['password_reset_csrf'], (string)($_POST['csrf'] ?? ''))) throw new RuntimeException('Session expired. Refresh the page and try again.');
        $attempts = $_SESSION['password_reset_attempts'] ?? ['start' => time(), 'count' => 0];
        if (time() - $attempts['start'] > 300) $attempts = ['start' => time(), 'count' => 0];
        if ($attempts['count'] >= 8) throw new RuntimeException('Too many attempts. Wait a few minutes and try again.');
        try {
            $target = password_reset_apply($pdo, $openKey, (string)($_POST['new_password'] ?? ''), (string)($_POST['confirm_password'] ?? ''), (string)($_POST['verify_password'] ?? ''));
        } catch (Throwable $e) {
            $attempts['count']++;
            $_SESSION['password_reset_attempts'] = $attempts;
            throw $e;
        }
        unset($_SESSION['password_reset_attempts']);
        $_SESSION['password_reset_message'] = $target['self'] || ($target['table'] === 'admin' && $target['emp_id'] === (string)$_SESSION['emp_id'])
            ? 'Your password has been changed.'
            : "Password reset for {$target['name']} ({$target['role_label']}). Share the new password with them privately.";
        header('Location: password_reset.php');
        exit;
    } catch (Throwable $e) {
        $error = $e->getMessage();
    }
}

$accounts = password_reset_accounts($pdo);
$isSuper = is_super_admin();
$isCompanyAdmin = !$isSuper && is_company_admin();
$roleTitle = $isSuper ? 'Super Admin' : ($isCompanyAdmin ? 'Company Admin' : 'Moderator');
$scopeText = $isSuper ? 'You can reset the password of any Super Admin, Company Admin or Moderator.'
    : ($isCompanyAdmin ? 'You can change your own password and reset the passwords of Moderators in ' . get_user_company() . '.'
    : 'You can change your own password. Ask your Company Admin if you forgot it.');
function pr_h($v) { return htmlspecialchars((string)$v, ENT_QUOTES, 'UTF-8'); }
?>
<!doctype html>
<html lang="en">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width,initial-scale=1">
<title>Password Reset — IT Asset Management</title>
<link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
<link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.7.2/css/all.min.css" rel="stylesheet">
<link href="css/password_strength.css?v=20261122-1" rel="stylesheet">
<link href="css/password_reset.css?v=20261129-1" rel="stylesheet">
</head>
<body>
<div class="container-fluid p-0"><div class="row g-0">
<?php include 'sidebar.php'; ?>
<main class="col-md-9 col-lg-10 pr-page">
  <header class="pr-heading">
    <span class="pr-title-icon" aria-hidden="true"><i class="fas fa-key"></i></span>
    <div>
      <p class="pr-eyebrow">ACCOUNT SECURITY · <span><?= pr_h($roleTitle) ?></span></p>
      <h1>Password Reset</h1>
      <p><?= pr_h($scopeText) ?></p>
    </div>
  </header>
  <?php if ($message): ?><div class="alert alert-success" role="status"><i class="fas fa-circle-check me-1"></i><?= pr_h($message) ?></div><?php endif; ?>
  <?php if ($error): ?><div class="alert alert-danger" role="alert"><i class="fas fa-circle-exclamation me-1"></i><?= pr_h($error) ?></div><?php endif; ?>

  <section class="pr-card">
    <div class="pr-card-head">
      <h2>Accounts <span class="pr-count"><?= count($accounts) ?></span></h2>
      <?php if (count($accounts) > 1): ?>
      <div class="pr-toolbar">
        <?php if ($isSuper): ?>
        <select id="prRole" class="form-select form-select-sm" aria-label="Filter by role">
          <option value="">All roles</option><option value="super_admin">Super Admins</option><option value="admin">Company Admins</option><option value="moderator">Moderators</option>
        </select>
        <?php endif; ?>
        <label class="pr-search"><i class="fas fa-search" aria-hidden="true"></i><input type="search" id="prSearch" placeholder="Search name, ID or company" aria-label="Search accounts"></label>
      </div>
      <?php endif; ?>
    </div>
    <div class="pr-scroll">
      <table class="pr-table">
        <thead><tr><th>Name</th><th>Employee ID</th><th>Role</th><th>Company</th><th class="text-end">Action</th></tr></thead>
        <tbody>
        <?php foreach ($accounts as $a): $mine = $a['self'] || ($a['table'] === 'admin' && $a['emp_id'] === (string)$_SESSION['emp_id']); ?>
          <tr data-role="<?= pr_h($a['role']) ?>" data-search="<?= pr_h(strtolower($a['name'] . ' ' . $a['emp_id'] . ' ' . $a['company'] . ' ' . $a['role_label'])) ?>">
            <td><strong><?= pr_h($a['name']) ?></strong><?php if ($mine): ?> <span class="pr-you">You</span><?php endif; ?></td>
            <td class="pr-mono"><?= pr_h($a['emp_id']) ?></td>
            <td><span class="pr-role pr-role-<?= pr_h($a['role']) ?>"><?= pr_h($a['role_label']) ?></span></td>
            <td><?= pr_h($a['company']) ?></td>
            <td class="text-end"><button type="button" class="btn btn-sm pr-btn" data-reset="<?= pr_h($a['key']) ?>" data-name="<?= pr_h($a['name']) ?>" data-detail="<?= pr_h($a['role_label'] . ' · ID ' . $a['emp_id'] . ($a['table'] === 'users' ? ' · ' . $a['company'] : '')) ?>" data-self="<?= $mine ? '1' : '0' ?>"><i class="fas fa-key"></i> <?= $mine ? 'Change password' : 'Reset password' ?></button></td>
          </tr>
        <?php endforeach; ?>
        </tbody>
      </table>
      <p class="pr-empty" id="prEmpty" hidden>No accounts match.</p>
    </div>
  </section>
</main>
</div></div>

<dialog id="prDialog" aria-labelledby="prDialogTitle">
  <form method="post" id="prForm" autocomplete="off">
    <header><div><p class="pr-eyebrow">PASSWORD RESET</p><h2 id="prDialogTitle">Reset password</h2><p id="prDialogDetail"></p></div><button type="button" class="pr-close" id="prClose" aria-label="Close">×</button></header>
    <div class="pr-dialog-body">
      <input type="hidden" name="csrf" value="<?= pr_h($_SESSION['password_reset_csrf']) ?>">
      <input type="hidden" name="account" id="prAccount" value="<?= pr_h($openKey) ?>">
      <label class="form-label" for="prNew">New password</label>
      <div class="input-group pw-field"><input type="password" class="form-control" id="prNew" name="new_password" autocomplete="new-password" required data-password-policy><button type="button" class="btn btn-outline-secondary" data-toggle-pw="prNew" aria-label="Show password"><i class="far fa-eye"></i></button></div>
      <label class="form-label mt-3" for="prConfirm">Confirm new password</label>
      <input type="password" class="form-control" id="prConfirm" name="confirm_password" autocomplete="new-password" required>
      <small class="pr-match" id="prMatch" aria-live="polite"></small>
      <div class="pr-verify">
        <label class="form-label" for="prVerify" id="prVerifyLabel">Your password</label>
        <input type="password" class="form-control" id="prVerify" name="verify_password" autocomplete="current-password" required>
        <small id="prVerifyHelp">Confirms it is really you before the password is changed.</small>
      </div>
    </div>
    <footer><button type="button" class="btn btn-light" id="prCancel">Cancel</button><button type="submit" class="btn btn-primary pr-submit" id="prSubmit"><i class="fas fa-key"></i> Save new password</button></footer>
  </form>
</dialog>
<script>window.passwordResetOpen=<?= json_encode($error !== '' ? $openKey : '') ?>;</script>
<script src="js/password_strength.js?v=20261122-1"></script>
<script src="js/password_reset.js?v=20261122-1"></script>
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>
