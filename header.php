<?php
if (!isset($_SESSION)) {
    session_start();
}
if (!isset($pdo) && file_exists('config.php')) {
    require_once 'config.php';
}
require_once 'notification_helper.php';

$emp_id = $_SESSION['emp_id'] ?? '';
$is_super_admin = !empty($_SESSION['is_super_admin']) || (isset($_SESSION['role']) && $_SESSION['role'] === 'super_admin');
$is_admin = (isset($_SESSION['is_admin']) && $_SESSION['is_admin'] == 1) || (isset($_SESSION['role']) && $_SESSION['role'] === 'admin') || $is_super_admin;
$session_factory = $_SESSION['factory_name'] ?? '';

$current_user_name = $_SESSION['user_name'] ?? ($emp_id !== '' ? $emp_id : "User");
$current_user_role = $_SESSION['role'] ?? ($is_super_admin ? "Super Admin" : ($is_admin ? "Company Admin" : "Company Moderator"));
$current_user_dept = '';
$current_user_company_name = '';

// Load factory names dynamically if function exists
$all_factories = function_exists('get_factory_names') ? get_factory_names() : [];
if (!empty($session_factory) && isset($all_factories[$session_factory])) {
    $current_user_company_name = $all_factories[$session_factory];
}

// Dynamic lookup for full user profile from database
if (isset($pdo) && !empty($emp_id)) {
    try {
        if ($is_super_admin) {
            $stmt_u = $pdo->prepare("SELECT name FROM admin WHERE super_identity=1 AND emp_id = ?");
            $stmt_u->execute([$emp_id]);
            if ($row_u = $stmt_u->fetch(PDO::FETCH_ASSOC)) {
                if (!empty($row_u['name'])) {
                    $current_user_name = $row_u['name'];
                }
            }
            $current_user_role = "Super Admin";
        } else {
            // Check account table first
            $stmt_u = $pdo->prepare("SELECT name, designation, department, factory_name, role FROM admin WHERE super_identity=0 AND emp_id = ?");
            $stmt_u->execute([$emp_id]);
            if ($row_u = $stmt_u->fetch(PDO::FETCH_ASSOC)) {
                if (!empty($row_u['name'])) $current_user_name = $row_u['name'];
                $u_role = $row_u['role'] ?? 'moderator';
                if ($u_role === 'admin') {
                    $current_user_role = !empty($row_u['designation']) ? $row_u['designation'] . " (Admin)" : "Company Admin";
                } else {
                    $current_user_role = !empty($row_u['designation']) ? $row_u['designation'] : "Company Moderator";
                }
                if (!empty($row_u['department'])) $current_user_dept = $row_u['department'];
                if (empty($session_factory) && !empty($row_u['factory_name'])) {
                    $session_factory = $row_u['factory_name'];
                    if (isset($all_factories[$session_factory])) {
                        $current_user_company_name = $all_factories[$session_factory];
                    }
                }
            } else {
                // Fallback to employee_info table
                $stmt_emp = $pdo->prepare("SELECT name, designation, department, company FROM employee_info WHERE emp_id = ?");
                $stmt_emp->execute([$emp_id]);
                if ($row_emp = $stmt_emp->fetch(PDO::FETCH_ASSOC)) {
                    if (!empty($row_emp['name'])) $current_user_name = $row_emp['name'];
                    if (!empty($row_emp['designation'])) $current_user_role = $row_emp['designation'];
                    if (!empty($row_emp['department'])) $current_user_dept = $row_emp['department'];
                    if (empty($session_factory) && !empty($row_emp['company'])) {
                        $session_factory = $row_emp['company'];
                        if (isset($all_factories[$session_factory])) {
                            $current_user_company_name = $all_factories[$session_factory];
                        }
                    }
                }
            }
        }
    } catch (Exception $e) {
        // Fallback gracefully
    }
}

$unread_count = 0;
$recent_notifications = [];

