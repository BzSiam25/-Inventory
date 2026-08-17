<?php
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}
include 'config.php';
$is_ajax = isset($_GET['ajax']) && $_GET['ajax'] == 1;

// Get item (table name)
$item = isset($_GET['item']) ? $_GET['item'] : '';
if (!$item) {
  echo "No item selected.";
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

  // Filter Variables
  $search = isset($_GET['search']) ? trim($_GET['search']) : '';
  $company = isset($_GET['company']) ? trim($_GET['company']) : '';
  $item_name_filter = isset($_GET['item_name']) ? trim($_GET['item_name']) : '';
  $date_range = isset($_GET['date_range']) ? trim($_GET['date_range']) : '';

  $where_clauses = ["1=1"];
  $params = [];

  if ($search !== '') {
      $search_conditions = [];
      foreach ($columns as $col) {
          $search_conditions[] = "`$col` LIKE :search";
      }
      $where_clauses[] = "(" . implode(" OR ", $search_conditions) . ")";
      $params[':search'] = "%$search%";
  }

  if ($company !== '' && $company !== 'All Companies') {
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
      
      <!-- Top Stats Bar -->
      <div class="row mb-3 g-2">
          <div class="col-md-3">
              <div class="card shadow-sm border-0 rounded-3 h-100">
                  <div class="card-body d-flex align-items-center">
                      <div class="bg-primary bg-opacity-10 text-primary p-3 rounded-3 me-3">
                          <i class="fas fa-table fa-lg"></i>
                      </div>
                      <div>
                          <h6 class="text-muted mb-1 fs-7 text-uppercase" style="font-size: 0.75rem; letter-spacing: 0.5px;">Total Records</h6>
                          <h4 class="mb-0 fw-bold"><?= number_format($total_rows) ?></h4>
                      </div>
                  </div>
              </div>
          </div>
          <div class="col-md-3">
              <div class="card shadow-sm border-0 rounded-3 h-100">
                  <div class="card-body d-flex align-items-center">
                      <div class="bg-success bg-opacity-10 text-success p-3 rounded-3 me-3">
                          <i class="fas fa-calendar-alt fa-lg"></i>
                      </div>
                      <div>
                          <h6 class="text-muted mb-1 fs-7 text-uppercase" style="font-size: 0.75rem; letter-spacing: 0.5px;">Created At</h6>
                          <h4 class="mb-0 fw-bold" style="font-size: 1.1rem;">First Record</h4>
                      </div>
                  </div>
              </div>
          </div>
          <div class="col-md-3">
              <div class="card shadow-sm border-0 rounded-3 h-100">
                  <div class="card-body d-flex align-items-center">
                      <div class="bg-warning bg-opacity-10 text-warning p-3 rounded-3 me-3">
                          <i class="fas fa-clock fa-lg"></i>
                      </div>
                      <div>
                          <h6 class="text-muted mb-1 fs-7 text-uppercase" style="font-size: 0.75rem; letter-spacing: 0.5px;">Last Updated</h6>
                          <h4 class="mb-0 fw-bold" style="font-size: 1.1rem;">Latest Record</h4>
                      </div>
                  </div>
              </div>
          </div>
          <div class="col-md-3">
              <div class="card shadow-sm border-0 rounded-3 h-100">
                  <div class="card-body d-flex align-items-center">
                      <div class="bg-info bg-opacity-10 text-info p-3 rounded-3 me-3">
                          <i class="fas fa-columns fa-lg"></i>
                      </div>
                      <div>
                          <h6 class="text-muted mb-1 fs-7 text-uppercase" style="font-size: 0.75rem; letter-spacing: 0.5px;">Columns Count</h6>
                          <h4 class="mb-0 fw-bold"><?= count($columns) ?></h4>
                      </div>
                  </div>
              </div>
          </div>
      </div>

      <!-- Search & Filter Panel -->
      <div class="card shadow-sm border-0 rounded-3 mb-3">
          <div class="card-body p-3">
              <form method="GET" action="all_data.php">
                  <input type="hidden" name="item" value="<?= htmlspecialchars($item) ?>">
                  <div class="d-flex flex-wrap align-items-end" style="gap: 15px;">
                      <div style="flex: 1; min-width: 200px;">
                          <label class="form-label text-muted fw-bold text-uppercase mb-1" style="font-size: 0.7rem; letter-spacing: 0.5px;">Search</label>
                          <div class="input-group">
                              <span class="input-group-text bg-white text-muted"><i class="fas fa-search"></i></span>
                              <input type="text" name="search" class="form-control" placeholder="Search records..." value="<?= htmlspecialchars($search ?? '') ?>">
                          </div>
                      </div>
                      <div style="flex: 1; min-width: 200px;">
                          <label class="form-label text-muted fw-bold text-uppercase mb-1" style="font-size: 0.7rem; letter-spacing: 0.5px;">Company Code</label>
                          <div class="input-group">
                              <span class="input-group-text bg-white text-muted"><i class="far fa-building"></i></span>
                              <select name="company" class="form-select">
                                  <option value="">All Companies</option>
                                  <?php
$factory_names = array_keys(get_factory_names());
                                   foreach ($factory_names as $fac) {
                                      $selected = (isset($company) && $company === $fac) ? 'selected' : '';
                                      echo "<option value=\"$fac\" $selected>$fac</option>";
                                  }
                                  ?>
                              </select>
                          </div>
                      </div>
                      <div style="flex: 1; min-width: 200px;">
                          <label class="form-label text-muted fw-bold text-uppercase mb-1" style="font-size: 0.7rem; letter-spacing: 0.5px;">Item Name</label>
                          <div class="input-group">
                              <span class="input-group-text bg-white text-muted"><i class="fas fa-tag"></i></span>
                              <input type="text" name="item_name" class="form-control" placeholder="Filter by name..." value="<?= htmlspecialchars($item_name_filter ?? '') ?>">
                          </div>
                      </div>
                      <div style="flex: 1; min-width: 200px;">
                          <label class="form-label text-muted fw-bold text-uppercase mb-1" style="font-size: 0.7rem; letter-spacing: 0.5px;">Date Range</label>
                          <div class="input-group">
                              <span class="input-group-text bg-white text-muted"><i class="far fa-calendar-alt"></i></span>
                              <input type="text" name="date_range" class="form-control" placeholder="Select dates..." value="<?= htmlspecialchars($date_range ?? '') ?>">
                          </div>
                      </div>
                      <div class="d-flex gap-2" style="flex: 1; min-width: 200px;">
                          <a href="all_data.php?item=<?= urlencode($item) ?>" class="btn btn-light border flex-grow-1 text-muted fw-semibold shadow-sm"><i class="fas fa-undo-alt me-1"></i> Reset</a>
                          <button type="submit" class="btn btn-primary flex-grow-1 fw-semibold shadow-sm"><i class="fas fa-search me-1"></i> Search</button>
                      </div>
                  </div>
              </form>
          </div>
      </div>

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
                          <?php if (count($data) > 0): ?>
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
                          <?php else: ?>
                              <tr>
                                  <td colspan="<?= count($columns) + 1 ?>" class="text-center py-4 text-muted">
                                      <i class="fas fa-folder-open fa-2x mb-2 text-light"></i>
                                      <p style="font-size: 0.85rem;">No records found in this table.</p>
                                  </td>
                              </tr>
                          <?php endif; ?>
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
                          return '?' . http_build_query($params);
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
  </div>
<?php if (!$is_ajax): ?>
<?php include 'footer.php'; ?>
<!-- jQuery & DataTables JS -->
<script src="https://code.jquery.com/jquery-3.7.1.min.js"></script>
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

<script>
$(document).ready(function() {
    var table = $('#myTable').DataTable({
        dom: 'Bfrtip',
        buttons: ['copy', 'csv', 'excel', 'pdf', 'print', 'colvis'],
        pageLength: 20,
        ordering: true,
        order: []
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
});
</script>
</body>
</html>
<?php else: ?>
<script>
$(document).ready(function() {
    var table = $('#myTable').DataTable({
        dom: 'Bfrtip',
        buttons: ['copy', 'csv', 'excel', 'pdf', 'print', 'colvis'],
        pageLength: 20,
        ordering: true,
        order: []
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
});
</script>
<?php endif; ?>


