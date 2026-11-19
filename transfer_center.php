<?php
// transfer_center.php - Perform asset transfers across companies/categories
include('config.php');

if (session_status() === PHP_SESSION_NONE) {
    session_set_cookie_params([
        'lifetime' => 0,
        'path' => '/',
        'domain' => '',
        'secure' => (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off'),
        'httponly' => true,
        'samesite' => 'Lax'
    ]);
    session_start();
}
header("Cache-Control: no-cache, no-store, must-revalidate");
header("Pragma: no-cache");
header("Expires: 0");
if (!isset($_SESSION['emp_id'])) {
  header("Location: login.php");
  exit();
}
$emp_id = $_SESSION['emp_id'];
$is_super_admin = is_super_admin();
$user_company = get_user_company();

$factory_names = get_factory_names();

// Allowed category (table) names loaded dynamically from database
try {
    $stmt_allowed = $pdo->query("SELECT slug FROM categories");
    $db_slugs = $stmt_allowed->fetchAll(PDO::FETCH_COLUMN);
    $allowed_tables = [];
    foreach ($db_slugs as $slug) {
        $allowed_tables[] = $slug;
        $norm = str_replace('-', '_', $slug);
        if ($norm !== $slug) {
            $allowed_tables[] = $norm;
        }
    }
} catch (Exception $e) {
    $allowed_tables = [
        'laptop', 'server', 'printer', 'scanner', 'cctv', 'desktop_pc',
        'accessories_and_others', 'attendance_device', 'dvr_nvr',
        'pabx', 'photocopier', 'projector', 'router_and_ap', 'switch'
    ];
}

// Parse filters
$company_code = $is_super_admin ? (isset($_GET['company']) ? trim($_GET['company']) : '') : $user_company;
$category = isset($_GET['category']) ? strtolower(trim($_GET['category'])) : '';
$search_param = isset($_GET['search']) ? trim($_GET['search']) : '';
$page = max(1, intval($_GET['page'] ?? 1));
$records_per_page = 25;

if ($category !== '' && !in_array($category, $allowed_tables)) $category = '';
if ($is_super_admin && $company_code !== '' && !isset($factory_names[$company_code])) $company_code = '';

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

            if (!$is_super_admin) {
                if ($item['company_code'] !== $user_company && ($item['location'] ?? '') !== $user_company) {
                    throw new Exception("Permission denied: You can only transfer assets belonging to your assigned company ({$user_company}).");
                }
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

            // 3. Update item (company_code, purbani_serial_number, serial_no, location, transfer_flag)
            $update = $pdo->prepare("UPDATE `$table_name` SET company_code = :new_company, purbani_serial_number = :new_purbani, serial_no = :new_serial_no, location = :new_company, transfer_flag = 1 WHERE purbani_serial_number = :old_purbani");
            $update->execute([
                ':new_company' => $new_company_code,
                ':new_purbani' => $new_purbani_serial,
                ':new_serial_no' => $new_serial_no,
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
  <link rel="stylesheet" href="css/transfer_workspace.css?v=20261028-3">
</head>
<body class="transfer-workspace transfer-workspace-center">
<div class="container-fluid p-0">
  <div class="row g-0">
    <?php include 'sidebar.php'; ?>

    <div class="col-md-9 col-lg-10 main-content">
      <!-- Compact Dashboard Header -->
      <div class="dashboard-header">
        <div class="header-title-group">
          <div class="header-icon-badge">
            <i class="fas fa-exchange-alt"></i>
          </div>
          <div>
            <span class="transfer-eyebrow">ASSET MOVEMENT / OPERATIONS</span>
            <h1 class="dashboard-title">Transfer Center</h1>
            <p class="dashboard-subtitle">Select company & category to reassign and transfer asset locations</p>
          </div>
        </div>
        <div class="d-flex align-items-center gap-2">
          <span class="badge bg-white text-secondary border px-2.5 py-1.5 rounded-pill shadow-xs" style="font-size: 0.78rem;">
            <i class="fas fa-layer-group text-primary me-1"></i><?= htmlspecialchars(ucwords(str_replace('_', ' ', $table_name))) ?>
          </span>
          <span class="badge bg-primary bg-opacity-10 text-primary border border-primary-subtle px-2.5 py-1.5 rounded-pill shadow-xs" style="font-size: 0.78rem;">
            <i class="fas fa-box-open me-1"></i><?= number_format($total_records) ?> Ready
          </span>
        </div>
      </div>

      <?php if ($message): ?>
        <div class="alert alert-<?= $alert_type === 'success' ? 'success' : ($alert_type === 'danger' ? 'danger' : ($alert_type === 'warning' ? 'warning' : 'info')) ?> alert-dismissible fade show py-2 px-3 mb-2" role="alert" style="font-size: 0.84rem;">
          <i class="fas <?= $alert_type === 'success' ? 'fa-check-circle' : 'fa-exclamation-circle' ?> me-1"></i>
          <?= htmlspecialchars($message) ?>
          <button type="button" class="btn-close py-2.5" data-bs-dismiss="alert" aria-label="Close"></button>
        </div>
      <?php endif; ?>

      <!-- Compact Unified Filter Card -->
      <div class="filter-card">
        <form method="GET" action="" id="searchForm">
          <div class="filter-toolbar">
            <div class="search-box-compact">
              <i class="fas fa-search"></i>
              <input type="text" name="search" class="form-control form-control-sm" placeholder="Search serial, model, user..." value="<?= htmlspecialchars($search_param) ?>">
            </div>

            <?php if ($is_super_admin): ?>
            <select name="company" id="company" class="form-select form-select-sm filter-select-compact" onchange="this.form.submit()">
              <option value="">All Companies</option>
              <?php
              foreach ($factory_names as $code => $name) {
                $selected = ($company_code === $code) ? 'selected' : '';
                echo "<option value='{$code}' {$selected}>{$name} ({$code})</option>";
              }
              ?>
            </select>
            <?php else: ?>
            <input type="text" class="form-control form-control-sm filter-select-compact" value="<?= htmlspecialchars($factory_names[$user_company] ?? $user_company) ?> (<?= htmlspecialchars($user_company) ?>)" readonly style="background:#f8fafc; color:#8898aa; max-width: 180px;">
            <?php endif; ?>

            <select name="category" id="category" class="form-select form-select-sm filter-select-compact" onchange="this.form.submit()">
              <option value="">All Categories</option>
              <?php
              try {
                  $cat_stmt = $pdo->query("SELECT name, slug FROM categories WHERE status = 'active' OR status IS NULL ORDER BY name ASC");
                  $all_cats = $cat_stmt->fetchAll(PDO::FETCH_ASSOC);
                  foreach ($all_cats as $cat) {
                      $sel = ($category === $cat['slug'] || $category === str_replace('-', '_', $cat['slug'])) ? 'selected' : '';
                      echo "<option value='" . htmlspecialchars($cat['slug']) . "' $sel>" . htmlspecialchars($cat['name']) . "</option>";
                  }
              } catch (Exception $e) {
                  // fallback
              }
              ?>
            </select>

            <button type="submit" class="btn btn-primary btn-filter-action">
              <i class="fas fa-search"></i> Filter
            </button>
            <a href="transfer_center.php" class="btn btn-light border btn-filter-action text-secondary">
              <i class="fas fa-sync-alt"></i> Reset
            </a>
          </div>
        </form>
      </div>

      <!-- Assets Compact Table Card -->
      <div class="table-card-compact">
        <div class="table-card-header">
          <h5><i class="fas fa-boxes-stacked text-primary"></i> Assets Ready for Transfer</h5>
          <span class="text-muted small" style="font-size: 0.78rem;">Showing <?= count($items) ?> of <?= number_format($total_records) ?> entries</span>
        </div>

        <?php if (!empty($items)): ?>
          <div class="table-container-compact">
            <table class="table table-hover asset-table-compact align-middle" id="assetTable">
              <thead>
                <tr>
                  <th style="width: 70px;">Company</th>
                  <th style="width: 80px;">Code</th>
                  <th>Purbani Serial</th>
                  <th>Product Serial</th>
                  <th>Item Name</th>
                  <th>Brand / Model</th>
                  <th>Existing User</th>
                  <th>Location</th>
                  <th class="text-center" style="width: 100px;">Action</th>
                </tr>
              </thead>
              <tbody>
                <?php foreach ($items as $item): ?>
                  <tr>
                    <td><span class="badge bg-light text-dark border font-monospace"><?= htmlspecialchars($item['company_code'] ?? '') ?></span></td>
                    <td><span class="text-muted small"><?= htmlspecialchars($item['unique_code'] ?? '') ?></span></td>
                    <td><span class="code-badge-primary"><?= htmlspecialchars($item['purbani_serial_number'] ?? '') ?></span></td>
                    <td><span class="code-badge-subtle"><?= htmlspecialchars($item['prd_serial_number'] ?? '') ?></span></td>
                    <td class="fw-semibold text-dark"><?= htmlspecialchars($item['item_name'] ?? '-') ?></td>
                    <td class="text-secondary"><?= htmlspecialchars($item['brand_model'] ?? '-') ?></td>
                    <td><span class="text-dark"><i class="far fa-user text-muted me-1" style="font-size: 0.75rem;"></i><?= htmlspecialchars($item['existing_user'] ?? '-') ?></span></td>
                    <td><span class="badge bg-secondary bg-opacity-10 text-secondary border"><?= htmlspecialchars($item['location'] ?? $item['company_code'] ?? '') ?></span></td>
                    <td class="text-center">
                      <button type="button" class="btn-transfer"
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

          <!-- Compact Pagination -->
          <?php if ($total_pages > 1): ?>
            <div class="p-2.5 border-top bg-white d-flex justify-content-center">
              <nav aria-label="Page navigation">
                <ul class="pagination pagination-sm mb-0">
                  <li class="page-item <?= ($page <= 1) ? 'disabled' : '' ?>">
                    <a class="page-link rounded-start-pill" href="?page=<?= $page - 1 ?>&company=<?= urlencode($company_code) ?>&category=<?= urlencode($category) ?>&search=<?= urlencode($search_param) ?>"><i class="fas fa-chevron-left" style="font-size: 0.7rem;"></i></a>
                  </li>
                  <?php 
                  $p_start = max(1, $page - 2);
                  $p_end = min($total_pages, $p_start + 4);
                  if ($p_start > 1) {
                    echo '<li class="page-item"><a class="page-link" href="?page=1&company='.urlencode($company_code).'&category='.urlencode($category).'&search='.urlencode($search_param).'">1</a></li>';
                    if ($p_start > 2) echo '<li class="page-item disabled"><span class="page-link">...</span></li>';
                  }
                  for ($i = $p_start; $i <= $p_end; $i++): ?>
                    <li class="page-item <?= ($i === $page) ? 'active' : '' ?>">
                      <a class="page-link" href="?page=<?= $i ?>&company=<?= urlencode($company_code) ?>&category=<?= urlencode($category) ?>&search=<?= urlencode($search_param) ?>"><?= $i ?></a>
                    </li>
                  <?php endfor; 
                  if ($p_end < $total_pages) {
                    if ($p_end < $total_pages - 1) echo '<li class="page-item disabled"><span class="page-link">...</span></li>';
                    echo '<li class="page-item"><a class="page-link" href="?page='.$total_pages.'&company='.urlencode($company_code).'&category='.urlencode($category).'&search='.urlencode($search_param).'">'.$total_pages.'</a></li>';
                  }
                  ?>
                  <li class="page-item <?= ($page >= $total_pages) ? 'disabled' : '' ?>">
                    <a class="page-link rounded-end-pill" href="?page=<?= $page + 1 ?>&company=<?= urlencode($company_code) ?>&category=<?= urlencode($category) ?>&search=<?= urlencode($search_param) ?>"><i class="fas fa-chevron-right" style="font-size: 0.7rem;"></i></a>
                  </li>
                </ul>
              </nav>
            </div>
          <?php endif; ?>
        <?php else: ?>
          <div class="text-center py-5 text-muted">
            <div class="mx-auto mb-2" style="width: 52px; height: 52px; border-radius: 50%; background: #F1F5F9; color: #94A3B8; display: flex; align-items: center; justify-content: center; font-size: 1.5rem;">
              <i class="fas fa-inbox"></i>
            </div>
            <h6 class="fw-bold text-dark mb-1">There is no data matching your filters</h6>
            <p class="small text-muted mb-0">Try clearing your search query or switching categories.</p>
          </div>
        <?php endif; ?>
      </div>
    </div>
  </div>
</div>

<!-- Modern Transfer Modal -->
<div class="modal fade" id="transferModal" tabindex="-1" aria-labelledby="transferModalLabel" aria-hidden="true">
  <div class="modal-dialog modal-dialog-centered">
    <div class="modal-content modal-content-modern">
      <form id="transferForm" method="POST" action="transfer_center.php">
        <input type="hidden" name="transfer" value="true">
        <input type="hidden" name="purbani_serial_number" id="transferPurbani">
        <input type="hidden" name="category" id="transferCategory">
        <input type="hidden" name="return_url" id="transferReturn">
        <div class="modal-header modal-header-modern">
          <h5 class="modal-title" id="transferModalLabel"><i class="fas fa-exchange-alt text-primary me-2"></i>Transfer Asset Location</h5>
          <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
        </div>
        <div class="modal-body modal-body-modern">
          <div class="mb-3">
            <label class="form-label">Asset (Purbani Serial Number)</label>
            <input type="text" class="form-control fw-bold font-monospace text-primary bg-light" id="transferPurbaniDisplay" readonly>
          </div>
          <div class="mb-3">
            <label for="transferLocation" class="form-label">Select Target Destination / Company</label>
            <select class="form-select" id="transferLocation" name="new_location" required>
              <?php
              foreach ($factory_names as $fc => $fname) {
                echo "<option value='{$fc}'>{$fname} ({$fc})</option>";
              }
              ?>
            </select>
          </div>
        </div>
        <div class="modal-footer modal-footer-modern">
          <button type="button" class="btn btn-light border btn-sm px-3" data-bs-dismiss="modal">Cancel</button>
          <button type="submit" class="btn btn-primary btn-sm px-4 fw-semibold"><i class="fas fa-check me-1"></i> Confirm Transfer</button>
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
