<?php
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}
include 'config.php';
$is_ajax = isset($_GET['ajax']) && $_GET['ajax'] == 1;

$is_super_admin = is_super_admin();
$user_company = get_user_company();
$is_admin = is_company_admin() || $is_super_admin;

// Get item (table name)
$raw_item = isset($_REQUEST['item']) ? trim($_REQUEST['item']) : '';
if (!$raw_item) {
  if ($is_ajax) {
    header('Content-Type: application/json');
    echo json_encode(['success' => false, 'message' => 'No item selected.']);
    exit;
  }
  echo "No item selected.";
  exit;
}
$item = get_table_for_category($pdo, $raw_item);
if (!$item) {
  if ($is_ajax) {
    header('Content-Type: application/json');
    echo json_encode(['success' => false, 'message' => 'Invalid category selected.']);
    exit;
  }
  echo "Invalid category selected.";
  exit;
}

// Tracking recent items
if (!isset($_SESSION['recent_categories'])) {
    $_SESSION['recent_categories'] = [];
}
if (isset($_SESSION['recent_categories'][$item])) {
    unset($_SESSION['recent_categories'][$item]);
}
$_SESSION['recent_categories'] = array_merge([$item => time()], $_SESSION['recent_categories']);
$_SESSION['recent_categories'] = array_slice($_SESSION['recent_categories'], 0, 4, true);

// Pagination setup
$items_per_page = 20;
$page = isset($_GET['page']) ? (int)$_GET['page'] : 1;
$offset = ($page - 1) * $items_per_page;

