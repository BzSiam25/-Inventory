<?php
// sidebar.php
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}
if (!isset($pdo)) {
    require_once 'config.php';
}

$is_super_admin = is_super_admin();
$is_admin = $is_super_admin || is_company_admin();

$sidebar_due_count = 0;
if (isset($pdo)) {
    try {
        if (!function_exists('get_system_due_metrics')) {
            require_once __DIR__ . '/requisition_receiving_helper.php';
        }
        $side_is_super = function_exists('is_super_admin') ? is_super_admin() : (!empty($_SESSION['role']) && $_SESSION['role'] === 'super_admin');
        $side_company = function_exists('get_user_company') ? get_user_company() : (!empty($_SESSION['factory_name']) ? $_SESSION['factory_name'] : '');
        $m_side = get_system_due_metrics($pdo, $side_is_super ? null : $side_company);
        $sidebar_due_count = $m_side['total_due_items'] ?? 0;
    } catch (Exception $e) {}
}
require_once __DIR__ . '/partials/select_menu.php';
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
    scrollbar-width: thin;
    scrollbar-color: rgba(255, 255, 255, 0.2) #0F172A;
}
.sidebar-column::-webkit-scrollbar { 
    width: 5px; 
    display: block; 
}
.sidebar-column::-webkit-scrollbar-track { 
    background: #0F172A; 
}
.sidebar-column::-webkit-scrollbar-thumb { 
    background: rgba(255, 255, 255, 0.2); 
    border-radius: 4px; 
}
.sidebar-column::-webkit-scrollbar-thumb:hover { 
    background: rgba(255, 255, 255, 0.35); 
}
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
.sidebar-column #transferMenu > .nav > .nav-item > .nav-link {
    padding-inline-start: 35px !important;
    font-size: 13.5px !important;
}
.sidebar-column #stockInSubMenu > .nav > .nav-item > .nav-link {
    padding-inline-start: 52px !important;
}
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
.sidebar-logo-container { position: sticky; top: 0; z-index: 20; margin: 0 0 12px; text-align: center; padding: 12px 14px; border-bottom: 1px solid rgba(255, 255, 255, 0.06); background: #0F172A; left: 0; right: 0; box-shadow: 0 1px 6px rgba(0,0,0,0.35); display: flex; align-items: center; justify-content: space-between; }
.sidebar-logo-container img { max-width: 130px; display: inline-block; }

/* Mobile Off-Canvas Drawer & Global Touch/Table/Modal Responsiveness */
.sidebar-backdrop {
    position: fixed;
    top: 0;
    left: 0;
    right: 0;
    bottom: 0;
    background: rgba(0, 0, 0, 0.5);
    backdrop-filter: blur(4px);
    -webkit-backdrop-filter: blur(4px);
    z-index: 1040;
    opacity: 0;
    pointer-events: none;
    transition: opacity 0.3s ease;
}
.sidebar-backdrop.show-mobile,
.sidebar-backdrop.show {
    opacity: 1;
    pointer-events: auto;
}

@media (max-width: 768px) {
    .sidebar-column {
        position: fixed !important;
        top: 0;
        left: 0 !important;
        width: 280px !important;
        height: 100vh !important;
        transform: translateX(-100%) !important;
        transition: transform 0.3s cubic-bezier(0.4, 0, 0.2, 1) !important;
        z-index: 1050 !important;
        box-shadow: 4px 0 25px rgba(0,0,0,0.35);
    }
    .sidebar-column.show-mobile,
    .sidebar-column.show {
        transform: translateX(0) !important;
    }

    /* Reset main content container so page content renders immediately at top on mobile */
    .col-md-9, .col-lg-10, .main-content, .content-wrapper, .main-content-req, .pw {
        margin-left: 0 !important;
        width: 100% !important;
        max-width: 100% !important;
        flex: 0 0 100% !important;
        padding: 15px !important;
        position: relative !important;
    }

    /* Touch target optimizations for mobile controls */
    .form-control, .form-select, .btn, .action-btn {
        min-height: 44px;
    }
    .btn-sm, .form-control-sm, .form-select-sm {
        min-height: 38px;
    }
    /* Global Mobile Table Wrapper Overflow */
    .table-responsive {
        width: 100%;
        overflow-x: auto !important;
        -webkit-overflow-scrolling: touch;
    }
    /* Global Mobile Modal Scaling */
    .modal-dialog {
        max-width: 95vw !important;
        margin: 10px auto !important;
    }
    .modal-content {
        max-height: 90vh !important;
        overflow-y: auto !important;
    }
}

/* Compact, readable navigation on every page, including narrow desktop sidebars. */
#mainSidebar{font-family:Inter,-apple-system,BlinkMacSystemFont,"Segoe UI",sans-serif;padding-left:0;padding-right:0;scrollbar-gutter:stable}
#mainSidebar>.sidebar-logo-container{padding:20px 18px;margin-bottom:9px;min-height:94px;justify-content:center;box-shadow:none;border-bottom:1px solid #ffffff0d}
#mainSidebar>.sidebar-logo-container img{max-width:120px;width:100%;height:auto}
#mainSidebar>.nav{padding:0 0 10px;width:100%;min-width:0}
#mainSidebar .nav-item{min-width:0;width:100%}
#mainSidebar .nav-link{gap:9px;padding:9px 11px!important;margin:2px 8px!important;min-height:37px;border-radius:7px;font-size:12px!important;line-height:1.45;white-space:normal!important;color:#bcc9dc!important;border:1px solid transparent;transition:background .16s,color .16s,border-color .16s;min-width:0}
#mainSidebar .nav-link>span{flex:1;min-width:0;white-space:normal!important;overflow-wrap:break-word}
#mainSidebar .nav-link>i{flex:0 0 16px;width:16px!important;margin:0;font-size:13px!important;color:#8fa6c6}
#mainSidebar .nav-link>.fa-chevron-down{flex:0 0 12px;width:12px!important;font-size:10px!important;margin-left:auto!important;color:#91a7c5}
#mainSidebar .nav-link:hover{color:#fff!important;background:#ffffff0a;border-color:#ffffff08}
#mainSidebar .nav-link.active{color:#fff!important;background:#1c365d;border-color:#315481;box-shadow:inset 3px 0 #5799ff}
#mainSidebar .nav-link.active>i{color:#80b3ff!important}
#mainSidebar .sidebar-collapse-toggle[aria-expanded="true"]:not(.active){background:#17253d;color:#e5edfa!important}
#mainSidebar .sidebar-collapse-toggle[aria-expanded="true"]>.fa-chevron-down{transform:rotate(180deg)}
#mainSidebar .sidebar-collapse-toggle>.fa-chevron-down{transition:transform .16s ease}
#mainSidebar .collapse>.nav{margin:4px 10px 7px 25px;padding:0 0 0 7px;border-left:1px solid #30445f;max-width:calc(100% - 35px)}
#mainSidebar .collapse .collapse>.nav{margin:2px 0 4px 14px;padding:0 0 0 7px;border-left:1px solid #3c5476;max-width:calc(100% - 14px)}
#mainSidebar .nav-item .collapse .nav-link{margin:2px 0!important;padding:7px 8px!important;font-size:11.5px!important;min-height:33px;color:#a9bdd8!important;gap:8px}
#mainSidebar .nav-item .collapse .collapse .nav-link{padding:5px 7px!important;font-size:11px!important;min-height:29px}
#mainSidebar .nav-item .collapse .nav-link>i{flex-basis:14px;width:14px!important;font-size:11px!important;color:#7e9abd}
#mainSidebar .nav-item .collapse .nav-link.active{background:#1d3557!important;color:#fff!important;border-color:#2c4c77;box-shadow:inset 2px 0 #5799ff}
#mainSidebar .btn-danger{margin:8px!important;width:calc(100% - 16px);font-size:12px!important;padding:9px 12px!important;background:#401e2b!important;border-color:#673044!important;color:#ffadb6!important}
#mainSidebar .nav-link:focus-visible,#mainSidebar .btn-danger:focus-visible{outline:2px solid #80b3ff;outline-offset:1px}
@media(max-width:768px){#mainSidebar .nav-link{min-height:40px}#mainSidebar>.sidebar-logo-container{justify-content:space-between;padding:17px 20px;min-height:82px}}
@media(prefers-reduced-motion:reduce){#mainSidebar .nav-link,#mainSidebar .sidebar-collapse-toggle>.fa-chevron-down{transition:none!important}}
/* Compact desktop navigation, with matching content width. */
@media(min-width:769px){
 :root{--inventory-sidebar-visible-width:var(--inventory-sidebar-width,205px)}
 html.inventory-menu-compact{--inventory-sidebar-visible-width:60px}
 #mainSidebar{width:var(--inventory-sidebar-visible-width)!important;max-width:var(--inventory-sidebar-visible-width);flex:0 0 var(--inventory-sidebar-visible-width)!important}
 #mainSidebar~.col-md-9,#mainSidebar~.col-lg-10{width:calc(100% - var(--inventory-sidebar-visible-width));max-width:calc(100% - var(--inventory-sidebar-visible-width));flex:1 1 0;min-width:0}
 #mainSidebar>.sidebar-logo-container{min-height:70px;padding:14px;margin-bottom:5px}
 #mainSidebar>.sidebar-logo-container img{max-width:105px}
 #mainSidebar .nav-link{padding:6px 9px!important;min-height:33px;font-size:12px!important;margin:1px 6px!important;gap:7px}
 #mainSidebar .nav-item .collapse .nav-link{padding:5px 6px!important;min-height:30px;font-size:11.5px!important}
 #mainSidebar .collapse>.nav{margin:2px 7px 4px 19px;max-width:calc(100% - 26px)}
 #mainSidebar .btn-danger{padding:6px 10px!important;font-size:12px!important}
}
.inventory-menu-toggle{display:none;flex:0 0 34px;width:34px;height:34px;place-items:center;border:1px solid #425674;border-radius:6px;background:#17263e;color:#e9f2ff}
.inventory-menu-toggle span{display:block;width:15px;height:2px;border-radius:2px;background:currentColor;box-shadow:0 -5px currentColor,0 5px currentColor}
.inventory-menu-toggle:focus-visible{outline:2px solid #80b3ff;outline-offset:2px}
@media(min-width:769px){
 .inventory-menu-toggle:not(.inventory-menu-mobile){display:grid}
 #mainSidebar>.sidebar-logo-container{gap:8px}
 html.inventory-menu-compact #mainSidebar>.sidebar-logo-container{padding:12px 0}
 html.inventory-menu-compact #mainSidebar>.sidebar-logo-container>a,
 html.inventory-menu-compact #mainSidebar .nav-link>span,
 html.inventory-menu-compact #mainSidebar .nav-link>.fa-chevron-down,
 html.inventory-menu-compact #mainSidebar .collapse,
 html.inventory-menu-compact .inventory-sidebar-resizer{display:none!important}
 html.inventory-menu-compact #mainSidebar .nav-link{justify-content:center;padding-inline:4px!important}
 html.inventory-menu-compact #mainSidebar .btn-danger{padding:6px!important;font-size:0!important}
 html.inventory-menu-compact #mainSidebar .btn-danger i{margin:0!important}
}
@media(max-width:768px){
 .inventory-menu-mobile[data-fallback-visible]{display:grid;position:fixed;right:12px;bottom:12px;z-index:1035}
}
@media print{.inventory-menu-toggle{display:none!important}}
</style>
<div class="sidebar-backdrop" id="sidebarBackdrop"></div>
<button type="button" class="inventory-menu-toggle inventory-menu-mobile mobile-sidebar-toggle" aria-label="Open navigation" aria-controls="mainSidebar"><span aria-hidden="true"></span></button>
<div class="col-md-3 col-lg-2 sidebar-column d-flex flex-column" id="mainSidebar">
<script>
// Instant scroll restoration before DOM rendering to prevent visual jump
(function() {
    var savedPos = sessionStorage.getItem('sidebar_scroll_pos');
    if (savedPos !== null) {
        var sidebar = document.getElementById('mainSidebar');
        if (sidebar) {
            sidebar.scrollTop = parseInt(savedPos, 10);
        }
    }
})();
</script>
<div class="sidebar-logo-container">
<button type="button" class="inventory-menu-toggle" id="inventoryDesktopMenuToggle" aria-label="Collapse navigation" aria-controls="mainSidebar" aria-expanded="true"><span aria-hidden="true"></span></button>
<a href="index.php" title="Go to Landing Homepage"><img src="img/logo.png" alt="Purbani Logo"></a>
<button type="button" class="btn-close btn-close-white d-md-none ms-auto me-1" id="closeSidebarBtn" aria-label="Close menu"></button>
</div>
<?php
$currentPage = basename($_SERVER['PHP_SELF']);
$filterSidebarLinks = static function (string $links) use ($pdo): string {
    static $allowedModules = [];
    return preg_replace_callback('~<li class="nav-item"><a href="([^"?]+)(?:[^"]*)"[\s\S]*?</a></li>~', static function ($match) use ($pdo, &$allowedModules) {
        $modules = inventory_route_modules(basename($match[1]));
        foreach ($modules as $module) {
            if ($allowedModules[$module] ??= inventory_can_module($pdo, $module)) {
                return $match[0];
            }
        }
        return $modules ? '' : $match[0];
    }, $links);
};
$renderSidebarSection = static function (string $id, string $label, string $icon, string $links) use ($filterSidebarLinks): void {
    $links = $filterSidebarLinks($links);
    if (trim($links) === '') {
        return;
    }
    $active = (bool)preg_match('/class="nav-link\s+active"/', $links);
    ?>
    <li class="nav-item">
        <a class="nav-link sidebar-collapse-toggle <?= $active ? 'active' : '' ?>" href="#<?= $id ?>" role="button" aria-controls="<?= $id ?>" aria-expanded="<?= $active ? 'true' : 'false' ?>">
            <i class="fas <?= $icon ?>" aria-hidden="true"></i><span><?= $label ?></span><i class="fas fa-chevron-down" aria-hidden="true"></i>
        </a>
        <div class="collapse <?= $active ? 'show' : '' ?>" id="<?= $id ?>">
            <ul class="nav flex-column"><?= $links ?></ul>
        </div>
    </li>
    <?php
};
ob_start();
?>
<ul class="nav flex-column mb-auto">
<?php $showAnalytics = inventory_can_module($pdo, 'company_stock_report');
$directoryActive = $currentPage === 'dashboard.php' && (!$showAnalytics || ($_GET['view'] ?? '') === 'companies');
if ($showAnalytics): ?>
<li class="nav-item"><a href="dashboard.php" class="nav-link <?= !$directoryActive && in_array($currentPage, ['dashboard.php','inventory_analytics.php'], true) ? 'active' : '' ?>"><i class="fas fa-home"></i> <span>Dashboard</span></a></li>
<?php endif; ?>
<li class="nav-item"><a href="dashboard.php?view=companies" class="nav-link <?= $directoryActive ? 'active' : '' ?>"><i class="fas fa-building"></i> <span>Company Directory</span></a></li>
<?php if ($showAnalytics): ?>
<li class="nav-item"><a href="universal_report.php" class="nav-link <?= $currentPage === 'universal_report.php' ? 'active' : '' ?>"><i class="fas fa-chart-column"></i> <span>Report Center</span></a></li>
<?php endif; ?>
<?php ob_start(); ?>
<li class="nav-item"><a href="upload.php" class="nav-link <?= $currentPage == 'upload.php' ? 'active' : '' ?>"><i class="fas fa-upload"></i> <span>Upload</span></a></li>
<li class="nav-item"><a href="all_table_data.php" class="nav-link <?= $currentPage == 'all_table_data.php' ? 'active' : '' ?>"><i class="fas fa-table"></i> <span>ALL Table Data</span></a></li>
<li class="nav-item"><a href="recyclebin.php" class="nav-link <?= $currentPage == 'recyclebin.php' ? 'active' : '' ?>"><i class="fas fa-trash-restore"></i> <span>Recycle Item</span></a></li>
<?php if (!$is_super_admin): ?>
<?php if (inventory_can_module($pdo, 'assets')): ?>
<li class="nav-item"><a href="asset_serial_columns.php?view=mine" class="nav-link <?= $currentPage === 'asset_serial_columns.php' && ($_GET['view'] ?? '') === 'mine' ? 'active' : '' ?>"><i class="fas fa-columns"></i> <span>My Column Requests</span></a></li>
<?php endif; ?>
<?php require_once __DIR__ . '/asset_draft_columns_helper.php'; ?>
<?php if (asset_draft_columns_installed($pdo)): ?>
<li class="nav-item"><a href="asset_draft_columns.php?view=mine" class="nav-link <?= $currentPage === 'asset_draft_columns.php' ? 'active' : '' ?>"><i class="fas fa-file-pen"></i> <span>My Asset Drafts</span></a></li>
<?php endif; ?>
<?php endif; ?>
<?php $renderSidebarSection('inventoryDataMenu', 'Inventory Data', 'fa-database', ob_get_clean()); ?>
<?php
$navigation_companies=get_factory_names();
$navigation_company=is_super_admin()?trim((string)($_GET['company']??$short_code??$_SESSION['inventory_navigation_company']??'HO')):get_user_company();
if(!isset($navigation_companies[$navigation_company]))$navigation_company=is_super_admin()?'HO':get_user_company();
if(isset($navigation_companies[$navigation_company]))$_SESSION['inventory_navigation_company']=$navigation_company;
$isTransferMenuActive=in_array($currentPage,['transfer_center.php','internal_transfers.php','transfer_history.php'],true);
?>
<li class="nav-item">
<a class="nav-link sidebar-collapse-toggle <?= $isTransferMenuActive ? 'active' : '' ?>" href="#transferMenu" role="button" aria-controls="transferMenu" aria-expanded="<?= $isTransferMenuActive ? 'true' : 'false' ?>"><i class="fas fa-exchange-alt"></i><span>Transfer Center</span><i class="fas fa-chevron-down ms-auto" style="font-size:12px;transition:transform .3s ease;"></i></a>
<div class="collapse <?= $isTransferMenuActive ? 'show' : '' ?>" id="transferMenu"><ul class="nav flex-column">
<li class="nav-item"><a href="transfer_center.php" class="nav-link <?= $currentPage==='transfer_center.php'?'active':'' ?>"><i class="fas fa-building"></i><span>Office Transfer</span></a></li>
<li class="nav-item"><a href="internal_transfers.php?company=<?=urlencode($navigation_company)?>" class="nav-link <?= $currentPage==='internal_transfers.php'?'active':'' ?>"><i class="fas fa-people-arrows"></i><span>Internal Device Transfer</span></a></li>
<li class="nav-item"><a href="transfer_history.php" class="nav-link <?= $currentPage == 'transfer_history.php' ? 'active' : '' ?>"><i class="fas fa-history"></i><span>Transfer History</span></a></li>
</ul></div></li>


<li class="nav-item">
<?php
$stockInSubPages = ['main_stock_in.php', 'main_stock_product.php', 'stock_in.php', 'pending_details.php', 'stock_in_details.php', 'print_stock_in.php', 'old_stock_in.php', 'return_stock_in.php'];
$isStockInSubActive = in_array($currentPage, $stockInSubPages, true);
$trackingPages = array_merge(['product_journey.php', 'employee_devices.php', 'asset_upgrades.php', 'stock_out.php', 'purchase_history.php', 'warranty_tracker.php'], $stockInSubPages);
$isTrackingActive = in_array($currentPage, $trackingPages, true)
    || ($currentPage === 'inventory_operation_approvals.php' && !$is_super_admin && !is_company_admin());
$canAnyStockIn = inventory_can_module($pdo, 'main_stock') || inventory_can_module($pdo, 'stock_in') || inventory_can_module($pdo, 'returns');
?>
<a class="nav-link sidebar-collapse-toggle <?= $isTrackingActive ? 'active' : '' ?>" href="#trackingMenu" role="button" aria-controls="trackingMenu" aria-expanded="<?= $isTrackingActive ? 'true' : 'false' ?>">
<i class="fas fa-boxes"></i> <span>Product Tracking</span>
<i class="fas fa-chevron-down ms-auto" style="font-size: 12px; transition: transform 0.3s ease;"></i>
</a>
<div class="collapse <?= $isTrackingActive ? 'show' : '' ?>" id="trackingMenu">
<ul class="nav flex-column">
<li class="nav-item"><a href="product_journey.php" class="nav-link <?= $currentPage == 'product_journey.php' ? 'active' : '' ?>"><i class="fas fa-route text-info"></i> <span>Product History</span></a></li>
<?php if (inventory_can_module($pdo, 'employee_devices')): ?>
<li class="nav-item"><a href="employee_devices.php" class="nav-link <?= $currentPage === 'employee_devices.php' ? 'active' : '' ?>"><i class="fas fa-laptop"></i> <span>Employee Devices</span></a></li>
<?php endif; ?>
<?php if (inventory_can_module($pdo, 'asset_upgrades')): ?>
<li class="nav-item"><a href="asset_upgrades.php" class="nav-link <?= $currentPage === 'asset_upgrades.php' ? 'active' : '' ?>"><i class="fas fa-microchip"></i> <span>Asset Upgrades</span></a></li>
<?php endif; ?>
<?php if ($canAnyStockIn): ?>
<li class="nav-item">
<a class="nav-link sidebar-collapse-toggle <?= $isStockInSubActive ? 'active' : '' ?>" href="#stockInSubMenu" role="button" aria-controls="stockInSubMenu" aria-expanded="<?= $isStockInSubActive ? 'true' : 'false' ?>">
<i class="fas fa-warehouse"></i> <span>Stock In</span>
<i class="fas fa-chevron-down ms-auto" style="font-size: 10px; transition: transform 0.3s ease;"></i>
</a>
<div class="collapse <?= $isStockInSubActive ? 'show' : '' ?>" id="stockInSubMenu">
<ul class="nav flex-column">
<li class="nav-item"><a href="main_stock_in.php" class="nav-link <?= in_array($currentPage, ['main_stock_in.php', 'main_stock_product.php'], true) ? 'active' : '' ?>"><i class="fas fa-layer-group"></i> <span>View Main Stock In</span></a></li>
<li class="nav-item"><a href="stock_in.php" class="nav-link <?= in_array($currentPage, ['stock_in.php', 'pending_details.php', 'stock_in_details.php', 'print_stock_in.php'], true) ? 'active' : '' ?>"><i class="fas fa-box-open"></i> <span>New Stock In</span></a></li>
<li class="nav-item"><a href="old_stock_in.php?company=<?=urlencode($navigation_company)?>" class="nav-link <?= in_array($currentPage, ['return_stock_in.php', 'old_stock_in.php'], true) ? 'active' : '' ?>"><i class="fas fa-rotate-left"></i> <span>Old Stock In</span></a></li>
</ul>
</div>
</li>
<?php endif; ?>
<li class="nav-item"><a href="stock_out.php" class="nav-link <?= $currentPage == 'stock_out.php' ? 'active' : '' ?>"><i class="fas fa-box"></i> <span>Stock Out</span></a></li>
<li class="nav-item"><a href="purchase_history.php" class="nav-link <?= $currentPage == 'purchase_history.php' ? 'active' : '' ?>"><i class="fas fa-chart-pie"></i> <span>Purchase History</span></a></li>
<li class="nav-item"><a href="warranty_tracker.php" class="nav-link <?= $currentPage == 'warranty_tracker.php' ? 'active' : '' ?>"><i class="fas fa-shield-halved"></i> <span>Warranty Tracker</span></a></li>
<?php if (!$is_super_admin && !is_company_admin() && (inventory_can_module($pdo, 'transfers') || inventory_can_module($pdo, 'asset_upgrades') || inventory_can_module($pdo, 'returns'))): ?>
<li class="nav-item"><a href="inventory_operation_approvals.php" class="nav-link <?= $currentPage === 'inventory_operation_approvals.php' ? 'active' : '' ?>"><i class="fas fa-clipboard-list"></i><span>My Operation Requests</span></a></li>
<?php endif; ?>
</ul>
</div>
</li>

<li class="nav-item">
<?php
$requisitionPages = ['product_requisition.php', 'email_requisition.php', 'service_requisition.php', 'print_service_req.php', 'requisition_history.php', 'due_products.php'];
$isRequisitionActive = in_array($currentPage, $requisitionPages);
?>
<a class="nav-link sidebar-collapse-toggle <?= $isRequisitionActive ? 'active' : '' ?>" href="#requisitionMenu" role="button" aria-controls="requisitionMenu" aria-expanded="<?= $isRequisitionActive ? 'true' : 'false' ?>">
<i class="fas fa-clipboard-list"></i> <span>Requisition</span>
<i class="fas fa-chevron-down ms-auto" style="font-size: 12px; transition: transform 0.3s ease;"></i>
</a>
<div class="collapse <?= $isRequisitionActive ? 'show' : '' ?>" id="requisitionMenu">
<ul class="nav flex-column">
<li class="nav-item"><a href="product_requisition.php" class="nav-link <?= $currentPage == 'product_requisition.php' ? 'active' : '' ?>" style="padding-left: 35px !important; font-size: 13.5px !important;"><i class="fas fa-laptop"></i> <span>Product Requisition</span></a></li>
<li class="nav-item"><a href="email_requisition.php" class="nav-link <?= $currentPage == 'email_requisition.php' ? 'active' : '' ?>" style="padding-left: 35px !important; font-size: 13.5px !important;"><i class="fas fa-envelope-open-text"></i> <span>Email Requisition</span></a></li>
<li class="nav-item"><a href="service_requisition.php" class="nav-link <?= $currentPage == 'service_requisition.php' ? 'active' : '' ?>" style="padding-left: 35px !important; font-size: 13.5px !important;"><i class="fas fa-screwdriver-wrench"></i> <span>Service Requisition</span></a></li>
<li class="nav-item"><a href="requisition_history.php" class="nav-link <?= $currentPage == 'requisition_history.php' ? 'active' : '' ?>" style="padding-left: 35px !important; font-size: 13.5px !important;"><i class="fas fa-history"></i> <span>Requisition History</span></a></li>
<li class="nav-item"><a href="due_products.php" class="nav-link <?= $currentPage == 'due_products.php' ? 'active' : '' ?>" style="padding-left: 35px !important; font-size: 13.5px !important;"><i class="fas fa-clock text-danger"></i> <span>Requisition Due Items</span></a></li>
</ul>
</div>
</li>

<?php ob_start(); ?>
<?php if ($is_super_admin || $is_admin || inventory_can_module($pdo,'email') || inventory_can_module($pdo,'system')): ?>
<li class="nav-item"><a href="email_info.php?relock=1" class="nav-link <?= $currentPage == 'email_info.php' ? 'active' : '' ?>"><i class="fas fa-envelope"></i> <span>Email Info</span></a></li>
<li class="nav-item"><a href="system_info.php?relock=1" class="nav-link <?= $currentPage == 'system_info.php' ? 'active' : '' ?>"><i class="fas fa-desktop"></i> <span>System Info</span></a></li>
<?php endif; ?>
<li class="nav-item"><a href="resign.php" class="nav-link <?= $currentPage == 'resign.php' ? 'active' : '' ?>"><i class="fas fa-user-times"></i> <span>IT Clearance</span></a></li>
<li class="nav-item"><a href="repair_management.php" class="nav-link <?= $currentPage == 'repair_management.php' ? 'active' : '' ?>"><i class="fas fa-wrench"></i> <span>Repair & Maintenance</span></a></li>
<li class="nav-item"><a href="user_history.php" class="nav-link <?= $currentPage == 'user_history.php' ? 'active' : '' ?>"><i class="fas fa-history"></i> <span>Resigned User Info</span></a></li>
<?php $renderSidebarSection('itOperationsMenu', 'IT Operations', 'fa-screwdriver-wrench', ob_get_clean()); ?>

<?php ob_start(); ?>
<li class="nav-item"><a href="manage_employees.php" class="nav-link <?= $currentPage == 'manage_employees.php' ? 'active' : '' ?>"><i class="fas fa-users-cog"></i> <span>Manage Employees</span></a></li>
<?php if ($is_super_admin): ?>
<?php require_once __DIR__ . '/asset_assignment_approval_helper.php'; ?>
<li class="nav-item"><a href="asset_assignment_approvals.php" class="nav-link <?= $currentPage === 'asset_assignment_approvals.php' ? 'active' : '' ?>"><i class="fas fa-clipboard-check"></i><span>Asset Approvals <strong class="badge bg-primary" data-asset-approval-count><?= asset_approval_pending_count($pdo) ?></strong></span></a></li>
<li class="nav-item"><a href="asset_serial_columns.php?view=review" class="nav-link <?= in_array($currentPage, ['asset_serial_columns.php','asset_draft_columns.php'], true) ? 'active' : '' ?>"><i class="fas fa-columns"></i><span>Column Requests</span></a></li>
<li class="nav-item"><a href="manage_categories.php" class="nav-link <?= $currentPage == 'manage_categories.php' ? 'active' : '' ?>"><i class="fas fa-tags"></i> <span>Manage Categories</span></a></li>
<li class="nav-item"><a href="manage_companies.php" class="nav-link <?= $currentPage == 'manage_companies.php' ? 'active' : '' ?>"><i class="fas fa-building"></i> <span>Manage Companies</span></a></li>
<?php endif; ?>
<?php if ($is_super_admin || is_company_admin()): ?>
<?php require_once __DIR__ . '/inventory_operation_approval_helper.php'; ?>
<li class="nav-item"><a href="inventory_operation_approvals.php" class="nav-link <?= $currentPage === 'inventory_operation_approvals.php' ? 'active' : '' ?>"><i class="fas fa-clipboard-list"></i><span>Operation Approvals <strong class="badge bg-primary"><?= operation_approval_pending_count($pdo) ?></strong></span></a></li>
<li class="nav-item"><a href="company_admins_logs.php" class="nav-link <?= $currentPage == 'company_admins_logs.php' ? 'active' : '' ?>"><i class="fas fa-user-shield"></i> <span>Company Admins &amp; Logs</span></a></li>
<?php endif; ?>
<?php if ($is_super_admin): ?>
<?php $systemPausedActive = function_exists('system_pause_get_state') && !empty(system_pause_get_state($pdo ?? null)['is_paused']); ?>
<li class="nav-item"><a href="password_reset.php" class="nav-link <?= $currentPage === 'password_reset.php' ? 'active' : '' ?>"><i class="fas fa-key"></i> <span>Password Reset</span></a></li>
<li class="nav-item"><a href="system_control.php" class="nav-link <?= $currentPage === 'system_control.php' ? 'active' : '' ?>"><i class="fas fa-pause-circle"></i> <span>System Pause<?php if ($systemPausedActive): ?> <strong class="badge bg-danger">PAUSED</strong><?php endif; ?></span></a></li>
<?php endif; ?>
<?php $renderSidebarSection('administrationMenu', 'Administration', 'fa-user-shield', ob_get_clean()); ?>
</ul>
<?= $filterSidebarLinks(ob_get_clean()) ?>
<a href="logout.php" class="btn btn-danger mt-auto" style="font-size: 14px; padding: 10px; margin: 10px 15px; font-weight: bold; border-radius: 8px;"><i class="fas fa-sign-out-alt"></i> Logout</a>
</div>
<?php include 'toast.php'; ?>
<?php if (!empty($systemPausedActive)): ?>
<div id="superAdminSystemPausedBar" role="alert" style="position:fixed;bottom:14px;right:16px;z-index:1060;display:flex;align-items:center;gap:10px;padding:10px 14px;border-radius:10px;background:#b91c1c;color:#fff;font:600 12.5px/1.4 Inter,'Segoe UI',sans-serif;box-shadow:0 10px 28px rgba(185,28,28,.35);border:1px solid #f87171;">
    <i class="fas fa-pause-circle" aria-hidden="true"></i>
    <span>SYSTEM PAUSED — Non-Super Admin users are blocked</span>
    <a href="system_control.php" style="padding:4px 10px;border-radius:6px;background:#fff;color:#991b1b;font-weight:700;text-decoration:none;white-space:nowrap;">Manage / Resume</a>
</div>
<?php endif; ?>
<script>
document.addEventListener('DOMContentLoaded', function() {
    var sidebar = document.getElementById('mainSidebar') || document.querySelector('.sidebar-column');
    
    // Restore sidebar scroll position on DOM load
    if (sidebar) {
        var savedScrollPos = sessionStorage.getItem('sidebar_scroll_pos');
        if (savedScrollPos !== null) {
            sidebar.scrollTop = parseInt(savedScrollPos, 10);
        }

        // Real-time track scroll position
        sidebar.addEventListener('scroll', function() {
            sessionStorage.setItem('sidebar_scroll_pos', sidebar.scrollTop);
        }, { passive: true });

        // Save position on any link click inside sidebar
        sidebar.querySelectorAll('a').forEach(function(link) {
            link.addEventListener('click', function() {
                sessionStorage.setItem('sidebar_scroll_pos', sidebar.scrollTop);
            });
        });
    }

    // Preserve scroll position on page unload/navigation
    window.addEventListener('pagehide', function() {
        if (sidebar) {
            sessionStorage.setItem('sidebar_scroll_pos', sidebar.scrollTop);
        }
    });

    if (sidebar) {
        const topLevel = sidebar.querySelectorAll(':scope > .nav > .nav-item > .sidebar-collapse-toggle');
        const submenus = new Map();
        for (const toggle of sidebar.querySelectorAll('.sidebar-collapse-toggle')) {
            const panel = document.getElementById(toggle.getAttribute('aria-controls'));
            if (panel) submenus.set(toggle, panel);
        }
        function setSection(toggle, open) {
            const panel = submenus.get(toggle);
            if (!panel) return;
            panel.classList.toggle('show', open);
            toggle.setAttribute('aria-expanded', String(open));
        }
        for (const [toggle, panel] of submenus) {
            toggle.addEventListener('click', event => {
                event.preventDefault();
                const opening = !panel.classList.contains('show');
                if (opening && toggle.matches('#mainSidebar > .nav > .nav-item > .sidebar-collapse-toggle')) {
                    for (const other of topLevel) {
                        if (other !== toggle) setSection(other, false);
                    }
                }
                setSection(toggle, opening);
                sessionStorage.setItem('sidebar_scroll_pos', sidebar.scrollTop);
            });
            toggle.addEventListener('keydown', event => {
                if (event.key === ' ') {
                    event.preventDefault();
                    toggle.click();
                }
            });
        }
    }

    // Mobile Off-Canvas Drawer Logic
    var backdrop = document.getElementById('sidebarBackdrop');
    var closeBtn = document.getElementById('closeSidebarBtn');

    function closeMobileSidebar() {
        if (sidebar) {
            sidebar.classList.remove('show-mobile');
            sidebar.classList.remove('show');
        }
        if (backdrop) {
            backdrop.classList.remove('show-mobile');
            backdrop.classList.remove('show');
        }
        document.body.style.overflow = '';
    }

    function openMobileSidebar() {
        if (sidebar) {
            sidebar.classList.add('show-mobile');
            sidebar.classList.add('show');
        }
        if (backdrop) {
            backdrop.classList.add('show-mobile');
            backdrop.classList.add('show');
        }
        document.body.style.overflow = 'hidden';
    }

    function toggleMobileSidebar() {
        if (sidebar && (sidebar.classList.contains('show-mobile') || sidebar.classList.contains('show'))) {
            closeMobileSidebar();
        } else {
            openMobileSidebar();
        }
    }

    // Attach listener to any sidebar toggle buttons (#sidebarToggle or .mobile-sidebar-toggle)
    document.addEventListener('click', function(e) {
        var toggleTrigger = e.target.closest('#sidebarToggle, .mobile-sidebar-toggle');
        if (toggleTrigger && window.innerWidth <= 768) {
            e.preventDefault();
            toggleMobileSidebar();
        }
    });

    if (backdrop) {
        backdrop.addEventListener('click', closeMobileSidebar);
    }
    if (closeBtn) {
        closeBtn.addEventListener('click', closeMobileSidebar);
    }

    // Auto-close mobile drawer when navigating links on small screens
    if (sidebar) {
        sidebar.querySelectorAll('a.nav-link:not(.sidebar-collapse-toggle), .btn-danger').forEach(function(link) {
            link.addEventListener('click', function() {
                if (window.innerWidth <= 768) {
                    closeMobileSidebar();
                }
            });
        });
    }
});
</script>

<style>
.inventory-sidebar-resizer{position:fixed;width:9px;padding:0;border:0;background:linear-gradient(to right,transparent 3px,#6381a7 3px,#6381a7 5px,transparent 5px);cursor:col-resize;z-index:1050;touch-action:none}
.inventory-sidebar-resizer::after{content:"";position:absolute;top:45%;left:1px;width:7px;height:36px;border-radius:5px;background:#93b4de;box-shadow:0 0 0 1px #33567b}
.inventory-sidebar-resizer:hover,.inventory-sidebar-resizer:focus-visible{background:#60a5fa99;outline:none}
@media(max-width:768px){.inventory-sidebar-resizer{display:none!important}}
</style>
<script>
(function(){
 const root=document.documentElement,side=document.getElementById('mainSidebar');if(!side)return;
 root.classList.remove('inventory-menu-hidden');try{localStorage.removeItem('inventory_menu_hidden');}catch(e){}
 const toggle=document.getElementById('inventoryDesktopMenuToggle');
 function compact(value){
  root.classList.toggle('inventory-menu-compact',value);
  toggle.setAttribute('aria-expanded',String(!value));
  toggle.setAttribute('aria-label',value?'Expand navigation':'Collapse navigation');
  try{localStorage.setItem('inventory_menu_compact',value?'1':'0');}catch(e){}
 }
 try{compact(localStorage.getItem('inventory_menu_compact')==='1');}catch(e){}
 toggle.addEventListener('click',()=>compact(!root.classList.contains('inventory-menu-compact')));
 for(const link of side.querySelectorAll('a.nav-link,.btn-danger')){
  const label=(link.querySelector('span')?.textContent||link.textContent).trim();
  if(label){link.setAttribute('aria-label',label);if(!link.title)link.title=label;}
 }
 side.addEventListener('click',event=>{
  const section=event.target.closest('.sidebar-collapse-toggle');
  if(innerWidth>768&&section&&root.classList.contains('inventory-menu-compact')){
   compact(false);
   if(section.getAttribute('aria-expanded')==='true'){event.preventDefault();event.stopPropagation();}
  }
 },true);
 function mobileFallback(){
  const button=document.querySelector('.inventory-menu-mobile');
  const hasTrigger=[...document.querySelectorAll('#sidebarToggle,.mobile-sidebar-toggle:not(.inventory-menu-mobile)')]
   .some(control=>control.getClientRects().length>0);
  button.toggleAttribute('data-fallback-visible',innerWidth<=768&&!hasTrigger);
 }
 document.addEventListener('DOMContentLoaded',mobileFallback);window.addEventListener('resize',mobileFallback);mobileFallback();
 const key='inventory_sidebar_width',grip=document.createElement('div');
 grip.className='inventory-sidebar-resizer';grip.tabIndex=0;grip.setAttribute('role','separator');grip.setAttribute('aria-label','Resize sidebar');grip.setAttribute('aria-orientation','vertical');grip.title='Drag anywhere along this edge to resize. Double-click to reset.';
 document.body.appendChild(grip);let dragging=false;
 function apply(value){const size=Math.max(175,Math.min(340,innerWidth*.4,value));root.style.setProperty('--inventory-sidebar-width',size+'px');grip.setAttribute('aria-valuenow',Math.round(size));return size;}
 try{const saved=Number(localStorage.getItem(key));if(saved)apply(saved);}catch(e){}
 function position(){const r=side.getBoundingClientRect();grip.hidden=innerWidth<=768||r.width===0||r.right<=0;grip.style.left=(r.right-4)+'px';grip.style.top='0px';grip.style.height=innerHeight+'px';}
 function save(){try{localStorage.setItem(key,parseFloat(getComputedStyle(root).getPropertyValue('--inventory-sidebar-width'))||205);}catch(e){}}
 grip.addEventListener('pointerdown',e=>{if(e.button!==0)return;dragging=true;grip.setPointerCapture(e.pointerId);document.body.style.userSelect='none';e.preventDefault();});
 grip.addEventListener('pointermove',e=>{if(!dragging)return;apply(e.clientX-side.getBoundingClientRect().left);position();});
 function finish(){if(!dragging)return;dragging=false;document.body.style.userSelect='';save();position();}
 grip.addEventListener('pointerup',finish);grip.addEventListener('pointercancel',finish);grip.addEventListener('lostpointercapture',finish);
 grip.addEventListener('dblclick',()=>{apply(205);save();position();});
 grip.addEventListener('keydown',e=>{if(!['ArrowLeft','ArrowRight','Home'].includes(e.key))return;e.preventDefault();apply(e.key==='Home'?205:side.getBoundingClientRect().width+(e.key==='ArrowLeft'?-10:10));save();position();});
 new ResizeObserver(position).observe(side);new MutationObserver(position).observe(side,{attributes:true,attributeFilter:['class','style']});window.addEventListener('resize',position);window.addEventListener('scroll',position,true);position();
})();
</script>
