<?php
session_start();
include('config.php');
$error = '';
// Only process login if POST request is received
if ($_SERVER["REQUEST_METHOD"] == "POST") {
    $role = isset($_POST['login_role']) ? $_POST['login_role'] : (isset($_POST['role']) ? $_POST['role'] : 'user');
    $employee_id = isset($_POST['emp_id']) ? $_POST['emp_id'] : (isset($_POST['employee_id']) ? $_POST['employee_id'] : '');
    $password = isset($_POST['password']) ? $_POST['password'] : '';
    $company_name = isset($_POST['factory_name']) ? $_POST['factory_name'] : (isset($_POST['company_name']) ? $_POST['company_name'] : '');

    // Admin login logic
    if ($role === 'admin') {
        $stmt = $pdo->prepare("SELECT * FROM admin WHERE emp_id = ? AND password = ?");
        $stmt->execute([$employee_id, $password]);
        $user = $stmt->fetch(PDO::FETCH_ASSOC);
        
        if ($user) {
            $_SESSION['logged_in'] = true;
            $_SESSION['emp_id'] = $employee_id;
            $_SESSION['is_admin'] = true;
            $_SESSION['user_id'] = 'admin'; // Keeping fallback variable
            $_SESSION['role'] = 'admin';
            $_SESSION['branch'] = 'HO'; 
            header("Location: dashboard.php");
            exit();
        } else {
            $error = "Invalid Admin Credentials.";
        }
    }
    // User login logic
    else {
        $stmt = $pdo->prepare("SELECT * FROM users WHERE emp_id = ? AND password = ? AND factory_name = ?");
        $stmt->execute([$employee_id, $password, $company_name]);
        $user = $stmt->fetch(PDO::FETCH_ASSOC);
        
        if ($user) {
            $_SESSION['logged_in'] = true;
            $_SESSION['emp_id'] = $employee_id;
            $_SESSION['is_admin'] = false;
            $_SESSION['factory_name'] = $company_name;
            $_SESSION['user_id'] = $employee_id; // Keeping fallback variable
            $_SESSION['role'] = 'user';
            $_SESSION['branch'] = $company_name;
            header("Location: dashboard.php");
            exit();
        } else {
            $error = "Invalid User Credentials or Company.";
        }
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>Login - IT Asset Management</title>
  <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0-alpha3/dist/css/bootstrap.min.css" rel="stylesheet">
  <link href="https://fonts.googleapis.com/css2?family=Inter:wght@300;400;500;600;700;800&display=swap" rel="stylesheet">
  <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.0/css/all.min.css" rel="stylesheet">
  <link rel="stylesheet" href="css/style.css">
  <style>
    :root {
      --primary-color: #2563eb;
      --secondary-color: #1d4ed8;
      --text-dark: #0f172a;
      --text-muted: #64748b;
      --bg-color: #f1f5f9;
      --input-border: #cbd5e1;
      --focus-ring: rgba(37, 99, 235, 0.25);
    }
    
    body, html {
      margin: 0;
      padding: 0;
      height: 100vh;
      width: 100%;
      font-family: 'Inter', sans-serif;
      background: var(--bg-color);
      overflow-x: hidden;
    }

    /* Animations */
    @keyframes gradientBG {
      0% { background-position: 0% 50%; }
      50% { background-position: 100% 50%; }
      100% { background-position: 0% 50%; }
    }
    
    @keyframes floatCircle {
      0% { transform: translateY(0) scale(1); }
      50% { transform: translateY(-20px) scale(1.05); }
      100% { transform: translateY(0) scale(1); }
    }

    .split-layout {
      display: flex;
      min-height: 100vh;
      width: 100%;
    }

    .left-pane {
      flex: 1;
      background: linear-gradient(-45deg, #0f172a, #1e3a8a, #172554, #020617);
      background-size: 300% 300%;
      animation: gradientBG 15s ease infinite;
      color: white;
      display: flex;
      flex-direction: column;
      justify-content: center;
      padding: 3rem;
      position: relative;
      overflow: hidden;
    }

    .left-pane::before {
      content: '';
      position: absolute;
      top: -10%;
      left: -10%;
      width: 400px;
      height: 400px;
      background: rgba(255, 255, 255, 0.08);
      border-radius: 50%;
      animation: floatCircle 8s ease-in-out infinite;
    }
    .left-pane::after {
      content: '';
      position: absolute;
      bottom: -15%;
      right: -10%;
      width: 600px;
      height: 600px;
      background: rgba(255, 255, 255, 0.06);
      border-radius: 50%;
      animation: floatCircle 12s ease-in-out infinite reverse;
    }

    .left-content {
      position: relative;
      z-index: 10;
      max-width: 550px;
    }

    .left-content h1 {
      font-size: 2rem;
      font-weight: 700;
      letter-spacing: -0.5px;
      margin-bottom: 1rem;
      line-height: 1.2;
    }

    .left-content p {
      font-size: 0.95rem;
      font-weight: 300;
      line-height: 1.5;
      opacity: 0.9;
    }

    .right-pane {
      flex: 1;
      display: flex;
      align-items: center;
      justify-content: center;
      background-color: var(--bg-color);
      padding: 1.5rem;
      position: relative;
    }

    .login-wrapper {
      width: 100%;
      max-width: 340px;
    }

    .login-card {
      background: #ffffff;
      border-radius: 12px;
      padding: 2rem;
      box-shadow: 0 10px 25px -5px rgba(0, 0, 0, 0.05), 0 8px 10px -6px rgba(0, 0, 0, 0.01);
      transition: transform 0.3s ease, box-shadow 0.3s ease;
      border-top: 4px solid var(--primary-color);
    }
    
    .login-card:hover {
      transform: translateY(-5px);
      box-shadow: 0 20px 25px -5px rgba(0, 0, 0, 0.1), 0 10px 10px -5px rgba(0, 0, 0, 0.04);
    }

    .login-card h2 {
      color: var(--text-dark);
      font-weight: 700;
      font-size: 1.4rem;
      margin-bottom: 0.25rem;
      letter-spacing: -0.5px;
    }

    .login-card p.subtitle {
      color: var(--text-muted);
      margin-bottom: 1rem;
      font-size: 0.85rem;
    }

    .role-toggle-container {
      display: flex;
      background: #f1f5f9;
      border-radius: 6px;
      padding: 3px;
      margin-bottom: 1.2rem;
    }

    .form-check {
      margin: 0;
      padding: 0;
      flex: 1;
      text-align: center;
    }

    .form-check-input { display: none; }

    .form-check-label {
      width: 100%;
      padding: 6px 0;
      border-radius: 4px;
      cursor: pointer;
      font-weight: 600;
      font-size: 0.85rem;
      color: var(--text-muted);
      transition: all 0.2s ease;
    }

    .form-check-input:checked + .form-check-label {
      background: var(--primary-color);
      color: #ffffff;
      box-shadow: 0 2px 4px rgba(37, 99, 235, 0.25);
    }

    .form-label {
      color: var(--text-dark);
      font-weight: 600;
      font-size: 0.8rem;
      margin-bottom: 0.3rem;
    }

    .form-control, .form-select {
      background: #ffffff;
      border: 1px solid var(--input-border);
      color: var(--text-dark);
      border-radius: 6px;
      padding: 0.5rem 0.6rem;
      font-size: 0.9rem;
      transition: all 0.2s ease;
    }
    
    .form-control::placeholder {
      color: #94a3b8;
    }

    .form-control:focus, .form-select:focus {
      background: #ffffff;
      border-color: var(--primary-color);
      box-shadow: 0 0 0 3px var(--focus-ring);
      outline: none;
    }

    .btn-primary {
      background: var(--primary-color);
      color: white;
      border: none;
      border-radius: 6px;
      padding: 0.6rem;
      font-weight: 600;
      font-size: 0.9rem;
      transition: all 0.2s ease;
      margin-top: 0.5rem;
    }

    .btn-primary:hover, .btn-primary:focus {
      background: var(--secondary-color);
      transform: translateY(-1px);
      box-shadow: 0 4px 12px rgba(24, 119, 242, 0.3);
      color: white;
    }

    .btn-outline {
      background: transparent;
      color: var(--text-dark);
      border: 1px solid var(--input-border);
      border-radius: 6px;
      padding: 0.5rem;
      font-weight: 600;
      font-size: 0.85rem;
      transition: all 0.2s ease;
      display: block;
      text-align: center;
      text-decoration: none;
      margin-top: 1rem;
    }

    .btn-outline:hover {
      background: #f1f5f9;
      color: var(--text-dark);
    }

    .login-links {
      display: flex;
      justify-content: space-between;
      margin-top: 1.2rem;
      font-size: 0.85rem;
    }

    .login-links a {
      color: var(--primary-color);
      text-decoration: none;
      font-weight: 600;
      transition: color 0.2s;
    }

    .login-links a:hover {
      color: var(--secondary-color);
      text-decoration: underline;
    }
    
    .login-links .text-danger {
      color: #dc2626 !important;
    }
    .login-links .text-danger:hover {
      color: #b91c1c !important;
    }

    .modal-content {
      border: none;
      border-radius: 12px;
      box-shadow: 0 20px 25px -5px rgba(0, 0, 0, 0.1), 0 10px 10px -5px rgba(0, 0, 0, 0.04);
    }
    .modal-header {
      border-bottom: 1px solid var(--input-border);
      padding: 1.5rem 1.5rem 1rem;
    }
    .modal-body {
      padding: 1.5rem;
    }
    .modal-title {
      font-weight: 700;
    }

    @media (max-width: 992px) {
      .split-layout {
        flex-direction: column;
      }
      .left-pane {
        padding: 3rem 1.5rem 5rem 1.5rem;
        flex: none;
        border-bottom-left-radius: 2.5rem;
        border-bottom-right-radius: 2.5rem;
        box-shadow: 0 10px 15px -3px rgba(0,0,0,0.1);
        z-index: 10;
      }
      .left-content h1 {
        font-size: 2rem;
      }
      .left-content p {
        font-size: 1rem;
      }
      .right-pane {
        padding: 0 1rem 2rem 1rem;
        align-items: flex-start;
        margin-top: -3.5rem;
        z-index: 20;
      }
      .login-card {
        padding: 2rem 1.5rem;
        background: #ffffff;
        box-shadow: 0 15px 30px -5px rgba(0, 0, 0, 0.15);
      }
      .login-card:hover {
        transform: none; /* Disable hover float on mobile */
      }
    }
  </style>
</head>

<body>

  <div class="split-layout">
    
    <div class="left-pane">
      <div class="left-content">
        <h1>Welcome Back</h1>
        <p>Access the IT Asset Management platform to securely manage inventory, track hardware lifecycles, and monitor enterprise assets in real-time.</p>
      </div>
    </div>

    <div class="right-pane">
      <div class="login-wrapper">
        <div class="login-card">
          
          <h2>Sign In</h2>
          <p class="subtitle">Please enter your credentials to proceed.</p>
          
          <?php if (!empty($error)): ?>
          <div class="alert alert-danger" style="border-radius: 8px; font-size: 0.9rem;">
            <?php echo htmlspecialchars($error); ?>
          </div>
          <?php endif; ?>

          <form id="loginForm" action="login.php" method="POST">
            
            <div class="role-toggle-container">
              <div class="form-check">
                <input class="form-check-input" type="radio" name="login_role" id="login_user" value="user" checked>
                <label class="form-check-label" for="login_user">User</label>
              </div>
              <div class="form-check">
                <input class="form-check-input" type="radio" name="login_role" id="login_admin" value="admin">
                <label class="form-check-label" for="login_admin">Admin</label>
              </div>
            </div>

            <div class="mb-3">
              <label for="emp_id" class="form-label">Employee ID</label>
              <input type="number" class="form-control" id="emp_id" name="emp_id" placeholder="Enter your ID" required>
            </div>

            <div class="mb-3">
              <label for="password" class="form-label">Password</label>
              <input type="password" class="form-control" id="password" name="password" placeholder="Enter password" required>
            </div>

            <div class="mb-4" id="factory-select">
              <label for="factory_name" class="form-label">Company / Factory</label>
              <select class="form-select" id="factory_name" name="factory_name" required>
                <option value="" disabled selected>Select Company</option>
                <option value="HO">HO</option>
                <option value="STML">STML</option>
                <option value="KSML">KSML</option>
                <option value="KTL">KTL</option>
                <option value="PFL">PFL</option>
                <option value="PYDL">PYDL</option>
                <option value="PRSL">PRSL</option>
                <option value="PSSL">PSSL</option>
                <option value="PFS">PFS</option>
              </select>
            </div>

            <button type="submit" class="btn btn-primary w-100" name="login">Secure Login</button>
          </form>

          <div class="login-links">
            <a href="#" data-bs-toggle="modal" data-bs-target="#signUpModal">Create Account</a>
            <a href="#" class="text-danger" data-bs-toggle="modal" data-bs-target="#forgetPasswordModal">Forgot Password?</a>
          </div>

          <a href="index.php" class="btn-outline w-100">Return to Homepage</a>
        </div>
      </div>
    </div>

  </div>

  <!-- Modals -->
  <div class="modal fade" id="signUpModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
      <div class="modal-content">
        <div class="modal-header">
          <h5 class="modal-title" id="signUpModalLabel">Verify Access</h5>
          <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
        </div>
        <div class="modal-body">
          <form id="signUpForm">
            <div class="mb-3">
              <label for="verifyPassword" class="form-label">Enter Admin Password to Register</label>
              <input type="password" class="form-control" id="verifyPassword" placeholder="Admin Password" required>
            </div>
            <div class="alert alert-danger d-none" id="error-message" role="alert" style="border-radius: 8px;">
              Incorrect password. Please try again.
            </div>
            <button type="submit" class="btn btn-primary w-100">Verify & Proceed</button>
          </form>
        </div>
      </div>
    </div>
  </div>

  <div class="modal fade" id="forgetPasswordModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
      <div class="modal-content">
        <div class="modal-header">
          <h5 class="modal-title" id="forgetPasswordModalLabel">Reset Password</h5>
          <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
        </div>
        <div class="modal-body">
          <form id="forgetPasswordForm">
            <div class="mb-3">
              <label for="verifyPasswordForget" class="form-label">Enter Admin Password to Reset</label>
              <input type="password" class="form-control" id="verifyPasswordForget" placeholder="Admin Password" required>
            </div>
            <div class="alert alert-danger d-none" id="forget-error-message" role="alert" style="border-radius: 8px;">
              Incorrect password. Please try again.
            </div>
            <button type="submit" class="btn btn-primary w-100">Verify & Reset</button>
          </form>
        </div>
      </div>
    </div>
  </div>

  <script src="js/login.js"></script>
  <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0-alpha3/dist/js/bootstrap.bundle.min.js"></script>
  <script src="https://code.jquery.com/jquery-3.6.0.min.js"></script>
  <script src="js/employee_autofill.js"></script>
</body>
</html>
