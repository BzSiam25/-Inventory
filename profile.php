<?php
// profile.php - User Profile, Assigned Assets & Security Management
require_once 'config.php';
require_once __DIR__ . '/profile_self_edit_helper.php';

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

if (!isset($_SESSION['emp_id']) || empty($_SESSION['logged_in'])) {
    require_once __DIR__ . '/login_required.php';
    inventory_login_required();
}

$emp_id = (string)$_SESSION['emp_id'];
$is_super_admin = !empty($_SESSION['is_super_admin']) || (isset($_SESSION['role']) && $_SESSION['role'] === 'super_admin');
$is_admin = !empty($_SESSION['is_admin']) || (isset($_SESSION['role']) && $_SESSION['role'] === 'admin') || $is_super_admin;
$session_role = $_SESSION['role'] ?? ($is_super_admin ? 'super_admin' : ($is_admin ? 'admin' : 'moderator'));
$session_company = $_SESSION['factory_name'] ?? 'HO';

$factory_names = function_exists('get_factory_names') ? get_factory_names() : [];
$company_full_name = $factory_names[$session_company] ?? $session_company;

// 1. Fetch user record from the account table
$user_account = null;
try {
    $stmt_u = $pdo->prepare("SELECT * FROM admin WHERE emp_id = ? AND role = ? LIMIT 1");
    $stmt_u->execute([$emp_id, $session_role]);
    $user_account = $stmt_u->fetch(PDO::FETCH_ASSOC);
} catch (Exception $e) {}

// 2. Fetch employee details from employee_info
$emp_info = null;
try {
    $stmt_e = $pdo->prepare("SELECT * FROM employee_info WHERE emp_id = ? LIMIT 1");
    $stmt_e->execute([$emp_id]);
    $emp_info = $stmt_e->fetch(PDO::FETCH_ASSOC);
} catch (Exception $e) {}

$profile_edit_allowed = is_array($user_account) && in_array($session_role, ['super_admin', 'admin', 'moderator'], true);
if (empty($_SESSION['profile_edit_csrf'])) $_SESSION['profile_edit_csrf'] = bin2hex(random_bytes(32));
$profile_message = '';
$profile_status = '';
$profile_edit_open = false;
if (isset($_SESSION['profile_notice']) && is_array($_SESSION['profile_notice'])) {
    $profile_message = (string) ($_SESSION['profile_notice']['message'] ?? '');
    $profile_status = (string) ($_SESSION['profile_notice']['status'] ?? 'success');
    unset($_SESSION['profile_notice']);
}
$profile_form_values = [
    'name' => (string) ($emp_info['name'] ?? $user_account['name'] ?? ($_SESSION['name'] ?? '')),
    'email' => (string) ($emp_info['email'] ?? ''),
    'designation' => (string) ($emp_info['designation'] ?? $user_account['designation'] ?? ''),
    'department' => (string) ($emp_info['department'] ?? $user_account['department'] ?? ''),
    'section' => (string) ($emp_info['section'] ?? ''),
];

if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST' && ($_POST['action'] ?? '') === 'update_profile') {
    $profile_edit_open = true;
    foreach (array_keys($profile_form_values) as $field) {
        $profile_form_values[$field] = trim((string) ($_POST[$field] ?? ''));
    }

    if (!$profile_edit_allowed) {
        http_response_code(403);
        $profile_message = 'Profile editing is not available for this account.';
        $profile_status = 'danger';
    } elseif (!hash_equals((string) $_SESSION['profile_edit_csrf'], (string) ($_POST['csrf'] ?? ''))) {
        http_response_code(403);
        $profile_message = 'This form expired. Refresh the page and try again.';
        $profile_status = 'danger';
    } else {
        try {
            inventory_update_own_profile($pdo, $emp_id, (string) $session_role, $profile_form_values);
            $_SESSION['name'] = $profile_form_values['name'];
            try {
                $ip = $_SERVER['REMOTE_ADDR'] ?? '127.0.0.1';
                $ua = substr($_SERVER['HTTP_USER_AGENT'] ?? '', 0, 250);
                $log = $pdo->prepare("INSERT INTO user_logs (emp_id, user_name, role, company_code, action_type, description, ip_address, user_agent) VALUES (?, ?, ?, ?, 'Profile Update', 'Own profile details updated', ?, ?)");
                $log->execute([$emp_id, $profile_form_values['name'], (string) $session_role, $session_company, $ip, $ua]);
            } catch (Throwable $e) {}
            $_SESSION['profile_notice'] = ['message' => 'Profile changes saved successfully.', 'status' => 'success'];
            header('Location: profile.php#tab-overview', true, 303);
            exit;
        } catch (InvalidArgumentException $e) {
            $profile_message = $e->getMessage();
            $profile_status = 'danger';
        } catch (Throwable $e) {
            error_log('Profile update failed: ' . $e->getMessage());
            $profile_message = 'Profile changes could not be saved. Please try again.';
            $profile_status = 'danger';
        }
    }
}

