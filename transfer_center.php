<?php
// transfer_center.php - Perform asset transfers across companies/categories
include('config.php');

session_set_cookie_params([
    'lifetime' => 0,
    'path' => '/',
    'domain' => '',
    'secure' => false,
    'httponly' => true,
    'samesite' => 'Lax'
]);

session_start();
header("Cache-Control: no-cache, no-store, must-revalidate");
header("Pragma: no-cache");
header("Expires: 0");
if (!isset($_SESSION['emp_id'])) {
  header("Location: login.php");
  exit();
}
$emp_id = $_SESSION['emp_id'];

$factory_names = get_factory_names();

// Allowed category (table) names
$allowed_tables = [
    'laptop', 'server', 'printer', 'scanner', 'cctv', 'desktop_pc',
    'accessories_and_others', 'attendance_device', 'dvr_nvr',
    'pabx', 'photocopier', 'projector', 'router_and_ap', 'switch'
];

// Parse filters
$company_code = isset($_GET['company']) ? trim($_GET['company']) : '';
$category = isset($_GET['category']) ? strtolower(trim($_GET['category'])) : '';
$search_param = isset($_GET['search']) ? trim($_GET['search']) : '';
$page = max(1, intval($_GET['page'] ?? 1));
$records_per_page = 25;

if ($category !== '' && !in_array($category, $allowed_tables)) $category = '';
if ($company_code !== '' && !isset($factory_names[$company_code])) $company_code = '';

