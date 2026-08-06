<?php
// Include the config.php file to get the database connection
include('config.php');

// Start the session to retrieve session data
session_start();
if (!isset($_SESSION['emp_id'])) {
  header("Location: login.php");
  exit();
}

$emp_id = $_SESSION['emp_id'];

// Helper function to fetch asset details dynamically from its respective table
function get_asset_details($pdo, $category, $serial_no) {
    $category_table = strtolower($category);
    $category_table = str_replace([' ', '-'], '_', $category_table);
    
    // Map category aliases to actual database tables
    $table_map = [
        'desktop' => 'desktop_pc',
        'cctv_camera' => 'cctv',
        'accessories' => 'accessories_and_others',
        'attendance' => 'attendance_device'
    ];
    if (isset($table_map[$category_table])) {
        $category_table = $table_map[$category_table];
    }
    
    $allowed_tables = [
        'laptop', 'server', 'printer', 'scanner', 'cctv', 'desktop_pc', 
        'accessories_and_others', 'attendance_device', 'dvr_nvr', 
        'pabx', 'photocopier', 'projector', 'router_and_ap', 'switch'
    ];
    
    if (!in_array($category_table, $allowed_tables)) {
        return null;
    }
    
    static $asset_cache = [];
    $cache_key = "{$category_table}_{$serial_no}";
    if (isset($asset_cache[$cache_key])) {
        return $asset_cache[$cache_key];
    }
    
    try {
        // Query columns dynamically
        $stmt_cols = $pdo->prepare("SELECT COLUMN_NAME FROM INFORMATION_SCHEMA.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = :table");
        $stmt_cols->execute([':table' => $category_table]);
        $columns = $stmt_cols->fetchAll(PDO::FETCH_COLUMN);
        
        $selects = [];
        
        // item_name
        if (in_array('item_name', $columns)) {
            $selects[] = "item_name";
        } else {
            $selects[] = "NULL AS item_name";
        }
        
        // brand_model
        if (in_array('brand_model', $columns)) {
            $selects[] = "brand_model";
        } else {
            $selects[] = "NULL AS brand_model";
        }
        
        // prd_serial_number (Product Serial)
        if (in_array('prd_serial_number', $columns)) {
            $selects[] = "prd_serial_number";
        } else {
            $selects[] = "NULL AS prd_serial_number";
        }
        
        // existing_user
        if (in_array('existing_user', $columns)) {
            $selects[] = "existing_user";
        } elseif (in_array('existing_user_name', $columns)) {
            $selects[] = "existing_user_name AS existing_user";
        } elseif (in_array('purchased_for_user', $columns)) {
            $selects[] = "purchased_for_user AS existing_user";
        } else {
            $selects[] = "NULL AS existing_user";
        }
        
        // unique_code
        if (in_array('unique_code', $columns)) {
            $selects[] = "unique_code";
        } else {
            $selects[] = "NULL AS unique_code";
        }
        
        // comments
        if (in_array('comments', $columns)) {
            $selects[] = "comments";
        } else {
            $selects[] = "NULL AS comments";
        }
        
        $select_str = implode(', ', $selects);
        
        $stmt = $pdo->prepare("SELECT $select_str FROM `$category_table` WHERE serial_no = :serial_no LIMIT 1");
        $stmt->execute([':serial_no' => $serial_no]);
        $res = $stmt->fetch(PDO::FETCH_ASSOC);
        if ($res) {
            $asset_cache[$cache_key] = $res;
            return $res;
        }
    } catch (Exception $e) {
        // Safe fallback
    }
    return null;
}

// -----------------------------
// Calculate Summary Dashboard Cards Metrics
// -----------------------------
try {
    // Total Transfers
    $total_transfers = $pdo->query("SELECT COUNT(*) FROM transfer_history")->fetchColumn();
    
    // Today's Transfers
    $today_transfers = $pdo->query("SELECT COUNT(*) FROM transfer_history WHERE DATE(COALESCE(transfer_datetime, transfer_date)) = CURDATE()")->fetchColumn();
    
    // Transfers This Month
    $month_transfers = $pdo->query("SELECT COUNT(*) FROM transfer_history WHERE MONTH(COALESCE(transfer_datetime, transfer_date)) = MONTH(CURDATE()) AND YEAR(COALESCE(transfer_datetime, transfer_date)) = YEAR(CURDATE())")->fetchColumn();
    
    // Active Companies
    $active_companies_cnt = $pdo->query("SELECT COUNT(DISTINCT company) FROM (SELECT from_company_code AS company FROM transfer_history UNION SELECT to_location AS company FROM transfer_history) AS active_cos")->fetchColumn();
} catch (Exception $e) {
    $total_transfers = $today_transfers = $month_transfers = $active_companies_cnt = 0;
}

