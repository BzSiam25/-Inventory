<!DOCTYPE html>
<html lang="en">

<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>Login</title>
  <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0-alpha3/dist/css/bootstrap.min.css" rel="stylesheet">
  <link href="https://fonts.googleapis.com/css2?family=Poppins:wght@300;400;500;600;700;800&display=swap" rel="stylesheet">
  <link rel="stylesheet" href="css/style.css">
</head>

<body>
  <!-- Navbar -->
  <nav class="navbar navbar-expand-lg navbar-light">
    <div class="container-fluid">
      <a class="navbar-brand" href="#">Purbani IT Asset Management System</a>
    </div>
  </nav>

  <!-- Main Section -->
  <div class="main-container">
    <!-- Left Section -->
    <div class="left-section">

    </div>

    <!-- Right Section -->
    <div class="right-section d-flex flex-column align-items-center">
      <div class="login-card card p-4 shadow-lg">
        <h2 class="text-center mb-4 text-primary">Login</h2>
        <div class="alert alert-danger d-none" id="login-error-message"></div>

        <form id="loginForm" action="process_login.php" method="POST">
          <div class="mb-3 d-flex justify-content-center">
            <div class="form-check me-3">
              <input class="form-check-input" type="radio" name="login_role" id="login_user" value="user" checked>
              <label class="form-check-label" for="login_user">User</label>
            </div>
            <div class="form-check">
              <input class="form-check-input" type="radio" name="login_role" id="login_admin" value="admin">
              <label class="form-check-label" for="login_admin">Admin</label>
            </div>
          </div>

          <div class="mb-3">
            <label for="emp_id" class="form-label fw-bold">Employee ID</label>
            <input type="number" class="form-control" id="emp_id" name="emp_id" placeholder="Please provide your ID" required>
          </div>

          <div class="mb-3">
            <label for="password" class="form-label fw-bold">Password</label>
            <input type="password" class="form-control" id="password" name="password" placeholder="Please provide password" required>
          </div>

          <div class="mb-3" id="factory-select">
            <label for="factory_name" class="form-label fw-bold">Select Company</label>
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

          <button type="submit" class="btn btn-primary w-100">Login</button>
        </form>

        <div class="mt-3 text-center">
          <p>Don't have an account? <a href="#" class="text-decoration-none" data-bs-toggle="modal" data-bs-target="#signUpModal">Sign Up</a></p>
          <p><a href="#" class="text-decoration-none text-danger" data-bs-toggle="modal" data-bs-target="#forgetPasswordModal">Forget Password?</a></p>
        </div>
      </div>

      <!-- Return to Homepage Button (Outside the login card but inside right-section) -->
      <a href="index.php" class="btn btn-secondary mt-3" style="width: 400px;">Return to Homepage</a>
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
