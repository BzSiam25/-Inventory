<?php
session_start();
include('config.php');

require_once __DIR__.'/admin_registration_helper.php';
require_once __DIR__.'/super_admin_account_helper.php';
if (empty($_SESSION['registration_csrf'])) {
    $_SESSION['registration_csrf'] = bin2hex(random_bytes(32));
}

// Verification endpoint for AJAX secret check
if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST' && ($_POST['action'] ?? '') === 'verify_admin_secret') {
    header('Content-Type: application/json');
    header('Cache-Control: no-store');
    if (!hash_equals($_SESSION['registration_csrf'], (string)($_POST['csrf'] ?? ''))) {
        http_response_code(403);
        echo json_encode(['success' => false, 'message' => 'Session expired. Refresh this page and try again.']);
        exit;
    }
    $attempts = $_SESSION['registration_key_attempts'] ?? ['start' => time(), 'count' => 0];
    if (time() - $attempts['start'] > 60) $attempts = ['start' => time(), 'count' => 0];
    if ($attempts['count'] >= 10) {
        http_response_code(429);
        echo json_encode(['success' => false, 'message' => 'Too many attempts. Wait one minute and try again.']);
        exit;
    }
    try {
        $valid = valid_admin_registration_secret($pdo, (string)($_POST['admin_secret_key'] ?? ''));
    } catch (Throwable $e) {
        http_response_code(503);
        echo json_encode(['success' => false, 'message' => 'Verification is temporarily unavailable. Please try again.']);
        exit;
    }
    $attempts['count'] = $valid ? 0 : $attempts['count'] + 1;
    $_SESSION['registration_key_attempts'] = $attempts;
    if (!$valid) http_response_code(422);
    echo json_encode([
        'success' => $valid,
        'message' => $valid ? 'Super Admin Secret Key verified successfully!' : 'Invalid Super Admin secret key. Access denied.'
    ]);
    exit;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!hash_equals($_SESSION['registration_csrf'], (string)($_POST['csrf'] ?? ''))) {
        $_SESSION['error'] = 'Session expired. Refresh the registration page and try again.';
        header('Location: register.php');
        exit;
    }

    $emp_id = trim($_POST['emp_id'] ?? '');
    $name = trim($_POST['name'] ?? '');
    $password = $_POST['password'] ?? '';
    $designation = trim($_POST['designation'] ?? '');
    $department = trim($_POST['department'] ?? '');
    $admin_secret = trim($_POST['admin_secret_key'] ?? '');

    // Server-side security check: require valid Super Admin secret key
    if (!valid_admin_registration_secret($pdo, $admin_secret)) {
        $_SESSION['error'] = "Super Admin registration denied: Valid Super Admin Secret Key is required to create a Super Admin account.";
        header("Location: register.php");
        exit;
    }

    if (empty($emp_id) || empty($name) || empty($password)) {
        $_SESSION['error'] = "Please fill in all required fields (Employee ID, Name, Password, and Secret Key).";
        header("Location: register.php");
        exit;
    }

    if ($policy_missing = inventory_password_policy_errors((string)$password)) {
        $_SESSION['error'] = 'Password needs: ' . implode(', ', $policy_missing) . '.';
        header("Location: register.php");
        exit;
    }

    // Check if employee ID is already registered as an admin
    $check_sql = "SELECT COUNT(*) FROM `admin` WHERE emp_id = :emp_id";
    $stmt = $pdo->prepare($check_sql);
    $stmt->execute([':emp_id' => $emp_id]);
    $emp_exists = (int)$stmt->fetchColumn();

    if ($emp_exists > 0) {
        $_SESSION['error'] = "Employee ID ($emp_id) already has an account.";
    } else {
        try {
            $pdo->beginTransaction();
            // 1. Ensure employee exists in employee_info for centralized records (assigned to Head Office)
            if (is_numeric($emp_id)) {
                $chk_emp = $pdo->prepare("SELECT designation, department FROM employee_info WHERE emp_id = ? FOR UPDATE");
                $chk_emp->execute([$emp_id]);
                if ($employee = $chk_emp->fetch(PDO::FETCH_ASSOC)) {
                    if ($designation === '') $designation = trim((string)$employee['designation']);
                    if ($department === '') $department = trim((string)$employee['department']);
                    $upd_emp = $pdo->prepare("UPDATE employee_info SET name = COALESCE(NULLIF(?, ''), name), designation = COALESCE(NULLIF(?, ''), designation), department = COALESCE(NULLIF(?, ''), department), company = 'HO' WHERE emp_id = ?");
                    $upd_emp->execute([$name, $designation, $department, $emp_id]);
                } else {
                    $ins_emp = $pdo->prepare("INSERT INTO employee_info (emp_id, name, designation, department, company) VALUES (?, ?, ?, ?, 'HO')");
                    $ins_emp->execute([$emp_id, $name, $designation, $department]);
                }
            }

            // 2. Insert into admin table (Super Admin account)
            $hashed_password = inventory_password_hash((string)$password);
            $ins_admin = $pdo->prepare("INSERT INTO admin (emp_id, name, password, role, factory_name, designation, department, module_permissions)
                VALUES (?, ?, ?, 'super_admin', 'HO', NULLIF(?, ''), NULLIF(?, ''), ?)");
            $ins_admin->execute([$emp_id, $name, $hashed_password, $designation, $department, INVENTORY_SUPER_ADMIN_MODULE_PERMISSIONS]);
            $pdo->commit();
            $_SESSION['success'] = "Super Admin account created successfully! Redirecting to Super Admin sign in...";
            header("Location: register.php?success=1");
            exit;
        } catch (PDOException $e) {
            if ($pdo->inTransaction()) $pdo->rollBack();
            $_SESSION['error'] = "Database Error during registration: " . $e->getMessage();
        }
    }

    header("Location: register.php");
    exit;
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width,initial-scale=1.0">
<title>Super Admin signup page — IT Asset Management | Purbani Group</title>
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
.right{flex:1;display:flex;flex-direction:column;align-items:center;justify-content:center;padding:24px 16px;background:var(--bg);position:relative;margin-left:45%}
.right::before{content:'';position:absolute;top:-100px;right:-100px;width:400px;height:400px;border-radius:50%;background:radial-gradient(circle,rgba(37,99,235,.04),transparent 70%);pointer-events:none}
.right::after{content:'';position:absolute;bottom:-80px;left:-80px;width:300px;height:300px;border-radius:50%;background:radial-gradient(circle,rgba(79,70,229,.03),transparent 70%);pointer-events:none}

/* Card */
.card-wrapper{width:100%;max-width:400px;position:relative;z-index:2}
.card-glass{background:var(--cd);border-radius:16px;padding:22px 24px 20px;box-shadow:0 4px 24px rgba(0,0,0,.04),0 1px 3px rgba(0,0,0,.02);border:1px solid rgba(226,232,240,.8);transition:box-shadow .25s ease}
.card-glass:hover{box-shadow:0 8px 32px rgba(0,0,0,.06),0 2px 6px rgba(0,0,0,.03)}

/* Header */
.card-header{text-align:center;margin-bottom:14px}
.card-logo-wrap{display:inline-flex;align-items:center;justify-content:center;padding:7px 14px;background:#fff;border-radius:12px;box-shadow:0 2px 8px rgba(0,0,0,.04),0 0 0 1px #E2E8F0;margin-bottom:8px}
.card-logo-wrap img{height:30px;width:auto;object-fit:contain}
.card-header h2{font-size:1.22rem;font-weight:800;color:var(--nv);letter-spacing:-.3px;margin-bottom:3px}
.card-header p{font-size:.73rem;color:var(--mu);margin:0}

/* Alerts */
.alert-box{background:rgba(239,68,68,.06);border:1px solid rgba(239,68,68,.15);border-radius:8px;color:#B91C1C;font-size:.74rem;font-weight:500;padding:7px 11px;margin-bottom:11px;display:flex;align-items:center;gap:6px}
.alert-success-box{background:rgba(16,185,129,.08);border:1px solid rgba(16,185,129,.2);border-radius:8px;color:#065F46;font-size:.74rem;font-weight:600;padding:7px 11px;margin-bottom:11px;display:flex;align-items:center;gap:6px}

/* Forms */
.form-group{margin-bottom:10px}
.form-group label{display:block;font-size:.7rem;font-weight:600;color:#1E293B;margin-bottom:3px}
.input-wrap{position:relative;display:flex;align-items:center}
.input-wrap .input-icon{position:absolute;left:11px;color:#94A3B8;font-size:.74rem;pointer-events:none;z-index:3}
.input-wrap .field{padding-left:32px;height:36px;font-size:.78rem;border:1.5px solid #E2E8F0;border-radius:8px;background:#FAFBFC;color:var(--nv);transition:all .2s;width:100%}
.input-wrap .field:focus{background:#fff;border-color:var(--p);box-shadow:0 0 0 3px rgba(37,99,235,.1);outline:none}
.input-wrap .field::placeholder{color:#94A3B8}
.input-wrap .toggle-pw{position:absolute;right:10px;background:none;border:none;color:#94A3B8;cursor:pointer;font-size:.78rem;padding:4px;z-index:3;transition:color .2s}
.input-wrap .toggle-pw:hover{color:var(--p)}
.form-row{display:grid;grid-template-columns:1fr 1fr;gap:10px}

/* Secret Key Box */
.secret-key-box{background:#f8fafc;border:1.5px solid #e2e8f0;border-radius:10px;padding:9px 12px;margin-bottom:12px;transition:all .2s ease}
.secret-key-box.verified{background:#f0fdf4;border-color:#86efac}

/* Buttons */
.btn-gradient{display:flex;align-items:center;justify-content:center;gap:7px;width:100%;height:38px;background:linear-gradient(135deg,var(--p),var(--ac));color:#fff;border:none;border-radius:8px;font-size:.8rem;font-weight:700;letter-spacing:.02em;cursor:pointer;transition:all .2s;box-shadow:0 3px 10px rgba(37,99,235,.22);margin-top:6px}
.btn-gradient:hover{transform:translateY(-1px);box-shadow:0 5px 15px rgba(37,99,235,.3)}
.btn-outlined{display:flex;align-items:center;justify-content:center;gap:6px;width:100%;padding:7px;margin-top:9px;border:1.5px solid #E2E8F0;border-radius:8px;color:#475569;font-size:.76rem;font-weight:600;text-decoration:none;transition:all .2s;background:transparent}
.btn-outlined:hover{background:#F8FAFC;border-color:#CBD5E1;color:var(--nv)}
.links-row{display:flex;justify-content:center;gap:18px;margin-top:10px;font-size:.75rem}
.links-row a{color:var(--mu);text-decoration:none;font-weight:500;transition:color .2s}
.links-row a:hover{color:var(--p)}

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
.form-row{grid-template-columns:1fr;gap:0}
}
</style>
<link rel="stylesheet" href="css/login_premium.css?v=20261028-4">
<link rel="stylesheet" href="css/register_premium.css?v=20261028-1">
<link rel="stylesheet" href="css/password_strength.css?v=20261122-1">
<style>
/* ── Only the right sign-up section scrolls; left photo stays fixed ── */
html, body {
  height: 100vh !important;
  max-height: 100vh !important;
  overflow: hidden !important;
  margin: 0 !important;
  padding: 0 !important;
}

.split {
  display: flex !important;
  width: 100% !important;
  height: 100vh !important;
  max-height: 100vh !important;
  overflow: hidden !important;
  border-radius: 0 !important;
  margin: 0 !important;
}

/* Left Photo stays stationary */
.login-photo-panel {
  flex: 0 0 50% !important;
  width: 50% !important;
  height: 100vh !important;
  max-height: 100vh !important;
  min-height: 100vh !important;
  position: relative !important;
  overflow: hidden !important;
}

.login-photo-panel img {
  position: absolute !important;
  inset: 0 !important;
  width: 100% !important;
  height: 100% !important;
  object-fit: cover !important;
  object-position: center !important;
}

/* Right Section: ONLY THIS SECTION SCROLLS */
.right {
  flex: 1 1 auto !important;
  width: 50% !important;
  height: 100vh !important;
  max-height: 100vh !important;
  overflow-y: auto !important;
  overflow-x: hidden !important;
  -webkit-overflow-scrolling: touch;
  display: flex !important;
  flex-direction: column !important;
  align-items: center !important;
  justify-content: flex-start !important;
  padding: 36px 28px !important;
  margin: 0 !important;
  background: #ffffff !important;
  position: relative !important;
}

/* Custom Sleek Scrollbar */
.right::-webkit-scrollbar {
  width: 8px;
}
.right::-webkit-scrollbar-track {
  background: #f8fafc;
}
.right::-webkit-scrollbar-thumb {
  background: #cbd5e1;
  border-radius: 6px;
  border: 2px solid #f8fafc;
}
.right::-webkit-scrollbar-thumb:hover {
  background: #94a3b8;
}
.right {
  scrollbar-width: thin;
  scrollbar-color: #cbd5e1 #f8fafc;
}

.card-wrapper {
  width: 100% !important;
  max-width: 420px !important;
  margin: auto 0 !important;
  padding-top: 16px !important;
  padding-bottom: 36px !important;
}

@media (max-width: 768px) {
  html, body {
    height: auto !important;
    max-height: none !important;
    overflow-y: auto !important;
  }
  .split {
    flex-direction: column !important;
    height: auto !important;
    max-height: none !important;
    overflow: visible !important;
  }
  .login-photo-panel {
    width: 100% !important;
    flex: none !important;
    height: 180px !important;
    max-height: 180px !important;
    min-height: 180px !important;
  }
  .right {
    width: 100% !important;
    height: auto !important;
    max-height: none !important;
    overflow-y: visible !important;
    padding: 24px 16px 40px !important;
  }
  .card-wrapper {
    margin: 0 !important;
    padding-top: 0 !important;
  }
}
</style>
</head>
<body class="register-premium-page">
<div class="split">
<aside class="login-photo-panel" aria-label="IT infrastructure">
<img src="img/server-room.png.png" alt="Server racks and an IT inventory dashboard">
</aside>
<div class="right">
<div class="card-wrapper">
<div class="card-glass">
<div class="card-header">
  <div class="card-logo-wrap">
    <img src="img/logo_purbani.png" alt="Purbani Group">
  </div>
  <div class="mb-2">
    <span class="badge rounded-pill bg-primary bg-opacity-10 text-primary border border-primary border-opacity-25 py-1 px-3" style="font-size: 0.68rem; font-weight: 700; letter-spacing: 0.04em;">
      <i class="fas fa-user-shield me-1"></i> MASTER ACCESS
    </span>
  </div>
  <h2>Super Admin signup page</h2>
  <p>Create another Super Admin account with full master privileges</p>
</div>

<?php if (!empty($_SESSION['success'])): ?>
<div class="alert-success-box"><i class="fas fa-circle-check"></i> <?php echo htmlspecialchars($_SESSION['success']); unset($_SESSION['success']); ?></div>
<?php endif; ?>
<?php if (!empty($_SESSION['error'])): ?>
<div class="alert-box"><i class="fas fa-circle-exclamation"></i> <?php echo htmlspecialchars($_SESSION['error']); unset($_SESSION['error']); ?></div>
<?php endif; ?>

<form action="register.php" method="POST" id="registerForm">
<input type="hidden" name="csrf" id="registrationCsrf" value="<?= htmlspecialchars($_SESSION['registration_csrf'], ENT_QUOTES) ?>">

<!-- Super Admin Authorization Secret Key -->
<div class="secret-key-box" id="secretKeyBox">
  <div class="form-group mb-1">
    <label for="admin_secret_key" class="d-flex justify-content-between align-items-center">
      <span><i class="fas fa-key text-primary me-1"></i> Admin Secret Key <span class="text-danger">*</span></span>
      <span class="badge bg-secondary bg-opacity-10 text-secondary" id="secretStatusBadge" style="font-size: 0.65rem; font-weight: 600;">Authorization Required</span>
    </label>
    <div class="input-wrap">
      <span class="input-icon"><i class="fas fa-lock"></i></span>
      <input type="password" class="field" id="admin_secret_key" name="admin_secret_key" placeholder="Enter Super Admin Secret Key" autocomplete="current-password" required>
      <button type="button" class="toggle-pw" onclick="toggleSecretKey()" aria-label="Toggle secret key"><i class="far fa-eye" id="ski"></i></button>
    </div>
  </div>
  <div class="d-flex align-items-center justify-content-between mt-1">
    <small class="text-muted" style="font-size: 0.69rem;"><i class="fas fa-shield-alt me-1"></i> Master key authorizing new Super Admin.</small>
    <button type="button" class="btn btn-link p-0 text-decoration-none" id="btnVerifySecret" onclick="verifyAdminSecretInline()" style="font-size: 0.7rem; font-weight: 600; color: var(--p);">Verify Key</button>
  </div>
  <div class="alert alert-danger d-none py-1 px-2 mt-1 mb-0" id="secretInlineError" style="font-size: 0.72rem; border-radius: 6px;"></div>
  <div class="alert alert-success d-none py-1 px-2 mt-1 mb-0" id="secretInlineSuccess" style="font-size: 0.72rem; border-radius: 6px;"></div>
</div>

<div class="form-group">
<label for="emp_id">Employee ID <span class="text-danger">*</span></label>
<div class="input-wrap"><span class="input-icon"><i class="fas fa-id-badge"></i></span><input type="number" class="field" id="emp_id" name="emp_id" placeholder="Enter Super Admin employee ID" required></div>
</div>

<div class="form-group">
<label for="name">Full Name <span class="text-danger">*</span></label>
<div class="input-wrap"><span class="input-icon"><i class="fas fa-user"></i></span><input type="text" class="field" id="name" name="name" placeholder="Enter full name" required></div>
</div>

<div class="form-row">
<div class="form-group">
<label for="designation">Designation</label>
<div class="input-wrap"><span class="input-icon"><i class="fas fa-briefcase"></i></span><input type="text" class="field" id="designation" name="designation" placeholder="e.g. IT Manager"></div>
</div>
<div class="form-group">
<label for="department">Department</label>
<div class="input-wrap"><span class="input-icon"><i class="fas fa-building"></i></span><input type="text" class="field" id="department" name="department" placeholder="e.g. IT"></div>
</div>
</div>

<div class="form-group">
<label for="password">Password <span class="text-danger">*</span></label>
<div class="input-wrap"><span class="input-icon"><i class="fas fa-lock"></i></span><input type="password" class="field" id="password" name="password" placeholder="Upper, lower, number & special char" autocomplete="new-password" required data-password-policy><button type="button" class="toggle-pw" onclick="togglePassword()" aria-label="Toggle password"><i class="far fa-eye" id="pwi"></i></button></div>
</div>

<button type="submit" class="btn-gradient" id="submitBtn"><i class="fas fa-shield-halved"></i> Create Super Admin Account</button>
</form>

<a href="super_admin_login.php" class="btn-outlined"><i class="fas fa-lock"></i> Super Admin Sign In</a>
<div class="links-row"><a href="index.php"><i class="fas fa-arrow-left me-1"></i> Return to Homepage</a></div>
</div>
</div>
</div>
</div>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0-alpha3/dist/js/bootstrap.bundle.min.js"></script>
<script src="https://code.jquery.com/jquery-3.6.0.min.js"></script>
<script src="js/employee_autofill.js?v=<?= filemtime(__DIR__ . '/js/employee_autofill.js') ?>"></script>
<script>
function togglePassword(){
  var p = document.getElementById('password');
  var i = document.getElementById('pwi');
  if(p.type === 'password'){ p.type = 'text'; i.className = 'far fa-eye-slash'; }
  else { p.type = 'password'; i.className = 'far fa-eye'; }
}

function toggleSecretKey(){
  var s = document.getElementById('admin_secret_key');
  var i = document.getElementById('ski');
  if(s.type === 'password'){ s.type = 'text'; i.className = 'far fa-eye-slash'; }
  else { s.type = 'password'; i.className = 'far fa-eye'; }
}

async function verifyAdminSecretInline(){
  var keyInput = document.getElementById('admin_secret_key');
  var val = (keyInput.value || '').trim();
  var errEl = document.getElementById('secretInlineError');
  var succEl = document.getElementById('secretInlineSuccess');
  var badge = document.getElementById('secretStatusBadge');
  var box = document.getElementById('secretKeyBox');
  var btn = document.getElementById('btnVerifySecret');

  errEl.classList.add('d-none');
  succEl.classList.add('d-none');

  if(!val){
    errEl.textContent = 'Please enter the Super Admin secret key first.';
    errEl.classList.remove('d-none');
    keyInput.focus();
    return;
  }

  btn.disabled = true;
  btn.textContent = 'Checking...';

  try {
    var body = new FormData();
    body.append('action', 'verify_admin_secret');
    body.append('csrf', document.getElementById('registrationCsrf').value);
    body.append('admin_secret_key', val);

    var res = await fetch('register.php', {
      method: 'POST',
      headers: { 'Accept': 'application/json' },
      body: body
    });
    var data = await res.json();

    if(res.ok && data.success){
      box.classList.add('verified');
      badge.className = 'badge bg-success bg-opacity-10 text-success';
      badge.innerHTML = '<i class="fas fa-check-circle me-1"></i> Verified';
      succEl.textContent = data.message || 'Key verified! You can now create this Super Admin account.';
      succEl.classList.remove('d-none');
    } else {
      box.classList.remove('verified');
      badge.className = 'badge bg-danger bg-opacity-10 text-danger';
      badge.innerHTML = '<i class="fas fa-times-circle me-1"></i> Invalid Key';
      errEl.textContent = data.message || 'Invalid Super Admin secret key. Access denied.';
      errEl.classList.remove('d-none');
    }
  } catch(e) {
    errEl.textContent = 'Network or server error during verification.';
    errEl.classList.remove('d-none');
  } finally {
    btn.disabled = false;
    btn.textContent = 'Verify Key';
  }
}

document.addEventListener("DOMContentLoaded", function(){
  var keyInput = document.getElementById('admin_secret_key');
  if(keyInput){
    keyInput.addEventListener('keydown', function(e){
      if(e.key === 'Enter'){
        e.preventDefault();
        verifyAdminSecretInline();
      }
    });
  }

  <?php if(isset($_GET['success'])): ?>
  setTimeout(function(){ window.location.href = 'super_admin_login.php'; }, 2000);
  <?php endif; ?>
});
</script>
<script src="js/password_strength.js?v=20261122-1"></script>
</body>
</html>
