<?php
session_start();
include('config.php');

// Password recovery must not bypass company ownership or administrator authentication.
if(empty($_SESSION['logged_in']) || !is_super_admin()){
    http_response_code(($_SERVER['REQUEST_METHOD']??'GET')==='POST'?403:200);
    echo '<!doctype html><html lang="en"><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>Password assistance</title><body style="font:15px system-ui;background:#f4f6fa;color:#193b60;margin:0;padding:10vh 8vw"><main style="max-width:540px;margin:auto;background:white;border:1px solid #d6e2f1;border-radius:12px;padding:32px"><h1>Password assistance</h1><p>Contact your Company Admin to reset a moderator password. Company Admins should contact the Super Admin.</p><p>If you are already signed in, you can change your own password from My Profile.</p><a href="login.php">Company sign in</a> &middot; <a href="super_admin_login.php">Super Admin sign in</a> &middot; <a href="profile.php">My Profile</a></main></body></html>';
    exit;
}
$_SESSION['password_reset_csrf']??=bin2hex(random_bytes(32));
if(($_SERVER['REQUEST_METHOD']??'GET')==='POST' && !hash_equals($_SESSION['password_reset_csrf'],(string)($_POST['csrf']??''))){http_response_code(403);exit('Refresh the form and try again.');}


