<?php
// company_admins_logs.php - Company Admins & Moderators Directory with Unified Audit Logs
require_once 'config.php';
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

// Strictly Super Admin only
if (!isset($_SESSION['logged_in']) || empty($_SESSION['is_admin'])) {
    header("Location: dashboard.php");
    exit();
}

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
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'assign_moderator') {
    $emp_id_post = trim($_POST['emp_id'] ?? '');
    $name_post = trim($_POST['name'] ?? '');
    $password_post = trim($_POST['password'] ?? '');
    $factory_post = trim($_POST['factory_name'] ?? '');
    $designation_post = trim($_POST['designation'] ?? '');
    $department_post = trim($_POST['department'] ?? '');

    if (!empty($emp_id_post) && !empty($name_post) && !empty($factory_post)) {
        try {
            // 1. First upsert employee_info to satisfy foreign key constraints
            $chk_emp = $pdo->prepare("SELECT emp_id FROM employee_info WHERE emp_id = ?");
            $chk_emp->execute([$emp_id_post]);
            if ($chk_emp->fetch()) {
                $upd_emp = $pdo->prepare("UPDATE employee_info SET name = ?, designation = ?, department = ?, company = ? WHERE emp_id = ?");
                $upd_emp->execute([$name_post, $designation_post, $department_post, $factory_post, $emp_id_post]);
            } else {
                $ins_emp = $pdo->prepare("INSERT INTO employee_info (emp_id, name, designation, department, company) VALUES (?, ?, ?, ?, ?)");
                $ins_emp->execute([$emp_id_post, $name_post, $designation_post, $department_post, $factory_post]);
            }

            // 2. Check if user already exists in users table
            $chk_stmt = $pdo->prepare("SELECT id FROM users WHERE emp_id = ?");
            $chk_stmt->execute([$emp_id_post]);
            $existing_user = $chk_stmt->fetch(PDO::FETCH_ASSOC);

            if ($existing_user) {
                if (!empty($password_post)) {
                    $upd_stmt = $pdo->prepare("UPDATE users SET name = ?, designation = ?, department = ?, factory_name = ?, password = ?, updated_at = NOW() WHERE emp_id = ?");
                    $upd_stmt->execute([$name_post, $designation_post, $department_post, $factory_post, $password_post, $emp_id_post]);
                } else {
                    $upd_stmt = $pdo->prepare("UPDATE users SET name = ?, designation = ?, department = ?, factory_name = ?, updated_at = NOW() WHERE emp_id = ?");
                    $upd_stmt->execute([$name_post, $designation_post, $department_post, $factory_post, $emp_id_post]);
                }
            } else {
                $pwd_to_use = !empty($password_post) ? $password_post : '123456';
                $ins_stmt = $pdo->prepare("INSERT INTO users (emp_id, name, designation, department, password, factory_name) VALUES (?, ?, ?, ?, ?, ?)");
                $ins_stmt->execute([$emp_id_post, $name_post, $designation_post, $department_post, $pwd_to_use, $factory_post]);
            }

            // 3. Log event into user_logs
            try {
                $ip = $_SERVER['REMOTE_ADDR'] ?? '127.0.0.1';
                $log_stmt = $pdo->prepare("INSERT INTO user_logs (emp_id, user_name, role, company_code, action_type, description, ip_address) VALUES (?, ?, 'Super Admin', ?, 'Assign Moderator', ?, ?)");
                $desc = "Assigned {$name_post} (ID: {$emp_id_post}) as moderator for {$factory_post}";
                $log_stmt->execute([$emp_id, 'Admin User', $factory_post, $desc, $ip]);
            } catch (Exception $e) {}

            $_SESSION['success'] = "Moderator '{$name_post}' assigned successfully to {$factory_post}!";
            header("Location: company_admins_logs.php?tab=directory");
            exit();
        } catch (Exception $e) {
            $_SESSION['error'] = "Error assigning moderator: " . $e->getMessage();
            header("Location: company_admins_logs.php?tab=directory");
            exit();
        }
    } else {
        $_SESSION['error'] = "Employee ID, Name, and Target Company are required.";
        header("Location: company_admins_logs.php?tab=directory");
        exit();
    }
}

// 1. Fetch Companies
$factory_names = get_factory_names();

