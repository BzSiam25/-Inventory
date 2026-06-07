<?php
// Include the database connection
include('config.php');

// Initialize response array
$response = array('status' => 'error', 'message' => 'Invalid credentials.');

// Check if the form was submitted via POST
if ($_SERVER['REQUEST_METHOD'] == 'POST') {
  // Get the form data
  $emp_id = $_POST['emp_id'];
  $password = $_POST['password'];
  $is_admin = filter_var($_POST['admin_login'], FILTER_VALIDATE_BOOLEAN);

  try {
    if ($is_admin) {
      // Check in the admin table
      $sql = "SELECT * FROM admin WHERE emp_id = :emp_id AND password = :password";
      $stmt = $pdo->prepare($sql);
      $stmt->bindParam(':emp_id', $emp_id);
      $stmt->bindParam(':password', $password);
    } else {
      // Check in the users table
      $factory_name = $_POST['factory_name'];
      $sql = "SELECT * FROM users WHERE emp_id = :emp_id AND password = :password AND factory_name = :factory_name";
      $stmt = $pdo->prepare($sql);
      $stmt->bindParam(':emp_id', $emp_id);
      $stmt->bindParam(':password', $password);
      $stmt->bindParam(':factory_name', $factory_name);
    }

    $stmt->execute();

    // If user is found
    if ($stmt->rowCount() > 0) {
      // Fetch user details
      $user = $stmt->fetch(PDO::FETCH_ASSOC);

      // Start a session and set session variables
      session_start();
      $_SESSION['logged_in'] = true;
      $_SESSION['emp_id'] = $emp_id;

      if ($is_admin) {
        $_SESSION['is_admin'] = true;
        $response = array('status' => 'success', 'message' => 'Admin login successful.');
      } else {
        $_SESSION['is_admin'] = false;
        $_SESSION['factory_name'] = $factory_name;
        $response = array('status' => 'success', 'message' => 'User login successful.');
      }
    } else {
      // Return error response if no matching records are found
      $response = array('status' => 'error', 'message' => 'Invalid Employee ID or Password.');
    }
  } catch (Exception $e) {
    $response = array('status' => 'error', 'message' => 'An error occurred: ' . $e->getMessage());
  }
} else {
  // Return error if POST method is not used
  $response = array('status' => 'error', 'message' => 'Invalid request.');
}

// Send the response as JSON
echo json_encode($response);
exit;
