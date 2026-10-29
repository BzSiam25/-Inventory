<?php
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}
include 'config.php';
require_once __DIR__.'/all_data_visibility_helper.php';
$return_stock_visibility = ' AND '.all_data_return_stock_exclusion();

// Check if the user is logged in
if (!isset($_SESSION['logged_in']) || !$_SESSION['logged_in']) {
  header("Location: login.php");
  exit;
}

$is_super_admin = is_super_admin();
$user_company = get_user_company();
$is_admin = is_company_admin() || $is_super_admin;

// Company scope: super admin can pick any company (or all); everyone else is locked to their own
$factory_names = get_factory_names();
if ($is_super_admin) {
    $selected_company = isset($_GET['company']) ? trim($_GET['company']) : '';
    if ($selected_company !== '' && !isset($factory_names[$selected_company])) {
        $selected_company = '';
    }
} else {
    $selected_company = $user_company;
}
$comp_sql = $selected_company !== '' ? " AND (company_code = ? OR location = ?)" : "";
$comp_args = $selected_company !== '' ? [$selected_company, $selected_company] : [];

// Fetch all active categories dynamically
$categories_list = [];
try {
    $stmt = $pdo->query("SELECT * FROM categories WHERE status = 'active' ORDER BY name ASC");
    $categories_list = $stmt->fetchAll(PDO::FETCH_ASSOC);
} catch (Exception $e) {}

// Append special option Scrap
$categories_list[] = [
    'id' => 'scrap',
    'name' => 'Scrap',
    'slug' => 'scrap',
    'icon_class' => 'fas fa-recycle'
];

// Fetch dynamic live record counts
$asset_counts = [];
try {
    $stmt = $pdo->prepare("SELECT category_id, COUNT(*) as cnt FROM assets WHERE delete_flag = 0 AND scrap_flag = 0$comp_sql$return_stock_visibility GROUP BY category_id");
    $stmt->execute($comp_args);
    while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
        $asset_counts[$row['category_id']] = $row['cnt'];
    }
    // Scrap count
    $s_stmt = $pdo->prepare("SELECT COUNT(*) FROM assets WHERE scrap_flag = 1 AND delete_flag = 0$comp_sql$return_stock_visibility");
    $s_stmt->execute($comp_args);
    $asset_counts['scrap'] = $s_stmt->fetchColumn();
} catch (Exception $e) {}

