<?php
include 'C:/Users/user/inventory/config.php';
try {
    $stmt = $pdo->prepare("UPDATE users SET designation = 'Assistant Officer', department = 'IT' WHERE emp_id = '18003835'");
    $stmt->execute();
    echo "Updated info for User 18003835.";
} catch (Exception $e) {
    echo "Error: " . $e->getMessage();
}
?>