// 2. Fetch Super Admins
$super_admins = [];
try {
    $stmt_admin = $pdo->query("SELECT id, emp_id, name, created_at, updated_at FROM admin ORDER BY id ASC");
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
        SELECT u.id, u.emp_id, u.name, u.designation, u.department, u.factory_name, u.created_at,
               e.email, e.section
        FROM users u
        LEFT JOIN employee_info e ON u.emp_id = e.emp_id
        ORDER BY u.factory_name ASC, u.name ASC
    ");
    while ($u = $stmt_users->fetch(PDO::FETCH_ASSOC)) {
        $f_code = $u['factory_name'];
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
$filter_company = trim($_GET['company'] ?? '');
$filter_action = trim($_GET['action_type'] ?? '');
$filter_search = trim($_GET['search'] ?? '');
$current_tab = trim($_GET['tab'] ?? 'directory');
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
  <title>Company Admins & Logs - Purbani IT</title>
  <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0-alpha3/dist/css/bootstrap.min.css" rel="stylesheet">
  <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.7.2/css/all.min.css">
  
  <style>
    @import url('https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800&family=JetBrains+Mono:wght@500;600;700&display=swap');
    
    html, body {
      height: 100vh;
      overflow: hidden;
      background: #F8FAFC;
      font-family: 'Inter', -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, sans-serif;
      font-size: 15px;
      color: #1E293B;
      margin: 0;
      padding: 0;
      -webkit-font-smoothing: antialiased;
    }

    .main-content-logs {
      height: 100vh;
      overflow-y: auto;
      padding: 1.5rem 2rem;
    }

    .main-content-logs::-webkit-scrollbar {
      width: 6px;
    }
    .main-content-logs::-webkit-scrollbar-track {
      background: #F1F5F9;
    }
    .main-content-logs::-webkit-scrollbar-thumb {
      background: #CBD5E1;
      border-radius: 4px;
    }

    .dashboard-header {
      display: flex;
      justify-content: space-between;
      align-items: center;
      margin-bottom: 1.25rem;
      padding-bottom: 1rem;
      border-bottom: 1px solid #E2E8F0;
      flex-wrap: wrap;
      gap: 12px;
    }

    .header-title-group {
      display: flex;
      align-items: center;
      gap: 14px;
    }

    .header-icon-badge {
      width: 44px;
      height: 44px;
      border-radius: 12px;
      background: linear-gradient(135deg, #3B82F6, #2563EB);
      color: #ffffff;
      display: flex;
      align-items: center;
      justify-content: center;
      font-size: 1.25rem;
      box-shadow: 0 4px 10px rgba(37,99,235,0.22);
    }

    .dashboard-title {
      font-size: 1.45rem;
      font-weight: 800;
      color: #0F172A;
      margin: 0;
      letter-spacing: -0.01em;
    }

    .dashboard-subtitle {
      font-size: 0.95rem;
      color: #64748B;
      margin: 4px 0 0 0;
    }

    .btn-header-action {
      font-weight: 600;
      font-size: 0.92rem;
      padding: 9px 18px;
      border-radius: 8px;
      display: inline-flex;
      align-items: center;
      gap: 8px;
      transition: all 0.2s;
      text-decoration: none;
    }
    .btn-assign-mod {
      background: linear-gradient(135deg, #3B82F6, #2563EB);
      color: #ffffff !important;
      border: none;
      box-shadow: 0 3px 8px rgba(37, 99, 235, 0.25);
    }
    .btn-assign-mod:hover {
      background: linear-gradient(135deg, #2563EB, #1D4ED8);
      transform: translateY(-1px);
    }
    .btn-export-csv {
      background: #FFFFFF;
      color: #16A34A !important;
      border: 1px solid #BBF7D0;
    }
    .btn-export-csv:hover {
      background: #F0FDF4;
      border-color: #86EFAC;
    }

    /* Stats Cards */
    .stats-grid {
      display: grid;
      grid-template-columns: repeat(4, 1fr);
      gap: 1rem;
      margin-bottom: 1.5rem;
    }

    @media (max-width: 992px) {
      .stats-grid {
        grid-template-columns: repeat(2, 1fr);
      }
    }

    .stat-card {
      background: #FFFFFF;
      border-radius: 12px;
      padding: 1.1rem 1.3rem;
      border: 1px solid #E2E8F0;
      box-shadow: 0 1px 3px rgba(0, 0, 0, 0.03);
      display: flex;
      align-items: center;
      gap: 14px;
      transition: all 0.2s ease;
    }
    .stat-card:hover {
      transform: translateY(-2px);
      box-shadow: 0 6px 12px rgba(0, 0, 0, 0.06);
      border-color: #CBD5E1;
    }
    .stat-icon {
      width: 48px;
      height: 48px;
      border-radius: 10px;
      display: flex;
      align-items: center;
      justify-content: center;
      font-size: 1.25rem;
      flex-shrink: 0;
    }
    .icon-sa { background: #FAF5FF; color: #9333EA; }
    .icon-mod { background: #EFF6FF; color: #2563EB; }
    .icon-units { background: #F0FDF4; color: #16A34A; }
    .icon-logs { background: #FFF7ED; color: #EA580C; }
    .stat-info h5 { 
      margin: 0 0 2px 0; 
      font-size: 0.85rem; 
      color: #64748B; 
      font-weight: 700; 
      text-transform: uppercase; 
      letter-spacing: 0.5px; 
    }
    .stat-info .value { 
      font-size: 1.65rem; 
      font-weight: 800; 
      color: #0F172A; 
      margin: 0; 
      line-height: 1.1; 
    }

    /* Tab Switcher */
    .tab-nav-container {
      display: flex;
      gap: 8px;
      border-bottom: 2px solid #E2E8F0;
      margin-bottom: 1.25rem;
    }
    .tab-nav-btn {
      background: transparent;
      border: none;
      border-bottom: 3px solid transparent;
      padding: 10px 20px;
      font-size: 0.98rem;
      font-weight: 600;
      color: #64748B;
      display: inline-flex;
      align-items: center;
      gap: 8px;
      cursor: pointer;
      transition: all 0.2s;
    }
    .tab-nav-btn:hover {
      color: #0F172A;
    }
    .tab-nav-btn.active {
      color: #2563EB;
      border-bottom-color: #2563EB;
      background: transparent;
      font-weight: 700;
    }

    /* Directory Cards */
    .company-box {
      background: #FFFFFF;
      border: 1px solid #E2E8F0;
      border-radius: 12px;
      box-shadow: 0 1px 3px rgba(0, 0, 0, 0.02);
      height: 100%;
      display: flex;
      flex-direction: column;
      overflow: hidden;
      transition: all 0.2s ease;
    }
    .company-box:hover {
      border-color: #93C5FD;
      box-shadow: 0 6px 16px rgba(0, 0, 0, 0.06);
      transform: translateY(-2px);
    }
    .company-box-header {
      padding: 12px 16px;
      background: #F8FAFC;
      border-bottom: 1px solid #F1F5F9;
      display: flex;
      align-items: center;
      justify-content: space-between;
    }
    .company-box-body {
      padding: 14px 16px;
      flex: 1;
      display: flex;
      flex-direction: column;
      gap: 10px;
    }
    .mod-card-row {
      display: flex;
      align-items: center;
      gap: 10px;
      padding: 8px 12px;
      background: #F8FAFC;
      border: 1px solid #F1F5F9;
      border-radius: 8px;
    }
    .mod-circle-avatar {
      width: 38px;
      height: 38px;
      border-radius: 50%;
      font-weight: 700;
      font-size: 0.92rem;
      display: flex;
      align-items: center;
      justify-content: center;
      flex-shrink: 0;
    }

    .sn-chip {
      font-family: 'JetBrains Mono', 'Consolas', monospace;
      font-size: 0.88rem;
      font-weight: 700;
      color: #2563EB;
      background: #EFF6FF;
      border: 1px solid #DBEAFE;
      padding: 2px 8px;
      border-radius: 6px;
      display: inline-block;
    }

    /* Logs Filter Toolbar */
    .filter-card {
      background: #FFFFFF;
      border-radius: 12px;
      padding: 1.1rem 1.4rem;
      border: 1px solid #E2E8F0;
      box-shadow: 0 1px 3px rgba(0, 0, 0, 0.03);
      margin-bottom: 1.25rem;
    }
    .filter-input {
      height: 40px !important;
      font-size: 0.92rem !important;
      border-radius: 8px !important;
      border: 1px solid #CBD5E1 !important;
      padding: 6px 12px !important;
    }

    /* Table Container */
    .table-container {
      background: #FFFFFF;
      border-radius: 12px;
      border: 1px solid #E2E8F0;
      box-shadow: 0 2px 6px rgba(0, 0, 0, 0.03);
      overflow: hidden;
      margin-bottom: 1.5rem;
    }
    .table-responsive {
      max-height: 62vh;
      overflow-y: auto;
    }
    .table {
      margin-bottom: 0;
      width: 100%;
      border-collapse: separate;
      border-spacing: 0;
      font-size: 0.92rem;
    }
    .table thead th {
      position: sticky;
      top: 0;
      background: #0F172A;
      color: #FFFFFF;
      font-weight: 700;
      font-size: 0.82rem;
      text-transform: uppercase;
      letter-spacing: 0.5px;
      padding: 12px 16px;
      border-bottom: none;
      white-space: nowrap;
      z-index: 10;
    }
    .table tbody td {
      padding: 11px 16px;
      vertical-align: middle;
      border-bottom: 1px solid #F1F5F9;
      color: #334155;
      font-size: 0.92rem;
    }
    .table tbody tr:hover {
      background-color: #F8FAFC !important;
    }

    .badge-action {
      font-size: 0.80rem;
      font-weight: 700;
      padding: 4px 10px;
      border-radius: 6px;
      display: inline-flex;
      align-items: center;
      gap: 5px;
    }
    .badge-login { background: #EFF6FF; color: #1D4ED8; border: 1px solid #BFDBFE; }
    .badge-edit { background: #FFFBEB; color: #B45309; border: 1px solid #FDE68A; }
    .badge-transfer { background: #FAF5FF; color: #7E22CE; border: 1px solid #E9D5FF; }
    .badge-upload { background: #ECFEFF; color: #0E7490; border: 1px solid #A5F3FC; }
    .badge-create { background: #F0FDF4; color: #15803D; border: 1px solid #BBF7D0; }
  </style>
</head>
<body>
<div class="container-fluid p-0">
  <div class="row g-0">
    <!-- Sidebar -->
    <?php include 'sidebar.php'; ?>
    
    <!-- Main Content -->
    <div class="col-md-9 col-lg-10 main-content-logs">
      <div style="max-width: 1300px; margin: 0 auto;">
        
        <!-- HEADER -->
        <div class="dashboard-header">
          <div class="header-title-group">
            <div class="header-icon-badge">
              <i class="fas fa-users-cog"></i>
            </div>
            <div>
              <h1 class="dashboard-title">Company Admins & System Audit Logs</h1>
              <p class="dashboard-subtitle">Directory of company moderators, master administrators, and unified operational logs</p>
            </div>
          </div>
          <div class="d-flex gap-2">
            <a href="company_admins_logs.php?<?= http_build_query(array_merge($_GET, ['export' => 'csv'])) ?>" class="btn-header-action btn-export-csv">
              <i class="fas fa-file-csv"></i> Export Logs CSV
            </a>
            <button type="button" class="btn-header-action btn-assign-mod" data-bs-toggle="modal" data-bs-target="#assignModeratorModal">
              <i class="fas fa-user-plus"></i> + Assign Moderator
            </button>
          </div>
        </div>

        <!-- KPI STATS CARDS -->
        <div class="stats-grid">
          <div class="stat-card">
            <div class="stat-icon icon-sa"><i class="fas fa-shield-alt"></i></div>
            <div class="stat-info">
              <h5>Super Admins</h5>
              <p class="value"><?= $total_super_admins_count ?></p>
            </div>
          </div>
          <div class="stat-card">
            <div class="stat-icon icon-mod"><i class="fas fa-users-gear"></i></div>
            <div class="stat-info">
              <h5>Moderators</h5>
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
            <i class="fas fa-sitemap"></i> Company Directory (<?= $total_companies_count ?>)
          </button>
          <button class="tab-nav-btn <?= $current_tab === 'logs' ? 'active' : '' ?>" id="logs-tab" data-bs-toggle="tab" data-bs-target="#logs-content" type="button" role="tab">
            <i class="fas fa-clipboard-list"></i> System Audit Logs (<?= number_format($total_logs_count) ?>)
          </button>
          <button class="tab-nav-btn <?= $current_tab === 'superadmins' ? 'active' : '' ?>" id="superadmins-tab" data-bs-toggle="tab" data-bs-target="#superadmins-content" type="button" role="tab">
            <i class="fas fa-user-shield"></i> Master Admins (<?= $total_super_admins_count ?>)
          </button>
        </div>

        <!-- TAB CONTENT -->
        <div class="tab-content" id="moduleTabContent">
          
          <!-- TAB 1: COMPANY DIRECTORY -->
          <div class="tab-pane fade <?= $current_tab === 'directory' ? 'show active' : '' ?>" id="directory-content" role="tabpanel">
            <div class="row g-3 mb-3 align-items-center">
              <div class="col-md-7">
                <span class="text-muted" style="font-size: 0.95rem;">Company units and designated inventory managers across Purbani Group.</span>
              </div>
              <div class="col-md-5">
                <input type="text" id="directorySearchInput" class="form-control filter-input" placeholder="Search company or moderator name...">
              </div>
            </div>

            <div class="row g-3" id="companyCardsGrid">
              <?php foreach ($company_moderators as $code => $data): ?>
                <?php 
                  $comp_name = $data['info']['name'];
                  $users = $data['users'];
                  $assets = (int)$data['asset_count'];
                ?>
                <div class="col-md-6 col-xl-4 company-card-item" data-search="<?= strtolower($code . ' ' . $comp_name . ' ' . implode(' ', array_column($users, 'name'))) ?>">
                  <div class="company-box">
                    <div class="company-box-header">
                      <div style="overflow: hidden; padding-right: 8px;">
                        <span class="fw-bold text-dark text-truncate d-block" style="font-size: 1.05rem;" title="<?= htmlspecialchars($comp_name) ?>"><?= htmlspecialchars($comp_name) ?></span>
                        <div style="font-size: 0.88rem; color: #64748B; margin-top: 2px;">
                          <span class="text-primary fw-semibold"><i class="fas fa-boxes me-1"></i><?= number_format($assets) ?> Assets</span> • 
                          <span><i class="fas fa-users me-1"></i><?= count($users) ?> Assigned</span>
                        </div>
                      </div>
                      <span class="sn-chip"><?= htmlspecialchars($code) ?></span>
                    </div>

                    <div class="company-box-body">
                      <?php if (!empty($users)): ?>
                        <?php foreach ($users as $u): ?>
                          <?php 
                            $c_style = get_avatar_color_style($u['name'] . $u['emp_id']);
                            $initials = get_user_initials($u['name']);
                          ?>
                          <div class="mod-card-row">
                            <div class="mod-circle-avatar" style="background: <?= $c_style['bg'] ?>; color: <?= $c_style['text'] ?>; border: 1px solid <?= $c_style['border'] ?>;">
                              <?= htmlspecialchars($initials) ?>
                            </div>
                            <div style="overflow: hidden; flex: 1;">
                              <div class="fw-semibold text-dark text-truncate" style="font-size: 0.95rem;" title="<?= htmlspecialchars($u['name']) ?>"><?= htmlspecialchars($u['name']) ?></div>
                              <div class="text-muted text-truncate" style="font-size: 0.84rem;">
                                ID: <?= htmlspecialchars($u['emp_id']) ?> • <?= htmlspecialchars($u['designation'] ?: 'Moderator') ?>
                              </div>
                            </div>
                            <span class="badge bg-light text-primary border" style="font-size: 0.76rem; padding: 4px 8px;">Mod</span>
                          </div>
                        <?php endforeach; ?>
                        <div class="text-end mt-auto pt-2">
                          <button type="button" class="btn btn-outline-primary btn-sm px-3 py-1 open-assign-modal-btn" data-company="<?= htmlspecialchars($code) ?>" style="font-size: 0.85rem; border-radius: 6px;">
                            <i class="fas fa-plus me-1"></i> Add Another
                          </button>
                        </div>
                      <?php else: ?>
                        <div class="text-center py-4 bg-light rounded-3 border border-dashed text-muted my-auto" style="font-size: 0.90rem;">
                          <i class="fas fa-user-shield mb-2 text-secondary opacity-50" style="font-size: 1.5rem;"></i>
                          <div class="fw-semibold text-dark mb-1">No dedicated moderator</div>
                          <button type="button" class="btn btn-outline-primary btn-sm px-3 py-1 open-assign-modal-btn" data-company="<?= htmlspecialchars($code) ?>" style="font-size: 0.85rem; border-radius: 6px;">
                            <i class="fas fa-user-plus me-1"></i> + Assign Moderator
                          </button>
                        </div>
                      <?php endif; ?>
                    </div>
                  </div>
                </div>
              <?php endforeach; ?>
            </div>
          </div>

          <!-- TAB 2: AUDIT LOGS -->
          <div class="tab-pane fade <?= $current_tab === 'logs' ? 'show active' : '' ?>" id="logs-content" role="tabpanel">
            <div class="filter-card">
              <form method="GET" action="company_admins_logs.php" class="row g-3 align-items-end">
                <input type="hidden" name="tab" value="logs">
                
                <div class="col-12 col-md-4">
                  <label class="form-label" style="font-size: 0.82rem; text-transform: uppercase; font-weight: 700; color: #475569; margin-bottom: 4px;">Search Keyword</label>
                  <input type="text" name="search" class="form-control filter-input" placeholder="Search user, ID, serial, action..." value="<?= htmlspecialchars($filter_search) ?>">
                </div>

                <div class="col-6 col-md-3">
                  <label class="form-label" style="font-size: 0.82rem; text-transform: uppercase; font-weight: 700; color: #475569; margin-bottom: 4px;">Company / Branch</label>
                  <select name="company" class="form-select filter-input">
                    <option value="">All Companies</option>
                    <?php foreach ($factory_names as $c_code => $c_name): ?>
                      <option value="<?= $c_code ?>" <?= $filter_company === $c_code ? 'selected' : '' ?>><?= $c_code ?> - <?= $c_name ?></option>
                    <?php endforeach; ?>
                  </select>
                </div>

                <div class="col-6 col-md-3">
                  <label class="form-label" style="font-size: 0.82rem; text-transform: uppercase; font-weight: 700; color: #475569; margin-bottom: 4px;">Action Type</label>
                  <select name="action_type" class="form-select filter-input">
                    <option value="">All Action Types</option>
                    <option value="Login" <?= $filter_action === 'Login' ? 'selected' : '' ?>>Logins</option>
                    <option value="Assign Moderator" <?= $filter_action === 'Assign Moderator' ? 'selected' : '' ?>>Moderator Assignments</option>
                    <option value="Edit" <?= $filter_action === 'Edit' ? 'selected' : '' ?>>Asset Edits</option>
                    <option value="Transfer" <?= $filter_action === 'Transfer' ? 'selected' : '' ?>>Asset Transfers</option>
                    <option value="Batch Upload" <?= $filter_action === 'Batch Upload' ? 'selected' : '' ?>>Batch Uploads</option>
                  </select>
                </div>

                <div class="col-12 col-md-2 d-flex gap-2">
                  <button type="submit" class="btn btn-primary flex-fill" style="height: 40px; font-weight: 600; font-size: 0.90rem; border-radius: 8px;">
                    <i class="fas fa-filter me-1"></i> Filter
                  </button>
                  <?php if (!empty($filter_search) || !empty($filter_company) || !empty($filter_action)): ?>
                    <a href="company_admins_logs.php?tab=logs" class="btn btn-outline-secondary d-flex align-items-center justify-content-center" style="height: 40px; width: 40px; border-radius: 8px;" title="Reset Filters"><i class="fas fa-rotate-left"></i></a>
                  <?php endif; ?>
                </div>
              </form>
            </div>

            <!-- Table -->
            <div class="table-container">
              <div class="table-responsive">
                <table class="table" id="auditLogsTable">
                  <thead>
                    <tr>
                      <th style="width: 140px;">Timestamp</th>
                      <th style="width: 140px;">Action</th>
                      <th style="width: 180px;">Actor / User</th>
                      <th style="width: 120px;">Company</th>
                      <th>Activity Details</th>
                      <th style="width: 110px;">IP Address</th>
                    </tr>
                  </thead>
                  <tbody>
                    <?php if (!empty($paginated_logs)): ?>
                      <?php foreach ($paginated_logs as $log): ?>
                        <tr>
                          <td style="white-space: nowrap; font-size: 0.90rem;">
                            <div class="fw-semibold text-dark"><?= date('Y-m-d', strtotime($log['timestamp'])) ?></div>
                            <div class="text-muted" style="font-size: 0.82rem;"><?= date('h:i:s A', strtotime($log['timestamp'])) ?></div>
                          </td>
                          <td>
                            <span class="badge-action <?= $log['badge_color'] ?>">
                              <i class="<?= $log['icon'] ?>"></i> <?= htmlspecialchars($log['type']) ?>
                            </span>
                          </td>
                          <td>
                            <div class="fw-semibold text-dark" style="font-size: 0.94rem;"><?= htmlspecialchars($log['actor_name']) ?></div>
                            <div class="text-muted" style="font-size: 0.82rem;">ID: <?= htmlspecialchars($log['actor_id']) ?> • <?= htmlspecialchars($log['role']) ?></div>
                          </td>
                          <td>
                            <span class="sn-chip"><?= htmlspecialchars($log['company']) ?></span>
                          </td>
                          <td>
                            <div style="max-width: 520px; line-height: 1.45; font-size: 0.92rem;" class="text-break">
                              <?= htmlspecialchars($log['details']) ?>
                            </div>
                          </td>
                          <td>
                            <span class="text-muted font-monospace" style="font-size: 0.85rem;"><?= htmlspecialchars($log['ip']) ?></span>
                          </td>
                        </tr>
                      <?php endforeach; ?>
                    <?php else: ?>
                      <tr>
                        <td colspan="6" class="text-center py-5 text-muted" style="font-size: 1rem;">
                          <i class="fas fa-inbox mb-2" style="font-size: 2rem; opacity: 0.4;"></i><br>
                          No activity records found matching your filters.
                        </td>
                      </tr>
                    <?php endif; ?>
                  </tbody>
                </table>
              </div>

              <!-- Pagination -->
              <?php if ($total_pages > 1): ?>
                <div class="d-flex justify-content-between align-items-center p-3 border-top bg-light">
                  <div class="text-muted" style="font-size: 0.88rem;">
                    Showing <?= $offset + 1 ?> to <?= min($offset + $limit, $total_logs_count) ?> of <?= number_format($total_logs_count) ?> entries
                  </div>
                  <nav>
                    <ul class="pagination pagination-sm mb-0">
                      <li class="page-item <?= $page <= 1 ? 'disabled' : '' ?>">
                        <a class="page-link" style="font-size: 0.88rem; padding: 6px 12px;" href="?<?= http_build_query(array_merge($_GET, ['page' => $page - 1, 'tab' => 'logs'])) ?>">Prev</a>
                      </li>
                      <?php for ($p = max(1, $page - 2); $p <= min($total_pages, $page + 2); $p++): ?>
                        <li class="page-item <?= $p == $page ? 'active' : '' ?>">
                          <a class="page-link" style="font-size: 0.88rem; padding: 6px 12px;" href="?<?= http_build_query(array_merge($_GET, ['page' => $p, 'tab' => 'logs'])) ?>"><?= $p ?></a>
                        </li>
                      <?php endfor; ?>
                      <li class="page-item <?= $page >= $total_pages ? 'disabled' : '' ?>">
                        <a class="page-link" style="font-size: 0.88rem; padding: 6px 12px;" href="?<?= http_build_query(array_merge($_GET, ['page' => $page + 1, 'tab' => 'logs'])) ?>">Next</a>
                      </li>
                    </ul>
                  </nav>
                </div>
              <?php endif; ?>
            </div>
          </div>

          <!-- TAB 3: SUPER ADMINS -->
          <div class="tab-pane fade <?= $current_tab === 'superadmins' ? 'show active' : '' ?>" id="superadmins-content" role="tabpanel">
            <div class="row g-3">
              <?php foreach ($super_admins as $sa): ?>
                <?php 
                  $sa_style = get_avatar_color_style($sa['name'] . $sa['emp_id']);
                  $sa_initials = get_user_initials($sa['name']);
                ?>
                <div class="col-md-6 col-lg-4">
                  <div class="stat-card" style="padding: 14px 16px;">
                    <div class="mod-circle-avatar" style="width: 44px; height: 44px; font-size: 0.98rem; background: <?= $sa_style['bg'] ?>; color: <?= $sa_style['text'] ?>; border: 1.5px solid <?= $sa_style['border'] ?>;">
                      <?= htmlspecialchars($sa_initials) ?>
                    </div>
                    <div style="overflow: hidden; flex: 1;">
                      <div class="fw-bold text-dark text-truncate" style="font-size: 1.05rem;" title="<?= htmlspecialchars($sa['name']) ?>">
                        <?= htmlspecialchars($sa['name']) ?>
                      </div>
                      <div class="text-muted" style="font-size: 0.85rem; margin-top: 2px;">
                        ID: <?= htmlspecialchars($sa['emp_id']) ?>
                      </div>
                      <span class="badge bg-danger bg-opacity-10 text-danger border border-danger-subtle mt-2" style="font-size: 0.80rem; padding: 4px 8px;">
                        <i class="fas fa-shield-halved me-1"></i> Master Super Admin
                      </span>
                    </div>
                  </div>
                </div>
              <?php endforeach; ?>
            </div>
          </div>

        </div> <!-- End Tab Content -->

      </div>
    </div>
  </div>
</div>

<!-- MODAL: ASSIGN COMPANY MODERATOR -->
<div class="modal fade" id="assignModeratorModal" tabindex="-1" aria-hidden="true">
  <div class="modal-dialog modal-dialog-centered">
    <div class="modal-content" style="border-radius: 14px; border: 1px solid #E2E8F0; box-shadow: 0 10px 30px rgba(0,0,0,0.12);">
      <div class="modal-header py-3 px-4 bg-light border-bottom">
        <h5 class="modal-title fw-bold text-dark mb-0" style="font-size: 1.15rem;"><i class="fas fa-user-plus text-primary me-2"></i> Assign Company Moderator</h5>
        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
      </div>

      <form method="POST" action="company_admins_logs.php" id="assignModeratorForm">
        <input type="hidden" name="action" value="assign_moderator">
        
        <div class="modal-body p-4" style="font-size: 0.95rem;">
          <div class="row g-3">
            <!-- Company Selection -->
            <div class="col-12">
              <label class="form-label fw-bold" style="font-size: 0.85rem; text-transform: uppercase; color: #475569;">Target Company / Factory *</label>
              <select name="factory_name" id="modal_factory_name" class="form-select" style="height: 42px; font-size: 0.95rem; border-radius: 8px;" required>
                <option value="">-- Select Company --</option>
                <?php foreach ($factory_names as $c_code => $c_name): ?>
                  <option value="<?= htmlspecialchars($c_code) ?>"><?= htmlspecialchars($c_code) ?> - <?= htmlspecialchars($c_name) ?></option>
                <?php endforeach; ?>
              </select>
            </div>

            <!-- Employee ID with Dynamic Lookup -->
            <div class="col-12">
              <label class="form-label fw-bold" style="font-size: 0.85rem; text-transform: uppercase; color: #475569;">Employee ID *</label>
              <div class="input-group">
                <span class="input-group-text py-0" style="font-size: 0.95rem;"><i class="fas fa-id-badge"></i></span>
                <input type="text" name="emp_id" id="modal_emp_id" class="form-control" style="height: 42px; font-size: 0.95rem;" placeholder="e.g. 18003835" required>
                <button class="btn btn-outline-secondary" type="button" id="btnLookupEmp" style="font-size: 0.90rem; font-weight: 600;">
                  <i class="fas fa-search me-1"></i> Lookup
                </button>
              </div>
              <div id="lookupStatus" class="form-text" style="font-size: 0.82rem;">Type Employee ID to auto-fill.</div>
            </div>

            <!-- Full Name -->
            <div class="col-12">
              <label class="form-label fw-bold" style="font-size: 0.85rem; text-transform: uppercase; color: #475569;">Full Name *</label>
              <input type="text" name="name" id="modal_name" class="form-control" style="height: 42px; font-size: 0.95rem; border-radius: 8px;" placeholder="e.g. Md. Bayezid Hasan" required>
            </div>

            <!-- Designation & Department -->
            <div class="col-6">
              <label class="form-label fw-bold" style="font-size: 0.85rem; text-transform: uppercase; color: #475569;">Designation</label>
              <input type="text" name="designation" id="modal_designation" class="form-control" style="height: 42px; font-size: 0.95rem; border-radius: 8px;" placeholder="e.g. Officer">
            </div>
            <div class="col-6">
              <label class="form-label fw-bold" style="font-size: 0.85rem; text-transform: uppercase; color: #475569;">Department</label>
              <input type="text" name="department" id="modal_department" class="form-control" style="height: 42px; font-size: 0.95rem; border-radius: 8px;" placeholder="e.g. IT">
            </div>

            <!-- Login Password -->
            <div class="col-12">
              <label class="form-label fw-bold" style="font-size: 0.85rem; text-transform: uppercase; color: #475569;">Login Password <span class="text-muted fw-normal">(Default: 123456)</span></label>
              <div class="input-group">
                <input type="password" name="password" id="modal_password" class="form-control" style="height: 42px; font-size: 0.95rem;" placeholder="Enter password">
                <button class="btn btn-outline-secondary" type="button" id="togglePasswordBtn">
                  <i class="fas fa-eye" id="togglePasswordIcon"></i>
                </button>
              </div>
            </div>
          </div>
        </div>

        <div class="modal-footer py-3 px-4 bg-light border-top">
          <button type="button" class="btn btn-secondary px-3 py-2" style="font-size: 0.92rem; border-radius: 8px;" data-bs-dismiss="modal">Cancel</button>
          <button type="submit" class="btn btn-primary px-4 py-2" style="font-weight: 600; font-size: 0.92rem; border-radius: 8px;"><i class="fas fa-check me-1"></i> Save Assignment</button>
        </div>
      </form>

    </div>
  </div>
</div>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0-alpha3/dist/js/bootstrap.bundle.min.js"></script>
<script>
document.addEventListener("DOMContentLoaded", () => {
    // Live Directory Search
    const directorySearch = document.getElementById('directorySearchInput');
    const cards = document.querySelectorAll('.company-card-item');

    if (directorySearch) {
        directorySearch.addEventListener('input', (e) => {
            const term = e.target.value.toLowerCase().trim();
            cards.forEach(card => {
                const searchData = card.getAttribute('data-search') || '';
                card.style.display = searchData.includes(term) ? '' : 'none';
            });
        });
    }

    // Open Modal & Pre-select Company
    const assignModalEl = document.getElementById('assignModeratorModal');
    const assignModal = new bootstrap.Modal(assignModalEl);
    const companySelect = document.getElementById('modal_factory_name');

    document.querySelectorAll('.open-assign-modal-btn').forEach(btn => {
        btn.addEventListener('click', () => {
            const compCode = btn.getAttribute('data-company');
            if (compCode && companySelect) {
                companySelect.value = compCode;
            }
            assignModal.show();
        });
    });

    // Dynamic Employee Info Lookup
    const empInput = document.getElementById('modal_emp_id');
    const nameInput = document.getElementById('modal_name');
    const desigInput = document.getElementById('modal_designation');
    const deptInput = document.getElementById('modal_department');
    const statusText = document.getElementById('lookupStatus');
    const lookupBtn = document.getElementById('btnLookupEmp');

    function performEmployeeLookup() {
        const empId = empInput.value.trim();
        if (!empId) return;

        statusText.innerHTML = '<span class="text-primary"><i class="fas fa-spinner fa-spin me-1"></i> Fetching details...</span>';
        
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
                nameInput.value = data.name || '';
                if (data.designation) desigInput.value = data.designation;
                if (data.department) deptInput.value = data.department;
                if (data.company && (!companySelect.value || companySelect.value === '')) {
                    companySelect.value = data.company;
                }
                statusText.innerHTML = '<span class="text-success"><i class="fas fa-check-circle me-1"></i> Employee found: <b>' + data.name + '</b></span>';
            } else {
                statusText.innerHTML = '<span class="text-muted"><i class="fas fa-info-circle me-1"></i> No matching record. Enter details manually.</span>';
            }
        })
        .catch(() => {
            statusText.innerHTML = '<span class="text-muted">Enter employee details manually.</span>';
        });
    }

    if (empInput) empInput.addEventListener('blur', performEmployeeLookup);
    if (lookupBtn) lookupBtn.addEventListener('click', performEmployeeLookup);

    // Toggle Password Visibility
    const togglePassBtn = document.getElementById('togglePasswordBtn');
    const passInput = document.getElementById('modal_password');
    const passIcon = document.getElementById('togglePasswordIcon');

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
</body>
</html>
