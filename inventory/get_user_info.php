<?php
// get_user_info.php
header('Content-Type: application/json');
include('config.php');

if (isset($_GET['emp_id'])) {
    $emp_id = $_GET['emp_id'];

    try {
        $result_data = [
            'name' => '',
            'designation' => '',
            'department' => '',
            'company' => ''
        ];
        $found = false;

        // 1. Master Search: Check users table (Updated with Designation/Dept)
        $sql_users = "SELECT name, designation, department, factory_name as company FROM users WHERE emp_id = :emp_id LIMIT 1";
        $stmt_users = $pdo->prepare($sql_users);
        $stmt_users->bindParam(':emp_id', $emp_id, PDO::PARAM_INT);
        $stmt_users->execute();
        $user_master = $stmt_users->fetch(PDO::FETCH_ASSOC);

        if ($user_master) {
            $result_data['name'] = $user_master['name'];
            $result_data['designation'] = $user_master['designation'] ?: '';
            $result_data['department'] = $user_master['department'] ?: '';
            $result_data['company'] = $user_master['company'];
            $found = true;
        }

        // 2. Historical Search: Scan inventory tables if fields are still empty
        if ($found && (empty($result_data['designation']) || empty($result_data['department']))) {
            $inventory_tables = [
                'laptop' => 'existing_user_id', 
                'desktop_pc' => 'existing_user_id', 
                'accessories_and_others' => 'user_id'
            ];
            
            foreach ($inventory_tables as $table => $id_col) {
                $stmt = $pdo->prepare("SELECT * FROM `$table` WHERE `$id_col` = :emp_id ORDER BY serial_no DESC LIMIT 1");
                $stmt->execute(['emp_id' => $emp_id]);
                if ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
                    if (empty($result_data['designation'])) {
                        $result_data['designation'] = $row['existing_user_designation'] ?? $row['user_designation'] ?? '';
                    }
                    if (empty($result_data['department'])) {
                        $result_data['department'] = $row['existing_dept'] ?? $row['user_dept'] ?? '';
                    }
                    break; 
                }
            }
        }

        if ($found) {
            echo json_encode(['status' => 'success', 'data' => $result_data]);
        } else {
            echo json_encode(['status' => 'error', 'message' => 'User ID not found in system']);
        }
    } catch (PDOException $e) {
        echo json_encode(['status' => 'error', 'message' => 'Database connection failed']);
    }
}
?>