try {
  // Fetch column names
  $stmt = $pdo->query("SHOW COLUMNS FROM `$item`");
  $columns = [];
  $all_columns = [];
  while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
    $field = $row['Field'];
    $all_columns[] = $field;
    if (!in_array($field, ['delete_flag', 'scrap_flag', 'transfer_flag', 'location'])) {
      $columns[] = $field;
    }
  }

  // Handle Delete All Action (move matching records to Recycle Bin)
  if (isset($_REQUEST['delete_all']) && $_REQUEST['delete_all'] === 'true' && ($is_admin || $is_super_admin)) {
      $target_company = isset($_REQUEST['target_company']) ? trim($_REQUEST['target_company']) : '__ALL__';
      if (!$is_super_admin) {
          $target_company = $user_company;
      }

      $del_where = ["1=1"];
      $del_params = [];

      if (in_array('delete_flag', $all_columns)) {
          $del_where[] = "`delete_flag` = 0";
      }
      if (in_array('scrap_flag', $all_columns) && $item !== 'scrap') {
          $del_where[] = "`scrap_flag` = 0";
      }
      if ($target_company !== '__ALL__' && $target_company !== '') {
          if (in_array('company_code', $all_columns)) {
              $del_where[] = "`company_code` = :del_comp";
              $del_params[':del_comp'] = $target_company;
          } elseif (in_array('company_name', $all_columns)) {
              $del_where[] = "`company_name` = :del_comp";
              $del_params[':del_comp'] = $target_company;
          }
      }

      $del_where_sql = "WHERE " . implode(" AND ", $del_where);

      $fetch_stmt = $pdo->prepare("SELECT * FROM `$item` $del_where_sql");
      foreach ($del_params as $k => $v) {
          $fetch_stmt->bindValue($k, $v);
      }
      $fetch_stmt->execute();
      $items_to_delete = $fetch_stmt->fetchAll(PDO::FETCH_ASSOC);

      $deleted_count = 0;
      if (!empty($items_to_delete)) {
          $pdo->beginTransaction();
          try {
              foreach ($items_to_delete as $it) {
                  insert_binned_or_scrapped_record($pdo, 'recycle_bin', $it);
              }

              if (in_array('delete_flag', $all_columns)) {
                  $upd_stmt = $pdo->prepare("UPDATE `$item` SET delete_flag = 1 $del_where_sql");
                  foreach ($del_params as $k => $v) {
                      $upd_stmt->bindValue($k, $v);
                  }
                  $upd_stmt->execute();
                  $deleted_count = count($items_to_delete);
              }
              $pdo->commit();
          } catch (Exception $e) {
              if ($pdo->inTransaction()) {
                  $pdo->rollBack();
              }
              if ($is_ajax) {
                  header('Content-Type: application/json');
                  echo json_encode(['success' => false, 'message' => 'Error deleting records: ' . $e->getMessage()]);
                  exit;
              } else {
                  $_SESSION['message'] = "Error deleting records: " . $e->getMessage();
                  $_SESSION['alert_type'] = "danger";
                  header("Location: all_data.php?item=" . urlencode($item));
                  exit;
              }
          }
      }

      $item_title = ucwords(str_replace('_', ' ', $item));
      $msg = ($deleted_count > 0)
          ? ($target_company === '__ALL__'
              ? "All {$deleted_count} records in {$item_title} across all companies moved to Recycle Bin successfully!"
              : "All {$deleted_count} records in {$item_title} for company '{$target_company}' moved to Recycle Bin successfully!")
          : "No active records found to delete.";

      if ($is_ajax) {
          header('Content-Type: application/json');
          echo json_encode([
              'success' => true,
              'deleted_count' => $deleted_count,
              'message' => $msg,
              'item' => $item,
              'target_company' => $target_company
          ]);
          exit;
      } else {
          $_SESSION['message'] = $msg;
          $_SESSION['alert_type'] = ($deleted_count > 0) ? "success" : "warning";
          header("Location: all_data.php?item=" . urlencode($item));
          exit;
      }
  }

  // Filter Variables
  $search = isset($_GET['search']) ? trim($_GET['search']) : '';
  $company = isset($_GET['company']) ? trim($_GET['company']) : '';
  $item_name_filter = isset($_GET['item_name']) ? trim($_GET['item_name']) : '';
  $date_range = isset($_GET['date_range']) ? trim($_GET['date_range']) : '';

  $where_clauses = ["1=1"];
  $params = [];

  if (in_array('delete_flag', $all_columns)) {
      $where_clauses[] = "`delete_flag` = 0";
  }
  if (in_array('scrap_flag', $all_columns) && $item !== 'scrap') {
      $where_clauses[] = "`scrap_flag` = 0";
  }

  if ($search !== '') {
      $search_conditions = [];
      foreach ($columns as $col) {
          $search_conditions[] = "`$col` LIKE :search";
      }
      $where_clauses[] = "(" . implode(" OR ", $search_conditions) . ")";
      $params[':search'] = "%$search%";
  }

  if (!$is_super_admin) {
      if (in_array('company_code', $all_columns)) {
          $where_clauses[] = "`company_code` = :user_comp";
          $params[':user_comp'] = $user_company;
      } elseif (in_array('company_name', $all_columns)) {
          $where_clauses[] = "`company_name` = :user_comp";
          $params[':user_comp'] = $user_company;
      }
  } elseif ($company !== '' && $company !== 'All Companies') {
      if (in_array('company_name', $all_columns)) {
          $where_clauses[] = "`company_name` LIKE :company";
      } elseif (in_array('company_code', $all_columns)) {
          $where_clauses[] = "`company_code` LIKE :company";
      }
      $params[':company'] = "%$company%";
  }

  if ($item_name_filter !== '') {
      if (in_array('item_name', $all_columns)) {
          $where_clauses[] = "`item_name` LIKE :item_name";
      }
      $params[':item_name'] = "%$item_name_filter%";
  }

  if ($date_range !== '') {
      if (in_array('date_of_purchase', $all_columns)) {
          $where_clauses[] = "`date_of_purchase` LIKE :date_range";
      }
      $params[':date_range'] = "%$date_range%";
  }

  $where_sql = "WHERE " . implode(" AND ", $where_clauses);

  // Get total number of records
  $count_stmt = $pdo->prepare("SELECT COUNT(*) FROM `$item` $where_sql");
  foreach ($params as $key => $val) {
      $count_stmt->bindValue($key, $val);
  }
  $count_stmt->execute();
  $total_rows = $count_stmt->fetchColumn();
  $total_pages = max(1, ceil($total_rows / $items_per_page));

  // Fetch data
  $placeholders = implode(', ', array_map(fn($col) => "`$col`", $columns));
  $data_stmt = $pdo->prepare("SELECT $placeholders FROM `$item` $where_sql LIMIT :offset, :limit");
  foreach ($params as $key => $val) {
      $data_stmt->bindValue($key, $val);
  }
  $data_stmt->bindValue(':offset', $offset, PDO::PARAM_INT);
  $data_stmt->bindValue(':limit', $items_per_page, PDO::PARAM_INT);
  $data_stmt->execute();
  $data = $data_stmt->fetchAll(PDO::FETCH_ASSOC);
} catch (PDOException $e) {
  if ($is_ajax) {
      header('Content-Type: application/json');
      echo json_encode(['success' => false, 'message' => 'Error: ' . $e->getMessage()]);
      exit;
  }
  echo "Error: " . $e->getMessage();
  exit;
}
?>
<?php if (!$is_ajax): ?>
<!DOCTYPE html>
<html lang="en">

