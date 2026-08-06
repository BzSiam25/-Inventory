<?php
session_start();

// Check if the user is logged in
if (!isset($_SESSION['logged_in']) || !$_SESSION['logged_in']) {
  header("Location: login.php");
  exit;
}

$is_admin = isset($_SESSION['is_admin']) && $_SESSION['is_admin'];

// Define the items dropdown options
$items = [
  'Server', 'Laptop', 'Desktop_PC', 'Printer', 'Scanner', 'Router_and_AP',
  'Switch', 'Photocopier', 'DVR_NVR', 'CCTV', 'Projector', 'PABX',
  'Attendance_Device', 'Accessories_and_Others', 'Scrap'
];
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <title>All Table Data</title>
  <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0-alpha3/dist/css/bootstrap.min.css" rel="stylesheet">
  <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0-beta3/css/all.min.css">
  <style>
      @import url('https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&display=swap');
      body {
          font-family: 'Inter', sans-serif;
          background-color: #F8FAFC;
      }
      .dashboard-wrapper {
          padding: 1.5rem;
      }
      .page-header {
          margin-bottom: 2rem;
      }
      .page-header h2 {
          font-size: 1.5rem;
          font-weight: 700;
          color: #0F172A;
          margin-bottom: 0.25rem;
      }
      .page-header p {
          color: #64748B;
          font-size: 0.9rem;
          margin: 0;
      }
      
      /* Stat Cards */
      .stat-card {
          background: #fff;
          border-radius: 12px;
          padding: 1.25rem;
          box-shadow: 0 1px 3px rgba(0,0,0,0.05);
          border: 1px solid #E2E8F0;
          display: flex;
          align-items: center;
          gap: 15px;
          margin-bottom: 1.5rem;
      }
      .stat-icon {
          width: 48px;
          height: 48px;
          border-radius: 10px;
          display: flex;
          align-items: center;
          justify-content: center;
          font-size: 1.5rem;
      }
      .stat-blue { background: #EFF6FF; color: #3B82F6; }
      .stat-green { background: #ECFDF5; color: #10B981; }
      .stat-purple { background: #F5F3FF; color: #8B5CF6; }
      .stat-orange { background: #FFF7ED; color: #F97316; }

      .stat-details h6 { color: #64748B; font-size: 0.75rem; margin-bottom: 2px; font-weight: 600; text-transform: uppercase; letter-spacing: 0.5px;}
      .stat-details h3 { color: #0F172A; font-size: 1.4rem; font-weight: 700; margin-bottom: 0; }

      /* Content Cards */
      .content-card {
          background: #fff;
          border-radius: 12px;
          box-shadow: 0 1px 3px rgba(0,0,0,0.05);
          border: 1px solid #E2E8F0;
          overflow: hidden;
          height: 100%;
          display: flex;
          flex-direction: column;
      }
      .card-header-modern {
          padding: 1.25rem;
          border-bottom: 1px solid #E2E8F0;
          background: #fff;
      }
      .card-header-modern h5 {
          margin: 0;
          font-size: 1rem;
          font-weight: 600;
          color: #0F172A;
      }

      /* Category List */
      .category-list {
          list-style: none;
          padding: 0;
          margin: 0;
          overflow-y: auto;
          flex-grow: 1;
      }
      .category-item {
          padding: 1rem 1.25rem;
          border-bottom: 1px solid #F1F5F9;
          display: flex;
          align-items: center;
          justify-content: space-between;
          text-decoration: none;
          color: #334155;
          transition: background 0.2s;
      }
      .category-item:hover {
          background: #F8FAFC;
          color: #3B82F6;
      }
      .category-item:last-child {
          border-bottom: none;
      }
      .category-info {
          display: flex;
          align-items: center;
          gap: 12px;
      }
      .category-icon {
          width: 32px;
          height: 32px;
          background: #F1F5F9;
          border-radius: 8px;
          display: flex;
          align-items: center;
          justify-content: center;
          color: #64748B;
      }
      .category-item:hover .category-icon {
          background: #EFF6FF;
          color: #3B82F6;
      }
      .category-name {
          font-weight: 500;
          font-size: 0.9rem;
      }
      .record-badge {
          background: #F1F5F9;
          color: #64748B;
          padding: 0.2rem 0.6rem;
          border-radius: 20px;
          font-size: 0.75rem;
          font-weight: 600;
      }

      /* Empty State */
      .empty-state {
          display: flex;
          flex-direction: column;
          align-items: center;
          justify-content: center;
          height: 100%;
          min-height: 400px;
          text-align: center;
          padding: 2rem;
      }
      .empty-icon {
          font-size: 4rem;
          color: #CBD5E1;
          margin-bottom: 1.5rem;
      }
      .empty-state h4 {
          color: #0F172A;
          font-weight: 600;
          margin-bottom: 0.5rem;
      }
      .empty-state p {
          color: #64748B;
          font-size: 0.9rem;
          max-width: 300px;
      }

      /* Recent Cards */
      .recent-section-title {
          font-size: 1.1rem;
          font-weight: 600;
          color: #0F172A;
          margin: 2rem 0 1rem 0;
      }
      .recent-card {
          background: #fff;
          border-radius: 10px;
          padding: 1rem;
          border: 1px solid #E2E8F0;
          display: flex;
          align-items: center;
          gap: 12px;
          transition: all 0.2s;
          text-decoration: none;
          color: inherit;
          box-shadow: 0 1px 2px rgba(0,0,0,0.02);
      }
      .recent-card:hover {
          border-color: #3B82F6;
          box-shadow: 0 4px 12px rgba(59,130,246,0.1);
          transform: translateY(-2px);
          color: #3B82F6;
      }
      .recent-icon {
          width: 40px;
          height: 40px;
          background: #F8FAFC;
          border-radius: 8px;
          display: flex;
          align-items: center;
          justify-content: center;
          color: #3B82F6;
          font-size: 1.2rem;
      }
      .recent-details h6 {
          margin: 0 0 2px 0;
          font-size: 0.9rem;
          font-weight: 600;
      }
      .recent-details span {
          font-size: 0.75rem;
          color: #64748B;
      }
  </style>
</head>
<body>
<div class="container-fluid p-0">
<div class="row g-0">
<!-- SIDEBAR MUST BE FIRST -->
<?php include 'sidebar.php'; ?>
<!-- MAIN CONTENT MUST BE SECOND -->
<div class="col-md-9 col-lg-10 p-4" style="height: 100vh; overflow-y: auto; background-color: #f4f7f6;">

  <div class="dashboard-wrapper">
      
      <!-- Page Header -->
      <div class="page-header">
          <h2><i class="fas fa-table text-primary"></i> All Table Data</h2>
          <p>Browse and manage all inventory records across asset categories</p>
      </div>

      <!-- Stat Cards -->
      <div class="row">
          <div class="col-md-3">
              <div class="stat-card">
                  <div class="stat-icon stat-blue"><i class="fas fa-database"></i></div>
                  <div class="stat-details">
                      <h6>Total Tables</h6>
                      <h3>15</h3>
                  </div>
              </div>
          </div>
          <div class="col-md-3">
              <div class="stat-card">
                  <div class="stat-icon stat-green"><i class="fas fa-layer-group"></i></div>
                  <div class="stat-details">
                      <h6>Active Categories</h6>
                      <h3>15</h3>
                  </div>
              </div>
          </div>
          <div class="col-md-3">
              <div class="stat-card">
                  <div class="stat-icon stat-purple"><i class="fas fa-chart-line"></i></div>
                  <div class="stat-details">
                      <h6>Total Records</h6>
                      <h3>12,485</h3>
                  </div>
              </div>
          </div>
          <div class="col-md-3">
              <div class="stat-card">
                  <div class="stat-icon stat-orange"><i class="far fa-clock"></i></div>
                  <div class="stat-details">
                      <h6>Last Updated</h6>
                      <h3>Today</h3>
                  </div>
              </div>
          </div>
      </div>

      <!-- Main Two-Column Layout -->
      <div class="row">
          <!-- Left Column: Available Categories -->
          <div class="col-lg-4 mb-4">
              <div class="content-card">
                  <div class="card-header-modern">
                      <h5>Available Categories</h5>
                  </div>
                  <ul class="category-list">
                      <?php foreach ($items as $item) : ?>
                          <a href="all_data.php?item=<?= strtolower($item) ?>" class="category-item">
                              <div class="category-info">
                                  <div class="category-icon">
                                      <i class="fas fa-folder"></i>
                                  </div>
                                  <span class="category-name"><?= str_replace('_', ' ', $item) ?></span>
                              </div>
                              <span class="record-badge"><i class="fas fa-chevron-right" style="font-size: 0.65rem;"></i></span>
                          </a>
                      <?php endforeach; ?>
                  </ul>
              </div>
          </div>
          
          <!-- Right Column: Empty State -->
          <div class="col-lg-8 mb-4">
              <div class="content-card">
                  <div class="empty-state">
                      <div class="empty-icon">
                          <i class="far fa-folder-open"></i>
                      </div>
                      <h4>No category selected</h4>
                      <p>Select a category from the left sidebar to view its comprehensive data records and master tables.</p>
                  </div>
              </div>
          </div>
      </div>

      <!-- Recently Accessed Categories -->
      <?php
      $recent_categories = isset($_SESSION['recent_categories']) ? $_SESSION['recent_categories'] : [];
      function timeAgo($timestamp) {
          $diff = time() - $timestamp;
          if ($diff < 60) return "Just now";
          if ($diff < 3600) return floor($diff / 60) . " mins ago";
          if ($diff < 86400) return floor($diff / 3600) . " hours ago";
          if ($diff < 172800) return "Yesterday";
          return floor($diff / 86400) . " days ago";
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
          'scrap' => 'fa-dumpster'
      ];
      ?>
      <h4 class="recent-section-title">Recently Accessed</h4>
      <div class="row">
          <?php if (empty($recent_categories)): ?>
              <div class="col-12"><p class="text-muted" style="font-size: 0.9rem;">No categories have been accessed yet.</p></div>
          <?php else: ?>
              <?php foreach ($recent_categories as $rc_item => $rc_time): ?>
                  <?php $icon = isset($icon_map[$rc_item]) ? $icon_map[$rc_item] : 'fa-folder'; ?>
                  <div class="col-md-3 mb-3">
                      <a href="all_data.php?item=<?= htmlspecialchars($rc_item) ?>" class="recent-card">
                          <div class="recent-icon"><i class="fas <?= $icon ?>"></i></div>
                          <div class="recent-details">
                              <h6><?= ucwords(str_replace('_', ' ', $rc_item)) ?></h6>
                              <span><?= timeAgo($rc_time) ?></span>
                          </div>
                      </a>
                  </div>
              <?php endforeach; ?>
          <?php endif; ?>
      </div>

  </div>

</div>
</div>
</div>
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0-alpha3/dist/js/bootstrap.bundle.min.js"></script>
<script src="https://code.jquery.com/jquery-3.6.0.min.js"></script>
<script src="js/employee_autofill.js"></script>
</body>
</html>

