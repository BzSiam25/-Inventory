<!DOCTYPE html>
<html lang="en">

<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>Login - IT Asset Management</title>
  <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0-alpha3/dist/css/bootstrap.min.css" rel="stylesheet">
  <link href="https://fonts.googleapis.com/css2?family=Outfit:wght@300;400;500;600;700;800&display=swap" rel="stylesheet">
  <link rel="stylesheet" href="css/style.css">
  <style>
    /* Premium Glassmorphic Login Overrides */
    body, html {
      margin: 0;
      padding: 0;
      height: 100vh;
      width: 100vw;
      font-family: 'Outfit', sans-serif;
      overflow: hidden;
      background: url('img/c1.jpg') center/cover no-repeat;
    }

    /* Dark overlay for background image to make the glass pop */
    body::before {
      content: '';
      position: absolute;
      top: 0;
      left: 0;
      width: 100%;
      height: 100%;
      background: rgba(2, 6, 23, 0.75); /* Deep midnight overlay */
      z-index: -1;
    }

    /* Remove the default split container from style.css */
    .main-container {
      display: flex;
      align-items: center;
      justify-content: center;
      height: 100vh;
      width: 100vw;
      flex-direction: column;
      background: none !important;
    }
    
    .left-section { display: none !important; }
    .right-section {
      background: none !important;
      padding: 0 !important;
      flex: none !important;
      width: 100%;
      max-width: 360px;
    }
    
    /* Hide old navbar to replace with sleek floating brand */
    .navbar { display: none !important; }

    .brand-logo-container {
      text-align: center;
      margin-bottom: 20px;
      animation: fadeInDown 0.8s ease forwards;
    }

    .brand-logo-container img {
      max-height: 40px;
      margin-bottom: 10px;
      filter: drop-shadow(0 4px 6px rgba(0,0,0,0.5));
    }
    
    .brand-logo-container h3 {
      color: white;
      font-weight: 700;
      font-size: 1.5rem;
      letter-spacing: 0.5px;
      text-shadow: 0 4px 10px rgba(0,0,0,0.4);
    }

    /* Glassmorphic Login Card */
    .login-card {
      background: rgba(255, 255, 255, 0.1) !important;
      backdrop-filter: blur(25px) saturate(150%);
      -webkit-backdrop-filter: blur(25px) saturate(150%);
      border: 1px solid rgba(255, 255, 255, 0.2) !important;
      border-radius: 20px !important;
      padding: 25px 25px !important;
      box-shadow: 0 25px 50px rgba(0,0,0,0.3) !important;
      color: white;
      animation: zoomIn 0.6s cubic-bezier(0.175, 0.885, 0.32, 1.275) forwards;
    }

    @keyframes zoomIn {
      from { transform: scale(0.9); opacity: 0; }
      to { transform: scale(1); opacity: 1; }
    }
    
    @keyframes fadeInDown {
      from { transform: translateY(-20px); opacity: 0; }
      to { transform: translateY(0); opacity: 1; }
    }

    .login-card h2 {
      color: white !important;
      border-bottom: none !important;
      font-weight: 700;
      font-size: 1.7rem !important;
      margin-bottom: 20px !important;
      padding-bottom: 0 !important;
      text-shadow: 0 2px 4px rgba(0,0,0,0.2);
    }

    /* Form Fields */
    .form-label {
      color: #000000; /* Solid black for visibility */
      font-weight: 700 !important;
      font-size: 0.85rem !important;
      margin-bottom: 2px !important;
    }

    .form-control, .form-select {
      background: rgba(255, 255, 255, 0.2) !important;
      border: 1px solid rgba(0, 0, 0, 0.3) !important;
      color: #000000 !important;
      border-radius: 8px !important;
      padding: 6px 10px !important;
      height: auto !important;
      font-size: 0.85rem !important;
      transition: all 0.3s ease;
    }
    
    .form-control::placeholder {
      color: rgba(0, 0, 0, 0.5);
    }

    .form-control:focus, .form-select:focus {
      background: rgba(255, 255, 255, 0.3) !important;
      border-color: #3b82f6 !important;
      box-shadow: 0 0 0 4px rgba(59, 130, 246, 0.25) !important;
      color: #000000 !important;
    }

    /* Fix dropdown options readability since select background is dark */
    .form-select option {
      background-color: #ffffff;
      color: #000000;
    }

    /* Custom Radio Pill Toggle */
    .role-toggle-container {
      display: flex;
      background: rgba(0, 0, 0, 0.3);
      border-radius: 50px;
      padding: 5px;
      margin-bottom: 25px;
      position: relative;
    }

    .form-check {
      margin: 0 !important;
      padding: 0 !important;
      flex: 1;
      text-align: center;
    }

    .form-check-input {
      display: none; /* Hide default radio */
    }

    .form-check-label {
      width: 100%;
      padding: 8px 0;
      border-radius: 50px;
      cursor: pointer;
      font-weight: 500 !important;
      color: rgba(255, 255, 255, 0.7);
      transition: all 0.3s ease;
    }

    .form-check-input:checked + .form-check-label {
      background: linear-gradient(135deg, #1e40af, #3b82f6);
      color: white;
      box-shadow: 0 4px 15px rgba(59, 130, 246, 0.4);
    }

    /* Buttons */
    .btn-primary {
      background: linear-gradient(135deg, #1e40af, #3b82f6) !important;
      border: none !important;
      border-radius: 10px !important;
      padding: 10px !important;
      font-weight: 600 !important;
      font-size: 1rem !important;
      height: auto !important;
      box-shadow: 0 8px 20px rgba(59, 130, 246, 0.3) !important;
      transition: all 0.3s ease !important;
      margin-top: 10px !important;
    }

    .btn-primary:hover {
      transform: translateY(-2px);
      box-shadow: 0 12px 25px rgba(59, 130, 246, 0.5) !important;
    }

    .btn-secondary {
      background: rgba(30, 41, 59, 0.8) !important;
      border: 1px solid rgba(148, 163, 184, 0.4) !important;
      color: #e2e8f0 !important;
      border-radius: 10px !important;
      padding: 10px !important;
      backdrop-filter: blur(10px);
      transition: all 0.3s ease !important;
      font-weight: 600 !important;
    }

    .btn-secondary:hover {
      background: rgba(15, 23, 42, 0.9) !important;
      border-color: #3b82f6 !important;
      color: #ffffff !important;
    }

    /* Links */
    .login-card a {
      color: #60a5fa;
      transition: color 0.3s;
    }
    .login-card a:hover {
      color: #93c5fd;
    }
    
    .login-card .text-danger {
      color: #fca5a5 !important;
    }
    .login-card .text-danger:hover {
      color: #fecaca !important;
    }

    /* Modal overrides */
    .modal-content {
      background: #1e293b;
      color: white;
      border: 1px solid rgba(255,255,255,0.1);
      border-radius: 20px;
    }
    .modal-content .form-label {
      color: white !important;
    }
    .modal-header {
      border-bottom: 1px solid rgba(255,255,255,0.1);
    }
    .modal-header .btn-close {
      filter: invert(1);
    }
  </style>
</head>

<body>
  <div class="main-container">
    
    <div class="brand-logo-container">
      <img src="img/logo.png" alt="Purbani Logo">
      <h3>Asset Management</h3>
    </div>

    <!-- Right Section acts as the wrapper for the card now -->
    <div class="right-section d-flex flex-column align-items-center">
      <div class="login-card card w-100">
        <h2 class="text-center">Welcome Back</h2>
        <div class="alert alert-danger d-none" id="login-error-message"></div>

        <form id="loginForm" action="process_login.php" method="POST">
          
          <!-- Role Selection Custom Pills -->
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
            <label for="factory_name" class="form-label">Select Company</label>
            <select class="form-select" id="factory_name" name="factory_name" required>
              <option value="" disabled selected>Company Name</option>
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

          <button type="submit" class="btn btn-primary w-100">Secure Login</button>
        </form>

        <div class="mt-2 text-center" style="font-size: 0.85rem;">
          <p class="mb-1" style="color: #000000; font-weight: 700;">Don't have an account? <a href="#" class="text-decoration-none fw-bold" data-bs-toggle="modal" data-bs-target="#signUpModal" style="color: #1d4ed8;">Sign Up</a></p>
          <p class="mb-0"><a href="#" class="text-decoration-none fw-bold" data-bs-toggle="modal" data-bs-target="#forgetPasswordModal" style="color: #dc2626;">Forget Password?</a></p>
        </div>
      </div>

      <a href="index.php" class="btn btn-secondary mt-4 w-100">Return to Homepage</a>
    </div>
  </div>

  <!-- Modal for Sign Up Verification -->
  <div class="modal fade" id="signUpModal" tabindex="-1" aria-labelledby="signUpModalLabel" aria-hidden="true">
    <div class="modal-dialog">
      <div class="modal-content">
        <div class="modal-header">
          <h5 class="modal-title" id="signUpModalLabel">Verify Password</h5>
          <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
        </div>
        <div class="modal-body">
          <form id="signUpForm">
            <div class="mb-3">
              <label for="verifyPassword" class="form-label">Enter Admin Password</label>
              <input type="password" class="form-control" id="verifyPassword" placeholder="Enter Admin Password" required>
            </div>
            <div class="alert alert-danger d-none" id="error-message" role="alert">
              Incorrect password. Please try again.
            </div>
            <button type="submit" class="btn btn-primary w-100">Verify</button>
          </form>
        </div>
      </div>
    </div>
  </div>

  <!-- Modal for Forget Password Verification -->
  <div class="modal fade" id="forgetPasswordModal" tabindex="-1" aria-labelledby="forgetPasswordModalLabel" aria-hidden="true">
    <div class="modal-dialog">
      <div class="modal-content">
        <div class="modal-header">
          <h5 class="modal-title" id="forgetPasswordModalLabel">Verify Password for Forgot Password</h5>
          <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
        </div>
        <div class="modal-body">
          <form id="forgetPasswordForm">
            <div class="mb-3">
              <label for="verifyPasswordForget" class="form-label">Enter Admin Password</label>
              <input type="password" class="form-control" id="verifyPasswordForget" placeholder="Enter Admin Password" required>
            </div>
            <div class="alert alert-danger d-none" id="forget-error-message" role="alert">
              Incorrect password. Please try again.
            </div>
            <button type="submit" class="btn btn-primary w-100">Verify</button>
          </form>
        </div>
      </div>
    </div>
  </div>

  <script src="js/login.js"></script>
  <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0-alpha3/dist/js/bootstrap.bundle.min.js"></script>
</body>

</html>
