<?php
if (!isset($_SESSION)) {
    session_start();
}
if (!isset($pdo) && file_exists('config.php')) {
    require_once 'config.php';
}
require_once 'notification_helper.php';

$current_user_name = $_SESSION['user_name'] ?? $_SESSION['emp_id'] ?? "User";
$current_user_role = $_SESSION['role'] ?? ($_SESSION['is_admin'] ? "Admin" : "Employee");
$is_admin = (isset($_SESSION['is_admin']) && $_SESSION['is_admin'] == 1) || (isset($_SESSION['role']) && $_SESSION['role'] === 'admin');

$unread_count = 0;
$recent_notifications = [];

if ($is_admin && isset($pdo)) {
    $unread_count = get_unread_notification_count($pdo);
    $recent_notifications = get_recent_notifications($pdo, 5);
}
?>
<style>
/* Top Header - Sticky White Navbar */
.dashboard-header { 
  display: flex; justify-content: space-between; align-items: center; 
  padding: 15px 25px; 
  margin: 0; 
  position: sticky; top: 0; z-index: 1020;
  background: #ffffff; 
  border-bottom: 1px solid #e5e7eb;
  box-shadow: 0 4px 15px -3px rgba(0, 0, 0, 0.05);
  width: 100%;
}
.header-title { display: flex; flex-direction: column; justify-content: center; }
.header-title h2 { font-size: 1.5rem; font-weight: 700; color: #111827; margin: 0; border: none; padding: 0; display: flex; align-items: center; gap: 10px; }
.header-title h2 i { color: #2563EB; }
.header-title h2::after { display: none; }
.header-title p { color: #9ca3af; font-size: 0.85rem; margin: 2px 0 0 0; }

.header-actions { display: flex; align-items: center; gap: 20px; }
.search-bar { position: relative; width: 220px; }
.search-bar input { width: 100%; border-radius: 20px; border: 1px solid #e5e7eb; padding: 8px 15px 8px 35px; font-size: 0.85rem; outline: none; background: #f9fafb; transition: all 0.2s; color: #111827; }
.search-bar input::placeholder { color: #9ca3af; }
.search-bar input:focus { background: #fff; border-color: #111827; box-shadow: 0 0 0 2px rgba(17,24,39,0.06); }
.search-bar i { position: absolute; left: 12px; top: 50%; transform: translateY(-50%); color: #9ca3af; font-size: 0.85rem; }

/* Notification Center Popover Dropdown */
.notif-dropdown-wrapper { position: relative; }

.notification-btn { 
  position: relative; 
  background: #f9fafb; 
  border: 1px solid #e5e7eb; 
  border-radius: 50%; 
  width: 38px; 
  height: 38px; 
  display: flex; 
  align-items: center; 
  justify-content: center; 
  color: #6b7280; 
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
  top: -2px; 
  right: -2px; 
  background: #ef4444; 
  color: white; 
  font-size: 0.65rem; 
  font-weight: bold; 
  min-width: 18px; 
  height: 18px; 
  padding: 0 4px;
  border-radius: 9px; 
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
  margin-top: 10px;
}

.notif-header {
  background: #f8fafc;
  padding: 14px 18px;
  border-bottom: 1px solid #e2e8f0;
  display: flex;
  align-items: center;
  justify-content: space-between;
}

.notif-header h6 {
  font-weight: 700;
  color: #0f172a;
  margin: 0;
  font-size: 0.92rem;
  display: flex;
  align-items: center;
  gap: 8px;
}

.notif-body {
  max-height: 340px;
  overflow-y: auto;
}

.notif-item {
  padding: 12px 16px;
  border-bottom: 1px solid #f1f5f9;
  display: flex;
  align-items: flex-start;
  gap: 12px;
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
  width: 36px;
  height: 36px;
  border-radius: 10px;
  background: #eff6ff;
  display: flex;
  align-items: center;
  justify-content: center;
  font-size: 0.95rem;
  flex-shrink: 0;
}

.notif-item-title {
  font-size: 0.85rem;
  font-weight: 600;
  color: #0f172a;
  margin-bottom: 2px;
}

.notif-item-desc {
  font-size: 0.78rem;
  color: #64748b;
  line-height: 1.35;
}

.notif-item-date {
  font-size: 0.7rem;
  color: #94a3b8;
  margin-top: 4px;
}

.notif-footer {
  background: #f8fafc;
  padding: 10px 16px;
  border-top: 1px solid #e2e8f0;
  display: flex;
  align-items: center;
  justify-content: space-between;
}

.notif-footer a {
  font-size: 0.82rem;
  font-weight: 600;
  color: #2563eb;
  text-decoration: none;
}
.notif-footer a:hover {
  text-decoration: underline;
}

/* Date display integrated into header */
.date-pill { display: flex; align-items: center; gap: 8px; font-size: 0.85rem; color: #6b7280; font-weight: 500; border-right: 1px solid #e5e7eb; padding-right: 20px; }
.date-pill i { color: #9ca3af; }

.user-profile { display: flex; align-items: center; gap: 10px; cursor: pointer; }
.user-avatar { width: 38px; height: 38px; background: #111827; border: none; border-radius: 50%; overflow: hidden; display: flex; align-items: center; justify-content: center; color: #fff; font-size: 1.2rem; }
.user-info { display: flex; flex-direction: column; }
.user-name { font-size: 0.9rem; font-weight: 600; color: #111827; line-height: 1.2; }
.user-role { font-size: 0.75rem; color: #9ca3af; }
</style>

<div class="dashboard-header">
  <div class="header-title">
    <h2><?php if (!empty($page_icon)): ?><i class="<?= htmlspecialchars($page_icon) ?>"></i><?php endif; ?><?php echo isset($page_title) ? htmlspecialchars($page_title) : 'Company Dashboard'; ?></h2>
    <p><?php echo isset($page_subtitle) ? htmlspecialchars($page_subtitle) : 'Manage and monitor all company inventories from one place.'; ?></p>
  </div>
  <div class="header-actions">
    <div class="search-bar">
      <i class="fas fa-search"></i>
      <input type="text" id="searchInput" placeholder="Search...">
    </div>

    <?php if ($is_admin): ?>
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
    <div class="user-profile">
      <div class="user-avatar"><i class="fas fa-user"></i></div>
      <div class="user-info">
        <span class="user-name"><?= htmlspecialchars($current_user_name) ?></span>
        <span class="user-role"><?= htmlspecialchars($current_user_role) ?></span>
      </div>
      <i class="fas fa-chevron-down ms-1" style="font-size:0.7rem; color:rgba(255,255,255,0.8);"></i>
    </div>
  </div>
</div>

<script>
document.addEventListener("DOMContentLoaded", () => {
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
    <?php if ($is_admin): ?>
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