// -----------------------------
// Parse Filter Parameters
// -----------------------------
$search_param = !empty($_GET['search']) ? trim($_GET['search']) : '';
$filter_company = !empty($_GET['company']) ? trim($_GET['company']) : '';
$filter_from = !empty($_GET['from_company']) ? trim($_GET['from_company']) : '';
$filter_to = !empty($_GET['to_company']) ? trim($_GET['to_company']) : '';
$filter_category = !empty($_GET['category']) ? trim($_GET['category']) : '';
$filter_date_range = !empty($_GET['date_range']) ? trim($_GET['date_range']) : '';
$filter_start_date = !empty($_GET['start_date']) ? trim($_GET['start_date']) : '';
$filter_end_date = !empty($_GET['end_date']) ? trim($_GET['end_date']) : '';
$filter_transferred_by = !empty($_GET['transferred_by']) ? trim($_GET['transferred_by']) : '';

// -----------------------------
// Build Database Query Conditions
// -----------------------------
$conditions = [];
$bindings = [];

if ($filter_company !== '') {
    $conditions[] = "(th.from_company_code = :fcompany OR th.to_location = :fcompany)";
    $bindings[':fcompany'] = $filter_company;
}

if ($filter_from !== '') {
    $conditions[] = "th.from_company_code = :from_co";
    $bindings[':from_co'] = $filter_from;
}

if ($filter_to !== '') {
    $conditions[] = "th.to_location = :to_co";
    $bindings[':to_co'] = $filter_to;
}

if ($filter_category !== '') {
    $conditions[] = "th.category = :category";
    $bindings[':category'] = $filter_category;
}

if ($filter_date_range !== '') {
    if ($filter_date_range === 'today') {
        $conditions[] = "DATE(COALESCE(th.transfer_datetime, th.transfer_date)) = CURDATE()";
    } elseif ($filter_date_range === 'yesterday') {
        $conditions[] = "DATE(COALESCE(th.transfer_datetime, th.transfer_date)) = SUBDATE(CURDATE(), 1)";
    } elseif ($filter_date_range === 'last_7') {
        $conditions[] = "COALESCE(th.transfer_datetime, th.transfer_date) >= SUBDATE(CURDATE(), 7)";
    } elseif ($filter_date_range === 'last_30') {
        $conditions[] = "COALESCE(th.transfer_datetime, th.transfer_date) >= SUBDATE(CURDATE(), 30)";
    } elseif ($filter_date_range === 'custom' && !empty($filter_start_date) && !empty($filter_end_date)) {
        $conditions[] = "DATE(COALESCE(th.transfer_datetime, th.transfer_date)) BETWEEN :start_date AND :end_date";
        $bindings[':start_date'] = $filter_start_date;
        $bindings[':end_date'] = $filter_end_date;
    }
}

if ($filter_transferred_by !== '') {
    $conditions[] = "(e.name LIKE :trans_by OR th.emp_id = :trans_by_id)";
    $bindings[':trans_by'] = "%$filter_transferred_by%";
    $bindings[':trans_by_id'] = $filter_transferred_by;
}

$where_clause = '';
if (!empty($conditions)) {
    $where_clause = ' WHERE ' . implode(' AND ', $conditions);
}

// -----------------------------
// Get Filtered Transfer History Records
// -----------------------------
$data_query = "SELECT th.*, e.name AS emp_name 
               FROM transfer_history th
               LEFT JOIN employee_info e ON th.emp_id = e.emp_id
               $where_clause
               ORDER BY COALESCE(th.transfer_datetime, th.transfer_date) DESC";

$data_stmt = $pdo->prepare($data_query);
foreach ($bindings as $key => $val) {
    $data_stmt->bindValue($key, $val);
}
$data_stmt->execute();
$all_records = $data_stmt->fetchAll(PDO::FETCH_ASSOC);

