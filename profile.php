<?php
// profile.php - User Profile, Assigned Assets & Security Management
require_once 'config.php';

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

if (!isset($_SESSION['emp_id']) || empty($_SESSION['logged_in'])) {
    header("Location: login.php");
    exit();
}

$emp_id = (string)$_SESSION['emp_id'];
$is_super_admin = !empty($_SESSION['is_super_admin']) || (isset($_SESSION['role']) && $_SESSION['role'] === 'super_admin');
$is_admin = !empty($_SESSION['is_admin']) || (isset($_SESSION['role']) && $_SESSION['role'] === 'admin') || $is_super_admin;
$session_role = $_SESSION['role'] ?? ($is_super_admin ? 'super_admin' : ($is_admin ? 'admin' : 'moderator'));
$session_company = $_SESSION['factory_name'] ?? 'HO';

$factory_names = function_exists('get_factory_names') ? get_factory_names() : [];
$company_full_name = $factory_names[$session_company] ?? $session_company;

// 1. Fetch user record from admin or users table
$user_account = null;
try {
    if ($is_super_admin) {
        $stmt_u = $pdo->prepare("SELECT * FROM admin WHERE emp_id = ? LIMIT 1");
        $stmt_u->execute([$emp_id]);
        $user_account = $stmt_u->fetch(PDO::FETCH_ASSOC);
    } else {
        $stmt_u = $pdo->prepare("SELECT * FROM users WHERE emp_id = ? LIMIT 1");
        $stmt_u->execute([$emp_id]);
        $user_account = $stmt_u->fetch(PDO::FETCH_ASSOC);
    }
} catch (Exception $e) {}

// 2. Fetch employee details from employee_info
$emp_info = null;
try {
    $stmt_e = $pdo->prepare("SELECT * FROM employee_info WHERE emp_id = ? LIMIT 1");
    $stmt_e->execute([$emp_id]);
    $emp_info = $stmt_e->fetch(PDO::FETCH_ASSOC);
} catch (Exception $e) {}

// Resolve display values
$display_name = $user_account['name'] ?? ($emp_info['name'] ?? ($_SESSION['name'] ?? 'User'));
$display_desig = $emp_info['designation'] ?? ($user_account['designation'] ?? ($is_super_admin ? 'System Administrator' : 'Staff Member'));
$display_dept = $emp_info['department'] ?? ($user_account['department'] ?? 'IT Department');
$display_email = $emp_info['email'] ?? 'N/A';
$display_section = $emp_info['section'] ?? 'N/A';
$display_joining = !empty($emp_info['date_of_joining']) ? fmt_date($emp_info['date_of_joining']) : 'N/A';
$display_created = !empty($user_account['created_at']) ? fmt_date_time($user_account['created_at']) : 'N/A';
$role_title = $is_super_admin ? 'Super Admin' : ($is_admin ? 'Company Admin' : 'Company Moderator');
$user_initial = strtoupper(substr($display_name, 0, 1));

// 3. Handle Password Change POST
$pw_message = '';
$pw_status = '';
if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST' && isset($_POST['action']) && $_POST['action'] === 'change_password') {
    $current_pw = trim($_POST['current_password'] ?? '');
    $new_pw = trim($_POST['new_password'] ?? '');
    $confirm_pw = trim($_POST['confirm_password'] ?? '');

    if (empty($current_pw) || empty($new_pw) || empty($confirm_pw)) {
        $pw_message = 'All password fields are required.';
        $pw_status = 'danger';
    } elseif ($new_pw !== $confirm_pw) {
        $pw_message = 'New password and confirm password do not match.';
        $pw_status = 'danger';
    } elseif (strlen($new_pw) < 4) {
        $pw_message = 'Password must be at least 4 characters long.';
        $pw_status = 'danger';
    } else {
        $db_pw = $user_account['password'] ?? '';
        if ($current_pw !== $db_pw) {
            $pw_message = 'Current password is incorrect. Please verify and try again.';
            $pw_status = 'danger';
        } else {
            try {
                if ($is_super_admin) {
                    $upd = $pdo->prepare("UPDATE admin SET password = ? WHERE emp_id = ?");
                    $upd->execute([$new_pw, $emp_id]);
                } else {
                    $upd = $pdo->prepare("UPDATE users SET password = ? WHERE emp_id = ?");
                    $upd->execute([$new_pw, $emp_id]);
                }

                // Log activity in user_logs
                try {
                    $ip = $_SERVER['REMOTE_ADDR'] ?? '127.0.0.1';
                    $ua = substr($_SERVER['HTTP_USER_AGENT'] ?? '', 0, 250);
                    $stmt_log = $pdo->prepare("INSERT INTO user_logs (emp_id, user_name, role, company_code, action_type, description, ip_address, user_agent) VALUES (?, ?, ?, ?, 'Password Change', 'Password updated from Profile section', ?, ?)");
                    $stmt_log->execute([$emp_id, $display_name, $role_title, $session_company, $ip, $ua]);
                } catch (Exception $e) {}

                // Refresh user_account cache
                if ($is_super_admin) {
                    $stmt_u = $pdo->prepare("SELECT * FROM admin WHERE emp_id = ? LIMIT 1");
                    $stmt_u->execute([$emp_id]);
                    $user_account = $stmt_u->fetch(PDO::FETCH_ASSOC);
                } else {
                    $stmt_u = $pdo->prepare("SELECT * FROM users WHERE emp_id = ? LIMIT 1");
                    $stmt_u->execute([$emp_id]);
                    $user_account = $stmt_u->fetch(PDO::FETCH_ASSOC);
                }

                $pw_message = 'Your password has been changed successfully.';
                $pw_status = 'success';
            } catch (Exception $e) {
                $pw_message = 'Database error: ' . $e->getMessage();
                $pw_status = 'danger';
            }
        }
    }
}