// -----------------------------
// Handle transfer POST
// -----------------------------
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['transfer']) && $_POST['transfer'] == 'true') {
    $purbani_serial_number = trim($_POST['purbani_serial_number'] ?? '');
    $new_company_code = trim($_POST['new_location'] ?? '');
    $post_category = strtolower(trim($_POST['category'] ?? ''));

    if ($purbani_serial_number === '' || $new_company_code === '' || !in_array($post_category, $allowed_tables)) {
        $_SESSION['message'] = "Invalid transfer request.";
        $_SESSION['alert_type'] = "danger";
        $back = "transfer_center.php?back=1";
    } else {
        $table_name = $post_category;
        try {
            // 1. Fetch existing item
            $stmt = $pdo->prepare("SELECT * FROM `$table_name` WHERE purbani_serial_number = :purbani_serial_number LIMIT 1");
            $stmt->execute([':purbani_serial_number' => $purbani_serial_number]);
            $item = $stmt->fetch(PDO::FETCH_ASSOC);

            if (!$item) {
                throw new Exception("Item not found.");
            }

            $old_company_code = $item['company_code'];
            $unique_code = $item['unique_code'];
            $serial_no = $item['serial_no'];
            $old_purbani_serial = $item['purbani_serial_number'];

            // 2. Generate new purbani_serial_number (keeping old serial_no / keep original serial)
            $check = $pdo->prepare("SELECT COUNT(*) FROM `$table_name` WHERE purbani_serial_number = :psn");
            $exists = true;
            $new_serial_no = $serial_no;
            while ($exists) {
                $check->execute([':psn' => "$new_company_code-$unique_code-$new_serial_no"]);
                if ($check->fetchColumn() > 0) {
                    $max_stmt = $pdo->prepare("SELECT MAX(serial_no) AS max_sn FROM `$table_name`");
                    $max_stmt->execute();
                    $max_result = $max_stmt->fetch();
                    $max_sn = (int)($max_result['max_sn'] ?? 0);
                    if ($max_sn >= $new_serial_no) {
                        $new_serial_no = $max_sn + 1;
                    } else {
                        $new_serial_no++;
                    }
                } else {
                    $exists = false;
                }
            }
            $new_purbani_serial = "$new_company_code-$unique_code-$new_serial_no";

            // 3. Update item (company_code, purbani_serial_number, location, transfer_flag)
            $update = $pdo->prepare("UPDATE `$table_name` SET company_code = :new_company, purbani_serial_number = :new_purbani, location = :new_company, transfer_flag = 1 WHERE purbani_serial_number = :old_purbani");
            $update->execute([
                ':new_company' => $new_company_code,
                ':new_purbani' => $new_purbani_serial,
                ':old_purbani' => $old_purbani_serial
            ]);

            // 4. Insert transfer history
            $insert = $pdo->prepare("
                INSERT INTO transfer_history (
                    transfer_date, from_company_code, to_location, category,
                    purbani_serial_number, serial_no, emp_id
                ) VALUES (
                    NOW(), :from_code, :to_code, :category,
                    :old_purbani, :serial_no, :emp_id
                )
            ");
            $insert->execute([
                ':from_code' => $old_company_code,
                ':to_code' => $new_company_code,
                ':category' => $table_name,
                ':old_purbani' => $old_purbani_serial,
                ':serial_no' => $new_serial_no,
                ':emp_id' => $emp_id
            ]);

            require_once 'notification_helper.php';
            create_notification(
                $pdo,
                'Transfer',
                'Asset Transferred',
                "Transferred asset (PSN: {$old_purbani_serial}) from {$old_company_code} to {$new_company_code}",
                $old_purbani_serial,
                'Transfer',
                null,
                $emp_id ?? 'Admin User',
                'transfer_history.php'
            );

            $_SESSION['message'] = "Asset transferred successfully to " . $new_company_code . ".";
            $_SESSION['alert_type'] = "success";
        } catch (Exception $e) {
            $_SESSION['message'] = "Transfer failed: " . $e->getMessage();
            $_SESSION['alert_type'] = "danger";
        }
    }
    $back = $_POST['return_url'] ?? 'transfer_center.php';
    header("Location: $back");
    exit;
}

// -------------------------
// Build query conditions
// -------------------------
$conditions = [];
$bindings = [];
if ($company_code !== '') {
    $conditions[] = "(company_code = :company_code AND transfer_flag = 0 AND delete_flag = 0 AND scrap_flag = 0) OR (location = :company_code AND delete_flag = 0 AND scrap_flag = 0)";
    $bindings[':company_code'] = $company_code;
} else {
    $conditions[] = "(transfer_flag = 0 AND delete_flag = 0 AND scrap_flag = 0)";
}
if ($category !== '') {
    $table_name = $category;
} else {
    $table_name = 'laptop';
}
if ($search_param !== '') {
    $conditions[] = "(purbani_serial_number LIKE :search OR prd_serial_number LIKE :search OR brand_model LIKE :search OR existing_user LIKE :search)";
    $bindings[':search'] = "%$search_param%";
}
$where_clause = implode(' AND ', $conditions);

$items = [];
$total_pages = 1;
$total_records = 0;
if ($table_name !== '') {
    $count_sql = "SELECT COUNT(*) FROM `$table_name` WHERE $where_clause";
    $count_stmt = $pdo->prepare($count_sql);
    foreach ($bindings as $k => $v) $count_stmt->bindValue($k, $v);
    $count_stmt->execute();
    $total_records = (int)$count_stmt->fetchColumn();
    $total_pages = max(1, (int)ceil($total_records / $records_per_page));
    $offset = ($page - 1) * $records_per_page;

    $data_sql = "SELECT * FROM `$table_name` WHERE $where_clause ORDER BY purbani_serial_number ASC LIMIT $offset, $records_per_page";
    $stmt = $pdo->prepare($data_sql);
    foreach ($bindings as $k => $val) $stmt->bindValue($k, $val);
    $stmt->execute();
    $items = $stmt->fetchAll(PDO::FETCH_ASSOC);
}

$message = $_SESSION['message'] ?? '';
$alert_type = $_SESSION['alert_type'] ?? '';
unset($_SESSION['message'], $_SESSION['alert_type']);
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>Transfer Center — IT Asset Management</title>
  <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0-alpha1/dist/css/bootstrap.min.css" rel="stylesheet">
  <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.7.2/css/all.min.css" />
  <link rel="stylesheet" href="css/transfer.css">
  <style>
    .table-container { max-height: 62vh; overflow-y: auto; overflow-x: auto; border: 1px solid var(--border-color); border-radius: 8px; }
    .asset-table { min-width: 1200px; }
    .asset-table th, .asset-table td { white-space: nowrap; }
    .asset-table th { position: sticky !important; top: 0; z-index: 10; background-color: #f4f4f4 !important; border-bottom: 2px solid var(--border-color) !important; }
    .transfer-btn { white-space: nowrap; }
  </style>
</head>
<body>
<div class="container-fluid p-0">
  <div class="row g-0">
    <?php include 'sidebar.php'; ?>

    <div class="col-md-9 col-lg-10 main-content">
      <div class="dashboard-header d-flex justify-content-between align-items-center">
        <div>
          <h1 class="dashboard-title"><i class="fas fa-exchange-alt text-primary"></i> Transfer Center</h1>
          <p class="dashboard-subtitle">Select a company and category, then transfer an asset to another location.</p>
        </div>
      </div>

      <?php if ($message): ?>
        <div class="alert alert-<?= $alert_type === 'success' ? 'success' : ($alert_type === 'danger' ? 'danger' : ($alert_type === 'warning' ? 'warning' : 'info')) ?> alert-dismissible fade show" role="alert">
          <?= htmlspecialchars($message) ?>
          <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
        </div>
      <?php endif; ?>

      <!-- Filter Card -->
      <div class="filter-card">
        <form method="GET" action="" id="searchForm">
          <div class="enterprise-search-group">
            <div class="search-input-wrapper">
              <i class="fas fa-search"></i>
              <input type="text" name="search" class="form-control" placeholder="Search by Purbani Serial, Product Serial, Brand, Model, Existing User..." value="<?= htmlspecialchars($search_param) ?>">
            </div>
            <button type="submit" class="btn btn-primary">Search</button>
          </div>

          <div class="filter-grid">
            <div class="filter-item">
              <label for="company">Company</label>
              <select name="company" id="company" onchange="this.form.submit()">
                <option value="">All Companies</option>
                <?php
                foreach ($factory_names as $code => $name) {
                  $selected = ($company_code === $code) ? 'selected' : '';
                  echo "<option value='{$code}' {$selected}>{$name} ({$code})</option>";
                }
                ?>
              </select>
            </div>

            <div class="filter-item">
              <label for="category">Category</label>
              <select name="category" id="category" onchange="this.form.submit()">
                <option value="">All Categories</option>
                <option value="laptop" <?= ($category === 'laptop') ? 'selected' : '' ?>>Laptop</option>
                <option value="server" <?= ($category === 'server') ? 'selected' : '' ?>>Server</option>
                <option value="desktop_pc" <?= ($category === 'desktop_pc') ? 'selected' : '' ?>>Desktop PC</option>
                <option value="printer" <?= ($category === 'printer') ? 'selected' : '' ?>>Printer</option>
                <option value="scanner" <?= ($category === 'scanner') ? 'selected' : '' ?>>Scanner</option>
                <option value="router_and_ap" <?= ($category === 'router_and_ap') ? 'selected' : '' ?>>Router & AP</option>
                <option value="switch" <?= ($category === 'switch') ? 'selected' : '' ?>>Switch</option>
                <option value="photocopier" <?= ($category === 'photocopier') ? 'selected' : '' ?>>Photocopier</option>
                <option value="dvr_nvr" <?= ($category === 'dvr_nvr') ? 'selected' : '' ?>>DVR-NVR</option>
                <option value="cctv" <?= ($category === 'cctv') ? 'selected' : '' ?>>CCTV Camera</option>
                <option value="projector" <?= ($category === 'projector') ? 'selected' : '' ?>>Projector</option>
                <option value="pabx" <?= ($category === 'pabx') ? 'selected' : '' ?>>PABX</option>
                <option value="attendance_device" <?= ($category === 'attendance_device') ? 'selected' : '' ?>>Attendance Device</option>
                <option value="accessories_and_others" <?= ($category === 'accessories_and_others') ? 'selected' : '' ?>>Accessories</option>
              </select>
            </div>

            <div class="filter-item filter-actions">
              <a href="transfer_center.php" class="btn btn-enterprise w-100"><i class="fas fa-sync-alt"></i> Reset</a>
            </div>
          </div>
        </form>
      </div>

      <!-- Assets Table -->
      <div class="filter-card mt-3">
        <div class="d-flex justify-content-between align-items-center mb-2">
          <h5 class="mb-0"><i class="fas fa-box-open text-primary"></i> Assets Ready for Transfer</h5>
          <span class="text-muted"><?= number_format($total_records) ?> asset(s) found</span>
        </div>

        <?php if (!empty($items)): ?>
          <div class="table-container">
            <table class="table table-hover table-bordered align-middle asset-table" id="assetTable">
              <thead>
                <tr>
                  <th>Company</th>
                  <th>Unique Code</th>
                  <th>Purbani Serial</th>
                  <th>Product Serial</th>
                  <th>Item Name</th>
                  <th>Brand / Model</th>
                  <th>Existing User</th>
                  <th>Location</th>
                  <th class="text-center">Action</th>
                </tr>
              </thead>
              <tbody>
                <?php foreach ($items as $item): ?>
                  <tr>
                    <td><?= htmlspecialchars($item['company_code'] ?? '') ?></td>
                    <td><?= htmlspecialchars($item['unique_code'] ?? '') ?></td>
                    <td><?= htmlspecialchars($item['purbani_serial_number'] ?? '') ?></td>
                    <td><?= htmlspecialchars($item['prd_serial_number'] ?? '') ?></td>
                    <td><?= htmlspecialchars($item['item_name'] ?? '') ?></td>
                    <td><?= htmlspecialchars($item['brand_model'] ?? '') ?></td>
                    <td><?= htmlspecialchars($item['existing_user'] ?? '') ?></td>
                    <td><?= htmlspecialchars($item['location'] ?? $item['company_code'] ?? '') ?></td>
                    <td class="text-center">
                      <button type="button" class="btn btn-primary btn-sm"
                              data-bs-toggle="modal" data-bs-target="#transferModal"
                              data-purbani="<?= htmlspecialchars($item['purbani_serial_number'] ?? '') ?>"
                              data-company="<?= htmlspecialchars($item['company_code'] ?? '') ?>"
                              data-category="<?= htmlspecialchars($table_name) ?>"
                              data-return="<?= htmlspecialchars($_SERVER['REQUEST_URI']) ?>">
                        <i class="fas fa-exchange-alt"></i> Transfer
                      </button>
                    </td>
                  </tr>
                <?php endforeach; ?>
              </tbody>
            </table>
          </div>

          <!-- Pagination -->
          <?php if ($total_pages > 1): ?>
            <nav aria-label="Page navigation" class="mt-3">
              <ul class="pagination justify-content-center">
                <li class="page-item <?= ($page <= 1) ? 'disabled' : '' ?>">
                  <a class="page-link" href="?page=<?= $page - 1 ?>&company=<?= urlencode($company_code) ?>&category=<?= urlencode($category) ?>&search=<?= urlencode($search_param) ?>">&laquo;</a>
                </li>
                <?php for ($i = 1; $i <= $total_pages; $i++): ?>
                  <li class="page-item <?= ($i === $page) ? 'active' : '' ?>">
                    <a class="page-link" href="?page=<?= $i ?>&company=<?= urlencode($company_code) ?>&category=<?= urlencode($category) ?>&search=<?= urlencode($search_param) ?>"><?= $i ?></a>
                  </li>
                <?php endfor; ?>
                <li class="page-item <?= ($page >= $total_pages) ? 'disabled' : '' ?>">
                  <a class="page-link" href="?page=<?= $page + 1 ?>&company=<?= urlencode($company_code) ?>&category=<?= urlencode($category) ?>&search=<?= urlencode($search_param) ?>">&raquo;</a>
                </li>
              </ul>
            </nav>
          <?php endif; ?>
        <?php else: ?>
          <div class="text-center py-5 text-muted">
            <i class="fas fa-inbox fa-2x mb-2"></i>
            <p class="mb-0">No assets found matching your filters.</p>
          </div>
        <?php endif; ?>
      </div>
    </div>
  </div>
</div>

<!-- Transfer Modal -->
<div class="modal fade" id="transferModal" tabindex="-1" aria-labelledby="transferModalLabel" aria-hidden="true">
  <div class="modal-dialog">
    <div class="modal-content">
      <form id="transferForm" method="POST" action="transfer_center.php">
        <input type="hidden" name="transfer" value="true">
        <input type="hidden" name="purbani_serial_number" id="transferPurbani">
        <input type="hidden" name="category" id="transferCategory">
        <input type="hidden" name="return_url" id="transferReturn">
        <div class="modal-header">
          <h5 class="modal-title" id="transferModalLabel">Transfer Item</h5>
          <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
        </div>
        <div class="modal-body">
          <div class="mb-3">
            <label class="form-label">Asset (Purbani Serial)</label>
            <input type="text" class="form-control" id="transferPurbaniDisplay" readonly>
          </div>
          <div class="mb-3">
            <label for="transferLocation" class="form-label">Select New Location</label>
            <select class="form-control" id="transferLocation" name="new_location" required>
              <?php
              foreach ($factory_names as $fc => $fname) {
                echo "<option value='{$fc}'>{$fname} ({$fc})</option>";
              }
              ?>
            </select>
          </div>
        </div>
        <div class="modal-footer">
          <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
          <button type="submit" class="btn btn-primary">Transfer</button>
        </div>
      </form>
    </div>
  </div>
</div>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0-alpha1/dist/js/bootstrap.bundle.min.js"></script>
<script>
document.addEventListener('DOMContentLoaded', () => {
  const modal = document.getElementById('transferModal');
  modal.addEventListener('show.bs.modal', (event) => {
    const btn = event.relatedTarget;
    const currentCompany = btn.getAttribute('data-company');
    document.getElementById('transferPurbani').value = btn.getAttribute('data-purbani');
    document.getElementById('transferCategory').value = btn.getAttribute('data-category');
    document.getElementById('transferReturn').value = btn.getAttribute('data-return');
    document.getElementById('transferPurbaniDisplay').value = btn.getAttribute('data-purbani');
    const sel = document.getElementById('transferLocation');
    sel.innerHTML = '';
    const options = <?= json_encode($factory_names) ?>;
    for (const [code, name] of Object.entries(options)) {
      if (code === currentCompany) continue;
      const opt = document.createElement('option');
      opt.value = code;
      opt.textContent = name + ' (' + code + ')';
      sel.appendChild(opt);
    }
  });
});
</script>
</body>
</html>