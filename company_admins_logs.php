<?php
// company_admins_logs.php - Company Admins & Moderators Directory with Unified Audit Logs
require_once 'config.php';
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

require_once __DIR__.'/account_access_helper.php';
$access_super = is_super_admin();
// Company administrators manage only their own moderators.
if (!isset($_SESSION['logged_in']) || (!is_super_admin() && !is_company_admin())) {
    $_SESSION['error'] = "Access Denied: Only Super Admins and Company Admins can manage accounts.";
    header("Location: dashboard.php");
    exit();
}

if(($_GET['action']??'')==='employee_profile'){
    header('Content-Type: application/json; charset=utf-8');header('Cache-Control: no-store, private');
    $query=$pdo->prepare('SELECT emp_id,name,email,designation,department,section,company,date_of_joining FROM employee_info WHERE emp_id=?');$query->execute([trim((string)($_GET['emp_id']??''))]);$profile=$query->fetch(PDO::FETCH_ASSOC);
    if($profile && !$access_super && !check_company_access(employee_company_code($profile['company'])))$profile=false;
    if(!$profile){http_response_code(404);echo json_encode(['success'=>false,'message'=>'This account has no matching record in Manage Employees.']);}
    else echo json_encode(['success'=>true,'employee'=>$profile],JSON_HEX_TAG|JSON_HEX_AMP|JSON_HEX_APOS|JSON_HEX_QUOT);exit;
}
$_SESSION['unified_admin_access_csrf'] ??= bin2hex(random_bytes(32));
$emp_id = $_SESSION['emp_id'] ?? '';
$is_admin = true;

// Helper: Dynamic Initials Generator
if (!function_exists('get_user_initials')) {
    function get_user_initials($name) {
        $name = trim($name ?? '');
        if (empty($name)) return 'U';
        $parts = preg_split('/\s+/', $name);
        if (count($parts) >= 2) {
            return strtoupper(substr($parts[0], 0, 1) . substr($parts[count($parts) - 1], 0, 1));
        }
        return strtoupper(substr($name, 0, min(2, strlen($name))));
    }
}

// Helper: Consistent Deterministic Avatar Color Style
if (!function_exists('get_avatar_color_style')) {
    function get_avatar_color_style($str) {
        $colors = [
            ['bg' => '#eff6ff', 'text' => '#1d4ed8', 'border' => '#bfdbfe'],
            ['bg' => '#faf5ff', 'text' => '#7e22ce', 'border' => '#e9d5ff'],
            ['bg' => '#f0fdf4', 'text' => '#15803d', 'border' => '#bbf7d0'],
            ['bg' => '#fff7ed', 'text' => '#c2410c', 'border' => '#fed7aa'],
            ['bg' => '#ecfeff', 'text' => '#0e7490', 'border' => '#a5f3fc'],
            ['bg' => '#fdf2f8', 'text' => '#be185d', 'border' => '#fbcfe8'],
            ['bg' => '#fefce8', 'text' => '#a16207', 'border' => '#fef08a'],
            ['bg' => '#f8fafc', 'text' => '#334155', 'border' => '#cbd5e1']
        ];
        $idx = abs(crc32((string)$str)) % count($colors);
        return $colors[$idx];
    }
}

// Handle Dynamic Moderator Creation / Assignment
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action'])) {
    if(!hash_equals($_SESSION['unified_admin_access_csrf'],(string)($_POST['csrf']??''))){http_response_code(403);exit('Session expired. Refresh and try again.');}
    if ($_POST['action'] === 'assign_moderator') {
        $emp_id_post = trim($_POST['emp_id'] ?? '');
        $name_post = trim($_POST['name'] ?? '');
        $password_post = (string)($_POST['password'] ?? '');
        $factory_post = trim($_POST['factory_name'] ?? '');
        $designation_post = trim($_POST['designation'] ?? '');
        $department_post = trim($_POST['department'] ?? '');
        $section_post = trim($_POST['section'] ?? '');
        $role_post = (isset($_POST['role']) && $_POST['role'] === 'admin') ? 'admin' : 'moderator';
        $user_db_id = trim($_POST['user_db_id'] ?? '');

        if (!empty($emp_id_post) && !empty($name_post) && !empty($factory_post)) {
            try {
                $permissions=inventory_validate_permissions($_POST['modules']??[]);
                $pdo->beginTransaction();
                $employee=inventory_assert_moderator_target($pdo,$emp_id_post,$factory_post,$role_post,$user_db_id,$permissions);
                if($employee){$name_post=$employee['name'];$designation_post=$employee['designation'];$department_post=$employee['department'];$section_post=$employee['section'];}
                if(!array_key_exists($factory_post,get_factory_names()))throw new RuntimeException('Select a valid company.');
                $sa=$pdo->prepare('SELECT id FROM admin WHERE emp_id=? AND super_identity=1');$sa->execute([$emp_id_post]);if($sa->fetchColumn())throw new RuntimeException('Super Admin accounts cannot be changed here.');
                if($user_db_id){$target=$pdo->prepare('SELECT emp_id FROM admin WHERE id=? AND super_identity=0');$target->execute([$user_db_id]);$oldEmp=$target->fetchColumn();if(!$oldEmp)throw new RuntimeException('Account no longer exists.');$sa->execute([$oldEmp]);if($sa->fetchColumn())throw new RuntimeException('Super Admin accounts cannot be changed here.');}
                // Keep the account linked to its employee profile.
                $chk_emp = $pdo->prepare("SELECT emp_id, name, designation, department, section, company FROM employee_info WHERE emp_id = ?");
                $chk_emp->execute([$emp_id_post]);
                $emp_row = $chk_emp->fetch(PDO::FETCH_ASSOC);

                if ($emp_row) {
                    $name_to_save = !empty($name_post) ? $name_post : $emp_row['name'];
                    $desig_to_save = !empty($designation_post) ? $designation_post : $emp_row['designation'];
                    $dept_to_save = !empty($department_post) ? $department_post : $emp_row['department'];
                    $sec_to_save = !empty($section_post) ? $section_post : $emp_row['section'];
                    $comp_to_save = !empty($emp_row['company']) ? $emp_row['company'] : $factory_post;

                    $upd_emp = $pdo->prepare("UPDATE employee_info SET name = ?, designation = ?, department = ?, section = ?, company = ? WHERE emp_id = ?");
                    $upd_emp->execute([$name_to_save, $desig_to_save, $dept_to_save, $sec_to_save, $comp_to_save, $emp_id_post]);
                } else {
                    $ins_emp = $pdo->prepare("INSERT INTO employee_info (emp_id, name, designation, department, section, company) VALUES (?, ?, ?, ?, ?, ?)");
                    $ins_emp->execute([$emp_id_post, $name_post, $designation_post, $department_post, $section_post, $factory_post]);
                }

                // 2. Check if user already exists in account table (by ID or emp_id)
                $existing_user = null;
                if (!empty($user_db_id)) {
                    $chk_stmt = $pdo->prepare("SELECT id, module_permissions FROM admin WHERE id = ? AND super_identity=0 FOR UPDATE");
                    $chk_stmt->execute([$user_db_id]);
                    $existing_user = $chk_stmt->fetch(PDO::FETCH_ASSOC);
                }
                if (!$existing_user) {
                    $chk_stmt = $pdo->prepare("SELECT id, module_permissions FROM admin WHERE emp_id = ? AND super_identity=0 FOR UPDATE");
                    $chk_stmt->execute([$emp_id_post]);
                    $existing_user = $chk_stmt->fetch(PDO::FETCH_ASSOC);
                }

                if ($existing_user) {
                    $target_uid = $existing_user['id'];
                    if (!$access_super) {
                        foreach (inventory_decode_permissions($existing_user['module_permissions']) ?? [] as $module) {
                            if (!inventory_can_module($pdo, $module)) $permissions[] = $module;
                        }
                    }
                    if ($password_post !== '') {
                        inventory_password_assert_policy($password_post);
                        $upd_stmt = $pdo->prepare("UPDATE admin SET emp_id = ?, name = ?, designation = ?, department = ?, factory_name = ?, role = ?, password = ?, updated_at = NOW() WHERE id = ? AND super_identity=0");
                        $upd_stmt->execute([$emp_id_post, $name_post, $designation_post, $department_post, $factory_post, $role_post, inventory_password_hash($password_post), $target_uid]);
                    } else {
                        $upd_stmt = $pdo->prepare("UPDATE admin SET emp_id = ?, name = ?, designation = ?, department = ?, factory_name = ?, role = ?, updated_at = NOW() WHERE id = ? AND super_identity=0");
                        $upd_stmt->execute([$emp_id_post, $name_post, $designation_post, $department_post, $factory_post, $role_post, $target_uid]);
                    }
                } else {
                    // New accounts need their own password; a shared default would let anyone sign in as them.
                    if ($password_post === '') throw new RuntimeException('Set a password for the new account.');
                    inventory_password_assert_policy($password_post);
                    $pwd_to_use = inventory_password_hash($password_post);
                    $ins_stmt = $pdo->prepare("INSERT INTO admin (emp_id, name, designation, department, password, role, factory_name) VALUES (?, ?, ?, ?, ?, ?, ?)");
                    $ins_stmt->execute([$emp_id_post, $name_post, $designation_post, $department_post, $pwd_to_use, $role_post, $factory_post]);
                    $target_uid=(int)$pdo->lastInsertId();
                }

                if (in_array('asset_drafts', $permissions, true) && !in_array('assets', $permissions, true)) {
                    throw new RuntimeException('My Asset Drafts requires Asset Management access.');
                }
                $pdo->prepare('UPDATE admin SET module_permissions=? WHERE id=? AND super_identity=0')->execute([inventory_encode_permissions($permissions),$target_uid]);
                // 3. Log event into user_logs
                try {
                    $ip = $_SERVER['REMOTE_ADDR'] ?? '127.0.0.1';
                    $role_title = ($role_post === 'admin') ? 'Company Admin' : 'Company Moderator';
                    $admin_name = $_SESSION['name'] ?? $_SESSION['user_name'] ?? 'Super Admin';
                    $log_stmt = $pdo->prepare("INSERT INTO user_logs (emp_id, user_name, role, company_code, action_type, description, ip_address) VALUES (?, ?, ?, ?, 'Assign User', ?, ?)");
                    $sec_info = !empty($section_post) ? ", Section: {$section_post}" : "";
                    $desc = "Assigned {$name_post} (ID: {$emp_id_post}{$sec_info}) as {$role_title} for {$factory_post}. Module access: ".implode(', ',$permissions);
                    $log_stmt->execute([$emp_id, $admin_name, $access_super?'Super Admin':'Company Admin', $factory_post, $desc, $ip]);
                } catch (Exception $e) {}

                $role_title = ($role_post === 'admin') ? 'Company Admin' : 'Company Moderator';
                $pdo->commit();
                $_SESSION['success'] = "{$role_title} '{$name_post}' assigned successfully to {$factory_post}!";
                header("Location: company_admins_logs.php?tab=directory");
                exit();
            } catch (Exception $e) {
                if($pdo->inTransaction())$pdo->rollBack();
                $_SESSION['error'] = "Error assigning user: " . $e->getMessage();
                header("Location: company_admins_logs.php?tab=directory");
                exit();
            }
        } else {
            $_SESSION['error'] = "Employee ID, Name, and Target Company are required.";
            header("Location: company_admins_logs.php?tab=directory");
            exit();
        }
    } elseif ($_POST['action'] === 'remove_user') {
        $user_id = trim($_POST['user_id'] ?? '');
        if (!empty($user_id)) {
            try {
                $stmt_u = $pdo->prepare("SELECT emp_id, name, role, factory_name FROM admin WHERE id = ? AND super_identity=0");
                $stmt_u->execute([$user_id]);
                $user = $stmt_u->fetch(PDO::FETCH_ASSOC);

                if ($user) {
                    inventory_assert_moderator_removal($user);
                    $sa=$pdo->prepare('SELECT id FROM admin WHERE emp_id=? AND super_identity=1');$sa->execute([$user['emp_id']]);if($sa->fetchColumn())throw new RuntimeException('Super Admin accounts cannot be removed here.');
                    $pdo->prepare("DELETE FROM admin WHERE id = ? AND super_identity=0")->execute([$user_id]);

                    $ip = $_SERVER['REMOTE_ADDR'] ?? '127.0.0.1';
                    $log_stmt = $pdo->prepare("INSERT INTO user_logs (emp_id, user_name, role, company_code, action_type, description, ip_address) VALUES (?, ?, ?, ?, 'Remove User', ?, ?)");
                    $desc = "Removed user {$user['name']} (ID: {$user['emp_id']}) from {$user['factory_name']}";
                    $log_stmt->execute([$emp_id, $_SESSION['name']??'Company Admin', $access_super?'Super Admin':'Company Admin', $user['factory_name'], $desc, $ip]);

                    $_SESSION['success'] = "User '{$user['name']}' has been removed successfully.";
                } else {
                    $_SESSION['error'] = "User not found.";
                }
            } catch (Exception $e) {
                $_SESSION['error'] = "Error removing user: " . $e->getMessage();
            }
            header("Location: company_admins_logs.php?tab=directory");
            exit();
        }
    }
}

