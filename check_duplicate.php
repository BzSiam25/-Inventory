<?php
include 'C:/Users/user/inventory/inventory/config.php';
$stmt = $pdo->prepare("SELECT * FROM employee_info WHERE emp_id = ?");
$stmt->execute(["18003835"]);
$row = $stmt->fetch(PDO::FETCH_ASSOC);
if ($row) {
    echo "ID found: " . json_encode($row) . "\n";
} else {
    echo "ID NOT found.\n";
}
?>
