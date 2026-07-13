<?php
include 'config.php';
session_start();
if (!isset($_SESSION['emp_id'])) {
  header("Location: login.php");
  exit();
}

$emp_id = $_SESSION['emp_id'];
$is_admin = isset($_SESSION['is_admin']) && $_SESSION['is_admin'];

$factory_names = [
  'HO' => 'Head Office',
  'STML' => 'Shohagpur Textiles Mills LTD.',
  'KSML' => 'Karim Spinning Mills LTD.',
  'KTL' => 'Karim Textile LTD.',
  'PFL' => 'Purbani Fabrics LTD.',
  'PYDL' => 'Purbani Yarn Dyeing LTD.',
  'PRSL' => 'Purbani Rotor Spinning LTD.',
  'PSSL' => 'Purbani Synthetic Spinning LTD.',
  'PFS' => 'Purbani Fashion LTD.',
];

$short_code = isset($_GET['company']) ? htmlspecialchars($_GET['company']) : 'HO';
$company_name = isset($factory_names[$short_code]) ? $factory_names[$short_code] : 'Unknown Company';

// Fetch User Info to pass to header.php
$current_user_name = "User";
$current_user_role = $is_admin ? "Super Admin" : "Employee";
try {
  if ($is_admin) {
    $stmt_user = $pdo->prepare("SELECT name FROM admin WHERE emp_id = ?");
    $stmt_user->execute([$emp_id]);
    if ($row = $stmt_user->fetch(PDO::FETCH_ASSOC)) {
      $current_user_name = $row['name'];
    }
  } else {
    $stmt_user = $pdo->prepare("SELECT name, designation FROM employee_info WHERE emp_id = ?");
    $stmt_user->execute([$emp_id]);
    if ($row = $stmt_user->fetch(PDO::FETCH_ASSOC)) {
      $current_user_name = $row['name'];
      $current_user_role = $row['designation'] ? $row['designation'] : "Employee";
    }
  }
} catch (PDOException $e) {}

$labels_tables = [
  'Server' => ['table' => 'server', 'icon' => 'fas fa-server', 'color' => '#8b5cf6', 'bg' => 'rgba(139, 92, 246, 0.08)'],
  'Laptop' => ['table' => 'laptop', 'icon' => 'fas fa-laptop', 'color' => '#3b82f6', 'bg' => 'rgba(59, 130, 246, 0.08)'],
  'Desktop-PC' => ['table' => 'desktop_pc', 'icon' => 'fas fa-desktop', 'color' => '#10b981', 'bg' => 'rgba(16, 185, 129, 0.08)'],
  'Printer' => ['table' => 'printer', 'icon' => 'fas fa-print', 'color' => '#f97316', 'bg' => 'rgba(249, 115, 22, 0.08)'],
  'Scanner' => ['table' => 'scanner', 'icon' => 'fas fa-qrcode', 'color' => '#8b5cf6', 'bg' => 'rgba(139, 92, 246, 0.08)'],
  'Router & AP' => ['table' => 'router_and_ap', 'icon' => 'fas fa-wifi', 'color' => '#06b6d4', 'bg' => 'rgba(6, 182, 212, 0.08)'],
  'Switch' => ['table' => 'switch', 'icon' => 'fas fa-exchange-alt', 'color' => '#3b82f6', 'bg' => 'rgba(59, 130, 246, 0.08)'],
  'Photocopier' => ['table' => 'photocopier', 'icon' => 'fas fa-copy', 'color' => '#a855f7', 'bg' => 'rgba(168, 85, 247, 0.08)'],
  'CCTV' => ['table' => 'cctv', 'icon' => 'fas fa-camera', 'color' => '#ef4444', 'bg' => 'rgba(239, 68, 68, 0.08)'],
  'DVR-NVR' => ['table' => 'dvr_nvr', 'icon' => 'fas fa-video', 'color' => '#10b981', 'bg' => 'rgba(16, 184, 166, 0.08)'],
  'Projector' => ['table' => 'projector', 'icon' => 'fas fa-film', 'color' => '#f97316', 'bg' => 'rgba(249, 115, 22, 0.08)'],
  'PABX' => ['table' => 'pabx', 'icon' => 'fas fa-phone', 'color' => '#8b5cf6', 'bg' => 'rgba(139, 92, 246, 0.08)'],
  'Attendance Device' => ['table' => 'attendance_device', 'icon' => 'fas fa-fingerprint', 'color' => '#64748b', 'bg' => 'rgba(100, 116, 139, 0.08)'],
  'Accessories & Others' => ['table' => 'accessories_and_others', 'icon' => 'fas fa-tools', 'color' => '#475569', 'bg' => 'rgba(71, 85, 105, 0.08)'],
];