<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>All Table Data</title>
  <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0-alpha3/dist/css/bootstrap.min.css" rel="stylesheet">
  <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.7.2/css/all.min.css" crossorigin="anonymous" referrerpolicy="no-referrer" />
  <link rel="stylesheet" href="css/all.css">
  <style>
    body {
        overflow-x: hidden !important;
        overflow-y: hidden !important;
        height: 100vh !important;
        min-height: 100vh !important;
        width: 100% !important;
        max-width: 100% !important;
        margin: 0 !important;
        padding: 0 !important;
      }

    body > div {
      height: 100% !important;
      width: 100% !important;
      max-width: 100% !important;
      min-width: 0 !important;
      display: flex !important;
      flex-direction: column !important;
      box-sizing: border-box !important;
      overflow: auto !important;
    }

    body > div > * {
      flex-shrink: 0 !important;
    }

    .view-table-container,
    .table-responsive {
      flex: 1 1 auto !important;
      min-height: 0 !important;
      max-height: 68vh !important;
      width: 100% !important;
      display: block !important;
      overflow-x: auto !important;
      overflow-y: auto !important;
      margin-bottom: 2.5rem !important;
      border: 1px solid #edf2f7;
      border-radius: 15px;
      box-shadow: 0 4px 20px rgba(0,0,0,0.05);
      -webkit-overflow-scrolling: touch !important;
      box-sizing: border-box !important;
    }
    
    .view-table,
    .table {
      width: 100% !important;
      min-width: max-content !important;
      border-collapse: separate !important;
      border-spacing: 0 !important;
    }
    
    .view-table th, .view-table td,
    .table th, .table td {
      white-space: normal !important;
    }

    .table thead tr {
      position: sticky;
      top: 0;
      z-index: 10;
    }

    .header-row {
      display: flex;
      align-items: center;
      justify-content: space-between;
    }

    .header-title {
      flex-grow: 1;
      text-align: center;
      margin-bottom: 0;
    }
  
/* Unified Table Header Styling - sticky + brand colour */
.view-table thead th, .table thead th, .edit-table thead th, table thead th {
    position: sticky !important;
    top: 0 !important;
    z-index: 100 !important;
    background-color: #0f172a !important;
    background: #0f172a !important;
    color: #ffffff !important;
    border-bottom: none !important;
    box-shadow: 0 2px 3px rgba(0,0,0,0.3) !important;
}



/* Unified Global Scrollbar - Support for all containers and directions */
::-webkit-scrollbar {
    width: 10px !important;
    height: 10px !important;
}
::-webkit-scrollbar-track {
    background: #f1f5f9 !important;
    border-radius: 5px !important;
}
::-webkit-scrollbar-thumb {
    background-color: #5a6268 !important;
    border-radius: 5px !important;
    border: 2px solid #f1f5f9 !important;
}
/* Firefox Support */
* {
    scrollbar-width: thin !important;
    scrollbar-color: #5a6268 #f1f5f9 !important;
}


/* Unified Search Button Styling */
.search-form button,
.search-container .btn,
.search-container form button,
.search-btn,
.search-btn-pill,
.search-btn-modern,
.search-container button,
.search-container .btn-primary {
    background-color: #5a6268 !important;
    background: #5a6268 !important;
    border-color: #5a6268 !important;
    color: #ffffff !important;
}

