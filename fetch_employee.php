<?php
require 'config.php';

if(isset($_POST['emp_id'])) {
    $emp_id = $_POST['emp_id'];

    try {
        $sql = "SELECT name, section, designation, department, company, date_of_joining FROM employee_info WHERE emp_id = :emp_id LIMIT 1";
        $stmt = $pdo->prepare($sql);
        $stmt->execute([':emp_id' => $emp_id]);
        $user = $stmt->fetch(PDO::FETCH_ASSOC);
        $original_user = $user;

        // If not found, or name is 'Migrated User', check other sources for a better name
        if (!$user || $user['name'] === 'Migrated User') {
            $found_better = false;
            
            // 2. Check laptop table (existing user)
            $sql = "SELECT existing_user as name, '' as section, existing_user_designation as designation, existing_dept as department, existing_company as company FROM laptop WHERE existing_user_id = :emp_id AND existing_user IS NOT NULL AND existing_user != '' AND existing_user != 'Migrated User' LIMIT 1";
            $stmt = $pdo->prepare($sql);
            $stmt->execute([':emp_id' => $emp_id]);
            $tmp_user = $stmt->fetch(PDO::FETCH_ASSOC);
            if ($tmp_user) { $user = $tmp_user; $found_better = true; }

            // 3. Check laptop table (purchased for)
            if (!$found_better) {
                $sql = "SELECT purchased_for_user as name, '' as section, '' as designation, purchased_for_dept as department, existing_company as company FROM laptop WHERE purchased_for_user_id = :emp_id AND purchased_for_user IS NOT NULL AND purchased_for_user != '' AND purchased_for_user != 'Migrated User' LIMIT 1";
                $stmt = $pdo->prepare($sql);
                $stmt->execute([':emp_id' => $emp_id]);
                $tmp_user = $stmt->fetch(PDO::FETCH_ASSOC);
                if ($tmp_user) { $user = $tmp_user; $found_better = true; }
            }

            // 4. Check desktop_pc table (existing user)
            if (!$found_better) {
                $sql = "SELECT existing_user_name as name, '' as section, existing_user_designation as designation, existing_dept as department, location as company FROM desktop_pc WHERE existing_user_id = :emp_id AND existing_user_name IS NOT NULL AND existing_user_name != '' AND existing_user_name != 'Migrated User' LIMIT 1";
                $stmt = $pdo->prepare($sql);
                $stmt->execute([':emp_id' => $emp_id]);
                $tmp_user = $stmt->fetch(PDO::FETCH_ASSOC);
                if ($tmp_user) { $user = $tmp_user; $found_better = true; }
            }
            
            // 5. Check desktop_pc table (purchased for)
            if (!$found_better) {
                $sql = "SELECT purchased_for_user as name, '' as section, purchased_for_user_designation as designation, purchased_for_dept as department, location as company FROM desktop_pc WHERE purchased_for_user_id = :emp_id AND purchased_for_user IS NOT NULL AND purchased_for_user != '' AND purchased_for_user != 'Migrated User' LIMIT 1";
                $stmt = $pdo->prepare($sql);
                $stmt->execute([':emp_id' => $emp_id]);
                $tmp_user = $stmt->fetch(PDO::FETCH_ASSOC);
                if ($tmp_user) { $user = $tmp_user; $found_better = true; }
            }

            // 6. Check users table
            if (!$found_better) {
                $sql = "SELECT name, '' as section, '' as designation, '' as department, factory_name as company FROM users WHERE emp_id = :emp_id AND name IS NOT NULL AND name != '' AND name != 'Migrated User' LIMIT 1";
                $stmt = $pdo->prepare($sql);
                $stmt->execute([':emp_id' => $emp_id]);
                $tmp_user = $stmt->fetch(PDO::FETCH_ASSOC);
                if ($tmp_user) { $user = $tmp_user; $found_better = true; }
            }

            // Fallback to original placeholder if no better record found
            if (!$found_better && $original_user) {
                $user = $original_user;
            }
        }

        if ($user) {
            try {
                $insert = $pdo->prepare("INSERT INTO employee_info (emp_id, name, section, designation, department, company) 
                                         VALUES (:emp_id, :name, :section, :designation, :department, :company)
                                         ON DUPLICATE KEY UPDATE 
                                         name = IF(name = 'Migrated User' OR name = '' OR name IS NULL, VALUES(name), name),
                                         section = IF(section = '' OR section IS NULL, VALUES(section), section),
                                         designation = IF(designation = 'Pending' OR designation = '' OR designation IS NULL, VALUES(designation), designation),
                                         department = IF(department = 'Pending' OR department = '' OR department IS NULL, VALUES(department), department),
                                         company = IF(company = 'Unknown' OR company = '' OR company IS NULL, VALUES(company), company)");
                $insert->execute([
                    ':emp_id' => $emp_id,
                    ':name' => $user['name'] ?? '',
                    ':section' => $user['section'] ?? '',
                    ':designation' => $user['designation'] ?? '',
                    ':department' => $user['department'] ?? '',
                    ':company' => $user['company'] ?? ''
                ]);
            } catch (Exception $e) {}

            echo json_encode(['status' => 'success', 'data' => $user]);
        } else {
            echo json_encode(['status' => 'error']);
        }
    } catch (PDOException $e) {
        echo json_encode(['status' => 'error']);
    }
}
?>
