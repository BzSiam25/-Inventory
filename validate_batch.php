<?php
// validate_batch.php
include('config.php');
session_start();
header('Content-Type: application/json');

if (!isset($_SESSION['emp_id'])) {
    echo json_encode(['status' => 'error', 'message' => 'Unauthorized']);
    exit;
}

$data = json_decode(file_get_contents('php://input'), true);
$action = $data['action'] ?? 'validate';
$category = $data['category'] ?? '';

if ($action === 'validate') {
    $serials = $data['serials'] ?? [];
    $emp_ids = $data['emp_ids'] ?? [];

    $response = [
        'status' => 'success',
        'duplicate_serials' => [],
        'invalid_emp_ids' => []
    ];

    // Check duplicate serials
    if (!empty($category) && !empty($serials)) {
        $table_name = strtolower(str_replace(['-', ' '], '_', $category));
        $tbls = ['server','laptop','desktop_pc','printer','cctv','switch','router_and_ap','projector','photocopier','pabx','dvr_nvr','scanner','attendance_device','accessories_and_others'];
        if (in_array($table_name, $tbls)) {
            // Unique and filter empty
            $serials = array_unique(array_filter($serials, 'trim'));
            if (!empty($serials)) {
                $chunks = array_chunk($serials, 500);
                foreach ($chunks as $chunk) {
                    $placeholders = implode(',', array_fill(0, count($chunk), '?'));
                    try {
                        $stmt = $pdo->prepare("SELECT prd_serial_number FROM `$table_name` WHERE prd_serial_number IN ($placeholders)");
                        $stmt->execute($chunk);
                        $found = $stmt->fetchAll(PDO::FETCH_COLUMN);
                        $response['duplicate_serials'] = array_merge($response['duplicate_serials'], $found);
                    } catch (Exception $e) {
                        // Table might not have prd_serial_number column
                    }
                }
            }
        }
    }

    // Check valid employee IDs
    if (!empty($emp_ids)) {
        // Unique and filter non-numeric
        $emp_ids = array_unique(array_filter($emp_ids, 'is_numeric'));
        if (!empty($emp_ids)) {
            $chunks = array_chunk($emp_ids, 500);
            $valid_emp_ids = [];
            foreach ($chunks as $chunk) {
                $placeholders = implode(',', array_fill(0, count($chunk), '?'));
                try {
                    $stmt = $pdo->prepare("SELECT emp_id FROM employee_info WHERE emp_id IN ($placeholders)");
                    $stmt->execute($chunk);
                    $found = $stmt->fetchAll(PDO::FETCH_COLUMN);
                    $valid_emp_ids = array_merge($valid_emp_ids, $found);
                } catch (Exception $e) {
                    // Ignore
                }
            }
            // Invalid ones are those in $emp_ids but not in $valid_emp_ids
            $response['invalid_emp_ids'] = array_values(array_diff($emp_ids, $valid_emp_ids));
        }
    }

    echo json_encode($response);
    exit;

} elseif ($action === 'log_history') {
    $file_name = $data['file_name'] ?? 'Unknown';
    $total_rows = intval($data['total_rows'] ?? 0);
    $inserted_rows = intval($data['inserted_rows'] ?? 0);
    $skipped_rows = intval($data['skipped_rows'] ?? 0);
    $failed_rows = intval($data['failed_rows'] ?? 0);
    $uploaded_by = $_SESSION['emp_id'];

    // Try to get user name
    try {
        $stmt = $pdo->prepare("SELECT name FROM admin WHERE emp_id = ? AND role = ?");
        $stmt->execute([$uploaded_by, $_SESSION['role']]);
        $name = $stmt->fetchColumn();
        if (!$name) {
            $stmt = $pdo->prepare("SELECT name FROM employee_info WHERE emp_id = ?");
            $stmt->execute([$uploaded_by]);
            $name = $stmt->fetchColumn();
        }
        if ($name) {
            $uploaded_by = $name . " (" . $uploaded_by . ")";
        }
    } catch (Exception $e) {
        // use emp_id
    }

    try {
        $stmt = $pdo->prepare("INSERT INTO upload_history (file_name, uploaded_by, category, total_rows, inserted_rows, skipped_rows, failed_rows) VALUES (?, ?, ?, ?, ?, ?, ?)");
        $stmt->execute([$file_name, $uploaded_by, $category, $total_rows, $inserted_rows, $skipped_rows, $failed_rows]);
        echo json_encode(['status' => 'success']);
    } catch (Exception $e) {
        echo json_encode(['status' => 'error', 'message' => $e->getMessage()]);
    }
    exit;

} elseif ($action === 'get_history') {
    try {
        $stmt = $pdo->prepare("SELECT file_name, uploaded_by, DATE_FORMAT(upload_time, '%Y-%b-%d %h:%i:%s %p') as upload_time_formatted, total_rows, inserted_rows, skipped_rows, failed_rows FROM upload_history WHERE category = ? ORDER BY id DESC LIMIT 15");
        $stmt->execute([$category]);
        $history = $stmt->fetchAll(PDO::FETCH_ASSOC);
        echo json_encode(['status' => 'success', 'history' => $history]);
    } catch (Exception $e) {
        echo json_encode(['status' => 'error', 'message' => $e->getMessage()]);
    }
    exit;

} elseif ($action === 'get_stats') {
    $company = $data['company'] ?? '';
    $table_name = strtolower(str_replace(['-', ' '], '_', $category));
    $tbls = ['server','laptop','desktop_pc','printer','cctv','switch','router_and_ap','projector','photocopier','pabx','dvr_nvr','scanner','attendance_device','accessories_and_others'];
    
    if (!in_array($table_name, $tbls)) {
        echo json_encode(['status' => 'error', 'message' => 'Invalid category']);
        exit;
    }

    $total_assets = 0;
    $last_updated = 'Never';

    try {
        // Total count
        $stmt = $pdo->prepare("SELECT COUNT(*) FROM `$table_name` WHERE delete_flag = 0 AND (company_code = ? OR location = ?)");
        $stmt->execute([$company, $company]);
        $total_assets = intval($stmt->fetchColumn());

        // Last updated time check dynamically
        $time_cols = ['date_and_time', 'updated_at', 'created_at'];
        foreach ($time_cols as $col) {
            try {
                $stmt = $pdo->prepare("SELECT DATE_FORMAT(MAX(`$col`), '%Y-%b-%d %h:%i %p') FROM `$table_name` WHERE company_code = ? AND `$col` IS NOT NULL");
                $stmt->execute([$company]);
                $val = $stmt->fetchColumn();
                if ($val) {
                    $last_updated = $val;
                    break;
                }
            } catch (Exception $e) {
                // Try next column
            }
        }
    } catch (Exception $e) {
        // Fallback defaults
    }

    echo json_encode([
        'status' => 'success',
        'total_assets' => $total_assets,
        'last_updated' => $last_updated
    ]);
    exit;
}