/* ===== GLOBAL TABLE LAYOUT RESET (authoritative override) ===== */
/* 1. Stop outer page from horizontally scrolling */
body, .main-content, .container-fluid {
  overflow-x: hidden !important;
}
/* 2. Strictly bound the table container and fix its scrollbars */
.view-table-container {
  width: 100% !important;
  max-width: 100% !important;
  height: auto !important;
  max-height: 68vh !important;
  overflow-x: auto !important;
  overflow-y: auto !important;
  display: block !important;
  padding: 0 !important;
  margin: 0 auto 1.5rem auto !important;
  box-sizing: border-box !important;
  border: 1px solid #e5e7eb !important;
  border-radius: 8px !important;
}
/* 3. Force the table to behave normally inside the container */
.view-table, .table {
  width: 100% !important;
  min-width: max-content !important;
  margin: 0 !important;
  border-collapse: collapse !important;
  display: table !important;
  table-layout: auto !important;
}
</style>
  <!-- DataTables CSS -->
  <link rel="stylesheet" href="https://cdn.datatables.net/1.13.6/css/dataTables.bootstrap5.min.css">
  <link rel="stylesheet" href="https://cdn.datatables.net/buttons/2.4.2/css/buttons.bootstrap5.min.css">
</head>

<body>
<div class="container-fluid p-0">
<div class="row g-0">
<!-- SIDEBAR MUST BE FIRST -->
<?php include 'sidebar.php'; ?>
<!-- MAIN CONTENT MUST BE SECOND -->
<div class="col-md-9 col-lg-10 p-0" style="height: 100vh; overflow-y: auto; background-color: #f4f7f6;">
<?php $page_icon = 'fas fa-table'; include 'header.php'; ?>
<?php endif; ?>
  <div class="container-fluid my-2 px-3">
      <?php if (isset($_SESSION['message'])): ?>
      <div class="alert alert-<?= htmlspecialchars($_SESSION['alert_type'] ?? 'info') ?> alert-dismissible fade show mb-3" role="alert">
          <i class="fas fa-info-circle me-2"></i><?= htmlspecialchars($_SESSION['message']) ?>
          <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
      </div>
      <?php unset($_SESSION['message'], $_SESSION['alert_type']); ?>
      <?php endif; ?>
      <?php if ($total_rows === 0 || count($data) === 0): ?>
      <!-- Empty State for Empty Category Table -->
      <div class="card shadow-sm border-0 rounded-3 mb-4">
          <div class="card-header bg-white border-bottom p-3 d-flex justify-content-between align-items-center">
              <div class="d-flex align-items-center gap-3">
                  <h6 class="mb-0 fw-bold text-capitalize" style="color: #0f172a;"><i class="fas fa-table text-primary me-2"></i><?= str_replace('_', ' ', htmlspecialchars($item)) ?> Data</h6>
                  <span class="badge bg-secondary bg-opacity-10 text-secondary rounded-pill border" style="font-size: 0.75rem;">0 entries</span>
              </div>
          </div>
          <div class="card-body p-5 text-center">
              <div class="mx-auto mb-3" style="width: 64px; height: 64px; border-radius: 50%; background: #F1F5F9; color: #94A3B8; display: flex; align-items: center; justify-content: center; font-size: 1.75rem;">
                  <i class="fas fa-inbox"></i>
              </div>
              <h5 class="fw-bold text-dark mb-1">There is no data in this table.</h5>
              <p class="text-muted small mb-0">No records have been added to the <strong><?= str_replace('_', ' ', htmlspecialchars($item)) ?></strong> master table yet.</p>
          </div>
      </div>
      <?php else: ?>
      <?php
      $distinct_companies = [];
      $comp_col_name = in_array('company_code', $all_columns) ? 'company_code' : (in_array('company_name', $all_columns) ? 'company_name' : null);
      if ($comp_col_name) {
          try {
              $c_stmt = $pdo->query("SELECT DISTINCT `$comp_col_name` FROM `$item` WHERE `$comp_col_name` IS NOT NULL AND `$comp_col_name` != '' AND delete_flag = 0 ORDER BY `$comp_col_name` ASC");
              $distinct_companies = $c_stmt->fetchAll(PDO::FETCH_COLUMN);
          } catch (Exception $e) {
              $distinct_companies = [];
          }
      }
      ?>
      <!-- Table Section -->
      <div class="card shadow-sm border-0 rounded-3 mb-4">
          <!-- Table Controls -->
          <div class="card-header bg-white border-bottom p-3 d-flex justify-content-between align-items-center">
              <div class="d-flex align-items-center gap-3">
                  <h6 class="mb-0 fw-bold text-capitalize" style="color: #0f172a;"><i class="fas fa-table text-primary me-2"></i><?= str_replace('_', ' ', htmlspecialchars($item)) ?> Data</h6>
                  <span class="badge bg-secondary bg-opacity-10 text-secondary rounded-pill border" style="font-size: 0.75rem;"><?= $total_rows ?> entries</span>
              </div>
              <div class="d-flex gap-2 align-items-center">
                  <span class="text-muted" style="font-size: 0.8rem;">Show:</span>
                  <select id="dt-length" class="form-select form-select-sm" style="width: auto; font-size: 0.8rem; padding: 0.25rem 1.5rem 0.25rem 0.5rem;">
                      <option value="10">10</option>
                      <option value="20" selected>20</option>
                      <option value="50">50</option>
                  </select>
                  <button id="btn-colvis" class="btn btn-sm btn-outline-secondary ms-2" style="font-size: 0.8rem;"><i class="fas fa-columns me-1"></i> Columns</button>
                  <button id="btn-export" class="btn btn-sm btn-outline-success" style="font-size: 0.8rem;"><i class="fas fa-file-export me-1"></i> Export</button>
                  <button id="btn-refresh" class="btn btn-sm btn-outline-primary" style="font-size: 0.8rem;"><i class="fas fa-sync-alt"></i></button>
                  <?php if ($total_rows > 0 && ($is_admin || $is_super_admin)): ?>
                  <button type="button" class="btn btn-sm btn-danger ms-1" id="btn-delete-all"
                          data-item="<?= htmlspecialchars($item) ?>"
                          data-item-title="<?= ucwords(str_replace('_', ' ', htmlspecialchars($item))) ?>"
                          data-companies='<?= json_encode(array_values($distinct_companies)) ?>'
                          style="font-size: 0.8rem;">
                      <i class="fa fa-trash-alt me-1"></i> Delete All
                  </button>
                  <?php endif; ?>
              </div>
          </div>

          <div class="card-body p-0">
              <div class="table-responsive" style="max-height: 65vh;">
                  <table id="myTable" class="table table-sm table-hover table-striped align-middle mb-0">
                      <thead class="table-light sticky-top" style="z-index: 10;">
                          <tr>
                              <th class="ps-3 py-2" style="width: 40px; background-color: #f8fafc;">
                                  <input class="form-check-input" type="checkbox" style="transform: scale(0.85);">
                              </th>
                              <?php foreach ($columns as $col): ?>
                                  <th class="py-2" style="background-color: #f8fafc; font-weight: 600; font-size: 0.75rem; color: #475569; text-transform: uppercase; white-space: nowrap;">
                                      <?= htmlspecialchars($col) ?> <i class="fas fa-sort text-muted ms-1" style="font-size: 0.7rem;"></i>
                                  </th>
                              <?php endforeach; ?>
                          </tr>
                      </thead>
                      <tbody>
                          <?php foreach ($data as $row): ?>
                              <tr>
                                  <td class="ps-3 py-1">
                                      <input class="form-check-input" type="checkbox" style="transform: scale(0.85);">
                                  </td>
                                  <?php foreach ($columns as $col): ?>
                                      <td class="py-1" style="font-size: 0.8rem; color: #334155; white-space: nowrap;">
                                          <?= $row[$col] !== null ? htmlspecialchars($row[$col]) : '<span class="text-muted fst-italic">-</span>' ?>
                                      </td>
                                  <?php endforeach; ?>
                              </tr>
                          <?php endforeach; ?>
                      </tbody>
                  </table>
              </div>
          </div>

          <!-- Pagination Footer -->
          <div class="card-footer bg-white border-top p-2 px-3 d-flex justify-content-between align-items-center">
              <span class="text-muted" style="font-size: 0.85rem;">Showing <?= $total_rows > 0 ? $offset + 1 : 0 ?> to <?= min($offset + $items_per_page, $total_rows) ?> of <?= $total_rows ?> entries</span>
              <nav aria-label="Page navigation">
                  <ul class="pagination pagination-sm mb-0">
                      <?php 
                      function buildPageUrl($p) {
                          $params = $_GET;
                          $params['page'] = $p;
                          return 'all_data.php?' . http_build_query($params);
                      }
                      ?>
                      <li class="page-item <?= ($page <= 1) ? 'disabled' : '' ?>">
                          <a class="page-link" href="<?= buildPageUrl($page - 1) ?>">Previous</a>
                      </li>
                      <?php
                      $visible_pages = 3;
                      $start = max(1, $page - 1);
                      $end = min($total_pages, $start + $visible_pages - 1);
                      if ($start > 1) {
                          echo '<li class="page-item"><a class="page-link" href="'.buildPageUrl(1).'">1</a></li>';
                          if ($start > 2) echo '<li class="page-item disabled"><span class="page-link">...</span></li>';
                      }
                      for ($i = $start; $i <= $end; $i++): ?>
                          <li class="page-item <?= ($i == $page) ? 'active' : '' ?>">
                              <a class="page-link" href="<?= buildPageUrl($i) ?>"><?= $i ?></a>
                          </li>
                      <?php endfor; 
                      if ($end < $total_pages) {
                          if ($end < $total_pages - 1) echo '<li class="page-item disabled"><span class="page-link">...</span></li>';
                          echo '<li class="page-item"><a class="page-link" href="'.buildPageUrl($total_pages).'">'.$total_pages.'</a></li>';
                      }
                      ?>
                      <li class="page-item <?= ($page >= $total_pages) ? 'disabled' : '' ?>">
                          <a class="page-link" href="<?= buildPageUrl($page + 1) ?>">Next</a>
                      </li>
              </nav>
          </div>
      </div>
      <?php endif; ?>
  </div>
  <style>
  /* Hide default DataTables elements to keep our custom UI clean */
  .dataTables_wrapper .dt-buttons,
  .dataTables_wrapper .dataTables_filter,
  .dataTables_wrapper .dataTables_length,
  .dataTables_wrapper .dataTables_info,
  .dataTables_wrapper .dataTables_paginate {
      display: none !important;
  }
  </style>
