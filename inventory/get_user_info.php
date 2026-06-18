<?php
// get_user_info.php
header('Content-Type: application/json');
include('config.php');

if (isset($_GET['emp_id'])) {
    $emp_id = $_GET['emp_id'];

    try {
        // Optimized Search: Query ONLY the centralized employee_info table
        $sql = "SELECT name, designation, department, company FROM employee_info WHERE emp_id = :emp_id LIMIT 1";
        $stmt = $pdo->prepare($sql);
        $stmt->bindParam(':emp_id', $emp_id, PDO::PARAM_INT);
        $stmt->execute();
        $user = $stmt->fetch(PDO::FETCH_ASSOC);

        if ($user) {
            echo json_encode(['status' => 'success', 'data' => $user]);
        } else {
            echo json_encode(['status' => 'error', 'message' => 'User ID not found in master database']);
        }
    } catch (PDOException $e) {
        echo json_encode(['status' => 'error', 'message' => 'Database error: ' . $e->getMessage()]);
    }
}
?>
