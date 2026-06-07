<?php
include 'C:/Users/user/inventory/inventory/config.php';
try {
    $stmt = $pdo->prepare("SELECT * FROM users WHERE emp_id = :emp_id");
    $stmt->execute(['emp_id' => '18003835']);
    $user = $stmt->fetch(PDO::FETCH_ASSOC);
    if ($user) {
        print_r($user);
    } else {
        echo "User not found in live DB.";
    }
} catch (Exception $e) {
    echo "Error: " . $e->getMessage();
}
?>
