<?php
session_start();
include('config.php');

$success_message = $error_message = "";

if ($_SERVER['REQUEST_METHOD'] == 'POST') {
    $emp_id = $_POST['emp_id'];
    $name = $_POST['name'];
    $password = $_POST['password'];
    $factory_name = isset($_POST['factory_name']) ? $_POST['factory_name'] : null;
    $designation = isset($_POST['designation']) ? $_POST['designation'] : '';
    $department = isset($_POST['department']) ? $_POST['department'] : '';
    $is_admin = isset($_POST['is_admin']) ? true : false;

    if ($is_admin) {
        $check_sql = "SELECT COUNT(*) FROM admin WHERE emp_id = :emp_id";
        $stmt = $pdo->prepare($check_sql);
        $stmt->bindParam(':emp_id', $emp_id);
        $stmt->execute();
        $emp_exists = $stmt->fetchColumn();

        if ($emp_exists > 0) {
            $_SESSION['error'] = "This Employee ID is already registered as an admin.";
        } else {
            $sql = "INSERT INTO admin (emp_id, name, password) VALUES (:emp_id, :name, :password)";
            $stmt = $pdo->prepare($sql);
            $stmt->bindParam(':emp_id', $emp_id);
            $stmt->bindParam(':name', $name);
            $stmt->bindParam(':password', $password);

            if ($stmt->execute()) {
                $_SESSION['success'] = "Admin registration successful! Redirecting to login...";
                header("Refresh: 3; URL=login.php"); // Redirect after 3 seconds
                header("Location: register.php?success=1"); // Prevent form resubmission
                exit;
            } else {
                $_SESSION['error'] = "Error: Could not register the admin.";
            }
        }
    } else {
        $check_sql = "SELECT COUNT(*) FROM users WHERE emp_id = :emp_id";
        $stmt = $pdo->prepare($check_sql);
        $stmt->bindParam(':emp_id', $emp_id);
        $stmt->execute();
        $emp_exists = $stmt->fetchColumn();

        if ($emp_exists > 0) {
            $_SESSION['error'] = "This Employee ID is already registered.";
        } else {
            $sql = "INSERT INTO users (emp_id, name, password, factory_name, designation, department) VALUES (:emp_id, :name, :password, :factory_name, :designation, :department)";
            $stmt = $pdo->prepare($sql);
            $stmt->bindParam(':emp_id', $emp_id);
            $stmt->bindParam(':name', $name);
            $stmt->bindParam(':password', $password);
            $stmt->bindParam(':factory_name', $factory_name);
            $stmt->bindParam(':designation', $designation);
            $stmt->bindParam(':department', $department);

            if ($stmt->execute()) {
                $_SESSION['success'] = "User registration successful! Redirecting to login...";
            } else {
                $_SESSION['error'] = "Error: Could not register the user.";
            }
        }
    }

    header("Location: register.php"); // redirect to prevent resubmission
    exit;
}
?>


<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8" />
    <meta name="viewport" content="width=device-width, initial-scale=1.0" />
    <title>Register</title>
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
        <div class="left-section">
            <!-- Optional image or background can go here -->
        </div>

        <!-- Right Section -->
        <div class="right-section d-flex flex-column align-items-center">
            <div class="login-card card p-4 shadow-lg">
                <h2 class="text-center mb-4 text-primary">Register</h2>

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

                <form action="register.php" method="POST" id="registerForm">
                    <div class="mb-3">
                        <label for="emp_id" class="form-label fw-bold">Employee ID</label>
                        <input type="number" class="form-control" id="emp_id" name="emp_id" required placeholder="Enter your ID" />
                    </div>

                    <div class="mb-3">
                        <label for="name" class="form-label fw-bold">Name</label>
                        <input type="text" class="form-control" id="name" name="name" required placeholder="Enter your name" />
                    </div>

                    <div class="row">
                        <div class="col-md-6 mb-3">
                            <label for="designation" class="form-label fw-bold">Designation</label>
                            <input type="text" class="form-control" id="designation" name="designation" placeholder="Enter designation" />
                        </div>
                        <div class="col-md-6 mb-3">
                            <label for="department" class="form-label fw-bold">Department</label>
                            <input type="text" class="form-control" id="department" name="department" placeholder="Enter department" />
                        </div>
                    </div>

                    <div class="mb-3">
                        <label for="password" class="form-label fw-bold">Password</label>
                        <div class="input-group">
                            <input type="password" class="form-control password-input" id="password" name="password" required placeholder="Enter your password" />
                        </div>
                        <div class="password-strength-meter mt-2">
                            <div class="progress">
                                <div id="passwordStrengthFill" class="progress-bar" role="progressbar"></div>
                            </div>
                            <small id="passwordStrengthText" class="form-text"></small>
                        </div>
                    </div>

                    <div class="mb-3" id="factory-select">
                        <label for="factory_name" class="form-label fw-bold">Select Company</label>
                        <select class="form-select" id="factory_name" name="factory_name">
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

                    <div class="form-check mb-3">
                        <input class="form-check-input" type="checkbox" name="is_admin" id="is_admin">
                        <label class="form-check-label" for="is_admin">Register as Admin</label>
                    </div>

                    <button type="submit" class="btn btn-primary w-100">Register Account</button>
                </form>

                <div class="mt-3 text-center">
                    <p>Already have an account? <a href="login.php" class="text-decoration-none">Login</a></p>
                </div>
            </div>

            <!-- Return to Homepage Button -->
            <a href="index.php" class="btn btn-secondary mt-3" style="width: 400px;">Return to Homepage</a>
        </div>
    </div>

    <script src="js/register.js"></script>
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0-alpha3/dist/js/bootstrap.bundle.min.js"></script>
</body>

</html>