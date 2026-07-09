<?php
// get_user_info.php
header('Content-Type: application/json');
include('config.php');

if (isset($_GET['emp_id'])) {
    $emp_id = $_GET['emp_id'];

    try {
        // 1. Check employee_info
        $sql = "SELECT name, designation, department, company FROM employee_info WHERE emp_id = :emp_id LIMIT 1";
        $stmt = $pdo->prepare($sql);
        $stmt->execute([':emp_id' => $emp_id]);
        $user = $stmt->fetch(PDO::FETCH_ASSOC);

        // 2. Check laptop table (existing user)
        if (!$user) {
            $sql = "SELECT existing_user as name, existing_user_designation as designation, existing_dept as department, existing_company as company FROM laptop WHERE existing_user_id = :emp_id AND existing_user IS NOT NULL AND existing_user != '' LIMIT 1";
            $stmt = $pdo->prepare($sql);
            $stmt->execute([':emp_id' => $emp_id]);
            $user = $stmt->fetch(PDO::FETCH_ASSOC);
        }

        // 3. Check laptop table (purchased for)
        if (!$user) {
            $sql = "SELECT purchased_for_user as name, '' as designation, purchased_for_dept as department, existing_company as company FROM laptop WHERE purchased_for_user_id = :emp_id AND purchased_for_user IS NOT NULL AND purchased_for_user != '' LIMIT 1";
            $stmt = $pdo->prepare($sql);
            $stmt->execute([':emp_id' => $emp_id]);
            $user = $stmt->fetch(PDO::FETCH_ASSOC);
        }

        // 4. Check desktop_pc table (existing user)
        if (!$user) {
            $sql = "SELECT existing_user_name as name, existing_user_designation as designation, existing_dept as department, location as company FROM desktop_pc WHERE existing_user_id = :emp_id AND existing_user_name IS NOT NULL AND existing_user_name != '' LIMIT 1";
            $stmt = $pdo->prepare($sql);
            $stmt->execute([':emp_id' => $emp_id]);
            $user = $stmt->fetch(PDO::FETCH_ASSOC);
        }
        
        // 5. Check desktop_pc table (purchased for)
        if (!$user) {
            $sql = "SELECT purchased_for_user as name, purchased_for_user_designation as designation, purchased_for_dept as department, location as company FROM desktop_pc WHERE purchased_for_user_id = :emp_id AND purchased_for_user IS NOT NULL AND purchased_for_user != '' LIMIT 1";
            $stmt = $pdo->prepare($sql);
            $stmt->execute([':emp_id' => $emp_id]);
            $user = $stmt->fetch(PDO::FETCH_ASSOC);
        }

        // 6. Check users table
        if (!$user) {
            $sql = "SELECT name, '' as designation, '' as department, factory_name as company FROM users WHERE emp_id = :emp_id AND name IS NOT NULL LIMIT 1";
            $stmt = $pdo->prepare($sql);
            $stmt->execute([':emp_id' => $emp_id]);
            $user = $stmt->fetch(PDO::FETCH_ASSOC);
        }

        if ($user) {
            // Save to employee_info for next time
            try {
                $insert = $pdo->prepare("INSERT IGNORE INTO employee_info (emp_id, name, designation, department, company) VALUES (:emp_id, :name, :designation, :department, :company)");
                $insert->execute([
                    ':emp_id' => $emp_id,
                    ':name' => $user['name'] ?? '',
                    ':designation' => $user['designation'] ?? '',
                    ':department' => $user['department'] ?? '',
                    ':company' => $user['company'] ?? ''
                ]);
            } catch (Exception $e) {}

            echo json_encode(['status' => 'success', 'data' => $user]);
        } else {
            echo json_encode(['status' => 'error', 'message' => 'User ID not found in master database']);
        }
    } catch (PDOException $e) {
        echo json_encode(['status' => 'error', 'message' => 'Database error: ' . $e->getMessage()]);
    }
}
?>
