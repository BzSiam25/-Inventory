<?php
include 'C:/Users/user/inventory/inventory/config.php';
try {
    $stmt = $pdo->prepare("SELECT existing_user_designation, existing_dept FROM laptop WHERE existing_user_id = :emp_id LIMIT 1");
    $stmt->execute(['emp_id' => '18003835']);
    $user = $stmt->fetch(PDO::FETCH_ASSOC);
    if ($user) {
        print_r($user);
    } else {
        echo "No laptop entry found for this ID.";
    }
} catch (Exception $e) {
    echo "Error: " . $e->getMessage();
}
?>
