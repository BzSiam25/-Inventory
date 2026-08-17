<?php
// sidebar.php
?>
<style>
@import url('https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800;900&display=swap');
body {
    margin: 0 !important;
    font-family: 'Inter', system-ui, sans-serif !important;
    font-size: 14px !important;
    -webkit-font-smoothing: antialiased;
}
.sidebar-column { 
    background: #0F172A; 
    box-shadow: 2px 0 15px rgba(0,0,0,0.08); 
    height: 100vh; 
    position: sticky !important; 
    top: 0; 
    overflow-y: auto; 
    overflow-x: hidden; 
    z-index: 1000; 
    padding-top: 0; 
    -ms-overflow-style: none; 
    scrollbar-width: none;
}
.sidebar-column::-webkit-scrollbar { display: none; }
.sidebar-column .nav-link { 
    color: rgba(255, 255, 255, 0.6); 
    padding: 9px 14px !important; 
    margin: 2px 10px !important; 
    font-weight: 500; 
    border-radius: 8px; 
    white-space: nowrap !important; 
    transition: all 0.2s ease; 
    display: flex; 
    align-items: center; 
    text-decoration: none; 
    font-size: 13px !important;
}
.sidebar-column .nav-link:hover { background: rgba(255, 255, 255, 0.06); color: #ffffff; }
.sidebar-column .nav-link.active { background: rgba(37, 99, 235, 0.15); color: #60A5FA; }
.sidebar-column .nav-link i { 
    width: 22px !important; 
    text-align: center; 
    margin-right: 10px; 
    font-size: 14px !important; 
    color: rgba(255, 255, 255, 0.5);
}
.sidebar-column .nav-link.active i { color: #60A5FA; }
.sidebar-column .nav-item .collapse .nav-link { 
    padding: 7px 14px 7px 36px !important; 
    margin: 1px 10px !important; 
    font-size: 12.5px !important; 
    font-weight: 500; 
    color: rgba(255, 255, 255, 0.5) !important; 
}
.sidebar-column .nav-item .collapse .nav-link.active { color: #60A5FA !important; background: rgba(37, 99, 235, 0.1); }
.sidebar-column .nav-link[aria-expanded="true"] .fa-chevron-down { transform: rotate(180deg); transition: transform 0.3s ease; }
.sidebar-column .nav-link .fa-chevron-down { transition: transform 0.3s ease; }
.sidebar-column .btn-danger { 
    margin: 10px 10px; 
    width: calc(100% - 20px); 
    font-weight: 600; 
    padding: 8px 14px !important; 
    border-radius: 8px !important; 
    font-size: 13px !important; 
    text-transform: none !important; 
    letter-spacing: normal !important; 
    background: rgba(220, 38, 38, 0.15) !important; 
    color: #F87171 !important; 
    border: 1px solid rgba(220, 38, 38, 0.2) !important; 
    transition: all 0.2s ease !important; 
    display: flex; 
    align-items: center; 
    text-decoration: none; 
}
.sidebar-column .btn-danger i { width: 22px !important; text-align: center; margin-right: 10px; font-size: 13px !important; }
.sidebar-column .btn-danger:hover { background: rgba(220, 38, 38, 0.3) !important; color: #FCA5A5 !important; border-color: rgba(220, 38, 38, 0.4) !important; transform: none !important; box-shadow: none !important; }
.sidebar-logo-container { position: sticky; top: 0; z-index: 20; margin: 0 0 12px; text-align: center; padding: 0 0 12px; border-bottom: 1px solid rgba(255, 255, 255, 0.06); background: #0F172A; left: 0; right: 0; box-shadow: 0 1px 6px rgba(0,0,0,0.35); }
.sidebar-logo-container img { max-width: 130px; padding: 4px 0 0; display: inline-block; }

/* Sidebar Collapse Toggle Styles */
.global-sidebar-toggle {
    position: fixed;
    top: 15px;
    left: 235px;
    z-index: 1050;
    background: #1e293b;
    color: #f8fafc;
    border: 1px solid #334155;
    border-radius: 8px;
    width: 38px;
    height: 38px;
    display: flex;
    align-items: center;
    justify-content: center;
    cursor: pointer;
    box-shadow: 0 4px 12px rgba(0, 0, 0, 0.15);
    transition: all 0.3s ease;
}
.global-sidebar-toggle:hover {
    background: #334155;
    color: #ffffff;
}
body.sidebar-collapsed .global-sidebar-toggle {
    left: 15px !important;
}
body.sidebar-collapsed .sidebar-column {
    display: none !important;
}
body.sidebar-collapsed div.col-md-9,
body.sidebar-collapsed div.col-lg-10 {
    width: 100% !important;
    max-width: 100% !important;
    flex: 0 0 100% !important;
}
.sidebar-column, .global-sidebar-toggle, div.col-md-9, div.col-lg-10 {
    transition: all 0.3s ease;
}
</style>
<div class="col-md-3 col-lg-2 sidebar-column d-flex flex-column">
<div class="sidebar-logo-container">
<img src="img/logo.png" alt="Purbani Logo">
</div>
<ul class="nav flex-column mb-auto">
<?php $currentPage = basename($_SERVER['PHP_SELF']); ?>
<li class="nav-item"><a href="dashboard.php" class="nav-link <?= $currentPage == 'dashboard.php' ? 'active' : '' ?>"><i class="fas fa-home"></i> <span>Dashboard</span></a></li>
<li class="nav-item"><a href="upload.php" class="nav-link <?= $currentPage == 'upload.php' ? 'active' : '' ?>"><i class="fas fa-upload"></i> <span>Upload</span></a></li>
<li class="nav-item"><a href="recyclebin.php" class="nav-link <?= $currentPage == 'recyclebin.php' ? 'active' : '' ?>"><i class="fas fa-trash-restore"></i> <span>Recycle Item</span></a></li>
<li class="nav-item"><a href="all_table_data.php" class="nav-link <?= $currentPage == 'all_table_data.php' ? 'active' : '' ?>"><i class="fas fa-table"></i> <span>ALL Table Data</span></a></li>
<li class="nav-item"><a href="transfer_center.php" class="nav-link <?= $currentPage == 'transfer_center.php' ? 'active' : '' ?>"><i class="fas fa-exchange-alt"></i> <span>Transfer Center</span></a></li>
<li class="nav-item"><a href="transfer_history.php" class="nav-link <?= $currentPage == 'transfer_history.php' ? 'active' : '' ?>"><i class="fas fa-history"></i> <span>Transfer History</span></a></li>

<li class="nav-item">
<?php
$trackingPages = ['stock_in.php', 'stock_out.php', 'product_list.php'];
$isTrackingActive = in_array($currentPage, $trackingPages);
?>
<a class="nav-link sidebar-collapse-toggle <?= $isTrackingActive ? 'active' : '' ?>" href="#trackingMenu" role="button" aria-expanded="<?= $isTrackingActive ? 'true' : 'false' ?>">
<i class="fas fa-boxes"></i> <span>Product Tracking</span>
<i class="fas fa-chevron-down ms-auto" style="font-size: 12px; transition: transform 0.3s ease;"></i>
</a>
<div class="collapse <?= $isTrackingActive ? 'show' : '' ?>" id="trackingMenu">
<ul class="nav flex-column">
<li class="nav-item"><a href="stock_in.php" class="nav-link <?= $currentPage == 'stock_in.php' ? 'active' : '' ?>" style="padding-left: 35px !important; font-size: 13.5px !important;"><i class="fas fa-box-open"></i> <span>Stock In</span></a></li>
<li class="nav-item"><a href="stock_out.php" class="nav-link <?= $currentPage == 'stock_out.php' ? 'active' : '' ?>" style="padding-left: 35px !important; font-size: 13.5px !important;"><i class="fas fa-box"></i> <span>Stock Out</span></a></li>
<li class="nav-item"><a href="product_list.php" class="nav-link <?= $currentPage == 'product_list.php' ? 'active' : '' ?>" style="padding-left: 35px !important; font-size: 13.5px !important;"><i class="fas fa-list-ul"></i> <span>Product List</span></a></li>
</ul>
</div>
</li>

<li class="nav-item">
<?php
$requisitionPages = ['product_requisition.php', 'email_requisition.php', 'requisition_history.php'];
$isRequisitionActive = in_array($currentPage, $requisitionPages);
?>
<a class="nav-link sidebar-collapse-toggle <?= $isRequisitionActive ? 'active' : '' ?>" href="#requisitionMenu" role="button" aria-expanded="<?= $isRequisitionActive ? 'true' : 'false' ?>">
<i class="fas fa-clipboard-list"></i> <span>Requisition</span>
<i class="fas fa-chevron-down ms-auto" style="font-size: 12px; transition: transform 0.3s ease;"></i>
</a>
<div class="collapse <?= $isRequisitionActive ? 'show' : '' ?>" id="requisitionMenu">
<ul class="nav flex-column">
<li class="nav-item"><a href="product_requisition.php" class="nav-link <?= $currentPage == 'product_requisition.php' ? 'active' : '' ?>" style="padding-left: 35px !important; font-size: 13.5px !important;"><i class="fas fa-laptop"></i> <span>Product Requisition</span></a></li>
<li class="nav-item"><a href="email_requisition.php" class="nav-link <?= $currentPage == 'email_requisition.php' ? 'active' : '' ?>" style="padding-left: 35px !important; font-size: 13.5px !important;"><i class="fas fa-envelope-open-text"></i> <span>Email Requisition</span></a></li>
<li class="nav-item"><a href="requisition_history.php" class="nav-link <?= $currentPage == 'requisition_history.php' ? 'active' : '' ?>" style="padding-left: 35px !important; font-size: 13.5px !important;"><i class="fas fa-history"></i> <span>Requisition History</span></a></li>
</ul>
</div>
</li>

<li class="nav-item"><a href="email_info.php" class="nav-link <?= $currentPage == 'email_info.php' ? 'active' : '' ?>"><i class="fas fa-envelope"></i> <span>Email Info</span></a></li>
<li class="nav-item"><a href="system_info.php" class="nav-link <?= $currentPage == 'system_info.php' ? 'active' : '' ?>"><i class="fas fa-desktop"></i> <span>System Info</span></a></li>
<li class="nav-item"><a href="resign.php" class="nav-link <?= $currentPage == 'resign.php' ? 'active' : '' ?>"><i class="fas fa-user-times"></i> <span>IT Clearance</span></a></li>
<li class="nav-item"><a href="user_history.php" class="nav-link <?= $currentPage == 'user_history.php' ? 'active' : '' ?>"><i class="fas fa-history"></i> <span>User History</span></a></li>
<li class="nav-item"><a href="manage_employees.php" class="nav-link <?= $currentPage == 'manage_employees.php' ? 'active' : '' ?>"><i class="fas fa-users-cog"></i> <span>Manage Employees</span></a></li>
<li class="nav-item"><a href="manage_categories.php" class="nav-link <?= $currentPage == 'manage_categories.php' ? 'active' : '' ?>"><i class="fas fa-tags"></i> <span>Manage Categories</span></a></li>
</ul>
<a href="logout.php" class="btn btn-danger mt-auto" style="font-size: 14px; padding: 10px; margin: 10px 15px; font-weight: bold; border-radius: 8px;"><i class="fas fa-sign-out-alt"></i> Logout</a>
</div>
<?php include 'toast.php'; ?>
<script>
document.addEventListener('DOMContentLoaded', function() {
    var collapseToggles = document.querySelectorAll('.sidebar-column .sidebar-collapse-toggle');
    collapseToggles.forEach(function(toggleEl) {
        toggleEl.addEventListener('click', function(e) {
            e.preventDefault();
            var targetId = this.getAttribute('href') || this.getAttribute('data-bs-target');
            if (targetId) {
                var targetEl = document.querySelector(targetId);
                if (targetEl) {
                    var isShown = targetEl.classList.contains('show');
                    if (isShown) {
                        targetEl.classList.remove('show');
                        this.setAttribute('aria-expanded', 'false');
                    } else {
                        targetEl.classList.add('show');
                        this.setAttribute('aria-expanded', 'true');
                    }
                }
            }
        });
    });

    var mainToggle = document.querySelector('.global-sidebar-toggle');
    if (mainToggle) {
        mainToggle.addEventListener('click', function() {
            document.body.classList.toggle('sidebar-collapsed');
        });
    }
});
</script>
