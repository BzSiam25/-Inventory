<?php
// Initialize response array
$response = array('status' => 'error', 'message' => 'Invalid credentials.');

// Check if the form was submitted via POST
if ($_SERVER['REQUEST_METHOD'] == 'POST') {
    try {
        // Include the database connection
        include('config.php');

        // Get the form data
        $emp_id = $_POST['emp_id'];
        $password = $_POST['password'];
        $is_admin = isset($_POST['login_role']) && $_POST['login_role'] === 'admin';

        if ($is_admin) {
            // Check in the admin table
            $sql = "SELECT * FROM admin WHERE emp_id = :emp_id AND password = :password";
            $stmt = $pdo->prepare($sql);
            $stmt->bindParam(':emp_id', $emp_id);
            $stmt->bindParam(':password', $password);
        } else {
            // Check in the users table
            $factory_name = $_POST['factory_name'] ?? '';
            $sql = "SELECT * FROM users WHERE emp_id = :emp_id AND password = :password AND factory_name = :factory_name";
            $stmt = $pdo->prepare($sql);
            $stmt->bindParam(':emp_id', $emp_id);
            $stmt->bindParam(':password', $password);
            $stmt->bindParam(':factory_name', $factory_name);
        }

        $stmt->execute();
        $user = $stmt->fetch(PDO::FETCH_ASSOC);

        // Fallback for Admin tab: if not found in admin table, check users table for role='admin'
        $is_company_admin_login = false;
        if (!$user && $is_admin) {
            $stmt_ca = $pdo->prepare("SELECT * FROM users WHERE emp_id = :emp_id AND password = :password AND role = 'admin'");
            $stmt_ca->bindParam(':emp_id', $emp_id);
            $stmt_ca->bindParam(':password', $password);
            $stmt_ca->execute();
            $user = $stmt_ca->fetch(PDO::FETCH_ASSOC);
            if ($user) {
                $is_company_admin_login = true;
                $factory_name = $user['factory_name'] ?? 'HO';
            }
        }

        // If user is found
        if ($user) {
            // Start a session and set session variables
            session_start();
            $_SESSION['logged_in'] = true;
            $_SESSION['emp_id'] = $emp_id;

            if ($is_admin && !$is_company_admin_login) {
                $_SESSION['is_admin'] = 1;
                $_SESSION['is_super_admin'] = 1;
                $_SESSION['role'] = 'super_admin';
                $_SESSION['factory_name'] = 'HO';
                $_SESSION['branch'] = 'HO';
                $_SESSION['name'] = $user['name'] ?? 'Admin User';
                try {
                    $ip = $_SERVER['REMOTE_ADDR'] ?? '127.0.0.1';
                    $ua = substr($_SERVER['HTTP_USER_AGENT'] ?? '', 0, 250);
                    $log_stmt = $pdo->prepare("INSERT INTO user_logs (emp_id, user_name, role, company_code, action_type, description, ip_address, user_agent) VALUES (?, ?, 'Super Admin', 'HO', 'Login', 'Super Admin signed in to system', ?, ?)");
                    $log_stmt->execute([$emp_id, $user['name'] ?? 'Admin User', $ip, $ua]);
                } catch (Exception $e) {}
                $response = array('status' => 'success', 'message' => 'Super Admin login successful.');
            } else {
                $user_role = ($user['role'] ?? '') === 'admin' ? 'admin' : 'moderator';
                $is_ca = ($user_role === 'admin') ? 1 : 0;
                $_SESSION['is_admin'] = $is_ca;
                $_SESSION['is_super_admin'] = 0;
                $_SESSION['role'] = $user_role;
                $_SESSION['factory_name'] = $user['factory_name'] ?? ($factory_name ?? '');
                $_SESSION['branch'] = $_SESSION['factory_name'];
                $_SESSION['name'] = $user['name'] ?? 'Company User';
                try {
                    $ip = $_SERVER['REMOTE_ADDR'] ?? '127.0.0.1';
                    $ua = substr($_SERVER['HTTP_USER_AGENT'] ?? '', 0, 250);
                    $role_title = ($user_role === 'admin') ? 'Company Admin' : 'Company Moderator';
                    $log_desc = ($user_role === 'admin') ? "Company Admin signed in to {$_SESSION['factory_name']}" : "Moderator signed in to {$_SESSION['factory_name']}";
                    $log_stmt = $pdo->prepare("INSERT INTO user_logs (emp_id, user_name, role, company_code, action_type, description, ip_address, user_agent) VALUES (?, ?, ?, ?, 'Login', ?, ?, ?)");
                    $log_stmt->execute([$emp_id, $user['name'] ?? 'Company User', $role_title, $_SESSION['factory_name'], $log_desc, $ip, $ua]);
                } catch (Exception $e) {}
                $response = array('status' => 'success', 'message' => ($user_role === 'admin' ? 'Company Admin' : 'User') . ' login successful.');
            }
        } else {
            // Return error response if no matching records are found
            $response = array('status' => 'error', 'message' => 'Invalid Employee ID or Password.');
        }
    } catch (Exception $e) {
        $response = array('status' => 'error', 'message' => 'Database error: ' . $e->getMessage());
    }
} else {
    // Return error if POST method is not used
    $response = array('status' => 'error', 'message' => 'Invalid request.');
}

// Send the response as JSON
header('Content-Type: application/json');
echo json_encode($response);
exit;
