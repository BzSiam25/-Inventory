<?php
session_start();
include('config.php');

require_once __DIR__.'/admin_registration_helper.php';
if(empty($_SESSION['registration_csrf']))$_SESSION['registration_csrf']=bin2hex(random_bytes(32));
// Verification and final registration use the same configured server-side key.
if(($_SERVER['REQUEST_METHOD']??'GET')==='POST'&&($_POST['action']??'')==='verify_admin_secret'){
    header('Content-Type: application/json');header('Cache-Control: no-store');
    if(!hash_equals($_SESSION['registration_csrf'],(string)($_POST['csrf']??''))){http_response_code(403);echo json_encode(['success'=>false,'message'=>'Session expired. Refresh this page and try again.']);exit;}
    $attempts=$_SESSION['registration_key_attempts']??['start'=>time(),'count'=>0];
    if(time()-$attempts['start']>60)$attempts=['start'=>time(),'count'=>0];
    if($attempts['count']>=10){http_response_code(429);echo json_encode(['success'=>false,'message'=>'Too many attempts. Wait one minute and try again.']);exit;}
    try{$valid=valid_admin_registration_secret($pdo,(string)($_POST['admin_secret_key']??''));}catch(Throwable $e){http_response_code(503);echo json_encode(['success'=>false,'message'=>'Verification is temporarily unavailable. Please try again.']);exit;}
    $attempts['count']=$valid?0:$attempts['count']+1;$_SESSION['registration_key_attempts']=$attempts;
    if(!$valid)http_response_code(422);echo json_encode(['success'=>$valid,'message'=>$valid?'Administrator registration unlocked.':'Invalid secret key. Access denied.']);exit;
}

$success_message = $error_message = "";

