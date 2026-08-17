<?php
session_start();
include 'config.php';

// Check if the user is logged in
if (!isset($_SESSION['logged_in']) || !$_SESSION['logged_in']) {
  header("Location: login.php");
  exit;
}

$is_admin = isset($_SESSION['is_admin']) && $_SESSION['is_admin'];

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
    $stmt = $pdo->query("SELECT category_id, COUNT(*) as cnt FROM assets WHERE delete_flag = 0 AND scrap_flag = 0 GROUP BY category_id");
    while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
        $asset_counts[$row['category_id']] = $row['cnt'];
    }
    // Scrap count
    $asset_counts['scrap'] = $pdo->query("SELECT COUNT(*) FROM assets WHERE scrap_flag = 1 AND delete_flag = 0")->fetchColumn();
} catch (Exception $e) {}

// Fetch dynamic top stats
try {
    $total_tables_count = count($categories_list);
    $active_categories_count = count($categories_list) - 1; // Exclude Scrap
    $total_records_count = $pdo->query("SELECT COUNT(*) FROM assets WHERE delete_flag = 0")->fetchColumn();
} catch (Exception $e) {
    $total_tables_count = 15;
    $active_categories_count = 15;
    $total_records_count = 0;
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <title>All Table Data</title>
  <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0-alpha3/dist/css/bootstrap.min.css" rel="stylesheet">
  <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0-beta3/css/all.min.css">
  <!-- DataTables CSS -->
  <link rel="stylesheet" href="https://cdn.datatables.net/1.13.6/css/dataTables.bootstrap5.min.css">
  <link rel="stylesheet" href="https://cdn.datatables.net/buttons/2.4.2/css/buttons.bootstrap5.min.css">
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
          border-left: 4px solid transparent;
      }
      .category-item:hover {
          background: #F8FAFC;
          color: #3B82F6;
      }
      .category-item:last-child {
          border-bottom: none;
      }
      .category-item.active-category {
          background: #EFF6FF !important;
          color: #3B82F6 !important;
          border-left: 4px solid #3B82F6;
      }
      .category-item.active-category .category-icon {
          background: #3B82F6 !important;
          color: #FFFFFF !important;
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
      .category-item.active-category .record-badge {
          background: #3B82F6;
          color: #FFFFFF;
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
                      <h3><?= $total_tables_count ?></h3>
                  </div>
              </div>
          </div>
          <div class="col-md-3">
              <div class="stat-card">
                  <div class="stat-icon stat-green"><i class="fas fa-layer-group"></i></div>
                  <div class="stat-details">
                      <h6>Active Categories</h6>
                      <h3><?= $active_categories_count ?></h3>
                  </div>
              </div>
          </div>
          <div class="col-md-3">
              <div class="stat-card">
                  <div class="stat-icon stat-purple"><i class="fas fa-chart-line"></i></div>
                  <div class="stat-details">
                      <h6>Total Records</h6>
                      <h3><?= number_format($total_records_count) ?></h3>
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
                      <?php foreach ($categories_list as $cat) : ?>
                          <?php
                          $cat_name = $cat['name'];
                          $cat_slug = $cat['slug'];
                          $cat_icon = $cat['icon_class'] ?? 'fas fa-folder';
                          $cat_id = $cat['id'];
                          $count = $asset_counts[$cat_id] ?? 0;
                          ?>
                          <a href="all_data.php?item=<?= htmlspecialchars($cat_slug) ?>" class="category-item">
                              <div class="category-info">
                                  <div class="category-icon">
                                      <i class="<?= htmlspecialchars($cat_icon) ?>"></i>
                                  </div>
                                  <span class="category-name"><?= htmlspecialchars($cat_name) ?></span>
                              </div>
                              <span class="record-badge"><?= number_format($count) ?></span>
                          </a>
                      <?php endforeach; ?>
                  </ul>
              </div>
          </div>
          
          <!-- Right Column: SPA Content Container -->
          <div class="col-lg-8 mb-4" id="rightPanel">
              <div class="content-card h-100">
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

<script>
function getUrlParameter(url, name) {
    name = name.replace(/[\[]/, '\\[').replace(/[\]]/, '\\]');
    var regex = new RegExp('[\\?&]' + name + '=([^&#]*)');
    var results = regex.exec(url);
    return results === null ? '' : decodeURIComponent(results[1].replace(/\+/g, ' '));
}

function loadCategoryData(url) {
    $('#rightPanel').html(
        '<div class="content-card h-100"><div class="empty-state"><div class="spinner-border text-primary" role="status" style="width: 3rem; height: 3rem;"><span class="visually-hidden">Loading...</span></div><h5 class="mt-3">Loading Category Records</h5><p class="text-muted">Fetching live inventory details from the master tables...</p></div></div>'
    );
    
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
    // Intercept category item clicks
    $('.category-item').on('click', function(e) {
        e.preventDefault();
        var href = $(this).attr('href');
        
        $('.category-item').removeClass('active-category');
        $(this).addClass('active-category');
        
        loadCategoryData(href);
    });

    // Intercept recent card clicks
    $('.recent-card').on('click', function(e) {
        e.preventDefault();
        var href = $(this).attr('href');
        
        var itemParam = getUrlParameter(href, 'item');
        if (itemParam) {
            $('.category-item').removeClass('active-category');
            $('.category-item').each(function() {
                if ($(this).attr('href').indexOf('item=' + itemParam) !== -1) {
                    $(this).addClass('active-category');
                }
            });
        }
        
        loadCategoryData(href);
    });
});
</script>
</body>
</html>
