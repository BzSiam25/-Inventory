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
    <style>
        body {
            font-family: 'Inter', system-ui, -apple-system, sans-serif;
            background-color: #f1f5f9;
            color: #1e293b;
            font-size: 0.85rem;
        }
        .profile-container {
            padding: 24px 28px;
            max-width: 1400px;
            margin: 0 auto;
        }
        .profile-header-card {
            background: linear-gradient(135deg, #0F172A 0%, #1E293B 100%);
            border-radius: 14px;
            padding: 28px;
            color: #ffffff;
            margin-bottom: 24px;
            box-shadow: 0 4px 16px rgba(15, 23, 42, 0.08);
            position: relative;
            overflow: hidden;
        }
        .profile-header-card::before {
            content: '';
            position: absolute;
            top: -40px;
            right: -40px;
            width: 220px;
            height: 220px;
            border-radius: 50%;
            background: radial-gradient(circle, rgba(59, 130, 246, 0.25) 0%, rgba(59, 130, 246, 0) 70%);
            pointer-events: none;
        }
        .profile-avatar {
            width: 72px;
            height: 72px;
            border-radius: 50%;
            background: <?= $is_admin ? 'linear-gradient(135deg, #3B82F6, #2563EB)' : 'linear-gradient(135deg, #475569, #334155)' ?>;
            color: #ffffff;
            display: grid;
            place-items: center;
            font-size: 1.8rem;
            font-weight: 700;
            border: 3px solid rgba(255, 255, 255, 0.15);
            box-shadow: 0 4px 12px rgba(0, 0, 0, 0.25);
            flex-shrink: 0;
        }
        .profile-card {
            background: #ffffff;
            border: 1px solid #e2e8f0;
            border-radius: 12px;
            padding: 22px;
            margin-bottom: 22px;
            box-shadow: 0 1px 3px rgba(0, 0, 0, 0.03);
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
        .info-label {
            font-size: 0.74rem;
            color: #64748b;
            font-weight: 600;
            text-transform: uppercase;
            letter-spacing: 0.4px;
            margin-bottom: 4px;
        }
        .info-value {
            font-size: 0.9rem;
            color: #0f172a;
            font-weight: 600;
            word-break: break-word;
        }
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
            padding: 5px 9px;
            font-size: 0.76rem;
            color: #334155;
            margin: 3px;
        }
        .device-badge-purbani {
            background: #f1f5f9;
            color: #0f172a;
            font-family: monospace;
            font-weight: 700;
            padding: 2px 7px;
            border-radius: 4px;
            font-size: 0.78rem;
            border: 1px solid #cbd5e1;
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

                <!-- Profile Header Banner -->
                <div class="profile-header-card">
                    <div class="d-flex flex-wrap align-items-center justify-content-between gap-3">
                        <div class="d-flex align-items-center gap-3">
                            <div class="profile-avatar">
                                <?= htmlspecialchars($user_initial) ?>
                            </div>
                            <div>
                                <h3 class="mb-1 fw-bold text-white"><?= htmlspecialchars($display_name) ?></h3>
                                <div class="d-flex align-items-center gap-2 flex-wrap">
                                    <span class="badge bg-light text-dark fw-bold font-monospace">
                                        <i class="fas fa-id-badge text-primary me-1"></i><?= htmlspecialchars($emp_id) ?>
                                    </span>
                                    <span class="<?= $is_super_admin ? 'badge-role-super' : ($is_admin ? 'badge-role-admin' : 'badge-role-mod') ?>">
                                        <i class="<?= $is_super_admin ? 'fas fa-shield-halved' : ($is_admin ? 'fas fa-user-shield' : 'fas fa-user') ?> me-1"></i>
                                        <?= htmlspecialchars($role_title) ?>
                                    </span>
                                    <span class="badge" style="background: rgba(255,255,255,0.15); border: 1px solid rgba(255,255,255,0.25);">
                                        <i class="fas fa-building me-1"></i><?= htmlspecialchars($company_full_name) ?> (<?= htmlspecialchars($session_company) ?>)
                                    </span>
                                </div>
                            </div>
                        </div>
                        <div class="text-md-end text-white-50 small">
                            <div><i class="fas fa-circle text-success me-1" style="font-size:0.55rem;"></i> Active System Session</div>
                            <div class="mt-1">Logged in since: <strong><?= date('Y-M-d h:i A') ?></strong></div>
                        </div>
                    </div>
                </div>

                <!-- Two-Column Grid for Details & Password -->
                <div class="row g-3">
                    <!-- Left Column: Personal & Organization Details -->
                    <div class="col-lg-7">
                        <div class="profile-card">
                            <div class="profile-card-header">
                                <h5><i class="fas fa-user-gear text-primary"></i> Account &amp; Employee Details</h5>
                                <span class="badge bg-light text-muted border">ID: <?= htmlspecialchars($emp_id) ?></span>
                            </div>

                            <div class="row g-3">
                                <div class="col-sm-6">
                                    <div class="info-label">Full Name</div>
                                    <div class="info-value"><?= htmlspecialchars($display_name) ?></div>
                                </div>
                                <div class="col-sm-6">
                                    <div class="info-label">Employee ID</div>
                                    <div class="info-value font-monospace text-primary"><?= htmlspecialchars($emp_id) ?></div>
                                </div>
                                <div class="col-sm-6">
                                    <div class="info-label">System Role</div>
                                    <div class="info-value"><?= htmlspecialchars($role_title) ?></div>
                                </div>
                                <div class="col-sm-6">
                                    <div class="info-label">Assigned Company</div>
                                    <div class="info-value"><?= htmlspecialchars($company_full_name) ?> (<?= htmlspecialchars($session_company) ?>)</div>
                                </div>
                                <div class="col-sm-6">
                                    <div class="info-label">Designation</div>
                                    <div class="info-value"><?= htmlspecialchars($display_desig) ?></div>
                                </div>
                                <div class="col-sm-6">
                                    <div class="info-label">Department</div>
                                    <div class="info-value"><?= htmlspecialchars($display_dept) ?></div>
                                </div>
                                <div class="col-sm-6">
                                    <div class="info-label">Official Email</div>
                                    <div class="info-value text-muted"><?= htmlspecialchars($display_email) ?></div>
                                </div>
                                <div class="col-sm-6">
                                    <div class="info-label">Section / Office</div>
                                    <div class="info-value text-muted"><?= htmlspecialchars($display_section) ?></div>
                                </div>
                                <div class="col-sm-6">
                                    <div class="info-label">Date of Joining</div>
                                    <div class="info-value text-muted"><?= htmlspecialchars($display_joining) ?></div>
                                </div>
                                <div class="col-sm-6">
                                    <div class="info-label">Account Created</div>
                                    <div class="info-value text-muted"><?= htmlspecialchars($display_created) ?></div>
                                </div>
                            </div>
                        </div>

                        <!-- System Access Modules -->
                        <div class="profile-card">
                            <div class="profile-card-header">
                                <h5><i class="fas fa-shield-alt text-primary"></i> Module Permissions &amp; Access</h5>
                                <span class="badge bg-light text-muted border"><?= count($user_modules) ?> Active</span>
                            </div>

                            <p class="text-muted small mb-2">Modules you are currently authorized to view or manage within the IT Inventory system:</p>
                            <div class="d-flex flex-wrap">
                                <?php if ($is_super_admin): ?>
                                    <div class="alert alert-primary py-2 px-3 small w-100 mb-0 d-flex align-items-center gap-2">
                                        <i class="fas fa-crown text-warning"></i>
                                        <strong>Super Administrator:</strong> You have unrestricted master access to all companies, data tables, and modules.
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

                    <!-- Right Column: Security (Change Password) & Activity -->
                    <div class="col-lg-5">
                        <!-- Password Management Card -->
                        <div class="profile-card">
                            <div class="profile-card-header">
                                <h5><i class="fas fa-key text-warning"></i> Security &amp; Password</h5>
                            </div>

                            <form method="POST" action="profile.php" autocomplete="off">
                                <input type="hidden" name="action" value="change_password">

                                <div class="mb-3">
                                    <label class="form-label small fw-semibold text-secondary">Current Password</label>
                                    <div class="input-group input-group-sm">
                                        <input type="password" name="current_password" id="currPw" class="form-control" required placeholder="Enter current password">
                                        <button class="btn btn-outline-secondary" type="button" onclick="togglePw('currPw', this)">
                                            <i class="far fa-eye"></i>
                                        </button>
                                    </div>
                                </div>

                                <div class="mb-3">
                                    <label class="form-label small fw-semibold text-secondary">New Password</label>
                                    <div class="input-group input-group-sm">
                                        <input type="password" name="new_password" id="newPw" class="form-control" required minlength="4" placeholder="Enter new password (min. 4 chars)">
                                        <button class="btn btn-outline-secondary" type="button" onclick="togglePw('newPw', this)">
                                            <i class="far fa-eye"></i>
                                        </button>
                                    </div>
                                </div>

                                <div class="mb-3">
                                    <label class="form-label small fw-semibold text-secondary">Confirm New Password</label>
                                    <div class="input-group input-group-sm">
                                        <input type="password" name="confirm_password" id="confirmPw" class="form-control" required minlength="4" placeholder="Re-type new password">
                                        <button class="btn btn-outline-secondary" type="button" onclick="togglePw('confirmPw', this)">
                                            <i class="far fa-eye"></i>
                                        </button>
                                    </div>
                                </div>

                                <button type="submit" class="btn btn-primary btn-sm w-100 fw-semibold">
                                    <i class="fas fa-save me-1"></i> Update Password
                                </button>
                            </form>
                        </div>

                        <!-- Recent Login Sessions -->
                        <div class="profile-card">
                            <div class="profile-card-header">
                                <h5><i class="fas fa-history text-secondary"></i> Recent Logins</h5>
                                <span class="badge bg-light text-muted border">Latest Sessions</span>
                            </div>

                            <?php if (!empty($recent_logs)): ?>
                                <div class="list-group list-group-flush small">
                                    <?php foreach ($recent_logs as $lg): ?>
                                        <div class="list-group-item px-0 py-2 d-flex align-items-center justify-content-between border-bottom">
                                            <div>
                                                <div class="fw-semibold text-dark">
                                                    <i class="fas fa-desktop text-muted me-1"></i> <?= htmlspecialchars($lg['description'] ?? 'Login session') ?>
                                                </div>
                                                <div class="text-muted" style="font-size:0.7rem;">IP: <?= htmlspecialchars($lg['ip_address'] ?? '127.0.0.1') ?></div>
                                            </div>
                                            <div class="text-end text-muted" style="font-size:0.72rem;">
                                                <?= fmt_date_time($lg['created_at']) ?>
                                            </div>
                                        </div>
                                    <?php endforeach; ?>
                                </div>
                            <?php else: ?>
                                <p class="text-muted small mb-0">No prior log records recorded for this account.</p>
                            <?php endif; ?>
                        </div>
                    </div>
                </div>

                <!-- Assigned Devices Section (Custody) -->
                <div class="profile-card mt-2">
                    <div class="profile-card-header">
                        <h5>
                            <i class="fas fa-laptop-house text-primary"></i> 
                            Assigned Devices in Your Custody
                        </h5>
                        <span class="badge bg-primary rounded-pill"><?= count($assigned_devices) ?> Device<?= count($assigned_devices) === 1 ? '' : 's' ?></span>
                    </div>

                    <?php if (!empty($assigned_devices)): ?>
                        <div class="table-responsive">
                            <table class="table table-hover align-middle mb-0">
                                <thead class="table-light small">
                                    <tr>
                                        <th style="width: 50px;">#</th>
                                        <th>Category</th>
                                        <th>Brand &amp; Model</th>
                                        <th>Purbani Serial Number</th>
                                        <th>Hardware S/N</th>
                                        <th>Condition</th>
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
                                            <strong><?= htmlspecialchars($dev['item_name']) ?></strong>
                                            <?php if (!empty($dev['brand_model'])): ?>
                                                <small class="text-muted d-block"><?= htmlspecialchars($dev['brand_model']) ?></small>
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
                                                <?= htmlspecialchars($dev['present_condition'] ?? 'Good') ?>
                                            </span>
                                        </td>
                                    </tr>
                                    <?php endforeach; ?>
                                </tbody>
                            </table>
                        </div>
                    <?php else: ?>
                        <div class="text-center py-4 text-muted">
                            <i class="fas fa-laptop text-secondary mb-2" style="font-size:2rem; opacity:0.4;"></i>
                            <h6 class="mb-1 fw-bold text-dark">No Devices Assigned</h6>
                            <p class="small text-muted mb-0">There are currently no company hardware assets assigned to Employee ID <?= htmlspecialchars($emp_id) ?>.</p>
                        </div>
                    <?php endif; ?>
                </div>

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
</script>
</body>
</html>