// Resolve dynamic metadata for each transfer row
$transfer_history = [];
foreach ($all_records as $history) {
    $details = get_asset_details($pdo, $history['category'], $history['serial_no']);
    if ($details) {
        $history['item_name'] = $details['item_name'] ?: 'Unknown ' . ucfirst($history['category']);
        $history['brand_model'] = $details['brand_model'] ?: 'N/A';
        $history['prd_serial_number'] = $details['prd_serial_number'] ?: 'N/A';
        $history['existing_user'] = $details['existing_user'] ?: 'N/A';
        $history['comments'] = $details['comments'] ?: '';
        $history['new_purbani_serial'] = $history['to_location'] . '-' . ($details['unique_code'] ? $details['unique_code'] . '-' : '') . $history['serial_no'];
    } else {
        $history['item_name'] = 'Unknown ' . ucfirst($history['category']);
        $history['brand_model'] = 'N/A';
        $history['prd_serial_number'] = 'N/A';
        $history['existing_user'] = 'N/A';
        $history['comments'] = '';
        $history['new_purbani_serial'] = $history['to_location'] . '-' . $history['serial_no'];
    }
    
    // Parse Brand and Model from brand_model
    $parts = explode(' ', trim($history['brand_model']), 2);
    $history['brand'] = $parts[0];
    $history['model'] = isset($parts[1]) ? $parts[1] : 'N/A';
    
    $transfer_history[] = $history;
}

// -----------------------------
// Advanced Keyword Search Filter (PHP side)
// -----------------------------
if ($search_param !== '') {
    $search_term = strtolower($search_param);
    $filtered_results = [];
    foreach ($transfer_history as $row) {
        if (
            strpos(strtolower($row['purbani_serial_number']), $search_term) !== false ||
            strpos(strtolower($row['new_purbani_serial']), $search_term) !== false ||
            strpos(strtolower($row['prd_serial_number']), $search_term) !== false ||
            strpos(strtolower($row['brand']), $search_term) !== false ||
            strpos(strtolower($row['model']), $search_term) !== false ||
            strpos(strtolower($row['existing_user']), $search_term) !== false ||
            strpos(strtolower($row['item_name']), $search_term) !== false ||
            strpos(strtolower($row['comments']), $search_term) !== false ||
            strpos(strtolower($row['from_company_code']), $search_term) !== false ||
            strpos(strtolower($row['to_location']), $search_term) !== false ||
            strpos(strtolower($row['emp_name'] ?? ''), $search_term) !== false
        ) {
            $filtered_results[] = $row;
        }
    }
    $transfer_history = $filtered_results;
}

// -----------------------------
// Pagination handling (after filter)
// -----------------------------
$records_per_page = 15;
$current_page = isset($_GET['page']) && is_numeric($_GET['page']) ? (int)$_GET['page'] : 1;
$total_records = count($transfer_history);
$total_pages = ceil($total_records / $records_per_page);
$offset = ($current_page - 1) * $records_per_page;
$paginated_history = array_slice($transfer_history, $offset, $records_per_page);

// -----------------------------
// AJAX CSV Export Handler
// -----------------------------
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_SERVER['HTTP_X_REQUESTED_WITH'])) {
    header('Content-Type: text/csv');
    header('Content-Disposition: attachment;filename="transfer_history.csv"');
    
    $out = fopen('php://output', 'w');
    fputcsv($out, [
        'Date', 'Time', 'Category', 'Purbani Serial', 'Product Serial', 
        'Item Name', 'Brand', 'Model', 'From Company', 'To Company', 
        'Previous User', 'New User', 'Transfer By', 'Remarks'
    ]);
    
    foreach ($transfer_history as $row) {
        $row_dt = !empty($row['transfer_datetime']) ? $row['transfer_datetime'] : (!empty($row['transfer_date']) ? $row['transfer_date'] : 'now');
        fputcsv($out, [
            date('d-m-Y', strtotime($row_dt)),
            date('h:i A', strtotime($row_dt)),
            ucfirst($row['category']),
            $row['new_purbani_serial'] . ' (Old: ' . $row['purbani_serial_number'] . ')',
            $row['prd_serial_number'],
            $row['item_name'],
            $row['brand'],
            $row['model'],
            $row['from_company_code'],
            $row['to_location'],
            $row['existing_user'],
            $row['existing_user'],
            ($row['emp_name'] ?? 'System') . ' (ID: ' . $row['emp_id'] . ')',
            $row['comments']
        ]);
    }
    fclose($out);
    exit;
}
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
    /* Responsive sticky header configuration */
    .table-container {
      max-height: 60vh;
      overflow-y: auto;
      overflow-x: auto;
      border: 1px solid var(--border-color);
      border-radius: 8px;
    }
    .enterprise-table {
      min-width: 1600px; /* Force overflow container for responsive scroll */
    }
    .enterprise-table th {
      position: sticky !important;
      top: 0;
      z-index: 10;
      background-color: #f4f4f4 !important;
      border-bottom: 2px solid var(--border-color) !important;
      box-shadow: inset 0 -1px 0 var(--border-color);
    }
    .column-filter {
      width: 100%;
      height: 28px !important;
      font-size: 0.75rem !important;
      padding: 0.2rem 0.4rem !important;
      border-radius: 4px !important;
      border: 1px solid var(--border-color) !important;
      margin-top: 4px;
      font-weight: normal;
    }
  </style>