// 4. Fetch assigned devices from assets table
$assigned_devices = [];
try {
    $q_dev = "SELECT a.id, a.item_name, a.brand_model, a.purbani_serial_number, a.prd_serial_number, a.present_condition,
                     COALESCE(c.name, c.slug, a.item_name, 'Hardware') AS category_display
              FROM assets a
              LEFT JOIN categories c ON a.category_id = c.id
              WHERE (
                  JSON_UNQUOTE(JSON_EXTRACT(a.custom_fields, '$.existing_user_id')) = :emp_id
                  OR JSON_UNQUOTE(JSON_EXTRACT(a.custom_fields, '$.purchased_for_user_id')) = :emp_id
                  OR JSON_UNQUOTE(JSON_EXTRACT(a.custom_fields, '$.user_id')) = :emp_id
                  OR a.emp_id = :emp_id
              )
              AND a.delete_flag = 0 
              AND a.scrap_flag = 0 
              AND a.transfer_flag = 0
              ORDER BY a.id DESC";
    $stmt_dev = $pdo->prepare($q_dev);
    $stmt_dev->execute([':emp_id' => $emp_id]);
    $assigned_devices = $stmt_dev->fetchAll(PDO::FETCH_ASSOC);
} catch (Exception $e) {}

// 5. Fetch recent login activities
$recent_logs = [];
try {
    $stmt_l = $pdo->prepare("SELECT * FROM user_logs WHERE emp_id = ? ORDER BY id DESC LIMIT 5");
    $stmt_l->execute([$emp_id]);
    $recent_logs = $stmt_l->fetchAll(PDO::FETCH_ASSOC);
} catch (Exception $e) {}