if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $emp_id = trim($_POST['emp_id'] ?? '');
    $new_password = $_POST['new_password'] ?? '';
    $is_admin = isset($_POST['admin_password']);

    if (empty($emp_id)) {
        $_SESSION['error'] = "Please enter your Employee ID.";
        header("Location: forget_password.php");
        exit();
    }

    if (strlen($new_password) < 6) {
        $_SESSION['error'] = "Password must be at least 6 characters long.";
        header("Location: forget_password.php");
        exit();
    }

    // Check both admin and users tables for this emp_id
    $admin_acc = null;
    $user_acc = null;

    try {
        $stmt = $pdo->prepare("SELECT id, emp_id, name, password FROM admin WHERE emp_id = ?");
        $stmt->execute([$emp_id]);
        $admin_acc = $stmt->fetch(PDO::FETCH_ASSOC);
    } catch (Exception $e) {}

    try {
        $stmt = $pdo->prepare("SELECT id, emp_id, name, password, role, factory_name FROM users WHERE emp_id = ?");
        $stmt->execute([$emp_id]);
        $user_acc = $stmt->fetch(PDO::FETCH_ASSOC);
    } catch (Exception $e) {}

    if (!$admin_acc && !$user_acc) {
        $_SESSION['error'] = "Error: Employee ID ($emp_id) not found in the system.";
        header("Location: forget_password.php");
        exit();
    }

    // Check if the new password is the same as the old password
    $all_matching_old = true;
    if ($admin_acc && !inventory_password_verify($new_password, $admin_acc['password'])) {
        $all_matching_old = false;
    }
    if ($user_acc && !inventory_password_verify($new_password, $user_acc['password'])) {
        $all_matching_old = false;
    }

    if ($all_matching_old) {
        $_SESSION['error'] = "Error: You have provided the old password. Please choose a new one.";
        header("Location: forget_password.php");
        exit();
    }

    $updated = false;
    $updated_roles = [];

    $update_admin = false;
    $update_user = false;

    if ($is_admin) {
        if ($admin_acc) {
            $update_admin = true;
        }
        if ($user_acc && ($user_acc['role'] === 'admin' || !$admin_acc)) {
            $update_user = true;
        }
        if ($admin_acc && $user_acc) {
            $update_user = true;
        }
    } else {
        if ($user_acc) {
            $update_user = true;
        }
        if ($admin_acc && !$user_acc) {
            $update_admin = true;
        }
        if ($admin_acc && $user_acc) {
            $update_admin = true;
        }
    }

    try {
        if ($update_admin && $admin_acc) {
            $stmt = $pdo->prepare("UPDATE admin SET password = ?, updated_at = CURRENT_TIMESTAMP WHERE emp_id = ?");
            if ($stmt->execute([inventory_password_hash($new_password), $emp_id])) {
                $updated = true;
                $updated_roles[] = 'Admin';
            }
        }

        if ($update_user && $user_acc) {
            $stmt = $pdo->prepare("UPDATE users SET password = ?, updated_at = CURRENT_TIMESTAMP WHERE emp_id = ?");
            if ($stmt->execute([inventory_password_hash($new_password), $emp_id])) {
                $updated = true;
                $updated_roles[] = ($user_acc['role'] === 'admin') ? 'Company Admin' : 'User';
            }
        }
    } catch (Exception $e) {
        $_SESSION['error'] = "Database error: " . $e->getMessage();
        header("Location: forget_password.php");
        exit();
    }

    if ($updated) {
        // Audit log in user_logs table
        try {
            $user_name = $admin_acc['name'] ?? ($user_acc['name'] ?? 'User');
            $role_label = implode(' / ', $updated_roles);
            $company = $user_acc['factory_name'] ?? 'HO';
            $ip = $_SERVER['REMOTE_ADDR'] ?? '127.0.0.1';
            $ua = substr($_SERVER['HTTP_USER_AGENT'] ?? '', 0, 250);
            $log_stmt = $pdo->prepare("INSERT INTO user_logs (emp_id, user_name, role, company_code, action_type, description, ip_address, user_agent) VALUES (?, ?, ?, ?, 'Password Reset', 'Password reset successfully completed', ?, ?)");
            $log_stmt->execute([$emp_id, $user_name, $role_label, $company, $ip, $ua]);
        } catch (Exception $e) {}

        $_SESSION['success'] = "Password has been successfully updated! Redirecting to login...";
        header("Location: forget_password.php");
        exit();
    } else {
        $_SESSION['error'] = "Error: Could not update the password!";
        header("Location: forget_password.php");
        exit();
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width,initial-scale=1.0">
<title>Reset Password — IT Asset Management | Purbani Group</title>
<link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0-alpha3/dist/css/bootstrap.min.css" rel="stylesheet">
<link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800;900&display=swap" rel="stylesheet">
<link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.7.2/css/all.min.css" rel="stylesheet">
<link rel="icon" href="img/logo_purbani.png">
<style>
*,*::before,*::after{box-sizing:border-box;margin:0;padding:0}
:root{--p:#2563EB;--pd:#1D4ED8;--nv:#0F172A;--ac:#4F46E5;--bg:#F8FAFC;--cd:#ffffff;--bd:#E2E8F0;--mu:#64748B}
body{font-family:Inter,system-ui,sans-serif;background:var(--bg);-webkit-font-smoothing:antialiased;overflow-x:hidden;min-height:100vh}
.split{display:flex;min-height:100vh}

/* Left Hero Section */
.left{position:fixed;top:0;left:0;width:45%;height:100vh;background:#0B1329;display:flex;align-items:center;justify-content:center;overflow:hidden;z-index:10}
.left-img{width:100%;height:100%;object-fit:cover;object-position:center;display:block;transition:transform 0.8s ease}
.left:hover .left-img{transform:scale(1.03)}

/* Right Area */
.right{flex:1;display:flex;flex-direction:column;align-items:center;justify-content:center;padding:24px;background:var(--bg);position:relative;margin-left:45%}
.right::before{content:'';position:absolute;top:-100px;right:-100px;width:400px;height:400px;border-radius:50%;background:radial-gradient(circle,rgba(37,99,235,.04),transparent 70%);pointer-events:none}
.right::after{content:'';position:absolute;bottom:-80px;left:-80px;width:300px;height:300px;border-radius:50%;background:radial-gradient(circle,rgba(79,70,229,.03),transparent 70%);pointer-events:none}

/* Reset Password Card */
.card-wrapper{width:100%;max-width:370px;position:relative;z-index:2}
.card-glass{background:var(--cd);border-radius:16px;padding:24px 26px;box-shadow:0 4px 24px rgba(0,0,0,.04),0 1px 3px rgba(0,0,0,.02);border:1px solid rgba(226,232,240,.8);transition:box-shadow .25s ease}
.card-glass:hover{box-shadow:0 8px 32px rgba(0,0,0,.06),0 2px 6px rgba(0,0,0,.03)}

/* Card Header & Purbani Brand */
.card-header{text-align:center;margin-bottom:16px}
.card-logo-wrap{display:inline-flex;align-items:center;justify-content:center;padding:7px 14px;background:#fff;border-radius:12px;box-shadow:0 2px 8px rgba(0,0,0,.04),0 0 0 1px #E2E8F0;margin-bottom:8px}
.card-logo-wrap img{height:32px;width:auto;object-fit:contain}
.card-header h2{font-size:1.15rem;font-weight:800;color:var(--nv);letter-spacing:-.3px;margin-bottom:2px}
.card-header p{font-size:.73rem;color:var(--mu);margin:0}

/* Form Group & Inputs */
.alert-box{background:rgba(239,68,68,.06);border:1px solid rgba(239,68,68,.15);border-radius:8px;color:#B91C1C;font-size:.74rem;font-weight:500;padding:8px 12px;margin-bottom:12px;display:flex;align-items:center;gap:6px}
.alert-box-success{background:rgba(34,197,94,.08);border:1px solid rgba(34,197,94,.2);border-radius:8px;color:#15803D;font-size:.74rem;font-weight:500;padding:8px 12px;margin-bottom:12px;display:flex;align-items:center;gap:6px}
.form-group{margin-bottom:12px}
.form-group label{display:block;font-size:.7rem;font-weight:600;color:#1E293B;margin-bottom:4px}
.input-wrap{position:relative;display:flex;align-items:center}
.input-wrap .input-icon{position:absolute;left:11px;color:#94A3B8;font-size:.74rem;pointer-events:none;z-index:3}
.input-wrap .field{padding-left:32px;padding-right:36px;height:36px;font-size:.78rem;border:1.5px solid #E2E8F0;border-radius:8px;background:#FAFBFC;color:var(--nv);transition:all .2s;width:100%}
.input-wrap .field:focus{background:#fff;border-color:var(--p);box-shadow:0 0 0 3px rgba(37,99,235,.1);outline:none}
.input-wrap .field::placeholder{color:#94A3B8}
.input-wrap .toggle-pw{position:absolute;right:10px;background:none;border:none;color:#94A3B8;cursor:pointer;font-size:.78rem;padding:4px;z-index:3;transition:color .2s}
.input-wrap .toggle-pw:hover{color:var(--p)}

/* Options row & Checkbox */
.options-row{display:flex;justify-content:space-between;align-items:center;margin:10px 0 14px;font-size:.74rem}
.options-row .checkbox-label{display:flex;align-items:center;gap:6px;cursor:pointer;color:#475569;font-weight:500}
.options-row .checkbox-label input[type=checkbox]{accent-color:var(--p);width:13px;height:13px;cursor:pointer}

/* Buttons */
.btn-gradient{display:flex;align-items:center;justify-content:center;gap:7px;width:100%;height:37px;background:linear-gradient(135deg,var(--p),var(--ac));color:#fff;border:none;border-radius:8px;font-size:.8rem;font-weight:700;letter-spacing:.02em;cursor:pointer;transition:all .2s;box-shadow:0 3px 10px rgba(37,99,235,.22)}
.btn-gradient:hover{transform:translateY(-1px);box-shadow:0 5px 15px rgba(37,99,235,.3)}
.btn-outlined{display:flex;align-items:center;justify-content:center;gap:6px;width:100%;padding:7px;margin-top:9px;border:1.5px solid #E2E8F0;border-radius:8px;color:#475569;font-size:.76rem;font-weight:600;text-decoration:none;transition:all .2s;background:transparent}
.btn-outlined:hover{background:#F8FAFC;border-color:#CBD5E1;color:var(--nv)}
.links-row{display:flex;justify-content:center;gap:18px;margin-top:12px;font-size:.75rem}
.links-row a{color:var(--mu);text-decoration:none;font-weight:500;transition:color .2s}
.links-row a:hover{color:var(--p)}

/* Password strength */
.password-strength-meter{margin-top:4px}
.password-strength-meter .progress{height:4px;background:#e2e8f0;border-radius:2px;overflow:hidden}
.password-strength-meter small{font-size:.68rem;display:block;margin-top:2px}

/* Responsive */
@media(max-width:1024px){.left{width:50%}.right{margin-left:50%}}
@media(max-width:768px){
.split{flex-direction:column}
.left{position:relative;width:100%;height:240px;border-radius:0 0 24px 24px}
.right{margin-left:0;padding:24px 16px 32px}
.card-glass{padding:22px 20px}
}
@media(max-width:480px){
.left{height:180px;border-radius:0 0 16px 16px}
.card-glass{padding:20px 16px;border-radius:14px}
}
</style>
</head>
<body>
<div class="split">
<div class="left">
<img src="img/it_asset_hero.jpg" alt="IT Asset Management" class="left-img">
</div>
<div class="right">
<div class="card-wrapper">
<div class="card-glass">
<div class="card-header">
  <div class="card-logo-wrap">
    <img src="img/logo_purbani.png" alt="Purbani Group">
  </div>
  <h2>Reset Password</h2>
  <p>Enter your Employee ID and a new password</p>
</div>

<?php if(isset($_SESSION['success'])): ?>
  <div class="alert-box-success alert-success">
    <i class="fas fa-circle-check"></i> <?php echo htmlspecialchars($_SESSION['success']); ?>
  </div>
  <?php unset($_SESSION['success']); ?>
<?php endif; ?>

<?php if(isset($_SESSION['error'])): ?>
  <div class="alert-box alert-danger">
    <i class="fas fa-circle-exclamation"></i> <?php echo htmlspecialchars($_SESSION['error']); ?>
  </div>
  <?php unset($_SESSION['error']); ?>
<?php endif; ?>

<form action="forget_password.php" method="POST" id="resetPasswordForm"><input type="hidden" name="csrf" value="<?= htmlspecialchars($_SESSION['password_reset_csrf']) ?>">
  <div class="form-group">
    <label for="emp_id">Employee ID</label>
    <div class="input-wrap">
      <span class="input-icon"><i class="fas fa-id-badge"></i></span>
      <input type="text" inputmode="numeric" class="field" id="emp_id" name="emp_id" placeholder="Enter your Employee ID" required autofocus>
    </div>
  </div>

  <div class="form-group">
    <label for="new_password">New Password</label>
    <div class="input-wrap">
      <span class="input-icon"><i class="fas fa-lock"></i></span>
      <input type="password" class="field" id="new_password" name="new_password" placeholder="Minimum 6 characters" required>
      <button type="button" class="toggle-pw" id="togglePassword" aria-label="Toggle password">
        <i class="far fa-eye" id="pwi"></i>
      </button>
    </div>
    <div class="password-strength-meter">
      <div class="progress">
        <div id="passwordStrengthFill" class="progress-bar" role="progressbar" style="width: 0%"></div>
      </div>
      <small id="passwordStrengthText"></small>
    </div>
  </div>

  <div class="options-row">
    <label class="checkbox-label" for="admin_password">
      <input type="checkbox" id="admin_password" name="admin_password"> Change Admin Password
    </label>
  </div>

  <button type="submit" class="btn-gradient" id="submitResetBtn">
    <i class="fas fa-key"></i> Reset Password
  </button>
</form>

<a href="index.php" class="btn-outlined"><i class="fas fa-arrow-left"></i> Return to Homepage</a>
<div class="links-row">
  <a href="login.php"><i class="fas fa-right-to-bracket"></i> Back to Login</a>
</div>
</div>
</div>
</div>
</div>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0-alpha3/dist/js/bootstrap.bundle.min.js"></script>
<script src="https://code.jquery.com/jquery-3.6.0.min.js"></script>
<script src="js/forget_pass.js?v=20260914_1"></script>
</body>
</html>
