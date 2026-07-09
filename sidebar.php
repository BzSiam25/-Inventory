<?php
// sidebar.php
?>
<style>
@import url('https://fonts.googleapis.com/css2?family=Outfit:wght@300;400;500;600;700&display=swap');
body {
    font-family: 'Outfit', sans-serif !important;
    font-size: 14px !important;
    -webkit-font-smoothing: antialiased;
}
.sidebar-column { background-color: #ffffff; box-shadow: 2px 0 15px rgba(0,0,0,0.05); height: 100vh; position: sticky !important; top: 0; overflow-y: auto; overflow-x: hidden; z-index: 1000; padding-top: 20px; -ms-overflow-style: none; scrollbar-width: none;}
.sidebar-column::-webkit-scrollbar { display: none; }
.sidebar-column .nav-link { color: #0f172a; padding: 10px 15px !important; margin: 4px 15px !important; font-weight: 600; border-radius: 8px; white-space: nowrap !important; transition: all 0.3s ease; display: flex; align-items: center; text-decoration: none; font-size: 14px !important;}
.sidebar-column .nav-link:hover, .sidebar-column .nav-link.active { background: rgba(15, 23, 42, 0.1); color: #2563eb; }
.sidebar-column .nav-link i { width: 24px !important; text-align: center; margin-right: 8px; font-size: 15px !important;}
.sidebar-column .nav-item .collapse .nav-link { padding: 8px 15px 8px 35px !important; margin: 2px 15px !important; font-size: 13px !important; font-weight: 500; }
.sidebar-column .nav-link[aria-expanded="true"] .fa-chevron-down { transform: rotate(180deg); transition: transform 0.3s ease; }
.sidebar-column .nav-link .fa-chevron-down { transition: transform 0.3s ease; }
.sidebar-column .btn-danger { margin: 10px 15px; width: calc(100% - 30px); font-weight: 600; padding: 8px 15px !important; border-radius: 6px !important; font-size: 13.5px !important; text-transform: none !important; letter-spacing: normal !important; background: linear-gradient(135deg, #ef4444, #dc2626) !important; color: white !important; border: none !important; transition: all 0.3s ease !important; display: flex; align-items: center; text-decoration: none; }
.sidebar-column .btn-danger i { width: 24px !important; text-align: center; margin-right: 8px; font-size: 14px !important; }
.sidebar-column .btn-danger:hover { background: linear-gradient(135deg, #dc2626, #b91c1c) !important; transform: translateX(5px) !important; box-shadow: 0 4px 10px rgba(239, 68, 68, 0.3) !important; color: white !important; }
.sidebar-logo-container { text-align: center; margin-bottom: 20px; }
.sidebar-logo-container img { max-width: 140px; padding-top: 10px; }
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

<li class="nav-item">
<?php
$trackingPages = ['stock_in.php', 'stock_out.php', 'product_list.php'];
$isTrackingActive = in_array($currentPage, $trackingPages);
?>
<a class="nav-link <?= $isTrackingActive ? 'active' : '' ?>" data-bs-toggle="collapse" href="#trackingMenu" role="button" aria-expanded="<?= $isTrackingActive ? 'true' : 'false' ?>">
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
$requisitionPages = ['product_requisition.php', 'email_requisition.php'];
$isRequisitionActive = in_array($currentPage, $requisitionPages);
?>
<a class="nav-link <?= $isRequisitionActive ? 'active' : '' ?>" data-bs-toggle="collapse" href="#requisitionMenu" role="button" aria-expanded="<?= $isRequisitionActive ? 'true' : 'false' ?>">
<i class="fas fa-clipboard-list"></i> <span>Requisition</span>
<i class="fas fa-chevron-down ms-auto" style="font-size: 12px; transition: transform 0.3s ease;"></i>
</a>
<div class="collapse <?= $isRequisitionActive ? 'show' : '' ?>" id="requisitionMenu">
<ul class="nav flex-column">
<li class="nav-item"><a href="product_requisition.php" class="nav-link <?= $currentPage == 'product_requisition.php' ? 'active' : '' ?>" style="padding-left: 35px !important; font-size: 13.5px !important;"><i class="fas fa-laptop"></i> <span>Product Requisition</span></a></li>
<li class="nav-item"><a href="email_requisition.php" class="nav-link <?= $currentPage == 'email_requisition.php' ? 'active' : '' ?>" style="padding-left: 35px !important; font-size: 13.5px !important;"><i class="fas fa-envelope-open-text"></i> <span>Email Requisition</span></a></li>
</ul>
</div>
</li>

<li class="nav-item"><a href="email_info.php" class="nav-link <?= $currentPage == 'email_info.php' ? 'active' : '' ?>"><i class="fas fa-envelope"></i> <span>Email Info</span></a></li>
<li class="nav-item"><a href="system_info.php" class="nav-link <?= $currentPage == 'system_info.php' ? 'active' : '' ?>"><i class="fas fa-desktop"></i> <span>System Info</span></a></li>
<li class="nav-item"><a href="resign.php" class="nav-link <?= $currentPage == 'resign.php' ? 'active' : '' ?>"><i class="fas fa-user-times"></i> <span>IT Clearance</span></a></li>
<li class="nav-item"><a href="user_history.php" class="nav-link <?= $currentPage == 'user_history.php' ? 'active' : '' ?>"><i class="fas fa-history"></i> <span>User History</span></a></li>
<li class="nav-item"><a href="manage_employees.php" class="nav-link <?= $currentPage == 'manage_employees.php' ? 'active' : '' ?>"><i class="fas fa-users-cog"></i> <span>Manage Employees</span></a></li>
</ul>
<a href="logout.php" class="btn btn-danger mt-auto" style="font-size: 14px; padding: 10px; margin: 10px 15px; font-weight: bold; border-radius: 8px;"><i class="fas fa-sign-out-alt"></i> Logout</a>
</div>
