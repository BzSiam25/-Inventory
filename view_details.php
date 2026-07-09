<?php
include 'config.php'; // Include database configuration

// Start the session to retrieve session data
session_start();
// Check if emp_id is set in the session
if (!isset($_SESSION['emp_id'])) {
  header("Location: login.php");
  exit();
}

$emp_id = $_SESSION['emp_id'];
$is_user = false;

$is_admin = isset($_SESSION['is_admin']) && $_SESSION['is_admin'];

try {
  $query = "SELECT COUNT(*) FROM users WHERE emp_id = :emp_id";
  $stmt = $pdo->prepare($query);
  $stmt->execute(['emp_id' => $emp_id]);
  $is_user = $stmt->fetchColumn() > 0;
} catch (PDOException $e) {
  $is_user = false;
}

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

$short_code = isset($_GET['company']) ? htmlspecialchars($_GET['company']) : null;
$company_name = isset($factory_names[$short_code]) ? $factory_names[$short_code] : 'Unknown Company';

// Updated labels with FontAwesome icons for the dashboard feel
$labels_tables = [
  'Server' => ['table' => 'server', 'icon' => 'fas fa-server'],
  'Laptop' => ['table' => 'laptop', 'icon' => 'fas fa-laptop'],
  'Desktop' => ['table' => 'desktop_pc', 'icon' => 'fas fa-desktop'],
  'Printer' => ['table' => 'printer', 'icon' => 'fas fa-print'],
  'Scanner' => ['table' => 'scanner', 'icon' => 'fas fa-qrcode'],
  'Router-AP' => ['table' => 'router_and_ap', 'icon' => 'fas fa-wifi'],
  'Switch' => ['table' => 'switch', 'icon' => 'fas fa-exchange-alt'],
  'CCTV' => ['table' => 'cctv', 'icon' => 'fas fa-camera'],
  'DVR-NVR' => ['table' => 'dvr_nvr', 'icon' => 'fas fa-video'],
  'Projector' => ['table' => 'projector', 'icon' => 'fas fa-film'],
  'PABX' => ['table' => 'pabx', 'icon' => 'fas fa-phone'],
  'Attendance' => ['table' => 'attendance_device', 'icon' => 'fas fa-fingerprint'],
];

$search_value = htmlspecialchars($_GET['search'] ?? '');
$search_table = '';
$table_data = [];
$paginated_data = [];

if (!empty($search_value)) {
  $normalized_search = strtolower(str_replace([' ', '-'], '_', $search_value));
  $search_table = $normalized_search;
  

  try {
    $query = "SHOW TABLES LIKE :table_pattern";
    $stmt = $pdo->prepare($query);
    $stmt->execute([':table_pattern' => $search_table . '%']);
    $matched_table = $stmt->fetchColumn();

    if ($matched_table) {
      $query = "SHOW COLUMNS FROM `$matched_table`";
      $stmt = $pdo->prepare($query);
      $stmt->execute();
      $columns = $stmt->fetchAll(PDO::FETCH_COLUMN);

      $excluded_columns = ['delete_flag', 'scrap_flag', 'location', 'created_at', 'updated_at', 'transfer_flag'];
      $selected_columns = array_diff($columns, $excluded_columns);

      if (!empty($selected_columns)) {
        $columns_list = implode(", ", array_map(fn($col) => "`$col`", $selected_columns));
        $query = "SELECT $columns_list FROM `$matched_table` WHERE (company_code = :company_code AND transfer_flag = 0 AND delete_flag = 0 AND scrap_flag = 0) OR (transfer_flag = 1 AND location = :company_code AND delete_flag = 0 AND scrap_flag = 0)";
        $stmt = $pdo->prepare($query);
        $stmt->execute([':company_code' => $short_code]);
        $table_data = $stmt->fetchAll(PDO::FETCH_ASSOC);
      }
    }
  } catch (PDOException $e) {}
}

$results_per_page = 12;
$total_results = count($table_data);
$total_pages = ceil($total_results / $results_per_page);
$page = isset($_GET['page']) ? (int)$_GET['page'] : 1;
$page = max(1, min($page, $total_pages));
$start_row = ($page - 1) * $results_per_page;
$paginated_data = array_slice($table_data, $start_row, $results_per_page);