</head>
<body>
<div class="container-fluid p-0">
  <div class="row g-0">
    <!-- Sidebar Menu -->
    <?php include 'sidebar.php'; ?>

    <!-- Main Content Area -->
    <div class="col-md-9 col-lg-10 main-content">
      
      <!-- Page Header -->
      <div class="dashboard-header d-flex justify-content-between align-items-center">
        <div>
          <h1 class="dashboard-title"><i class="fas fa-exchange-alt text-primary"></i> Transfer Center</h1>
          <p class="dashboard-subtitle">View and track all transferred assets across all companies.</p>
        </div>
      </div>

      <!-- Top Summary Cards -->
      <div class="summary-grid">
        <div class="summary-card">
          <div class="summary-card-info">
            <span class="summary-card-label">Total Transfers</span>
            <span class="summary-card-value"><?= number_format($total_transfers) ?></span>
            <span class="summary-card-sub">All-time logs</span>
          </div>
          <div class="summary-card-icon">
            <i class="fas fa-exchange-alt"></i>
          </div>
        </div>

        <div class="summary-card">
          <div class="summary-card-info">
            <span class="summary-card-label">Today's Transfers</span>
            <span class="summary-card-value"><?= number_format($today_transfers) ?></span>
            <span class="summary-card-sub">System-wide today</span>
          </div>
          <div class="summary-card-icon" style="background-color: rgba(36, 161, 72, 0.08); color: var(--success-color);">
            <i class="fas fa-calendar-day"></i>
          </div>
        </div>

        <div class="summary-card">
          <div class="summary-card-info">
            <span class="summary-card-label">This Month</span>
            <span class="summary-card-value"><?= number_format($month_transfers) ?></span>
            <span class="summary-card-sub">Current calendar month</span>
          </div>
          <div class="summary-card-icon" style="background-color: rgba(69, 137, 255, 0.08); color: var(--info-color);">
            <i class="fas fa-calendar-alt"></i>
          </div>
        </div>

        <div class="summary-card">
          <div class="summary-card-info">
            <span class="summary-card-label">Active Companies</span>
            <span class="summary-card-value"><?= number_format($active_companies_cnt) ?></span>
            <span class="summary-card-sub">Locations involved</span>
          </div>
          <div class="summary-card-icon" style="background-color: rgba(241, 196, 15, 0.08); color: #f1c40f;">
            <i class="fas fa-building"></i>
          </div>
        </div>
      </div>

      <!-- Advanced Search & Filter Panel -->
      <div class="filter-card">
        <form method="GET" action="" id="searchForm">
          <div class="enterprise-search-group">
            <div class="search-input-wrapper">
              <i class="fas fa-search"></i>
              <input type="text" name="search" class="form-control" placeholder="Search by Purbani Serial, Product Serial, Brand, Model, Existing User..." value="<?= htmlspecialchars($search_param) ?>">
              <button type="submit" class="btn btn-primary">Search</button>
            </div>
          </div>
          
          <div class="filter-grid">
            <div class="filter-item">
              <label for="company">Company</label>
              <select name="company" id="company" onchange="this.form.submit()">
                <option value="">All Companies</option>
                <?php
                $factory_names = get_factory_names();
                foreach ($factory_names as $code => $name) {
                  $selected = ($filter_company === $code) ? 'selected' : '';
                  echo "<option value='{$code}' {$selected}>{$name} ({$code})</option>";
                }
                ?>
              </select>
            </div>

            <div class="filter-item">
              <label for="from_company">From Company</label>
              <select name="from_company" id="from_company" onchange="this.form.submit()">
                <option value="">Any Source</option>
                <?php
                foreach ($factory_names as $code => $name) {
                  $selected = ($filter_from === $code) ? 'selected' : '';
                  echo "<option value='{$code}' {$selected}>{$name} ({$code})</option>";
                }
                ?>
              </select>
            </div>

            <div class="filter-item">
              <label for="to_company">To Company</label>
              <select name="to_company" id="to_company" onchange="this.form.submit()">
                <option value="">Any Destination</option>
                <?php
                foreach ($factory_names as $code => $name) {
                  $selected = ($filter_to === $code) ? 'selected' : '';
                  echo "<option value='{$code}' {$selected}>{$name} ({$code})</option>";
                }
                ?>
              </select>
            </div>

            <div class="filter-item">
              <label for="category">Category</label>
              <select name="category" id="category" onchange="this.form.submit()">
                <option value="">All Categories</option>
                <option value="laptop" <?= $filter_category === 'laptop' ? 'selected' : '' ?>>Laptop</option>
                <option value="server" <?= $filter_category === 'server' ? 'selected' : '' ?>>Server</option>
                <option value="desktop_pc" <?= $filter_category === 'desktop_pc' ? 'selected' : '' ?>>Desktop PC</option>
                <option value="printer" <?= $filter_category === 'printer' ? 'selected' : '' ?>>Printer</option>
                <option value="scanner" <?= $filter_category === 'scanner' ? 'selected' : '' ?>>Scanner</option>
                <option value="router_and_ap" <?= $filter_category === 'router_and_ap' ? 'selected' : '' ?>>Router & AP</option>
                <option value="switch" <?= $filter_category === 'switch' ? 'selected' : '' ?>>Switch</option>
                <option value="photocopier" <?= $filter_category === 'photocopier' ? 'selected' : '' ?>>Photocopier</option>
                <option value="dvr_nvr" <?= $filter_category === 'dvr_nvr' ? 'selected' : '' ?>>DVR-NVR</option>
                <option value="cctv" <?= $filter_category === 'cctv' ? 'selected' : '' ?>>CCTV Camera</option>
                <option value="projector" <?= $filter_category === 'projector' ? 'selected' : '' ?>>Projector</option>
                <option value="pabx" <?= $filter_category === 'pabx' ? 'selected' : '' ?>>PABX</option>
                <option value="attendance_device" <?= $filter_category === 'attendance_device' ? 'selected' : '' ?>>Attendance Device</option>
                <option value="accessories_and_others" <?= $filter_category === 'accessories_and_others' ? 'selected' : '' ?>>Accessories</option>
              </select>
            </div>

            <div class="filter-item">
              <label for="date_range">Date Range</label>
              <select name="date_range" id="date_range" onchange="toggleCustomDates(this.value); this.form.submit();">
                <option value="">Any Time</option>
                <option value="today" <?= $filter_date_range === 'today' ? 'selected' : '' ?>>Today</option>
                <option value="yesterday" <?= $filter_date_range === 'yesterday' ? 'selected' : '' ?>>Yesterday</option>
                <option value="last_7" <?= $filter_date_range === 'last_7' ? 'selected' : '' ?>>Last 7 Days</option>
                <option value="last_30" <?= $filter_date_range === 'last_30' ? 'selected' : '' ?>>Last 30 Days</option>
                <option value="custom" <?= $filter_date_range === 'custom' ? 'selected' : '' ?>>Custom Date...</option>
              </select>
            </div>

            <div class="filter-item" id="customStartDateItem" style="display: <?= $filter_date_range === 'custom' ? 'block' : 'none' ?>;">
              <label for="start_date">Start Date</label>
              <input type="date" name="start_date" id="start_date" class="form-control" value="<?= htmlspecialchars($filter_start_date) ?>" onchange="this.form.submit()">
            </div>

            <div class="filter-item" id="customEndDateItem" style="display: <?= $filter_date_range === 'custom' ? 'block' : 'none' ?>;">
              <label for="end_date">End Date</label>
              <input type="date" name="end_date" id="end_date" class="form-control" value="<?= htmlspecialchars($filter_end_date) ?>" onchange="this.form.submit()">
            </div>

            <div class="filter-item">
              <label for="transferred_by">Transfer By</label>
              <input type="text" name="transferred_by" id="transferred_by" class="form-control" placeholder="ID or Operator Name" value="<?= htmlspecialchars($filter_transferred_by) ?>" onchange="this.form.submit()">
            </div>

            <div class="filter-item filter-actions">
              <a href="transfer_history.php" class="btn btn-enterprise w-100"><i class="fas fa-sync-alt"></i> Reset</a>
            </div>
          </div>
        </form>
      </div>

      <!-- Table Section -->
      <div class="table-card mb-4">
        <div class="card-header-actions">
          <h3 class="card-header-title">Transferred Asset Records</h3>
          <div class="action-buttons">
            <button type="button" class="btn btn-enterprise" onclick="downloadCSV()"><i class="fas fa-file-csv"></i> Export CSV</button>
            <button type="button" class="btn btn-enterprise" onclick="window.print()"><i class="fas fa-print"></i> Print</button>
          </div>
        </div>

        <div class="table-container">
          <table class="enterprise-table table" id="historyTable">
            <thead>
              <tr>
                <th onclick="sortTable(0)" style="cursor:pointer;">Date <i class="fas fa-sort text-muted ms-1"></i></th>
                <th onclick="sortTable(1)" style="cursor:pointer;">Time <i class="fas fa-sort text-muted ms-1"></i></th>
                <th onclick="sortTable(2)" style="cursor:pointer;">Category <i class="fas fa-sort text-muted ms-1"></i></th>
                <th onclick="sortTable(3)" style="cursor:pointer;">Purbani Serial <i class="fas fa-sort text-muted ms-1"></i></th>
                <th onclick="sortTable(4)" style="cursor:pointer;">Product Serial <i class="fas fa-sort text-muted ms-1"></i></th>
                <th onclick="sortTable(5)" style="cursor:pointer;">Item Name <i class="fas fa-sort text-muted ms-1"></i></th>
                <th onclick="sortTable(6)" style="cursor:pointer;">Brand <i class="fas fa-sort text-muted ms-1"></i></th>
                <th onclick="sortTable(7)" style="cursor:pointer;">Model <i class="fas fa-sort text-muted ms-1"></i></th>
                <th onclick="sortTable(8)" style="cursor:pointer;">From Company <i class="fas fa-sort text-muted ms-1"></i></th>
                <th onclick="sortTable(9)" style="cursor:pointer;">To Company <i class="fas fa-sort text-muted ms-1"></i></th>
                <th onclick="sortTable(10)" style="cursor:pointer;">Previous User <i class="fas fa-sort text-muted ms-1"></i></th>
                <th onclick="sortTable(11)" style="cursor:pointer;">New User <i class="fas fa-sort text-muted ms-1"></i></th>
                <th onclick="sortTable(12)" style="cursor:pointer;">Transfer By <i class="fas fa-sort text-muted ms-1"></i></th>
                <th>Remarks</th>
              </tr>
              <!-- Inline Column Filters -->
              <tr>
                <th><input type="text" class="column-filter" placeholder="Filter..." onkeyup="filterTable()"></th>
                <th><input type="text" class="column-filter" placeholder="Filter..." onkeyup="filterTable()"></th>
                <th><input type="text" class="column-filter" placeholder="Filter..." onkeyup="filterTable()"></th>
                <th><input type="text" class="column-filter" placeholder="Filter..." onkeyup="filterTable()"></th>
                <th><input type="text" class="column-filter" placeholder="Filter..." onkeyup="filterTable()"></th>
                <th><input type="text" class="column-filter" placeholder="Filter..." onkeyup="filterTable()"></th>
                <th><input type="text" class="column-filter" placeholder="Filter..." onkeyup="filterTable()"></th>
                <th><input type="text" class="column-filter" placeholder="Filter..." onkeyup="filterTable()"></th>
                <th><input type="text" class="column-filter" placeholder="Filter..." onkeyup="filterTable()"></th>
                <th><input type="text" class="column-filter" placeholder="Filter..." onkeyup="filterTable()"></th>
                <th><input type="text" class="column-filter" placeholder="Filter..." onkeyup="filterTable()"></th>
                <th><input type="text" class="column-filter" placeholder="Filter..." onkeyup="filterTable()"></th>
                <th><input type="text" class="column-filter" placeholder="Filter..." onkeyup="filterTable()"></th>
                <th><input type="text" class="column-filter" placeholder="Filter..." onkeyup="filterTable()"></th>
              </tr>
            </thead>
            <tbody>
              <?php if (!empty($paginated_history)): ?>
                <?php foreach ($paginated_history as $row): 
                  $row_dt = !empty($row['transfer_datetime']) ? $row['transfer_datetime'] : (!empty($row['transfer_date']) ? $row['transfer_date'] : 'now');
                ?>
                  <tr>
                    <td><?= date('d-m-Y', strtotime($row_dt)) ?></td>
                    <td><?= date('h:i A', strtotime($row_dt)) ?></td>
                    <td><span class="badge-category"><?= htmlspecialchars(str_replace('_', ' ', $row['category'])) ?></span></td>
                    <td class="text-primary" style="font-size: 0.82rem; font-family: monospace; font-weight: 600;">
                      <?= htmlspecialchars($row['new_purbani_serial']) ?>
                      <br><small class="text-muted">Old: <?= htmlspecialchars($row['purbani_serial_number']) ?></small>
                    </td>
                    <td class="text-secondary" style="font-size: 0.82rem; font-family: monospace;"><?= htmlspecialchars($row['prd_serial_number']) ?></td>
                    <td><strong><?= htmlspecialchars($row['item_name']) ?></strong></td>
                    <td><?= htmlspecialchars($row['brand']) ?></td>
                    <td><?= htmlspecialchars($row['model']) ?></td>
                    <td><span class="company-badge"><?= htmlspecialchars($row['from_company_code']) ?></span></td>
                    <td><span class="company-badge" style="background-color: rgba(15, 98, 254, 0.05); border-color: rgba(15, 98, 254, 0.2);"><?= htmlspecialchars($row['to_location']) ?></span></td>
                    <td><?= htmlspecialchars($row['existing_user']) ?></td>
                    <td><?= htmlspecialchars($row['existing_user']) ?></td>
                    <td>
                      <span style="font-weight: 500;"><?= htmlspecialchars($row['emp_name'] ?: 'System') ?></span>
                      <br><small class="text-muted">ID: <?= $row['emp_id'] ?></small>
                    </td>
                    <td style="font-size: 0.82rem; max-width: 250px; white-space: normal;"><?= htmlspecialchars($row['comments'] ?: '—') ?></td>
                  </tr>
                <?php endforeach; ?>
              <?php else: ?>
                <tr>
                  <td colspan="14" class="text-center py-5 text-muted">
                    <i class="fas fa-exchange-alt fa-2x mb-3 text-secondary" style="opacity: 0.5;"></i>
                    <p class="mb-0">No transferred asset records found.</p>
                  </td>
                </tr>
              <?php endif; ?>
            </tbody>
          </table>
        </div>

        <!-- Pagination -->
        <?php if ($total_pages > 1): ?>
          <div class="card-footer bg-white border-0 py-3">
            <nav aria-label="Page navigation">
              <ul class="pagination justify-content-center m-0">
                <?php
                $visible_pages = 5;
                $start_page = max(1, $current_page - 2);
                $end_page = min($total_pages, $start_page + $visible_pages - 1);
                if ($end_page - $start_page < $visible_pages - 1) {
                    $start_page = max(1, $end_page - $visible_pages + 1);
                }
                
                $query_params = $_GET;
                ?>
                
                <!-- Previous Page -->
                <li class="page-item <?= ($current_page <= 1) ? 'disabled' : '' ?>">
                  <?php $query_params['page'] = max(1, $current_page - 1); ?>
                  <a class="page-link" href="?<?= http_build_query($query_params) ?>"><i class="fas fa-chevron-left"></i></a>
                </li>

                <!-- Pages Numbers -->
                <?php for ($i = $start_page; $i <= $end_page; $i++): ?>
                  <li class="page-item <?= ($i == $current_page) ? 'active' : '' ?>">
                    <?php $query_params['page'] = $i; ?>
                    <a class="page-link" href="?<?= http_build_query($query_params) ?>"><?= $i ?></a>
                  </li>
                <?php endfor; ?>

                <!-- Next Page -->
                <li class="page-item <?= ($current_page >= $total_pages) ? 'disabled' : '' ?>">
                  <?php $query_params['page'] = min($total_pages, $current_page + 1); ?>
                  <a class="page-link" href="?<?= http_build_query($query_params) ?>"><i class="fas fa-chevron-right"></i></a>
                </li>
              </ul>
            </nav>
          </div>
        <?php endif; ?>
      </div>

    </div>
  </div>