// 1. Fetch Companies
$factory_names = get_factory_names();
if(!$access_super)$factory_names=array_intersect_key($factory_names,[employee_company_code(get_user_company())=>true]);

// 2. Fetch Super Admins
$super_admins = [];
try {
    if(!$access_super)throw new RuntimeException("Reserved for Super Admins.");
    $stmt_admin = $pdo->query("SELECT a.id,a.emp_id,COALESCE(NULLIF(e.name,''),a.name) AS name,a.created_at,a.updated_at FROM admin a LEFT JOIN employee_info e ON a.emp_id=e.emp_id WHERE a.role='super_admin' ORDER BY a.id ASC");
    $super_admins = $stmt_admin->fetchAll(PDO::FETCH_ASSOC);
} catch (Exception $e) {}

// 3. Fetch Company Moderators grouped by company
$company_moderators = [];
foreach ($factory_names as $code => $name) {
    $company_moderators[$code] = [
        'info' => [
            'code' => $code,
            'name' => $name
        ],
        'users' => [],
        'asset_count' => 0
    ];
}

try {
    $stmt_users = $pdo->query("
        SELECT u.id, u.emp_id, u.name, u.designation, u.department, u.factory_name, u.role, u.module_permissions, u.created_at,
               e.email, e.section
        FROM admin u
        LEFT JOIN employee_info e ON u.emp_id = e.emp_id
        WHERE u.super_identity=0
        ORDER BY u.factory_name ASC, u.name ASC
    ");
    while ($u = $stmt_users->fetch(PDO::FETCH_ASSOC)) {
        $f_code = employee_company_code($u['factory_name']);
        if(!$access_super && ($f_code!==employee_company_code(get_user_company()) || $u['role']!=='moderator'))continue;
        if (isset($company_moderators[$f_code])) {
            $company_moderators[$f_code]['users'][] = $u;
        } else {
            $company_moderators[$f_code] = [
                'info' => ['code' => $f_code, 'name' => $f_code],
                'users' => [$u],
                'asset_count' => 0
            ];
        }
    }
} catch (Exception $e) {}

// Count assets per company
try {
    $stmt_assets = $pdo->query("
        SELECT company_code, COUNT(*) AS total
        FROM assets
        WHERE delete_flag = 0 AND scrap_flag = 0
        GROUP BY company_code
    ");
    while ($row = $stmt_assets->fetch(PDO::FETCH_ASSOC)) {
        if (isset($company_moderators[$row['company_code']])) {
            $company_moderators[$row['company_code']]['asset_count'] = (int)$row['total'];
        }
    }
} catch (Exception $e) {}

// 4. Handle Filters for Activity Logs
$filter_company = $access_super ? trim($_GET['company'] ?? '') : get_user_company();
$filter_action = trim($_GET['action_type'] ?? '');
$filter_search = trim($_GET['search'] ?? '');
$current_tab = trim($_GET['tab'] ?? 'directory');
if(!$access_super && $current_tab==='superadmins')$current_tab='directory';
$page = max(1, (int)($_GET['page'] ?? 1));
$limit = 25;
$offset = ($page - 1) * $limit;

// Gather Unified Logs
$unified_logs = [];

// A. User Logins and Actions from user_logs
try {
    $login_sql = "SELECT id, emp_id, user_name, role, company_code, action_type, description, ip_address, created_at FROM user_logs WHERE 1=1";
    $params = [];
    if (!empty($filter_company)) {
        $login_sql .= " AND company_code = ?";
        $params[] = $filter_company;
    }
    if (!empty($filter_action) && $filter_action !== 'All') {
        $login_sql .= " AND action_type = ?";
        $params[] = $filter_action;
    }
    if (!empty($filter_search)) {
        $login_sql .= " AND (user_name LIKE ? OR emp_id LIKE ? OR description LIKE ?)";
        $params[] = "%$filter_search%";
        $params[] = "%$filter_search%";
        $params[] = "%$filter_search%";
    }
    $login_sql .= " ORDER BY created_at DESC LIMIT 150";
    $stmt_l = $pdo->prepare($login_sql);
    $stmt_l->execute($params);
    while ($row = $stmt_l->fetch(PDO::FETCH_ASSOC)) {
        $unified_logs[] = [
            'type' => $row['action_type'] ?: 'Login',
            'actor_id' => $row['emp_id'],
            'actor_name' => $row['user_name'] ?? 'User #'.$row['emp_id'],
            'role' => $row['role'],
            'company' => $row['company_code'] ?? 'HO',
            'details' => $row['description'] ?? 'User signed in',
            'ip' => $row['ip_address'] ?? '127.0.0.1',
            'timestamp' => $row['created_at'],
            'badge_color' => ($row['action_type'] === 'Assign Moderator' ? 'badge-create' : 'badge-login'),
            'icon' => ($row['action_type'] === 'Assign Moderator' ? 'fas fa-user-plus' : 'fas fa-right-to-bracket')
        ];
    }
} catch (Exception $e) {}

// B. Asset Edits from edit_history
if (empty($filter_action) || $filter_action === 'All' || $filter_action === 'Edit') {
    try {
        $edit_sql = "SELECT id, table_name, purbani_serial_number, company_code, changed_fields, edited_by, edited_at FROM edit_history WHERE 1=1";
        $params = [];
        if (!empty($filter_company)) {
            $edit_sql .= " AND company_code = ?";
            $params[] = $filter_company;
        }
        if (!empty($filter_search)) {
            $edit_sql .= " AND (purbani_serial_number LIKE ? OR edited_by LIKE ? OR changed_fields LIKE ?)";
            $params[] = "%$filter_search%";
            $params[] = "%$filter_search%";
            $params[] = "%$filter_search%";
        }
        $edit_sql .= " ORDER BY edited_at DESC LIMIT 100";
        $stmt_e = $pdo->prepare($edit_sql);
        $stmt_e->execute($params);
        while ($row = $stmt_e->fetch(PDO::FETCH_ASSOC)) {
            $unified_logs[] = [
                'type' => 'Asset Edit',
                'actor_id' => $row['edited_by'] ?? 'System',
                'actor_name' => 'Editor #'.($row['edited_by'] ?? 'N/A'),
                'role' => 'Moderator',
                'company' => $row['company_code'] ?? 'HO',
                'details' => 'Modified ' . ucfirst(str_replace('_', ' ', $row['table_name'])) . ' (' . $row['purbani_serial_number'] . ') - Fields: ' . substr($row['changed_fields'] ?? 'data', 0, 75),
                'ip' => 'Local App',
                'timestamp' => $row['edited_at'],
                'badge_color' => 'badge-edit',
                'icon' => 'fas fa-pen-to-square'
            ];
        }
    } catch (Exception $e) {}
}

// C. Transfers from transfer_history
if (empty($filter_action) || $filter_action === 'All' || $filter_action === 'Transfer') {
    try {
        $tr_sql = "SELECT id, from_company_code, to_location, category, purbani_serial_number, emp_id, transfer_date FROM transfer_history WHERE 1=1";
        $params = [];
        if (!empty($filter_company)) {
            $tr_sql .= " AND (from_company_code = ? OR to_location = ?)";
            $params[] = $filter_company;
            $params[] = $filter_company;
        }
        if (!empty($filter_search)) {
            $tr_sql .= " AND (purbani_serial_number LIKE ? OR category LIKE ?)";
            $params[] = "%$filter_search%";
            $params[] = "%$filter_search%";
        }
        $tr_sql .= " ORDER BY transfer_date DESC LIMIT 100";
        $stmt_t = $pdo->prepare($tr_sql);
        $stmt_t->execute($params);
        while ($row = $stmt_t->fetch(PDO::FETCH_ASSOC)) {
            $unified_logs[] = [
                'type' => 'Asset Transfer',
                'actor_id' => $row['emp_id'],
                'actor_name' => 'Admin #'.$row['emp_id'],
                'role' => 'Moderator',
                'company' => $row['from_company_code'] . ' ➔ ' . $row['to_location'],
                'details' => 'Transferred ' . ucfirst($row['category']) . ' (' . $row['purbani_serial_number'] . ') from ' . $row['from_company_code'] . ' to ' . $row['to_location'],
                'ip' => 'Local App',
                'timestamp' => $row['transfer_date'],
                'badge_color' => 'badge-transfer',
                'icon' => 'fas fa-arrow-right-arrow-left'
            ];
        }
    } catch (Exception $e) {}
}

// D. Uploads from upload_history
if (empty($filter_action) || $filter_action === 'All' || $filter_action === 'Batch Upload') {
    try {
        $up_sql = "SELECT id, file_name, uploaded_by, upload_time, category, total_rows, inserted_rows FROM upload_history WHERE 1=1";
        $params = [];
        if (!empty($filter_search)) {
            $up_sql .= " AND (file_name LIKE ? OR category LIKE ? OR uploaded_by LIKE ?)";
            $params[] = "%$filter_search%";
            $params[] = "%$filter_search%";
            $params[] = "%$filter_search%";
        }
        $up_sql .= " ORDER BY upload_time DESC LIMIT 100";
        $stmt_u = $pdo->prepare($up_sql);
        $stmt_u->execute($params);
        while ($row = $stmt_u->fetch(PDO::FETCH_ASSOC)) {
            $unified_logs[] = [
                'type' => 'Batch Upload',
                'actor_id' => $row['uploaded_by'],
                'actor_name' => 'User #'.$row['uploaded_by'],
                'role' => 'Moderator',
                'company' => 'Spreadsheet',
                'details' => 'Imported file "' . htmlspecialchars($row['file_name']) . '" (' . ucfirst($row['category']) . ') - ' . $row['inserted_rows'] . '/' . $row['total_rows'] . ' rows inserted',
                'ip' => 'Local App',
                'timestamp' => $row['upload_time'],
                'badge_color' => 'badge-upload',
                'icon' => 'fas fa-file-arrow-up'
            ];
        }
    } catch (Exception $e) {}
}

// Sort all unified logs descending by timestamp
usort($unified_logs, function($a, $b) {
    return strtotime($b['timestamp']) - strtotime($a['timestamp']);
});

$total_logs_count = count($unified_logs);
$paginated_logs = array_slice($unified_logs, $offset, $limit);
$total_pages = max(1, (int)ceil($total_logs_count / $limit));

// Export CSV handler
if (isset($_GET['export']) && $_GET['export'] === 'csv') {
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename=system_user_activity_logs_' . date('Ymd_His') . '.csv');
    $out = fopen('php://output', 'w');
    fputcsv($out, ['Timestamp', 'Action Type', 'Actor ID', 'Actor Name', 'Role', 'Company / Scope', 'Details', 'IP Address']);
    foreach ($unified_logs as $log) {
        fputcsv($out, [
            $log['timestamp'],
            $log['type'],
            $log['actor_id'],
            $log['actor_name'],
            $log['role'],
            $log['company'],
            $log['details'],
            $log['ip']
        ]);
    }
    fclose($out);
    exit;
}

// Counters
$total_super_admins_count = count($super_admins);
$total_moderators_count = 0;
$covered_companies_count = 0;
foreach ($company_moderators as $cm) {
    $total_moderators_count += count($cm['users']);
    if (!empty($cm['users'])) {
        $covered_companies_count++;
    }
}
$total_companies_count = count($factory_names);
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>Company Admins & Logs - IT Asset Management</title>
  <!-- Bootstrap 5 & FontAwesome & Inter Font -->
  <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
  <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.7.2/css/all.min.css">
  <link href="https://fonts.googleapis.com/css2?family=Inter:wght@300;400;500;600;700;800&family=JetBrains+Mono:wght@500;600;700&display=swap" rel="stylesheet">

  <style>
    :root {
      --primary: #2563eb;
      --primary-hover: #1d4ed8;
      --primary-soft: #eff6ff;
      --dark-slate: #0f172a;
      --slate-800: #1e293b;
      --slate-700: #334155;
      --slate-600: #475569;
      --slate-400: #94a3b8;
      --slate-200: #e2e8f0;
      --slate-100: #f1f5f9;
      --slate-50: #f8fafc;
      --emerald: #10b981;
      --emerald-soft: #ecfdf5;
      --rose: #e11d48;
      --rose-soft: #fff1f2;
      --amber: #f59e0b;
      --amber-soft: #fef3c7;
      --card-radius: 8px;
      --card-shadow: 0 1px 3px rgba(15, 23, 42, 0.04), 0 1px 2px rgba(15, 23, 42, 0.02);
      --card-hover-shadow: 0 4px 10px rgba(15, 23, 42, 0.06), 0 2px 4px rgba(15, 23, 42, 0.03);
    }

    html, body {
      height: 100vh;
      overflow: hidden;
      background: var(--slate-50);
      font-family: 'Inter', system-ui, -apple-system, sans-serif;
      font-size: 13.5px;
      color: var(--slate-700);
      margin: 0;
      padding: 0;
      -webkit-font-smoothing: antialiased;
    }

    .main-content-logs {
      height: 100vh;
      overflow-y: auto;
      padding: 0.85rem 1.25rem;
    }

    .main-content-logs::-webkit-scrollbar {
      width: 5px;
      height: 5px;
    }
    .main-content-logs::-webkit-scrollbar-track {
      background: transparent;
    }
    .main-content-logs::-webkit-scrollbar-thumb {
      background: var(--slate-200);
      border-radius: 10px;
    }
    .main-content-logs::-webkit-scrollbar-thumb:hover {
      background: var(--slate-400);
    }

    /* Standard Hero Banner & Breadcrumb */
    .page-header-banner {
      background: #ffffff;
      border: 1px solid var(--slate-200);
      padding: 8px 14px;
      margin-bottom: 10px;
      border-radius: 8px;
      box-shadow: var(--card-shadow);
    }
    .breadcrumb-nav {
      font-size: 0.72rem;
      color: var(--slate-400);
      margin-bottom: 1px;
      font-weight: 500;
    }
    .breadcrumb-nav a {
      color: var(--primary);
      text-decoration: none;
      transition: color 0.15s ease;
    }
    .breadcrumb-nav a:hover {
      color: var(--primary-hover);
    }
    .page-title {
      color: var(--dark-slate);
      font-size: 1.12rem;
      font-weight: 800;
      letter-spacing: -0.02em;
      margin: 0;
      display: flex;
      align-items: center;
    }
    .page-title-icon {
      width: 28px;
      height: 28px;
      border-radius: 6px;
      background: linear-gradient(135deg, #2563eb, #1d4ed8);
      color: #ffffff;
      display: inline-flex;
      align-items: center;
      justify-content: center;
      font-size: 0.85rem;
      margin-right: 8px;
      box-shadow: 0 2px 5px rgba(37, 99, 235, 0.2);
    }
    .page-subtitle {
      font-size: 0.75rem;
      color: var(--slate-600);
      margin-top: 1px;
      margin-bottom: 0;
    }

    /* Compact Buttons */
    .btn-primary-action {
      background: linear-gradient(135deg, #2563eb, #1d4ed8);
      color: #ffffff !important;
      border: none;
      border-radius: 6px;
      font-weight: 600;
      font-size: 0.80rem;
      letter-spacing: 0.2px;
      padding: 5px 12px;
      transition: all 0.15s ease;
      box-shadow: 0 2px 4px rgba(37, 99, 235, 0.18);
      display: inline-flex;
      align-items: center;
      gap: 5px;
      text-decoration: none;
    }
    .btn-primary-action:hover {
      background: linear-gradient(135deg, #1d4ed8, #1e40af);
      transform: translateY(-1px);
      box-shadow: 0 3px 6px rgba(37, 99, 235, 0.25);
    }
    .btn-secondary-outline {
      background: #ffffff;
      color: var(--dark-slate) !important;
      border: 1px solid var(--slate-200);
      border-radius: 6px;
      font-weight: 600;
      font-size: 0.80rem;
      padding: 5px 11px;
      transition: all 0.15s ease;
      display: inline-flex;
      align-items: center;
      gap: 5px;
      text-decoration: none;
    }
    .btn-secondary-outline:hover {
      background: var(--slate-50);
      border-color: #cbd5e1;
      transform: translateY(-1px);
    }

    /* Compact Stats Grid */
    .stats-grid {
      display: grid;
      grid-template-columns: repeat(4, 1fr);
      gap: 8px;
      margin-bottom: 10px;
    }
    @media (max-width: 992px) {
      .stats-grid {
        grid-template-columns: repeat(2, 1fr);
      }
    }
    .stat-card {
      background: #ffffff;
      border-radius: 8px;
      padding: 8px 12px;
      border: 1px solid var(--slate-200);
      box-shadow: var(--card-shadow);
      display: flex;
      align-items: center;
      gap: 10px;
      transition: all 0.2s ease;
    }
    .stat-card:hover {
      transform: translateY(-1px);
      border-color: #cbd5e1;
      box-shadow: var(--card-hover-shadow);
    }
    .stat-icon {
      width: 32px;
      height: 32px;
      border-radius: 6px;
      display: flex;
      align-items: center;
      justify-content: center;
      font-size: 0.85rem;
      flex-shrink: 0;
    }
    .icon-sa { background: #faf5ff; color: #7e22ce; }
    .icon-mod { background: var(--primary-soft); color: var(--primary); }
    .icon-units { background: var(--emerald-soft); color: #059669; }
    .icon-logs { background: #fff7ed; color: #c2410c; }

    .stat-info h5 {
      margin: 0 0 1px 0;
      font-size: 0.66rem;
      color: var(--slate-600);
      font-weight: 700;
      text-transform: uppercase;
      letter-spacing: 0.3px;
    }
    .stat-info .value {
      font-size: 1.15rem;
      font-weight: 800;
      color: var(--dark-slate);
      margin: 0;
      line-height: 1.1;
    }

    /* Tab Switcher */
    .tab-nav-container {
      display: flex;
      gap: 4px;
      border-bottom: 1px solid var(--slate-200);
      margin-bottom: 10px;
      padding-bottom: 0;
    }
    .tab-nav-btn {
      background: transparent;
      border: none;
      border-bottom: 2px solid transparent;
      padding: 6px 14px;
      font-size: 0.82rem;
      font-weight: 600;
      color: var(--slate-600);
      display: inline-flex;
      align-items: center;
      gap: 6px;
      cursor: pointer;
      transition: all 0.15s ease;
      text-decoration: none;
    }
    .tab-nav-btn:hover {
      color: var(--dark-slate);
    }
    .tab-nav-btn.active {
      color: var(--primary);
      border-bottom-color: var(--primary);
      font-weight: 700;
      background: transparent;
    }

    /* Directory Cards */
    .company-box {
      background: #ffffff;
      border: 1px solid var(--slate-200);
      border-radius: 8px;
      box-shadow: var(--card-shadow);
      height: 100%;
      display: flex;
      flex-direction: column;
      overflow: hidden;
      transition: all 0.2s ease;
    }
    .company-box:hover {
      border-color: #93c5fd;
      box-shadow: var(--card-hover-shadow);
    }
    .company-box-header {
      padding: 6px 10px;
      background: var(--slate-50);
      border-bottom: 1px solid var(--slate-100);
      display: flex;
      align-items: center;
      justify-content: space-between;
    }
    .company-box-body {
      padding: 8px 10px;
      flex: 1;
      display: flex;
      flex-direction: column;
      gap: 6px;
    }
    .mod-card-row {
      display: flex;
      align-items: center;
      gap: 8px;
      padding: 5px 8px;
      background: #ffffff;
      border: 1px solid var(--slate-100);
      border-radius: 6px;
    }
    .mod-circle-avatar {
      width: 24px;
      height: 24px;
      border-radius: 6px;
      font-weight: 700;
      font-size: 0.70rem;
      display: flex;
      align-items: center;
      justify-content: center;
      flex-shrink: 0;
      background: var(--primary-soft);
      color: var(--primary);
      border: 1px solid #bfdbfe;
    }

    .sn-chip {
      font-family: 'Inter', system-ui, sans-serif;
      font-size: 0.68rem;
      font-weight: 700;
      color: var(--primary);
      background: var(--primary-soft);
      border: 1px solid #bfdbfe;
      padding: 1px 6px;
      border-radius: 4px;
      display: inline-block;
    }

    /* Logs Filter Toolbar */
    .filter-card {
      background: #ffffff;
      border-radius: 8px;
      padding: 8px 12px;
      border: 1px solid var(--slate-200);
      box-shadow: var(--card-shadow);
      margin-bottom: 8px;
    }
    .filter-input {
      height: 31px !important;
      font-size: 0.80rem !important;
      border-radius: 6px !important;
      border: 1px solid var(--slate-200) !important;
      padding: 4px 8px !important;
      color: var(--dark-slate) !important;
    }
    .filter-input:focus {
      border-color: var(--primary) !important;
      box-shadow: 0 0 0 2px rgba(37, 99, 235, 0.12) !important;
      outline: none;
    }

    /* Modern Tables */
    .table-custom-wrapper {
      background: #ffffff;
      border-radius: 8px;
      border: 1px solid var(--slate-200);
      overflow: hidden;
      box-shadow: var(--card-shadow);
      margin-bottom: 12px;
    }
    .table-responsive {
      max-height: 60vh;
      overflow-y: auto;
    }
    .table-custom-wrapper .table {
      margin-bottom: 0;
      width: 100%;
      border-collapse: separate;
      border-spacing: 0;
    }
    .table-custom-wrapper .table thead th {
      position: sticky;
      top: 0;
      background: var(--slate-50);
      color: var(--slate-700);
      font-weight: 700;
      font-size: 0.68rem;
      text-transform: uppercase;
      letter-spacing: 0.4px;
      padding: 6px 10px;
      border-bottom: 1px solid var(--slate-200);
      white-space: nowrap;
      z-index: 10;
    }
    .table-custom-wrapper .table tbody td {
      padding: 5px 10px;
      vertical-align: middle;
      border-bottom: 1px solid var(--slate-100);
      color: var(--slate-700);
      font-size: 0.80rem;
    }
    .table-custom-wrapper .table tbody tr:hover {
      background-color: var(--slate-50) !important;
    }

    /* Soft-toned Action Badges */
    .badge-action {
      font-size: 0.68rem;
      font-weight: 600;
      padding: 2px 7px;
      border-radius: 4px;
      display: inline-flex;
      align-items: center;
      gap: 4px;
    }
    .badge-login { background: #eff6ff; color: #1d4ed8; border: 1px solid #bfdbfe; }
    .badge-edit { background: #fffbeb; color: #b45309; border: 1px solid #fde68a; }
    .badge-transfer { background: #faf5ff; color: #7e22ce; border: 1px solid #e9d5ff; }
    .badge-upload { background: #ecfeff; color: #0e7490; border: 1px solid #a5f3fc; }
    .badge-create { background: #f0fdf4; color: #15803d; border: 1px solid #bbf7d0; }
  </style>
    <link rel="stylesheet" href="css/admin_workspace_premium.css?v=20261028-3">
<link rel="stylesheet" href="css/company_access.css?v=<?= filemtime(__DIR__ . '/css/company_access.css') ?>">
<link rel="stylesheet" href="css/password_strength.css?v=20261122-1">
</head>
<body class="premium-admin-page">
<div class="container-fluid p-0">
  <div class="row g-0">
    <!-- Sidebar -->
    <?php include 'sidebar.php'; ?>

    <!-- Main Content -->
    <div class="col-md-9 col-lg-10 main-content-logs">
      <div style="max-width: 1300px; margin: 0 auto;">

        <!-- HEADER BANNER -->
        <div class="page-header-banner d-flex justify-content-between align-items-center">
          <div>
            <div class="breadcrumb-nav">
              <a href="dashboard.php"><i class="fas fa-home me-1"></i> Dashboard</a> / <span>Administration</span>
            </div>
            <h4 class="page-title">
              <span class="page-title-icon"><i class="fas fa-users-cog"></i></span>
              People & Access
            </h4>
            <p class="page-subtitle">Manage company accounts, choose their modules and review account activity.</p>
          </div>
          <div class="d-flex gap-2">
            <a href="company_admins_logs.php?<?= http_build_query(array_merge($_GET, ['export' => 'csv'])) ?>" class="btn-secondary-outline">
              <i class="fas fa-file-csv text-success"></i> Export CSV
            </a>
            <button type="button" class="btn-primary-action" data-bs-toggle="modal" data-bs-target="#assignModeratorModal">
              <i class="fas fa-user-plus"></i> <?= $access_super?'Add Admin / Moderator':'Add Moderator' ?>
            </button>
          </div>
        </div>

        <!-- KPI STATS CARDS -->
        <div class="stats-grid">
          <div class="stat-card">
            <div class="stat-icon icon-sa"><i class="fas fa-shield-alt"></i></div>
            <div class="stat-info">
              <h5><?= $access_super?'Super Admins':'Company' ?></h5>
              <p class="value"><?= $access_super?$total_super_admins_count:htmlspecialchars(get_user_company()) ?></p>
            </div>
          </div>
          <div class="stat-card">
            <div class="stat-icon icon-mod"><i class="fas fa-users-gear"></i></div>
            <div class="stat-info">
              <h5>Company accounts</h5>
              <p class="value"><?= $total_moderators_count ?></p>
            </div>
          </div>
          <div class="stat-card">
            <div class="stat-icon icon-units"><i class="fas fa-building-circle-check"></i></div>
            <div class="stat-info">
              <h5>Assigned Units</h5>
              <p class="value"><?= $covered_companies_count ?> / <?= $total_companies_count ?></p>
            </div>
          </div>
          <div class="stat-card">
            <div class="stat-icon icon-logs"><i class="fas fa-clock-rotate-left"></i></div>
            <div class="stat-info">
              <h5>Logged Actions</h5>
              <p class="value"><?= number_format($total_logs_count) ?></p>
            </div>
          </div>
        </div>

        <!-- TAB NAVIGATION -->
        <div class="tab-nav-container" id="moduleTab" role="tablist">
          <button class="tab-nav-btn <?= $current_tab === 'directory' ? 'active' : '' ?>" id="directory-tab" data-bs-toggle="tab" data-bs-target="#directory-content" type="button" role="tab">
            <i class="fas fa-sitemap"></i> Company access (<?= $total_companies_count ?>)
          </button>
          <button class="tab-nav-btn <?= $current_tab === 'logs' ? 'active' : '' ?>" id="logs-tab" data-bs-toggle="tab" data-bs-target="#logs-content" type="button" role="tab">
            <i class="fas fa-clipboard-list"></i> Activity log (<?= number_format($total_logs_count) ?>)
          </button>
          <?php if($access_super): ?><button class="tab-nav-btn <?= $current_tab === 'superadmins' ? 'active' : '' ?>" id="superadmins-tab" data-bs-toggle="tab" data-bs-target="#superadmins-content" type="button" role="tab">
            <i class="fas fa-user-shield"></i> Super Admins (<?= $total_super_admins_count ?>)
          </button><?php endif; ?>
        </div>

        <!-- TAB CONTENT -->
        <div class="tab-content" id="moduleTabContent">

          <!-- TAB 1: COMPANY DIRECTORY -->
          <div class="tab-pane fade <?= $current_tab === 'directory' ? 'show active' : '' ?>" id="directory-content" role="tabpanel">
            <div class="company-switchbar">
              <label for="companyAccessSelect">Company workspace
                <select id="companyAccessSelect">
                  <?php foreach ($company_moderators as $code => $data): ?>
                    <option value="<?= htmlspecialchars($code) ?>"><?= htmlspecialchars($data['info']['name']) ?> (<?= htmlspecialchars($code) ?>) - <?= count($data['users']) ?> accounts</option>
                  <?php endforeach; ?>
                </select>
              </label>
              <?php if ($access_super): ?>
                <label for="companyRoleFilter">Account role
                  <select id="companyRoleFilter">
                    <option value="">All roles</option>
                    <option value="admin">Company Admins</option>
                    <option value="moderator">Moderators</option>
                  </select>
                </label>
              <?php endif; ?>
              <label for="directorySearchInput">Find an account
                <input type="search" id="directorySearchInput" placeholder="Search name or employee ID">
              </label>
            </div>
            <div id="companyAccessWorkspace">
            <?php foreach($company_moderators as $code=>$data): $users=$data['users']; ?>
            <section class="company-access-panel" data-company-panel="<?= htmlspecialchars($code) ?>" <?= $code!==array_key_first($company_moderators)?'hidden':'' ?>>
                <header class="company-panel-heading"><div><h2><?= htmlspecialchars($data['info']['name']) ?><span><?= htmlspecialchars($code) ?></span></h2><p><span class="company-account-count" role="status"><?= count($users) ?> <?= count($users) === 1 ? 'account' : 'accounts' ?></span><span aria-hidden="true">&middot;</span> <?= number_format($data['asset_count']) ?> assets</p></div><button type="button" class="btn-primary-action open-assign-modal-btn" data-bs-toggle="modal" data-bs-target="#assignModeratorModal" data-company="<?= htmlspecialchars($code) ?>"><i class="fas fa-plus" aria-hidden="true"></i> Add account</button></header>
                <div class="company-access-table-wrap"><table class="company-access-table"><thead><tr><th>Account</th><th>Role</th><th>Module access</th><th>Actions</th></tr></thead><tbody>
                <?php foreach($users as $u): ?>
                <tr data-account-role="<?= htmlspecialchars($u['role']) ?>" data-account-search="<?= htmlspecialchars($u['name'].' '.$u['emp_id']) ?>"><td><button type="button" class="account-profile-trigger" data-employee-profile="<?= htmlspecialchars($u['emp_id']) ?>"><span class="compact-avatar"><?= htmlspecialchars(get_user_initials($u['name'])) ?></span><span><strong><?= htmlspecialchars($u['name']) ?></strong><small><?= htmlspecialchars($u['emp_id']) ?> - <?= htmlspecialchars($u['designation']?:'Designation not recorded') ?></small></span></button></td><td><span class="account-role"><?= $u['role']==='admin'?'Admin':'Moderator' ?></span></td><td><span class="access-count"><?= $u['module_permissions']===null?'Role defaults':count(inventory_role_modules($u['module_permissions'], $u['role'])).' modules' ?></span></td><td><div class="account-row-actions"><button type="button" class="btn btn-link btn-sm p-0 text-primary edit-user-btn"
                                data-bs-toggle="modal"
                                data-bs-target="#assignModeratorModal"
                                data-id="<?= $u['id'] ?>"
                                data-company="<?= htmlspecialchars($code) ?>"
                                data-empid="<?= htmlspecialchars($u['emp_id'] ?? '') ?>"
                                data-name="<?= htmlspecialchars($u['name'] ?? '') ?>"
                                data-role="<?= htmlspecialchars($u['role'] ?? 'moderator') ?>" data-modules="<?= htmlspecialchars(json_encode(inventory_role_modules($u['module_permissions'], $u['role']), JSON_THROW_ON_ERROR), ENT_QUOTES) ?>"
                                data-desig="<?= htmlspecialchars($u['designation'] ?? '') ?>"
                                data-dept="<?= htmlspecialchars($u['department'] ?? '') ?>"
                                data-sec="<?= htmlspecialchars($u['section'] ?? '') ?>"
                                title="Edit User Assignment">
                                <i class="fas fa-pen-to-square" style="font-size: 0.8rem;"></i>
                              </button><form method="POST" onsubmit="return confirm('Are you sure you want to remove this user from the system?');" style="display:inline;"><input type="hidden" name="csrf" value="<?= htmlspecialchars($_SESSION['unified_admin_access_csrf']) ?>">
                                  <input type="hidden" name="action" value="remove_user">
                                  <input type="hidden" name="user_id" value="<?= $u['id'] ?>">
                                  <button type="submit" class="btn btn-link btn-sm p-0 text-danger" title="Remove User">
                                      <i class="fas fa-trash-alt" style="font-size: 0.8rem;"></i>
                                  </button>
                              </form></div></td></tr>
                <?php endforeach; ?>
                </tbody></table></div><p class="company-account-empty" <?= $users?'hidden':'' ?>>No accounts assigned to this company. Use Add account to get started.</p>
            </section>
            <?php endforeach; ?>
            </div>
          </div>

          <!-- TAB 2: AUDIT LOGS -->
          <div class="tab-pane fade <?= $current_tab === 'logs' ? 'show active' : '' ?>" id="logs-content" role="tabpanel">
            <div class="filter-card">
              <form method="GET" action="company_admins_logs.php" class="row g-2 align-items-end">
                <input type="hidden" name="tab" value="logs">

                <div class="col-12 col-md-4">
                  <label class="form-label" style="font-size: 0.68rem; text-transform: uppercase; font-weight: 700; color: var(--slate-700); margin-bottom: 2px;">Search Keyword</label>
                  <input type="text" name="search" class="form-control filter-input" placeholder="Search user, ID, serial, action..." value="<?= htmlspecialchars($filter_search) ?>">
                </div>

                <div class="col-6 col-md-3">
                  <label class="form-label" style="font-size: 0.68rem; text-transform: uppercase; font-weight: 700; color: var(--slate-700); margin-bottom: 2px;">Company / Branch</label>
                  <select name="company" class="form-select filter-input">
                    <option value="">All Companies</option>
                    <?php foreach ($factory_names as $c_code => $c_name): ?>
                      <option value="<?= $c_code ?>" <?= $filter_company === $c_code ? 'selected' : '' ?>><?= $c_code ?> - <?= $c_name ?></option>
                    <?php endforeach; ?>
                  </select>
                </div>

                <div class="col-6 col-md-3">
                  <label class="form-label" style="font-size: 0.68rem; text-transform: uppercase; font-weight: 700; color: var(--slate-700); margin-bottom: 2px;">Action Type</label>
                  <select name="action_type" class="form-select filter-input">
                    <option value="">All Action Types</option>
                    <option value="Login" <?= $filter_action === 'Login' ? 'selected' : '' ?>>Logins</option>
                    <option value="Assign Moderator" <?= $filter_action === 'Assign Moderator' ? 'selected' : '' ?>>Moderator Assignments</option>
                    <option value="Edit" <?= $filter_action === 'Edit' ? 'selected' : '' ?>>Asset Edits</option>
                    <option value="Transfer" <?= $filter_action === 'Transfer' ? 'selected' : '' ?>>Asset Transfers</option>
                    <option value="Batch Upload" <?= $filter_action === 'Batch Upload' ? 'selected' : '' ?>>Batch Uploads</option>
                  </select>
                </div>

                <div class="col-12 col-md-2 d-flex gap-1">
                  <button type="submit" class="btn-primary-action flex-fill justify-content-center" style="height: 31px;">
                    <i class="fas fa-filter"></i> Filter
                  </button>
                  <?php if (!empty($filter_search) || !empty($filter_company) || !empty($filter_action)): ?>
                    <a href="company_admins_logs.php?tab=logs" class="btn-secondary-outline d-flex align-items-center justify-content-center" style="height: 31px; width: 31px; padding: 0;" title="Reset Filters"><i class="fas fa-rotate-left"></i></a>
                  <?php endif; ?>
                </div>
              </form>
            </div>

            <!-- Table -->
            <div class="table-custom-wrapper">
              <div class="table-responsive">
                <table class="table align-middle" id="auditLogsTable">
                  <thead>
                    <tr>
                      <th style="width: 130px;">Timestamp</th>
                      <th style="width: 130px;">Action</th>
                      <th style="width: 160px;">Actor / User</th>
                      <th style="width: 100px;">Company</th>
                      <th>Activity Details</th>
                      <th style="width: 100px;">IP Address</th>
                    </tr>
                  </thead>
                  <tbody>
                    <?php if (!empty($paginated_logs)): ?>
                      <?php foreach ($paginated_logs as $log): ?>
                        <tr>
                          <td style="white-space: nowrap;">
                            <div class="fw-semibold text-dark"><?= date('Y-m-d', strtotime($log['timestamp'])) ?></div>
                            <div class="text-muted" style="font-size: 0.72rem;"><?= date('h:i:s A', strtotime($log['timestamp'])) ?></div>
                          </td>
                          <td>
                            <span class="badge-action <?= $log['badge_color'] ?>">
                              <i class="<?= $log['icon'] ?>"></i> <?= htmlspecialchars($log['type']) ?>
                            </span>
                          </td>
                          <td>
                            <div class="fw-semibold text-dark"><?= htmlspecialchars($log['actor_name']) ?></div>
                            <div class="text-muted" style="font-size: 0.72rem;">ID: <?= htmlspecialchars($log['actor_id']) ?> • <?= htmlspecialchars($log['role']) ?></div>
                          </td>
                          <td>
                            <span class="sn-chip"><?= htmlspecialchars($log['company']) ?></span>
                          </td>
                          <td>
                            <div style="max-width: 500px; line-height: 1.35;" class="text-break">
                              <?= htmlspecialchars($log['details']) ?>
                            </div>
                          </td>
                          <td>
                            <span class="text-muted font-monospace" style="font-size: 0.75rem;"><?= htmlspecialchars($log['ip']) ?></span>
                          </td>
                        </tr>
                      <?php endforeach; ?>
                    <?php else: ?>
                      <tr>
                        <td colspan="6" class="text-center py-4 text-muted">
                          <i class="fas fa-inbox mb-2" style="font-size: 1.5rem; opacity: 0.4;"></i><br>
                          No activity records found matching your filters.
                        </td>
                      </tr>
                    <?php endif; ?>
                  </tbody>
                </table>
              </div>

              <!-- Pagination -->
              <?php if ($total_pages > 1): ?>
                <div class="d-flex justify-content-between align-items-center px-3 py-2 border-top bg-light">
                  <div class="text-muted" style="font-size: 0.75rem;">
                    Showing <?= $offset + 1 ?> to <?= min($offset + $limit, $total_logs_count) ?> of <?= number_format($total_logs_count) ?> entries
                  </div>
                  <nav>
                    <ul class="pagination pagination-sm mb-0">
                      <li class="page-item <?= $page <= 1 ? 'disabled' : '' ?>">
                        <a class="page-link" style="font-size: 0.75rem; padding: 3px 8px;" href="?<?= http_build_query(array_merge($_GET, ['page' => $page - 1, 'tab' => 'logs'])) ?>">Prev</a>
                      </li>
                      <?php for ($p = max(1, $page - 2); $p <= min($total_pages, $page + 2); $p++): ?>
                        <li class="page-item <?= $p == $page ? 'active' : '' ?>">
                          <a class="page-link" style="font-size: 0.75rem; padding: 3px 8px;" href="?<?= http_build_query(array_merge($_GET, ['page' => $p, 'tab' => 'logs'])) ?>"><?= $p ?></a>
                        </li>
                      <?php endfor; ?>
                      <li class="page-item <?= $page >= $total_pages ? 'disabled' : '' ?>">
                        <a class="page-link" style="font-size: 0.75rem; padding: 3px 8px;" href="?<?= http_build_query(array_merge($_GET, ['page' => $page + 1, 'tab' => 'logs'])) ?>">Next</a>
                      </li>
                    </ul>
                  </nav>
                </div>
              <?php endif; ?>
            </div>
          </div>

          <!-- TAB 3: SUPER ADMINS -->
          <div class="tab-pane fade <?= $current_tab === 'superadmins' ? 'show active' : '' ?>" id="superadmins-content" role="tabpanel">
            <header class="superadmin-compact-heading"><h2>Super administrators</h2><span>Full access across all companies</span></header>
            <div class="superadmin-compact-directory">
              <?php foreach($super_admins as $sa): ?>
              <button type="button" class="superadmin-person" data-employee-profile="<?= htmlspecialchars($sa['emp_id']) ?>">
                <span class="compact-avatar"><?= htmlspecialchars(get_user_initials($sa['name'])) ?></span><span class="superadmin-person-info"><strong><?= htmlspecialchars($sa['name']) ?></strong><small><?= htmlspecialchars($sa['emp_id']) ?></small></span><span class="superadmin-person-role">Super Admin</span><span class="profile-open-indicator" aria-hidden="true">&nearr;</span>
              </button>
              <?php endforeach; ?>
            </div>
          </div>

        </div> <!-- End Tab Content -->

      </div>
    </div>
  </div>
</div>

<!-- MODAL: ASSIGN / ADD COMPANY USER (ADMIN / MODERATOR) -->
<div class="modal fade" id="assignModeratorModal" tabindex="-1" aria-hidden="true">
  <div class="modal-dialog modal-dialog-centered modal-xl">
    <div class="modal-content" style="border-radius: 10px; border: 1px solid var(--slate-200); box-shadow: 0 10px 25px rgba(0,0,0,0.1);">
      <div class="modal-header py-2 px-3 bg-light border-bottom">
        <h6 class="modal-title fw-bold text-dark mb-0" id="assignModalTitle" style="font-size: 0.95rem;">
          <i class="fas fa-user-shield text-primary me-2"></i> Add Company Admin / Moderator
        </h6>
        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
      </div>

      <form method="POST" action="company_admins_logs.php" id="assignModeratorForm"><input type="hidden" name="csrf" value="<?= htmlspecialchars($_SESSION['unified_admin_access_csrf']) ?>">
        <input type="hidden" name="action" value="assign_moderator">
        <input type="hidden" name="user_db_id" id="modal_user_db_id" value="">

        <div class="modal-body p-3 account-access-layout" style="font-size: 0.85rem;"><section class="account-details"><div class="access-section-heading"><span>01</span><div><h3>Account details</h3><p>Choose a company and assign a role.</p></div></div><div class="account-panel-scroll" tabindex="0" aria-label="Account details fields">
          <div class="row g-2">
            <!-- Company Selection -->
            <div class="col-12">
              <label class="form-label fw-bold" style="font-size: 0.68rem; text-transform: uppercase; color: var(--slate-700); margin-bottom: 2px;">Target Company / Factory *</label>
              <select name="factory_name" id="modal_factory_name" class="form-select" style="height: 32px; font-size: 0.82rem; border-radius: 6px;" required>
                <option value="">-- Select Company --</option>
                <?php foreach ($factory_names as $c_code => $c_name): ?>
                  <option value="<?= htmlspecialchars($c_code) ?>" <?= !$access_super?'selected':'' ?>><?= htmlspecialchars($c_code) ?> - <?= htmlspecialchars($c_name) ?></option>
                <?php endforeach; ?>
              </select>
            </div>

            <!-- Role Selection -->
            <div class="col-12">
              <label class="form-label fw-bold" style="font-size: 0.68rem; text-transform: uppercase; color: var(--slate-700); margin-bottom: 2px;">Assigned Role *</label>
              <select name="role" id="modal_role" class="form-select" style="height: 32px; font-size: 0.82rem; border-radius: 6px;" required>
                <?php if($access_super): ?><option value="admin">Company Admin</option><?php endif; ?>
                <option value="moderator" selected>Company Moderator</option>
              </select>
            </div>

            <!-- Employee ID with Dynamic Lookup -->
            <div class="col-12">
              <label class="form-label fw-bold" style="font-size: 0.68rem; text-transform: uppercase; color: var(--slate-700); margin-bottom: 2px;">Employee ID / User ID *</label>
              <div class="input-group">
                <span class="input-group-text py-0" style="font-size: 0.80rem;"><i class="fas fa-id-badge"></i></span>
                <input type="text" name="emp_id" id="modal_emp_id" class="form-control" style="height: 32px; font-size: 0.82rem;" placeholder="e.g. 18003835" required autocomplete="off">
                <button class="btn btn-outline-secondary" type="button" id="btnLookupEmp" style="font-size: 0.78rem; font-weight: 600; padding: 0 10px;">
                  <i class="fas fa-search me-1"></i> Lookup
                </button>
              </div>
              <div id="lookupStatus" class="form-text mt-1" style="font-size: 0.72rem;">Type Employee ID to auto-fetch details from Manage Employees.</div>
            </div>

            <!-- Full Name -->
            <div class="col-12">
              <label class="form-label fw-bold" style="font-size: 0.68rem; text-transform: uppercase; color: var(--slate-700); margin-bottom: 2px;">Full Name *</label>
              <input type="text" name="name" id="modal_name" class="form-control" style="height: 32px; font-size: 0.82rem; border-radius: 6px;" placeholder="e.g. Md. Bayezid Hasan" required>
            </div>

            <!-- Designation, Department & Section -->
            <div class="col-4">
              <label class="form-label fw-bold" style="font-size: 0.68rem; text-transform: uppercase; color: var(--slate-700); margin-bottom: 2px;">Designation</label>
              <input type="text" name="designation" id="modal_designation" class="form-control" style="height: 32px; font-size: 0.82rem; border-radius: 6px;" placeholder="e.g. Officer">
            </div>
            <div class="col-4">
              <label class="form-label fw-bold" style="font-size: 0.68rem; text-transform: uppercase; color: var(--slate-700); margin-bottom: 2px;">Department</label>
              <input type="text" name="department" id="modal_department" class="form-control" style="height: 32px; font-size: 0.82rem; border-radius: 6px;" placeholder="e.g. IT">
            </div>
            <div class="col-4">
              <label class="form-label fw-bold" style="font-size: 0.68rem; text-transform: uppercase; color: var(--slate-700); margin-bottom: 2px;">Section</label>
              <input type="text" name="section" id="modal_section" class="form-control" style="height: 32px; font-size: 0.82rem; border-radius: 6px;" placeholder="e.g. Software">
            </div>

            <!-- Login Password -->
            <div class="col-12">
              <label class="form-label fw-bold" style="font-size: 0.68rem; text-transform: uppercase; color: var(--slate-700); margin-bottom: 2px;">Login Password <span class="text-muted fw-normal" id="modal_password_hint">(required for new accounts)</span></label>
              <div class="input-group">
                <input type="password" name="password" id="modal_password" class="form-control" style="height: 32px; font-size: 0.82rem;" placeholder="Upper, lower, number &amp; special character" autocomplete="new-password" data-password-policy>
                <button class="btn btn-outline-secondary" type="button" id="togglePasswordBtn" style="padding: 0 10px;">
                  <i class="fas fa-eye" id="togglePasswordIcon" style="font-size: 0.78rem;"></i>
                </button>
              </div>
            </div>
          </div></div></section>
          <section class="account-modules"><div class="access-section-heading"><span>02</span><div><h3>Module access</h3><p>Select the modules this account can open.</p></div></div>
          <div class="access-toolbar"><span id="moduleSelectionCount" role="status"></span><div class="access-selection-actions"><button type="button" data-access-select="all"><i class="far fa-check-square" aria-hidden="true"></i> Select all</button><button type="button" data-access-select="none"><i class="fas fa-minus" aria-hidden="true"></i> Clear</button></div></div>
          <div class="access-dashboard">Dashboard <span>Always available</span></div>
          <div class="access-dashboard" id="companyAdminModuleDefaults" hidden>Manage Employees and Company Admins &amp; Logs <span>Company Admin access</span></div>
          <div class="account-panel-scroll" tabindex="0" aria-label="Available modules">
          <?php $moduleCatalog = inventory_modules(); ?>
          <?php foreach (inventory_module_groups() as $group => $keys): ?>
            <?php $available = array_filter($keys, static fn($key) => $access_super || inventory_can_module($pdo, $key)); ?>
            <?php if (!$available) continue; ?>
            <fieldset class="access-module-group" <?= $group === 'Administration' ? 'data-moderator-modules' : '' ?>>
              <legend><?= htmlspecialchars($group) ?></legend>
              <div class="access-module-grid">
                <?php foreach ($available as $key): ?>
                  <label class="access-module"><input type="checkbox" name="modules[]" value="<?= htmlspecialchars($key) ?>"><span><?= htmlspecialchars($moduleCatalog[$key]['label']) ?><?= $key === 'asset_drafts' ? ' (requires Asset Management)' : '' ?></span></label>
                <?php endforeach; ?>
              </div>
            </fieldset>
          <?php endforeach; ?>
          <p class="access-footnote"><?= $access_super ? 'Selected modules apply within the account’s company.' : 'Choose from the modules your account can open. Moderator access applies within your company.' ?></p></div></section>
        </div>

        <div class="modal-footer py-2 px-3 bg-light border-top">
          <button type="button" class="btn btn-secondary px-3 py-1" style="font-size: 0.80rem; border-radius: 6px;" data-bs-dismiss="modal">Cancel</button>
          <button type="submit" class="btn-primary-action px-3 py-1" style="font-size: 0.80rem;"><i class="fas fa-check me-1"></i> Save Assignment</button>
        </div>
      </form>

    </div>
  </div>
</div>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0-alpha3/dist/js/bootstrap.bundle.min.js"></script>
<script>
document.addEventListener("DOMContentLoaded", () => {
    // 1. Live Directory Search
    const directorySearch = document.getElementById('directorySearchInput');
    const companySelectView = document.getElementById('companyAccessSelect');
    const companyRoleFilter = document.getElementById('companyRoleFilter');
    function filterDirectory() {
        const term = (directorySearch?.value || '').trim().toLowerCase();
        const role = companyRoleFilter?.value || '';
        for (const panel of document.querySelectorAll('[data-company-panel]')) {
            panel.hidden = panel.dataset.companyPanel !== companySelectView?.value;
            if (panel.hidden) continue;

            const rows = panel.querySelectorAll('[data-account-search]');
            let roleMatches = 0;
            let shown = 0;
            for (const row of rows) {
                const matchesRole = !role || row.dataset.accountRole === role;
                if (matchesRole) roleMatches++;
                row.hidden = !matchesRole || !row.dataset.accountSearch.toLowerCase().includes(term);
                if (!row.hidden) shown++;
            }
            const count = panel.querySelector('.company-account-count');
            const countLabel = shown === 1 ? '1 account' : shown.toLocaleString() + ' accounts';
            if (count.textContent !== countLabel) count.textContent = countLabel;
            const empty = panel.querySelector('.company-account-empty');
            empty.hidden = shown > 0;
            if (shown === 0) {
                if (!rows.length) {
                    empty.textContent = 'No accounts assigned to this company.';
                } else if (!roleMatches) {
                    empty.textContent = 'No ' + companyRoleFilter.selectedOptions[0].textContent.trim().toLowerCase() + ' in this company.';
                } else {
                    empty.textContent = 'No accounts match your search.';
                }
            }
        }
    }
    directorySearch?.addEventListener('input', filterDirectory);
    companyRoleFilter?.addEventListener('change', filterDirectory);
    companySelectView?.addEventListener('change', () => {
        directorySearch.value = '';
        filterDirectory();
    });
    filterDirectory();

    // 2. Elements
    const assignModalEl = document.getElementById('assignModeratorModal');
    const assignModalTitle = document.getElementById('assignModalTitle');
    const userDbIdInput = document.getElementById('modal_user_db_id');
    const companySelect = document.getElementById('modal_factory_name');
    const roleSelect = document.getElementById('modal_role');
    const empInput = document.getElementById('modal_emp_id');
    const nameInput = document.getElementById('modal_name');
    const desigInput = document.getElementById('modal_designation');
    const deptInput = document.getElementById('modal_department');
    const secInput = document.getElementById('modal_section');
    const passInput = document.getElementById('modal_password');
    const statusText = document.getElementById('lookupStatus');
    const lookupBtn = document.getElementById('btnLookupEmp');
    const togglePassBtn = document.getElementById('togglePasswordBtn');
    const passIcon = document.getElementById('togglePasswordIcon');

    // Helper: Select Company by Code or Name
    function selectCompanyOption(comp) {
        if (!comp || !companySelect) return;
        const cleanComp = comp.trim().toLowerCase();
        for (let i = 0; i < companySelect.options.length; i++) {
            const opt = companySelect.options[i];
            const val = opt.value.trim().toLowerCase();
            const txt = opt.textContent.trim().toLowerCase();
            if (val === cleanComp || txt === cleanComp || txt.startsWith(cleanComp + ' ') || txt.includes(cleanComp)) {
                companySelect.selectedIndex = i;
                return;
            }
        }
    }

    // Helper: Reset Modal for Add
    function resetAssignModal(targetCompany = '') {
        if (assignModalTitle) {
            assignModalTitle.innerHTML = '<i class="fas fa-user-shield text-primary me-2"></i> <?= $access_super?'Add Company Admin / Moderator':'Add Company Moderator' ?>';
        }
        if (userDbIdInput) userDbIdInput.value = '';
        if (companySelect) {
            if (targetCompany) {
                selectCompanyOption(targetCompany);
            } else {
                companySelect.value = <?= json_encode($access_super?'':get_user_company()) ?>;
            }
        }
        if (roleSelect) roleSelect.value = 'moderator';
        window.setAccountModules?.([]);
        if (empInput) empInput.value = '';
        if (nameInput) nameInput.value = '';
        if (desigInput) desigInput.value = '';
        if (deptInput) deptInput.value = '';
        if (secInput) secInput.value = '';
        if (passInput) {
            passInput.value = '';
            passInput.type = 'password';
            passInput.required = true;
            passInput.dataset.passwordOptional = '0';
            passInput.placeholder = 'Upper, lower, number & special character';
            passInput.passwordPolicyUpdate?.();
        }
        const passHint = document.getElementById('modal_password_hint');
        if (passHint) passHint.textContent = '(required for new accounts)';
        if (passIcon) passIcon.className = 'fas fa-eye';
        if (statusText) statusText.innerHTML = '<span class="text-muted">Type Employee ID to auto-fetch details from Manage Employees.</span>';
    }

    // Helper: Populate Modal for Edit
    function populateEditModal(btn) {
        if (assignModalTitle) {
            assignModalTitle.innerHTML = '<i class="fas fa-pen-to-square text-primary me-2"></i> Edit Company User (Admin / Moderator)';
        }
        if (userDbIdInput) userDbIdInput.value = btn.getAttribute('data-id') || '';
        const comp = btn.getAttribute('data-company') || '';
        if (companySelect) selectCompanyOption(comp);
        if (roleSelect) roleSelect.value = btn.getAttribute('data-role') || 'moderator';
        const granted = JSON.parse(btn.dataset.modules || '[]');
        window.setAccountModules?.(granted);
        if (empInput) empInput.value = btn.getAttribute('data-empid') || '';
        if (nameInput) nameInput.value = btn.getAttribute('data-name') || '';
        if (desigInput) desigInput.value = btn.getAttribute('data-desig') || '';
        if (deptInput) deptInput.value = btn.getAttribute('data-dept') || '';
        if (secInput) secInput.value = btn.getAttribute('data-sec') || '';
        if (passInput) {
            passInput.value = '';
            passInput.type = 'password';
            passInput.required = false;
            passInput.dataset.passwordOptional = '1';
            passInput.placeholder = 'Leave blank to keep the current password';
            passInput.passwordPolicyUpdate?.();
        }
        const passHintEdit = document.getElementById('modal_password_hint');
        if (passHintEdit) passHintEdit.textContent = '(optional — only to change it)';
        if (passIcon) passIcon.className = 'fas fa-eye';
        if (statusText) statusText.innerHTML = '<span class="text-info"><i class="fas fa-info-circle me-1"></i> Editing existing user assignment.</span>';
    }

    // Bootstrap modal show listener
    if (assignModalEl) {
        assignModalEl.addEventListener('show.bs.modal', (e) => {
            const btn = e.relatedTarget;
            if (btn && btn.classList.contains('edit-user-btn')) {
                populateEditModal(btn);
            } else if (btn && btn.classList.contains('open-assign-modal-btn')) {
                const comp = btn.getAttribute('data-company') || '';
                resetAssignModal(comp);
            } else {
                // Top header button or direct open
                resetAssignModal('');
            }
        });

        assignModalEl.addEventListener('shown.bs.modal', () => {
            if (empInput && !empInput.value) {
                empInput.focus();
            } else if (nameInput && !nameInput.value) {
                nameInput.focus();
            }
        });
    }

    // Helper: Escape HTML
    function escapeHtml(str) {
        if (!str) return '';
        return String(str)
            .replace(/&/g, '&amp;')
            .replace(/</g, '&lt;')
            .replace(/>/g, '&gt;')
            .replace(/"/g, '&quot;');
    }

    // Dynamic Employee Lookup
    function performEmployeeLookup() {
        const empId = empInput ? empInput.value.trim() : '';
        if (!empId) {
            if (statusText) statusText.innerHTML = '<span class="text-muted">Type Employee ID to auto-fetch details from Manage Employees.</span>';
            return;
        }

        if (statusText) {
            statusText.innerHTML = '<span class="text-primary"><i class="fas fa-spinner fa-spin me-1"></i> Searching Manage Employees...</span>';
        }
        if (lookupBtn) {
            lookupBtn.disabled = true;
            lookupBtn.innerHTML = '<i class="fas fa-spinner fa-spin"></i>';
        }

        const formData = new FormData();
        formData.append('emp_id', empId);

        fetch('fetch_employee.php', {
            method: 'POST',
            body: formData
        })
        .then(res => res.json())
        .then(resData => {
            const data = (resData && resData.data) ? resData.data : resData;
            if (data && data.name && data.name !== 'Migrated User') {
                if (nameInput) nameInput.value = data.name || '';
                if (desigInput) desigInput.value = data.designation || '';
                if (deptInput) deptInput.value = data.department || '';
                if (secInput) secInput.value = data.section || '';

                // Auto match company if company dropdown is not chosen yet
                if (data.company && companySelect && (!companySelect.value || companySelect.value === '')) {
                    selectCompanyOption(data.company);
                }

                // If user already has an existing role in account table
                if (data.existing_role && roleSelect) {
                    roleSelect.value = data.existing_role;
                }

                let details = [];
                if (data.designation) details.push(data.designation);
                if (data.department) details.push(data.department);
                if (data.section) details.push(data.section);
                const detailStr = details.length ? ' (' + details.join(' • ') + ')' : '';

                let roleNotice = '';
                if (data.existing_role) {
                    const rTitle = data.existing_role === 'admin' ? 'Company Admin' : 'Company Moderator';
                    const fTitle = data.existing_factory ? ' for ' + data.existing_factory : '';
                    roleNotice = ' <span class="badge bg-warning text-dark ms-1">Existing ' + rTitle + fTitle + '</span>';
                }

                if (statusText) {
                    statusText.innerHTML = '<span class="text-success"><i class="fas fa-check-circle me-1"></i> Fetched from Manage Employees: <b>' + escapeHtml(data.name) + '</b>' + escapeHtml(detailStr) + roleNotice + '</span>';
                }
            } else {
                if (statusText) {
                    statusText.innerHTML = '<span class="text-warning"><i class="fas fa-info-circle me-1"></i> ID not found in Manage Employees. You can enter details manually.</span>';
                }
            }
        })
        .catch(() => {
            if (statusText) {
                statusText.innerHTML = '<span class="text-muted"><i class="fas fa-exclamation-circle me-1"></i> Auto-fetch unavailable. Enter details manually.</span>';
            }
        })
        .finally(() => {
            if (lookupBtn) {
                lookupBtn.disabled = false;
                lookupBtn.innerHTML = '<i class="fas fa-search me-1"></i> Lookup';
            }
        });
    }

    // Auto-fetch event triggers: Typing (debounced), Blur, Change, Paste, Enter key
    let typingTimer = null;
    if (empInput) {
        empInput.addEventListener('input', () => {
            clearTimeout(typingTimer);
            const val = empInput.value.trim();
            if (val.length >= 3) {
                typingTimer = setTimeout(() => {
                    performEmployeeLookup();
                }, 350);
            }
        });

        empInput.addEventListener('blur', performEmployeeLookup);
        empInput.addEventListener('change', performEmployeeLookup);
        empInput.addEventListener('paste', () => {
            setTimeout(performEmployeeLookup, 60);
        });

        empInput.addEventListener('keydown', (e) => {
            if (e.key === 'Enter' || e.keyCode === 13) {
                e.preventDefault();
                performEmployeeLookup();
            }
        });
    }

    if (lookupBtn) {
        lookupBtn.addEventListener('click', performEmployeeLookup);
    }

    // Toggle Password Visibility
    if (togglePassBtn && passInput && passIcon) {
        togglePassBtn.addEventListener('click', () => {
            if (passInput.type === 'password') {
                passInput.type = 'text';
                passIcon.className = 'fas fa-eye-slash';
            } else {
                passInput.type = 'password';
                passIcon.className = 'fas fa-eye';
            }
        });
    }
});
</script>

<div class="modal fade employee-profile-modal" id="employeeAccountProfile" tabindex="-1" aria-labelledby="employeeAccountProfileTitle" aria-hidden="true"><div class="modal-dialog modal-dialog-centered"><div class="modal-content"><div class="modal-header"><div><span class="access-eyebrow">MANAGE EMPLOYEES</span><h2 id="employeeAccountProfileTitle">Employee information</h2></div><button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button></div><div class="modal-body"><p id="employeeAccountProfileStatus" role="status"></p><dl id="employeeAccountProfileFields"></dl></div></div></div></div>
<script src="js/company_access.js?v=<?= filemtime(__DIR__ . '/js/company_access.js') ?>"></script>
<script src="js/password_strength.js?v=20261122-1"></script>
</body>
</html>
