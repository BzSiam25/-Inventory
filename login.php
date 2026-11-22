<?php
session_start();
include('config.php');
require_once __DIR__ . '/login_database_helper.php';
$error='';
if($_SERVER["REQUEST_METHOD"]=="POST"){
$reconnectLoginDatabase = function () use ($host, $port, $db_name, $username, $password, $pdo_options) {
    return new CentralizedPDOWrapper("mysql:host=$host;port=$port;dbname=$db_name", $username, $password, $pdo_options);
};
$loginRead = function (string $sql, array $params) use (&$pdo, $reconnectLoginDatabase) {
    return login_database_read_all($pdo, $sql, $params, $reconnectLoginDatabase);
};
try {
$role=isset($_POST['login_role'])?$_POST['login_role']:(isset($_POST['role'])?$_POST['role']:'user');
$eid=isset($_POST['emp_id'])?$_POST['emp_id']:(isset($_POST['employee_id'])?$_POST['employee_id']:'');
$pwd=$_POST['password']??'';
$cmp=isset($_POST['factory_name'])?$_POST['factory_name']:(isset($_POST['company_name'])?$_POST['company_name']:'');
if($role==='admin'){
    $admin_row = inventory_password_match($pdo, 'admin', "SELECT * FROM admin WHERE emp_id=?", [$eid], $pwd, $loginRead);
    if($admin_row){
        session_regenerate_id(true);$_SESSION=['auth_source'=>'admin','logged_in'=>1,'emp_id'=>$eid,'is_admin'=>1,'is_super_admin'=>1,'user_id'=>'admin','role'=>'super_admin','branch'=>'HO','factory_name'=>'HO','name'=>$admin_row['name']??'Admin User'];
        try {
            $ip = $_SERVER['REMOTE_ADDR'] ?? '127.0.0.1';
            $ua = substr($_SERVER['HTTP_USER_AGENT'] ?? '', 0, 250);
            $log_stmt = $pdo->prepare("INSERT INTO user_logs (emp_id, user_name, role, company_code, action_type, description, ip_address, user_agent) VALUES (?, ?, 'Super Admin', 'HO', 'Login', 'Super Admin signed in to system', ?, ?)");
            $log_stmt->execute([$eid, $admin_row['name'] ?? 'Admin User', $ip, $ua]);
        } catch (Exception $e) {}
        header("Location: dashboard.php");exit();
    } else {
        // Allow company admin with role='admin' in users table to also sign in via admin tab
        $ca_row = inventory_password_match($pdo, 'users', "SELECT * FROM users WHERE emp_id=? AND role='admin'", [$eid], $pwd, $loginRead);
        if($ca_row){
            $cmp_ca = $ca_row['factory_name'] ?? 'HO';
            session_regenerate_id(true);$_SESSION=['auth_source'=>'users','logged_in'=>1,'emp_id'=>$eid,'is_admin'=>1,'is_super_admin'=>0,'factory_name'=>$cmp_ca,'user_id'=>$eid,'role'=>'admin','branch'=>$cmp_ca,'name'=>$ca_row['name']??'Company Admin'];
            try {
                $ip = $_SERVER['REMOTE_ADDR'] ?? '127.0.0.1';
                $ua = substr($_SERVER['HTTP_USER_AGENT'] ?? '', 0, 250);
                $log_stmt = $pdo->prepare("INSERT INTO user_logs (emp_id, user_name, role, company_code, action_type, description, ip_address, user_agent) VALUES (?, ?, 'Company Admin', ?, 'Login', CONCAT('Company Admin signed in to ', ?), ?, ?)");
                $log_stmt->execute([$eid, $ca_row['name'] ?? 'Company Admin', $cmp_ca, $cmp_ca, $ip, $ua]);
            } catch (Exception $e) {}
            header("Location: dashboard.php");exit();
        }
        $error="Invalid Admin Credentials.";
    }
}else{
    $user_row = inventory_password_match($pdo, 'users', "SELECT * FROM users WHERE emp_id=? AND factory_name=?", [$eid, $cmp], $pwd, $loginRead);
    if($user_row){
        $user_role = (isset($user_row['role']) && $user_row['role'] === 'admin') ? 'admin' : 'moderator';
        $is_ca = ($user_role === 'admin') ? 1 : 0;
        session_regenerate_id(true);$_SESSION=['auth_source'=>'users','logged_in'=>1,'emp_id'=>$eid,'is_admin'=>$is_ca,'is_super_admin'=>0,'factory_name'=>$cmp,'user_id'=>$eid,'role'=>$user_role,'branch'=>$cmp,'name'=>$user_row['name']??'Company User'];
        try {
            $ip = $_SERVER['REMOTE_ADDR'] ?? '127.0.0.1';
            $ua = substr($_SERVER['HTTP_USER_AGENT'] ?? '', 0, 250);
            $role_title = ($user_role === 'admin') ? 'Company Admin' : 'Company Moderator';
            $action_desc = ($user_role === 'admin') ? "Company Admin signed in to {$cmp}" : "Moderator signed in to {$cmp}";
            $log_stmt = $pdo->prepare("INSERT INTO user_logs (emp_id, user_name, role, company_code, action_type, description, ip_address, user_agent) VALUES (?, ?, ?, ?, 'Login', ?, ?, ?)");
            $log_stmt->execute([$eid, $user_row['name'] ?? 'Company User', $role_title, $cmp, $action_desc, $ip, $ua]);
        } catch (Exception $e) {}
        header("Location: dashboard.php");exit();
    }
    else $error="Invalid User Credentials or Company.";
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
<title>Sign In — IT Asset Management | Purbani Group</title>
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

/* Sign In Card */
.card-wrapper{width:100%;max-width:350px;position:relative;z-index:2}
.card-glass{background:var(--cd);border-radius:16px;padding:22px 24px 20px;box-shadow:0 4px 24px rgba(0,0,0,.04),0 1px 3px rgba(0,0,0,.02);border:1px solid rgba(226,232,240,.8);transition:box-shadow .25s ease}
.card-glass:hover{box-shadow:0 8px 32px rgba(0,0,0,.06),0 2px 6px rgba(0,0,0,.03)}

/* Card Header & Purbani Brand */
.card-header{text-align:center;margin-bottom:14px}
.card-logo-wrap{display:inline-flex;align-items:center;justify-content:center;padding:7px 14px;background:#fff;border-radius:12px;box-shadow:0 2px 8px rgba(0,0,0,.04),0 0 0 1px #E2E8F0;margin-bottom:8px}
.card-logo-wrap img{height:32px;width:auto;object-fit:contain}
.card-header h2{font-size:1.15rem;font-weight:800;color:var(--nv);letter-spacing:-.3px;margin-bottom:2px}
.card-header p{font-size:.73rem;color:var(--mu);margin:0}

/* Role Segmented Switch */
.segmented{display:flex;background:#F1F5F9;border-radius:8px;padding:2.5px;margin-bottom:13px}
.segmented .seg-option{flex:1;text-align:center;padding:5.5px 0;border-radius:6px;cursor:pointer;font-size:.76rem;font-weight:600;color:var(--mu);transition:all .2s;border:none;background:none}
.segmented .seg-option.active{color:#fff;background:var(--p);box-shadow:0 2px 8px rgba(37,99,235,.2)}
.sr-only{display:none}

/* Form Group & Inputs */
.alert-box{background:rgba(239,68,68,.06);border:1px solid rgba(239,68,68,.15);border-radius:8px;color:#B91C1C;font-size:.74rem;font-weight:500;padding:6px 10px;margin-bottom:11px;display:flex;align-items:center;gap:6px}
.alert-box i{font-size:.72rem}
.form-group{margin-bottom:11px}
.form-group label{display:block;font-size:.7rem;font-weight:600;color:#1E293B;margin-bottom:4px}
.input-wrap{position:relative;display:flex;align-items:center}
.input-wrap .input-icon{position:absolute;left:11px;color:#94A3B8;font-size:.74rem;pointer-events:none;z-index:3}
.input-wrap .field,.input-wrap .select-field{padding-left:32px;height:36px;font-size:.78rem;border:1.5px solid #E2E8F0;border-radius:8px;background:#FAFBFC;color:var(--nv);transition:all .2s;width:100%}
.input-wrap .field:focus,.input-wrap .select-field:focus{background:#fff;border-color:var(--p);box-shadow:0 0 0 3px rgba(37,99,235,.1);outline:none}
.input-wrap .field::placeholder{color:#94A3B8}
.input-wrap .select-field{padding-right:32px;appearance:none;background-image:url("data:image/svg+xml,%3Csvg xmlns='http://www.w3.org/2000/svg' width='12' height='12' viewBox='0 0 12 12'%3E%3Cpath fill='%2394A3B8' d='M6 8L1 3h10z'/%3E%3C/svg%3E");background-repeat:no-repeat;background-position:right 12px center}
.input-wrap .toggle-pw{position:absolute;right:10px;background:none;border:none;color:#94A3B8;cursor:pointer;font-size:.78rem;padding:4px;z-index:3;transition:color .2s}
.input-wrap .toggle-pw:hover{color:var(--p)}
.options-row{display:flex;justify-content:space-between;align-items:center;margin:10px 0 12px;font-size:.74rem}
.options-row .checkbox-label{display:flex;align-items:center;gap:6px;cursor:pointer;color:#475569;font-weight:500}
.options-row .checkbox-label input[type=checkbox]{accent-color:var(--p);width:13px;height:13px;cursor:pointer}
.options-row a{color:var(--p);text-decoration:none;font-weight:600;transition:color .2s}
.options-row a:hover{color:var(--pd);text-decoration:underline}

/* Buttons */
.btn-gradient{display:flex;align-items:center;justify-content:center;gap:7px;width:100%;height:37px;background:linear-gradient(135deg,var(--p),var(--ac));color:#fff;border:none;border-radius:8px;font-size:.8rem;font-weight:700;letter-spacing:.02em;cursor:pointer;transition:all .2s;box-shadow:0 3px 10px rgba(37,99,235,.22)}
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
.left{position:relative;width:100%;height:280px;border-radius:0 0 24px 24px}
.right{margin-left:0;padding:24px 16px 32px}
.card-glass{padding:22px 20px}
}
@media(max-width:480px){
.left{height:200px;border-radius:0 0 16px 16px}
.card-glass{padding:20px 16px;border-radius:14px}
.options-row{flex-direction:column;gap:8px;align-items:flex-start}
}
</style>
<link rel="stylesheet" href="css/login_premium.css?v=20261031-1">
</head>
<body class="login-workspace-page">
<div class="split">
<aside class="login-photo-panel" aria-label="IT infrastructure">
  <img src="img/server-room.png.png" alt="Server racks and an IT inventory dashboard">
</aside>
<div class="right">
<div class="card-wrapper">
<div class="card-glass">
<div class="card-header">
  <h2>IT Workspace</h2>
  <p>Purbani Group · Asset Management</p>
</div>
<?php if(!empty($error)):?><div class="alert-box"><i class="fas fa-circle-exclamation"></i> <?php echo htmlspecialchars($error);?></div><?php endif?>
<form id="loginForm" action="login.php" method="POST">
<div class="segmented">
<button type="button" class="seg-option active" data-value="user" onclick="setRole('user')">User</button>
<button type="button" class="seg-option" data-value="admin" onclick="setRole('admin')">Admin</button>
</div>
<input type="radio" name="login_role" id="login_user" value="user" class="sr-only" checked>
<input type="radio" name="login_role" id="login_admin" value="admin" class="sr-only">
<div class="form-group"><label for="emp_id">Employee ID</label><div class="input-wrap"><span class="input-icon"><i class="fas fa-id-badge"></i></span><input type="number" class="field" id="emp_id" name="emp_id" placeholder="Enter your employee ID" required></div></div>
<div class="form-group"><label for="password">Password</label><div class="input-wrap"><span class="input-icon"><i class="fas fa-lock"></i></span><input type="password" class="field" id="password" name="password" placeholder="Enter your password" required><button type="button" class="toggle-pw" onclick="tp()" aria-label="Toggle password"><i class="far fa-eye" id="pwi"></i></button></div></div>
<div class="form-group" id="factory-select"><label for="factory_name">Company / Factory</label><div class="input-wrap"><span class="input-icon"><i class="fas fa-building"></i></span><select class="select-field" id="factory_name" name="factory_name" required><option value="" disabled>Select Company</option><option value="HO" selected>HO</option><option value="STML">STML</option><option value="KSML">KSML</option><option value="KTL">KTL</option><option value="PFL">PFL</option><option value="PYDL">PYDL</option><option value="PRSL">PRSL</option><option value="PSSL">PSSL</option><option value="PFS">PFS</option></select></div></div>
<div class="options-row"><label class="checkbox-label"><input type="checkbox" checked> Remember Me</label><a href="forget_password.php">Forgot Password?</a></div>
<button type="submit" class="btn-gradient" name="login"><i class="fas fa-lock"></i> Secure Login</button>
</form>
<a href="index.php" class="btn-outlined"><i class="fas fa-arrow-left"></i> Return to Homepage</a>
<div class="links-row"><a href="register.php">Create Account</a></div>
</div>
</div>
</div>
</div>

<div class="modal fade" id="signUpModal" tabindex="-1" aria-hidden="true">
<div class="modal-dialog modal-dialog-centered">
<div class="modal-content" style="border-radius:16px;border:none;padding:4px">
<div class="modal-header" style="border-bottom:1px solid #E2E8F0;padding:20px 24px 14px"><h5 class="modal-title" style="font-weight:700;font-size:1.05rem">Verify Access</h5><button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button></div>
<div class="modal-body" style="padding:20px 24px">
<form id="signUpForm">
<div class="mb-3"><label for="verifyPassword" class="form-label" style="font-size:.85rem;font-weight:600;color:#1E293B">Enter Admin Password to Register</label><div class="input-wrap"><span class="input-icon"><i class="fas fa-lock"></i></span><input type="password" class="field" id="verifyPassword" placeholder="Admin Password" required></div></div>
<div class="alert alert-danger d-none" id="error-message" role="alert" style="border-radius:8px;font-size:.85rem">Incorrect password. Please try again.</div>
<button type="submit" class="btn-gradient w-100 mt-2">Verify &amp; Proceed</button>
</form>
</div>
</div>
</div>
</div>

<div class="modal fade" id="forgetPasswordModal" tabindex="-1" aria-hidden="true">
<div class="modal-dialog modal-dialog-centered">
<div class="modal-content" style="border-radius:16px;border:none;padding:4px">
<div class="modal-header" style="border-bottom:1px solid #E2E8F0;padding:20px 24px 14px"><h5 class="modal-title" style="font-weight:700;font-size:1.05rem">Reset Password</h5><button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button></div>
<div class="modal-body" style="padding:20px 24px">
<form id="forgetPasswordForm">
<div class="mb-3"><label for="verifyPasswordForget" class="form-label" style="font-size:.85rem;font-weight:600;color:#1E293B">Enter Admin Password to Reset</label><div class="input-wrap"><span class="input-icon"><i class="fas fa-lock"></i></span><input type="password" class="field" id="verifyPasswordForget" placeholder="Admin Password" required></div></div>
<div class="alert alert-danger d-none" id="forget-error-message" role="alert" style="border-radius:8px;font-size:.85rem">Incorrect password. Please try again.</div>
<button type="submit" class="btn-gradient w-100 mt-2">Verify &amp; Reset</button>
</form>
</div>
</div>
</div>
</div>

<script>
function setRole(v){document.querySelectorAll('.seg-option').forEach(function(b){b.classList.toggle('active',b.dataset.value===v)});var r=document.getElementById(v==='user'?'login_user':'login_admin');if(r){r.checked=true}var s=document.getElementById('factory-select');if(s){s.style.display=v==='user'?'block':'none'}var sel=document.getElementById('factory_name');if(sel){sel.required=v==='user'}}
(function(){var u=document.getElementById('login_user');if(u&&u.checked){setRole('user')}else{setRole('admin')}})();
function tp(){var p=document.getElementById('password');var i=document.getElementById('pwi');if(p.type==='password'){p.type='text';i.className='far fa-eye-slash'}else{p.type='password';i.className='far fa-eye'}}
</script>
<script src="js/login.js"></script>
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0-alpha3/dist/js/bootstrap.bundle.min.js"></script>
<script src="https://code.jquery.com/jquery-3.6.0.min.js"></script>
<script src="js/employee_autofill.js?v=<?= filemtime(__DIR__ . '/js/employee_autofill.js') ?>"></script>
</body>
</html>