<?php if (!$is_ajax): ?>
<?php if ($is_admin || $is_super_admin): ?>
<!-- Delete All Modal (Direct / Standalone View) -->
<div class="modal fade" id="deleteAllModalDirect" tabindex="-1" aria-labelledby="deleteAllModalDirectLabel" aria-hidden="true">
  <div class="modal-dialog modal-dialog-centered">
    <div class="modal-content border-0 shadow">
      <div class="modal-header bg-danger text-white py-2 px-3">
        <h5 class="modal-title fs-6 fw-bold" id="deleteAllModalDirectLabel">
          <i class="fas fa-trash-alt me-2"></i>Delete Category Records
        </h5>
        <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Close"></button>
      </div>
      <form method="POST" action="all_data.php?item=<?= htmlspecialchars($item) ?>">
        <input type="hidden" name="delete_all" value="true">
        <input type="hidden" name="item" value="<?= htmlspecialchars($item) ?>">
        <div class="modal-body p-4">
          <div class="alert alert-warning d-flex align-items-center mb-3" role="alert">
            <i class="fas fa-exclamation-triangle fs-4 me-3 flex-shrink-0 text-warning"></i>
            <div>
              <strong>Warning:</strong> Active records in <span class="fw-bold text-dark"><?= ucwords(str_replace('_', ' ', htmlspecialchars($item))) ?></span> will be moved to the <strong>Recycle Bin</strong>.
            </div>
          </div>

          <div class="mb-3">
            <label for="standaloneCompanySelect" class="form-label fw-semibold small text-muted text-uppercase">Select Company Scope</label>
            <select class="form-select" id="standaloneCompanySelect" name="target_company" <?= !$is_super_admin ? 'disabled' : '' ?>>
              <?php if ($is_super_admin): ?>
              <option value="__ALL__">All Companies (Entire Table)</option>
              <?php foreach ($distinct_companies as $dc): ?>
                <option value="<?= htmlspecialchars($dc) ?>"><?= htmlspecialchars($dc) ?></option>
              <?php endforeach; ?>
              <?php else: ?>
              <option value="<?= htmlspecialchars($user_company) ?>"><?= htmlspecialchars($user_company) ?> (Your Company)</option>
              <?php endif; ?>
            </select>
            <?php if (!$is_super_admin): ?>
            <input type="hidden" name="target_company" value="<?= htmlspecialchars($user_company) ?>">
            <div class="form-text text-muted">You can only delete records belonging to your assigned company (<strong><?= htmlspecialchars($user_company) ?></strong>).</div>
            <?php else: ?>
            <div class="form-text text-muted">Select a specific company to delete its entire data for this category, or select <em>All Companies</em> to delete all.</div>
            <?php endif; ?>
          </div>
        </div>
        <div class="modal-footer bg-light py-2 px-3">
          <button type="button" class="btn btn-secondary btn-sm" data-bs-dismiss="modal">Cancel</button>
          <button type="submit" class="btn btn-danger btn-sm">
            <i class="fas fa-trash-alt me-1"></i> Move to Recycle Bin
          </button>
        </div>
      </form>
    </div>
  </div>