// 1. Gather all additions across all categories for this company
$all_additions = [];
foreach ($labels_tables as $category => $config) {
  $table = $config['table'];
  try {
    $stmt = $pdo->prepare("
      SELECT :category AS category, t.purbani_serial_number, 
             t.created_at AS date_added, 'added' AS action,
             COALESCE(u.name, a.name) AS emp_name,
             t.company_code AS from_location,
             t.location AS to_location
      FROM `$table` t
      LEFT JOIN users u ON t.emp_id = u.emp_id
      LEFT JOIN admin a ON t.emp_id = a.emp_id
      WHERE (t.company_code = :company AND t.delete_flag = 0 AND t.scrap_flag = 0)
    ");
    $stmt->execute([':company' => $short_code, ':category' => $category]);
    while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
      $all_additions[] = $row;
    }
  } catch (PDOException $e) {}
}

// 2. Gather all transfers involving this company
$all_transfers = [];
try {
  $stmt = $pdo->prepare("
    SELECT th.category, th.purbani_serial_number, th.transfer_date AS date_added, 'transferred' AS action,
           COALESCE(u.name, a.name) AS emp_name, th.from_company_code AS from_location, th.to_location
    FROM transfer_history th
    LEFT JOIN users u ON th.emp_id = u.emp_id
    LEFT JOIN admin a ON th.emp_id = a.emp_id
    WHERE th.from_company_code = :company OR th.to_location = :company 
  ");
  $stmt->execute([':company' => $short_code]);
  $all_transfers = $stmt->fetchAll(PDO::FETCH_ASSOC);
} catch (PDOException $e) {}

// Merge lists
$all_activities = array_merge($all_additions, $all_transfers);

// Sort by date_added DESC
usort($all_activities, function($a, $b) {
  return strcmp($b['date_added'], $a['date_added']);
});

// Search Filter
$search_param = isset($_GET['search']) ? trim($_GET['search']) : '';
if ($search_param !== '') {
  $all_activities = array_filter($all_activities, function($item) use ($search_param) {
    return stripos($item['purbani_serial_number'], $search_param) !== false ||
           stripos($item['category'], $search_param) !== false ||
           stripos($item['emp_name'], $search_param) !== false ||
           stripos($item['action'], $search_param) !== false;
  });
}

// Action Filter
$action_filter = isset($_GET['action_filter']) ? trim($_GET['action_filter']) : '';
if ($action_filter !== '') {
  $all_activities = array_filter($all_activities, function($item) use ($action_filter) {
    return $item['action'] === $action_filter;
  });
}

// AJAX CSV Export Request
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_SERVER['HTTP_X_REQUESTED_WITH'])) {
  $csvOutput = "Date & Time,Category,Purbani Serial Number,Action,Description,Performed By\n";
  foreach ($all_activities as $row) {
    $date_formatted = date('d-M-Y h:i A', strtotime($row['date_added']));
    $desc = ($row['action'] === 'transferred') 
      ? "Transferred from " . $row['from_location'] . " to " . $row['to_location']
      : "New asset registered at " . $company_name;
    
    $csvOutput .= '"' . $date_formatted . '","' . $row['category'] . '","' .
      $row['purbani_serial_number'] . '","' . ucfirst($row['action']) . '","' .
      $desc . '","' . ($row['emp_name'] ?? 'Admin User') . "\"\n";
  }

  header('Content-Type: text/csv');
  header('Content-Disposition: attachment;filename="activity_history_' . $short_code . '.csv"');
  echo $csvOutput;
  exit;
}

