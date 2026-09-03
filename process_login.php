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

        // If user is found
        if ($user) {
            // Start a session and set session variables
            session_start();
            $_SESSION['logged_in'] = true;
            $_SESSION['emp_id'] = $emp_id;

            if ($is_admin) {
                $_SESSION['is_admin'] = 1;
                $_SESSION['role'] = 'admin';
                try {
                    $ip = $_SERVER['REMOTE_ADDR'] ?? '127.0.0.1';
                    $ua = substr($_SERVER['HTTP_USER_AGENT'] ?? '', 0, 250);
                    $log_stmt = $pdo->prepare("INSERT INTO user_logs (emp_id, user_name, role, company_code, action_type, description, ip_address, user_agent) VALUES (?, ?, 'Super Admin', 'HO', 'Login', 'Super Admin signed in to system', ?, ?)");
                    $log_stmt->execute([$emp_id, $user['name'] ?? 'Admin User', $ip, $ua]);
                } catch (Exception $e) {}
                $response = array('status' => 'success', 'message' => 'Admin login successful.');
            } else {
                $_SESSION['is_admin'] = false;
                $_SESSION['factory_name'] = $factory_name;
                try {
                    $ip = $_SERVER['REMOTE_ADDR'] ?? '127.0.0.1';
                    $ua = substr($_SERVER['HTTP_USER_AGENT'] ?? '', 0, 250);
                    $log_stmt = $pdo->prepare("INSERT INTO user_logs (emp_id, user_name, role, company_code, action_type, description, ip_address, user_agent) VALUES (?, ?, 'Company Moderator', ?, 'Login', CONCAT('Moderator signed in to ', ?), ?, ?)");
                    $log_stmt->execute([$emp_id, $user['name'] ?? 'Company User', $factory_name, $factory_name, $ip, $ua]);
                } catch (Exception $e) {}
                $response = array('status' => 'success', 'message' => 'User login successful.');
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
