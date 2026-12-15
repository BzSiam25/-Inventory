<?php
require_once __DIR__ . '/product_requisition_beneficiaries.php';
// get_user_info.php
header('Content-Type: application/json');
require 'config.php';

$emp_id = '';
if (isset($_POST['emp_id'])) {
    $emp_id = trim((string)$_POST['emp_id']);
} elseif (isset($_GET['emp_id'])) {
    $emp_id = trim((string)$_GET['emp_id']);
} else {
    $raw_input = file_get_contents('php://input');
    if (!empty($raw_input)) {
        $json_data = json_decode($raw_input, true);
        if (isset($json_data['emp_id'])) {
            $emp_id = trim((string)$json_data['emp_id']);
        }
    }
}

if ($emp_id !== '') {
    try {
        // 1. Check employee_info
        $sql = "SELECT emp_id, name, section, designation, department, company, date_of_joining FROM employee_info WHERE emp_id = :emp_id LIMIT 1";
        $stmt = $pdo->prepare($sql);
        $stmt->execute([':emp_id' => $emp_id]);
        $user = $stmt->fetch(PDO::FETCH_ASSOC);
        $original_user = $user;

        // If not found, or name is 'Migrated User', check other sources for a better name
        if (!$user || empty($user['name']) || $user['name'] === 'Migrated User') {
            $found_better = false;
            
            // 2. Check laptop table (existing user)
            $sql = "SELECT existing_user as name, existing_section as section, existing_user_designation as designation, existing_dept as department, existing_company as company FROM laptop WHERE existing_user_id = :emp_id AND existing_user IS NOT NULL AND existing_user != '' AND existing_user != 'Migrated User' LIMIT 1";
            $stmt = $pdo->prepare($sql);
            $stmt->execute([':emp_id' => $emp_id]);
            $tmp_user = $stmt->fetch(PDO::FETCH_ASSOC);
            if ($tmp_user) { $user = $tmp_user; $found_better = true; }

            // 3. Check laptop table (purchased for)
            if (!$found_better) {
                $sql = "SELECT purchased_for_user as name, purchased_for_user_section as section, purchased_for_user_designation as designation, purchased_for_dept as department, purchased_for_user_company as company FROM laptop WHERE purchased_for_user_id = :emp_id AND purchased_for_user IS NOT NULL AND purchased_for_user != '' AND purchased_for_user != 'Migrated User' LIMIT 1";
                $stmt = $pdo->prepare($sql);
                $stmt->execute([':emp_id' => $emp_id]);
                $tmp_user = $stmt->fetch(PDO::FETCH_ASSOC);
                if ($tmp_user) { $user = $tmp_user; $found_better = true; }
            }

            // 4. Check desktop_pc table (existing user)
            if (!$found_better) {
                $sql = "SELECT existing_user_name as name, existing_section as section, existing_user_designation as designation, existing_dept as department, location as company FROM desktop_pc WHERE existing_user_id = :emp_id AND existing_user_name IS NOT NULL AND existing_user_name != '' AND existing_user_name != 'Migrated User' LIMIT 1";
                $stmt = $pdo->prepare($sql);
                $stmt->execute([':emp_id' => $emp_id]);
                $tmp_user = $stmt->fetch(PDO::FETCH_ASSOC);
                if ($tmp_user) { $user = $tmp_user; $found_better = true; }
            }
            
            // 5. Check desktop_pc table (purchased for)
            if (!$found_better) {
                $sql = "SELECT purchased_for_user as name, purchased_for_user_section as section, purchased_for_user_designation as designation, purchased_for_dept as department, location as company FROM desktop_pc WHERE purchased_for_user_id = :emp_id AND purchased_for_user IS NOT NULL AND purchased_for_user != '' AND purchased_for_user != 'Migrated User' LIMIT 1";
                $stmt = $pdo->prepare($sql);
                $stmt->execute([':emp_id' => $emp_id]);
                $tmp_user = $stmt->fetch(PDO::FETCH_ASSOC);
                if ($tmp_user) { $user = $tmp_user; $found_better = true; }
            }

            // 6. Check account table
            if (!$found_better) {
                $sql = "SELECT name, '' as section, '' as designation, '' as department, factory_name as company FROM admin WHERE super_identity=0 AND emp_id = :emp_id AND name IS NOT NULL AND name != '' AND name != 'Migrated User' LIMIT 1";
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

        // If section is still empty, check secondary tables
        if ($user && empty($user['section'])) {
            try {
                $stmt_req = $pdo->prepare("
                    SELECT existing_section as section FROM laptop WHERE existing_user_id = :emp_id AND existing_section IS NOT NULL AND existing_section != ''
                    UNION SELECT purchased_for_user_section as section FROM laptop WHERE purchased_for_user_id = :emp_id AND purchased_for_user_section IS NOT NULL AND purchased_for_user_section != ''
                    UNION SELECT existing_section as section FROM desktop_pc WHERE existing_user_id = :emp_id AND existing_section IS NOT NULL AND existing_section != ''
                    UNION SELECT purchased_for_user_section as section FROM desktop_pc WHERE purchased_for_user_id = :emp_id AND purchased_for_user_section IS NOT NULL AND purchased_for_user_section != ''
                    UNION SELECT existing_section as section FROM printer WHERE existing_user_id = :emp_id AND existing_section IS NOT NULL AND existing_section != ''
                    UNION SELECT existing_section as section FROM scanner WHERE existing_user_id = :emp_id AND existing_section IS NOT NULL AND existing_section != ''
                    UNION SELECT purchased_for_user_section as section FROM scanner WHERE purchased_for_user_id = :emp_id AND purchased_for_user_section IS NOT NULL AND purchased_for_user_section != ''
                    UNION SELECT section FROM email_requisition WHERE emp_id = :emp_id AND section IS NOT NULL AND section != ''
                    UNION SELECT beneficiary_section as section FROM email_requisition WHERE beneficiaries_json IS NULL AND beneficiary_emp_id = :emp_id AND beneficiary_section IS NOT NULL AND beneficiary_section != ''
                    UNION SELECT eb.beneficiary_section as section FROM email_requisition er
                    JOIN " . requisition_beneficiary_list_sql('er') . " eb ON eb.beneficiary_emp_id = :emp_id
                    WHERE eb.beneficiary_section IS NOT NULL AND eb.beneficiary_section != ''
                    UNION SELECT section FROM product_requisition WHERE emp_id = :emp_id AND section IS NOT NULL AND section != ''
                    UNION SELECT b.beneficiary_section as section FROM product_requisition pr
                    JOIN " . requisition_beneficiary_list_sql('pr') . " b ON b.beneficiary_emp_id = :emp_id
                    WHERE b.beneficiary_section IS NOT NULL AND b.beneficiary_section != ''
                    UNION SELECT section FROM email_info WHERE emp_id = :emp_id AND section IS NOT NULL AND section != ''
                    LIMIT 1
                ");
                $stmt_req->execute([':emp_id' => $emp_id]);
                $extra_sec = $stmt_req->fetchColumn();
                if (!empty($extra_sec)) {
                    $user['section'] = $extra_sec;
                }
            } catch (Exception $e) {}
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
            echo json_encode(['status' => 'error', 'message' => 'Employee ID not found']);
        }
    } catch (PDOException $e) {
        echo json_encode(['status' => 'error', 'message' => 'Database error: ' . $e->getMessage()]);
    }
} else {
    echo json_encode(['status' => 'error', 'message' => 'Employee ID is required']);
}
?>
