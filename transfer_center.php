<?php
// transfer_center.php - Perform asset transfers across companies/categories
require_once __DIR__.'/config.php';

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}
header("Cache-Control: no-cache, no-store, must-revalidate");
header("Pragma: no-cache");
header("Expires: 0");
if (!isset($_SESSION['emp_id'])) {
  require_once __DIR__ . '/login_required.php';
  inventory_login_required();
}
require_once __DIR__.'/office_transfer_helper.php';
ensure_internal_transfer_schema($pdo);
$_SESSION['office_transfer_csrf']??=bin2hex(random_bytes(32));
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

if(($_GET['action']??'')==='employee_lookup'){
    header('Content-Type: application/json');
    try{
        if(!check_company_access(trim($_GET['source']??'')))throw new RuntimeException('Source office access denied.');
        echo json_encode(['success'=>true,'employee'=>office_receiving_employee($pdo,trim($_GET['destination']??''),trim($_GET['employee_id']??''))],JSON_HEX_TAG|JSON_HEX_AMP);
    }catch(Throwable $e){http_response_code(422);echo json_encode(['success'=>false,'message'=>$e->getMessage()]);}exit;
}
if($_SERVER['REQUEST_METHOD']==='POST'){
    try{
        if(!hash_equals($_SESSION['office_transfer_csrf'],(string)($_POST['csrf']??'')))throw new RuntimeException('Session expired. Refresh the transfer page and try again.');
        $result=process_office_asset_transfer($pdo,(int)($_POST['asset_id']??0),trim($_POST['new_location']??''),trim($_POST['employee_id']??''),$_POST['version']??'',$_POST['handover_date']??'',$_POST['note']??'');
        try{
            require_once __DIR__.'/notification_helper.php';
            create_notification($pdo,'Transfer','Asset Transferred','Transferred '.$result['asset_tag'].' from '.$result['from_company'].' to '.$result['company'].' with a verified receiving employee.',$result['asset_tag'],'Transfer',null,$emp_id,'transfer_history.php');
        }catch(Throwable $notificationError){error_log('Office transfer notification: '.$notificationError->getMessage());}
        $_SESSION['message']='Transferred to '.$result['company'].'. The device and its user history are now in that office’s Old Stock In.';$_SESSION['alert_type']='success';
    }catch(Throwable $e){$_SESSION['message']='Transfer failed: '.$e->getMessage();$_SESSION['alert_type']='danger';}
    $query=[];if($company_code!=='')$query['company']=$company_code;if($category!=='')$query['category']=$category;
    header('Location: transfer_center.php'.($query?'?'.http_build_query($query):''));exit;
}
$conditions=['a.delete_flag=0','a.scrap_flag=0'];$bindings=[];
if($company_code!==''){$conditions[]='a.company_code=:company_code';$bindings[':company_code']=$company_code;}
if($category!==''){$conditions[]="REPLACE(c.slug,'-','_')=:category";$bindings[':category']=str_replace('-','_',$category);}
if($search_param!==''){$conditions[]="CONCAT_WS(' ',a.purbani_serial_number,a.prd_serial_number,a.brand_model,a.custom_fields) LIKE :search";$bindings[':search']='%'.$search_param.'%';}
$where_clause=implode(' AND ',$conditions);$table_name=$category;
$count_stmt=$pdo->prepare("SELECT COUNT(*) FROM assets a JOIN categories c ON c.id=a.category_id WHERE $where_clause");$count_stmt->execute($bindings);$total_records=(int)$count_stmt->fetchColumn();$total_pages=max(1,(int)ceil($total_records/$records_per_page));$page=min($page,$total_pages);$offset=($page-1)*$records_per_page;
$stmt=$pdo->prepare("SELECT a.*,c.slug category_slug FROM assets a JOIN categories c ON c.id=a.category_id WHERE $where_clause ORDER BY a.company_code ASC, a.unique_code ASC, COALESCE(NULLIF(a.serial_no, 0), CAST(SUBSTRING_INDEX(a.purbani_serial_number, '-', -1) AS UNSIGNED)) ASC, a.purbani_serial_number ASC, a.id ASC LIMIT $records_per_page OFFSET $offset");$stmt->execute($bindings);$items=$stmt->fetchAll(PDO::FETCH_ASSOC);
foreach($items as &$item){$fields=json_decode($item['custom_fields']??'{}',true)?:[];$item['existing_user']=internal_asset_holder($fields)['name']??'Not assigned';}unset($item);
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
<style>#transferModal .modal-content-modern form{display:flex;flex-direction:column;min-height:0;overflow:hidden}#transferModal .modal-body-modern{overflow-y:auto}#transferModal .modal-footer-modern,#transferModal .modal-header-modern{flex-shrink:0}</style>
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
            <p class="dashboard-subtitle">Transfer devices between offices with a verified receiving employee</p>
          </div>
        </div>
        <div class="d-flex align-items-center gap-2">
          <span class="badge bg-white text-secondary border px-2.5 py-1.5 rounded-pill shadow-xs" style="font-size: 0.78rem;">
            <i class="fas fa-layer-group text-primary me-1"></i><?= htmlspecialchars($table_name!==''?ucwords(str_replace('_',' ',$table_name)):'All categories') ?>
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
                              data-category="<?= htmlspecialchars($item['category_slug']) ?>"
                              data-asset-id="<?=(int)$item['id']?>" data-version="<?=htmlspecialchars(internal_asset_version($item))?>"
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
  <div class="modal-dialog modal-dialog-centered modal-dialog-scrollable">
    <div class="modal-content modal-content-modern">
      <form id="transferForm" method="POST" action="transfer_center.php">
        <input type="hidden" name="transfer" value="true">
        <input type="hidden" name="csrf" value="<?=htmlspecialchars($_SESSION['office_transfer_csrf'])?>">
        <input type="hidden" name="asset_id" id="officeAssetId">
        <input type="hidden" name="version" id="officeAssetVersion">
        <input type="hidden" name="purbani_serial_number" id="transferPurbani">
        <input type="hidden" name="category" id="transferCategory">
        <input type="hidden" name="return_url" id="transferReturn">
        <div class="modal-header modal-header-modern">
          <h5 class="modal-title" id="transferModalLabel"><i class="fas fa-exchange-alt text-primary me-2"></i>Office-to-office Transfer</h5>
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
          <div class="mb-3"><label class="form-label" for="officeEmployeeId">Receiving employee ID <span class="text-danger">*</span></label><div class="input-group"><input id="officeEmployeeId" name="employee_id" class="form-control" autocomplete="off" required placeholder="Employee ID from Manage Employees"><button id="officeEmployeeLookup" type="button" class="btn btn-outline-primary">Find</button></div><small id="officeEmployeeStatus" class="text-secondary" role="status">Choose the receiving office, then enter its employee ID.</small></div>
          <div class="office-employee-preview border rounded p-3 bg-light mb-3" id="officeEmployeePreview" hidden><strong id="officeEmployeeName"></strong><div id="officeEmployeeDesignation" class="small"></div><div id="officeEmployeeDepartment" class="small"></div></div>
          <div class="mb-3"><label for="officeTransferDate" class="form-label">Transfer date</label><input type="date" id="officeTransferDate" name="handover_date" class="form-control" value="<?=(new DateTimeImmutable('now',new DateTimeZone('Asia/Dhaka')))->format('Y-m-d')?>" max="<?=(new DateTimeImmutable('now',new DateTimeZone('Asia/Dhaka')))->format('Y-m-d')?>" required></div>
          <label class="form-label" for="officeTransferNote">Handover note</label><textarea id="officeTransferNote" name="note" class="form-control" maxlength="1000" rows="2"></textarea>
          <p class="small text-secondary mt-3 mb-0">Purchased For User remains unchanged. The receiving employee becomes the Existing User. All earlier users stay in device history.</p>
        </div>
        <div class="modal-footer modal-footer-modern">
          <button type="button" class="btn btn-light border btn-sm px-3" data-bs-dismiss="modal">Cancel</button>
          <button type="submit" id="officeTransferSubmit" disabled class="btn btn-primary btn-sm px-4 fw-semibold"><i class="fas fa-check me-1"></i> Confirm Transfer</button>
        </div>
      </form>
    </div>
  </div>
</div>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0-alpha1/dist/js/bootstrap.bundle.min.js"></script>
<script>window.officeTransferCompanies=<?=json_encode($factory_names,JSON_HEX_TAG|JSON_HEX_AMP|JSON_HEX_APOS|JSON_HEX_QUOT)?>;</script>
<script src="js/office_transfer.js?v=20261122-1"></script>
</body>
</html>