</div>

<script src="https://cdn.jsdelivr.net/npm/@popperjs/core@2.11.6/dist/umd/popper.min.js"></script>
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0-alpha1/dist/js/bootstrap.min.js"></script>

<script>
// Toggle Custom Date range pickers visibility
function toggleCustomDates(value) {
    const startItem = document.getElementById('customStartDateItem');
    const endItem = document.getElementById('customEndDateItem');
    if (value === 'custom') {
        startItem.style.display = 'block';
        endItem.style.display = 'block';
    } else {
        startItem.style.display = 'none';
        endItem.style.display = 'none';
        document.getElementById('start_date').value = '';
        document.getElementById('end_date').value = '';
    }
}

// Client-side Column Filtering
function filterTable() {
    const inputs = document.querySelectorAll(".column-filter");
    const table = document.getElementById("historyTable");
    const tr = table.getElementsByTagName("tr");

    // Start iteration from index 2 to bypass both the header row and filter input row
    for (let i = 2; i < tr.length; i++) {
        let showRow = true;
        for (let j = 0; j < inputs.length; j++) {
            const filterValue = inputs[j].value.toLowerCase();
            if (filterValue) {
                const td = tr[i].getElementsByTagName("td")[j];
                if (td) {
                    const text = td.innerText.toLowerCase();
                    if (text.indexOf(filterValue) === -1) {
                        showRow = false;
                        break;
                    }
                }
            }
        }
        if (tr[i].cells.length > 1) {
            tr[i].style.display = showRow ? "" : "none";
        }
    }
}