// Pagination logic
$total_records = count($all_activities);
$records_per_page = 15;
$total_pages = ceil($total_records / $records_per_page);
$current_page = isset($_GET['page']) && is_numeric($_GET['page']) ? (int)$_GET['page'] : 1;
$current_page = max(1, min($current_page, $total_pages));
$offset = ($current_page - 1) * $records_per_page;
$paginated_activities = array_slice($all_activities, $offset, $records_per_page);
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>Activity History | <?= $company_name ?></title>
  <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0-alpha3/dist/css/bootstrap.min.css" rel="stylesheet">
  <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css" rel="stylesheet">
  <link rel="stylesheet" href="css/view_details.css">
  <style>
    /* Styling extension to handle page layouts */
    .btn-back-details {
      display: inline-flex;
      align-items: center;
      gap: 0.5rem;
      padding: 0.5rem 1rem;
      border-radius: 8px;
      background: #f1f5f9;
      color: #0f172a;
      text-decoration: none !important;
      font-weight: 600;
      font-size: 0.85rem;
      border: 1px solid #e2e8f0;
      transition: all 0.2s ease;
    }
    .btn-back-details:hover {
      background: #e2e8f0;
      transform: translateX(-3px);
    }
    .badge-action {
      font-weight: 700;
      font-size: 0.75rem;
      padding: 0.35rem 0.65rem;
      border-radius: 6px;
      text-transform: uppercase;
      letter-spacing: 0.03em;
    }
    .badge-added {
      background: rgba(16, 185, 129, 0.08);
      color: #10b981;
    }
    .badge-transferred {
      background: rgba(245, 158, 11, 0.08);
      color: #f59e0b;
    }
    .action-filter-select {
      background: #f8fafc;
      border: 1px solid #e2e8f0;
      border-radius: 10px;
      padding: 0.5rem 1rem;
      font-size: 0.875rem;
      font-weight: 600;
      color: #475569;
      outline: none;
      transition: all 0.2s ease;
    }
    .action-filter-select:focus {
      border-color: #3b82f6;
      background: #ffffff;
    }
  </style>
  <script>
    function downloadCSV() {
      const url = new URL(window.location.href);
      const searchQuery = url.searchParams.get('search') || '';
      const filterQuery = url.searchParams.get('action_filter') || '';
      const companyQuery = url.searchParams.get('company') || 'HO';

      const fetchUrl = `${url.pathname}?company=${encodeURIComponent(companyQuery)}&search=${encodeURIComponent(searchQuery)}&action_filter=${encodeURIComponent(filterQuery)}`;

      fetch(fetchUrl, {
          method: 'POST',
          headers: {
            'X-Requested-With': 'XMLHttpRequest'
          }
        })
        .then(response => response.text())
        .then(csv => {
          const blob = new Blob([csv], {
            type: 'text/csv'
          });
          const link = document.createElement('a');
          link.href = URL.createObjectURL(blob);
          link.download = `activity_history_${companyQuery}.csv`;
          document.body.appendChild(link);
          link.click();
          document.body.removeChild(link);
        })
        .catch(error => console.error('Error:', error));
    }
  </script>
</head>
<body>

