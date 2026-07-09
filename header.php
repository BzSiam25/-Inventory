<style>
/* Top Header - Sticky Glassmorphism Navbar */
.dashboard-header { 
  display: flex; justify-content: space-between; align-items: center; 
  padding: 15px 25px; 
  margin: 0; 
  position: sticky; top: 0; z-index: 1020;
  background: rgba(0, 71, 171, 0.85); 
  backdrop-filter: blur(16px); -webkit-backdrop-filter: blur(16px);
  border-bottom: 1px solid rgba(255, 255, 255, 0.1);
  box-shadow: 0 4px 15px -3px rgba(0, 0, 0, 0.05);
  width: 100%;
}
.header-title { display: flex; flex-direction: column; justify-content: center; }
.header-title h2 { font-size: 1.5rem; font-weight: 700; color: #fff; margin: 0; border: none; padding: 0; }
.header-title h2::after { display: none; }
.header-title p { color: rgba(255, 255, 255, 0.8); font-size: 0.85rem; margin: 2px 0 0 0; }

.header-actions { display: flex; align-items: center; gap: 20px; }
.search-bar { position: relative; width: 220px; }
.search-bar input { width: 100%; border-radius: 20px; border: 1px solid rgba(255, 255, 255, 0.3); padding: 8px 15px 8px 35px; font-size: 0.85rem; outline: none; background: rgba(255, 255, 255, 0.15); transition: all 0.2s; color: #fff; }
.search-bar input::placeholder { color: rgba(255, 255, 255, 0.6); }
.search-bar input:focus { background: rgba(255, 255, 255, 0.25); border-color: rgba(255, 255, 255, 0.5); box-shadow: 0 0 0 2px rgba(255, 255, 255, 0.2); }
.search-bar i { position: absolute; left: 12px; top: 50%; transform: translateY(-50%); color: rgba(255, 255, 255, 0.8); font-size: 0.85rem; }

.notification-btn { position: relative; background: rgba(255, 255, 255, 0.15); border: 1px solid rgba(255, 255, 255, 0.3); border-radius: 50%; width: 38px; height: 38px; display: flex; align-items: center; justify-content: center; color: #fff; transition: all 0.2s; cursor: pointer; }
.notification-btn:hover { background: rgba(255, 255, 255, 0.25); }
.notification-badge { position: absolute; top: -2px; right: -2px; background: #ef4444; color: white; font-size: 0.6rem; font-weight: bold; width: 16px; height: 16px; border-radius: 50%; display: flex; align-items: center; justify-content: center; }

/* Date display integrated into header */
.date-pill { display: flex; align-items: center; gap: 8px; font-size: 0.85rem; color: #fff; font-weight: 500; border-right: 1px solid rgba(255, 255, 255, 0.3); padding-right: 20px; }
.date-pill i { color: rgba(255, 255, 255, 0.8); }

.user-profile { display: flex; align-items: center; gap: 10px; cursor: pointer; }
.user-avatar { width: 38px; height: 38px; background: rgba(255, 255, 255, 0.15); border: 1px solid rgba(255, 255, 255, 0.3); border-radius: 50%; overflow: hidden; display: flex; align-items: center; justify-content: center; color: #fff; font-size: 1.2rem; }
.user-info { display: flex; flex-direction: column; }
.user-name { font-size: 0.9rem; font-weight: 600; color: #fff; line-height: 1.2; }
.user-role { font-size: 0.75rem; color: rgba(255, 255, 255, 0.8); }
</style>

<div class="dashboard-header">
  <div class="header-title">
    <h2><?php echo isset($page_title) ? htmlspecialchars($page_title) : 'Company Dashboard'; ?></h2>
    <p><?php echo isset($page_subtitle) ? htmlspecialchars($page_subtitle) : 'Manage and monitor all company inventories from one place.'; ?></p>
  </div>
  <div class="header-actions">
    <div class="search-bar">
      <i class="fas fa-search"></i>
      <input type="text" id="searchInput" placeholder="Search...">
    </div>
    <div class="notification-btn">
      <i class="far fa-bell"></i>
      <?php if (isset($pending_requests_count) && $pending_requests_count > 0): ?>
      <div class="notification-badge"><?= $pending_requests_count ?></div>
      <?php endif; ?>
    </div>
    <div class="date-pill">
      <i class="far fa-calendar-alt"></i>
      <span id="liveDateTime"><?php echo date('l, d M Y h:i:s A'); ?></span>
    </div>
    <div class="user-profile">
      <div class="user-avatar"><i class="fas fa-user"></i></div>
      <div class="user-info">
        <span class="user-name"><?= htmlspecialchars($current_user_name ?? "User") ?></span>
        <span class="user-role"><?= htmlspecialchars($current_user_role ?? "Employee") ?></span>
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
        hours = hours ? hours : 12; // the hour '0' should be '12'
        const strHours = String(hours).padStart(2, '0');
        
        liveDateTime.textContent = `${dayName}, ${dayNum} ${monthName} ${year} ${strHours}:${minutes}:${seconds} ${ampm}`;
      }, 1000);
    }
});
</script>