// Fetch dynamic top stats
try {
    $total_tables_count = count($categories_list);
    $active_categories_count = count($categories_list) - 1; // Exclude Scrap
    $t_stmt = $pdo->prepare("SELECT COUNT(*) FROM assets WHERE delete_flag = 0$comp_sql$return_stock_visibility");
    $t_stmt->execute($comp_args);
    $total_records_count = $t_stmt->fetchColumn();
} catch (Exception $e) {
    $total_tables_count = 15;
    $active_categories_count = 15;
    $total_records_count = 0;
}
// Recently accessed categories helper
$recent_categories = isset($_SESSION['recent_categories']) ? $_SESSION['recent_categories'] : [];
function timeAgo($timestamp) {
    $diff = time() - $timestamp;
    if ($diff < 60) return "Just now";
    if ($diff < 3600) return floor($diff / 60) . "m ago";
    if ($diff < 86400) return floor($diff / 3600) . "h ago";
    return floor($diff / 86400) . "d ago";
}
$icon_map = [
    'laptop' => 'fa-laptop',
    'server' => 'fa-server',
    'printer' => 'fa-print',
    'router_and_ap' => 'fa-wifi',
    'desktop_pc' => 'fa-desktop',
    'scanner' => 'fa-print',
    'switch' => 'fa-network-wired',
    'cctv' => 'fa-video',
    'projector' => 'fa-video',
    'pabx' => 'fa-phone',
    'photocopier' => 'fa-copy',
    'attendance_device' => 'fa-fingerprint',
    'accessories_and_others' => 'fa-keyboard',
    'scrap' => 'fa-recycle'
];
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>All Table Data - IT Asset Management</title>
  <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0-alpha3/dist/css/bootstrap.min.css" rel="stylesheet">
  <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
  <!-- DataTables CSS -->
  <link rel="stylesheet" href="https://cdn.datatables.net/1.13.6/css/dataTables.bootstrap5.min.css">
  <link rel="stylesheet" href="https://cdn.datatables.net/buttons/2.4.2/css/buttons.bootstrap5.min.css">
  <style>
      @import url('https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700;800&family=Inter:wght@400;500;600;700&display=swap');
      
      /* Hide default DataTables controls to prevent duplicate UI rendering */
      .dataTables_wrapper .dt-buttons,
      .dataTables_wrapper .dataTables_filter,
      .dataTables_wrapper .dataTables_length,
      .dataTables_wrapper .dataTables_info,
      .dataTables_wrapper .dataTables_paginate {
          display: none !important;
      }

      :root {
          --bg-main: #F8FAFC;
          --card-bg: #FFFFFF;
          --border-color: #E2E8F0;
          --text-primary: #0F172A;
          --text-secondary: #64748B;
          --text-muted: #94A3B8;
          --primary: #3B82F6;
          --primary-dark: #2563EB;
          --primary-soft: #EFF6FF;
          --success: #10B981;
          --success-soft: #ECFDF5;
          --purple: #8B5CF6;
          --purple-soft: #F5F3FF;
          --orange: #F97316;
          --orange-soft: #FFF7ED;
      }
      
      body {
          font-family: 'Plus Jakarta Sans', 'Inter', system-ui, -apple-system, sans-serif;
          background-color: var(--bg-main);
          color: var(--text-primary);
          font-size: 0.85rem;
          margin: 0;
          padding: 0;
      }

      .dashboard-wrapper {
          padding: 1rem 1.25rem;
      }

      /* Compact Modern Header */
      .page-header-compact {
          display: flex;
          align-items: center;
          justify-content: space-between;
          flex-wrap: wrap;
          gap: 12px;
          margin-bottom: 1rem;
          padding-bottom: 0.75rem;
          border-bottom: 1px solid var(--border-color);
      }
      .header-title-box {
          display: flex;
          align-items: center;
          gap: 10px;
      }
      .header-icon-badge {
          width: 38px;
          height: 38px;
          border-radius: 10px;
          background: linear-gradient(135deg, #3B82F6, #2563EB);
          color: #fff;
          display: flex;
          align-items: center;
          justify-content: center;
          font-size: 1.05rem;
          box-shadow: 0 4px 10px rgba(37,99,235,0.2);
      }
      .page-header-compact h2 {
          font-size: 1.2rem;
          font-weight: 700;
          color: var(--text-primary);
          margin: 0;
          letter-spacing: -0.01em;
      }
      .page-header-compact p {
          color: var(--text-secondary);
          font-size: 0.78rem;
          margin: 0;
      }
      
      /* Compact KPI Stat Cards */
      .stat-card-compact {
          background: var(--card-bg);
          border-radius: 10px;
          padding: 0.75rem 1rem;
          box-shadow: 0 1px 3px rgba(0,0,0,0.03);
          border: 1px solid var(--border-color);
          display: flex;
          align-items: center;
          gap: 12px;
          transition: transform 0.2s, box-shadow 0.2s, border-color 0.2s;
          position: relative;
          overflow: hidden;
      }
      .stat-card-compact:hover {
          transform: translateY(-2px);
          box-shadow: 0 6px 16px rgba(0,0,0,0.06);
          border-color: #CBD5E1;
      }
      .stat-card-compact::before {
          content: '';
          position: absolute;
          left: 0;
          top: 0;
          bottom: 0;
          width: 3.5px;
      }
      .stat-card-compact.border-blue::before { background: #3B82F6; }
      .stat-card-compact.border-green::before { background: #10B981; }
      .stat-card-compact.border-purple::before { background: #8B5CF6; }
      .stat-card-compact.border-orange::before { background: #F97316; }

      .stat-icon-compact {
          width: 38px;
          height: 38px;
          border-radius: 8px;
          display: flex;
          align-items: center;
          justify-content: center;
          font-size: 1.05rem;
          flex-shrink: 0;
      }
      .stat-blue { background: var(--primary-soft); color: var(--primary); }
      .stat-green { background: var(--success-soft); color: var(--success); }
      .stat-purple { background: var(--purple-soft); color: var(--purple); }
      .stat-orange { background: var(--orange-soft); color: var(--orange); }

      .stat-details-compact h6 {
          color: var(--text-secondary);
          font-size: 0.68rem;
          margin: 0 0 2px 0;
          font-weight: 700;
          text-transform: uppercase;
          letter-spacing: 0.5px;
      }
      .stat-details-compact h3 {
          color: var(--text-primary);
          font-size: 1.15rem;
          font-weight: 700;
          margin: 0;
          line-height: 1.2;
      }

      /* Compact Recent Strip */
      .recent-strip {
          display: flex;
          align-items: center;
          gap: 8px;
          overflow-x: auto;
          padding: 6px 0;
          margin-bottom: 0.85rem;
          white-space: nowrap;
          scrollbar-width: none;
      }
      .recent-strip::-webkit-scrollbar { display: none; }
      .recent-strip-label {
          font-size: 0.72rem;
          font-weight: 700;
          color: var(--text-secondary);
          text-transform: uppercase;
          letter-spacing: 0.5px;
          display: flex;
          align-items: center;
          gap: 5px;
          margin-right: 4px;
          flex-shrink: 0;
      }
      .recent-chip {
          background: #FFFFFF;
          border: 1px solid var(--border-color);
          border-radius: 20px;
          padding: 4px 10px;
          font-size: 0.75rem;
          font-weight: 600;
          color: var(--text-primary);
          text-decoration: none;
          display: inline-flex;
          align-items: center;
          gap: 6px;
          transition: all 0.2s ease;
          box-shadow: 0 1px 2px rgba(0,0,0,0.02);
      }
      .recent-chip:hover {
          background: var(--primary-soft);
          border-color: #BFDBFE;
          color: var(--primary-dark);
          transform: translateY(-1px);
      }
      .recent-chip i {
          color: var(--primary);
          font-size: 0.72rem;
      }
      .recent-chip .chip-time {
          font-size: 0.68rem;
          color: var(--text-muted);
          font-weight: 500;
      }

      /* Content Cards */
      .content-card-compact {
          background: var(--card-bg);
          border-radius: 10px;
          box-shadow: 0 1px 4px rgba(0,0,0,0.04);
          border: 1px solid var(--border-color);
          overflow: hidden;
          display: flex;
          flex-direction: column;
      }
      
      .card-header-compact {
          padding: 0.65rem 0.9rem;
          border-bottom: 1px solid var(--border-color);
          background: #FFFFFF;
          display: flex;
          align-items: center;
          justify-content: space-between;
          gap: 8px;
      }
      .card-header-compact h5 {
          margin: 0;
          font-size: 0.85rem;
          font-weight: 700;
          color: var(--text-primary);
          display: flex;
          align-items: center;
          gap: 6px;
      }

      /* Category Search Input */
      .category-search-box {
          position: relative;
          padding: 8px 10px;
          border-bottom: 1px solid #F1F5F9;
          background: #FAFBFD;
      }
      .category-search-box input {
          font-size: 0.78rem;
          padding-left: 28px;
          height: 30px;
          border-radius: 6px;
          border: 1px solid #CBD5E1;
          background: #FFFFFF;
      }
      .category-search-box input:focus {
          border-color: var(--primary);
          box-shadow: 0 0 0 2px rgba(59,130,246,0.15);
      }
      .category-search-box i {
          position: absolute;
          left: 19px;
          top: 50%;
          transform: translateY(-50%);
          color: #94A3B8;
          font-size: 0.75rem;
      }

      /* Category List */
      .category-list-compact {
          list-style: none;
          padding: 0;
          margin: 0;
          overflow-y: auto;
          max-height: calc(100vh - 250px);
          scrollbar-width: thin;
          scrollbar-color: #CBD5E1 #F8FAFC;
      }
      .category-list-compact::-webkit-scrollbar {
          width: 5px;
      }
      .category-list-compact::-webkit-scrollbar-thumb {
          background-color: #CBD5E1;
          border-radius: 4px;
      }
      
      .category-item {
          padding: 0.48rem 0.85rem;
          border-bottom: 1px solid #F8FAFC;
          display: flex;
          align-items: center;
          justify-content: space-between;
          text-decoration: none;
          color: #334155;
          transition: all 0.15s ease;
          border-left: 3px solid transparent;
      }
      .category-item:hover {
          background: #F1F5F9;
          color: var(--primary-dark);
      }
      .category-item:last-child {
          border-bottom: none;
      }
      .category-item.active-category {
          background: #EFF6FF !important;
          color: var(--primary-dark) !important;
          border-left: 3px solid var(--primary-dark);
          font-weight: 600;
      }
      .category-item.active-category .category-icon-compact {
          background: var(--primary) !important;
          color: #FFFFFF !important;
      }
      .category-info-compact {
          display: flex;
          align-items: center;
          gap: 9px;
      }
      .category-icon-compact {
          width: 28px;
          height: 28px;
          background: #F1F5F9;
          border-radius: 6px;
          display: flex;
          align-items: center;
          justify-content: center;
          color: #64748B;
          font-size: 0.82rem;
          flex-shrink: 0;
          transition: all 0.15s ease;
      }
      .category-item:hover .category-icon-compact {
          background: #DBEAFE;
          color: var(--primary-dark);
      }
      .category-name-compact {
          font-size: 0.82rem;
          font-weight: 500;
          white-space: nowrap;
          overflow: hidden;
          text-overflow: ellipsis;
      }
      .record-badge-compact {
          background: #F1F5F9;
          color: #64748B;
          padding: 0.15rem 0.5rem;
          border-radius: 12px;
          font-size: 0.7rem;
          font-weight: 600;
          border: 1px solid #E2E8F0;
      }
      .category-item.active-category .record-badge-compact {
          background: var(--primary);
          color: #FFFFFF;
          border-color: var(--primary);
      }

      /* Empty State */
      .empty-state-compact {
          display: flex;
          flex-direction: column;
          align-items: center;
          justify-content: center;
          height: 100%;
          min-height: calc(100vh - 250px);
          text-align: center;
          padding: 2rem 1.5rem;
      }
      .empty-icon-wrap {
          width: 72px;
          height: 72px;
          border-radius: 50%;
          background: #EFF6FF;
          color: #3B82F6;
          display: flex;
          align-items: center;
          justify-content: center;
          font-size: 2rem;
          margin-bottom: 1rem;
          box-shadow: 0 4px 12px rgba(59,130,246,0.12);
      }
      .empty-state-compact h4 {
          color: var(--text-primary);
          font-weight: 700;
          font-size: 1.1rem;
          margin-bottom: 0.4rem;
      }
      .empty-state-compact p {
          color: var(--text-secondary);
          font-size: 0.82rem;
          max-width: 360px;
          margin-bottom: 1.25rem;
      }
      .quick-chips-title {
          font-size: 0.72rem;
          font-weight: 700;
          color: #94A3B8;
          text-transform: uppercase;
          letter-spacing: 0.5px;
          margin-bottom: 8px;
      }
      .quick-category-pills {
          display: flex;
          flex-wrap: wrap;
          gap: 6px;
          justify-content: center;
          max-width: 480px;
      }
      .quick-pill {
          padding: 4px 10px;
          background: #F8FAFC;
          border: 1px solid #E2E8F0;
          border-radius: 16px;
          font-size: 0.75rem;
          font-weight: 600;
          color: #475569;
          text-decoration: none;
          transition: all 0.2s;
      }
      .quick-pill:hover {
          background: var(--primary-soft);
          border-color: var(--primary);
          color: var(--primary-dark);
      }

      /* Company picker */
      .company-picker {
          position: relative;
          display: flex;
          align-items: center;
      }
      .company-picker i {
          position: absolute;
          left: 10px;
          color: var(--primary);
          font-size: 0.75rem;
          pointer-events: none;
      }
      .company-picker select {
          padding-left: 28px;
          font-size: 0.78rem;
          font-weight: 600;
          min-width: 220px;
          height: 31px;
          border-radius: 8px;
          border-color: #CBD5E1;
      }
      .company-picker select:disabled {
          background-color: #F8FAFC;
      }
      #myTable tbody tr.table-primary > td {
          --bs-table-bg-state: #EFF6FF;
      }

      /* Loader */
      .loading-state-compact {
          display: flex;
          flex-direction: column;
          align-items: center;
          justify-content: center;
          min-height: calc(100vh - 250px);
          padding: 2rem;
      }
  </style>
</head>
<body>
<div class="container-fluid p-0">
<div class="row g-0">
<!-- SIDEBAR MUST BE FIRST -->
<?php include 'sidebar.php'; ?>
<!-- MAIN CONTENT MUST BE SECOND -->
<div class="col-md-9 col-lg-10 p-0" style="height: 100vh; overflow-y: auto; background-color: #F8FAFC;">

  <div class="dashboard-wrapper">
      
      <?php if (isset($_SESSION['message'])): ?>
      <div class="alert alert-<?= htmlspecialchars($_SESSION['alert_type'] ?? 'info') ?> alert-dismissible fade show mb-3" role="alert">
          <i class="fas fa-info-circle me-2"></i><?= htmlspecialchars($_SESSION['message']) ?>
          <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
      </div>
      <?php unset($_SESSION['message'], $_SESSION['alert_type']); ?>
      <?php endif; ?>

      <!-- Compact Page Header -->
      <div class="page-header-compact">
          <div class="header-title-box">
              <div class="header-icon-badge">
                  <i class="fas fa-table-cells"></i>
              </div>
              <div>
                  <h2>All Table Data</h2>
                  <p>Browse and explore live master records across all hardware & IT categories</p>
              </div>
          </div>
          <div class="d-flex align-items-center gap-2 flex-wrap">
              <div class="company-picker">
                  <i class="fas fa-building"></i>
                  <select id="companyFilter" class="form-select form-select-sm" <?= !$is_super_admin ? 'disabled' : '' ?> title="Company">
                      <?php if ($is_super_admin): ?>
                      <option value="" <?= $selected_company === '' ? 'selected' : '' ?>>All Companies</option>
                      <?php endif; ?>
                      <?php foreach ($factory_names as $code => $name): ?>
                          <?php if (!$is_super_admin && $code !== $selected_company) continue; ?>
                          <option value="<?= htmlspecialchars($code) ?>" <?= $code === $selected_company ? 'selected' : '' ?>><?= htmlspecialchars($code) ?> — <?= htmlspecialchars($name) ?></option>
                      <?php endforeach; ?>
                  </select>
              </div>
              <span class="badge bg-white text-secondary border px-2.5 py-1.5" style="font-size: 0.75rem; font-weight: 600;">
                  <i class="fas fa-layer-group text-primary me-1"></i> <?= $total_tables_count ?> Categories
              </span>
              <span class="badge bg-white text-secondary border px-2.5 py-1.5" style="font-size: 0.75rem; font-weight: 600;">
                  <i class="fas fa-boxes-stacked text-success me-1"></i> <?= number_format($total_records_count) ?> Records
              </span>
          </div>
      </div>

      <!-- Compact 4 Stat Cards -->
      <div class="row g-2 mb-3">
          <div class="col-6 col-md-3">
              <div class="stat-card-compact border-blue">
                  <div class="stat-icon-compact stat-blue"><i class="fas fa-database"></i></div>
                  <div class="stat-details-compact">
                      <h6>Total Tables</h6>
                      <h3><?= $total_tables_count ?></h3>
                  </div>
              </div>
          </div>
          <div class="col-6 col-md-3">
              <div class="stat-card-compact border-green">
                  <div class="stat-icon-compact stat-green"><i class="fas fa-layer-group"></i></div>
                  <div class="stat-details-compact">
                      <h6>Active Categories</h6>
                      <h3><?= $active_categories_count ?></h3>
                  </div>
              </div>
          </div>
          <div class="col-6 col-md-3">
              <div class="stat-card-compact border-purple">
                  <div class="stat-icon-compact stat-purple"><i class="fas fa-chart-line"></i></div>
                  <div class="stat-details-compact">
                      <h6>Total Records</h6>
                      <h3><?= number_format($total_records_count) ?></h3>
                  </div>
              </div>
          </div>
          <div class="col-6 col-md-3">
              <div class="stat-card-compact border-orange">
                  <div class="stat-icon-compact stat-orange"><i class="far fa-clock"></i></div>
                  <div class="stat-details-compact">
                      <h6>System Status</h6>
                      <h3 style="font-size: 0.95rem; color: #16A34A;"><i class="fas fa-check-circle me-1"></i> Live Sync</h3>
                  </div>
              </div>
          </div>
      </div>

      <!-- Compact Recently Accessed Strip -->
      <?php if (!empty($recent_categories)): ?>
      <div class="recent-strip">
          <div class="recent-strip-label"><i class="fas fa-history text-muted"></i> Recent:</div>
          <?php foreach ($recent_categories as $rc_item => $rc_time): ?>
              <?php $icon = isset($icon_map[$rc_item]) ? $icon_map[$rc_item] : 'fa-folder'; ?>
              <a href="all_data.php?item=<?= htmlspecialchars($rc_item) ?>" class="recent-chip recent-card">
                  <i class="fas <?= $icon ?>"></i>
                  <span><?= ucwords(str_replace('_', ' ', $rc_item)) ?></span>
                  <span class="chip-time"><?= timeAgo($rc_time) ?></span>
              </a>
          <?php endforeach; ?>
      </div>
      <?php endif; ?>

      <!-- Main Two-Column Layout -->
      <div class="row g-3">
          <!-- Left Column: Available Categories (Compact Sidebar) -->
          <div class="col-lg-4 col-xl-3">
              <div class="content-card-compact">
                  <div class="card-header-compact">
                      <h5><i class="fas fa-list-ul text-primary"></i> Categories</h5>
                      <span class="badge bg-light text-dark border"><?= count($categories_list) ?></span>
                  </div>
                  
                  <!-- Instant Search Filter -->
                  <div class="category-search-box">
                      <i class="fas fa-search"></i>
                      <input type="text" id="categorySearch" class="form-control" placeholder="Filter category..." autocomplete="off">
                  </div>

                  <ul class="category-list-compact" id="categoryList">
                      <?php foreach ($categories_list as $cat) : ?>
                          <?php
                          $cat_name = $cat['name'];
                          $cat_slug = $cat['slug'];
                          $cat_icon = $cat['icon_class'] ?? 'fas fa-folder';
                          $cat_id = $cat['id'];
                          $count = $asset_counts[$cat_id] ?? 0;
                          ?>
                          <a href="all_data.php?item=<?= htmlspecialchars($cat_slug) ?>" class="category-item" data-name="<?= strtolower(htmlspecialchars($cat_name)) ?>">
                              <div class="category-info-compact">
                                  <div class="category-icon-compact">
                                      <i class="<?= htmlspecialchars($cat_icon) ?>"></i>
                                  </div>
                                  <span class="category-name-compact"><?= htmlspecialchars($cat_name) ?></span>
                              </div>
                              <span class="record-badge-compact"><?= number_format($count) ?></span>
                          </a>
                      <?php endforeach; ?>
                  </ul>
              </div>
          </div>
          
          <!-- Right Column: Interactive Data Display Panel -->
          <div class="col-lg-8 col-xl-9" id="rightPanel">
              <div class="content-card-compact h-100">
                  <div class="empty-state-compact">
                      <div class="empty-icon-wrap">
                          <i class="fas fa-folder-open"></i>
                      </div>
                      <h4>Select a Category</h4>
                      <p>Pick any asset category from the left sidebar to inspect and filter comprehensive master inventory records.</p>
                      
                      <div class="quick-chips-title">Quick Select:</div>
                      <div class="quick-category-pills">
                          <?php 
                          $quick_preview = array_slice($categories_list, 0, 6);
                          foreach ($quick_preview as $qp): 
                          ?>
                              <a href="all_data.php?item=<?= htmlspecialchars($qp['slug']) ?>" class="quick-pill category-item" data-name="<?= strtolower(htmlspecialchars($qp['name'])) ?>">
                                  <i class="<?= htmlspecialchars($qp['icon_class'] ?? 'fas fa-folder') ?> me-1 text-primary"></i> <?= htmlspecialchars($qp['name']) ?>
                              </a>
                          <?php endforeach; ?>
                      </div>
                  </div>
              </div>
          </div>
      </div>

  </div>

</div>
</div>
</div>

<!-- Delete All Confirmation Modal -->
<div class="modal fade" id="deleteAllModal" tabindex="-1" aria-labelledby="deleteAllModalLabel" aria-hidden="true">
  <div class="modal-dialog modal-dialog-centered">
    <div class="modal-content border-0 shadow">
      <div class="modal-header bg-danger text-white py-2 px-3">
        <h5 class="modal-title fs-6 fw-bold" id="deleteAllModalLabel">
          <i class="fas fa-trash-alt me-2"></i>Delete Category Records
        </h5>
        <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Close"></button>
      </div>
      <div class="modal-body p-4">
        <div class="alert alert-warning d-flex align-items-center mb-3" role="alert">
          <i class="fas fa-exclamation-triangle fs-4 me-3 flex-shrink-0 text-warning"></i>
          <div>
            <strong>Warning:</strong> Active records for <span class="fw-bold text-dark" id="delModalCategoryName">this category</span> will be moved to the <strong>Recycle Bin</strong>.
          </div>
        </div>

        <div class="mb-3">
          <label for="delModalCompanySelect" class="form-label fw-semibold small text-muted text-uppercase">Select Company Scope</label>
          <select class="form-select" id="delModalCompanySelect" <?= !$is_super_admin ? 'disabled' : '' ?>>
            <?php if ($is_super_admin): ?>
            <option value="__ALL__">All Companies (Entire Table)</option>
            <?php else: ?>
            <option value="<?= htmlspecialchars($user_company) ?>"><?= htmlspecialchars($user_company) ?> (Your Company)</option>
            <?php endif; ?>
          </select>
          <?php if (!$is_super_admin): ?>
          <div class="form-text text-muted">You can only delete records belonging to your assigned company (<strong><?= htmlspecialchars($user_company) ?></strong>).</div>
          <?php else: ?>
          <div class="form-text text-muted">Select a specific company to delete its entire data for this category, or select <em>All Companies</em> to delete all.</div>
          <?php endif; ?>
        </div>

        <input type="hidden" id="delModalItem" value="">
      </div>
      <div class="modal-footer bg-light py-2 px-3">
        <button type="button" class="btn btn-secondary btn-sm" data-bs-dismiss="modal">Cancel</button>
        <button type="button" class="btn btn-danger btn-sm" id="btnConfirmDeleteAll">
          <i class="fas fa-trash-alt me-1"></i> <span id="btnConfirmText">Move to Recycle Bin</span>
        </button>
      </div>
    </div>
  </div>
</div>

<!-- jQuery & Bootstrap -->
<script src="https://code.jquery.com/jquery-3.7.1.min.js"></script>
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0-alpha3/dist/js/bootstrap.bundle.min.js"></script>

<!-- DataTables JS & Dependencies -->
<script src="https://cdn.datatables.net/1.13.6/js/jquery.dataTables.min.js"></script>
<script src="https://cdn.datatables.net/1.13.6/js/dataTables.bootstrap5.min.js"></script>
<script src="https://cdn.datatables.net/buttons/2.4.2/js/dataTables.buttons.min.js"></script>
<script src="https://cdn.datatables.net/buttons/2.4.2/js/buttons.bootstrap5.min.js"></script>
<script src="https://cdnjs.cloudflare.com/ajax/libs/jszip/3.10.1/jszip.min.js"></script>
<script src="https://cdnjs.cloudflare.com/ajax/libs/pdfmake/0.2.7/pdfmake.min.js"></script>
<script src="https://cdnjs.cloudflare.com/ajax/libs/pdfmake/0.2.7/vfs_fonts.js"></script>
<script src="https://cdn.datatables.net/buttons/2.4.2/js/buttons.html5.min.js"></script>
<script src="https://cdn.datatables.net/buttons/2.4.2/js/buttons.print.min.js"></script>
<script src="https://cdn.datatables.net/buttons/2.4.2/js/buttons.colVis.min.js"></script>
<script src="js/xlsx.full.min.js"></script>
<script src="js/all_data_table.js?v=<?= filemtime(__DIR__ . '/js/all_data_table.js') ?>"></script>

<script>
var selectedCompany = <?= json_encode($selected_company) ?>;

function withCompany(url) {
    if (!selectedCompany || /[?&]company=/.test(url)) return url;
    return url + (url.indexOf('?') !== -1 ? '&' : '?') + 'company=' + encodeURIComponent(selectedCompany);
}

function getUrlParameter(url, name) {
    name = name.replace(/[\[]/, '\\[').replace(/[\]]/, '\\]');
    var regex = new RegExp('[\\?&]' + name + '=([^&#]*)');
    var results = regex.exec(url);
    return results === null ? '' : decodeURIComponent(results[1].replace(/\+/g, ' '));
}

function loadCategoryData(url) {
    $('#rightPanel').html(
        '<div class="content-card-compact h-100"><div class="loading-state-compact"><div class="spinner-border text-primary" role="status" style="width: 2.5rem; height: 2.5rem; border-width: 3px;"><span class="visually-hidden">Loading...</span></div><h6 class="mt-3 fw-bold text-dark">Loading Category Records...</h6><p class="text-muted small mb-0">Fetching live inventory details from master tables</p></div></div>'
    );
    
    url = withCompany(url);
    var separator = url.indexOf('?') !== -1 ? '&' : '?';
    var ajaxUrl = url;
    if (url.indexOf('ajax=1') === -1) {
        ajaxUrl = url + separator + 'ajax=1';
    }
    
    $.get(ajaxUrl, function(data) {
        $('#rightPanel').html(data);
        
        // Intercept form submission inside the AJAX panel
        $('#rightPanel form').off('submit').on('submit', function(e) {
            e.preventDefault();
            var formData = $(this).serialize();
            var actionUrl = $(this).attr('action') || 'all_data.php';
            loadCategoryData(actionUrl + '?' + formData);
        });
        
        // Intercept pagination clicks
        $('#rightPanel .pagination a').off('click').on('click', function(e) {
            e.preventDefault();
            var pageUrl = $(this).attr('href');
            if (pageUrl && pageUrl !== '#') {
                if (pageUrl.indexOf('all_data.php') === -1) {
                    pageUrl = 'all_data.php' + (pageUrl.charAt(0) === '?' ? pageUrl : '?' + pageUrl);
                }
                loadCategoryData(pageUrl);
            }
        });
        
        // Intercept reset link clicks
        $('#rightPanel a.btn-light').off('click').on('click', function(e) {
            e.preventDefault();
            var resetUrl = $(this).attr('href');
            loadCategoryData(resetUrl);
        });
    }).fail(function(xhr, status, error) {
        $('#rightPanel').html('<div class="alert alert-danger m-3">Error loading data: ' + error + '</div>');
    });
}

$(document).ready(function() {
    // Company switch: reload with the new scope, keeping the open category
    $('#companyFilter').on('change', function() {
        var params = new URLSearchParams();
        if (this.value) params.set('company', this.value);
        var activeHref = $('#categoryList .category-item.active-category').attr('href');
        var activeItem = activeHref ? getUrlParameter(activeHref, 'item') : '';
        if (activeItem) params.set('item', activeItem);
        var qs = params.toString();
        window.location.href = 'all_table_data.php' + (qs ? '?' + qs : '');
    });

    // Real-time category search
    $('#categorySearch').on('input', function() {
        var term = $(this).val().toLowerCase().trim();
        $('#categoryList .category-item').each(function() {
            var name = $(this).data('name') || '';
            if (name.indexOf(term) !== -1) {
                $(this).show();
            } else {
                $(this).hide();
            }
        });
    });

    // Intercept category item clicks
    $(document).on('click', '.category-item', function(e) {
        e.preventDefault();
        var href = $(this).attr('href');
        var itemParam = getUrlParameter(href, 'item');
        
        $('.category-item').removeClass('active-category');
        
        if (itemParam) {
            $('#categoryList .category-item').each(function() {
                if ($(this).attr('href').indexOf('item=' + itemParam) !== -1) {
                    $(this).addClass('active-category');
                }
            });
        } else {
            $(this).addClass('active-category');
        }
        
        loadCategoryData(href);
    });

    // Intercept recent card clicks
    $(document).on('click', '.recent-card', function(e) {
        e.preventDefault();
        var href = $(this).attr('href');
        
        var itemParam = getUrlParameter(href, 'item');
        if (itemParam) {
            $('.category-item').removeClass('active-category');
            $('#categoryList .category-item').each(function() {
                if ($(this).attr('href').indexOf('item=' + itemParam) !== -1) {
                    $(this).addClass('active-category');
                }
            });
        }
        
        loadCategoryData(href);
    });

    // Handle Delete All click
    $(document).on('click', '#btn-delete-all', function(e) {
        e.preventDefault();
        var item = $(this).data('item');
        var itemTitle = $(this).data('item-title');
        var companies = $(this).data('companies') || [];

        $('#delModalItem').val(item);
        $('#delModalCategoryName').text(itemTitle || item);

        var select = $('#delModalCompanySelect');
        select.empty();

        <?php if ($is_super_admin): ?>
        select.append($('<option>', { value: '__ALL__', text: 'All Companies (Entire Table)' }));
        if (Array.isArray(companies)) {
            companies.forEach(function(comp) {
                if (comp) {
                    select.append($('<option>', { value: comp, text: comp }));
                }
            });
        }
        if (selectedCompany && select.find('option[value="' + selectedCompany + '"]').length) {
            select.val(selectedCompany);
        }
        <?php else: ?>
        select.append($('<option>', { value: '<?= htmlspecialchars($user_company) ?>', text: '<?= htmlspecialchars($user_company) ?> (Your Company)' }));
        <?php endif; ?>

        var delModal = new bootstrap.Modal(document.getElementById('deleteAllModal'));
        delModal.show();
    });

    // Handle Delete All confirmation
    $('#btnConfirmDeleteAll').on('click', function() {
        var item = $('#delModalItem').val();
        var targetCompany = $('#delModalCompanySelect').val();
        <?php if (!$is_super_admin): ?>
        targetCompany = '<?= htmlspecialchars($user_company) ?>';
        <?php endif; ?>

        if (!item) {
            alert('Category item is missing.');
            return;
        }

        var $btn = $(this);
        var originalHtml = $btn.html();
        $btn.prop('disabled', true).html('<span class="spinner-border spinner-border-sm me-1" role="status" aria-hidden="true"></span> Deleting...');

        $.post('all_data.php?ajax=1&item=' + encodeURIComponent(item), {
            delete_all: 'true',
            item: item,
            target_company: targetCompany
        }, function(res) {
            $btn.prop('disabled', false).html(originalHtml);
            var modalEl = document.getElementById('deleteAllModal');
            var modalInstance = bootstrap.Modal.getInstance(modalEl);
            if (modalInstance) {
                modalInstance.hide();
            }

            if (res && res.success) {
                // Reload current category view
                loadCategoryData('all_data.php?item=' + encodeURIComponent(item));

                // Show success notification banner
                setTimeout(function() {
                    var alertHtml = '<div class="alert alert-success alert-dismissible fade show mb-3" role="alert">' +
                        '<i class="fas fa-check-circle me-2"></i>' + res.message +
                        '<button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>' +
                        '</div>';
                    $('#rightPanel').prepend(alertHtml);
                }, 350);

                // Update sidebar record badge count
                if (res.deleted_count > 0) {
                    var badge = $('#categoryList a[href*="item=' + item + '"] .record-badge-compact');
                    if (badge.length) {
                        var currentCount = parseInt(badge.text().replace(/,/g, ''), 10) || 0;
                        var newCount = Math.max(0, currentCount - res.deleted_count);
                        badge.text(newCount.toLocaleString());
                    }
                }
            } else {
                alert((res && res.message) ? res.message : 'An error occurred while deleting records.');
            }
        }, 'json').fail(function(xhr, status, error) {
            $btn.prop('disabled', false).html(originalHtml);
            var errMessage = 'Request failed: ' + error;
            if (xhr.responseJSON && xhr.responseJSON.message) {
                errMessage = xhr.responseJSON.message;
            } else if (xhr.responseText) {
                try {
                    var parsed = JSON.parse(xhr.responseText);
                    if (parsed.message) errMessage = parsed.message;
                } catch(e) {}
            }
            alert(errMessage);
        });
    });

    // Auto load category if passed in URL query param
    var initialItem = getUrlParameter(window.location.search, 'item');
    if (initialItem) {
        var $targetLink = $('#categoryList a[href*="item=' + initialItem + '"]');
        if ($targetLink.length) {
            $targetLink.click();
        } else {
            loadCategoryData('all_data.php?item=' + initialItem);
        }
    }
});
</script>
</body>
</html>
