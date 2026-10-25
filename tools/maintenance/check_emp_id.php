<?php
// check_emp_id.php

// Include the database connection
include('config.php');

if (isset($_POST['emp_id'])) {
    $emp_id = $_POST['emp_id'];

    // Check if the emp_id exists in the database
    $sql = "SELECT COUNT(*) FROM users WHERE emp_id = :emp_id";
    $stmt = $pdo->prepare($sql);
    $stmt->bindParam(':emp_id', $emp_id);
    $stmt->execute();
    $emp_exists = $stmt->fetchColumn();

    // Respond with 'exists' or 'not exists'
    echo $emp_exists > 0 ? 'exists' : 'not exists';
}
?>