// 6. User Module Permissions
$user_modules = [];
if (function_exists('inventory_modules')) {
    $all_mods = inventory_modules();
    if ($is_super_admin) {
        $user_modules = $all_mods;
    } elseif ($is_admin) {
        foreach ($all_mods as $k => $m) {
            $user_modules[$k] = $m;
        }
    } else {
        $raw_perms = json_decode($user_account['module_permissions'] ?? '[]', true) ?: [];
        foreach ($raw_perms as $pk) {
            if (isset($all_mods[$pk])) {
                $user_modules[$pk] = $all_mods[$pk];
            }
        }
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>My Profile - IT Inventory System</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css" rel="stylesheet">
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    <link rel="icon" href="img/logo_purbani.png">
    <style>
        *, *::before, *::after { box-sizing: border-box; }
        body {
            font-family: 'Inter', system-ui, -apple-system, sans-serif;
            background-color: #f8fafc;
            color: #1e293b;
            font-size: 0.85rem;
            line-height: 1.5;
        }
        .profile-container {
            padding: 24px 28px;
            max-width: 1320px;
            margin: 0 auto;
        }
        
        /* Top Identity Card */
        .profile-header-card {
            background: linear-gradient(135deg, #0f172a 0%, #1e293b 100%);
            border: 1px solid rgba(255, 255, 255, 0.08);
            border-radius: 14px;
            padding: 24px 28px;
            color: #ffffff;
            margin-bottom: 20px;
            box-shadow: 0 4px 18px rgba(15, 23, 42, 0.06);
            position: relative;
            overflow: hidden;
        }
        .profile-header-card::after {
            content: '';
            position: absolute;
            top: -60px;
            right: -60px;
            width: 240px;
            height: 240px;
            border-radius: 50%;
            background: radial-gradient(circle, rgba(59, 130, 246, 0.22) 0%, rgba(59, 130, 246, 0) 70%);
            pointer-events: none;
        }
        .profile-avatar {
            width: 68px;
            height: 68px;
            border-radius: 50%;
            background: <?= $is_admin ? 'linear-gradient(135deg, #3B82F6, #1D4ED8)' : 'linear-gradient(135deg, #475569, #334155)' ?>;
            color: #ffffff;
            display: grid;
            place-items: center;
            font-size: 1.75rem;
            font-weight: 700;
            border: 3px solid rgba(255, 255, 255, 0.2);
            box-shadow: 0 4px 12px rgba(0, 0, 0, 0.25);
            flex-shrink: 0;
        }
        
        /* Segmented Navigation Tab Bar */
        .profile-tabs-wrapper {
            background: #ffffff;
            border: 1px solid #e2e8f0;
            border-radius: 12px;
            padding: 6px;
            margin-bottom: 22px;
            box-shadow: 0 1px 3px rgba(0, 0, 0, 0.02);
            display: flex;
            flex-wrap: wrap;
            gap: 6px;
        }
        .profile-nav-btn {
            background: transparent;
            border: none;
            padding: 9px 18px;
            border-radius: 8px;
            font-size: 0.84rem;
            font-weight: 600;
            color: #64748b;
            display: inline-flex;
            align-items: center;
            gap: 8px;
            cursor: pointer;
            transition: all 0.2s ease;
            text-decoration: none;
        }
        .profile-nav-btn:hover {
            color: #0f172a;
            background: #f1f5f9;
        }
        .profile-nav-btn.active {
            background: #2563eb;
            color: #ffffff;
            box-shadow: 0 2px 6px rgba(37, 99, 235, 0.25);
        }
        .profile-nav-btn.active .tab-badge {
            background: rgba(255, 255, 255, 0.25) !important;
            color: #ffffff !important;
        }
        .tab-badge {
            font-size: 0.7rem;
            padding: 2px 7px;
            border-radius: 20px;
            background: #eff6ff;
            color: #2563eb;
            font-weight: 700;
            transition: all 0.2s ease;
        }
        
        /* Profile Cards */
        .profile-card {
            background: #ffffff;
            border: 1px solid #e2e8f0;
            border-radius: 12px;
            padding: 22px;
            margin-bottom: 20px;
            box-shadow: 0 1px 3px rgba(0, 0, 0, 0.02);
        }
        .profile-card-header {
            display: flex;
            align-items: center;
            justify-content: space-between;
            border-bottom: 1px solid #f1f5f9;
            padding-bottom: 14px;
            margin-bottom: 18px;
        }
        .profile-card-header h5 {
            font-size: 0.95rem;
            font-weight: 700;
            margin: 0;
            color: #0f172a;
            display: flex;
            align-items: center;
            gap: 8px;
        }
        
        /* Info Tiles */
        .info-box {
            background: #f8fafc;
            border: 1px solid #f1f5f9;
            border-radius: 8px;
            padding: 12px 14px;
            height: 100%;
            transition: all 0.2s ease;
        }
        .info-box:hover {
            border-color: #e2e8f0;
            background: #ffffff;
            box-shadow: 0 2px 4px rgba(0, 0, 0, 0.02);
        }
        .info-label {
            font-size: 0.72rem;
            color: #64748b;
            font-weight: 600;
            text-transform: uppercase;
            letter-spacing: 0.4px;
            margin-bottom: 3px;
            display: flex;
            align-items: center;
            gap: 6px;
        }
        .info-value {
            font-size: 0.88rem;
            color: #0f172a;
            font-weight: 600;
            word-break: break-word;
        }
        
        /* Badges */
        .badge-role-super {
            background: #EFF6FF;
            color: #1D4ED8;
            border: 1px solid #BFDBFE;
            font-size: 0.72rem;
            font-weight: 700;
            padding: 4px 10px;
            border-radius: 20px;
        }
        .badge-role-admin {
            background: #F0FDF4;
            color: #15803D;
            border: 1px solid #BBF7D0;
            font-size: 0.72rem;
            font-weight: 700;
            padding: 4px 10px;
            border-radius: 20px;
        }
        .badge-role-mod {
            background: #FAF5FF;
            color: #7E22CE;
            border: 1px solid #E9D5FF;
            font-size: 0.72rem;
            font-weight: 700;
            padding: 4px 10px;
            border-radius: 20px;
        }
        .perm-chip {
            display: inline-flex;
            align-items: center;
            gap: 6px;
            background: #f8fafc;
            border: 1px solid #e2e8f0;
            border-radius: 6px;
            padding: 6px 12px;
            font-size: 0.76rem;
            color: #334155;
            margin: 3px;
            transition: all 0.15s ease;
        }
        .perm-chip:hover {
            border-color: #cbd5e1;
            background: #f1f5f9;
        }
        .device-badge-purbani {
            background: #f1f5f9;
            color: #0f172a;
            font-family: monospace;
            font-weight: 700;
            padding: 3px 8px;
            border-radius: 5px;
            font-size: 0.78rem;
            border: 1px solid #cbd5e1;
        }
        .form-control:focus {
            border-color: #3b82f6;
            box-shadow: 0 0 0 3px rgba(59, 130, 246, 0.15);
        }
        .log-item {
            transition: background-color 0.15s ease;
        }
        .log-item:hover {
            background-color: #f8fafc;
        }
    </style>
</head>
<body>
<div class="container-fluid p-0">
    <div class="row g-0">
        <!-- Sidebar -->
        <?php include 'sidebar.php'; ?>

        <!-- Main Content Workspace -->
        <div class="col-md-9 col-lg-10 p-0" style="min-height: 100vh; overflow-y: auto;">
            <div class="profile-container">

                <!-- Alert Messages -->
                <?php if (!empty($pw_message)): ?>
                <div class="alert alert-<?= $pw_status ?> alert-dismissible fade show mb-4 shadow-sm" role="alert">
                    <i class="fas <?= $pw_status === 'success' ? 'fa-check-circle' : 'fa-exclamation-triangle' ?> me-2"></i>
                    <?= htmlspecialchars($pw_message) ?>
                    <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
                </div>
                <?php endif; ?>

                <!-- Top Identity Card -->
                <div class="profile-header-card">
                    <div class="d-flex flex-wrap align-items-center justify-content-between gap-3 position-relative" style="z-index: 1;">
                        <div class="d-flex align-items-center gap-3">
                            <div class="profile-avatar">
                                <?= htmlspecialchars($user_initial) ?>
                            </div>
                            <div>
                                <h3 class="mb-1 fw-bold text-white" style="font-size: 1.35rem;"><?= htmlspecialchars($display_name) ?></h3>
                                <div class="d-flex align-items-center gap-2 flex-wrap">
                                    <span class="badge bg-white text-dark fw-bold font-monospace px-2 py-1 shadow-sm">
                                        <i class="fas fa-id-badge text-primary me-1"></i><?= htmlspecialchars($emp_id) ?>
                                    </span>
                                    <span class="<?= $is_super_admin ? 'badge-role-super' : ($is_admin ? 'badge-role-admin' : 'badge-role-mod') ?>">
                                        <i class="<?= $is_super_admin ? 'fas fa-shield-halved' : ($is_admin ? 'fas fa-user-shield' : 'fas fa-user') ?> me-1"></i>
                                        <?= htmlspecialchars($role_title) ?>
                                    </span>
                                    <span class="badge" style="background: rgba(255,255,255,0.12); border: 1px solid rgba(255,255,255,0.2); font-size: 0.74rem;">
                                        <i class="fas fa-building me-1"></i><?= htmlspecialchars($company_full_name) ?> (<?= htmlspecialchars($session_company) ?>)
                                    </span>
                                </div>
                            </div>
                        </div>
                        <div class="d-flex flex-column flex-md-row align-items-md-center gap-3">
                            <div class="text-md-end text-white-50" style="font-size: 0.78rem;">
                                <div class="text-white d-flex align-items-center justify-content-md-end gap-1 mb-1">
                                    <span class="d-inline-block rounded-circle bg-success" style="width: 8px; height: 8px;"></span>
                                    <span class="fw-semibold">Active Session</span>
                                </div>
                                <div>Signed in: <strong><?= date('d M Y, h:i A') ?></strong></div>
                            </div>
                            <div class="d-flex align-items-center gap-2">
                                <a href="dashboard.php" class="btn btn-sm btn-light px-3 py-1 fw-semibold text-dark d-inline-flex align-items-center gap-1" style="font-size:0.8rem;">
                                    <i class="fas fa-th-large"></i> Dashboard
                                </a>
                            </div>
                        </div>
                    </div>
                </div>

                <!-- Modern Segmented Tab Bar -->
                <div class="profile-tabs-wrapper" role="tablist">
                    <button class="profile-nav-btn active" id="btn-tab-overview" data-bs-toggle="tab" data-bs-target="#tab-overview" type="button" role="tab" aria-controls="tab-overview" aria-selected="true">
                        <i class="fas fa-id-card-clip"></i> Account Details
                    </button>
                    <button class="profile-nav-btn" id="btn-tab-devices" data-bs-toggle="tab" data-bs-target="#tab-devices" type="button" role="tab" aria-controls="tab-devices" aria-selected="false">
                        <i class="fas fa-laptop-house"></i> Assigned Hardware <span class="tab-badge ms-1"><?= count($assigned_devices) ?></span>
                    </button>
                    <button class="profile-nav-btn" id="btn-tab-security" data-bs-toggle="tab" data-bs-target="#tab-security" type="button" role="tab" aria-controls="tab-security" aria-selected="false">
                        <i class="fas fa-key"></i> Security &amp; Password
                    </button>
                    <button class="profile-nav-btn" id="btn-tab-activity" data-bs-toggle="tab" data-bs-target="#tab-activity" type="button" role="tab" aria-controls="tab-activity" aria-selected="false">
                        <i class="fas fa-clock-rotate-left"></i> Login Activity
                    </button>
                </div>

                <!-- Tab Panes Content -->
                <div class="tab-content" id="profileTabContent">

                    <!-- TAB 1: Account Details -->
                    <div class="tab-pane fade show active" id="tab-overview" role="tabpanel" aria-labelledby="btn-tab-overview">
                        <div class="profile-card">
                            <div class="profile-card-header">
                                <h5><i class="fas fa-user-gear text-primary"></i> Personal &amp; Employment Details</h5>
                                <span class="badge bg-light text-muted border">ID: <?= htmlspecialchars($emp_id) ?></span>
                            </div>

                            <div class="row g-3">
                                <div class="col-sm-6 col-lg-4">
                                    <div class="info-box">
                                        <div class="info-label"><i class="fas fa-user text-muted"></i> Full Name</div>
                                        <div class="info-value"><?= htmlspecialchars($display_name) ?></div>
                                    </div>
                                </div>
                                <div class="col-sm-6 col-lg-4">
                                    <div class="info-box">
                                        <div class="info-label"><i class="fas fa-id-card text-muted"></i> Employee ID</div>
                                        <div class="info-value font-monospace text-primary"><?= htmlspecialchars($emp_id) ?></div>
                                    </div>
                                </div>
                                <div class="col-sm-6 col-lg-4">
                                    <div class="info-box">
                                        <div class="info-label"><i class="fas fa-user-tag text-muted"></i> System Role</div>
                                        <div class="info-value"><?= htmlspecialchars($role_title) ?></div>
                                    </div>
                                </div>
                                <div class="col-sm-6 col-lg-4">
                                    <div class="info-box">
                                        <div class="info-label"><i class="fas fa-building text-muted"></i> Assigned Company</div>
                                        <div class="info-value"><?= htmlspecialchars($company_full_name) ?> (<?= htmlspecialchars($session_company) ?>)</div>
                                    </div>
                                </div>
                                <div class="col-sm-6 col-lg-4">
                                    <div class="info-box">
                                        <div class="info-label"><i class="fas fa-briefcase text-muted"></i> Designation</div>
                                        <div class="info-value"><?= htmlspecialchars($display_desig) ?></div>
                                    </div>
                                </div>
                                <div class="col-sm-6 col-lg-4">
                                    <div class="info-box">
                                        <div class="info-label"><i class="fas fa-sitemap text-muted"></i> Department</div>
                                        <div class="info-value"><?= htmlspecialchars($display_dept) ?></div>
                                    </div>
                                </div>
                                <div class="col-sm-6 col-lg-4">
                                    <div class="info-box">
                                        <div class="info-label"><i class="fas fa-envelope text-muted"></i> Official Email</div>
                                        <div class="info-value text-muted"><?= htmlspecialchars($display_email) ?></div>
                                    </div>
                                </div>
                                <div class="col-sm-6 col-lg-4">
                                    <div class="info-box">
                                        <div class="info-label"><i class="fas fa-map-marker-alt text-muted"></i> Section / Office</div>
                                        <div class="info-value text-muted"><?= htmlspecialchars($display_section) ?></div>
                                    </div>
                                </div>
                                <div class="col-sm-6 col-lg-4">
                                    <div class="info-box">
                                        <div class="info-label"><i class="fas fa-calendar-alt text-muted"></i> Date of Joining</div>
                                        <div class="info-value text-muted"><?= htmlspecialchars($display_joining) ?></div>
                                    </div>
                                </div>
                                <div class="col-sm-6 col-lg-4">
                                    <div class="info-box">
                                        <div class="info-label"><i class="fas fa-clock text-muted"></i> Account Created</div>
                                        <div class="info-value text-muted"><?= htmlspecialchars($display_created) ?></div>
                                    </div>
                                </div>
                            </div>
                        </div>

                        <!-- System Access Modules -->
                        <div class="profile-card">
                            <div class="profile-card-header">
                                <h5><i class="fas fa-shield-alt text-primary"></i> Module Permissions &amp; System Access</h5>
                                <span class="badge bg-light text-muted border"><?= count($user_modules) ?> Active</span>
                            </div>

                            <p class="text-muted small mb-3">Modules you are currently authorized to view or manage within the IT Inventory system:</p>
                            <div class="d-flex flex-wrap">
                                <?php if ($is_super_admin): ?>
                                    <div class="alert alert-primary py-2 px-3 small w-100 mb-0 d-flex align-items-center gap-2">
                                        <i class="fas fa-crown text-warning"></i>
                                        <strong>Super Administrator:</strong> You have unrestricted master access to all companies, data tables, and modules across the entire platform.
                                    </div>
                                <?php elseif (!empty($user_modules)): ?>
                                    <?php foreach ($user_modules as $mod_key => $mod_info): ?>
                                        <span class="perm-chip">
                                            <i class="fas fa-check-circle text-success" style="font-size:0.7rem;"></i>
                                            <?= htmlspecialchars($mod_info['label'] ?? ucfirst($mod_key)) ?>
                                        </span>
                                    <?php endforeach; ?>
                                <?php else: ?>
                                    <span class="text-muted small">Standard basic user access.</span>
                                <?php endif; ?>
                            </div>
                        </div>
                    </div>

                    <!-- TAB 2: Assigned Hardware / Custody -->
                    <div class="tab-pane fade" id="tab-devices" role="tabpanel" aria-labelledby="btn-tab-devices">
                        <div class="profile-card">
                            <div class="profile-card-header">
                                <h5>
                                    <i class="fas fa-laptop-house text-primary"></i> 
                                    Hardware &amp; IT Devices in Your Custody
                                </h5>
                                <span class="badge bg-primary rounded-pill"><?= count($assigned_devices) ?> Device<?= count($assigned_devices) === 1 ? '' : 's' ?></span>
                            </div>

                            <?php if (!empty($assigned_devices)): ?>
                                <div class="table-responsive">
                                    <table class="table table-hover align-middle mb-0">
                                        <thead style="background: #f8fafc; font-size: 0.76rem; text-transform: uppercase; letter-spacing: 0.5px; color: #64748b;">
                                            <tr>
                                                <th style="width: 50px;" class="py-2.5">#</th>
                                                <th class="py-2.5">Category</th>
                                                <th class="py-2.5">Brand &amp; Model</th>
                                                <th class="py-2.5">Purbani Serial Number</th>
                                                <th class="py-2.5">Hardware S/N</th>
                                                <th class="py-2.5">Condition</th>
                                            </tr>
                                        </thead>
                                        <tbody>
                                            <?php foreach ($assigned_devices as $idx => $dev): ?>
                                            <tr>
                                                <td class="text-muted small"><?= $idx + 1 ?></td>
                                                <td>
                                                    <span class="badge bg-primary-subtle text-primary fw-semibold px-2 py-1">
                                                        <?= htmlspecialchars($dev['category_display']) ?>
                                                    </span>
                                                </td>
                                                <td>
                                                    <div class="fw-semibold text-dark"><?= htmlspecialchars($dev['item_name']) ?></div>
                                                    <?php if (!empty($dev['brand_model'])): ?>
                                                        <small class="text-muted"><?= htmlspecialchars($dev['brand_model']) ?></small>
                                                    <?php endif; ?>
                                                </td>
                                                <td>
                                                    <span class="device-badge-purbani"><?= htmlspecialchars($dev['purbani_serial_number']) ?></span>
                                                </td>
                                                <td class="font-monospace small text-muted">
                                                    <?= htmlspecialchars($dev['prd_serial_number'] ?? 'N/A') ?>
                                                </td>
                                                <td>
                                                    <span class="badge bg-light text-dark border">
                                                        <i class="fas fa-check-circle text-success me-1" style="font-size:0.65rem;"></i><?= htmlspecialchars($dev['present_condition'] ?? 'Good') ?>
                                                    </span>
                                                </td>
                                            </tr>
                                            <?php endforeach; ?>
                                        </tbody>
                                    </table>
                                </div>
                            <?php else: ?>
                                <div class="text-center py-5 text-muted">
                                    <i class="fas fa-laptop text-secondary mb-3" style="font-size:2.4rem; opacity:0.3;"></i>
                                    <h6 class="mb-1 fw-bold text-dark">No Devices in Custody</h6>
                                    <p class="small text-muted mb-0">There are currently no company hardware assets assigned to Employee ID <?= htmlspecialchars($emp_id) ?>.</p>
                                </div>
                            <?php endif; ?>
                        </div>
                    </div>

                    <!-- TAB 3: Security & Password -->
                    <div class="tab-pane fade" id="tab-security" role="tabpanel" aria-labelledby="btn-tab-security">
                        <div class="row g-3">
                            <div class="col-lg-7">
                                <div class="profile-card">
                                    <div class="profile-card-header">
                                        <h5><i class="fas fa-lock text-warning"></i> Change Account Password</h5>
                                    </div>

                                    <form method="POST" action="profile.php" autocomplete="off">
                                        <input type="hidden" name="action" value="change_password">

                                        <div class="mb-3">
                                            <label class="form-label small fw-semibold text-secondary">Current Password</label>
                                            <div class="input-group">
                                                <input type="password" name="current_password" id="currPw" class="form-control" required placeholder="Enter current password">
                                                <button class="btn btn-outline-secondary" type="button" onclick="togglePw('currPw', this)" title="Show/Hide Password">
                                                    <i class="far fa-eye"></i>
                                                </button>
                                            </div>
                                        </div>

                                        <div class="mb-3">
                                            <label class="form-label small fw-semibold text-secondary">New Password</label>
                                            <div class="input-group">
                                                <input type="password" name="new_password" id="newPw" class="form-control" required minlength="4" placeholder="Enter new password (min. 4 chars)">
                                                <button class="btn btn-outline-secondary" type="button" onclick="togglePw('newPw', this)" title="Show/Hide Password">
                                                    <i class="far fa-eye"></i>
                                                </button>
                                            </div>
                                            <div class="form-text text-muted" style="font-size: 0.72rem;">Minimum 4 characters. We recommend a strong mix of letters and numbers.</div>
                                        </div>

                                        <div class="mb-3">
                                            <label class="form-label small fw-semibold text-secondary">Confirm New Password</label>
                                            <div class="input-group">
                                                <input type="password" name="confirm_password" id="confirmPw" class="form-control" required minlength="4" placeholder="Re-type new password">
                                                <button class="btn btn-outline-secondary" type="button" onclick="togglePw('confirmPw', this)" title="Show/Hide Password">
                                                    <i class="far fa-eye"></i>
                                                </button>
                                            </div>
                                        </div>

                                        <button type="submit" class="btn btn-primary fw-semibold px-4 py-2 mt-2">
                                            <i class="fas fa-save me-1"></i> Update Password
                                        </button>
                                    </form>
                                </div>
                            </div>

                            <div class="col-lg-5">
                                <div class="profile-card">
                                    <div class="profile-card-header">
                                        <h5><i class="fas fa-shield-heart text-primary"></i> Security Recommendations</h5>
                                    </div>
                                    <ul class="list-unstyled small text-muted mb-0">
                                        <li class="mb-3 d-flex align-items-start gap-2">
                                            <i class="fas fa-check-circle text-success mt-1"></i>
                                            <span><strong>Distinct Passwords:</strong> Avoid using the same password across multiple corporate accounts.</span>
                                        </li>
                                        <li class="mb-3 d-flex align-items-start gap-2">
                                            <i class="fas fa-check-circle text-success mt-1"></i>
                                            <span><strong>Confidentiality:</strong> Never share your login credentials with colleagues or third parties.</span>
                                        </li>
                                        <li class="mb-3 d-flex align-items-start gap-2">
                                            <i class="fas fa-check-circle text-success mt-1"></i>
                                            <span><strong>Audit Logs:</strong> Password modifications and sign-in activities are automatically logged for security purposes.</span>
                                        </li>
                                    </ul>
                                </div>
                            </div>
                        </div>
                    </div>

                    <!-- TAB 4: Login Activity -->
                    <div class="tab-pane fade" id="tab-activity" role="tabpanel" aria-labelledby="btn-tab-activity">
                        <div class="profile-card">
                            <div class="profile-card-header">
                                <h5><i class="fas fa-history text-secondary"></i> Recent Login &amp; Session History</h5>
                                <span class="badge bg-light text-muted border">Latest 5 Records</span>
                            </div>

                            <?php if (!empty($recent_logs)): ?>
                                <div class="list-group list-group-flush small">
                                    <?php foreach ($recent_logs as $lg): ?>
                                        <div class="list-group-item log-item px-3 py-3 d-flex align-items-center justify-content-between border-bottom">
                                            <div class="d-flex align-items-center gap-3">
                                                <div style="width: 38px; height: 38px; border-radius: 8px; background: #eff6ff; color: #2563eb; display: flex; align-items: center; justify-content: center; font-size: 1rem; flex-shrink: 0;">
                                                    <i class="fas fa-desktop"></i>
                                                </div>
                                                <div>
                                                    <div class="fw-semibold text-dark">
                                                        <?= htmlspecialchars($lg['description'] ?? 'System session') ?>
                                                    </div>
                                                    <div class="text-muted" style="font-size:0.74rem;">IP Address: <span class="font-monospace text-primary"><?= htmlspecialchars($lg['ip_address'] ?? '127.0.0.1') ?></span></div>
                                                </div>
                                            </div>
                                            <div class="text-end text-muted" style="font-size:0.75rem;">
                                                <i class="far fa-clock me-1"></i><?= fmt_date_time($lg['created_at']) ?>
                                            </div>
                                        </div>
                                    <?php endforeach; ?>
                                </div>
                            <?php else: ?>
                                <div class="text-center py-4 text-muted">
                                    <i class="fas fa-shield-alt text-secondary mb-2" style="font-size:2rem; opacity:0.35;"></i>
                                    <p class="small text-muted mb-0">No prior log records recorded for this account.</p>
                                </div>
                            <?php endif; ?>
                        </div>
                    </div>

                </div><!-- /tab-content -->

            </div><!-- /profile-container -->
        </div><!-- /col -->
    </div><!-- /row -->
</div><!-- /container-fluid -->

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
<script>
function togglePw(inputId, btn) {
    const inp = document.getElementById(inputId);
    const icon = btn.querySelector('i');
    if (inp.type === 'password') {
        inp.type = 'text';
        icon.className = 'far fa-eye-slash';
    } else {
        inp.type = 'password';
        icon.className = 'far fa-eye';
    }
}

document.addEventListener('DOMContentLoaded', function () {
    // URL Hash support for tab navigation
    var pwMessagePresent = <?= !empty($pw_message) ? 'true' : 'false' ?>;
    var hash = window.location.hash;

    if (pwMessagePresent) {
        // Auto-focus on Security tab if a password change action occurred
        var secTabTrigger = document.querySelector('#btn-tab-security');
        if (secTabTrigger) {
            var tab = new bootstrap.Tab(secTabTrigger);
            tab.show();
        }
    } else if (hash) {
        var triggerEl = document.querySelector('[data-bs-target="' + hash + '"]');
        if (triggerEl) {
            var tab = new bootstrap.Tab(triggerEl);
            tab.show();
        }
    }

    // Update URL hash when a tab is clicked
    var tabButtons = document.querySelectorAll('.profile-nav-btn');
    tabButtons.forEach(function (btn) {
        btn.addEventListener('shown.bs.tab', function (e) {
            var target = e.target.getAttribute('data-bs-target');
            if (target && history.replaceState) {
                history.replaceState(null, null, target);
            }
        });
    });
});
</script>
</body>
</html>