</div>
<?php endif; ?>
<?php include 'footer.php'; ?>
<!-- jQuery & Bootstrap & DataTables JS -->
<script src="https://code.jquery.com/jquery-3.7.1.min.js"></script>
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0-alpha3/dist/js/bootstrap.bundle.min.js"></script>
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
$(document).ready(function() {
    if ($('#myTable').length) {
        var table = $('#myTable').DataTable({
            dom: "<'d-none'B>rt",
            paging: false,
            info: false,
            buttons: ['copy', 'csv', 'excel', 'pdf', 'print', 'colvis'],
            pageLength: 20,
            ordering: true,
            order: [],
            language: {
                emptyTable: "There is no data in this table.",
                zeroRecords: "There is no data in this table."
            }
        });

        // Map custom buttons to DataTables API
        $('#btn-export').on('click', function(e) {
            e.preventDefault();
            table.button('.buttons-excel').trigger();
        });

        $('#btn-colvis').on('click', function(e) {
            e.preventDefault();
            table.button('.buttons-colvis').trigger();
        });

        $('#dt-length').on('change', function() {
            table.page.len($(this).val()).draw();
        });

        $('#btn-refresh').on('click', function(e) {
            e.preventDefault();
            location.reload();
        });

        $('#btn-delete-all').on('click', function(e) {
            e.preventDefault();
            var delModal = new bootstrap.Modal(document.getElementById('deleteAllModalDirect'));
            delModal.show();
        });
    }
});
</script>
</body>
</html>
<?php else: ?>
<script>
$(document).ready(function() {
    if ($('#myTable').length) {
        var table = $('#myTable').DataTable({
            dom: "<'d-none'B>rt",
            paging: false,
            info: false,
            buttons: ['copy', 'csv', 'excel', 'pdf', 'print', 'colvis'],
            pageLength: 20,
            ordering: true,
            order: [],
            language: {
                emptyTable: "There is no data in this table.",
                zeroRecords: "There is no data in this table."
            }
        });

        // Map custom buttons to DataTables API
        $('#btn-export').off('click').on('click', function(e) {
            e.preventDefault();
            table.button('.buttons-excel').trigger();
        });

        $('#btn-colvis').off('click').on('click', function(e) {
            e.preventDefault();
            table.button('.buttons-colvis').trigger();
        });

        $('#dt-length').off('change').on('change', function() {
            table.page.len($(this).val()).draw();
        });

        $('#btn-refresh').off('click').on('click', function(e) {
            e.preventDefault();
            var itemVal = '<?= htmlspecialchars($item) ?>';
            loadCategoryData('all_data.php?item=' + itemVal);
        });
    }
});
</script>
<?php endif; ?>


