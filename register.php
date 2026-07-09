<?php
session_start();
include('config.php');

$success_message = $error_message = "";

if ($_SERVER['REQUEST_METHOD'] == 'POST') {
    $data = [
        'emp_id' => $_POST['emp_id'],
        'name' => $_POST['name'],
        'password' => $_POST['password'],
        'factory_name' => isset($_POST['factory_name']) ? $_POST['factory_name'] : null,
        'designation' => isset($_POST['designation']) ? $_POST['designation'] : '',
        'department' => isset($_POST['department']) ? $_POST['department'] : ''
    ];

    $is_admin = isset($_POST['is_admin']) ? true : false;
    $table = $is_admin ? 'admin' : 'users';

    $check_sql = "SELECT COUNT(*) FROM `$table` WHERE emp_id = :emp_id";
    $stmt = $pdo->prepare($check_sql);
    $stmt->execute([':emp_id' => $data['emp_id']]);
    $emp_exists = $stmt->fetchColumn();

    if ($emp_exists > 0) {
        $_SESSION['error'] = "This Employee ID is already registered" . ($is_admin ? " as an admin." : ".");
    } else {
        // Fetch valid columns for the target table to make insert dynamic
        $col_stmt = $pdo->query("DESCRIBE `$table`");
        $valid_columns = $col_stmt->fetchAll(PDO::FETCH_COLUMN);

        // Filter data to only include valid columns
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
            $_SESSION['success'] = ($is_admin ? "Admin" : "User") . " registration successful! Redirecting to login...";
            if ($is_admin) {
                header("Refresh: 3; URL=login.php");
                header("Location: register.php?success=1");
                exit;
            }
        } else {
            $_SESSION['error'] = "Error: Could not register the " . ($is_admin ? "admin." : "user.");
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
    <title>Register - IT Asset Management</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0-alpha3/dist/css/bootstrap.min.css" rel="stylesheet" />
    <link href="https://fonts.googleapis.com/css2?family=Outfit:wght@300;400;500;600;700;800&display=swap" rel="stylesheet" />
    <link rel="stylesheet" href="css/style.css" />
    <style>
    /* Premium Glassmorphic Overrides */
    body, html {
      margin: 0;
      padding: 0;
      height: 100vh;
      width: 100vw;
      font-family: 'Outfit', sans-serif;
      overflow: hidden;
      background: #EBEBEB;
    }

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
      max-width: 450px;
    }
    
    .navbar { display: none !important; }

    .brand-logo-container {
      text-align: center;
      margin-bottom: 20px;
      animation: fadeInDown 0.8s ease forwards;
    }

    .brand-logo-container img {
      max-height: 40px;
      margin-bottom: 10px;
    }
    
    .brand-logo-container h3 {
      color: #0f172a;
      font-weight: 700;
      font-size: 1.5rem;
      letter-spacing: 0.5px;
    }

    .login-card {
      background: #ffffff !important;
      border: 1px solid #cbd5e1 !important;
      border-radius: 20px !important;
      padding: 25px 25px !important;
      box-shadow: 0 10px 15px -3px rgba(0, 0, 0, 0.1) !important;
      color: #0f172a;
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
      color: #0f172a !important;
      border-bottom: none !important;
      font-weight: 700;
      font-size: 1.7rem !important;
      margin-bottom: 20px !important;
      padding-bottom: 0 !important;
    }

    .form-label {
      color: #000000;
      font-weight: 700 !important;
      font-size: 0.85rem !important;
      margin-bottom: 2px !important;
    }

    .form-control, .form-select {
      background: #f8fafc !important;
      border: 1px solid #cbd5e1 !important;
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
      background: #ffffff !important;
      border-color: #3b82f6 !important;
      box-shadow: 0 0 0 4px rgba(59, 130, 246, 0.25) !important;
      color: #000000 !important;
    }

    .form-select option {
      background-color: #ffffff;
      color: #000000;
    }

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
      background: #ffffff !important;
      border: 1px solid #cbd5e1 !important;
      color: #0f172a !important;
      border-radius: 10px !important;
      padding: 10px !important;
      transition: all 0.3s ease !important;
      font-weight: 600 !important;
    }

    .btn-secondary:hover {
      background: #f1f5f9 !important;
    }

    .form-check-label {
      color: #000000;
      font-weight: 600;
      font-size: 0.9rem;
    }

    /* Fix spacing for the register specific components */
    .password-strength-meter { margin-top: 5px; }
    .progress { height: 4px; border-radius: 2px; }
    #passwordStrengthText { font-size: 0.75rem; color: #000; font-weight: 600; }
    </style>
</head>

<body>
    <div class="main-container">
        
        <div class="brand-logo-container">
            <img src="img/logo.png" alt="Purbani Logo">
            <h3>Asset Management</h3>
        </div>

        <div class="right-section d-flex flex-column align-items-center">
            <div class="login-card card w-100">
                <h2 class="text-center">Create Account</h2>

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
                    <div class="mb-2">
                        <label for="emp_id" class="form-label">Employee ID</label>
                        <input type="number" class="form-control" id="emp_id" name="emp_id" required placeholder="Enter your ID" />
                    </div>

                    <div class="mb-2">
                        <label for="name" class="form-label">Name</label>
                        <input type="text" class="form-control" id="name" name="name" required placeholder="Enter your name" />
                    </div>

                    <div class="row">
                        <div class="col-md-6 mb-2">
                            <label for="designation" class="form-label">Designation</label>
                            <input type="text" class="form-control" id="designation" name="designation" placeholder="Enter designation" />
                        </div>
                        <div class="col-md-6 mb-2">
                            <label for="department" class="form-label">Department</label>
                            <input type="text" class="form-control" id="department" name="department" placeholder="Enter department" />
                        </div>
                    </div>

                    <div class="mb-2">
                        <label for="password" class="form-label">Password</label>
                        <div class="input-group">
                            <input type="password" class="form-control password-input" id="password" name="password" required placeholder="Enter your password" />
                        </div>
                        <div class="password-strength-meter">
                            <div class="progress">
                                <div id="passwordStrengthFill" class="progress-bar" role="progressbar"></div>
                            </div>
                            <small id="passwordStrengthText" class="form-text"></small>
                        </div>
                    </div>

                    <div class="mb-2" id="factory-select">
                        <label for="factory_name" class="form-label">Select Company</label>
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

                    <div class="form-check mb-3 mt-2">
                        <input class="form-check-input" type="checkbox" name="is_admin" id="is_admin">
                        <label class="form-check-label" for="is_admin">Register as Admin</label>
                    </div>

                    <button type="submit" class="btn btn-primary w-100">Register Account</button>
                </form>

                <div class="mt-2 text-center" style="font-size: 0.85rem;">
                    <p class="mb-0" style="color: #000000; font-weight: 700;">Already have an account? <a href="login.php" class="text-decoration-none fw-bold" style="color: #1d4ed8;">Login</a></p>
                </div>
            </div>

            <!-- Return to Homepage Button -->
            <a href="index.php" class="btn btn-secondary mt-3 w-100">Return to Homepage</a>
        </div>
    </div>

    <script src="js/register.js"></script>
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0-alpha3/dist/js/bootstrap.bundle.min.js"></script>
<script src="https://code.jquery.com/jquery-3.6.0.min.js"></script>
<script src="js/employee_autofill.js"></script>
</body>

</html>
