<?php
session_start();
include('config.php');
$success_message = $error_message = "";

if ($_SERVER['REQUEST_METHOD'] == 'POST') {
  $emp_id = $_POST['emp_id'];
  $new_password = $_POST['new_password'];
  $is_admin = isset($_POST['admin_password']);

  $table = $is_admin ? 'admin' : 'users';

  $check_sql = "SELECT password FROM $table WHERE emp_id = :emp_id";
  $stmt = $pdo->prepare($check_sql);
  $stmt->bindParam(':emp_id', $emp_id);
  $stmt->execute();
  $emp_data = $stmt->fetch();

  if ($emp_data) {
    if ($emp_data['password'] === $new_password) {
      $_SESSION['error'] = "Error: You have provided the old password. Please choose a new one.";
      header("Location: forget_password.php");
      exit();
    } else {
      $update_sql = "UPDATE $table SET password = :new_password, updated_at = CURRENT_TIMESTAMP WHERE emp_id = :emp_id";
      $update_stmt = $pdo->prepare($update_sql);
      $update_stmt->bindParam(':new_password', $new_password);
      $update_stmt->bindParam(':emp_id', $emp_id);

      if ($update_stmt->execute()) {
        $_SESSION['success'] = "Password has been successfully updated!";
        header("Location: forget_password.php");
        exit();
      } else {
        $_SESSION['error'] = "Error: Could not update the password!";
        header("Location: forget_password.php");
        exit();
      }
    }
  } else {
    $_SESSION['error'] = "Error: Employee ID not found in the " . ucfirst($table) . " table.";
    header("Location: forget_password.php");
    exit();
  }
}
?>

<!DOCTYPE html>
<html lang="en">

<head>
  <meta charset="UTF-8" />
  <meta name="viewport" content="width=device-width, initial-scale=1.0" />
  <title>Reset Password</title>
  <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0-alpha3/dist/css/bootstrap.min.css" rel="stylesheet" />
  <link href="https://fonts.googleapis.com/css2?family=Poppins:wght@300;400;500;600;700;800&display=swap" rel="stylesheet" />
  <link rel="stylesheet" href="css/style.css" />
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
    <div class="left-section"></div>

    <!-- Right Section -->
    <div class="right-section d-flex flex-column align-items-center">
      <div class="login-card card p-4 shadow-lg">
        <h2 class="text-center mb-4 text-primary">Reset Password</h2>

        <?php
        if (isset($_SESSION['success'])) {
          echo "<div class='alert alert-success'>" . $_SESSION['success'] . "</div>";
          unset($_SESSION['success']);
        }
        if (isset($_SESSION['error'])) {
          echo "<div class='alert alert-danger'>" . $_SESSION['error'] . "</div>";
          unset($_SESSION['error']);
        }
        ?>

        <form action="forget_password.php" method="POST" id="resetPasswordForm">
          <div class="mb-3">
            <label for="emp_id" class="form-label fw-bold">Employee ID</label>
            <input type="number" class="form-control" id="emp_id" name="emp_id" placeholder="Enter your Employee ID" required>
          </div>

          <div class="mb-3 password-container">
            <label for="new_password" class="form-label fw-bold">New Password</label>
            <div class="input-group">
              <input type="password" class="form-control" id="new_password" name="new_password" placeholder="Enter your new password" required>
              <button class="btn btn-outline-secondary" type="button" id="togglePassword">
                <svg xmlns="http://www.w3.org/2000/svg" width="16" height="16" fill="currentColor" class="bi bi-eye" viewBox="0 0 16 16">
                  <path d="M16 8s-3-5.5-8-5.5S0 8 0 8s3 5.5 8 5.5S16 8 16 8zM1.173 8a13.133 13.133 0 0 1 1.66-2.043C4.12 4.668 5.88 3.5 8 3.5c2.12 0 3.879 1.168 5.168 2.457A13.133 13.133 0 0 1 14.828 8c-.058.087-.122.183-.195.288-.335.48-.83 1.12-1.465 1.755C11.879 11.332 10.119 12.5 8 12.5c-2.12 0-3.879-1.168-5.168-2.457A13.134 13.134 0 0 1 1.172 8z" />
                  <path d="M8 5.5a2.5 2.5 0 1 0 0 5 2.5 2.5 0 0 0 0-5zM4.5 8a3.5 3.5 0 1 1 7 0 3.5 3.5 0 0 1-7 0z" />
                </svg>
              </button>
            </div>
            <div class="password-strength-meter mt-2">
              <div class="progress" style="height: 5px;">
                <div id="passwordStrengthFill" class="progress-bar" role="progressbar" style="width: 0%"></div>
              </div>
              <small id="passwordStrengthText" class="form-text"></small>
            </div>
          </div>

          <div class="form-check mb-3">
            <input type="checkbox" class="form-check-input" id="admin_password" name="admin_password">
            <label for="admin_password" class="form-check-label">Change Admin Password</label>
          </div>

          <button type="submit" class="btn btn-danger w-100">Reset Password</button>
        </form>

        <div class="mt-3 text-center">
          <p><a href="login.php" class="text-decoration-none">Back to Login</a></p>
        </div>
      </div>

      <!-- Return to Homepage Button -->
      <a href="index.php" class="btn btn-secondary mt-3" style="width: 400px;">Return to Homepage</a>
    </div>
  </div>

  <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0-alpha3/dist/js/bootstrap.bundle.min.js"></script>
  <script src="js/forget_pass.js"></script>
<script src="https://code.jquery.com/jquery-3.6.0.min.js"></script>
<script src="js/employee_autofill.js?v=20260908_1"></script>
</body>

</html>
