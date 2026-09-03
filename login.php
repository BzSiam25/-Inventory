<?php
session_start();
include('config.php');
$error='';
if($_SERVER["REQUEST_METHOD"]=="POST"){
$role=isset($_POST['login_role'])?$_POST['login_role']:(isset($_POST['role'])?$_POST['role']:'user');
$eid=isset($_POST['emp_id'])?$_POST['emp_id']:(isset($_POST['employee_id'])?$_POST['employee_id']:'');
$pwd=$_POST['password']??'';
$cmp=isset($_POST['factory_name'])?$_POST['factory_name']:(isset($_POST['company_name'])?$_POST['company_name']:'');
if($role==='admin'){
$q=$pdo->prepare("SELECT * FROM admin WHERE emp_id=? AND password=?");$q->execute([$eid,$pwd]);
$admin_row = $q->fetch(PDO::FETCH_ASSOC);
if($admin_row){
    $_SESSION+=['logged_in'=>1,'emp_id'=>$eid,'is_admin'=>1,'user_id'=>'admin','role'=>'admin','branch'=>'HO'];
    try {
        $ip = $_SERVER['REMOTE_ADDR'] ?? '127.0.0.1';
        $ua = substr($_SERVER['HTTP_USER_AGENT'] ?? '', 0, 250);
        $log_stmt = $pdo->prepare("INSERT INTO user_logs (emp_id, user_name, role, company_code, action_type, description, ip_address, user_agent) VALUES (?, ?, 'Super Admin', 'HO', 'Login', 'Super Admin signed in to system', ?, ?)");
        $log_stmt->execute([$eid, $admin_row['name'] ?? 'Admin User', $ip, $ua]);
    } catch (Exception $e) {}
    header("Location: dashboard.php");exit();
}
else $error="Invalid Admin Credentials.";
}else{
$q=$pdo->prepare("SELECT * FROM users WHERE emp_id=? AND password=? AND factory_name=?");$q->execute([$eid,$pwd,$cmp]);
$user_row = $q->fetch(PDO::FETCH_ASSOC);
if($user_row){
    $_SESSION+=['logged_in'=>1,'emp_id'=>$eid,'is_admin'=>0,'factory_name'=>$cmp,'user_id'=>$eid,'role'=>'user','branch'=>$cmp];
    try {
        $ip = $_SERVER['REMOTE_ADDR'] ?? '127.0.0.1';
        $ua = substr($_SERVER['HTTP_USER_AGENT'] ?? '', 0, 250);
        $log_stmt = $pdo->prepare("INSERT INTO user_logs (emp_id, user_name, role, company_code, action_type, description, ip_address, user_agent) VALUES (?, ?, 'Company Moderator', ?, 'Login', CONCAT('Moderator signed in to ', ?), ?, ?)");
        $log_stmt->execute([$eid, $user_row['name'] ?? 'Company User', $cmp, $cmp, $ip, $ua]);
    } catch (Exception $e) {}
    header("Location: dashboard.php");exit();
}
else $error="Invalid User Credentials or Company.";
}}
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width,initial-scale=1.0">
<title>Sign In — IT Asset Management</title>
<link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0-alpha3/dist/css/bootstrap.min.css" rel="stylesheet">
<link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800;900&display=swap" rel="stylesheet">
<link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.7.2/css/all.min.css" rel="stylesheet">
<link rel="icon" href="img/logo.png">
<style>
*,*::before,*::after{box-sizing:border-box;margin:0;padding:0}
:root{--p:#2563EB;--pd:#1D4ED8;--nv:#0F172A;--ac:#4F46E5;--bg:#F8FAFC;--cd:#fff;--bd:#E2E8F0;--mu:#64748B}
body{font-family:Inter,system-ui,sans-serif;background:var(--bg);-webkit-font-smoothing:antialiased;overflow-x:hidden;min-height:100vh}
.split{display:flex;min-height:100vh}
.left{position:fixed;top:0;left:0;width:45%;height:100vh;background:linear-gradient(135deg,#0B1329 0%,#172554 50%,#1E3A8A 75%,#0F172A 100%);color:#fff;display:flex;flex-direction:column;overflow:hidden;padding:32px 36px;z-index:10}
.left::before{content:'';position:absolute;top:-20%;right:-20%;width:600px;height:600px;background:radial-gradient(circle,rgba(37,99,235,.12) 0%,transparent 70%);pointer-events:none}
.left::after{content:'';position:absolute;bottom:-15%;left:-10%;width:500px;height:500px;background:radial-gradient(circle,rgba(79,70,229,.1) 0%,transparent 70%);pointer-events:none}
.left-inner{position:relative;z-index:2;display:flex;flex-direction:column;height:100%}
.brand{display:flex;align-items:center;gap:10px;margin-bottom:32px}
.brand img{height:76px;width:auto}.brand span{font-weight:800;font-size:1rem;letter-spacing:.04em}
.left h1{font-size:1.6rem;font-weight:800;letter-spacing:-.5px;margin-bottom:10px;line-height:1.15}
.left .desc{font-size:.82rem;line-height:1.5;color:rgba(203,213,225,.85);margin-bottom:24px;max-width:400px}
.features{display:flex;flex-direction:column;gap:8px;margin-bottom:auto}
.feature-row{display:flex;align-items:center;gap:12px;padding:10px 14px;border-radius:10px;background:rgba(255,255,255,.05);border:1px solid rgba(255,255,255,.06);transition:all .25s}
.feature-row:hover{background:rgba(255,255,255,.08);border-color:rgba(96,165,250,.2);transform:translateX(4px)}
.feature-row .fi{width:32px;height:32px;border-radius:8px;display:flex;align-items:center;justify-content:center;font-size:.85rem;flex-shrink:0}
.feature-row .fi.b{background:rgba(37,99,235,.2);color:#60A5FA}.feature-row .fi.p{background:rgba(139,92,246,.2);color:#A78BFA}
.feature-row .fi.g{background:rgba(16,185,129,.2);color:#34D399}.feature-row .fi.a{background:rgba(245,158,11,.2);color:#FBBF24}
.feature-row .ff{flex:1}.feature-row .ff strong{font-size:.8rem;font-weight:600;display:block;color:#fff}
.feature-row .ff span{font-size:.72rem;color:rgba(203,213,225,.6)}
.illustrations{display:flex;gap:8px;margin-top:16px;flex-wrap:wrap}
.illustration-item{display:flex;align-items:center;gap:8px;padding:8px 12px;border-radius:8px;background:rgba(255,255,255,.05);border:1px solid rgba(255,255,255,.06);font-size:.72rem;color:rgba(203,213,225,.8)}
.illustration-item i{font-size:.8rem;opacity:.7}
.right{flex:1;display:flex;flex-direction:column;align-items:center;justify-content:center;padding:24px;background:var(--bg);position:relative;margin-left:45%}
.right::before{content:'';position:absolute;top:-100px;right:-100px;width:400px;height:400px;border-radius:50%;background:radial-gradient(circle,rgba(37,99,235,.04),transparent 70%);pointer-events:none}
.right::after{content:'';position:absolute;bottom:-80px;left:-80px;width:300px;height:300px;border-radius:50%;background:radial-gradient(circle,rgba(79,70,229,.03),transparent 70%);pointer-events:none}
.card-wrapper{width:100%;max-width:420px;position:relative;z-index:2}
.card-glass{background:var(--cd);border-radius:16px;padding:28px 28px 24px;box-shadow:0 4px 24px rgba(0,0,0,.04),0 2px 8px rgba(0,0,0,.02);border:1px solid rgba(226,232,240,.6);transition:box-shadow .3s}
.card-glass:hover{box-shadow:0 8px 36px rgba(0,0,0,.06),0 4px 12px rgba(0,0,0,.03)}
.card-header{text-align:center;margin-bottom:20px}
.card-header .lock-icon{width:36px;height:36px;border-radius:10px;background:rgba(37,99,235,.08);color:var(--p);display:flex;align-items:center;justify-content:center;font-size:.95rem;margin:0 auto 10px}
.card-header h2{font-size:1.2rem;font-weight:800;color:var(--nv);letter-spacing:-.3px;margin-bottom:4px}
.card-header p{font-size:.78rem;color:var(--mu);margin:0}
.alert-box{background:rgba(239,68,68,.06);border:1px solid rgba(239,68,68,.15);border-radius:8px;color:#B91C1C;font-size:.78rem;font-weight:500;padding:8px 12px;margin-bottom:14px;display:flex;align-items:center;gap:6px}
.alert-box i{font-size:.75rem}
.segmented{display:flex;background:#F1F5F9;border-radius:8px;padding:3px;margin-bottom:18px}
.segmented .seg-option{flex:1;text-align:center;padding:7px 0;border-radius:6px;cursor:pointer;font-size:.78rem;font-weight:600;color:var(--mu);transition:all .25s;border:none;background:none}
.segmented .seg-option.active{color:#fff;background:var(--p);box-shadow:0 2px 8px rgba(37,99,235,.2)}
.sr-only{display:none}
.form-group{margin-bottom:14px}
.form-group label{display:block;font-size:.72rem;font-weight:600;color:#1E293B;margin-bottom:5px}
.input-wrap{position:relative;display:flex;align-items:center}
.input-wrap .input-icon{position:absolute;left:12px;color:#94A3B8;font-size:.78rem;pointer-events:none;z-index:3}
.input-wrap .field,.input-wrap .select-field{padding-left:36px;height:40px;font-size:.82rem;border:1.5px solid #E2E8F0;border-radius:10px;background:#FAFBFC;color:var(--nv);transition:all .2s;width:100%}
.input-wrap .field:focus,.input-wrap .select-field:focus{background:#fff;border-color:var(--p);box-shadow:0 0 0 3px rgba(37,99,235,.1);outline:none}
.input-wrap .field::placeholder{color:#94A3B8}
.input-wrap .select-field{padding-right:36px;appearance:none;background-image:url("data:image/svg+xml,%3Csvg xmlns='http://www.w3.org/2000/svg' width='12' height='12' viewBox='0 0 12 12'%3E%3Cpath fill='%2394A3B8' d='M6 8L1 3h10z'/%3E%3C/svg%3E");background-repeat:no-repeat;background-position:right 14px center}
.input-wrap .toggle-pw{position:absolute;right:12px;background:none;border:none;color:#94A3B8;cursor:pointer;font-size:.82rem;padding:4px;z-index:3;transition:color .2s}
.input-wrap .toggle-pw:hover{color:var(--p)}
.options-row{display:flex;justify-content:space-between;align-items:center;margin:12px 0 16px;font-size:.78rem}
.options-row .checkbox-label{display:flex;align-items:center;gap:6px;cursor:pointer;color:#475569;font-weight:500}
.options-row .checkbox-label input[type=checkbox]{accent-color:var(--p);width:14px;height:14px;cursor:pointer}
.options-row a{color:var(--p);text-decoration:none;font-weight:600;transition:color .2s}
.options-row a:hover{color:var(--pd);text-decoration:underline}
.btn-gradient{display:flex;align-items:center;justify-content:center;gap:8px;width:100%;height:42px;background:linear-gradient(135deg,var(--p),var(--ac));color:#fff;border:none;border-radius:10px;font-size:.85rem;font-weight:700;letter-spacing:.02em;cursor:pointer;transition:all .25s;box-shadow:0 4px 14px rgba(37,99,235,.25)}
.btn-gradient:hover{transform:translateY(-2px);box-shadow:0 8px 24px rgba(37,99,235,.35)}
.btn-outlined{display:flex;align-items:center;justify-content:center;gap:6px;width:100%;padding:10px;margin-top:12px;border:1.5px solid #E2E8F0;border-radius:10px;color:#475569;font-size:.8rem;font-weight:600;text-decoration:none;transition:all .2s;background:transparent}
.btn-outlined:hover{background:#F8FAFC;border-color:#CBD5E1;color:var(--nv)}
.links-row{display:flex;justify-content:center;gap:20px;margin-top:14px;font-size:.78rem}
.links-row a{color:var(--mu);text-decoration:none;font-weight:500;transition:color .2s}
.links-row a:hover{color:var(--p)}

@media(max-width:1024px){.left{flex:0 0 50%;padding:36px 28px}.left h1{font-size:1.8rem}}
@media(max-width:768px){
.split{flex-direction:column}.left{position:relative;width:100%;height:auto;border-radius:0 0 32px 32px}.right{margin-left:0}.brand{margin-bottom:24px}.features{gap:6px}.feature-row{padding:8px 12px}.illustrations{display:none}.right{padding:20px 16px 32px}.card-glass{padding:24px 20px}
}
@media(max-width:480px){
.left{padding:24px 16px 32px}.left h1{font-size:1.3rem}.left .desc{font-size:.85rem;margin-bottom:24px}.feature-row .ff strong{font-size:.8rem}.feature-row .ff span{font-size:.72rem}.feature-row{gap:10px}.card-glass{padding:24px 18px;border-radius:16px}.card-header h2{font-size:1.25rem}.options-row{flex-direction:column;gap:10px;align-items:flex-start}.links-row{gap:12px;flex-wrap:wrap}
}
</style>
</head>
<body>
<div class="split">
<div class="left">
<div class="left-inner">
<div class="brand"><img src="img/logo.png" alt="IT Asset Management"></div>
<h1>Welcome Back</h1>
<p class="desc">Sign in to access the IT Asset Management System and manage enterprise assets securely.</p>
<div class="features">
<div class="feature-row"><div class="fi b"><i class="fas fa-shield-halved"></i></div><div class="ff"><strong>Secure &amp; Reliable</strong><span>Enterprise-grade security.</span></div></div>
<div class="feature-row"><div class="fi g"><i class="fas fa-server"></i></div><div class="ff"><strong>Real-time Inventory</strong><span>Monitor all IT assets.</span></div></div>
<div class="feature-row"><div class="fi a"><i class="fas fa-chart-bar"></i></div><div class="ff"><strong>Advanced Analytics</strong><span>Smart reports and insights.</span></div></div>
<div class="feature-row"><div class="fi p"><i class="fas fa-lock"></i></div><div class="ff"><strong>Role-Based Access</strong><span>Permission controlled access.</span></div></div>
</div>
<div class="illustrations">
<div class="illustration-item"><i class="fas fa-server"></i> Servers</div>
<div class="illustration-item"><i class="fas fa-laptop"></i> Laptop</div>
<div class="illustration-item"><i class="fas fa-shield-halved"></i> Shield</div>
<div class="illustration-item"><i class="fas fa-cloud"></i> Cloud</div>
<div class="illustration-item"><i class="fas fa-network-wired"></i> Infrastructure</div>
</div>
</div>
</div>
<div class="right">
<div class="card-wrapper">
<div class="card-glass">
<div class="card-header"><div class="lock-icon"><i class="fas fa-lock"></i></div><h2>Sign In</h2><p>Please enter your credentials to continue.</p></div>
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
<div class="options-row"><label class="checkbox-label"><input type="checkbox" checked> Remember Me</label><a href="#" data-bs-toggle="modal" data-bs-target="#forgetPasswordModal">Forgot Password?</a></div>
<button type="submit" class="btn-gradient" name="login"><i class="fas fa-lock"></i> Secure Login</button>
</form>
<a href="index.php" class="btn-outlined"><i class="fas fa-arrow-left"></i> Return to Homepage</a>
<div class="links-row"><a href="#" data-bs-toggle="modal" data-bs-target="#signUpModal">Create Account</a></div>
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
<script src="js/employee_autofill.js"></script>
</body>
</html>