// Resolve display values
$display_name = $emp_info['name'] ?? ($user_account['name'] ?? ($_SESSION['name'] ?? 'User'));
$display_desig = $emp_info['designation'] ?? ($user_account['designation'] ?? ($is_super_admin ? 'System Administrator' : 'Staff Member'));
$display_dept = $emp_info['department'] ?? ($user_account['department'] ?? 'IT Department');
$display_email = $emp_info['email'] ?? 'N/A';
$display_section = $emp_info['section'] ?? 'N/A';
$display_joining = !empty($emp_info['date_of_joining']) ? fmt_date($emp_info['date_of_joining']) : 'N/A';
$display_created = !empty($user_account['created_at']) ? fmt_date_time($user_account['created_at']) : 'N/A';
$role_title = $is_super_admin ? 'Super Admin' : ($is_admin ? 'Company Admin' : 'Company Moderator');
$name_parts=preg_split('/\s+/',trim($display_name));
$user_initial=strtoupper(substr($name_parts[0]??'U',0,1).(count($name_parts)>1?substr(end($name_parts),0,1):''));

// 3. Handle Password Change POST
$pw_message = '';
$pw_status = '';
if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST' && isset($_POST['action']) && $_POST['action'] === 'change_password') {
    $current_pw = (string)($_POST['current_password'] ?? '');
    $new_pw = (string)($_POST['new_password'] ?? '');
    $confirm_pw = (string)($_POST['confirm_password'] ?? '');

    if (empty($current_pw) || empty($new_pw) || empty($confirm_pw)) {
        $pw_message = 'All password fields are required.';
        $pw_status = 'danger';
    } elseif ($new_pw !== $confirm_pw) {
        $pw_message = 'New password and confirm password do not match.';
        $pw_status = 'danger';
    } elseif ($policy_missing = inventory_password_policy_errors($new_pw)) {
        $pw_message = 'Password needs: ' . implode(', ', $policy_missing) . '.';
        $pw_status = 'danger';
    } else {
        $db_pw = $user_account['password'] ?? '';
        if (!inventory_password_verify($current_pw, $db_pw)) {
            $pw_message = 'Current password is incorrect. Please verify and try again.';
            $pw_status = 'danger';
        } else {
            try {
                $upd = $pdo->prepare("UPDATE admin SET password = ? WHERE id = ?");
                $upd->execute([inventory_password_hash($new_pw), $user_account['id']]);

                // Log activity in user_logs
                try {
                    $ip = $_SERVER['REMOTE_ADDR'] ?? '127.0.0.1';
                    $ua = substr($_SERVER['HTTP_USER_AGENT'] ?? '', 0, 250);
                    $stmt_log = $pdo->prepare("INSERT INTO user_logs (emp_id, user_name, role, company_code, action_type, description, ip_address, user_agent) VALUES (?, ?, ?, ?, 'Password Change', 'Password updated from Profile section', ?, ?)");
                    $stmt_log->execute([$emp_id, $display_name, $role_title, $session_company, $ip, $ua]);
                } catch (Exception $e) {}

                // Refresh user_account cache
                $stmt_u = $pdo->prepare("SELECT * FROM admin WHERE emp_id = ? AND role = ? LIMIT 1");
                $stmt_u->execute([$emp_id, $session_role]);
                $user_account = $stmt_u->fetch(PDO::FETCH_ASSOC);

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
              AND COALESCE(JSON_UNQUOTE(JSON_EXTRACT(IF(JSON_VALID(a.custom_fields),a.custom_fields,'{}'),'$.allocation_scope')),'') <> 'stock'
              AND COALESCE(JSON_UNQUOTE(JSON_EXTRACT(IF(JSON_VALID(a.custom_fields),a.custom_fields,'{}'),'$.return_stock.state')),'') NOT IN ('available','repair')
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

// Show the effective module policy for this signed-in account.
$user_modules=[];
if(function_exists('inventory_modules'))foreach(inventory_modules() as $key=>$module)if(inventory_can_module($pdo,$key))$user_modules[$key]=$module;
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
    <link rel="stylesheet" href="css/profile_workspace.css?v=20261227-1">
<link rel="stylesheet" href="css/password_strength.css?v=20261122-1">
</head>
<body class="profile-page">
<div class="container-fluid p-0">
    <div class="row g-0">
        <!-- Sidebar -->
        <?php include 'sidebar.php'; ?>

        <!-- Main Content Workspace -->
        <div class="col-md-9 col-lg-10 p-0 profile-workspace">
            <div class="profile-container">

                <header class="profile-page-heading"><div><nav aria-label="Breadcrumb"><a href="dashboard.php">Dashboard</a><span>/</span>My account</nav><h1>My profile</h1><p>Your employee details, assigned devices and account settings.</p></div></header>
                <!-- Alert Messages -->
                <?php if (!empty($pw_message)): ?>
                <div class="alert alert-<?= $pw_status ?> alert-dismissible fade show mb-4 shadow-sm" role="alert">
                    <i class="fas <?= $pw_status === 'success' ? 'fa-check-circle' : 'fa-exclamation-triangle' ?> me-2"></i>
                    <?= htmlspecialchars($pw_message) ?>
                    <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
                </div>
                <?php endif; ?>
                <?php if (!empty($profile_message)): ?>
                <div class="alert alert-<?= htmlspecialchars($profile_status) ?> alert-dismissible fade show mb-4 shadow-sm" role="alert">
                    <i class="fas <?= $profile_status === 'success' ? 'fa-check-circle' : 'fa-exclamation-triangle' ?> me-2"></i>
                    <?= htmlspecialchars($profile_message) ?>
                    <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
                </div>
                <?php endif; ?>

                <section class="profile-identity" aria-label="Account identity">
                    <div class="profile-identity-person"><span class="profile-avatar" aria-hidden="true"><?= htmlspecialchars($user_initial) ?></span><div><div class="profile-identity-title"><h2><?= htmlspecialchars($display_name) ?></h2><span class="profile-role-label"><?= htmlspecialchars($role_title) ?></span></div><p><?= htmlspecialchars($display_desig) ?> <span>&middot;</span> <?= htmlspecialchars($display_dept) ?></p><div class="profile-identity-tags"><span><i class="far fa-id-badge" aria-hidden="true"></i> <?= htmlspecialchars($emp_id) ?></span><span><i class="far fa-building" aria-hidden="true"></i> <?= htmlspecialchars($company_full_name) ?></span></div></div></div>
                    <div class="profile-identity-summary"><div><strong><?= count($assigned_devices) ?></strong><span>Assigned devices</span></div><div><strong><?= $is_super_admin?'All':count($user_modules) ?></strong><span>Module access</span></div><span class="profile-session-status">Session active</span></div>
                </section>
                <div class="profile-workbench">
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
                                <div class="d-flex align-items-center gap-2">
                                    <?php if ($profile_edit_allowed): ?>
                                    <button type="button" class="btn btn-sm btn-outline-primary" id="profileEditButton" aria-controls="profileEditView" aria-expanded="<?= $profile_edit_open ? 'true' : 'false' ?>" <?= $profile_edit_open ? 'hidden' : '' ?>><i class="fas fa-pen me-1"></i> Edit profile</button>
                                    <?php endif; ?>
                                    <span class="badge bg-light text-muted border">ID: <?= htmlspecialchars($emp_id) ?></span>
                                </div>
                            </div>

                            <div id="profileReadView" <?= $profile_edit_open ? 'hidden' : '' ?>>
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

                            <?php if ($profile_edit_allowed): ?>
                            <div id="profileEditView" <?= $profile_edit_open ? '' : 'hidden' ?>>
                                <form method="POST" action="profile.php" id="profileEditForm" autocomplete="on">
                                    <input type="hidden" name="action" value="update_profile">
                                    <input type="hidden" name="csrf" value="<?= htmlspecialchars($_SESSION['profile_edit_csrf'], ENT_QUOTES, 'UTF-8') ?>">
                                    <div class="profile-edit-form">
                                        <div class="row g-3">
                                            <div class="col-md-6">
                                                <label for="profileEditName" class="form-label">Full name <span class="text-danger">*</span></label>
                                                <input id="profileEditName" class="form-control" type="text" name="name" maxlength="255" required value="<?= htmlspecialchars($profile_form_values['name'], ENT_QUOTES, 'UTF-8') ?>" autocomplete="name">
                                            </div>
                                            <?php if (is_array($emp_info)): ?>
                                            <div class="col-md-6">
                                                <label for="profileEditEmail" class="form-label">Official email</label>
                                                <input id="profileEditEmail" class="form-control" type="email" name="email" maxlength="255" value="<?= htmlspecialchars($profile_form_values['email'], ENT_QUOTES, 'UTF-8') ?>" autocomplete="email">
                                            </div>
                                            <?php endif; ?>
                                            <div class="col-md-6">
                                                <label for="profileEditDesignation" class="form-label">Designation</label>
                                                <input id="profileEditDesignation" class="form-control" type="text" name="designation" maxlength="100" value="<?= htmlspecialchars($profile_form_values['designation'], ENT_QUOTES, 'UTF-8') ?>">
                                            </div>
                                            <div class="col-md-6">
                                                <label for="profileEditDepartment" class="form-label">Department</label>
                                                <input id="profileEditDepartment" class="form-control" type="text" name="department" maxlength="100" value="<?= htmlspecialchars($profile_form_values['department'], ENT_QUOTES, 'UTF-8') ?>">
                                            </div>
                                            <?php if (is_array($emp_info)): ?>
                                            <div class="col-md-6">
                                                <label for="profileEditSection" class="form-label">Section / Office</label>
                                                <input id="profileEditSection" class="form-control" type="text" name="section" maxlength="255" value="<?= htmlspecialchars($profile_form_values['section'], ENT_QUOTES, 'UTF-8') ?>">
                                            </div>
                                            <?php endif; ?>
                                        </div>
                                        <p class="profile-edit-note mb-0 mt-3">Employee ID, system role, assigned company and joining date are managed separately and cannot be changed here.</p>
                                        <div class="d-flex justify-content-end gap-2 mt-3">
                                            <button type="button" class="btn btn-sm btn-outline-secondary" id="profileCancelEdit">Cancel</button>
                                            <button type="submit" class="btn btn-sm btn-primary"><i class="fas fa-save me-1"></i> Save profile</button>
                                        </div>
                                    </div>
                                </form>
                            </div>
                            <?php endif; ?>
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
                                    <span class="text-muted small">No optional modules assigned. Dashboard remains available.</span>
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
                                            <label for="currPw" class="form-label small fw-semibold text-secondary">Current Password</label>
                                            <div class="input-group">
                                                <input type="password" name="current_password" autocomplete="current-password" id="currPw" class="form-control" required placeholder="Enter current password">
                                                <button class="btn btn-outline-secondary" type="button" onclick="togglePw('currPw', this)" title="Show/Hide Password">
                                                    <i class="far fa-eye"></i>
                                                </button>
                                            </div>
                                        </div>

                                        <div class="mb-3">
                                            <label for="newPw" class="form-label small fw-semibold text-secondary">New Password</label>
                                            <div class="input-group">
                                                <input type="password" name="new_password" autocomplete="new-password" id="newPw" class="form-control" required minlength="8" placeholder="Upper, lower, number &amp; special character" data-password-policy>
                                                <button class="btn btn-outline-secondary" type="button" onclick="togglePw('newPw', this)" title="Show/Hide Password">
                                                    <i class="far fa-eye"></i>
                                                </button>
                                            </div>
                                            
                                        </div>

                                        <div class="mb-3">
                                            <label for="confirmPw" class="form-label small fw-semibold text-secondary">Confirm New Password</label>
                                            <div class="input-group">
                                                <input type="password" name="confirm_password" autocomplete="new-password" id="confirmPw" class="form-control" required minlength="8" placeholder="Re-type new password">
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
                </div><!-- /profile-workbench -->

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
    var profileEditButton = document.getElementById('profileEditButton');
    var profileCancelEdit = document.getElementById('profileCancelEdit');
    var profileReadView = document.getElementById('profileReadView');
    var profileEditView = document.getElementById('profileEditView');
    var profileEditForm = document.getElementById('profileEditForm');
    if (profileEditButton && profileCancelEdit && profileReadView && profileEditView && profileEditForm) {
        profileEditButton.addEventListener('click', function () {
            profileReadView.hidden = true;
            profileEditView.hidden = false;
            profileEditButton.hidden = true;
            profileEditButton.setAttribute('aria-expanded', 'true');
            document.getElementById('profileEditName')?.focus();
        });
        profileCancelEdit.addEventListener('click', function () {
            profileEditForm.reset();
            profileEditView.hidden = true;
            profileReadView.hidden = false;
            profileEditButton.hidden = false;
            profileEditButton.setAttribute('aria-expanded', 'false');
        });
    }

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
        var triggerEl = Array.from(document.querySelectorAll('.profile-nav-btn')).find(function(button){return button.getAttribute('data-bs-target')===hash;});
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
window.addEventListener('hashchange',function(){
    var button=Array.from(document.querySelectorAll('.profile-nav-btn')).find(function(item){return item.getAttribute('data-bs-target')===window.location.hash;});
    if(button)bootstrap.Tab.getOrCreateInstance(button).show();
});
</script>
<script src="js/password_strength.js?v=20261122-1"></script>
</body>
</html>