if ($_SERVER['REQUEST_METHOD'] == 'POST') {
    if(!hash_equals($_SESSION['registration_csrf'],(string)($_POST['csrf']??''))){$_SESSION['error']='Session expired. Refresh the registration page and try again.';header('Location: register.php');exit;}
    $emp_id = trim($_POST['emp_id'] ?? '');
    $name = trim($_POST['name'] ?? '');
    $password = $_POST['password'] ?? '';
    $factory_name = isset($_POST['factory_name']) ? $_POST['factory_name'] : null;
    $designation = isset($_POST['designation']) ? trim($_POST['designation']) : '';
    $department = isset($_POST['department']) ? trim($_POST['department']) : '';

    $is_admin = !empty($_POST['is_admin']) ? true : false;
    if(!$is_admin){http_response_code(403);exit('Company accounts are created by your Company Admin. Please contact your administrator.');}
    $admin_secret = trim($_POST['admin_secret_key'] ?? '');

    // Server-side security check for admin creation
    if ($is_admin) {
        $is_valid_secret=valid_admin_registration_secret($pdo,$admin_secret);
        if (!$is_valid_secret) {
            $_SESSION['error'] = "Admin registration denied: Valid Secret Password is required to create an Admin account.";
            header("Location: register.php");
            exit;
        }
    }
    if ($policy_missing = inventory_password_policy_errors((string)$password)) {
        $_SESSION['error'] = 'Password needs: ' . implode(', ', $policy_missing) . '.';
        header("Location: register.php");
        exit;
    }

    $data = [
        'emp_id' => $emp_id,
        'name' => $name,
        'password' => inventory_password_hash((string)$password),
        'factory_name' => $is_admin ? 'HO' : $factory_name,
        'designation' => $designation,
        'department' => $department
    ];

    $table = $is_admin ? 'admin' : 'users';

    $check_sql = "SELECT COUNT(*) FROM `$table` WHERE emp_id = :emp_id";
    $stmt = $pdo->prepare($check_sql);
    $stmt->execute([':emp_id' => $data['emp_id']]);
    $emp_exists = $stmt->fetchColumn();

    if ($emp_exists > 0) {
        $_SESSION['error'] = "Employee ID ($emp_id) is already registered" . ($is_admin ? " as an Admin." : ".");
    } else {
        // 1. Ensure employee exists in employee_info to satisfy foreign key constraints
        if (is_numeric($emp_id)) {
            try {
                $chk_emp = $pdo->prepare("SELECT emp_id FROM employee_info WHERE emp_id = ?");
                $chk_emp->execute([$emp_id]);
                if ($chk_emp->fetch()) {
                    $upd_emp = $pdo->prepare("UPDATE employee_info SET name = COALESCE(NULLIF(?, ''), name), designation = COALESCE(NULLIF(?, ''), designation), department = COALESCE(NULLIF(?, ''), department), company = COALESCE(NULLIF(?, ''), company) WHERE emp_id = ?");
                    $upd_emp->execute([$name, $designation, $department, ($is_admin ? 'HO' : $factory_name), $emp_id]);
                } else {
                    $ins_emp = $pdo->prepare("INSERT INTO employee_info (emp_id, name, designation, department, company) VALUES (?, ?, ?, ?, ?)");
                    $ins_emp->execute([$emp_id, $name, $designation, $department, ($is_admin ? 'HO' : $factory_name)]);
                }
            } catch (Exception $e) {}
        }

        // 2. Fetch valid columns for the target table
        try {
            $col_stmt = $pdo->query("DESCRIBE `$table`");
            $valid_columns = $col_stmt->fetchAll(PDO::FETCH_COLUMN);

            $insert_data = [];
            foreach ($data as $key => $value) {
                if (in_array($key, $valid_columns)) {
                    $insert_data[$key] = $value;
                }
            }

            $columns = implode(', ', array_keys($insert_data));
            $placeholders = implode(', ', array_map(function($key) { return ":$key"; }, array_keys($insert_data)));

            $sql = "INSERT INTO `$table` ($columns) VALUES ($placeholders)";
            $stmt = $pdo->prepare($sql);

            if ($stmt->execute($insert_data)) {
                $_SESSION['success'] = ($is_admin ? "Admin" : "User") . " account created successfully! Redirecting to sign in...";
                header("Location: register.php?success=1");
                exit;
            } else {
                $_SESSION['error'] = "Error: Could not register the " . ($is_admin ? "admin." : "user.");
            }
        } catch (PDOException $e) {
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
<title>Create Account â€” IT Asset Management | Purbani Group</title>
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
.card-wrapper{width:100%;max-width:380px;position:relative;z-index:2}
.card-glass{background:var(--cd);border-radius:16px;padding:22px 24px 20px;box-shadow:0 4px 24px rgba(0,0,0,.04),0 1px 3px rgba(0,0,0,.02);border:1px solid rgba(226,232,240,.8);transition:box-shadow .25s ease}
.card-glass:hover{box-shadow:0 8px 32px rgba(0,0,0,.06),0 2px 6px rgba(0,0,0,.03)}

/* Header */
.card-header{text-align:center;margin-bottom:14px}
.card-logo-wrap{display:inline-flex;align-items:center;justify-content:center;padding:7px 14px;background:#fff;border-radius:12px;box-shadow:0 2px 8px rgba(0,0,0,.04),0 0 0 1px #E2E8F0;margin-bottom:8px}
.card-logo-wrap img{height:30px;width:auto;object-fit:contain}
.card-header h2{font-size:1.15rem;font-weight:800;color:var(--nv);letter-spacing:-.3px;margin-bottom:2px}
.card-header p{font-size:.73rem;color:var(--mu);margin:0}

/* Alerts */
.alert-box{background:rgba(239,68,68,.06);border:1px solid rgba(239,68,68,.15);border-radius:8px;color:#B91C1C;font-size:.74rem;font-weight:500;padding:6px 10px;margin-bottom:11px;display:flex;align-items:center;gap:6px}
.alert-success-box{background:rgba(16,185,129,.08);border:1px solid rgba(16,185,129,.2);border-radius:8px;color:#065F46;font-size:.74rem;font-weight:600;padding:6px 10px;margin-bottom:11px;display:flex;align-items:center;gap:6px}

/* Forms */
.form-group{margin-bottom:10px}
.form-group label{display:block;font-size:.7rem;font-weight:600;color:#1E293B;margin-bottom:3px}
.input-wrap{position:relative;display:flex;align-items:center}
.input-wrap .input-icon{position:absolute;left:11px;color:#94A3B8;font-size:.74rem;pointer-events:none;z-index:3}
.input-wrap .field,.input-wrap .select-field{padding-left:32px;height:36px;font-size:.78rem;border:1.5px solid #E2E8F0;border-radius:8px;background:#FAFBFC;color:var(--nv);transition:all .2s;width:100%}
.input-wrap .field:focus,.input-wrap .select-field:focus{background:#fff;border-color:var(--p);box-shadow:0 0 0 3px rgba(37,99,235,.1);outline:none}
.input-wrap .field::placeholder{color:#94A3B8}
.input-wrap .select-field{padding-right:32px;appearance:none;background-image:url("data:image/svg+xml,%3Csvg xmlns='http://www.w3.org/2000/svg' width='12' height='12' viewBox='0 0 12 12'%3E%3Cpath fill='%2394A3B8' d='M6 8L1 3h10z'/%3E%3C/svg%3E");background-repeat:no-repeat;background-position:right 12px center}
.input-wrap .toggle-pw{position:absolute;right:10px;background:none;border:none;color:#94A3B8;cursor:pointer;font-size:.78rem;padding:4px;z-index:3;transition:color .2s}
.input-wrap .toggle-pw:hover{color:var(--p)}
.form-row{display:grid;grid-template-columns:1fr 1fr;gap:10px}

/* Admin Toggle Box */
.admin-toggle-box{background:#F8FAFC;border:1.5px solid #E2E8F0;border-radius:10px;padding:8px 12px;margin-bottom:11px;display:flex;align-items:center;justify-content:space-between;transition:all .2s ease}
.admin-toggle-box.verified{background:rgba(37,99,235,.05);border-color:rgba(37,99,235,.3)}
.admin-toggle-left{display:flex;align-items:center;gap:8px}
.admin-toggle-left i{font-size:.85rem;color:var(--p)}
.admin-toggle-left span{font-size:.76rem;font-weight:700;color:#1E293B}
.admin-badge{font-size:.65rem;font-weight:700;background:#10B981;color:#fff;padding:2px 6px;border-radius:6px;display:none}

/* Buttons */
.btn-gradient{display:flex;align-items:center;justify-content:center;gap:7px;width:100%;height:37px;background:linear-gradient(135deg,var(--p),var(--ac));color:#fff;border:none;border-radius:8px;font-size:.8rem;font-weight:700;letter-spacing:.02em;cursor:pointer;transition:all .2s;box-shadow:0 3px 10px rgba(37,99,235,.22);margin-top:4px}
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
.left{position:relative;width:100%;height:260px;border-radius:0 0 24px 24px}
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
  <h2>Create Account</h2>
  <p>Purbani Group Â· Asset Management</p>
</div>

<?php if(!empty($_SESSION['success'])): ?>
<div class="alert-success-box"><i class="fas fa-circle-check"></i> <?php echo htmlspecialchars($_SESSION['success']); unset($_SESSION['success']);?></div>
<?php endif;?>
<?php if(!empty($_SESSION['error'])): ?>
<div class="alert-box"><i class="fas fa-circle-exclamation"></i> <?php echo htmlspecialchars($_SESSION['error']); unset($_SESSION['error']);?></div>
<?php endif;?>

<form action="register.php" method="POST" id="registerForm">
<input type="hidden" name="csrf" id="registrationCsrf" value="<?=htmlspecialchars($_SESSION['registration_csrf'],ENT_QUOTES)?>">
<input type="hidden" name="admin_secret_key" id="admin_secret_key" value="">

<!-- Admin Authorization Toggle -->
<div class="admin-toggle-box" id="adminToggleBox">
  <div class="admin-toggle-left">
    <i class="fas fa-user-shield"></i>
    <span>Register as Administrator</span>
    <span class="admin-badge" id="adminVerifiedBadge"><i class="fas fa-check"></i> Verified</span>
  </div>
  <div class="form-check form-switch m-0">
    <input class="form-check-input" type="checkbox" role="switch" name="is_admin" id="is_admin" style="cursor:pointer;width:32px;height:18px">
  </div>
</div>

<div class="form-group">
<label for="emp_id">Employee ID</label>
<div class="input-wrap"><span class="input-icon"><i class="fas fa-id-badge"></i></span><input type="number" class="field" id="emp_id" name="emp_id" placeholder="Enter your employee ID" required></div>
</div>

<div class="form-group">
<label for="name">Full Name</label>
<div class="input-wrap"><span class="input-icon"><i class="fas fa-user"></i></span><input type="text" class="field" id="name" name="name" placeholder="Enter your full name" required></div>
</div>

<div class="form-row">
<div class="form-group">
<label for="designation">Designation</label>
<div class="input-wrap"><span class="input-icon"><i class="fas fa-briefcase"></i></span><input type="text" class="field" id="designation" name="designation" placeholder="Designation"></div>
</div>
<div class="form-group">
<label for="department">Department</label>
<div class="input-wrap"><span class="input-icon"><i class="fas fa-building"></i></span><input type="text" class="field" id="department" name="department" placeholder="Department"></div>
</div>
</div>

<div class="form-group">
<label for="password">Password</label>
<div class="input-wrap"><span class="input-icon"><i class="fas fa-lock"></i></span><input type="password" class="field" id="password" name="password" placeholder="Upper, lower, number & special character" autocomplete="new-password" required data-password-policy><button type="button" class="toggle-pw" onclick="tp()" aria-label="Toggle password"><i class="far fa-eye" id="pwi"></i></button></div>
</div>

<div class="form-group" id="factory-select">
<label for="factory_name">Company / Factory</label>
<div class="input-wrap"><span class="input-icon"><i class="fas fa-building"></i></span><select class="select-field" id="factory_name" name="factory_name" required><option value="" disabled selected>Select Company</option><option value="HO">HO</option><option value="STML">STML</option><option value="KSML">KSML</option><option value="KTL">KTL</option><option value="PFL">PFL</option><option value="PYDL">PYDL</option><option value="PRSL">PRSL</option><option value="PSSL">PSSL</option><option value="PFS">PFS</option></select></div>
</div>

<button type="submit" class="btn-gradient" id="submitBtn"><i class="fas fa-user-plus"></i> Register Account</button>
</form>

<a href="index.php" class="btn-outlined"><i class="fas fa-arrow-left"></i> Return to Homepage</a>
<div class="links-row"><a href="super_admin_login.php">Already have an account? Sign In</a></div>
</div>
</div>
</div>
</div>

<!-- Admin Secret Password Modal -->
<div class="modal fade" id="adminSecretModal" tabindex="-1" aria-hidden="true" data-bs-backdrop="static">
  <div class="modal-dialog modal-dialog-centered">
    <div class="modal-content" style="border-radius:16px;border:none;padding:4px">
      <div class="modal-header" style="border-bottom:1px solid #E2E8F0;padding:16px 20px">
        <h5 class="modal-title" style="font-weight:700;font-size:1rem;color:#0F172A">
          <i class="fas fa-shield-halved text-primary me-2"></i>Admin Security Authorization
        </h5>
        <button type="button" class="btn-close" onclick="cancelAdminModal()"></button>
      </div>
      <div class="modal-body" style="padding:20px">
        <p style="font-size:0.8rem;color:#64748B;margin-bottom:14px">
          Creating an <strong>Administrator</strong> account requires secret authorization. Please enter the master Admin Secret Key:
        </p>
        <div class="input-wrap mb-2">
          <span class="input-icon"><i class="fas fa-key"></i></span>
          <input type="password" class="field" id="adminSecretInput" placeholder="Enter Admin Secret Key" style="height:38px;padding-left:36px;border-radius:8px;border:1.5px solid #CBD5E1;width:100%;font-size:0.82rem">
        </div>
        <div class="alert alert-danger d-none py-1 px-2 mb-2" id="secretModalError" style="font-size:0.75rem;border-radius:6px">
          <i class="fas fa-circle-exclamation me-1"></i> Invalid secret key. Access denied.
        </div>
        <div class="d-flex gap-2 mt-3">
          <button type="button" class="btn btn-light w-50" onclick="cancelAdminModal()" style="font-size:0.8rem;font-weight:600;border-radius:8px;border:1px solid #E2E8F0">Cancel</button>
          <button type="button" class="btn btn-primary w-50" id="verifyAdminSecretBtn" onclick="verifyAdminSecret()" style="font-size:0.8rem;font-weight:600;border-radius:8px;background:#2563EB">Verify &amp; Unlock</button>
        </div>
      </div>
    </div>
  </div>
</div>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0-alpha3/dist/js/bootstrap.bundle.min.js"></script>
<script src="https://code.jquery.com/jquery-3.6.0.min.js"></script>
<script src="js/employee_autofill.js?v=<?= filemtime(__DIR__ . '/js/employee_autofill.js') ?>"></script>
<script>
function tp(){var p=document.getElementById('password');var i=document.getElementById('pwi');if(p.type==='password'){p.type='text';i.className='far fa-eye-slash'}else{p.type='password';i.className='far fa-eye'}}

var adminModalInstance = null;
var isAdminVerified = false;

document.addEventListener("DOMContentLoaded", function(){
  var modalEl = document.getElementById('adminSecretModal');
  if(modalEl && window.bootstrap){
    adminModalInstance = new bootstrap.Modal(modalEl);
  }

  var adminToggle = document.getElementById('is_admin');
  var factoryGroup = document.getElementById('factory-select');
  var factorySelect = document.getElementById('factory_name');
  var secretInput = document.getElementById('adminSecretInput');

  if(adminToggle){
    adminToggle.addEventListener('change', function(){
      if(this.checked){
        if(!isAdminVerified){
          // Show verification popup
          if(secretInput) secretInput.value = '';
          var errEl = document.getElementById('secretModalError');
          if(errEl) errEl.classList.add('d-none');
          if(adminModalInstance) adminModalInstance.show();
          setTimeout(function(){ if(secretInput) secretInput.focus(); }, 300);
        } else {
          enableAdminState();
        }
      } else {
        disableAdminState();
      }
    });
  }

  // Handle Enter key inside secret password popup
  if(secretInput){
    secretInput.addEventListener('keydown', function(e){
      if(e.key === 'Enter'){
        e.preventDefault();
        verifyAdminSecret();
      }
    });
  }

  // Redirect after success
  <?php if(isset($_GET['success'])): ?>
  setTimeout(function(){ window.location.href = 'super_admin_login.php'; }, 2000);
  <?php endif; ?>
});

var adminVerificationAttempt=0;
async function verifyAdminSecret(){
  var val=document.getElementById('adminSecretInput').value.trim(),errEl=document.getElementById('secretModalError'),button=document.getElementById('verifyAdminSecretBtn');
  if(!val){errEl.textContent='Enter the registration secret key.';errEl.classList.remove('d-none');return;}
  var attempt=++adminVerificationAttempt;if(button){button.disabled=true;button.textContent='Verifying...';}errEl.classList.add('d-none');
  try{
    var body=new FormData();body.append('action','verify_admin_secret');body.append('csrf',document.getElementById('registrationCsrf').value);body.append('admin_secret_key',val);
    var response=await fetch('register.php',{method:'POST',headers:{'Accept':'application/json'},body:body});var result=await response.json();
    if(attempt!==adminVerificationAttempt||!document.getElementById('is_admin').checked)return;
    if(response.ok&&result.success){isAdminVerified=true;document.getElementById('admin_secret_key').value=val;errEl.classList.add('d-none');if(adminModalInstance)adminModalInstance.hide();enableAdminState();}
    else{isAdminVerified=false;document.getElementById('admin_secret_key').value='';errEl.textContent=result.message||'Invalid secret key. Access denied.';errEl.classList.remove('d-none');}
  }catch(error){errEl.textContent='Could not verify the key. Check the connection and try again.';errEl.classList.remove('d-none');}
  finally{if(button){button.disabled=false;button.textContent='Verify & Unlock';}}
}

function cancelAdminModal(){
  adminVerificationAttempt++;
  var adminToggle = document.getElementById('is_admin');
  if(adminToggle) adminToggle.checked = false;
  isAdminVerified = false;
  document.getElementById('admin_secret_key').value = '';
  if(adminModalInstance) adminModalInstance.hide();
  disableAdminState();
}

function enableAdminState(){
  var toggleBox = document.getElementById('adminToggleBox');
  var badge = document.getElementById('adminVerifiedBadge');
  var factoryGroup = document.getElementById('factory-select');
  var factorySelect = document.getElementById('factory_name');

  if(toggleBox) toggleBox.classList.add('verified');
  if(badge) badge.style.display = 'inline-block';
  if(factoryGroup) factoryGroup.style.display = 'none';
  if(factorySelect) factorySelect.removeAttribute('required');
}

function disableAdminState(){
  var toggleBox = document.getElementById('adminToggleBox');
  var badge = document.getElementById('adminVerifiedBadge');
  var factoryGroup = document.getElementById('factory-select');
  var factorySelect = document.getElementById('factory_name');
  var secretKeyHidden = document.getElementById('admin_secret_key');

  if(toggleBox) toggleBox.classList.remove('verified');
  if(badge) badge.style.display = 'none';
  if(factoryGroup) factoryGroup.style.display = 'block';
  if(factorySelect) factorySelect.setAttribute('required', 'required');
  if(secretKeyHidden) secretKeyHidden.value = '';
  isAdminVerified = false;
}
</script>
<script src="js/password_strength.js?v=20261122-1"></script>
</body>
</html>