$stats = [];
foreach ($labels_tables as $label => $config) {
  $table_name = $config['table'];
  $query = "SELECT COUNT(*) as total FROM `$table_name` WHERE ((company_code = :company_code AND transfer_flag = 0 AND delete_flag = 0 AND scrap_flag = 0) OR (transfer_flag = 1 AND location = :company_code AND delete_flag = 0 AND scrap_flag = 0))";
  try {
    $stmt = $pdo->prepare($query);
    $stmt->execute([':company_code' => $short_code]);
    $res = $stmt->fetch(PDO::FETCH_ASSOC);
    $stats[] = ['label' => $label, 'total' => $res['total'], 'icon' => $config['icon']];
  } catch (PDOException $e) {
    $stats[] = ['label' => $label, 'total' => 0, 'icon' => $config['icon']];
  }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>Inventory | <?= $company_name ?></title>
  <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0-alpha3/dist/css/bootstrap.min.css" rel="stylesheet">
  <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css" rel="stylesheet">
  <link href="https://fonts.googleapis.com/css2?family=Roboto:wght@300;400;500;700&display=swap" rel="stylesheet">
  <link rel="stylesheet" href="css/view_details.css">
</head>
<body>

  <div class="container-fluid">
    <!-- Slim Modern Header -->
    <header class="company-header">
      <div class="header-left">
        <a href="dashboard.php" class="back-button" title="Back to Dashboard">
          <i class="fas fa-chevron-left"></i>
        </a>
        <h3><?= $company_name ?> <span class="text-muted fw-normal">| Inventory System</span></h3>
      </div>
      <div class="header-right">
        <span class="badge bg-light text-dark border p-2 px-3 rounded-pill">
          <i class="far fa-calendar-alt me-2 text-primary"></i> <?= date('d M, Y') ?>
        </span>
      </div>
    </header>

    <!-- Stat Cards with Icons -->
    <div class="summary-grid">
      <?php foreach ($stats as $stat): ?>
        <div class="summary-card">
          <div class="d-flex justify-content-between align-items-start">
            <div>
              <h6><?= htmlspecialchars($stat['label']) ?></h6>
              <p><?= number_format($stat['total']) ?></p>
            </div>
            <i class="<?= $stat['icon'] ?> text-muted opacity-50" style="font-size: 1.25rem;"></i>
          </div>
        </div>
      <?php endforeach; ?>
    </div>

    <div class="main-content">
      <!-- Integrated Action Bar -->
      <div class="action-bar">
        <div class="btn-group-actions">
          <a href="item.php?company=<?= $short_code ?>&action=entry" class="btn-custom btn-entry">
            <i class="fas fa-plus me-2"></i> Entry
          </a>
          <a href="item.php?company=<?= $short_code ?>&action=view" class="btn-custom btn-view">
            <i class="fas fa-eye me-2"></i> View
          </a>
          <a href="item.php?company=<?= $short_code ?>&action=edit" class="btn-custom btn-edit">
            <i class="fas fa-edit me-2"></i> Edit
          </a>
          <a href="transfer_history.php" class="btn-custom btn-history">
            <i class="fas fa-history me-2"></i> Transfer History
          </a>
        </div>

        <div class="search-wrapper">
          <form method="GET" class="search-container-box">
            <input type="hidden" name="company" value="<?= $short_code ?>">
            <input type="text" name="search" value="<?= htmlspecialchars($_GET['search'] ?? '') ?>" placeholder="Search category (Laptop, Switch...)" required>
            <button type="submit" class="btn-search">
              <i class="fas fa-magnifying-glass"></i>
            </button>
          </form>
        </div>
      </div>

      <!-- Enhanced Table Section -->
      <?php if ($search_table): ?>
        <div class="table-responsive">
          <?php if (!empty($paginated_data)): ?>
            <table class="table">
              <thead>
                <tr>
                  <?php foreach (array_keys($paginated_data[0]) as $column): ?>
                    <th><?= str_replace('_', ' ', htmlspecialchars($column)) ?></th>
                  <?php endforeach; ?>
                </tr>
              </thead>
              <tbody>
                <?php foreach ($paginated_data as $row): ?>
                  <tr>
                    <?php foreach ($row as $column => $value): ?>
                      <td>
                        <?php if ($column === 'h_w_replace_history'): ?>
                          <button class="view-details-btn" data-details="<?= htmlspecialchars($value ?? '') ?>" data-bs-toggle="modal" data-bs-target="#detailsModal">History</button>
                        <?php else: ?>
                          <span class="<?= ($value === null || $value === '') ? 'text-muted italic' : '' ?>">
                            <?= isset($value) ? htmlspecialchars($value) : 'N/A' ?>
                          </span>
                        <?php endif; ?>
                      </td>
                    <?php endforeach; ?>
                  </tr>
                <?php endforeach; ?>
              </tbody>
            </table>
          <?php else: ?>
            <div class="py-5 text-center">
              <img src="https://illustrations.popsy.co/gray/searching.svg" alt="No data" style="height: 150px; margin-bottom: 1.5rem;">
              <h5 class="text-muted">No results found for "<?= htmlspecialchars($search_table) ?>"</h5>
              <p class="small text-muted">Try searching for a different category or check your spelling.</p>
            </div>
          <?php endif; ?>
        </div>

        <?php if ($total_pages > 1): ?>
          <nav>
            <ul class="pagination">
              <li class="page-item <?= ($page <= 1) ? 'disabled' : '' ?>">
                <a class="page-link" href="?company=<?= $short_code ?>&search=<?= $search_value ?>&page=<?= max(1, $page - 1) ?>"><i class="fas fa-chevron-left"></i></a>
              </li>
              <?php for ($i = 1; $i <= $total_pages; $i++): ?>
                <li class="page-item <?= ($i == $page) ? 'active' : '' ?>">
                  <a class="page-link" href="?company=<?= $short_code ?>&search=<?= $search_value ?>&page=<?= $i ?>"><?= $i ?></a>
                </li>
              <?php endfor; ?>
              <li class="page-item <?= ($page >= $total_pages) ? 'disabled' : '' ?>">
                <a class="page-link" href="?company=<?= $short_code ?>&search=<?= $search_value ?>&page=<?= min($total_pages, $page + 1) ?>"><i class="fas fa-chevron-right"></i></a>
              </li>
            </ul>
          </nav>
        <?php endif; ?>
      <?php else: ?>
        <div class="py-5 text-center">
          <div class="mb-4">
             <i class="fas fa-magnifying-glass-chart text-muted" style="font-size: 4rem;"></i>
          </div>
          <h5 class="fw-bold">Inventory Explorer</h5>
          <p class="text-muted mx-auto" style="max-width: 400px;">Please enter an asset category in the search field above to retrieve detailed reports and history.</p>
        </div>
      <?php endif; ?>
    </div>
  </div>

  <!-- Centered Modal -->
  <div class="modal fade" id="detailsModal" tabindex="-1">
    <div class="modal-dialog modal-dialog-centered">
      <div class="modal-content shadow-lg">
        <div class="modal-header">
          <h5 class="modal-title"><i class="fas fa-clock-rotate-left me-2 text-primary"></i> Maintenance History</h5>
          <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
        </div>
        <div class="modal-body p-4 fs-6 lh-base text-secondary" id="modalBodyContent">
          <!-- Details injected here -->
        </div>
        <div class="modal-footer border-0 pt-0">
          <button type="button" class="btn btn-light border fw-bold" data-bs-dismiss="modal">Close</button>
        </div>
      </div>
    </div>
  </div>

  </div>

  <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0-alpha3/dist/js/bootstrap.bundle.min.js"></script>
  <script>
    document.addEventListener("DOMContentLoaded", function() {
      document.querySelectorAll(".view-details-btn").forEach(button => {
        button.addEventListener("click", function() {
          const details = this.getAttribute("data-details");
          document.getElementById("modalBodyContent").innerText = details || "No maintenance history recorded for this asset.";
        });
      });
    });
  </script>
<script src="https://code.jquery.com/jquery-3.6.0.min.js"></script>
<script src="js/employee_autofill.js"></script>
</body>
</html>