<div class="container-fluid p-0">
  <div class="row g-0">
    <!-- SIDEBAR -->
    <?php include 'sidebar.php'; ?>

    <!-- MAIN CONTENT -->
    <div class="col-md-9 col-lg-10 p-0 d-flex flex-column" style="height: 100vh; background-color: #f8fafc;">
      
      <?php 
      // Set variables for header.php
      $page_title = $company_name . " | Activity History";
      include 'header.php'; 
      ?>

      <!-- CONTENT BODY (Scrollable container) -->
      <div class="content-body" style="flex: 1; overflow-y: auto; padding: 2rem 3rem;">
        
        <!-- Header Controls -->
        <div class="d-flex justify-content-between align-items-center mb-4 flex-wrap gap-3">
          <div class="d-flex align-items-center gap-3">
            <a href="view_details.php?company=<?= $short_code ?>" class="btn-back-details">
              <i class="fas fa-chevron-left"></i> Back to Dashboard
            </a>
            <button onclick="downloadCSV()" class="btn btn-outline-success fw-bold d-flex align-items-center gap-2" style="border-radius:10px; padding: 0.5rem 1rem; font-size:0.85rem;">
              <i class="fas fa-file-excel"></i> Export CSV
            </button>
          </div>
          <div class="d-flex align-items-center gap-2">
            <h5 class="m-0 fw-bold text-slate">Filter Action:</h5>
            <form method="GET" action="" id="filterForm">
              <input type="hidden" name="company" value="<?= $short_code ?>">
              <input type="hidden" name="search" value="<?= htmlspecialchars($search_param) ?>">
              <select name="action_filter" class="action-filter-select" onchange="document.getElementById('filterForm').submit();">
                <option value="">All Actions</option>
                <option value="added" <?= $action_filter === 'added' ? 'selected' : '' ?>>Additions</option>
                <option value="transferred" <?= $action_filter === 'transferred' ? 'selected' : '' ?>>Transfers</option>
              </select>
            </form>
          </div>
        </div>

        <div class="main-content">
          <!-- Action Bar (Search container) -->
          <div class="action-bar mb-4">
            <div class="search-wrapper w-100" style="max-width: 100%;">
              <form method="GET" class="search-container-box">
                <input type="hidden" name="company" value="<?= $short_code ?>">
                <input type="hidden" name="action_filter" value="<?= htmlspecialchars($action_filter) ?>">
                <input type="text" name="search" value="<?= htmlspecialchars($search_param) ?>" placeholder="Search by Serial Number, Category, or Employee..." style="width: 100%;">
                <button type="submit" class="btn-search">
                  <i class="fas fa-magnifying-glass"></i>
                </button>
              </form>
            </div>
          </div>

          <!-- Table Container -->
          <div class="table-responsive">
            <?php if (!empty($paginated_activities)): ?>
              <table class="table">
                <thead>
                  <tr>
                    <th>Date & Time</th>
                    <th>Category</th>
                    <th>Purbani Serial</th>
                    <th>Action</th>
                    <th>Description</th>
                    <th>Performed By</th>
                  </tr>
                </thead>
                <tbody>
                  <?php foreach ($paginated_activities as $row): ?>
                    <tr>
                      <td class="fw-semibold text-slate">
                        <?= date('d M, Y', strtotime($row['date_added'])) ?>
                        <div class="small text-muted fw-normal"><?= date('h:i A', strtotime($row['date_added'])) ?></div>
                      </td>
                      <td>
                        <span class="d-inline-flex align-items-center gap-2">
                          <?php if (isset($labels_tables[$row['category']])): ?>
                            <span class="icon-wrapper" style="width:28px; height:28px; font-size:0.75rem; background-color: <?= $labels_tables[$row['category']]['bg'] ?>; color: <?= $labels_tables[$row['category']]['color'] ?>;">
                              <i class="<?= $labels_tables[$row['category']]['icon'] ?>"></i>
                            </span>
                          <?php else: ?>
                            <span class="icon-wrapper bg-light text-muted" style="width:28px; height:28px; font-size:0.75rem;">
                              <i class="fas fa-exchange-alt"></i>
                            </span>
                          <?php endif; ?>
                          <?= htmlspecialchars($row['category']) ?>
                        </span>
                      </td>
                      <td class="fw-bold text-dark"><?= htmlspecialchars($row['purbani_serial_number']) ?></td>
                      <td>
                        <?php if ($row['action'] === 'transferred'): ?>
                          <span class="badge-action badge-transferred">Transfer</span>
                        <?php else: ?>
                          <span class="badge-action badge-added">Addition</span>
                        <?php endif; ?>
                      </td>
                      <td class="text-secondary">
                        <?php if ($row['action'] === 'transferred'): ?>
                          Transferred from <strong><?= htmlspecialchars($row['from_location']) ?></strong> to <strong><?= htmlspecialchars($row['to_location']) ?></strong>
                        <?php else: ?>
                          New asset registered at <?= htmlspecialchars($company_name) ?>
                        <?php endif; ?>
                      </td>
                      <td class="fw-semibold text-slate"><?= htmlspecialchars($row['emp_name'] ?? 'Admin User') ?></td>
                    </tr>
                  <?php endforeach; ?>
                </tbody>
              </table>
            <?php else: ?>
              <div class="py-5 text-center">
                <div class="mb-4">
                  <i class="fas fa-history text-muted" style="font-size: 4rem; opacity:0.3;"></i>
                </div>
                <h5 class="fw-bold">No Activity Records Found</h5>
                <p class="text-muted mx-auto" style="max-width: 400px;">There are no asset additions or transfers registered for this company matching your filter.</p>
              </div>
            <?php endif; ?>
          </div>

          <!-- Pagination -->
          <?php if ($total_pages > 1): ?>
            <nav>
              <ul class="pagination">
                <li class="page-item <?= ($current_page <= 1) ? 'disabled' : '' ?>">
                  <a class="page-link" href="?company=<?= $short_code ?>&search=<?= urlencode($search_param) ?>&action_filter=<?= urlencode($action_filter) ?>&page=<?= max(1, $current_page - 1) ?>"><i class="fas fa-chevron-left"></i></a>
                </li>
                <?php for ($i = 1; $i <= $total_pages; $i++): ?>
                  <li class="page-item <?= ($i == $current_page) ? 'active' : '' ?>">
                    <a class="page-link" href="?company=<?= $short_code ?>&search=<?= urlencode($search_param) ?>&action_filter=<?= urlencode($action_filter) ?>&page=<?= $i ?>"><?= $i ?></a>
                  </li>
                <?php endfor; ?>
                <li class="page-item <?= ($current_page >= $total_pages) ? 'disabled' : '' ?>">
                  <a class="page-link" href="?company=<?= $short_code ?>&search=<?= urlencode($search_param) ?>&action_filter=<?= urlencode($action_filter) ?>&page=<?= min($total_pages, $current_page + 1) ?>"><i class="fas fa-chevron-right"></i></a>
                </li>
              </ul>
            </nav>
          <?php endif; ?>
        </div>

      </div> <!-- End content-body -->
    </div> <!-- End col-md-9 -->
  </div> <!-- End row -->
</div> <!-- End container-fluid -->

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0-alpha3/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>