$can_view_notifications = isset($pdo) && inventory_can_view_notifications($pdo);
if ($can_view_notifications) {
    $unread_count = get_unread_notification_count($pdo);
    $recent_notifications = get_recent_notifications($pdo, 5);
}
?>
<style>
/* Top Header - Sticky White Navbar */
.dashboard-header { 
  display: flex; justify-content: space-between; align-items: center; 
  padding: 8px 20px; 
  margin: 0; 
  position: sticky; top: 0; z-index: 1025;
  background: #ffffff; 
  border-bottom: 1px solid #e5e7eb;
  box-shadow: 0 2px 10px -3px rgba(0, 0, 0, 0.04);
  width: 100%;
}
.header-title { display: flex; flex-direction: column; justify-content: center; }
/* Page title: normal case in the site's navy/blue; overrides the generic h2 rule in dashboard.css. */
.header-title h2 { font-size: 1.15rem; font-weight: 700; letter-spacing: -0.01em; text-transform: none; color: #193b66; margin: 0; border: none; padding: 0; display: flex; align-items: center; gap: 9px; line-height: 1.3; animation: none; }
.header-title h2 i { color: #2459ba; font-size: 1rem; }
.header-title h2::after { display: none; }
.header-title p { color: #64798f; font-size: 0.76rem; margin: 2px 0 0 0; }

.header-actions { display: flex; align-items: center; gap: 14px; }
.search-bar { position: relative; width: 190px; }
.search-bar input { width: 100%; border-radius: 18px; border: 1px solid #e5e7eb; padding: 5px 12px 5px 30px; font-size: 0.80rem; outline: none; background: #f9fafb; transition: all 0.2s; color: #111827; height: 32px; }
.search-bar input::placeholder { color: #9ca3af; }
.search-bar input:focus { background: #fff; border-color: #111827; box-shadow: 0 0 0 2px rgba(17,24,39,0.06); }
.search-bar i { position: absolute; left: 10px; top: 50%; transform: translateY(-50%); color: #9ca3af; font-size: 0.78rem; }

/* Notification Center Popover Dropdown */
.notif-dropdown-wrapper { position: relative; }

.notification-btn { 
  position: relative; 
  background: #f9fafb; 
  border: 1px solid #e5e7eb; 
  border-radius: 50%; 
  width: 33px; 
  height: 33px; 
  display: flex; 
  align-items: center; 
  justify-content: center; 
  color: #6b7280; 
  font-size: 0.85rem;
  transition: all 0.2s; 
  cursor: pointer; 
}
.notification-btn:hover, .notification-btn[aria-expanded="true"] { 
  background: #eff6ff; 
  color: #2563eb; 
  border-color: #bfdbfe; 
}

.notification-badge { 
  position: absolute; 
  top: -3px; 
  right: -3px; 
  background: #ef4444; 
  color: white; 
  font-size: 0.60rem; 
  font-weight: bold; 
  min-width: 16px; 
  height: 16px; 
  padding: 0 3px;
  border-radius: 8px; 
  display: flex; 
  align-items: center; 
  justify-content: center; 
  border: 2px solid #ffffff;
  animation: pulse-ring 2s infinite;
}

@keyframes pulse-ring {
  0% { box-shadow: 0 0 0 0 rgba(239, 68, 68, 0.4); }
  70% { box-shadow: 0 0 0 6px rgba(239, 68, 68, 0); }
  100% { box-shadow: 0 0 0 0 rgba(239, 68, 68, 0); }
}

.notif-menu {
  width: 360px;
  border-radius: 14px;
  border: 1px solid #e2e8f0;
  box-shadow: 0 10px 30px rgba(15, 23, 42, 0.12);
  padding: 0;
  overflow: hidden;
  margin-top: 8px;
}

.notif-header {
  background: #f8fafc;
  padding: 12px 16px;
  border-bottom: 1px solid #e2e8f0;
  display: flex;
  align-items: center;
  justify-content: space-between;
}

.notif-header h6 {
  font-weight: 700;
  color: #0f172a;
  margin: 0;
  font-size: 0.88rem;
  display: flex;
  align-items: center;
  gap: 8px;
}

.notif-body {
  max-height: 320px;
  overflow-y: auto;
}

.notif-item {
  padding: 10px 14px;
  border-bottom: 1px solid #f1f5f9;
  display: flex;
  align-items: flex-start;
  gap: 10px;
  text-decoration: none;
  color: #334155;
  transition: background 0.2s;
  position: relative;
}
.notif-item.unread {
  background: #f0f7ff;
}

.notif-item:hover {
  background: #f8fafc;
  color: #0f172a;
}

.notif-item-icon {
  width: 32px;
  height: 32px;
  border-radius: 8px;
  background: #eff6ff;
  display: flex;
  align-items: center;
  justify-content: center;
  font-size: 0.88rem;
  flex-shrink: 0;
}

.notif-item-title {
  font-size: 0.82rem;
  font-weight: 600;
  color: #0f172a;
  margin-bottom: 2px;
}

.notif-item-desc {
  font-size: 0.74rem;
  color: #64748b;
  line-height: 1.3;
}

.notif-item-date {
  font-size: 0.68rem;
  color: #94a3b8;
  margin-top: 3px;
}

.notif-footer {
  background: #f8fafc;
  padding: 8px 14px;
  border-top: 1px solid #e2e8f0;
  display: flex;
  align-items: center;
  justify-content: space-between;
}

.notif-footer a {
  font-size: 0.78rem;
  font-weight: 600;
  color: #2563eb;
  text-decoration: none;
}
.notif-footer a:hover {
  text-decoration: underline;
}

/* Date display integrated into header */
.date-pill { display: flex; align-items: center; gap: 6px; font-size: 0.78rem; color: #6b7280; font-weight: 500; border-right: 1px solid #e5e7eb; padding-right: 14px; }
.date-pill i { color: #9ca3af; font-size: 0.82rem; }

/* User Profile Dropdown Component */
.user-dropdown-wrapper {
  position: relative;
}

.user-profile { 
  display: flex; 
  align-items: center; 
  gap: 8px; 
  cursor: pointer; 
  padding: 3px 8px 3px 4px;
  border-radius: 20px;
  border: 1px solid transparent;
  background: transparent;
  transition: all 0.2s ease;
  user-select: none;
}
.user-profile:hover, 
.user-profile[aria-expanded="true"],
.user-dropdown-wrapper.show .user-profile { 
  background: #f3f4f6; 
  border-color: #e5e7eb;
}

.user-avatar { 
  width: 32px; 
  height: 32px; 
  background: linear-gradient(135deg, #1e293b, #0f172a); 
  border-radius: 50%; 
  overflow: hidden; 
  display: flex; 
  align-items: center; 
  justify-content: center; 
  color: #fff; 
  font-size: 0.85rem;
  box-shadow: 0 2px 4px rgba(15, 23, 42, 0.12);
  flex-shrink: 0;
}
.user-avatar.admin-avatar {
  background: linear-gradient(135deg, #2563eb, #1d4ed8);
}

.user-info { display: flex; flex-direction: column; text-align: left; }
.user-name { font-size: 0.82rem; font-weight: 600; color: #111827; line-height: 1.15; }
.user-role { font-size: 0.70rem; color: #6b7280; line-height: 1.1; }

@media (max-width: 768px) {
  .dashboard-header {
    padding: 8px 12px !important;
  }
  .header-title h2 {
    font-size: 1.02rem !important;
  }
  .header-title p {
    display: none !important;
  }
  .header-actions {
    gap: 8px !important;
  }
  .search-bar {
    width: 120px !important;
  }
  .date-pill {
    display: none !important;
  }
  .user-info {
    display: none !important;
  }
}

.user-chevron {
  font-size: 0.68rem; 
  color: #9ca3af; 
  transition: transform 0.25s ease, color 0.2s ease;
}
.user-profile[aria-expanded="true"] .user-chevron,
.user-dropdown-wrapper.show .user-chevron {
  transform: rotate(180deg);
  color: #2563eb;
}

.user-menu {
  width: 308px;
  max-width: calc(100vw - 24px);
  border-radius: 14px;
  border: 1px solid #d7e2f0;
  box-shadow: 0 16px 44px rgba(18, 42, 76, .16), 0 2px 6px rgba(18, 42, 76, .05);
  background: #fff;
  padding: 0;
  overflow: hidden;
  margin-top: 10px !important;
  z-index: 1060;
  white-space: normal;
}
.user-menu-header {
  padding: 18px 18px 15px;
  background: linear-gradient(125deg, #eef4fc, #f8faff);
  border-bottom: 1px solid #e2eaf5;
}
.user-menu-identity { display: flex; align-items: center; gap: 12px; }
.user-menu-details { min-width: 0; flex: 1; }
.user-menu-avatar {
  width: 44px;
  height: 44px;
  border-radius: 12px;
  background: #1b3d65;
  color: #fff;
  display: flex;
  align-items: center;
  justify-content: center;
  font-size: 18px;
  flex-shrink: 0;
  box-shadow: 0 3px 8px rgba(27, 61, 101, .14);
}
.user-menu-avatar.admin-menu-avatar { background: #2457ad; }
.user-menu-name {
  font-weight: 700;
  font-size: 14px;
  color: #173654;
  margin-bottom: 5px;
  line-height: 1.45;
  overflow-wrap: anywhere;
}
.user-menu-id { font-size: 11.5px; color: #52657c; display: flex; align-items: center; gap: 6px; }
.user-menu-badges { display: flex; flex-wrap: wrap; gap: 6px; margin-top: 13px; }
.user-badge-pill {
  display: inline-flex;
  align-items: center;
  gap: 5px;
  font-size: 10.5px;
  font-weight: 600;
  padding: 4px 8px;
  line-height: 1.3;
  border-radius: 5px;
  border: 1px solid #d5e2f4;
  color: #29558a;
  background: #fff;
  max-width: 100%;
  overflow-wrap: anywhere;
}
.user-badge-pill.badge-admin { background: #e4edff; color: #1d4da0; border-color: #cadbfa; }
.user-badge-pill.badge-employee { background: #edf7f3; color: #24674f; border-color: #d4e9df; }
.user-menu-body { padding: 8px; }
.user-menu-item {
  display: flex;
  align-items: center;
  gap: 11px;
  min-height: 43px;
  padding: 8px 10px;
  border-radius: 8px;
  font-size: 12.5px;
  font-weight: 600;
  color: #24415f;
  text-decoration: none;
  transition: background .15s ease, color .15s ease;
}
.user-menu-item .user-menu-icon { width: 30px; height: 30px; border-radius: 8px; display: flex; align-items: center; justify-content: center; background: #edf3fd; color: #285eb9; flex-shrink: 0; }
.user-menu-item .user-menu-arrow { margin-left: auto; color: #7a91af; font-size: 10px; }
.user-menu-item:hover, .user-menu-item:focus-visible { background: #eef4ff; color: #1d4da0; }
.user-menu-item:focus-visible { outline: 2px solid #7ca5ea; outline-offset: -2px; }
.user-menu-item.logout-item { color: #b83442; }
.user-menu-item.logout-item .user-menu-icon { color: #b83442; background: #fff0f1; }
.user-menu-item.logout-item:hover, .user-menu-item.logout-item:focus-visible { background: #fff2f3; color: #a52634; }
.user-menu-session { display: flex; align-items: center; justify-content: space-between; gap: 8px; padding: 11px 18px; background: #f8fafd; border-top: 1px solid #e7edf5; color: #607086; font-size: 10.5px; }
.user-menu-session-status { display: inline-flex; align-items: center; gap: 6px; color: #35634e; }
.user-menu-session-dot { width: 6px; height: 6px; border-radius: 50%; background: #26966a; }
</style>

<div class="dashboard-header">
  <div class="d-flex align-items-center">
    <button class="btn border-0 text-dark p-0 me-2.5 d-md-none mobile-sidebar-toggle" id="sidebarToggle" type="button" aria-label="Toggle navigation" style="font-size: 1.25rem; min-height: 38px; min-width: 38px;">
      <i class="fas fa-bars"></i>
    </button>
    <div class="header-title">
      <h2><?php if (!empty($page_icon)): ?><i class="<?= htmlspecialchars($page_icon) ?>"></i><?php endif; ?><?php echo isset($page_title) ? htmlspecialchars($page_title) : 'Company Dashboard'; ?></h2>
      <p><?php echo isset($page_subtitle) ? htmlspecialchars($page_subtitle) : 'Manage and monitor all company inventories from one place.'; ?></p>
    </div>
  </div>
  <div class="header-actions">
    <?php if (empty($hide_header_search)): ?>
    <div class="search-bar">
      <i class="fas fa-search"></i>
      <input type="text" id="searchInput" placeholder="Search...">
    </div>
    <?php endif; ?>

    <?php if ($can_view_notifications): ?>
    <!-- Admin-Only Interactive Notification Dropdown -->
    <div class="dropdown notif-dropdown-wrapper">
      <div class="notification-btn" id="notifDropdownToggle" data-bs-toggle="dropdown" aria-expanded="false" role="button" title="System Notifications">
        <i class="far fa-bell"></i>
        <div class="notification-badge" id="notifBadge" style="<?= $unread_count > 0 ? '' : 'display: none;' ?>"><?= $unread_count ?></div>
      </div>
      
      <div class="dropdown-menu dropdown-menu-end notif-menu" aria-labelledby="notifDropdownToggle">
        <div class="notif-header">
          <h6><i class="fas fa-bell text-primary"></i> System Notifications</h6>
          <span class="badge bg-primary rounded-pill" id="notifHeaderCount" style="<?= $unread_count > 0 ? '' : 'display: none;' ?>"><?= $unread_count ?> New</span>
        </div>
        
        <div class="notif-body" id="notifDropdownList">
          <?php if ($is_super_admin): ?>
          <?php $approvalCount = asset_notification_pending_approvals($pdo); ?>
          <a class="notif-item <?= $approvalCount ? '' : 'd-none' ?>" href="asset_assignment_approvals.php" data-asset-approval-notice>
            <div class="notif-item-icon"><i class="fas fa-clipboard-check text-primary"></i></div>
            <div class="notif-item-title">Asset approvals pending <span class="badge bg-primary" data-asset-approval-count><?= $approvalCount ?></span></div>
          </a>
          <?php endif; ?>
          <?php if (!empty($recent_notifications)): ?>
            <?php foreach ($recent_notifications as $item): ?>
              <?php 
                $icon_class = 'fas fa-bell text-primary';
                if (strpos($item['type'], 'Product') !== false) $icon_class = 'fas fa-laptop text-info';
                elseif (strpos($item['type'], 'Email') !== false) $icon_class = 'fas fa-envelope text-purple';
                elseif (strpos($item['type'], 'Stock Out') !== false) $icon_class = 'fas fa-box-open text-warning';
                elseif (strpos($item['type'], 'Stock In') !== false) $icon_class = 'fas fa-box text-success';
                elseif (strpos($item['type'], 'Transfer') !== false) $icon_class = 'fas fa-exchange-alt text-primary';
                
                $target_link = !empty($item['target_url']) ? $item['target_url'] : 'notification_history.php';
              ?>
              <a href="<?= htmlspecialchars($target_link) ?>" class="notif-item <?= $item['is_read'] ? '' : 'unread' ?>" data-id="<?= $item['id'] ?>">
                <div class="notif-item-icon">
                  <i class="<?= $icon_class ?>"></i>
                </div>
                <div>
                  <div class="notif-item-title"><?= htmlspecialchars($item['title']) ?></div>
                  <div class="notif-item-desc"><?= htmlspecialchars($item['message']) ?></div>
                  <div class="notif-item-date"><i class="far fa-clock me-1"></i><?= get_relative_time($item['created_at']) ?></div>
                </div>
              </a>
            <?php endforeach; ?>
          <?php else: ?>
            <div class="text-center text-muted p-4">
              <i class="far fa-bell-slash fa-2x mb-2 text-secondary" style="opacity: 0.4;"></i>
              <p class="mb-0 small">No pending alerts or notifications</p>
            </div>
          <?php endif; ?>
        </div>
        
        <div class="notif-footer">
          <a href="#" id="markAllReadBtn" class="text-muted small"><i class="fas fa-check-double me-1"></i> Mark Read</a>
          <a href="notification_history.php"><i class="fas fa-history me-1"></i> View All Notification History</a>
        </div>
      </div>
    </div>
    <?php endif; ?>

    <div class="date-pill">
      <i class="far fa-calendar-alt"></i>
      <span id="liveDateTime"><?php echo date('Y-M-d h:i:s A'); ?></span>
    </div>

    <!-- Interactive User Profile Dropdown -->
    <div class="dropdown user-dropdown-wrapper" id="userDropdownWrapper">
      <div class="user-profile" id="userDropdownToggle" data-bs-toggle="dropdown" aria-expanded="false" role="button" tabindex="0" title="User Profile Options">
        <div class="user-avatar <?= $is_admin ? 'admin-avatar' : '' ?>">
          <i class="<?= $is_admin ? 'fas fa-user-shield' : 'fas fa-user' ?>"></i>
        </div>
        <div class="user-info">
          <span class="user-name"><?= htmlspecialchars($current_user_name) ?></span>
          <span class="user-role"><?= htmlspecialchars($current_user_role) ?></span>
        </div>
        <i class="fas fa-chevron-down ms-1 user-chevron"></i>
      </div>

      <div class="dropdown-menu dropdown-menu-end user-menu" id="userDropdownMenu" aria-labelledby="userDropdownToggle">
        <div class="user-menu-header">
          <div class="user-menu-identity">
            <div class="user-menu-avatar <?= $is_admin ? 'admin-menu-avatar' : '' ?>">
              <i class="<?= $is_admin ? 'fas fa-user-shield' : 'fas fa-user' ?>"></i>
            </div>
            <div class="user-menu-details">
              <div class="user-menu-name" title="<?= htmlspecialchars($current_user_name) ?>"><?= htmlspecialchars($current_user_name) ?></div>
              <?php if (!empty($emp_id)): ?>
                <div class="user-menu-id"><i class="fas fa-id-badge text-muted"></i> ID: <?= htmlspecialchars($emp_id) ?></div>
              <?php endif; ?>
            </div>
          </div>
          <div class="user-menu-badges">
            <span class="user-badge-pill <?= $is_admin ? 'badge-admin' : 'badge-employee' ?>">
              <i class="<?= $is_admin ? 'fas fa-shield-alt' : 'fas fa-user-tag' ?>"></i> <?= htmlspecialchars($current_user_role) ?>
            </span>
            <?php if (!empty($session_factory)): ?>
              <span class="user-badge-pill" title="<?= htmlspecialchars($current_user_company_name) ?>">
                <i class="fas fa-building"></i> <?= htmlspecialchars($session_factory) ?>
              </span>
            <?php elseif ($is_admin): ?>
              <span class="user-badge-pill">
                <i class="fas fa-globe"></i> All Companies
              </span>
            <?php endif; ?>
            <?php if (!empty($current_user_dept)): ?>
              <span class="user-badge-pill">
                <i class="fas fa-sitemap"></i> <?= htmlspecialchars($current_user_dept) ?>
              </span>
            <?php endif; ?>
          </div>
        </div>

        <div class="user-menu-body">
          <a href="profile.php" class="user-menu-item">
            <span class="user-menu-icon" aria-hidden="true"><i class="fas fa-user-circle"></i></span>
            <span>My Profile</span>
            <i class="fas fa-chevron-right user-menu-arrow" aria-hidden="true"></i>
          </a>
          <?php if (!is_super_admin()): ?>
          <a href="password_reset.php" class="user-menu-item">
            <span class="user-menu-icon" aria-hidden="true"><i class="fas fa-key"></i></span>
            <span>Password Reset</span>
          </a>
          <?php endif; ?>
          <a href="logout.php" class="user-menu-item logout-item">
            <span class="user-menu-icon" aria-hidden="true"><i class="fas fa-sign-out-alt"></i></span>
            <span>Logout</span>
          </a>
        </div>
        <div class="user-menu-session">
          <span class="user-menu-session-status"><span class="user-menu-session-dot" aria-hidden="true"></span>Active session</span>
          <span><?= date('M d, Y') ?></span>
        </div>
      </div>
    </div>

  </div>
</div>

<script>
document.addEventListener("DOMContentLoaded", () => {
    // User Profile Dropdown Interaction & Fallback Handler
    const userToggle = document.getElementById('userDropdownToggle');
    const userWrapper = document.getElementById('userDropdownWrapper');
    const userMenu = document.getElementById('userDropdownMenu');

    if (userToggle && userMenu && userWrapper) {
        userToggle.addEventListener('click', function(e) {
            // Check if Bootstrap JS handle is missing or failed to toggle
            if (typeof bootstrap === 'undefined' || !bootstrap.Dropdown) {
                e.preventDefault();
                e.stopPropagation();
                const isOpen = userMenu.classList.contains('show');
                if (isOpen) {
                    userMenu.classList.remove('show');
                    userWrapper.classList.remove('show');
                    userToggle.setAttribute('aria-expanded', 'false');
                } else {
                    userMenu.classList.add('show');
                    userWrapper.classList.add('show');
                    userToggle.setAttribute('aria-expanded', 'true');
                }
            }
        });

        // Close on click outside
        document.addEventListener('click', function(e) {
            if (!userWrapper.contains(e.target)) {
                if (userMenu.classList.contains('show')) {
                    userMenu.classList.remove('show');
                    userWrapper.classList.remove('show');
                    userToggle.setAttribute('aria-expanded', 'false');
                }
            }
        });

        // Close on Escape key
        document.addEventListener('keydown', function(e) {
            if (e.key === 'Escape' && userMenu.classList.contains('show')) {
                userMenu.classList.remove('show');
                userWrapper.classList.remove('show');
                userToggle.setAttribute('aria-expanded', 'false');
            }
        });
    }

    // Real-time Clock Logic
    const liveDateTime = document.getElementById('liveDateTime');
    if (liveDateTime) {
      setInterval(() => {
        const now = new Date();
        const days = ['Sunday', 'Monday', 'Tuesday', 'Wednesday', 'Thursday', 'Friday', 'Saturday'];
        const months = ['Jan', 'Feb', 'Mar', 'Apr', 'May', 'Jun', 'Jul', 'Aug', 'Sep', 'Oct', 'Nov', 'Dec'];
        
        const dayName = days[now.getDay()];
        const dayNum = String(now.getDate()).padStart(2, '0');
        const monthName = months[now.getMonth()];
        const year = now.getFullYear();
        
        let hours = now.getHours();
        const minutes = String(now.getMinutes()).padStart(2, '0');
        const seconds = String(now.getSeconds()).padStart(2, '0');
        const ampm = hours >= 12 ? 'PM' : 'AM';
        
        hours = hours % 12;
        hours = hours ? hours : 12;
        const strHours = String(hours).padStart(2, '0');
        
        liveDateTime.textContent = `${year}-${monthName}-${dayNum} ${strHours}:${minutes}:${seconds} ${ampm}`;
      }, 1000);
    }

    // 15-Second Lightweight AJAX Notification Polling & Click-to-Mark-Read
    <?php if ($can_view_notifications): ?>
    function updateNotificationBadge(count) {
        const badge = document.getElementById('notifBadge');
        const headerCount = document.getElementById('notifHeaderCount');
        if (count > 0) {
            if (badge) { badge.textContent = count; badge.style.display = 'flex'; }
            if (headerCount) { headerCount.textContent = count + ' New'; headerCount.style.display = 'inline-block'; }
        } else {
            if (badge) badge.style.display = 'none';
            if (headerCount) headerCount.style.display = 'none';
        }
    }

    function pollNotifications() {
        fetch('ajax_notifications.php?action=count')
            .then(res => res.json())
            .then(data => {
                if (data && typeof data.unread_count !== 'undefined') {
                    updateNotificationBadge(data.unread_count);
                    if (Number.isInteger(data.pending_asset_approvals)) {
                        document.querySelectorAll('[data-asset-approval-count]').forEach(badge => {
                            badge.textContent = data.pending_asset_approvals;
                        });
                        document.querySelectorAll('[data-asset-approval-notice]').forEach(notice => {
                            notice.classList.toggle('d-none', data.pending_asset_approvals === 0);
                        });
                    }
                }
            })
            .catch(err => console.error('Notif poll error:', err));
    }

    setInterval(pollNotifications, 15000);

    // Mark single notification read on click
    document.addEventListener('click', (e) => {
        const notifItem = e.target.closest('.notif-item');
        if (notifItem && notifItem.dataset.id) {
            const notifId = notifItem.dataset.id;
            fetch('ajax_notifications.php?action=mark_read&id=' + encodeURIComponent(notifId), { method: 'POST' })
                .then(res => res.json())
                .then(data => {
                    if (data && data.success) {
                        notifItem.classList.remove('unread');
                        updateNotificationBadge(data.unread_count);
                    }
                });
        }
    });

    // Mark All as Read button
    const markAllBtn = document.getElementById('markAllReadBtn');
    if (markAllBtn) {
        markAllBtn.addEventListener('click', (e) => {
            e.preventDefault();
            fetch('ajax_notifications.php?action=mark_read&id=all', { method: 'POST' })
                .then(res => res.json())
                .then(data => {
                    if (data && data.success) {
                        document.querySelectorAll('.notif-item.unread').forEach(el => el.classList.remove('unread'));
                        updateNotificationBadge(0);
                    }
                });
        });
    }
    <?php endif; ?>
});
</script>