// Client-side Table Column Sorting
let sortDirections = {};
function sortTable(n) {
    const table = document.getElementById("historyTable");
    let rows, switching, i, x, y, shouldSwitch, dir;
    switching = true;
    
    // Toggle sort direction
    dir = sortDirections[n] === 'asc' ? 'desc' : 'asc';
    sortDirections[n] = dir;

    // Reset indicator icons on headers
    const headers = table.getElementsByTagName("th");
    for(let h=0; h<headers.length; h++) {
        const icon = headers[h].querySelector("i");
        if(icon) {
            icon.className = "fas fa-sort text-muted ms-1";
        }
    }
    
    // Update active header indicator icon
    const activeIcon = headers[n].querySelector("i");
    if(activeIcon) {
        activeIcon.className = dir === 'asc' ? "fas fa-sort-up text-primary ms-1" : "fas fa-sort-down text-primary ms-1";
    }

    while (switching) {
        switching = false;
        rows = table.rows;
        // Start loop at index 2 (after column headers and filter row)
        for (i = 2; i < (rows.length - 1); i++) {
            shouldSwitch = false;
            x = rows[i].getElementsByTagName("td")[n];
            y = rows[i + 1].getElementsByTagName("td")[n];
            
            if (x && y) {
                const xVal = x.innerText.toLowerCase();
                const yVal = y.innerText.toLowerCase();
                if (dir === "asc") {
                    if (xVal > yVal) {
                        shouldSwitch = true;
                        break;
                    }
                } else if (dir === "desc") {
                    if (xVal < yVal) {
                        shouldSwitch = true;
                        break;
                    }
                }
            }
        }
        if (shouldSwitch) {
            rows[i].parentNode.insertBefore(rows[i + 1], rows[i]);
            switching = true;
        }
    }
}

// Download Filtered CSV via AJAX
function downloadCSV() {
    const urlParams = new URLSearchParams(window.location.search);
    
    fetch(window.location.pathname + '?' + urlParams.toString(), {
        method: 'POST',
        headers: {
            'X-Requested-With': 'XMLHttpRequest'
        }
    })
    .then(response => response.blob())
    .then(blob => {
        const link = document.createElement('a');
        link.href = URL.createObjectURL(blob);
        link.download = 'transfer_center_report_' + new Date().toISOString().slice(0, 10) + '.csv';
        document.body.appendChild(link);
        link.click();
        document.body.removeChild(link);
    })
    .catch(error => console.error('Error exporting CSV: ', error));
}
</script>
</body>
</html>
